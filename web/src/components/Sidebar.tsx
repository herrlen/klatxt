"use client";

// Linke Seitenleiste: Bereich, neue Unterhaltung, Suche, Projekte, Verlauf, Konto.
// Läuft im Chat (ChatApp) und auf den übrigen Seiten (AppShell), damit die Navigation bleibt.
import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { authClient } from "@/lib/auth-client";
import { CONSENT_OPEN_EVENT } from "@/lib/consent";
import type { Mode } from "@/lib/models";
import { IconFolderStack } from "./ComposerBar";
import { Logo } from "./Logo";

export type UiConversation = { id: string; title: string | null; mode: Mode };
type SearchHit = { id: string; title: string | null; mode: Mode; snippet: string | null };

const SIDEBAR_KEY = "klatxt.seitenleiste";
export const homeUrl = (m: Mode) => (m === "code" ? "/?modus=code" : "/");

export type SidebarProps = {
  user: { name: string; email: string };
  conversations: UiConversation[];
  projects: { id: string; name: string }[];
  legalLive?: boolean;
  mode: Mode;
  /** Hervorgehoben: aktueller Chat bzw. aktuelles Projekt */
  activeConversationId: string | null;
  activeProjectId: string | null;
  /** Mobil: Seitenleiste als Vollbild offen */
  menuOpen: boolean;
  setMenuOpen: (open: boolean) => void;
  onNewChat: (mode?: Mode) => void;
  onRemoveConversation: (id: string) => void;
};

