import Link from "next/link";
import { notFound } from "next/navigation";
import { Logo } from "@/components/Logo";
import { usage } from "@/lib/gateway";
import { estimateCredits, MAX_FILES, MAX_INSTRUCTIONS, PROJECT_CONTEXT_CHARS } from "@/lib/project-context";
import { getProject, listFiles, projectContext, projectConversations } from "@/lib/projects";
import { requireUser } from "@/lib/session";
import { ProjectPanel } from "./ProjectPanel";

export const dynamic = "force-dynamic";

export default async function ProjectPage({ params }: { params: Promise<{ id: string }> }) {
  const user = await requireUser();
  const { id } = await params;
  const p = await getProject(user.id, id);
  if (!p) notFound();
  const [files, ctx, chats, tier] = await Promise.all([
    listFiles(p.id),
    projectContext(user.id, p.id),
    projectConversations(user.id, p.id),
    usage(user.id)
      .then((u) => u.tier)
      .catch(() => null),
  ]);
  const usedChars = ctx?.text.length ?? 0;

  return (
    <main className="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-8">
      <header className="flex items-center justify-between">
        <Link href="/" className="flex items-center gap-2 font-semibold">
          <Logo className="size-7" /> Klatxt
        </Link>
        <Link href="/" className="text-sm text-muted underline">
          Zurück zum Chat
        </Link>
      </header>
      <ProjectPanel
        project={{ id: p.id, name: p.name, instructions: p.instructions }}
        files={files.map((f) => ({
          id: f.id,
          name: f.name,
          kind: f.kind,
          bytes: f.bytes,
          chars: f.chars,
          usedChars: ctx?.used.find((u) => u.name === f.name)?.chars ?? 0,
        }))}
        chats={chats.map((c) => ({ id: c.id, title: c.title }))}
        canUpload={tier === "plus" || tier === "pro"}
        creditsPerMessage={estimateCredits(usedChars)}
        truncated={ctx?.truncated ?? false}
        limits={{ files: MAX_FILES, instructions: MAX_INSTRUCTIONS, context: PROJECT_CONTEXT_CHARS }}
      />
    </main>
  );
}
