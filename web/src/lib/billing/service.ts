import "server-only";
import { randomUUID } from "node:crypto";
import { and, desc, eq, inArray, ne, sql } from "drizzle-orm";
import { db } from "@/db";
import { billingCustomer, billingPayment, billingProfile, billingSubscription, invoiceSeq } from "@/db/schema";
import { env } from "@/lib/env";
import { forgetTenant, setTier } from "@/lib/gateway";
import { buttonMail, sendMail } from "@/lib/mail";
import { decide, type SubRow } from "./logic";
import { mollie } from "./mollie";
import { currentPeriodStart, description, euro, PLAN_LABEL, PLAN_RANK, PRICES, prorate, type Interval, type Plan } from "./plans";
import { recipientText } from "./profile-rules";
import type { BillingProvider } from "./provider";

/** Schaltet Bezahlen frei: Flag + Schlüssel; live nur mit BILLING_LIVE (Lens Freigabe). */
export function billingProvider(): BillingProvider | null {
  const e = env();
  if (!e.BILLING_ENABLED || !e.MOLLIE_API_KEY) return null;
  if (e.MOLLIE_API_KEY.startsWith("live_") && !e.BILLING_LIVE) return null;
  if (!e.MOLLIE_API_KEY.startsWith("live_") && !e.MOLLIE_API_KEY.startsWith("test_")) return null;
  return testProvider ?? mollie(e.MOLLIE_API_KEY, fetch, e.MOLLIE_API_URL);
}

// Für Tests: Anbieter austauschen
let testProvider: BillingProvider | null = null;
export const __setProvider = (p: BillingProvider | null) => {
  testProvider = p;
};

const appUrl = () => env().APP_URL.replace(/\/$/, "");
/** Mollie lehnt Webhooks an localhost ab – lokal verarbeitet die Rückkehrseite die Zahlung. */
const webhookUrl = () => {
  const host = new URL(appUrl()).hostname;
  return host === "localhost" || host === "127.0.0.1" ? null : `${appUrl()}/api/billing/webhook`;
};
const ymd = (d: Date) => d.toISOString().slice(0, 10);
const dateDe = (d: Date) => new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeZone: "Europe/Berlin" }).format(d);

export type Subscription = typeof billingSubscription.$inferSelect;

/** Abo, das gerade gilt (aktiv oder gekündigt, aber noch bezahlt). */
export async function currentSubscription(userId: string): Promise<Subscription | null> {
  const [s] = await db()
    .select()
    .from(billingSubscription)
    .where(and(eq(billingSubscription.userId, userId), inArray(billingSubscription.status, ["active", "canceled"])))
    .orderBy(desc(billingSubscription.createdAt))
    .limit(1);
  return s ?? null;
}

/**
 * Klatxt Business? Gilt, wenn der Gateway den Tarif meldet (auch von Hand freigeschaltet)
 * oder ein Business-Abo läuft – so bleibt der AV-Vertrag erreichbar, wenn der Gateway kurz nicht antwortet.
 */
export async function hasBusiness(userId: string, tier: string | null | undefined): Promise<boolean> {
  if (tier === "business") return true;
  return (await currentSubscription(userId))?.plan === "business";
}

export async function listInvoices(userId: string) {
  return db()
    .select({
      id: billingPayment.id,
      invoiceNumber: billingPayment.invoiceNumber,
      description: billingPayment.description,
      amountCents: billingPayment.amountCents,
      paidAt: billingPayment.paidAt,
    })
    .from(billingPayment)
    .where(and(eq(billingPayment.userId, userId), sql`${billingPayment.invoiceNumber} is not null`))
    .orderBy(desc(billingPayment.paidAt));
}

export async function getInvoice(userId: string, invoiceNumber: string) {
  const [p] = await db()
    .select()
    .from(billingPayment)
    .where(and(eq(billingPayment.userId, userId), eq(billingPayment.invoiceNumber, invoiceNumber)))
    .limit(1);
  return p ?? null;
}

export type CheckoutResult = { ok: true; checkoutUrl: string } | { ok: false; status: number; code: string; message: string };

