import { serve } from "@hono/node-server";
import { createApp } from "./app.js";
import { BudgetGuard, webhookNotifier } from "./budget.js";
import { ResponseCache } from "./cache.js";
import { loadConfig } from "./config.js";
import { loadEnv, parseAppTokens } from "./env.js";
import { consoleLogger as log } from "./log.js";
import { mockTransport } from "./mock.js";
import { createScheduler } from "./ratelimit.js";
import { createSearch } from "./search.js";
import { MemoryStore, PostgresStore, type UsageStore } from "./store.js";
import { httpTransport } from "./upstream.js";

const env = loadEnv();
const config = loadConfig(env.GATEWAY_CONFIG);
const appTokens = parseAppTokens(env.APP_TOKENS);

let store: UsageStore;
if (env.DATABASE_URL) {
  const pg = new PostgresStore(env.DATABASE_URL);
  // Die Datenbank startet im Stack evtl. nach dem Gateway: bis zu 2 Minuten auf sie warten.
  for (let attempt = 1; ; attempt++) {
    try {
      await pg.migrate();
      break;
    } catch (err) {
      if (attempt >= 40) throw err;
      log("warn", "startup.db_wait", { attempt, error: (err as Error).name });
      await new Promise((r) => setTimeout(r, 3000));
    }
  }
  store = pg;
} else {
  if (!env.AI_MOCK) throw new Error("Echtbetrieb braucht DATABASE_URL (Budgets müssen einen Neustart überleben)");
  log("warn", "store.memory", { hint: "Ohne DATABASE_URL ist der Verbrauch nach einem Neustart weg" });
  store = new MemoryStore();
}

const scheduler = createScheduler(config.budgets.apps, env.GLOBAL_RPM_LIMIT, env.GLOBAL_RPM_BURST, env.MAX_QUEUE);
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
  search: env.SEARCH_URL ? createSearch(env.SEARCH_URL) : null,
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
