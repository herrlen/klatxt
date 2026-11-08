/**
 * Maschinenlesbare Kennzeichnung KI-erzeugter Ausgaben (Art. 50 Abs. 2 AI Act).
 * Vokabular: IPTC Digital Source Type „trainedAlgorithmicMedia“. Bewusst keine unsichtbaren
 * Zeichen im Text – die Kennzeichnung steht in Headern und in einem Zusatzfeld `klatxt`, das
 * OpenAI-kompatible Clients ignorieren.
 */

export const DIGITAL_SOURCE_TYPE = "trainedAlgorithmicMedia";
export const DIGITAL_SOURCE_TYPE_URI = "http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia";

/** Header für jede Antwort, deren Inhalt ein Sprachmodell erzeugt hat. */
export const AI_HEADERS = {
  "x-ai-generated": "true",
  "x-ai-source-type": DIGITAL_SOURCE_TYPE,
} as const;

export type AiLabel = {
  ai_generated: true;
  digital_source_type: typeof DIGITAL_SOURCE_TYPE;
  digital_source_type_uri: typeof DIGITAL_SOURCE_TYPE_URI;
  /** Anzeigename/Task, nie die Modell-ID des Anbieters */
  model_alias: string;
  /** Unix-Sekunden */
  created: number;
};

export function aiLabel(modelAlias: string, created = Math.floor(Date.now() / 1000)): AiLabel {
  return {
    ai_generated: true,
    digital_source_type: DIGITAL_SOURCE_TYPE,
    digital_source_type_uri: DIGITAL_SOURCE_TYPE_URI,
    model_alias: modelAlias,
    created,
  };
}

/** Hängt `klatxt` an ein JSON-Objekt an (alle übrigen Felder bleiben, wie sie sind). */
export function withLabel<T extends object>(data: T, label: AiLabel): T & { klatxt: AiLabel } {
  return { ...data, klatxt: label };
}
