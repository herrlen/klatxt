import { z } from "zod";
import { changePlan, previewPlanChange } from "@/lib/billing/service";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

const body = z.object({
  plan: z.enum(["pro", "max", "business"]),
  /** nur anzeigen, was der Wechsel kostet bzw. ab wann er gilt */
  preview: z.boolean().optional(),
  /** Hochstufen beginnt sofort: wie beim Buchen ausdrücklich bestätigen (§ 356 Abs. 4 BGB) */
  sofortBeginn: z.boolean().optional(),
});
const fail = (status: number, code: string, message: string) => Response.json({ error: { code, message } }, { status });

/** POST – Tarif wechseln (oder mit preview: true nur die Vorschau). */
export async function POST(req: Request) {
  const user = await currentUser();
  if (!user) return fail(401, "unauthorized", "Bitte melde dich an.");
  const parsed = body.safeParse(await req.json().catch(() => null));
  if (!parsed.success) return fail(400, "invalid_request", "Bitte wähle einen Tarif.");
  const { plan, preview, sofortBeginn } = parsed.data;
  const p = await previewPlanChange(user.id, plan);
  if (p.kind === "error") return fail(p.status, "not_possible", p.message);
  if (preview) return Response.json(p);
  if (p.kind === "upgrade" && sofortBeginn !== true) {
    return fail(400, "consent_required", "Bitte bestätige, dass der neue Tarif sofort beginnen soll.");
  }
  try {
    const r = await changePlan(user.id, plan);
    return r.ok ? Response.json(r) : fail(r.status, "not_possible", r.message);
  } catch (err) {
    console.error(JSON.stringify({ event: "billing.change_failed", error: (err as Error).name, message: (err as Error).message.slice(0, 200) }));
    return fail(502, "provider_error", "Der Zahlungsanbieter ist gerade nicht erreichbar. Bitte versuche es gleich noch einmal.");
  }
}
