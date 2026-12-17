import Link from "next/link";
import { notFound } from "next/navigation";
import { Logo } from "@/components/Logo";
import { env } from "@/lib/env";
import { labelOf } from "@/lib/models";
import { BASISMODELLE, HILFSMODELLE, SICHERHEIT_STAND } from "@/lib/transparenz";

export const dynamic = "force-dynamic";
export const metadata = { title: "KI, Sicherheit und Datenschutz – Klatxt" };

/**
 * ENTWURF (AI-ACT-PRUEFUNG.md Abschnitt 4) – Rechtsaussagen erst nach Anwaltsfreigabe live.
 * In Produktion nur mit LEGAL_PAGES_LIVE=true erreichbar. Platzhalter in [eckigen Klammern]
 * werden nicht erfunden, sondern hervorgehoben.
 */
const ENTWURF = true;

/** Hebt [Platzhalter] im Text hervor. */
function T({ children }: { children: string }) {
  return (
    <>
      {children.split(/(\[[^\]]+\])/g).map((part, i) =>
        /^\[[^\]]+\]$/.test(part) ? (
          <mark key={i} className="rounded bg-wait-soft px-1 text-wait">
            {part}
          </mark>
        ) : (
          part
        ),
      )}
    </>
  );
}

const h2 = "mt-10 text-xl font-semibold";
const ul = "mt-3 flex list-disc flex-col gap-2 pl-5";
const table = "mt-3 w-full border-collapse text-left text-sm";
const th = "border-b border-line py-2 pr-3 font-semibold";
const td = "border-b border-line py-2 pr-3 align-top";

