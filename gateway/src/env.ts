import { z } from "zod";

const schema = z.object({
  PORT: z.coerce.number().int().positive().default(8080),
  MITTWALD_AI_BASE_URL: z.url().default("https://llm.aihosting.mittwald.de/v1"),
  MITTWALD_AI_API_KEY: z.string().default(""),
  AI_MOCK: z
    .enum(["true", "false"])
    .default("true")
    .transform((v) => v === "true"),
  GLOBAL_RPM_LIMIT: z.coerce.number().int().positive().default(25),
  // Größe des Token Buckets. Im ungünstigsten 60-s-Fenster gehen
  // GLOBAL_RPM_LIMIT + GLOBAL_RPM_BURST Anfragen raus (25 + 3 < 30 beim Starter-Tarif).
  GLOBAL_RPM_BURST: z.coerce.number().int().positive().default(3),
  MONTHLY_TOKEN_BUDGET: z.coerce.number().positive().default(5_000_000),
  REQUEST_TIMEOUT_MS: z.coerce.number().int().positive().default(300_000),
  MAX_QUEUE: z.coerce.number().int().positive().default(200),
  // "wawisys:<token>,emuchat:<token>" – ein Token je App
  APP_TOKENS: z.string().default(""),
  ADMIN_TOKEN: z.string().default(""),
  DATABASE_URL: z.string().default(""),
  BUDGET_WEBHOOK_URL: z.string().default(""),
  GATEWAY_CONFIG: z.string().default("config/gateway.yaml"),
  /** SearXNG im Stack für POST /v1/search, z. B. http://searxng:8080; leer = Websuche aus */
  SEARCH_URL: z.string().default(""),
});

export type Env = z.output<typeof schema>;

export function loadEnv(source: NodeJS.ProcessEnv = process.env): Env {
  const env = schema.parse(source);
  if (!env.AI_MOCK && !env.MITTWALD_AI_API_KEY) {
    throw new Error("AI_MOCK=false braucht MITTWALD_AI_API_KEY");
  }
  return env;
}

/** Liest APP_TOKENS in eine Zuordnung Token → App. */
export function parseAppTokens(raw: string): Map<string, string> {
  const tokens = new Map<string, string>();
  for (const part of raw.split(",").map((p) => p.trim()).filter(Boolean)) {
    const i = part.indexOf(":");
    const app = part.slice(0, i).trim();
    const token = part.slice(i + 1).trim();
    if (i <= 0 || !token) throw new Error("APP_TOKENS: erwartet app:token");
    if (token.length < 24) throw new Error(`APP_TOKENS: Token für ${app} ist zu kurz (mind. 24 Zeichen)`);
    if (tokens.has(token)) throw new Error("APP_TOKENS: ein Token ist doppelt vergeben");
    tokens.set(token, app);
  }
  return tokens;
}
