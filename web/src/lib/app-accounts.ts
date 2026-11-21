import "server-only";
import { randomBytes, randomUUID } from "node:crypto";
import { and, desc, eq, gt, lt, sql } from "drizzle-orm";
import { db } from "@/db";
import { appAccount, appLoginToken, user } from "@/db/schema";
import { env } from "@/lib/env";
import { sha256 } from "@/lib/connect-rules";
import {
  accountName,
  loginTarget,
  LOGIN_TOKEN_TTL_MS,
  matchDecision,
  normalizeEmail,
  type AccountApp,
  type MatchDecision,
} from "@/lib/app-accounts-rules";

// Konten aus anderen Apps (Variante C, 11.11.2026; docs/VERBUNDENE-APPS.md). Die App fragt Server zu
// Server mit ihrem Geheimnis; Klatxt sucht das Konto mit derselben bestätigten Adresse oder legt es an.

/** Geheimnis einer App (gleiches wie für /verbinden) und ihre Startadresse für „Zurück zu …“ */
export function accountAppSettings(app: AccountApp): { secret: string; url: string } {
  const e = env();
  switch (app) {
    case "emuchat":
      return { secret: e.CONNECT_EMUCHAT_SECRET, url: e.EMUCHAT_URL };
  }
}

export type EnsureResult =
  | { ok: true; accountId: string; created: boolean }
  | { ok: false; reason: Exclude<MatchDecision, "link" | "create"> };

async function byEmail(email: string) {
  const [u] = await db()
    .select({ id: user.id, emailVerified: user.emailVerified })
    .from(user)
    .where(eq(sql`lower(${user.email})`, email))
    .limit(1);
  return u ?? null;
}

/**
 * Klatxt-Konto zu einer Person der App: vorhandenes (bestätigtes) Konto mit derselben Adresse oder ein
 * neues, bestätigtes Konto ohne Passwort (Anmeldung dann per Link aus der App oder „Passwort vergessen“).
 */
export async function ensureAccount(input: {
  app: AccountApp;
  externalId: string;
  email: string;
  name?: string | null;
  emailVerified: boolean;
}): Promise<EnsureResult> {
  const email = normalizeEmail(input.email);
  let existing = await byEmail(email);
  let decision = matchDecision(existing, input.emailVerified);
  let created = false;
  if (decision === "create") {
    const id = randomUUID();
    const rows = await db()
      .insert(user)
      .values({ id, name: accountName(input.name, email), email, emailVerified: true })
      .onConflictDoNothing({ target: user.email })
      .returning({ id: user.id });
    if (rows[0]) {
      existing = { id: rows[0].id, emailVerified: true };
      created = true;
    } else {
      // gleichzeitig angelegt (zweite Anfrage derselben Person) – dann wie vorhanden behandeln
      existing = await byEmail(email);
      decision = matchDecision(existing, input.emailVerified);
      if (decision === "create") throw new Error("app-accounts: account vanished during create");
    }
  }
  if (decision === "app_unverified" || decision === "klatxt_unverified") return { ok: false, reason: decision };
  const accountId = existing!.id;
  await db()
    .insert(appAccount)
    .values({ userId: accountId, app: input.app, externalId: input.externalId, createdByApp: created })
    .onConflictDoUpdate({
      target: [appAccount.app, appAccount.externalId],
      set: { userId: accountId, lastSeenAt: new Date() },
    });
  return { ok: true, accountId, created };
}

/**
 * Einmal-Anmeldelink für ein Konto, das diese App verknüpft hat (nie für fremde Konten).
 * Gespeichert ist nur der Hash; der Link gilt 5 Minuten und einmal.
 */
export async function issueLoginLink(
  app: AccountApp,
  accountId: string,
  next: string | null | undefined,
): Promise<string | null | "banned"> {
  const [linked] = await db()
    .select({ userId: appAccount.userId, bannedAt: user.bannedAt })
    .from(appAccount)
    .innerJoin(user, eq(user.id, appAccount.userId))
    .where(and(eq(appAccount.app, app), eq(appAccount.userId, accountId)))
    .limit(1);
  if (!linked) return null;
  // Gesperrte Konten bekommen keinen Anmeldelink (die Anmeldung selbst würde ohnehin abgelehnt)
  if (linked.bannedAt) return "banned";
  const token = randomBytes(32).toString("base64url");
  await db().delete(appLoginToken).where(lt(appLoginToken.expiresAt, new Date()));
  await db()
    .insert(appLoginToken)
    .values({ tokenHash: sha256(token), userId: accountId, app, next: loginTarget(next), expiresAt: new Date(Date.now() + LOGIN_TOKEN_TTL_MS) });
  const url = new URL("/api/auth/app-login", env().APP_URL);
  url.searchParams.set("token", token);
  return url.toString();
}

/** Link einlösen: genau einmal, solange gültig. */
export async function consumeLoginToken(token: string): Promise<{ userId: string; app: string; next: string } | null> {
  if (!token || token.length > 100) return null;
  const [row] = await db()
    .delete(appLoginToken)
    .where(and(eq(appLoginToken.tokenHash, sha256(token)), gt(appLoginToken.expiresAt, new Date())))
    .returning({ userId: appLoginToken.userId, app: appLoginToken.app, next: appLoginToken.next });
  return row ?? null;
}

/** Für „Konto & Daten“: welche Apps das Konto nutzen */
export async function listAppAccounts(userId: string) {
  return db()
    .select({ app: appAccount.app, createdByApp: appAccount.createdByApp, createdAt: appAccount.createdAt, lastSeenAt: appAccount.lastSeenAt })
    .from(appAccount)
    .where(eq(appAccount.userId, userId))
    .orderBy(desc(appAccount.lastSeenAt));
}
