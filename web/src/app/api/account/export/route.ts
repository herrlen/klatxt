import { exportUserData } from "@/lib/conversations";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";

/** Selbstauskunft: alle gespeicherten Daten des Kontos als JSON-Datei (DSGVO Art. 15 und 20). */
export async function GET() {
  const user = await currentUser();
  if (!user) return Response.json({ error: { code: "unauthorized" } }, { status: 401 });
  const data = await exportUserData(user.id);
  const date = new Date().toISOString().slice(0, 10);
  return new Response(JSON.stringify(data, null, 2), {
    headers: {
      "content-type": "application/json; charset=utf-8",
      "content-disposition": `attachment; filename="klatxt-export-${date}.json"`,
      "cache-control": "no-store",
    },
  });
}
