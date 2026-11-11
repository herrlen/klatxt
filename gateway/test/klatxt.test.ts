import { describe, expect, it } from "vitest";
import { mockTransport } from "../src/mock.js";
import { parseConfig } from "../src/config.js";
import { setup, testConfig, TOKENS } from "./helpers.js";

const msg = (task: string, extra: Record<string, unknown> = {}) => ({
  model: task,
  messages: [{ role: "user", content: "Schreib mir einen Produkttext für Leinenstoff." }],
  ...extra,
});

const row = (tenant: string, weighted: number, created_at: Date, task = "fast") => ({
  app: "klatxt",
  tenant_id: tenant,
  task,
  model: "Qwen3.6-35B-A3B-FP8",
  prompt_tokens: weighted,
  completion_tokens: 0,
  weighted_tokens: weighted,
  created_at,
});

describe("Klatxt über den OpenAI-kompatiblen Eingang", () => {
  it("listet nur Chat-Tasks aus den Klatxt-Tarifen als Modelle", async () => {
    const { app } = setup();
    const res = await app.request("/openai/v1/models", { headers: { authorization: `Bearer ${TOKENS.klatxt}` } });
    const ids = (await res.json()).data.map((m: { id: string }) => m.id).sort();
    expect(ids).toEqual(["assistant", "classify", "fast", "german", "quality"]);
  });

  it("beantwortet Free-Nutzer mit „Schnell“ und bucht auf den Nutzer", async () => {
    const { klatxt, store } = setup();
    const res = await klatxt("u-1", msg("fast"));
    expect(res.status).toBe(200);
    expect((await res.json()).model).toBe("Qwen3.6-35B-A3B-FP8");
    expect(store.rows[0]).toMatchObject({ app: "klatxt", tenant_id: "u-1", task: "fast" });
  });

  it("verlangt den Header x-tenant-id", async () => {
    const { post } = setup();
    expect((await post("/openai/v1/chat/completions", msg("fast"), TOKENS.klatxt)).status).toBe(400);
  });

  it("antwortet Free bei gesperrtem Modell mit einem Upgrade-Hinweis als Chat-Nachricht", async () => {
    let upstream = 0;
    const { klatxt, store } = setup({ transport: async (p, i) => (upstream++, mockTransport(p, i)) });
    const res = await klatxt("u-1", msg("quality"));
    expect(res.status).toBe(200);
    expect(res.headers.get("x-gateway-blocked")).toBe("task_not_in_tier");
    const body = await res.json();
    expect(body.choices[0].message.content).toContain("Ab Klatxt Pro");
    expect(upstream).toBe(0);
    expect(store.rows).toHaveLength(0);
  });

  it("schickt die Sperre auch als Stream, wenn gestreamt wurde", async () => {
    const { klatxt } = setup();
    const res = await klatxt("u-1", msg("assistant", { stream: true }));
    const text = await res.text();
    expect(res.headers.get("content-type")).toContain("text/event-stream");
    expect(text).toContain("Ab Klatxt Pro");
    expect(text.trim().endsWith("data: [DONE]")).toBe(true);
  });

  it("sperrt Free nach 100.000 Credits im Monat und gibt am 1. wieder frei", async () => {
    let now = new Date("2026-11-30T20:00:00Z"); // 21 Uhr in Berlin
    const { klatxt, store } = setup({ now: () => now });
    await store.record(row("u-1", 100_000, new Date("2026-11-08T08:00:00Z")));
    const blocked = await klatxt("u-1", msg("fast"));
    expect(blocked.headers.get("x-gateway-blocked")).toBe("quota_exhausted");
    expect((await blocked.json()).choices[0].message.content).toContain("für diesen Monat");

    now = new Date("2026-12-01T00:05:00Z"); // neuer Kalendermonat (UTC)
    const next = await klatxt("u-1", msg("fast"));
    expect(next.headers.get("x-gateway-blocked")).toBeNull();
  });

  it("spart nichts an: voriger Monat ungenutzt heißt trotzdem nur 100.000", async () => {
    const now = new Date("2026-11-08T12:00:00Z");
    const { usage } = setup({ now: () => now });
    const u = await usage("neu");
    expect(u).toMatchObject({ tier: "free", period: "month", used: 0, budget: 100_000, remaining: 100_000 });
    expect(u.period_start).toBe("2026-11-01T00:00:00.000Z"); // Monat ohne Abo: Kalendermonat (UTC)
  });

  it("schaltet nach dem Upgrade auf Pro frei – mit frischem Monatskontingent ab Abo-Beginn", async () => {
    const now = new Date("2026-11-08T12:00:00Z");
    const { klatxt, setTier, usage, store } = setup({ now: () => now });
    await store.record(row("u-2", 15_000, new Date("2026-11-08T09:00:00Z")));
    expect((await setTier("u-2", "pro")).status).toBe(200);
    expect((await klatxt("u-2", msg("assistant"))).headers.get("x-gateway-blocked")).toBeNull();
    const u = await usage("u-2");
    expect(u).toMatchObject({ tier: "pro", period: "month", budget: 5_000_000, period_start: now.toISOString() });
    expect(u.used).toBeLessThan(1000); // die 15.000 aus Free zählen nicht mit
  });

  it("stuft bei Kündigung wieder auf Free zurück", async () => {
    const { klatxt, setTier } = setup();
    await setTier("u-3", "max");
    expect((await klatxt("u-3", msg("quality"))).headers.get("x-gateway-blocked")).toBeNull();
    await setTier("u-3", "free");
    expect((await klatxt("u-3", msg("quality"))).headers.get("x-gateway-blocked")).toBe("task_not_in_tier");
  });

  it("lehnt unbekannte Tarife und Tarife für Apps ohne Tarife ab", async () => {
    const { setTier, app } = setup();
    expect((await setTier("u-1", "gold")).status).toBe(400);
    const res = await app.request("/v1/tenants/x/tier", {
      method: "PUT",
      headers: { "content-type": "application/json", authorization: `Bearer ${TOKENS.wawisys}` },
      body: JSON.stringify({ tier: "pro" }),
    });
    expect(res.status).toBe(409);
  });

  it("sperrt bei erschöpftem globalem Budget zuerst Free, Pro läuft weiter", async () => {
    const { klatxt, setTier, store } = setup({ globalBudget: 1000 });
    await store.record({ ...row("x", 1000, new Date()), app: "emuchat" });
    await setTier("zahlt", "pro");
    const free = await klatxt("gratis", msg("fast"));
    expect(free.headers.get("x-gateway-blocked")).toBe("budget_exceeded");
    expect((await free.json()).choices[0].message.content).toContain("ausgelastet");
    expect((await klatxt("zahlt", msg("fast"))).headers.get("x-gateway-blocked")).toBeNull();
  });

  it("nutzt für Klatxt nie den Cache", async () => {
    const { klatxt } = setup();
    await klatxt("u-1", msg("fast"));
    const second = await klatxt("u-1", msg("fast"));
    expect(second.headers.get("x-gateway-cache")).toBe("off");
  });

  it("setzt Tarife auch an /v1-Endpunkten durch (z. B. OCR nur ab Pro)", async () => {
    const { post } = setup();
    const res = await post("/v1/ocr", { app: "klatxt", tenant_id: "u-1", file: "iVBORw0KGgo=" }, TOKENS.klatxt);
    expect(res.status).toBe(403);
    expect(await res.json()).toMatchObject({ error: { code: "task_not_in_tier", tier: "free" } });
  });

  it("zeigt anderen Apps ihren Verbrauch je Tenant gegen das Monatsbudget", async () => {
    const { post, usage } = setup();
    await post("/v1/chat", { app: "wawisys", tenant_id: "nordfaden", task: "assistant", messages: [{ role: "user", content: "x" }] });
    const u = await usage("nordfaden", TOKENS.wawisys);
    expect(u).toMatchObject({ tier: null, period: "month", budget: 200_000 });
    expect(u.used).toBeGreaterThan(0);
  });

  it("fällt bei einem Tarif, den die Config nicht mehr kennt, auf Free zurück", async () => {
    const config = parseConfig({ ...testConfig() });
    const { store, usage } = setup({ config });
    await store.setTier({ app: "klatxt", tenant_id: "alt", tier: "legacy", anchor: null, updated_at: new Date() });
    expect((await usage("alt")).tier).toBe("free");
  });

  it("vergisst die Tarifzuordnung, wenn die App das Konto löscht", async () => {
    const { setTier, usage, app } = setup();
    await setTier("weg", "pro");
    const del = () =>
      app.request("/v1/tenants/weg/tier", { method: "DELETE", headers: { authorization: `Bearer ${TOKENS.klatxt}` } });
    expect((await del()).status).toBe(204);
    expect((await usage("weg")).tier).toBe("free");
    expect((await del()).status).toBe(404);
  });
});

