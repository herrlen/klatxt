import { z } from "zod";
import { deleteConversation, getConversation, updateConversation } from "@/lib/conversations";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

const unauthorized = () => Response.json({ error: { code: "unauthorized" } }, { status: 401 });
const notFound = () => Response.json({ error: { code: "not_found" } }, { status: 404 });

export async function DELETE(_req: Request, ctx: { params: Promise<{ id: string }> }) {
  const user = await currentUser();
  if (!user) return unauthorized();
  const { id } = await ctx.params;
  return (await deleteConversation(user.id, id)) ? new Response(null, { status: 204 }) : notFound();
}

const patch = z.object({ retentionDays: z.union([z.literal(7), z.literal(30), z.null()]) });

/** Löschfrist einer Unterhaltung ändern. */
export async function PATCH(req: Request, ctx: { params: Promise<{ id: string }> }) {
  const user = await currentUser();
  if (!user) return unauthorized();
  const { id } = await ctx.params;
  const parsed = patch.safeParse(await req.json().catch(() => null));
  if (!parsed.success) return Response.json({ error: { code: "invalid_request" } }, { status: 400 });
  if (!(await getConversation(user.id, id))) return notFound();
  await updateConversation(id, { retentionDays: parsed.data.retentionDays });
  return Response.json({ retentionDays: parsed.data.retentionDays });
}
