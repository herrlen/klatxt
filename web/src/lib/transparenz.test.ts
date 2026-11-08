import { readFileSync } from "node:fs";
import path from "node:path";
import { describe, expect, it } from "vitest";
import { MODELS } from "./models";
import { BASISMODELLE } from "./transparenz";

describe("Offenlegung der Basismodelle (E2)", () => {
  it("nennt jedes Klatxt-Modell genau einmal", () => {
    expect(BASISMODELLE.map((b) => b.task).sort()).toEqual(MODELS.map((m) => m.task).sort());
  });

  it("stimmt mit der Gateway-Konfiguration überein", () => {
    const yaml = readFileSync(path.join(import.meta.dirname, "../../../gateway/config/gateway.yaml"), "utf8");
    const modelOf = (task: string) => new RegExp(`^\\s+${task}:\\s*\\{\\s*model:\\s*([^,\\s]+)`, "m").exec(yaml)?.[1];
    const norm = (s: string) => s.toLowerCase().replace(/[^a-z0-9]/g, "");
    for (const b of BASISMODELLE) {
      const id = modelOf(b.task);
      expect(id, b.task).toBeTruthy();
      // Anzeigename ist die Modell-ID ohne Quantisierung/Datum (z. B. -FP8, -2512)
      expect(norm(id!).startsWith(norm(b.basis).slice(0, 10)), `${b.task}: ${id} vs. ${b.basis}`).toBe(true);
    }
  });
});