/** Buchung starten: Kunde anlegen, Abo „pending“, erste Zahlung beim Anbieter → Checkout-Adresse. */
export async function startCheckout(
  user: { id: string; name: string; email: string },
  plan: Plan,
  interval: Interval,
): Promise<CheckoutResult> {
  const provider = billingProvider();
  if (!provider) return { ok: false, status: 503, code: "billing_off", message: "Buchen ist gerade nicht möglich." };
  if (await currentSubscription(user.id)) {
    return {
      ok: false,
      status: 409,
      code: "has_subscription",
      message: "Du hast schon ein Abo. Ein Wechsel geht, wenn das laufende Abo endet – kündige es dafür unter „Tarif & Abo“.",
    };
  }
  // Ein früherer Buchungsversuch darf nicht neben einem neuen offen bleiben – sonst kann beides
  // bezahlt werden und es liefen zwei Abos.
  const open = await settlePendingCheckouts(provider, user.id);
  if (open === "active") {
    return { ok: false, status: 409, code: "has_subscription", message: "Deine Zahlung ist eingegangen – dein Abo läuft schon." };
  }
  if (open === "in_flight") {
    return {
      ok: false,
      status: 409,
      code: "payment_pending",
      message: "Deine Zahlung von eben ist noch unterwegs. Sobald sie bestätigt ist, gilt dein Tarif – bitte buche nicht noch einmal.",
    };
  }
  let [cust] = await db().select().from(billingCustomer).where(eq(billingCustomer.userId, user.id)).limit(1);
  // Kunde aus dem Testmodus kennt Mollie live nicht (und umgekehrt): dann neu anlegen
  if (cust && !(await provider.hasCustomer(cust.customerId))) {
    const customerId = await provider.createCustomer({ name: user.name, email: user.email, userId: user.id });
    [cust] = await db().update(billingCustomer).set({ provider: provider.name, customerId }).where(eq(billingCustomer.userId, user.id)).returning();
    console.log(JSON.stringify({ event: "billing.customer_replaced", test: provider.testMode }));
  }
  if (!cust) {
    const customerId = await provider.createCustomer({ name: user.name, email: user.email, userId: user.id });
    [cust] = await db().insert(billingCustomer).values({ userId: user.id, provider: provider.name, customerId }).returning();
  }
  const subId = randomUUID();
  await db().insert(billingSubscription).values({ id: subId, userId: user.id, provider: provider.name, plan, interval, status: "pending" });
  const amountCents = PRICES[plan][interval];
  const desc = description(plan, interval);
  const pay = await provider.createFirstPayment({
    customerId: cust!.customerId,
    amountCents,
    description: desc,
    redirectUrl: `${appUrl()}/tarife?abo=${subId}`,
    webhookUrl: webhookUrl(),
    metadata: { userId: user.id, subscriptionId: subId, plan, interval },
  });
  await db().insert(billingPayment).values({
    id: pay.id,
    userId: user.id,
    subscriptionId: subId,
    provider: provider.name,
    kind: "first",
    description: desc,
    amountCents,
    status: "open",
  });
  console.log(JSON.stringify({ event: "billing.checkout", plan, interval, test: provider.testMode }));
  return { ok: true, checkoutUrl: pay.checkoutUrl };
}

/**
 * Offene Buchungsversuche (pending) vor einem neuen Checkout klären: bezahlt → aktivieren;
 * Zahlung unterwegs → warten; sonst den Versuch beenden. Geht eine beendete Zahlung später doch
 * noch ein, entscheidet processPayment (aktivieren oder – wenn schon ein Abo läuft – erstatten).
 */
async function settlePendingCheckouts(provider: BillingProvider, userId: string): Promise<"none" | "active" | "in_flight"> {
  const pending = await db()
    .select({ id: billingSubscription.id })
    .from(billingSubscription)
    .where(and(eq(billingSubscription.userId, userId), eq(billingSubscription.status, "pending")));
  for (const sub of pending) {
    const [pay] = await db()
      .select({ id: billingPayment.id })
      .from(billingPayment)
      .where(and(eq(billingPayment.subscriptionId, sub.id), eq(billingPayment.kind, "first")))
      .limit(1);
    const status = pay ? (await provider.getPayment(pay.id)).status : "expired";
    if (status === "paid") {
      await processPayment(pay!.id);
      if (await currentSubscription(userId)) return "active";
      continue;
    }
    if (status === "pending" || status === "authorized") return "in_flight";
    const now = new Date();
    await db()
      .update(billingSubscription)
      .set({ status: "ended", endedAt: now, updatedAt: now })
      .where(and(eq(billingSubscription.id, sub.id), eq(billingSubscription.status, "pending")));
  }
  return "none";
}

