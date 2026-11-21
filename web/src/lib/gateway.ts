import "server-only";
import type { WebResult } from "@/lib/web-search";
import { env } from "@/lib/env";
import type { ChatMessage } from "@/lib/prompt";
import { eq } from "drizzle-orm";
import { db } from "@/db";
import { user } from "@/db/schema";

/** Antwort des Gateways auf GET /v1/tenants/:id/usage */
export type Usage = {
  tier: string | null;
  period: "day" | "month";
  period_start: string;
  period_end: string;
  used: number;
  budget: number | null;
  remaining: number | null;
  tasks: string[] | null;
};

export class GatewayError extends Error {
  constructor(
    readonly status: number,
    readonly code: string,
    message: string,
    readonly extra: Record<string, unknown> = {},
  ) {
    super(message);
  }
}

function headers(): Record<string, string> {
  return { authorization: `Bearer ${env().GATEWAY_TOKEN}`, "content-type": "application/json" };
}

async function fail(res: Response): Promise<never> {
  let body: { error?: { code?: string; message?: string } & Record<string, unknown> } = {};
  try {
    body = (await res.json()) as typeof body;
  } catch {
    // kein JSON
  }
  const { code = "gateway_error", message = "Der KI-Dienst ist gerade nicht erreichbar.", ...extra } =
    body.error ?? {};
  throw new GatewayError(res.status, code, message, extra);
}

/** Chat als Stream (OpenAI-Chunks als SSE). Wirft GatewayError bei Sperren und Fehlern. */
export async function chatStream(opts: {
  tenant: string;
  task: string;
  messages: ChatMessage[];
  signal: AbortSignal;
}): Promise<ReadableStream<Uint8Array>> {
  const res = await fetch(new URL("/v1/chat", env().GATEWAY_URL), {
    method: "POST",
    headers: headers(),
    body: JSON.stringify({
      app: "klatxt",
      tenant_id: opts.tenant,
      task: opts.task,
      messages: opts.messages,
      stream: true,
    }),
    signal: opts.signal,
  });
  if (!res.ok || !res.body) return fail(res);
  return res.body;
}

/** Vektoren für die Bedeutungssuche (Reihenfolge wie `input`). */
export async function embed(opts: { tenant: string; input: string[]; dimensions: number; timeoutMs?: number }): Promise<number[][]> {
  const res = await fetch(new URL("/v1/embed", env().GATEWAY_URL), {
    method: "POST",
    headers: headers(),
    body: JSON.stringify({ app: "klatxt", tenant_id: opts.tenant, input: opts.input, dimensions: opts.dimensions, priority: "low" }),
    signal: AbortSignal.timeout(opts.timeoutMs ?? 60_000),
  });
  if (!res.ok) return fail(res);
  const data = (await res.json()) as { data?: { index: number; embedding: number[] }[] };
  const out: number[][] = [];
  for (const d of data.data ?? []) out[d.index] = d.embedding;
  if (out.length !== opts.input.length || out.some((v) => !Array.isArray(v))) {
    throw new GatewayError(502, "embed_incomplete", "Unvollständige Antwort beim Einbetten");
  }
  return out;
}

/** Websuche über das Gateway (SearXNG im Stack); `fetch` = Text der ersten n Seiten mitholen. */
export async function webSearch(opts: { tenant: string; query: string; fetch: number }): Promise<WebResult[]> {
  const res = await fetch(new URL("/v1/search", env().GATEWAY_URL), {
    method: "POST",
    headers: headers(),
    body: JSON.stringify({ app: "klatxt", tenant_id: opts.tenant, query: opts.query, fetch: opts.fetch, language: "de-DE" }),
    signal: AbortSignal.timeout(25_000),
  });
  if (!res.ok) return fail(res);
  return ((await res.json()) as { results?: WebResult[] }).results ?? [];
}

/** Kurze Antwort ohne Stream (z. B. Titel). */
export async function chatOnce(opts: { tenant: string; task: string; messages: ChatMessage[] }): Promise<string> {
  const res = await fetch(new URL("/v1/chat", env().GATEWAY_URL), {
    method: "POST",
    headers: headers(),
    body: JSON.stringify({ app: "klatxt", tenant_id: opts.tenant, task: opts.task, messages: opts.messages, max_tokens: 40 }),
    signal: AbortSignal.timeout(30_000),
  });
  if (!res.ok) return fail(res);
  const data = (await res.json()) as { choices?: { message?: { content?: string } }[] };
  return data.choices?.[0]?.message?.content ?? "";
}

