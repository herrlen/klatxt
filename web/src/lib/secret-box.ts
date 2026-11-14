// Kleine Geheimnisse (z. B. GitHub-Token) verschlüsselt ablegen: AES-256-GCM, Schlüssel per HKDF aus
// AUTH_SECRET mit eigenem Zweck abgeleitet. Rein bis auf node:crypto – damit testbar.
import { createCipheriv, createDecipheriv, hkdfSync, randomBytes } from "node:crypto";

const VERSION = "v1";

/** 32-Byte-Schlüssel für einen Zweck (z. B. „github-token“) aus dem Hauptgeheimnis. */
export function deriveKey(secret: string, purpose: string): Buffer {
  return Buffer.from(hkdfSync("sha256", secret, "klatxt-secret-box", purpose, 32));
}

export function seal(key: Buffer, plain: string): string {
  const iv = randomBytes(12);
  const c = createCipheriv("aes-256-gcm", key, iv);
  const ct = Buffer.concat([c.update(plain, "utf8"), c.final()]);
  return `${VERSION}:${Buffer.concat([iv, c.getAuthTag(), ct]).toString("base64url")}`;
}

/** null, wenn der Wert nicht (mehr) zu entschlüsseln ist – z. B. nach Wechsel von AUTH_SECRET. */
export function open(key: Buffer, sealed: string): string | null {
  const [v, b64] = sealed.split(":");
  if (v !== VERSION || !b64) return null;
  const raw = Buffer.from(b64, "base64url");
  if (raw.length < 29) return null;
  try {
    const d = createDecipheriv("aes-256-gcm", key, raw.subarray(0, 12));
    d.setAuthTag(raw.subarray(12, 28));
    return Buffer.concat([d.update(raw.subarray(28)), d.final()]).toString("utf8");
  } catch {
    return null;
  }
}
