import "server-only";
import { randomBytes, randomUUID } from "node:crypto";
import { and, eq, gt, sql } from "drizzle-orm";
import { db } from "@/db";
import { cancellationRequest } from "@/db/schema";
import { autoCancel, CONFIRM_TTL_MS, sameAddress, type CancellationInput } from "@/lib/billing/cancellation-rules";
import { cancelSubscription, currentSubscription } from "@/lib/billing/service";
import { sha256 } from "@/lib/connect-rules";
import { env } from "@/lib/env";
import { sendMail } from "@/lib/mail";

const stamp = (d: Date) => new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeStyle: "medium", timeZone: "Europe/Berlin" }).format(d);
const day = (d: Date) => new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeZone: "Europe/Berlin" }).format(d);
const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]!);

export type CancellationReceipt = { name: string; email: string; contract: string; kind: string; effective: string; at: string };

/**
 * Kündigung ohne Anmeldung entgegennehmen: speichern und den Eingang per Mail bestätigen (§ 312k Abs. 4
 * BGB: Inhalt, Datum und Uhrzeit, Zeitpunkt der Beendigung). Die Antwort verrät nicht, ob es zur
 * Adresse ein Konto oder Abo gibt.
 *
 * Ein laufendes Abo wird nur sofort gekündigt, wenn die Person mit genau dieser (bestätigten) Adresse
 * angemeldet ist. Sonst enthält die Eingangsmail einen Bestätigungslink; erst der kündigt bei Mollie.
 * So kann niemand ein fremdes Abo beenden, nur weil er die Adresse kennt.
 */
export async function receiveCancellation(v: CancellationInput, sessionEmail: string | null = null): Promise<CancellationReceipt> {
  const now = new Date();
  const rows = (await db().execute(sql`select id from "user" where lower(email) = lower(${v.email}) limit 1`)) as unknown as { id: string }[];
  const userId = rows[0]?.id ?? null;
  let endsAt: Date | null = null;
  let token: string | null = null;
  let confirmBy: Date | null = null;
  if (userId && autoCancel(v)) {
    const sub = await currentSubscription(userId);
    if (sub?.status === "active") {
      if (sessionEmail && sameAddress(sessionEmail, v.email)) {
        const r = await cancelSubscription(userId);
        if (r.ok) endsAt = r.endsAt;
      } else {
        token = randomBytes(32).toString("base64url");
        confirmBy = new Date(now.getTime() + CONFIRM_TTL_MS);
      }
    } else if (sub?.status === "canceled") {
      endsAt = sub.periodEnd ?? null;
    }
  }
  const result = endsAt ? "gekuendigt" : token ? "bestaetigen" : "pruefen";
  await db().insert(cancellationRequest).values({
    id: randomUUID(),
    name: v.name,
    email: v.email,
    contract: v.contract,
    kind: v.kind,
    reason: v.reason,
    effectiveDate: v.when === "date" ? v.date : null,
    userId,
    result,
    endsAt,
    tokenHash: token ? sha256(token) : null,
    confirmBy,
    receivedAt: now,
  });

  const kind = v.kind === "ordinary" ? "ordentlich" : "außerordentlich";
  const effective = v.when === "date" ? day(new Date(`${v.date}T12:00:00Z`)) : "nächstmöglicher Zeitpunkt";
  const confirmUrl = token ? confirmLink(token) : null;
  const outcome = endsAt
    ? `Dein Vertrag endet am ${day(endsAt)}. Bis dahin kannst du alles weiter nutzen; danach geht es mit Klatxt Free weiter und es wird nichts mehr abgebucht.`
    : confirmUrl && confirmBy
      ? `Bitte bestätige die Kündigung bis ${stamp(confirmBy)} Uhr über diesen Link: ${confirmUrl} – erst dann beenden wir dein Abo; du erfährst dann sofort, zu wann es endet. So stellen wir sicher, dass nur du dein Abo kündigst. Bestätigst du nicht, kündigen wir nicht automatisch, sondern prüfen deine Kündigung von Hand und melden uns bei dir. Hast du gar nicht gekündigt, antworte kurz auf diese Mail.`
      : "Wir prüfen deine Kündigung und teilen dir innerhalb von zwei Werktagen mit, zu wann dein Vertrag endet.";
  const lines: [string, string][] = [
    ["Name", v.name],
    ["E-Mail", v.email],
    ["Vertrag", v.contract || "–"],
    ["Art", kind],
    ...(v.reason ? ([["Grund", v.reason]] as [string, string][]) : []),
    ["Gewünschtes Ende", effective],
    ["Eingegangen am", `${stamp(now)} Uhr`],
  ];
  const text = `Kündigung eingegangen\n\n${lines.map(([k, x]) => `${k}: ${x}`).join("\n")}\n\n${outcome}\n\nDiese Mail ist die Bestätigung deiner Kündigung (§ 312k BGB). Fragen: hello@klatxt.de`;
  const html = `<h2>Kündigung eingegangen</h2><table>${lines.map(([k, x]) => `<tr><td style="padding:2px 12px 2px 0;color:#666">${esc(k)}</td><td>${esc(x)}</td></tr>`).join("")}</table><p>${esc(outcome)}</p>${confirmUrl ? `<p><a href="${esc(confirmUrl)}" style="display:inline-block;padding:10px 16px;border-radius:10px;background:#111;color:#fff;text-decoration:none">Kündigung bestätigen</a></p>` : ""}<p style="color:#666">Diese Mail ist die Bestätigung deiner Kündigung (§ 312k BGB). Fragen: hello@klatxt.de</p>`;
  await sendMail(v.email, "Deine Kündigung ist eingegangen", { text, html }).catch((err) =>
    console.error(JSON.stringify({ event: "billing.cancel_receipt_failed", error: (err as Error).name })),
  );
  if (!endsAt) {
    // An Klatxt melden: von Hand prüfen – oder, bei offener Bestätigung, nur prüfen, falls sie ausbleibt.
    // Den Link selbst bekommt nur die Adresse des Kontos.
    const note = token && confirmBy
      ? `Wartet auf Bestätigung durch die Kontoadresse bis ${stamp(confirmBy)} Uhr. Wird bestätigt, ist nichts zu tun. Sonst steht sie in der Verwaltung als „nicht bestätigt – von Hand prüfen“.`
      : `Konto gefunden: ${userId ? "ja" : "nein"}`;
    const safeText = token && confirmUrl ? text.replace(confirmUrl, "[Link nur an die Kontoadresse]") : text;
    const safeHtml = `<h2>Kündigung eingegangen</h2><table>${lines.map(([k, x]) => `<tr><td style="padding:2px 12px 2px 0;color:#666">${esc(k)}</td><td>${esc(x)}</td></tr>`).join("")}</table>`;
    await sendMail("hello@klatxt.de", `${token ? "Kündigung wartet auf Bestätigung" : "Kündigung prüfen"}: ${v.name}`, {
      text: `${safeText}\n\n${note}`,
      html: `${safeHtml}<p>${esc(note)}</p>`,
    }).catch(() => undefined);
  }
  console.log(JSON.stringify({ event: "billing.cancel_request", result, matched: userId !== null }));
  return { name: v.name, email: v.email, contract: v.contract || "–", kind, effective, at: `${stamp(now)} Uhr` };
}

