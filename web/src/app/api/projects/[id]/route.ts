import { z } from "zod";
import { MEMORY_MAX_CHARS, normalizeMemory, pruefeEintrag } from "@/lib/memory-rules";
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
    /** „Merken“ im Projekt-Chat: als neue Zeile an die Anweisungen anhängen */
    appendInstructions: z.string().trim().min(1).max(MEMORY_MAX_CHARS).optional(),
  })
  .refine((v) => v.name !== undefined || v.instructions !== undefined || v.appendInstructions !== undefined);

export async function PATCH(req: Request, ctx: Ctx) {
  const user = await currentUser();
  if (!user) return unauthorized();
  const { id } = await ctx.params;
  const p = await getProject(user.id, id);
  if (!p) return notFound();
  const parsed = patch.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return Response.json(
      { error: { code: "invalid_request", message: `Name 1–120 Zeichen, Anweisungen höchstens ${MAX_INSTRUCTIONS} Zeichen.` } },
      { status: 400 },
    );
  }
  const { appendInstructions, ...set } = parsed.data;
  if (appendInstructions) {
    const line = normalizeMemory(appendInstructions);
    if (pruefeEintrag(line).freigabe === "blockiert") {
      return Response.json(
        { error: { code: "blocked", message: "Das sieht nach einer versteckten Anweisung oder einem Zugangsschlüssel aus und wird nicht übernommen." } },
        { status: 422 },
      );
    }
    const base = (set.instructions ?? p.instructions).trimEnd();
    const next = `${base}${base ? "\n" : ""}- ${line}`;
    if (next.length > MAX_INSTRUCTIONS) {
      return Response.json(
        { error: { code: "too_long", message: `Die Projektanweisungen wären länger als ${MAX_INSTRUCTIONS} Zeichen.` } },
        { status: 400 },
      );
    }
    set.instructions = next;
  }
  await updateProject(id, set);
  return Response.json(set);
}

/** Löscht Projekt und Dateien. Chats des Projekts bleiben erhalten, ohne Projekt. */
export async function DELETE(_req: Request, ctx: Ctx) {
  const user = await currentUser();
  if (!user) return unauthorized();
  const { id } = await ctx.params;
  return (await deleteProject(user.id, id)) ? new Response(null, { status: 204 }) : notFound();
}
