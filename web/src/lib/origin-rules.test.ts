import { describe, expect, it } from "vitest";
import { allowedWrite } from "./origin-rules";

const app = "https://chat.klatxt.de";
const req = (o: Partial<Parameters<typeof allowedWrite>[0]>) =>
  allowedWrite({ method: "POST", path: "/api/billing/change", origin: null, secFetchSite: null, appUrl: app, ...o });

describe("Herkunftsprüfung", () => {
  it("lässt die App selbst und lesende Anfragen durch", () => {
    expect(req({ origin: app })).toBe(true);
    expect(req({ origin: `${app}/` })).toBe(true);
    expect(req({ method: "GET", origin: "https://evil.example" })).toBe(true);
    expect(req({ secFetchSite: "same-origin" })).toBe(true);
    expect(req({})).toBe(true); // kein Browser
  });
  it("lehnt fremde Seiten und Nachbar-Adressen ab", () => {
    expect(req({ origin: "https://evil.example" })).toBe(false);
    expect(req({ origin: "https://analytics.klatxt.de" })).toBe(false);
    expect(req({ origin: "http://chat.klatxt.de" })).toBe(false);
    expect(req({ origin: "null" })).toBe(false);
    expect(req({ secFetchSite: "same-site" })).toBe(false);
    expect(req({ secFetchSite: "cross-site" })).toBe(false);
    expect(req({ method: "DELETE", path: "/api/conversations/x", origin: "https://klatxt.de" })).toBe(false);
  });
  it("nimmt Webhook, verbundene Apps und Better Auth aus", () => {
    for (const path of ["/api/billing/webhook", "/api/v1/apps/accounts", "/api/auth/sign-in/email"]) {
      expect(req({ path, origin: "https://evil.example" })).toBe(true);
    }
    expect(req({ path: "/api/billing/webhook/x", origin: "https://evil.example" })).toBe(false);
  });
});
