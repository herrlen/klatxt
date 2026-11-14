import { ChatApp } from "@/components/ChatApp";
import { getProject, uiProject } from "@/lib/projects";
import { loadShell } from "@/lib/shell";

export const dynamic = "force-dynamic";

export default async function Home({ searchParams }: { searchParams: Promise<{ projekt?: string; modus?: string }> }) {
  const shell = await loadShell();
  const { projekt, modus } = await searchParams;
  const mode = modus === "code" ? "code" : "chat";
  const p = projekt ? await getProject(shell.userId, projekt) : null;
  return (
    <ChatApp
      key={`new-${mode}-${p?.id ?? ""}`}
      {...shell}
      mode={mode}
      conversation={null}
      messages={[]}
      project={p ? uiProject(p) : null}
    />
  );
}
