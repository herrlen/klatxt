"use client";

import { useState } from "react";
import { authClient } from "@/lib/auth-client";
import { RETENTION_OPTIONS } from "@/lib/retention";

export function AccountPanel({ defaultRetention }: { defaultRetention: number | null }) {
  const [retention, setRetention] = useState(defaultRetention);
  const [saved, setSaved] = useState<string | null>(null);
  const [confirming, setConfirming] = useState(false);
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function saveRetention(value: number | null) {
    setRetention(value);
    setSaved(null);
    const res = await fetch("/api/account/settings", {
      method: "PUT",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ defaultRetentionDays: value }),
    });
    setSaved(res.ok ? "Gespeichert." : "Konnte nicht gespeichert werden.");
  }

  async function deleteAccount(e: React.FormEvent) {
    e.preventDefault();
    setBusy(true);
    setError(null);
    const res = await fetch("/api/account/delete", {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ password }),
    });
    setBusy(false);
    if (res.status === 204) {
      await authClient.signOut().catch(() => {});
      window.location.href = "/login?geloescht=1";
      return;
    }
    const body = (await res.json().catch(() => ({}))) as { error?: { message?: string } };
    setError(body.error?.message ?? "Das Konto konnte nicht gelöscht werden.");
  }

  return (
    <>
      <section className="rounded-2xl border border-line bg-bubble p-5">
        <h2 className="font-semibold">Löschfrist für neue Unterhaltungen</h2>
        <p className="mt-1 text-sm text-muted">
          Gilt ab der letzten Nachricht eines Chats. Pro Chat lässt sie sich oben in der Chat-Ansicht ändern.
        </p>
        <label className="sr-only" htmlFor="default-retention">Löschfrist</label>
        <select
          id="default-retention"
          value={retention === null ? "" : String(retention)}
          onChange={(e) => void saveRetention(e.target.value === "" ? null : Number(e.target.value))}
          className="mt-3 rounded-lg border border-line bg-bg px-3 py-2 text-sm"
        >
          {RETENTION_OPTIONS.map((o) => (
            <option key={String(o.days)} value={o.days === null ? "" : String(o.days)}>
              {o.label}
            </option>
          ))}
        </select>
        {saved && <span className="ml-3 text-sm text-muted" role="status">{saved}</span>}
      </section>

      <section className="rounded-2xl border border-line bg-bubble p-5">
        <h2 className="font-semibold">Deine Daten herunterladen</h2>
        <p className="mt-1 text-sm text-muted">Alle Unterhaltungen und Einstellungen als JSON-Datei.</p>
        <a href="/api/account/export" className="mt-3 inline-block rounded-xl border border-line px-4 py-2 text-sm font-medium hover:border-brand">
          Export herunterladen
        </a>
      </section>

      <section className="rounded-2xl border border-line bg-bubble p-5">
        <h2 className="font-semibold">Konto löschen</h2>
        <p className="mt-1 text-sm text-muted">
          Löscht dein Konto mit allen Unterhaltungen sofort und endgültig. Das lässt sich nicht rückgängig machen.
        </p>
        {!confirming ? (
          <button
            type="button"
            onClick={() => setConfirming(true)}
            className="mt-3 rounded-xl border border-warn px-4 py-2 text-sm font-medium text-warn"
          >
            Konto löschen …
          </button>
        ) : (
          <form onSubmit={deleteAccount} className="mt-3 flex flex-col gap-2 sm:flex-row">
            <label className="sr-only" htmlFor="confirm-password">Passwort zur Bestätigung</label>
            <input
              id="confirm-password"
              type="password"
              autoComplete="current-password"
              required
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder="Passwort zur Bestätigung"
              className="flex-1 rounded-xl border border-line bg-bg px-3 py-2 text-sm"
            />
            <button
              type="submit"
              disabled={busy || !password}
              className="rounded-xl bg-warn px-4 py-2 text-sm font-semibold text-bg disabled:opacity-50"
            >
              {busy ? "Lösche …" : "Endgültig löschen"}
            </button>
          </form>
        )}
        {error && <p role="alert" className="mt-2 text-sm text-warn">{error}</p>}
      </section>
    </>
  );
}