const nextInvoiceNumber = async (tx: Pick<ReturnType<typeof db>, "execute">, paidAt: Date) => {
  const rows = (await tx.execute(sql`select nextval(${invoiceSeq.seqName}) as n`)) as unknown as { n: string }[];
  return `KX-${paidAt.getUTCFullYear()}-${String(rows[0]!.n).padStart(6, "0")}`;
};

/**
 * Zahlung verarbeiten (Webhook oder Rückkehr aus dem Checkout). Status kommt immer frisch vom
 * Anbieter – der Webhook liefert nur die ID. Idempotent und gegen gleichzeitige Aufrufe gesperrt.
 */
export async function processPayment(paymentId: string): Promise<string> {
  const provider = billingProvider();
  if (!provider) return "billing_off";
  const p = await provider.getPayment(paymentId);
  // Nach der Transaktion: Gateway und Mails (scheitern sie, bleibt die Buchung gültig; der
  // stündliche Abgleich setzt den Tarif nach)
  const after: (() => Promise<void>)[] = [];

  const result = await db().transaction(async (tx) => {
    // Folgezahlungen kennt Klatxt noch nicht: über die Abo-ID beim Anbieter zuordnen
    let [row] = await tx.select().from(billingPayment).where(eq(billingPayment.id, p.id)).for("update").limit(1);
    if (!row && p.sequenceType === "recurring" && p.subscriptionId) {
      const [s] = await tx
        .select()
        .from(billingSubscription)
        .where(eq(billingSubscription.providerSubscriptionId, p.subscriptionId))
        .limit(1);
      if (!s) return "unbekanntes Abo";
      await tx
        .insert(billingPayment)
        .values({
          id: p.id,
          userId: s.userId,
          subscriptionId: s.id,
          provider: provider.name,
          kind: "recurring",
          // Eine vorgemerkte Herabstufung gilt ab dieser Zahlung – die Rechnung nennt den neuen Tarif.
          description: description(s.nextPlan ?? s.plan, s.interval),
          amountCents: p.amountCents,
          status: "open",
        })
        .onConflictDoNothing();
      [row] = await tx.select().from(billingPayment).where(eq(billingPayment.id, p.id)).for("update").limit(1);
    }
    if (!row) return "unbekannte Zahlung";

    // Eine Zahlung nach der anderen je Konto: Zwei erste Zahlungen (zwei Checkouts) sähen sonst
    // gleichzeitig „noch kein Abo“ und würden beide aktiviert.
    await tx.execute(sql`select pg_advisory_xact_lock(hashtext(${row.userId}))`);
    const [s] = await tx.select().from(billingSubscription).where(eq(billingSubscription.id, row.subscriptionId)).for("update").limit(1);
    const sub: SubRow | null = s
      ? { id: s.id, userId: s.userId, plan: s.plan, interval: s.interval, status: s.status, providerSubscriptionId: s.providerSubscriptionId, periodEnd: s.periodEnd }
      : null;
    const now = new Date();
    let action = decide(p, sub, row.status === "paid", now, row.kind);
    if (action.kind === "activate" && s) {
      const [other] = await tx
        .select({ id: billingSubscription.id })
        .from(billingSubscription)
        .where(
          and(
            eq(billingSubscription.userId, s.userId),
            ne(billingSubscription.id, s.id),
            inArray(billingSubscription.status, ["active", "canceled"]),
            sql`(${billingSubscription.periodEnd} is null or ${billingSubscription.periodEnd} > now())`,
          ),
        )
        .limit(1);
      if (other) action = { kind: "duplicate" };
    }

    // Zahlungszeile immer auf den Stand des Anbieters bringen; Rechnung beim ersten „bezahlt“
    // Keine Rechnung für eine Zahlung, die gleich erstattet wird
    const newInvoice = p.status === "paid" && !row.invoiceNumber && action.kind !== "duplicate";
    const invoiceNumber = newInvoice ? await nextInvoiceNumber(tx, p.paidAt ?? now) : row.invoiceNumber;
    // Firmendaten zum Zeitpunkt der Rechnung festhalten – spätere Änderungen ändern die Rechnung nicht
    let recipient = row.recipient;
    if (newInvoice) {
      const [bp] = await tx.select().from(billingProfile).where(eq(billingProfile.userId, row.userId)).limit(1);
      recipient = bp ? recipientText({ ...bp, country: "DE" }) : null;
    }
    await tx
      .update(billingPayment)
      .set({ status: p.status, chargedBackCents: p.chargedBackCents, paidAt: p.paidAt ?? row.paidAt, invoiceNumber, recipient, updatedAt: now })
      .where(eq(billingPayment.id, row.id));

    if (!s || action.kind === "ignore") return action.kind === "ignore" ? action.reason : "ok";
    const [cust] = await tx.select().from(billingCustomer).where(eq(billingCustomer.userId, s.userId)).limit(1);

    if (action.kind === "activate") {
      const providerSubscriptionId = await provider.createSubscription({
        customerId: cust!.customerId,
        amountCents: PRICES[s.plan][s.interval],
        interval: s.interval,
        startDate: ymd(action.periodEnd),
        description: `${description(s.plan, s.interval)} – seit ${ymd(action.periodStart)}`,
        webhookUrl: webhookUrl(),
        metadata: { userId: s.userId, subscriptionId: s.id },
        idempotencyKey: `klatxt-sub-${s.id}`,
      });
      await tx
        .update(billingSubscription)
        .set({ status: "active", providerSubscriptionId, periodStart: action.periodStart, periodEnd: action.periodEnd, updatedAt: now })
        .where(eq(billingSubscription.id, s.id));
      after.push(() => setTier(s.userId, s.plan, action.periodStart));
      after.push(() => mailActivated(s.userId, s.plan, s.interval, action.periodEnd, invoiceNumber));
      return "aktiviert";
    }
    if (action.kind === "duplicate") {
      await tx.update(billingSubscription).set({ status: "ended", endedAt: now, updatedAt: now }).where(eq(billingSubscription.id, s.id));
      // Erstattung nach der Transaktion; scheitert sie, steht das laut im Log (dann von Hand bei Mollie).
      after.push(async () => {
        try {
          await provider.refundPayment(p.id, p.amountCents, `klatxt-refund-${p.id}`);
          console.log(JSON.stringify({ event: "billing.duplicate_refunded", payment: p.id }));
        } catch (err) {
          console.error(JSON.stringify({ event: "billing.refund_failed", payment: p.id, error: (err as Error).name }));
        }
      });
      return "doppelt bezahlt – erstattet";
    }
    if (action.kind === "abort") {
      await tx.update(billingSubscription).set({ status: "ended", endedAt: now, updatedAt: now }).where(eq(billingSubscription.id, s.id));
      return "abgebrochen";
    }
    if (action.kind === "renew") {
      // Vorgemerkte Herabstufung gilt ab diesem Zeitraum (Mollie bucht schon den neuen Preis ab)
      const next = s.nextPlan;
      await tx
        .update(billingSubscription)
        .set({ periodEnd: action.periodEnd, ...(next ? { plan: next, nextPlan: null } : {}), updatedAt: now })
        .where(eq(billingSubscription.id, s.id));
      if (next) after.push(() => setTier(s.userId, next, s.periodStart ?? undefined));
      return next ? `verlängert, jetzt ${next}` : "verlängert";
    }
    if (action.kind === "upgrade") {
      const to = row.upgradeTo;
      if (!to) return "Aufpreis ohne Zieltarif";
      await tx.update(billingSubscription).set({ plan: to, nextPlan: null, updatedAt: now }).where(eq(billingSubscription.id, s.id));
      if (s.providerSubscriptionId && cust) {
        await provider.updateSubscription(cust.customerId, s.providerSubscriptionId, {
          amountCents: PRICES[to][s.interval],
          description: `${description(to, s.interval)} – seit ${ymd(s.periodStart ?? now)}`,
        });
      }
      after.push(() => setTier(s.userId, to, s.periodStart ?? undefined));
      after.push(() => mailUpgraded(s.userId, to, s.interval, s.periodEnd ?? now, invoiceNumber));
      return `gewechselt auf ${to}`;
    }
    // terminate: Abo beim Anbieter beenden, zurück auf Free
    if (s.providerSubscriptionId && cust) await provider.cancelSubscription(cust.customerId, s.providerSubscriptionId);
    await tx.update(billingSubscription).set({ status: "failed", endedAt: now, updatedAt: now }).where(eq(billingSubscription.id, s.id));
    after.push(() => forgetTenant(s.userId));
    after.push(() => mailTerminated(s.userId, action.reason));
    return `beendet (${action.reason})`;
  });

  for (const step of after) {
    await step().catch((err) => console.error(JSON.stringify({ event: "billing.after_failed", error: (err as Error).name })));
  }
  console.log(JSON.stringify({ event: "billing.payment", status: p.status, sequence: p.sequenceType, result }));
  return result;
}

