import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { QueueFullError, Scheduler, TokenBucket } from "../src/ratelimit.js";
import { sendWithRetry } from "../src/upstream.js";

beforeEach(() => {
  vi.useFakeTimers();
  vi.setSystemTime(new Date("2026-11-07T12:00:00Z"));
});
afterEach(() => vi.useRealTimers());

describe("TokenBucket", () => {
  it("erlaubt erst den Burst, dann GLOBAL_RPM_LIMIT pro Minute", () => {
    const bucket = new TokenBucket(25, 3);
    expect([bucket.tryTake(), bucket.tryTake(), bucket.tryTake(), bucket.tryTake()]).toEqual([true, true, true, false]);
    expect(bucket.msUntilNext()).toBe(2400); // 60 s / 25
    vi.advanceTimersByTime(2400);
    expect(bucket.tryTake()).toBe(true);
    expect(bucket.tryTake()).toBe(false);
  });

  it("bleibt im ungünstigsten 60-s-Fenster unter 30 Anfragen (Starter-Tarif)", () => {
    const bucket = new TokenBucket(25, 3);
    let sent = 0;
    for (let ms = 0; ms < 60_000; ms += 100) {
      while (bucket.tryTake()) sent++;
      vi.advanceTimersByTime(100);
    }
    expect(sent).toBeLessThanOrEqual(28);
    expect(sent).toBeGreaterThanOrEqual(27);
  });
});

describe("Scheduler", () => {
  it("bedient high vor low, sobald eine Marke frei wird", async () => {
    const scheduler = new Scheduler(new TokenBucket(60, 1), 10);
    const order: string[] = [];
    await scheduler.acquire("low"); // nimmt die einzige Marke
    const low = scheduler.acquire("low").then(() => order.push("low"));
    const high = scheduler.acquire("high").then(() => order.push("high"));
    expect(scheduler.stats()).toEqual({ high: 1, low: 1 });
    await vi.advanceTimersByTimeAsync(1000);
    await vi.advanceTimersByTimeAsync(1000);
    await Promise.all([low, high]);
    expect(order).toEqual(["high", "low"]);
  });

  it("lehnt ab, wenn die Warteschlange voll ist", async () => {
    const scheduler = new Scheduler(new TokenBucket(1, 1), 1);
    await scheduler.acquire("low");
    const waiting = scheduler.acquire("low");
    await expect(scheduler.acquire("high")).rejects.toBeInstanceOf(QueueFullError);
    await vi.advanceTimersByTimeAsync(60_000);
    await waiting;
  });

  it("nimmt abgebrochene Anfragen aus der Warteschlange", async () => {
    const scheduler = new Scheduler(new TokenBucket(1, 1), 5);
    await scheduler.acquire("low");
    const ctrl = new AbortController();
    const waiting = scheduler.acquire("low", ctrl.signal);
    ctrl.abort(new Error("weg"));
    await expect(waiting).rejects.toThrow("weg");
    expect(scheduler.size()).toBe(0);
  });
});

describe("Retry mit Backoff", () => {
  const scheduler = () => new Scheduler(new TokenBucket(60_000, 100), 10);
  const opts = (sleeps: number[]) => ({
    maxRetries: 3,
    baseDelayMs: 1000,
    maxDelayMs: 30_000,
    sleep: async (ms: number) => void sleeps.push(ms),
  });

  it("wiederholt bei 429 und 5xx und beachtet Retry-After", async () => {
    const statuses = [429, 503, 200];
    const transport = vi.fn(async () =>
      new Response("{}", { status: statuses.shift()!, headers: statuses.length === 2 ? { "retry-after": "7" } : {} }),
    );
    const sleeps: number[] = [];
    const res = await sendWithRetry(
      transport,
      scheduler(),
      { path: "/x", body: () => "{}", priority: "high", signal: new AbortController().signal },
      opts(sleeps),
    );
    expect(res.status).toBe(200);
    expect(transport).toHaveBeenCalledTimes(3);
    expect(sleeps[0]).toBe(7000);
    expect(sleeps[1]).toBeGreaterThanOrEqual(2000); // 1000 × 2^1 + Jitter
  });

  it("gibt nach maxRetries die letzte Fehlerantwort zurück", async () => {
    const transport = vi.fn(async () => new Response("{}", { status: 500 }));
    const res = await sendWithRetry(
      transport,
      scheduler(),
      { path: "/x", body: () => "{}", priority: "low", signal: new AbortController().signal },
      opts([]),
    );
    expect(res.status).toBe(500);
    expect(transport).toHaveBeenCalledTimes(4);
  });

  it("wiederholt keine 4xx außer 429", async () => {
    const transport = vi.fn(async () => new Response("{}", { status: 400 }));
    const res = await sendWithRetry(
      transport,
      scheduler(),
      { path: "/x", body: () => "{}", priority: "low", signal: new AbortController().signal },
      opts([]),
    );
    expect(res.status).toBe(400);
    expect(transport).toHaveBeenCalledTimes(1);
  });
});

describe("RPM-Anteil je App", () => {
  it("drosselt eine App, ohne die anderen aufzuhalten", async () => {
    const { createScheduler } = await import("../src/ratelimit.js");
    const scheduler = createScheduler({ klatxt: { rpm: 1 } }, 600, 10, 50);
    const served: string[] = [];
    await scheduler.acquire("high", undefined, "klatxt"); // verbraucht die eine Klatxt-Marke
    const k = scheduler.acquire("high", undefined, "klatxt").then(() => served.push("klatxt"));
    const w = scheduler.acquire("low", undefined, "wawisys").then(() => served.push("wawisys"));
    await vi.advanceTimersByTimeAsync(10);
    expect(served).toEqual(["wawisys"]);
    await vi.advanceTimersByTimeAsync(60_000);
    await Promise.all([k, w]);
    expect(served).toEqual(["wawisys", "klatxt"]);
  });
});
