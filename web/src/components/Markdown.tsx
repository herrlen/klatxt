"use client";

import { createContext, memo, useContext, useRef, useState } from "react";
import type { Components } from "react-markdown";
import ReactMarkdown from "react-markdown";
import remarkGfm from "remark-gfm";
import { detectPath, extFor } from "@/lib/code-path";

type Save = (path: string, code: string) => Promise<string>;
type HastCode = { tagName?: string; properties?: { className?: unknown }; data?: { meta?: string | null } };

/**
 * Antworten als Markdown. Kein rohes HTML (react-markdown rendert es ohne rehype-raw nicht),
 * Links öffnen in neuem Tab ohne Referrer. Mit `onSave` (Code-Bereich) bekommt jeder Codeblock
 * „Speichern“ – in den lokalen Ordner bzw. als Download.
 */
// Die Komponenten stehen fest am Modul: Neue Funktionen bei jedem Rendern wären für React jedes Mal
// neue Elementtypen – alle Links und Codeblöcke würden dann bei jedem gestreamten Wort neu
// eingehängt (Auswahl, Scrollposition und „Kopiert“-Hinweis gingen verloren). `onSave` kommt
// deshalb über den Kontext.
const SaveContext = createContext<Save | undefined>(undefined);
const PLUGINS = [remarkGfm];
const COMPONENTS: Components = {
  a: ({ href, children }) => (
    <a href={href} target="_blank" rel="noopener noreferrer nofollow">
      {children}
    </a>
  ),
  pre: ({ children, node }) => {
    const code = (node?.children?.[0] ?? {}) as HastCode;
    const cls = Array.isArray(code.properties?.className) ? (code.properties.className as string[]) : [];
    const lang = cls.find((c) => c.startsWith("language-"))?.slice(9) ?? null;
    return (
      <CodeBlock lang={lang} meta={code.data?.meta ?? null}>
        {children}
      </CodeBlock>
    );
  },
};

/** memo: beim Streamen und Tippen wird nur die Nachricht neu gelesen, deren Text sich ändert. */
export const Markdown = memo(function Markdown({ text, onSave }: { text: string; onSave?: Save }) {
  return (
    <div className="md break-words leading-relaxed">
      <SaveContext.Provider value={onSave}>
        <ReactMarkdown remarkPlugins={PLUGINS} components={COMPONENTS}>
          {text}
        </ReactMarkdown>
      </SaveContext.Provider>
    </div>
  );
});

function CodeBlock({ children, lang, meta }: { children: React.ReactNode; lang: string | null; meta: string | null }) {
  const onSave = useContext(SaveContext);
  const [copied, setCopied] = useState(false);
  const [saved, setSaved] = useState<string | null>(null);
  const pre = useRef<HTMLPreElement | null>(null);
  const btn =
    "rounded-md border border-line bg-bubble px-2 py-0.5 text-xs text-muted opacity-100 transition hover:text-fg md:opacity-0 md:group-hover:opacity-100 md:focus:opacity-100";

  async function save() {
    const code = pre.current?.innerText.replace(/\n$/, "") ?? "";
    const path = detectPath(meta, lang, code) ?? window.prompt("Dateiname bzw. Pfad im Ordner", `datei.${extFor(lang)}`);
    if (!path || !onSave) return;
    setSaved(await onSave(path, code));
    setTimeout(() => setSaved(null), 4000);
  }

  const path = onSave ? detectPath(meta, lang, "") : null;
  return (
    <div className="group">
      {path && <div className="mb-1 font-mono text-xs text-muted">{path}</div>}
      <div className="relative">
        <pre ref={pre}>{children}</pre>
        <div className="absolute top-2 right-2 flex gap-1">
          {onSave && (
            <button type="button" className={btn} onClick={() => void save()} title="In den lokalen Ordner speichern">
              Speichern
            </button>
          )}
          <button
            type="button"
            className={btn}
            onClick={() => {
              void navigator.clipboard.writeText(pre.current?.innerText ?? "").then(() => {
                setCopied(true);
                setTimeout(() => setCopied(false), 1500);
              });
            }}
          >
            {copied ? "Kopiert" : "Kopieren"}
          </button>
        </div>
      </div>
      {saved && (
        <p role="status" className="mt-1 text-xs text-muted">
          {saved}
        </p>
      )}
    </div>
  );
}
