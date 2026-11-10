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
