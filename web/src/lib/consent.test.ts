import { describe, expect, it } from "vitest";
import { consentCookie, parseConsent } from "./consent";

describe("Einwilligung Statistik", () => {
  it("liest die Entscheidung aus dem Cookie", () => {
    expect(parseConsent("a=1; klatxt_statistik=ja; b=2")).toBe("ja");
    expect(parseConsent("klatxt_statistik=nein")).toBe("nein");
    expect(parseConsent("klatxt_statistik=vielleicht")).toBeNull();
    expect(parseConsent("xklatxt_statistik=ja")).toBeNull();
    expect(parseConsent("")).toBeNull();
  });
  it("gilt auf klatxt.de für alle Subdomains, lokal ohne Domain", () => {
    expect(consentCookie("ja", "chat.klatxt.de", true)).toBe(
      "klatxt_statistik=ja; Path=/; Max-Age=31536000; SameSite=Lax; Domain=.klatxt.de; Secure",
    );
    expect(consentCookie("nein", "localhost", false)).toBe("klatxt_statistik=nein; Path=/; Max-Age=31536000; SameSite=Lax");
    expect(consentCookie("ja", "evilklatxt.de", true)).not.toContain("Domain");
  });
});
