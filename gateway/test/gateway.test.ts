import { describe, expect, it, vi } from "vitest";
import { EMBEDDING_DIMENSIONS, mockTransport } from "../src/mock.js";
import { ADMIN, chat, setup, TOKENS, usageRow } from "./helpers.js";

describe("Mock-Modus: /v1/chat", () => {
  it("antwortet im OpenAI-Format und bucht gewichtete Tokens", async () => {
    const { post, store } = setup();
    const res = await post("/v1/chat", chat({ task: "quality" }));
    expect(res.status).toBe(200);
    const body = await res.json();
    expect(body).toMatchObject({
      object: "chat.completion",
      model: "Qwen3.8-27B-NVFP4",
      choices: [{ message: { role: "assistant" } }],
      usage: { prompt_tokens: expect.any(Number), completion_tokens: expect.any(Number) },
    });
    const [row] = store.rows;
    expect(row).toMatchObject({ app: "wawisys", tenant_id: "nordfaden", task: "quality", model: "Qwen3.8-27B-NVFP4" });
    expect(row!.weighted_tokens).toBe((body.usage.prompt_tokens + body.usage.completion_tokens) * 3);
    expect(res.headers.get("x-gateway-weighted-tokens")).toBe(String(row!.weighted_tokens));
  });

  it("streamt SSE durch und bucht die usage aus dem letzten Chunk", async () => {
    const { post, store } = setup();
    const res = await post("/v1/chat", chat({ stream: true }));
    expect(res.headers.get("content-type")).toContain("text/event-stream");
    const text = await res.text();
    expect(text).toContain('"object":"chat.completion.chunk"');
    expect(text.trim().endsWith("data: [DONE]")).toBe(true);
    const usage = JSON.parse(text.split("\n\n").filter((l) => l.includes('"usage"')).at(-1)!.slice(6)).usage;
    await vi.waitFor(() => expect(store.rows).toHaveLength(1));
    expect(store.rows[0]!.weighted_tokens).toBe(usage.prompt_tokens + usage.completion_tokens);
  });

  it("liefert identische Anfragen aus dem Cache, getrennt nach App", async () => {
    const { post, store } = setup();
    const first = await post("/v1/chat", chat());
    const second = await post("/v1/chat", chat());
    expect(first.headers.get("x-gateway-cache")).toBe("miss");
    expect(second.headers.get("x-gateway-cache")).toBe("hit");
    expect(await second.json()).toEqual(await first.json());
    expect(store.rows).toHaveLength(1);

    const other = await post("/v1/chat", chat({ app: "inhouseticket" }), TOKENS.inhouseticket);
    expect(other.headers.get("x-gateway-cache")).toBe("miss");
    const differentMessages = await post("/v1/chat", chat({ messages: [{ role: "user", content: "anders" }] }));
    expect(differentMessages.headers.get("x-gateway-cache")).toBe("miss");
  });

  it("schickt Modell-ID und Task-Parameter an mittwald, keine Gateway-Felder; Anfrage hat Vorrang", async () => {
    const seen: unknown[] = [];
    const { post } = setup({
      transport: async (path, init) => {
        seen.push(JSON.parse(String(init.body)));
        return mockTransport(path, init);
      },
    });
    await post("/v1/chat", chat({ task: "summary", temperature: 0.2, priority: "low" }));
    expect(seen[0]).toEqual({
      model: "Qwen3.6-35B-A3B-FP8",
      messages: [{ role: "user", content: "Welche Artikel laufen leer?" }],
      temperature: 0.2,
      chat_template_kwargs: { enable_thinking: false },
      top_p: 0.8,
      top_k: 20,
      presence_penalty: 1.5,
    });
  });

  it("wiederholt bei 429 von mittwald und kommt dann durch", async () => {
    let calls = 0;
    const { post } = setup({
      transport: async (path, init) => (++calls === 1 ? new Response("{}", { status: 429 }) : mockTransport(path, init)),
    });
    expect((await post("/v1/chat", chat())).status).toBe(200);
    expect(calls).toBe(2);
  });

  it("meldet anhaltende Fehler von mittwald als 502, ohne zu buchen", async () => {
    const { post, store } = setup({ transport: async () => new Response("{}", { status: 500 }) });
    const res = await post("/v1/chat", chat());
    expect(res.status).toBe(502);
    expect(await res.json()).toMatchObject({ error: { code: "upstream_error", upstream_status: 500 } });
    expect(store.rows).toHaveLength(0);
  });
});

