import "server-only";
import { betterAuth, type BetterAuthOptions } from "better-auth";
import { drizzleAdapter } from "better-auth/adapters/drizzle";
import { APIError, createAuthMiddleware } from "better-auth/api";
import { captcha } from "better-auth/plugins";
import { nextCookies } from "better-auth/next-js";
import { db } from "@/db";
import { schema } from "@/db/schema";
import { env } from "@/lib/env";
import { buttonMail, sendMail } from "@/lib/mail";
import { hashPassword, MAX_PASSWORD, MIN_PASSWORD, verifyPassword } from "@/lib/password";

/** Fassung der Nutzungsbedingungen, der bei der Registrierung zugestimmt wird. */
export const TERMS_VERSION = "2026-11-entwurf";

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
    verification: { storeIdentifier: "hashed" },
    user: {
      additionalFields: {
        // Nur der Server setzt sie (databaseHooks) – nie aus der Anfrage.
        termsAcceptedAt: { type: "date", required: false, input: false },
        termsVersion: { type: "string", required: false, input: false },
      },
    },
    emailAndPassword: {
      enabled: true,
      disableSignUp: !e.REGISTRATION_OPEN,
      requireEmailVerification: true,
      minPasswordLength: MIN_PASSWORD,
      maxPasswordLength: MAX_PASSWORD,
      password: { hash: hashPassword, verify: ({ hash, password }) => verifyPassword(hash, password) },
      resetPasswordTokenExpiresIn: 30 * 60,
      revokeSessionsOnPasswordReset: true,
      sendResetPassword: async ({ user, token }) => {
        // Direkt auf unsere Seite – nichts, was ein Mail-Scanner durch bloßes Öffnen verbraucht.
        const url = new URL("/passwort-neu", e.APP_URL);
        url.searchParams.set("token", token);
        await sendMail(
          user.email,
          "Neues Passwort für Klatxt",
          buttonMail({
            heading: "Neues Passwort festlegen",
            intro: "Mit dem Knopf legst du ein neues Passwort für Klatxt fest. Der Link gilt 30 Minuten und nur einmal. Danach meldest du dich überall neu an.",
            button: "Passwort festlegen",
            url: url.toString(),
            outro: "Du hast das nicht angefordert? Dann ignoriere diese Mail – dein Passwort bleibt, wie es ist.",
          }),
        );
      },
    },
    emailVerification: {
      sendOnSignUp: true,
      autoSignInAfterVerification: true,
      expiresIn: 24 * 60 * 60,
      sendVerificationEmail: async ({ user, url }) => {
        await sendMail(
          user.email,
          "Bitte bestätige deine E-Mail-Adresse",
          buttonMail({
            heading: "Willkommen bei Klatxt",
            intro: "Bitte bestätige deine E-Mail-Adresse, dann kannst du loslegen. Der Link gilt 24 Stunden.",
            button: "E-Mail-Adresse bestätigen",
            url,
            outro: "Du hast dich nicht bei Klatxt registriert? Dann ignoriere diese Mail – ohne Bestätigung wird kein Konto aktiv.",
          }),
        );
      },
    },
    session: { expiresIn: 60 * 60 * 24 * 30 },
    rateLimit: {
      enabled: e.NODE_ENV === "production",
      window: 60,
      max: 100,
      customRules: {
        "/sign-in/email": { window: 60, max: 5 },
        "/sign-up/email": { window: 600, max: 3 },
        "/request-password-reset": { window: 600, max: 3 },
        "/send-verification-email": { window: 600, max: 3 },
      },
    },
    hooks: {
      before: createAuthMiddleware(async (ctx) => {
        if (ctx.path !== "/sign-up/email") return;
        const body = (ctx.body ?? {}) as { acceptTerms?: unknown; confirmAge?: unknown };
        if (body.acceptTerms !== true || body.confirmAge !== true) {
          throw new APIError("BAD_REQUEST", {
            message: "Bitte stimme den Nutzungsbedingungen zu und bestätige, dass du mindestens 16 Jahre alt bist.",
          });
        }
      }),
    },
    databaseHooks: {
      user: {
        create: {
          before: async (user) => ({
            data: { ...user, termsAcceptedAt: new Date(), termsVersion: TERMS_VERSION },
          }),
        },
      },
    },
    plugins: [
      ...(e.RECAPTCHA_SECRET
        ? [
            captcha({
              provider: "google-recaptcha",
              secretKey: e.RECAPTCHA_SECRET,
              minScore: 0.5,
              allowedHostnames: [new URL(e.APP_URL).hostname],
              endpoints: ["/sign-up/email", "/sign-in/email", "/request-password-reset", "/send-verification-email"],
            }),
          ]
        : []),
      nextCookies(),
    ],
  });
}

let instance: ReturnType<typeof create> | undefined;

export function auth() {
  instance ??= create();
  return instance;
}

export function registrationOpen(): boolean {
  return env().REGISTRATION_OPEN;
}

/** Öffentlicher Site-Key für reCAPTCHA – nur, wenn das Captcha wirklich an ist. */
export function recaptchaSiteKey(): string | null {
  const e = env();
  return e.RECAPTCHA_SECRET && e.RECAPTCHA_SITE_KEY ? e.RECAPTCHA_SITE_KEY : null;
}
