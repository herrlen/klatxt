// Skills: Import aus Markdown (z. B. SKILL.md) und Vorlagen. Rein, ohne Server-Abhängigkeiten.

import { MAX_SKILL_CHARS } from "./project-context";

export type SkillDraft = { name: string; description: string; content: string };

/**
 * Liest eine Skill-Datei. Kopf im YAML-Stil (`---` … `---` mit name/description) ist optional;
 * ohne Kopf wird die erste Überschrift zum Namen, sonst der Dateiname.
 */
export function parseSkillMarkdown(text: string, fileName = "Skill"): SkillDraft {
  let rest = text.replace(/^\uFEFF/, "").replace(/\r\n/g, "\n");
  let name = "";
  let description = "";
  const head = /^---\n([\s\S]*?)\n---\n?/.exec(rest);
  if (head) {
    for (const line of head[1]!.split("\n")) {
      const m = /^(name|description)\s*:\s*(.*)$/i.exec(line.trim());
      if (!m) continue;
      const value = m[2]!.trim().replace(/^["']|["']$/g, "");
      if (m[1]!.toLowerCase() === "name") name = value;
      else description = value;
    }
    rest = rest.slice(head[0].length);
  }
  if (!name) {
    const h = /^#\s+(.+)$/m.exec(rest);
    name = h ? h[1]!.trim() : fileName.replace(/\.(md|markdown|txt)$/i, "");
  }
  return {
    name: name.slice(0, 80),
    description: description.slice(0, 300),
    content: rest.trim().slice(0, MAX_SKILL_CHARS),
  };
}

export const SKILL_TEMPLATES: SkillDraft[] = [
  {
    name: "Code-Review",
    description: "Wenn ich Code zur Prüfung schicke",
    content:
      "Prüfe den Code in dieser Reihenfolge: 1. Fehler und Randfälle, 2. Sicherheit (Eingaben, Geheimnisse, Injection), 3. Lesbarkeit. Nenne zu jedem Punkt die Zeile und einen konkreten Verbesserungsvorschlag als Code. Lob nur, wenn es etwas Bemerkenswertes gibt.",
  },
  {
    name: "Tests zuerst",
    description: "Wenn ich eine neue Funktion haben möchte",
    content:
      "Schreib zuerst die Tests (Normalfall, Randfälle, Fehlerfall), dann die Umsetzung. Nutze das Test-Framework, das im Projekt üblich ist; wenn unklar, frag einmal nach.",
  },
  {
    name: "Projektkonventionen",
    description: "",
    content:
      "Sprache und Stack: TypeScript, Node 24, React.\nStil: Funktionen statt Klassen, keine any-Typen, Fehlermeldungen für Nutzer auf Deutsch.\nAbhängigkeiten: nur nach Rückfrage neue Pakete vorschlagen.",
  },
  {
    name: "Erklär es einfach",
    description: "Wenn ich nach einem Konzept frage",
    content:
      "Erkläre so, als würde ich gerade programmieren lernen: erst ein Satz zum Zweck, dann ein kleines Beispiel, dann typische Fehler. Fachbegriffe beim ersten Mal kurz erklären.",
  },
];
