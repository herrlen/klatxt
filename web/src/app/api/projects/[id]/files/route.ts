import { ExtractError, extractText, MAX_FILE_BYTES } from "@/lib/extract";
import { limiter } from "@/lib/rate-limit";
import { usage } from "@/lib/gateway";
import { isPaidTier } from "@/lib/billing/plans";
import { MAX_FILES, MAX_PROJECT_CHARS } from "@/lib/project-context";
import { after } from "next/server";
import { addFile, countFiles, embedMissing, getProject, projectFileChars } from "@/lib/projects";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

const fail = (status: number, code: string, message: string) =>
  Response.json({ error: { code, message } }, { status });

/**
 * Datei ins Projekt: Text auslesen und speichern – die Originaldatei wird nicht aufbewahrt.
 * Nur in bezahlten Tarifen (ab Klatxt Pro).
 */
export async function POST(req: Request, ctx: { params: Promise<{ id: string }> }) {
  const user = await currentUser();
  if (!user) return fail(401, "unauthorized", "Bitte melde dich an.");
  const { id } = await ctx.params;
  if (!(await getProject(user.id, id))) return fail(404, "not_found", "Dieses Projekt gibt es nicht.");

  const tier = await usage(user.id)
    .then((u) => u.tier)
    .catch(() => null);
  if (!isPaidTier(tier)) {
    return fail(403, "tier", "Dateien im Projekt gibt es ab Klatxt Pro. Anweisungen kannst du in jedem Tarif hinterlegen.");
  }
  if ((await countFiles(id)) >= MAX_FILES) return fail(400, "limit", `Höchstens ${MAX_FILES} Dateien pro Projekt.`);

  // Bremse für beide Wege: Das Lesen von PDF, Word und Excel kostet Rechenzeit im gemeinsamen Prozess,
  // und jede neue Datei – auch eingefügter Text – wird danach für die Bedeutungssuche eingebettet.
  // 20 Dateien je 10 Minuten.
  if (!limiter("file-upload", [{ limit: 20, ms: 10 * 60_000 }]).take(user.id)) {
    return fail(429, "rate_limited", "Das waren viele Dateien auf einmal. Bitte warte ein paar Minuten.");
  }

  // „Textinhalt hinzufügen“: eingefügter Text als eigene Datei
  if (req.headers.get("content-type")?.startsWith("application/json")) {
    const b = (await req.json().catch(() => null)) as { name?: unknown; text?: unknown } | null;
    const text = typeof b?.text === "string" ? b.text.replace(/\r\n/g, "\n").trim() : "";
    const raw = typeof b?.name === "string" && b.name.trim() ? b.name.trim() : "Textinhalt";
    const name = raw.replace(/[\\/\u0000-\u001f]/g, "_").slice(0, 200);
    if (!text) return fail(400, "invalid_request", "Bitte füge einen Text ein.");
    if (text.length > 200_000) return fail(413, "too_large", "Höchstens 200.000 Zeichen auf einmal.");
    if ((await projectFileChars(id)) + text.length > MAX_PROJECT_CHARS) {
      return fail(400, "project_full", "Das Projekt ist voll (höchstens 1 Mio. Zeichen Dateitext). Entferne eine Datei.");
    }
    const bytes = Buffer.byteLength(text);
    const saved = await addFile(id, { name, kind: "text", bytes, content: text });
    after(() => embedMissing(user.id, id).catch(() => undefined));
    return Response.json({ id: saved.id, name, kind: "text", bytes, chars: text.length, truncated: false }, { status: 201 });
  }

  const length = Number(req.headers.get("content-length") ?? 0);
  if (length > MAX_FILE_BYTES + 64 * 1024) return fail(413, "too_large", "Die Datei ist größer als 10 MB.");

  let file: File | null = null;
  try {
    const form = await req.formData();
    const f = form.get("file");
    file = f instanceof File ? f : null;
  } catch {
    return fail(400, "invalid_request", "Upload nicht lesbar.");
  }
  if (!file) return fail(400, "invalid_request", "Keine Datei im Upload.");
  const name = file.name.replace(/[\\/\u0000-\u001f]/g, "_").slice(0, 200) || "Datei";
  if (file.size > MAX_FILE_BYTES) return fail(413, "too_large", "Die Datei ist größer als 10 MB.");

  try {
    const { kind, text, truncated } = await extractText(name, Buffer.from(await file.arrayBuffer()));
    if ((await projectFileChars(id)) + text.length > MAX_PROJECT_CHARS) {
      return fail(400, "project_full", "Das Projekt ist voll (höchstens 1 Mio. Zeichen Dateitext). Entferne eine Datei.");
    }
    const saved = await addFile(id, { name, kind, bytes: file.size, content: text });
    // Bedeutungssuche: Abschnitte nach der Antwort im Hintergrund einbetten
    after(() => embedMissing(user.id, id).catch(() => undefined));
    return Response.json({ id: saved.id, name, kind, bytes: file.size, chars: text.length, truncated }, { status: 201 });
  } catch (err) {
    if (err instanceof ExtractError) return fail(422, "unreadable", err.message);
    console.error(JSON.stringify({ event: "project.file_failed", error: (err as Error).name }));
    return fail(500, "error", "Die Datei konnte nicht gespeichert werden.");
  }
}
