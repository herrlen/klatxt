import "server-only";
import { z } from "zod";

const flag = z
  .enum(["true", "false"])
  .default("false")
  .transform((v) => v === "true");

const schema = z.object({
  APP_URL: z.url(),
  DATABASE_URL: z.string().min(1),
  AUTH_SECRET: z.string().min(32),
  GATEWAY_URL: z.url(),
  GATEWAY_TOKEN: z.string().min(24),
  NODE_ENV: z.string().default("development"),
  /** Selbstregistrierung. Zu, bis Len sie öffnet (Konten sonst per scripts/create-user.ts). */
  REGISTRATION_OPEN: flag,
  // Bezahlung (Mollie). Ohne BILLING_ENABLED oder Schlüssel ist Buchen aus. Ein Live-Schlüssel
  // (live_…) wirkt nur zusätzlich mit BILLING_LIVE=true – erst nach Lens Freigabe.
  BILLING_ENABLED: flag,
  BILLING_LIVE: flag,
  MOLLIE_API_KEY: z.string().default(""),
  /** Nur für lokale Tests gegen einen Nachbau; Live-Schlüssel nutzen immer api.mollie.com */
  MOLLIE_API_URL: z.string().default("https://api.mollie.com/v2"),
  // Rechtstexte im Entwurf (/sicherheit, security.txt): erst nach Anwaltsfreigabe auf true
  LEGAL_PAGES_LIVE: flag,
  // Matomo (analytics.klatxt.de, cookielos). Leer = kein Tracking (lokal, Tests).
  MATOMO_URL: z.union([z.url().refine((u) => u.endsWith("/")), z.literal("")]).default(""),
  MATOMO_SITE_ID: z.string().regex(/^\d*$/).default(""),
  // Mailversand (Bestätigung, Passwort-Reset). Lokal: Mailpit aus docker-compose.yml.
  SMTP_HOST: z.string().min(1),
  SMTP_PORT: z.coerce.number().int().positive().default(465),
  SMTP_USER: z.string().default(""),
  SMTP_PASSWORD: z.string().default(""),
  MAIL_FROM: z.string().default("Klatxt <noreply@klatxt.de>"),
});

let cached: z.output<typeof schema> | undefined;

/** Umgebung, beim ersten Zugriff geprüft (nicht beim Import – sonst bricht `next build`). */
export function env() {
  cached ??= schema.parse(process.env);
  return cached;
}
