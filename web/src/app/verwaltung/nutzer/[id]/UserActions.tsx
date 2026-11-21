"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { MANUAL_TIERS } from "@/lib/admin-rules";

type Props = { id: string; banned: boolean; verified: boolean; hasSubscription: boolean; tier: string | null };

const TIER_NAME: Record<string, string> = { free: "Free", pro: "Pro", max: "Max", business: "Business" };

/** Knöpfe der Verwaltung für ein Konto. Jede Aktion wird mit Zeit und Grund protokolliert. */
export function UserActions(props: Props) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ ok: boolean; text: string } | null>(null);
  const [reason, setReason] = useState("");
  const [tier, setTier] = useState(props.tier && props.tier in TIER_NAME ? props.tier : "free");

  async function run(body: Record<string, unknown>, confirmText?: string) {
    if (confirmText && !window.confirm(confirmText)) return;
    setBusy(true);
    setMsg(null);
    try {
      const res = await fetch(`/api/verwaltung/nutzer/${props.id}`, {
        method: "POST",
        headers: { "content-type": "application/json" },
        body: JSON.stringify(body),
      });
      const b = (await res.json().catch(() => ({}))) as { message?: string; error?: { message?: string } };
      setMsg(res.ok ? { ok: true, text: b.message ?? "Erledigt." } : { ok: false, text: b.error?.message ?? "Das hat nicht geklappt." });
      if (res.ok) {
        setReason("");
        router.refresh();
      }
    } catch {
      setMsg({ ok: false, text: "Keine Verbindung zum Server." });
    } finally {
      setBusy(false);
    }
  }

  const btn = "rounded-lg border border-line px-3 py-1.5 text-sm disabled:opacity-50";

  return (
    <section className="flex flex-col gap-4 rounded-2xl border border-line bg-bubble p-5">
      <h2 className="font-semibold">Helfen &amp; sperren</h2>

      <div className="flex flex-wrap gap-2">
        {!props.verified && (
          <button type="button" className={btn} disabled={busy} onClick={() => void run({ action: "verify_mail" })}>
            Bestätigungsmail erneut senden
          </button>
        )}
        {!props.banned && (
          <button
            type="button"
            className={btn}
            disabled={busy}
            onClick={() => void run({ action: "password_link" }, "Link zum Passwort-Festlegen an diese Adresse schicken? Alle Anmeldungen enden, sobald das neue Passwort gesetzt ist.")}
          >
            Passwort-Link senden
          </button>
        )}
      </div>

      {!props.banned && (
        <div className="flex flex-wrap items-end gap-2">
          <label className="flex flex-col gap-1 text-sm">
            <span className="text-muted">Tarif von Hand (z. B. Testzugang)</span>
            <select
              value={tier}
              onChange={(e) => setTier(e.target.value)}
              disabled={busy || props.hasSubscription}
              className="rounded-lg border border-line bg-bg px-3 py-1.5"
            >
              {MANUAL_TIERS.map((t) => (
                <option key={t} value={t}>
                  {TIER_NAME[t]}
                </option>
              ))}
            </select>
          </label>
          <button
            type="button"
            className={btn}
            disabled={busy || props.hasSubscription}
            onClick={() => void run({ action: "tier", tier }, `Tarif auf ${TIER_NAME[tier]} setzen – ohne Zahlung?`)}
          >
            Tarif setzen
          </button>
          {props.hasSubscription && <p className="w-full text-xs text-muted">Hier läuft ein bezahltes Abo – der Tarif folgt dem Abo.</p>}
        </div>
      )}

      {props.banned ? (
        <div>
          <button type="button" className={btn} disabled={busy} onClick={() => void run({ action: "unban" }, "Konto entsperren?")}>
            Entsperren
          </button>
        </div>
      ) : (
        <div className="flex flex-col gap-2 border-t border-line pt-4">
          <label htmlFor="ban-reason" className="text-sm text-muted">
            Sperren: meldet sofort überall ab, verhindert neue Anmeldungen und jede KI-Nutzung (auch über emuchat). Ein Abo läuft
            weiter, bis du es kündigst.
          </label>
          <textarea
            id="ban-reason"
            value={reason}
            onChange={(e) => setReason(e.target.value)}
            maxLength={500}
            rows={2}
            placeholder="Grund (wird protokolliert, die Person sieht ihn nicht)"
            className="rounded-lg border border-line bg-bg px-3 py-2 text-sm"
          />
          <div>
            <button
              type="button"
              className="rounded-lg bg-warn px-3 py-1.5 text-sm text-bg disabled:opacity-50"
              disabled={busy || reason.trim().length < 3}
              onClick={() => void run({ action: "ban", reason }, "Dieses Konto wirklich sperren?")}
            >
              Konto sperren
            </button>
          </div>
        </div>
      )}

      {msg && (
        <p role="status" className={msg.ok ? "text-sm" : "rounded-lg bg-warn-soft px-3 py-2 text-sm text-warn"}>
          {msg.text}
        </p>
      )}
    </section>
  );
}
