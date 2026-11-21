import { describe, expect, it } from "vitest";
import { decide, isExpiredCancellation, type ProviderPayment, type SubRow } from "./logic";
import { addInterval, amountValue, currentPeriodStart, description, euro, PRICES, prorate, vatOf } from "./plans";

const now = new Date("2026-11-09T10:00:00Z");
const pay = (p: Partial<ProviderPayment>): ProviderPayment => ({
  id: "tr_1",
  status: "paid",
  sequenceType: "first",
  customerId: "cst_1",
  subscriptionId: null,
  amountCents: 799,
  chargedBackCents: 0,
  refundedCents: 0,
  paidAt: now,
  metadata: {},
  ...p,
});
const sub = (s: Partial<SubRow>): SubRow => ({
  id: "s1",
  userId: "u1",
  plan: "pro",
  interval: "month",
  status: "pending",
  providerSubscriptionId: null,
  periodEnd: null,
  ...s,
});

describe("Preise", () => {
  it("brutto, Mollie-Format, enthaltene USt.", () => {
    expect(PRICES.pro.month).toBe(990);
    expect(PRICES.business.year).toBe(10 * PRICES.business.month);
    expect(amountValue(799)).toBe("7.99");
    expect(amountValue(19_900)).toBe("199.00");
    expect(euro(799).replace(/\s/g, " ")).toBe("7,99 €");
    expect(vatOf(799)).toBe(128); // 7,99 € brutto = 6,71 € netto + 1,28 € USt.
    expect(vatOf(19_900)).toBe(3_177);
    expect(description("max", "year")).toBe("Klatxt Max (jährlich)");
  });

  it("Zeiträume: gleicher Tag, am Monatsende gekappt, Jahr", () => {
    expect(addInterval(new Date("2026-11-09T10:00:00Z"), "month").toISOString()).toBe("2026-12-09T10:00:00.000Z");
    expect(addInterval(new Date("2027-01-31T10:00:00Z"), "month").toISOString()).toBe("2027-02-28T10:00:00.000Z");
    expect(addInterval(new Date("2028-02-29T10:00:00Z"), "year").toISOString()).toBe("2029-02-28T10:00:00.000Z");
  });
});

describe("Was bei welcher Zahlung passiert", () => {
  it("erste Zahlung bezahlt → freischalten, genau einmal", () => {
    expect(decide(pay({}), sub({}), false, now)).toEqual({
      kind: "activate",
      periodStart: now,
      periodEnd: new Date("2026-12-09T10:00:00Z"),
    });
    expect(decide(pay({}), sub({}), true, now).kind).toBe("ignore");
    expect(decide(pay({}), sub({ status: "active" }), false, now).kind).toBe("ignore");
  });

  it("erste Zahlung offen → warten; abgebrochen, abgelaufen, fehlgeschlagen → Versuch beenden", () => {
    expect(decide(pay({ status: "open" }), sub({}), false, now).kind).toBe("ignore");
    for (const status of ["canceled", "expired", "failed"] as const) {
      expect(decide(pay({ status }), sub({}), false, now).kind).toBe("abort");
      expect(decide(pay({ status }), sub({ status: "ended" }), false, now).kind).toBe("ignore");
    }
  });

  it("Folgezahlung bezahlt → Zeitraum verlängern (auch gekündigt bis Ende), genau einmal", () => {
    const s = sub({ status: "active", periodEnd: new Date("2026-12-09T10:00:00Z") });
    const p = pay({ sequenceType: "recurring", subscriptionId: "sub_1" });
    expect(decide(p, s, false, now)).toEqual({ kind: "renew", periodEnd: new Date("2027-01-09T10:00:00Z") });
    expect(decide(p, s, true, now).kind).toBe("ignore");
    expect(decide(p, { ...s, status: "canceled" }, false, now).kind).toBe("renew");
  });

  it("Folgezahlung fehlgeschlagen → beenden, zurück auf Free", () => {
    const s = sub({ status: "active", periodEnd: now });
    expect(decide(pay({ sequenceType: "recurring", status: "failed" }), s, false, now)).toEqual({
      kind: "terminate",
      status: "failed",
      reason: "payment_failed",
    });
    expect(decide(pay({ sequenceType: "recurring", status: "failed" }), { ...s, status: "failed" }, false, now).kind).toBe("ignore");
  });

  it("Rückbuchung → beenden, auch bei bezahlter erster Zahlung", () => {
    expect(decide(pay({ chargedBackCents: 799 }), sub({ status: "active" }), true, now)).toMatchObject({
      kind: "terminate",
      reason: "chargeback",
    });
  });

  it("ohne Abo → ignorieren", () => {
    expect(decide(pay({}), null, false, now).kind).toBe("ignore");
  });

  it("gekündigt und Zeitraum vorbei → endet", () => {
    expect(isExpiredCancellation({ status: "canceled", periodEnd: now }, now)).toBe(true);
    expect(isExpiredCancellation({ status: "canceled", periodEnd: new Date("2026-12-01") }, now)).toBe(false);
    expect(isExpiredCancellation({ status: "active", periodEnd: now }, now)).toBe(false);
  });
});

