import { readFileSync } from "node:fs";
import { parse } from "yaml";
import { z } from "zod";

export const KINDS = ["chat", "embed", "transcribe", "ocr"] as const;
export type Kind = (typeof KINDS)[number];
export type Priority = "high" | "low";

const taskSchema = z.object({
  model: z.string().min(1),
  factor: z.number().positive(),
  kind: z.enum(KINDS),
  priority: z.enum(["high", "low"]).default("low"),
  // Feste Modellparameter (z. B. chat_template_kwargs gegen das Nachdenken);
  // Werte aus der Anfrage haben Vorrang.
  params: z.record(z.string(), z.unknown()).default({}),
});

const configSchema = z.object({
  tasks: z.record(z.string(), taskSchema),
  budgets: z
    .object({
      warn_at: z.number().gt(0).max(1).default(0.8),
      apps: z
        .record(
          z.string(),
          z.object({
            monthly: z.number().positive().optional(),
            tenant_monthly: z.number().positive().optional(),
            /** Höchstens so viele Anfragen pro Minute für diese App (Anteil am globalen Limit) */
            rpm: z.number().int().positive().optional(),
            /**
             * Tarife einer anderen App mitbenutzen (z. B. emuchat → klatxt): Tenant-ID ist das Konto
             * dort, es gelten dessen Tarif und Kontingent, und der Verbrauch beider Apps zählt
             * zusammen (ein Topf). tenant_monthly gilt dann nicht.
             */
            tiers_from: z.string().min(1).optional(),
          }),
        )
        .default({}),
      tenants: z.record(z.string(), z.number().positive()).default({}),
    })
    .prefault({}),
  /**
   * Tarife je App (z. B. Klatxt Free/Plus/Pro). Für Apps mit Tarifen ersetzt
   * das Kontingent des Tarifs das tenant_monthly-Budget, und nur die Tasks des
   * Tarifs sind erlaubt.
   */
  tiers: z
    .record(
      z.string(),
      z.object({
        default: z.string(),
        time_zone: z.string().default("Europe/Berlin"),
        groups: z.record(
          z.string(),
          z.object({
            period: z.enum(["day", "month"]),
            // 0 und keine Tasks = gesperrt (z. B. Konto in der App gesperrt)
            budget: z.number().nonnegative(),
            tasks: z.array(z.string()),
            priority: z.enum(["high", "low"]).default("high"),
            /** Eigene Meldungen dieses Tarifs statt der gemeinsamen (z. B. „Konto gesperrt“) */
            messages: z
              .object({ task_not_in_tier: z.string().optional(), quota_exhausted: z.string().optional() })
              .optional(),
          }),
        ),
        messages: z
          .object({
            task_not_in_tier: z.string().default("Dieses Modell ist in deinem Tarif nicht enthalten."),
            quota_exhausted: z.string().default("Dein Kontingent ist aufgebraucht."),
            unavailable: z.string().default("Der KI-Dienst ist gerade ausgelastet. Bitte versuche es später erneut."),
          })
          .prefault({}),
      }),
    )
    .default({}),
  cache: z
    .object({
      ttl_seconds: z.number().int().positive().default(86_400),
      max_entries: z.number().int().positive().default(1000),
      disabled_apps: z.array(z.string()).default([]),
    })
    .prefault({}),
});

export type GatewayConfig = z.output<typeof configSchema>;
export type TaskConfig = z.output<typeof taskSchema>;

export type TierConfig = GatewayConfig["tiers"][string];

export function parseConfig(raw: unknown): GatewayConfig {
  const config = configSchema.parse(raw);
  for (const [app, a] of Object.entries(config.budgets.apps)) {
    if (a.tiers_from === undefined) continue;
    if (!Object.hasOwn(config.tiers, a.tiers_from)) {
      throw new Error(`budgets.apps.${app}.tiers_from: ${a.tiers_from} hat keine Tarife`);
    }
    if (Object.hasOwn(config.tiers, app)) throw new Error(`budgets.apps.${app}: eigene Tarife und tiers_from zugleich`);
  }
  for (const [app, tier] of Object.entries(config.tiers)) {
    if (!Object.hasOwn(tier.groups, tier.default)) {
      throw new Error(`tiers.${app}: Standardtarif ${tier.default} fehlt unter groups`);
    }
    new Intl.DateTimeFormat("de-DE", { timeZone: tier.time_zone }); // wirft bei unbekannter Zone
    for (const [name, group] of Object.entries(tier.groups)) {
      for (const task of group.tasks) {
        if (!Object.hasOwn(config.tasks, task)) throw new Error(`tiers.${app}.${name}: unbekannter Task ${task}`);
      }
    }
  }
  return config;
}

export function loadConfig(path: string): GatewayConfig {
  return parseConfig(parse(readFileSync(path, "utf8")));
}
