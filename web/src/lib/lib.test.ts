import { describe, expect, it } from "vitest";
import { chooseTask, resolveTask } from "./models";
import { hashPassword, verifyPassword } from "./password";
import { buildMessages, cleanTitle, SYSTEM_PROMPT } from "./prompt";
import { createSseParser, sse } from "./sse";

const PLUS = ["fast", "assistant", "german", "classify"];
const FREE = ["fast", "classify"];

describe("Klatxt wählt", () => {
  it("nimmt für kurze Alltagsfragen „Schnell“", () => {
    expect(chooseTask("Wie spät ist es in Tokio?", 1, PLUS)).toBe("fast");
  });

  it("nimmt für anspruchsvolle Aufgaben „Standard“, wenn der Tarif es hat", () => {
    expect(chooseTask("Analysiere bitte die Vor- und Nachteile von Dropshipping.", 1, PLUS)).toBe("assistant");
    expect(chooseTask("x".repeat(700), 1, PLUS)).toBe("assistant");
    expect(chooseTask("Und jetzt?", 9, PLUS)).toBe("assistant");
    expect(chooseTask("Was macht dieser Code?\n```js\nfoo()\n```", 1, PLUS)).toBe("assistant");
  });

  it("bleibt bei Free immer bei „Schnell“", () => {
    expect(chooseTask("Analysiere ausführlich meinen Businessplan.", 1, FREE)).toBe("fast");
  });

  it("wählt „Pro“ nie von selbst, eine bewusste Wahl bleibt bestehen", () => {
    expect(resolveTask("auto", "x".repeat(5000), 20, [...PLUS, "quality"])).toBe("assistant");
    expect(resolveTask("quality", "Hallo", 1, FREE)).toBe("quality");
  });
});

describe("Verlauf fürs Modell", () => {
  it("beginnt mit dem System-Prompt und behält die Reihenfolge", () => {
    const m = buildMessages([
      { role: "user", content: "a" },
      { role: "assistant", content: "b" },
      { role: "user", content: "c" },
    ]);
    expect(m.map((x) => x.role)).toEqual(["system", "user", "assistant", "user"]);
    expect(m[0]!.content).toBe(SYSTEM_PROMPT);
  });

  it("kürzt alten Verlauf, nimmt die Frage aber immer mit und beginnt nie mit einer Antwort", () => {
    const m = buildMessages(
      [
        { role: "user", content: "alt".repeat(100) },
        { role: "assistant", content: "x".repeat(50) },
        { role: "user", content: "neu".repeat(10) },
      ],
      80,
    );
    expect(m.map((x) => x.role)).toEqual(["system", "user"]);
    expect(m[1]!.content).toBe("neu".repeat(10));
    expect(buildMessages([{ role: "user", content: "y".repeat(500) }], 10)).toHaveLength(2);
  });

  it("säubert Titel", () => {
    expect(cleanTitle('„Produkttext für Leinenstoff“.')).toBe("Produkttext für Leinenstoff");
    expect(cleanTitle("**Titel**\nmehr")).toBe("Titel");
    expect(cleanTitle("  ")).toBeNull();
  });
});

describe("SSE", () => {
  it("setzt Ereignisse aus beliebig zerschnittenen Stücken zusammen", () => {
    const seen: [string, string][] = [];
    const p = createSseParser((e, d) => seen.push([e, d]));
    const text = sse("meta", { a: 1 }) + "data: {\"x\":2}\n\n" + sse("delta", { text: "Hallo\nWelt" });
    for (const ch of text) p.push(ch);
    p.end();
    expect(seen).toEqual([
      ["meta", '{"a":1}'],
      ["message", '{"x":2}'],
      ["delta", '{"text":"Hallo\\nWelt"}'],
    ]);
  });

  it("versteht CRLF und ignoriert Kommentare", () => {
    const seen: string[] = [];
    const p = createSseParser((_e, d) => seen.push(d));
    p.push(": ping\r\ndata: [DONE]\r\n\r\n");
    expect(seen).toEqual(["[DONE]"]);
  });
});

describe("Passwörter", () => {
  it("hasht mit Argon2id und prüft richtig", async () => {
    const hash = await hashPassword("ein-gutes-passwort");
    expect(hash).toMatch(/^\$argon2id\$v=19\$m=65536,t=3,p=1\$/);
    expect(await verifyPassword(hash, "ein-gutes-passwort")).toBe(true);
    expect(await verifyPassword(hash, "falsch-falsch")).toBe(false);
    expect(await verifyPassword("kein-hash", "egal")).toBe(false);
  });
});
