import "server-only";
import { listConversations } from "@/lib/conversations";
import { usage, type Usage } from "@/lib/gateway";
import { requireUser } from "@/lib/session";

/** Was jede Chat-Seite braucht: Nutzer, Verlauf in der Seitenleiste, Kontingent. */
export async function loadShell() {
  const user = await requireUser();
  const [conversations, quota] = await Promise.all([
    listConversations(user.id),
    usage(user.id).catch((): Usage | null => null),
  ]);
  return {
    userId: user.id,
    user: { name: user.name, email: user.email },
    conversations: conversations.map((c) => ({ id: c.id, title: c.title })),
    usage: quota,
  };
}
