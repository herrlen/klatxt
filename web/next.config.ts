import type { NextConfig } from "next";

const dev = process.env.NODE_ENV !== "production";

// Wie emuchat: script-src braucht 'unsafe-inline' (RSC-Payload des App Routers). Keine fremden
// Hosts – Klatxt lädt nichts von Dritten, auch kein Tracking.
const base = [
  "default-src 'self'",
  "SCRIPT",
  "style-src 'self' 'unsafe-inline'",
  "img-src 'self' data: blob:",
  "font-src 'self' data:",
  "connect-src 'self'",
  "manifest-src 'self'",
  "object-src 'none'",
  "base-uri 'self'",
  "form-action 'self'",
  "frame-ancestors 'none'",
  "FRAME",
  ...(dev ? [] : ["upgrade-insecure-requests"]),
];

const script = `script-src 'self' 'unsafe-inline'${dev ? " 'unsafe-eval'" : ""}`;
const policy = (extraScript: string, frame: string) =>
  base
    .map((d) => (d === "SCRIPT" ? `${script}${extraScript}` : d === "FRAME" ? frame : d))
    .join("; ")
    .replace("connect-src 'self'", `connect-src 'self'${extraScript}`);

// Überall: keine fremden Hosts. Nur auf den Anmelde-Seiten Google reCAPTCHA (wenn eingeschaltet).
const csp = policy("", "frame-src 'none'");
const cspAuth = policy(" https://www.google.com https://www.gstatic.com", "frame-src https://www.google.com");
const AUTH_PAGES = ["/login", "/registrieren", "/passwort-vergessen"];

const nextConfig: NextConfig = {
  output: "standalone",
  poweredByHeader: false,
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
      ...AUTH_PAGES.map((source) => ({
        source,
        headers: [{ key: "Content-Security-Policy", value: cspAuth }, ...others],
      })),
      {
        // Alle anderen Pfade (Next prüft Regeln der Reihe nach; die letzte passende gewinnt je Header)
        source: "/((?!login$|registrieren$|passwort-vergessen$).*)",
        headers: [
          { key: "Content-Security-Policy", value: csp },
          ...others,
        ],
      },
    ];
  },
};

export default nextConfig;
