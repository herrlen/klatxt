import { randomBytes } from "node:crypto";
import { env } from "@/lib/env";
import { githubOAuthEnabled } from "@/lib/github";
import { safeNext, STATE_COOKIE } from "@/lib/github-oauth";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";


/** Startet „GitHub verbinden“: Zustand ins Cookie, dann weiter zu GitHub. */
export async function GET(req: Request) {
  const user = await currentUser();
  if (!user) return Response.redirect(new URL("/login", env().APP_URL), 303);
  const next = safeNext(new URL(req.url).searchParams.get("next"));
  if (!githubOAuthEnabled()) return Response.redirect(new URL(next, env().APP_URL), 303);
  const state = randomBytes(16).toString("hex");
  const auth = new URL("https://github.com/login/oauth/authorize");
  auth.searchParams.set("client_id", env().GITHUB_CLIENT_ID);
  auth.searchParams.set("redirect_uri", new URL("/api/github/callback", env().APP_URL).toString());
  // „repo“: private Repos lesen (GitHub kennt für OAuth-Apps keinen reinen Lesezugriff)
  auth.searchParams.set("scope", "repo");
  auth.searchParams.set("state", state);
  auth.searchParams.set("allow_signup", "false");
  const secure = env().APP_URL.startsWith("https://") ? "; Secure" : "";
  return new Response(null, {
    status: 303,
    headers: {
      location: auth.toString(),
      "set-cookie": `${STATE_COOKIE}=${state}.${encodeURIComponent(next)}; Path=/api/github; HttpOnly; SameSite=Lax; Max-Age=600${secure}`,
    },
  });
}