describe("Tarifwechsel (anteilig)", () => {
  const start = new Date("2026-11-01T00:00:00Z");
  const end = new Date("2026-12-01T00:00:00Z");
  it("Hochstufen: Preisdifferenz für den Rest des Zeitraums, auf den Cent gerundet", () => {
    // Pro → Max, monatlich, genau zur Hälfte: (19,90 − 9,90) / 2 = 5,00 €
    expect(prorate(PRICES.pro.month, PRICES.max.month, start, end, new Date("2026-11-16T00:00:00Z"))).toBe(500);
    // gleich am Anfang: volle Differenz; nach Ende: nichts
    expect(prorate(990, 8990, start, end, start)).toBe(8000);
    expect(prorate(990, 8990, start, end, new Date("2026-12-02T00:00:00Z"))).toBe(0);
    // jährlich Pro → Business nach 3 von 12 Monaten ≈ 3/4 der Differenz (800 €)
    const yEnd = new Date("2027-11-01T00:00:00Z");
    expect(prorate(PRICES.pro.year, PRICES.business.year, start, yEnd, new Date("2027-02-01T00:00:00Z"))).toBe(Math.round((80_000 * 273) / 365));
  });
  it("Hochstufen nach Verlängerungen: Anteil am laufenden Zeitraum, nicht an der ganzen Abo-Dauer", () => {
    // Abo seit 1.1., dritter Zeitraum 1.4.–1.5.; Wechsel am 16.4. = halber Monat
    const aboStart = new Date("2026-01-01T00:00:00Z");
    const periodEnd = new Date("2026-05-01T00:00:00Z");
    const from = currentPeriodStart(aboStart, periodEnd, "month");
    expect(from.toISOString()).toBe("2026-04-01T00:00:00.000Z");
    expect(prorate(PRICES.pro.month, PRICES.max.month, from, periodEnd, new Date("2026-04-16T00:00:00Z"))).toBe(500);
    // erster Zeitraum: Beginn bleibt der Abo-Beginn; jährlich ebenso
    expect(currentPeriodStart(start, end, "month")).toEqual(start);
    expect(currentPeriodStart(aboStart, new Date("2028-01-01T00:00:00Z"), "year").toISOString()).toBe("2027-01-01T00:00:00.000Z");
  });
  it("Herabstufen kostet nichts (gilt zum Ende des Zeitraums)", () => {
    expect(prorate(PRICES.business.month, PRICES.pro.month, start, end, new Date("2026-11-10T00:00:00Z"))).toBe(0);
  });
  it("Aufpreis-Zahlung: bezahlt → wechseln, sonst bleibt der Tarif; verlängert nie den Zeitraum", () => {
    const active = sub({ status: "active", periodEnd: end, providerSubscriptionId: "sub_1" });
    const upg = (p: Partial<ProviderPayment>) => pay({ sequenceType: "recurring", ...p });
    expect(decide(upg({}), active, false, now, "upgrade")).toEqual({ kind: "upgrade" });
    expect(decide(upg({}), active, true, now, "upgrade").kind).toBe("ignore");
    expect(decide(upg({ status: "failed" }), active, false, now, "upgrade").kind).toBe("ignore");
    expect(decide(upg({ status: "pending" }), active, false, now, "upgrade").kind).toBe("ignore");
    expect(decide(upg({}), { ...active, status: "ended" }, false, now, "upgrade").kind).toBe("ignore");
    // Rückbuchung des Aufpreises beendet das Abo wie jede Rückbuchung
    expect(decide(upg({ chargedBackCents: 500 }), active, true, now, "upgrade").kind).toBe("terminate");
    // ohne Art: eine bezahlte Folgezahlung verlängert weiter
    expect(decide(upg({}), active, false, now).kind).toBe("renew");
  });
});

describe("Prüfung 21.11.: Checkout", () => {
  it("aktiviert auch einen aufgeräumten Checkout, wenn die Zahlung doch noch eingeht", () => {
    const stale = sub({ status: "ended", periodEnd: null });
    expect(decide(pay({}), stale, false, now).kind).toBe("activate");
    // ein Abo, das schon einmal lief, wird durch eine alte erste Zahlung nicht wieder aktiv
    expect(decide(pay({}), sub({ status: "ended", periodEnd: new Date("2026-10-01T00:00:00Z") }), false, now).kind).toBe("ignore");
    expect(decide(pay({}), stale, true, now).kind).toBe("ignore");
  });
});
