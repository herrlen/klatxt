import { readFileSync, readdirSync } from "node:fs";
import { join } from "node:path";
import postgres from "postgres";
import type { BudgetUsage } from "./budget.js";

export interface UsageRow {
  app: string;
  tenant_id: string;
  task: string;
  model: string;
  prompt_tokens: number;
  completion_tokens: number;
  weighted_tokens: number;
  created_at: Date;
}

export interface ReportRow {
  app: string;
  tenant_id: string;
  task: string;
  requests: number;
  prompt_tokens: number;
  completion_tokens: number;
  weighted_tokens: number;
}

export interface UsageStore {
  record(row: UsageRow): Promise<void>;
  /** Verbrauch (weighted_tokens) seit `since`: gesamt, App, Tenant der App. */
  totals(since: Date, app: string, tenant: string): Promise<BudgetUsage>;
  report(since: Date): Promise<ReportRow[]>;
  close(): Promise<void>;
}

/** Für Tests und den Mock-Betrieb ohne Datenbank. Nach einem Neustart leer. */
export class MemoryStore implements UsageStore {
  readonly rows: UsageRow[] = [];

  async record(row: UsageRow): Promise<void> {
    this.rows.push(row);
  }

  async totals(since: Date, app: string, tenant: string): Promise<BudgetUsage> {
    const usage = { global: 0, app: 0, tenant: 0 };
    for (const r of this.rows) {
      if (r.created_at < since) continue;
      usage.global += r.weighted_tokens;
      if (r.app === app) {
        usage.app += r.weighted_tokens;
        if (r.tenant_id === tenant) usage.tenant += r.weighted_tokens;
      }
    }
    return usage;
  }

  async report(since: Date): Promise<ReportRow[]> {
    const groups = new Map<string, ReportRow>();
    for (const r of this.rows) {
      if (r.created_at < since) continue;
      const key = JSON.stringify([r.app, r.tenant_id, r.task]);
      const g = groups.get(key) ?? {
        app: r.app,
        tenant_id: r.tenant_id,
        task: r.task,
        requests: 0,
        prompt_tokens: 0,
        completion_tokens: 0,
        weighted_tokens: 0,
      };
      g.requests += 1;
      g.prompt_tokens += r.prompt_tokens;
      g.completion_tokens += r.completion_tokens;
      g.weighted_tokens += r.weighted_tokens;
      groups.set(key, g);
    }
    return [...groups.values()];
  }

  async close(): Promise<void> {}
}

export class PostgresStore implements UsageStore {
  private readonly sql: postgres.Sql;

  constructor(url: string) {
    this.sql = postgres(url, { max: 5, idle_timeout: 30, onnotice: () => {} });
  }

  /** Spielt alle Dateien aus migrations/ in Namensreihenfolge ein (idempotent geschrieben). */
  async migrate(dir = "migrations"): Promise<void> {
    for (const file of readdirSync(dir).filter((f) => f.endsWith(".sql")).sort()) {
      await this.sql.unsafe(readFileSync(join(dir, file), "utf8"));
    }
  }

  async record(row: UsageRow): Promise<void> {
    await this.sql`
      insert into ai_usage (app, tenant_id, task, model, prompt_tokens, completion_tokens, weighted_tokens, created_at)
      values (${row.app}, ${row.tenant_id}, ${row.task}, ${row.model}, ${Math.round(row.prompt_tokens)},
              ${Math.round(row.completion_tokens)}, ${row.weighted_tokens}, ${row.created_at})`;
  }

  async totals(since: Date, app: string, tenant: string): Promise<BudgetUsage> {
    const [r] = await this.sql<{ global: string; app: string; tenant: string }[]>`
      select coalesce(sum(weighted_tokens), 0) as global,
             coalesce(sum(weighted_tokens) filter (where app = ${app}), 0) as app,
             coalesce(sum(weighted_tokens) filter (where app = ${app} and tenant_id = ${tenant}), 0) as tenant
      from ai_usage where created_at >= ${since}`;
    return { global: Number(r?.global ?? 0), app: Number(r?.app ?? 0), tenant: Number(r?.tenant ?? 0) };
  }

  async report(since: Date): Promise<ReportRow[]> {
    const rows = await this.sql<Record<keyof ReportRow, string>[]>`
      select app, tenant_id, task, count(*) as requests,
             sum(prompt_tokens) as prompt_tokens, sum(completion_tokens) as completion_tokens,
             sum(weighted_tokens) as weighted_tokens
      from ai_usage where created_at >= ${since}
      group by app, tenant_id, task`;
    return rows.map((r) => ({
      app: r.app,
      tenant_id: r.tenant_id,
      task: r.task,
      requests: Number(r.requests),
      prompt_tokens: Number(r.prompt_tokens),
      completion_tokens: Number(r.completion_tokens),
      weighted_tokens: Number(r.weighted_tokens),
    }));
  }

  async close(): Promise<void> {
    await this.sql.end({ timeout: 5 });
  }
}
