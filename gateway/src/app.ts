import { createHash, timingSafeEqual } from "node:crypto";
import { Hono, type Context } from "hono";
import type { SearchFn } from "./search.js";
import { bodyLimit } from "hono/body-limit";
import { HTTPException } from "hono/http-exception";
import { z } from "zod";
import { renderAdmin, usageReport } from "./admin.js";
import { BudgetGuard, limitsFor } from "./budget.js";
import { monthKey, monthStart } from "./month.js";
import { addMonths } from "./period.js";
import { ResponseCache } from "./cache.js";
import type { GatewayConfig, Kind, Priority } from "./config.js";
import type { Logger } from "./log.js";
import { QueueFullError, type Scheduler } from "./ratelimit.js";
import { resolveRoute, RoutingError, weightedTokens, type Route } from "./routing.js";
import { tapSse } from "./sse.js";
import { hasTiers, resolveTier } from "./tiers.js";
import { blockedCompletion } from "./openai.js";
import type { UsageStore } from "./store.js";
import { defaultRetry, sendWithRetry, type RetryOptions, type Transport } from "./upstream.js";
import { AI_HEADERS, aiLabel, withLabel } from "./label.js";

export interface AppDeps {
  config: GatewayConfig;
  globalBudget: number;
  /** Token → App */
  appTokens: Map<string, string>;
  adminToken: string;
  store: UsageStore;
  guard: BudgetGuard;
  scheduler: Scheduler;
  transport: Transport;
  cache: ResponseCache;
  log: Logger;
  mock: boolean;
  timeoutMs: number;
  /** Websuche (SearXNG im Stack); null = aus */
  search?: SearchFn | null;
  retry?: RetryOptions;
  now?: () => Date;
}

type Env = { Variables: { app: string } };

const MB = 1024 * 1024;
const estimate = (chars: number) => Math.ceil(chars / 4);
const sha256 = (s: string) => createHash("sha256").update(s).digest();

const base = {
  app: z.string().min(1).max(64),
  tenant_id: z.string().min(1).max(200),
  priority: z.enum(["high", "low"]).optional(),
};

const chatBody = z.object({
  ...base,
  task: z.string().min(1).max(64),
  messages: z.array(z.looseObject({ role: z.string() })).min(1),
  tools: z.array(z.looseObject({})).optional(),
  tool_choice: z.unknown().optional(),
  stream: z.boolean().optional(),
  temperature: z.number().min(0).max(2).optional(),
  top_p: z.number().min(0).max(1).optional(),
  max_tokens: z.number().int().positive().optional(),
  stop: z.union([z.string(), z.array(z.string())]).optional(),
  response_format: z.looseObject({}).optional(),
  seed: z.number().int().optional(),
});

const searchBody = z.object({
  app: base.app,
  tenant_id: base.tenant_id,
  query: z.string().trim().min(1).max(300),
  /** Text der ersten n Treffer mitliefern (0–3) */
  fetch: z.number().int().min(0).max(3).optional(),
  language: z.string().regex(/^[a-z]{2}(-[A-Z]{2})?$/).optional(),
});

const embedBody = z.object({
  ...base,
  input: z.array(z.string().min(1)).min(1).max(256),
  /** Kürzere Vektoren (Matryoshka), z. B. 1024 statt 4096 */
  dimensions: z.number().int().min(32).max(4096).optional(),
});

const transcribeBody = z.object({
  ...base,
  audio: z.string().min(1),
  filename: z.string().max(200).default("audio.webm"),
  mime: z.string().max(100).default("application/octet-stream"),
  language: z.string().max(10).optional(),
});

const ocrBody = z.object({
  ...base,
  file: z.string().min(1),
  mime: z.enum(["image/png", "image/jpeg", "image/webp", "image/gif"]).default("image/png"),
  prompt: z.string().max(2000).default("Gib den vollständigen Text dieses Dokuments wieder."),
});

/** Antwortlänge, mit der eine laufende Anfrage vorgemerkt wird, wenn max_tokens fehlt bzw. höchstens. */
const RESERVE_COMPLETION_DEFAULT = 1_000;
const RESERVE_COMPLETION_MAX = 4_000;

