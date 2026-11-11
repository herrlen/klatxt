import "server-only";
import type { BetterAuthPlugin } from "better-auth";
import { createAuthEndpoint } from "better-auth/api";
import { setSessionCookie } from "better-auth/cookies";
import { z } from "zod";
import { consumeLoginToken } from "@/lib/app-accounts";
import { isAccountApp, RETURN_COOKIE, RETURN_COOKIE_MAX_AGE } from "@/lib/app-accounts-rules";

/**
 * GET /api/auth/app-login?token=… – Einmal-Anmeldelink aus einer App (emuchat „Tarif wählen“).
 * Löst den Link genau einmal ein, meldet an und leitet auf das Ziel (/tarife). Ungültig → /login.
 * Merkt sich die App für eine Stunde, damit /tarife „Zurück zu emuchat“ zeigt.
 */
export const appLogin = () =>
  ({
    id: "app-login",
    endpoints: {
      appLogin: createAuthEndpoint(
        "/app-login",
        { method: "GET", query: z.object({ token: z.string().max(100) }) },
        async (ctx) => {
          const row = await consumeLoginToken(ctx.query.token);
          if (!row) throw ctx.redirect("/login?link=ungueltig");
          const user = await ctx.context.internalAdapter.findUserById(row.userId);
          if (!user) throw ctx.redirect("/login?link=ungueltig");
          const session = await ctx.context.internalAdapter.createSession(user.id);
          await setSessionCookie(ctx, { session, user });
          if (isAccountApp(row.app)) {
            ctx.setCookie(RETURN_COOKIE, row.app, {
              httpOnly: true,
              sameSite: "lax",
              secure: ctx.context.baseURL.startsWith("https://"),
              path: "/",
              maxAge: RETURN_COOKIE_MAX_AGE,
            });
          }
          console.log(JSON.stringify({ event: "app_login.used", app: row.app }));
          throw ctx.redirect(row.next);
        },
      ),
    },
  }) satisfies BetterAuthPlugin;
