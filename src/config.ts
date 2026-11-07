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
          }),
        )
        .default({}),
      tenants: z.record(z.string(), z.number().positive()).default({}),
    })
    .prefault({}),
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

export function parseConfig(raw: unknown): GatewayConfig {
  return configSchema.parse(raw);
}

export function loadConfig(path: string): GatewayConfig {
  return parseConfig(parse(readFileSync(path, "utf8")));
}
