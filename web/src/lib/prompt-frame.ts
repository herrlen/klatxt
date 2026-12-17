// Rahmen im System-Prompt: Inhalte von Personen, Dateien und Webseiten stehen in Tags wie
// <datei>…</datei>. Diese Funktion sorgt dafür, dass kein Inhalt einen Rahmen schließen oder
// einen eigenen (z. B. <anweisungen>) öffnen kann.

/** Alle Rahmen-Tags, die Klatxt im System-Prompt verwendet. */
export const FRAME_TAGS = ["anweisungen", "skill", "datei", "quelle", "websuche", "gedaechtnis", "eintrag"] as const;

const OPENING = new RegExp(`<(\\/?\\s*)(${FRAME_TAGS.join("|")})\\b`, "gi");

/**
 * Entschärft Rahmen-Tags im Inhalt: „<“ vor einem Rahmen-Namen wird zu „‹“.
 * Ersetzen statt Löschen – beim Löschen ließe „<</datei>/datei>“ wieder „</datei>“ übrig;
 * beim Ersetzen entsteht kein neues „<“, ein Durchgang genügt.
 */
export function frameBody(s: string): string {
  return s.replace(OPENING, "‹$1$2").replace(/\f/g, "\n");
}
