import { describe, expect, it } from "vitest";
import { bearer, safeNext, sameSecret, sha256 } from "./connect-rules";

describe("Server-zu-Server-Regeln", () => {
  it("vergleicht das App-Geheimnis nur ab 32 Zeichen und genau", () => {
    const s = "x".repeat(32);
    expect(sameSecret(s, s)).toBe(true);
    expect(sameSecret(`${s}y`, s)).toBe(false);
    expect(sameSecret("kurz", "kurz")).toBe(false);
    expect(sameSecret("", "")).toBe(false);
  });

  it("liest den Bearer-Schlüssel", () => {
    expect(bearer(new Request("http://x", { headers: { authorization: "Bearer abc " } }))).toBe("abc");
    expect(bearer(new Request("http://x", { headers: { authorization: "Basic abc" } }))).toBe("");
  });

  it("lässt nach dem Anmelden nur eigene Pfade zu", () => {
    expect(safeNext("/tarife")).toBe("/tarife");
    expect(safeNext("//evil.de")).toBe("/");
    expect(safeNext("/\\evil.de")).toBe("/");
    expect(safeNext("https://evil.de")).toBe("/");
    expect(safeNext(null)).toBe("/");
    // Browser streichen Tab und Zeilenumbruch: „/\t/evil.de“ wird zu „//evil.de“.
    for (const bad of ["/\t/evil.de", "/\n/evil.de", "/\r/evil.de", "/ /evil.de", "/a\\b", "/\u0000x"]) expect(safeNext(bad)).toBe("/");
    expect(safeNext("/tarife?abo=1#x")).toBe("/tarife?abo=1#x");
  });

  it("hasht stabil", () => {
    expect(sha256("a")).toHaveLength(64);
  });
});
