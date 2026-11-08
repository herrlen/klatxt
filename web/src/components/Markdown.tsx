"use client";

import { useState } from "react";
import ReactMarkdown from "react-markdown";
import remarkGfm from "remark-gfm";

/**
 * Antworten als Markdown. Kein rohes HTML (react-markdown rendert es ohne rehype-raw nicht),
 * Links öffnen in neuem Tab ohne Referrer.
 */
export function Markdown({ text }: { text: string }) {
  return (
    <div className="md break-words leading-relaxed">
      <ReactMarkdown
        remarkPlugins={[remarkGfm]}
        components={{
          a: ({ href, children }) => (
            <a href={href} target="_blank" rel="noopener noreferrer nofollow">
              {children}
            </a>
          ),
          pre: ({ children }) => <CodeBlock>{children}</CodeBlock>,
        }}
      >
        {text}
      </ReactMarkdown>
    </div>
  );
}

function CodeBlock({ children }: { children: React.ReactNode }) {
  const [copied, setCopied] = useState(false);
  return (
    <div className="group relative">
      <pre>{children}</pre>
      <button
        type="button"
        className="absolute top-2 right-2 rounded-md border border-line bg-bubble px-2 py-0.5 text-xs text-muted opacity-0 transition group-hover:opacity-100 focus:opacity-100"
        onClick={(e) => {
          const code = (e.currentTarget.previousElementSibling as HTMLElement | null)?.innerText ?? "";
          void navigator.clipboard.writeText(code).then(() => {
            setCopied(true);
            setTimeout(() => setCopied(false), 1500);
          });
        }}
      >
        {copied ? "Kopiert" : "Kopieren"}
      </button>
    </div>
  );
}
