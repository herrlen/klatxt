"use client";

import { useState } from "react";

type Conn = { id: string; app: string; label: string; createdAt: string; lastUsedAt: string | null };
const day = new Intl.DateTimeFormat("de-DE", { dateStyle: "medium", timeZone: "Europe/Berlin" });

/** Verbundene Apps (z. B. emuchat-Workspaces), die mit deinem Kontingent fragen dürfen */
export function ConnectionsPanel({ initial }: { initial: Conn[] }) {
  const [list, setList] = useState(initial);
  if (list.length === 0) return null;

  async function remove(c: Conn) {
    if (!window.confirm(`„${c.label}“ trennen? Die KI dort funktioniert dann erst nach neuem Verbinden wieder.`)) return;
    const res = await fetch(`/api/account/connections/${c.id}`, { method: "DELETE" });
    if (res.ok || res.status === 404) setList((l) => l.filter((x) => x.id !== c.id));
  }

  return (
    <section id="apps" className="rounded-2xl border border-line bg-bubble p-5">
      <h2 className="font-semibold">Verbundene Apps</h2>
      <p className="mt-1 text-sm text-muted">Diese Apps fragen mit deinem Kontingent. Klatxt speichert ihre Anfragen nicht.</p>
      <ul className="mt-3 divide-y divide-line text-sm">
        {list.map((c) => (
          <li key={c.id} className="flex items-center justify-between gap-3 py-2">
            <span>
              <strong>{c.label}</strong> <span className="text-muted">({c.app})</span>
              <span className="block text-xs text-muted">
                verbunden am {day.format(new Date(c.createdAt))}
                {c.lastUsedAt ? ` · zuletzt genutzt ${day.format(new Date(c.lastUsedAt))}` : " · noch nicht genutzt"}
              </span>
            </span>
            <button type="button" onClick={() => void remove(c)} className="rounded-lg border border-line px-3 py-1 hover:border-stop hover:text-stop">
              Trennen
            </button>
          </li>
        ))}
      </ul>
    </section>
  );
}