describe("Auth und Validierung", () => {
  it("verlangt ein gültiges App-Token", async () => {
    const { post } = setup();
    expect((await post("/v1/chat", chat(), "falsch")).status).toBe(401);
  });

  it("lässt eine App nicht im Namen einer anderen buchen", async () => {
    const { post } = setup();
    const res = await post("/v1/chat", chat({ app: "emuchat" }), TOKENS.wawisys);
    expect(res.status).toBe(403);
  });

  it("lehnt unbekannte Tasks und falsche Bodies ab", async () => {
    const { post } = setup();
    expect((await post("/v1/chat", chat({ task: "nix" }))).status).toBe(400);
    expect((await post("/v1/chat", chat({ task: "embed" }))).status).toBe(400);
    expect((await post("/v1/chat", chat({ messages: [] }))).status).toBe(400);
  });
});

describe("Budgets über HTTP", () => {
  it("sperrt einen Tenant mit 429, wenn sein Monatsbudget erreicht ist", async () => {
    const { post, store } = setup();
    await store.record(usageRow("wawisys", "nordfaden", 200_000));
    const res = await post("/v1/chat", chat());
    expect(res.status).toBe(429);
    expect(await res.json()).toMatchObject({ error: { code: "budget_exceeded", scope: "tenant" } });
    expect((await post("/v1/chat", chat({ tenant_id: "andere" }))).status).toBe(200);
  });

  it("lässt bei erschöpftem globalem Budget nur high durch", async () => {
    const { post, store } = setup({ globalBudget: 1000 });
    await store.record(usageRow("emuchat", "x", 1000));
    expect((await post("/v1/chat", chat({ task: "summary" }))).status).toBe(429);
    expect((await post("/v1/chat", chat({ task: "summary", priority: "high" }))).status).toBe(200);
    expect((await post("/v1/chat", chat({ task: "assistant", priority: "low" }))).status).toBe(429);
  });
});

