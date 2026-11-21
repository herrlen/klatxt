// Läuft vor jeder API-Anfrage: schreibende Anfragen müssen von der App selbst kommen (origin-rules.ts).
// Nebenbei begrenzt Next mit einer Proxy-Datei die Größe jedes Anfrage-Bodys
// (experimental.proxyClientMaxBodySize in next.config.ts) – auch ohne content-length.
import { NextResponse, type NextRequest } from "next/server";
import { allowedWrite } from "@/lib/origin-rules";

export function proxy(req: NextRequest) {
  const ok = allowedWrite({
    method: req.method,
    path: req.nextUrl.pathname,
    origin: req.headers.get("origin"),
    secFetchSite: req.headers.get("sec-fetch-site"),
    appUrl: process.env.APP_URL,
  });
  if (ok) return NextResponse.next();
  console.warn(JSON.stringify({ event: "request.foreign_origin", path: req.nextUrl.pathname }));
  return NextResponse.json(
    { error: { code: "foreign_origin", message: "Diese Anfrage kam nicht aus Klatxt und wurde abgelehnt." } },
    { status: 403 },
  );
}

export const config = { matcher: "/api/:path*" };
