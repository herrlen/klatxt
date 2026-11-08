import { getProject, recheckSkill } from "@/lib/projects";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

/** POST – Schnelltest erneut ausführen; Ergebnis kommt ins Protokoll. */
export async function POST(_req: Request, ctx: { params: Promise<{ id: string; skillId: string }> }) {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  const { id, skillId } = await ctx.params;
  if (!(await getProject(user.id, id))) return Response.json({ error: { code: "not_found" } }, { status: 404 });
  const r = await recheckSkill(user.id, id, skillId);
  return r ? Response.json(r) : Response.json({ error: { code: "not_found" } }, { status: 404 });
}
