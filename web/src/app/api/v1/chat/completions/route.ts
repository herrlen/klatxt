import { z } from "zod";
import { bearer, connectionForKey } from "@/lib/connect";
import { chatProxy } from "@/lib/gateway";

export const dynamic = "force-dynamic";

/** Modelle wie im Chat; welche erlaubt sind, entscheidet der Tarif im Gateway. */
const MODELS = ["fast", "assistant", "german", "quality"] as const;

const body = z.object({
  model: z.enum(MODELS),
  messages: z.array(z.looseObject({ role: z.enum(["system", "user", "assistant", "tool"]) })).min(1).max(200),
  tools: z.array(z.looseObject({})).max(64).optional(),
  tool_choice: z.unknown().optional(),
  stream: z.boolean().optional(),
  temperature: z.number().min(0).max(2).optional(),
  top_p: z.number().min(0).max(1).optional(),
  max_tokens: z.number().int().positive().max(32_000).optional(),
  stop: z.union([z.string(), z.array(z.string()).max(4)]).optional(),
  response_format: z.looseObject({}).optional(),
});
const err = (status: number, code: string, message: string) => Response.json({ error: { code, message } }, { status });

/**
 * OpenAI-kompatibler Chat für verbundene Apps. Zählt gegen den Tarif des Kontos, das die App verbunden hat.
 * Klatxt speichert keine Inhalte; das Gateway protokolliert nur Metadaten.
 */
export async function POST(req: Request) {
  const conn = await connectionForKey(bearer(req));
  if (!conn) return err(401, "invalid_key", "Schlüssel ungültig oder Verbindung getrennt. Bitte in der App neu mit Klatxt verbinden.");
  const parsed = body.safeParse(await req.json().catch(() => null));
  if (!parsed.success) return err(400, "invalid_request", parsed.error.issues[0]?.message ?? "Ungültige Anfrage.");
  const { model, ...rest } = parsed.data;
  let res: Response;
  try {
    res = await chatProxy(conn.userId, { ...rest, task: model, priority: "high" }, AbortSignal.any([req.signal, AbortSignal.timeout(180_000)]));
  } catch {
    return err(502, "gateway_unreachable", "Klatxt ist gerade nicht erreichbar. Bitte versuche es gleich noch einmal.");
  }
  console.log(JSON.stringify({ event: "connect.chat", app: conn.app, model, status: res.status }));
  const headers = new Headers({ "content-type": res.headers.get("content-type") ?? "application/json", "cache-control": "no-store" });
  const blocked = res.headers.get("x-gateway-blocked");
  if (blocked) headers.set("x-klatxt-blocked", blocked);
  return new Response(res.body, { status: res.status, headers });
}
