import "server-only";
import { promisify } from "node:util";
import { gunzip } from "node:zlib";
import { and, eq, ne, sql } from "drizzle-orm";
import { db } from "@/db";
import { githubConnection, project, projectFile } from "@/db/schema";
import { env } from "@/lib/env";
import { bundleRepo, parseTar, REPO_MAX_CHARS, validRef } from "@/lib/github-rules";
import { MAX_FILES, MAX_PROJECT_CHARS } from "@/lib/project-context";
import { addFile } from "@/lib/projects";
import { deriveKey, open, seal } from "@/lib/secret-box";

const API = "https://api.github.com";
/** Gepacktes Repo höchstens so groß herunterladen bzw. entpacken */
const MAX_TARBALL = 40 * 1024 * 1024;
// Entpackt liegt das Repo ganz im Arbeitsspeicher; der Container hat 384 MB.
const MAX_UNPACKED = 120 * 1024 * 1024;
const gunzipAsync = promisify(gunzip);

/** Antwort lesen, aber nach `max` Bytes abbrechen – auch ohne content-length. */
async function readCapped(res: Response, max: number): Promise<Buffer | null> {
  if (!res.body) return Buffer.alloc(0);
  const chunks: Uint8Array[] = [];
  let size = 0;
  const reader = res.body.getReader();
  for (;;) {
    const { value, done } = await reader.read();
    if (done) break;
    size += value.length;
    if (size > max) {
      await reader.cancel().catch(() => undefined);
      return null;
    }
    chunks.push(value);
  }
  return Buffer.concat(chunks, size);
}

// Ein Import zugleich je Prozess: jeder hält bis zu 160 MB (gepackt + entpackt).
const importGate = ((globalThis as typeof globalThis & { __klatxtRepoImport?: { busy: boolean } }).__klatxtRepoImport ??= { busy: false });

export class GithubError extends Error {
  constructor(
    public status: number,
    public code: string,
    message: string,
  ) {
    super(message);
  }
}

export const githubOAuthEnabled = () => Boolean(env().GITHUB_CLIENT_ID && env().GITHUB_CLIENT_SECRET);
const key = () => deriveKey(env().AUTH_SECRET, "github-token");

async function gh(path: string, token: string | null, init: RequestInit & { accept?: string } = {}) {
  const headers: Record<string, string> = {
    accept: init.accept ?? "application/vnd.github+json",
    "x-github-api-version": "2022-11-28",
    "user-agent": "Klatxt",
  };
  if (token) headers.authorization = `Bearer ${token}`;
  try {
    return await fetch(path.startsWith("https://") ? path : `${API}${path}`, {
      ...init,
      headers: { ...headers, ...(init.headers as Record<string, string> | undefined) },
      signal: init.signal ?? AbortSignal.timeout(30_000),
      cache: "no-store",
    });
  } catch {
    throw new GithubError(502, "unreachable", "GitHub ist gerade nicht erreichbar. Bitte versuch es gleich noch einmal.");
  }
}

function fail(res: Response, notFound: string): never {
  if (res.status === 404) throw new GithubError(404, "not_found", notFound);
  if (res.status === 401) throw new GithubError(401, "github_auth", "Die GitHub-Verbindung gilt nicht mehr. Bitte verbinde GitHub neu.");
  if (res.status === 403 || res.status === 429)
    throw new GithubError(429, "rate_limited", "GitHub begrenzt gerade die Anfragen. Mit verbundenem GitHub-Konto geht mehr – oder versuch es später.");
  throw new GithubError(502, "github_error", `GitHub hat mit Fehler ${res.status} geantwortet.`);
}

// --- Verbindung --------------------------------------------------------------------------------

export async function getConnection(userId: string) {
  const [c] = await db()
    .select({ login: githubConnection.login, scope: githubConnection.scope, createdAt: githubConnection.createdAt })
    .from(githubConnection)
    .where(eq(githubConnection.userId, userId))
    .limit(1);
  return c ?? null;
}

/** Token der Person oder null (nicht verbunden bzw. nicht mehr lesbar). */
export async function userToken(userId: string): Promise<string | null> {
  const [c] = await db().select({ tokenEnc: githubConnection.tokenEnc }).from(githubConnection).where(eq(githubConnection.userId, userId)).limit(1);
  return c ? open(key(), c.tokenEnc) : null;
}

