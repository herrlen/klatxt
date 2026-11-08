import "server-only";
import { z } from "zod";

const schema = z.object({
  APP_URL: z.url(),
  DATABASE_URL: z.string().min(1),
  AUTH_SECRET: z.string().min(32),
  GATEWAY_URL: z.url(),
  GATEWAY_TOKEN: z.string().min(24),
  NODE_ENV: z.string().default("development"),
});

let cached: z.output<typeof schema> | undefined;

/** Umgebung, beim ersten Zugriff geprüft (nicht beim Import – sonst bricht `next build`). */
export function env() {
  cached ??= schema.parse(process.env);
  return cached;
}
