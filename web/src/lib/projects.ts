import "server-only";
import { createHash, randomUUID } from "node:crypto";
import { and, asc, count, desc, eq, sql } from "drizzle-orm";
import { db } from "@/db";
import { conversation, project, projectFile, projectSkill, skillAudit } from "@/db/schema";
import { buildProjectContext, type ProjectContext } from "@/lib/project-context";
import { darfAktiv, PRUEF_VERSION, pruefeSkill, type Pruefung } from "@/lib/skill-check";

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

// --- Skills (Code-Bereich): Schnelltest, Freigabe, Protokoll ---------------------------------

type SkillText = { name: string; description: string; content: string };
type SkillRow = typeof projectSkill.$inferSelect;
export type AuditAktion =
  | "angelegt"
  | "geaendert"
  | "geprueft"
  | "aktiviert"
  | "deaktiviert"
  | "auto_deaktiviert"
  | "gesperrt"
  | "geloescht";

export const skillHash = (s: SkillText) =>
  createHash("sha256").update(`${s.name}\u0000${s.description}\u0000${s.content}`).digest("hex");

async function audit(
  userId: string,
  skill: { id: string; projectId: string; name: string },
  aktion: AuditAktion,
  extra: { pruefung?: Pruefung | null; hash?: string | null; bestaetigt?: boolean } = {},
) {
  await db()
    .insert(skillAudit)
    .values({
      id: randomUUID(),
      userId,
      projectId: skill.projectId,
      skillId: skill.id,
      skillName: skill.name,
      aktion,
      ampel: extra.pruefung?.gesamt ?? null,
      note: extra.pruefung?.note ?? null,
      befunde: extra.pruefung ? extra.pruefung.befunde.map((b) => b.regel).join(",") || null : null,
      bestaetigt: extra.bestaetigt ?? false,
      hash: extra.hash ?? null,
      pruefVersion: extra.pruefung?.version ?? null,
    });
}

export async function listSkills(projectId: string) {
  return db()
    .select()
    .from(projectSkill)
    .where(eq(projectSkill.projectId, projectId))
    .orderBy(asc(projectSkill.createdAt));
}

async function getSkill(projectId: string, skillId: string): Promise<SkillRow | null> {
  const [s] = await db()
    .select()
    .from(projectSkill)
    .where(and(eq(projectSkill.id, skillId), eq(projectSkill.projectId, projectId)))
    .limit(1);
  return s ?? null;
}

export async function countSkills(projectId: string): Promise<number> {
  const [r] = await db().select({ n: count() }).from(projectSkill).where(eq(projectSkill.projectId, projectId));
  return r?.n ?? 0;
}

/** Neuer Skill: Schnelltest läuft sofort, der Skill bleibt aus, bis die Person ihn aktiviert. */
export async function addSkill(userId: string, projectId: string, values: SkillText) {
  const pruefung = pruefeSkill(values);
  const hash = skillHash(values);
  const [s] = await db()
    .insert(projectSkill)
    .values({ id: randomUUID(), projectId, ...values, enabled: false, pruefung, pruefHash: hash, geprueftAt: new Date() })
    .returning();
  await db().update(project).set({ updatedAt: new Date() }).where(eq(project.id, projectId));
  await audit(userId, s!, "angelegt", { pruefung, hash });
  return { id: s!.id, pruefung };
}

/**
 * Prüft den aktuellen Stand neu und speichert das Ergebnis. Ein aktiver Skill, der danach nicht
 * mehr mitgehen darf (gesperrt, oder Hinweise für diesen Stand nicht bestätigt), wird abgeschaltet.
 */
async function recheck(userId: string, s: SkillRow, aktion: AuditAktion | null): Promise<{ pruefung: Pruefung; hash: string; enabled: boolean }> {
  const pruefung = pruefeSkill(s);
  const hash = skillHash(s);
  const enabled = s.enabled && darfAktiv(pruefung, s.bestaetigtHash === hash);
  await db()
    .update(projectSkill)
    .set({ pruefung, pruefHash: hash, geprueftAt: new Date(), enabled })
    .where(eq(projectSkill.id, s.id));
  if (aktion) await audit(userId, s, aktion, { pruefung, hash });
  if (s.enabled && !enabled) await audit(userId, s, "auto_deaktiviert", { pruefung, hash });
  return { pruefung, hash, enabled };
}

