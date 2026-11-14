import { createApp } from "../src/app.js";
import type { SearchFn } from "../src/search.js";
import { BudgetGuard, type Notifier } from "../src/budget.js";
import { ResponseCache } from "../src/cache.js";
import { loadConfig, parseConfig, type GatewayConfig } from "../src/config.js";
import { silentLogger } from "../src/log.js";
import { mockTransport } from "../src/mock.js";
import { Scheduler, TokenBucket } from "../src/ratelimit.js";
import { MemoryStore } from "../src/store.js";
import type { Transport } from "../src/upstream.js";

export const TOKENS = {
  wawisys: "wawisys-test-token-0123456789",
  emuchat: "emuchat-test-token-0123456789",
  inhouseticket: "inhouseticket-test-token-0123456",
  klatxt: "klatxt-test-token-01234567890",
};
export const ADMIN = "admin-test-token-0123456789";

export function testConfig(overrides: Partial<GatewayConfig["budgets"]> = {}): GatewayConfig {
  const config = loadConfig("config/gateway.yaml");
  return parseConfig({ ...config, budgets: { ...config.budgets, ...overrides } });
}

export function setup(opts: {
  config?: GatewayConfig;
  globalBudget?: number;
  transport?: Transport;
  notify?: Notifier;
  now?: () => Date;
  search?: SearchFn | null;
} = {}) {
  const config = opts.config ?? testConfig();
  const globalBudget = opts.globalBudget ?? 5_000_000;
  const store = new MemoryStore();
  const now = opts.now ?? (() => new Date());
  const scheduler = new Scheduler(new TokenBucket(60_000, 1000), 100);
  const app = createApp({
    config,
    globalBudget,
    appTokens: new Map(Object.entries(TOKENS).map(([a, t]) => [t, a])),
    adminToken: ADMIN,
    store,
    guard: new BudgetGuard(store, config, globalBudget, opts.notify ?? (async () => {}), silentLogger, now),
    scheduler,
    transport: opts.transport ?? mockTransport,
    cache: new ResponseCache(86_400_000, 100),
    log: silentLogger,
    mock: true,
    timeoutMs: 5_000,
    retry: { maxRetries: 3, baseDelayMs: 1, maxDelayMs: 1, sleep: async () => {} },
    now,
    search: opts.search ?? null,
  });

  const post = (path: string, body: unknown, token: string = TOKENS.wawisys, headers: Record<string, string> = {}) =>
    app.request(path, {
      method: "POST",
      headers: { "content-type": "application/json", authorization: `Bearer ${token}`, ...headers },
      body: JSON.stringify(body),
    });

  /** OpenAI-kompatibler Eingang als Klatxt-Nutzer */
  const klatxt = (tenant: string, body: Record<string, unknown>) =>
    post("/openai/v1/chat/completions", body, TOKENS.klatxt, { "x-tenant-id": tenant });

  const setTier = (tenant: string, tier: string, anchor?: string | null) =>
    app.request(`/v1/tenants/${encodeURIComponent(tenant)}/tier`, {
      method: "PUT",
      headers: { "content-type": "application/json", authorization: `Bearer ${TOKENS.klatxt}` },
      body: JSON.stringify(anchor === undefined ? { tier } : { tier, anchor }),
    });

  const usage = async (tenant: string, token: string = TOKENS.klatxt) =>
    (
      await app.request(`/v1/tenants/${encodeURIComponent(tenant)}/usage`, { headers: { authorization: `Bearer ${token}` } })
    ).json();

  return { app, store, post, klatxt, setTier, usage, config };
}

export const chat = (extra: Record<string, unknown> = {}) => ({
  app: "wawisys",
  tenant_id: "nordfaden",
  task: "assistant",
  messages: [{ role: "user", content: "Welche Artikel laufen leer?" }],
  ...extra,
});

export const usageRow = (app: string, tenant: string, weighted: number, created_at = new Date()) => ({
  app,
  tenant_id: tenant,
  task: "assistant",
  model: "gpt-oss-120b",
  prompt_tokens: Math.round(weighted),
  completion_tokens: 0,
  weighted_tokens: weighted,
  created_at,
});
