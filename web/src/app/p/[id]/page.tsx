import { notFound } from "next/navigation";
import { AppShell } from "@/components/AppShell";
import { loadShell } from "@/lib/shell";
import { usage } from "@/lib/gateway";
import { isPaidTier } from "@/lib/billing/plans";
import {
  estimateCredits,
  MAX_FILES,
  MAX_INSTRUCTIONS,
  MAX_SKILL_CHARS,
  MAX_SKILLS,
  FULL_CONTEXT_FILE_CHARS,
  MAX_PROJECT_CHARS,
  PROJECT_CONTEXT_CHARS,
  SEARCH_BUDGET_CHARS,
} from "@/lib/project-context";
import {
  embeddingProgress,
  getProject,
  listFiles,
  listSkillAudit,
  listSkills,
  projectContext,
  projectConversations,
  refreshSkillChecks,
  skillHash,
} from "@/lib/projects";
import { requireUser } from "@/lib/session";
import { ProjectPanel } from "./ProjectPanel";

export const dynamic = "force-dynamic";

export default async function ProjectPage({ params }: { params: Promise<{ id: string }> }) {
  const user = await requireUser();
  const shell = await loadShell();
  const { id } = await params;
  const p = await getProject(user.id, id);
  if (!p) notFound();
  // Prüfungen nach neuen Regeln oder Änderungen nachholen, bevor angezeigt wird
  await refreshSkillChecks(user.id, p.id);
  const [files, ctx, codeCtx, skills, auditRows, chats, tier] = await Promise.all([
    listFiles(p.id),
    projectContext(user.id, p.id),
    projectContext(user.id, p.id, "code"),
    listSkills(p.id),
    listSkillAudit(user.id, p.id),
    projectConversations(user.id, p.id),
    usage(user.id)
      .then((u) => u.tier)
      .catch(() => null),
  ]);
  // Dateisuche (ab Pro): große Projekte werden pro Frage durchsucht statt gekürzt
  const fileChars = files.reduce((n, f) => n + f.chars, 0);
  const searched = isPaidTier(tier) && fileChars > FULL_CONTEXT_FILE_CHARS;
  const meaning = searched ? await embeddingProgress(p.id) : null;
  const cap = (n: number) => (searched ? Math.min(n, p.instructions.length + SEARCH_BUDGET_CHARS + 2_000) : n);
  const usedChars = cap(ctx?.text.length ?? 0);
  /** Was im Code-Bereich zusätzlich mitgeht: die aktiven Skills */
  const skillChars = Math.max(0, (codeCtx?.text.length ?? 0) - (ctx?.text.length ?? 0));

  return (
    <AppShell user={shell.user} conversations={shell.conversations} projects={shell.projects} legalLive={shell.legalLive} activeProjectId={p.id}>
    <main className="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-8">
      <ProjectPanel
        project={{ id: p.id, name: p.name, instructions: p.instructions }}
        github={shell.github}
        repo={
          p.githubRepo
            ? { repo: p.githubRepo, branch: p.githubBranch, sha: p.githubSha, syncedAt: p.githubSyncedAt?.toISOString() ?? null }
            : null
        }
        files={files.map((f) => ({
          id: f.id,
          name: f.name,
          kind: f.kind,
          bytes: f.bytes,
          chars: f.chars,
          usedChars: ctx?.used.find((u) => u.name === f.name)?.chars ?? 0,
        }))}
        skills={skills.map((s) => ({
          id: s.id,
          name: s.name,
          description: s.description,
          content: s.content,
          enabled: s.enabled,
          pruefung: s.pruefung,
          bestaetigt: s.bestaetigtHash !== null && s.bestaetigtHash === skillHash(s),
        }))}
        audit={auditRows.map((a) => ({ ...a, createdAt: a.createdAt.toISOString() }))}
        chats={chats.map((c) => ({ id: c.id, title: c.title }))}
        canUpload={isPaidTier(tier)}
        creditsPerMessage={estimateCredits(usedChars)}
        codeCreditsPerMessage={estimateCredits(usedChars + skillChars)}
        searched={searched}
        meaning={meaning}
        fileChars={fileChars}
        truncated={ctx?.truncated ?? false}
        limits={{
          files: MAX_FILES,
          instructions: MAX_INSTRUCTIONS,
          context: PROJECT_CONTEXT_CHARS,
          projectChars: MAX_PROJECT_CHARS,
          skills: MAX_SKILLS,
          skillChars: MAX_SKILL_CHARS,
        }}
      />
    </main>
    </AppShell>
  );
}
