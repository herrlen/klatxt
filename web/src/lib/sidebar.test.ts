import { describe, expect, it } from "vitest";
import { chooseTask, isMode, resolveTask } from "./models";
import { buildMessages, CODE_PROMPT, SYSTEM_PROMPT } from "./prompt";
import { likePattern, snippetOf } from "./search";

describe("Code-Bereich", () => {
  const PLUS = ["fast", "assistant", "german"];

  it("„Klatxt wählt“ nimmt im Code-Bereich Standard, sofern der Tarif es hat", () => {
    expect(chooseTask("hallo", 1, PLUS, "code")).toBe("assistant");
    expect(chooseTask("hallo", 1, ["fast"], "code")).toBe("fast");
    expect(chooseTask("hallo", 1, PLUS, "chat")).toBe("fast");
    expect(resolveTask("german", "hallo", 1, PLUS, "code")).toBe("german");
  });

  it("kennt nur chat und code", () => {
    expect(isMode("code") && isMode("chat")).toBe(true);
    expect(isMode("bild")).toBe(false);
  });

  it("hängt die Code-Anweisung an den System-Prompt, mit echten Backticks", () => {
    const m = buildMessages([{ role: "user", content: "x" }], 24_000, CODE_PROMPT);
    expect(m[0]!.content.startsWith(SYSTEM_PROMPT)).toBe(true);
    expect(m[0]!.content).toContain("```ts");
  });
});

describe("Suche", () => {
  it("nimmt % und _ wörtlich", () => {
    expect(likePattern("50%_x")).toBe("%50\\%\\_x%");
    expect(likePattern("a\\b")).toBe("%a\\\\b%");
  });

  it("schneidet einen Ausschnitt um die Fundstelle", () => {
    const text = `${"a ".repeat(100)}Leinen Salbei\n kostet 24,90 ${"b ".repeat(100)}`;
    const s = snippetOf(text, "salbei", 40);
    expect(s).toContain("Salbei");
    expect(s.startsWith("…") && s.endsWith("…")).toBe(true);
    expect(s).not.toContain("\n");
    expect(snippetOf("kurz", "kurz")).toBe("kurz");
  });
});
