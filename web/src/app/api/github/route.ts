import { disconnect, getConnection, githubOAuthEnabled } from "@/lib/github";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

/** Stand der GitHub-Verbindung (für Konto und Repo-Auswahl). */
export async function GET() {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  const c = await getConnection(user.id);
  return Response.json({ enabled: githubOAuthEnabled(), login: c?.login ?? null });
}

/** GitHub trennen: Freigabe widerrufen, Token löschen. Eingelesener Code bleibt in den Projekten. */
export async function DELETE() {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  await disconnect(user.id);
  return new Response(null, { status: 204 });
}
