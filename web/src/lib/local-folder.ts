// Lokaler Arbeitsordner im Code-Bereich (File System Access API, Chrome/Edge/Opera): Klatxt schreibt
// Codeblöcke auf Knopfdruck direkt in einen Ordner auf deinem Rechner. Der Ordner-Zugriff bleibt im
// Browser (IndexedDB) – an den Server geht davon nichts.

type Perm = "granted" | "denied" | "prompt";
type DirHandle = FileSystemDirectoryHandle & {
  queryPermission?: (o: { mode: "readwrite" }) => Promise<Perm>;
  requestPermission?: (o: { mode: "readwrite" }) => Promise<Perm>;
};

const DB = "klatxt";
const STORE = "ordner";

export const folderSupported = () => typeof window !== "undefined" && "showDirectoryPicker" in window;

/** Je Projekt ein eigener Ordner, sonst einer für alle Code-Chats ohne Projekt. */
export const folderScope = (projectId: string | null) => (projectId ? `projekt:${projectId}` : "standard");

function idb(): Promise<IDBDatabase> {
  return new Promise((resolve, reject) => {
    const req = indexedDB.open(DB, 1);
    req.onupgradeneeded = () => req.result.createObjectStore(STORE);
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
  });
}

async function tx<T>(mode: IDBTransactionMode, fn: (s: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  const db = await idb();
  return new Promise((resolve, reject) => {
    const r = fn(db.transaction(STORE, mode).objectStore(STORE));
    r.onsuccess = () => resolve(r.result);
    r.onerror = () => reject(r.error);
  });
}

export async function loadFolder(scope: string): Promise<DirHandle | null> {
  try {
    return ((await tx("readonly", (s) => s.get(scope))) as DirHandle | undefined) ?? null;
  } catch {
    return null;
  }
}

/** Ordner wählen lassen und merken; null bei Abbruch. */
export async function pickFolder(scope: string): Promise<DirHandle | null> {
  try {
    const picker = (window as unknown as { showDirectoryPicker: (o: object) => Promise<DirHandle> }).showDirectoryPicker;
    const h = await picker({ id: "klatxt-code", mode: "readwrite" });
    await tx("readwrite", (s) => s.put(h, scope)).catch(() => undefined);
    return h;
  } catch {
    return null;
  }
}

export async function forgetFolder(scope: string) {
  await tx("readwrite", (s) => s.delete(scope)).catch(() => undefined);
}

/** Schreibrecht sicherstellen – fragt den Browser nur bei einem Klick (Nutzergeste). */
export async function ensureWrite(h: DirHandle): Promise<boolean> {
  if (!h.queryPermission) return true;
  if ((await h.queryPermission({ mode: "readwrite" })) === "granted") return true;
  return (await h.requestPermission?.({ mode: "readwrite" })) === "granted";
}

export async function fileExists(h: DirHandle, path: string): Promise<boolean> {
  const parts = path.split("/");
  let dir: FileSystemDirectoryHandle = h;
  try {
    for (const p of parts.slice(0, -1)) dir = await dir.getDirectoryHandle(p);
    await dir.getFileHandle(parts.at(-1)!);
    return true;
  } catch {
    return false;
  }
}

/** Datei unter `path` (relativ, vorher mit safeRelPath geprüft) anlegen bzw. überschreiben. */
export async function writeFile(h: DirHandle, path: string, content: string): Promise<void> {
  if (!(await ensureWrite(h))) throw new Error("Der Browser hat den Schreibzugriff auf den Ordner nicht erlaubt.");
  const parts = path.split("/");
  let dir: FileSystemDirectoryHandle = h;
  for (const p of parts.slice(0, -1)) dir = await dir.getDirectoryHandle(p, { create: true });
  const file = await dir.getFileHandle(parts.at(-1)!, { create: true });
  const w = await file.createWritable();
  await w.write(content.endsWith("\n") ? content : `${content}\n`);
  await w.close();
}

/** Ohne Ordner-Unterstützung: als Download anbieten. */
export function downloadFile(path: string, content: string) {
  const url = URL.createObjectURL(new Blob([content], { type: "text/plain;charset=utf-8" }));
  const a = document.createElement("a");
  a.href = url;
  a.download = path.split("/").at(-1) ?? "datei.txt";
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

export type { DirHandle };
