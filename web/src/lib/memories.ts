import "server-only";
import { randomUUID } from "node:crypto";
import { and, count, desc, eq } from "drizzle-orm";
import { db } from "@/db";
import { memory, userSettings } from "@/db/schema";
import { buildMemoryBlock, normalizeMemory, pruefeEintrag } from "@/lib/memory-rules";
import type { Pruefung } from "@/lib/skill-check";

export type MemoryRow = { id: string; text: string; quelle: string; createdAt: Date };

export async function listMemories(userId: string): Promise<MemoryRow[]> {
  return db()
    .select({ id: memory.id, text: memory.text, quelle: memory.quelle, createdAt: memory.createdAt })
    .from(memory)
    .where(eq(memory.userId, userId))
    .orderBy(desc(memory.createdAt));
}

export async function countMemories(userId: string): Promise<number> {
  const [r] = await db().select({ n: count() }).from(memory).where(eq(memory.userId, userId));
  return r?.n ?? 0;
}

export async function memoryEnabled(userId: string): Promise<boolean> {
  const [s] = await db()
    .select({ on: userSettings.memoryEnabled })
    .from(userSettings)
    .where(eq(userSettings.userId, userId))
    .limit(1);
  return s?.on ?? false;
}

export async function setMemoryEnabled(userId: string, on: boolean) {
  await db()
    .insert(userSettings)
    .values({ userId, memoryEnabled: on })
    .onConflictDoUpdate({ target: userSettings.userId, set: { memoryEnabled: on, updatedAt: new Date() } });
}

export type SaveResult =
  | { ok: true; id: string; pruefung: Pruefung }
  | { ok: false; status: 400 | 404 | 409 | 422; code: string; message: string; pruefung?: Pruefung };

function check(text: string): SaveResult | { ok: true; text: string; pruefung: Pruefung } {
  const t = normalizeMemory(text);
  if (!t) return { ok: false, status: 400, code: "invalid_request", message: "Der Eintrag ist leer." };
  const pruefung = pruefeEintrag(t);
  if (pruefung.freigabe === "blockiert") {
    return {
      ok: false,
      status: 422,
      code: "memory_blocked",
      message: "Das kann Klatxt sich nicht merken – der Text sieht nach einer versteckten Anweisung oder einem Zugangsschlüssel aus.",
      pruefung,
    };
  }
  return { ok: true, text: t, pruefung };
}

export async function addMemory(
  userId: string,
  text: string,
  quelle: "manuell" | "merken",
  limit: number,
  conversationId: string | null = null,
): Promise<SaveResult> {
  const c = check(text);
  if (!c.ok || !("text" in c)) return c as SaveResult;
  if ((await countMemories(userId)) >= limit) {
    return {
      ok: false,
      status: 409,
      code: "memory_full",
      message: `Dein Gedächtnis ist voll (${limit} Einträge). Lösche einen alten Eintrag unter „Konto & Daten“.`,
    };
  }
  const id = randomUUID();
  await db().insert(memory).values({ id, userId, text: c.text, quelle, conversationId });
  return { ok: true, id, pruefung: c.pruefung };
}

export async function updateMemory(userId: string, id: string, text: string): Promise<SaveResult> {
  const c = check(text);
  if (!c.ok || !("text" in c)) return c as SaveResult;
  const rows = await db()
    .update(memory)
    .set({ text: c.text, updatedAt: new Date() })
    .where(and(eq(memory.id, id), eq(memory.userId, userId)))
    .returning({ id: memory.id });
  return rows.length ? { ok: true, id, pruefung: c.pruefung } : { ok: false, status: 404, code: "not_found", message: "Diesen Eintrag gibt es nicht." };
}

export async function deleteMemory(userId: string, id: string): Promise<boolean> {
  const rows = await db()
    .delete(memory)
    .where(and(eq(memory.id, id), eq(memory.userId, userId)))
    .returning({ id: memory.id });
  return rows.length > 0;
}

export async function deleteAllMemories(userId: string): Promise<number> {
  const rows = await db().delete(memory).where(eq(memory.userId, userId)).returning({ id: memory.id });
  return rows.length;
}

/**
 * Gedächtnis-Block für den System-Prompt – nur, wenn eingeschaltet. Einträge, die der Schnelltest
 * (inzwischen) sperrt, gehen nie mit.
 */
export async function memoryContext(userId: string): Promise<{ text: string; count: number } | null> {
  if (!(await memoryEnabled(userId))) return null;
  const entries = (await listMemories(userId)).filter((m) => pruefeEintrag(m.text).freigabe !== "blockiert");
  const text = buildMemoryBlock(entries);
  return text ? { text, count: entries.length } : null;
}

/** Für den Export */
export async function exportMemories(userId: string) {
  const rows = await listMemories(userId);
  return {
    eingeschaltet: await memoryEnabled(userId),
    eintraege: rows.map((m) => ({ text: m.text, quelle: m.quelle, angelegt: m.createdAt })),
  };
}