const confirmLink = (token: string) => {
  const url = new URL("/tarife/kuendigen/bestaetigen", env().APP_URL);
  url.searchParams.set("token", token);
  return url.toString();
};

const tokenOk = (token: string) => /^[A-Za-z0-9_-]{43}$/.test(token);

/** Für die Bestätigungsseite: gibt es zu dem Link eine offene Kündigung? Löst nichts aus. */
export async function pendingCancellation(token: string): Promise<{ confirmBy: Date } | null> {
  if (!tokenOk(token)) return null;
  const [row] = await db()
    .select({ confirmBy: cancellationRequest.confirmBy })
    .from(cancellationRequest)
    .where(
      and(
        eq(cancellationRequest.tokenHash, sha256(token)),
        eq(cancellationRequest.result, "bestaetigen"),
        gt(cancellationRequest.confirmBy, new Date()),
      ),
    )
    .limit(1);
  return row?.confirmBy ? { confirmBy: row.confirmBy } : null;
}

/**
 * Bestätigungslink einlösen: genau einmal, solange gültig. Kündigt dann das Abo des Kontos, dem die
 * Kündigung beim Eingang zugeordnet wurde (cancelSubscription schickt die Mail mit dem Enddatum).
 */
export async function confirmCancellation(token: string): Promise<{ ok: true; endsAt: Date | null } | { ok: false; message: string }> {
  const expired = { ok: false as const, message: "Der Link ist abgelaufen oder wurde schon benutzt. Schreib uns an hello@klatxt.de." };
  if (!tokenOk(token)) return expired;
  const now = new Date();
  // Atomar: Token sofort entwerten, damit ein doppelter Klick nicht zweimal kündigt
  const [row] = await db()
    .update(cancellationRequest)
    .set({ tokenHash: null })
    .where(
      and(eq(cancellationRequest.tokenHash, sha256(token)), eq(cancellationRequest.result, "bestaetigen"), gt(cancellationRequest.confirmBy, now)),
    )
    .returning({ id: cancellationRequest.id, userId: cancellationRequest.userId });
  if (!row) return expired;
  let endsAt: Date | null = null;
  if (row.userId) {
    const r = await cancelSubscription(row.userId);
    if (r.ok) endsAt = r.endsAt;
    else {
      const sub = await currentSubscription(row.userId);
      if (sub?.status === "canceled") endsAt = sub.periodEnd ?? null;
    }
  }
  await db()
    .update(cancellationRequest)
    .set({ result: endsAt ? "gekuendigt" : "pruefen", endsAt })
    .where(eq(cancellationRequest.id, row.id));
  console.log(JSON.stringify({ event: "billing.cancel_confirmed", result: endsAt ? "gekuendigt" : "pruefen" }));
  return { ok: true, endsAt };
}
