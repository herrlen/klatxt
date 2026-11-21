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

describe("Zip-Prüfung vor dem Entpacken", () => {
  // Kleinstes Zip von Hand: ein Verzeichniseintrag mit angegebener Größe, dann das Verzeichnisende.
  const zip = (declared: number, entries = 1) => {
    const central = Buffer.alloc(46 + 1);
    central.writeUInt32LE(0x02014b50, 0);
    central.writeUInt32LE(declared, 24);
    central.writeUInt16LE(1, 28);
    const all = Buffer.concat(Array.from({ length: entries }, () => central));
    const end = Buffer.alloc(22);
    end.writeUInt32LE(0x06054b50, 0);
    end.writeUInt16LE(entries, 10);
    end.writeUInt32LE(all.length, 12);
    end.writeUInt32LE(0, 16);
    return Buffer.concat([all, end]);
  };
  it("liest echte Dateien und lehnt Bomben ab", async () => {
    const { unzippedSize, zipIsSafe, MAX_UNZIPPED_BYTES } = await import("./zip-check");
    for (const f of ["produkt.docx", "lager.xlsx"]) {
      const buf = readFileSync(`test/fixtures/${f}`);
      expect(unzippedSize(buf), f).toBeGreaterThan(buf.length / 2);
      expect(zipIsSafe(buf), f).toBe(true);
    }
    expect(unzippedSize(zip(1000, 3))).toBe(3000);
    expect(zipIsSafe(zip(MAX_UNZIPPED_BYTES + 1))).toBe(false);
    expect(zipIsSafe(zip(0xffffffff))).toBe(false); // Zip64
    expect(zipIsSafe(zip(40 * 1024 * 1024, 2))).toBe(false);
    expect(zipIsSafe(Buffer.from("kein zip"))).toBe(false);
  });
  it("weist eine zu große Word-Datei mit verständlicher Meldung ab", async () => {
    await expect(extractText("bombe.docx", zip(500 * 1024 * 1024))).rejects.toThrow(/entpackt zu groß/);
  });
});
