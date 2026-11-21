// Tarife und Preise (KONZEPT.md §4, brutto inkl. 19 % USt.). Rein – im Browser und auf dem Server.

export type Plan = "pro" | "max" | "business";
export type Interval = "month" | "year";

/** Tarife zum Buchen, in Reihenfolge (Tarife seit 10.11.2026, Entscheidung Len) */
export const PLANS: Plan[] = ["pro", "max", "business"];

export const VAT_RATE = 19;

/** Preise in Cent, brutto; jährlich = 10 Monate */
export const PRICES: Record<Plan, Record<Interval, number>> = {
  pro: { month: 990, year: 9_900 },
  max: { month: 1_990, year: 19_900 },
  business: { month: 8_990, year: 89_900 },
};

export const PLAN_LABEL: Record<Plan, string> = { pro: "Klatxt Pro", max: "Klatxt Max", business: "Klatxt Business" };
/** Kurzname je Gateway-Tarif (auch Free) */
export const TIER_LABEL: Record<string, string> = { free: "Free", pro: "Pro", max: "Max", business: "Business" };
/** Tarife mit allen Modellen, Dateien und Dateisuche */
export const isPaidTier = (tier: string | null | undefined): boolean => tier === "pro" || tier === "max" || tier === "business";
export const INTERVAL_LABEL: Record<Interval, string> = { month: "monatlich", year: "jährlich" };

export const isPlan = (v: unknown): v is Plan => v === "pro" || v === "max" || v === "business";
export const isInterval = (v: unknown): v is Interval => v === "month" || v === "year";

/** „7,99 €“ */
export const euro = (cents: number) =>
  new Intl.NumberFormat("de-DE", { style: "currency", currency: "EUR" }).format(cents / 100);

/** Mollie-Betrag „7.99“ */
export const amountValue = (cents: number) => (cents / 100).toFixed(2);

/** Enthaltene USt. in Cent (Brutto → Steueranteil, kaufmännisch gerundet) */
export const vatOf = (grossCents: number, rate = VAT_RATE) => Math.round((grossCents * rate) / (100 + rate));

/** Ende eines bezahlten Zeitraums: gleicher Tag im nächsten Monat/Jahr (31. → Monatsende). */
export function addInterval(start: Date, interval: Interval): Date {
  const d = new Date(start);
  const day = d.getUTCDate();
  d.setUTCDate(1);
  if (interval === "month") d.setUTCMonth(d.getUTCMonth() + 1);
  else d.setUTCFullYear(d.getUTCFullYear() + 1);
  const last = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)).getUTCDate();
  d.setUTCDate(Math.min(day, last));
  return d;
}

/**
 * Beginn des laufenden bezahlten Zeitraums. `start` ist der Abo-Beginn und bleibt über alle
 * Verlängerungen stehen (er ist der Anker fürs Monatskontingent); `end` rückt mit jeder Zahlung
 * weiter. Der laufende Zeitraum ist also der letzte Schritt vor `end`.
 */
export function currentPeriodStart(start: Date, end: Date, interval: Interval): Date {
  let cur = start;
  for (let i = 0; i < 1200; i++) {
    const next = addInterval(cur, interval);
    if (next >= end) break;
    cur = next;
  }
  return cur;
}

/** Rang zum Vergleichen (höher = größerer Tarif) */
export const PLAN_RANK: Record<Plan, number> = { pro: 1, max: 2, business: 3 };

/**
 * Anteiliger Aufpreis beim Hochstufen (Entscheidung Len, 11.11.2026): Differenz der Preise für den
 * Rest des bezahlten Zeitraums, auf den Cent gerundet. Die Laufzeit bleibt; ab der nächsten
 * Verlängerung gilt der volle neue Preis. Herabstufen gilt zum Ende des Zeitraums (kein Betrag).
 */
export function prorate(oldCents: number, newCents: number, periodStart: Date, periodEnd: Date, now: Date): number {
  const total = periodEnd.getTime() - periodStart.getTime();
  const left = Math.min(Math.max(periodEnd.getTime() - now.getTime(), 0), total);
  if (total <= 0 || newCents <= oldCents) return 0;
  return Math.round(((newCents - oldCents) * left) / total);
}

/** Mollie-Intervall */
export const providerInterval = (i: Interval) => (i === "month" ? "1 month" : "12 months");

export const description = (plan: Plan, interval: Interval) => `${PLAN_LABEL[plan]} (${INTERVAL_LABEL[interval]})`;

/** Monatliches Kontingent in Credits (= gateway.yaml tiers.klatxt; „Klatxt Pro“ zählt dreifach) */
export const VOLUME: Record<"free" | Plan, number> = { free: 100_000, pro: 5_000_000, max: 20_000_000, business: 100_000_000 };

/** Richtwert Wörter je Token für deutschen Text */
export const WORDS_PER_TOKEN = 0.6;

/** Tarifkarten (Gestaltung Len, 10.11.2026) */
export const CARDS: Record<"free" | Plan, { tagline: string; features: string[] }> = {
  free: { tagline: "Zum Testen und für gelegentliche Aufgaben.", features: ["Text und Code", "Vergessen-Modus", "Server in Deutschland"] },
  pro: {
    tagline: "Für alle, die regelmäßig schreiben oder entwickeln.",
    features: ["Alles aus Free", "Alle Modelle inkl. Klatxt Pro", "Dateien in Projekten mit Dateisuche"],
  },
  max: {
    tagline: "Für Vielnutzer, Agenturen und große Projekte.",
    features: ["Alles aus Pro", "4-faches Kontingent von Pro", "Ideal für lange Code-Dateien"],
  },
  business: {
    tagline: "Für Unternehmen mit hohem Textvolumen.",
    features: ["Alles aus Max", "AVV nach Art. 28 DSGVO", "Persönlicher Ansprechpartner"],
  },
};

/** „5 Mio.“, „100.000“ */
export function amount(n: number): string {
  if (n >= 1_000_000) return `${new Intl.NumberFormat("de-DE", { maximumFractionDigits: 1 }).format(n / 1_000_000)} Mio.`;
  return new Intl.NumberFormat("de-DE").format(n);
}
