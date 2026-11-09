// Stündlicher Abgleich der Abos (läuft im Startcode, daher ohne server-only-Module):
// 1. gekündigte Abos nach Ablauf des bezahlten Zeitraums beenden → Free
// 2. abgebrochene Checkouts (pending > 24 h) aufräumen
// 3. laufende Abos: Tarif im Gateway erneut setzen (falls ein Aufruf gescheitert war)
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

export async function billingSweep(sql: postgres.Sql, g: Gateway, now = new Date()) {
  const ended = await sql<{ id: string; userId: string }[]>`
    update billing_subscription set status = 'ended', "endedAt" = ${now}, "updatedAt" = ${now}
    where status = 'canceled' and "periodEnd" <= ${now}
    returning id, "userId"`;
  for (const s of ended) await gateway(g, "DELETE", s.userId);

  const stale = await sql`
    update billing_subscription set status = 'ended', "endedAt" = ${now}, "updatedAt" = ${now}
    where status = 'pending' and "createdAt" < ${new Date(now.getTime() - 24 * 3600_000)}`;

  const active = await sql<{ userId: string; plan: string; periodStart: Date | null }[]>`
    select "userId", plan, "periodStart" from billing_subscription
    where status in ('active', 'canceled') and "periodEnd" > ${now}`;
  for (const s of active) {
    await gateway(g, "PUT", s.userId, s.periodStart ? { tier: s.plan, anchor: s.periodStart.toISOString() } : { tier: s.plan });
  }
  return { ended: ended.length, stale: stale.count, reconciled: active.length };
}
