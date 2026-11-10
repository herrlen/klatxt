// Was Matomo von einer Seite erfährt: Adresse ohne IDs und Parameter, Titel ohne Inhalte.

const ID_ROUTES: [RegExp, string, string][] = [
  [/^\/c\/[^/]+/, "/c/:id", "Unterhaltung"],
  [/^\/p\/[^/]+/, "/p/:id", "Projekt"],
  [/^\/tarife\/rechnung\/[^/]+/, "/tarife/rechnung/:id", "Rechnung"],
];

const NAMES: Record<string, string> = {
  "/": "Chat",
  "/login": "Anmelden",
  "/registrieren": "Registrieren",
  "/passwort-vergessen": "Passwort vergessen",
  "/passwort-neu": "Neues Passwort",
  "/konto": "Konto & Daten",
  "/tarife": "Tarife",
  "/tarife/kuendigen": "Kündigen",
  "/sicherheit": "KI & Sicherheit",
};

/** Pfad für Matomo: IDs ersetzt, nur der Bereich (`modus=code`) bleibt als Parameter. */
export function trackedPath(pathname: string, modus: string | null): string {
  let path = pathname;
  for (const [re, repl] of ID_ROUTES) path = path.replace(re, repl);
  return modus === "code" ? `${path}?modus=code` : path;
}

/** Seitentitel für Matomo – fest, nie der Titel einer Unterhaltung. */
export function pageName(pathname: string): string {
  for (const [re, , name] of ID_ROUTES) if (re.test(pathname)) return name;
  return NAMES[pathname] ?? "Seite";
}

/**
 * Matomo-Einstellungen aus der Umgebung – ohne env(), weil das Layout auch beim Bauen (statische
 * Fehlerseite) läuft, wo die übrige Umgebung fehlt. Ungültig oder leer = kein Tracking.
 */
export function matomoConfig(e: Record<string, string | undefined> = process.env): { url: string; siteId: string } | null {
  const url = e.MATOMO_URL ?? "";
  const siteId = e.MATOMO_SITE_ID ?? "";
  if (!/^https:\/\/[a-z0-9.-]+\/$/.test(url) || !/^\d+$/.test(siteId)) return null;
  return { url, siteId };
}
