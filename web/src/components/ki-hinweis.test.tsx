// K1 (Art. 50 Abs. 1 AI Act): Der KI-Hinweis steht in jeder Chat-Ansicht als echter Text mit role="note".
import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh() {}, push() {} }) }));

const { ChatApp, KI_HINWEIS } = await import("./ChatApp");

const base = {
  user: { name: "Test", email: "t@example.com" },
  conversations: [],
  conversation: null,
  messages: [],
  usage: null,
  defaultRetention: null,
  projects: [],
  project: null,
  github: { enabled: false, login: null },
  mode: "chat" as const,
};

const ansichten = {
  "neuer Chat": base,
  "neuer Code-Chat": { ...base, mode: "code" as const },
  "Chat im Projekt": { ...base, project: { id: "p1", name: "Stoffladen" } },
  "Code-Chat mit Repo": {
    ...base,
    mode: "code" as const,
    project: { id: "p1", name: "Shop", github: { repo: "herrlen/klatxt", branch: "main", syncedAt: null } },
  },
  "bestehende Unterhaltung": {
    ...base,
    conversation: { id: "c1", title: "Test", model: "auto" as const, retentionDays: null },
    messages: [
      { id: "m1", role: "user" as const, content: "Hallo" },
      { id: "m2", role: "assistant" as const, content: "Hallo! Wie kann ich helfen?", status: "done" as const },
    ],
  },
};

describe("KI-Hinweis (K1)", () => {
  for (const [name, props] of Object.entries(ansichten)) {
    it(`steht in der Ansicht „${name}“ als Hinweis mit role="note"`, () => {
      const html = renderToStaticMarkup(<ChatApp {...props} />);
      expect(html).toMatch(new RegExp(`<p role="note" id="ki-hinweis"[^>]*>${KI_HINWEIS}</p>`));
      expect(html).toContain('aria-describedby="ki-hinweis"');
    });
  }

  it("die Begrüßung sagt, dass Klatxt eine KI ist", () => {
    expect(renderToStaticMarkup(<ChatApp {...base} />)).toContain("eine künstliche Intelligenz – kein Mensch");
  });

  it("der alte Claim „Die KI aus Deutschland“ kommt nicht mehr vor", () => {
    expect(renderToStaticMarkup(<ChatApp {...base} />)).not.toMatch(/KI aus Deutschland/i);
  });
});

describe("System-Prompt (K1, K5)", async () => {
  const { SYSTEM_PROMPT } = await import("@/lib/prompt");
  it("gibt sich nie als Mensch aus, drängt nicht, verweist auf Fachleute", () => {
    expect(SYSTEM_PROMPT).toMatch(/nie als Mensch/);
    expect(SYSTEM_PROMPT).toMatch(/keine künstliche Dringlichkeit/);
    expect(SYSTEM_PROMPT).toMatch(/Fachleute/);
    expect(SYSTEM_PROMPT).not.toMatch(/aus Deutschland/);
  });
});
