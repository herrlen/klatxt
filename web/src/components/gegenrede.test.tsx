// E4 Gegenrede: Schalter im Chat-Bereich, Hinweis zur Kennzeichnung (K4), Prompt-Zusatz.
import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it, vi } from "vitest";

vi.mock("next/navigation", () => ({ useRouter: () => ({ refresh() {}, push() {} }) }));

const { ChatApp, GEGENREDE_HINWEIS } = await import("./ChatApp");
const { CODE_PROMPT, GEGENREDE_PROMPT, modePrompt } = await import("@/lib/prompt");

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
const conv = (gegenrede: boolean) => ({ id: "c1", title: "These", model: "auto" as const, retentionDays: null, gegenrede });

describe("Gegenrede (E4)", () => {
  it("zeigt den Schalter im Chat, nicht im Code-Bereich", () => {
    expect(renderToStaticMarkup(<ChatApp {...base} />)).toMatch(/aria-pressed="false"[^>]*>.*?Gegenrede<\/button>/);
    expect(renderToStaticMarkup(<ChatApp {...base} mode="code" />)).not.toContain("Gegenrede</button>");
  });

  it("übernimmt den gespeicherten Zustand und zeigt dann den Kennzeichnungs-Hinweis", () => {
    const an = renderToStaticMarkup(<ChatApp {...base} conversation={conv(true)} />);
    expect(an).toMatch(/aria-pressed="true"[^>]*>.*?Gegenrede<\/button>/);
    expect(an).toContain(GEGENREDE_HINWEIS);
    expect(renderToStaticMarkup(<ChatApp {...base} conversation={conv(false)} />)).not.toContain(GEGENREDE_HINWEIS);
  });

  it("hängt den Gegenrede-Prompt nur im Chat-Bereich an", () => {
    expect(modePrompt("chat", true)).toBe(GEGENREDE_PROMPT);
    expect(modePrompt("chat", false)).toBe("");
    expect(modePrompt("code", true)).toBe(CODE_PROMPT);
  });

  it("verlangt Gliederung, Unsicherheit und keine erfundenen Quellen", () => {
    for (const teil of ["Deine These", "Was daran stimmt", "Was dagegen spricht", "Fazit"]) expect(GEGENREDE_PROMPT).toContain(teil);
    expect(GEGENREDE_PROMPT).toMatch(/3 bis 5 Gegenargumente/);
    expect(GEGENREDE_PROMPT).toMatch(/als unsicher/);
    expect(GEGENREDE_PROMPT).toMatch(/Quellen nur, wenn oben Treffer einer Websuche stehen/);
    expect(GEGENREDE_PROMPT).toMatch(/Privatpersonen/);
  });
});
