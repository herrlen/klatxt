import { confirmCancellation } from "@/lib/billing/cancellation";

export const dynamic = "force-dynamic";

/** POST – Kündigung über den Link aus der Eingangsmail bestätigen (Token im Body, nicht in der Adresse). */
export async function POST(req: Request) {
  const body = (await req.json().catch(() => null)) as { token?: unknown } | null;
  const token = typeof body?.token === "string" ? body.token : "";
  try {
    const r = await confirmCancellation(token);
    if (!r.ok) return Response.json({ error: { message: r.message } }, { status: 410 });
    return Response.json({ confirmed: true, endsAt: r.endsAt?.toISOString() ?? null });
  } catch (err) {
    console.error(JSON.stringify({ event: "billing.cancel_confirm_failed", error: (err as Error).name }));
    return Response.json(
      { error: { message: "Die Bestätigung hat gerade nicht geklappt. Bitte versuch es gleich noch einmal oder schreib an hello@klatxt.de." } },
      { status: 500 },
    );
  }
}
