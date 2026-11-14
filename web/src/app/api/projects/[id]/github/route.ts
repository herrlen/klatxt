import { after } from "next/server";
import { z } from "zod";
import { isPaidTier } from "@/lib/billing/plans";
import { usage } from "@/lib/gateway";
import { GithubError, importRepo, unlinkRepo } from "@/lib/github";
import { parseRepo } from "@/lib/github-rules";
import { embedMissing, getProject } from "@/lib/projects";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";
export const maxDuration = 180;

type Ctx = { params: Promise<{ id: string }> };
const fail = (status: number, code: string, message: string) => Response.json({ error: { code, message } }, { status });

const body = z.object({
  /** „owner/name“ oder github.com-Adresse; leer = verknüpftes Repo neu einlesen */
  repo: z.string().max(300).optional(),
  branch: z.string().max(200).optional(),
});

/** Repo verknüpfen bzw. neu einlesen: Code geht als durchsuchbare Projektdatei mit (ab Pro). */
export async function POST(req: Request, ctx: Ctx) {
  const user = await currentUser();
  if (!user) return fail(401, "unauthorized", "Bitte melde dich an.");
  const { id } = await ctx.params;
  const p = await getProject(user.id, id);
  if (!p) return fail(404, "not_found", "Dieses Projekt gibt es nicht.");
  const tier = await usage(user.id)
    .then((u) => u.tier)
    .catch(() => null);
  if (!isPaidTier(tier)) return fail(403, "tier", "Code aus GitHub im Projekt gibt es ab Klatxt Pro – wie Dateien.");
  const parsed = body.safeParse(await req.json().catch(() => ({})));
  if (!parsed.success) return fail(400, "invalid_request", "Ungültige Angaben.");
  const repo = parsed.data.repo ? parseRepo(parsed.data.repo) : p.githubRepo;
  if (!repo) return fail(400, "invalid_repo", "Bitte gib das Repo als „besitzer/name“ oder als GitHub-Adresse an.");
  const branch = parsed.data.branch?.trim() || (repo === p.githubRepo ? p.githubBranch : null);
  try {
    const result = await importRepo(user.id, p.id, repo, branch);
    if (!result.unchanged) after(() => embedMissing(user.id, p.id).catch(() => undefined));
    return Response.json(result);
  } catch (err) {
    if (err instanceof GithubError) return fail(err.status, err.code, err.message);
    console.error(JSON.stringify({ event: "github.import_failed", error: (err as Error).name }));
    return fail(500, "error", "Das Repo konnte nicht eingelesen werden.");
  }
}

/** Repo lösen: der eingelesene Code verschwindet aus dem Projekt. */
export async function DELETE(_req: Request, ctx: Ctx) {
  const user = await currentUser();
  if (!user) return fail(401, "unauthorized", "Bitte melde dich an.");
  const { id } = await ctx.params;
  const p = await getProject(user.id, id);
  if (!p) return fail(404, "not_found", "Dieses Projekt gibt es nicht.");
  await unlinkRepo(p.id);
  return new Response(null, { status: 204 });
}
