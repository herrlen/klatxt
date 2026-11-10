import { describe, expect, it } from "vitest";
import { OPERATOR } from "@/lib/company";
import { isGermanVatId, profileSchema, recipientText } from "./profile-rules";

const ok = { company: "  Muster   GmbH ", street: "Hauptstr. 1", postalCode: "20095", city: "Hamburg", country: "DE" };

describe("Firmendaten", () => {
  it("prüft die Prüfziffer der USt-IdNr.", () => {
    expect(isGermanVatId(OPERATOR.ustId)).toBe(true);
    expect(isGermanVatId("DE459298623")).toBe(false);
    expect(isGermanVatId("DE12345678")).toBe(false);
  });

  it("bereinigt Eingaben und akzeptiert eine fehlende USt-IdNr.", () => {
    const p = profileSchema.parse({ ...ok, vatId: "" });
    expect(p.company).toBe("Muster GmbH");
    expect(p.vatId).toBeNull();
    expect(profileSchema.parse({ ...ok, vatId: "de 459 298 622" }).vatId).toBe("DE459298622");
  });

  it("lehnt falsche Angaben ab", () => {
    expect(profileSchema.safeParse({ ...ok, postalCode: "2009" }).success).toBe(false);
    expect(profileSchema.safeParse({ ...ok, vatId: "DE111111111" }).success).toBe(false);
    expect(profileSchema.safeParse({ ...ok, country: "AT" }).success).toBe(false);
    expect(profileSchema.safeParse({ ...ok, company: "" }).success).toBe(false);
  });

  it("formatiert den Empfänger für die Rechnung", () => {
    expect(recipientText(profileSchema.parse({ ...ok, vatId: "DE459298622" }))).toBe(
      "Muster GmbH\nHauptstr. 1\n20095 Hamburg\nDeutschland\nUSt-IdNr. DE459298622",
    );
  });
});
