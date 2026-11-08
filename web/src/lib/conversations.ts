import "server-only";
import { randomUUID } from "node:crypto";
import { and, asc, desc, eq } from "drizzle-orm";
import { db } from "@/db";
import { conversation, message } from "@/db/schema";

export type ConversationSummary = { id: string; title: string | null; updatedAt: Date };
export type StoredMessage = typeof message.$inferSelect;

export async function listConversations(userId: string, limit = 100): Promise<ConversationSummary[]> {
  return db()
    .select({ id: conversation.id, title: conversation.title, updatedAt: conversation.updatedAt })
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

export async function createConversation(userId: string, model: string) {
  const [c] = await db().insert(conversation).values({ id: randomUUID(), userId, model }).returning();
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

export async function updateConversation(id: string, set: { title?: string; model?: string }) {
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
