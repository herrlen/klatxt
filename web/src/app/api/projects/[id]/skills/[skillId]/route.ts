import { z } from "zod";
import { MAX_SKILL_CHARS } from "@/lib/project-context";
import { deleteSkill, getProject, setSkillEnabled, updateSkillText } from "@/lib/projects";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

type Ctx = { params: Promise<{ id: string; skillId: string }> };
const err = (status: number, code: string, message?: string, extra?: object) =>
  Response.json({ error: { code, message, ...extra } }, { status });

const patch = z.union([
  // Inhalt ändern → neuer Schnelltest
  z
    .object({
      name: z.string().trim().min(1).max(80).optional(),
      description: z.string().trim().max(300).optional(),
      content: z.string().trim().min(1).max(MAX_SKILL_CHARS).optional(),
    })
    .strict()
    .refine((v) => Object.values(v).some((x) => x !== undefined)),
  // An-/ausschalten; bei Gelb/Rot nur mit ausdrücklicher Bestätigung der Hinweise
  z.object({ enabled: z.boolean(), bestaetigt: z.boolean().optional() }).strict(),
]);

export async function PATCH(req: Request, ctx: Ctx) {
  const user = await currentUser();
  if (!user) return err(401, "unauthorized", "Bitte melde dich an.");
  const { id, skillId } = await ctx.params;
  if (!(await getProject(user.id, id))) return err(404, "not_found");
  const parsed = patch.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return err(400, "invalid_request", `Name bis 80 Zeichen, Anweisung 1–${MAX_SKILL_CHARS} Zeichen.`);
  }
  const data = parsed.data;
  if ("enabled" in data) {
    const r = await setSkillEnabled(user.id, id, skillId, data.enabled, data.bestaetigt === true);
    return r.ok ? Response.json({ enabled: data.enabled }) : err(r.status, r.code, r.message, { pruefung: r.pruefung });
  }
  const r = await updateSkillText(user.id, id, skillId, data);
  return r ? Response.json(r) : err(404, "not_found");
}

export async function DELETE(_req: Request, ctx: Ctx) {
  const user = await currentUser();
  if (!user) return err(401, "unauthorized", "Bitte melde dich an.");
  const { id, skillId } = await ctx.params;
  if (!(await getProject(user.id, id))) return err(404, "not_found");
  return (await deleteSkill(user.id, id, skillId)) ? new Response(null, { status: 204 }) : err(404, "not_found");
}
