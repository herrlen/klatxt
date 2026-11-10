import { revokeConnection } from "@/lib/connect";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

/** Verbundene App trennen – ihr Schlüssel gilt sofort nicht mehr. */
export async function DELETE(_req: Request, { params }: { params: Promise<{ id: string }> }) {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  const { id } = await params;
  const ok = await revokeConnection(user.id, id);
  return ok ? new Response(null, { status: 204 }) : Response.json({ error: { code: "not_found" } }, { status: 404 });
}
