// „Verträge hier kündigen“ ohne Anmeldung (§ 312k BGB): Eingaben prüfen. Rein, damit testbar.
import { z } from "zod";

export const cancellationSchema = z
  .object({
    name: z.string().trim().min(2, "Bitte gib deinen Namen an.").max(120),
    email: z.email("Bitte gib die E-Mail-Adresse deines Klatxt-Kontos an.").max(254),
    contract: z.string().trim().max(200).default(""),
    kind: z.enum(["ordinary", "extraordinary"], "Bitte wähle die Art der Kündigung."),
    reason: z.string().trim().max(2000).default(""),
    when: z.enum(["next", "date"], "Bitte wähle den Zeitpunkt."),
    date: z.string().trim().default(""),
  })
  .superRefine((v, ctx) => {
    if (v.kind === "extraordinary" && v.reason === "")
      ctx.addIssue({ code: "custom", path: ["reason"], message: "Bitte gib bei einer außerordentlichen Kündigung den Grund an." });
    if (v.when === "date" && !/^\d{4}-\d{2}-\d{2}$/.test(v.date))
      ctx.addIssue({ code: "custom", path: ["date"], message: "Bitte wähle ein Datum." });
  });

export type CancellationInput = z.output<typeof cancellationSchema>;

/** Sofort wirksam nur bei ordentlicher Kündigung zum nächstmöglichen Zeitpunkt – alles andere prüft Klatxt. */
export const autoCancel = (v: Pick<CancellationInput, "kind" | "when">) => v.kind === "ordinary" && v.when === "next";

/**
 * Ohne Anmeldung kündigt das Formular ein laufendes Abo erst, wenn der Link aus der Eingangsmail
 * bestätigt ist – sonst könnte jeder, der eine Adresse kennt, fremde Abos beenden. So lange gilt der Link.
 */
export const CONFIRM_TTL_MS = 72 * 60 * 60 * 1000;

/** Dieselbe Adresse (Groß-/Kleinschreibung und Leerzeichen egal) */
export const sameAddress = (a: string, b: string) => a.trim().toLowerCase() === b.trim().toLowerCase();

export type CancellationResult = "gekuendigt" | "bestaetigen" | "pruefen";

/**
 * Status für die Anzeige: Eine nicht bestätigte Kündigung ist nach Ablauf der Frist trotzdem
 * eingegangen (§ 312k BGB) und muss von Hand geprüft werden, statt still zu verfallen.
 */
export function cancellationStatus(row: { result: string; confirmBy: Date | null }, now: Date): CancellationResult {
  if (row.result === "gekuendigt") return "gekuendigt";
  if (row.result === "bestaetigen" && row.confirmBy && row.confirmBy > now) return "bestaetigen";
  return "pruefen";
}
