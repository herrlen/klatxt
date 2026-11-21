// Beim Serverstart (nur Node): Migrationen aus ./drizzle einspielen, dann stündlich abgelaufene
// Unterhaltungen löschen (Löschfristen, src/lib/retention.ts). Eine Instanz – kein Lock nötig;
// mehrfach laufen schadet nicht.
import path from "node:path";
import { drizzle } from "drizzle-orm/postgres-js";
import { migrate } from "drizzle-orm/postgres-js/migrator";
import postgres from "postgres";
import { mollie } from "./lib/billing/mollie";
import { billingSweep } from "./lib/billing/sweep";
import { PURGE_SQL } from "./lib/retention";
import { setDbState } from "./lib/startup-state";

/** Migrationen einspielen; true, wenn es geklappt hat. Wirft nie. */
async function tryMigrate(sql: postgres.Sql, attempt: number): Promise<boolean> {
  try {
    await migrate(drizzle(sql), { migrationsFolder: path.join(process.cwd(), "drizzle") });
    setDbState("ready");
    return true;
  } catch (err) {
    const e = err as Error;
    setDbState("pending", e.name);
    console.error(JSON.stringify({ event: "startup.db_wait", attempt, error: e.name, message: e.message.slice(0, 200) }));
    return false;
  }
}

async function start() {
  const url = process.env.DATABASE_URL;
  if (!url) return;
  const sql = postgres(url, { max: 1, onnotice: () => {} });
  setDbState("pending");

  // Die Datenbank startet im Stack evtl. nach der App: bis zu 2 Minuten blockierend warten.
  // Klappt es danach nicht, läuft der Server trotzdem weiter (/health meldet 503) und versucht es
  // im Hintergrund alle 30 s erneut. Früher warf register() hier – Next.js beantwortete danach
  // jede Anfrage mit 500, bis jemand den Container neu startete (Ausfall 12.11.2026).
  let attempt = 1;
  let ready = await tryMigrate(sql, attempt);
  while (!ready && attempt < 40) {
    await new Promise((r) => setTimeout(r, 3000));
    ready = await tryMigrate(sql, ++attempt);
  }
  if (!ready) {
    setDbState("failed");
    console.error(JSON.stringify({ event: "startup.db_unavailable", attempts: attempt }));
    // bewusst ohne await: register() muss zurückkehren, damit der Server Anfragen annimmt
    void new Promise<void>((resolve) => {
      const retry = setInterval(() => {
        void tryMigrate(sql, ++attempt).then((ok) => {
          if (!ok) return setDbState("failed");
          clearInterval(retry);
          resolve();
        });
      }, 30_000);
    }).then(() => startJobs(sql));
    return;
  }
  await startJobs(sql);
}

async function startJobs(sql: postgres.Sql) {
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
      // Zahlungsanbieter unter denselben Bedingungen wie in billing/service.ts (live nur mit Freigabe)
      const key = process.env.MOLLIE_API_KEY ?? "";
      const billingOn =
        process.env.BILLING_ENABLED === "true" &&
        (key.startsWith("test_") || (key.startsWith("live_") && process.env.BILLING_LIVE === "true"));
      const provider = billingOn ? mollie(key, fetch, process.env.MOLLIE_API_URL || undefined) : null;
      const r = await billingSweep(sql, { url: gw, token }, new Date(), provider);
      if (r.ended > 0 || r.stale > 0 || r.overdue > 0 || r.failed > 0) console.log(JSON.stringify({ event: "billing.sweep", ...r }));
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

try {
  await start();
} catch (err) {
  // Nie aus register() werfen – sonst liefert Next.js für alles 500.
  console.error(JSON.stringify({ event: "startup.failed", error: (err as Error).name, message: (err as Error).message.slice(0, 200) }));
}
