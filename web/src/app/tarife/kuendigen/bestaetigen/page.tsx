import { Logo } from "@/components/Logo";
import { pendingCancellation } from "@/lib/billing/cancellation";
import { ConfirmButton } from "./ConfirmButton";

export const dynamic = "force-dynamic";
export const metadata = { title: "Kündigung bestätigen – Klatxt", referrer: "no-referrer" };

const stamp = (d: Date) => new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeStyle: "short", timeZone: "Europe/Berlin" }).format(d);

/**
 * Ziel des Links aus der Eingangsmail. Der Aufruf allein kündigt nichts (Mailprogramme öffnen Links
 * zur Vorschau), erst der Knopf.
 */
export default async function BestaetigenPage({ searchParams }: { searchParams: Promise<{ token?: string }> }) {
  const { token = "" } = await searchParams;
  const pending = await pendingCancellation(token);
  return (
    <main className="mx-auto flex max-w-xl flex-col gap-6 px-4 py-8">
      <header className="flex items-center justify-between">
        <a href="https://klatxt.de" className="flex items-center gap-2 font-semibold">
          <Logo className="size-7" /> Klatxt
        </a>
      </header>
      <h1 className="text-2xl font-semibold">Kündigung bestätigen</h1>
      {pending ? (
        <section className="rounded-2xl border border-line bg-bubble p-5 text-sm">
          <p>
            Mit dem Knopf beendest du dein Klatxt-Abo zum nächstmöglichen Zeitpunkt. Bis dahin kannst du alles weiter nutzen; danach geht
            es mit Klatxt Free weiter und es wird nichts mehr abgebucht.
          </p>
          <p className="mt-2 text-muted">Der Link gilt bis {stamp(pending.confirmBy)} Uhr.</p>
          <ConfirmButton token={token} />
        </section>
      ) : (
        <p role="alert" className="rounded-lg bg-warn-soft px-3 py-2 text-sm text-warn">
          Der Link ist abgelaufen oder wurde schon benutzt. Deine Kündigung ist trotzdem bei uns eingegangen; wir prüfen sie von Hand und
          melden uns. Fragen: hello@klatxt.de
        </p>
      )}
    </main>
  );
}
