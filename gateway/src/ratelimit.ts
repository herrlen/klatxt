import type { Priority } from "./config.js";

/**
 * Token Bucket: füllt sich mit `ratePerMinute` Marken pro Minute bis `capacity`.
 * Im ungünstigsten 60-s-Fenster gehen ratePerMinute + capacity Anfragen raus.
 */
export class TokenBucket {
  private tokens: number;
  private last: number;

  constructor(
    private readonly ratePerMinute: number,
    private readonly capacity: number,
    private readonly now: () => number = Date.now,
  ) {
    this.tokens = capacity;
    this.last = now();
  }

  private refill(): void {
    const t = this.now();
    this.tokens = Math.min(this.capacity, this.tokens + ((t - this.last) * this.ratePerMinute) / 60_000);
    this.last = t;
  }

  tryTake(): boolean {
    this.refill();
    if (this.tokens >= 1) {
      this.tokens -= 1;
      return true;
    }
    return false;
  }

  available(): boolean {
    this.refill();
    return this.tokens >= 1;
  }

  msUntilNext(): number {
    this.refill();
    return this.tokens >= 1 ? 0 : Math.ceil(((1 - this.tokens) * 60_000) / this.ratePerMinute);
  }
}

export class QueueFullError extends Error {
  constructor() {
    super("Warteschlange voll");
  }
}

interface Waiter {
  app?: string;
  resolve: () => void;
  reject: (reason: unknown) => void;
  cleanup?: () => void;
}

/**
 * Warteschlange vor dem Upstream. Jede Anfrage an mittwald – auch jeder Retry –
 * holt sich vorher eine Marke. "high" wird vor "low" bedient. Hat eine App
 * einen eigenen RPM-Anteil, braucht sie zusätzlich eine Marke aus ihrem Bucket;
 * ist der leer, kommen die Anfragen anderer Apps vorbei (kein Stau an der Spitze).
 */
export class Scheduler {
  private readonly queues: Record<Priority, Waiter[]> = { high: [], low: [] };
  private timer: ReturnType<typeof setTimeout> | undefined;

  constructor(
    private readonly bucket: TokenBucket,
    private readonly maxQueue: number,
    private readonly appBuckets: Map<string, TokenBucket> = new Map(),
  ) {}

  acquire(priority: Priority, signal?: AbortSignal, app?: string): Promise<void> {
    if (signal?.aborted) return Promise.reject(signal.reason);
    if (this.size() >= this.maxQueue) return Promise.reject(new QueueFullError());
    // Eine App allein darf höchstens die halbe Schlange füllen – sonst sperrt ihr Rückstau alle anderen aus.
    if (app !== undefined && this.waiting(app) >= Math.max(1, Math.ceil(this.maxQueue / 2))) {
      return Promise.reject(new QueueFullError());
    }
    return new Promise<void>((resolve, reject) => {
      const waiter: Waiter = { app, resolve, reject };
      if (signal) {
        const onAbort = () => {
          const q = this.queues[priority];
          const i = q.indexOf(waiter);
          if (i >= 0) q.splice(i, 1);
          reject(signal.reason);
        };
        signal.addEventListener("abort", onAbort, { once: true });
        waiter.cleanup = () => signal.removeEventListener("abort", onAbort);
      }
      this.queues[priority].push(waiter);
      this.pump();
    });
  }

  private waiting(app: string): number {
    let n = 0;
    for (const q of [this.queues.high, this.queues.low]) for (const w of q) if (w.app === app) n++;
    return n;
  }

  size(): number {
    return this.queues.high.length + this.queues.low.length;
  }

  stats(): Record<Priority, number> {
    return { high: this.queues.high.length, low: this.queues.low.length };
  }

  private appBucket(w: Waiter): TokenBucket | undefined {
    return w.app === undefined ? undefined : this.appBuckets.get(w.app);
  }

  private next(): { queue: Waiter[]; index: number } | undefined {
    for (const queue of [this.queues.high, this.queues.low]) {
      const index = queue.findIndex((w) => this.appBucket(w)?.available() ?? true);
      if (index >= 0) return { queue, index };
    }
    return undefined;
  }

  private pump(): void {
    while (this.size() > 0 && this.bucket.available()) {
      const pick = this.next();
      if (!pick) break;
      const [waiter] = pick.queue.splice(pick.index, 1);
      this.bucket.tryTake();
      if (waiter) {
        this.appBucket(waiter)?.tryTake();
        waiter.cleanup?.();
        waiter.resolve();
      }
    }
    if (this.size() > 0 && this.timer === undefined) {
      const waiting = [...this.queues.high, ...this.queues.low];
      const appWait = Math.min(...waiting.map((w) => this.appBucket(w)?.msUntilNext() ?? 0));
      this.timer = setTimeout(
        () => {
          this.timer = undefined;
          this.pump();
        },
        Math.max(this.bucket.msUntilNext(), appWait, 1),
      );
    }
  }
}

/** Baut die Warteschlange: globaler Bucket plus je ein Bucket für Apps mit `rpm` in der Config. */
export function createScheduler(
  appRpm: Record<string, { rpm?: number }>,
  globalRpm: number,
  burst: number,
  maxQueue: number,
): Scheduler {
  const apps = new Map<string, TokenBucket>();
  for (const [app, cfg] of Object.entries(appRpm)) {
    if (cfg.rpm) apps.set(app, new TokenBucket(cfg.rpm, Math.min(burst, cfg.rpm)));
  }
  return new Scheduler(new TokenBucket(globalRpm, burst), maxQueue, apps);
}
