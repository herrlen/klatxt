"use client";

export function PrintButton() {
  return (
    <button type="button" onClick={() => window.print()} className="mt-6 rounded-xl border border-line px-3 py-1.5 print:hidden">
      Drucken oder als PDF speichern
    </button>
  );
}
