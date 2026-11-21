import type { NextConfig } from "next";

const dev = process.env.NODE_ENV !== "production";

// Wie emuchat: script-src braucht 'unsafe-inline' (RSC-Payload des App Routers). Einziger weiterer
// Host: das eigene Matomo (analytics.klatxt.de, cookielos) – sonst lädt Klatxt nichts von Dritten.
const MATOMO = "https://analytics.klatxt.de";
const base = [
  "default-src 'self'",
  "SCRIPT",
  "style-src 'self' 'unsafe-inline'",
  `img-src 'self' data: blob: ${MATOMO}`,
  "font-src 'self' data:",
  `connect-src 'self' ${MATOMO}`,
  "manifest-src 'self'",
  "object-src 'none'",
  "base-uri 'self'",
  "form-action 'self'",
  "frame-ancestors 'none'",
  "FRAME",
  ...(dev ? [] : ["upgrade-insecure-requests"]),
];

const script = `script-src 'self' 'unsafe-inline' ${MATOMO}${dev ? " 'unsafe-eval'" : ""}`;

// Überall dieselbe Richtlinie – auch das Captcha (ALTCHA) ist selbst gehostet.
const csp = base
  .map((d) => (d === "SCRIPT" ? script : d === "FRAME" ? "frame-src 'none'" : d))
  .join("; ");

const nextConfig: NextConfig = {
  output: "standalone",
  poweredByHeader: false,
  // Obergrenze für jeden Anfrage-Body (greift durch src/proxy.ts): 10 MB Datei plus Formular-Rahmen.
  // Größeres wird abgeschnitten und von der Route abgelehnt – auch ohne content-length.
  experimental: { proxyClientMaxBodySize: "11mb" },
  async headers() {
    const others = [
      { key: "X-Content-Type-Options", value: "nosniff" },
      { key: "X-Frame-Options", value: "DENY" },
      { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
      { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), payment=(), usb=()" },
      { key: "Cross-Origin-Opener-Policy", value: "same-origin" },
      ...(dev ? [] : [{ key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" }]),
    ];
    return [
      {
        source: "/:path*",
        headers: [{ key: "Content-Security-Policy", value: csp }, ...others],
      },
    ];
  },
};

export default nextConfig;