describe("Mock-Modus: embed, transcribe, ocr", () => {
  it("/v1/embed liefert Vektoren und bucht nur Prompt-Tokens × 0,5", async () => {
    const { post, store } = setup();
    const res = await post("/v1/embed", { app: "wawisys", tenant_id: "t", input: ["Leinen", "Baumwolle"] });
    const body = await res.json();
    expect(body.data).toHaveLength(2);
    expect(body.data[0].embedding).toHaveLength(EMBEDDING_DIMENSIONS);
    expect(store.rows[0]).toMatchObject({ task: "embed", completion_tokens: 0 });
    expect(store.rows[0]!.weighted_tokens).toBe(body.usage.prompt_tokens * 0.5);
  });

  it("/v1/embed reicht dimensions an mittwald durch", async () => {
    const seen: Record<string, unknown>[] = [];
    const { post } = setup({
      transport: async (path, init) => {
        seen.push(JSON.parse(String(init.body)));
        return mockTransport(path, init);
      },
    });
    const res = await post("/v1/embed", { app: "wawisys", tenant_id: "t", input: ["Leinen"], dimensions: 1024 });
    expect(seen[0]).toEqual({ model: "Qwen3-Embedding-8B", input: ["Leinen"], dimensions: 1024 });
    expect((await res.json()).data[0].embedding).toHaveLength(1024);
    expect((await post("/v1/embed", { app: "wawisys", tenant_id: "t", input: ["x"], dimensions: 5 })).status).toBe(400);
  });

  it("/v1/transcribe schickt die Datei als multipart und gibt Text zurück", async () => {
    const { post, store } = setup();
    const audio = Buffer.from("RIFF....WAVEfmt ").toString("base64");
    const res = await post("/v1/transcribe", { app: "wawisys", tenant_id: "t", audio, filename: "a.wav", mime: "audio/wav" });
    expect(res.status).toBe(200);
    expect(await res.json()).toMatchObject({
      text: expect.stringContaining("16 Bytes"),
      model: "whisper-large-v3-turbo",
      klatxt: { ai_generated: true, digital_source_type: "trainedAlgorithmicMedia", model_alias: "transcribe" },
    });
    expect(res.headers.get("x-ai-generated")).toBe("true");
    expect(res.headers.get("x-ai-source-type")).toBe("trainedAlgorithmicMedia");
    expect(store.rows[0]).toMatchObject({ task: "transcribe" });
  });

  it("/v1/ocr schickt das Bild an GLM-OCR und gibt Text zurück", async () => {
    const { post, store } = setup();
    const res = await post("/v1/ocr", { app: "wawisys", tenant_id: "t", file: "iVBORw0KGgo=", mime: "image/png" });
    expect(res.status).toBe(200);
    expect(await res.json()).toMatchObject({
      text: expect.stringContaining("mock-ocr"),
      model: "GLM-OCR",
      klatxt: { ai_generated: true, digital_source_type: "trainedAlgorithmicMedia", model_alias: "ocr" },
    });
    expect(res.headers.get("x-ai-generated")).toBe("true");
    expect(store.rows[0]).toMatchObject({ task: "ocr", model: "GLM-OCR" });
  });
});

describe("Datenschutz", () => {
  it("schreibt keine Inhalte ins Log oder in ai_usage", async () => {
    const lines: string[] = [];
    const { post, store, app } = setup();
    void app;
    const spy = vi.spyOn(console, "log").mockImplementation((l) => void lines.push(String(l)));
    const secret = "Geheime Kundennachricht 4711";
    await post("/v1/chat", chat({ messages: [{ role: "user", content: secret }] }));
    spy.mockRestore();
    expect(JSON.stringify(store.rows)).not.toContain(secret);
    expect(lines.join("\n")).not.toContain(secret);
  });
});

describe("Admin-Seite", () => {
  it("braucht das Admin-Token", async () => {
    const { app } = setup();
    expect((await app.request("/admin")).status).toBe(401);
    expect((await app.request("/admin", { headers: { authorization: `Bearer ${TOKENS.wawisys}` } })).status).toBe(401);
  });

  it("zeigt Verbrauch pro App, Tenant und Task gegen das Budget", async () => {
    const { app, store } = setup();
    await store.record(usageRow("wawisys", "nordfaden", 150_000));
    await store.record({ ...usageRow("emuchat", "<script>", 50_000), task: "summary" });
    const auth = { authorization: "Basic " + Buffer.from(`admin:${ADMIN}`).toString("base64") };
    const json = await (await app.request("/admin/usage.json", { headers: auth })).json();
    expect(json.global).toMatchObject({ used: 200_000, budget: 5_000_000, ratio: 0.04 });
    expect(json.apps.find((a: { app: string }) => a.app === "wawisys")).toMatchObject({ used: 150_000, budget: 2_000_000 });
    expect(json.tenants[0]).toMatchObject({ app: "wawisys", tenant_id: "nordfaden", ratio: 0.75 });
    expect(json.tasks.map((t: { task: string }) => t.task)).toEqual(["assistant", "summary"]);
    const html = await (await app.request("/admin", { headers: auth })).text();
    expect(html).toContain("&lt;script&gt;");
    expect(html).not.toContain("<script>");
  });
});
