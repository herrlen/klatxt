import { notFound } from "next/navigation";
import { PrintButton } from "@/app/tarife/rechnung/[nr]/PrintButton";
import { getBillingProfile } from "@/lib/billing/profile";
import { hasBusiness } from "@/lib/billing/service";
import { usage } from "@/lib/gateway";
import { recipientText } from "@/lib/billing/profile-rules";
import { OPERATOR } from "@/lib/company";
import { env } from "@/lib/env";
import { requireUser } from "@/lib/session";

export const dynamic = "force-dynamic";
export const metadata = { title: "Auftragsverarbeitungsvertrag – Klatxt" };

/**
 * Auftragsverarbeitungsvertrag nach Art. 28 Abs. 3 DSGVO – ENTWURF (Sprint 8.4).
 * Nur für Klatxt Business mit hinterlegten Firmendaten (Entscheidung Len, 10.11.2026).
 * Gilt erst nach Anwaltsfreigabe (LEGAL_PAGES_LIVE); bis dahin mit Hinweis und nur über den direkten Link.
 * Unterauftragnehmer und TOM müssen dem tatsächlichen Betrieb entsprechen – bei Änderungen hier mitziehen.
 */
const VERSION = "Entwurf 2026-11-10";

const h2 = "mt-8 text-lg font-semibold";
const ol = "mt-2 list-decimal space-y-1.5 pl-6";
const ul = "mt-2 list-disc space-y-1.5 pl-6";

