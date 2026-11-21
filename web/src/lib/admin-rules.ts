// Verwaltung: reine Regeln (wer darf, was ist eine gültige Aktion) – ohne Datenbank, testbar.
import { z } from "zod";

/** Adressen aus ADMIN_EMAILS (kommagetrennt), klein geschrieben. */
export function adminList(raw: string): string[] {
  return raw
    .split(",")
    .map((s) => s.trim().toLowerCase())
    .filter((s) => s.includes("@"));
}

/** Zugriff nur mit bestätigter Adresse aus der Liste. */
export function isAdmin(user: { email: string; emailVerified?: boolean | null } | null | undefined, raw: string): boolean {
  if (!user || user.emailVerified === false) return false;
  return adminList(raw).includes(user.email.trim().toLowerCase());
}

/** Tarife, die die Verwaltung von Hand setzen darf („free“ = Zuordnung entfernen). */
export const MANUAL_TIERS = ["free", "pro", "max", "business"] as const;

export const adminAction = z.discriminatedUnion("action", [
  z.object({ action: z.literal("ban"), reason: z.string().trim().min(3, "Bitte gib einen Grund an.").max(500) }),
  z.object({ action: z.literal("unban") }),
  z.object({ action: z.literal("verify_mail") }),
  z.object({ action: z.literal("password_link") }),
  z.object({ action: z.literal("tier"), tier: z.enum(MANUAL_TIERS) }),
]);
export type AdminAction = z.output<typeof adminAction>;

export const PAGE_SIZE = 50;

/** Suchbegriff für E-Mail oder Name: ohne Platzhalter von außen, höchstens 100 Zeichen. */
export function searchPattern(q: string | null | undefined): string | null {
  const t = (q ?? "").trim().slice(0, 100);
  if (!t) return null;
  return `%${t.replace(/[\\%_]/g, (c) => `\\${c}`)}%`;
}

/** Seitenzahl aus der Adresse (ab 1). */
export const pageOf = (raw: string | null | undefined) => {
  const n = Number.parseInt(raw ?? "1", 10);
  return Number.isFinite(n) && n >= 1 && n <= 10_000 ? n : 1;
};
