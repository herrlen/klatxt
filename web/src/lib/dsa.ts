import "server-only";
import { buttonMail, sendMail } from "@/lib/mail";
import { DSA_FRIST, DSA_INBOX, DSA_KATEGORIEN, reportId, reportText, type DsaReport } from "@/lib/dsa-rules";

const atDe = (d: Date) =>
  new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeStyle: "short", timeZone: "Europe/Berlin" }).format(d);

export type DsaReceipt = { id: string; at: string; kategorie: string; fundstelle: string; bestaetigung: boolean };

/**
 * Meldung nach Art. 16 DSA annehmen: an das Postfach der Kontaktstelle schicken (zugleich Nachweis)
 * und der meldenden Person den Eingang bestätigen (Art. 16 Abs. 4), wenn sie eine Adresse angibt.
 * Wirft, wenn die Mail ans Postfach nicht rausgeht – dann darf keine Eingangsbestätigung erscheinen.
 */
export async function receiveReport(r: DsaReport, ip: string): Promise<DsaReceipt> {
  const now = new Date();
  const id = reportId(now);
  const at = atDe(now);
  const text = reportText(r, id, at, ip);
  await sendMail(DSA_INBOX, `DSA-Meldung ${id}`, { text, html: `<pre style="white-space:pre-wrap;font-family:inherit">${escape(text)}</pre>` });

  let bestaetigung = false;
  if (r.email) {
    try {
      await sendMail(
        r.email,
        `Deine Meldung ${id} ist bei Klatxt eingegangen`,
        buttonMail({
          heading: "Deine Meldung ist eingegangen",
          intro: `Danke. Wir haben deine Meldung ${id} vom ${at} erhalten (${DSA_KATEGORIEN[r.kategorie]}). Wir prüfen sie innerhalb von ${DSA_FRIST} und teilen dir unsere Entscheidung mit Begründung mit.`,
          button: "Was mit deinen Daten passiert",
          url: "https://klatxt.de/datenschutz",
          outro: `Fragen oder Nachträge? Antworte einfach an ${DSA_INBOX} und nenne die Nummer ${id}.`,
        }),
      );
      bestaetigung = true;
    } catch (err) {
      console.error(JSON.stringify({ event: "dsa.confirmation_failed", id, error: (err as Error).name }));
    }
  }
  console.info(JSON.stringify({ event: "dsa.report_received", id, kategorie: r.kategorie }));
  return { id, at, kategorie: DSA_KATEGORIEN[r.kategorie], fundstelle: r.fundstelle, bestaetigung };
}

const escape = (s: string) =>
  s.replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]!);