export default async function AvVertragPage() {
  const user = await requireUser();
  const firma = await getBillingProfile(user.id);
  if (!firma) notFound();
  const tier = await usage(user.id)
    .then((u) => u.tier)
    .catch(() => null);
  if (!(await hasBusiness(user.id, tier))) notFound();
  const entwurf = !env().LEGAL_PAGES_LIVE;
  const anbieter = `${OPERATOR.name}, ${OPERATOR.anschrift.join(", ")}`;

  return (
    <main className="mx-auto max-w-3xl px-6 py-10 text-sm leading-relaxed print:px-0 print:py-0">
      {entwurf && (
        <p role="note" className="mb-6 rounded-lg bg-wait-soft px-3 py-2 text-wait">
          Entwurf – noch nicht gültig. Der Vertrag wird vor der Freigabe anwaltlich geprüft.
        </p>
      )}
      <h1 className="text-2xl font-semibold">Vertrag über die Auftragsverarbeitung (Art. 28 DSGVO)</h1>
      <p className="mt-1 text-muted">Fassung: {VERSION}</p>

      <div className="mt-6 grid gap-4 sm:grid-cols-2">
        <div>
          <p className="font-medium">Verantwortlicher („Kunde“)</p>
          {recipientText(firma)
            .split("\n")
            .map((l) => (
              <p key={l}>{l}</p>
            ))}
          <p className="text-muted">Konto: {user.email}</p>
        </div>
        <div>
          <p className="font-medium">Auftragsverarbeiter („Klatxt“)</p>
          <p>{OPERATOR.name}</p>
          {OPERATOR.anschrift.map((l) => (
            <p key={l}>{l}</p>
          ))}
          <p>{OPERATOR.land}</p>
          <p className="text-muted">
            {OPERATOR.registergericht}, {OPERATOR.registernummer}
          </p>
        </div>
      </div>

      <h2 className={h2}>1. Gegenstand und Dauer</h2>
      <p className="mt-2">
        Klatxt stellt dem Kunden einen KI-Chat-Dienst bereit (chat.klatxt.de): Unterhaltungen mit Sprachmodellen,
        Projekte mit Anweisungen und Dateien, Gedächtnis und Suche. Gibt der Kunde dabei personenbezogene Daten ein,
        verarbeitet Klatxt sie in seinem Auftrag. Dieser Vertrag gilt, solange der Kunde Klatxt nutzt, und endet mit der
        Löschung des Kontos.
      </p>

      <h2 className={h2}>2. Art und Zweck der Verarbeitung, Daten und Betroffene</h2>
      <ul className={ul}>
        <li>
          <strong>Zweck:</strong> Antworten erzeugen, Inhalte speichern und durchsuchen, solange und soweit der Kunde es
          einstellt. Klatxt nutzt die Daten nicht für eigene Zwecke und nicht zum Training von KI-Modellen.
        </li>
        <li>
          <strong>Art der Daten:</strong> alles, was der Kunde in Nachrichten, Projektanweisungen, Dateien und
          Gedächtniseinträge eingibt – je nach Nutzung z. B. Namen, Kontaktdaten, Vertrags-, Bestell- oder
          Beschäftigtendaten. Besondere Kategorien (Art. 9 DSGVO) soll der Kunde nicht eingeben.
        </li>
        <li>
          <strong>Betroffene:</strong> Kundinnen und Kunden, Interessenten, Beschäftigte, Geschäftspartner des Kunden und
          andere Personen, über die der Kunde schreibt.
        </li>
      </ul>

      <h2 className={h2}>3. Weisungen</h2>
      <p className="mt-2">
        Klatxt verarbeitet die Daten nur auf dokumentierte Weisung des Kunden. Weisungen sind dieser Vertrag und die
        Einstellungen, die der Kunde im Dienst vornimmt (z. B. Löschfristen, Vergessen-Modus, Gedächtnis, Löschen von
        Chats, Projekten und Konto). Weitere Weisungen erteilt der Kunde per E-Mail an{" "}
        <span className="whitespace-nowrap">hello@klatxt.de</span>. Hält Klatxt eine Weisung für rechtswidrig, sagt
        Klatxt dies unverzüglich.
      </p>

      <h2 className={h2}>4. Pflichten von Klatxt</h2>
      <ol className={ol}>
        <li>Alle Personen mit Zugang zu den Daten sind zur Vertraulichkeit verpflichtet.</li>
        <li>Klatxt trifft die technischen und organisatorischen Maßnahmen nach Art. 32 DSGVO (Anlage 1).</li>
        <li>
          Klatxt unterstützt den Kunden bei Anfragen Betroffener (Art. 12–22 DSGVO) – im Dienst selbst durch Export,
          Bearbeiten und Löschen – sowie bei den Pflichten aus Art. 32–36 DSGVO.
        </li>
        <li>
          Verletzungen des Schutzes der Daten meldet Klatxt dem Kunden unverzüglich, möglichst innerhalb von 24 Stunden
          nach Kenntnis, an die E-Mail-Adresse des Kontos.
        </li>
        <li>Die Verarbeitung findet ausschließlich in Deutschland statt.</li>
      </ol>

      <h2 className={h2}>5. Unterauftragsverarbeiter</h2>
      <p className="mt-2">
        Der Kunde stimmt den Unterauftragsverarbeitern in Anlage 2 zu. Neue oder geänderte kündigt Klatxt mindestens 30
        Tage vorher per E-Mail an; der Kunde kann aus wichtigem datenschutzrechtlichem Grund widersprechen und den Dienst
        dann zum Wechsel kündigen. Klatxt verpflichtet Unterauftragsverarbeiter vertraglich auf dasselbe Schutzniveau.
      </p>

      <h2 className={h2}>6. Nachweise und Kontrollen</h2>
      <p className="mt-2">
        Klatxt stellt dem Kunden auf Anfrage die nötigen Informationen zum Nachweis dieser Pflichten bereit. Prüfungen vor
        Ort sind nach Absprache mit angemessener Vorankündigung möglich; vorrangig genügen Unterlagen und Zertifikate.
      </p>

      <h2 className={h2}>7. Löschung und Rückgabe</h2>
      <p className="mt-2">
        Der Kunde kann seine Daten jederzeit exportieren (Konto &amp; Daten → Export) und löschen. Mit der Löschung des
        Kontos löscht Klatxt alle Inhalte; Rechnungsdaten bewahrt Klatxt wegen gesetzlicher Pflichten auf (§ 147 AO).
      </p>

      <h2 className={h2}>8. Schlussbestimmungen</h2>
      <p className="mt-2">
        Es gilt deutsches Recht. Bei Widersprüchen geht dieser Vertrag den Nutzungsbedingungen vor, soweit es um den
        Schutz personenbezogener Daten geht. Der Vertrag kommt zustande, indem der Kunde Firmendaten hinterlegt und den
        Dienst für seine Firma nutzt; einer Unterschrift bedarf es nicht (Textform, Art. 28 Abs. 9 DSGVO).
      </p>

      <h2 className={h2}>Anlage 1 – Technische und organisatorische Maßnahmen</h2>
      <ul className={ul}>
        <li>
          <strong>Ort:</strong> Server und Sprachmodelle in Rechenzentren der Mittwald CM Service GmbH &amp; Co. KG in
          Deutschland.
        </li>
        <li>
          <strong>Zugang und Zugriff:</strong> Anmeldung mit E-Mail-Bestätigung; Passwörter nur als Argon2id-Hash;
          Sitzungen nach Passwortänderung beendet. Jeder Kunde sieht nur seine eigenen Daten. Serverzugang für Klatxt nur
          per SSH-Schlüssel; Datenbanken sind nicht aus dem Internet erreichbar.
        </li>
        <li>
          <strong>Übertragung:</strong> ausschließlich verschlüsselt (HTTPS/TLS, HSTS); auch die Sprachmodelle werden
          verschlüsselt angesprochen.
        </li>
        <li>
          <strong>Datensparsamkeit:</strong> Das KI-Gateway protokolliert nur Metadaten (Zeit, Modell, Verbrauch), keine
          Inhalte; kein Zwischenspeichern von Antworten. Löschfristen je Chat (7 Tage, 30 Tage oder bis zur Löschung),
          Vergessen-Modus ohne Speicherung; Gedächtnis nur auf ausdrücklichen Wunsch.
        </li>
        <li>
          <strong>Verfügbarkeit:</strong> <mark className="rounded bg-bubble px-1">[Datensicherung: Häufigkeit, Aufbewahrung, Wiederherstellungstest]</mark>
        </li>
        <li>
          <strong>Organisation:</strong> Zugriff auf Kundendaten nur, wenn es für Betrieb oder Fehlersuche unumgänglich
          ist, und nur durch die Geschäftsführung.
        </li>
      </ul>

      <h2 className={h2}>Anlage 2 – Unterauftragsverarbeiter</h2>
      <table className="mt-2 w-full border-collapse text-left">
        <thead>
          <tr className="border-b border-line">
            <th className="py-1.5 pr-3">Unternehmen</th>
            <th className="py-1.5 pr-3">Leistung</th>
            <th className="py-1.5">Ort</th>
          </tr>
        </thead>
        <tbody>
          <tr className="border-b border-line align-top">
            <td className="py-1.5 pr-3">Mittwald CM Service GmbH &amp; Co. KG, Königsberger Str. 4–6, 32339 Espelkamp</td>
            <td className="py-1.5 pr-3">Hosting (Server, Datenbank), Betrieb der Sprachmodelle (AI Hosting), E-Mail-Versand</td>
            <td className="py-1.5">Deutschland</td>
          </tr>
        </tbody>
      </table>

      <footer className="mt-10 border-t border-line pt-3 text-xs text-muted">
        {anbieter} · {OPERATOR.registergericht}, {OPERATOR.registernummer} · Geschäftsführer: {OPERATOR.geschaeftsfuehrer}
      </footer>
      <PrintButton />
    </main>
  );
}
