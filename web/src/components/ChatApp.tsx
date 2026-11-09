"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { authClient } from "@/lib/auth-client";
import { CHOICES, labelOf, MODELS, type Choice, type Mode } from "@/lib/models";
import { MEMORY_MAX_CHARS, normalizeMemory, pruefeEintrag } from "@/lib/memory-rules";
import { RETENTION_OPTIONS } from "@/lib/retention";
import { createSseParser } from "@/lib/sse";
import { Logo } from "./Logo";
import { Markdown } from "./Markdown";

export type UiConversation = { id: string; title: string | null; mode: Mode };
type SearchHit = { id: string; title: string | null; mode: Mode; snippet: string | null };
export type UiMessage = {
  id: string;
  role: "user" | "assistant";
  content: string;
  task?: string | null;
  credits?: number | null;
  status?: "done" | "stopped" | "error" | "streaming";
  /** Modell denkt vor der Antwort nach (nur in der laufenden Ansicht) */
  thinking?: boolean;
  /** Dateisuche: durchsuchte Abschnitte (nur in der laufenden Ansicht) */
  quellen?: { datei: string; abschnitt: string }[];
};
export type UiUsage = {
  tier: string | null;
  period: "day" | "month";
  period_end: string;
  used: number;
  budget: number | null;
  remaining: number | null;
  tasks: string[] | null;
} | null;

type Props = {
  user: { name: string; email: string };
  conversations: UiConversation[];
  conversation: { id: string; title: string | null; model: Choice; retentionDays: number | null } | null;
  messages: UiMessage[];
  usage: UiUsage;
  defaultRetention: number | null;
  projects: { id: string; name: string }[];
  /** Gedächtnis-Status für den Hinweis im Kopf */
  memory?: { enabled: boolean; count: number };
  /** /sicherheit freigeschaltet (Anwaltsfreigabe) – dann Link in der Fußzeile */
  legalLive?: boolean;
  /** Bereich: Chat oder Code */
  mode: Mode;
  /** Projekt des Chats (bzw. für einen neuen Chat) */
  project: { id: string; name: string } | null;
};

const fmt = new Intl.NumberFormat("de-DE");
/** Pflichthinweis nach Art. 50 Abs. 1 AI Act – steht in jeder Chat-Ansicht unter dem Eingabefeld. */
export const KI_HINWEIS = "Du chattest mit einer KI. Antworten können falsch sein – prüfe Wichtiges nach.";
const TIER_LABEL: Record<string, string> = { free: "Free", plus: "Plus", pro: "Pro" };
const EXAMPLES = [
  "Schreib mir eine freundliche Absage auf eine Terminanfrage.",
  "Erklär mir den Unterschied zwischen Brutto und Netto – einfach.",
  "Gib mir drei Ideen für einen Instagram-Post über nachhaltige Mode.",
  "Formuliere diesen Satz professioneller: „Wir melden uns irgendwann.“",
];

const CODE_EXAMPLES = [
  "Schreib eine TypeScript-Funktion, die eine deutsche IBAN prüft.",
  "Erklär mir diesen Fehler: „TypeError: Cannot read properties of undefined“.",
  "Wie lese ich eine CSV-Datei in Python ein und summiere eine Spalte?",
  "Schreib eine SQL-Abfrage: Umsatz pro Monat aus einer Tabelle orders.",
];
const SIDEBAR_KEY = "klatxt.seitenleiste";

