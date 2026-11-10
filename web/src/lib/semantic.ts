// Bedeutungssuche (D2): Vektoren packen, vergleichen und mit der Volltextsuche zusammenführen.
// Bewusst ohne pgvector – gesucht wird immer nur in einem Projekt (höchstens ≈ 700 Abschnitte),
// das rechnet die App in Millisekunden. So bleibt das Datenbank-Image unverändert.

/** Qwen3-Embedding-8B liefert 4.096 Dimensionen; mittwald kürzt per `dimensions` auf 1.024. */
export const EMBED_DIM = 1024;
/** Abschnitte je Aufruf ans Gateway (64 × ≈ 1.500 Zeichen ≈ 2 s bei mittwald). */
export const EMBED_BATCH = 32;

/**
 * Qwen3-Embedding erwartet bei Suchanfragen eine Aufgabenbeschreibung, Dokumente bleiben ohne.
 * Gemessen: „Rücksendung … Geld zurück“ findet „Retouren … Erstattung“ (0,51 gegenüber 0,22/0,32).
 */
export function queryText(question: string): string {
  return `Instruct: Given a question, retrieve passages from the user's documents that answer it\nQuery: ${question.slice(-2_000)}`;
}

/** Auf Länge 1 bringen – dann ist das Skalarprodukt die Kosinus-Ähnlichkeit. */
export function normalize(v: ArrayLike<number>): Float32Array {
  const out = new Float32Array(v.length);
  let sum = 0;
  for (let i = 0; i < v.length; i++) sum += v[i]! * v[i]!;
  const len = Math.sqrt(sum) || 1;
  for (let i = 0; i < v.length; i++) out[i] = v[i]! / len;
  return out;
}

/** Vektor → Bytes für die Spalte `embedding` (float32, little endian, 4 KB bei 1.024 Dimensionen). */
export function packVector(v: ArrayLike<number>): Buffer {
  const f = normalize(v);
  return Buffer.from(f.buffer, f.byteOffset, f.byteLength);
}

export function unpackVector(b: Uint8Array): Float32Array {
  // Kopie, damit die Ausrichtung für Float32Array stimmt
  const copy = new Uint8Array(b.byteLength);
  copy.set(b);
  return new Float32Array(copy.buffer);
}

export function dot(a: Float32Array, b: Float32Array): number {
  const n = Math.min(a.length, b.length);
  let s = 0;
  for (let i = 0; i < n; i++) s += a[i]! * b[i]!;
  return s;
}

/** Die `limit` ähnlichsten Abschnitte (Ähnlichkeit ≥ minScore), beste zuerst. */
export function topBySimilarity<T extends { vec: Float32Array }>(
  query: Float32Array,
  items: T[],
  limit = 40,
  minScore = 0.2,
): (T & { score: number })[] {
  return items
    .map((it) => ({ ...it, score: dot(query, it.vec) }))
    .filter((it) => it.score >= minScore)
    .sort((a, b) => b.score - a.score)
    .slice(0, limit);
}

/**
 * Reciprocal Rank Fusion: führt mehrere Ranglisten (Volltext, Bedeutung) zusammen, ohne ihre
 * unvergleichbaren Punktzahlen zu mischen. Wer in beiden Listen weit oben steht, gewinnt.
 */
export function fuse(lists: string[][], k = 60): string[] {
  const score = new Map<string, number>();
  for (const list of lists) {
    list.forEach((id, rank) => score.set(id, (score.get(id) ?? 0) + 1 / (k + rank + 1)));
  }
  return [...score.entries()].sort((a, b) => b[1] - a[1]).map(([id]) => id);
}
