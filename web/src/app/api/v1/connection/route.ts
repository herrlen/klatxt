import { bearer, connectionForKey, revokeConnection } from "@/lib/connect";

export const dynamic = "force-dynamic";

/** Die App trennt selbst (z. B. Inhaber trennt in emuchat): Schlüssel gilt sofort nicht mehr. */
export async function DELETE(req: Request) {
  const conn = await connectionForKey(bearer(req));
  if (!conn) return new Response(null, { status: 204 });
  await revokeConnection(conn.userId, conn.id);
  console.log(JSON.stringify({ event: "connect.revoked_by_app", app: conn.app }));
  return new Response(null, { status: 204 });
}
