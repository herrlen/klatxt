import { processPayment } from "@/lib/billing/service";

export const dynamic = "force-dynamic";

/**
 * POST – Webhook des Zahlungsanbieters (Mollie: Formularfeld id=tr_…). Der Webhook enthält nur die
 * ID; den Status holt processPayment selbst beim Anbieter. Gefälschte Aufrufe bewirken daher nichts.
 * 200 = verarbeitet oder unbekannt; 500 = später erneut versuchen (Mollie wiederholt).
 */
export async function POST(req: Request) {
  const form = await req.formData().catch(() => null);
  const id = String(form?.get("id") ?? "");
  if (!/^tr_[A-Za-z0-9]{4,40}$/.test(id)) return new Response("ok");
  try {
    await processPayment(id);
    return new Response("ok");
  } catch (err) {
    console.error(JSON.stringify({ event: "billing.webhook_failed", error: (err as Error).message.slice(0, 200) }));
    return new Response("retry", { status: 500 });
  }
}
