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
    await (store as unknown as { sql: { unsafe: (q: string) => Promise<unknown> } }).sql.unsafe("truncate ai_usage");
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
});
