"use client";

import { useState } from "react";
import { amount, CARDS, euro, INTERVAL_LABEL, PLAN_LABEL, PLANS, PRICES, VOLUME, WORDS_PER_TOKEN, type Interval, type Plan } from "@/lib/billing/plans";

const POPULAR: Plan = "pro";

/** Tarifkarten (Free, Pro, Max, Business) mit Monat/Jahr, Zustimmung zum sofortigen Beginn und „zahlungspflichtig bestellen“. */
export function PlanPicker({ enabled, current }: { enabled: boolean; current: string | null }) {
  const [interval, setInterval] = useState<Interval>("month");
  const [chosen, setChosen] = useState<Plan | null>(null);
  const [sofort, setSofort] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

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
          <h2 className="text-xl font-semibold sm:text-2xl">Kostenlos anfangen. Bezahlen, wenn du mehr brauchst.</h2>
          <p className="mt-1 text-sm text-muted">
            {interval === "month" ? "Monatlich kündbar." : "Jährlich zahlen, zwei Monate sparen."} Ungenutzte Tokens verfallen am
            Monatsende.
          </p>
        </div>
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
      </div>

      <div className="grid gap-5 pt-3 sm:grid-cols-2 xl:grid-cols-4">
        <div className="flex flex-col rounded-2xl border border-line bg-bubble p-6">
          <h3 className="text-lg font-semibold">Free</h3>
          <p className="mt-2 min-h-10 text-sm text-muted">{CARDS.free.tagline}</p>
          <p className="mt-4 text-3xl font-semibold">
            0 € <span className="text-sm font-normal text-muted">/ {per}</span>
          </p>
          <Volume tier="free" />
          <Features list={CARDS.free.features} />
          <p className="mt-6 rounded-xl border border-line px-4 py-2 text-center text-sm font-medium text-muted">
            {current === "free" || current === null ? "Dein aktueller Tarif" : "Immer kostenlos"}
          </p>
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
                disabled={!enabled || current === p}
                onClick={() => {
                  setChosen(p);
                  setError(null);
                }}
                aria-pressed={active}
                className={`mt-6 rounded-xl px-4 py-2 font-semibold disabled:opacity-50 ${
                  popular || active ? "bg-brand text-brand-fg" : "border border-line hover:border-brand"
                }`}
              >
                {current === p ? "Dein aktueller Tarif" : `${PLAN_LABEL[p].replace("Klatxt ", "")} wählen`}
              </button>
            </div>
          );
        })}
      </div>

      <p className="text-xs text-muted">
        Alle Preise inkl. 19 % MwSt. Die Wortangaben sind Richtwerte für deutschen Text. „Klatxt Pro“ verbraucht das Dreifache.
      </p>

      {!enabled && <p className="text-sm text-muted">Buchen ist bald möglich.</p>}

      {enabled && chosen && (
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
              <mark className="rounded bg-wait-soft px-1 text-wait">[Link Widerrufsbelehrung, AGB]</mark>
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
