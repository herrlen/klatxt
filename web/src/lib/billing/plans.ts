// Tarife und Preise (KONZEPT.md §4, brutto inkl. 19 % USt.). Rein – im Browser und auf dem Server.

export type Plan = "plus" | "pro";
export type Interval = "month" | "year";

export const VAT_RATE = 19;

/** Preise in Cent, brutto */
export const PRICES: Record<Plan, Record<Interval, number>> = {
  plus: { month: 799, year: 7_900 },
  pro: { month: 1_999, year: 19_900 },
};

export const PLAN_LABEL: Record<Plan, string> = { plus: "Klatxt Plus", pro: "Klatxt Pro" };
export const INTERVAL_LABEL: Record<Interval, string> = { month: "monatlich", year: "jährlich" };

export const isPlan = (v: unknown): v is Plan => v === "plus" || v === "pro";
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

/** Mollie-Intervall */
export const providerInterval = (i: Interval) => (i === "month" ? "1 month" : "12 months");

export const description = (plan: Plan, interval: Interval) => `${PLAN_LABEL[plan]} (${INTERVAL_LABEL[interval]})`;

/** Leistungen je Tarif für die Tarifseite (aus gateway.yaml und den Grenzen der Web-App) */
export const FEATURES: Record<"free" | Plan, string[]> = {
  free: ["15.000 Credits pro Tag", "Klatxt Schnell", "Projekte mit Anweisungen", "Gedächtnis mit 10 Einträgen"],
  plus: [
    "2 Mio. Credits pro Monat",
    "Klatxt Schnell, Standard und Deutsch",
    "Dateien in Projekten (PDF, Word, Excel) mit Dateisuche",
    "Gedächtnis mit 30 Einträgen",
  ],
  pro: ["6 Mio. Credits pro Monat", "alle Modelle inkl. Klatxt Pro", "alles aus Plus", "Vorrang bei hoher Auslastung"],
};