export type PlanChangePreview =
  | { kind: "upgrade"; from: Plan; to: Plan; amountCents: number; until: Date; newPriceCents: number; interval: Interval }
  | { kind: "downgrade"; from: Plan; to: Plan; at: Date; newPriceCents: number; interval: Interval }
  | { kind: "undo"; plan: Plan }
  | { kind: "error"; status: number; message: string };

/** Was ein Wechsel auf `to` bedeutet (Hochstufen sofort und anteilig, Herabstufen zum Ende des Zeitraums). */
export async function previewPlanChange(userId: string, to: Plan, now = new Date()): Promise<PlanChangePreview> {
  const s = await currentSubscription(userId);
  if (!s) return { kind: "error", status: 409, message: "Du hast kein laufendes Abo. Buche einen Tarif unter „Tarif & Abo“." };
  if (s.status !== "active") {
    return { kind: "error", status: 409, message: "Dein Abo ist gekündigt. Nach seinem Ende kannst du einen neuen Tarif buchen." };
  }
  if (!s.periodStart || !s.periodEnd) return { kind: "error", status: 409, message: "Dein Abo ist noch nicht vollständig aktiv." };
  if (to === s.plan) {
    return s.nextPlan ? { kind: "undo", plan: s.plan } : { kind: "error", status: 409, message: `Du nutzt schon ${PLAN_LABEL[to]}.` };
  }
  const [open] = await db()
    .select({ id: billingPayment.id })
    .from(billingPayment)
    .where(and(eq(billingPayment.subscriptionId, s.id), eq(billingPayment.kind, "upgrade"), inArray(billingPayment.status, ["open", "pending", "authorized"])))
    .limit(1);
  if (open) return { kind: "error", status: 409, message: "Ein Wechsel ist schon unterwegs – sobald die Zahlung bestätigt ist, gilt der neue Tarif." };
  const newPriceCents = PRICES[to][s.interval];
  if (PLAN_RANK[to] > PLAN_RANK[s.plan]) {
    // Anteil am laufenden Zeitraum – nicht an der ganzen Abo-Dauer (periodStart ist der Abo-Beginn).
    const from = currentPeriodStart(s.periodStart, s.periodEnd, s.interval);
    const amountCents = prorate(PRICES[s.plan][s.interval], newPriceCents, from, s.periodEnd, now);
    return { kind: "upgrade", from: s.plan, to, amountCents, until: s.periodEnd, newPriceCents, interval: s.interval };
  }
  return { kind: "downgrade", from: s.plan, to, at: s.periodEnd, newPriceCents, interval: s.interval };
}

