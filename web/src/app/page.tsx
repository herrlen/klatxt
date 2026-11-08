import { ChatApp } from "@/components/ChatApp";
import { getProject } from "@/lib/projects";
import { loadShell } from "@/lib/shell";

export const dynamic = "force-dynamic";

export default async function Home({ searchParams }: { searchParams: Promise<{ projekt?: string }> }) {
  const shell = await loadShell();
  const { projekt } = await searchParams;
  const p = projekt ? await getProject(shell.userId, projekt) : null;
  return (
    <ChatApp
      key={p ? `new-${p.id}` : "new"}
      {...shell}
      conversation={null}
      messages={[]}
      project={p ? { id: p.id, name: p.name } : null}
    />
  );
}