/** OAuth-Code gegen Token tauschen, Konto lesen, verschlüsselt speichern. */
export async function connectWithCode(userId: string, code: string, redirectUri: string) {
  const res = await fetch("https://github.com/login/oauth/access_token", {
    method: "POST",
    headers: { accept: "application/json", "content-type": "application/json", "user-agent": "Klatxt" },
    body: JSON.stringify({ client_id: env().GITHUB_CLIENT_ID, client_secret: env().GITHUB_CLIENT_SECRET, code, redirect_uri: redirectUri }),
    signal: AbortSignal.timeout(15_000),
  });
  const body = (await res.json().catch(() => ({}))) as { access_token?: string; scope?: string };
  if (!res.ok || !body.access_token) throw new GithubError(400, "oauth_failed", "GitHub hat die Anmeldung nicht bestätigt.");
  const me = await gh("/user", body.access_token);
  if (!me.ok) fail(me, "GitHub-Konto nicht gefunden.");
  const u = (await me.json()) as { id: number; login: string };
  const values = {
    githubId: String(u.id),
    login: u.login.slice(0, 64),
    scope: (body.scope ?? "").slice(0, 200),
    tokenEnc: seal(key(), body.access_token),
    createdAt: new Date(),
  };
  await db()
    .insert(githubConnection)
    .values({ userId, ...values })
    .onConflictDoUpdate({ target: githubConnection.userId, set: values });
  return values.login;
}

/** Verbindung lösen: Freigabe bei GitHub widerrufen (wenn möglich) und Token löschen. */
export async function disconnect(userId: string) {
  const token = await userToken(userId);
  if (token && githubOAuthEnabled()) {
    const basic = Buffer.from(`${env().GITHUB_CLIENT_ID}:${env().GITHUB_CLIENT_SECRET}`).toString("base64");
    await gh(`/applications/${env().GITHUB_CLIENT_ID}/grant`, null, {
      method: "DELETE",
      headers: { authorization: `Basic ${basic}`, "content-type": "application/json" },
      body: JSON.stringify({ access_token: token }),
    }).catch(() => undefined);
  }
  await db().delete(githubConnection).where(eq(githubConnection.userId, userId));
}

export type RepoItem = { fullName: string; private: boolean; defaultBranch: string; description: string | null; pushedAt: string | null };

/** Repos, auf die die Person Zugriff hat – zuletzt bearbeitete zuerst (bis 200). */
export async function listRepos(token: string): Promise<RepoItem[]> {
  const out: RepoItem[] = [];
  for (let page = 1; page <= 2; page++) {
    const res = await gh(`/user/repos?per_page=100&sort=pushed&page=${page}&affiliation=owner,collaborator,organization_member`, token);
    if (!res.ok) fail(res, "Repos nicht gefunden.");
    const rows = (await res.json()) as {
      full_name: string;
      private: boolean;
      default_branch: string;
      description: string | null;
      pushed_at: string | null;
    }[];
    out.push(
      ...rows.map((r) => ({
        fullName: r.full_name,
        private: r.private,
        defaultBranch: r.default_branch,
        description: r.description?.slice(0, 200) ?? null,
        pushedAt: r.pushed_at,
      })),
    );
    if (rows.length < 100) break;
  }
  return out;
}

// --- Import ins Projekt ------------------------------------------------------------------------

export type ImportResult = { repo: string; branch: string; sha: string; files: number; skipped: number; chars: number; unchanged?: boolean };

const notFoundText = (repo: string, token: string | null) =>
  token
    ? `„${repo}“ gibt es nicht oder dein GitHub-Konto hat keinen Zugriff darauf.`
    : `„${repo}“ wurde nicht gefunden. Ist es privat, verbinde zuerst dein GitHub-Konto.`;

/**
 * Liest ein Repo (Stand eines Branches) als eine Projektdatei ein und ersetzt den vorigen Stand.
 * Ohne Änderung seit dem letzten Einlesen passiert nichts (spart das Neu-Einbetten).
 */
export async function importRepo(userId: string, projectId: string, repo: string, ref?: string | null): Promise<ImportResult> {
  if (importGate.busy) {
    throw new GithubError(429, "busy", "Gerade wird schon ein Repo eingelesen. Bitte versuch es in einer Minute noch einmal.");
  }
  importGate.busy = true;
  try {
    return await importRepoNow(userId, projectId, repo, ref);
  } finally {
    importGate.busy = false;
  }
}