export type PlanChangeResult =
  | { ok: true; kind: "upgrade"; status: "done" | "pending" }
  | { ok: true; kind: "downgrade"; at: Date }
  | { ok: true; kind: "undo" }
  | { ok: false; status: number; message: string };

/** Tarif wechseln (Lens Entscheidung 11.11.2026: hochstufen sofort mit anteiligem Aufpreis, herabstufen zum Zeitraumende). */
export async function changePlan(userId: string, to: Plan): Promise<PlanChangeResult> {
  const provider = billingProvider();
  if (!provider) return { ok: false, status: 503, message: "Wechseln ist gerade nicht möglich." };
  const preview = await previewPlanChange(userId, to);
  if (preview.kind === "error") return { ok: false, status: preview.status, message: preview.message };
  const s = (await currentSubscription(userId))!;
  const [cust] = await db().select().from(billingCustomer).where(eq(billingCustomer.userId, userId)).limit(1);
  if (!cust || !s.providerSubscriptionId) return { ok: false, status: 409, message: "Dein Abo ist beim Zahlungsanbieter nicht vollständig angelegt." };
  const now = new Date();

  if (preview.kind === "undo" || preview.kind === "downgrade") {
    const plan = preview.kind === "undo" ? s.plan : preview.to;
    // Mollie bucht ab der nächsten Verlängerung den Preis dieses Tarifs ab
    await provider.updateSubscription(cust.customerId, s.providerSubscriptionId, {
      amountCents: PRICES[plan][s.interval],
      description: `${description(plan, s.interval)} – seit ${ymd(s.periodStart ?? now)}`,
    });
    await db()
      .update(billingSubscription)
      .set({ nextPlan: preview.kind === "undo" ? null : preview.to, updatedAt: now })
      .where(eq(billingSubscription.id, s.id));
    console.log(JSON.stringify({ event: "billing.plan_change", kind: preview.kind, from: s.plan, to: plan }));
    if (preview.kind === "undo") return { ok: true, kind: "undo" };
    await mailDowngrade(userId, preview.from, preview.to, s.interval, preview.at).catch(() => null);
    return { ok: true, kind: "downgrade", at: preview.at };
  }

  // Hochstufen. Fast am Ende des Zeitraums (unter 1 Cent Aufpreis): ohne Zahlung wechseln.
  if (preview.amountCents < 1) {
    await provider.updateSubscription(cust.customerId, s.providerSubscriptionId, {
      amountCents: preview.newPriceCents,
      description: `${description(to, s.interval)} – seit ${ymd(s.periodStart ?? now)}`,
    });
    await db().update(billingSubscription).set({ plan: to, nextPlan: null, updatedAt: now }).where(eq(billingSubscription.id, s.id));
    await setTier(userId, to, s.periodStart ?? undefined).catch(() => null);
    return { ok: true, kind: "upgrade", status: "done" };
  }
  const desc = `Wechsel auf ${PLAN_LABEL[to]} (anteilig bis ${ymd(preview.until)})`;
  const pay = await provider.createMandatePayment({
    customerId: cust.customerId,
    amountCents: preview.amountCents,
    description: desc,
    webhookUrl: webhookUrl(),
    metadata: { userId, subscriptionId: s.id, upgradeTo: to },
    idempotencyKey: `klatxt-upg-${s.id}-${to}-${now.toISOString().slice(0, 13)}`,
  });
  await db()
    .insert(billingPayment)
    .values({
      id: pay.id,
      userId,
      subscriptionId: s.id,
      provider: provider.name,
      kind: "upgrade",
      upgradeTo: to,
      description: desc,
      amountCents: preview.amountCents,
      status: "open",
    })
    .onConflictDoNothing();
  console.log(JSON.stringify({ event: "billing.plan_change", kind: "upgrade", from: s.plan, to, test: provider.testMode }));
  const result = await processPayment(pay.id).catch(() => "später");
  return { ok: true, kind: "upgrade", status: result.startsWith("gewechselt") ? "done" : "pending" };
}

