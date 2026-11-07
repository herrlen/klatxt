import { serve } from "@hono/node-server";
import { createApp } from "./app.js";
import { BudgetGuard, webhookNotifier } from "./budget.js";
import { ResponseCache } from "./cache.js";
import { loadConfig } from "./config.js";
import { loadEnv, parseAppTokens } from "./env.js";
import { consoleLogger as log } from "./log.js";
import { mockTransport } from "./mock.js";
import { Scheduler, TokenBucket } from "./ratelimit.js";
import { MemoryStore, PostgresStore, type UsageStore } from "./store.js";
import { httpTransport } from "./upstream.js";

const env = loadEnv();
const config = loadConfig(env.GATEWAY_CONFIG);
const appTokens = parseAppTokens(env.APP_TOKENS);

let store: UsageStore;
if (env.DATABASE_URL) {
  const pg = new PostgresStore(env.DATABASE_URL);
  await pg.migrate();
  store = pg;
} else {
  if (!env.AI_MOCK) throw new Error("Echtbetrieb braucht DATABASE_URL (Budgets müssen einen Neustart überleben)");
  log("warn", "store.memory", { hint: "Ohne DATABASE_URL ist der Verbrauch nach einem Neustart weg" });
  store = new MemoryStore();
}

const scheduler = new Scheduler(new TokenBucket(env.GLOBAL_RPM_LIMIT, env.GLOBAL_RPM_BURST), env.MAX_QUEUE);
const app = createApp({
  config,
  globalBudget: env.MONTHLY_TOKEN_BUDGET,
  appTokens,
  adminToken: env.ADMIN_TOKEN,
  store,
  guard: new BudgetGuard(store, config, env.MONTHLY_TOKEN_BUDGET, webhookNotifier(env.BUDGET_WEBHOOK_URL, log), log),
  scheduler,
  transport: env.AI_MOCK ? mockTransport : httpTransport(env.MITTWALD_AI_BASE_URL, env.MITTWALD_AI_API_KEY),
  cache: new ResponseCache(config.cache.ttl_seconds * 1000, config.cache.max_entries),
  log,
  mock: env.AI_MOCK,
  timeoutMs: env.REQUEST_TIMEOUT_MS,
});

const server = serve({ fetch: app.fetch, port: env.PORT }, (info) => {
  log("info", "server.started", {
    port: info.port,
    mock: env.AI_MOCK,
    apps: [...new Set(appTokens.values())],
    tasks: Object.keys(config.tasks),
    rpm: env.GLOBAL_RPM_LIMIT,
  });
});

for (const signal of ["SIGINT", "SIGTERM"] as const) {
  process.once(signal, () => {
    log("info", "server.stopping", { signal });
    server.close(() => void store.close().then(() => process.exit(0)));
    setTimeout(() => process.exit(1), 10_000).unref();
  });
}
