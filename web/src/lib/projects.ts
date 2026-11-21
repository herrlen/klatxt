import "server-only";
import { createHash, randomUUID } from "node:crypto";
import { and, asc, count, desc, eq, inArray, isNotNull, isNull, sql } from "drizzle-orm";
import { db } from "@/db";
import { conversation, project, projectChunk, projectFile, projectSkill, skillAudit } from "@/db/schema";
import { chunkText, orQuery } from "@/lib/chunk";
import { embed, GatewayError } from "@/lib/gateway";
import { EMBED_BATCH, EMBED_DIM, fuse, normalize, packVector, queryText, topBySimilarity, unpackVector } from "@/lib/semantic";
import {
  buildProjectContext,
  FULL_CONTEXT_FILE_CHARS,
  SEARCH_BUDGET_CHARS,
  type ContextExcerpt,
  type ProjectContext,
} from "@/lib/project-context";
import { darfAktiv, PRUEF_VERSION, pruefeSkill, type Pruefung } from "@/lib/skill-check";

export type ProjectSummary = { id: string; name: string };

/** Projekt für die Chat-Oberfläche (Name und verknüpftes Repo). */
export function uiProject(p: typeof project.$inferSelect) {
  return {
    id: p.id,
    name: p.name,
    github: p.githubRepo ? { repo: p.githubRepo, branch: p.githubBranch, syncedAt: p.githubSyncedAt?.toISOString() ?? null } : null,
  };
}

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

/** Summe des Dateitexts eines Projekts (Grenze MAX_PROJECT_CHARS). */
export async function projectFileChars(projectId: string): Promise<number> {
  const [r] = await db()
    .select({ n: sql<number>`coalesce(sum(length(${projectFile.content})), 0)`.mapWith(Number) })
    .from(projectFile)
    .where(eq(projectFile.projectId, projectId));
  return r?.n ?? 0;
}

async function insertChunks(projectId: string, fileId: string, kind: string, content: string) {
  const chunks = chunkText(kind, content);
  for (let i = 0; i < chunks.length; i += 200) {
    await db()
      .insert(projectChunk)
      .values(chunks.slice(i, i + 200).map((c) => ({ id: randomUUID(), projectId, fileId, idx: c.idx, label: c.label.slice(0, 160), text: c.text })));
  }
}

/** Dateien ohne Abschnitte (vor der Dateisuche hochgeladen) nachträglich zerlegen. */
export async function ensureChunks(projectId: string) {
  const missing = await db()
    .select({ id: projectFile.id, kind: projectFile.kind, content: projectFile.content })
    .from(projectFile)
    .where(
      and(
        eq(projectFile.projectId, projectId),
        sql`not exists (select 1 from ${projectChunk} where ${projectChunk.fileId} = ${projectFile.id})`,
      ),
    );
  for (const f of missing) await insertChunks(projectId, f.id, f.kind, f.content);
}

type ChunkRow = { id: string; name: string; label: string; text: string; fileAt: Date; idx: number };

const chunkCols = {
  id: projectChunk.id,
  name: projectFile.name,
  label: projectChunk.label,
  text: projectChunk.text,
  fileAt: projectFile.createdAt,
  idx: projectChunk.idx,
};

/** Volltext (deutsch): die besten 40 Abschnitte, beste zuerst. */
async function textRanked(projectId: string, question: string): Promise<string[]> {
  const q = orQuery(question);
  if (!q) return [];
  const rank = sql<number>`ts_rank_cd(${projectChunk.tsv}, to_tsquery('german', ${q}))`;
  const rows = await db()
    .select({ id: projectChunk.id })
    .from(projectChunk)
    .where(and(eq(projectChunk.projectId, projectId), sql`${projectChunk.tsv} @@ to_tsquery('german', ${q})`))
    .orderBy(desc(rank))
    .limit(40);
  return rows.map((r) => r.id);
}

/**
 * Bedeutung (D2): Frage einbetten und mit den gespeicherten Vektoren des Projekts vergleichen.
 * Schlägt das Einbetten fehl (Kontingent, Störung), bleibt es bei der Volltextsuche.
 */
async function semanticRanked(tenant: string, projectId: string, question: string): Promise<string[]> {
  const rows = await db()
    .select({ id: projectChunk.id, embedding: projectChunk.embedding })
    .from(projectChunk)
    .where(and(eq(projectChunk.projectId, projectId), isNotNull(projectChunk.embedding)));
  if (rows.length === 0) return [];
  let query: Float32Array;
  try {
    // Kurze Frist: Die Antwort wartet auf diese Suche. Dauert sie zu lange (Warteschlange voll),
    // bleibt es bei der Volltextsuche, statt eine Minute lang nichts zu zeigen.
    const [v] = await embed({ tenant, input: [queryText(question)], dimensions: EMBED_DIM, timeoutMs: 8_000 });
    query = normalize(v!);
  } catch (err) {
    console.error(JSON.stringify({ event: "project.embed_query_failed", error: (err as Error).name }));
    return [];
  }
  const items = rows.map((r) => ({ id: r.id, vec: unpackVector(r.embedding!) }));
  return topBySimilarity(query, items).map((r) => r.id);
}

/**
 * Abschnitte ohne Vektor nachträglich einbetten (nach dem Upload und nach Fragen, im Hintergrund).
 * Gebucht auf den Tenant der Person; ohne bezahlten Tarif oder bei leerem Kontingent hört es still auf.
 */
const embedding = new Set<string>();

