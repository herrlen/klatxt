// Meldeweg nach Art. 16 DSA (R1): Eingaben prüfen. Rein, damit testbar.
import { z } from "zod";

/** Postfach der Kontaktstelle (Art. 11/12 DSA) und für Sicherheitsmeldungen – Entscheidung Len, 18.11.2026 */
export const DSA_INBOX = "hello@klatxt.de";
/** Prüffrist für Meldungen (ki-kompetenz.md) */
export const DSA_FRIST = "7 Tagen";

export const DSA_KATEGORIEN = {
  rechtswidrig: "Rechtswidriger Inhalt (z. B. Beleidigung, Volksverhetzung, Urheberrechtsverletzung)",
  kindesmissbrauch: "Darstellung von sexuellem Kindesmissbrauch",
  nutzungsbedingungen: "Verstoß gegen die Nutzungsbedingungen (z. B. Deepfake, Spam, Täuschung)",
  sonstiges: "Sonstiges",
} as const;
export type DsaKategorie = keyof typeof DSA_KATEGORIEN;

const kategorie = z.enum(Object.keys(DSA_KATEGORIEN) as [DsaKategorie, ...DsaKategorie[]], "Bitte wähle, worum es geht.");

export const dsaReportSchema = z
  .object({
    kategorie,
    // Art. 16 Abs. 2 lit. b: genaue elektronische Fundstelle
    fundstelle: z.string().trim().min(3, "Bitte gib an, wo der Inhalt zu finden ist (Link oder Beschreibung).").max(1000),
    // lit. a: hinreichend begründete Erläuterung
    begruendung: z.string().trim().min(20, "Bitte erkläre in ein paar Sätzen, warum der Inhalt rechtswidrig ist.").max(5000),
    // lit. c: Name und E-Mail – entfällt bei Kindesmissbrauch (Richtlinie 2011/93/EU)
    name: z.string().trim().max(120).default(""),
    email: z.union([z.literal(""), z.email("Bitte gib eine gültige E-Mail-Adresse an.").max(254)]).default(""),
    // lit. d: Erklärung in gutem Glauben
    gutglaeubig: z.literal(true, "Bitte bestätige, dass deine Angaben nach bestem Wissen richtig und vollständig sind."),
  })
  .superRefine((v, ctx) => {
    if (v.kategorie === "kindesmissbrauch") return;
    if (v.name.length < 2) ctx.addIssue({ code: "custom", path: ["name"], message: "Bitte gib deinen Namen an." });
    if (v.email === "") ctx.addIssue({ code: "custom", path: ["email"], message: "Bitte gib deine E-Mail-Adresse an." });
  });

export type DsaReport = z.output<typeof dsaReportSchema>;

/** Kurze, gut lesbare Vorgangsnummer, z. B. „M-20261118-4F7Q“ */
export function reportId(now: Date, rand: () => number = Math.random): string {
  const d = now.toISOString().slice(0, 10).replaceAll("-", "");
  const abc = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
  const tail = Array.from({ length: 4 }, () => abc[Math.floor(rand() * abc.length)]).join("");
  return `M-${d}-${tail}`;
}

/** Text der Meldung für das Postfach – auch als Nachweis (Dokumentation der Entscheidung). */
export function reportText(r: DsaReport, id: string, at: string, ip: string): string {
  return [
    `Meldung ${id} nach Art. 16 DSA`,
    `Eingegangen: ${at}`,
    `Kategorie: ${DSA_KATEGORIEN[r.kategorie]}`,
    `Fundstelle: ${r.fundstelle}`,
    `Meldende Person: ${r.name || "(anonym)"} <${r.email || "keine Adresse"}>`,
    `IP: ${ip || "unbekannt"}`,
    `In gutem Glauben bestätigt: ja`,
    "",
    "Begründung:",
    r.begruendung,
    "",
    `Bitte innerhalb von ${DSA_FRIST} prüfen, entscheiden, begründen und der meldenden Person mitteilen (Art. 16 Abs. 5 DSA).`,
  ].join("\n");
}
