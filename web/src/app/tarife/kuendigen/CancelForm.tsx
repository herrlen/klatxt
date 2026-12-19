"use client";

// „Verträge hier kündigen“ ohne Anmeldung (§ 312k BGB): Angaben zum Vertrag, dann „Jetzt kündigen“.
import { useState } from "react";

type Receipt = { name: string; email: string; contract: string; kind: string; effective: string; at: string };

export function CancelForm() {
  const [v, setV] = useState({ name: "", email: "", contract: "", kind: "ordinary", reason: "", when: "next", date: "" });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [receipt, setReceipt] = useState<Receipt | null>(null);
  const set = (k: keyof typeof v) => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => setV({ ...v, [k]: e.target.value });

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setErrors({});
    const { solveAltcha } = await import("@/lib/altcha-client");
    const token = await solveAltcha().catch(() => null);
    const res = await fetch("/api/billing/kuendigung", {
      method: "POST",
      headers: { "content-type": "application/json", ...(token ? { "x-captcha-response": token } : {}) },
      body: JSON.stringify(v),
    }).catch(() => null);
    const b = (await res?.json().catch(() => ({}))) as { received?: Receipt; error?: { message?: string; fieldErrors?: Record<string, string> } };
    setBusy(false);
    if (res?.ok && b.received) setReceipt(b.received);
    else {
      setError(b?.error?.message ?? "Die Kündigung hat nicht geklappt. Bitte versuch es noch einmal.");
      setErrors(b?.error?.fieldErrors ?? {});
    }
  }

  if (receipt) {
    return (
      <section role="status" className="rounded-2xl border border-line bg-bubble p-5 text-sm">
        <h2 className="font-semibold">Deine Kündigung ist eingegangen</h2>
        <dl className="mt-3 grid grid-cols-[9rem_1fr] gap-y-1">
          <dt className="text-muted">Name</dt>
          <dd>{receipt.name}</dd>
          <dt className="text-muted">E-Mail</dt>
          <dd>{receipt.email}</dd>
          <dt className="text-muted">Vertrag</dt>
          <dd>{receipt.contract}</dd>
          <dt className="text-muted">Art</dt>
          <dd>{receipt.kind}</dd>
          <dt className="text-muted">Gewünschtes Ende</dt>
          <dd>{receipt.effective}</dd>
          <dt className="text-muted">Eingegangen am</dt>
          <dd>{receipt.at}</dd>
        </dl>
        <p className="mt-3 text-muted">
          Wir haben dir eine Eingangsbestätigung an diese Adresse geschickt. Gehört zu der Adresse ein laufendes Abo, bestätige die
          Kündigung bitte über den Link in der Mail – erst dann beenden wir es, damit niemand fremde Abos kündigen kann. Speichere oder
          drucke diese Seite, wenn du einen Nachweis möchtest.
        </p>
      </section>
    );
  }

  const input = "w-full rounded-xl border border-line bg-bg px-3 py-2 focus:border-brand focus:outline-none";
  const err = (k: string) => errors[k] && <span className="text-xs text-warn">{errors[k]}</span>;
  return (
    <form onSubmit={(e) => void submit(e)} className="flex flex-col gap-4 rounded-2xl border border-line bg-bubble p-5 text-sm" noValidate>
      <label className="flex flex-col gap-1">
        <span>Name *</span>
        <input className={input} value={v.name} onChange={set("name")} autoComplete="name" required />
        {err("name")}
      </label>
      <label className="flex flex-col gap-1">
        <span>E-Mail-Adresse deines Klatxt-Kontos *</span>
        <input className={input} type="email" value={v.email} onChange={set("email")} autoComplete="email" required />
        {err("email")}
      </label>
      <label className="flex flex-col gap-1">
        <span>Vertrag (optional, z. B. „Klatxt Pro monatlich“ oder Rechnungsnummer)</span>
        <input className={input} value={v.contract} onChange={set("contract")} />
      </label>
      <fieldset className="flex flex-col gap-1">
        <legend className="mb-1">Art der Kündigung *</legend>
        <label className="flex items-center gap-2">
          <input type="radio" name="kind" value="ordinary" checked={v.kind === "ordinary"} onChange={set("kind")} /> Ordentliche Kündigung
        </label>
        <label className="flex items-center gap-2">
          <input type="radio" name="kind" value="extraordinary" checked={v.kind === "extraordinary"} onChange={set("kind")} /> Außerordentliche
          Kündigung (fristlos, mit Grund)
        </label>
      </fieldset>
      {v.kind === "extraordinary" && (
        <label className="flex flex-col gap-1">
          <span>Grund *</span>
          <textarea className={input} rows={3} value={v.reason} onChange={set("reason")} />
          {err("reason")}
        </label>
      )}
      <fieldset className="flex flex-col gap-1">
        <legend className="mb-1">Zeitpunkt *</legend>
        <label className="flex items-center gap-2">
          <input type="radio" name="when" value="next" checked={v.when === "next"} onChange={set("when")} /> Zum nächstmöglichen Zeitpunkt
        </label>
        <label className="flex items-center gap-2">
          <input type="radio" name="when" value="date" checked={v.when === "date"} onChange={set("when")} /> Zu einem bestimmten Datum
        </label>
        {v.when === "date" && <input className={input} type="date" value={v.date} onChange={set("date")} />}
        {err("date")}
      </fieldset>
      {error && (
        <p role="alert" className="rounded-lg bg-warn-soft px-3 py-2 text-warn">
          {error}
        </p>
      )}
      <button type="submit" disabled={busy} className="rounded-xl bg-stop px-4 py-2.5 font-semibold text-white disabled:opacity-50">
        {busy ? "Kündige …" : "Jetzt kündigen"}
      </button>
    </form>
  );
}
