import { z } from "zod";
import { appSettings, redeemCode } from "@/lib/connect";
import { isConnectApp, sameSecret } from "@/lib/connect-rules";

export const dynamic = "force-dynamic";

const body = z.object({ app: z.string(), code: z.string().min(20).max(100), client_secret: z.string().max(200) });
const err = (status: number, code: string, message: string) => Response.json({ error: { code, message } }, { status });

/** Server zu Server: Einmal-Code gegen den Zugangsschlüssel tauschen (wie OAuth „authorization_code“). */
export async function POST(req: Request) {
  const parsed = body.safeParse(await req.json().catch(() => null));
  if (!parsed.success || !isConnectApp(parsed.data.app)) return err(400, "invalid_request", "Ungültige Anfrage.");
  const { app, code, client_secret } = parsed.data;
  if (!sameSecret(client_secret, appSettings(app).secret)) return err(401, "invalid_client", "App nicht bekannt.");
  const r = await redeemCode(app, code);
  if (!r) return err(400, "invalid_grant", "Der Code ist ungültig, abgelaufen oder schon eingelöst.");
  console.log(JSON.stringify({ event: "connect.redeemed", app }));
  return Response.json({ access_token: r.key, token_type: "Bearer", label: r.label }, { headers: { "cache-control": "no-store" } });
}
