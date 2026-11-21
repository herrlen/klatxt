"use client";

import { useState } from "react";
import { amount, CARDS, euro, INTERVAL_LABEL, PLAN_LABEL, PLANS, PRICES, VOLUME, WORDS_PER_TOKEN, type Interval, type Plan } from "@/lib/billing/plans";

const POPULAR: Plan = "pro";

/** Laufendes Abo: dann zeigen die Karten „Wechseln“ statt „Buchen“ (Zahlweise bleibt die des Abos). */
export type ActiveSub = { plan: Plan; interval: Interval; nextPlan: Plan | null; periodEnd: string };

type Preview =
  | { kind: "upgrade"; to: Plan; amountCents: number; until: string; newPriceCents: number }
  | { kind: "downgrade"; to: Plan; at: string; newPriceCents: number };

const dateDe = (iso: string) => new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeZone: "Europe/Berlin" }).format(new Date(iso));
const short = (p: Plan) => PLAN_LABEL[p].replace("Klatxt ", "");

/** Tarifkarten (Free, Pro, Max, Business): ohne Abo buchen, mit Abo wechseln (hoch sofort anteilig, runter zum Zeitraumende). */
export function PlanPicker({ enabled, current, sub = null }: { enabled: boolean; current: string | null; sub?: ActiveSub | null }) {
  const [interval, setInterval] = useState<Interval>(sub?.interval ?? "month");
  const [chosen, setChosen] = useState<Plan | null>(null);
  const [preview, setPreview] = useState<Preview | null>(null);
  const [sofort, setSofort] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState<string | null>(null);
  const currentPlan = sub?.plan ?? current;

  async function change(plan: Plan, opts: { preview?: boolean; sofortBeginn?: boolean } = {}) {
    setBusy(true);
    setError(null);
    const res = await fetch("/api/billing/change", {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ plan, ...opts }),
    });
    const b = (await res.json().catch(() => ({}))) as Record<string, unknown> & { error?: { message?: string } };
    setBusy(false);
    if (!res.ok) {
      setError(b.error?.message ?? "Der Wechsel hat nicht geklappt.");
      return null;
    }
    return b;
  }

  async function choose(p: Plan) {
    setChosen(p);
    setError(null);
    setSofort(false);
    if (!sub) return;
    setPreview(null);
    const b = await change(p, { preview: true });
    if (b) setPreview(b as unknown as Preview);
  }

  async function confirmChange() {
    if (!chosen || !preview) return;
    const b = await change(chosen, { sofortBeginn: preview.kind === "upgrade" ? sofort : undefined });
    if (!b) return;
    setDone(
      b.kind === "downgrade"
        ? `Vorgemerkt: Ab dem ${dateDe(preview.kind === "downgrade" ? preview.at : sub!.periodEnd)} gilt ${PLAN_LABEL[chosen]}.`
        : b.status === "done"
          ? `Gewechselt: Du nutzt jetzt ${PLAN_LABEL[chosen]}.`
          : `Der Aufpreis ist unterwegs. Sobald die Zahlung bestätigt ist, gilt ${PLAN_LABEL[chosen]} – bei Lastschrift kann das einige Tage dauern.`,
    );
    window.setTimeout(() => window.location.reload(), 1800);
  }

  async function undo() {
    if (!sub) return;
    if (await change(sub.plan)) window.location.reload();
  }

  async function order() {
    if (!chosen) return;
    setBusy(true);
    setError(null);
    const res = await fetch("/api/billing/checkout", {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ plan: chosen, interval, sofortBeginn: sofort }),
    });
    const b = (await res.json().catch(() => ({}))) as { checkoutUrl?: string; error?: { message?: string } };
    if (res.ok && b.checkoutUrl) {
      window.location.href = b.checkoutUrl;
      return;
    }
    setBusy(false);
    setError(b.error?.message ?? "Die Buchung konnte nicht gestartet werden.");
  }

  const max = VOLUME.business;
  const Volume = ({ tier }: { tier: "free" | Plan }) => (
    <div className="mt-5 rounded-xl bg-panel px-4 py-3">
      <p className="text-sm">
        <strong>{amount(VOLUME[tier])} Tokens</strong> / Monat
      </p>
      <p className="text-xs text-muted">≈ {amount(Math.round(VOLUME[tier] * WORDS_PER_TOKEN))} Wörter</p>
      <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-line" aria-hidden>
        <div className="h-full rounded-full bg-brand" style={{ width: `${Math.max(1.5, (VOLUME[tier] / max) * 100)}%` }} />
      </div>
    </div>
  );
  const Features = ({ list }: { list: string[] }) => (
    <ul className="mt-5 flex flex-1 flex-col gap-2 text-sm">
      {list.map((f) => (
        <li key={f} className="flex gap-2">
          <span className="font-bold text-brand" aria-hidden>
            ✓
          </span>
          {f}
        </li>
      ))}
    </ul>
  );
  const per = interval === "month" ? "Monat" : "Jahr";

  return (
    <section className="flex flex-col gap-6">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h2 className="text-xl font-semibold sm:text-2xl">
            {sub ? "Tarif wechseln" : "Kostenlos anfangen. Bezahlen, wenn du mehr brauchst."}
          </h2>
          <p className="mt-1 text-sm text-muted">
            {sub
              ? "Größer geht sofort – du zahlst nur die Differenz bis zum Ende des Zeitraums. Kleiner gilt ab dem nächsten Zeitraum."
              : `${interval === "month" ? "Monatlich kündbar." : "Jährlich zahlen, zwei Monate sparen."} Ungenutzte Tokens verfallen am Monatsende.`}
          </p>
        </div>
        {!sub && (
        <div className="flex rounded-xl bg-panel p-0.5 text-sm" role="group" aria-label="Zahlweise">
          {(["month", "year"] as const).map((i) => (
            <button
              key={i}
              type="button"
              aria-pressed={interval === i}
              onClick={() => setInterval(i)}
              className={`rounded-lg px-3 py-1 ${interval === i ? "bg-bubble font-medium shadow-sm" : "text-muted"}`}
            >
              {INTERVAL_LABEL[i]}
              {i === "year" && <span className="ml-1 text-xs text-go">2 Monate gratis</span>}
            </button>
          ))}
        </div>
        )}
      </div>

      {sub?.nextPlan && (
        <p role="status" className="flex flex-wrap items-center gap-3 rounded-lg bg-wait-soft px-3 py-2 text-sm text-wait">
          Wechsel zu {PLAN_LABEL[sub.nextPlan]} zum {dateDe(sub.periodEnd)} vorgemerkt.
          <button type="button" disabled={busy} onClick={() => void undo()} className="font-semibold underline">
            Zurücknehmen
          </button>
        </p>
      )}

      <div className="grid gap-5 pt-3 sm:grid-cols-2 xl:grid-cols-4">
        <div className="flex flex-col rounded-2xl border border-line bg-bubble p-6">
          <h3 className="text-lg font-semibold">Free</h3>
          <p className="mt-2 min-h-10 text-sm text-muted">{CARDS.free.tagline}</p>
          <p className="mt-4 text-3xl font-semibold">
            0 € <span className="text-sm font-normal text-muted">/ {per}</span>
          </p>
          <Volume tier="free" />
          <Features list={CARDS.free.features} />
          {sub ? (
            <a href="/tarife/kuendigen" className="mt-6 rounded-xl border border-line px-4 py-2 text-center text-sm font-medium hover:border-brand">
              Abo kündigen
            </a>
          ) : (
            <p className="mt-6 rounded-xl border border-line px-4 py-2 text-center text-sm font-medium text-muted">
              {current === "free" || current === null ? "Dein aktueller Tarif" : "Immer kostenlos"}
            </p>
          )}
        </div>
        {PLANS.map((p) => {
          const popular = p === POPULAR;
          const active = chosen === p;
          return (
            <div
              key={p}
              className={`relative flex flex-col rounded-2xl border bg-bubble p-6 ${
                active ? "border-brand ring-2 ring-brand/30" : popular ? "border-2 border-brand" : "border-line"
              }`}
            >
              {popular && (
                <span className="absolute -top-3 left-6 rounded-full bg-brand px-3 py-0.5 text-xs font-semibold text-brand-fg">
                  Am beliebtesten
                </span>
              )}
              <h3 className="text-lg font-semibold">{PLAN_LABEL[p].replace("Klatxt ", "")}</h3>
              <p className="mt-2 min-h-10 text-sm text-muted">{CARDS[p].tagline}</p>
              <p className="mt-4 text-3xl font-semibold">
                {euro(PRICES[p][interval])} <span className="text-sm font-normal text-muted">/ {per}</span>
              </p>
              <Volume tier={p} />
              <Features list={CARDS[p].features} />
              <button
                type="button"
                disabled={!enabled || currentPlan === p || busy}
                onClick={() => void choose(p)}
                aria-pressed={active}
                className={`mt-6 rounded-xl px-4 py-2 font-semibold disabled:opacity-50 ${
                  popular || active ? "bg-brand text-brand-fg" : "border border-line hover:border-brand"
                }`}
              >
                {currentPlan === p ? "Dein aktueller Tarif" : sub ? `Zu ${short(p)} wechseln` : `${short(p)} wählen`}
              </button>
            </div>
          );
        })}
      </div>

      <p className="text-xs text-muted">
        Alle Preise inkl. 19 % MwSt. Die Wortangaben sind Richtwerte für deutschen Text. „Klatxt Pro“ verbraucht das Dreifache.
      </p>

      {!enabled && <p className="text-sm text-muted">{sub ? "Wechseln" : "Buchen"} ist bald möglich.</p>}

      {sub && enabled && chosen && (
        <div className="rounded-2xl border border-line bg-bubble p-5 text-sm" aria-live="polite">
          {done ? (
            <p role="status" className="rounded-lg bg-go-soft px-3 py-2 text-go">{done}</p>
          ) : !preview ? (
            error ? (
              <p role="alert" className="rounded-lg bg-warn-soft px-3 py-2 text-warn">{error}</p>
            ) : (
              <p className="text-muted">Einen Moment …</p>
            )
          ) : preview.kind === "upgrade" ? (
            <>
              <p>
                <strong>Jetzt {euro(preview.amountCents)}</strong> (anteilig bis {dateDe(preview.until)}), danach{" "}
                {euro(preview.newPriceCents)} {sub.interval === "month" ? "pro Monat" : "pro Jahr"} inkl. 19 % USt.{" "}
                {PLAN_LABEL[preview.to]} gilt, sobald der Aufpreis bezahlt ist. Abgebucht wird über dein hinterlegtes Zahlungsmittel.
              </p>
              <label className="mt-3 flex items-start gap-2">
                <input type="checkbox" checked={sofort} onChange={(e) => setSofort(e.target.checked)} className="mt-0.5 size-4" />
                <span>
                  Ich verlange ausdrücklich, dass der neue Tarif sofort beginnt. Mir ist bekannt, dass ich bei einem Widerruf innerhalb
                  von 14 Tagen einen anteiligen Betrag für die bis dahin erbrachte Leistung zahle.{" "}
                  <a className="underline" href="https://klatxt.de/agb#widerruf" target="_blank" rel="noopener noreferrer">
                    Widerrufsbelehrung
                  </a>
                  ,{" "}
                  <a className="underline" href="https://klatxt.de/agb" target="_blank" rel="noopener noreferrer">
                    AGB
                  </a>
                </span>
              </label>
              {error && <p role="alert" className="mt-3 rounded-lg bg-warn-soft px-3 py-2 text-warn">{error}</p>}
              <button
                type="button"
                disabled={!sofort || busy}
                onClick={() => void confirmChange()}
                className="mt-4 rounded-xl bg-brand px-4 py-2 font-semibold text-brand-fg disabled:opacity-40"
              >
                {busy ? "Einen Moment …" : `Zahlungspflichtig zu ${short(preview.to)} wechseln`}
              </button>
            </>
          ) : (
            <>
              <p>
                Bis zum {dateDe(preview.at)} nutzt du weiter {PLAN_LABEL[sub.plan]}. Danach gilt <strong>{PLAN_LABEL[preview.to]}</strong>{" "}
                für {euro(preview.newPriceCents)} {sub.interval === "month" ? "pro Monat" : "pro Jahr"}. Bis dahin kannst du den Wechsel
                zurücknehmen.
              </p>
              {error && <p role="alert" className="mt-3 rounded-lg bg-warn-soft px-3 py-2 text-warn">{error}</p>}
              <button
                type="button"
                disabled={busy}
                onClick={() => void confirmChange()}
                className="mt-4 rounded-xl bg-brand px-4 py-2 font-semibold text-brand-fg disabled:opacity-40"
              >
                Wechsel zum {dateDe(preview.at)} vormerken
              </button>
            </>
          )}
        </div>
      )}

      {!sub && enabled && chosen && (
        <div className="rounded-2xl border border-line bg-bubble p-5 text-sm">
          <p>
            <strong>{PLAN_LABEL[chosen]}</strong>, {INTERVAL_LABEL[interval]}: {euro(PRICES[chosen][interval])}{" "}
            {interval === "month" ? "pro Monat" : "pro Jahr"} inkl. 19 % USt. Verlängert sich automatisch; jederzeit zum Ende des
            Zeitraums kündbar.
          </p>
          <label className="mt-3 flex items-start gap-2">
            <input type="checkbox" checked={sofort} onChange={(e) => setSofort(e.target.checked)} className="mt-0.5 size-4" />
            <span>
              Ich verlange ausdrücklich, dass Klatxt sofort mit der Leistung beginnt. Mir ist bekannt, dass ich bei einem Widerruf
              innerhalb von 14 Tagen einen anteiligen Betrag für die bis dahin erbrachte Leistung zahle.{" "}
              <a className="underline" href="https://klatxt.de/agb#widerruf" target="_blank" rel="noopener noreferrer">
                Widerrufsbelehrung
              </a>
              ,{" "}
              <a className="underline" href="https://klatxt.de/agb" target="_blank" rel="noopener noreferrer">
                AGB
              </a>
            </span>
          </label>
          {error && (
            <p role="alert" className="mt-3 rounded-lg bg-warn-soft px-3 py-2 text-warn">
              {error}
            </p>
          )}
          <button
            type="button"
            disabled={!sofort || busy}
            onClick={() => void order()}
            className="mt-4 rounded-xl bg-brand px-4 py-2 font-semibold text-brand-fg disabled:opacity-40"
          >
            {busy ? "Weiter zu Mollie …" : "Zahlungspflichtig bestellen"}
          </button>
          <p className="mt-2 text-xs text-muted">Bezahlt wird sicher über Mollie (Amsterdam). Klatxt sieht keine Karten- oder Kontodaten.</p>
        </div>
      )}
    </section>
  );
}
