// Legt ein Konto an (E1: Registrierung ist zu, Zugang auf Einladung).
//   pnpm create-user <email> "<Name>"            → Passwort wird erzeugt und einmal angezeigt
//   KLATXT_PASSWORD=… pnpm create-user <email> "<Name>"
import { randomBytes, randomUUID } from "node:crypto";
import { existsSync } from "node:fs";
import postgres from "postgres";
import { hashPassword, MIN_PASSWORD } from "../src/lib/password";

if (existsSync(".env")) process.loadEnvFile(".env");

const [email, name] = process.argv.slice(2);
if (!email || !name || !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) {
  console.error('Aufruf: pnpm create-user <email> "<Name>"');
  process.exit(1);
}
const password = process.env.KLATXT_PASSWORD ?? randomBytes(12).toString("base64url");
if (password.length < MIN_PASSWORD) {
  console.error(`Passwort zu kurz (mindestens ${MIN_PASSWORD} Zeichen).`);
  process.exit(1);
}

const sql = postgres(process.env.DATABASE_URL!, { max: 1, onnotice: () => {} });
try {
  const normalized = email.trim().toLowerCase();
  const exists = await sql`select 1 from "user" where email = ${normalized}`;
  if (exists.length > 0) throw new Error(`Konto ${normalized} gibt es schon.`);
  const id = randomUUID();
  const hash = await hashPassword(password);
  await sql.begin(async (tx) => {
    await tx`insert into "user" (id, name, email, "emailVerified") values (${id}, ${name}, ${normalized}, true)`;
    await tx`insert into account (id, "accountId", "providerId", "userId", password)
             values (${randomUUID()}, ${id}, 'credential', ${id}, ${hash})`;
  });
  console.log(`Konto angelegt: ${normalized} (${id})`);
  if (!process.env.KLATXT_PASSWORD) console.log(`Passwort (nur jetzt sichtbar): ${password}`);
} catch (err) {
  console.error((err as Error).message);
  process.exitCode = 1;
} finally {
  await sql.end();
}
