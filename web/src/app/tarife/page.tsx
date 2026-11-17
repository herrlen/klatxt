import { cookies } from "next/headers";
import Link from "next/link";
import { accountAppSettings } from "@/lib/app-accounts";
import { ACCOUNT_APPS, appReturnUrl, isAccountApp, RETURN_COOKIE } from "@/lib/app-accounts-rules";
import { AppShell } from "@/components/AppShell";
import { loadShell } from "@/lib/shell";
import { billingProvider, currentSubscription, listInvoices, processPayment } from "@/lib/billing/service";
import { euro, INTERVAL_LABEL, isPlan, PLAN_LABEL } from "@/lib/billing/plans";
import { db } from "@/db";
import { billingPayment, billingSubscription } from "@/db/schema";
import { and, eq } from "drizzle-orm";
import { usage } from "@/lib/gateway";
import { requireUser } from "@/lib/session";
import { ResumeButton } from "./ResumeButton";
import { PlanPicker } from "./PlanPicker";

export const dynamic = "force-dynamic";
export const metadata = { title: "Tarif & Abo – Klatxt" };

const dateDe = (d: Date) => new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeZone: "Europe/Berlin" }).format(d);

/** Rückkehr aus dem Checkout: Zahlung sofort beim Anbieter nachschlagen (Webhook kann später kommen). */
async function afterCheckout(userId: string, subId: string) {
  const [s] = await db()
    .select()
    .from(billingSubscription)
    .where(and(eq(billingSubscription.id, subId), eq(billingSubscription.userId, userId)))
    .limit(1);
  if (!s) return null;
  if (s.status === "pending") {
    const [p] = await db().select().from(billingPayment).where(and(eq(billingPayment.subscriptionId, s.id), eq(billingPayment.kind, "first"))).limit(1);
    if (p) await processPayment(p.id).catch(() => null);
  }
  const [after] = await db().select().from(billingSubscription).where(eq(billingSubscription.id, subId)).limit(1);
  return after ?? null;
}

export default async function TarifePage({ searchParams }: { searchParams: Promise<{ abo?: string }> }) {
  const user = await requireUser();
  const shell = await loadShell();
  const { abo } = await searchParams;
  const returned = abo && /^[0-9a-f-]{36}$/.test(abo) ? await afterCheckout(user.id, abo) : null;
  const [sub, invoices, tier] = await Promise.all([
    currentSubscription(user.id),
    listInvoices(user.id),
    usage(user.id)
      .then((u) => u.tier)
      .catch(() => null),
  ]);
  const provider = billingProvider();
  // Aus einer App gekommen (Anmeldelink, z. B. emuchat → „Tarif wählen“): Weg zurück anbieten
  const fromApp = (await cookies()).get(RETURN_COOKIE)?.value;
  const back = isAccountApp(fromApp) ? { name: ACCOUNT_APPS[fromApp].name, url: appReturnUrl(fromApp, accountAppSettings(fromApp).url) } : null;

  return (
    <AppShell user={shell.user} conversations={shell.conversations} projects={shell.projects} legalLive={shell.legalLive}>
    <main className="mx-auto flex max-w-6xl flex-col gap-8 px-4 py-8">

      <h1 className="text-2xl font-semibold">Tarif &amp; Abo</h1>

      {back?.url && (
        <p className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-bubble px-3 py-2 text-sm">
          <span>Dein Tarif gilt in Klatxt und in {back.name} – ein Kontingent für beide.</span>
          <a href={back.url} className="rounded-xl bg-brand px-3 py-1.5 font-medium text-brand-fg">
            Zurück zu {back.name}
          </a>
        </p>
      )}

      {provider?.testMode && (
        <p role="note" className="rounded-lg bg-wait-soft px-3 py-2 text-sm text-wait">
          Testmodus: Es wird nichts abgebucht. Im Mollie-Checkout kannst du den Zahlungsausgang selbst wählen.
        </p>
      )}

      {returned && (
        <p role="status" className={`rounded-lg px-3 py-2 text-sm ${returned.status === "active" ? "bg-go-soft text-go" : "bg-wait-soft text-wait"}`}>
          {returned.status === "active"
            ? `Danke! ${PLAN_LABEL[returned.plan]} ist aktiv. Die Bestätigung kommt per Mail.`
            : returned.status === "pending"
              ? "Die Zahlung ist noch nicht abgeschlossen. Sobald sie bestätigt ist, schalten wir deinen Tarif frei – das kann bei manchen Zahlarten etwas dauern."
              : "Die Zahlung wurde nicht abgeschlossen. Es wurde nichts gebucht."}
        </p>
      )}

      <section className="rounded-2xl border border-line bg-bubble p-5">
        <h2 className="font-semibold">Dein Tarif</h2>
        {sub ? (
          <div className="mt-2 text-sm">
            <p>
              <strong>{PLAN_LABEL[sub.plan]}</strong>, {INTERVAL_LABEL[sub.interval]}.{" "}
              {sub.status === "canceled"
                ? `Gekündigt – läuft bis ${sub.periodEnd ? dateDe(sub.periodEnd) : "zum Ende des Zeitraums"}, danach Klatxt Free.`
                : `Nächste Zahlung am ${sub.periodEnd ? dateDe(sub.periodEnd) : "–"}${
                    sub.nextPlan ? ` – ab dann ${PLAN_LABEL[sub.nextPlan]}` : ""
                  }.`}
            </p>
            {sub.status === "canceled" && provider && sub.periodEnd && sub.periodEnd > new Date() && <ResumeButton />}
            {sub.status === "active" && (
              <Link href="/tarife/kuendigen" className="mt-3 inline-block rounded-xl border border-line px-3 py-1.5 font-medium hover:border-brand">
                Verträge hier kündigen
              </Link>
            )}
          </div>
        ) : (
          <p className="mt-2 text-sm">
            {isPlan(tier)
              ? `${PLAN_LABEL[tier]} (von Klatxt freigeschaltet, ohne Abo).`
              : "Klatxt Free – kostenlos, mit Monatskontingent."}
          </p>
        )}
      </section>

      {!sub && <PlanPicker enabled={Boolean(provider)} current={tier} />}
      {sub?.status === "active" && sub.periodEnd && (
        <PlanPicker
          enabled={Boolean(provider)}
          current={sub.plan}
          sub={{ plan: sub.plan, interval: sub.interval, nextPlan: sub.nextPlan ?? null, periodEnd: sub.periodEnd.toISOString() }}
        />
      )}

      {invoices.length > 0 && (
        <section className="rounded-2xl border border-line bg-bubble p-5">
          <h2 className="font-semibold">Rechnungen</h2>
          <ul className="mt-3 divide-y divide-line text-sm">
            {invoices.map((i) => (
              <li key={i.id} className="flex items-center justify-between gap-3 py-2">
                <span>
                  {i.paidAt ? dateDe(i.paidAt) : "–"} · {i.description} · {euro(i.amountCents)}
                </span>
                <Link href={`/tarife/rechnung/${i.invoiceNumber}`} className="underline">
                  {i.invoiceNumber}
                </Link>
              </li>
            ))}
          </ul>
        </section>
      )}
    </main>
    </AppShell>
  );
}