/**
 * Chat für verbundene Apps (/api/v1): Anfrage wie OpenAI, gebucht auf das Konto. Gibt die Antwort des
 * Gateways unverändert zurück (auch Fehler und Streams) – der Aufrufer reicht sie weiter.
 */
export async function chatProxy(tenant: string, body: Record<string, unknown>, signal: AbortSignal): Promise<Response> {
  return fetch(new URL("/v1/chat", env().GATEWAY_URL), {
    method: "POST",
    headers: headers(),
    body: JSON.stringify({ ...body, app: "klatxt", tenant_id: tenant }),
    signal,
  });
}

export async function usage(tenant: string): Promise<Usage> {
  const res = await fetch(new URL(`/v1/tenants/${encodeURIComponent(tenant)}/usage`, env().GATEWAY_URL), {
    headers: headers(),
    signal: AbortSignal.timeout(10_000),
    cache: "no-store",
  });
  if (!res.ok) return fail(res);
  return (await res.json()) as Usage;
}

/** Tarif im Gateway für gesperrte Konten (gateway.yaml): nichts geht, auch nicht über emuchat */
export const BANNED_TIER = "gesperrt";

async function isBanned(tenant: string): Promise<boolean> {
  const [u] = await db().select({ bannedAt: user.bannedAt }).from(user).where(eq(user.id, tenant)).limit(1);
  return !!u?.bannedAt;
}

/**
 * Tarif setzen (Abo gebucht). anchor = Beginn des Abo-Monats für das Monatskontingent.
 * Ist das Konto gesperrt, bleibt es gesperrt – egal, was die Abrechnung gerade setzen will.
 */
export async function setTier(tenant: string, tier: string, anchor?: Date): Promise<void> {
  if (tier !== BANNED_TIER && (await isBanned(tenant))) return putTier(tenant, BANNED_TIER);
  return putTier(tenant, tier, anchor);
}

async function putTier(tenant: string, tier: string, anchor?: Date): Promise<void> {
  const res = await fetch(new URL(`/v1/tenants/${encodeURIComponent(tenant)}/tier`, env().GATEWAY_URL), {
    method: "PUT",
    headers: { ...headers(), "content-type": "application/json" },
    body: JSON.stringify(anchor ? { tier, anchor: anchor.toISOString() } : { tier }),
    signal: AbortSignal.timeout(10_000),
  });
  if (!res.ok) return fail(res);
}

/** Tarifzuordnung beim Gateway entfernen (Konto gelöscht oder Abo beendet → Free). Gesperrt bleibt gesperrt. */
export async function forgetTenant(tenant: string): Promise<void> {
  if (await isBanned(tenant)) return putTier(tenant, BANNED_TIER);
  const res = await fetch(new URL(`/v1/tenants/${encodeURIComponent(tenant)}/tier`, env().GATEWAY_URL), {
    method: "DELETE",
    headers: headers(),
    signal: AbortSignal.timeout(10_000),
  });
  if (!res.ok && res.status !== 404) return fail(res);
}

/** Verständliche Meldung für die Oberfläche. Sperrtexte des Gateways werden übernommen. */
export function userMessage(err: unknown): { code: string; message: string } {
  if (err instanceof GatewayError) {
    if (["task_not_in_tier", "quota_exhausted"].includes(err.code)) return { code: err.code, message: err.message };
    if (err.code === "budget_exceeded")
      return { code: err.code, message: "Klatxt ist gerade stark ausgelastet. Bitte versuche es in ein paar Minuten noch einmal." };
    if (err.code === "queue_full" || err.status === 503)
      return { code: "busy", message: "Gerade sind sehr viele Anfragen unterwegs. Bitte versuche es gleich noch einmal." };
    if (err.code === "timeout") return { code: "timeout", message: "Die Antwort hat zu lange gedauert. Bitte versuche es noch einmal." };
  }
  return { code: "error", message: "Da ist etwas schiefgelaufen. Bitte versuche es noch einmal." };
}
