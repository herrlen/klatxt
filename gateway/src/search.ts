// Websuche für die Apps (POST /v1/search): Treffer aus der eigenen SearXNG-Instanz im Stack, auf
// Wunsch mit dem Text der ersten Seiten. Seiten holt das Gateway selbst – nur öffentliche Adressen
// (kein Zugriff ins interne Netz), mit Zeit- und Größenlimit, ohne Cookies.
import { lookup } from "node:dns";
import { request as httpRequest, type IncomingMessage } from "node:http";
import { request as httpsRequest } from "node:https";
import { BlockList, isIP } from "node:net";

export type SearchResult = { title: string; url: string; snippet: string; content?: string };
export type SearchFn = (query: string, opts: { fetch: number; language: string }) => Promise<SearchResult[]>;

export const MAX_RESULTS = 6;
export const PAGE_CHARS = 6_000;
const PAGE_BYTES = 1_500_000;
const PAGE_TIMEOUT_MS = 6_000;
const SEARCH_TIMEOUT_MS = 10_000;

// --- Adressen ------------------------------------------------------------------------------

const PRIVATE_V4: [string, number][] = [
  ["0.0.0.0", 8],
  ["10.0.0.0", 8],
  ["100.64.0.0", 10], // CGNAT
  ["127.0.0.0", 8],
  ["169.254.0.0", 16], // link-local (Metadaten-Dienste)
  ["172.16.0.0", 12],
  ["192.0.0.0", 16],
  ["192.168.0.0", 16],
  ["198.18.0.0", 15],
  ["224.0.0.0", 3], // Multicast und reserviert
];
const PRIVATE_V6: [string, number][] = [
  ["::", 128],
  ["::1", 128],
  ["::", 96], // IPv4-kompatibel (veraltet)
  ["64:ff9b::", 96], // NAT64
  ["64:ff9b:1::", 48],
  ["2001:db8::", 32], // Dokumentation
  ["2002::", 16], // 6to4 – trägt eine IPv4-Adresse
  ["fc00::", 7], // ULA
  ["fe80::", 10], // link-local
  ["fec0::", 10], // site-local (veraltet)
  ["ff00::", 8], // Multicast
];
const blocked = new BlockList();
for (const [net, prefix] of PRIVATE_V4) blocked.addSubnet(net, prefix, "ipv4");
for (const [net, prefix] of PRIVATE_V6) blocked.addSubnet(net, prefix, "ipv6");

/** IPv4-Adresse aus einer IPv4-in-IPv6-Adresse (::ffff:…), in jeder Schreibweise; sonst undefined. */
function mappedV4(ip: string): string | undefined {
  const dotted = /^::ffff:(\d+\.\d+\.\d+\.\d+)$/i.exec(ip);
  if (dotted) return dotted[1];
  const hex = /^::ffff:([0-9a-f]{1,4}):([0-9a-f]{1,4})$/i.exec(ip);
  if (!hex) return undefined;
  const hi = parseInt(hex[1]!, 16);
  const lo = parseInt(hex[2]!, 16);
  return `${hi >> 8}.${hi & 255}.${lo >> 8}.${lo & 255}`;
}

/** true für Adressen im öffentlichen Internet (IPv4 und IPv6). */
export function isPublicIp(ip: string): boolean {
  const v = isIP(ip);
  if (v === 4) return !blocked.check(ip, "ipv4");
  if (v === 6) {
    // „::ffff:7f00:1“ ist 127.0.0.1 – so schreibt die URL-Klasse „[::ffff:127.0.0.1]“ um.
    const v4 = mappedV4(ip);
    if (v4 !== undefined) return isPublicIp(v4);
    return !blocked.check(ip, "ipv6");
  }
  return false;
}

/** DNS-Auflösung, die interne Ziele ablehnt – wird beim Verbindungsaufbau benutzt (kein Rebinding). */
function publicLookup(
  hostname: string,
  options: object,
  cb: (err: NodeJS.ErrnoException | null, address: string | { address: string; family: number }[], family?: number) => void,
) {
  lookup(hostname, { all: true }, (err, addresses) => {
    if (err) return cb(err, "");
    const ok = addresses.filter((a) => isPublicIp(a.address));
    if (ok.length === 0 || ok.length !== addresses.length) {
      return cb(Object.assign(new Error("blocked address"), { code: "EBLOCKED" }), "");
    }
    if ((options as { all?: boolean }).all) return cb(null, ok);
    cb(null, ok[0]!.address, ok[0]!.family);
  });
}

// --- HTML → Text -------------------------------------------------------------------------------

const ENTITIES: Record<string, string> = { amp: "&", lt: "<", gt: ">", quot: '"', apos: "'", nbsp: " ", shy: "" };

function decode(s: string): string {
  return s.replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, (m, e: string) => {
    if (e[0] === "#") {
      const n = e[1] === "x" || e[1] === "X" ? parseInt(e.slice(2), 16) : parseInt(e.slice(1), 10);
      return Number.isFinite(n) && n > 0 && n < 0x110000 ? String.fromCodePoint(n) : "";
    }
    return ENTITIES[e.toLowerCase()] ?? m;
  });
}