/** Kündigen (§ 312k BGB): Abo beim Anbieter beenden, Leistung bis zum Ende des bezahlten Zeitraums. */
export async function cancelSubscription(userId: string): Promise<{ ok: true; endsAt: Date } | { ok: false; message: string }> {
  const s = await currentSubscription(userId);
  if (!s || s.status !== "active") return { ok: false, message: "Es gibt kein laufendes Abo zum Kündigen." };
  const provider = billingProvider();
  const [cust] = await db().select().from(billingCustomer).where(eq(billingCustomer.userId, userId)).limit(1);
  if (provider && cust && s.providerSubscriptionId) await provider.cancelSubscription(cust.customerId, s.providerSubscriptionId);
  const now = new Date();
  await db().update(billingSubscription).set({ status: "canceled", canceledAt: now, updatedAt: now }).where(eq(billingSubscription.id, s.id));
  const endsAt = s.periodEnd ?? now;
  await mailCanceled(userId, s.plan, endsAt, now).catch((err) =>
    console.error(JSON.stringify({ event: "billing.mail_failed", error: (err as Error).name })),
  );
  console.log(JSON.stringify({ event: "billing.canceled", plan: s.plan }));
  return { ok: true, endsAt };
}

/**
 * Kündigung zurücknehmen, solange der bezahlte Zeitraum läuft: neues Abo beim Anbieter über das
 * bestehende Mandat, erste Abbuchung am Ende des Zeitraums – es wird nichts doppelt bezahlt.
 */
