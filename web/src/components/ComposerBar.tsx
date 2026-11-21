"use client";

// Leiste unter dem Eingabefeld: Projekt wählen (Chat und Code), im Code-Bereich zusätzlich der lokale
// Arbeitsordner und das GitHub-Repo des Projekts.
import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";
import { safeRelPath } from "@/lib/code-path";
import {
  downloadFile,
  fileExists,
  folderScope,
  folderSupported,
  forgetFolder,
  loadFolder,
  pickFolder,
  writeFile,
  type DirHandle,
  ensureWrite,
} from "@/lib/local-folder";
import type { Mode } from "@/lib/models";
import { linkRepo, RepoPicker, type GithubState } from "./RepoPicker";

export type UiProject = {
  id: string;
  name: string;
  github?: { repo: string; branch: string | null; syncedAt: string | null } | null;
};

export const DRAFT_KEY = "klatxt.entwurf";

/** Wechsel in ein anderes Projekt (neuer Chat); der getippte Text geht mit. */
function goTo(url: string, draft: string) {
  try {
    if (draft.trim()) sessionStorage.setItem(DRAFT_KEY, draft);
  } catch {
    // ohne Speicher geht der Entwurf verloren
  }
  window.location.href = url;
}
const newChatUrl = (projectId: string | null, mode: Mode) => {
  const q = new URLSearchParams();
  if (projectId) q.set("projekt", projectId);
  if (mode === "code") q.set("modus", "code");
  const s = q.toString();
  return s ? `/?${s}` : "/";
};

// --- Lokaler Ordner ----------------------------------------------------------------------------

export type LocalFolder = {
  supported: boolean;
  name: string | null;
  choose: () => Promise<void>;
  forget: () => Promise<void>;
  /** Speichert eine Datei; ohne Ordner als Download. Liefert eine Rückmeldung zum Anzeigen. */
  save: (path: string, code: string) => Promise<string>;
};

export function useLocalFolder(projectId: string | null): LocalFolder {
  const scope = folderScope(projectId);
  const [handle, setHandle] = useState<DirHandle | null>(null);
  const [supported, setSupported] = useState(false);

  useEffect(() => {
    setSupported(folderSupported());
    if (folderSupported()) void loadFolder(scope).then(setHandle);
  }, [scope]);

  const choose = useCallback(async () => {
    const h = await pickFolder(scope);
    if (h) setHandle(h);
  }, [scope]);

  const forget = useCallback(async () => {
    await forgetFolder(scope);
    setHandle(null);
  }, [scope]);

  // Der gerade gültige Ordner – auch für Aufrufe aus einer älteren Darstellung („Alle Dateien
  // speichern“ ruft save mehrfach nacheinander auf und soll nur einmal nach dem Ordner fragen).
  const handleRef = useRef<DirHandle | null>(null);
  useEffect(() => {
    handleRef.current = handle;
  }, [handle]);

  const save = useCallback(
    async (rawPath: string, code: string) => {
      const path = safeRelPath(rawPath);
      if (!path) return "Ungültiger Dateipfad.";
      let h = handleRef.current;
      if (!h && folderSupported()) {
        h = await pickFolder(scope);
        if (h) {
          handleRef.current = h;
          setHandle(h);
        } else return "Kein Ordner gewählt.";
      }
      if (!h) {
        downloadFile(path, code);
        return `„${path.split("/").at(-1)}“ heruntergeladen.`;
      }
      try {
        // Erst das Schreibrecht: Ohne es meldet der Browser jede Datei als „nicht vorhanden“ und
        // die Frage vor dem Überschreiben fiele aus (z. B. beim ersten Speichern nach dem Neuladen).
        if (!(await ensureWrite(h))) return "Der Browser hat den Schreibzugriff auf den Ordner nicht erlaubt.";
        if ((await fileExists(h, path)) && !window.confirm(`„${path}“ gibt es in „${h.name}“ schon. Überschreiben?`)) return "Nicht überschrieben.";
        await writeFile(h, path, code);
        return `Gespeichert: ${h.name}/${path}`;
      } catch (err) {
        return (err as Error).message || "Konnte nicht speichern.";
      }
    },
    [scope],
  );

  return { supported, name: handle?.name ?? null, choose, forget, save };
}

