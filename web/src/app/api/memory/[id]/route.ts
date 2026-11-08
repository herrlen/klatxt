import { z } from "zod";
import { deleteMemory, updateMemory } from "@/lib/memories";
import { MEMORY_MAX_CHARS } from "@/lib/memory-rules";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

type Ctx = { params: Promise<{ id: string }> };
const err = (status: number, code: string, message?: string, extra?: object) =>
  Response.json({ error: { code, message, ...extra } }, { status });

export async function PATCH(req: Request, ctx: Ctx) {
  const user = await currentUser();
  if (!user) return err(401, "unauthorized", "Bitte melde dich an.");
  const { id } = await ctx.params;
  const parsed = z.object({ text: z.string().max(MEMORY_MAX_CHARS * 4) }).safeParse(await req.json().catch(() => null));
  if (!parsed.success) return err(400, "invalid_request");
  const r = await updateMemory(user.id, id, parsed.data.text);
  return r.ok ? Response.json(r) : err(r.status, r.code, r.message, { pruefung: r.pruefung });
}

export async function DELETE(_req: Request, ctx: Ctx) {
  const user = await currentUser();
  if (!user) return err(401, "unauthorized", "Bitte melde dich an.");
  const { id } = await ctx.params;
  return (await deleteMemory(user.id, id)) ? new Response(null, { status: 204 }) : err(404, "not_found");
}
