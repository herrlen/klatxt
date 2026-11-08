// Beim Serverstart (nur Node): Migrationen aus ./drizzle einspielen, dann stündlich abgelaufene
// Unterhaltungen löschen (Löschfristen, src/lib/retention.ts). Eine Instanz – kein Lock nötig;
// mehrfach laufen schadet nicht.
import path from "node:path";
import { drizzle } from "drizzle-orm/postgres-js";
import { migrate } from "drizzle-orm/postgres-js/migrator";
import postgres from "postgres";
import { PURGE_SQL } from "./lib/retention";

async function start() {
  const url = process.env.DATABASE_URL;
  if (!url) return;
  const sql = postgres(url, { max: 1, onnotice: () => {} });
  await migrate(drizzle(sql), { migrationsFolder: path.join(process.cwd(), "drizzle") });

  const purge = async () => {
    try {
      const rows = await sql.unsafe(PURGE_SQL);
      if (rows.count > 0) console.log(JSON.stringify({ event: "retention.purged", conversations: rows.count }));
    } catch (err) {
      console.error(JSON.stringify({ event: "retention.failed", error: (err as Error).name }));
    }
  };
  await purge();
  setInterval(() => void purge(), 60 * 60 * 1000).unref();
}

await start();
