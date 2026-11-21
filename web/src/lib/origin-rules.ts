// Herkunftsprüfung für schreibende Anfragen an die eigene API (proxy.ts) – rein, damit testbar.
//
// Die Sitzung hängt an einem Cookie mit SameSite=Lax. Das schützt vor fremden Seiten, nicht aber vor
// einer Nachbar-Adresse unter klatxt.de (gleiche „Site“): Ein Skript dort könnte mit dem Cookie der
// Person einen Tarifwechsel oder eine Kündigung auslösen. Darum müssen schreibende Anfragen von der
// App selbst kommen.

/** Wege mit eigener Absicherung: Mollie-Webhook (ohne Browser), verbundene Apps (Schlüssel), Better Auth (prüft selbst). */
const EXEMPT = [/^\/api\/billing\/webhook$/, /^\/api\/v1\//, /^\/api\/auth\//];

export function allowedWrite(opts: {
  method: string;
  path: string;
  origin: string | null;
  secFetchSite: string | null;
  appUrl: string | undefined;
}): boolean {
  const method = opts.method.toUpperCase();
  if (method === "GET" || method === "HEAD" || method === "OPTIONS") return true;
  if (EXEMPT.some((re) => re.test(opts.path))) return true;
  if (opts.origin) {
    try {
      return opts.appUrl !== undefined && new URL(opts.origin).origin === new URL(opts.appUrl).origin;
    } catch {
      return false;
    }
  }
  // Ohne Origin: Browser nennen die Herkunft dann über Sec-Fetch-Site. Fehlt beides, ist es kein
  // Browser (curl, Skript) – dort gibt es kein fremdes Cookie, das missbraucht werden könnte.
  return opts.secFetchSite === null || opts.secFetchSite === "same-origin" || opts.secFetchSite === "none";
}
