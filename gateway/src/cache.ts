import { createHash } from "node:crypto";

/**
 * Antwort-Cache im Arbeitsspeicher. Er wird nie auf die Platte geschrieben und
 * ist nach einem Neustart leer. Der Schlüssel enthält die App, damit eine App
 * nie die Antwort einer anderen bekommt.
 */
export class ResponseCache {
  private readonly entries = new Map<string, { expires: number; value: unknown }>();

  constructor(
    private readonly ttlMs: number,
    private readonly maxEntries: number,
    private readonly now: () => number = Date.now,
  ) {}

  static key(app: string, model: string, payload: unknown): string {
    return createHash("sha256").update(JSON.stringify([app, model, payload])).digest("hex");
  }

  get(key: string): unknown {
    const hit = this.entries.get(key);
    if (!hit) return undefined;
    if (hit.expires <= this.now()) {
      this.entries.delete(key);
      return undefined;
    }
    // ans Ende rücken, damit beim Verdrängen die ältesten Zugriffe zuerst fliegen
    this.entries.delete(key);
    this.entries.set(key, hit);
    return hit.value;
  }

  set(key: string, value: unknown): void {
    this.entries.delete(key);
    this.entries.set(key, { expires: this.now() + this.ttlMs, value });
    while (this.entries.size > this.maxEntries) {
      const oldest = this.entries.keys().next().value;
      if (oldest === undefined) break;
      this.entries.delete(oldest);
    }
  }

  get size(): number {
    return this.entries.size;
  }
}
