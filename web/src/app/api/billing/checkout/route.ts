import { z } from "zod";
import { startCheckout } from "@/lib/billing/service";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

const body = z.object({
  plan: z.enum(["pro", "max", "business"]),
  interval: z.enum(["month", "year"]),
  /** Ausdrücklicher Wunsch nach sofortigem Beginn (Widerrufsrecht, § 356 Abs. 4 BGB) */
  sofortBeginn: z.literal(true),
});

/** POST – Buchung starten; Antwort: Checkout-Adresse beim Zahlungsanbieter. */
export async function POST(req: Request) {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized", message: "Bitte melde dich an." } }, { status: 401 });
  const parsed = body.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return Response.json(
      { error: { code: "invalid_request", message: "Bitte wähle einen Tarif und bestätige den sofortigen Beginn." } },
      { status: 400 },
    );
  }
  try {
    const r = await startCheckout(user, parsed.data.plan, parsed.data.interval);
    return r.ok
      ? Response.json({ checkoutUrl: r.checkoutUrl })
      : Response.json({ error: { code: r.code, message: r.message } }, { status: r.status });
  } catch (err) {
    console.error(JSON.stringify({ event: "billing.checkout_failed", error: (err as Error).message.slice(0, 200) }));
    return Response.json(
      { error: { code: "provider_error", message: "Der Zahlungsanbieter ist gerade nicht erreichbar. Bitte versuche es gleich noch einmal." } },
      { status: 502 },
    );
  }
}
