import "server-only";
import { getSettings, listConversations } from "@/lib/conversations";
import { usage, type Usage } from "@/lib/gateway";
import { requireUser } from "@/lib/session";

/** Was jede Chat-Seite braucht: Nutzer, Verlauf in der Seitenleiste, Kontingent. */
export async function loadShell() {
  const user = await requireUser();
  const [conversations, quota, settings] = await Promise.all([
    listConversations(user.id),
    usage(user.id).catch((): Usage | null => null),
    getSettings(user.id),
  ]);
  return {
    userId: user.id,
    user: { name: user.name, email: user.email },
    conversations: conversations.map((c) => ({ id: c.id, title: c.title })),
    usage: quota,
    defaultRetention: settings.defaultRetentionDays,
  };
}
