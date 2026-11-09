import { cancelSubscription } from "@/lib/billing/service";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

/** POST – Abo kündigen (§ 312k BGB), wirksam zum Ende des bezahlten Zeitraums. */
export async function POST() {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized", message: "Bitte melde dich an." } }, { status: 401 });
  try {
    const r = await cancelSubscription(user.id);
    return r.ok
      ? Response.json({ endsAt: r.endsAt.toISOString() })
      : Response.json({ error: { code: "no_subscription", message: r.message } }, { status: 409 });
  } catch (err) {
    console.error(JSON.stringify({ event: "billing.cancel_failed", error: (err as Error).message.slice(0, 200) }));
    return Response.json(
      { error: { code: "provider_error", message: "Die Kündigung konnte gerade nicht übermittelt werden. Bitte versuche es gleich noch einmal oder schreib uns." } },
      { status: 502 },
    );
  }
}
