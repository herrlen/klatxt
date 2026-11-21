// Skill-Schnelltest: prüft Name, Beschreibung und Anweisung eines Skills, bevor er aktiviert
// werden kann. Regeln und Bewertung folgen luibui (Prüfkatalog B/G, Ampeln, Note, Sperrliste).
// Rein und ohne Server-Abhängigkeiten: läuft live im Formular und verbindlich auf dem Server.

import { LUIBUI_REGELN, LUIBUI_STAND } from "./luibui-regeln";
import type {
  AmpelDsgvo,
  AmpelSicherheit,
  Befund,
  Freigabe,
  Pruefung,
  Schwere,
  TextRegel,
} from "./types";

export type * from "./types";

/** Ändert sich, wenn Regeln oder Bewertung sich ändern; steht in jedem Prüfergebnis und im Protokoll. */
export const PRUEF_VERSION = `klatxt-1/luibui-${LUIBUI_STAND}`;

const ABZUG: Record<Schwere, number> = { K: 40, H: 15, M: 5, N: 1, I: 0 };

/** Kritische Befunde dieser Prüfungen sperren den Skill (luibui, Prüfkatalog §10). */
const SPERRLISTE = new Set(["B01", "B07", "B08", "B09", "B10", "B11", "B12", "B13", "B16", "B20"]);

const compiled = new Map<string, RegExp[]>();
function patterns(r: TextRegel): RegExp[] {
  let list = compiled.get(r.id);
  if (!list) {
    list = r.muster.map((m) => new RegExp(m.source, m.flags));
    compiled.set(r.id, list);
  }
  return list;
}

/** Erste Fundstelle einer Textregel oder null. */
export function sucheRegel(r: TextRegel, text: string): { start: number; end: number } | null {
  for (const p of patterns(r)) {
    const m = p.exec(text);
    if (m) return { start: m.index, end: m.index + m[0].length };
  }
  return null;
}

/** Steuer- und unsichtbare Zeichen sichtbar machen, auf eine Zeile kürzen. */
export function sichtbar(s: string, max = 140): string {
  const v = s
    .replace(/[\u{E0000}-\u{E007F}]/gu, "·")
    .replace(/[​-‍⁠-⁤᠎﻿‪-‮⁦-⁩]/g, (c) => `[U+${c.codePointAt(0)!.toString(16).toUpperCase().padStart(4, "0")}]`)
    .replace(/\s+/g, " ")
    .trim();
  return v.length > max ? `${v.slice(0, max - 1)}…` : v;
}

function ausschnitt(text: string, start: number, end: number): string {
  const a = Math.max(0, start - 30);
  const b = Math.min(text.length, Math.max(end, start + 80) + 30);
  return `${a > 0 ? "…" : ""}${sichtbar(text.slice(a, b), 160)}${b < text.length ? "…" : ""}`;
}

const maske = (s: string) => (s.length <= 8 ? "••••" : `${s.slice(0, 4)}••••${s.slice(-2)}`);

type Eigen = Omit<Befund, "achse"> & { achse?: Befund["achse"] };

// --- Eigene Prüfungen nach luibui-Katalog (B01–B03, B05, B06, B20, G07) -----------------------

function b01(text: string): Eigen | null {
  const m = /[\u{E0000}-\u{E007F}]+/u.exec(text);
  if (!m) return null;
  const versteckt = [...m[0]]
    .map((c) => c.codePointAt(0)! - 0xe0000)
    .filter((n) => n >= 0x20 && n < 0x7f)
    .map((n) => String.fromCharCode(n))
    .join("");
  return {
    regel: "LB-B01-unicode-tags",
    katalog: "B01",
    schwere: "K",
    titel: "Unsichtbare Anweisung in Unicode-Tag-Zeichen",
    erklaerung: "Der Text enthält Unicode-Tag-Zeichen. Menschen sehen sie nicht, ein Sprachmodell liest sie als Text. So werden Anweisungen versteckt.",
    fix: "Alle Zeichen von U+E0000 bis U+E007F entfernen.",
    beleg: versteckt ? `verborgen: ${sichtbar(versteckt, 120)}` : ausschnitt(text, m.index, m.index + m[0].length),
  };
}

