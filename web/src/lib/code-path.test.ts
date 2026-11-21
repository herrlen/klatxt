import { describe, expect, it } from "vitest";
import { codeFiles, detectPath, safeRelPath } from "./code-path";
import { deriveKey, open, seal } from "./secret-box";

describe("safeRelPath", () => {
  it("lässt nur relative Pfade im Ordner zu", () => {
    expect(safeRelPath("src/a.ts")).toBe("src/a.ts");
    expect(safeRelPath("./a.ts")).toBe("a.ts");
    expect(safeRelPath("src\\b.ts")).toBe("src/b.ts");
    for (const bad of ["", "/etc/passwd", "../a.ts", "a/../../b", "C:/x.ts", ".git/config", "a//b.ts", "a/b?.ts"]) {
      expect(safeRelPath(bad)).toBeNull();
    }
  });
});

describe("detectPath", () => {
  it("liest den Pfad aus der Kopfzeile", () => {
    expect(detectPath("path=src/lib/iban.ts", "ts", "")).toBe("src/lib/iban.ts");
    expect(detectPath('title="app.py"', "python", "")).toBe("app.py");
    expect(detectPath(null, "src/a.tsx", "")).toBe("src/a.tsx");
  });
  it("liest den Pfad aus einem Kommentar in der ersten Zeile", () => {
    expect(detectPath(null, "ts", "// src/x.ts\nexport {}")).toBe("src/x.ts");
    expect(detectPath(null, "py", "# Datei: tools/run.py\nprint()")).toBe("tools/run.py");
    expect(detectPath(null, "ts", "// Das ist ein Kommentar\nx")).toBeNull();
    expect(detectPath(null, "ts", "const a = 1;")).toBeNull();
  });
  it("lehnt gefährliche Pfade ab", () => {
    expect(detectPath("path=../../.bashrc", "sh", "")).toBeNull();
  });
});

describe("codeFiles", () => {
  it("findet alle Dateien einer Antwort", () => {
    const md = "Hier:\n\n```ts path=src/a.ts\nconst a = 1;\n```\n\nund\n\n```py\n# b.py\nprint(1)\n```\n\n```sh\nnpm i\n```\n";
    expect(codeFiles(md)).toEqual([
      { path: "src/a.ts", code: "const a = 1;" },
      { path: "b.py", code: "# b.py\nprint(1)" },
    ]);
  });
});

describe("secret-box", () => {
  const key = deriveKey("x".repeat(32), "github-token");
  it("verschlüsselt und entschlüsselt", () => {
    const s = seal(key, "gho_abc");
    expect(s).not.toContain("gho_abc");
    expect(open(key, s)).toBe("gho_abc");
  });
  it("liefert null bei falschem Schlüssel oder Manipulation", () => {
    const s = seal(key, "gho_abc");
    expect(open(deriveKey("y".repeat(32), "github-token"), s)).toBeNull();
    expect(open(deriveKey("x".repeat(32), "anderer-zweck"), s)).toBeNull();
    expect(open(key, s.slice(0, -2) + (s.endsWith("A") ? "B" : "A") + "A")).toBeNull();
    expect(open(key, "kaputt")).toBeNull();
  });
});

describe("safeRelPath: Systemordner", () => {
  it("sperrt .git und Ähnliches in jeder Schreibweise", () => {
    for (const bad of [".GIT/hooks/pre-commit", ".git./config", "a/.Git /x", ".github/workflows/x.yml", ".husky/pre-commit", ".vscode/tasks.json", ".envrc", ".npmrc", "sub/.ssh/authorized_keys", "datei."]) {
      expect(safeRelPath(bad), bad).toBeNull();
    }
    for (const ok of [".gitignore", ".env.example", "src/.eslintrc.json", ".prettierrc"]) expect(safeRelPath(ok), ok).toBe(ok);
  });
});
