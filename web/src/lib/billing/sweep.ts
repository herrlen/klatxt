// Stündlicher Abgleich der Abos (läuft im Startcode, daher ohne server-only-Module):
// 1. gekündigte Abos nach Ablauf des bezahlten Zeitraums beenden → Free
// 2. abgebrochene Checkouts (pending > 24 h) aufräumen
// 3. laufende Abos: Tarif im Gateway erneut setzen (falls ein Aufruf gescheitert war)
// 4. kürzlich beendete Abos: Tarif im Gateway erneut entfernen (falls ein Aufruf gescheitert war)
// Ein gescheiterter Gateway-Aufruf hält die übrigen nicht auf; der nächste Lauf holt ihn nach.
import type postgres from "postgres";

type Gateway = { url: string; token: string };

async function gateway(g: Gateway, method: "PUT" | "DELETE", tenant: string, body?: object) {
  const res = await fetch(new URL(`/v1/tenants/${encodeURIComponent(tenant)}/tier`, g.url), {
    method,
    headers: { authorization: `Bearer ${g.token}`, ...(body ? { "content-type": "application/json" } : {}) },
    body: body ? JSON.stringify(body) : undefined,
    signal: AbortSignal.timeout(10_000),
  });
  if (!res.ok && !(method === "DELETE" && res.status === 404)) throw new Error(`gateway ${res.status}`);
}

export async function billingSweep(sql: postgres.Sql, g: Gateway, at = new Date()) {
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
    select "userId", plan, "periodStart" from billing_subscription
    where status in ('active', 'canceled') and "periodEnd" > ${now}`;
  for (const s of active) {
    const anchor = s.periodStart ? new Date(s.periodStart).toISOString() : null;
    await attempt(gateway(g, "PUT", s.userId, anchor ? { tier: s.plan, anchor } : { tier: s.plan }));
  }

  // Beendete Abos der letzten zwei Tage ohne laufendes Abo daneben: Tarif entfernen. Der Aufruf direkt
  // beim Beenden kann gescheitert sein – dann bliebe der bezahlte Tarif sonst für immer stehen.
  // Nur Abos, die einmal aktiv waren (periodEnd gesetzt), keine abgebrochenen Checkouts.
  const gone = await sql<{ userId: string }[]>`
    select distinct e."userId" from billing_subscription e
    where e.status in ('ended', 'failed') and e."periodEnd" is not null and e."endedAt" > ${twoDaysAgo}
      and not exists (
        select 1 from billing_subscription l
        where l."userId" = e."userId" and l.status in ('active', 'canceled') and l."periodEnd" > ${now})`;
  for (const s of gone) await attempt(gateway(g, "DELETE", s.userId));
  return { ended: ended.length, stale: stale.count, reconciled: active.length, removed: gone.length, failed };
}
