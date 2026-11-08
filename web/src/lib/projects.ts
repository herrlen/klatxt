import "server-only";
import { randomUUID } from "node:crypto";
import { and, asc, count, desc, eq, sql } from "drizzle-orm";
import { db } from "@/db";
import { conversation, project, projectFile } from "@/db/schema";
import { buildProjectContext, type ProjectContext } from "@/lib/project-context";

export type ProjectSummary = { id: string; name: string };

export async function listProjects(userId: string): Promise<ProjectSummary[]> {
  return db()
    .select({ id: project.id, name: project.name })
    .from(project)
    .where(eq(project.userId, userId))
    .orderBy(desc(project.updatedAt));
}

/** Projekt nur, wenn es dem Nutzer gehört. */
export async function getProject(userId: string, id: string) {
  if (!/^[0-9a-f-]{36}$/.test(id)) return null;
  const [p] = await db()
    .select()
    .from(project)
    .where(and(eq(project.id, id), eq(project.userId, userId)))
    .limit(1);
  return p ?? null;
}

export async function createProject(userId: string, name: string, instructions = "") {
  const [p] = await db().insert(project).values({ id: randomUUID(), userId, name, instructions }).returning();
  return p!;
}

export async function updateProject(id: string, set: { name?: string; instructions?: string }) {
  await db()
    .update(project)
    .set({ ...set, updatedAt: new Date() })
    .where(eq(project.id, id));
}

export async function deleteProject(userId: string, id: string): Promise<boolean> {
  const rows = await db()
    .delete(project)
    .where(and(eq(project.id, id), eq(project.userId, userId)))
    .returning({ id: project.id });
  return rows.length > 0;
}

/** Dateien ohne Inhalt (für die Anzeige). */
export async function listFiles(projectId: string) {
  return db()
    .select({
      id: projectFile.id,
      name: projectFile.name,
      kind: projectFile.kind,
      bytes: projectFile.bytes,
      chars: sql<number>`length(${projectFile.content})`.mapWith(Number),
      createdAt: projectFile.createdAt,
    })
    .from(projectFile)
    .where(eq(projectFile.projectId, projectId))
    .orderBy(asc(projectFile.createdAt));
}

export async function countFiles(projectId: string): Promise<number> {
  const [r] = await db().select({ n: count() }).from(projectFile).where(eq(projectFile.projectId, projectId));
  return r?.n ?? 0;
}

export async function addFile(projectId: string, values: { name: string; kind: string; bytes: number; content: string }) {
  const [f] = await db()
    .insert(projectFile)
    .values({ id: randomUUID(), projectId, ...values })
    .returning({ id: projectFile.id });
  await db().update(project).set({ updatedAt: new Date() }).where(eq(project.id, projectId));
  return f!;
}

export async function deleteFile(projectId: string, fileId: string): Promise<boolean> {
  const rows = await db()
    .delete(projectFile)
    .where(and(eq(projectFile.id, fileId), eq(projectFile.projectId, projectId)))
    .returning({ id: projectFile.id });
  return rows.length > 0;
}

/** Projektteil des System-Prompts – Anweisungen und Dateien. */
export async function projectContext(userId: string, projectId: string): Promise<(ProjectContext & { name: string }) | null> {
  const p = await getProject(userId, projectId);
  if (!p) return null;
  const files = await db()
    .select({ name: projectFile.name, content: projectFile.content })
    .from(projectFile)
    .where(eq(projectFile.projectId, p.id))
    .orderBy(asc(projectFile.createdAt));
  return { name: p.name, ...buildProjectContext(p.name, p.instructions, files) };
}

export async function projectConversations(userId: string, projectId: string) {
  return db()
    .select({ id: conversation.id, title: conversation.title, updatedAt: conversation.updatedAt })
    .from(conversation)
    .where(and(eq(conversation.userId, userId), eq(conversation.projectId, projectId)))
    .orderBy(desc(conversation.updatedAt));
}

/** Für den Export: Projekte mit Anweisungen und Dateitexten. */
export async function exportProjects(userId: string) {
  const ps = await db().select().from(project).where(eq(project.userId, userId)).orderBy(asc(project.createdAt));
  const out = [];
  for (const p of ps) {
    const files = await db()
      .select({ name: projectFile.name, kind: projectFile.kind, content: projectFile.content })
      .from(projectFile)
      .where(eq(projectFile.projectId, p.id));
    out.push({ name: p.name, anweisungen: p.instructions, angelegt: p.createdAt, dateien: files });
  }
  return out;
}
