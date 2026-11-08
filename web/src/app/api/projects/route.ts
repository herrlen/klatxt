import { z } from "zod";
import { MAX_INSTRUCTIONS } from "@/lib/project-context";
import { createProject, listProjects } from "@/lib/projects";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

const unauthorized = () => Response.json({ error: { code: "unauthorized" } }, { status: 401 });

export async function GET() {
  const user = await currentUser();
  if (!user) return unauthorized();
  return Response.json(await listProjects(user.id));
}

const body = z.object({
  name: z.string().trim().min(1).max(120).default("Neues Projekt"),
  instructions: z.string().max(MAX_INSTRUCTIONS).default(""),
});

export async function POST(req: Request) {
  const user = await currentUser();
  if (!user) return unauthorized();
  if ((await listProjects(user.id)).length >= 100) {
    return Response.json({ error: { code: "limit", message: "Mehr als 100 Projekte gehen nicht." } }, { status: 400 });
  }
  const parsed = body.safeParse((await req.json().catch(() => ({}))) ?? {});
  if (!parsed.success) return Response.json({ error: { code: "invalid_request" } }, { status: 400 });
  const p = await createProject(user.id, parsed.data.name, parsed.data.instructions);
  return Response.json({ id: p.id, name: p.name }, { status: 201 });
}
