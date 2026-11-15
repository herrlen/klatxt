"use client";

// Einwilligungs-Banner für die Statistik. Erscheint, solange keine Entscheidung vorliegt, und über
// „Statistik-Einstellungen“ erneut. Beide Knöpfe gleich gewichtet.
import { useEffect, useState } from "react";
import { CONSENT_OPEN_EVENT, readConsent, trackingRefused, writeConsent } from "@/lib/consent";

export function ConsentBanner() {
  const [open, setOpen] = useState(false);

  useEffect(() => {
    // „Do Not Track“ oder Global Privacy Control: weder Hinweis noch Erfassung.
    if (trackingRefused()) return;
    if (readConsent() === null) setOpen(true);
    const onOpen = () => setOpen(true);
    window.addEventListener(CONSENT_OPEN_EVENT, onOpen);
    return () => window.removeEventListener(CONSENT_OPEN_EVENT, onOpen);
  }, []);

  if (!open) return null;
  const choose = (v: "ja" | "nein") => {
    writeConsent(v);
    setOpen(false);
  };
  return (
    <div
      role="dialog"
      aria-labelledby="consent-title"
      className="fixed right-3 bottom-3 left-3 z-50 rounded-2xl border border-line bg-panel p-4 text-sm shadow-xl sm:left-auto sm:max-w-sm"
    >
      <h2 id="consent-title" className="font-semibold">
        Statistik erlauben?
      </h2>
      <p className="mt-1 text-muted">
        Wir zählen Seitenaufrufe mit Matomo auf unserem eigenen Server in Deutschland – ohne Werbung, ohne Weitergabe. Du kannst das jederzeit unter „Statistik-Einstellungen“ ändern.{" "}
        <a href="https://klatxt.de/datenschutz" className="underline" target="_blank" rel="noopener">
          Datenschutz
        </a>
      </p>
      <div className="mt-3 grid grid-cols-2 gap-2">
        <button type="button" onClick={() => choose("nein")} className="rounded-xl border border-line px-3 py-2 font-semibold">
          Ablehnen
        </button>
        <button type="button" onClick={() => choose("ja")} className="rounded-xl border border-line px-3 py-2 font-semibold">
          Erlauben
        </button>
      </div>
    </div>
  );
}
