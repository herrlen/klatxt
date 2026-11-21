// Stündlicher Abgleich der Abos (läuft im Startcode, daher ohne server-only-Module):
// 1. gekündigte Abos nach Ablauf des bezahlten Zeitraums beenden → Free
// 2. abgebrochene Checkouts (pending > 24 h) aufräumen
// 3. laufende Abos: Tarif im Gateway erneut setzen (falls ein Aufruf gescheitert war)
// 4. kürzlich beendete Abos: Tarif im Gateway erneut entfernen (falls ein Aufruf gescheitert war)
// 5. laufende Abos, deren bezahlter Zeitraum seit über 14 Tagen vorbei ist, ohne dass eine
//    Folgezahlung kam: beim Anbieter beenden und zurück auf Free (sonst liefe der Tarif für immer)
// Ein gescheiterter Gateway-Aufruf hält die übrigen nicht auf; der nächste Lauf holt ihn nach.
import type postgres from "postgres";

type Gateway = { url: string; token: string };
/** Nur das, was der Abgleich vom Zahlungsanbieter braucht (billing/provider.ts) */
type Canceler = { cancelSubscription(customerId: string, subscriptionId: string): Promise<void> };

/**
 * Frist nach Ende des bezahlten Zeitraums. Eine Lastschrift ist bis zu einer Woche „unterwegs“;
 * in der Zeit ist das Abo zu Recht aktiv, obwohl periodEnd schon vorbei ist.
 */
export const OVERDUE_DAYS = 14;

async function gateway(g: Gateway, method: "PUT" | "DELETE", tenant: string, body?: object) {
  const res = await fetch(new URL(`/v1/tenants/${encodeURIComponent(tenant)}/tier`, g.url), {
    method,
    headers: { authorization: `Bearer ${g.token}`, ...(body ? { "content-type": "application/json" } : {}) },
    body: body ? JSON.stringify(body) : undefined,
    signal: AbortSignal.timeout(10_000),
  });
  if (!res.ok && !(method === "DELETE" && res.status === 404)) throw new Error(`gateway ${res.status}`);
}

export async function billingSweep(sql: postgres.Sql, g: Gateway, at = new Date(), provider: Canceler | null = null) {
  // Zeiten als ISO-Text mit Typ: Im Next-Startcode erkennt postgres.js Date-Objekte nicht
  // (anderer Realm) und bricht mit TypeError ab.
  const now = sql`${at.toISOString()}::timestamptz`;
  const dayAgo = sql`${new Date(at.getTime() - 24 * 3600_000).toISOString()}::timestamptz`;
  const twoDaysAgo = sql`${new Date(at.getTime() - 48 * 3600_000).toISOString()}::timestamptz`;
  let failed = 0;
  const attempt = async (call: Promise<void>) => {
    try {
      await call;
    } catch {
      failed++;
    }
  };
  const ended = await sql<{ id: string; userId: string }[]>`
    update billing_subscription set status = 'ended', "endedAt" = ${now}, "updatedAt" = ${now}
    where status = 'canceled' and "periodEnd" <= ${now}
    returning id, "userId"`;

  const stale = await sql`
    update billing_subscription set status = 'ended', "endedAt" = ${now}, "updatedAt" = ${now}
    where status = 'pending' and "createdAt" < ${dayAgo}`;

  const active = await sql<{ userId: string; plan: string; periodStart: Date | null }[]>`
    select s."userId", s.plan, s."periodStart" from billing_subscription s join "user" u on u.id = s."userId"
    where s.status in ('active', 'canceled') and s."periodEnd" > ${now}
      and u."bannedAt" is null`; // Gesperrte behalten im Gateway den Tarif „gesperrt“
  for (const s of active) {
    const anchor = s.periodStart ? new Date(s.periodStart).toISOString() : null;
    await attempt(gateway(g, "PUT", s.userId, anchor ? { tier: s.plan, anchor } : { tier: s.plan }));
  }

  // Überfällig: kein Geld seit über 14 Tagen nach Ende des Zeitraums (Mandat widerrufen, Abo beim
  // Anbieter ausgesetzt, …) – dafür kommt kein Webhook. Erst beim Anbieter beenden, damit später
  // nichts mehr abgebucht wird; klappt das nicht, bleibt das Abo bis zum nächsten Lauf stehen.
  let overdue = 0;
  if (provider) {
    const late = sql`${new Date(at.getTime() - OVERDUE_DAYS * 24 * 3600_000).toISOString()}::timestamptz`;
    const rows = await sql<{ id: string; providerSubscriptionId: string | null; customerId: string | null }[]>`
      select s.id, s."providerSubscriptionId", c."customerId"
      from billing_subscription s left join billing_customer c on c."userId" = s."userId"
      where s.status = 'active' and s."periodEnd" < ${late}`;
    for (const s of rows) {
      try {
        if (s.customerId && s.providerSubscriptionId) await provider.cancelSubscription(s.customerId, s.providerSubscriptionId);
        await sql`
          update billing_subscription set status = 'failed', "endedAt" = ${now}, "updatedAt" = ${now}
          where id = ${s.id} and status = 'active'`;
        overdue++;
      } catch {
        failed++;
      }
    }
  }

  // Beendete Abos der letzten zwei Tage ohne laufendes Abo daneben: Tarif entfernen. Der Aufruf direkt
  // beim Beenden kann gescheitert sein – dann bliebe der bezahlte Tarif sonst für immer stehen.
  // Nur Abos, die einmal aktiv waren (periodEnd gesetzt), keine abgebrochenen Checkouts.
  const gone = await sql<{ userId: string }[]>`
    select distinct e."userId" from billing_subscription e join "user" u on u.id = e."userId"
    where e.status in ('ended', 'failed') and e."periodEnd" is not null and e."endedAt" > ${twoDaysAgo}
      and u."bannedAt" is null
      and not exists (
        select 1 from billing_subscription l
        where l."userId" = e."userId" and l.status in ('active', 'canceled') and l."periodEnd" > ${now})`;
  for (const s of gone) await attempt(gateway(g, "DELETE", s.userId));
  return { ended: ended.length, stale: stale.count, reconciled: active.length, removed: gone.length, overdue, failed };
}
