import "server-only";
import { createHmac } from "node:crypto";
import { CappedMap, createChallenge, randomInt, verifySolution, type Challenge, type Solution } from "altcha-lib";
import { deriveKey } from "altcha-lib/algorithms/sha";
import { env } from "@/lib/env";

/**
 * Selbst gehostetes Captcha (ALTCHA, Proof-of-Work) – ohne Drittanbieter, ohne Cookies, ohne
 * Tracking (Entscheidung E3, AI-ACT-PRUEFUNG.md). Der Browser muss eine kleine Rechenaufgabe
 * lösen; für Menschen unsichtbar (≈ 0,2–1 s), für Massen-Registrierungen teuer.
 */

/** Schwierigkeit: Zahl, bis zu der der Browser im Schnitt die Hälfte durchprobiert. */
export const ALTCHA_MAX = 120_000;
export const ALTCHA_MIN = 20_000;
/** Gültigkeit einer Aufgabe */
export const ALTCHA_TTL_SECONDS = 600;

// Eigener Schlüssel, aus AUTH_SECRET abgeleitet – kein weiteres Geheimnis nötig.
const secrets = () => {
  const base = env().AUTH_SECRET;
  return {
    signature: createHmac("sha256", base).update("klatxt/altcha/signature").digest("hex"),
    key: createHmac("sha256", base).update("klatxt/altcha/key").digest("hex"),
  };
};

// Jede Lösung gilt nur einmal (bis zum Ablauf der Aufgabe). Ein Container – Speicher reicht.
const store = globalThis as unknown as { __klatxtAltchaUsed?: CappedMap<string, number> };
const used = () => (store.__klatxtAltchaUsed ??= new CappedMap<string, number>({ maxSize: 50_000 }));

export async function newChallenge(): Promise<Challenge> {
  const s = secrets();
  return createChallenge({
    algorithm: "SHA-256",
    cost: 1,
    counter: randomInt(ALTCHA_MAX, ALTCHA_MIN),
    deriveKey,
    expiresAt: Math.floor(Date.now() / 1000) + ALTCHA_TTL_SECONDS,
    hmacSignatureSecret: s.signature,
    hmacKeySignatureSecret: s.key,
  });
}

type Payload = { challenge: Challenge; solution: Solution };

/** Prüft die Lösung aus dem Header x-captcha-response (Base64-JSON). */
export async function verifyAltcha(header: string | null | undefined): Promise<boolean> {
  if (!header || header.length > 4000) return false;
  let payload: Payload;
  try {
    payload = JSON.parse(Buffer.from(header, "base64").toString("utf8")) as Payload;
  } catch {
    return false;
  }
  const sig = payload?.challenge?.signature;
  if (!sig || !payload.solution || typeof payload.solution.counter !== "number") return false;
  if (used().get(sig) !== undefined) return false;
  const s = secrets();
  try {
    const r = await verifySolution({
      challenge: payload.challenge,
      solution: payload.solution,
      deriveKey,
      hmacSignatureSecret: s.signature,
      hmacKeySignatureSecret: s.key,
    });
    if (!r.verified) return false;
  } catch {
    return false;
  }
  // Atomar: von zwei gleichzeitigen Anfragen mit derselben Lösung gewinnt nur eine
  return used().setIfAbsent(sig, Date.now());
}
