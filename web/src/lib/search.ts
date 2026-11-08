// Suche in Unterhaltungen: reine Hilfsfunktionen (ohne Datenbank, testbar).

/** % und _ im Suchbegriff wörtlich nehmen */
export const likePattern = (q: string) => `%${q.replace(/[\\%_]/g, (c) => `\\${c}`)}%`;

/** Ausschnitt von etwa 120 Zeichen um die erste Fundstelle, Zeilenumbrüche geglättet. */
export function snippetOf(text: string, q: string, width = 120): string {
  const flat = text.replace(/\s+/g, " ");
  const at = flat.toLowerCase().indexOf(q.toLowerCase());
  if (at < 0) return flat.slice(0, width);
  const start = Math.max(0, at - Math.floor((width - q.length) / 2));
  const end = Math.min(flat.length, start + width);
  return `${start > 0 ? "…" : ""}${flat.slice(start, end)}${end < flat.length ? "…" : ""}`;
}
