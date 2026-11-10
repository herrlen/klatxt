import { describe, expect, it } from "vitest";
import { matomoConfig, pageName, trackedPath } from "./matomo";

describe("Matomo – keine Inhalte, keine IDs", () => {
  it("ersetzt IDs von Unterhaltungen, Projekten und Rechnungen", () => {
    expect(trackedPath("/c/0b6f2d1e-aaaa", null)).toBe("/c/:id");
    expect(trackedPath("/p/d58130ae-ef66", "code")).toBe("/p/:id?modus=code");
    expect(trackedPath("/tarife/rechnung/KX-2026-000001", null)).toBe("/tarife/rechnung/:id");
  });

  it("lässt andere Parameter weg (z. B. Token beim Passwort-Reset)", () => {
    expect(trackedPath("/passwort-neu", null)).toBe("/passwort-neu");
    expect(trackedPath("/", "irgendwas")).toBe("/");
  });

  it("nimmt feste Seitennamen statt Unterhaltungs-Titeln", () => {
    expect(pageName("/c/123")).toBe("Unterhaltung");
    expect(pageName("/registrieren")).toBe("Registrieren");
    expect(pageName("/unbekannt")).toBe("Seite");
  });
});

describe("Matomo-Einstellungen", () => {
  it("nur mit https-Adresse und Zahl als ID", () => {
    expect(matomoConfig({ MATOMO_URL: "https://analytics.klatxt.de/", MATOMO_SITE_ID: "2" })).toEqual({ url: "https://analytics.klatxt.de/", siteId: "2" });
    expect(matomoConfig({})).toBeNull();
    expect(matomoConfig({ MATOMO_URL: "http://x/", MATOMO_SITE_ID: "2" })).toBeNull();
  });
});