class HttpError extends Error {
  constructor(
    readonly status: 400 | 401 | 403 | 404 | 409 | 429 | 502 | 503 | 504,
    readonly code: string,
    message: string,
    readonly extra: Record<string, unknown> = {},
  ) {
    super(message);
  }
}

export function createApp(deps: AppDeps): Hono<Env> {
  const now = deps.now ?? (() => new Date());
  const retry = deps.retry ?? defaultRetry;
  const tokenHashes = [...deps.appTokens].map(([token, app]) => ({ hash: sha256(token), app }));
  const app = new Hono<Env>();

  app.onError((err, c) => {
    if (err instanceof HttpError) {
      return c.json({ error: { code: err.code, message: err.message, ...err.extra } }, err.status);
    }
    // bodyLimit meldet zu große Bodys als HTTPException – ohne diesen Zweig käme 500 statt 413 heraus.
    if (err instanceof HTTPException) {
      const code = err.status === 413 ? "payload_too_large" : "http_error";
      const message = err.status === 413 ? "Die Anfrage ist zu groß" : "Anfrage abgelehnt";
      return c.json({ error: { code, message } }, err.status);
    }
    deps.log("error", "request.failed", { path: c.req.path, error: err.name });
    return c.json({ error: { code: "internal_error", message: "Interner Fehler" } }, 500);
  });

  app.get("/health", (c) => c.json({ ok: true, mock: deps.mock, queue: deps.scheduler.stats() }));

  // --- Auth per App-Token -------------------------------------------------
  const appAuth = async (c: Context<Env>, next: () => Promise<void>) => {
    const header = c.req.header("authorization") ?? "";
    const token = header.startsWith("Bearer ") ? header.slice(7).trim() : "";
    const hash = sha256(token);
    const match = token ? tokenHashes.find((t) => timingSafeEqual(t.hash, hash)) : undefined;
    if (!match) throw new HttpError(401, "unauthorized", "App-Token fehlt oder ist ungültig");
    c.set("app", match.app);
    await next();
  };
  app.use("/v1/*", appAuth);
  app.use("/openai/v1/*", appAuth);

  // --- Gemeinsame Schritte -------------------------------------------------
  async function parse<T extends z.ZodType>(c: Context<Env>, schema: T): Promise<z.output<T>> {
    let raw: unknown;
    try {
      raw = await c.req.json();
    } catch {
      throw new HttpError(400, "invalid_json", "Body ist kein gültiges JSON");
    }
    const result = schema.safeParse(raw);
    if (!result.success) {
      throw new HttpError(400, "invalid_request", "Ungültige Anfrage", {
        issues: result.error.issues.map((i) => ({ path: i.path.join("."), message: i.message })),
      });
    }
    const body = result.data as { app: string };
    if (body.app !== c.get("app")) {
      throw new HttpError(403, "app_mismatch", "Das Feld app passt nicht zum App-Token");
    }
    return result.data;
  }

  function route(task: string, kind: Kind): Route {
    try {
      return resolveRoute(deps.config, task, kind);
    } catch (err) {
      if (err instanceof RoutingError) throw new HttpError(400, err.code, err.message);
      throw err;
    }
  }

  /**
   * Prüft Tarif und Budgets und gibt die Priorität zurück, mit der die Anfrage
   * in die Warteschlange geht. Bei Apps mit Tarifen bestimmt der Tarif die
   * Priorität (Free = low wird bei erschöpftem globalem Budget zuerst gesperrt).
   *
   * `reserve` (gewichtete Tokens, geschätzt) wird bis zum Aufruf von `release`
   * vorgemerkt und zählt bei allen Prüfungen in der Zwischenzeit mit. Wer
   * `admit` aufruft, muss `release` auf jedem Weg aufrufen.
   */
  async function admit(
    appName: string,
    tenant: string,
    priority: Priority,
    task: string,
    reserve: number,
  ): Promise<{ priority: Priority; release: () => void }> {
    const tier = await resolveTier(deps.config, deps.store, appName, tenant, now());
    if (tier && !tier.group.tasks.includes(task)) {
      deps.log("info", "tier.rejected", { app: appName, tenant, tier: tier.name, task });
      throw new HttpError(403, "task_not_in_tier", tier.messages.task_not_in_tier, { tier: tier.name });
    }
    const effective = tier?.group.priority ?? priority;
    // Apps mit gemeinsamem Tarif teilen sich das Kontingent, also auch die Vormerkung.
    const tenantKey = `${tier?.pool[0] ?? appName}:${tenant}`;
    const decision = await deps.guard.check(
      appName,
      tenant,
      effective,
      tier && { limit: tier.group.budget, since: tier.window.start, apps: tier.pool },
      { tenantKey, amount: Math.max(0, reserve) },
    );
    if (!decision.allowed) {
      deps.log("warn", "budget.rejected", { app: appName, tenant, scope: decision.scope, priority: effective, tier: tier?.name });
      if (tier && decision.scope === "tenant") {
        throw new HttpError(429, "quota_exhausted", tier.messages.quota_exhausted, {
          scope: "tenant",
          tier: tier.name,
          resets_at: tier.window.end.toISOString(),
        });
      }
      throw new HttpError(429, "budget_exceeded", "Das KI-Budget für diesen Monat ist aufgebraucht", {
        scope: decision.scope,
      });
    }
    return { priority: effective, release: decision.release };
  }

  /** Vormerkung für eine Chat-Anfrage: Prompt geschätzt, Antwort nach max_tokens (gedeckelt). */
  const chatReserve = (r: Route, params: { messages: unknown; max_tokens?: number }) =>
    weightedTokens(
      estimate(JSON.stringify(params.messages).length),
      Math.min(params.max_tokens ?? RESERVE_COMPLETION_DEFAULT, RESERVE_COMPLETION_MAX),
      r.factor,
    );

  /** JSON-Antwort des KI-Dienstes lesen; Abbruch und kaputte Antworten werden zu sauberen Fehlern. */
  async function readJson<T>(c: Context<Env>, r: Route, res: Response): Promise<T> {
    try {
      return (await res.json()) as T;
    } catch (err) {
      if (c.req.raw.signal.aborted) throw new HttpError(503, "aborted", "Anfrage abgebrochen");
      if ((err as Error).name === "TimeoutError") throw new HttpError(504, "timeout", "Zeitüberschreitung beim KI-Dienst");
      deps.log("error", "upstream.invalid_body", { task: r.task, model: r.model, error: (err as Error).name });
      throw new HttpError(502, "upstream_error", "Der KI-Dienst hat eine unlesbare Antwort geschickt");
    }
  }

  async function call(
    c: Context<Env>,
    appName: string,
    r: Route,
    priority: Priority,
    path: string,
    body: () => BodyInit,
    json = true,
  ): Promise<Response> {
    const timeout = AbortSignal.timeout(deps.timeoutMs);
    const signal = AbortSignal.any([timeout, c.req.raw.signal]);
    let res: Response;
    try {
      res = await sendWithRetry(
        deps.transport,
        deps.scheduler,
        { path, body, priority, signal, app: appName, headers: json ? { "content-type": "application/json" } : undefined },
        retry,
      );
    } catch (err) {
      if (err instanceof QueueFullError) throw new HttpError(503, "queue_full", "Zu viele Anfragen, bitte später erneut");
      if (timeout.aborted) throw new HttpError(504, "timeout", "Zeitüberschreitung beim KI-Dienst");
      if (signal.aborted) throw new HttpError(503, "aborted", "Anfrage abgebrochen");
      deps.log("error", "upstream.unreachable", { task: r.task, model: r.model, error: (err as Error).name });
      throw new HttpError(502, "upstream_unreachable", "KI-Dienst nicht erreichbar");
    }
    if (!res.ok) {
      await res.body?.cancel();
      deps.log("warn", "upstream.error", { task: r.task, model: r.model, status: res.status });
      throw new HttpError(res.status === 429 ? 503 : 502, "upstream_error", "Der KI-Dienst hat einen Fehler gemeldet", {
        upstream_status: res.status,
      });
    }
    return res;
  }

  async function record(
    appName: string,
    tenant: string,
    r: Route,
    prompt: number,
    completion: number,
    started: number,
    extra: Record<string, unknown> = {},
  ): Promise<number> {
    const weighted = weightedTokens(prompt, completion, r.factor);
    try {
      await deps.store.record({
        app: appName,
        tenant_id: tenant,
        task: r.task,
        model: r.model,
        prompt_tokens: prompt,
        completion_tokens: completion,
        weighted_tokens: weighted,
        created_at: now(),
      });
    } catch (err) {
      deps.log("error", "usage.record_failed", { app: appName, task: r.task, error: (err as Error).name });
    }
    deps.log("info", "request", {
      app: appName,
      tenant,
      task: r.task,
      model: r.model,
      prompt_tokens: prompt,
      completion_tokens: completion,
      weighted_tokens: weighted,
      ms: Date.now() - started,
      ...extra,
    });
    return weighted;
  }

  const usageOf = (u: unknown, prompt: number, completion: number) => {
    const o = (u ?? {}) as Record<string, unknown>;
    const num = (v: unknown) => (typeof v === "number" && v >= 0 ? v : undefined);
    const p = num(o.prompt_tokens) ?? num(o.input_tokens);
    const cpl = num(o.completion_tokens) ?? num(o.output_tokens);
    return p === undefined
      ? { prompt, completion, estimated: true }
      : { prompt: p, completion: cpl ?? 0, estimated: false };
  };

  // --- Chat (gemeinsam für /v1/chat und /openai/v1/chat/completions) -------
  type ChatParams = Omit<z.output<typeof chatBody>, "app" | "tenant_id" | "task" | "priority" | "stream">;

  async function runChat(
    c: Context<Env>,
    opts: {
      appName: string;
      tenant: string;
      r: Route;
      priority: Priority;
      params: ChatParams;
      stream: boolean;
      cache: boolean;
      release: () => void;
    },
  ): Promise<Response> {
    // Beim Stream gibt erst dessen Ende die Vormerkung frei, sonst das Ende dieser Funktion.
    let handedOff = false;
    try {
      return await chat(c, opts, () => {
        handedOff = true;
      });
    } finally {
      if (!handedOff) opts.release();
    }
  }

  async function chat(
    c: Context<Env>,
    opts: Parameters<typeof runChat>[1],
    handOff: () => void,
  ): Promise<Response> {
    const started = Date.now();
    const { appName, tenant, r, priority, params, stream } = opts;
    const upstreamBody = { ...r.params, ...params, model: r.model };
    const promptEstimate = estimate(JSON.stringify(params.messages).length);
    const cacheable = opts.cache && !stream && !deps.config.cache.disabled_apps.includes(appName);
    const key = cacheable ? ResponseCache.key(appName, r.model, [r.task, params]) : "";
    if (cacheable) {
      const hit = deps.cache.get(key);
      if (hit !== undefined) {
        deps.log("info", "request", { app: appName, tenant, task: r.task, model: r.model, cache: "hit", ms: Date.now() - started });
        return c.json(withLabel(hit as object, aiLabel(r.task)), 200, {
          ...AI_HEADERS,
          "x-gateway-cache": "hit",
          "x-gateway-weighted-tokens": "0",
        });
      }
    }

    if (stream) {
      const res = await call(c, appName, r, priority, "/chat/completions", () =>
        JSON.stringify({ ...upstreamBody, stream: true, stream_options: { include_usage: true } }),
      );
      if (!res.body) throw new HttpError(502, "upstream_error", "Leere Antwort vom KI-Dienst");
      const label = aiLabel(r.task);
      const body = tapSse(
        res.body,
        (usage, chars) => {
          const u = usageOf(usage, promptEstimate, estimate(chars));
          void record(appName, tenant, r, u.prompt, u.completion, started, { stream: true, estimated: u.estimated }).finally(
            opts.release,
          );
        },
        (chunk) => withLabel(chunk, label),
      );
      handOff();
      return new Response(body, {
        headers: {
          ...AI_HEADERS,
          "content-type": "text/event-stream; charset=utf-8",
          "cache-control": "no-cache",
          "x-accel-buffering": "no",
          "x-gateway-task": r.task,
        },
      });
    }

    const res = await call(c, appName, r, priority, "/chat/completions", () => JSON.stringify(upstreamBody));
    const data = await readJson<{
      usage?: unknown;
      choices?: { finish_reason?: unknown; message?: { content?: unknown } }[];
    }>(c, r, res);
    const content = String(data.choices?.[0]?.message?.content ?? "");
    const u = usageOf(data.usage, promptEstimate, estimate(content.length));
    const weighted = await record(appName, tenant, r, u.prompt, u.completion, started, {
      cache: cacheable ? "miss" : "off",
      estimated: u.estimated,
    });
    // Leere oder abgeschnittene Antworten nicht einen Tag lang an alle ausliefern.
    if (cacheable && content.trim() !== "" && data.choices?.[0]?.finish_reason === "stop") deps.cache.set(key, data);
    return c.json(withLabel(data, aiLabel(r.task)), 200, {
      ...AI_HEADERS,
      "x-gateway-cache": cacheable ? "miss" : "off",
      "x-gateway-task": r.task,
      "x-gateway-weighted-tokens": String(weighted),
    });
  }

  // --- POST /v1/chat ------------------------------------------------------
  app.post("/v1/chat", bodyLimit({ maxSize: 10 * MB }), async (c) => {
    const { app: appName, tenant_id, task, priority: reqPriority, stream, ...params } = await parse(c, chatBody);
    const r = route(task, "chat");
    const { priority, release } = await admit(appName, tenant_id, reqPriority ?? r.priority, task, chatReserve(r, params));
    return runChat(c, { appName, tenant: tenant_id, r, priority, params, stream: stream ?? false, cache: true, release });
  });

  // --- OpenAI-kompatibler Eingang (LibreChat & Co.) -------------------------
  // model = Task-Name, Tenant aus dem Header x-tenant-id. Tarif- und
  // Kontingent-Sperren kommen als normale Assistenten-Antwort zurück, damit
  // die Chat-Oberfläche sie anzeigt statt eines technischen Fehlers.
  const openaiBody = chatBody.omit({ app: true, tenant_id: true, task: true, priority: true }).extend({
    model: z.string().min(1).max(64),
  });

  app.get("/openai/v1/models", (c) => {
    const appName = c.get("app");
    const allowed = hasTiers(deps.config, appName)
      ? new Set(Object.values(deps.config.tiers[appName]!.groups).flatMap((g) => g.tasks))
      : undefined;
    const data = Object.entries(deps.config.tasks)
      .filter(([name, t]) => t.kind === "chat" && (allowed?.has(name) ?? true))
      .map(([id]) => ({ id, object: "model", created: 0, owned_by: "ai-gateway" }));
    return c.json({ object: "list", data });
  });

  app.post("/openai/v1/chat/completions", bodyLimit({ maxSize: 10 * MB }), async (c) => {
    const appName = c.get("app");
    const tenant = (c.req.header("x-tenant-id") ?? "").trim();
    if (!tenant || tenant.length > 200) {
      throw new HttpError(400, "missing_tenant", "Header x-tenant-id fehlt oder ist zu lang");
    }
    let raw: unknown;
    try {
      raw = await c.req.json();
    } catch {
      throw new HttpError(400, "invalid_json", "Body ist kein gültiges JSON");
    }
    const parsed = openaiBody.safeParse(raw);
    if (!parsed.success) {
      throw new HttpError(400, "invalid_request", "Ungültige Anfrage", {
        issues: parsed.error.issues.map((i) => ({ path: i.path.join("."), message: i.message })),
      });
    }
    const { model: task, stream, ...params } = parsed.data;
    const r = route(task, "chat");
    let admitted: Awaited<ReturnType<typeof admit>>;
    try {
      admitted = await admit(appName, tenant, "high", task, chatReserve(r, params));
    } catch (err) {
      if (err instanceof HttpError && ["task_not_in_tier", "quota_exhausted", "budget_exceeded"].includes(err.code)) {
        const tierMsgs = hasTiers(deps.config, appName) ? deps.config.tiers[appName]!.messages : undefined;
        const text = err.code === "budget_exceeded" ? (tierMsgs?.unavailable ?? err.message) : err.message;
        return blockedCompletion(task, text, stream ?? false, err.code);
      }
      throw err;
    }
    return runChat(c, { appName, tenant, r, ...admitted, params, stream: stream ?? false, cache: false });
  });

  // --- Tenants: Tarif setzen, Verbrauch abfragen ------------------------------
  /** Tenant aus dem Pfad – dieselbe Regel wie für tenant_id im Body. */
  const tenantParam = (c: Context<Env>): string => {
    const tenant = c.req.param("tenant") ?? "";
    if (!tenant || tenant.length > 200) throw new HttpError(400, "invalid_request", "Tenant fehlt oder ist zu lang");
    return tenant;
  };

  /**
   * Der laufende Monat für den Betreiber der App: Verbrauch aller Apps zusammen gegen
   * MONTHLY_TOKEN_BUDGET und der Verbrauch der anfragenden App gegen ihr Monatsbudget (gewichtete
   * Token). emuchat zeigt das in der Betreiber-Übersicht und warnt Owner, bevor das Gesamtbudget leer ist.
   */
  app.get("/v1/usage", async (c) => {
    const appName = c.get("app");
    const at = now();
    const start = monthStart(at);
    const usage = await deps.store.totals(start, appName, "", start, []);
    const limits = limitsFor(deps.config, deps.globalBudget, appName, "");
    return c.json({
      month: monthKey(at),
      resets_at: addMonths(start, 1).toISOString(),
      global: { used: usage.global, budget: limits.global, exhausted: usage.global >= limits.global },
      app: { used: usage.app, budget: limits.app ?? null },
    });
  });

  app.get("/v1/tenants/:tenant/usage", async (c) => {
    const appName = c.get("app");
    const tenant = tenantParam(c);
    const at = now();
    const tier = await resolveTier(deps.config, deps.store, appName, tenant, at);
    const limits = limitsFor(deps.config, deps.globalBudget, appName, tenant);
    const since = tier?.window.start ?? monthStart(at);
    const usage = await deps.store.totals(monthStart(at), appName, tenant, since, tier?.pool);
    const budget = tier?.group.budget ?? limits.tenant ?? null;
    return c.json({
      app: appName,
      tenant_id: tenant,
      tier: tier?.name ?? null,
      period: tier?.group.period ?? "month",
      period_start: since.toISOString(),
      period_end: (tier?.window.end ?? addMonths(monthStart(at), 1)).toISOString(),
      used: usage.tenant,
      budget,
      remaining: budget === null ? null : Math.max(0, budget - usage.tenant),
      tasks: tier?.group.tasks ?? null,
    });
  });

  const tierBody = z.object({ tier: z.string().min(1), anchor: z.iso.datetime({ offset: true }).nullable().optional() });

  app.put("/v1/tenants/:tenant/tier", bodyLimit({ maxSize: 4096 }), async (c) => {
    const appName = c.get("app");
    const tenant = tenantParam(c);
    if (!hasTiers(deps.config, appName)) throw new HttpError(409, "no_tiers", `Die App ${appName} hat keine Tarife`);
    let raw: unknown;
    try {
      raw = await c.req.json();
    } catch {
      throw new HttpError(400, "invalid_json", "Body ist kein gültiges JSON");
    }
    const parsed = tierBody.safeParse(raw);
    if (!parsed.success) throw new HttpError(400, "invalid_request", "Erwartet { tier, anchor? }");
    const tc = deps.config.tiers[appName]!;
    if (!Object.hasOwn(tc.groups, parsed.data.tier)) {
      throw new HttpError(400, "unknown_tier", `Unbekannter Tarif: ${parsed.data.tier}`);
    }
    const group = tc.groups[parsed.data.tier]!;
    // Monatstarife laufen ab dem Anker; ohne Angabe ab jetzt (Abo-Beginn). Wird derselbe Tarif
    // ohne Anker erneut gesetzt (Abgleich), bleibt der gespeicherte Anker – sonst begänne das
    // Kontingent bei jedem Abgleich von vorn.
    const current = await deps.store.getTier(appName, tenant);
    const anchor =
      parsed.data.anchor !== undefined && parsed.data.anchor !== null
        ? new Date(parsed.data.anchor)
        : group.period !== "month"
          ? null
          : current?.tier === parsed.data.tier && current.anchor
            ? current.anchor
            : now();
    await deps.store.setTier({ app: appName, tenant_id: tenant, tier: parsed.data.tier, anchor, updated_at: now() });
    deps.log("info", "tier.set", { app: appName, tenant, tier: parsed.data.tier });
    return c.json({ app: appName, tenant_id: tenant, tier: parsed.data.tier, anchor: anchor?.toISOString() ?? null });
  });

  app.delete("/v1/tenants/:tenant/tier", async (c) => {
    const appName = c.get("app");
    const tenant = tenantParam(c);
    const existed = await deps.store.deleteTier(appName, tenant);
    deps.log("info", "tier.deleted", { app: appName, tenant, existed });
    return c.body(null, existed ? 204 : 404);
  });

  // --- POST /v1/search ----------------------------------------------------
  // Websuche für alle Apps: kostet keine Tokens (die Treffer gehen danach als Prompt ins Modell),
  // begrenzt auf 20 Suchen pro Minute je App und Mandant. Die Suchbegriffe werden nicht protokolliert.
  const searchHits = new Map<string, number[]>();
  app.post("/v1/search", bodyLimit({ maxSize: 64 * 1024 }), async (c) => {
    const body = await parse(c, searchBody);
    if (!deps.search) throw new HttpError(503, "search_unavailable", "Die Websuche ist nicht eingerichtet");
    const key = `${body.app}:${body.tenant_id}`;
    const t = Date.now();
    const recent = (searchHits.get(key) ?? []).filter((x) => t - x < 60_000);
    if (recent.length >= 20) throw new HttpError(429, "search_rate_limited", "Zu viele Suchen – bitte kurz warten");
    recent.push(t);
    searchHits.set(key, recent);
    if (searchHits.size > 10_000) searchHits.clear();
    let results;
    try {
      results = await deps.search(body.query, { fetch: body.fetch ?? 0, language: body.language ?? "de-DE" });
    } catch (err) {
      deps.log("warn", "search.failed", { app: body.app, error: (err as Error).message.slice(0, 80) });
      throw new HttpError(502, "search_failed", "Die Websuche ist gerade nicht erreichbar");
    }
    deps.log("info", "search", {
      app: body.app,
      tenant: body.tenant_id,
      results: results.length,
      fetched: results.filter((r) => r.content).length,
      ms: Date.now() - t,
    });
    return c.json({ results });
  });

  // --- POST /v1/embed -----------------------------------------------------
  app.post("/v1/embed", bodyLimit({ maxSize: 10 * MB }), async (c) => {
    const started = Date.now();
    const body = await parse(c, embedBody);
    const r = route("embed", "embed");
    const inputEstimate = estimate(body.input.reduce((n, s) => n + s.length, 0));
    const { priority, release } = await admit(
      body.app,
      body.tenant_id,
      body.priority ?? r.priority,
      r.task,
      weightedTokens(inputEstimate, 0, r.factor),
    );
    try {
      const res = await call(c, body.app, r, priority, "/embeddings", () =>
        JSON.stringify({ model: r.model, input: body.input, ...(body.dimensions ? { dimensions: body.dimensions } : {}) }),
      );
      const data = await readJson<{ usage?: unknown }>(c, r, res);
      const u = usageOf(data.usage, inputEstimate, 0);
      const weighted = await record(body.app, body.tenant_id, r, u.prompt, 0, started, { estimated: u.estimated });
      return c.json(data, 200, { "x-gateway-task": "embed", "x-gateway-weighted-tokens": String(weighted) });
    } finally {
      release();
    }
  });

  // --- POST /v1/transcribe ------------------------------------------------
  app.post("/v1/transcribe", bodyLimit({ maxSize: 35 * MB }), async (c) => {
    const started = Date.now();
    const body = await parse(c, transcribeBody);
    const r = route("transcribe", "transcribe");
    const audio = Buffer.from(body.audio, "base64");
    if (audio.length === 0) throw new HttpError(400, "invalid_request", "audio ist leer oder kein Base64");
    const { priority, release } = await admit(body.app, body.tenant_id, body.priority ?? r.priority, r.task, 0);
    try {
      const res = await call(
        c,
        body.app,
        r,
        priority,
        "/audio/transcriptions",
        () => {
          const form = new FormData();
          form.set("file", new Blob([audio], { type: body.mime }), body.filename);
          form.set("model", r.model);
          form.set("response_format", "json");
          if (body.language) form.set("language", body.language);
          return form;
        },
        false,
      );
      const data = await readJson<{ text?: unknown; usage?: unknown }>(c, r, res);
      const text = String(data.text ?? "");
      // Ohne Token-Angabe von mittwald zählen wir den erzeugten Text (Schätzung).
      const u = usageOf(data.usage, 0, estimate(text.length));
      const weighted = await record(body.app, body.tenant_id, r, u.prompt, u.completion, started, { estimated: u.estimated });
      // Erzeugter Text (Art. 50 Abs. 2 AI Act): gekennzeichnet wie Chat-Antworten.
      return c.json(
        withLabel(
          { text, model: r.model, usage: { prompt_tokens: u.prompt, completion_tokens: u.completion, weighted_tokens: weighted } },
          aiLabel(r.task),
        ),
        200,
        { "x-gateway-task": "transcribe", ...AI_HEADERS },
      );
    } finally {
      release();
    }
  });

  // --- POST /v1/ocr -------------------------------------------------------
  app.post("/v1/ocr", bodyLimit({ maxSize: 35 * MB }), async (c) => {
    const started = Date.now();
    const body = await parse(c, ocrBody);
    const r = route("ocr", "ocr");
    const promptReserve = estimate(body.prompt.length) + 1000;
    const { priority, release } = await admit(
      body.app,
      body.tenant_id,
      body.priority ?? r.priority,
      r.task,
      weightedTokens(promptReserve, RESERVE_COMPLETION_DEFAULT, r.factor),
    );
    try {
      const url = body.file.startsWith("data:") ? body.file : `data:${body.mime};base64,${body.file}`;
      const messages = [
        {
          role: "user",
          content: [
            { type: "image_url", image_url: { url } },
            { type: "text", text: body.prompt },
          ],
        },
      ];
      const res = await call(c, body.app, r, priority, "/chat/completions", () => JSON.stringify({ model: r.model, messages }));
      const data = await readJson<{ usage?: unknown; choices?: { message?: { content?: unknown } }[] }>(c, r, res);
      const text = String(data.choices?.[0]?.message?.content ?? "");
      const u = usageOf(data.usage, promptReserve, estimate(text.length));
      const weighted = await record(body.app, body.tenant_id, r, u.prompt, u.completion, started, { estimated: u.estimated });
      // Erzeugter Text (Art. 50 Abs. 2 AI Act): gekennzeichnet wie Chat-Antworten.
      return c.json(
        withLabel(
          { text, model: r.model, usage: { prompt_tokens: u.prompt, completion_tokens: u.completion, weighted_tokens: weighted } },
          aiLabel(r.task),
        ),
        200,
        { "x-gateway-task": "ocr", ...AI_HEADERS },
      );
    } finally {
      release();
    }
  });

  // --- Admin --------------------------------------------------------------
  app.use("/admin/*", adminAuth(deps.adminToken));
  app.use("/admin", adminAuth(deps.adminToken));
  app.get("/admin", async (c) => {
    const report = await usageReport(deps.store, deps.config, deps.globalBudget, now());
    return c.html(renderAdmin(report, { mock: deps.mock, queue: deps.scheduler.stats() }));
  });
  app.get("/admin/usage.json", async (c) => c.json(await usageReport(deps.store, deps.config, deps.globalBudget, now())));

  return app;
}

/** Basic Auth mit beliebigem Benutzernamen und ADMIN_TOKEN als Passwort. Ohne Token ist /admin aus. */
function adminAuth(adminToken: string) {
  const expected = sha256(adminToken);
  return async (c: Context, next: () => Promise<void>) => {
    if (!adminToken) return c.text("Admin-Seite ist ohne ADMIN_TOKEN abgeschaltet", 404);
    const header = c.req.header("authorization") ?? "";
    let password = "";
    if (header.startsWith("Basic ")) {
      const decoded = Buffer.from(header.slice(6), "base64").toString("utf8");
      password = decoded.slice(decoded.indexOf(":") + 1);
    } else if (header.startsWith("Bearer ")) {
      password = header.slice(7);
    }
    if (!password || !timingSafeEqual(sha256(password), expected)) {
      return c.text("Anmeldung nötig", 401, { "www-authenticate": 'Basic realm="ai-gateway", charset="UTF-8"' });
    }
    await next();
  };
}
