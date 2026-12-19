import { verifyAltcha } from "@/lib/altcha";
import { cancellationSchema } from "@/lib/billing/cancellation-rules";
import { receiveCancellation } from "@/lib/billing/cancellation";
import { RateLimiter } from "@/lib/rate-limit";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

// Bremse gegen Skripte: 10 Kündigungen je Stunde und IP, zusätzlich Captcha (ALTCHA, selbst gehostet,
// für Menschen unsichtbar) – das Formular verschickt Mails und darf kein Massenversender werden.
const limiter = new RateLimiter([{ limit: 10, ms: 3_600_000 }]);

/** POST – Kündigung ohne Anmeldung (§ 312k BGB). Ein laufendes Abo endet erst nach dem Bestätigungslink. */
export async function POST(req: Request) {
  const ip = (req.headers.get("x-forwarded-for")?.split(",")[0] ?? req.headers.get("x-real-ip") ?? "").trim();
  if (ip && !limiter.take(ip)) {
    return Response.json({ error: { message: "Zu viele Versuche. Bitte versuche es später noch einmal oder schreib an hello@klatxt.de." } }, { status: 429 });
  }
  if (!(await verifyAltcha(req.headers.get("x-captcha-response")))) {
    return Response.json(
      { error: { message: "Die Prüfung gegen Bots ist fehlgeschlagen. Bitte lade die Seite neu und versuch es noch einmal – oder schreib an hello@klatxt.de." } },
      { status: 400 },
    );
  }
  const parsed = cancellationSchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    const fieldErrors: Record<string, string> = {};
    for (const issue of parsed.error.issues) fieldErrors[String(issue.path[0])] ??= issue.message;
    return Response.json({ error: { message: "Bitte prüfe die markierten Felder.", fieldErrors } }, { status: 400 });
  }
  try {
    // Sofort kündigen nur mit Sitzung derselben, bestätigten Adresse – sonst per Link aus der Mail
    const user = await currentUser().catch(() => null);
    const sessionEmail = user?.emailVerified ? user.email : null;
    return Response.json({ received: await receiveCancellation(parsed.data, sessionEmail) });
  } catch (err) {
    console.error(JSON.stringify({ event: "billing.cancel_request_failed", error: (err as Error).name }));
    return Response.json(
      { error: { message: "Die Kündigung konnte gerade nicht gespeichert werden. Bitte versuch es gleich noch einmal oder schreib an hello@klatxt.de." } },
      { status: 500 },
    );
  }
}
