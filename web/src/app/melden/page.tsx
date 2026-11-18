import Link from "next/link";
import { Logo } from "@/components/Logo";
import { DSA_FRIST, DSA_INBOX } from "@/lib/dsa-rules";
import { ReportForm } from "./ReportForm";

export const metadata = { title: "Inhalt melden – Klatxt" };

/** Meldeweg nach Art. 16 DSA (R1) – ohne Anmeldung, immer erreichbar. */
export default function MeldenPage() {
  return (
    <main className="mx-auto flex max-w-xl flex-col gap-6 px-4 py-8">
      <header className="flex items-center justify-between">
        <a href="https://klatxt.de" className="flex items-center gap-2 font-semibold">
          <Logo className="size-7" /> Klatxt
        </a>
        <Link href="/" className="text-sm text-muted underline">
          Zum Chat
        </Link>
      </header>
      <h1 className="text-2xl font-semibold">Inhalt melden</h1>
      <p className="text-sm text-muted">
        Hier meldest du Inhalte bei Klatxt, die du für rechtswidrig hältst oder die gegen unsere Nutzungsbedingungen verstoßen
        (Art. 16 Digital Services Act). Eine Anmeldung brauchst du nicht. Wir prüfen jede Meldung innerhalb von {DSA_FRIST}, sorgfältig
        und unvoreingenommen, und teilen dir unsere Entscheidung mit Begründung mit. Du kannst auch direkt an{" "}
        <a className="underline" href={`mailto:${DSA_INBOX}`}>
          {DSA_INBOX}
        </a>{" "}
        schreiben, auf Deutsch oder Englisch.
      </p>
      <ReportForm />
      <p className="text-xs text-muted">
        Deine Angaben nutzen wir nur, um die Meldung zu bearbeiten und dir zu antworten.{" "}
        <a className="underline" href="https://klatxt.de/datenschutz">
          Datenschutz
        </a>
      </p>
    </main>
  );
}
