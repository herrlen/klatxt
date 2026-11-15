import { describe, expect, it } from "vitest";
import { conversationMarkdown, exportFileName } from "./markdown-export";

const at = new Date("2026-11-15T10:00:00Z");

describe("Markdown-Export", () => {
  const md = conversationMarkdown({ title: "Brutto „netto“", createdAt: at, mode: "chat" }, [
    { role: "user", content: "Was ist brutto?", task: null, createdAt: at },
    { role: "assistant", content: "Brutto ist …", task: "fast", createdAt: at },
  ], at);

  it("hat einen YAML-Kopf mit der Kennzeichnung", () => {
    expect(md.startsWith("---\ntitel: \"Brutto „netto“\"\n")).toBe(true);
    expect(md).toContain("  digital_source_type: \"trainedAlgorithmicMedia\"");
    expect(md).toContain('exportiert: "2026-11-15T10:00:00.000Z"');
  });
  it("kennzeichnet jede KI-Antwort sichtbar und maschinenlesbar", () => {
    expect(md).toContain("<!-- ki_erzeugt: true; digital_source_type: trainedAlgorithmicMedia; modell: Klatxt Schnell -->");
    expect(md).toContain("## Klatxt (KI-erzeugt, Klatxt Schnell)");
    expect(md).toContain("## Du ·");
  });
  it("enthält keine unsichtbaren Zeichen", () => {
    expect(md).not.toMatch(/[​-‏⁠-⁤﻿]/);
  });
  it("baut sichere Dateinamen", () => {
    expect(exportFileName("Größe & Maße!", at)).toBe("klatxt-groesse-masse-2026-11-15.md");
    expect(exportFileName(null, at)).toBe("klatxt-unterhaltung-2026-11-15.md");
  });
});
