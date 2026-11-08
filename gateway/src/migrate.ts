import { loadEnv } from "./env.js";
import { PostgresStore } from "./store.js";

const env = loadEnv();
if (!env.DATABASE_URL) throw new Error("DATABASE_URL fehlt");
const store = new PostgresStore(env.DATABASE_URL);
await store.migrate();
await store.close();
console.log("Migrationen eingespielt");
