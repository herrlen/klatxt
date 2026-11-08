// Maschinenlesbare KI-Kennzeichnung (Art. 50 Abs. 2 AI Act) – gleiches Vokabular wie im Gateway
// (IPTC Digital Source Type). Keine unsichtbaren Zeichen im Text.

export const DIGITAL_SOURCE_TYPE = "trainedAlgorithmicMedia";
export const DIGITAL_SOURCE_TYPE_URI = "http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia";

export const AI_HEADERS = {
  "x-ai-generated": "true",
  "x-ai-source-type": DIGITAL_SOURCE_TYPE,
} as const;

/** Kennzeichnung einer einzelnen KI-Antwort (Chat-Ereignis „done“ und Export). */
export function aiLabel(modelAlias: string | null | undefined) {
  return {
    ki_erzeugt: true as const,
    digital_source_type: DIGITAL_SOURCE_TYPE,
    modell: modelAlias ?? null,
  };
}

/** Kopf des Datenexports: erklärt die Kennzeichnung maschinen- und menschenlesbar. */
export const EXPORT_KENNZEICHNUNG = {
  hinweis:
    "Nachrichten mit rolle „klatxt“ wurden von einer KI erzeugt (EU AI Act Art. 50 Abs. 2). Sie tragen ki_erzeugt: true und digital_source_type.",
  digital_source_type: DIGITAL_SOURCE_TYPE,
  digital_source_type_uri: DIGITAL_SOURCE_TYPE_URI,
} as const;
