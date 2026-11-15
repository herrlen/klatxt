import { getConversation, getMessages } from "@/lib/conversations";
import { conversationMarkdown, exportFileName } from "@/lib/markdown-export";
import { AI_HEADERS } from "@/lib/ai-label";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

/** GET – eine Unterhaltung als Markdown mit YAML-Kopf und KI-Kennzeichnung (Art. 50 Abs. 2). */
export async function GET(_req: Request, ctx: { params: Promise<{ id: string }> }) {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  const { id } = await ctx.params;
  const conv = /^[0-9a-f-]{36}$/.test(id) ? await getConversation(user.id, id) : null;
  if (!conv) return Response.json({ error: { code: "not_found" } }, { status: 404 });
  const messages = await getMessages(conv.id);
  const md = conversationMarkdown(
    { title: conv.title, createdAt: conv.createdAt, mode: conv.mode },
    messages.map((m) => ({ role: m.role, content: m.content, task: m.task, createdAt: m.createdAt })),
  );
  return new Response(md, {
    headers: {
      "content-type": "text/markdown; charset=utf-8",
      "content-disposition": `attachment; filename="${exportFileName(conv.title)}"`,
      "cache-control": "no-store",
      ...AI_HEADERS,
    },
  });
}
