// Passwörter: Argon2id aus node:crypto (OWASP: m ≥ 19 MiB, t ≥ 2; hier 64 MiB, t = 3, p = 1),
// im PHC-Format – wie emuchat. Reine Funktionen, keine Umgebung nötig.
import { argon2, randomBytes, timingSafeEqual } from "node:crypto";

const ARGON2 = { memory: 65_536, passes: 3, parallelism: 1, tagLength: 32 } as const;
const PHC = /^\$argon2id\$v=19\$m=(\d+),t=(\d+),p=(\d+)\$([A-Za-z0-9+/]+)\$([A-Za-z0-9+/]+)$/;
const b64 = (b: Buffer) => b.toString("base64").replace(/=+$/, "");

// Jede Berechnung belegt 64 MiB. Der Container hat 384 MB – darum höchstens zwei zugleich, der Rest
// wartet. Sonst reichen ein paar gleichzeitige Anmeldungen (oder absichtliche Anfragen), um den
// Prozess aus dem Speicher zu werfen. Am globalen Objekt: ein Zähler je Prozess, nicht je Bundle.
const MAX_PARALLEL = 2;
const gate = ((globalThis as typeof globalThis & { __klatxtArgonGate?: { running: number; waiting: (() => void)[] } })
  .__klatxtArgonGate ??= { running: 0, waiting: [] });

async function limited<T>(work: () => Promise<T>): Promise<T> {
  if (gate.running >= MAX_PARALLEL) await new Promise<void>((go) => gate.waiting.push(go));
  else gate.running++;
  try {
    return await work();
  } finally {
    // Den Platz direkt weiterreichen (running bleibt gleich) oder freigeben.
    const next = gate.waiting.shift();
    if (next) next();
    else gate.running--;
  }
}

function argon2id(
  password: string,
  salt: Buffer,
  p: { memory: number; passes: number; parallelism: number; tagLength: number },
): Promise<Buffer> {
  return limited(
    () =>
      new Promise((resolve, reject) =>
        argon2("argon2id", { message: password, nonce: salt, ...p }, (error: Error | null, hash: Buffer) =>
          error ? reject(error) : resolve(hash),
        ),
      ),
  );
}

export async function hashPassword(password: string): Promise<string> {
  const salt = randomBytes(16);
  const hash = await argon2id(password, salt, ARGON2);
  return `$argon2id$v=19$m=${ARGON2.memory},t=${ARGON2.passes},p=${ARGON2.parallelism}$${b64(salt)}$${b64(hash)}`;
}

export async function verifyPassword(hash: string, password: string): Promise<boolean> {
  const m = PHC.exec(hash);
  if (!m) return false;
  const expected = Buffer.from(m[5]!, "base64");
  const actual = await argon2id(password, Buffer.from(m[4]!, "base64"), {
    memory: Number(m[1]),
    passes: Number(m[2]),
    parallelism: Number(m[3]),
    tagLength: expected.length,
  });
  return actual.length === expected.length && timingSafeEqual(actual, expected);
}

export const MIN_PASSWORD = 10;
export const MAX_PASSWORD = 128;
