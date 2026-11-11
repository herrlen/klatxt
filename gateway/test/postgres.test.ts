import { afterAll, beforeAll, describe, expect, it } from "vitest";
import { PostgresStore } from "../src/store.js";
import { usageRow } from "./helpers.js";

// Läuft nur mit TEST_DATABASE_URL (z. B. nach `pnpm db:up`):
// TEST_DATABASE_URL=postgres://gateway:gateway@127.0.0.1:5439/gateway pnpm test
const url = process.env.TEST_DATABASE_URL;

describe.skipIf(!url)("PostgresStore", () => {
  let store: PostgresStore;
  const since = new Date("2026-11-01T00:00:00Z");

  beforeAll(async () => {
    store = new PostgresStore(url!);
    await store.migrate();
    await store.migrate(); // idempotent
    // eigene Tabelle je Lauf wäre sauberer; hier reicht Aufräumen
    await (store as unknown as { sql: { unsafe: (q: string) => Promise<unknown> } }).sql.unsafe("truncate ai_usage; truncate tenant_tiers");
  });
  afterAll(async () => store?.close());

  it("summiert global, je App und je Tenant im Zeitraum", async () => {
    await store.record(usageRow("wawisys", "a", 100.5, new Date("2026-11-02T00:00:00Z")));
    await store.record(usageRow("wawisys", "b", 200, new Date("2026-11-03T00:00:00Z")));
    await store.record(usageRow("emuchat", "a", 50, new Date("2026-11-04T00:00:00Z")));
    await store.record(usageRow("wawisys", "a", 999, new Date("2026-10-30T00:00:00Z")));
    expect(await store.totals(since, "wawisys", "a")).toEqual({ global: 350.5, app: 300.5, tenant: 100.5 });
  });

  it("gruppiert den Bericht nach App, Tenant und Task", async () => {
    const report = await store.report(since);
    expect(report).toHaveLength(3);
    expect(report.find((r) => r.app === "wawisys" && r.tenant_id === "a")).toMatchObject({ requests: 1, weighted_tokens: 100.5 });
  });

  it("zählt den Tenant ab eigenem Zeitpunkt, auch über den Monatsanfang hinweg", async () => {
    // Abo seit 25.10.: Tenant-Zeitraum beginnt vor dem Kalendermonat
    await store.record(usageRow("klatxt", "abo", 70, new Date("2026-10-28T00:00:00Z")));
    await store.record(usageRow("klatxt", "abo", 30, new Date("2026-11-05T00:00:00Z")));
    const t = await store.totals(since, "klatxt", "abo", new Date("2026-10-25T00:00:00Z"));
    expect(t.tenant).toBe(100);
    expect(t.app).toBe(30);
  });

  it("zählt für einen gemeinsamen Topf den Tenant über mehrere Apps", async () => {
    await store.record(usageRow("emuchat", "abo", 25, new Date("2026-11-06T00:00:00Z")));
    const t = await store.totals(since, "emuchat", "abo", new Date("2026-10-25T00:00:00Z"), ["klatxt", "emuchat"]);
    expect(t.tenant).toBe(125);
    expect(t.app).toBe(75); // emuchat: 50 (Tenant a) + 25
  });

  it("speichert und überschreibt den Tarif eines Tenants", async () => {
    const anchor = new Date("2026-11-08T12:00:00Z");
    await store.setTier({ app: "klatxt", tenant_id: "u", tier: "pro", anchor, updated_at: anchor });
    await store.setTier({ app: "klatxt", tenant_id: "u", tier: "pro", anchor, updated_at: anchor });
    expect(await store.getTier("klatxt", "u")).toMatchObject({ tier: "pro", anchor });
    expect(await store.getTier("klatxt", "fehlt")).toBeUndefined();
    expect(await store.deleteTier("klatxt", "u")).toBe(true);
    expect(await store.getTier("klatxt", "u")).toBeUndefined();
    expect(await store.deleteTier("klatxt", "u")).toBe(false);
  });
});
