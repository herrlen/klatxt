"use client";

import { useEffect, useState } from "react";
import { IconGithub } from "@/components/ComposerBar";
import type { GithubState } from "@/components/RepoPicker";

/** GitHub-Verbindung: für private Repos im Projekt und die Repo-Auswahl im Code-Bereich. */
export function GithubPanel({ github }: { github: GithubState }) {
  const [login, setLogin] = useState(github.login);
  const [msg, setMsg] = useState<string | null>(null);

  useEffect(() => {
    const r = new URLSearchParams(window.location.search).get("github");
    if (!r) return;
    window.history.replaceState(null, "", window.location.pathname + window.location.hash);
    setMsg(r === "verbunden" ? "GitHub ist verbunden." : r === "abgebrochen" ? "Verbinden abgebrochen." : "GitHub konnte nicht verbunden werden.");
  }, []);

  async function disconnect() {
    if (!window.confirm("GitHub trennen? Bereits eingelesener Code bleibt in deinen Projekten, bis du ihn dort löst.")) return;
    const res = await fetch("/api/github", { method: "DELETE" });
    if (res.ok) {
      setLogin(null);
      setMsg("GitHub ist getrennt.");
    }
  }

  return (
    <section id="github" className="scroll-mt-6 rounded-2xl border border-line bg-bubble p-5">
      <h2 className="flex items-center gap-2 font-semibold">
        <IconGithub /> GitHub
      </h2>
      <p className="mt-1 text-sm text-muted">
        Verbinde GitHub, um auch private Repos in Projekte einzulesen. Klatxt liest nur Repos, die du selbst auswählst, und
        schreibt nichts zurück. Öffentliche Repos gehen auch ohne Verbindung.
      </p>
      {msg && <p role="status" className="mt-3 rounded-lg bg-brand-soft px-3 py-2 text-sm">{msg}</p>}
      <div className="mt-3 flex items-center justify-between gap-3 text-sm">
        {login ? (
          <>
            <span>
              Verbunden als <strong>{login}</strong>
            </span>
            <button type="button" onClick={() => void disconnect()} className="text-warn underline">
              Trennen
            </button>
          </>
        ) : github.enabled ? (
          <a href="/api/github/connect?next=%2Fkonto%23github" className="rounded-xl bg-brand px-4 py-2 font-semibold text-brand-fg">
            GitHub verbinden
          </a>
        ) : (
          <span className="text-muted">Die GitHub-Verbindung wird gerade eingerichtet.</span>
        )}
      </div>
    </section>
  );
}
