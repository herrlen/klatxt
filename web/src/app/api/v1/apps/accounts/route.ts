import { z } from "zod";
import { accountAppSettings, ensureAccount } from "@/lib/app-accounts";
import { isAccountApp } from "@/lib/app-accounts-rules";
import { bearer } from "@/lib/connect";
import { sameSecret } from "@/lib/connect-rules";

export const dynamic = "force-dynamic";

const body = z.object({
  app: z.string(),
  external_id: z.string().min(1).max(64),
  email: z.email().max(254),
  name: z.string().max(200).nullish(),
  email_verified: z.boolean(),
});
const err = (status: number, code: string, message: string) =>
  Response.json({ error: { code, message } }, { status, headers: { "cache-control": "no-store" } });

/**
 * Server zu Server (Variante C): Die App (emuchat) fragt mit ihrem Geheimnis nach dem Klatxt-Konto zu einer
 * Person. Gibt es eins mit derselben bestätigten Adresse, wird es verknüpft, sonst angelegt.
 * 409 `email_unverified`: Adresse auf einer Seite unbestätigt – kein Abgleich.
 */
export async function POST(req: Request) {
  const parsed = body.safeParse(await req.json().catch(() => null));
  if (!parsed.success || !isAccountApp(parsed.data.app)) return err(400, "invalid_request", "Ungültige Anfrage.");
  const { app, external_id, email, name, email_verified } = parsed.data;
  if (!sameSecret(bearer(req), accountAppSettings(app).secret)) return err(401, "invalid_client", "App nicht bekannt.");
  const r = await ensureAccount({ app, externalId: external_id, email, name, emailVerified: email_verified });
  if (!r.ok) {
    console.log(JSON.stringify({ event: "app_account.refused", app, reason: r.reason }));
    return err(409, "email_unverified", "Die E-Mail-Adresse ist nicht bestätigt.");
  }
  console.log(JSON.stringify({ event: "app_account.ensured", app, created: r.created }));
  return Response.json({ account_id: r.accountId, created: r.created }, { headers: { "cache-control": "no-store" } });
}
