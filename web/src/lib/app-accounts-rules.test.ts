import { describe, expect, it } from "vitest";
import { accountName, appReturnUrl, isAccountApp, loginTarget, matchDecision, normalizeEmail } from "./app-accounts-rules";

describe("Konten aus anderen Apps (Variante C)", () => {
  it("gleicht nur mit bestätigter Adresse auf beiden Seiten ab", () => {
    expect(matchDecision(null, true)).toBe("create");
    expect(matchDecision({ emailVerified: true }, true)).toBe("link");
    // jemand hat sich bei Klatxt mit fremder Adresse registriert und nie bestätigt
    expect(matchDecision({ emailVerified: false }, true)).toBe("klatxt_unverified");
    // die App kennt die Adresse nicht als bestätigt: weder anlegen noch verknüpfen
    expect(matchDecision(null, false)).toBe("app_unverified");
    expect(matchDecision({ emailVerified: true }, false)).toBe("app_unverified");
  });

  it("lässt Anmeldelinks nur auf Tarif und Konto zeigen", () => {
    expect(loginTarget("/tarife")).toBe("/tarife");
    expect(loginTarget("/konto?tab=apps")).toBe("/konto?tab=apps");
    expect(loginTarget(null)).toBe("/tarife");
    expect(loginTarget("/c/123")).toBe("/tarife");
    expect(loginTarget("//evil.de/tarife")).toBe("/tarife");
    expect(loginTarget("https://evil.de/tarife")).toBe("/tarife");
    expect(loginTarget("/\\evil.de")).toBe("/tarife");
  });

  it("führt zurück auf die KI-Seite der App, nur über https oder lokal", () => {
    expect(appReturnUrl("emuchat", "https://app.emuchat.de")).toBe("https://app.emuchat.de/einstellungen/ki");
    expect(appReturnUrl("emuchat", "http://localhost:3101")).toBe("http://localhost:3101/einstellungen/ki");
    expect(appReturnUrl("emuchat", "http://app.emuchat.de")).toBeNull();
    expect(appReturnUrl("emuchat", "")).toBeNull();
  });

  it("kennt nur eingetragene Apps", () => {
    expect(isAccountApp("emuchat")).toBe(true);
    expect(isAccountApp("toString")).toBe(false);
    expect(isAccountApp(undefined)).toBe(false);
  });

  it("säubert Adresse und Namen", () => {
    expect(normalizeEmail("  Len@Firma.DE ")).toBe("len@firma.de");
    expect(accountName("  Len   M. ", "len@firma.de")).toBe("Len M.");
    expect(accountName("", "len@firma.de")).toBe("len");
  });
});
