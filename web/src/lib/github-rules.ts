// GitHub-Import: Repo-Namen prüfen, Tarball lesen, Textdateien auswählen und zu einer Projektdatei
// bündeln. Rein, ohne Netz und Datenbank – damit testbar.

/** „owner/name“ (auch aus einer github.com-Adresse); null, wenn es keiner ist. */
export function parseRepo(input: string): string | null {
  let s = input.trim();
  const url = /^(?:https?:\/\/)?(?:www\.)?github\.com\/([^/\s]+)\/([^/\s#?]+)/i.exec(s);
  if (url) s = `${url[1]}/${url[2]}`;
  s = s.replace(/\.git$/i, "").replace(/\/+$/, "");
  const m = /^([A-Za-z0-9](?:[A-Za-z0-9-]{0,38}))\/([A-Za-z0-9._-]{1,100})$/.exec(s);
  if (!m || m[2] === "." || m[2] === "..") return null;
  return `${m[1]}/${m[2]}`;
}

/** Branch- oder Tag-Name, wie Git ihn zulässt (vereinfacht, ohne „..“ und Steuerzeichen). */
export function validRef(ref: string): boolean {
  return /^[\w./-]{1,200}$/.test(ref) && !ref.includes("..") && !ref.startsWith("/") && !ref.endsWith("/") && !ref.endsWith(".lock");
}

export type TarEntry = { path: string; data: Buffer };

const str = (b: Buffer, from: number, len: number) => {
  const s = b.subarray(from, from + len);
  const end = s.indexOf(0);
  return s.subarray(0, end < 0 ? s.length : end).toString("utf8");
};
const octal = (b: Buffer, from: number, len: number) => parseInt(str(b, from, len).trim() || "0", 8) || 0;

/** Liest ein (entpacktes) tar-Archiv: nur normale Dateien, mit PAX- und GNU-Langnamen. */
export function parseTar(buf: Buffer): TarEntry[] {
  const out: TarEntry[] = [];
  let off = 0;
  let longName: string | null = null;
  while (off + 512 <= buf.length) {
    const h = buf.subarray(off, off + 512);
    if (h.every((x) => x === 0)) break;
    const size = octal(h, 124, 12);
    const type = String.fromCharCode(h[156] ?? 0);
    const prefix = str(h, 345, 155);
    const name = str(h, 0, 100);
    const data = buf.subarray(off + 512, off + 512 + size);
    off += 512 + Math.ceil(size / 512) * 512;
    if (type === "L") {
      longName = str(data, 0, data.length);
      continue;
    }
    if (type === "x") {
      const m = /(?:^|\n)\d+ path=([^\n]*)\n/.exec(data.toString("utf8"));
      if (m) longName = m[1]!;
      continue;
    }
    if (type === "g") continue;
    const path = longName ?? (prefix ? `${prefix}/${name}` : name);
    longName = null;
    // Ausschnitt statt Kopie: sonst läge das entpackte Repo doppelt im Speicher.
    if (type === "0" || type === "\0" || type === "7") out.push({ path, data });
  }
  return out;
}

const SKIP_DIRS = new Set([
  "node_modules", "vendor", "dist", "build", "out", ".next", ".nuxt", ".svelte-kit", ".git", "coverage", "target",
  "__pycache__", ".venv", "venv", "bower_components", ".idea", ".turbo", ".cache", "Pods", "DerivedData", ".gradle",
  "tmp", ".terraform",
]);
const TEXT_EXT = new Set(
  (
    "ts tsx js jsx mjs cjs json jsonc md mdx txt rst adoc py pyi rb go rs java kt kts swift c h cpp hpp cc cs php " +
    "html htm css scss sass less vue svelte astro sql sh bash zsh fish ps1 yml yaml toml ini cfg conf xml gradle " +
    "properties dart lua r scala ex exs erl hs ml clj tf hcl prisma graphql gql proto liquid twig njk hbs csv tsv " +
    "m mm groovy pl pm vb fs nim zig sol"
  ).split(" "),
);
const TEXT_NAMES = new Set([
  "dockerfile", "makefile", "procfile", "gemfile", "rakefile", "license", "readme", "changelog", "containerfile",
  ".env.example", ".env.sample", ".env.dist", ".gitignore", ".dockerignore", ".editorconfig", ".nvmrc",
]);
const SKIP_NAMES = new Set([
  "package-lock.json", "pnpm-lock.yaml", "yarn.lock", "bun.lockb", "composer.lock", "cargo.lock", "poetry.lock",
  "gemfile.lock", "go.sum", "pipfile.lock", "uv.lock", "npm-shrinkwrap.json",
]);
/** Größere Dateien sind meist erzeugt (Daten, Snapshots) und werden ausgelassen. */
export const REPO_FILE_MAX_CHARS = 120_000;
/** Höchstens so viel Code geht aus einem Repo ins Projekt. */
export const REPO_MAX_CHARS = 600_000;

/** Lohnt es sich, die Datei als Text einzulesen? (Keine Geheimnisse wie .env, keine Abhängigkeiten.) */
export function isTextPath(path: string): boolean {
  const parts = path.split("/");
  if (parts.some((p) => SKIP_DIRS.has(p))) return false;
  const base = parts.at(-1)!.toLowerCase();
  if (SKIP_NAMES.has(base)) return false;
  if (TEXT_NAMES.has(base)) return true;
  if (base === ".env" || base.startsWith(".env.")) return false;
  if (/\.(min\.(js|css)|map|snap)$/.test(base)) return false;
  const dot = base.lastIndexOf(".");
  if (dot <= 0) return /^(readme|license|changelog|notice|authors)/.test(base);
  return TEXT_EXT.has(base.slice(dot + 1));
}

/** Pfade im Tarball beginnen mit „owner-repo-sha/“ – den ersten Ordner abschneiden. */
export function stripTop(path: string): string {
  const i = path.indexOf("/");
  return i < 0 ? "" : path.slice(i + 1);
}

/** Reihenfolge: Überblick zuerst (README, Manifeste), dann Code, dann Tests, dann der Rest. */
export function priority(path: string): number {
  const base = path.split("/").at(-1)!.toLowerCase();
  const depth = path.split("/").length;
  if (depth <= 2 && /^(readme|agents|claude)(\.|$)/.test(base)) return 0;
  if (/^(package\.json|pyproject\.toml|cargo\.toml|go\.mod|composer\.json|requirements\.txt|gemfile|pom\.xml|build\.gradle(\.kts)?)$/.test(base))
    return 1;
  if (/(^|\/)(tests?|__tests__|spec|e2e|fixtures?)\//.test(path) || /\.(test|spec)\.[a-z]+$/.test(base)) return 3;
  if (/\.(md|mdx|txt|rst|adoc|csv|tsv|json|ya?ml|toml|xml|lock)$/.test(base)) return 4;
  return 2;
}

export const REPO_FILE_MARK = "=== DATEI: ";
const LIST_LABEL = "Dateiliste";

export type RepoBundle = { content: string; files: number; skipped: number; bytes: number };

/**
 * Bündelt die Textdateien eines Repos zu einem Text: oben die Dateiliste (alle Pfade, nicht
 * eingelesene markiert), dann Datei für Datei mit Trennzeile – bis `budget` Zeichen.
 */
export function bundleRepo(entries: TarEntry[], budget = REPO_MAX_CHARS): RepoBundle {
  const files: { path: string; text: string }[] = [];
  const all: string[] = [];
  let skipped = 0;
  for (const e of entries) {
    const path = stripTop(e.path);
    if (!path || path.split("/").some((p) => SKIP_DIRS.has(p))) continue;
    all.push(path);
    if (!isTextPath(path)) continue;
    if (e.data.subarray(0, 8000).includes(0)) continue;
    // NUL-Zeichen weiter hinten in der Datei nimmt Postgres nicht an (der Import bräche mit 500 ab).
    const text = e.data.toString("utf8").replace(/\r\n/g, "\n").replace(/\u0000/g, "");
    if (text.length > REPO_FILE_MAX_CHARS || !text.trim()) {
      skipped++;
      continue;
    }
    files.push({ path, text });
  }
  files.sort((a, b) => priority(a.path) - priority(b.path) || a.path.localeCompare(b.path));
  const taken = new Set<string>();
  const parts: string[] = [];
  let used = all.length * 40 + 200; // Platz für die Dateiliste freihalten (≈ 40 Zeichen je Pfad)
  let bytes = 0;
  for (const f of files) {
    const block = `${REPO_FILE_MARK}${f.path} ===\n${f.text.trimEnd()}`;
    if (used + block.length > budget) {
      skipped++;
      continue;
    }
    parts.push(block);
    taken.add(f.path);
    used += block.length + 2;
    bytes += Buffer.byteLength(f.text);
  }
  const list = all
    .sort()
    .slice(0, 3000)
    .map((p) => (taken.has(p) ? p : `${p} (nicht eingelesen)`))
    .join("\n");
  const head = `${REPO_FILE_MARK}${LIST_LABEL} ===\n${list}${all.length > 3000 ? `\n… und ${all.length - 3000} weitere` : ""}`;
  return { content: [head, ...parts].join("\n\n"), files: taken.size, skipped, bytes };
}

/** Zerlegt eine Repo-Projektdatei in ihre Dateien (für die Dateisuche: Abschnitt = Pfad). */
export function splitRepo(content: string): { label: string; text: string }[] {
  const out: { label: string; text: string }[] = [];
  const re = /^=== DATEI: (.+) ===$/gm;
  const marks = [...content.matchAll(re)];
  for (let i = 0; i < marks.length; i++) {
    const m = marks[i]!;
    const start = m.index! + m[0].length + 1;
    const end = i + 1 < marks.length ? marks[i + 1]!.index! : content.length;
    out.push({ label: m[1]!, text: content.slice(start, end).trim() });
  }
  return out;
}
