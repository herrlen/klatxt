import type { Priority } from "./config.js";
import type { Scheduler } from "./ratelimit.js";

/** Eine Anfrage an mittwald (oder den Mock): Pfad relativ zu MITTWALD_AI_BASE_URL. */
export type Transport = (path: string, init: RequestInit) => Promise<Response>;

export function httpTransport(baseUrl: string, apiKey: string): Transport {
  const base = baseUrl.replace(/\/+$/, "");
  return (path, init) =>
    fetch(base + path, {
      ...init,
      headers: { ...(init.headers as Record<string, string>), authorization: `Bearer ${apiKey}` },
    });
}

export interface RetryOptions {
  maxRetries: number;
  baseDelayMs: number;
  maxDelayMs: number;
  sleep: (ms: number, signal: AbortSignal) => Promise<void>;
}

export const defaultRetry: RetryOptions = {
  maxRetries: 3,
  baseDelayMs: 1000,
  maxDelayMs: 30_000,
  sleep: (ms, signal) =>
    new Promise((resolve, reject) => {
      if (signal.aborted) return reject(signal.reason);
      const t = setTimeout(() => {
        signal.removeEventListener("abort", onAbort);
        resolve();
      }, ms);
      const onAbort = () => {
        clearTimeout(t);
        reject(signal.reason);
      };
      signal.addEventListener("abort", onAbort, { once: true });
    }),
};

export interface UpstreamCall {
  path: string;
  /** Wird je Versuch neu erzeugt, damit ein Retry einen frischen Body hat. */
  body: () => BodyInit;
  headers?: Record<string, string>;
  priority: Priority;
  signal: AbortSignal;
  /** App für den RPM-Anteil in der Warteschlange */
  app?: string;
}

function shouldRetry(status: number): boolean {
  return status === 429 || status >= 500;
}

function backoff(attempt: number, opts: RetryOptions, retryAfter: string | null): number {
  const seconds = retryAfter === null ? NaN : Number(retryAfter);
  if (Number.isFinite(seconds) && seconds >= 0) return Math.min(seconds * 1000, opts.maxDelayMs);
  const exp = opts.baseDelayMs * 2 ** attempt;
  return Math.min(exp + Math.random() * opts.baseDelayMs, opts.maxDelayMs);
}

/**
 * Schickt eine Anfrage durch die Warteschlange und wiederholt sie bei 429/5xx
 * und Netzwerkfehlern mit exponentiellem Backoff (Retry-After wird beachtet).
 * Gibt die letzte Antwort zurück, auch wenn sie ein Fehler ist.
 */
export async function sendWithRetry(
  transport: Transport,
  scheduler: Scheduler,
  call: UpstreamCall,
  opts: RetryOptions = defaultRetry,
): Promise<Response> {
  for (let attempt = 0; ; attempt++) {
    await scheduler.acquire(call.priority, call.signal, call.app);
    let res: Response;
    try {
      res = await transport(call.path, {
        method: "POST",
        body: call.body(),
        headers: call.headers,
        signal: call.signal,
      });
    } catch (err) {
      if (call.signal.aborted || attempt >= opts.maxRetries) throw err;
      await opts.sleep(backoff(attempt, opts, null), call.signal);
      continue;
    }
    if (!shouldRetry(res.status) || attempt >= opts.maxRetries) return res;
    await res.body?.cancel();
    await opts.sleep(backoff(attempt, opts, res.headers.get("retry-after")), call.signal);
  }
}
