import "server-only";
import { randomUUID } from "node:crypto";
import { sql } from "drizzle-orm";
import { db } from "@/db";
import { cancellationRequest } from "@/db/schema";
import { autoCancel, type CancellationInput } from "@/lib/billing/cancellation-rules";
import { cancelSubscription, currentSubscription } from "@/lib/billing/service";
import { sendMail } from "@/lib/mail";

const stamp = (d: Date) => new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeStyle: "medium", timeZone: "Europe/Berlin" }).format(d);
const day = (d: Date) => new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeZone: "Europe/Berlin" }).format(d);
const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" })[c]!);

export type CancellationReceipt = { name: string; email: string; contract: string; kind: string; effective: string; at: string };

/**
 * Kündigung ohne Anmeldung entgegennehmen: speichern, wenn möglich sofort kündigen, Eingang per Mail
 * bestätigen (§ 312k Abs. 4 BGB: Inhalt, Datum und Uhrzeit, Zeitpunkt der Beendigung). Die Antwort
 * verrät nicht, ob es zur Adresse ein Konto oder Abo gibt.
 */
export async function receiveCancellation(v: CancellationInput): Promise<CancellationReceipt> {
  const now = new Date();
  const rows = (await db().execute(sql`select id from "user" where lower(email) = lower(${v.email}) limit 1`)) as unknown as { id: string }[];
  const userId = rows[0]?.id ?? null;
  let endsAt: Date | null = null;
  if (userId && autoCancel(v)) {
    const sub = await currentSubscription(userId);
    if (sub?.status === "active") {
      const r = await cancelSubscription(userId);
      if (r.ok) endsAt = r.endsAt;
    } else if (sub?.status === "canceled") {
      endsAt = sub.periodEnd ?? null;
    }
  }
  const result = endsAt ? "gekuendigt" : "pruefen";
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
    receivedAt: now,
  });

  const kind = v.kind === "ordinary" ? "ordentlich" : "außerordentlich";
  const effective = v.when === "date" ? day(new Date(`${v.date}T12:00:00Z`)) : "nächstmöglicher Zeitpunkt";
  const outcome = endsAt
    ? `Dein Vertrag endet am ${day(endsAt)}. Bis dahin kannst du alles weiter nutzen; danach geht es mit Klatxt Free weiter und es wird nichts mehr abgebucht.`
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
  const html = `<h2>Kündigung eingegangen</h2><table>${lines.map(([k, x]) => `<tr><td style="padding:2px 12px 2px 0;color:#666">${esc(k)}</td><td>${esc(x)}</td></tr>`).join("")}</table><p>${esc(outcome)}</p><p style="color:#666">Diese Mail ist die Bestätigung deiner Kündigung (§ 312k BGB). Fragen: hello@klatxt.de</p>`;
  await sendMail(v.email, "Deine Kündigung ist eingegangen", { text, html }).catch((err) =>
    console.error(JSON.stringify({ event: "billing.cancel_receipt_failed", error: (err as Error).name })),
  );
  if (!endsAt) {
    // Von Hand prüfen: an Klatxt melden
    await sendMail("hello@klatxt.de", `Kündigung prüfen: ${v.name}`, { text: `${text}\n\nKonto gefunden: ${userId ? "ja" : "nein"}`, html: `${html}<p>Konto gefunden: ${userId ? "ja" : "nein"}</p>` }).catch(
      () => undefined,
    );
  }
  console.log(JSON.stringify({ event: "billing.cancel_request", result, matched: userId !== null }));
  return { name: v.name, email: v.email, contract: v.contract || "–", kind, effective, at: `${stamp(now)} Uhr` };
}
