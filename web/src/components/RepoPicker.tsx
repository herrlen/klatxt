"use client";

// Auswahl eines GitHub-Repos: Liste aus dem verbundenen Konto oder Eingabe „besitzer/name“
// (öffentliche Repos gehen auch ohne Verbindung).
import { useEffect, useMemo, useState } from "react";

export type GithubState = { enabled: boolean; login: string | null };
type Repo = { fullName: string; private: boolean; defaultBranch: string; description: string | null };

export function RepoPicker(props: {
  github: GithubState;
  /** Rücksprung nach „GitHub verbinden“ */
  nextPath: string;
  busy?: boolean;
  error?: string | null;
  onPick: (repo: string, branch: string) => void;
  onClose: () => void;
}) {
  const [repos, setRepos] = useState<Repo[] | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);
  const [q, setQ] = useState("");
  const [manual, setManual] = useState("");
  const [branch, setBranch] = useState("");

  useEffect(() => {
    if (!props.github.login) return;
    let alive = true;
    fetch("/api/github/repos", { cache: "no-store" })
      .then(async (r) => {
        const b = (await r.json()) as { repos?: Repo[]; error?: { message?: string } };
        if (!alive) return;
        if (!r.ok) setLoadError(b.error?.message ?? "Repos konnten nicht geladen werden.");
        else setRepos(b.repos ?? []);
      })
      .catch(() => alive && setLoadError("Repos konnten nicht geladen werden."));
    return () => {
      alive = false;
    };
  }, [props.github.login]);

  const shown = useMemo(() => {
    const s = q.trim().toLowerCase();
    return (repos ?? []).filter((r) => !s || r.fullName.toLowerCase().includes(s)).slice(0, 50);
  }, [repos, q]);

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => e.key === "Escape" && props.onClose();
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [props]);

  return (
    <div className="fixed inset-0 z-50 grid place-items-center bg-black/40 p-4" onClick={props.onClose}>
      <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="repo-picker-title"
        className="flex max-h-[85dvh] w-full max-w-lg flex-col gap-3 rounded-2xl border border-line bg-panel p-5 text-sm shadow-xl"
        onClick={(e) => e.stopPropagation()}
      >
        <div className="flex items-center justify-between gap-3">
          <h2 id="repo-picker-title" className="font-semibold">
            GitHub-Repo verbinden
          </h2>
          <button type="button" onClick={props.onClose} className="rounded-lg px-2 text-muted" aria-label="Schließen">
            ✕
          </button>
        </div>
        <p className="text-muted">
          Klatxt liest den Code des Repos ein und durchsucht ihn bei jeder Frage. Gespeichert wird nur der Text, ohne
          Abhängigkeiten, Build-Ordner und .env-Dateien. Ab Klatxt Pro.
        </p>

        {props.github.login ? (
          <>
            <div className="flex items-center justify-between text-xs text-muted">
              <span>
                Verbunden als <strong className="text-fg">{props.github.login}</strong>
              </span>
              <a href="/konto#github" className="underline">
                Verwalten
              </a>
            </div>
            <label className="sr-only" htmlFor="repo-search">
              Repos durchsuchen
            </label>
            <input
              id="repo-search"
              value={q}
              onChange={(e) => setQ(e.target.value)}
              placeholder="Repositories durchsuchen"
              autoFocus
              className="rounded-xl border border-line bg-bg px-3 py-2 focus:border-brand focus:outline-none"
            />
            <ul className="min-h-24 flex-1 overflow-y-auto rounded-xl border border-line">
              {repos === null && !loadError && <li className="px-3 py-2 text-muted">Lade Repos …</li>}
              {loadError && <li className="px-3 py-2 text-warn">{loadError}</li>}
              {repos !== null && shown.length === 0 && <li className="px-3 py-2 text-muted">Keine Treffer.</li>}
              {shown.map((r) => (
                <li key={r.fullName}>
                  <button
                    type="button"
                    disabled={props.busy}
                    onClick={() => props.onPick(r.fullName, branch.trim() || r.defaultBranch)}
                    className="flex w-full items-center justify-between gap-2 px-3 py-2 text-left hover:bg-bubble disabled:opacity-50"
                  >
                    <span className="min-w-0 truncate">{r.fullName}</span>
                    {r.private && <span className="shrink-0 rounded bg-bg px-1.5 text-[10px] text-muted uppercase">privat</span>}
                  </button>
                </li>
              ))}
            </ul>
          </>
        ) : props.github.enabled ? (
          <a
            href={`/api/github/connect?next=${encodeURIComponent(props.nextPath)}`}
            className="rounded-xl bg-brand px-4 py-2 text-center font-semibold text-brand-fg"
          >
            GitHub verbinden – auch private Repos
          </a>
        ) : (
          <p className="rounded-lg bg-bg px-3 py-2 text-muted">
            Die Verbindung zu GitHub-Konten ist noch nicht eingerichtet. Öffentliche Repos kannst du unten eintragen.
          </p>
        )}

        <form
          className="flex flex-col gap-2 border-t border-line pt-3"
          onSubmit={(e) => {
            e.preventDefault();
            if (manual.trim()) props.onPick(manual.trim(), branch.trim());
          }}
        >
          <label htmlFor="repo-manual" className="text-xs text-muted">
            Oder direkt eintragen (besitzer/name oder github.com-Adresse)
          </label>
          <div className="flex gap-2">
            <input
              id="repo-manual"
              value={manual}
              onChange={(e) => setManual(e.target.value)}
              placeholder="z. B. vercel/next.js"
              className="min-w-0 flex-1 rounded-xl border border-line bg-bg px-3 py-2 focus:border-brand focus:outline-none"
            />
            <label className="sr-only" htmlFor="repo-branch">
              Branch
            </label>
            <input
              id="repo-branch"
              value={branch}
              onChange={(e) => setBranch(e.target.value)}
              placeholder="Branch (optional)"
              className="w-32 rounded-xl border border-line bg-bg px-3 py-2 focus:border-brand focus:outline-none"
            />
          </div>
          <button
            type="submit"
            disabled={!manual.trim() || props.busy}
            className="self-end rounded-xl bg-brand px-4 py-2 font-semibold text-brand-fg disabled:opacity-40"
          >
            Einlesen
          </button>
        </form>
        {props.busy && <p role="status" className="text-muted">Lese das Repo ein – das kann bei großen Repos eine Minute dauern …</p>}
        {props.error && (
          <p role="alert" className="rounded-lg bg-warn-soft px-3 py-2 text-warn">
            {props.error}
          </p>
        )}
      </div>
    </div>
  );
}

/** Repo mit einem Projekt verknüpfen bzw. neu einlesen. Liefert eine Fehlermeldung oder null. */
export async function linkRepo(projectId: string, repo?: string, branch?: string): Promise<{ error: string | null; unchanged?: boolean; files?: number }> {
  try {
    const res = await fetch(`/api/projects/${projectId}/github`, {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ repo, branch: branch || undefined }),
    });
    const b = (await res.json().catch(() => ({}))) as { error?: { message?: string }; unchanged?: boolean; files?: number };
    if (!res.ok) return { error: b.error?.message ?? "Das Repo konnte nicht eingelesen werden." };
    return { error: null, unchanged: b.unchanged, files: b.files };
  } catch {
    return { error: "Die Verbindung ist abgebrochen. Bitte versuch es noch einmal." };
  }
}
