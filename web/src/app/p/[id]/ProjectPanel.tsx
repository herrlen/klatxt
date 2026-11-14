"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { IconGithub } from "@/components/ComposerBar";
import { linkRepo, RepoPicker, type GithubState } from "@/components/RepoPicker";
import { Skills, type AuditRow, type SkillRow } from "./Skills";

type FileRow = { id: string; name: string; kind: string; bytes: number; chars: number; usedChars: number };

type Props = {
  project: { id: string; name: string; instructions: string };
  github: GithubState;
  repo: { repo: string; branch: string | null; sha: string | null; syncedAt: string | null } | null;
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
const KIND: Record<string, string> = { pdf: "PDF", docx: "Word", xlsx: "Excel", text: "Text", repo: "GitHub-Code" };
const when = (iso: string) => new Date(iso).toLocaleString("de-DE", { dateStyle: "medium", timeStyle: "short", timeZone: "Europe/Berlin" });

export function ProjectPanel(props: Props) {
  const router = useRouter();
  const [name, setName] = useState(props.project.name);
  const [instructions, setInstructions] = useState(props.project.instructions);
  const [saved, setSaved] = useState<string | null>(null);
  const [uploading, setUploading] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const fileInput = useRef<HTMLInputElement | null>(null);
  const dirty = instructions !== props.project.instructions;
  const [addOpen, setAddOpen] = useState(false);
  const [paste, setPaste] = useState<{ name: string; text: string } | null>(null);
  const [picker, setPicker] = useState(false);
  const [repoBusy, setRepoBusy] = useState<string | null>(null);
  const [repoError, setRepoError] = useState<string | null>(null);

  // Rückkehr von „GitHub verbinden“: Ergebnis zeigen, bei Erfolg gleich die Repo-Auswahl öffnen
  useEffect(() => {
    const r = new URLSearchParams(window.location.search).get("github");
    if (!r) return;
    window.history.replaceState(null, "", window.location.pathname);
    if (r === "verbunden") {
      setSaved("GitHub ist verbunden.");
      setPicker(true);
    } else if (r === "fehler") setError("GitHub konnte nicht verbunden werden. Bitte versuch es noch einmal.");
  }, []);

  async function pickRepo(repo?: string, branch?: string) {
    setRepoBusy(repo ? "link" : "sync");
    setRepoError(null);
    const r = await linkRepo(props.project.id, repo, branch);
    setRepoBusy(null);
    if (r.error) {
      if (repo) setRepoError(r.error);
      else setError(r.error);
      return;
    }
    setPicker(false);
    setSaved(r.unchanged ? "Das Repo ist schon auf dem neuesten Stand." : `Eingelesen: ${r.files ?? 0} Dateien.`);
    router.refresh();
  }

  async function unlinkRepo() {
    if (!window.confirm("Repo vom Projekt lösen? Der eingelesene Code wird aus dem Projekt entfernt.")) return;
    await fetch(`/api/projects/${props.project.id}/github`, { method: "DELETE" });
    router.refresh();
  }

  async function addText() {
    if (!paste?.text.trim()) return;
    setError(null);
    setUploading(paste.name || "Textinhalt");
    const res = await fetch(`/api/projects/${props.project.id}/files`, {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ name: paste.name.trim() || "Textinhalt", text: paste.text }),
    });
    setUploading(null);
    if (!res.ok) {
      const b = (await res.json().catch(() => ({}))) as { error?: { message?: string } };
      setError(b.error?.message ?? "Konnte nicht gespeichert werden.");
      return;
    }
    setPaste(null);
    router.refresh();
  }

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
    if (f.kind === "repo") return unlinkRepo();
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
  const menuItem = "flex items-center gap-2 rounded-lg px-2 py-1.5 text-left hover:bg-bubble";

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
          <h2 className="font-semibold">Kontext</h2>
          {props.canUpload && (
            <div className="relative">
              <input
                ref={fileInput}
                type="file"
                multiple
                accept=".pdf,.docx,.xlsx,.txt,.md,.csv"
                className="sr-only"
                id="upload"
                tabIndex={-1}
                onChange={(e) => void upload(e.target.files)}
              />
              <button
                type="button"
                aria-haspopup="menu"
                aria-expanded={addOpen}
                disabled={uploading !== null}
                onClick={() => setAddOpen((v) => !v)}
                className="rounded-xl border border-line px-3 py-1.5 text-sm font-medium hover:border-brand disabled:opacity-60"
              >
                {uploading ? `Lese „${uploading}“ …` : "Hinzufügen ▾"}
              </button>
              {addOpen && (
                <div role="menu" className="absolute right-0 z-20 mt-1 flex w-60 flex-col rounded-xl border border-line bg-panel p-1 text-sm shadow-lg">
                  <button type="button" role="menuitem" className={menuItem} onClick={() => (setAddOpen(false), fileInput.current?.click())}>
                    Vom Gerät hochladen
                  </button>
                  <button type="button" role="menuitem" className={menuItem} onClick={() => (setAddOpen(false), setPaste({ name: "", text: "" }))}>
                    Textinhalt hinzufügen
                  </button>
                  <div className="my-1 h-px bg-line" />
                  <button type="button" role="menuitem" className={menuItem} onClick={() => (setAddOpen(false), setPicker(true))}>
                    <IconGithub /> GitHub
                  </button>
                </div>
              )}
            </div>
          )}
        </div>
        <p className="mt-1 text-sm text-muted">
          Dateien (PDF, Word, Excel, .txt, .md, .csv bis 10 MB), eingefügter Text oder der Code eines GitHub-Repos – höchstens{" "}
          {props.limits.files} Einträge und {fmt.format(props.limits.projectChars)} Zeichen. Klatxt speichert nur den Text, nicht die Datei.
        </p>
        {paste && (
          <form
            className="mt-3 flex flex-col gap-2 rounded-xl border border-line bg-bg p-3"
            onSubmit={(e) => {
              e.preventDefault();
              void addText();
            }}
          >
            <label className="sr-only" htmlFor="paste-name">Name</label>
            <input
              id="paste-name"
              value={paste.name}
              maxLength={200}
              onChange={(e) => setPaste({ ...paste, name: e.target.value })}
              placeholder="Name, z. B. Styleguide"
              className="rounded-lg border border-line bg-bubble px-3 py-1.5 text-sm focus:border-brand focus:outline-none"
            />
            <label className="sr-only" htmlFor="paste-text">Text</label>
            <textarea
              id="paste-text"
              value={paste.text}
              maxLength={200_000}
              rows={6}
              autoFocus
              onChange={(e) => setPaste({ ...paste, text: e.target.value })}
              placeholder="Text hier einfügen …"
              className="rounded-lg border border-line bg-bubble p-3 text-sm focus:border-brand focus:outline-none"
            />
            <div className="flex justify-end gap-3 text-sm">
              <button type="button" className="underline" onClick={() => setPaste(null)}>
                Abbrechen
              </button>
              <button type="submit" disabled={!paste.text.trim()} className="rounded-lg bg-brand px-3 py-1 font-semibold text-brand-fg disabled:opacity-40">
                Hinzufügen
              </button>
            </div>
          </form>
        )}
        {props.repo && (
          <div className="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line bg-bg px-3 py-2 text-sm">
            <div className="flex min-w-0 items-center gap-2">
              <IconGithub />
              <div className="min-w-0">
                <a href={`https://github.com/${props.repo.repo}`} target="_blank" rel="noopener noreferrer" className="block truncate font-medium underline">
                  {props.repo.repo}
                </a>
                <div className="text-xs text-muted">
                  Branch {props.repo.branch ?? "Standard"}
                  {props.repo.sha ? ` · Commit ${props.repo.sha.slice(0, 7)}` : ""}
                  {props.repo.syncedAt ? ` · eingelesen ${when(props.repo.syncedAt)}` : ""}
                </div>
              </div>
            </div>
            <div className="flex gap-3 text-xs">
              <button type="button" disabled={repoBusy !== null} onClick={() => void pickRepo()} className="underline disabled:opacity-50">
                {repoBusy === "sync" ? "Lese ein …" : "Neu einlesen"}
              </button>
              <button type="button" onClick={() => void unlinkRepo()} className="text-muted underline">
                Lösen
              </button>
            </div>
          </div>
        )}
        {picker && (
          <RepoPicker
            github={props.github}
            nextPath={`/p/${props.project.id}`}
            busy={repoBusy === "link"}
            error={repoError}
            onPick={(r, b) => void pickRepo(r, b)}
            onClose={() => (setPicker(false), setRepoError(null))}
          />
        )}
        {!props.canUpload && (
          <p className="mt-3 rounded-lg bg-brand-soft px-3 py-2 text-sm">
            Dateien, Text und GitHub-Code im Projekt gibt es ab <strong>Klatxt Pro</strong>. Anweisungen kannst du in jedem Tarif hinterlegen.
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
                  {f.kind === "repo" ? "Lösen" : "Entfernen"}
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

