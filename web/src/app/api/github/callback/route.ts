import { createHash, timingSafeEqual } from "node:crypto";
import { cookies } from "next/headers";
import { env } from "@/lib/env";
import { connectWithCode, githubOAuthEnabled } from "@/lib/github";
import { currentUser } from "@/lib/session";
import { safeNext, STATE_COOKIE } from "@/lib/github-oauth";

export const dynamic = "force-dynamic";

/** Rückkehr von GitHub: Zustand prüfen, Code eintauschen, zurück zur Ausgangsseite. */
export async function GET(req: Request) {
  const user = await currentUser();
  if (!user) return Response.redirect(new URL("/login", env().APP_URL), 303);
  const url = new URL(req.url);
  const raw = (await cookies()).get(STATE_COOKIE)?.value ?? "";
  const dot = raw.indexOf(".");
  const state = dot > 0 ? raw.slice(0, dot) : "";
  let next = safeNext(null);
  try {
    next = safeNext(dot > 0 ? decodeURIComponent(raw.slice(dot + 1)) : null);
  } catch {
    // kaputtes Cookie: zurück zum Konto
  }
  const given = url.searchParams.get("state") ?? "";
  const code = url.searchParams.get("code");
  let result = "fehler";
  if (
    githubOAuthEnabled() &&
    code &&
    state.length === 32 &&
    given.length === 32 &&
    // Hashes vergleichen: gleich lange Zeichenketten können verschieden viele Bytes haben (dann wirft timingSafeEqual).
    timingSafeEqual(createHash("sha256").update(state).digest(), createHash("sha256").update(given).digest())
  ) {
    try {
      await connectWithCode(user.id, code, new URL("/api/github/callback", env().APP_URL).toString());
      result = "verbunden";
    } catch (err) {
      console.error(JSON.stringify({ event: "github.connect_failed", error: (err as Error).name }));
    }
  } else if (url.searchParams.get("error") === "access_denied") {
    result = "abgebrochen";
  }
  const target = new URL(next, env().APP_URL);
  target.searchParams.set("github", result);
  return new Response(null, {
    status: 303,
    headers: { location: target.toString(), "set-cookie": `${STATE_COOKIE}=; Path=/api/github; HttpOnly; SameSite=Lax; Max-Age=0` },
  });
}