/** Name, Beschreibung oder Anweisung ändern – jede inhaltliche Änderung wird neu geprüft. */
export async function updateSkillText(userId: string, projectId: string, skillId: string, set: Partial<SkillText>) {
  const s = await getSkill(projectId, skillId);
  if (!s) return null;
  const next = { ...s, ...set };
  if (skillHash(next) === skillHash(s)) return { pruefung: s.pruefung, enabled: s.enabled };
  await db()
    .update(projectSkill)
    .set({ ...set, bestaetigtHash: null, updatedAt: new Date() })
    .where(eq(projectSkill.id, s.id));
  return recheck(userId, { ...next, bestaetigtHash: null }, "geaendert");
}

/** Schnelltest erneut ausführen (z. B. nach neuen Regeln). */
export async function recheckSkill(userId: string, projectId: string, skillId: string) {
  const s = await getSkill(projectId, skillId);
  return s ? recheck(userId, s, "geprueft") : null;
}

/** Veraltete Prüfungen (andere Regelversion oder geänderter Stand) still nachholen. */
export async function refreshSkillChecks(userId: string, projectId: string) {
  for (const s of await listSkills(projectId)) {
    if (s.pruefung?.version !== PRUEF_VERSION || s.pruefHash !== skillHash(s)) await recheck(userId, s, "geprueft");
  }
}

export type ActivateResult =
  | { ok: true }
  | { ok: false; status: 404 | 409; code: string; message: string; pruefung?: Pruefung };

/**
 * Aktivieren nur nach bestandenem Schnelltest: Grün sofort; Gelb und Rot nur, wenn die Person
 * die Hinweise ausdrücklich bestätigt; Gesperrt nie. Jeder Vorgang steht im Protokoll.
 */
export async function setSkillEnabled(
  userId: string,
  projectId: string,
  skillId: string,
  enabled: boolean,
  bestaetigt = false,
): Promise<ActivateResult> {
  const s = await getSkill(projectId, skillId);
  if (!s) return { ok: false, status: 404, code: "not_found", message: "Diesen Skill gibt es nicht." };
  if (!enabled) {
    await db().update(projectSkill).set({ enabled: false, bestaetigtHash: null }).where(eq(projectSkill.id, s.id));
    await audit(userId, s, "deaktiviert", { pruefung: s.pruefung });
    return { ok: true };
  }
  // Verbindlich: immer frisch auf dem Server prüfen, nicht dem gespeicherten Ergebnis trauen
  const pruefung = pruefeSkill(s);
  const hash = skillHash(s);
  if (pruefung.version !== s.pruefung?.version || hash !== s.pruefHash) {
    await db().update(projectSkill).set({ pruefung, pruefHash: hash, geprueftAt: new Date() }).where(eq(projectSkill.id, s.id));
  }
  if (pruefung.freigabe === "blockiert") {
    await audit(userId, s, "gesperrt", { pruefung, hash });
    return {
      ok: false,
      status: 409,
      code: "skill_blocked",
      message: "Der Schnelltest hat den Skill gesperrt. Bitte die markierten Stellen ändern.",
      pruefung,
    };
  }
  const brauchtBestaetigung = pruefung.freigabe === "pruefung_noetig";
  if (brauchtBestaetigung && !bestaetigt) {
    return {
      ok: false,
      status: 409,
      code: "confirmation_required",
      message: "Der Schnelltest hat Hinweise. Bitte lies sie und bestätige die Aktivierung.",
      pruefung,
    };
  }
  await db()
    .update(projectSkill)
    .set({ enabled: true, bestaetigtHash: brauchtBestaetigung ? hash : null })
    .where(eq(projectSkill.id, s.id));
  await audit(userId, s, "aktiviert", { pruefung, hash, bestaetigt: brauchtBestaetigung });
  return { ok: true };
}