export async function resumeSubscription(userId: string): Promise<{ ok: true; nextPayment: Date } | { ok: false; message: string }> {
  const s = await currentSubscription(userId);
  const now = new Date();
  if (!s || s.status !== "canceled" || !s.periodEnd || s.periodEnd <= now) {
    return { ok: false, message: "Es gibt keine Kündigung, die sich noch zurücknehmen lässt." };
  }
  const provider = billingProvider();
  if (!provider) return { ok: false, message: "Das geht gerade nicht. Bitte versuch es später noch einmal." };
  const [cust] = await db().select().from(billingCustomer).where(eq(billingCustomer.userId, userId)).limit(1);
  if (!cust || !(await provider.hasCustomer(cust.customerId))) {
    return { ok: false, message: "Dein Abo lässt sich nicht fortsetzen. Buch nach dem Ende des Zeitraums einfach neu." };
  }
  // Eine vorgemerkte Herabstufung bleibt bestehen: abgebucht wird ab dem nächsten Zeitraum ihr Preis.
  const nextPlan = s.nextPlan ?? s.plan;
  const providerSubscriptionId = await provider.createSubscription({
    customerId: cust.customerId,
    amountCents: PRICES[nextPlan][s.interval],
    interval: s.interval,
    startDate: ymd(s.periodEnd),
    description: `${description(nextPlan, s.interval)} – seit ${ymd(s.periodStart ?? now)}`,
    webhookUrl: webhookUrl(),
    metadata: { userId, subscriptionId: s.id },
    idempotencyKey: `klatxt-resume-${s.id}-${(s.canceledAt ?? now).getTime()}`,
  });
  await db()
    .update(billingSubscription)
    .set({ status: "active", providerSubscriptionId, canceledAt: null, updatedAt: now })
    .where(and(eq(billingSubscription.id, s.id), eq(billingSubscription.status, "canceled")));
  console.log(JSON.stringify({ event: "billing.resumed", plan: s.plan }));
  return { ok: true, nextPayment: s.periodEnd };
}

/** Vor dem Löschen des Kontos: laufendes Abo beim Anbieter beenden (sonst würde weiter abgebucht). */
export async function cancelBeforeAccountDeletion(userId: string) {
  const provider = billingProvider();
  const [cust] = await db().select().from(billingCustomer).where(eq(billingCustomer.userId, userId)).limit(1);
  const subs = await db()
    .select()
    .from(billingSubscription)
    .where(and(eq(billingSubscription.userId, userId), inArray(billingSubscription.status, ["active", "canceled"])));
  for (const s of subs) {
    if (provider && cust && s.providerSubscriptionId) await provider.cancelSubscription(cust.customerId, s.providerSubscriptionId);
  }
}

// --- Mails ---------------------------------------------------------------------------------

async function recipient(userId: string): Promise<string | null> {
  const rows = (await db().execute(sql`select email from "user" where id = ${userId}`)) as unknown as { email: string }[];
  return rows[0]?.email ?? null;
}

