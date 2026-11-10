import { TIER_LABEL } from "@/lib/billing/plans";
import { bearer, connectionForKey } from "@/lib/connect";
import { usage } from "@/lib/gateway";

export const dynamic = "force-dynamic";

/** Kontingent des verbundenen Kontos (für die Anzeige in der App) */
export async function GET(req: Request) {
  const conn = await connectionForKey(bearer(req));
  if (!conn) return Response.json({ error: { code: "invalid_key", message: "Schlüssel ungültig oder Verbindung getrennt." } }, { status: 401 });
  try {
    const u = await usage(conn.userId);
    return Response.json(
      {
        tier: u.tier,
        tier_label: TIER_LABEL[u.tier ?? "free"] ?? u.tier,
        period_end: u.period_end,
        used: u.used,
        budget: u.budget,
        remaining: u.remaining,
        models: (u.tasks ?? ["fast"]).filter((t) => ["fast", "assistant", "german", "quality"].includes(t)),
        label: conn.label,
      },
      { headers: { "cache-control": "no-store" } },
    );
  } catch {
    return Response.json({ error: { code: "gateway_unreachable", message: "Klatxt ist gerade nicht erreichbar." } }, { status: 502 });
  }
}
