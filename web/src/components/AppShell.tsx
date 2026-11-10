"use client";

// Rahmen für Seiten außerhalb des Chats (Projekt, Konto, Tarife): gleiche linke Seitenleiste,
// rechts der Seiteninhalt. „Neue Unterhaltung“ führt zurück in den Chat.
import Link from "next/link";
import { useState } from "react";
import { Logo } from "./Logo";
import { homeUrl, Sidebar, type UiConversation } from "./Sidebar";

type Props = {
  user: { name: string; email: string };
  conversations: UiConversation[];
  projects: { id: string; name: string }[];
  legalLive?: boolean;
  activeProjectId?: string | null;
  children: React.ReactNode;
};

export function AppShell(props: Props) {
  const [menuOpen, setMenuOpen] = useState(false);
  const [conversations, setConversations] = useState(props.conversations);

  async function removeConversation(id: string) {
    if (!window.confirm("Diese Unterhaltung endgültig löschen?")) return;
    const res = await fetch(`/api/conversations/${id}`, { method: "DELETE" });
    if (!res.ok && res.status !== 404) return;
    setConversations((list) => list.filter((c) => c.id !== id));
  }

  return (
    <div className="flex h-dvh">
      <Sidebar
        user={props.user}
        conversations={conversations}
        projects={props.projects}
        legalLive={props.legalLive}
        mode="chat"
        activeConversationId={null}
        activeProjectId={props.activeProjectId ?? null}
        menuOpen={menuOpen}
        setMenuOpen={setMenuOpen}
        onNewChat={(m = "chat") => (window.location.href = homeUrl(m))}
        onRemoveConversation={(id) => void removeConversation(id)}
      />
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex items-center gap-2 border-b border-line px-3 py-2 md:hidden">
          <button type="button" className="rounded-lg p-2" onClick={() => setMenuOpen(true)} aria-label="Menü öffnen">
            ☰
          </button>
          <Link href="/" className="flex items-center gap-2 font-semibold">
            <Logo className="size-6" /> Klatxt
          </Link>
        </header>
        <div className="flex-1 overflow-y-auto">{props.children}</div>
      </div>
    </div>
  );
}
