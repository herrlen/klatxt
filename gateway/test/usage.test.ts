import { describe, expect, it } from "vitest";
import { setup, TOKENS, usageRow } from "./helpers.js";

// GET /v1/usage: der laufende Monat für den Betreiber einer App (emuchat-Betreiber-Übersicht).
describe("GET /v1/usage", () => {
  const now = new Date("2026-11-22T12:00:00Z");
  const get = async (app: ReturnType<typeof setup>["app"], token: string) =>
    app.request("/v1/usage", { headers: { authorization: `Bearer ${token}` } });

  it("zeigt den Monat gesamt und je App, ohne den Vormonat", async () => {
    const { app, store } = setup({ now: () => now, globalBudget: 10_000 });
    await store.record(usageRow("emuchat", "k-1", 1_000, now));
    await store.record(usageRow("klatxt", "k-2", 3_000, now));
    await store.record(usageRow("emuchat", "k-1", 5_000, new Date("2026-10-15T12:00:00Z")));
    const res = await get(app, TOKENS.emuchat);
    expect(res.status).toBe(200);
    expect(await res.json()).toEqual({
      month: "2026-11",
      resets_at: "2026-12-01T00:00:00.000Z", // Budgets laufen pro Monat in UTC (month.ts)
      global: { used: 4_000, budget: 10_000, exhausted: false },
      app: { used: 1_000, budget: 5_000_000 },
    });
  });

  it("meldet ein erschöpftes Gesamtbudget", async () => {
    const { app, store } = setup({ now: () => now, globalBudget: 2_000 });
    await store.record(usageRow("klatxt", "k-2", 2_000, now));
    const body = (await (await get(app, TOKENS.emuchat)).json()) as { global: { exhausted: boolean } };
    expect(body.global.exhausted).toBe(true);
  });

  it("nur mit App-Token", async () => {
    const { app } = setup({ now: () => now });
    expect((await get(app, "falsch")).status).toBe(401);
  });
});