// --- Bausteine ---------------------------------------------------------------------------------

function useOutside(open: boolean, close: () => void) {
  const ref = useRef<HTMLDivElement | null>(null);
  useEffect(() => {
    if (!open) return;
    const onDown = (e: MouseEvent) => ref.current && !ref.current.contains(e.target as Node) && close();
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && close();
    document.addEventListener("mousedown", onDown);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onDown);
      document.removeEventListener("keydown", onKey);
    };
  }, [open, close]);
  return ref;
}

const chip =
  "flex max-w-48 items-center gap-1.5 rounded-lg px-2 py-1 text-xs text-muted hover:bg-bg hover:text-fg aria-expanded:bg-bg aria-expanded:text-fg disabled:opacity-50";
const menu = "absolute bottom-full left-0 z-40 mb-1 flex max-h-80 w-64 flex-col overflow-y-auto rounded-xl border border-line bg-panel p-1 text-sm shadow-lg";
const item = "flex w-full items-center gap-2 truncate rounded-lg px-2 py-1.5 text-left hover:bg-bubble";

function Menu(props: { label: React.ReactNode; title: string; children: (close: () => void) => React.ReactNode; disabled?: boolean }) {
  const [open, setOpen] = useState(false);
  const close = useCallback(() => setOpen(false), []);
  const ref = useOutside(open, close);
  return (
    <div ref={ref} className="relative">
      <button type="button" className={chip} title={props.title} aria-haspopup="menu" aria-expanded={open} disabled={props.disabled} onClick={() => setOpen((v) => !v)}>
        {props.label}
      </button>
      {open && (
        <div role="menu" className={menu}>
          {props.children(close)}
        </div>
      )}
    </div>
  );
}

// --- Leiste ------------------------------------------------------------------------------------