async function mailActivated(userId: string, plan: Plan, interval: Interval, periodEnd: Date, invoiceNumber: string | null) {
  const to = await recipient(userId);
  if (!to) return;
  const desc = description(plan, interval);
  await sendMail(
    to,
    `Dein Abo ${desc} ist aktiv`,
    buttonMail({
      heading: `${desc} ist aktiv`,
      intro: `Danke für deine Buchung! Du zahlst ${euro(PRICES[plan][interval])} ${interval === "month" ? "pro Monat" : "pro Jahr"}; der nächste Zeitraum beginnt am ${dateDe(periodEnd)}. ${invoiceNumber ? `Deine Rechnung ${invoiceNumber} findest du unter „Tarif & Abo“.` : ""}`,
      button: "Tarif & Abo ansehen",
      url: `${appUrl()}/tarife`,
      outro: "Kündigen kannst du jederzeit zum Ende des laufenden Zeitraums unter „Tarif & Abo“ → „Abo kündigen“.",
    }),
  );
}

async function mailUpgraded(userId: string, plan: Plan, interval: Interval, periodEnd: Date, invoiceNumber: string | null) {
  const to = await recipient(userId);
  if (!to) return;
  await sendMail(
    to,
    `Du nutzt jetzt ${PLAN_LABEL[plan]}`,
    buttonMail({
      heading: `${PLAN_LABEL[plan]} ist aktiv`,
      intro: `Dein Wechsel ist bezahlt und gilt ab sofort. Ab dem ${dateDe(periodEnd)} zahlst du ${euro(PRICES[plan][interval])} ${interval === "month" ? "pro Monat" : "pro Jahr"}. ${invoiceNumber ? `Die Rechnung ${invoiceNumber} über den anteiligen Aufpreis findest du unter „Tarif & Abo“.` : ""}`,
      button: "Tarif & Abo ansehen",
      url: `${appUrl()}/tarife`,
      outro: "Kündigen kannst du jederzeit zum Ende des laufenden Zeitraums unter „Tarif & Abo“.",
    }),
  );
}

async function mailDowngrade(userId: string, from: Plan, plan: Plan, interval: Interval, at: Date) {
  const to = await recipient(userId);
  if (!to) return;
  await sendMail(
    to,
    `Wechsel zu ${PLAN_LABEL[plan]} vorgemerkt`,
    buttonMail({
      heading: "Tarifwechsel vorgemerkt",
      intro: `Bis zum ${dateDe(at)} nutzt du weiter ${PLAN_LABEL[from]}. Danach gilt ${PLAN_LABEL[plan]} für ${euro(PRICES[plan][interval])} ${interval === "month" ? "pro Monat" : "pro Jahr"}.`,
      button: "Tarif & Abo ansehen",
      url: `${appUrl()}/tarife`,
      outro: "Bis dahin kannst du den Wechsel unter „Tarif & Abo“ zurücknehmen.",
    }),
  );
}

async function mailCanceled(userId: string, plan: Plan, endsAt: Date, at: Date) {
  const to = await recipient(userId);
  if (!to) return;
  await sendMail(
    to,
    "Deine Kündigung ist eingegangen",
    buttonMail({
      heading: "Kündigung bestätigt",
      intro: `Wir haben deine Kündigung von ${PLAN_LABEL[plan]} am ${dateDe(at)} erhalten. Dein Abo endet am ${dateDe(endsAt)}; bis dahin kannst du alles weiter nutzen. Danach geht es mit Klatxt Free weiter, es wird nichts mehr abgebucht.`,
      button: "Tarif & Abo ansehen",
      url: `${appUrl()}/tarife`,
      outro: "Diese Mail ist deine Bestätigung der Kündigung (§ 312k BGB).",
    }),
  );
}

async function mailTerminated(userId: string, reason: "payment_failed" | "chargeback") {
  const to = await recipient(userId);
  if (!to) return;
  await sendMail(
    to,
    "Dein Klatxt-Abo wurde beendet",
    buttonMail({
      heading: "Abo beendet",
      intro:
        reason === "chargeback"
          ? "Eine Zahlung wurde zurückgebucht. Dein Abo ist deshalb beendet, du nutzt jetzt Klatxt Free."
          : "Die letzte Zahlung ist fehlgeschlagen. Dein Abo ist deshalb beendet, du nutzt jetzt Klatxt Free.",
      button: "Neu buchen",
      url: `${appUrl()}/tarife`,
      outro: "Deine Chats, Projekte und dein Gedächtnis bleiben erhalten.",
    }),
  );
}
