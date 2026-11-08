// Typen des Skill-Schnelltests (nach luibui: Prüfkatalog, Schweregrade, Ampeln).

/** K kritisch · H hoch · M mittel · N niedrig · I Info */
export type Schwere = "K" | "H" | "M" | "N" | "I";
export type Achse = "sicherheit" | "dsgvo";

export type TextRegel = {
  id: string;
  katalog: string;
  schwere: Schwere;
  titel: string;
  erklaerung: string;
  fix: string;
  muster: { source: string; flags: string }[];
  treffer: string[];
  keinTreffer: string[];
};

export type Befund = {
  regel: string;
  katalog: string;
  schwere: Schwere;
  achse: Achse;
  titel: string;
  erklaerung: string;
  fix: string;
  /** Fundstelle, gekürzt; Zugangsdaten und Personendaten maskiert */
  beleg: string;
};

export type AmpelSicherheit = "gruen" | "gelb" | "rot" | "gesperrt";
export type AmpelDsgvo = "gruen" | "gelb" | "rot";
/** freigegeben: sofort aktivierbar · pruefung_noetig: nur mit Bestätigung · blockiert: nicht aktivierbar */
export type Freigabe = "freigegeben" | "pruefung_noetig" | "blockiert";

export type Pruefung = {
  version: string;
  sicherheit: AmpelSicherheit;
  dsgvo: AmpelDsgvo;
  gesamt: AmpelSicherheit;
  note: number;
  freigabe: Freigabe;
  befunde: Befund[];
};
