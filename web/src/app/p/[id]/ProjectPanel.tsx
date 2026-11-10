"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useRef, useState } from "react";
import { Skills, type AuditRow, type SkillRow } from "./Skills";

type FileRow = { id: string; name: string; kind: string; bytes: number; chars: number; usedChars: number };

type Props = {
  project: { id: string; name: string; instructions: string };
  files: FileRow[];
  skills: SkillRow[];
  audit: AuditRow[];
  chats: { id: string; title: string | null }[];
  canUpload: boolean;
  creditsPerMessage: number;
  codeCreditsPerMessage: number;
  /** Dateisuche aktiv: pro Frage gehen nur passende Abschnitte mit */
  searched: boolean;
  /** Bedeutungssuche: eingebettete Abschnitte (null = keine Dateisuche) */
  meaning: { total: number; embedded: number } | null;
  fileChars: number;
  truncated: boolean;
  limits: { files: number; instructions: number; context: number; skills: number; skillChars: number; projectChars: number };
};

const fmt = new Intl.NumberFormat("de-DE");
const size = (b: number) => (b > 1024 * 1024 ? `${(b / 1024 / 1024).toFixed(1).replace(".", ",")} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);
const KIND: Record<string, string> = { pdf: "PDF", docx: "Word", xlsx: "Excel", text: "Text" };

export function ProjectPanel(props: Props) {
  const router = useRouter();
  const [name, setName] = useState(props.project.name);
  const [instructions, setInstructions] = useState(props.project.instructions);
  const [saved, setSaved] = useState<string | null>(null);
  const [uploading, setUploading] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const fileInput = useRef<HTMLInputElement | null>(null);
  const dirty = instructions !== props.project.instructions;

  async function save(set: { name?: string; instructions?: string }) {
    setError(null);
    const res = await fetch(`/api/projects/${props.project.id}`, {
      method: "PATCH",
      headers: { "content-type": "application/json" },
      body: JSON.stringify(set),
    });
    if (!res.ok) {
      const b = (await res.json().catch(() => ({}))) as { error?: { message?: string } };
      setError(b.error?.message ?? "Konnte nicht gespeichert werden.");
      return;
    }
    setSaved("Gespeichert.");
    setTimeout(() => setSaved(null), 2000);
    router.refresh();
  }

  async function upload(list: FileList | null) {
    if (!list || list.length === 0) return;
    setError(null);
    for (const file of Array.from(list)) {
      setUploading(file.name);
      const form = new FormData();
      form.set("file", file);
      const res = await fetch(`/api/projects/${props.project.id}/files`, { method: "POST", body: form });
      if (!res.ok) {
        const b = (await res.json().catch(() => ({}))) as { error?: { message?: string } };
        setError(`„${file.name}“: ${b.error?.message ?? "Upload fehlgeschlagen."}`);
        break;
      }
    }
    setUploading(null);
    if (fileInput.current) fileInput.current.value = "";
    router.refresh();
  }

  async function removeFile(f: FileRow) {
    if (!window.confirm(`„${f.name}“ aus dem Projekt entfernen?`)) return;
    await fetch(`/api/projects/${props.project.id}/files/${f.id}`, { method: "DELETE" });
    router.refresh();
  }

  async function removeProject() {
    if (!window.confirm("Projekt mit Anweisungen und Dateien löschen? Die Chats bleiben erhalten, nur ohne Projekt.")) return;
    const res = await fetch(`/api/projects/${props.project.id}`, { method: "DELETE" });
    if (res.ok) window.location.href = "/";
  }

  const card = "rounded-2xl border border-line bg-bubble p-5";

  return (
    <>
      <div className="flex flex-wrap items-center gap-3">
        <label className="sr-only" htmlFor="project-name">Projektname</label>
        <input
          id="project-name"
          value={name}
          maxLength={120}
          onChange={(e) => setName(e.target.value)}
          onBlur={() => name.trim() && name !== props.project.name && void save({ name: name.trim() })}
          className="min-w-0 flex-1 rounded-lg border border-transparent bg-transparent px-1 text-2xl font-semibold hover:border-line focus:border-brand focus:outline-none"
        />
        <Link
          href={`/?projekt=${props.project.id}`}
          className="rounded-xl bg-brand px-4 py-2 text-sm font-semibold text-brand-fg"
        >
          Neuer Chat im Projekt
        </Link>
        <Link
          href={`/?projekt=${props.project.id}&modus=code`}
          className="rounded-xl border border-brand px-4 py-2 text-sm font-semibold text-brand"
        >
          Neuer Code-Chat
        </Link>
      </div>
      {saved && <p role="status" className="-mt-3 text-sm text-muted">{saved}</p>}
      {error && <p role="alert" className="rounded-lg bg-warn-soft px-3 py-2 text-sm text-warn">{error}</p>}

      <section className={card}>
        <h2 className="font-semibold">Anweisungen</h2>
        <p className="mt-1 text-sm text-muted">
          Worum geht es in diesem Projekt? Wer bist du, für wen schreibst du, welcher Ton? Jeder Chat im Projekt bekommt das mit.
        </p>
        <label className="sr-only" htmlFor="instructions">Anweisungen</label>
        <textarea
          id="instructions"
          value={instructions}
          maxLength={props.limits.instructions}
          onChange={(e) => setInstructions(e.target.value)}
          rows={8}
          placeholder="z. B. Ich betreibe einen Online-Shop für Leinenstoffe. Schreib locker, in Du-Form, ohne Übertreibungen. Zielgruppe: Hobbynäherinnen."
          className="mt-3 w-full rounded-xl border border-line bg-bg p-3 text-sm focus:border-brand focus:outline-none"
        />
        <div className="mt-2 flex items-center justify-between text-xs text-muted">
          <span>
            {fmt.format(instructions.length)} / {fmt.format(props.limits.instructions)} Zeichen
          </span>
          <button
            type="button"
            disabled={!dirty}
            onClick={() => void save({ instructions })}
            className="rounded-lg bg-brand px-3 py-1.5 text-sm font-semibold text-brand-fg disabled:opacity-40"
          >
            Speichern
          </button>
        </div>
      </section>

      <section className={card}>
        <div className="flex items-center justify-between gap-3">
          <h2 className="font-semibold">Dateien</h2>
          {props.canUpload && (
            <>
              <input
                ref={fileInput}
                type="file"
                multiple
                accept=".pdf,.docx,.xlsx,.txt,.md,.csv"
                className="sr-only"
                id="upload"
                onChange={(e) => void upload(e.target.files)}
              />
              <label
                htmlFor="upload"
                className={`cursor-pointer rounded-xl border border-line px-3 py-1.5 text-sm font-medium hover:border-brand ${uploading ? "pointer-events-none opacity-60" : ""}`}
              >
                {uploading ? `Lese „${uploading}“ …` : "Datei hinzufügen"}
              </label>
            </>
          )}
        </div>
        <p className="mt-1 text-sm text-muted">
          PDF, Word (.docx), Excel (.xlsx), .txt, .md oder .csv, bis 10 MB, höchstens {props.limits.files} Dateien und{" "}
          {fmt.format(props.limits.projectChars)} Zeichen. Klatxt speichert nur den Text, nicht die Datei.
        </p>
        {!props.canUpload && (
          <p className="mt-3 rounded-lg bg-brand-soft px-3 py-2 text-sm">
            Dateien im Projekt gibt es ab <strong>Klatxt Plus</strong>. Anweisungen kannst du in jedem Tarif hinterlegen.
          </p>
        )}
        {props.files.length > 0 && (
          <ul className="mt-4 divide-y divide-line">
            {props.files.map((f) => (
              <li key={f.id} className="flex items-center justify-between gap-3 py-2 text-sm">
                <div className="min-w-0">
                  <div className="truncate font-medium">{f.name}</div>
                  <div className="text-xs text-muted">
                    {KIND[f.kind] ?? f.kind} · {size(f.bytes)} · {fmt.format(f.chars)} Zeichen
                    {props.searched
                      ? " · wird durchsucht"
                      : f.usedChars === 0
                        ? " · passt nicht mehr in den Chat"
                        : f.usedChars < f.chars
                          ? ` · nur ${fmt.format(f.usedChars)} Zeichen gehen mit`
                          : ""}
                  </div>
                </div>
                <button type="button" onClick={() => void removeFile(f)} className="text-xs text-muted underline">
                  Entfernen
                </button>
              </li>
            ))}
          </ul>
        )}
        <p className="mt-4 text-xs text-muted">
          {props.searched ? (
            <>
              <strong className="font-medium text-fg">Dateisuche aktiv:</strong> {fmt.format(props.fileChars)} Zeichen Dateitext –
              Klatxt sucht pro Frage die passenden Abschnitte heraus – nach Wörtern und nach Bedeutung („Rücksendung“ findet
              auch „Retoure“) – und nennt Datei und Seite. Projektwissen pro Nachricht: höchstens ≈{" "}
              {fmt.format(props.creditsPerMessage)} Credits (bei „Klatxt Pro“ das Dreifache).
              {props.meaning && props.meaning.embedded < props.meaning.total && (
                <>
                  {" "}
                  Bedeutungssuche wird vorbereitet: {fmt.format(props.meaning.embedded)} von {fmt.format(props.meaning.total)}{" "}
                  Abschnitten – bis dahin sucht Klatxt nach Wörtern.
                </>
              )}
            </>
          ) : (
            <>
              Projektwissen pro Nachricht: ≈ {fmt.format(props.creditsPerMessage)} Credits (bei „Klatxt Pro“ das Dreifache).
              {props.truncated &&
                ` Es gehen höchstens ${fmt.format(props.limits.context)} Zeichen mit – Dateien weiter unten werden gekürzt oder weggelassen.`}
            </>
          )}
        </p>
      </section>

      <Skills
        projectId={props.project.id}
        skills={props.skills}
        audit={props.audit}
        limits={props.limits}
        codeCredits={props.codeCreditsPerMessage}
        onError={setError}
      />

      <section className={card}>
        <h2 className="font-semibold">Chats in diesem Projekt</h2>
        {props.chats.length === 0 ? (
          <p className="mt-2 text-sm text-muted">Noch keine.</p>
        ) : (
          <ul className="mt-2 flex flex-col">
            {props.chats.map((c) => (
              <li key={c.id}>
                <Link href={`/c/${c.id}`} className="block truncate rounded-lg px-2 py-1.5 text-sm hover:bg-bg">
                  {c.title ?? "Neue Unterhaltung"}
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>

      <button type="button" onClick={() => void removeProject()} className="self-start text-sm text-warn underline">
        Projekt löschen
      </button>
    </>
  );
}

