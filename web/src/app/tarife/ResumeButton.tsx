"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

/** Kündigung zurücknehmen – danach lässt sich der Tarif auch wieder wechseln. */
export function ResumeButton() {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function resume() {
    setBusy(true);
    setError(null);
    const res = await fetch("/api/billing/resume", { method: "POST" });
    if (res.ok) {
      router.refresh();
      return;
    }
    const body = (await res.json().catch(() => ({}))) as { error?: { message?: string } };
    setError(body.error?.message ?? "Das hat gerade nicht geklappt.");
    setBusy(false);
  }

  return (
    <div className="mt-3 flex flex-col gap-2">
      <button
        type="button"
        disabled={busy}
        onClick={() => void resume()}
        className="self-start rounded-xl bg-brand px-3 py-1.5 font-medium text-brand-fg disabled:opacity-50"
      >
        {busy ? "Einen Moment …" : "Kündigung zurücknehmen"}
      </button>
      <p className="text-muted">Dein Abo läuft dann weiter wie bisher; danach kannst du den Tarif auch wechseln.</p>
      {error && (
        <p role="alert" className="text-stop">
          {error}
        </p>
      )}
    </div>
  );
}
