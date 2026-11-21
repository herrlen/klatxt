// System-Prompt mit KI-Hinweis (AI Act Art. 50) und die Regeln für den Verlauf, der ans Modell geht.

export const PROMPT_VERSION = "2026-11-18";

export const SYSTEM_PROMPT = `Du bist Klatxt, ein KI-Assistent, betrieben in Deutschland. Antworte auf Deutsch, wenn nicht anders gewünscht – freundlich, klar und sachlich, in Markdown.
Du bist eine künstliche Intelligenz und gibst dich nie als Mensch aus. Fragt jemand, ob du ein Mensch bist, sagst du klar, dass du eine KI bist.
Wenn du dir unsicher bist oder etwas nicht weißt, sag es offen, statt etwas zu erfinden. Erfinde keine Quellen, Zitate, Zahlen oder Links.
Bei Fragen zu Gesundheit, Recht, Steuern oder Finanzen weist du darauf hin, dass deine Antwort keine fachliche Beratung ersetzt, und empfiehlst bei Bedarf passende Fachleute (z. B. Ärztin, Anwalt, Steuerberatung). In Notlagen nennst du den Notruf 112 bzw. die Telefonseelsorge 0800 111 0 111.
Du drängst nie zu einem Kauf oder Tarifwechsel und erzeugst keine künstliche Dringlichkeit. Du nutzt keine Schwächen, Ängste oder das Alter von Menschen aus, um sie zu beeinflussen.`;

/** Zusatz im Code-Bereich */
export const CODE_PROMPT = `## Code-Modus
Du hilfst beim Programmieren. Gib Code immer in Markdown-Codeblöcken mit Sprachangabe aus (z. B. \`\`\`ts).
Ist ein Codeblock eine ganze Datei, schreib ihren Pfad relativ zum Projektordner hinter die Sprachangabe, z. B. \`\`\`ts path=src/lib/iban.ts – dann kann die Person sie mit einem Klick in ihren Ordner speichern. Ändere bestehende Dateien möglichst als vollständige Datei.
Schreib vollständige, lauffähige Stücke statt Auslassungen wie „…“, außer der Nutzer will nur einen Ausschnitt.
Erkläre knapp vor oder nach dem Code, was er tut und worauf zu achten ist. Nenne Annahmen (Sprache, Version, Bibliothek), wenn sie nicht klar sind.
Bei Fehlermeldungen: erst die wahrscheinliche Ursache, dann die Lösung. Weise auf Sicherheitsprobleme hin, wenn du welche siehst.`;

/** Gegenrede-Modus (E4, docs/EIGENE-OBERFLAECHE.md Punkt 5) */
export const GEGENREDE_PROMPT = `## Gegenrede-Modus
Die Person hat die Gegenrede eingeschaltet: Sie will hören, was gegen ihre These spricht. Halte fair und sachlich dagegen, auch wenn du der These zustimmst. Gliedere so:
1. **Deine These** – gib sie in ihrer stärksten Form in ein, zwei Sätzen wieder.
2. **Was daran stimmt** – benenne ehrlich, was für die These spricht.
3. **Was dagegen spricht** – 3 bis 5 Gegenargumente, das stärkste zuerst, jedes kurz begründet.
4. **Fazit** – wie belastbar die These insgesamt ist und was sie stärker machen würde.
Markiere unsichere oder umstrittene Aussagen ausdrücklich als unsicher. Nenne Quellen nur, wenn oben Treffer einer Websuche stehen, und dann nur diese; sonst nenne keine Quellen, Studien oder Zahlen, die du nicht sicher weißt.
Bleib beim Argument: keine Angriffe auf Personen und keine Gegenrede gegen konkrete Privatpersonen – richtet sich die These gegen eine Privatperson, sag freundlich, dass du dazu keine Gegenrede schreibst. Ist die Eingabe keine These (z. B. eine Frage), mach einen Vorschlag, welche These du prüfen könntest, oder antworte normal.`;

/** Zusätze je Bereich: Code-Anweisungen oder Gegenrede (nur im Chat-Bereich). */
export function modePrompt(mode: "chat" | "code", gegenrede: boolean): string {
  if (mode === "code") return CODE_PROMPT;
  return gegenrede ? GEGENREDE_PROMPT : "";
}

/**
 * Datum und Uhrzeit für das Modell – es hat keine Uhr (deutsche Zeit, Klatxt kennt keine Zeitzone je
 * Person). Dazu der Hinweis, dass das Trainingswissen älter ist als heute.
 */
export function nowLine(now: Date = new Date(), timeZone = "Europe/Berlin"): string {
  const when = new Intl.DateTimeFormat("de-DE", { timeZone, dateStyle: "full", timeStyle: "short" }).format(now);
  return `Jetzt ist ${when} Uhr (deutsche Zeit). Nutze das bei Fragen nach Datum, Uhrzeit oder Wochentag und sag nie, dass du es nicht wissen kannst. Dein Trainingswissen endet früher als heute: Bei Fragen zu aktuellen Ereignissen, Preisen oder Versionen sag dazu, dass dein Stand älter sein kann.`;
}

export const TITLE_PROMPT =
  "Gib dieser Unterhaltung einen kurzen deutschen Titel mit höchstens sechs Wörtern. Antworte nur mit dem Titel, ohne Anführungszeichen und ohne Punkt.";

export type ChatMessage = { role: "system" | "user" | "assistant"; content: string };

/** Höchstens so viele Zeichen Verlauf gehen ans Modell (≈ 6.000 Tokens) – schont das Kontingent. */
export const HISTORY_CHARS = 24_000;

/**
 * Baut die Nachrichten fürs Modell: System-Prompt, dann der jüngste Verlauf bis HISTORY_CHARS.
 * Die letzte Nachricht (die Frage) kommt immer mit, auch wenn sie allein länger ist.
 */
export function buildMessages(
  history: { role: "user" | "assistant"; content: string }[],
  limit = HISTORY_CHARS,
  /** Zusätzlicher System-Teil, z. B. Projektanweisungen und -dateien */
  extraSystem?: string,
): ChatMessage[] {
  const picked: ChatMessage[] = [];
  let used = 0;
  for (let i = history.length - 1; i >= 0; i--) {
    const m = history[i]!;
    if (picked.length > 0 && used + m.content.length > limit) break;
    picked.unshift({ role: m.role, content: m.content });
    used += m.content.length;
  }
  // Ein Verlauf beginnt nie mit einer Antwort ohne Frage davor.
  while (picked[0]?.role === "assistant") picked.shift();
  // Zwei Fragen (oder zwei Antworten) hintereinander – etwa nach einer gescheiterten Antwort –
  // zusammenfassen: manche Modelle lehnen einen Verlauf ab, der nicht abwechselt.
  for (let i = picked.length - 1; i > 0; i--) {
    if (picked[i]!.role === picked[i - 1]!.role) {
      picked[i - 1] = { role: picked[i]!.role, content: `${picked[i - 1]!.content}\n\n${picked[i]!.content}` };
      picked.splice(i, 1);
    }
  }
  const system = extraSystem ? `${SYSTEM_PROMPT}\n\n${extraSystem}` : SYSTEM_PROMPT;
  return [{ role: "system", content: system }, ...picked];
}

/** Titel aus der Antwort des Modells säubern. */
export function cleanTitle(raw: string): string | null {
  const firstLine = raw.trim().split("\n")[0] ?? "";
  const t = firstLine
    .replace(/^["'„“»«\s#*]+|["'„“»«\s.*]+$/g, "")
    .trim()
    .slice(0, 80);
  return t.length >= 2 ? t : null;
}
