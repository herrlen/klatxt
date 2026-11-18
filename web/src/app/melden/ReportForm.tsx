"use client";

// Meldeformular nach Art. 16 DSA: Kategorie, Fundstelle, Begründung, Kontakt, Erklärung in gutem Glauben.
import { useState } from "react";
import { DSA_KATEGORIEN, type DsaKategorie } from "@/lib/dsa-rules";

type Receipt = { id: string; at: string; kategorie: string; fundstelle: string; bestaetigung: boolean };

export function ReportForm() {
  const [v, setV] = useState({ kategorie: "" as DsaKategorie | "", fundstelle: "", begruendung: "", name: "", email: "", gutglaeubig: false });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [receipt, setReceipt] = useState<Receipt | null>(null);
  const set = (k: "fundstelle" | "begruendung" | "name" | "email") => (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) =>
    setV({ ...v, [k]: e.target.value });
  const anonym = v.kategorie === "kindesmissbrauch";

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    setErrors({});
    const { solveAltcha } = await import("@/lib/altcha-client");
    const token = await solveAltcha().catch(() => null);
    const res = await fetch("/api/dsa/meldung", {
      method: "POST",
      headers: { "content-type": "application/json", ...(token ? { "x-captcha-response": token } : {}) },
      body: JSON.stringify(v),
    }).catch(() => null);
    const b = (await res?.json().catch(() => ({}))) as { received?: Receipt; error?: { message?: string; fieldErrors?: Record<string, string> } };
    setBusy(false);
    if (res?.ok && b.received) setReceipt(b.received);
    else {
      setError(b?.error?.message ?? "Die Meldung hat nicht geklappt. Bitte versuch es noch einmal.");
      setErrors(b?.error?.fieldErrors ?? {});
    }
  }

  if (receipt) {
    return (
      <section role="status" className="rounded-2xl border border-line bg-bubble p-5 text-sm">
        <h2 className="font-semibold">Deine Meldung ist eingegangen</h2>
        <dl className="mt-3 grid grid-cols-[9rem_1fr] gap-y-1">
          <dt className="text-muted">Nummer</dt>
          <dd>{receipt.id}</dd>
          <dt className="text-muted">Eingegangen am</dt>
          <dd>{receipt.at}</dd>
          <dt className="text-muted">Worum es geht</dt>
          <dd>{receipt.kategorie}</dd>
          <dt className="text-muted">Fundstelle</dt>
          <dd className="break-all">{receipt.fundstelle}</dd>
        </dl>
        <p className="mt-3 text-muted">
          {receipt.bestaetigung
            ? "Eine Bestätigung ist unterwegs an deine E-Mail-Adresse. Dorthin schicken wir auch unsere Entscheidung."
            : "Notiere dir die Nummer, falls du nachfragen möchtest."}
        </p>
      </section>
    );
  }

  const input = "w-full rounded-xl border border-line bg-bg px-3 py-2 focus:border-brand focus:outline-none";
  const err = (k: string) => errors[k] && <span className="text-xs text-warn">{errors[k]}</span>;
  return (
    <form onSubmit={(e) => void submit(e)} className="flex flex-col gap-4 rounded-2xl border border-line bg-bubble p-5 text-sm" noValidate>
      <fieldset className="flex flex-col gap-1">
        <legend className="mb-1">Worum geht es? *</legend>
        {(Object.entries(DSA_KATEGORIEN) as [DsaKategorie, string][]).map(([k, label]) => (
          <label key={k} className="flex items-start gap-2">
            <input type="radio" name="kategorie" className="mt-1" checked={v.kategorie === k} onChange={() => setV({ ...v, kategorie: k })} /> {label}
          </label>
        ))}
        {err("kategorie")}
      </fieldset>
      <label className="flex flex-col gap-1">
        <span>Wo ist der Inhalt? * (Link, z. B. ein geteilter Chat, oder eine genaue Beschreibung)</span>
        <input className={input} value={v.fundstelle} onChange={set("fundstelle")} />
        {err("fundstelle")}
      </label>
      <label className="flex flex-col gap-1">
        <span>Warum ist der Inhalt rechtswidrig oder unzulässig? *</span>
        <textarea className={input} rows={5} value={v.begruendung} onChange={set("begruendung")} />
        {err("begruendung")}
      </label>
      <label className="flex flex-col gap-1">
        <span>Dein Name {anonym ? "(freiwillig)" : "*"}</span>
        <input className={input} value={v.name} onChange={set("name")} autoComplete="name" />
        {err("name")}
      </label>
      <label className="flex flex-col gap-1">
        <span>Deine E-Mail-Adresse {anonym ? "(freiwillig – sonst können wir dir nicht antworten)" : "*"}</span>
        <input className={input} type="email" value={v.email} onChange={set("email")} autoComplete="email" />
        {err("email")}
      </label>
      <label className="flex items-start gap-2">
        <input type="checkbox" className="mt-1" checked={v.gutglaeubig} onChange={(e) => setV({ ...v, gutglaeubig: e.target.checked })} />
        <span>Ich bin in gutem Glauben davon überzeugt, dass meine Angaben richtig und vollständig sind. *</span>
      </label>
      {err("gutglaeubig")}
      {error && (
        <p role="alert" className="rounded-lg bg-warn-soft px-3 py-2 text-warn">
          {error}
        </p>
      )}
      <button type="submit" disabled={busy} className="rounded-xl bg-brand px-4 py-2.5 font-semibold text-brand-fg disabled:opacity-50">
        {busy ? "Sende …" : "Meldung absenden"}
      </button>
    </form>
  );
}
