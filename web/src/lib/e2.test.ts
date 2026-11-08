import { describe, expect, it } from "vitest";
import { RateLimiter } from "./rate-limit";
import { isExpired, isRetention, PURGE_SQL, retentionLabel } from "./retention";

describe("Löschfristen", () => {
  const now = new Date("2026-11-30T12:00:00Z");

  it("löscht erst, wenn die letzte Nachricht länger als die Frist her ist", () => {
    expect(isExpired(new Date("2026-11-23T12:00:01Z"), 7, now)).toBe(false);
    expect(isExpired(new Date("2026-11-23T11:59:59Z"), 7, now)).toBe(true);
    expect(isExpired(new Date("2020-01-01T00:00:00Z"), null, now)).toBe(false);
  });

  it("kennt nur die angebotenen Fristen", () => {
    expect([null, 7, 30].every(isRetention)).toBe(true);
    expect(isRetention(1)).toBe(false);
    expect(retentionLabel(30)).toBe("Nach 30 Tagen löschen");
  });

  it("löscht per SQL nur Unterhaltungen mit Frist", () => {
    expect(PURGE_SQL).toContain('"retentionDays" is not null');
  });
});

describe("Begrenzung pro Nutzer", () => {
  it("lässt bis zur Grenze durch, sperrt dann und gibt nach dem Fenster wieder frei", () => {
    let t = 0;
    const rl = new RateLimiter([{ limit: 3, ms: 60_000 }], () => t);
    expect([rl.take("a"), rl.take("a"), rl.take("a"), rl.take("a")]).toEqual([true, true, true, false]);
    expect(rl.take("b")).toBe(true);
    t = 60_001;
    expect(rl.take("a")).toBe(true);
  });

  it("prüft alle Fenster (pro Minute und pro Stunde)", () => {
    let t = 0;
    const rl = new RateLimiter(
      [
        { limit: 2, ms: 1_000 },
        { limit: 3, ms: 10_000 },
      ],
      () => t,
    );
    rl.take("a");
    rl.take("a");
    t = 1_500;
    expect(rl.take("a")).toBe(true);
    t = 3_000;
    expect(rl.take("a")).toBe(false); // Stundenfenster (hier 10 s) voll
  });
});