async function importRepoNow(userId: string, projectId: string, repo: string, ref?: string | null): Promise<ImportResult> {
  const token = await userToken(userId);
  const info = await gh(`/repos/${repo}`, token);
  if (!info.ok) fail(info, notFoundText(repo, token));
  const meta = (await info.json()) as { full_name: string; default_branch: string; size: number };
  const branch = ref?.trim() || meta.default_branch;
  if (!validRef(branch)) throw new GithubError(400, "invalid_branch", "Diesen Branch-Namen kann Klatxt nicht lesen.");
  const shaRes = await gh(`/repos/${meta.full_name}/commits/${encodeURIComponent(branch)}`, token, { accept: "application/vnd.github.sha" });
  if (!shaRes.ok) fail(shaRes, `Den Branch „${branch}“ gibt es in „${meta.full_name}“ nicht.`);
  const sha = (await shaRes.text()).trim();
  // Der sha geht in den nächsten Pfad: nur einen echten Commit-Hash weiterverwenden.
  if (!/^[0-9a-f]{40}$/.test(sha)) throw new GithubError(502, "upstream_error", "GitHub hat eine unerwartete Antwort geschickt. Bitte versuch es gleich noch einmal.");

  const [p] = await db().select().from(project).where(eq(project.id, projectId)).limit(1);
  if (p?.githubRepo === meta.full_name && p.githubBranch === branch && p.githubSha === sha) {
    const [f] = await db()
      .select({ chars: sql<number>`length(${projectFile.content})`.mapWith(Number) })
      .from(projectFile)
      .where(and(eq(projectFile.projectId, projectId), eq(projectFile.kind, "repo")))
      .limit(1);
    if (f) return { repo: meta.full_name, branch, sha, files: 0, skipped: 0, chars: f.chars, unchanged: true };
  }

  const others = await db()
    .select({
      n: sql<number>`count(*)`.mapWith(Number),
      chars: sql<number>`coalesce(sum(length(${projectFile.content})), 0)`.mapWith(Number),
    })
    .from(projectFile)
    .where(and(eq(projectFile.projectId, projectId), ne(projectFile.kind, "repo")));
  if ((others[0]?.n ?? 0) >= MAX_FILES) throw new GithubError(400, "limit", `Höchstens ${MAX_FILES} Dateien pro Projekt – entferne erst eine.`);
  const budget = Math.min(REPO_MAX_CHARS, MAX_PROJECT_CHARS - (others[0]?.chars ?? 0));
  if (budget < 5_000) throw new GithubError(400, "project_full", "Das Projekt ist voll (höchstens 1 Mio. Zeichen Dateitext). Entferne eine Datei.");

  const tar = await gh(`/repos/${meta.full_name}/tarball/${sha}`, token, { signal: AbortSignal.timeout(120_000) });
  if (!tar.ok) fail(tar, notFoundText(meta.full_name, token));
  if (Number(tar.headers.get("content-length") ?? 0) > MAX_TARBALL) throw tooBig();
  const packed = await readCapped(tar, MAX_TARBALL);
  if (!packed) throw tooBig();
  let entries;
  try {
    // Asynchron: das Entpacken hält sonst alle anderen Anfragen (auch laufende Antworten) an.
    entries = parseTar(await gunzipAsync(packed, { maxOutputLength: MAX_UNPACKED }));
  } catch {
    throw tooBig();
  }
  const bundle = bundleRepo(entries, budget);
  if (bundle.files === 0) throw new GithubError(422, "empty", "In diesem Repo hat Klatxt keine lesbaren Textdateien gefunden.");

  await db().delete(projectFile).where(and(eq(projectFile.projectId, projectId), eq(projectFile.kind, "repo")));
  await addFile(projectId, { name: `GitHub: ${meta.full_name} (${branch})`.slice(0, 255), kind: "repo", bytes: bundle.bytes, content: bundle.content });
  await db()
    .update(project)
    .set({ githubRepo: meta.full_name, githubBranch: branch, githubSha: sha, githubSyncedAt: new Date(), updatedAt: new Date() })
    .where(eq(project.id, projectId));
  return { repo: meta.full_name, branch, sha, files: bundle.files, skipped: bundle.skipped, chars: bundle.content.length };
}

const tooBig = () =>
  new GithubError(413, "too_large", "Das Repo ist zu groß zum Einlesen (gepackt höchstens 40 MB). Wähle einen kleineren Branch oder lade einzelne Dateien hoch.");

/** Repo vom Projekt lösen: eingelesenen Code entfernen. */
export async function unlinkRepo(projectId: string) {
  await db().delete(projectFile).where(and(eq(projectFile.projectId, projectId), eq(projectFile.kind, "repo")));
  await db()
    .update(project)
    .set({ githubRepo: null, githubBranch: null, githubSha: null, githubSyncedAt: null, updatedAt: new Date() })
    .where(eq(project.id, projectId));
}
