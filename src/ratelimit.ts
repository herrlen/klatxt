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
  resolve: () => void;
  reject: (reason: unknown) => void;
  cleanup?: () => void;
}

/**
 * Warteschlange vor dem Upstream. Jede Anfrage an mittwald – auch jeder Retry –
 * holt sich vorher eine Marke. "high" wird immer vor "low" bedient.
 */
export class Scheduler {
  private readonly queues: Record<Priority, Waiter[]> = { high: [], low: [] };
  private timer: ReturnType<typeof setTimeout> | undefined;

  constructor(
    private readonly bucket: TokenBucket,
    private readonly maxQueue: number,
  ) {}

  acquire(priority: Priority, signal?: AbortSignal): Promise<void> {
    if (signal?.aborted) return Promise.reject(signal.reason);
    if (this.size() >= this.maxQueue) return Promise.reject(new QueueFullError());
    return new Promise<void>((resolve, reject) => {
      const waiter: Waiter = { resolve, reject };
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

  size(): number {
    return this.queues.high.length + this.queues.low.length;
  }

  stats(): Record<Priority, number> {
    return { high: this.queues.high.length, low: this.queues.low.length };
  }

  private pump(): void {
    while (this.size() > 0 && this.bucket.tryTake()) {
      const waiter = this.queues.high.shift() ?? this.queues.low.shift();
      waiter?.cleanup?.();
      waiter?.resolve();
    }
    if (this.size() > 0 && this.timer === undefined) {
      this.timer = setTimeout(() => {
        this.timer = undefined;
        this.pump();
      }, this.bucket.msUntilNext());
    }
  }
}
