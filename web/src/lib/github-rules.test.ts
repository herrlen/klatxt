import { gzipSync, gunzipSync } from "node:zlib";
import { describe, expect, it } from "vitest";
import { chunkText } from "./chunk";
import { bundleRepo, isTextPath, parseRepo, parseTar, splitRepo, validRef } from "./github-rules";
import { safeNext } from "./github-oauth";

/** Minimales tar (ustar) für Tests */
function tar(files: { path: string; data: string | Buffer; type?: string }[]): Buffer {
  const blocks: Buffer[] = [];
  for (const f of files) {
    const data = Buffer.isBuffer(f.data) ? f.data : Buffer.from(f.data);
    const h = Buffer.alloc(512);
    h.write(f.path.slice(0, 100), 0);
    h.write("0000644\0", 100);
    h.write(data.length.toString(8).padStart(11, "0") + "\0", 124);
    h.write(f.type ?? "0", 156);
    h.write("ustar\0", 257);
    blocks.push(h, data, Buffer.alloc((512 - (data.length % 512)) % 512));
  }
  blocks.push(Buffer.alloc(1024));
  return Buffer.concat(blocks);
}

describe("parseRepo", () => {
  it("nimmt besitzer/name und GitHub-Adressen", () => {
    expect(parseRepo("herrlen/klatxt")).toBe("herrlen/klatxt");
    expect(parseRepo("https://github.com/vercel/next.js")).toBe("vercel/next.js");
    expect(parseRepo("github.com/a-b/c_d.git")).toBe("a-b/c_d");
    expect(parseRepo("https://github.com/o/r/tree/main/src")).toBe("o/r");
  });
  it("lehnt alles andere ab", () => {
    for (const bad of ["", "nur-ein-teil", "a/b/c", "../etc", "o/..", "https://gitlab.com/o/r", "o r/x"]) expect(parseRepo(bad)).toBeNull();
  });
});

describe("validRef", () => {
  it("prüft Branch-Namen", () => {
    expect(validRef("main")).toBe(true);
    expect(validRef("feature/abc-1.2")).toBe(true);
    expect(validRef("../main")).toBe(false);
    expect(validRef("a b")).toBe(false);
    expect(validRef("x.lock")).toBe(false);
  });
});

describe("isTextPath", () => {
  it("liest Code und Doku, keine Geheimnisse und Abhängigkeiten", () => {
    expect(isTextPath("src/app.ts")).toBe(true);
    expect(isTextPath("README.md")).toBe(true);
    expect(isTextPath("Dockerfile")).toBe(true);
    expect(isTextPath(".env.example")).toBe(true);
    expect(isTextPath(".env")).toBe(false);
    expect(isTextPath("config/.env.production")).toBe(false);
    expect(isTextPath("node_modules/x/index.js")).toBe(false);
    expect(isTextPath("pnpm-lock.yaml")).toBe(false);
    expect(isTextPath("public/logo.png")).toBe(false);
    expect(isTextPath("dist/app.min.js")).toBe(false);
  });
});

describe("parseTar und bundleRepo", () => {
  const archive = tar([
    { path: "pax_global_header", data: "52 comment=abc\n", type: "g" },
    { path: "o-r-abc/", data: "", type: "5" },
    { path: "o-r-abc/src/main.ts", data: "export const a = 1;\n" },
    { path: "o-r-abc/README.md", data: "# Projekt\n\nBeschreibung" },
    { path: "o-r-abc/.env", data: "SECRET=geheim" },
    { path: "o-r-abc/bild.png", data: Buffer.from([0x89, 0x50, 0, 1]) },
    { path: "o-r-abc/node_modules/x/index.js", data: "x" },
  ]);

  it("liest Dateien aus dem gepackten Archiv", () => {
    const entries = parseTar(gunzipSync(gzipSync(archive)));
    expect(entries.map((e) => e.path)).toEqual([
      "o-r-abc/src/main.ts",
      "o-r-abc/README.md",
      "o-r-abc/.env",
      "o-r-abc/bild.png",
      "o-r-abc/node_modules/x/index.js",
    ]);
  });

  it("bündelt README zuerst, ohne .env und Binärdateien", () => {
    const b = bundleRepo(parseTar(archive));
    expect(b.files).toBe(2);
    expect(b.content).not.toContain("geheim");
    expect(b.content.indexOf("=== DATEI: README.md ===")).toBeLessThan(b.content.indexOf("=== DATEI: src/main.ts ==="));
    expect(b.content).toContain(".env (nicht eingelesen)");
    expect(b.content).not.toContain("node_modules");
  });

  it("hält das Budget ein", () => {
    const big = tar([
      { path: "t/a.ts", data: "a".repeat(3000) },
      { path: "t/b.ts", data: "b".repeat(3000) },
    ]);
    const b = bundleRepo(parseTar(big), 4000);
    expect(b.files).toBe(1);
    expect(b.skipped).toBe(1);
  });

  it("zerlegt das Bündel je Datei für die Dateisuche", () => {
    const b = bundleRepo(parseTar(archive));
    expect(splitRepo(b.content).map((f) => f.label)).toEqual(["Dateiliste", "README.md", "src/main.ts"]);
    const chunks = chunkText("repo", b.content);
    expect(chunks.map((c) => c.label)).toContain("src/main.ts");
    expect(chunks.find((c) => c.label === "src/main.ts")?.text).toContain("export const a = 1;");
  });
});

describe("safeNext", () => {
  it("lässt nur eigene Pfade zu", () => {
    expect(safeNext("/p/123")).toBe("/p/123");
    expect(safeNext("/konto#github")).toBe("/konto#github");
    expect(safeNext("//evil.example")).toBe("/konto#github");
    expect(safeNext("https://evil.example")).toBe("/konto#github");
    expect(safeNext("/\\evil")).toBe("/konto#github");
    expect(safeNext(null)).toBe("/konto#github");
  });
});
