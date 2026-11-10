// Klatxt-Modelle (Tasks des Gateways) und „Klatxt wählt“. Rein, ohne Server-Abhängigkeiten –
// läuft im Browser (Auswahl) und auf dem Server (Entscheidung).

export type Task = "fast" | "assistant" | "german" | "quality";
export type Choice = "auto" | Task;
export type Mode = "chat" | "code";

export const isMode = (value: unknown): value is Mode => value === "chat" || value === "code";

export const MODELS: { task: Task; label: string; description: string; factor: number }[] = [
  { task: "fast", label: "Klatxt Schnell", description: "Schnelle Antworten für den Alltag", factor: 1 },
  { task: "assistant", label: "Klatxt Standard", description: "Ausgewogen und gründlich", factor: 1 },
  { task: "german", label: "Klatxt Deutsch", description: "Für deutsche Texte mit Feingefühl", factor: 1 },
  { task: "quality", label: "Klatxt Pro", description: "Unser stärkstes Modell", factor: 3 },
];

export const CHOICES: Choice[] = ["auto", ...MODELS.map((m) => m.task)];

export function isChoice(value: unknown): value is Choice {
  return typeof value === "string" && (CHOICES as string[]).includes(value);
}

export function labelOf(choice: Choice | string | null | undefined): string {
  if (choice === "auto") return "Klatxt wählt";
  return MODELS.find((m) => m.task === choice)?.label ?? "Klatxt";
}

export function factorOf(task: string): number {
  return MODELS.find((m) => m.task === task)?.factor ?? 1;
}

/**
 * „Klatxt wählt“ nimmt immer „Schnell“ (Len, 10.11.2026): günstig, schnell, für fast alles gut genug.
 * „Standard“, „Deutsch“ und „Pro“ gibt es nur als bewusste Wahl in der Modellauswahl.
 */
export function chooseTask(
  _text: string,
  _historyLength: number,
  _allowed: readonly string[],
  _mode: Mode = "chat",
): Task {
  return "fast";
}

export function resolveTask(
  choice: Choice,
  text: string,
  historyLength: number,
  allowed: readonly string[],
  mode: Mode = "chat",
): Task {
  return choice === "auto" ? chooseTask(text, historyLength, allowed, mode) : choice;
}
