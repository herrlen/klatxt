import "server-only";
// Verwaltung (/verwaltung): Überblick, Nutzerliste, sperren und helfen. Nur für ADMIN_EMAILS.
// Bewusst ohne Einsicht in Unterhaltungen, Dateien oder Gedächtnis – angezeigt werden nur Konto-
// und Abrechnungsdaten sowie Zähler.
import { randomUUID } from "node:crypto";
import { and, count, desc, eq, inArray, sql } from "drizzle-orm";
import { notFound } from "next/navigation";
import { db } from "@/db";
import {
  account,
  adminLog,
  appAccount,
  billingSubscription,
  cancellationRequest,
  conversation,
  project,
  session,
  user,
} from "@/db/schema";
import { isAdmin, PAGE_SIZE, searchPattern, type AdminAction } from "@/lib/admin-rules";
import { auth, internalHeaders } from "@/lib/auth";
import { currentSubscription } from "@/lib/billing/service";
import { env } from "@/lib/env";
import { BANNED_TIER, forgetTenant, setTier, usage, type Usage } from "@/lib/gateway";
import { currentUser, requireUser } from "@/lib/session";

/** Für Seiten: Wer nicht in ADMIN_EMAILS steht, sieht 404 – die Verwaltung verrät sich nicht. */
export async function requireAdmin() {
  const me = await requireUser();
  if (!isAdmin(me, env().ADMIN_EMAILS)) notFound();
  return me;
}

/** Für API-Routen: Admin oder null. */
export async function currentAdmin() {
  const me = await currentUser();
  return me && isAdmin(me, env().ADMIN_EMAILS) ? me : null;
}

export const isAdminUser = (u: { email: string; emailVerified?: boolean | null }) => isAdmin(u, env().ADMIN_EMAILS);

// --- Überblick ---------------------------------------------------------------------------------

export async function overview() {
  const d = db();
  const [[u], [active], days, subs, [viaApp], cancellations] = await Promise.all([
    d
      .select({
        total: count(),
        verified: sql<number>`count(*) filter (where ${user.emailVerified})`.mapWith(Number),
        banned: sql<number>`count(*) filter (where ${user.bannedAt} is not null)`.mapWith(Number),
        day: sql<number>`count(*) filter (where ${user.createdAt} > now() - interval '1 day')`.mapWith(Number),
        week: sql<number>`count(*) filter (where ${user.createdAt} > now() - interval '7 days')`.mapWith(Number),
        month: sql<number>`count(*) filter (where ${user.createdAt} > now() - interval '30 days')`.mapWith(Number),
      })
      .from(user),
    d
      .select({ n: sql<number>`count(distinct ${session.userId})`.mapWith(Number) })
      .from(session)
      .where(sql`${session.updatedAt} > now() - interval '7 days'`),
    d
      .select({
        day: sql<string>`to_char(${user.createdAt} at time zone 'Europe/Berlin', 'YYYY-MM-DD')`,
        n: count(),
      })
      .from(user)
      .where(sql`${user.createdAt} > now() - interval '14 days'`)
      .groupBy(sql`1`)
      .orderBy(sql`1`),
    d
      .select({ plan: billingSubscription.plan, interval: billingSubscription.interval, n: count() })
      .from(billingSubscription)
      .where(and(inArray(billingSubscription.status, ["active", "canceled"]), sql`${billingSubscription.periodEnd} > now()`))
      .groupBy(billingSubscription.plan, billingSubscription.interval),
    d.select({ n: count() }).from(appAccount).where(eq(appAccount.createdByApp, true)),
    d.select().from(cancellationRequest).orderBy(desc(cancellationRequest.receivedAt)).limit(10),
  ]);
  return { users: u!, active7: active?.n ?? 0, days, subs, viaApp: viaApp?.n ?? 0, cancellations };
}

// --- Nutzerliste -------------------------------------------------------------------------------

export async function listUsers(q: string | null, page: number) {
  const pattern = searchPattern(q);
  const where = pattern ? sql`(${user.email} ilike ${pattern} or ${user.name} ilike ${pattern})` : undefined;
  const lastSeen = sql<Date | null>`(select max(s."updatedAt") from session s where s."userId" = ${user.id})`;
  const plan = sql<string | null>`(select b.plan from billing_subscription b where b."userId" = ${user.id}
      and b.status in ('active', 'canceled') and b."periodEnd" > now() order by b."createdAt" desc limit 1)`;
  const [rows, [total]] = await Promise.all([
    db()
      .select({
        id: user.id,
        name: user.name,
        email: user.email,
        emailVerified: user.emailVerified,
        bannedAt: user.bannedAt,
        createdAt: user.createdAt,
        lastSeen,
        plan,
      })
      .from(user)
      .where(where)
      .orderBy(desc(user.createdAt))
      .limit(PAGE_SIZE)
      .offset((page - 1) * PAGE_SIZE),
    db().select({ n: count() }).from(user).where(where),
  ]);
  return { rows: rows.map((r) => ({ ...r, lastSeen: r.lastSeen ? new Date(r.lastSeen) : null })), total: total?.n ?? 0 };
}

// --- Einzelnes Konto ---------------------------------------------------------------------------

