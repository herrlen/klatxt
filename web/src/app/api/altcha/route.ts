import { newChallenge } from "@/lib/altcha";

export const dynamic = "force-dynamic";

/** GET /api/altcha – neue Rechenaufgabe für das Captcha (selbst gehostet, kein Drittanbieter). */
export async function GET() {
  return Response.json(await newChallenge(), { headers: { "cache-control": "no-store" } });
}
