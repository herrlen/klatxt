import { z } from "zod";
import { saveSettings } from "@/lib/conversations";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

const body = z.object({ defaultRetentionDays: z.union([z.literal(7), z.literal(30), z.null()]) });

export async function PUT(req: Request) {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  const parsed = body.safeParse(await req.json().catch(() => null));
  if (!parsed.success) return Response.json({ error: { code: "invalid_request" } }, { status: 400 });
  await saveSettings(user.id, parsed.data.defaultRetentionDays);
  return Response.json(parsed.data);
}
