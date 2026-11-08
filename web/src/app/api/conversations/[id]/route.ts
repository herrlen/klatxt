import { deleteConversation } from "@/lib/conversations";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

export async function DELETE(_req: Request, ctx: { params: Promise<{ id: string }> }) {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  const { id } = await ctx.params;
  const ok = await deleteConversation(user.id, id);
  return ok ? new Response(null, { status: 204 }) : Response.json({ error: { code: "not_found" } }, { status: 404 });
}
