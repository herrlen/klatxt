import { createHash, timingSafeEqual } from "node:crypto";
import { Hono, type Context } from "hono";
import { bodyLimit } from "hono/body-limit";
import { z } from "zod";
import { renderAdmin, usageReport } from "./admin.js";
import { BudgetGuard } from "./budget.js";
import { ResponseCache } from "./cache.js";
import type { GatewayConfig, Kind, Priority } from "./config.js";
import type { Logger } from "./log.js";
import { QueueFullError, type Scheduler } from "./ratelimit.js";
import { resolveRoute, RoutingError, weightedTokens, type Route } from "./routing.js";
import { tapSse } from "./sse.js";
import type { UsageStore } from "./store.js";
import { defaultRetry, sendWithRetry, type RetryOptions, type Transport } from "./upstream.js";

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

const embedBody = z.object({ ...base, input: z.array(z.string().min(1)).min(1).max(256) });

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

class HttpError extends Error {
  constructor(
    readonly status: 400 | 401 | 403 | 404 | 429 | 502 | 503 | 504,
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
    deps.log("error", "request.failed", { path: c.req.path, error: err.name });
    return c.json({ error: { code: "internal_error", message: "Interner Fehler" } }, 500);
  });

  app.get("/health", (c) => c.json({ ok: true, mock: deps.mock, queue: deps.scheduler.stats() }));

  // --- Auth per App-Token -------------------------------------------------
  app.use("/v1/*", async (c, next) => {
    const header = c.req.header("authorization") ?? "";
    const token = header.startsWith("Bearer ") ? header.slice(7).trim() : "";
    const hash = sha256(token);
    const match = token ? tokenHashes.find((t) => timingSafeEqual(t.hash, hash)) : undefined;
    if (!match) throw new HttpError(401, "unauthorized", "App-Token fehlt oder ist ungültig");
    c.set("app", match.app);
    await next();
  });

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

  async function admit(appName: string, tenant: string, priority: Priority): Promise<void> {
    const decision = await deps.guard.check(appName, tenant, priority);
    if (!decision.allowed) {
      deps.log("warn", "budget.rejected", { app: appName, tenant, scope: decision.scope, priority });
      throw new HttpError(429, "budget_exceeded", "Das KI-Budget für diesen Monat ist aufgebraucht", {
        scope: decision.scope,
      });
    }
  }

  async function call(
    c: Context<Env>,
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
        { path, body, priority, signal, headers: json ? { "content-type": "application/json" } : undefined },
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

  // --- POST /v1/chat ------------------------------------------------------
  app.post("/v1/chat", bodyLimit({ maxSize: 10 * MB }), async (c) => {
    const started = Date.now();
    const { app: appName, tenant_id, task, priority: reqPriority, stream, ...params } = await parse(c, chatBody);
    const r = route(task, "chat");
    const priority = reqPriority ?? r.priority;
    await admit(appName, tenant_id, priority);

    const upstreamBody = { model: r.model, ...params };
    const promptEstimate = estimate(JSON.stringify(params.messages).length);
    const cacheable = !stream && !deps.config.cache.disabled_apps.includes(appName);
    const key = cacheable ? ResponseCache.key(appName, r.model, params) : "";
    if (cacheable) {
      const hit = deps.cache.get(key);
      if (hit !== undefined) {
        deps.log("info", "request", { app: appName, tenant: tenant_id, task, model: r.model, cache: "hit", ms: Date.now() - started });
        return c.json(hit as object, 200, { "x-gateway-cache": "hit", "x-gateway-weighted-tokens": "0" });
      }
    }

    if (stream) {
      const res = await call(c, r, priority, "/chat/completions", () =>
        JSON.stringify({ ...upstreamBody, stream: true, stream_options: { include_usage: true } }),
      );
      if (!res.body) throw new HttpError(502, "upstream_error", "Leere Antwort vom KI-Dienst");
      const body = tapSse(res.body, (usage, chars) => {
        const u = usage
          ? { prompt: usage.prompt_tokens, completion: usage.completion_tokens, estimated: false }
          : { prompt: promptEstimate, completion: estimate(chars), estimated: true };
        void record(appName, tenant_id, r, u.prompt, u.completion, started, { stream: true, estimated: u.estimated });
      });
      return new Response(body, {
        headers: {
          "content-type": "text/event-stream; charset=utf-8",
          "cache-control": "no-cache",
          "x-accel-buffering": "no",
          "x-gateway-task": task,
        },
      });
    }

    const res = await call(c, r, priority, "/chat/completions", () => JSON.stringify(upstreamBody));
    const data = (await res.json()) as { usage?: unknown; choices?: { message?: { content?: unknown } }[] };
    const content = String(data.choices?.[0]?.message?.content ?? "");
    const u = usageOf(data.usage, promptEstimate, estimate(content.length));
    const weighted = await record(appName, tenant_id, r, u.prompt, u.completion, started, {
      cache: cacheable ? "miss" : "off",
      estimated: u.estimated,
    });
    if (cacheable) deps.cache.set(key, data);
    return c.json(data, 200, {
      "x-gateway-cache": cacheable ? "miss" : "off",
      "x-gateway-task": task,
      "x-gateway-weighted-tokens": String(weighted),
    });
  });

  // --- POST /v1/embed -----------------------------------------------------
  app.post("/v1/embed", bodyLimit({ maxSize: 10 * MB }), async (c) => {
    const started = Date.now();
    const body = await parse(c, embedBody);
    const r = route("embed", "embed");
    const priority = body.priority ?? r.priority;
    await admit(body.app, body.tenant_id, priority);
    const res = await call(c, r, priority, "/embeddings", () => JSON.stringify({ model: r.model, input: body.input }));
    const data = (await res.json()) as { usage?: unknown };
    const u = usageOf(data.usage, estimate(body.input.join("").length), 0);
    const weighted = await record(body.app, body.tenant_id, r, u.prompt, 0, started, { estimated: u.estimated });
    return c.json(data, 200, { "x-gateway-task": "embed", "x-gateway-weighted-tokens": String(weighted) });
  });

  // --- POST /v1/transcribe ------------------------------------------------
  app.post("/v1/transcribe", bodyLimit({ maxSize: 35 * MB }), async (c) => {
    const started = Date.now();
    const body = await parse(c, transcribeBody);
    const r = route("transcribe", "transcribe");
    const priority = body.priority ?? r.priority;
    const audio = Buffer.from(body.audio, "base64");
    if (audio.length === 0) throw new HttpError(400, "invalid_request", "audio ist leer oder kein Base64");
    await admit(body.app, body.tenant_id, priority);
    const res = await call(
      c,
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
    const data = (await res.json()) as { text?: unknown; usage?: unknown };
    const text = String(data.text ?? "");
    // Ohne Token-Angabe von mittwald zählen wir den erzeugten Text (Schätzung).
    const u = usageOf(data.usage, 0, estimate(text.length));
    const weighted = await record(body.app, body.tenant_id, r, u.prompt, u.completion, started, { estimated: u.estimated });
    return c.json(
      { text, model: r.model, usage: { prompt_tokens: u.prompt, completion_tokens: u.completion, weighted_tokens: weighted } },
      200,
      { "x-gateway-task": "transcribe" },
    );
  });

  // --- POST /v1/ocr -------------------------------------------------------
  app.post("/v1/ocr", bodyLimit({ maxSize: 35 * MB }), async (c) => {
    const started = Date.now();
    const body = await parse(c, ocrBody);
    const r = route("ocr", "ocr");
    const priority = body.priority ?? r.priority;
    await admit(body.app, body.tenant_id, priority);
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
    const res = await call(c, r, priority, "/chat/completions", () => JSON.stringify({ model: r.model, messages }));
    const data = (await res.json()) as { usage?: unknown; choices?: { message?: { content?: unknown } }[] };
    const text = String(data.choices?.[0]?.message?.content ?? "");
    const u = usageOf(data.usage, estimate(body.prompt.length) + 1000, estimate(text.length));
    const weighted = await record(body.app, body.tenant_id, r, u.prompt, u.completion, started, { estimated: u.estimated });
    return c.json(
      { text, model: r.model, usage: { prompt_tokens: u.prompt, completion_tokens: u.completion, weighted_tokens: weighted } },
      200,
      { "x-gateway-task": "ocr" },
    );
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