export async function userDetail(id: string) {
  const [u] = await db().select().from(user).where(eq(user.id, id)).limit(1);
  if (!u) return null;
  const d = db();
  const [logins, [sessions], apps, sub, [convs], [projects], log, quota] = await Promise.all([
    d.select({ providerId: account.providerId }).from(account).where(eq(account.userId, id)),
    d
      .select({
        open: sql<number>`count(*) filter (where ${session.expiresAt} > now())`.mapWith(Number),
        last: sql<Date | null>`max(${session.updatedAt})`,
      })
      .from(session)
      .where(eq(session.userId, id)),
    d.select().from(appAccount).where(eq(appAccount.userId, id)),
    currentSubscription(id),
    d.select({ n: count() }).from(conversation).where(eq(conversation.userId, id)),
    d.select({ n: count() }).from(project).where(eq(project.userId, id)),
    d.select().from(adminLog).where(eq(adminLog.targetUserId, id)).orderBy(desc(adminLog.createdAt)).limit(30),
    usage(id).catch((): Usage | null => null),
  ]);
  return {
    user: u,
    hasPassword: logins.some((l) => l.providerId === "credential"),
    sessions: { open: sessions?.open ?? 0, last: sessions?.last ? new Date(sessions.last) : null },
    apps,
    subscription: sub,
    counts: { conversations: convs?.n ?? 0, projects: projects?.n ?? 0 },
    log,
    quota,
    isAdmin: isAdminUser(u),
  };
}

// --- Aktionen ----------------------------------------------------------------------------------

export type ActionResult = { ok: true; message: string } | { ok: false; status: number; message: string };

async function writeLog(adminId: string, targetUserId: string, action: string, detail?: string) {
  await db().insert(adminLog).values({ id: randomUUID(), adminId, targetUserId, action, detail: detail?.slice(0, 500) ?? null });
}

export async function runAction(admin: { id: string }, targetId: string, a: AdminAction): Promise<ActionResult> {
  const [u] = await db().select().from(user).where(eq(user.id, targetId)).limit(1);
  if (!u) return { ok: false, status: 404, message: "Dieses Konto gibt es nicht (mehr)." };

  switch (a.action) {
    case "ban": {
      if (u.id === admin.id || isAdminUser(u)) return { ok: false, status: 409, message: "Verwaltungskonten lassen sich hier nicht sperren." };
      if (u.bannedAt) return { ok: false, status: 409, message: "Das Konto ist schon gesperrt." };
      await db().update(user).set({ bannedAt: new Date(), bannedReason: a.reason, updatedAt: new Date() }).where(eq(user.id, u.id));
      // Sofort abmelden: alle Sitzungen weg (auch in anderen Browsern)
      await db().delete(session).where(eq(session.userId, u.id));
      await writeLog(admin.id, u.id, "ban", a.reason);
      try {
        await setTier(u.id, BANNED_TIER);
      } catch {
        return { ok: true, message: "Gesperrt und abgemeldet. Achtung: Der KI-Dienst war nicht erreichbar – bitte gleich noch einmal sperren lassen (Entsperren und Sperren), sonst geht KI über emuchat weiter." };
      }
      console.log(JSON.stringify({ event: "admin.ban" }));
      return { ok: true, message: "Gesperrt und abgemeldet. Auch über emuchat geht keine KI mehr." };
    }
    case "unban": {
      if (!u.bannedAt) return { ok: false, status: 409, message: "Das Konto ist nicht gesperrt." };
      await db().update(user).set({ bannedAt: null, bannedReason: null, updatedAt: new Date() }).where(eq(user.id, u.id));
      await writeLog(admin.id, u.id, "unban");
      // Tarif wiederherstellen: laufendes Abo oder Free
      const sub = await currentSubscription(u.id);
      try {
        if (sub && sub.periodEnd && sub.periodEnd > new Date()) await setTier(u.id, sub.plan, sub.periodStart ?? undefined);
        else await forgetTenant(u.id);
      } catch {
        return { ok: true, message: "Entsperrt. Der KI-Dienst war nicht erreichbar; der stündliche Abgleich setzt den Tarif nach (ohne Abo: bitte Tarif hier auf Free setzen)." };
      }
      console.log(JSON.stringify({ event: "admin.unban" }));
      return { ok: true, message: sub ? `Entsperrt, Tarif ${sub.plan} wieder aktiv.` : "Entsperrt, Tarif Free." };
    }
    case "verify_mail": {
      if (u.emailVerified) return { ok: false, status: 409, message: "Die Adresse ist schon bestätigt." };
      await auth().api.sendVerificationEmail({ body: { email: u.email, callbackURL: "/?willkommen=1" }, headers: internalHeaders() });
      await writeLog(admin.id, u.id, "verify_mail");
      return { ok: true, message: `Bestätigungsmail an ${u.email} verschickt.` };
    }
    case "password_link": {
      if (u.bannedAt) return { ok: false, status: 409, message: "Das Konto ist gesperrt – erst entsperren." };
      await auth().api.requestPasswordReset({ body: { email: u.email, redirectTo: "/passwort-neu" }, headers: internalHeaders() });
      await writeLog(admin.id, u.id, "password_link");
      return { ok: true, message: `Link zum Passwort-Festlegen an ${u.email} verschickt (30 Minuten gültig).` };
    }
    case "tier": {
      if (u.bannedAt) return { ok: false, status: 409, message: "Das Konto ist gesperrt – erst entsperren." };
      const sub = await currentSubscription(u.id);
      if (sub && sub.periodEnd && sub.periodEnd > new Date()) {
        return { ok: false, status: 409, message: `Hier läuft ein bezahltes Abo (${sub.plan}). Der stündliche Abgleich würde den Tarif zurücksetzen – ändere das Abo statt des Tarifs.` };
      }
      if (a.tier === "free") await forgetTenant(u.id);
      else await setTier(u.id, a.tier);
      await writeLog(admin.id, u.id, "tier", a.tier);
      return { ok: true, message: `Tarif auf ${a.tier} gesetzt.` };
    }
  }
}
