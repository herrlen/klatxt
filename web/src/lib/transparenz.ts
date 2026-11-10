// Offenlegung der Basismodelle (Entscheidung E2, AI-ACT-PRUEFUNG.md). In der Oberfläche bleiben die
// Klatxt-Namen; /sicherheit nennt, was dahinter läuft. Bei jedem Modellwechsel im Gateway
// (gateway/config/gateway.yaml) hier und in docs/ai-act.md mitziehen.

import type { Task } from "./models";

export const BASISMODELLE: { task: Task; basis: string; hersteller: string }[] = [
  { task: "fast", basis: "Qwen3.6-35B-A3B", hersteller: "Alibaba (Qwen)" },
  { task: "assistant", basis: "gpt-oss-120b", hersteller: "OpenAI (offenes Modell)" },
  { task: "german", basis: "Ministral 3 14B Instruct", hersteller: "Mistral AI" },
  { task: "quality", basis: "Qwen3.8-27B", hersteller: "Alibaba (Qwen)" },
];

/** Hilfsmodelle, die keine Antworten an Nutzer schreiben bzw. Eingaben nur umwandeln (K3). */
export const HILFSMODELLE = [
  { zweck: "Titel für Unterhaltungen", basis: "Qwen3.5-0.8B", hersteller: "Alibaba (Qwen)" },
  { zweck: "Bedeutungssuche in Projektdateien (ab Plus)", basis: "Qwen3-Embedding-8B", hersteller: "Alibaba (Qwen)" },
  { zweck: "Texterkennung in Bildern (OCR, geplant)", basis: "GLM-OCR", hersteller: "Zhipu AI" },
  { zweck: "Spracheingabe (geplant)", basis: "Whisper large-v3 turbo", hersteller: "OpenAI (offenes Modell)" },
];

export const SICHERHEIT_STAND = "10.11.2026";
