// Gemeinsame Regeln für Apps, die Server zu Server mit Klatxt sprechen (Variante C, app-accounts.ts) –
// rein, ohne Datenbank, testbar.
import { createHash, timingSafeEqual } from "node:crypto";

export const sha256 = (s: string) => createHash("sha256").update(s).digest("hex");

/** Vergleich in konstanter Zeit (Geheimnis der App, mindestens 32 Zeichen) */
export function sameSecret(given: string, expected: string): boolean {
  if (!expected || expected.length < 32) return false;
  const a = Buffer.from(sha256(given));
  const b = Buffer.from(sha256(expected));
  return timingSafeEqual(a, b);
}

/** Bearer-Schlüssel aus der Anfrage */
export function bearer(req: Request): string {
  const h = req.headers.get("authorization") ?? "";
  return h.toLowerCase().startsWith("bearer ") ? h.slice(7).trim() : "";
}

/**
 * Rückkehr nach dem Anmelden: nur eigene Pfade („/…“). Browser streichen Tab und Zeilenumbruch aus
 * Adressen und lesen „\“ wie „/“ – „/\t/evil.example“ wäre sonst eine fremde Seite. Darum: keine
 * Steuerzeichen, kein Backslash, und die Adresse muss auf demselben Ursprung bleiben.
 */
export function safeNext(next: string | null | undefined): string {
  if (!next || next.length > 500 || !next.startsWith("/") || /[\u0000-\u0020\u007f\\]/.test(next)) return "/";
  try {
    const base = "https://klatxt.invalid";
    const url = new URL(next, base);
    if (url.origin !== base) return "/";
  } catch {
    return "/";
  }
  return next;
}
