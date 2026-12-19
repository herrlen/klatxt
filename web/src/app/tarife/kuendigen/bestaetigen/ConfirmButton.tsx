"use client";

import { useState } from "react";

export function ConfirmButton({ token }: { token: string }) {
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function confirm() {
    setBusy(true);
    setError(null);
    const res = await fetch("/api/billing/kuendigung/bestaetigen", {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ token }),
    }).catch(() => null);
    const b = (await res?.json().catch(() => ({}))) as { confirmed?: boolean; endsAt?: string | null; error?: { message?: string } };
    setBusy(false);
    if (res?.ok && b.confirmed) {
      setDone(
        b.endsAt
          ? `Gekündigt. Dein Abo endet am ${new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeZone: "Europe/Berlin" }).format(new Date(b.endsAt))}. Die Bestätigung ist per Mail unterwegs.`
          : "Bestätigt. Wir prüfen deine Kündigung und teilen dir innerhalb von zwei Werktagen mit, zu wann dein Vertrag endet.",
      );
    } else {
      setError(b?.error?.message ?? "Die Bestätigung hat nicht geklappt. Bitte versuch es noch einmal oder schreib an hello@klatxt.de.");
    }
  }

  if (done) {
    return (
      <p role="status" className="mt-4 rounded-lg bg-go-soft px-3 py-2 text-go">
        {done}
      </p>
    );
  }
  return (
    <>
      {error && (
        <p role="alert" className="mt-4 rounded-lg bg-warn-soft px-3 py-2 text-warn">
          {error}
        </p>
      )}
      <button
        type="button"
        disabled={busy}
        onClick={() => void confirm()}
        className="mt-4 rounded-xl bg-stop px-4 py-2 font-semibold text-white disabled:opacity-50"
      >
        {busy ? "Wird gekündigt …" : "Jetzt kündigen"}
      </button>
    </>
  );
}
