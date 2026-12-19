import Link from "next/link";
import { Logo } from "@/components/Logo";
import { currentSubscription } from "@/lib/billing/service";
import { INTERVAL_LABEL, PLAN_LABEL } from "@/lib/billing/plans";
import { currentUser } from "@/lib/session";
import { CancelForm } from "./CancelForm";
import { CancelButton } from "./CancelButton";

export const dynamic = "force-dynamic";
export const metadata = { title: "Abo kündigen – Klatxt" };

const dateDe = (d: Date) => new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeZone: "Europe/Berlin" }).format(d);

/**
 * Bestätigungsseite der Kündigung (§ 312k Abs. 2 BGB). Angemeldet genügt ein Klick auf „Jetzt
 * kündigen“; ohne Anmeldung (Link „Verträge hier kündigen“ auf klatxt.de) das Formular.
 */
export default async function KuendigenPage() {
  const user = await currentUser();
  if (!user) {
    return (
      <main className="mx-auto flex max-w-xl flex-col gap-6 px-4 py-8">
        <header className="flex items-center justify-between">
          <a href="https://klatxt.de" className="flex items-center gap-2 font-semibold">
            <Logo className="size-7" /> Klatxt
          </a>
          <Link href="/login?next=/tarife/kuendigen" className="text-sm text-muted underline">
            Anmelden
          </Link>
        </header>
        <h1 className="text-2xl font-semibold">Verträge hier kündigen</h1>
        <p className="text-sm text-muted">
          Hier kündigst du deinen bezahlten Klatxt-Tarif – ohne Anmeldung. Nach dem Absenden siehst du deine Angaben mit Datum und
          Uhrzeit des Eingangs und bekommst eine Bestätigung per Mail. Ein laufendes Abo endet, sobald du den Link in der Mail
          bestätigst.
        </p>
        <CancelForm />
      </main>
    );
  }
  const sub = await currentSubscription(user.id);

  return (
    <main className="mx-auto flex max-w-xl flex-col gap-6 px-4 py-8">
      <header className="flex items-center justify-between">
        <Link href="/" className="flex items-center gap-2 font-semibold">
          <Logo className="size-7" /> Klatxt
        </Link>
        <Link href="/tarife" className="text-sm text-muted underline">
          Zurück
        </Link>
      </header>
      <h1 className="text-2xl font-semibold">Abo kündigen</h1>
      {sub && sub.status === "active" ? (
        <section className="rounded-2xl border border-line bg-bubble p-5 text-sm">
          <dl className="grid grid-cols-[9rem_1fr] gap-y-1">
            <dt className="text-muted">Vertrag</dt>
            <dd>
              {PLAN_LABEL[sub.plan]}, {INTERVAL_LABEL[sub.interval]}
            </dd>
            <dt className="text-muted">Konto</dt>
            <dd>{user.email}</dd>
            <dt className="text-muted">Kündigung zum</dt>
            <dd>{sub.periodEnd ? dateDe(sub.periodEnd) : "Ende des Zeitraums"} (Ende des bezahlten Zeitraums)</dd>
          </dl>
          <p className="mt-3 text-muted">
            Bis dahin nutzt du alles weiter. Danach geht es mit Klatxt Free weiter, es wird nichts mehr abgebucht. Deine Chats,
            Projekte und dein Gedächtnis bleiben erhalten. Die Bestätigung bekommst du per Mail.
          </p>
          <CancelButton />
        </section>
      ) : (
        <p className="text-sm text-muted">Du hast kein laufendes Abo{sub?.status === "canceled" ? " – es ist bereits gekündigt" : ""}.</p>
      )}
    </main>
  );
}
