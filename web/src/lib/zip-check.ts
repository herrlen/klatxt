// Word- und Excel-Dateien sind Zip-Archive. Vor dem Entpacken liest diese Prüfung im Inhaltsverzeichnis
// nach, wie groß der Inhalt entpackt wäre – eine 10-MB-Datei kann sonst Gigabytes belegen („Zip-Bombe“)
// und den Prozess für alle aus dem Speicher werfen. Rein, ohne Abhängigkeiten.

export const MAX_UNZIPPED_BYTES = 60 * 1024 * 1024;
export const MAX_ZIP_ENTRIES = 5_000;

const EOCD = 0x06054b50;
const CENTRAL = 0x02014b50;

/**
 * Entpackte Gesamtgröße laut Inhaltsverzeichnis. null = kein lesbares Zip oder eines, das diese
 * Prüfung nicht einschätzen kann (Zip64, zu viele Einträge) – beides wird abgelehnt.
 */
export function unzippedSize(buf: Buffer): number | null {
  // Das Verzeichnisende steht in den letzten 22 Bytes plus höchstens 65.535 Bytes Kommentar.
  const from = Math.max(0, buf.length - 22 - 0xffff);
  let end = -1;
  for (let i = buf.length - 22; i >= from; i--) {
    if (buf.readUInt32LE(i) === EOCD) {
      end = i;
      break;
    }
  }
  if (end < 0) return null;
  const count = buf.readUInt16LE(end + 10);
  let off = buf.readUInt32LE(end + 16);
  if (count === 0xffff || off === 0xffffffff || count > MAX_ZIP_ENTRIES) return null;
  let total = 0;
  for (let n = 0; n < count; n++) {
    if (off + 46 > buf.length || buf.readUInt32LE(off) !== CENTRAL) return null;
    const size = buf.readUInt32LE(off + 24);
    if (size === 0xffffffff) return null; // Zip64: Größe steht woanders – für Büro-Dateien bis 10 MB nie nötig
    total += size;
    off += 46 + buf.readUInt16LE(off + 28) + buf.readUInt16LE(off + 30) + buf.readUInt16LE(off + 32);
  }
  return total;
}

/** true, wenn das Archiv gefahrlos entpackt werden kann. */
export function zipIsSafe(buf: Buffer): boolean {
  const size = unzippedSize(buf);
  return size !== null && size <= MAX_UNZIPPED_BYTES;
}
