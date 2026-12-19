import { describe, expect, it } from "vitest";
import { autoCancel, cancellationSchema, cancellationStatus, CONFIRM_TTL_MS, sameAddress } from "./cancellation-rules";

const ok = { name: "Erika Muster", email: "erika@example.de", contract: "", kind: "ordinary", reason: "", when: "next", date: "" };

describe("Kündigung ohne Anmeldung", () => {
  it("nimmt eine ordentliche Kündigung an", () => {
    expect(cancellationSchema.safeParse(ok).success).toBe(true);
  });
  it("verlangt Name und E-Mail", () => {
    const r = cancellationSchema.safeParse({ ...ok, name: "", email: "kaputt" });
    expect(r.success).toBe(false);
    expect(r.error?.issues.map((i) => i.path[0]).sort()).toEqual(["email", "name"]);
  });
  it("verlangt bei außerordentlicher Kündigung einen Grund und beim Datum ein Datum", () => {
    expect(cancellationSchema.safeParse({ ...ok, kind: "extraordinary" }).success).toBe(false);
    expect(cancellationSchema.safeParse({ ...ok, when: "date" }).success).toBe(false);
    expect(cancellationSchema.safeParse({ ...ok, when: "date", date: "2026-12-31" }).success).toBe(true);
  });
  it("kündigt sofort nur ordentlich zum nächstmöglichen Zeitpunkt", () => {
    expect(autoCancel({ kind: "ordinary", when: "next" })).toBe(true);
    expect(autoCancel({ kind: "ordinary", when: "date" })).toBe(false);
    expect(autoCancel({ kind: "extraordinary", when: "next" })).toBe(false);
  });
});

describe("Bestätigungslink", () => {
  const now = new Date("2026-12-19T12:00:00Z");
  it("vergleicht Adressen ohne Groß-/Kleinschreibung und Leerzeichen", () => {
    expect(sameAddress(" Erika@Example.de ", "erika@example.de")).toBe(true);
    expect(sameAddress("erika@example.de", "erik@example.de")).toBe(false);
  });
  it("gilt 72 Stunden", () => {
    expect(CONFIRM_TTL_MS).toBe(72 * 60 * 60 * 1000);
  });
  it("zeigt offene Bestätigungen, nach Ablauf aber „prüfen“ statt still zu verfallen", () => {
    expect(cancellationStatus({ result: "bestaetigen", confirmBy: new Date(now.getTime() + 1000) }, now)).toBe("bestaetigen");
    expect(cancellationStatus({ result: "bestaetigen", confirmBy: new Date(now.getTime() - 1000) }, now)).toBe("pruefen");
    expect(cancellationStatus({ result: "bestaetigen", confirmBy: null }, now)).toBe("pruefen");
    expect(cancellationStatus({ result: "gekuendigt", confirmBy: null }, now)).toBe("gekuendigt");
    expect(cancellationStatus({ result: "pruefen", confirmBy: null }, now)).toBe("pruefen");
  });
});
