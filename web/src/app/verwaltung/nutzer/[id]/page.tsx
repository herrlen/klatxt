import Link from "next/link";
import { notFound } from "next/navigation";
import { AppShell } from "@/components/AppShell";
import { requireAdmin, userDetail } from "@/lib/admin";
import { INTERVAL_LABEL, TIER_LABEL } from "@/lib/billing/plans";
import { loadShell } from "@/lib/shell";
import { UserActions } from "./UserActions";

export const dynamic = "force-dynamic";
export const metadata = { title: "Konto – Verwaltung – Klatxt", robots: { index: false } };

const fmt = new Intl.NumberFormat("de-DE");
const dateTime = new Intl.DateTimeFormat("de-DE", { dateStyle: "medium", timeStyle: "short", timeZone: "Europe/Berlin" });

const ACTION_LABEL: Record<string, string> = {
  ban: "Gesperrt",
  unban: "Entsperrt",
  verify_mail: "Bestätigungsmail verschickt",
  password_link: "Passwort-Link verschickt",
  tier: "Tarif gesetzt",
};

type Props = { params: Promise<{ id: string }> };

export default async function NutzerPage({ params }: Props) {
  await requireAdmin();
  const { id } = await params;
  const [shell, d] = await Promise.all([loadShell(), userDetail(id)]);
  if (!d) notFound();
  const { user: u } = d;
  const sub = d.subscription && d.subscription.periodEnd && d.subscription.periodEnd > new Date() ? d.subscription : null;

  const row = (label: string, value: React.ReactNode) => (
    <>
      <dt className="text-muted">{label}</dt>
      <dd>{value}</dd>
    </>
  );

  return (
    <AppShell user={shell.user} conversations={shell.conversations} projects={shell.projects} legalLive={shell.legalLive}>
      <main className="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-8">
        <Link href="/verwaltung" className="text-sm underline">
          ← Verwaltung
        </Link>
        <div>
          <h1 className="text-2xl font-semibold break-all">{u.email}</h1>
          <p className="text-muted">{u.name}</p>
        </div>

        {u.bannedAt && (
          <p role="status" className="rounded-xl bg-warn-soft px-4 py-3 text-warn">
            Gesperrt seit {dateTime.format(u.bannedAt)}
            {u.bannedReason ? ` – ${u.bannedReason}` : ""}
          </p>
        )}

        <section className="rounded-2xl border border-line bg-bubble p-5">
          <h2 className="font-semibold">Konto</h2>
          <dl className="mt-3 grid grid-cols-[10rem_1fr] gap-y-1 text-sm">
            {row("Angemeldet seit", dateTime.format(u.createdAt))}
            {row("E-Mail bestätigt", u.emailVerified ? "ja" : "nein")}
            {row("Passwort", d.hasPassword ? "gesetzt" : "keins (Konto über eine App entstanden)")}
            {row("Nutzungsbedingungen", u.termsAcceptedAt ? `zugestimmt am ${dateTime.format(u.termsAcceptedAt)} (Fassung ${u.termsVersion})` : "–")}
            {row("Zuletzt aktiv", d.sessions.last ? dateTime.format(d.sessions.last) : "–")}
            {row("Offene Anmeldungen", fmt.format(d.sessions.open))}
            {row(
              "Verbundene Apps",
              d.apps.length === 0
                ? "keine"
                : d.apps.map((a) => `${a.app}${a.createdByApp ? " (dort entstanden)" : ""}, zuletzt ${dateTime.format(a.lastSeenAt)}`).join(" · "),
            )}
            {row("Unterhaltungen", `${fmt.format(d.counts.conversations)} (Inhalte nicht einsehbar)`)}
            {row("Projekte", fmt.format(d.counts.projects))}
          </dl>
        </section>

        <section className="rounded-2xl border border-line bg-bubble p-5">
          <h2 className="font-semibold">Tarif &amp; Verbrauch</h2>
          <dl className="mt-3 grid grid-cols-[10rem_1fr] gap-y-1 text-sm">
            {row(
              "Abo",
              sub
                ? `${TIER_LABEL[sub.plan] ?? sub.plan}, ${INTERVAL_LABEL[sub.interval]} – ${sub.status === "canceled" ? "gekündigt zum" : "bezahlt bis"} ${dateTime.format(sub.periodEnd!)}${sub.nextPlan ? `, danach ${TIER_LABEL[sub.nextPlan]}` : ""}`
                : "keins",
            )}
            {row("Tarif im KI-Dienst", d.quota ? (d.quota.tier === "gesperrt" ? "gesperrt" : (TIER_LABEL[d.quota.tier ?? ""] ?? d.quota.tier ?? "–")) : "nicht erreichbar")}
            {d.quota &&
              d.quota.budget !== null &&
              row("Verbrauch", `${fmt.format(Math.round(d.quota.used))} von ${fmt.format(d.quota.budget)} Credits in diesem Zeitraum`)}
          </dl>
        </section>

        {d.isAdmin ? (
          <p className="text-sm text-muted">Das ist ein Verwaltungskonto – Sperren und Tarif lassen sich hier nicht ändern.</p>
        ) : (
          <UserActions
            id={u.id}
            banned={!!u.bannedAt}
            verified={u.emailVerified}
            hasSubscription={!!sub}
            tier={d.quota?.tier ?? null}
          />
        )}

        <section className="rounded-2xl border border-line bg-bubble p-5">
          <h2 className="font-semibold">Verlauf in der Verwaltung</h2>
          {d.log.length === 0 ? (
            <p className="mt-2 text-sm text-muted">Noch nichts.</p>
          ) : (
            <ul className="mt-2 flex flex-col gap-1 text-sm">
              {d.log.map((l) => (
                <li key={l.id}>
                  <span className="text-muted">{dateTime.format(l.createdAt)}</span> · {ACTION_LABEL[l.action] ?? l.action}
                  {l.detail ? ` – ${l.detail}` : ""}
                </li>
              ))}
            </ul>
          )}
        </section>
      </main>
    </AppShell>
  );
}
