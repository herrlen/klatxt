// Beim Serverstart (nur Node): Migrationen aus ./drizzle einspielen, dann stündlich abgelaufene
// Unterhaltungen löschen (Löschfristen, src/lib/retention.ts). Eine Instanz – kein Lock nötig;
// mehrfach laufen schadet nicht.
import path from "node:path";
import { drizzle } from "drizzle-orm/postgres-js";
import { migrate } from "drizzle-orm/postgres-js/migrator";
import postgres from "postgres";
import { billingSweep } from "./lib/billing/sweep";
import { PURGE_SQL } from "./lib/retention";

/** Die Datenbank startet im Stack evtl. nach der App: bis zu 2 Minuten auf sie warten. */
async function migrateWithRetry(sql: postgres.Sql) {
  for (let attempt = 1; ; attempt++) {
    try {
      await migrate(drizzle(sql), { migrationsFolder: path.join(process.cwd(), "drizzle") });
      return;
    } catch (err) {
      if (attempt >= 40) throw err;
      console.error(JSON.stringify({ event: "startup.db_wait", attempt, error: (err as Error).name }));
      await new Promise((r) => setTimeout(r, 3000));
    }
  }
}

async function start() {
  const url = process.env.DATABASE_URL;
  if (!url) return;
  const sql = postgres(url, { max: 1, onnotice: () => {} });
  await migrateWithRetry(sql);

  const purge = async () => {
    try {
      const rows = await sql.unsafe(PURGE_SQL);
      if (rows.count > 0) console.log(JSON.stringify({ event: "retention.purged", conversations: rows.count }));
    } catch (err) {
      console.error(JSON.stringify({ event: "retention.failed", error: (err as Error).name, message: (err as Error).message.slice(0, 200) }));
    }
  };
  // Abos: gekündigte beenden, Checkout-Reste aufräumen, Tarife im Gateway abgleichen
  const sweep = async () => {
    const gw = process.env.GATEWAY_URL;
    const token = process.env.GATEWAY_TOKEN;
    if (!gw || !token) return;
    try {
      const r = await billingSweep(sql, { url: gw, token });
      if (r.ended > 0 || r.stale > 0) console.log(JSON.stringify({ event: "billing.sweep", ...r }));
    } catch (err) {
      console.error(JSON.stringify({ event: "billing.sweep_failed", error: (err as Error).name, message: (err as Error).message.slice(0, 200) }));
    }
  };

  await purge();
  await sweep();
  setInterval(() => {
    void purge();
    void sweep();
  }, 60 * 60 * 1000).unref();
}

await start();
