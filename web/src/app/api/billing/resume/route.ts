import { resumeSubscription } from "@/lib/billing/service";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

/** POST – Kündigung zurücknehmen, solange der bezahlte Zeitraum läuft. */
export async function POST() {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized", message: "Bitte melde dich an." } }, { status: 401 });
  try {
    const r = await resumeSubscription(user.id);
    return r.ok
      ? Response.json({ nextPayment: r.nextPayment.toISOString() })
      : Response.json({ error: { code: "not_resumable", message: r.message } }, { status: 409 });
  } catch (err) {
    console.error(JSON.stringify({ event: "billing.resume_failed", error: (err as Error).message.slice(0, 200) }));
    return Response.json(
      { error: { code: "provider_error", message: "Das hat gerade nicht geklappt. Bitte versuch es gleich noch einmal oder schreib uns." } },
      { status: 502 },
    );
  }
}
