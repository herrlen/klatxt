import "server-only";
import { getSettings, listConversations } from "@/lib/conversations";
import { env } from "@/lib/env";
import { countMemories, memoryEnabled } from "@/lib/memories";
import { usage, type Usage } from "@/lib/gateway";
import { getConnection, githubOAuthEnabled } from "@/lib/github";
import { listProjects } from "@/lib/projects";
import { requireUser } from "@/lib/session";

/** Was jede Chat-Seite braucht: Nutzer, Verlauf in der Seitenleiste, Kontingent. */
export async function loadShell() {
  const user = await requireUser();
  const [conversations, quota, settings, projects, memOn, memCount, gh] = await Promise.all([
    listConversations(user.id),
    usage(user.id).catch((): Usage | null => null),
    getSettings(user.id),
    listProjects(user.id),
    memoryEnabled(user.id),
    countMemories(user.id),
    getConnection(user.id).catch(() => null),
  ]);
  return {
    userId: user.id,
    user: { name: user.name, email: user.email },
    conversations: conversations.map((c) => ({ id: c.id, title: c.title, mode: c.mode })),
    usage: quota,
    defaultRetention: settings.defaultRetentionDays,
    projects,
    legalLive: env().LEGAL_PAGES_LIVE,
    memory: { enabled: memOn, count: memCount },
    github: { enabled: githubOAuthEnabled(), login: gh?.login ?? null },
  };
}