export async function embedMissing(tenant: string, projectId: string, max = 800): Promise<number> {
  // ein Lauf je Projekt gleichzeitig – sonst würde doppelt eingebettet (und doppelt gebucht)
  if (embedding.has(projectId)) return 0;
  embedding.add(projectId);
  try {
    return await embedLoop(tenant, projectId, max);
  } finally {
    embedding.delete(projectId);
  }
}

async function embedLoop(tenant: string, projectId: string, max: number): Promise<number> {
  let done = 0;
  while (done < max) {
    const batch = await db()
      .select({ id: projectChunk.id, text: projectChunk.text })
      .from(projectChunk)
      .where(and(eq(projectChunk.projectId, projectId), isNull(projectChunk.embedding)))
      .orderBy(asc(projectChunk.fileId), asc(projectChunk.idx))
      .limit(EMBED_BATCH);
    if (batch.length === 0) break;
    let vectors: number[][];
    try {
      vectors = await embed({ tenant, input: batch.map((c) => c.text), dimensions: EMBED_DIM });
    } catch (err) {
      const code = err instanceof GatewayError ? err.code : (err as Error).name;
      console.error(JSON.stringify({ event: "project.embed_failed", code }));
      break;
    }
    for (let i = 0; i < batch.length; i++) {
      await db().update(projectChunk).set({ embedding: packVector(vectors[i]!) }).where(eq(projectChunk.id, batch[i]!.id));
    }
    done += batch.length;
  }
  return done;
}

/** Wie viele Abschnitte eines Projekts schon eingebettet sind (für die Projektseite). */
export async function embeddingProgress(projectId: string): Promise<{ total: number; embedded: number }> {
  const [r] = await db()
    .select({
      total: count(),
      embedded: sql<number>`count(${projectChunk.embedding})`.mapWith(Number),
    })
    .from(projectChunk)
    .where(eq(projectChunk.projectId, projectId));
  return { total: r?.total ?? 0, embedded: r?.embedded ?? 0 };
}

/**
 * Dateisuche über die Abschnitte eines Projekts: Volltext (deutsch) und – mit `tenant` – Bedeutung,
 * zusammengeführt per Reciprocal Rank Fusion. Die besten Abschnitte bis zum Budget, in Datei- und
 * Abschnittsreihenfolge. Ohne Treffer: der Anfang jeder Datei.
 */
export async function searchChunks(
  projectId: string,
  question: string,
  opts: { tenant?: string; budget?: number } = {},
): Promise<ContextExcerpt[]> {
  const budget = opts.budget ?? SEARCH_BUDGET_CHARS;
  await ensureChunks(projectId);
  const [byText, byMeaning] = await Promise.all([
    textRanked(projectId, question),
    opts.tenant ? semanticRanked(opts.tenant, projectId, question) : Promise.resolve([]),
  ]);
  const order = fuse([byText, byMeaning]).slice(0, 60);
  let picked: ChunkRow[] = [];
  if (order.length > 0) {
    const rows = await db()
      .select(chunkCols)
      .from(projectChunk)
      .innerJoin(projectFile, eq(projectFile.id, projectChunk.fileId))
      .where(inArray(projectChunk.id, order));
    const byId = new Map(rows.map((r) => [r.id, r]));
    picked = order.map((id) => byId.get(id)).filter((r): r is ChunkRow => r !== undefined);
  } else {
    // Nichts gefunden: von jeder Datei den Anfang, damit Klatxt wenigstens weiß, worum es geht
    picked = await db()
      .select(chunkCols)
      .from(projectChunk)
      .innerJoin(projectFile, eq(projectFile.id, projectChunk.fileId))
      .where(and(eq(projectChunk.projectId, projectId), eq(projectChunk.idx, 0)))
      .orderBy(asc(projectFile.createdAt));
  }
  const out: ChunkRow[] = [];
  let used = 0;
  for (const r of picked) {
    if (used + r.text.length > budget && out.length > 0) continue;
    out.push(r);
    used += r.text.length;
    if (used >= budget) break;
  }
  // gut lesbar: nach Datei und Abschnitt sortiert
  out.sort((a, b) => a.fileAt.getTime() - b.fileAt.getTime() || a.idx - b.idx);
  return out.map(({ name, label, text }) => ({ name, label, text }));
}

export async function addFile(projectId: string, values: { name: string; kind: string; bytes: number; content: string }) {
  const [f] = await db()
    .insert(projectFile)
    .values({ id: randomUUID(), projectId, ...values })
    .returning({ id: projectFile.id });
  await insertChunks(projectId, f!.id, values.kind, values.content);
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
  /** Dateisuche (ab Pro): Frage, nach der große Projekte durchsucht werden */
  question?: string | null,
): Promise<(ProjectContext & { name: string; searched: boolean; sources?: { datei: string; abschnitt: string }[] }) | null> {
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
  const total = files.reduce((n, f) => n + f.content.length, 0);
  if (question && total > FULL_CONTEXT_FILE_CHARS) {
    const excerpts = await searchChunks(p.id, question, { tenant: userId });
    const fileNames = files.map((f) => f.name);
    return {
      name: p.name,
      searched: true,
      sources: excerpts.map((e) => ({ datei: e.name, abschnitt: e.label })),
      ...buildProjectContext(p.name, p.instructions, files, undefined, skills, { excerpts, fileNames }),
    };
  }
  return { name: p.name, searched: false, ...buildProjectContext(p.name, p.instructions, files, undefined, skills) };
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
      github: p.githubRepo ? { repo: p.githubRepo, branch: p.githubBranch, commit: p.githubSha } : null,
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
