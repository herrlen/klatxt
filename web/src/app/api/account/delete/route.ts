import { z } from "zod";
import { cancelBeforeAccountDeletion } from "@/lib/billing/service";
import { deleteUser, passwordHashOf } from "@/lib/conversations";
import { forgetTenant } from "@/lib/gateway";
import { verifyPassword } from "@/lib/password";
import { limiter } from "@/lib/rate-limit";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

const body = z.object({ password: z.string().min(1).max(256) });

/**
 * Konto löschen (DSGVO Art. 17): Passwort bestätigen, dann Konto, Sitzungen, Unterhaltungen,
 * Nachrichten und Einstellungen löschen. Beim Gateway verschwindet die Tarifzuordnung; die
 * Verbrauchszeilen dort tragen nur die zufällige Nutzer-ID und keine Inhalte – nach der Löschung
 * lassen sie sich niemandem mehr zuordnen.
 */
export async function POST(req: Request) {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  const parsed = body.safeParse(await req.json().catch(() => null));
  if (!parsed.success) return Response.json({ error: { code: "invalid_request" } }, { status: 400 });

  // Passwort raten mit einer gestohlenen Sitzung und Speicherlast durch viele Prüfungen begrenzen
  if (!limiter("account-delete", [{ limit: 5, ms: 10 * 60_000 }]).take(user.id)) {
    return Response.json(
      { error: { code: "rate_limited", message: "Zu viele Versuche. Bitte warte ein paar Minuten." } },
      { status: 429 },
    );
  }
  const hash = await passwordHashOf(user.id);
  if (!hash || !(await verifyPassword(hash, parsed.data.password))) {
    return Response.json(
      { error: { code: "wrong_password", message: "Das Passwort stimmt nicht." } },
      { status: 403 },
    );
  }
  // Laufendes Abo zuerst beim Zahlungsanbieter beenden – sonst würde nach der Löschung weiter abgebucht
  try {
    await cancelBeforeAccountDeletion(user.id);
  } catch {
    return Response.json(
      { error: { code: "billing_cancel_failed", message: "Dein Abo konnte gerade nicht gekündigt werden. Bitte versuche es gleich noch einmal." } },
      { status: 502 },
    );
  }
  await deleteUser(user.id);
  await forgetTenant(user.id).catch(() => {
    console.error(JSON.stringify({ event: "account.gateway_forget_failed" }));
  });
  console.log(JSON.stringify({ event: "account.deleted" }));
  return new Response(null, { status: 204 });
}