describe("emuchat nutzt die Klatxt-Tarife (tiers_from, ein Topf)", () => {
  const emu = (tenant: string, task: string) => ({
    app: "emuchat",
    tenant_id: tenant,
    task,
    messages: [{ role: "user", content: "Fass den Channel zusammen." }],
  });

  it("gilt der Klatxt-Tarif des Kontos auch in emuchat", async () => {
    const { post, setTier } = setup();
    const free = await post("/v1/chat", emu("k-1", "assistant"), TOKENS.emuchat);
    expect(free.status).toBe(403);
    expect(await free.json()).toMatchObject({ error: { code: "task_not_in_tier", tier: "free" } });
    expect((await post("/v1/chat", emu("k-1", "fast"), TOKENS.emuchat)).status).toBe(200);
    await setTier("k-1", "pro");
    expect((await post("/v1/chat", emu("k-1", "assistant"), TOKENS.emuchat)).status).toBe(200);
  });

  it("zieht Chat und emuchat vom selben Kontingent ab", async () => {
    const now = new Date("2026-11-20T12:00:00Z");
    const { post, store, usage } = setup({ now: () => now });
    await store.record(row("k-2", 60_000, new Date("2026-11-10T08:00:00Z")));
    await store.record({ ...row("k-2", 40_000, new Date("2026-11-12T08:00:00Z")), app: "emuchat" });
    const res = await post("/v1/chat", emu("k-2", "fast"), TOKENS.emuchat);
    expect(res.status).toBe(429);
    expect(await res.json()).toMatchObject({ error: { code: "quota_exhausted" } });
    expect(await usage("k-2")).toMatchObject({ tier: "free", used: 100_000, remaining: 0 });
    expect(await usage("k-2", TOKENS.emuchat)).toMatchObject({ tier: "free", used: 100_000, budget: 100_000 });
  });

  it("darf den Tarif nicht selbst setzen", async () => {
    const { app } = setup();
    const res = await app.request("/v1/tenants/k-3/tier", {
      method: "PUT",
      headers: { "content-type": "application/json", authorization: `Bearer ${TOKENS.emuchat}` },
      body: JSON.stringify({ tier: "business" }),
    });
    expect(res.status).toBe(409);
  });

  it("lehnt tiers_from auf eine App ohne Tarife ab", () => {
    const c = testConfig();
    expect(() =>
      parseConfig({ ...c, budgets: { ...c.budgets, apps: { ...c.budgets.apps, wytboard: { tiers_from: "wawisys" } } } }),
    ).toThrow(/keine Tarife/);
  });
});
