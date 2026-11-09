"use client";

import { useState } from "react";
import { euro, FEATURES, INTERVAL_LABEL, PLAN_LABEL, PRICES, type Interval, type Plan } from "@/lib/billing/plans";

/** Tarifkarten mit Monat/Jahr, Zustimmung zum sofortigen Beginn und „zahlungspflichtig bestellen“. */
export function PlanPicker({ enabled }: { enabled: boolean }) {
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

  const card = (active: boolean) =>
    `flex flex-col rounded-2xl border p-5 text-left ${active ? "border-brand ring-2 ring-brand/30" : "border-line"} bg-bubble`;

  return (
    <section className="flex flex-col gap-4">
      <div className="flex items-center justify-between gap-3">
        <h2 className="font-semibold">Tarife</h2>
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

      <div className="grid gap-4 md:grid-cols-3">
        <div className={card(false)}>
          <h3 className="font-semibold">Klatxt Free</h3>
          <p className="mt-1 text-2xl font-semibold">0 €</p>
          <ul className="mt-3 flex list-disc flex-col gap-1 pl-5 text-sm text-muted">
            {FEATURES.free.map((f) => (
              <li key={f}>{f}</li>
            ))}
          </ul>
        </div>
        {(["plus", "pro"] as const).map((p) => (
          <button key={p} type="button" disabled={!enabled} onClick={() => setChosen(p)} className={card(chosen === p)} aria-pressed={chosen === p}>
            <span className="font-semibold">{PLAN_LABEL[p]}</span>
            <span className="mt-1 text-2xl font-semibold">
              {euro(PRICES[p][interval])}
              <span className="text-sm font-normal text-muted"> / {interval === "month" ? "Monat" : "Jahr"}</span>
            </span>
            <span className="text-xs text-muted">inkl. 19 % USt.</span>
            <ul className="mt-3 flex list-disc flex-col gap-1 pl-5 text-sm text-muted">
              {FEATURES[p].map((f) => (
                <li key={f}>{f}</li>
              ))}
            </ul>
          </button>
        ))}
      </div>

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
