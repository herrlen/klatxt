import { describe, expect, it } from "vitest";
import { cleanLabel, newKey, redirectAllowed, returnUrl, safeNext, sameSecret, sha256 } from "./connect-rules";

describe("Verbundene Apps", () => {
  it("lässt nur die genau eingetragene Rückkehr-Adresse zu", () => {
    const c = "https://app.emuchat.de/api/klatxt/callback";
    expect(redirectAllowed(c, c)).toBe(true);
    expect(redirectAllowed(`${c}?x=1`, c)).toBe(false);
    expect(redirectAllowed("https://app.emuchat.de.evil.de/api/klatxt/callback", c)).toBe(false);
    expect(redirectAllowed(c, "")).toBe(false);
    expect(redirectAllowed("http://app.emuchat.de/cb", "http://app.emuchat.de/cb")).toBe(false);
    expect(redirectAllowed("http://localhost:3100/cb", "http://localhost:3100/cb")).toBe(true);
  });
  it("prüft das App-Geheimnis und verlangt mindestens 32 Zeichen", () => {
    const s = "x".repeat(40);
    expect(sameSecret(s, s)).toBe(true);
    expect(sameSecret("falsch", s)).toBe(false);
    expect(sameSecret("kurz", "kurz")).toBe(false);
  });
  it("führt nach dem Anmelden nur auf eigene Pfade zurück", () => {
    expect(safeNext("/verbinden?app=emuchat")).toBe("/verbinden?app=emuchat");
    expect(["//evil.de", "/\\evil.de", "https://evil.de", null].map(safeNext)).toEqual(["/", "/", "/", "/"]);
  });
  it("Schlüssel mit Präfix, Hash hex, Anzeigename gekürzt, state bleibt erhalten", () => {
    expect(newKey()).toMatch(/^klx_[A-Za-z0-9_-]{43}$/);
    expect(sha256("a")).toHaveLength(64);
    expect(cleanLabel("  Stoff\n laden ")).toBe("Stoff laden");
    expect(returnUrl("https://a.de/cb?x=1", { code: "c", state: "s" })).toBe("https://a.de/cb?x=1&code=c&state=s");
  });
});