export function Sidebar(props: SidebarProps) {
  const { mode, menuOpen, setMenuOpen } = props;
  const newChat = props.onNewChat;
  const removeConversation = props.onRemoveConversation;
  const conversations = props.conversations;
  const convId = props.activeConversationId;
  const [collapsed, setCollapsed] = useState(false);
  const [query, setQuery] = useState("");
  const [hits, setHits] = useState<SearchHit[] | null>(null);
  const searchRef = useRef<HTMLInputElement | null>(null);

  // Eingeklappte Seitenleiste merken (nur dieser Browser)
  useEffect(() => {
    try {
      setCollapsed(localStorage.getItem(SIDEBAR_KEY) === "zu");
    } catch {
      // ohne Speicher: ausgeklappt
    }
  }, []);
  function toggleSidebar(next: boolean) {
    setCollapsed(next);
    try {
      localStorage.setItem(SIDEBAR_KEY, next ? "zu" : "auf");
    } catch {
      // egal
    }
  }

  // Suche in Titeln und Nachrichten, leicht verzögert
  useEffect(() => {
    const q = query.trim();
    if (q.length < 2) {
      setHits(null);
      return;
    }
    const ctrl = new AbortController();
    const timer = setTimeout(() => {
      fetch(`/api/search?q=${encodeURIComponent(q)}`, { signal: ctrl.signal, cache: "no-store" })
        .then((r) => (r.ok ? (r.json() as Promise<{ hits: SearchHit[] }>) : { hits: [] }))
        .then((b) => setHits(b.hits))
        .catch(() => {});
    }, 250);
    return () => {
      clearTimeout(timer);
      ctrl.abort();
    };
  }, [query]);

  function openSearch() {
    toggleSidebar(false);
    setMenuOpen(true);
    setTimeout(() => searchRef.current?.focus(), 0);
  }

  async function newProject() {
    const res = await fetch("/api/projects", {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ name: "Neues Projekt" }),
    });
    if (res.ok) window.location.href = `/p/${((await res.json()) as { id: string }).id}`;
  }

  const visible = conversations.filter((c) => c.mode === mode);

  return (
    <>
      {/* Eingeklappte Seitenleiste (nur Desktop) */}
      {collapsed && (
        <aside className="hidden w-14 flex-col items-center gap-1 border-r border-line bg-panel py-3 md:flex" aria-label="Seitenleiste (eingeklappt)">
          <IconButton label="Seitenleiste ausklappen" onClick={() => toggleSidebar(false)}>
            <IconSidebar />
          </IconButton>
          <button
            type="button"
            onClick={() => newChat()}
            aria-label="Neue Unterhaltung"
            title="Neue Unterhaltung"
            className="mt-2 grid size-9 place-items-center rounded-full bg-brand text-brand-fg hover:opacity-90"
          >
            <IconPlus />
          </button>
          <IconButton label="Suchen" onClick={openSearch}>
            <IconSearch />
          </IconButton>
          <div className="my-2 h-px w-8 bg-line" />
          <IconButton label="Chat" active={mode === "chat"} onClick={() => mode !== "chat" && newChat("chat")}>
            <IconChat />
          </IconButton>
          <IconButton label="Code" active={mode === "code"} onClick={() => mode !== "code" && newChat("code")}>
            <IconCode />
          </IconButton>
          <IconButton label="Projekte" active={props.activeProjectId !== null} onClick={() => toggleSidebar(false)}>
            <IconFolderStack />
          </IconButton>
          <Link
            href="/konto"
            title="Konto & Daten"
            aria-label="Konto & Daten"
            className="mt-auto grid size-9 place-items-center rounded-full bg-brand-soft text-sm font-semibold"
          >
            {props.user.name.trim().charAt(0).toUpperCase() || "?"}
          </Link>
        </aside>
      )}

      {/* Seitenleiste */}
      <aside
        className={`${menuOpen ? "flex" : "hidden"} fixed inset-0 z-30 w-full flex-col border-r border-line bg-panel ${collapsed ? "md:hidden" : "md:static md:flex md:w-72"}`}
        aria-label="Unterhaltungen"
      >
        <div className="flex items-center justify-between gap-2 p-3">
          <Link href={homeUrl(mode)} onClick={(e) => { e.preventDefault(); newChat(); }} className="flex items-center gap-2 font-semibold">
            <Logo className="size-7" /> Klatxt
          </Link>
          <div className="flex items-center gap-1">
            <div className="flex rounded-xl bg-bg p-0.5" role="group" aria-label="Bereich">
              <ModeButton label="Chat" active={mode === "chat"} onClick={() => mode !== "chat" && newChat("chat")}>
                <IconChat />
              </ModeButton>
              <ModeButton label="Code" active={mode === "code"} onClick={() => mode !== "code" && newChat("code")}>
                <IconCode />
              </ModeButton>
            </div>
            <span className="hidden md:inline">
              <IconButton label="Seitenleiste einklappen" onClick={() => toggleSidebar(true)}>
                <IconSidebar />
              </IconButton>
            </span>
            <button type="button" className="rounded-lg p-2 text-muted md:hidden" onClick={() => setMenuOpen(false)} aria-label="Menü schließen">
              ✕
            </button>
          </div>
        </div>
        <div className="flex flex-col gap-1 px-3">
          <button
            type="button"
            onClick={() => newChat()}
            className="flex w-full items-center gap-2 rounded-xl bg-brand px-3 py-2 text-left text-sm font-semibold text-brand-fg hover:opacity-90"
          >
            <IconPlus /> {mode === "code" ? "Neue Code-Unterhaltung" : "Neue Unterhaltung"}
          </button>
          <div className="flex items-center gap-2 rounded-xl px-3 py-1.5 text-sm focus-within:bg-bubble hover:bg-bubble">
            <span className="text-muted"><IconSearch /></span>
            <label className="sr-only" htmlFor="search">Unterhaltungen durchsuchen</label>
            <input
              id="search"
              ref={searchRef}
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              onKeyDown={(e) => e.key === "Escape" && setQuery("")}
              placeholder="Suchen"
              maxLength={100}
              autoComplete="off"
              className="min-w-0 flex-1 bg-transparent py-0.5 outline-none placeholder:text-fg focus:placeholder:text-muted focus-visible:outline-none"
            />
          </div>
        </div>
        <nav className="mt-3 flex-1 overflow-y-auto px-2 pb-3">
          {query.trim() ? (
            <SearchResults query={query.trim()} hits={hits} conversations={conversations} activeId={convId} />
          ) : (
            <>
              <div className="mb-1 flex items-center justify-between px-2">
                <h2 className="text-xs font-semibold tracking-wide text-muted uppercase">Projekte</h2>
                <button type="button" onClick={() => void newProject()} className="text-xs text-muted underline">
                  + Neu
                </button>
              </div>
              <ul className="mb-4 flex flex-col gap-0.5">
                {props.projects.length === 0 && <li className="px-2 text-sm text-muted">Noch keine Projekte.</li>}
                {props.projects.map((p) => (
                  <li key={p.id}>
                    <Link
                      href={`/p/${p.id}`}
                      className={`block truncate rounded-lg px-2 py-1.5 text-sm ${p.id === props.activeProjectId ? "bg-brand-soft font-medium" : "hover:bg-bubble"}`}
                    >
                      ▸ {p.name}
                    </Link>
                  </li>
                ))}
              </ul>
              <h2 className="mb-1 px-2 text-xs font-semibold tracking-wide text-muted uppercase">
                {mode === "code" ? "Code-Unterhaltungen" : "Unterhaltungen"}
              </h2>
              {visible.length === 0 && <p className="px-2 text-sm text-muted">Noch keine Unterhaltungen.</p>}
              <ul className="flex flex-col gap-0.5">
                {visible.map((c) => (
                  <li key={c.id} className="group flex items-center">
                    <Link
                      href={`/c/${c.id}`}
                      className={`min-w-0 flex-1 truncate rounded-lg px-2 py-2 text-sm ${c.id === convId ? "bg-brand-soft font-medium" : "hover:bg-bubble"}`}
                    >
                      {c.title ?? "Neue Unterhaltung"}
                    </Link>
                    <button
                      type="button"
                      onClick={() => void removeConversation(c.id)}
                      className="ml-1 rounded-md px-2 py-1 text-xs text-muted opacity-100 hover:text-fg md:opacity-0 md:group-hover:opacity-100 md:focus:opacity-100"
                      aria-label={`„${c.title ?? "Neue Unterhaltung"}“ löschen`}
                    >
                      Löschen
                    </button>
                  </li>
                ))}
              </ul>
            </>
          )}
        </nav>
        <div className="border-t border-line p-3 text-sm">
          <div className="truncate font-medium">{props.user.name}</div>
          <div className="truncate text-xs text-muted">{props.user.email}</div>
          <div className="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted">
            <Link href="/konto" className="underline">
              Konto &amp; Daten
            </Link>
            <Link href="/tarife" className="underline">
              Tarif
            </Link>
            <button type="button" className="underline" onClick={() => window.dispatchEvent(new Event(CONSENT_OPEN_EVENT))}>
              Statistik
            </button>
            {props.legalLive && (
              <Link href="/sicherheit" className="underline">
                KI &amp; Sicherheit
              </Link>
            )}
            <button
              type="button"
              className="underline"
              onClick={() => void authClient.signOut().then(() => (window.location.href = "/login"))}
            >
              Abmelden
            </button>
          </div>
        </div>
      </aside>
    </>
  );
}

