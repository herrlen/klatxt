import { solveChallenge } from "altcha-lib";
import { deriveKey } from "altcha-lib/algorithms/sha";
import { describe, expect, it, vi } from "vitest";

vi.mock("@/lib/env", () => ({ env: () => ({ AUTH_SECRET: "test-secret-0123456789abcdef0123456789" }) }));
const { newChallenge, verifyAltcha } = await import("./altcha");

const encode = (o: unknown) => Buffer.from(JSON.stringify(o)).toString("base64");
async function solved() {
  const challenge = await newChallenge();
  const solution = await solveChallenge({ challenge, deriveKey });
  return { challenge, solution: solution! };
}

describe("Captcha ALTCHA (E3)", () => {
  it("Aufgabe ist signiert, läuft ab und verrät die Lösung nicht", async () => {
    const c = await newChallenge();
    expect(c.signature).toMatch(/^[0-9a-f]{64}$/);
    expect(c.parameters.expiresAt).toBeGreaterThan(Date.now() / 1000);
    expect(JSON.stringify(c)).not.toMatch(/counter/);
  });

  it("gültige Lösung wird genau einmal angenommen", async () => {
    const p = encode(await solved());
    expect(await verifyAltcha(p)).toBe(true);
    expect(await verifyAltcha(p)).toBe(false);
  }, 30_000);

  it("lehnt falschen Schlüssel, manipulierte Aufgabe, fremde Signatur und Müll ab", async () => {
    const flip = (hex: string) => (hex[0] === "0" ? "1" : "0") + hex.slice(1);
    const a = await solved();
    expect(await verifyAltcha(encode({ ...a, solution: { ...a.solution, derivedKey: flip(a.solution.derivedKey) } }))).toBe(false);
    const b = await solved();
    expect(
      await verifyAltcha(encode({ ...b, challenge: { ...b.challenge, parameters: { ...b.challenge.parameters, cost: 2 } } })),
    ).toBe(false);
    const c = await solved();
    expect(await verifyAltcha(encode({ ...c, challenge: { ...c.challenge, signature: flip(c.challenge.signature!) } }))).toBe(false);
    expect(await verifyAltcha("kein-base64-json")).toBe(false);
    expect(await verifyAltcha(null)).toBe(false);
    expect(await verifyAltcha("A".repeat(5000))).toBe(false);
    // die unveränderten Lösungen sind weiterhin gültig – abgelehnt wurde also wegen der Manipulation
    expect(await verifyAltcha(encode(a))).toBe(true);
    expect(await verifyAltcha(encode(c))).toBe(true);
  }, 30_000);

  it("abgelaufene Aufgabe wird abgelehnt", async () => {
    const s = await solved();
    vi.useFakeTimers({ now: Date.now() + 11 * 60_000 });
    try {
      expect(await verifyAltcha(encode(s))).toBe(false);
    } finally {
      vi.useRealTimers();
    }
  }, 30_000);
});
