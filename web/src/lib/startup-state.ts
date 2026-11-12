// Startzustand der Datenbank, geteilt zwischen instrumentation (startup.node.ts) und /health.
// Über globalThis, weil Next.js instrumentation und Routen in getrennten Bundles lädt.
export type DbState = "pending" | "ready" | "failed";

const KEY = Symbol.for("klatxt.startup.db");
type Holder = { [KEY]?: { state: DbState; error?: string } };

export function setDbState(state: DbState, error?: string) {
  (globalThis as Holder)[KEY] = { state, error };
}

export function dbState(): { state: DbState; error?: string } {
  return (globalThis as Holder)[KEY] ?? { state: process.env.DATABASE_URL ? "pending" : "ready" };
}
