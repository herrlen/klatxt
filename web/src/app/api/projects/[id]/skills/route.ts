import { z } from "zod";
import { MAX_SKILL_CHARS, MAX_SKILLS } from "@/lib/project-context";
import { addSkill, countSkills, getProject } from "@/lib/projects";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

const skillInput = z.object({
  name: z.string().trim().min(1).max(80),
  description: z.string().trim().max(300).default(""),
  content: z.string().trim().min(1).max(MAX_SKILL_CHARS),
});

const err = (status: number, code: string, message?: string) =>
  Response.json({ error: { code, message } }, { status });

/** POST /api/projects/:id/skills – Skill anlegen (für Code-Chats des Projekts). */
export async function POST(req: Request, ctx: { params: Promise<{ id: string }> }) {
  const user = await currentUser();
  if (!user) return err(401, "unauthorized", "Bitte melde dich an.");
  const { id } = await ctx.params;
  if (!(await getProject(user.id, id))) return err(404, "not_found", "Dieses Projekt gibt es nicht.");
  const parsed = skillInput.safeParse(await req.json().catch(() => null));
  if (!parsed.success) {
    return err(400, "invalid_request", `Name (bis 80 Zeichen) und Anweisung (bis ${MAX_SKILL_CHARS} Zeichen) sind nötig.`);
  }
  if ((await countSkills(id)) >= MAX_SKILLS) {
    return err(409, "too_many_skills", `Ein Projekt kann höchstens ${MAX_SKILLS} Skills haben.`);
  }
  // Schnelltest läuft beim Anlegen; der Skill bleibt aus, bis die Person ihn aktiviert.
  const s = await addSkill(user.id, id, parsed.data);
  return Response.json(s, { status: 201 });
}