export async function deleteSkill(userId: string, projectId: string, skillId: string): Promise<boolean> {
  const s = await getSkill(projectId, skillId);
  if (!s) return false;
  await db().delete(projectSkill).where(eq(projectSkill.id, s.id));
  await audit(userId, s, "geloescht", { pruefung: s.pruefung, hash: s.pruefHash });
  return true;
}

/** Protokoll eines Projekts, neueste zuerst (auch gelöschte Skills). */
export async function listSkillAudit(userId: string, projectId: string, limit = 100) {
  return db()
    .select({
      id: skillAudit.id,
      skillId: skillAudit.skillId,
      skillName: skillAudit.skillName,
      aktion: skillAudit.aktion,
      ampel: skillAudit.ampel,
      note: skillAudit.note,
      befunde: skillAudit.befunde,
      bestaetigt: skillAudit.bestaetigt,
      pruefVersion: skillAudit.pruefVersion,
      createdAt: skillAudit.createdAt,
    })
    .from(skillAudit)
    .where(and(eq(skillAudit.userId, userId), eq(skillAudit.projectId, projectId)))
    .orderBy(desc(skillAudit.createdAt))
    .limit(limit);
}

/**
 * Projektteil des System-Prompts – Anweisungen und Dateien; im Code-Bereich zusätzlich die
 * eingeschalteten Skills.
 */
export async function projectContext(
  userId: string,
  projectId: string,
  mode: "chat" | "code" = "chat",
): Promise<(ProjectContext & { name: string }) | null> {
  const p = await getProject(userId, projectId);
  if (!p) return null;
  const files = await db()
    .select({ name: projectFile.name, content: projectFile.content })
    .from(projectFile)
    .where(eq(projectFile.projectId, p.id))
    .orderBy(asc(projectFile.createdAt));
  // Nur aktive Skills, die den Schnelltest jetzt (frisch geprüft) bestehen bzw. deren Hinweise
  // für genau diesen Stand bestätigt sind – ein Skill kann so nie ungeprüft mitgehen.
  const skills =
    mode === "code"
      ? (
          await db()
            .select({
              name: projectSkill.name,
              description: projectSkill.description,
              content: projectSkill.content,
              bestaetigtHash: projectSkill.bestaetigtHash,
            })
            .from(projectSkill)
            .where(and(eq(projectSkill.projectId, p.id), eq(projectSkill.enabled, true)))
            .orderBy(asc(projectSkill.createdAt))
        ).filter((s) => darfAktiv(pruefeSkill(s), s.bestaetigtHash === skillHash(s)))
      : [];
  return { name: p.name, ...buildProjectContext(p.name, p.instructions, files, undefined, skills) };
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
    const skills = await db()
      .select({
        name: projectSkill.name,
        beschreibung: projectSkill.description,
        anweisung: projectSkill.content,
        aktiv: projectSkill.enabled,
        schnelltest: projectSkill.pruefung,
      })
      .from(projectSkill)
      .where(eq(projectSkill.projectId, p.id));
    out.push({
      name: p.name,
      anweisungen: p.instructions,
      angelegt: p.createdAt,
      dateien: files,
      skills,
    });
  }
  return out;
}

/** Für den Export: das ganze Skill-Protokoll des Kontos, auch zu gelöschten Projekten. */
export async function exportSkillAudit(userId: string) {
  return db()
    .select({
      projekt: skillAudit.projectId,
      skill: skillAudit.skillName,
      aktion: skillAudit.aktion,
      ampel: skillAudit.ampel,
      note: skillAudit.note,
      befunde: skillAudit.befunde,
      bestaetigt: skillAudit.bestaetigt,
      pruefversion: skillAudit.pruefVersion,
      zeit: skillAudit.createdAt,
    })
    .from(skillAudit)
    .where(eq(skillAudit.userId, userId))
    .orderBy(asc(skillAudit.createdAt));
}
