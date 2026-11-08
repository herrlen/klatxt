import { z } from "zod";
import { MAX_INSTRUCTIONS } from "@/lib/project-context";
import { deleteProject, getProject, updateProject } from "@/lib/projects";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

type Ctx = { params: Promise<{ id: string }> };
const unauthorized = () => Response.json({ error: { code: "unauthorized" } }, { status: 401 });
const notFound = () => Response.json({ error: { code: "not_found" } }, { status: 404 });

const patch = z
  .object({
    name: z.string().trim().min(1).max(120).optional(),
    instructions: z.string().max(MAX_INSTRUCTIONS).optional(),
  })
  .refine((v) => v.name !== undefined || v.instructions !== undefined);

export async function PATCH(req: Request, ctx: Ctx) {
  const user = await currentUser();
  if (!user) return unauthorized();
  const { id } = await ctx.params;
  if (!(await getProject(user.id, id))) return notFound();
  const parsed = patch.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return Response.json(
      { error: { code: "invalid_request", message: `Name 1–120 Zeichen, Anweisungen höchstens ${MAX_INSTRUCTIONS} Zeichen.` } },
      { status: 400 },
    );
  }
  await updateProject(id, parsed.data);
  return Response.json(parsed.data);
}

/** Löscht Projekt und Dateien. Chats des Projekts bleiben erhalten, ohne Projekt. */
export async function DELETE(_req: Request, ctx: Ctx) {
  const user = await currentUser();
  if (!user) return unauthorized();
  const { id } = await ctx.params;
  return (await deleteProject(user.id, id)) ? new Response(null, { status: 204 }) : notFound();
}
