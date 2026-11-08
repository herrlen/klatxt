import { describe, expect, it } from "vitest";
import { loadConfig, parseConfig } from "../src/config.js";
import { resolveRoute, RoutingError, weightedTokens } from "../src/routing.js";

const config = loadConfig("config/gateway.yaml");

describe("Routing", () => {
  it("liest alle Tasks aus der Config-Datei", () => {
    expect(Object.keys(config.tasks).sort()).toEqual(
      ["assistant", "classify", "embed", "fast", "german", "ocr", "quality", "summary", "transcribe"].sort(),
    );
  });

  it.each([
    ["assistant", "chat", "gpt-oss-120b", 1],
    ["summary", "chat", "Qwen3.6-35B-A3B-FP8", 1],
    ["quality", "chat", "Qwen3.5-122B-A10B-FP8", 3],
    ["classify", "chat", "Qwen3.5-0.8B", 0.5],
    ["embed", "embed", "Qwen3-Embedding-8B", 0.5],
    ["ocr", "ocr", "GLM-OCR", 0.5],
    ["transcribe", "transcribe", "whisper-large-v3-turbo", 0.5],
  ] as const)("%s → %s", (task, kind, model, factor) => {
    expect(resolveRoute(config, task, kind)).toMatchObject({ model, factor });
  });

  it("lehnt unbekannte Tasks ab, auch Namen aus dem Prototyp", () => {
    expect(() => resolveRoute(config, "gibtsnicht", "chat")).toThrow(RoutingError);
    expect(() => resolveRoute(config, "toString", "chat")).toThrow(RoutingError);
  });

  it("lehnt Tasks am falschen Endpunkt ab", () => {
    try {
      resolveRoute(config, "embed", "chat");
      expect.unreachable();
    } catch (err) {
      expect((err as RoutingError).code).toBe("wrong_endpoint");
    }
  });

  it("nimmt neue Tasks ohne Code-Änderung auf", () => {
    const extended = parseConfig({
      tasks: { ...config.tasks, german: { model: "Ministral-3-14B-Instruct-2512", factor: 1, kind: "chat" } },
    });
    expect(resolveRoute(extended, "german", "chat")).toMatchObject({ model: "Ministral-3-14B-Instruct-2512", priority: "low" });
  });

  it("rechnet gewichtete Tokens = (prompt + completion) × Faktor", () => {
    expect(weightedTokens(1000, 500, 1)).toBe(1500);
    expect(weightedTokens(1000, 500, 3)).toBe(4500);
    expect(weightedTokens(1001, 0, 0.5)).toBe(500.5);
  });

  it("verwirft eine kaputte Config", () => {
    expect(() => parseConfig({ tasks: { x: { model: "m", factor: 0, kind: "chat" } } })).toThrow();
    expect(() => parseConfig({ tasks: { x: { model: "m", factor: 1, kind: "video" } } })).toThrow();
  });
});