function SearchResults({
  query,
  hits,
  conversations,
  activeId,
}: {
  query: string;
  hits: SearchHit[] | null;
  conversations: UiConversation[];
  activeId: string | null;
}) {
  // Sofort: Titel aus der Liste; dazu die Treffer im Text vom Server
  const q = query.toLowerCase();
  const local: SearchHit[] = conversations
    .filter((c) => c.title?.toLowerCase().includes(q))
    .map((c) => ({ ...c, snippet: null }));
  const merged = [...local];
  for (const h of hits ?? []) {
    const i = merged.findIndex((m) => m.id === h.id);
    if (i >= 0) merged[i] = { ...merged[i]!, snippet: merged[i]!.snippet ?? h.snippet };
    else merged.push(h);
  }
  return (
    <>
      <h2 className="mb-1 px-2 text-xs font-semibold tracking-wide text-muted uppercase">Treffer</h2>
      {merged.length === 0 && (
        <p className="px-2 text-sm text-muted">{hits === null && query.length >= 2 ? "Suche …" : "Keine Treffer."}</p>
      )}
      <ul className="flex flex-col gap-0.5">
        {merged.map((h) => (
          <li key={h.id}>
            <Link
              href={`/c/${h.id}`}
              className={`block rounded-lg px-2 py-2 text-sm ${h.id === activeId ? "bg-brand-soft" : "hover:bg-bubble"}`}
            >
              <span className="flex items-center gap-2">
                <span className="min-w-0 flex-1 truncate font-medium">{h.title ?? "Neue Unterhaltung"}</span>
                {h.mode === "code" && <span className="rounded bg-bg px-1.5 text-[10px] text-muted uppercase">Code</span>}
              </span>
              {h.snippet && <span className="mt-0.5 line-clamp-2 block text-xs text-muted">{h.snippet}</span>}
            </Link>
          </li>
        ))}
      </ul>
    </>
  );
}

export function IconButton({
  label,
  onClick,
  active,
  children,
}: {
  label: string;
  onClick: () => void;
  active?: boolean;
  children: React.ReactNode;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-label={label}
      aria-pressed={active}
      title={label}
      className={`grid size-9 place-items-center rounded-lg ${active ? "bg-bubble text-fg shadow-sm" : "text-muted hover:bg-bubble hover:text-fg"}`}
    >
      {children}
    </button>
  );
}

function ModeButton({
  label,
  active,
  onClick,
  children,
}: {
  label: string;
  active: boolean;
  onClick: () => void;
  children: React.ReactNode;
}) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={active}
      title={label}
      className={`flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium ${active ? "bg-bubble text-fg shadow-sm" : "text-muted hover:text-fg"}`}
    >
      {children}
      <span>{label}</span>
    </button>
  );
}

const svg = {
  width: 16,
  height: 16,
  viewBox: "0 0 24 24",
  fill: "none",
  stroke: "currentColor",
  strokeWidth: 2,
  strokeLinecap: "round" as const,
  strokeLinejoin: "round" as const,
  "aria-hidden": true,
};

function IconSidebar() {
  return (
    <svg {...svg} width={18} height={18}>
      <rect x="3" y="4" width="18" height="16" rx="3" />
      <path d="M9 4v16" />
    </svg>
  );
}
export function IconPlus() {
  return (
    <svg {...svg}>
      <path d="M12 5v14M5 12h14" />
    </svg>
  );
}
function IconSearch() {
  return (
    <svg {...svg}>
      <circle cx="11" cy="11" r="7" />
      <path d="m20 20-3.5-3.5" />
    </svg>
  );
}
function IconChat() {
  return (
    <svg {...svg}>
      <path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z" />
    </svg>
  );
}
export function IconCode() {
  return (
    <svg {...svg}>
      <path d="m8 7-5 5 5 5M16 7l5 5-5 5M14 4l-4 16" />
    </svg>
  );
}
