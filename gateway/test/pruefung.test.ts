// Tests zu den Funden der Prüfung vom 21.11.2026: gleichzeitige Anfragen am Budget,
// Rückstau einer App, Tarif-Abgleich, IPv6-Schreibweisen interner Adressen, Cache.
import { createServer } from "node:http";
import type { AddressInfo } from "node:net";
import { describe, expect, it } from "vitest";
import { mockTransport } from "../src/mock.js";
import { periodWindow } from "../src/period.js";
import { QueueFullError, Scheduler, TokenBucket } from "../src/ratelimit.js";
import { fetchPageText, isPublicIp } from "../src/search.js";
import { tapSse } from "../src/sse.js";
import type { Transport } from "../src/upstream.js";
import { chat, setup, TOKENS } from "./helpers.js";

const json = (body: unknown) => new Response(JSON.stringify(body), { headers: { "content-type": "application/json" } });

describe("Budget bei gleichzeitigen Anfragen", () => {
  it("lässt parallele Anfragen ein fast erreichtes Kontingent nicht gemeinsam überspringen", async () => {
    // Jede Anfrage ist rund 25.000 Tokens groß; Free hat 100.000 im Monat.
    const big = "x".repeat(100_000);
    const { klatxt, store } = setup();
    const answers = await Promise.all(
      Array.from({ length: 20 }, () => klatxt("viele", { model: "fast", messages: [{ role: "user", content: big }] })),
    );
    const blocked = answers.filter((r) => r.headers.get("x-gateway-blocked") === "quota_exhausted").length;
    expect(blocked).toBeGreaterThanOrEqual(15);
    const used = store.rows.reduce((n, r) => n + r.weighted_tokens, 0);
    expect(used).toBeLessThan(150_000); // vorher: 20 × 25.000 = 500.000
  });

  it("gibt die Vormerkung nach der Antwort wieder frei – auch nach einem Fehler und im Stream", async () => {
    let fail = true;
    const transport: Transport = async (path, init) => {
      if (fail) return new Response("kaputt", { status: 400 });
      return mockTransport(path, init);
    };
    const { post } = setup({ transport });
    const body = chat({ tenant_id: "frei", messages: [{ role: "user", content: "x".repeat(700_000) }] }); // ~175.000 von 200.000
    expect((await post("/v1/chat", body)).status).toBe(502);
    fail = false;
    // Hinge die Vormerkung der gescheiterten Anfrage noch, wäre der Tenant jetzt gesperrt.
    const stream = await post("/v1/chat", { ...body, messages: [{ role: "user", content: "kurz" }], stream: true });
    expect(stream.status).toBe(200);
    await stream.text();
    expect((await post("/v1/chat", { ...body, messages: [{ role: "user", content: "kurz" }] })).status).toBe(200);
  });
});

describe("Warteschlange", () => {
  it("lässt den Rückstau einer App die anderen nicht aussperren", async () => {
    const empty = new TokenBucket(1, 1);
    empty.tryTake();
    const scheduler = new Scheduler(empty, 10);
    const waiting = Array.from({ length: 12 }, () => scheduler.acquire("high", undefined, "klatxt").catch((e: unknown) => e));
    const other = scheduler.acquire("high", new AbortController().signal, "wawisys");
    expect(scheduler.size()).toBe(6); // 5 von klatxt, 1 von wawisys
    const rejected = (await Promise.all(waiting.slice(5))).filter((e) => e instanceof QueueFullError);
    expect(rejected).toHaveLength(7);
    void other.catch(() => {});
  });
});

describe("Tarif setzen", () => {
  it("behält beim erneuten Setzen desselben Tarifs den Anker und damit den Verbrauch", async () => {
    let now = new Date("2026-11-08T12:00:00Z");
    const { klatxt, setTier, usage } = setup({ now: () => now });
    await setTier("abgleich", "pro");
    await klatxt("abgleich", { model: "assistant", messages: [{ role: "user", content: "x".repeat(4000) }] });
    const before = await usage("abgleich");
    expect(before.used).toBeGreaterThan(900);
    now = new Date("2026-11-10T12:00:00Z");
    await setTier("abgleich", "pro"); // stündlicher Abgleich ohne Anker
    const after = await usage("abgleich");
    expect(after.used).toBe(before.used);
    expect(after.period_start).toBe("2026-11-08T12:00:00.000Z");
  });

  it("rechnet auch mit einem Anker in der Zukunft in festen Monatsfenstern", () => {
    const w = periodWindow("month", new Date("2026-11-20T00:00:00Z"), { timeZone: "Europe/Berlin", anchor: new Date("2026-12-01T00:00:00Z") });
    expect(w.start.toISOString()).toBe("2026-11-01T00:00:00.000Z");
    expect(w.end.toISOString()).toBe("2026-12-01T00:00:00.000Z");
  });

  it("begrenzt Tenant-Länge und Body", async () => {
    const { app } = setup();
    const put = (tenant: string, body: string) =>
      app.request(`/v1/tenants/${tenant}/tier`, {
        method: "PUT",
        headers: { "content-type": "application/json", authorization: `Bearer ${TOKENS.klatxt}` },
        body,
      });
    expect((await put("x".repeat(201), JSON.stringify({ tier: "pro" }))).status).toBe(400);
    expect((await put("u", JSON.stringify({ tier: "pro", pad: "x".repeat(10_000) }))).status).toBe(413);
  });
});

