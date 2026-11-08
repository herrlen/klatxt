import { deleteFile, getProject } from "@/lib/projects";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

export async function DELETE(_req: Request, ctx: { params: Promise<{ id: string; fileId: string }> }) {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  const { id, fileId } = await ctx.params;
  if (!(await getProject(user.id, id))) return Response.json({ error: { code: "not_found" } }, { status: 404 });
  return (await deleteFile(id, fileId))
    ? new Response(null, { status: 204 })
    : Response.json({ error: { code: "not_found" } }, { status: 404 });
}
