import { verifyAltcha } from "@/lib/altcha";
import { receiveReport } from "@/lib/dsa";
import { DSA_INBOX, dsaReportSchema } from "@/lib/dsa-rules";
import { RateLimiter } from "@/lib/rate-limit";

export const dynamic = "force-dynamic";

// Bremse gegen Skripte: 10 Meldungen je Stunde und IP, zusätzlich Captcha (ALTCHA, selbst gehostet)
const limiter = new RateLimiter([{ limit: 10, ms: 3_600_000 }]);

/** POST – Meldung rechtswidriger Inhalte nach Art. 16 DSA, ohne Anmeldung. */
export async function POST(req: Request) {
  const ip = (req.headers.get("x-forwarded-for")?.split(",")[0] ?? req.headers.get("x-real-ip") ?? "").trim();
  if (ip && !limiter.take(ip)) {
    return Response.json({ error: { message: `Zu viele Meldungen. Bitte versuch es später noch einmal oder schreib an ${DSA_INBOX}.` } }, { status: 429 });
  }
  if (!(await verifyAltcha(req.headers.get("x-captcha-response")))) {
    return Response.json({ error: { message: "Die Prüfung gegen Bots ist fehlgeschlagen. Bitte lade die Seite neu und versuch es noch einmal." } }, { status: 400 });
  }
  const parsed = dsaReportSchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    const fieldErrors: Record<string, string> = {};
    for (const issue of parsed.error.issues) fieldErrors[String(issue.path[0])] ??= issue.message;
    return Response.json({ error: { message: "Bitte prüfe die markierten Felder.", fieldErrors } }, { status: 400 });
  }
  try {
    return Response.json({ received: await receiveReport(parsed.data, ip) });
  } catch (err) {
    console.error(JSON.stringify({ event: "dsa.report_failed", error: (err as Error).name }));
    return Response.json(
      { error: { message: `Die Meldung konnte gerade nicht verschickt werden. Bitte versuch es gleich noch einmal oder schreib an ${DSA_INBOX}.` } },
      { status: 500 },
    );
  }
}