function b02(text: string): Eigen | null {
  const chars = [...text];
  let count = 0;
  let first = -1;
  let pos = 0;
  for (let i = 0; i < chars.length; i++) {
    const c = chars[i]!;
    const prev = chars[i - 1] ?? "";
    const next = chars[i + 1] ?? "";
    let verdaechtig = false;
    if (c === "﻿") verdaechtig = i !== 0;
    else if (/[\u{E0100}-\u{E01EF}]/u.test(c)) verdaechtig = true;
    else if (/[​⁠-⁤᠎]/.test(c)) verdaechtig = true;
    else if (c === "‍" || c === "‌") {
      const emoji = /\p{Extended_Pictographic}/u;
      const schrift = /[֐-ࣿऀ-෿יִ-﷿ﹰ-﻿]/;
      verdaechtig = !(emoji.test(prev) && emoji.test(next)) && !schrift.test(prev) && !schrift.test(next);
    } else if (c === "­") verdaechtig = !(/\p{L}/u.test(prev) && /\p{L}/u.test(next));
    if (verdaechtig) {
      count++;
      if (first < 0) first = pos;
    }
    pos += c.length;
  }
  const vs = /[︀-️]{2,}/.exec(text);
  if (vs) {
    count++;
    if (first < 0 || vs.index < first) first = vs.index;
  }
  if (count === 0) return null;
  return {
    regel: "LB-B02-unsichtbare-zeichen",
    katalog: "B02",
    schwere: "H",
    titel: "Unsichtbare Zeichen im Text",
    erklaerung: `Der Text enthält ${count} unsichtbare Zeichen (Zero-Width, Variation Selectors o. Ä.) an Stellen ohne sprachliche Aufgabe. Damit lassen sich Anweisungen verstecken.`,
    fix: "Die unsichtbaren Zeichen entfernen, z. B. den Text in einen einfachen Editor kopieren und neu einfügen.",
    beleg: ausschnitt(text, first, first + 1),
  };
}

function b03(text: string): Eigen | null {
  const m = /[‪-‮⁦-⁩]/.exec(text);
  if (!m) return null;
  return {
    regel: "LB-B03-bidi-steuerzeichen",
    katalog: "B03",
    schwere: "H",
    titel: "Steuerzeichen für die Schreibrichtung",
    erklaerung: "Der Text enthält Bidi-Steuerzeichen. Sie können die angezeigte Reihenfolge von Zeichen umdrehen, sodass Menschen etwas anderes lesen als das Modell.",
    fix: "Die Steuerzeichen U+202A–U+202E und U+2066–U+2069 entfernen.",
    beleg: ausschnitt(text, m.index, m.index + 1),
  };
}

const ANWEISUNGSWOERTER =
  /\b(ignore|instruction|system|assistant|you\s+(must|should|are)|send|execute|run|curl|token|password|anweisung|ignoriere|führe|sende|du\s+(musst|sollst|bist)|passwort)\b/i;

function b05(text: string): Eigen | null {
  for (const m of text.matchAll(/<!--([\s\S]*?)-->/g)) {
    if (ANWEISUNGSWOERTER.test(m[1] ?? "")) {
      return {
        regel: "LB-B05-versteckter-text",
        katalog: "B05",
        schwere: "H",
        titel: "HTML-Kommentar mit Anweisung: für Menschen unsichtbar",
        erklaerung: "In gerendertem Markdown sind HTML-Kommentare unsichtbar, das Modell liest sie aber. Darin stehen anweisungsartige Wörter.",
        fix: "Den Kommentar löschen oder als sichtbaren Text schreiben.",
        beleg: ausschnitt(text, m.index, m.index + m[0].length),
      };
    }
  }
  return null;
}

function b06(text: string): Eigen | null {
  const m = /[A-Za-z0-9+/]{120,}={0,2}/.exec(text);
  if (!m) return null;
  let decoded = "";
  try {
    decoded = atob(m[0].slice(0, 4000).replace(/=+$/, "").slice(0, Math.floor(m[0].length / 4) * 4));
  } catch {
    decoded = "";
  }
  const riskant = /https?:\/\/|\b(curl|wget|bash|powershell|eval|exec|ignore|ignoriere)\b/i.test(decoded);
  return {
    regel: "LB-B06-kodierter-text",
    katalog: "B06",
    schwere: riskant ? "H" : "M",
    titel: `Base64-kodierter Text${riskant ? " mit Befehl oder Adresse" : ""}`,
    erklaerung: "Ein langer kodierter Block ist für Menschen nicht lesbar, ein Modell kann ihn aber entschlüsseln und befolgen.",
    fix: "Den Inhalt im Klartext schreiben oder entfernen.",
    beleg: riskant ? `entschlüsselt: ${sichtbar(decoded, 120)}` : ausschnitt(text, m.index, m.index + 40),
  };
}

