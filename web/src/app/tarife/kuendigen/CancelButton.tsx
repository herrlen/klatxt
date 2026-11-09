"use client";

import { useState } from "react";

export function CancelButton() {
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function cancel() {
    setBusy(true);
    setError(null);
    const res = await fetch("/api/billing/cancel", { method: "POST" });
    const b = (await res.json().catch(() => ({}))) as { endsAt?: string; error?: { message?: string } };
    setBusy(false);
    if (res.ok && b.endsAt) {
      setDone(new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeZone: "Europe/Berlin" }).format(new Date(b.endsAt)));
    } else {
      setError(b.error?.message ?? "Die Kündigung hat nicht geklappt.");
    }
  }

  if (done) {
    return (
      <p role="status" className="mt-4 rounded-lg bg-go-soft px-3 py-2 text-go">
        Gekündigt. Dein Abo endet am {done}. Die Bestätigung ist per Mail unterwegs.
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
        onClick={() => void cancel()}
        className="mt-4 rounded-xl bg-stop px-4 py-2 font-semibold text-white disabled:opacity-50"
      >
        {busy ? "Kündige …" : "Jetzt kündigen"}
      </button>
    </>
  );
}
