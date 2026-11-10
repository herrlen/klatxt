import "server-only";
import { randomUUID } from "node:crypto";
import { and, desc, eq, gt, isNotNull, isNull, lt } from "drizzle-orm";
import { db } from "@/db";
import { appConnection } from "@/db/schema";
import { env } from "@/lib/env";
import { CODE_TTL_MS, newCode, newKey, sha256, type ConnectApp } from "@/lib/connect-rules";

/** Rückkehr-Adresse und Geheimnis einer App aus der Umgebung */
export function appSettings(app: ConnectApp): { redirect: string; secret: string } {
  const e = env();
  switch (app) {
    case "emuchat":
      return { redirect: e.CONNECT_EMUCHAT_REDIRECT, secret: e.CONNECT_EMUCHAT_SECRET };
  }
}

/** Zustimmung: Verbindung anlegen, Einmal-Code zurück (nur er geht an die App, gespeichert ist sein Hash). */
export async function grantConnection(userId: string, app: ConnectApp, label: string): Promise<string> {
  const code = newCode();
  await db()
    .insert(appConnection)
    .values({ id: randomUUID(), userId, app, label, codeHash: sha256(code), codeExpiresAt: new Date(Date.now() + CODE_TTL_MS) });
  // abgelaufene, nie eingelöste Zustimmungen aufräumen
  await db()
    .delete(appConnection)
    .where(and(isNull(appConnection.keyHash), lt(appConnection.codeExpiresAt, new Date())));
  return code;
}

/** Code einlösen (einmal, innerhalb von 5 Minuten): Schlüssel entsteht und geht genau einmal an die App. */
export async function redeemCode(app: ConnectApp, code: string): Promise<{ key: string; label: string } | null> {
  const key = newKey();
  const [row] = await db()
    .update(appConnection)
    .set({ keyHash: sha256(key), codeHash: null, codeExpiresAt: null })
    .where(
      and(
        eq(appConnection.codeHash, sha256(code)),
        eq(appConnection.app, app),
        isNull(appConnection.keyHash),
        isNull(appConnection.revokedAt),
        gt(appConnection.codeExpiresAt, new Date()),
      ),
    )
    .returning({ label: appConnection.label });
  return row ? { key, label: row.label } : null;
}

/** Wem gehört ein Schlüssel? Nur aktive Verbindungen. Zuletzt-genutzt höchstens einmal pro Minute schreiben. */
export async function connectionForKey(key: string) {
  if (!key.startsWith("klx_")) return null;
  const [c] = await db()
    .select()
    .from(appConnection)
    .where(and(eq(appConnection.keyHash, sha256(key)), isNull(appConnection.revokedAt)))
    .limit(1);
  if (!c) return null;
  if (!c.lastUsedAt || Date.now() - c.lastUsedAt.getTime() > 60_000) {
    await db().update(appConnection).set({ lastUsedAt: new Date() }).where(eq(appConnection.id, c.id));
  }
  return c;
}

export async function listConnections(userId: string) {
  return db()
    .select({ id: appConnection.id, app: appConnection.app, label: appConnection.label, createdAt: appConnection.createdAt, lastUsedAt: appConnection.lastUsedAt })
    .from(appConnection)
    .where(and(eq(appConnection.userId, userId), isNotNull(appConnection.keyHash), isNull(appConnection.revokedAt)))
    .orderBy(desc(appConnection.createdAt));
}

/** Trennen: Schlüssel gilt sofort nicht mehr. */
export async function revokeConnection(userId: string, id: string): Promise<boolean> {
  const rows = await db()
    .update(appConnection)
    .set({ revokedAt: new Date(), keyHash: null })
    .where(and(eq(appConnection.id, id), eq(appConnection.userId, userId), isNull(appConnection.revokedAt)))
    .returning({ id: appConnection.id });
  return rows.length > 0;
}

/** Bearer-Schlüssel aus der Anfrage */
export function bearer(req: Request): string {
  const h = req.headers.get("authorization") ?? "";
  return h.toLowerCase().startsWith("bearer ") ? h.slice(7).trim() : "";
}

