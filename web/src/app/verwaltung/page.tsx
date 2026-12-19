import Link from "next/link";
import { AppShell } from "@/components/AppShell";
import { listUsers, overview, requireAdmin } from "@/lib/admin";
import { PAGE_SIZE, pageOf } from "@/lib/admin-rules";
import { cancellationStatus } from "@/lib/billing/cancellation-rules";
import { INTERVAL_LABEL, TIER_LABEL } from "@/lib/billing/plans";
import { loadShell } from "@/lib/shell";

export const dynamic = "force-dynamic";
export const metadata = { title: "Verwaltung – Klatxt", robots: { index: false } };

const fmt = new Intl.NumberFormat("de-DE");
const date = new Intl.DateTimeFormat("de-DE", { dateStyle: "medium", timeZone: "Europe/Berlin" });
const dateTime = new Intl.DateTimeFormat("de-DE", { dateStyle: "short", timeStyle: "short", timeZone: "Europe/Berlin" });

type Props = { searchParams: Promise<{ q?: string; seite?: string }> };

export default async function VerwaltungPage({ searchParams }: Props) {
  await requireAdmin();
  const sp = await searchParams;
  const q = (sp.q ?? "").slice(0, 100);
  const page = pageOf(sp.seite);
  const [shell, stats, list] = await Promise.all([loadShell(), overview(), listUsers(q, page)]);
  const now = new Date();
  const pages = Math.max(1, Math.ceil(list.total / PAGE_SIZE));
  const maxDay = Math.max(1, ...stats.days.map((d) => d.n));
  const link = (p: number) => `/verwaltung?${new URLSearchParams({ ...(q ? { q } : {}), ...(p > 1 ? { seite: String(p) } : {}) })}`;

  const tile = (label: string, value: number, hint?: string) => (
    <div className="rounded-xl border border-line bg-bubble p-4">
      <div className="text-sm text-muted">{label}</div>
      <div className="mt-1 text-2xl font-semibold tabular-nums">{fmt.format(value)}</div>
      {hint && <div className="mt-1 text-xs text-muted">{hint}</div>}
    </div>
  );

  return (
    <AppShell user={shell.user} conversations={shell.conversations} projects={shell.projects} legalLive={shell.legalLive}>
      <main className="mx-auto flex max-w-5xl flex-col gap-8 px-4 py-8">
        <div>
          <h1 className="text-2xl font-semibold">Verwaltung</h1>
          <p className="mt-1 text-sm text-muted">
            Konten, Anmeldungen und Abos. Unterhaltungen, Dateien und Gedächtnis der Nutzer sind hier bewusst nicht einsehbar.
          </p>
        </div>

        <section aria-labelledby="ueberblick" className="flex flex-col gap-3">
          <h2 id="ueberblick" className="font-semibold">Überblick</h2>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
            {tile("Konten", stats.users.total, `${fmt.format(stats.users.verified)} bestätigt`)}
            {tile("Neu heute", stats.users.day, `${fmt.format(stats.users.week)} in 7 Tagen · ${fmt.format(stats.users.month)} in 30`)}
            {tile("Aktiv (7 Tage)", stats.active7, "mit Anmeldung im Browser")}
            {tile("Gesperrt", stats.users.banned, `${fmt.format(stats.viaApp)} Konten über emuchat entstanden`)}
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div className="rounded-xl border border-line bg-bubble p-4">
              <h3 className="text-sm text-muted">Anmeldungen der letzten 14 Tage</h3>
              {stats.days.length === 0 ? (
                <p className="mt-2 text-sm text-muted">Keine.</p>
              ) : (
                <ul className="mt-2 flex flex-col gap-1 text-sm">
                  {stats.days.map((d) => (
                    <li key={d.day} className="grid grid-cols-[6rem_1fr_2.5rem] items-center gap-2">
                      <span className="text-muted">{date.format(new Date(`${d.day}T12:00:00Z`))}</span>
                      <span className="h-2 rounded bg-brand" style={{ width: `${Math.max(4, (d.n / maxDay) * 100)}%` }} aria-hidden />
                      <span className="text-right tabular-nums">{d.n}</span>
                    </li>
                  ))}
                </ul>
              )}
            </div>
            <div className="rounded-xl border border-line bg-bubble p-4">
              <h3 className="text-sm text-muted">Laufende Abos</h3>
              {stats.subs.length === 0 ? (
                <p className="mt-2 text-sm text-muted">Keine.</p>
              ) : (
                <ul className="mt-2 flex flex-col gap-1 text-sm">
                  {stats.subs.map((s) => (
                    <li key={`${s.plan}-${s.interval}`} className="flex justify-between">
                      <span>
                        {TIER_LABEL[s.plan] ?? s.plan}, {INTERVAL_LABEL[s.interval]}
                      </span>
                      <span className="tabular-nums">{s.n}</span>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          </div>
        </section>

        <section aria-labelledby="nutzer" className="flex flex-col gap-3">
          <div className="flex flex-wrap items-end justify-between gap-3">
            <h2 id="nutzer" className="font-semibold">
              Nutzer <span className="font-normal text-muted">({fmt.format(list.total)}{q ? " Treffer" : ""})</span>
            </h2>
            <form className="flex gap-2" action="/verwaltung">
              <label htmlFor="q" className="sr-only">
                Nach E-Mail oder Name suchen
              </label>
              <input
                id="q"
                name="q"
                defaultValue={q}
                placeholder="E-Mail oder Name"
                className="w-64 rounded-lg border border-line bg-bg px-3 py-1.5 text-sm"
              />
              <button className="rounded-lg border border-line px-3 py-1.5 text-sm">Suchen</button>
            </form>
          </div>

          <div className="overflow-x-auto rounded-xl border border-line">
            <table className="w-full text-left text-sm">
              <thead className="bg-bubble text-muted">
                <tr>
                  <th className="px-3 py-2 font-normal">Konto</th>
                  <th className="px-3 py-2 font-normal">Angemeldet seit</th>
                  <th className="px-3 py-2 font-normal">Zuletzt aktiv</th>
                  <th className="px-3 py-2 font-normal">Abo</th>
                  <th className="px-3 py-2 font-normal">Status</th>
                </tr>
              </thead>
              <tbody>
                {list.rows.map((u) => (
                  <tr key={u.id} className="border-t border-line">
                    <td className="px-3 py-2">
                      <Link href={`/verwaltung/nutzer/${u.id}`} className="underline">
                        {u.email}
                      </Link>
                      <div className="text-xs text-muted">{u.name}</div>
                    </td>
                    <td className="px-3 py-2 whitespace-nowrap">{date.format(u.createdAt)}</td>
                    <td className="px-3 py-2 whitespace-nowrap">{u.lastSeen ? dateTime.format(u.lastSeen) : "–"}</td>
                    <td className="px-3 py-2">{u.plan ? (TIER_LABEL[u.plan] ?? u.plan) : "–"}</td>
                    <td className="px-3 py-2">
                      {u.bannedAt ? (
                        <span className="rounded bg-warn-soft px-1.5 py-0.5 text-warn">gesperrt</span>
                      ) : u.emailVerified ? (
                        "aktiv"
                      ) : (
                        <span className="text-muted">unbestätigt</span>
                      )}
                    </td>
                  </tr>
                ))}
                {list.rows.length === 0 && (
                  <tr>
                    <td colSpan={5} className="px-3 py-6 text-center text-muted">
                      Keine Konten gefunden.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
          {pages > 1 && (
            <nav className="flex items-center justify-between text-sm" aria-label="Seiten">
              {page > 1 ? <Link href={link(page - 1)} className="underline">← Zurück</Link> : <span />}
              <span className="text-muted">
                Seite {page} von {pages}
              </span>
              {page < pages ? <Link href={link(page + 1)} className="underline">Weiter →</Link> : <span />}
            </nav>
          )}
        </section>

        <section aria-labelledby="kuendigungen" className="flex flex-col gap-3">
          <h2 id="kuendigungen" className="font-semibold">Kündigungen über das Formular</h2>
          <p className="text-sm text-muted">
            Die letzten zehn. Meldungen über /melden landen nur als Mail im DSA-Postfach und erscheinen hier nicht.
          </p>
          {stats.cancellations.length === 0 ? (
            <p className="text-sm text-muted">Keine.</p>
          ) : (
            <ul className="flex flex-col gap-2 text-sm">
              {stats.cancellations.map((c) => (
                <li key={c.id} className="rounded-xl border border-line bg-bubble p-3">
                  <div className="flex flex-wrap justify-between gap-2">
                    <span>
                      {c.email} · {c.contract}
                    </span>
                    <span className="text-muted">{dateTime.format(c.receivedAt)}</span>
                  </div>
                  <div className="mt-1 text-xs text-muted">
                    {c.kind === "extraordinary" ? "außerordentlich" : "ordentlich"} ·{" "}
                    {
                      {
                        gekuendigt: "automatisch gekündigt",
                        bestaetigen: `wartet auf Bestätigung bis ${dateTime.format(c.confirmBy!)}`,
                        pruefen: c.result === "bestaetigen" ? "nicht bestätigt – von Hand prüfen" : "von Hand prüfen",
                      }[cancellationStatus(c, now)]
                    }
                    {c.userId && (
                      <>
                        {" · "}
                        <Link href={`/verwaltung/nutzer/${c.userId}`} className="underline">
                          Konto
                        </Link>
                      </>
                    )}
                  </div>
                </li>
              ))}
            </ul>
          )}
        </section>
      </main>
    </AppShell>
  );
}
