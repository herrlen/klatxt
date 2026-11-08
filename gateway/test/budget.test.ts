import { describe, expect, it, vi } from "vitest";
import { BudgetGuard, decide, limitsFor } from "../src/budget.js";
import { silentLogger } from "../src/log.js";
import { MemoryStore } from "../src/store.js";
import { testConfig, usageRow } from "./helpers.js";

describe("Budget-Entscheidung", () => {
  const limits = { global: 1000, app: 500, tenant: 100 };

  it("lässt durch, solange alle Stufen Luft haben", () => {
    expect(decide({ global: 10, app: 10, tenant: 10 }, limits, "low")).toMatchObject({ allowed: true });
  });

  it("sperrt den Tenant, wenn sein Budget erreicht ist – auch bei high", () => {
    expect(decide({ global: 100, app: 100, tenant: 100 }, limits, "high")).toMatchObject({ allowed: false, scope: "tenant" });
  });

  it("sperrt die App, wenn ihr Budget erreicht ist – auch bei high", () => {
    expect(decide({ global: 500, app: 500, tenant: 0 }, limits, "high")).toMatchObject({ allowed: false, scope: "app" });
  });

  it("lässt bei 100 % global nur noch high durch", () => {
    const usage = { global: 1000, app: 0, tenant: 0 };
    expect(decide(usage, limits, "low")).toMatchObject({ allowed: false, scope: "global" });
    expect(decide(usage, limits, "high")).toMatchObject({ allowed: true });
  });

  it("kennt Stufen ohne Grenze", () => {
    expect(decide({ global: 0, app: 1e9, tenant: 1e9 }, { global: 1000 }, "low")).toMatchObject({ allowed: true });
  });
});

describe("Budget-Grenzen aus der Config", () => {
  const config = testConfig({ tenants: { "wawisys:gross": 900_000 } });

  it("nimmt App-Budget und Standard je Tenant", () => {
    expect(limitsFor(config, 5e6, "wawisys", "klein")).toEqual({ global: 5e6, app: 2_000_000, tenant: 200_000 });
  });

  it("nimmt die Ausnahme für einen einzelnen Tenant", () => {
    expect(limitsFor(config, 5e6, "wawisys", "gross").tenant).toBe(900_000);
  });

  it("hat für unbekannte Apps nur das globale Budget", () => {
    expect(limitsFor(config, 5e6, "neu", "x")).toEqual({ global: 5e6, app: undefined, tenant: undefined });
  });
});

describe("BudgetGuard", () => {
  const now = new Date("2026-11-15T12:00:00Z");

  it("zählt nur den laufenden Monat", async () => {
    const store = new MemoryStore();
    await store.record(usageRow("wawisys", "t", 200_000, new Date("2026-10-31T23:59:59Z")));
    const guard = new BudgetGuard(store, testConfig(), 1_000_000, async () => {}, silentLogger, () => now);
    expect(await guard.check("wawisys", "t", "low")).toMatchObject({ allowed: true });
    await store.record(usageRow("wawisys", "t", 200_000, now));
    expect(await guard.check("wawisys", "t", "low")).toMatchObject({ allowed: false, scope: "tenant" });
  });

  it("meldet 80 % und 100 % je Monat genau einmal", async () => {
    const store = new MemoryStore();
    const notify = vi.fn(async () => {});
    const log = vi.fn();
    const guard = new BudgetGuard(store, testConfig(), 1000, notify, log, () => now);

    await store.record(usageRow("emuchat", "a", 700, now));
    await guard.check("emuchat", "a", "low");
    expect(notify).not.toHaveBeenCalled();

    await store.record(usageRow("emuchat", "b", 100, now));
    await guard.check("emuchat", "a", "low");
    await guard.check("emuchat", "a", "low");
    expect(notify).toHaveBeenCalledTimes(1);
    expect(notify).toHaveBeenLastCalledWith("budget.global.80", expect.objectContaining({ used: 800, budget: 1000 }));
    expect(log).toHaveBeenCalledWith("warn", "budget.global.80", expect.anything());

    await store.record(usageRow("emuchat", "b", 200, now));
    await guard.check("emuchat", "a", "high");
    await guard.check("emuchat", "a", "high");
    expect(notify).toHaveBeenCalledTimes(2);
    expect(notify).toHaveBeenLastCalledWith("budget.global.100", expect.objectContaining({ used: 1000 }));
  });
});
