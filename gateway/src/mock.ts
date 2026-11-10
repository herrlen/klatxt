import { createHash } from "node:crypto";
import type { Transport } from "./upstream.js";

/**
 * Mock für mittwald AI Hosting (AI_MOCK=true). Liefert dieselbe Struktur wie die
 * OpenAI-kompatible API, damit alles davor – Warteschlange, Retry, Budgets,
 * Streaming – genauso läuft wie im Echtbetrieb.
 */
export const EMBEDDING_DIMENSIONS = 4096;

const estimate = (text: string) => Math.max(1, Math.ceil(text.length / 4));

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), { status, headers: { "content-type": "application/json" } });
}

function textOf(content: unknown): string {
  if (typeof content === "string") return content;
  if (Array.isArray(content)) {
    return content.map((p) => (p && typeof p === "object" && "text" in p ? String(p.text) : "")).join(" ");
  }
  return "";
}

function hasImage(messages: { content?: unknown }[]): boolean {
  return messages.some(
    (m) => Array.isArray(m.content) && m.content.some((p) => p && typeof p === "object" && p.type === "image_url"),
  );
}

function chat(body: {
  model: string;
  messages: { role: string; content?: unknown }[];
  stream?: boolean;
  stream_options?: { include_usage?: boolean };
}): Response {
  const prompt = estimate(JSON.stringify(body.messages));
  const last = [...body.messages].reverse().find((m) => m.role === "user");
  const content = hasImage(body.messages)
    ? "[mock-ocr] Erkannter Text aus dem Bild."
    : `[mock] Antwort von ${body.model} auf ${textOf(last?.content).length} Zeichen.`;
  const completion = estimate(content);
  const usage = { prompt_tokens: prompt, completion_tokens: completion, total_tokens: prompt + completion };
  const id = `chatcmpl-mock-${Date.now()}`;
  const created = Math.floor(Date.now() / 1000);

  if (!body.stream) {
    return json({
      id,
      object: "chat.completion",
      created,
      model: body.model,
      choices: [{ index: 0, message: { role: "assistant", content }, finish_reason: "stop" }],
      usage,
    });
  }

  const chunk = (delta: object, finish: string | null, extra: object = {}) =>
    `data: ${JSON.stringify({
      id,
      object: "chat.completion.chunk",
      created,
      model: body.model,
      choices: [{ index: 0, delta, finish_reason: finish }],
      ...extra,
    })}\n\n`;
  const parts = [chunk({ role: "assistant", content: "" }, null)];
  for (const word of content.split(/(?<= )/)) parts.push(chunk({ content: word }, null));
  parts.push(chunk({}, "stop"));
  if (body.stream_options?.include_usage) {
    parts.push(`data: ${JSON.stringify({ id, object: "chat.completion.chunk", created, model: body.model, choices: [], usage })}\n\n`);
  }
  parts.push("data: [DONE]\n\n");
  const encoder = new TextEncoder();
  const stream = new ReadableStream<Uint8Array>({
    start(controller) {
      for (const p of parts) controller.enqueue(encoder.encode(p));
      controller.close();
    },
  });
  return new Response(stream, { headers: { "content-type": "text/event-stream" } });
}

function embeddings(body: { model: string; input: string[]; dimensions?: number }): Response {
  const data = body.input.map((text, index) => {
    const seed = createHash("sha256").update(text).digest();
    const embedding = Array.from({ length: body.dimensions ?? EMBEDDING_DIMENSIONS }, (_, i) => (seed[i % seed.length]! - 128) / 128);
    return { object: "embedding", index, embedding };
  });
  const prompt = body.input.reduce((n, t) => n + estimate(t), 0);
  return json({ object: "list", model: body.model, data, usage: { prompt_tokens: prompt, total_tokens: prompt } });
}

async function transcription(form: FormData): Promise<Response> {
  const file = form.get("file");
  const size = file instanceof Blob ? file.size : 0;
  return json({ text: `[mock] Transkript einer Datei mit ${size} Bytes.` });
}

export const mockTransport: Transport = async (path, init) => {
  if (path === "/audio/transcriptions" && init.body instanceof FormData) return transcription(init.body);
  const body = JSON.parse(String(init.body));
  if (path === "/chat/completions") return chat(body);
  if (path === "/embeddings") return embeddings(body);
  return json({ error: { message: `Mock kennt ${path} nicht` } }, 404);
};