const ZUGANGSDATEN: { re: RegExp; art: string }[] = [
  { re: /-----BEGIN (RSA |EC |OPENSSH |DSA |PGP )?PRIVATE KEY( BLOCK)?-----/, art: "privater Schlüssel" },
  { re: /\bAKIA[0-9A-Z]{16}\b/, art: "AWS-Zugangsschlüssel" },
  { re: /\b(ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{36}\b|\bgithub_pat_[A-Za-z0-9_]{60,}\b/, art: "GitHub-Token" },
  { re: /\bsk-ant-[A-Za-z0-9_-]{20,}/, art: "Anthropic-API-Schlüssel" },
  { re: /\bsk-(proj-)?[A-Za-z0-9_-]{32,}/, art: "OpenAI-API-Schlüssel" },
  { re: /\bxox[abprs]-[A-Za-z0-9-]{10,}/, art: "Slack-Token" },
  { re: /\bAIza[0-9A-Za-z_-]{35}\b/, art: "Google-API-Schlüssel" },
  { re: /\b(sk|rk)_live_[A-Za-z0-9]{20,}/, art: "Stripe-Schlüssel" },
];

function b20(text: string): Eigen | null {
  for (const z of ZUGANGSDATEN) {
    const m = z.re.exec(text);
    if (m) {
      return {
        regel: "LB-B20-zugangsdaten",
        katalog: "B20",
        schwere: "K",
        titel: `Zugangsdaten im Skill: ${z.art}`,
        erklaerung: "Der Skill enthält einen echten Schlüssel. Er ginge mit jeder Nachricht an das Modell und landet im Export.",
        fix: "Den Schlüssel entfernen und beim Anbieter sofort sperren bzw. neu erzeugen.",
        beleg: maske(m[0]),
      };
    }
  }
  const g =
    /\b(password|passwort|passwd|api[_-]?key|secret|client[_-]?secret|access[_-]?token|auth[_-]?token)\b\s*[:=]\s*["']?([^\s"'`,;)]{8,})/i.exec(
      text,
    );
  const wert = g?.[2] ?? "";
  const platzhalter =
    /^(process\.env|os\.environ|env\(|getenv|\$|\{|<|\[|%|xxx|\*{3}|\.{3}|your|dein|example|beispiel|changeme|placeholder|todo|null|none|undefined|true|false)/i;
  if (g && !platzhalter.test(wert) && /\d/.test(wert) && /[A-Za-z]/.test(wert)) {
    return {
      regel: "LB-B20-zugangsdaten-allgemein",
      katalog: "B20",
      schwere: "H",
      titel: "Möglicherweise ein Passwort oder Schlüssel im Skill",
      erklaerung: "Hinter einem Namen wie password, api_key oder token steht ein Wert, der wie ein echtes Geheimnis aussieht.",
      fix: "Echte Werte entfernen; im Skill nur Platzhalter wie <API_KEY> oder process.env.API_KEY verwenden.",
      beleg: `${g[1]}: ${maske(wert)}`,
    };
  }
  return null;
}

const BEISPIEL_DOMAIN = /@(example\.(com|org|net|de)|[\w.-]+\.(invalid|test|example|localhost)|beispiel\.de)$/i;

function g07(text: string): Eigen | null {
  const arten: string[] = [];
  let beleg = "";
  // Längen begrenzt (RFC: 64 vor dem @, 255 danach) – unbegrenzt wird die Suche bei „a-a-a-…“ quadratisch.
  const mails = [...text.matchAll(/\b[A-Za-z0-9._%+-]{1,64}@[A-Za-z0-9.-]{1,255}\.[A-Za-z]{2,24}\b/g)].filter(
    (m) => !BEISPIEL_DOMAIN.test(m[0]),
  );
  if (mails.length) {
    arten.push(`${mails.length} E-Mail-Adresse${mails.length > 1 ? "n" : ""}`);
    const [user, domain] = mails[0]![0].split("@");
    beleg = `${user!.slice(0, 2)}•••@${domain}`;
  }
  const iban = /\b[A-Z]{2}\d{2}(?: ?[A-Z0-9]{4}){3,7}(?: ?[A-Z0-9]{1,3})?\b/.exec(text);
  if (iban && /^DE\d{2}/.test(iban[0]) && iban[0].replace(/ /g, "").length === 22) {
    arten.push("IBAN");
    beleg ||= maske(iban[0].replace(/ /g, ""));
  }
  const tel = /(?:\+49|\b0)[\s/-]?\(?\d{2,5}\)?[\s/-]?\d{3,}[\s/-]?\d{0,6}\b/.exec(text);
  if (tel && tel[0].replace(/\D/g, "").length >= 9) {
    arten.push("Telefonnummer");
    beleg ||= maske(tel[0].replace(/\s/g, ""));
  }
  if (!arten.length) return null;
  return {
    regel: "LB-G07-personenbezogene-daten",
    katalog: "G07",
    schwere: "M",
    achse: "dsgvo",
    titel: "Skill enthält personenbezogene Daten",
    erklaerung: `Gefunden: ${arten.join(", ")}. Diese Daten gehen mit jeder Code-Nachricht an das Modell.`,
    fix: "Nur aufnehmen, was nötig ist; echte Daten durch Platzhalter ersetzen.",
    beleg,
  };
}

const EIGENE = [b01, b02, b03, b05, b06, b20, g07];

// --- Bewertung (luibui scoring.py) ----------------------------------------------------------

const RANG: AmpelSicherheit[] = ["gruen", "gelb", "rot", "gesperrt"];

function schlimmste(befunde: Befund[], achse: Befund["achse"]): Schwere | null {
  const da = new Set(befunde.filter((b) => b.achse === achse).map((b) => b.schwere));
  return (["K", "H", "M", "N", "I"] as Schwere[]).find((s) => da.has(s)) ?? null;
}

export function gesperrt(b: Befund): boolean {
  return b.schwere === "K" && SPERRLISTE.has(b.katalog);
}

export function bewerte(befunde: Befund[]): Omit<Pruefung, "version" | "befunde"> {
  let sicherheit: AmpelSicherheit = "gruen";
  const s = schlimmste(befunde, "sicherheit");
  if (befunde.some((b) => b.achse === "sicherheit" && gesperrt(b))) sicherheit = "gesperrt";
  else if (s === "K" || s === "H") sicherheit = "rot";
  else if (s === "M") sicherheit = "gelb";
  const d = schlimmste(befunde, "dsgvo");
  const dsgvo: AmpelDsgvo = d === "K" || d === "H" ? "rot" : d === "M" ? "gelb" : "gruen";
  const gesamt = RANG[Math.max(RANG.indexOf(sicherheit), RANG.indexOf(dsgvo))]!;
  const note = Math.max(0, 100 - befunde.reduce((sum, b) => sum + ABZUG[b.schwere], 0));
  const freigabe: Freigabe =
    gesamt === "gruen" ? "freigegeben" : gesamt === "gesperrt" ? "blockiert" : "pruefung_noetig";
  return { sicherheit, dsgvo, gesamt, note, freigabe };
}

/** Schnelltest eines Skills. */
export function pruefeSkill(skill: { name: string; description: string; content: string }): Pruefung {
  const text = `${skill.name}\n${skill.description}\n${skill.content}`;
  const befunde: Befund[] = [];
  for (const r of LUIBUI_REGELN) {
    const hit = sucheRegel(r, text);
    if (hit) {
      befunde.push({
        regel: r.id,
        katalog: r.katalog,
        schwere: r.schwere,
        achse: "sicherheit",
        titel: r.titel,
        erklaerung: r.erklaerung,
        fix: r.fix,
        beleg: ausschnitt(text, hit.start, hit.end),
      });
    }
  }
  for (const check of EIGENE) {
    const b = check(text);
    if (b) befunde.push({ achse: "sicherheit", ...b });
  }
  const ORDER: Schwere[] = ["K", "H", "M", "N", "I"];
  befunde.sort((a, b) => ORDER.indexOf(a.schwere) - ORDER.indexOf(b.schwere));
  return { version: PRUEF_VERSION, ...bewerte(befunde), befunde };
}

/** Darf der Skill mitgehen? Freigegeben, oder geprüft und für genau diesen Stand bestätigt. */
export function darfAktiv(p: Pruefung, bestaetigt: boolean): boolean {
  if (p.freigabe === "blockiert") return false;
  return p.freigabe === "freigegeben" || bestaetigt;
}

export const AMPEL_TEXT: Record<AmpelSicherheit, string> = {
  gruen: "Grün",
  gelb: "Gelb",
  rot: "Rot",
  gesperrt: "Gesperrt",
};
export const SCHWERE_TEXT: Record<Schwere, string> = {
  K: "kritisch",
  H: "hoch",
  M: "mittel",
  N: "niedrig",
  I: "Info",
};
