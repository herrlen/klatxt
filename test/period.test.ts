import { describe, expect, it } from "vitest";
import { addMonths, periodWindow, startOfDay } from "../src/period.js";

const tz = "Europe/Berlin";

describe("Zeiträume", () => {
  it("beginnt den Tag um Mitternacht deutscher Zeit (Winterzeit)", () => {
    // 08.11. 00:30 in Berlin = 07.11. 23:30 UTC
    expect(startOfDay(new Date("2026-11-07T23:30:00Z"), tz).toISOString()).toBe("2026-11-07T23:00:00.000Z");
    expect(startOfDay(new Date("2026-11-07T22:30:00Z"), tz).toISOString()).toBe("2026-11-06T23:00:00.000Z");
  });

  it("beginnt den Tag um Mitternacht deutscher Zeit (Sommerzeit)", () => {
    expect(startOfDay(new Date("2026-07-15T10:00:00Z"), tz).toISOString()).toBe("2026-07-14T22:00:00.000Z");
  });

  it("hat am Tag der Zeitumstellung 23 bzw. 25 Stunden", () => {
    const spring = periodWindow("day", new Date("2026-03-29T12:00:00Z"), { timeZone: tz });
    expect((spring.end.getTime() - spring.start.getTime()) / 3_600_000).toBe(23);
    const autumn = periodWindow("day", new Date("2026-10-25T12:00:00Z"), { timeZone: tz });
    expect((autumn.end.getTime() - autumn.start.getTime()) / 3_600_000).toBe(25);
  });

  it("rechnet Abo-Monate ab dem Anker, auch vom 31.", () => {
    expect(addMonths(new Date("2026-01-31T10:00:00Z"), 1).toISOString()).toBe("2026-02-28T10:00:00.000Z");
    const w = periodWindow("month", new Date("2026-11-20T00:00:00Z"), { timeZone: tz, anchor: new Date("2026-08-15T09:00:00Z") });
    expect(w.start.toISOString()).toBe("2026-11-15T09:00:00.000Z");
    expect(w.end.toISOString()).toBe("2026-12-15T09:00:00.000Z");
    const before = periodWindow("month", new Date("2026-11-10T00:00:00Z"), { timeZone: tz, anchor: new Date("2026-08-15T09:00:00Z") });
    expect(before.start.toISOString()).toBe("2026-10-15T09:00:00.000Z");
  });

  it("nimmt ohne Anker den Kalendermonat", () => {
    const w = periodWindow("month", new Date("2026-11-20T00:00:00Z"), { timeZone: tz });
    expect([w.start.toISOString(), w.end.toISOString()]).toEqual(["2026-11-01T00:00:00.000Z", "2026-12-01T00:00:00.000Z"]);
  });
});
