import "server-only";
import { randomUUID } from "node:crypto";
import { and, asc, desc, eq } from "drizzle-orm";
import { db } from "@/db";
import { account, conversation, message, user, userSettings } from "@/db/schema";

export type ConversationSummary = { id: string; title: string | null; updatedAt: Date; projectId: string | null };
export type StoredMessage = typeof message.$inferSelect;

export async function listConversations(userId: string, limit = 100): Promise<ConversationSummary[]> {
  return db()
    .select({
      id: conversation.id,
      title: conversation.title,
      updatedAt: conversation.updatedAt,
      projectId: conversation.projectId,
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
) {
  const [c] = await db()
    .insert(conversation)
    .values({ id: randomUUID(), userId, model, retentionDays, projectId })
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
  set: { title?: string; model?: string; retentionDays?: number | null },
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
      angelegt: c.createdAt,
      zuletzt: c.updatedAt,
      loeschfrist_tage: c.retentionDays,
      nachrichten: msgs.map((m) => ({
        rolle: m.role === "user" ? "du" : "klatxt",
        text: m.content,
        modell: m.task,
        credits: m.credits,
        status: m.status,
        zeit: m.createdAt,
      })),
    });
  }
  const { exportProjects } = await import("@/lib/projects");
  return {
    exportiert_am: new Date().toISOString(),
    konto: u ?? null,
    einstellungen: await getSettings(userId),
    projekte: await exportProjects(userId),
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
