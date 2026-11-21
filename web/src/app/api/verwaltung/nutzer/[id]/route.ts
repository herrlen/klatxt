import { adminAction } from "@/lib/admin-rules";
import { currentAdmin, runAction } from "@/lib/admin";

export const dynamic = "force-dynamic";

type Ctx = { params: Promise<{ id: string }> };

/** POST – Aktion der Verwaltung für ein Konto (sperren, entsperren, Mails, Tarif). */
export async function POST(req: Request, ctx: Ctx) {
  const admin = await currentAdmin();
  // Ohne Berechtigung wie eine unbekannte Adresse
  if (!admin) return Response.json({ error: { code: "not_found" } }, { status: 404 });
  const { id } = await ctx.params;
  const parsed = adminAction.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return Response.json({ error: { code: "invalid_request", message: parsed.error.issues[0]?.message ?? "Ungültige Angaben." } }, { status: 400 });
  }
  try {
    const r = await runAction(admin, id, parsed.data);
    return r.ok ? Response.json({ message: r.message }) : Response.json({ error: { code: "refused", message: r.message } }, { status: r.status });
  } catch (err) {
    console.error(JSON.stringify({ event: "admin.action_failed", action: parsed.data.action, error: (err as Error).name }));
    return Response.json({ error: { code: "error", message: "Das hat nicht geklappt. Bitte versuch es noch einmal." } }, { status: 500 });
  }
}
