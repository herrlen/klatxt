import { notFound } from "next/navigation";
import { ChatApp } from "@/components/ChatApp";
import { getConversation, getMessages } from "@/lib/conversations";
import { isChoice } from "@/lib/models";
import { loadShell } from "@/lib/shell";

export const dynamic = "force-dynamic";

export default async function ConversationPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  const shell = await loadShell();
  const conv = /^[0-9a-f-]{36}$/.test(id) ? await getConversation(shell.userId, id) : null;
  if (!conv) notFound();
  const messages = await getMessages(conv.id);
  return (
    <ChatApp
      key={conv.id}
      {...shell}
      conversation={{
        id: conv.id,
        title: conv.title,
        model: isChoice(conv.model) ? conv.model : "auto",
        retentionDays: conv.retentionDays,
      }}
      messages={messages.map((m) => ({
        id: m.id,
        role: m.role,
        content: m.content,
        task: m.task,
        credits: m.credits,
        status: m.status,
      }))}
    />
  );
}
