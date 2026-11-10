import { deleteBillingProfile, saveBillingProfile } from "@/lib/billing/profile";
import { profileSchema } from "@/lib/billing/profile-rules";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

/** Firmendaten für Rechnungen speichern (freiwillig) */
export async function PUT(req: Request) {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  const parsed = profileSchema.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    const message = parsed.error.issues[0]?.message ?? "Bitte prüfe deine Angaben.";
    return Response.json({ error: { code: "invalid_request", message } }, { status: 400 });
  }
  await saveBillingProfile(user.id, parsed.data);
  return Response.json(parsed.data);
}

/** Zurück zu „privat“: Firmendaten löschen (bestehende Rechnungen bleiben unverändert) */
export async function DELETE() {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  await deleteBillingProfile(user.id);
  return new Response(null, { status: 204 });
}
