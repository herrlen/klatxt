import { z } from "zod";
import { usage } from "@/lib/gateway";
import { addMemory, deleteAllMemories, listMemories, memoryEnabled, setMemoryEnabled } from "@/lib/memories";
import { MEMORY_MAX_CHARS, memoryLimit } from "@/lib/memory-rules";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

const err = (status: number, code: string, message?: string, extra?: object) =>
  Response.json({ error: { code, message, ...extra } }, { status });

const tierOf = (userId: string) =>
  usage(userId)
    .then((u) => u.tier)
    .catch(() => null);

/** GET – Schalter, Grenze und alle Einträge. */
export async function GET() {
  const user = await currentUser();
  if (!user) return err(401, "unauthorized", "Bitte melde dich an.");
  const [enabled, entries, tier] = await Promise.all([memoryEnabled(user.id), listMemories(user.id), tierOf(user.id)]);
  return Response.json({ enabled, limit: memoryLimit(tier), entries });
}

const post = z.object({
  text: z.string().max(MEMORY_MAX_CHARS * 4),
  quelle: z.enum(["manuell", "merken"]).default("manuell"),
  conversationId: z.uuid().optional(),
});

/** POST – Eintrag anlegen (nur auf ausdrücklichen Wunsch: Konto-Seite oder Knopf „Merken“). */
export async function POST(req: Request) {
  const user = await currentUser();
  if (!user) return err(401, "unauthorized", "Bitte melde dich an.");
  const parsed = post.safeParse(await req.json().catch(() => null));
  if (!parsed.success) return err(400, "invalid_request", "Die Anfrage ist ungültig.");
  const r = await addMemory(
    user.id,
    parsed.data.text,
    parsed.data.quelle,
    memoryLimit(await tierOf(user.id)),
    parsed.data.conversationId ?? null,
  );
  return r.ok ? Response.json(r, { status: 201 }) : err(r.status, r.code, r.message, { pruefung: r.pruefung });
}

/** PUT – Gedächtnis ein- oder ausschalten. */
export async function PUT(req: Request) {
  const user = await currentUser();
  if (!user) return err(401, "unauthorized", "Bitte melde dich an.");
  const parsed = z.object({ enabled: z.boolean() }).safeParse(await req.json().catch(() => null));
  if (!parsed.success) return err(400, "invalid_request");
  await setMemoryEnabled(user.id, parsed.data.enabled);
  return Response.json(parsed.data);
}

/** DELETE – alle Einträge löschen. */
export async function DELETE() {
  const user = await currentUser();
  if (!user) return err(401, "unauthorized", "Bitte melde dich an.");
  return Response.json({ deleted: await deleteAllMemories(user.id) });
}
