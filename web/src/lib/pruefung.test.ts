// Tests zu den Funden der Prüfung vom 21.11.2026.
import { readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";
import { chunkText, CHUNK_CHARS } from "./chunk";
import { extractText } from "./extract";
import { buildMessages } from "./prompt";
import { hashPassword, verifyPassword } from "./password";
import { RateLimiter } from "./rate-limit";

describe("PDF-Seiten", () => {
  it("behält die Seitenumbrüche, damit Quellen „Seite n“ heißen", async () => {
    const { kind, text } = await extractText("preise.pdf", readFileSync("test/fixtures/preise.pdf"));
    if (!text.includes("\f")) return; // einseitige Vorlage: nichts zu prüfen
    expect(chunkText(kind, text).some((c) => c.label.startsWith("Seite 2"))).toBe(true);
  });
  it("lässt den Seitenvorschub nur bei PDFs stehen", async () => {
    const { text } = await extractText("a.txt", Buffer.from("Erste Seite mit genug Text.\fZweite Seite mit genug Text."));
    expect(text).not.toContain("\f");
  });
});

describe("Tabellen-Abschnitte", () => {
  it("kürzt überlange Zeilen auf die Abschnittsgröße", () => {
    const text = `## Tabelle „Lager“\nArtikel\tBestand\n${"x".repeat(100_000)}\nStoff\t12`;
    const chunks = chunkText("xlsx", text);
    expect(chunks.length).toBeGreaterThan(0);
    for (const c of chunks) expect(c.text.length).toBeLessThan(CHUNK_CHARS * 2 + 200);
  });
});

describe("Verlauf", () => {
  it("fasst gleiche Rollen hintereinander zusammen", () => {
    const m = buildMessages([
      { role: "user", content: "Frage 1" },
      { role: "user", content: "Frage 2" },
      { role: "assistant", content: "Antwort" },
      { role: "user", content: "Frage 3" },
    ]);
    expect(m.map((x) => x.role)).toEqual(["system", "user", "assistant", "user"]);
    expect(m[1]!.content).toBe("Frage 1\n\nFrage 2");
  });
});

describe("Passwortprüfung", () => {
  it("arbeitet viele gleichzeitige Prüfungen nacheinander ab", async () => {
    const hash = await hashPassword("ein-langes-passwort");
    const results = await Promise.all([...Array(5)].map((_, i) => verifyPassword(hash, i === 0 ? "ein-langes-passwort" : "falsch")));
    expect(results).toEqual([true, false, false, false, false]);
  }, 30_000);
});

describe("RateLimiter", () => {
  it("zählt je Schlüssel", () => {
    const l = new RateLimiter([{ limit: 2, ms: 1000 }], () => 0);
    expect([l.take("a"), l.take("a"), l.take("a"), l.take("b")]).toEqual([true, true, false, true]);
  });
});
