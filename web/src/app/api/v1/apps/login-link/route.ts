import { z } from "zod";
import { accountAppSettings, issueLoginLink } from "@/lib/app-accounts";
import { isAccountApp } from "@/lib/app-accounts-rules";
import { bearer, sameSecret } from "@/lib/connect-rules";

export const dynamic = "force-dynamic";

const body = z.object({ app: z.string(), account_id: z.string().min(1).max(36), next: z.string().max(200).nullish() });
const err = (status: number, code: string, message: string) =>
  Response.json({ error: { code, message } }, { status, headers: { "cache-control": "no-store" } });

/**
 * Server zu Server: Einmal-Anmeldelink (5 Minuten) für ein Konto, das die App verknüpft hat – z. B. für
 * „Tarif wählen“ in emuchat. Ziel nur /tarife oder /konto.
 */
export async function POST(req: Request) {
  const parsed = body.safeParse(await req.json().catch(() => null));
  if (!parsed.success || !isAccountApp(parsed.data.app)) return err(400, "invalid_request", "Ungültige Anfrage.");
  const { app, account_id, next } = parsed.data;
  if (!sameSecret(bearer(req), accountAppSettings(app).secret)) return err(401, "invalid_client", "App nicht bekannt.");
  const url = await issueLoginLink(app, account_id, next);
  if (!url) return err(404, "unknown_account", "Das Konto ist mit dieser App nicht verknüpft.");
  if (url === "banned") return err(403, "account_banned", "Dieses Klatxt-Konto ist gesperrt.");
  return Response.json({ url }, { headers: { "cache-control": "no-store" } });
}