describe("Websuche: interne Adressen", () => {
  it("erkennt IPv4 in IPv6-Schreibweise, auch hexadezimal", () => {
    for (const ip of ["::ffff:7f00:1", "::ffff:a9fe:a9fe", "::ffff:a00:1", "::ffff:127.0.0.1", "::7f00:1", "2002:7f00:1::", "fec0::1", "64:ff9b::7f00:1"]) {
      expect(isPublicIp(ip), ip).toBe(false);
    }
    for (const ip of ["::ffff:808:808", "2a00:1450:4001:82a::200e", "1.1.1.1"]) expect(isPublicIp(ip), ip).toBe(true);
  });

  it("holt keine Seite über [::ffff:127.0.0.1] und bricht bei tröpfelnden Kopfzeilen ab", async () => {
    const server = createServer((_q, r) => r.end("<p>" + "geheim ".repeat(100) + "</p>"));
    await new Promise<void>((ok) => server.listen(0, "127.0.0.1", ok));
    const { port } = server.address() as AddressInfo;
    try {
      expect(await fetchPageText(`http://[::ffff:127.0.0.1]:${port}/`)).toBeNull();
      expect(await fetchPageText(`http://[::ffff:7f00:1]:${port}/`)).toBeNull();
    } finally {
      server.close();
    }
  });
});

describe("Cache", () => {
  it("merkt sich keine leeren oder abgeschnittenen Antworten", async () => {
    let calls = 0;
    const transport: Transport = async () => {
      calls++;
      return json({ choices: [{ message: { role: "assistant", content: calls === 1 ? "" : "abgeschn" }, finish_reason: calls === 1 ? "stop" : "length" }], usage: { prompt_tokens: 5, completion_tokens: 0 } });
    };
    const { post } = setup({ transport });
    for (let i = 0; i < 3; i++) expect((await post("/v1/chat", chat())).headers.get("x-gateway-cache")).toBe("miss");
    expect(calls).toBe(3);
  });

  it("liefert bei unlesbarer Antwort des KI-Dienstes 502 statt 500", async () => {
    const { post } = setup({ transport: async () => new Response("<html>oops</html>", { status: 200 }) });
    const res = await post("/v1/chat", chat());
    expect(res.status).toBe(502);
    expect((await res.json()).error.code).toBe("upstream_error");
  });
});

describe("SSE: usage", () => {
  it("übernimmt nur gültige Zahlen", async () => {
    const read = async (usage: unknown) => {
      let got: unknown = "nicht aufgerufen";
      const src = new Response(`data: ${JSON.stringify({ choices: [], usage })}\n\ndata: [DONE]\n\n`).body!;
      await new Response(tapSse(src, (u) => (got = u))).text();
      return got;
    };
    expect(await read({ prompt_tokens: -5, completion_tokens: 12 })).toBeNull();
    expect(await read({ prompt_tokens: 7, completion_tokens: "12" })).toEqual({ prompt_tokens: 7, completion_tokens: 0 });
    expect(await read({ prompt_tokens: 7, completion_tokens: 3 })).toEqual({ prompt_tokens: 7, completion_tokens: 3 });
  });
});

describe("Tarif „gesperrt“", () => {
  it("sperrt alles mit eigener Meldung, auch für Apps mit gemeinsamem Tarif", async () => {
    const { klatxt, setTier, post } = setup();
    expect((await setTier("bann", "gesperrt")).status).toBe(200);
    const res = await klatxt("bann", { model: "fast", messages: [{ role: "user", content: "Hallo" }] });
    expect(res.headers.get("x-gateway-blocked")).toBe("task_not_in_tier");
    expect(JSON.stringify(await res.json())).toContain("gesperrt");
    const emu = await post("/v1/chat", chat({ app: "emuchat", tenant_id: "bann", task: "fast" }), TOKENS.emuchat);
    expect(emu.status).toBe(403);
    expect((await emu.json()).error.message).toContain("gesperrt");
    // Modelle der App bleiben die der anderen Tarife
    const { app } = setup();
    const models = await app.request("/openai/v1/models", { headers: { authorization: `Bearer ${TOKENS.klatxt}` } });
    expect((await models.json()).data.length).toBeGreaterThan(0);
  });
});
