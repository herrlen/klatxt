// Browser-Seite des Captchas: Aufgabe holen, unsichtbar lösen, Lösung als Base64-JSON zurückgeben.
import { solveChallenge, type Challenge } from "altcha-lib";
import { deriveKey } from "altcha-lib/algorithms/web/sha";

export async function solveAltcha(): Promise<string | null> {
  const res = await fetch("/api/altcha", { cache: "no-store" });
  if (!res.ok) return null;
  const challenge = (await res.json()) as Challenge;
  const solution = await solveChallenge({ challenge, deriveKey, timeout: 30_000 });
  if (!solution) return null;
  const json = JSON.stringify({ challenge, solution });
  return btoa(String.fromCharCode(...new TextEncoder().encode(json)));
}