/** Lesbarer Text einer HTML-Seite: ohne Skripte, Stile, Navigation; Absätze bleiben erhalten. */
export function htmlToText(html: string, max = PAGE_CHARS): string {
  let s = html
    .replace(/<!--[\s\S]*?-->/g, " ")
    .replace(/<(script|style|noscript|svg|template|iframe|head|nav|footer|header|aside|form)\b[\s\S]*?<\/\1\s*>/gi, " ");
  const main = /<(main|article)\b[^>]*>([\s\S]*?)<\/\1\s*>/i.exec(s);
  if (main && main[2]!.length > 500) s = main[2]!;
  s = s
    .replace(/<(br|\/p|\/div|\/li|\/h[1-6]|\/tr|\/section|\/article)\b[^>]*>/gi, "\n")
    .replace(/<li\b[^>]*>/gi, "\n- ")
    .replace(/<[^>]+>/g, " ");
  s = decode(s)
    .replace(/[ \t\f\v ]+/g, " ")
    .replace(/ *\n */g, "\n")
    .replace(/\n{3,}/g, "\n\n")
    .trim();
  return s.length > max ? `${s.slice(0, max)} …` : s;
}

// --- Seiten holen ------------------------------------------------------------------------------

function get(url: URL, timeoutMs: number, signal: AbortSignal): Promise<IncomingMessage> {
  return new Promise((resolve, reject) => {
    const req = (url.protocol === "https:" ? httpsRequest : httpRequest)(
      url,
      {
        method: "GET",
        lookup: publicLookup as never,
        headers: {
          "user-agent": "Mozilla/5.0 (compatible; KlatxtBot/1.0; +https://klatxt.de)",
          accept: "text/html,application/xhtml+xml,text/plain;q=0.9",
          "accept-language": "de,en;q=0.7",
        },
        timeout: timeoutMs,
        // Harte Frist für Verbindung, Kopfzeilen und Inhalt – `timeout` allein misst nur Leerlauf.
        signal,
      },
      resolve,
    );
    req.on("timeout", () => req.destroy(new Error("timeout")));
    req.on("error", reject);
    req.end();
  });
}

/** Text einer öffentlichen Seite (höchstens 3 Weiterleitungen); null, wenn nicht lesbar. */
export async function fetchPageText(raw: string, max = PAGE_CHARS): Promise<string | null> {
  let url: URL;
  try {
    url = new URL(raw);
  } catch {
    return null;
  }
  const deadline = Date.now() + PAGE_TIMEOUT_MS;
  const signal = AbortSignal.timeout(PAGE_TIMEOUT_MS);
  for (let hop = 0; hop <= 3; hop++) {
    if (url.protocol !== "https:" && url.protocol !== "http:") return null;
    if (url.username || url.password) return null;
    if (isIP(url.hostname.replace(/^\[|\]$/g, "")) && !isPublicIp(url.hostname.replace(/^\[|\]$/g, ""))) return null;
    let res: IncomingMessage;
    try {
      res = await get(url, Math.max(500, deadline - Date.now()), signal);
    } catch {
      return null;
    }
    const status = res.statusCode ?? 0;
    if (status >= 300 && status < 400 && res.headers.location) {
      res.resume();
      try {
        url = new URL(res.headers.location, url);
      } catch {
        return null;
      }
      continue;
    }
    const type = String(res.headers["content-type"] ?? "");
    if (status !== 200 || !/text\/html|application\/xhtml|text\/plain/.test(type)) {
      res.resume();
      return null;
    }
    const chunks: Buffer[] = [];
    let size = 0;
    try {
      for await (const chunk of res) {
        size += (chunk as Buffer).length;
        if (size > PAGE_BYTES) break;
        chunks.push(chunk as Buffer);
        if (Date.now() > deadline) break;
      }
    } catch {
      return null;
    } finally {
      res.destroy();
    }
    const body = Buffer.concat(chunks).toString("utf8");
    const text = type.includes("text/plain") ? body.slice(0, max) : htmlToText(body, max);
    return text.length >= 200 ? text : null;
  }
  return null;
}

// --- SearXNG -------------------------------------------------------------------------------------

type SearxResult = { title?: unknown; url?: unknown; content?: unknown };

/** Treffer aus der SearXNG-Antwort: nur http(s), ohne Doppelte, höchstens MAX_RESULTS. */
export function parseSearx(data: unknown): SearchResult[] {
  const rows = ((data as { results?: SearxResult[] })?.results ?? []) as SearxResult[];
  const seen = new Set<string>();
  const out: SearchResult[] = [];
  for (const r of rows) {
    const url = typeof r.url === "string" ? r.url : "";
    if (!/^https?:\/\//i.test(url) || seen.has(url)) continue;
    seen.add(url);
    out.push({
      title: decode(String(r.title ?? "")).slice(0, 200),
      url: url.slice(0, 2000),
      snippet: decode(String(r.content ?? "")).replace(/\s+/g, " ").trim().slice(0, 500),
    });
    if (out.length >= MAX_RESULTS) break;
  }
  return out;
}

/** Suche über die SearXNG-Instanz unter `baseUrl` (intern im Stack). */
export function createSearch(baseUrl: string, fetchPage = fetchPageText): SearchFn {
  const base = baseUrl.replace(/\/+$/, "");
  return async (query, opts) => {
    const u = new URL(`${base}/search`);
    u.searchParams.set("q", query);
    u.searchParams.set("format", "json");
    u.searchParams.set("language", opts.language);
    u.searchParams.set("safesearch", "1");
    const res = await fetch(u, { signal: AbortSignal.timeout(SEARCH_TIMEOUT_MS), headers: { accept: "application/json" } });
    if (!res.ok) throw new Error(`searxng ${res.status}`);
    const results = parseSearx(await res.json());
    const n = Math.min(opts.fetch, results.length);
    const pages = await Promise.all(results.slice(0, n).map((r) => fetchPage(r.url).catch(() => null)));
    pages.forEach((text, i) => {
      if (text) results[i]!.content = text;
    });
    return results;
  };
}
