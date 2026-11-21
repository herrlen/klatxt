import "server-only";
import { zipIsSafe } from "@/lib/zip-check";
import mammoth from "mammoth";
import readXlsxFile from "read-excel-file/node";
import { extractText as extractPdfText } from "unpdf";

/** Fehler mit einer Meldung, die so in der Oberfläche stehen darf. */
export class ExtractError extends Error {}

export const MAX_FILE_BYTES = 10 * 1024 * 1024;
/** Mehr Text als das wird pro Datei nicht gespeichert (≈ 50.000 Tokens). */
export const MAX_FILE_CHARS = 200_000;
/** Seitentrenner im gespeicherten PDF-Text */
export const PAGE_BREAK = "\f";
const MAX_SHEET_ROWS = 5_000;
const TIMEOUT_MS = 20_000;

export type FileKind = "pdf" | "docx" | "xlsx" | "text";

export function kindOf(name: string): FileKind | null {
  const ext = name.toLowerCase().split(".").pop() ?? "";
  if (ext === "pdf") return "pdf";
  if (ext === "docx") return "docx";
  if (ext === "xlsx") return "xlsx";
  if (["txt", "md", "csv"].includes(ext)) return "text";
  return null;
}

function cell(value: unknown): string {
  if (value === null || value === undefined) return "";
  if (value instanceof Date) return value.toISOString().slice(0, 10);
  return String(value).replace(/\s+/g, " ").trim();
}

async function parse(kind: FileKind, data: Buffer): Promise<string> {
  switch (kind) {
    case "pdf": {
      // Seiten mit Seitenvorschub (\f) trennen – die Dateisuche nennt so die Seite als Quelle
      const { text } = await extractPdfText(new Uint8Array(data), { mergePages: false });
      return text.map((p) => p.trim()).join(`\n${PAGE_BREAK}\n`);
    }
    case "docx":
      return (await mammoth.extractRawText({ buffer: data })).value;
    case "xlsx": {
      const sheets = await readXlsxFile(data);
      return sheets
        .map(({ sheet, data: rows }) => {
          const lines = rows.slice(0, MAX_SHEET_ROWS).map((r) => r.map(cell).join("\t").replace(/\t+$/, ""));
          const more = rows.length > MAX_SHEET_ROWS ? `\n… (${rows.length - MAX_SHEET_ROWS} weitere Zeilen ausgelassen)` : "";
          return `## Tabelle „${sheet}“\n${lines.filter(Boolean).join("\n")}${more}`;
        })
        .join("\n\n");
    }
    case "text":
      return data.toString("utf8");
  }
}

/** Liest den Text aus einer hochgeladenen Datei. Wirft ExtractError mit verständlicher Meldung. */
export async function extractText(name: string, data: Buffer): Promise<{ kind: FileKind; text: string; truncated: boolean }> {
  const kind = kindOf(name);
  if (!kind) {
    if (/\.(doc|xls|ppt|pptx)$/i.test(name)) {
      throw new ExtractError("Alte Office-Formate gehen nicht – bitte als .docx bzw. .xlsx speichern.");
    }
    throw new ExtractError("Dieses Format kann Klatxt nicht lesen. Möglich sind PDF, Word (.docx), Excel (.xlsx), .txt, .md und .csv.");
  }
  if (data.length === 0) throw new ExtractError("Die Datei ist leer.");
  if (data.length > MAX_FILE_BYTES) throw new ExtractError("Die Datei ist größer als 10 MB.");

  if ((kind === "docx" || kind === "xlsx") && !zipIsSafe(data)) {
    throw new ExtractError("Die Datei ist entpackt zu groß oder beschädigt. Bitte speichere sie neu oder teile sie auf.");
  }

  let raw: string;
  let timer: ReturnType<typeof setTimeout> | undefined;
  try {
    raw = await Promise.race([
      parse(kind, data),
      new Promise<never>((_, reject) => {
        timer = setTimeout(() => reject(new Error("timeout")), TIMEOUT_MS);
      }),
    ]);
  } catch {
    throw new ExtractError("Die Datei ließ sich nicht lesen. Ist sie beschädigt oder passwortgeschützt?");
  } finally {
    clearTimeout(timer);
  }
  // Steuerzeichen entfernen, Leerzeilen zusammenfassen. Der Seitenvorschub (\f) bleibt bei PDFs
  // stehen – an ihm erkennt die Dateisuche die Seiten („Seite 3“ als Quelle).
  const text = raw
    .replace(/\r\n?/g, "\n")
    .replace(kind === "pdf" ? /[\u0000-\u0008\u000b\u000e-\u001f\u007f]/g : /[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f]/g, "")
    .replace(/[ \t]+\n/g, "\n")
    .replace(/\n{3,}/g, "\n\n")
    .trim();
  if (text.length < 20) {
    throw new ExtractError(
      kind === "pdf"
        ? "In dieser PDF steht kein lesbarer Text – vermutlich ein Scan. Scans kann Klatxt noch nicht lesen."
        : "In der Datei steht kein Text.",
    );
  }
  return { kind, text: text.slice(0, MAX_FILE_CHARS), truncated: text.length > MAX_FILE_CHARS };
}
