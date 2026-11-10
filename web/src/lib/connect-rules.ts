// Verbundene Apps – reine Regeln (ohne Datenbank), testbar.
import { createHash, randomBytes, timingSafeEqual } from "node:crypto";

export const CONNECT_APPS = {
  emuchat: { name: "emuchat", purpose: "Webbot, Zusammenfassungen und KI auf Boards" },
} as const;
export type ConnectApp = keyof typeof CONNECT_APPS;
export const isConnectApp = (v: unknown): v is ConnectApp => typeof v === "string" && Object.hasOwn(CONNECT_APPS, v);

export const CODE_TTL_MS = 5 * 60_000;
export const KEY_PREFIX = "klx_";

export const sha256 = (s: string) => createHash("sha256").update(s).digest("hex");
export const newCode = () => randomBytes(32).toString("base64url");
export const newKey = () => `${KEY_PREFIX}${randomBytes(32).toString("base64url")}`;

/** Rückkehr-Adresse muss genau der eingetragenen entsprechen (kein Präfix, keine Muster). */
export function redirectAllowed(uri: string, configured: string): boolean {
  if (!configured || uri !== configured) return false;
  try {
    const u = new URL(uri);
    return u.protocol === "https:" || u.hostname === "localhost" || u.hostname === "127.0.0.1";
  } catch {
    return false;
  }
}

/** Vergleich in konstanter Zeit (Geheimnis der App) */
export function sameSecret(given: string, expected: string): boolean {
  if (!expected || expected.length < 32) return false;
  const a = Buffer.from(sha256(given));
  const b = Buffer.from(sha256(expected));
  return timingSafeEqual(a, b);
}

/** Rückkehr nach dem Anmelden: nur eigene Pfade („/…“, nicht „//…“ oder „/\\…“) */
export function safeNext(next: string | null | undefined): string {
  if (!next || !next.startsWith("/") || next.startsWith("//") || next.startsWith("/\\")) return "/";
  return next;
}

/** Anzeigename aus der App säubern */
export const cleanLabel = (s: string | null | undefined) => (s ?? "").replace(/\s+/g, " ").trim().slice(0, 120);

/** Rückkehr-URL mit Parametern (Code oder Fehler, immer mit state) */
export function returnUrl(redirect: string, params: Record<string, string>): string {
  const u = new URL(redirect);
  for (const [k, v] of Object.entries(params)) u.searchParams.set(k, v);
  return u.toString();
}
