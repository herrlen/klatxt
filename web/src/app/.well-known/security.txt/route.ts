import { env } from "@/lib/env";

export const dynamic = "force-dynamic";

/**
 * RFC 9116. ENTWURF: Kontakt ist noch ein Platzhalter – deshalb wie /sicherheit erst mit
 * LEGAL_PAGES_LIVE=true erreichbar. Expires läuft immer 180 Tage voraus (RFC: höchstens ein Jahr).
 */
export function GET() {
  const e = env();
  if (!e.LEGAL_PAGES_LIVE) return new Response("Not Found", { status: 404 });
  const expires = new Date(Date.now() + 180 * 86_400_000).toISOString().replace(/\.\d{3}Z$/, "Z");
  const base = new URL(e.APP_URL).origin;
  const body = [
    "Contact: mailto:[security@klatxt.de]",
    `Expires: ${expires}`,
    "Preferred-Languages: de, en",
    `Canonical: ${base}/.well-known/security.txt`,
    `Policy: ${base}/sicherheit`,
    "",
  ].join("\n");
  return new Response(body, { headers: { "content-type": "text/plain; charset=utf-8", "cache-control": "max-age=3600" } });
}
