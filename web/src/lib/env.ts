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
  // Mailversand (Bestätigung, Passwort-Reset). Lokal: Mailpit aus docker-compose.yml.
  SMTP_HOST: z.string().min(1),
  SMTP_PORT: z.coerce.number().int().positive().default(465),
  SMTP_USER: z.string().default(""),
  SMTP_PASSWORD: z.string().default(""),
  MAIL_FROM: z.string().default("Klatxt <noreply@klatxt.de>"),
  // Google reCAPTCHA v3 (unsichtbar). Ohne beide Schlüssel ist das Captcha aus.
  RECAPTCHA_SITE_KEY: z.string().default(""),
  RECAPTCHA_SECRET: z.string().default(""),
});

let cached: z.output<typeof schema> | undefined;

/** Umgebung, beim ersten Zugriff geprüft (nicht beim Import – sonst bricht `next build`). */
export function env() {
  cached ??= schema.parse(process.env);
  return cached;
}
