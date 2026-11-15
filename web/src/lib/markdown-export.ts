// Export einer Unterhaltung als Markdown mit YAML-Kopf – maschinenlesbar gekennzeichnet
// (Art. 50 Abs. 2 AI Act, IPTC Digital Source Type). Keine unsichtbaren Zeichen: Die Kennzeichnung
// steht im YAML-Kopf und als HTML-Kommentar vor jeder KI-Antwort. Rein – damit testbar.
import { DIGITAL_SOURCE_TYPE, DIGITAL_SOURCE_TYPE_URI } from "@/lib/ai-label";
import { labelOf } from "@/lib/models";

export type ExportMessage = { role: "user" | "assistant"; content: string; task: string | null; createdAt: Date };

const y = (s: string) => JSON.stringify(s); // JSON-Strings sind gültiges YAML
const when = (d: Date) =>
  new Intl.DateTimeFormat("de-DE", { dateStyle: "medium", timeStyle: "short", timeZone: "Europe/Berlin" }).format(d);

export function conversationMarkdown(
  c: { title: string | null; createdAt: Date; mode: string },
  messages: ExportMessage[],
  exportedAt = new Date(),
): string {
  const title = c.title?.trim() || "Unterhaltung";
  const head = [
    "---",
    `titel: ${y(title)}`,
    `quelle: ${y("chat.klatxt.de")}`,
    `bereich: ${y(c.mode === "code" ? "Code" : "Chat")}`,
    `erstellt: ${y(c.createdAt.toISOString())}`,
    `exportiert: ${y(exportedAt.toISOString())}`,
    "ki_kennzeichnung:",
    `  hinweis: ${y("Abschnitte „Klatxt“ wurden von einer KI erzeugt (EU AI Act Art. 50 Abs. 2).")}`,
    `  digital_source_type: ${y(DIGITAL_SOURCE_TYPE)}`,
    `  digital_source_type_uri: ${y(DIGITAL_SOURCE_TYPE_URI)}`,
    "---",
    "",
    `# ${title.replace(/\n/g, " ")}`,
    "",
  ];
  const body = messages.flatMap((m) =>
    m.role === "user"
      ? [`## Du · ${when(m.createdAt)}`, "", m.content.trim(), ""]
      : [
          `<!-- ki_erzeugt: true; digital_source_type: ${DIGITAL_SOURCE_TYPE}; modell: ${labelOf(m.task)} -->`,
          `## Klatxt (KI-erzeugt, ${labelOf(m.task)}) · ${when(m.createdAt)}`,
          "",
          m.content.trim(),
          "",
        ],
  );
  return [...head, ...body].join("\n");
}

/** Dateiname aus dem Titel, nur sichere Zeichen. */
export function exportFileName(title: string | null, d = new Date()): string {
  const base = (title ?? "unterhaltung")
    .toLowerCase()
    .replace(/ä/g, "ae").replace(/ö/g, "oe").replace(/ü/g, "ue").replace(/ß/g, "ss")
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-|-$/g, "")
    .slice(0, 60) || "unterhaltung";
  return `klatxt-${base}-${d.toISOString().slice(0, 10)}.md`;
}
