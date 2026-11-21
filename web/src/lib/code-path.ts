// Code-Bereich: Dateipfad eines Codeblocks erkennen und prüfen, bevor er in den lokalen Ordner geht.
// Rein, ohne Browser – damit testbar.

/**
 * Ordner und Dateien, die Werkzeuge von selbst ausführen oder die Zugangsdaten tragen: ein Codeblock
 * aus einer Antwort (und damit womöglich aus einer Webseite oder einem Repo) darf dort nichts ablegen.
 */
const BLOCKED = new Set([
  ".git", ".github", ".gitlab", ".husky", ".vscode", ".idea", ".devcontainer", ".ssh", ".aws", ".gnupg",
  ".envrc", ".npmrc", ".yarnrc", ".yarnrc.yml", ".pnpmfile.cjs", ".netrc", ".gitconfig", ".gitmodules",
]);

/** Relativer Pfad ohne „..“, ohne absolute Teile und ohne Systemordner wie .git (in jeder Schreibweise). */
export function safeRelPath(input: string): string | null {
  const p = input.trim().replace(/\\/g, "/").replace(/^\.\//, "");
  if (!p || p.length > 300 || p.startsWith("/") || /^[a-z]:/i.test(p)) return null;
  const parts = p.split("/");
  for (const s of parts) {
    if (!s || s === "." || s === ".." || /[\u0000-\u001f<>:"|?*]/.test(s)) return null;
    // macOS und Windows unterscheiden keine Groß-/Kleinschreibung; Windows streicht Punkte und Leerzeichen am Ende.
    if (BLOCKED.has(s.toLowerCase().replace(/[. ]+$/, ""))) return null;
    if (/[. ]$/.test(s)) return null;
  }
  return parts.join("/");
}

const EXT: Record<string, string> = {
  ts: "ts", typescript: "ts", tsx: "tsx", js: "js", javascript: "js", jsx: "jsx", json: "json", py: "py", python: "py",
  rb: "rb", ruby: "rb", go: "go", rust: "rs", rs: "rs", java: "java", kotlin: "kt", swift: "swift", c: "c", cpp: "cpp",
  "c++": "cpp", cs: "cs", csharp: "cs", php: "php", html: "html", css: "css", scss: "scss", sql: "sql", sh: "sh",
  bash: "sh", shell: "sh", zsh: "sh", yaml: "yml", yml: "yml", toml: "toml", xml: "xml", md: "md", markdown: "md",
  vue: "vue", svelte: "svelte", dockerfile: "Dockerfile", makefile: "Makefile", ini: "ini", dart: "dart", lua: "lua",
};

/** Dateiendung zur Sprachangabe (für den Vorschlag, wenn kein Pfad dabeisteht). */
export function extFor(lang: string | null): string {
  return (lang && EXT[lang.toLowerCase()]) || "txt";
}

/**
 * Pfad eines Codeblocks: aus der Kopfzeile (```ts path=src/a.ts bzw. title="…" oder ```src/a.ts)
 * oder aus einem Kommentar in der ersten Zeile („// src/a.ts“, „# Datei: app.py“).
 */
export function detectPath(meta: string | null | undefined, lang: string | null, code: string): string | null {
  const m = /(?:path|file|datei|title|filename)=["']?([^\s"']+)/i.exec(meta ?? "");
  if (m) return safeRelPath(m[1]!);
  if (lang && /[./]/.test(lang) && /\.[a-z0-9]+$/i.test(lang)) return safeRelPath(lang);
  const first = code.split("\n", 1)[0]?.trim() ?? "";
  const c = /^(?:\/\/|#|--|\/\*|<!--)\s*(?:(?:datei|file|path|pfad)\s*:\s*)?([\w@.\-/]+\.[A-Za-z0-9]{1,10})\s*(?:\*\/|-->)?$/i.exec(first);
  if (c) return safeRelPath(c[1]!);
  return null;
}

export type CodeFile = { path: string; code: string };

/** Alle Codeblöcke einer Antwort mit erkennbarem Pfad (für „Alle Dateien speichern“). */
export function codeFiles(markdown: string): CodeFile[] {
  const out = new Map<string, string>();
  const re = /^(```+|~~~+)([^\n]*)\n([\s\S]*?)^\1[ \t]*$/gm;
  for (const m of markdown.matchAll(re)) {
    const info = m[2]!.trim();
    const sp = info.search(/\s/);
    const lang = (sp < 0 ? info : info.slice(0, sp)) || null;
    const meta = sp < 0 ? "" : info.slice(sp + 1);
    const code = m[3]!.replace(/\n$/, "");
    const path = detectPath(meta, lang, code);
    if (path) out.set(path, code);
  }
  return [...out].map(([path, code]) => ({ path, code }));
}
