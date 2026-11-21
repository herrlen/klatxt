import { describe, expect, it } from "vitest";
import { adminAction, adminList, isAdmin, pageOf, searchPattern } from "./admin-rules";

describe("Verwaltung: Zugriff", () => {
  const raw = " Len@Example.de , zweite@example.de,kaputt";
  it("liest die Liste klein und ohne Leerzeichen", () => {
    expect(adminList(raw)).toEqual(["len@example.de", "zweite@example.de"]);
  });
  it("lässt nur bestätigte Adressen aus der Liste zu", () => {
    expect(isAdmin({ email: "len@example.de", emailVerified: true }, raw)).toBe(true);
    expect(isAdmin({ email: "LEN@example.de ", emailVerified: true }, raw)).toBe(true);
    expect(isAdmin({ email: "len@example.de", emailVerified: false }, raw)).toBe(false);
    expect(isAdmin({ email: "andere@example.de", emailVerified: true }, raw)).toBe(false);
    expect(isAdmin({ email: "len@example.de", emailVerified: true }, "")).toBe(false);
    expect(isAdmin(null, raw)).toBe(false);
  });
});

describe("Verwaltung: Eingaben", () => {
  it("verlangt beim Sperren einen Grund", () => {
    expect(adminAction.safeParse({ action: "ban", reason: "" }).success).toBe(false);
    expect(adminAction.safeParse({ action: "ban", reason: "Spam über das Meldeformular" }).success).toBe(true);
    expect(adminAction.safeParse({ action: "tier", tier: "gesperrt" }).success).toBe(false);
    expect(adminAction.safeParse({ action: "delete" }).success).toBe(false);
  });
  it("entschärft Platzhalter in der Suche", () => {
    expect(searchPattern("  a%b_c\\ ")).toBe("%a\\%b\\_c\\\\%");
    expect(searchPattern("   ")).toBeNull();
    expect(pageOf("3")).toBe(3);
    expect(pageOf("-1")).toBe(1);
    expect(pageOf("abc")).toBe(1);
  });
});
