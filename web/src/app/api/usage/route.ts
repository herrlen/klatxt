import { usage } from "@/lib/gateway";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

export async function GET() {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  try {
    return Response.json(await usage(user.id));
  } catch {
    return Response.json({ error: { code: "unavailable" } }, { status: 503 });
  }
}
