/**
 * Zeiträume für Kontingente.
 * - "day": Kalendertag in der Zeitzone des Tarifs (Standard Europe/Berlin),
 *   damit „15.000 pro Tag“ um Mitternacht deutscher Zeit neu beginnt.
 * - "month": ab dem Anker (Start des Abos) jeweils einen Monat weiter; ohne
 *   Anker der Kalendermonat in UTC. So beginnt das Monatsguthaben am Tag der
 *   Zahlung neu und wird nie angespart.
 */
export type Period = "day" | "month";

export interface Window {
  start: Date;
  end: Date;
}

function tzOffsetMs(date: Date, timeZone: string): number {
  const parts = new Intl.DateTimeFormat("en-US", {
    timeZone,
    hourCycle: "h23",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
  }).formatToParts(date);
  const get = (type: string) => Number(parts.find((p) => p.type === type)?.value);
  const asUtc = Date.UTC(get("year"), get("month") - 1, get("day"), get("hour"), get("minute"), get("second"));
  return asUtc - Math.floor(date.getTime() / 1000) * 1000;
}

export function startOfDay(now: Date, timeZone: string): Date {
  const offset = tzOffsetMs(now, timeZone);
  const local = new Date(now.getTime() + offset);
  const midnight = Date.UTC(local.getUTCFullYear(), local.getUTCMonth(), local.getUTCDate());
  let t = midnight - offset;
  const offsetThen = tzOffsetMs(new Date(t), timeZone); // Sommerzeit-Wechsel am selben Tag
  if (offsetThen !== offset) t = midnight - offsetThen;
  return new Date(t);
}

/** Addiert Monate in UTC; der 31. wird im kürzeren Monat zum letzten Tag. */
export function addMonths(date: Date, months: number): Date {
  const y = date.getUTCFullYear();
  const m = date.getUTCMonth() + months;
  const lastDay = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
  return new Date(
    Date.UTC(
      y,
      m,
      Math.min(date.getUTCDate(), lastDay),
      date.getUTCHours(),
      date.getUTCMinutes(),
      date.getUTCSeconds(),
      date.getUTCMilliseconds(),
    ),
  );
}

export function periodWindow(period: Period, now: Date, opts: { timeZone: string; anchor?: Date }): Window {
  if (period === "day") {
    const start = startOfDay(now, opts.timeZone);
    return { start, end: startOfDay(new Date(start.getTime() + 26 * 3_600_000), opts.timeZone) };
  }
  const anchor = opts.anchor;
  if (!anchor) {
    const start = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), 1));
    return { start, end: addMonths(start, 1) };
  }
  // Auch ein Anker in der Zukunft ergibt ein festes Fenster (den Monat davor) – ein Fenster
  // „ab jetzt“ hätte immer den Verbrauch 0 und damit kein Kontingent.
  let k = (now.getUTCFullYear() - anchor.getUTCFullYear()) * 12 + (now.getUTCMonth() - anchor.getUTCMonth());
  if (addMonths(anchor, k) > now) k -= 1;
  return { start: addMonths(anchor, k), end: addMonths(anchor, k + 1) };
}
