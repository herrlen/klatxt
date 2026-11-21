// Dateisuche (D1): Dateitext in Abschnitte zerlegen und Suchanfragen bauen. Rein, ohne Datenbank.

import { splitRepo } from "./github-rules";

export const CHUNK_CHARS = 1_500;
export const CHUNK_OVERLAP = 200;

export type Chunk = { idx: number; label: string; text: string };

/** Lange Absätze hart teilen, möglichst an Satzgrenzen. */
function splitLong(p: string, max: number): string[] {
  if (p.length <= max) return [p];
  const out: string[] = [];
  let rest = p;
  while (rest.length > max) {
    const window = rest.slice(0, max);
    const cut = Math.max(window.lastIndexOf(". "), window.lastIndexOf("\n"), Math.floor(max * 0.6));
    out.push(rest.slice(0, cut + 1).trim());
    rest = rest.slice(cut + 1);
  }
  if (rest.trim()) out.push(rest.trim());
  return out;
}

/** Absätze zu Abschnitten bis CHUNK_CHARS bündeln, mit Überlappung zum vorigen Abschnitt. */
function pack(text: string): string[] {
  const paras = text
    .split(/\n\s*\n/)
    .map((p) => p.trim())
    .filter(Boolean)
    .flatMap((p) => splitLong(p, CHUNK_CHARS));
  const chunks: string[] = [];
  let cur = "";
  for (const p of paras) {
    if (cur && cur.length + p.length + 2 > CHUNK_CHARS) {
      chunks.push(cur);
      const tail = cur.slice(-CHUNK_OVERLAP);
      const start = tail.search(/\s/);
      cur = `${start >= 0 ? tail.slice(start + 1) : tail}\n\n${p}`;
    } else {
      cur = cur ? `${cur}\n\n${p}` : p;
    }
  }
  if (cur.trim()) chunks.push(cur);
  return chunks;
}

/** Excel: je Tabelle Zeilenblöcke, die Kopfzeile steht in jedem Abschnitt. */
function chunkSheets(text: string): { label: string; text: string }[] {
  const out: { label: string; text: string }[] = [];
  for (const section of text.split(/\n\n(?=## Tabelle „)/)) {
    const lines = section.split("\n");
    const title = /^## Tabelle „(.*)“/.exec(lines[0] ?? "")?.[1];
    const body = title ? lines.slice(1) : lines;
    // Eine einzelne Zeile (oder Kopfzeile) darf keinen Abschnitt sprengen: zu lange Abschnitte nimmt
    // das Einbettungsmodell nicht an, und ein solcher Abschnitt hielte das Einbetten aller übrigen auf.
    const cut = (s: string) => (s.length > CHUNK_CHARS ? `${s.slice(0, CHUNK_CHARS)} …` : s);
    const header = cut(body[0] ?? "");
    const rows = body.slice(1).map(cut);
    if (rows.length === 0) {
      if (body.join("").trim()) out.push({ label: title ? `Tabelle „${title}“` : "Tabelle", text: section.trim() });
      continue;
    }
    let block: string[] = [];
    let from = 2; // Zeile 1 ist die Kopfzeile
    const flush = (to: number) => {
      if (!block.length) return;
      const label = `${title ? `Tabelle „${title}“, ` : ""}Zeilen ${from}–${to}`;
      out.push({ label, text: `## ${label}\n${header}\n${block.join("\n")}` });
      block = [];
      from = to + 1;
    };
    let size = header.length;
    rows.forEach((row, i) => {
      if (size + row.length + 1 > CHUNK_CHARS && block.length) {
        flush(i + 1);
        size = header.length;
      }
      block.push(row);
      size += row.length + 1;
    });
    flush(rows.length + 1);
  }
  return out;
}

/** Zerlegt den gespeicherten Dateitext; Labels werden als Quelle genannt. */
export function chunkText(kind: string, text: string): Chunk[] {
  const parts: { label: string; text: string }[] = [];
  if (kind === "repo") {
    // GitHub-Code: je Datei eigene Abschnitte, benannt nach dem Pfad
    for (const f of splitRepo(text)) {
      const packed = pack(f.text);
      packed.forEach((c, i) => parts.push({ label: packed.length > 1 ? `${f.label} (Teil ${i + 1})` : f.label, text: c }));
    }
  } else if (kind === "xlsx") {
    parts.push(...chunkSheets(text));
  } else if (kind === "pdf" && text.includes("\f")) {
    text.split("\f").forEach((page, i) => {
      for (const c of pack(page)) parts.push({ label: `Seite ${i + 1}`, text: c });
    });
  } else {
    for (const c of pack(text.replace(/\f/g, "\n\n"))) parts.push({ label: "", text: c });
  }
  return parts.map((p, idx) => ({ idx, label: p.label || `Abschnitt ${idx + 1}`, text: p.text }));
}

/**
 * Suchbegriffe für Postgres to_tsquery('german', …): Wörter ab 3 Zeichen (Zahlen ab 2), ODER-
 * verknüpft – die Rangfolge macht ts_rank. Nur Buchstaben/Ziffern, daher keine Syntax-Fehler.
 */
export function orQuery(text: string, max = 24): string | null {
  const words = new Set<string>();
  for (const m of text.toLowerCase().matchAll(/[\p{L}\p{N}]+/gu)) {
    const w = m[0];
    if (w.length >= 3 || (/^\d+$/.test(w) && w.length >= 2)) words.add(w);
    if (words.size >= max) break;
  }
  return words.size ? [...words].join(" | ") : null;
}