export default function SicherheitPage() {
  if (!env().LEGAL_PAGES_LIVE) notFound();

  return (
    <main className="mx-auto max-w-3xl px-4 py-8 leading-relaxed">
      <header className="flex items-center justify-between">
        <Link href="/" className="flex items-center gap-2 font-semibold">
          <Logo className="size-7" /> Klatxt
        </Link>
        <Link href="/" className="text-sm text-muted underline">
          Zum Chat
        </Link>
      </header>

      {ENTWURF && (
        <p role="note" className="mt-6 rounded-lg bg-wait-soft px-3 py-2 text-sm text-wait">
          Entwurf – noch nicht veröffentlicht. Hervorgehobene <mark className="rounded bg-bubble px-1">[Platzhalter]</mark> werden
          vor der Freigabe gefüllt; der Text geht vorher zum Anwalt.
        </p>
      )}

      <h1 className="mt-8 text-3xl font-semibold">KI, Sicherheit und Datenschutz bei Klatxt</h1>

      <h2 className={h2}>Du chattest mit einer KI</h2>
      <p className="mt-3">
        Klatxt ist ein KI-Chat. Alle Antworten erzeugt ein Sprachmodell, kein Mensch. KI kann sich irren, Fakten erfinden
        oder veraltet sein. Prüfe wichtige Aussagen, bevor du dich darauf verlässt. Klatxt ersetzt keine Rechts-, Steuer-
        oder medizinische Beratung.
      </p>

      <h2 className={h2}>Betrieben in Deutschland</h2>
      <ul className={ul}>
        <li>Die Sprachmodelle laufen bei mittwald in Rechenzentren in Deutschland.</li>
        <li>Deine Chats, Projekte, Dateien und dein Konto liegen auf Servern in Deutschland.</li>
        <li>
          <T>Anbieter ist die Studio Luy UG (haftungsbeschränkt), Norderreihe 21, 22767 Hamburg.</T>
        </li>
      </ul>

      <h2 className={h2}>Welche Modelle dahinterstehen</h2>
      <table className={table}>
        <thead>
          <tr>
            <th className={th}>Bei Klatxt</th>
            <th className={th}>Basismodell</th>
            <th className={th}>Hersteller</th>
          </tr>
        </thead>
        <tbody>
          {BASISMODELLE.map((m) => (
            <tr key={m.task}>
              <td className={td}>{labelOf(m.task)}</td>
              <td className={td}>{m.basis}</td>
              <td className={td}>{m.hersteller}</td>
            </tr>
          ))}
        </tbody>
      </table>
      <p className="mt-3 text-sm text-muted">
        Hilfsmodelle, die keine Antworten an dich schreiben:{" "}
        {HILFSMODELLE.map((h) => `${h.zweck}: ${h.basis} (${h.hersteller})`).join(" · ")}.
      </p>
      <p className="mt-3">Die Hersteller haben keinen Zugriff auf deine Daten. Die Modelle laufen ausschließlich bei mittwald.</p>

      <h2 className={h2}>Was mit deinen Daten passiert</h2>
      <ul className={ul}>
        <li>
          <strong>Kein Training:</strong>{" "}
          <T>Deine Chats werden nicht genutzt, um Modelle zu trainieren. Von mittwald schriftlich bestätigt am 15.11.2026.</T>
        </li>
        <li>
          <strong>Keine Inhalte in Protokollen:</strong> Unser KI-Gateway speichert nur Metadaten (Zeit, Modell, Verbrauch),
          nie den Text deiner Nachrichten.
        </li>
        <li>
          <strong>Kein Zwischenspeicher:</strong> Antworten werden nicht für andere Nutzer zwischengespeichert.
        </li>
        <li>
          <strong>Verschlüsselt übertragen:</strong> Verbindungen laufen ausschließlich über HTTPS (TLS). Datenbanken sind
          nicht aus dem Internet erreichbar.
        </li>
        <li>
          <strong>Speicherdauer:</strong> Du legst selbst fest, ob ein Chat bleibt, bis du ihn löschst, oder nach 7 bzw. 30
          Tagen ohne neue Nachricht automatisch gelöscht wird – für jeden Chat einzeln und als Voreinstellung unter „Konto
          &amp; Daten“. Im Vergessen-Modus wird gar nichts gespeichert.
        </li>
        <li>
          <strong>Gedächtnis nur auf Wunsch:</strong> Klatxt merkt sich nichts von selbst. Nur Einträge, die du unter
          „Konto &amp; Daten“ oder mit „Merken“ speicherst, gehen – wenn du das Gedächtnis einschaltest – in deine Chats
          mit. Du siehst, änderst und löschst sie jederzeit; im Vergessen-Modus bleibt das Gedächtnis außen vor.
        </li>
        <li>
          <strong>Dateien in Projekten:</strong> Von hochgeladenen Dateien speichern wir nur den ausgelesenen Text, nicht die
          Datei selbst.
        </li>
        <li>
          <strong>Löschen jederzeit:</strong> Einzelne Chats, Projekte oder dein ganzes Konto löschst du selbst. Unter „Konto
          &amp; Daten“ lädst du alle deine Daten herunter.
        </li>
        <li>
          <strong>Statistik nur mit deiner Einwilligung</strong> und nie mit Chat-Inhalten, keine Werbung, kein Verkauf von Daten.
        </li>
      </ul>

      <h2 className={h2}>Kennzeichnung nach EU AI Act</h2>
      <p className="mt-3">Klatxt erfüllt die Transparenzpflichten aus Art. 50 der EU-KI-Verordnung:</p>
      <ul className={ul}>
        <li>Du siehst bei jedem Chat, dass du mit einer KI sprichst.</li>
        <li>
          Antworten und Exporte sind maschinenlesbar als KI-erzeugt gekennzeichnet (IPTC „trainedAlgorithmicMedia“), ohne
          unsichtbare Zeichen im Text.
        </li>
        <li>Wenn du KI-Texte zu öffentlichen Themen veröffentlichst, kennzeichne sie bitte als „mit KI erstellt“.</li>
      </ul>

      <h2 className={h2}>Woran du KI-Inhalte erkennst</h2>
      <p className="mt-3">
        Was eine KI erzeugt, kennzeichnen wir für Menschen sichtbar und für Programme maschinenlesbar (Art. 50 EU-KI-Verordnung) –
        ohne unsichtbare Zeichen im Text.
      </p>
      <ul className={ul}>
        <li>Im Chat steht immer der Hinweis „Du chattest mit einer KI“.</li>
        <li>
          Jede Antwort und jeder Export kommt mit den Headern <code>X-AI-Generated: true</code> und{" "}
          <code>X-AI-Source-Type: trainedAlgorithmicMedia</code>. Im Antwort-Stream steht am Ende zusätzlich das Feld{" "}
          <code>kennzeichnung</code>.
        </li>
        <li>
          Über das KI-Gateway (für angebundene Apps) trägt jede Antwort, auch beim Streaming, das Feld{" "}
          <code>klatxt.ai_generated</code>.
        </li>
        <li>
          Im Datenexport (JSON) stehen bei jeder KI-Nachricht <code>ki_erzeugt: true</code> und <code>digital_source_type</code>; im
          Markdown-Export steht die Kennzeichnung im Kopf unter <code>ki_kennzeichnung</code>.
        </li>
      </ul>

      <h2 className={h2}>Was bei Klatxt nicht erlaubt ist</h2>
      <p className="mt-3">
        <T>
          Nutzung für Personalauswahl, Kreditentscheidungen oder Prüfungsbewertungen, Deepfakes realer Personen, Täuschung
          darüber, dass ein Text von einer KI stammt, Desinformation, Spam und rechtswidrige Inhalte. Mindestalter: 16
          Jahre.
        </T>{" "}
        Details in den{" "}
        <a className="underline" href="https://klatxt.de/agb">
          Nutzungsbedingungen
        </a>
        .
      </p>

      <h2 className={h2}>Dienste, die wir zusätzlich nutzen</h2>
      <table className={table}>
        <thead>
          <tr>
            <th className={th}>Dienst</th>
            <th className={th}>Zweck</th>
            <th className={th}>Sitz</th>
            <th className={th}>Chatinhalte?</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td className={td}>mittwald</td>
            <td className={td}>Hosting, KI-Modelle, E-Mail-Versand (Bestätigung, Passwort)</td>
            <td className={td}>Deutschland</td>
            <td className={td}>ja (verarbeitet, AV-Vertrag)</td>
          </tr>
          <tr>
            <td className={td}>Mollie</td>
            <td className={td}>
              Zahlung der Tarife
            </td>
            <td className={td}>Niederlande (Amsterdam)</td>
            <td className={td}>nein</td>
          </tr>
          <tr>
            <td className={td}>Matomo (selbst betrieben)</td>
            <td className={td}>Seitenaufrufe zählen – nur mit deiner Einwilligung</td>
            <td className={td}>Deutschland (bei mittwald)</td>
            <td className={td}>nein</td>
          </tr>
          <tr>
            <td className={td}>Fireball, Qwant</td>
            <td className={td}>Websuche – nur die Suchanfrage, über unseren eigenen Suchdienst</td>
            <td className={td}>Deutschland, Frankreich</td>
            <td className={td}>nein (nur die Suchanfrage)</td>
          </tr>
          <tr>
            <td className={td}>GitHub</td>
            <td className={td}>Nur wenn du ein Repository verbindest: Code einlesen</td>
            <td className={td}>USA</td>
            <td className={td}>nein</td>
          </tr>
          <tr>
            <td className={td}>ALTCHA (selbst gehostet)</td>
            <td className={td}>Schutz vor Bots</td>
            <td className={td}>– (läuft auf unserem Server)</td>
            <td className={td}>nein</td>
          </tr>
        </tbody>
      </table>

      <h2 className={h2}>Missbrauch melden und Kontakt</h2>
      <p className="mt-3">
        Kontaktstelle nach Digital Services Act für Nutzer und Behörden:{" "}
        <a className="underline" href="mailto:hello@klatxt.de">
          hello@klatxt.de
        </a>{" "}
        (Deutsch oder Englisch). Rechtswidrige Inhalte meldest du über unser{" "}
        <Link className="underline" href="/melden">
          Meldeformular
        </Link>
        , ohne Anmeldung. Wir prüfen jede Meldung innerhalb von 7 Tagen.
      </p>
      <p className="mt-2">
        Sicherheitslücke gefunden? Schreib an{" "}
        <a className="underline" href="mailto:hello@klatxt.de">
          hello@klatxt.de
        </a>
        . Wir antworten innerhalb von 72 Stunden.
      </p>

      <p className="mt-10 text-sm text-muted">
        <T>{`Stand: ${SICHERHEIT_STAND} · Letzte Prüfung nach AI Act: 15.11.2026`}</T>
      </p>
    </main>
  );
}
