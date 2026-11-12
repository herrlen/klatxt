import { dbState } from "@/lib/startup-state";

export const dynamic = "force-dynamic";

/** 200, sobald die Migrationen durch sind; vorher 503 mit Zustand (pending/failed). */
export function GET() {
  const db = dbState();
  if (db.state === "ready") return Response.json({ ok: true, database: "ok" });
  return Response.json({ ok: false, database: db.state, error: db.error }, { status: 503 });
}
