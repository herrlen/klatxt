"use client";

import { useState } from "react";
import type { BillingProfile } from "@/lib/billing/profile-rules";

const EMPTY = { company: "", street: "", postalCode: "", city: "", vatId: "" };

/** „Ich nutze Klatxt für meine Firma“: Rechnungsangaben und AV-Vertrag */
export function BillingProfilePanel({ profile, avLive, business: hasBusiness }: { profile: BillingProfile | null; avLive: boolean; business: boolean }) {
  const [business, setBusiness] = useState(profile !== null);
  const [saved, setSaved] = useState(profile !== null);
  const [form, setForm] = useState(profile ? { ...profile, vatId: profile.vatId ?? "" } : EMPTY);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);
  const [busy, setBusy] = useState(false);

  const set = (k: keyof typeof EMPTY) => (e: React.ChangeEvent<HTMLInputElement>) => {
    setForm({ ...form, [k]: e.target.value });
    setMsg(null);
  };

  async function save(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    const res = await fetch("/api/account/billing-profile", {
      method: "PUT",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ ...form, country: "DE" }),
    });
    setBusy(false);
    if (res.ok) {
      const p = (await res.json()) as BillingProfile;
      setForm({ ...p, vatId: p.vatId ?? "" });
      setSaved(true);
      setMsg({ ok: true, text: "Gespeichert – gilt für alle neuen Rechnungen." });
    } else {
      const b = (await res.json().catch(() => ({}))) as { error?: { message?: string } };
      setMsg({ ok: false, text: b.error?.message ?? "Konnte nicht gespeichert werden." });
    }
  }

  async function toggle(next: boolean) {
    setMsg(null);
    if (next || !saved) {
      setBusiness(next);
      return;
    }
    if (!window.confirm("Firmendaten entfernen? Neue Rechnungen gehen dann wieder an dich persönlich.")) return;
    const res = await fetch("/api/account/billing-profile", { method: "DELETE" });
    if (res.ok) {
      setBusiness(false);
      setSaved(false);
      setForm(EMPTY);
    }
  }

  const input = "mt-1 w-full rounded-lg border border-line bg-bg px-3 py-2 text-sm focus:border-brand focus:outline-none";

  return (
    <section id="firma" className="rounded-2xl border border-line bg-bubble p-5">
      <h2 className="font-semibold">Privat oder Firma</h2>
      <label className="mt-3 flex items-start gap-2 text-sm">
        <input type="checkbox" checked={business} onChange={(e) => void toggle(e.target.checked)} className="mt-1" />
        <span>
          Ich nutze Klatxt für meine Firma
          <span className="block text-xs text-muted">
            Dann stehen Firmenname, Anschrift und USt-IdNr. auf deinen Rechnungen. Mit Klatxt Business bekommst du
            außerdem unseren Auftragsverarbeitungsvertrag (AV-Vertrag).
          </span>
        </span>
      </label>

      {business && (
        <form onSubmit={save} className="mt-4 grid gap-3 text-sm sm:grid-cols-2">
          <label className="sm:col-span-2">
            Firma
            <input required maxLength={160} value={form.company} onChange={set("company")} autoComplete="organization" className={input} />
          </label>
          <label className="sm:col-span-2">
            Straße und Hausnummer
            <input required maxLength={160} value={form.street} onChange={set("street")} autoComplete="street-address" className={input} />
          </label>
          <label>
            PLZ
            <input required inputMode="numeric" pattern="\d{5}" maxLength={5} value={form.postalCode} onChange={set("postalCode")} autoComplete="postal-code" className={input} />
          </label>
          <label>
            Ort
            <input required maxLength={80} value={form.city} onChange={set("city")} autoComplete="address-level2" className={input} />
          </label>
          <label>
            Land
            <input value="Deutschland" disabled className={`${input} opacity-70`} />
          </label>
          <label>
            USt-IdNr. <span className="text-muted">(optional)</span>
            <input maxLength={20} value={form.vatId} onChange={set("vatId")} placeholder="DE123456789" className={input} />
          </label>
          <p className="text-xs text-muted sm:col-span-2">
            Derzeit nur für Firmen in Deutschland; die Preise enthalten 19 % USt. Bereits ausgestellte Rechnungen bleiben
            unverändert.
          </p>
          <div className="flex items-center gap-3 sm:col-span-2">
            <button type="submit" disabled={busy} className="rounded-lg bg-brand px-4 py-2 font-semibold text-brand-fg disabled:opacity-40">
              Speichern
            </button>
            {msg && <span className={msg.ok ? "text-muted" : "text-stop"}>{msg.text}</span>}
          </div>
        </form>
      )}

      {business && saved && !hasBusiness && (
        <p className="mt-4 border-t border-line pt-4 text-sm text-muted">
          Verarbeitest du personenbezogene Daten deiner Kundschaft oder deines Teams? Den AV-Vertrag nach Art. 28 DSGVO gibt es
          mit{" "}
          <a href="/tarife" className="underline">
            Klatxt Business
          </a>
          .
        </p>
      )}

      {business && saved && hasBusiness && (
        <div className="mt-4 border-t border-line pt-4 text-sm">
          <h3 className="font-medium">Auftragsverarbeitungsvertrag (Art. 28 DSGVO)</h3>
          <p className="mt-1 text-muted">
            Wenn du personenbezogene Daten deiner Kundschaft oder deines Teams in Klatxt verarbeitest, brauchst du diesen
            Vertrag mit uns. Er gilt mit deinen Firmendaten oben.
          </p>
          {avLive ? (
            <a href="/konto/av-vertrag" target="_blank" className="mt-2 inline-block underline">
              AV-Vertrag ansehen und speichern
            </a>
          ) : (
            <p className="mt-2">
              Der Vertrag wird gerade anwaltlich geprüft und steht hier in Kürze bereit.{" "}
              <a href="/konto/av-vertrag" target="_blank" className="underline">
                Entwurf ansehen
              </a>
            </p>
          )}
        </div>
      )}
    </section>
  );
}
