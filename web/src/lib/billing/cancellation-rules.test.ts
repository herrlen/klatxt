import { describe, expect, it } from "vitest";
import { autoCancel, cancellationSchema } from "./cancellation-rules";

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
