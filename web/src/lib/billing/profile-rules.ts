// Rechnungsangaben für Firmen: prüfen und als Empfängerblock formatieren. Rein, ohne Datenbank.
import { z } from "zod";

/** Deutsche USt-IdNr.: „DE“ + 9 Ziffern, letzte Ziffer Prüfziffer (ISO 7064, MOD 11,10). */
export function isGermanVatId(v: string): boolean {
  const m = /^DE(\d{9})$/.exec(v);
  if (!m) return false;
  const d = m[1]!.split("").map(Number);
  let product = 10;
  for (let i = 0; i < 8; i++) {
    let sum = (d[i]! + product) % 10;
    if (sum === 0) sum = 10;
    product = (2 * sum) % 11;
  }
  const check = 11 - product === 10 ? 0 : 11 - product;
  return check === d[8];
}

export const normalizeVatId = (v: string) => v.toUpperCase().replace(/[\s.\-/]/g, "");

const line = (min: number, max: number, msg: string) =>
  z
    .string()
    .transform((s) => s.replace(/\s+/g, " ").trim())
    .pipe(z.string().min(min, msg).max(max, msg));

/**
 * Vorerst nur Firmen in Deutschland: Für EU-Firmen mit USt-IdNr. gälte Reverse Charge (0 %), für
 * Privatkunden im EU-Ausland OSS – beides erst nach Klärung mit dem Steuerberater.
 */
export const profileSchema = z.object({
  company: line(2, 160, "Bitte gib den Namen der Firma an (2–160 Zeichen)."),
  street: line(3, 160, "Bitte gib Straße und Hausnummer an."),
  postalCode: z
    .string()
    .trim()
    .regex(/^\d{5}$/, "Die Postleitzahl hat fünf Ziffern."),
  city: line(2, 80, "Bitte gib den Ort an."),
  country: z.literal("DE"),
  vatId: z
    .string()
    .transform(normalizeVatId)
    .refine((v) => v === "" || isGermanVatId(v), "Diese USt-IdNr. ist ungültig (Format DE123456789).")
    .transform((v) => (v === "" ? null : v))
    .nullable()
    .default(null),
});

export type BillingProfile = z.output<typeof profileSchema>;

const COUNTRY: Record<string, string> = { DE: "Deutschland" };

/** Empfängerblock für die Rechnung, zeilenweise */
export function recipientText(p: BillingProfile): string {
  return [
    p.company,
    p.street,
    `${p.postalCode} ${p.city}`,
    COUNTRY[p.country] ?? p.country,
    ...(p.vatId ? [`USt-IdNr. ${p.vatId}`] : []),
  ].join("\n");
}
