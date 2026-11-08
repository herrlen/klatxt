"use client";

import { useState } from "react";
import { MEMORY_MAX_CHARS } from "@/lib/memory-rules";

type Entry = { id: string; text: string; quelle: string; createdAt: string };

const QUELLE: Record<string, string> = { manuell: "selbst eingetragen", merken: "aus einem Chat gemerkt", vorschlag: "Vorschlag angenommen" };
const datum = new Intl.DateTimeFormat("de-DE", { dateStyle: "medium" });

/** Gedächtnis: Opt-in-Schalter und alle Einträge – sichtbar, bearbeitbar, löschbar. */
export function MemoryPanel(props: { enabled: boolean; limit: number; entries: Entry[] }) {
  const [enabled, setEnabled] = useState(props.enabled);
  const [entries, setEntries] = useState(props.entries);
  const [neu, setNeu] = useState("");
  const [edit, setEdit] = useState<{ id: string; text: string } | null>(null);
  const [msg, setMsg] = useState<{ kind: "ok" | "warn"; text: string } | null>(null);
  const [busy, setBusy] = useState(false);

  async function call<T>(url: string, method: string, body?: unknown): Promise<T | null> {
    setBusy(true);
    setMsg(null);
    const res = await fetch(url, {
      method,
      headers: body ? { "content-type": "application/json" } : undefined,
      body: body ? JSON.stringify(body) : undefined,
    });
    setBusy(false);
    const data = (await res.json().catch(() => ({}))) as T & { error?: { message?: string } };
    if (!res.ok) {
      setMsg({ kind: "warn", text: data.error?.message ?? "Das hat nicht geklappt." });
      return null;
    }
    return data;
  }

  const hinweis = (r: { pruefung?: { befunde: { titel: string }[] } }) =>
    r.pruefung?.befunde.length ? ` Hinweis: ${r.pruefung.befunde.map((b) => b.titel).join(", ")}.` : "";

  async function toggle(on: boolean) {
    if (await call("/api/memory", "PUT", { enabled: on })) {
      setEnabled(on);
      setMsg({ kind: "ok", text: on ? "Gedächtnis ist an. Neue Nachrichten berücksichtigen deine Einträge." : "Gedächtnis ist aus. Deine Einträge bleiben gespeichert, gehen aber nicht mehr mit." });
    }
  }

  async function add() {
    const r = await call<{ id: string; pruefung?: { befunde: { titel: string }[] } }>("/api/memory", "POST", { text: neu, quelle: "manuell" });
    if (!r) return;
    setEntries([{ id: r.id, text: neu.replace(/\s+/g, " ").trim().slice(0, MEMORY_MAX_CHARS), quelle: "manuell", createdAt: new Date().toISOString() }, ...entries]);
    setNeu("");
    setMsg({ kind: "ok", text: `Gemerkt.${hinweis(r)}` });
  }

  async function save() {
    if (!edit) return;
    const r = await call<{ pruefung?: { befunde: { titel: string }[] } }>(`/api/memory/${edit.id}`, "PATCH", { text: edit.text });
    if (!r) return;
    setEntries(entries.map((e) => (e.id === edit.id ? { ...e, text: edit.text.replace(/\s+/g, " ").trim() } : e)));
    setEdit(null);
    setMsg({ kind: "ok", text: `Geändert.${hinweis(r)}` });
  }

  async function remove(id: string) {
    const res = await fetch(`/api/memory/${id}`, { method: "DELETE" });
    if (res.ok) setEntries(entries.filter((e) => e.id !== id));
  }

  async function removeAll() {
    if (!window.confirm(`Alle ${entries.length} Einträge im Gedächtnis endgültig löschen?`)) return;
    if (await call("/api/memory", "DELETE")) {
      setEntries([]);
      setMsg({ kind: "ok", text: "Alle Einträge gelöscht." });
    }
  }

  const full = entries.length >= props.limit;

  return (
    <section id="gedaechtnis" className="scroll-mt-6 rounded-2xl border border-line bg-bubble p-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="font-semibold">Gedächtnis</h2>
        <label className="flex cursor-pointer items-center gap-2 text-sm">
          <input type="checkbox" checked={enabled} disabled={busy} onChange={(e) => void toggle(e.target.checked)} className="size-4 accent-[var(--brand)]" />
          <span className="font-medium">{enabled ? "an" : "aus"}</span>
        </label>
      </div>
      <p className="mt-1 text-sm text-muted">
        Fakten, die Klatxt in all deinen Chats berücksichtigt – zum Beispiel, was du beruflich machst oder wie du Antworten
        magst. Klatxt merkt sich nur, was du hier einträgst oder im Chat mit „Merken“ speicherst, nie etwas von selbst. Im
        Vergessen-Modus bleibt das Gedächtnis außen vor. Keine Modelle werden damit trainiert.
      </p>

      {msg && (
        <p role={msg.kind === "warn" ? "alert" : "status"} className={`mt-3 rounded-lg px-3 py-2 text-sm ${msg.kind === "warn" ? "bg-warn-soft text-warn" : "bg-brand-soft"}`}>
          {msg.text}
        </p>
      )}

      <div className="mt-4 flex gap-2">
        <label className="sr-only" htmlFor="memory-new">Neuer Eintrag</label>
        <input
          id="memory-new"
          value={neu}
          maxLength={MEMORY_MAX_CHARS}
          disabled={full}
          onChange={(e) => setNeu(e.target.value)}
          onKeyDown={(e) => e.key === "Enter" && neu.trim() && void add()}
          placeholder={full ? `Voll – höchstens ${props.limit} Einträge` : "z. B. Ich betreibe einen Online-Shop für Leinenstoffe."}
          className="min-w-0 flex-1 rounded-xl border border-line bg-bg px-3 py-2 text-sm focus:border-brand focus:outline-none"
        />
        <button
          type="button"
          disabled={busy || full || !neu.trim()}
          onClick={() => void add()}
          className="rounded-xl bg-brand px-3 py-2 text-sm font-semibold text-brand-fg disabled:opacity-40"
        >
          Merken
        </button>
      </div>

      {entries.length > 0 ? (
        <ul className="mt-4 divide-y divide-line">
          {entries.map((e) => (
            <li key={e.id} className="flex items-start justify-between gap-3 py-2.5 text-sm">
              {edit?.id === e.id ? (
                <div className="flex min-w-0 flex-1 gap-2">
                  <input
                    aria-label="Eintrag bearbeiten"
                    value={edit.text}
                    maxLength={MEMORY_MAX_CHARS}
                    onChange={(ev) => setEdit({ id: e.id, text: ev.target.value })}
                    className="min-w-0 flex-1 rounded-lg border border-line bg-bg px-2 py-1"
                    autoFocus
                  />
                  <button type="button" onClick={() => void save()} className="text-xs font-semibold underline">Speichern</button>
                  <button type="button" onClick={() => setEdit(null)} className="text-xs text-muted underline">Abbrechen</button>
                </div>
              ) : (
                <>
                  <div className="min-w-0">
                    <div className="break-words">{e.text}</div>
                    <div className="text-xs text-muted">
                      {QUELLE[e.quelle] ?? e.quelle} · {datum.format(new Date(e.createdAt))}
                    </div>
                  </div>
                  <div className="flex shrink-0 gap-3 text-xs text-muted">
                    <button type="button" className="underline" onClick={() => setEdit({ id: e.id, text: e.text })}>Bearbeiten</button>
                    <button type="button" className="underline" onClick={() => void remove(e.id)}>Löschen</button>
                  </div>
                </>
              )}
            </li>
          ))}
        </ul>
      ) : (
        <p className="mt-3 text-sm text-muted">Noch keine Einträge.</p>
      )}

      <div className="mt-3 flex items-center justify-between text-xs text-muted">
        <span>
          {entries.length} von {props.limit} Einträgen
        </span>
        {entries.length > 0 && (
          <button type="button" onClick={() => void removeAll()} className="text-warn underline">
            Alle löschen
          </button>
        )}
      </div>
    </section>
  );
}
