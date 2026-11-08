import { searchConversations } from "@/lib/conversations";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

/** GET /api/search?q=… → Unterhaltungen, deren Titel oder Nachrichten den Begriff enthalten. */
export async function GET(req: Request) {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized", message: "Bitte melde dich an." } }, { status: 401 });
  const q = (new URL(req.url).searchParams.get("q") ?? "").trim().slice(0, 100);
  if (q.length < 2) return Response.json({ hits: [] });
  return Response.json({ hits: await searchConversations(user.id, q) });
}
