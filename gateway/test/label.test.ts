// K2 (Art. 50 Abs. 2 AI Act): maschinenlesbare Kennzeichnung KI-erzeugter Antworten.
import { describe, expect, it, vi } from "vitest";
import { DIGITAL_SOURCE_TYPE } from "../src/label.js";
import { tapSse } from "../src/sse.js";
import { chat, setup } from "./helpers.js";

const dataLines = (text: string) =>
  text
    .split("\n")
    .filter((l) => l.startsWith("data: ") && !l.includes("[DONE]"))
    .map((l) => JSON.parse(l.slice(6)));

const expectHeaders = (res: Response) => {
  expect(res.headers.get("x-ai-generated")).toBe("true");
  expect(res.headers.get("x-ai-source-type")).toBe(DIGITAL_SOURCE_TYPE);
};

describe("KI-Kennzeichnung im Gateway (K2)", () => {
  it("/v1/chat: Header und Feld klatxt, OpenAI-Format unverändert, keine Modell-ID im Alias", async () => {
    const { post } = setup();
    const res = await post("/v1/chat", chat({ task: "quality" }));
    expectHeaders(res);
    const body = await res.json();
    expect(body).toMatchObject({ object: "chat.completion", model: "Qwen3.5-122B-A10B-FP8", choices: [{ message: { role: "assistant" } }] });
    expect(body.klatxt).toEqual({
      ai_generated: true,
      digital_source_type: "trainedAlgorithmicMedia",
      digital_source_type_uri: "http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia",
      model_alias: "quality",
      created: expect.any(Number),
    });
  });

  it("Streaming: Header und jedes Chunk gekennzeichnet, [DONE] und usage bleiben", async () => {
    const { post, store } = setup();
    const res = await post("/v1/chat", chat({ stream: true }));
    expectHeaders(res);
    const text = await res.text();
    expect(text.trim().endsWith("data: [DONE]")).toBe(true);
    const chunks = dataLines(text);
    expect(chunks.length).toBeGreaterThan(1);
    for (const c of chunks) {
      expect(c.object).toBe("chat.completion.chunk");
      expect(c.klatxt).toMatchObject({ ai_generated: true, model_alias: "assistant" });
    }
    await vi.waitFor(() => expect(store.rows).toHaveLength(1));
    const usage = chunks.at(-1)!.usage;
    expect(store.rows[0]!.weighted_tokens).toBe(usage.prompt_tokens + usage.completion_tokens);
  });

  it("OpenAI-Eingang (Klatxt): gekennzeichnet; Sperrhinweise des Gateways ausdrücklich nicht", async () => {
    const { klatxt, setTier } = setup();
    await setTier("u-1", "free");
    const ok = await klatxt("u-1", { model: "fast", messages: [{ role: "user", content: "Hallo" }] });
    expectHeaders(ok);
    expect((await ok.json()).klatxt.model_alias).toBe("fast");
    const blocked = await klatxt("u-1", { model: "quality", messages: [{ role: "user", content: "Hallo" }] });
    expect(blocked.headers.get("x-gateway-blocked")).toBe("task_not_in_tier");
    expect(blocked.headers.get("x-ai-generated")).toBe("false");
    expect((await blocked.json()).klatxt).toBeUndefined();
  });

  it("keine unsichtbaren Zeichen im Antworttext", async () => {
    const { post } = setup();
    const body = await (await post("/v1/chat", chat())).json();
    expect(body.choices[0].message.content).not.toMatch(/[​-‍⁠﻿\u{E0000}-\u{E007F}]/u);
  });
});

describe("tapSse mit Umschreiben", () => {
  const stream = (parts: string[]) =>
    new ReadableStream<Uint8Array>({
      start(c) {
        for (const p of parts) c.enqueue(new TextEncoder().encode(p));
        c.close();
      },
    });

  it("setzt über Chunk-Grenzen zerteilte Zeilen richtig zusammen und lässt Fremdes unverändert", async () => {
    const parts = ['data: {"a":', '1}\n\n: kommentar\r\n', 'data: kein json\n\ndata: {"b":2}\r\n\r\n', "data: [DONE]\n\n"];
    let done = 0;
    const out = await new Response(tapSse(stream(parts), () => done++, (c) => ({ ...c, x: true }))).text();
    expect(out).toBe('data: {"a":1,"x":true}\n\n: kommentar\r\ndata: kein json\n\ndata: {"b":2,"x":true}\r\n\r\ndata: [DONE]\n\n');
    expect(done).toBe(1);
  });

  it("ohne Umschreiben bleiben die Bytes exakt gleich", async () => {
    const parts = ['data: {"a":1}\n\n', 'data: {"b":', "2}\n\ndata: [DONE]\n\n"];
    const out = await new Response(tapSse(stream(parts), () => {})).text();
    expect(out).toBe(parts.join(""));
  });
});
