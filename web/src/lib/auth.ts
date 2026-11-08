import "server-only";
import { betterAuth, type BetterAuthOptions } from "better-auth";
import { drizzleAdapter } from "better-auth/adapters/drizzle";
import { nextCookies } from "better-auth/next-js";
import { db } from "@/db";
import { schema } from "@/db/schema";
import { env } from "@/lib/env";
import { hashPassword, MAX_PASSWORD, MIN_PASSWORD, verifyPassword } from "@/lib/password";

function create() {
  const e = env();
  return betterAuth({
    baseURL: e.APP_URL,
    secret: e.AUTH_SECRET,
    trustedOrigins: [e.APP_URL],
    database: (options: BetterAuthOptions) =>
      drizzleAdapter(db(), {
        provider: "pg",
        schema: {
          user: schema.user,
          session: schema.session,
          account: schema.account,
          verification: schema.verification,
        },
      })(options),
    // E1: Registrierung zu, Konten per scripts/create-user.ts. Selbstregistrierung kommt mit E2.
    emailAndPassword: {
      enabled: true,
      disableSignUp: true,
      minPasswordLength: MIN_PASSWORD,
      maxPasswordLength: MAX_PASSWORD,
      password: { hash: hashPassword, verify: ({ hash, password }) => verifyPassword(hash, password) },
    },
    session: { expiresIn: 60 * 60 * 24 * 30 },
    rateLimit: { enabled: e.NODE_ENV === "production", window: 60, max: 100 },
    plugins: [nextCookies()],
  });
}

let instance: ReturnType<typeof create> | undefined;

export function auth() {
  instance ??= create();
  return instance;
}
