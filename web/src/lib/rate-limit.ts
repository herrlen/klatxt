// Einfache Begrenzung pro Schlüssel (z. B. Nutzer) im Arbeitsspeicher – reicht für eine Instanz.
// Schützt vor Missbrauch und Skripten; die Kontingente selbst setzt das Gateway durch.

type Window = { limit: number; ms: number };

export const CHAT_LIMITS: Window[] = [
  { limit: 20, ms: 60_000 }, // 20 pro Minute
  { limit: 300, ms: 3_600_000 }, // 300 pro Stunde
];

export class RateLimiter {
  private readonly hits = new Map<string, number[]>();

  constructor(
    private readonly windows: Window[],
    private readonly now: () => number = Date.now,
  ) {}

  /** true = erlaubt (und gezählt); false = Grenze erreicht (nicht gezählt). */
  take(key: string): boolean {
    const t = this.now();
    const longest = Math.max(...this.windows.map((w) => w.ms));
    const list = (this.hits.get(key) ?? []).filter((x) => t - x < longest);
    for (const w of this.windows) {
      if (list.filter((x) => t - x < w.ms).length >= w.limit) {
        this.hits.set(key, list);
        return false;
      }
    }
    list.push(t);
    this.hits.set(key, list);
    if (this.hits.size > 50_000) this.sweep(t, longest);
    return true;
  }

  private sweep(t: number, longest: number) {
    for (const [k, v] of this.hits) if (v.every((x) => t - x >= longest)) this.hits.delete(k);
  }
}

// Am globalen Objekt, damit Next.js (Neuladen von Modulen, mehrere Route-Bundles) nur einen
// Zähler pro Prozess hat.
const g = globalThis as typeof globalThis & { __klatxtChatLimiter?: RateLimiter };
export const chatLimiter = (g.__klatxtChatLimiter ??= new RateLimiter(CHAT_LIMITS));

/** Benannter Zähler je Prozess für weitere Routen (Schlüssel = Nutzer-ID). */
export function limiter(name: string, windows: Window[]): RateLimiter {
  const store = ((globalThis as typeof globalThis & { __klatxtLimiters?: Map<string, RateLimiter> }).__klatxtLimiters ??= new Map());
  let l = store.get(name);
  if (!l) store.set(name, (l = new RateLimiter(windows)));
  return l;
}