export function ChatApp(props: Props) {
  const [conversations, setConversations] = useState(props.conversations);
  const [convId, setConvId] = useState(props.conversation?.id ?? null);
  const [title, setTitle] = useState(props.conversation?.title ?? null);
  const [model, setModel] = useState<Choice>(props.conversation?.model ?? "auto");
  const [messages, setMessages] = useState<UiMessage[]>(props.messages);
  const [usage, setUsage] = useState<UiUsage>(props.usage);
  const [notice, setNotice] = useState<{ code: string; message: string } | null>(null);
  const [input, setInput] = useState("");
  const [streaming, setStreaming] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);
  const [mode, setMode] = useState<Mode>(props.mode);
  const [mem, setMem] = useState(props.memory ?? { enabled: false, count: 0 });
  const [merken, setMerken] = useState<{ id: string; text: string; ziel: "gedaechtnis" | "projekt"; einschalten: boolean } | null>(null);
  const [info, setInfo] = useState<{ text: string; href: string; link: string } | null>(null);
  const [collapsed, setCollapsed] = useState(false);
  const [query, setQuery] = useState("");
  const [hits, setHits] = useState<SearchHit[] | null>(null);
  const searchRef = useRef<HTMLInputElement | null>(null);
  const [ephemeral, setEphemeral] = useState(false);
  const [retention, setRetention] = useState<number | null>(
    props.conversation ? props.conversation.retentionDays : props.defaultRetention,
  );
  const abortRef = useRef<AbortController | null>(null);
  const endRef = useRef<HTMLDivElement | null>(null);
  const textRef = useRef<HTMLTextAreaElement | null>(null);

  useEffect(() => {
    endRef.current?.scrollIntoView({ behavior: streaming ? "auto" : "smooth", block: "end" });
  }, [messages, notice, streaming]);

  useEffect(() => {
    document.title = title ? `${title} – Klatxt` : "Klatxt – KI, betrieben in Deutschland";
  }, [title]);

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

  const allowed = usage?.tasks ?? null;
  const homeUrl = (m: Mode) => (m === "code" ? "/?modus=code" : "/");

  async function refreshUsage() {
    try {
      const res = await fetch("/api/usage", { cache: "no-store" });
      if (res.ok) setUsage((await res.json()) as UiUsage);
    } catch {
      // Anzeige bleibt, wie sie ist
    }
  }

  function newChat(nextMode: Mode = mode) {
    // Aus einem Projekt-Chat führt „Neue Unterhaltung“ zu einem Chat ohne Projekt.
    if (props.project) {
      window.location.href = homeUrl(nextMode);
      return;
    }
    setMode(nextMode);
    abortRef.current?.abort();
    setConvId(null);
    setTitle(null);
    setMessages([]);
    setNotice(null);
    setMenuOpen(false);
    setEphemeral(false);
    setRetention(props.defaultRetention);
    window.history.pushState(null, "", homeUrl(nextMode));
    textRef.current?.focus();
  }

  async function changeRetention(value: number | null) {
    setRetention(value);
    if (!convId) return;
    const res = await fetch(`/api/conversations/${convId}`, {
      method: "PATCH",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ retentionDays: value }),
    });
    if (!res.ok) setNotice({ code: "error", message: "Die Löschfrist konnte nicht gespeichert werden." });
  }

  function startMerken(m: UiMessage) {
    setInfo(null);
    setMerken({ id: m.id, text: normalizeMemory(m.content), ziel: "gedaechtnis", einschalten: false });
  }

  async function saveMerken() {
    if (!merken) return;
    const toProject = merken.ziel === "projekt" && props.project;
    const res = toProject
      ? await fetch(`/api/projects/${props.project!.id}`, {
          method: "PATCH",
          headers: { "content-type": "application/json" },
          body: JSON.stringify({ appendInstructions: merken.text }),
        })
      : await fetch("/api/memory", {
          method: "POST",
          headers: { "content-type": "application/json" },
          body: JSON.stringify({ text: merken.text, quelle: "merken", conversationId: convId ?? undefined }),
        });
    if (!res.ok) {
      const b = (await res.json().catch(() => ({}))) as { error?: { message?: string } };
      setNotice({ code: "error", message: b.error?.message ?? "Konnte nicht gemerkt werden." });
      return;
    }
    if (toProject) {
      setInfo({
        text: `In die Anweisungen von „${props.project!.name}“ übernommen.`,
        href: `/p/${props.project!.id}`,
        link: "Projekt ansehen",
      });
    } else {
      let enabled = mem.enabled;
      if (merken.einschalten && !enabled) {
        const on = await fetch("/api/memory", {
          method: "PUT",
          headers: { "content-type": "application/json" },
          body: JSON.stringify({ enabled: true }),
        });
        enabled = on.ok;
      }
      setMem({ enabled, count: mem.count + 1 });
      setInfo({
        text: enabled
          ? "Gemerkt – gilt ab der nächsten Nachricht in allen Chats."
          : "Gemerkt. Das Gedächtnis ist aus; einschalten kannst du es unter „Konto & Daten“.",
        href: "/konto#gedaechtnis",
        link: "Gedächtnis ansehen",
      });
    }
    setMerken(null);
  }

  async function newProject() {
    const res = await fetch("/api/projects", {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify({ name: "Neues Projekt" }),
    });
    if (res.ok) window.location.href = `/p/${((await res.json()) as { id: string }).id}`;
  }

  async function removeConversation(id: string) {
    if (!window.confirm("Diese Unterhaltung endgültig löschen?")) return;
    const res = await fetch(`/api/conversations/${id}`, { method: "DELETE" });
    if (!res.ok && res.status !== 404) return;
    setConversations((list) => list.filter((c) => c.id !== id));
    if (id === convId) newChat();
  }

  async function send(opts: { text?: string; regenerate?: boolean }) {
    if (streaming) return;
    const text = opts.text?.trim();
    if (!opts.regenerate && !text) return;
    setNotice(null);
    setStreaming(true);

    const placeholder: UiMessage = { id: `pending-${Date.now()}`, role: "assistant", content: "", status: "streaming" };
    const localQuestion: UiMessage = { id: `local-${Date.now()}`, role: "user", content: text ?? "" };
    const before = messages;
    setMessages((list) => {
      let next = list;
      if (opts.regenerate && next.at(-1)?.role === "assistant") next = next.slice(0, -1);
      if (!opts.regenerate) next = [...next, localQuestion];
      return [...next, placeholder];
    });
    if (!opts.regenerate) setInput("");

    const patch = (fn: (m: UiMessage) => UiMessage) =>
      setMessages((list) => list.map((m) => (m.id === placeholder.id ? fn(m) : m)));
    const drop = () => setMessages((list) => list.filter((m) => m.id !== placeholder.id));

    const ctrl = new AbortController();
    abortRef.current = ctrl;
    let activeId = convId;
    try {
      const res = await fetch("/api/chat", {
        method: "POST",
        headers: { "content-type": "application/json" },
        body: JSON.stringify({
          conversationId: ephemeral ? undefined : (convId ?? undefined),
          text,
          model,
          regenerate: opts.regenerate,
          ephemeral: ephemeral || undefined,
          // Im Vergessen-Modus kennt nur der Browser den Verlauf
          history: ephemeral
            ? before.filter((m) => m.content && m.status !== "streaming").map((m) => ({ role: m.role, content: m.content }))
            : undefined,
          retentionDays: !convId && !ephemeral ? retention : undefined,
          projectId: !convId || ephemeral ? props.project?.id : undefined,
          mode: !convId || ephemeral ? mode : undefined,
        }),
        signal: ctrl.signal,
      });
      if (!res.ok || !res.body) {
        const body = (await res.json().catch(() => ({}))) as { error?: { message?: string } };
        if (res.status === 401) window.location.href = "/login";
        setNotice({ code: "error", message: body.error?.message ?? "Da ist etwas schiefgelaufen." });
        // Nichts wurde gespeichert: alten Stand zeigen, Frage zurück ins Eingabefeld
        setMessages(before);
        if (!opts.regenerate && text) setInput(text);
        return;
      }
      const parser = createSseParser((event, raw) => {
        const data = JSON.parse(raw) as Record<string, unknown>;
        if (event === "meta") {
          const id = String(data.conversationId);
          patch((m) => ({
            ...m,
            task: String(data.task),
            ...(Array.isArray(data.quellen) ? { quellen: data.quellen as UiMessage["quellen"] } : {}),
          }));
          // Frage hat jetzt ihre echte ID – damit gibt es „Merken“ auch ohne Neuladen
          if (data.questionId && !opts.regenerate) {
            const qid = String(data.questionId);
            setMessages((list) => list.map((m) => (m.id === localQuestion.id ? { ...m, id: qid } : m)));
          }
          if (!activeId && data.conversationId) {
            activeId = id;
            setConvId(id);
            window.history.replaceState(null, "", `/c/${id}`);
            setConversations((list) => [{ id, title: null, mode }, ...list]);
          }
        } else if (event === "thinking") {
          patch((m) => ({ ...m, thinking: true }));
        } else if (event === "delta") {
          patch((m) => ({ ...m, content: m.content + String(data.text ?? "") }));
        } else if (event === "error") {
          setNotice({ code: String(data.code), message: String(data.message) });
        } else if (event === "done") {
          if (!data.messageId) drop();
          else
            patch((m) => ({
              ...m,
              id: String(data.messageId),
              credits: (data.credits as number | null) ?? null,
              task: String(data.task),
              status: data.status as UiMessage["status"],
            }));
        } else if (event === "title") {
          const t = String(data.title);
          setTitle(t);
          setConversations((list) => list.map((c) => (c.id === activeId ? { ...c, title: t } : c)));
        }
      });
      const reader = res.body.getReader();
      const decoder = new TextDecoder();
      for (;;) {
        const { value, done } = await reader.read();
        if (done) break;
        parser.push(decoder.decode(value, { stream: true }));
      }
      parser.end();
    } catch (err) {
      if ((err as Error).name === "AbortError") {
        setMessages((list) =>
          list
            .map((m) => (m.id === placeholder.id ? { ...m, status: "stopped" as const } : m))
            .filter((m) => !(m.id === placeholder.id && !m.content)),
        );
      } else {
        setNotice({ code: "error", message: "Die Verbindung ist abgebrochen. Bitte versuche es noch einmal." });
        drop();
      }
    } finally {
      abortRef.current = null;
      setStreaming(false);
      if (activeId) {
        const id = activeId;
        setConversations((list) => {
          const item = list.find((c) => c.id === id);
          return item ? [item, ...list.filter((c) => c.id !== id)] : list;
        });
      }
      void refreshUsage();
    }
  }

  const lastAssistant = [...messages].reverse().find((m) => m.role === "assistant");

  // Eingabe für „Merken“: kurz, prüfbar, Ziel wählbar (im Projekt)
  const merkenCheck = merken ? pruefeEintrag(merken.text) : null;
  const renderMerken = () =>
    merken && (
      <div className="mt-2 w-full min-w-72 rounded-xl border border-line bg-bubble p-3 text-left text-sm">
        <label className="text-xs font-medium" htmlFor="merken-text">
          Was soll Klatxt sich merken? Kurz und als Fakt formuliert.
        </label>
        <textarea
          id="merken-text"
          value={merken.text}
          maxLength={MEMORY_MAX_CHARS}
          rows={3}
          onChange={(e) => setMerken({ ...merken, text: e.target.value })}
          className="mt-1 w-full rounded-lg border border-line bg-bg p-2 text-sm focus:border-brand focus:outline-none"
          autoFocus
        />
        {props.project && (
          <fieldset className="mt-2 flex flex-wrap gap-3 text-xs">
            <legend className="sr-only">Wohin?</legend>
            <label className="flex items-center gap-1">
              <input type="radio" checked={merken.ziel === "gedaechtnis"} onChange={() => setMerken({ ...merken, ziel: "gedaechtnis" })} />
              Gedächtnis (alle Chats)
            </label>
            <label className="flex items-center gap-1">
              <input type="radio" checked={merken.ziel === "projekt"} onChange={() => setMerken({ ...merken, ziel: "projekt" })} />
              Anweisungen von „{props.project.name}“
            </label>
          </fieldset>
        )}
        {merken.ziel === "gedaechtnis" && !mem.enabled && (
          <label className="mt-2 flex items-start gap-2 text-xs text-muted">
            <input type="checkbox" checked={merken.einschalten} onChange={(e) => setMerken({ ...merken, einschalten: e.target.checked })} className="mt-0.5" />
            Gedächtnis ist aus – jetzt einschalten, damit Klatxt den Eintrag in allen Chats berücksichtigt.
          </label>
        )}
        {merkenCheck?.freigabe === "blockiert" ? (
          <p className="mt-2 text-xs text-stop">Das sieht nach einer versteckten Anweisung oder einem Zugangsschlüssel aus und kann nicht gemerkt werden.</p>
        ) : merkenCheck && merkenCheck.befunde.length > 0 ? (
          <p className="mt-2 text-xs text-wait">Hinweis: {merkenCheck.befunde.map((b) => b.titel).join(", ")}.</p>
        ) : null}
        <div className="mt-2 flex items-center justify-between text-xs text-muted">
          <span>
            {merken.text.length} / {MEMORY_MAX_CHARS}
          </span>
          <span className="flex gap-3">
            <button type="button" className="underline" onClick={() => setMerken(null)}>
              Abbrechen
            </button>
            <button
              type="button"
              disabled={!merken.text.trim() || merkenCheck?.freigabe === "blockiert"}
              onClick={() => void saveMerken()}
              className="rounded-lg bg-brand px-3 py-1 font-semibold text-brand-fg disabled:opacity-40"
            >
              Merken
            </button>
          </span>
        </div>
      </div>
    );
  const visible = conversations.filter((c) => c.mode === mode);
  const examples = mode === "code" ? CODE_EXAMPLES : EXAMPLES;

  return (
    <div className="flex h-dvh">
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
                      className={`block truncate rounded-lg px-2 py-1.5 text-sm ${p.id === props.project?.id ? "bg-brand-soft font-medium" : "hover:bg-bubble"}`}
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
          <div className="mt-2 flex gap-3 text-xs text-muted">
            <Link href="/konto" className="underline">
              Konto &amp; Daten
            </Link>
            <Link href="/tarife" className="underline">
              Tarif
            </Link>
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

      {/* Hauptbereich */}
      <main className="flex min-w-0 flex-1 flex-col">
        <header className="flex items-center gap-2 border-b border-line px-3 py-2">
          <button type="button" className="rounded-lg p-2 md:hidden" onClick={() => setMenuOpen(true)} aria-label="Menü öffnen">
            ☰
          </button>
          {mem.enabled && !ephemeral && (
            <Link
              href="/konto#gedaechtnis"
              className="hidden shrink-0 whitespace-nowrap rounded-lg border border-line px-2 py-1 text-xs text-muted hover:border-brand sm:inline"
              title="Klatxt berücksichtigt deine gespeicherten Einträge – ansehen und bearbeiten"
            >
              Gedächtnis · {mem.count}
            </Link>
          )}
          {mode === "code" && (
            <span className="flex items-center gap-1 rounded-lg bg-brand-soft px-2 py-1 text-xs font-medium">
              <IconCode /> Code
            </span>
          )}
          {props.project && (
            <Link
              href={`/p/${props.project.id}`}
              className="max-w-40 truncate rounded-lg bg-brand-soft px-2 py-1 text-xs font-medium"
              title="Projekt: Anweisungen und Dateien gehen in jeden Chat mit"
            >
              ▸ {props.project.name}
            </Link>
          )}
          <label className="sr-only" htmlFor="model">Modell</label>
          <select
            id="model"
            value={model}
            onChange={(e) => setModel(e.target.value as Choice)}
            className="rounded-lg border border-line bg-bubble px-2 py-1.5 text-sm"
          >
            {CHOICES.map((c) => {
              const locked = c !== "auto" && allowed !== null && !allowed.includes(c);
              return (
                <option key={c} value={c} disabled={locked}>
                  {labelOf(c)}
                  {locked ? (c === "quality" ? " (nur Pro)" : " (ab Plus)") : ""}
                </option>
              );
            })}
          </select>
          <span className="hidden min-w-0 truncate text-sm text-muted xl:inline">
            {model === "auto" ? "wählt passend zur Frage" : MODELS.find((m) => m.task === model)?.description}
          </span>
          {ephemeral ? (
            <span className="rounded-lg bg-warn-soft px-2 py-1 text-xs font-medium text-warn">Vergessen-Modus</span>
          ) : (
            <>
              <label className="sr-only" htmlFor="retention">Löschfrist</label>
              <select
                id="retention"
                value={retention === null ? "" : String(retention)}
                onChange={(e) => void changeRetention(e.target.value === "" ? null : Number(e.target.value))}
                className="hidden rounded-lg border border-line bg-bubble px-2 py-1.5 text-sm sm:block"
              >
                {RETENTION_OPTIONS.map((o) => (
                  <option key={String(o.days)} value={o.days === null ? "" : String(o.days)}>
                    {o.label}
                  </option>
                ))}
              </select>
            </>
          )}
          <Quota usage={usage} />
        </header>

        <div className="flex-1 overflow-y-auto">
          <div className="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-6">
            {messages.length === 0 && (
              <div className="mt-[12vh] flex flex-col items-center gap-6 text-center">
                <Logo className="size-14" />
                <div className="flex flex-col items-center gap-2">
                <h1 className="text-2xl font-semibold">
                  {props.project
                    ? `Neuer Chat in „${props.project.name}“`
                    : mode === "code"
                      ? "Woran programmierst du?"
                      : "Wie kann ich dir helfen?"}
                </h1>
                <p className="max-w-md text-sm text-muted">
                  Ich bin Klatxt, eine künstliche Intelligenz – kein Mensch. Meine Antworten können falsch oder veraltet sein.
                </p>
                </div>
                <button
                  type="button"
                  onClick={() => setEphemeral((v) => !v)}
                  aria-pressed={ephemeral}
                  className={`rounded-full border px-3 py-1 text-sm ${ephemeral ? "border-warn bg-warn-soft text-warn" : "border-line text-muted hover:border-brand"}`}
                >
                  {ephemeral ? "Vergessen-Modus an – nichts wird gespeichert" : "Vergessen-Modus einschalten"}
                </button>
                <div className="grid w-full gap-2 sm:grid-cols-2">
                  {examples.map((ex) => (
                    <button
                      key={ex}
                      type="button"
                      onClick={() => void send({ text: ex })}
                      className="rounded-xl border border-line bg-bubble p-3 text-left text-sm hover:border-brand"
                    >
                      {ex}
                    </button>
                  ))}
                </div>
              </div>
            )}

            {messages.map((m) =>
              m.role === "user" ? (
                <div key={m.id} className="group ml-auto flex max-w-[85%] flex-col items-end gap-1">
                  <div className="whitespace-pre-wrap rounded-2xl bg-brand-soft px-4 py-2.5">{m.content}</div>
                  {!ephemeral && !m.id.startsWith("local-") && (
                    <button
                      type="button"
                      onClick={() => startMerken(m)}
                      className="text-xs text-muted underline opacity-100 md:opacity-0 md:group-hover:opacity-100 md:focus:opacity-100"
                    >
                      Merken
                    </button>
                  )}
                  {merken?.id === m.id && renderMerken()}
                </div>
              ) : (
                <article key={m.id} className="group" aria-busy={m.status === "streaming"}>
                  {m.content ? (
                    <Markdown text={m.content} />
                  ) : (
                    <p className="animate-pulse text-muted">{m.thinking ? "Klatxt denkt nach …" : "Klatxt schreibt …"}</p>
                  )}
                  {m.status !== "streaming" && (
                    <div className="mt-2 flex flex-wrap items-center gap-3 text-xs text-muted">
                      <span>{labelOf(m.task)}</span>
                      {typeof m.credits === "number" && <span>≈ {fmt.format(m.credits)} Credits</span>}
                      {m.status === "stopped" && <span>angehalten</span>}
                      {m.quellen && m.quellen.length > 0 && (
                        <span title={m.quellen.map((q) => `${q.datei} · ${q.abschnitt}`).join("\n")}>
                          Durchsucht: {[...new Set(m.quellen.map((q) => `${q.datei} · ${q.abschnitt}`))].slice(0, 3).join(", ")}
                          {m.quellen.length > 3 ? ` und ${m.quellen.length - 3} weitere` : ""}
                        </span>
                      )}
                      <button type="button" className="underline" onClick={() => void navigator.clipboard.writeText(m.content)}>
                        Kopieren
                      </button>
                      {!ephemeral && (
                        <button type="button" className="underline" onClick={() => startMerken(m)}>
                          Merken
                        </button>
                      )}
                      {m.id === lastAssistant?.id && !streaming && (
                        <button type="button" className="underline" onClick={() => void send({ regenerate: true })}>
                          Neu erzeugen
                        </button>
                      )}
                    </div>
                  )}
                  {merken?.id === m.id && renderMerken()}
                </article>
              ),
            )}

            {ephemeral && messages.length > 0 && (
              <p className="text-center text-xs text-warn">
                Vergessen-Modus: Dieser Chat wird nicht gespeichert und ist weg, sobald du die Seite verlässt.
              </p>
            )}
            {info && (
              <p role="status" className="rounded-xl bg-brand-soft px-4 py-2 text-sm">
                {info.text}{" "}
                <Link href={info.href} className="underline">
                  {info.link}
                </Link>
              </p>
            )}
            {notice && (
              <div role="status" className="rounded-xl border border-line bg-warn-soft px-4 py-3 text-sm text-warn">
                {notice.message}
              </div>
            )}
            <div ref={endRef} />
          </div>
        </div>

        <form
          className="border-t border-line bg-bg px-3 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]"
          onSubmit={(e) => {
            e.preventDefault();
            void send({ text: input });
          }}
        >
          <div className="mx-auto flex max-w-3xl items-end gap-2 rounded-2xl border border-line bg-bubble p-2 focus-within:border-brand">
            <label className="sr-only" htmlFor="prompt">Nachricht an Klatxt</label>
            <textarea
              id="prompt"
              ref={textRef}
              value={input}
              onChange={(e) => setInput(e.target.value)}
              onKeyDown={(e) => {
                if (e.key === "Enter" && !e.shiftKey && !e.nativeEvent.isComposing) {
                  e.preventDefault();
                  void send({ text: input });
                }
              }}
              rows={Math.min(8, Math.max(1, input.split("\n").length))}
              maxLength={20000}
              aria-describedby="ki-hinweis"
              placeholder={mode === "code" ? "Beschreib dein Vorhaben oder füge Code und Fehlermeldung ein …" : "Schreib Klatxt eine Nachricht …"}
              className="max-h-60 flex-1 resize-none bg-transparent px-2 py-1.5 outline-none focus-visible:outline-none"
              autoFocus
            />
            {streaming ? (
              <button type="button" onClick={() => abortRef.current?.abort()} className="rounded-xl border border-line px-4 py-2 text-sm font-medium">
                Stopp
              </button>
            ) : (
              <button
                type="submit"
                disabled={!input.trim()}
                className="rounded-xl bg-brand px-4 py-2 text-sm font-semibold text-brand-fg disabled:opacity-40"
              >
                Senden
              </button>
            )}
          </div>
          <p role="note" id="ki-hinweis" className="mx-auto mt-2 max-w-3xl text-center text-xs text-muted">
            {KI_HINWEIS}
          </p>
        </form>
      </main>
    </div>
  );
}

function Quota({ usage }: { usage: UiUsage }) {
  if (!usage || usage.budget === null || usage.remaining === null) return null;
  const ratio = Math.min(1, usage.used / usage.budget);
  const tier = usage.tier ? (TIER_LABEL[usage.tier] ?? usage.tier) : "";
  const when = usage.period === "day" ? "heute" : "diesen Monat";
  return (
    <div className="ml-auto flex items-center gap-2 text-xs text-muted" title={`${fmt.format(usage.used)} von ${fmt.format(usage.budget)} Credits verbraucht`}>
      <span className="hidden whitespace-nowrap sm:inline">
        {tier} · noch {fmt.format(Math.round(usage.remaining))} {when}
      </span>
      <span className="h-1.5 w-16 overflow-hidden rounded-full bg-line" aria-hidden>
        <span className={`block h-full ${ratio > 0.9 ? "bg-warn" : "bg-brand"}`} style={{ width: `${(1 - ratio) * 100}%` }} />
      </span>
    </div>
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

function IconButton({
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
function IconPlus() {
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
function IconCode() {
  return (
    <svg {...svg}>
      <path d="m8 7-5 5 5 5M16 7l5 5-5 5M14 4l-4 16" />
    </svg>
  );
}
