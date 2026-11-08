"use client";

import { useRouter } from "next/navigation";
import { useMemo, useRef, useState } from "react";
import { AMPEL_TEXT, pruefeSkill, SCHWERE_TEXT, type AmpelSicherheit, type Befund, type Pruefung } from "@/lib/skill-check";
import { parseSkillMarkdown, SKILL_TEMPLATES, type SkillDraft } from "@/lib/skills";

export type SkillRow = {
  id: string;
  name: string;
  description: string;
  content: string;
  enabled: boolean;
  pruefung: Pruefung | null;
  /** Hinweise für genau diesen Stand bestätigt */
  bestaetigt: boolean;
};

export type AuditRow = {
  id: string;
  skillId: string;
  skillName: string;
  aktion: string;
  ampel: string | null;
  note: number | null;
  befunde: string | null;
  bestaetigt: boolean;
  pruefVersion: string | null;
  createdAt: string;
};

type Limits = { skills: number; skillChars: number };

const fmt = new Intl.NumberFormat("de-DE");
const zeit = new Intl.DateTimeFormat("de-DE", { dateStyle: "short", timeStyle: "short" });
const EMPTY: SkillDraft = { name: "", description: "", content: "" };

const AKTION: Record<string, string> = {
  angelegt: "angelegt und geprüft",
  geaendert: "geändert und neu geprüft",
  geprueft: "erneut geprüft",
  aktiviert: "aktiviert",
  deaktiviert: "deaktiviert",
  auto_deaktiviert: "automatisch deaktiviert",
  gesperrt: "Aktivierung abgelehnt (gesperrt)",
  geloescht: "gelöscht",
};

const FARBE: Record<AmpelSicherheit, string> = {
  gruen: "bg-go-soft text-go",
  gelb: "bg-wait-soft text-wait",
  rot: "bg-stop-soft text-stop",
  gesperrt: "bg-stop text-white",
};
const PUNKT: Record<AmpelSicherheit, string> = {
  gruen: "bg-go",
  gelb: "bg-wait",
  rot: "bg-stop",
  gesperrt: "bg-white",
};

export function Ampel({ ampel, note }: { ampel: AmpelSicherheit; note?: number }) {
  return (
    <span className={`inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-semibold ${FARBE[ampel]}`}>
      <span className={`size-2 rounded-full ${PUNKT[ampel]}`} aria-hidden />
      {ampel === "gesperrt" ? "🔒 " : ""}
      {AMPEL_TEXT[ampel]}
      {note !== undefined && <span className="font-normal opacity-80">· Note {note}</span>}
    </span>
  );
}

function Achsen({ p }: { p: Pruefung }) {
  return (
    <span className="text-xs text-muted">
      Sicherheit {AMPEL_TEXT[p.sicherheit]} · DSGVO {AMPEL_TEXT[p.dsgvo]}
    </span>
  );
}

function Befunde({ befunde }: { befunde: Befund[] }) {
  if (befunde.length === 0) {
    return <p className="text-sm text-go">Keine Auffälligkeiten gefunden.</p>;
  }
  return (
    <ul className="flex flex-col gap-2">
      {befunde.map((b, i) => (
        <li key={`${b.regel}-${i}`} className="rounded-lg border border-line bg-bg p-2.5 text-sm">
          <div className="flex flex-wrap items-center gap-2">
            <span
              className={`rounded px-1.5 py-0.5 text-[11px] font-semibold ${
                b.schwere === "K" || b.schwere === "H" ? "bg-stop-soft text-stop" : "bg-wait-soft text-wait"
              }`}
            >
              {SCHWERE_TEXT[b.schwere]}
            </span>
            <span className="font-medium">{b.titel}</span>
            <span className="text-xs text-muted">
              {b.katalog} · {b.achse === "dsgvo" ? "DSGVO" : "Sicherheit"}
            </span>
          </div>
          {b.beleg && <code className="mt-1.5 block rounded bg-panel px-2 py-1 text-xs break-all">{b.beleg}</code>}
          <p className="mt-1.5 text-muted">{b.erklaerung}</p>
          <p className="mt-1">
            <span className="font-medium">So behebst du es:</span> {b.fix}
          </p>
        </li>
      ))}
    </ul>
  );
}

