import { describe, expect, it } from "vitest";
import { dsaReportSchema, reportId, reportText } from "./dsa-rules";

const ok = {
  kategorie: "rechtswidrig",
  fundstelle: "https://chat.klatxt.de/c/abc",
  begruendung: "Der geteilte Chat enthält eine Beleidigung einer realen Person.",
  name: "Erika Muster",
  email: "erika@example.de",
  gutglaeubig: true,
};

describe("DSA-Meldung", () => {
  it("nimmt eine vollständige Meldung an", () => {
    expect(dsaReportSchema.safeParse(ok).success).toBe(true);
  });
  it("verlangt Fundstelle, Begründung und die Erklärung in gutem Glauben", () => {
    const r = dsaReportSchema.safeParse({ ...ok, fundstelle: "", begruendung: "kurz", gutglaeubig: false });
    expect(r.success).toBe(false);
    expect(r.error?.issues.map((i) => i.path[0]).sort()).toEqual(["begruendung", "fundstelle", "gutglaeubig"]);
  });
  it("verlangt Name und E-Mail außer bei Kindesmissbrauch", () => {
    const anon = { ...ok, name: "", email: "" };
    const r = dsaReportSchema.safeParse(anon);
    expect(r.error?.issues.map((i) => i.path[0]).sort()).toEqual(["email", "name"]);
    expect(dsaReportSchema.safeParse({ ...anon, kategorie: "kindesmissbrauch" }).success).toBe(true);
  });
  it("lehnt eine kaputte E-Mail und unbekannte Kategorien ab", () => {
    expect(dsaReportSchema.safeParse({ ...ok, email: "kaputt" }).success).toBe(false);
    expect(dsaReportSchema.safeParse({ ...ok, kategorie: "irgendwas" }).success).toBe(false);
  });
  it("baut Vorgangsnummer und Text", () => {
    const id = reportId(new Date("2026-11-18T10:00:00Z"), () => 0);
    expect(id).toBe("M-20261118-AAAA");
    const text = reportText(dsaReportSchema.parse({ ...ok, kategorie: "kindesmissbrauch", name: "", email: "" }), id, "18.11.2026", "");
    expect(text).toContain("(anonym)");
    expect(text).toContain("7 Tagen");
  });
});