export function ComposerBar(props: {
  mode: Mode;
  projects: { id: string; name: string }[];
  project: UiProject | null;
  /** Bestehender Chat: Projekt steht fest */
  locked: boolean;
  draft: string;
  folder: LocalFolder;
  github: GithubState;
  onInfo: (text: string) => void;
  /** Websuche für die nächsten Nachrichten */
  web: boolean;
  onToggleWeb: () => void;
  /** Gegenrede-Modus (nur im Chat-Bereich) */
  gegenrede: boolean;
  onToggleGegenrede: () => void;
}) {
  const { mode, project, folder } = props;
  const [picker, setPicker] = useState(false);
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const here = typeof window !== "undefined" ? window.location.pathname + window.location.search : "/";

  async function newProject(name = "Neues Projekt"): Promise<string | null> {
    const res = await fetch("/api/projects", {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ name: name.slice(0, 120) }),
    });
    if (!res.ok) {
      const b = (await res.json().catch(() => ({}))) as { error?: { message?: string } };
      props.onInfo(b.error?.message ?? "Das Projekt konnte nicht angelegt werden.");
      return null;
    }
    return ((await res.json()) as { id: string }).id;
  }

  async function pickRepo(repo: string, branch: string) {
    setBusy("repo");
    setError(null);
    let pid = project?.id ?? null;
    let created = false;
    if (!pid) {
      pid = await newProject(repo.replace(/^https?:\/\/(www\.)?github\.com\//, "").split("/").slice(-1)[0] || "GitHub-Projekt");
      created = true;
      if (!pid) {
        setBusy(null);
        return;
      }
    }
    const r = await linkRepo(pid, repo, branch);
    setBusy(null);
    if (r.error) {
      setError(created ? `${r.error} (Das Projekt ist angelegt – du findest es links unter Projekte.)` : r.error);
      return;
    }
    setPicker(false);
    goTo(newChatUrl(pid, "code"), props.draft);
  }

  async function resync() {
    if (!project) return;
    setBusy("sync");
    const r = await linkRepo(project.id);
    setBusy(null);
    props.onInfo(r.error ?? (r.unchanged ? "Das Repo ist schon auf dem neuesten Stand." : `Neu eingelesen: ${r.files ?? 0} Dateien.`));
  }

  async function unlink() {
    if (!project || !window.confirm("Repo vom Projekt lösen? Der eingelesene Code wird aus dem Projekt entfernt.")) return;
    await fetch(`/api/projects/${project.id}/github`, { method: "DELETE" });
    window.location.reload();
  }

  return (
    <div className="flex flex-wrap items-center gap-0.5">
      {/* Projekt */}
      {props.locked ? (
        project && (
          <Link href={`/p/${project.id}`} className={chip} title="Projekt dieses Chats">
            <IconFolderStack /> <span className="truncate">{project.name}</span>
          </Link>
        )
      ) : (
        <Menu
          title="Projekt wählen – Anweisungen und Dateien gehen in jeden Chat mit"
          label={
            <>
              <IconFolderStack /> <span className="truncate">{project ? project.name : "Projekt"}</span> <IconChevron />
            </>
          }
        >
          {(close) => (
            <>
              <button type="button" role="menuitem" className={item} onClick={() => (close(), project && goTo(newChatUrl(null, mode), props.draft))}>
                <span className="w-4">{project ? "" : "✓"}</span> Kein Projekt
              </button>
              {props.projects.map((p) => (
                <button
                  key={p.id}
                  type="button"
                  role="menuitem"
                  className={item}
                  onClick={() => (close(), p.id !== project?.id && goTo(newChatUrl(p.id, mode), props.draft))}
                >
                  <span className="w-4 shrink-0">{p.id === project?.id ? "✓" : ""}</span> <span className="truncate">{p.name}</span>
                </button>
              ))}
              <div className="my-1 h-px bg-line" />
              <button
                type="button"
                role="menuitem"
                className={item}
                onClick={() => {
                  close();
                  void newProject().then((id) => id && (window.location.href = `/p/${id}`));
                }}
              >
                <span className="w-4">+</span> Neues Projekt
              </button>
            </>
          )}
        </Menu>
      )}

      {/* Websuche */}
      <button
        type="button"
        aria-pressed={props.web}
        onClick={props.onToggleWeb}
        title={props.web ? "Websuche immer an – Klatxt sucht vor jeder Antwort im Web" : "Websuche automatisch bei Fragen nach aktuellen Daten – anklicken, um immer zu suchen"}
        className={`${chip} ${props.web ? "bg-brand-soft text-fg" : ""}`}
      >
        <IconGlobe /> {props.web ? "Web: immer" : "Web: auto"}
      </button>

      {mode === "chat" && (
        <button
          type="button"
          aria-pressed={props.gegenrede}
          onClick={props.onToggleGegenrede}
          title={
            props.gegenrede
              ? "Gegenrede an – Klatxt hält gegen deine These. Anklicken zum Ausschalten"
              : "Gegenrede: Klatxt gibt deine These fair wieder und hält mit Gegenargumenten dagegen"
          }
          className={`${chip} ${props.gegenrede ? "bg-brand-soft text-fg" : ""}`}
        >
          <IconGegenrede /> Gegenrede
        </button>
      )}

      {mode === "code" && (
        <>
          {/* Lokaler Ordner */}
          {folder.supported ? (
            <Menu
              title={folder.name ? `Codeblöcke werden in „${folder.name}“ gespeichert` : "Lokalen Ordner wählen, um Code direkt zu speichern"}
              label={
                <>
                  <IconFolder /> <span className="truncate">{folder.name ?? "Ordner"}</span> <IconChevron />
                </>
              }
            >
              {(close) => (
                <>
                  <p className="px-2 py-1.5 text-xs text-muted">
                    Klatxt speichert Codeblöcke auf Knopfdruck in diesen Ordner auf deinem Rechner. Der Zugriff bleibt in deinem
                    Browser.
                  </p>
                  <button type="button" role="menuitem" className={item} onClick={() => (close(), void folder.choose())}>
                    {folder.name ? "Anderen Ordner wählen …" : "Ordner wählen …"}
                  </button>
                  {folder.name && (
                    <button type="button" role="menuitem" className={item} onClick={() => (close(), void folder.forget())}>
                      Ordner trennen
                    </button>
                  )}
                </>
              )}
            </Menu>
          ) : (
            <span className={chip} title="Lokale Ordner gehen in Chrome, Edge und Opera. Hier lädt „Speichern“ die Datei herunter.">
              <IconFolder /> Download
            </span>
          )}

          {/* GitHub-Repo */}
          {project?.github ? (
            <Menu
              title={`Code aus ${project.github.repo} geht als Projektwissen mit`}
              disabled={busy !== null}
              label={
                <>
                  <IconGithub /> <span className="truncate">{busy === "sync" ? "Lese ein …" : project.github.repo}</span> <IconChevron />
                </>
              }
            >
              {(close) => (
                <>
                  <p className="px-2 py-1.5 text-xs text-muted">
                    Branch {project.github!.branch ?? "Standard"}
                    {project.github!.syncedAt ? ` · eingelesen ${new Date(project.github!.syncedAt).toLocaleString("de-DE", { dateStyle: "short", timeStyle: "short" })}` : ""}
                  </p>
                  <button type="button" role="menuitem" className={item} onClick={() => (close(), void resync())}>
                    Neu einlesen
                  </button>
                  <button type="button" role="menuitem" className={item} onClick={() => (close(), setPicker(true))}>
                    Anderes Repo …
                  </button>
                  <a role="menuitem" className={item} href={`https://github.com/${project.github!.repo}`} target="_blank" rel="noopener noreferrer">
                    Auf GitHub öffnen ↗
                  </a>
                  <button type="button" role="menuitem" className={item} onClick={() => (close(), void unlink())}>
                    Repo lösen
                  </button>
                </>
              )}
            </Menu>
          ) : (
            <button type="button" className={chip} onClick={() => setPicker(true)} title="GitHub-Repo als Projektwissen verbinden">
              <IconGithub /> Repo
            </button>
          )}
        </>
      )}

      {picker && (
        <RepoPicker
          github={props.github}
          nextPath={here}
          busy={busy === "repo"}
          error={error}
          onPick={(r, b) => void pickRepo(r, b)}
          onClose={() => (setPicker(false), setError(null))}
        />
      )}
    </div>
  );
}

// --- Symbole -----------------------------------------------------------------------------------

const svg = { width: 14, height: 14, viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: 2, strokeLinecap: "round", strokeLinejoin: "round", "aria-hidden": true } as const;

function IconGegenrede() {
  return (
    <svg {...svg}>
      <path d="M7 7h10l-3-3M17 17H7l3 3" />
    </svg>
  );
}

function IconGlobe() {
  return (
    <svg {...svg}>
      <circle cx="12" cy="12" r="9" />
      <path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" />
    </svg>
  );
}

export function IconFolderStack() {
  return (
    <svg {...svg}>
      <path d="M4 7h16M6 4h12M3 10h18v10H3z" />
    </svg>
  );
}
export function IconFolder() {
  return (
    <svg {...svg}>
      <path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
    </svg>
  );
}
function IconChevron() {
  return (
    <svg {...svg} width={12} height={12}>
      <path d="m6 9 6 6 6-6" />
    </svg>
  );
}
export function IconGithub() {
  return (
    <svg width={14} height={14} viewBox="0 0 24 24" fill="currentColor" aria-hidden>
      <path d="M12 .5a12 12 0 0 0-3.8 23.4c.6.1.8-.3.8-.6v-2.2c-3.3.7-4-1.4-4-1.4-.6-1.4-1.4-1.8-1.4-1.8-1.1-.7.1-.7.1-.7 1.2.1 1.8 1.2 1.8 1.2 1.1 1.8 2.8 1.3 3.5 1 .1-.8.4-1.3.8-1.6-2.7-.3-5.5-1.3-5.5-6 0-1.3.5-2.4 1.2-3.2-.1-.3-.5-1.5.1-3.2 0 0 1-.3 3.3 1.2a11.5 11.5 0 0 1 6 0C17.3 4.7 18.3 5 18.3 5c.7 1.7.2 2.9.1 3.2.8.8 1.2 1.9 1.2 3.2 0 4.6-2.8 5.6-5.5 5.9.4.4.8 1.1.8 2.2v3.3c0 .3.2.7.8.6A12 12 0 0 0 12 .5Z" />
    </svg>
  );
}