/** Skills: benannte Arbeitsweisen für Code-Chats – erst Schnelltest, dann bewusste Aktivierung. */
export function Skills(props: {
  projectId: string;
  skills: SkillRow[];
  audit: AuditRow[];
  limits: Limits & Record<string, number>;
  codeCredits: number;
  onError: (message: string | null) => void;
}) {
  const router = useRouter();
  // null = kein Formular; "neu" = neuer Skill; sonst die ID des bearbeiteten Skills
  const [editing, setEditing] = useState<string | null>(null);
  const [draft, setDraft] = useState<SkillDraft>(EMPTY);
  const [busy, setBusy] = useState(false);
  const [offen, setOffen] = useState<string | null>(null);
  const [bestaetigen, setBestaetigen] = useState<string | null>(null);
  const [gelesen, setGelesen] = useState(false);
  const [info, setInfo] = useState<string | null>(null);
  const mdInput = useRef<HTMLInputElement | null>(null);
  const full = props.skills.length >= props.limits.skills;
  const base = `/api/projects/${props.projectId}/skills`;

  // Live-Schnelltest im Formular (verbindlich prüft der Server beim Speichern und Aktivieren)
  const vorschau = useMemo(
    () => (draft.name.trim() || draft.content.trim() ? pruefeSkill(draft) : null),
    [draft],
  );

  function open(id: string, d: SkillDraft) {
    props.onError(null);
    setInfo(null);
    setEditing(id);
    setDraft(d);
  }

  async function call<T = unknown>(url: string, method: string, data?: unknown): Promise<T | null> {
    props.onError(null);
    setBusy(true);
    const res = await fetch(url, {
      method,
      headers: data ? { "content-type": "application/json" } : undefined,
      body: data ? JSON.stringify(data) : undefined,
    });
    setBusy(false);
    const body = (await res.json().catch(() => ({}))) as T & { error?: { message?: string } };
    if (!res.ok) {
      props.onError(body.error?.message ?? "Das hat nicht geklappt.");
      router.refresh();
      return null;
    }
    router.refresh();
    return body;
  }

  async function save() {
    if (editing === "neu") {
      const r = await call<{ id: string; pruefung: Pruefung }>(base, "POST", draft);
      if (!r) return;
      setEditing(null);
      setOffen(r.id);
      setInfo(
        r.pruefung.freigabe === "freigegeben"
          ? `„${draft.name}“ ist gespeichert und hat den Schnelltest bestanden. Du kannst ihn jetzt aktivieren.`
          : r.pruefung.freigabe === "blockiert"
            ? `„${draft.name}“ ist gespeichert, aber gesperrt. Bitte ändere die markierten Stellen.`
            : `„${draft.name}“ ist gespeichert. Der Schnelltest hat Hinweise – lies sie, bevor du ihn aktivierst.`,
      );
    } else if (editing) {
      const r = await call<{ enabled: boolean }>(`${base}/${editing}`, "PATCH", draft);
      if (!r) return;
      const war = props.skills.find((s) => s.id === editing)?.enabled;
      setOffen(editing);
      setEditing(null);
      setInfo(war && !r.enabled ? "Geändert und neu geprüft. Der Skill wurde deaktiviert, bis du ihn erneut aktivierst." : "Geändert und neu geprüft.");
    }
  }

  async function activate(s: SkillRow, bestaetigt = false) {
    const ok = await call(`${base}/${s.id}`, "PATCH", { enabled: true, bestaetigt });
    if (ok) {
      setBestaetigen(null);
      setGelesen(false);
      setInfo(bestaetigt ? `„${s.name}“ ist aktiv. Deine Bestätigung ist im Protokoll vermerkt.` : `„${s.name}“ ist aktiv.`);
    }
  }

  async function importFile(list: FileList | null) {
    const file = list?.[0];
    if (mdInput.current) mdInput.current.value = "";
    if (!file) return;
    if (file.size > 200_000) {
      props.onError("Die Skill-Datei ist zu groß (höchstens 200 KB).");
      return;
    }
    open("neu", parseSkillMarkdown(await file.text(), file.name));
  }

  const field = "w-full rounded-xl border border-line bg-bg p-2.5 text-sm focus:border-brand focus:outline-none";

  return (
    <section className="rounded-2xl border border-line bg-bubble p-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 className="flex items-center gap-2 font-semibold">
          Skills <span className="rounded bg-brand-soft px-1.5 py-0.5 text-[11px] font-medium">Code</span>
        </h2>
        {!full && editing === null && (
          <div className="flex gap-2">
            <input
              ref={mdInput}
              id="skill-md"
              type="file"
              accept=".md,.markdown,.txt"
              className="sr-only"
              onChange={(e) => void importFile(e.target.files)}
            />
            <label htmlFor="skill-md" className="cursor-pointer rounded-xl border border-line px-3 py-1.5 text-sm font-medium hover:border-brand">
              Aus .md-Datei
            </label>
            <button
              type="button"
              onClick={() => open("neu", EMPTY)}
              className="rounded-xl bg-brand px-3 py-1.5 text-sm font-semibold text-brand-fg"
            >
              Skill hinzufügen
            </button>
          </div>
        )}
      </div>
      <p className="mt-1 text-sm text-muted">
        Arbeitsweisen für die Code-Chats dieses Projekts. Jeder Skill durchläuft einen <strong>Schnelltest</strong> nach dem
        luibui-Prüfkatalog (Sicherheit und DSGVO) und ist erst aktiv, wenn du ihn aktivierst: Grün sofort, Gelb und Rot nur
        mit deiner Bestätigung, Gesperrt gar nicht. Alles wird protokolliert.
      </p>

      {info && (
        <p role="status" className="mt-3 rounded-lg bg-brand-soft px-3 py-2 text-sm">
          {info}
        </p>
      )}

      {editing !== null && (
        <div className="mt-4 flex flex-col gap-2 rounded-xl border border-brand/40 p-3">
          {editing === "neu" && (
            <div className="flex flex-wrap items-center gap-1.5 text-xs text-muted">
              Vorlage:
              {SKILL_TEMPLATES.map((t) => (
                <button
                  key={t.name}
                  type="button"
                  onClick={() => setDraft(t)}
                  className="rounded-full border border-line px-2 py-0.5 hover:border-brand hover:text-fg"
                >
                  {t.name}
                </button>
              ))}
            </div>
          )}
          <label className="text-xs font-medium" htmlFor="skill-name">Name</label>
          <input
            id="skill-name"
            value={draft.name}
            maxLength={80}
            onChange={(e) => setDraft({ ...draft, name: e.target.value })}
            placeholder="z. B. Code-Review"
            className={field}
          />
          <label className="text-xs font-medium" htmlFor="skill-desc">Wann gilt der Skill? (optional)</label>
          <input
            id="skill-desc"
            value={draft.description}
            maxLength={300}
            onChange={(e) => setDraft({ ...draft, description: e.target.value })}
            placeholder="z. B. Wenn ich Code zur Prüfung schicke – leer lassen, wenn er immer gelten soll"
            className={field}
          />
          <label className="text-xs font-medium" htmlFor="skill-content">Anweisung</label>
          <textarea
            id="skill-content"
            value={draft.content}
            maxLength={props.limits.skillChars}
            rows={8}
            onChange={(e) => setDraft({ ...draft, content: e.target.value })}
            placeholder="Was soll Klatxt in diesem Fall genau tun? Schritte, Regeln, Formate, Beispiele."
            className={`${field} font-mono`}
          />
          {vorschau && (
            <div className="rounded-lg border border-line p-2.5" aria-live="polite">
              <div className="flex flex-wrap items-center gap-2 text-sm">
                <span className="font-medium">Schnelltest (Vorschau):</span>
                <Ampel ampel={vorschau.gesamt} note={vorschau.note} />
                <Achsen p={vorschau} />
              </div>
              {vorschau.befunde.length > 0 && (
                <div className="mt-2">
                  <Befunde befunde={vorschau.befunde} />
                </div>
              )}
            </div>
          )}
          <div className="flex items-center justify-between text-xs text-muted">
            <span>
              {fmt.format(draft.content.length)} / {fmt.format(props.limits.skillChars)} Zeichen
            </span>
            <div className="flex gap-2">
              <button type="button" onClick={() => setEditing(null)} className="rounded-lg px-3 py-1.5 text-sm underline">
                Abbrechen
              </button>
              <button
                type="button"
                disabled={busy || !draft.name.trim() || !draft.content.trim()}
                onClick={() => void save()}
                className="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-brand-fg disabled:opacity-40"
              >
                Speichern und prüfen
              </button>
            </div>
          </div>
        </div>
      )}

      {props.skills.length > 0 && (
        <ul className="mt-4 divide-y divide-line">
          {props.skills.map((s) => {
            const p = s.pruefung;
            const details = offen === s.id || bestaetigen === s.id;
            return (
              <li key={s.id} className="py-3 text-sm">
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div className="min-w-0">
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="font-medium">{s.name}</span>
                      {p && <Ampel ampel={p.gesamt} note={p.note} />}
                      <span className={`text-xs ${s.enabled ? "font-semibold text-go" : "text-muted"}`}>
                        {s.enabled ? (s.bestaetigt ? "aktiv · Hinweise bestätigt" : "aktiv") : "aus"}
                      </span>
                    </div>
                    <div className="mt-0.5 truncate text-xs text-muted">
                      {s.description || "gilt immer"} · {fmt.format(s.content.length)} Zeichen
                      {p && p.befunde.length > 0 && ` · ${p.befunde.length} Hinweis${p.befunde.length > 1 ? "e" : ""}`}
                    </div>
                  </div>
                  <div className="flex shrink-0 flex-wrap items-center gap-3 text-xs">
                    {s.enabled ? (
                      <button
                        type="button"
                        disabled={busy}
                        onClick={() => void call(`${base}/${s.id}`, "PATCH", { enabled: false }).then((ok) => ok && setInfo(`„${s.name}“ ist aus.`))}
                        className="rounded-lg border border-line px-2.5 py-1 font-medium hover:border-brand"
                      >
                        Deaktivieren
                      </button>
                    ) : p?.freigabe === "blockiert" ? (
                      <span className="rounded-lg border border-stop/40 px-2.5 py-1 text-stop" title="Gesperrt: bitte die markierten Stellen ändern">
                        Gesperrt
                      </span>
                    ) : p?.freigabe === "freigegeben" ? (
                      <button
                        type="button"
                        disabled={busy}
                        onClick={() => void activate(s)}
                        className="rounded-lg bg-brand px-2.5 py-1 font-semibold text-brand-fg"
                      >
                        Aktivieren
                      </button>
                    ) : (
                      <button
                        type="button"
                        onClick={() => {
                          setBestaetigen(bestaetigen === s.id ? null : s.id);
                          setGelesen(false);
                        }}
                        className="rounded-lg border border-wait px-2.5 py-1 font-semibold text-wait"
                      >
                        Aktivieren …
                      </button>
                    )}
                    <button type="button" className="text-muted underline" onClick={() => setOffen(offen === s.id ? null : s.id)}>
                      {offen === s.id ? "Hinweise zu" : "Hinweise"}
                    </button>
                    <button
                      type="button"
                      className="text-muted underline"
                      onClick={() => open(s.id, { name: s.name, description: s.description, content: s.content })}
                    >
                      Bearbeiten
                    </button>
                    <button
                      type="button"
                      className="text-muted underline"
                      onClick={() => void call(`${base}/${s.id}/pruefen`, "POST").then((ok) => ok && setInfo(`„${s.name}“ erneut geprüft.`))}
                    >
                      Erneut prüfen
                    </button>
                    <button
                      type="button"
                      className="text-muted underline"
                      onClick={() => window.confirm(`Skill „${s.name}“ löschen?`) && void call(`${base}/${s.id}`, "DELETE")}
                    >
                      Löschen
                    </button>
                  </div>
                </div>

                {details && p && (
                  <div className="mt-3 flex flex-col gap-2 rounded-xl border border-line p-3">
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="font-medium">Schnelltest</span>
                      <Ampel ampel={p.gesamt} note={p.note} />
                      <Achsen p={p} />
                    </div>
                    <Befunde befunde={p.befunde} />
                    {bestaetigen === s.id && p.freigabe === "pruefung_noetig" && (
                      <div className="mt-1 rounded-lg bg-wait-soft p-3">
                        <label className="flex items-start gap-2">
                          <input
                            type="checkbox"
                            checked={gelesen}
                            onChange={(e) => setGelesen(e.target.checked)}
                            className="mt-0.5 accent-[var(--wait)]"
                          />
                          <span>
                            Ich habe die Hinweise gelesen und aktiviere „{s.name}“ auf eigene Verantwortung. Die Bestätigung
                            wird mit Zeitpunkt und Prüfergebnis protokolliert.
                          </span>
                        </label>
                        <button
                          type="button"
                          disabled={!gelesen || busy}
                          onClick={() => void activate(s, true)}
                          className="mt-2 rounded-lg bg-wait px-3 py-1.5 text-sm font-semibold text-white disabled:opacity-40"
                        >
                          Trotz Hinweisen aktivieren
                        </button>
                      </div>
                    )}
                    <p className="text-[11px] text-muted">Prüfstand {p.version}</p>
                  </div>
                )}
              </li>
            );
          })}
        </ul>
      )}
      {props.skills.length === 0 && editing === null && <p className="mt-3 text-sm text-muted">Noch keine Skills.</p>}
      <p className="mt-4 text-xs text-muted">
        Im Code-Chat gehen pro Nachricht ≈ {fmt.format(props.codeCredits)} Credits Projektwissen mit (Anweisungen, Dateien und aktive Skills).
      </p>

      {props.audit.length > 0 && (
        <details className="mt-4 rounded-xl border border-line">
          <summary className="cursor-pointer px-3 py-2 text-sm font-medium">Protokoll ({props.audit.length})</summary>
          <div className="overflow-x-auto px-3 pb-3">
            <table className="w-full text-left text-xs">
              <thead className="text-muted">
                <tr>
                  <th className="py-1.5 pr-3 font-medium">Zeit</th>
                  <th className="py-1.5 pr-3 font-medium">Skill</th>
                  <th className="py-1.5 pr-3 font-medium">Vorgang</th>
                  <th className="py-1.5 pr-3 font-medium">Ergebnis</th>
                  <th className="py-1.5 font-medium">Befunde</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-line">
                {props.audit.map((a) => (
                  <tr key={a.id}>
                    <td className="py-1.5 pr-3 whitespace-nowrap">{zeit.format(new Date(a.createdAt))}</td>
                    <td className="py-1.5 pr-3">{a.skillName}</td>
                    <td className="py-1.5 pr-3">
                      {AKTION[a.aktion] ?? a.aktion}
                      {a.bestaetigt && <span className="ml-1 font-semibold text-wait">· Hinweise bestätigt</span>}
                    </td>
                    <td className="py-1.5 pr-3 whitespace-nowrap">
                      {a.ampel ? <Ampel ampel={a.ampel as AmpelSicherheit} note={a.note ?? undefined} /> : "–"}
                    </td>
                    <td className="py-1.5 font-mono text-[11px] text-muted">{a.befunde?.split(",").join(", ") ?? "–"}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </details>
      )}
    </section>
  );
}
