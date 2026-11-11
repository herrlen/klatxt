// Konten aus anderen Apps (Variante C, 11.11.2026) – reine Regeln ohne Datenbank, testbar.
// emuchat gleicht seine Nutzer per E-Mail-Adresse mit Klatxt ab: ein Konto, ein Tarif, ein Kontingent.

export const ACCOUNT_APPS = {
  emuchat: { name: "emuchat", home: "/einstellungen/ki" },
} as const;
export type AccountApp = keyof typeof ACCOUNT_APPS;
export const isAccountApp = (v: unknown): v is AccountApp => typeof v === "string" && Object.hasOwn(ACCOUNT_APPS, v);

export const LOGIN_TOKEN_TTL_MS = 5 * 60_000;
/** Cookie, das nach einem Anmeldelink aus einer App „Zurück zu …“ anzeigt (1 Stunde) */
export const RETURN_COOKIE = "klx_app_return";
export const RETURN_COOKIE_MAX_AGE = 60 * 60;

export const normalizeEmail = (s: string) => s.trim().toLowerCase();

export type MatchDecision =
  /** Die App hat die Adresse nicht bestätigt: kein Abgleich (sonst könnte jemand fremde Tokens nutzen). */
  | "app_unverified"
  /** Es gibt ein Klatxt-Konto, aber unbestätigt: nicht verknüpfen – es könnte jemand anderem gehören. */
  | "klatxt_unverified"
  | "link"
  | "create";

/**
 * Abgleich nur mit bestätigter Adresse auf beiden Seiten. Ein unbestätigtes Klatxt-Konto mit derselben
 * Adresse wird nicht übernommen (wer es angelegt hat, hat nie gezeigt, dass ihm die Adresse gehört).
 */
export function matchDecision(existing: { emailVerified: boolean } | null, appVerified: boolean): MatchDecision {
  if (!appVerified) return "app_unverified";
  if (!existing) return "create";
  return existing.emailVerified ? "link" : "klatxt_unverified";
}

/** Ziele eines Anmeldelinks: nur Tarif und Konto, keine beliebigen Pfade. */
const LOGIN_TARGETS = ["/tarife", "/konto"];
export function loginTarget(next: string | null | undefined): string {
  if (!next) return "/tarife";
  try {
    const u = new URL(next, "https://klatxt.invalid");
    if (u.origin !== "https://klatxt.invalid" || !LOGIN_TARGETS.includes(u.pathname)) return "/tarife";
    return u.pathname + u.search;
  } catch {
    return "/tarife";
  }
}

/** „Zurück zu emuchat“: Startadresse der App (aus der Umgebung) + ihre Seite für KI-Tarife */
export function appReturnUrl(app: AccountApp, base: string): string | null {
  if (!base) return null;
  try {
    const u = new URL(ACCOUNT_APPS[app].home, base);
    return u.protocol === "https:" || u.hostname === "localhost" || u.hostname === "127.0.0.1" ? u.toString() : null;
  } catch {
    return null;
  }
}

/** Anzeigename aus der App: leer → Teil vor dem @ */
export function accountName(name: string | null | undefined, email: string): string {
  const n = (name ?? "").replace(/\s+/g, " ").trim().slice(0, 120);
  return n || email.split("@")[0]!.slice(0, 120);
}
