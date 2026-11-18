import "server-only";
import { randomUUID } from "node:crypto";
import { and, asc, desc, eq, ilike, or, sql } from "drizzle-orm";
import { db } from "@/db";
import { account, conversation, message, user, userSettings } from "@/db/schema";
import { aiLabel, EXPORT_KENNZEICHNUNG } from "@/lib/ai-label";
import { likePattern, snippetOf } from "@/lib/search";

export type ConversationSummary = {
  id: string;
  title: string | null;
  updatedAt: Date;
  projectId: string | null;
  mode: "chat" | "code";
};
export type StoredMessage = typeof message.$inferSelect;

export async function listConversations(userId: string, limit = 100): Promise<ConversationSummary[]> {
  return db()
    .select({
      id: conversation.id,
      title: conversation.title,
      updatedAt: conversation.updatedAt,
      projectId: conversation.projectId,
      mode: conversation.mode,
    })
    .from(conversation)
    .where(eq(conversation.userId, userId))
    .orderBy(desc(conversation.updatedAt))
    .limit(limit);
}

/** Unterhaltung nur, wenn sie dem Nutzer gehört. */
export async function getConversation(userId: string, id: string) {
  const [c] = await db()
    .select()
    .from(conversation)
    .where(and(eq(conversation.id, id), eq(conversation.userId, userId)))
    .limit(1);
  return c ?? null;
}

export async function getMessages(conversationId: string): Promise<StoredMessage[]> {
  return db()
    .select()
    .from(message)
    .where(eq(message.conversationId, conversationId))
    .orderBy(asc(message.createdAt));
}

export async function createConversation(
  userId: string,
  model: string,
  retentionDays: number | null,
  projectId: string | null = null,
  mode: "chat" | "code" = "chat",
) {
  const [c] = await db()
    .insert(conversation)
    .values({ id: randomUUID(), userId, model, retentionDays, projectId, mode })
    .returning();
  return c!;
}

export async function addMessage(values: Omit<typeof message.$inferInsert, "id" | "createdAt">) {
  const [m] = await db()
    .insert(message)
    .values({ id: randomUUID(), ...values })
    .returning();
  await db()
    .update(conversation)
    .set({ updatedAt: new Date() })
    .where(eq(conversation.id, values.conversationId));
  return m!;
}

export async function updateConversation(
  id: string,
  set: { title?: string; model?: string; retentionDays?: number | null; gegenrede?: boolean },
) {
  await db().update(conversation).set(set).where(eq(conversation.id, id));
}

export async function deleteMessage(id: string) {
  await db().delete(message).where(eq(message.id, id));
}

export async function deleteConversation(userId: string, id: string): Promise<boolean> {
  const rows = await db()
    .delete(conversation)
    .where(and(eq(conversation.id, id), eq(conversation.userId, userId)))
    .returning({ id: conversation.id });
  return rows.length > 0;
}

export type SearchHit = { id: string; title: string | null; mode: "chat" | "code"; snippet: string | null };

/**
 * Suche in Titeln und Nachrichten der eigenen Unterhaltungen. Ein Treffer pro Unterhaltung,
 * neueste zuerst; snippet ist der Ausschnitt rund um den ersten Treffer im Text.
 */
export async function searchConversations(userId: string, q: string, limit = 30): Promise<SearchHit[]> {
  const pattern = likePattern(q);
  const rows = await db()
    .selectDistinctOn([conversation.updatedAt, conversation.id], {
      id: conversation.id,
      title: conversation.title,
      mode: conversation.mode,
      content: message.content,
    })
    .from(conversation)
    .leftJoin(message, and(eq(message.conversationId, conversation.id), ilike(message.content, pattern)))
    .where(
      and(
        eq(conversation.userId, userId),
        or(ilike(conversation.title, pattern), sql`${message.id} is not null`),
      ),
    )
    .orderBy(desc(conversation.updatedAt), conversation.id, asc(message.createdAt))
    .limit(limit);
  return rows.map((r) => ({ id: r.id, title: r.title, mode: r.mode, snippet: r.content ? snippetOf(r.content, q) : null }));
}

// --- Konto ---------------------------------------------------------------------------------------

export async function getSettings(userId: string) {
  const [s] = await db().select().from(userSettings).where(eq(userSettings.userId, userId)).limit(1);
  return { defaultRetentionDays: s?.defaultRetentionDays ?? null };
}

export async function saveSettings(userId: string, defaultRetentionDays: number | null) {
  await db()
    .insert(userSettings)
    .values({ userId, defaultRetentionDays })
    .onConflictDoUpdate({ target: userSettings.userId, set: { defaultRetentionDays, updatedAt: new Date() } });
}

/** Alle Daten eines Kontos für die Selbstauskunft (DSGVO Art. 15/20). */
export async function exportUserData(userId: string) {
  const [u] = await db()
    .select({ name: user.name, email: user.email, createdAt: user.createdAt })
    .from(user)
    .where(eq(user.id, userId));
  const convs = await db()
    .select()
    .from(conversation)
    .where(eq(conversation.userId, userId))
    .orderBy(asc(conversation.createdAt));
  const unterhaltungen = [];
  for (const c of convs) {
    const msgs = await getMessages(c.id);
    unterhaltungen.push({
      titel: c.title,
      bereich: c.mode,
      angelegt: c.createdAt,
      zuletzt: c.updatedAt,
      loeschfrist_tage: c.retentionDays,
      nachrichten: msgs.map((m) => ({
        rolle: m.role === "user" ? "du" : "klatxt",
        ...(m.role === "assistant" ? aiLabel(m.task) : {}),
        text: m.content,
        modell: m.task,
        credits: m.credits,
        status: m.status,
        zeit: m.createdAt,
      })),
    });
  }
  const { exportProjects, exportSkillAudit } = await import("@/lib/projects");
  return {
    exportiert_am: new Date().toISOString(),
    kennzeichnung: EXPORT_KENNZEICHNUNG,
    konto: u ?? null,
    einstellungen: await getSettings(userId),
    firmendaten: await (await import("@/lib/billing/profile")).getBillingProfile(userId),
    verknuepfte_apps: await (await import("@/lib/app-accounts")).listAppAccounts(userId),
    github: await (await import("@/lib/github")).getConnection(userId).then((c) => (c ? { konto: c.login, berechtigung: c.scope, verbunden: c.createdAt } : null)),
    projekte: await exportProjects(userId),
    skill_protokoll: await exportSkillAudit(userId),
    gedaechtnis: await (await import("@/lib/memories")).exportMemories(userId),
    unterhaltungen,
  };
}

export async function passwordHashOf(userId: string): Promise<string | null> {
  const [a] = await db()
    .select({ password: account.password })
    .from(account)
    .where(and(eq(account.userId, userId), eq(account.providerId, "credential")))
    .limit(1);
  return a?.password ?? null;
}

/** Löscht das Konto samt Sitzungen, Unterhaltungen, Nachrichten und Einstellungen (Cascade). */
export async function deleteUser(userId: string) {
  await db().delete(user).where(eq(user.id, userId));
}
