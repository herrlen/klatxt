import { sql } from "drizzle-orm";
import { boolean, customType, index, integer, jsonb, pgSequence, pgTable, text, timestamp, uniqueIndex, varchar } from "drizzle-orm/pg-core";
import type { Pruefung } from "@/lib/skill-check/types";

const ts = () => timestamp({ withTimezone: true, mode: "date" });
const id = () => varchar({ length: 36 });

// --- Better Auth (Feldnamen müssen zu Better Auth passen) -------------------------------------

export const user = pgTable("user", {
  id: id().primaryKey(),
  name: varchar({ length: 120 }).notNull(),
  email: varchar({ length: 254 }).notNull().unique(),
  emailVerified: boolean().notNull().default(false),
  image: varchar({ length: 255 }),
  /** Zustimmung zu den Nutzungsbedingungen bei der Registrierung (null bei Konten per CLI) */
  termsAcceptedAt: ts(),
  termsVersion: varchar({ length: 32 }),
  /** Gesperrt (Verwaltung): keine Anmeldung, keine KI – auch nicht über verbundene Apps */
  bannedAt: ts(),
  bannedReason: varchar({ length: 500 }),
  createdAt: ts().notNull().defaultNow(),
  updatedAt: ts().notNull().defaultNow(),
});

/**
 * Was in der Verwaltung getan wurde (sperren, entsperren, Mails, Tarif). Ohne Fremdschlüssel: Der
 * Eintrag bleibt, wenn das Konto gelöscht wird – er trägt dann nur noch die zufällige ID.
 */
export const adminLog = pgTable(
  "admin_log",
  {
    id: id().primaryKey(),
    adminId: id().notNull(),
    targetUserId: id(),
    action: varchar({ length: 32 }).notNull(),
    detail: varchar({ length: 500 }),
    createdAt: ts().notNull().defaultNow(),
  },
  (t) => [index("admin_log_target_idx").on(t.targetUserId, t.createdAt)],
);

export const session = pgTable(
  "session",
  {
    id: id().primaryKey(),
    expiresAt: ts().notNull(),
    token: varchar({ length: 255 }).notNull().unique(),
    createdAt: ts().notNull().defaultNow(),
    updatedAt: ts().notNull().defaultNow(),
    ipAddress: varchar({ length: 64 }),
    userAgent: text(),
    userId: id()
      .notNull()
      .references(() => user.id, { onDelete: "cascade" }),
  },
  (t) => [index("session_user_id_idx").on(t.userId)],
);

export const account = pgTable(
  "account",
  {
    id: id().primaryKey(),
    accountId: varchar({ length: 255 }).notNull(),
    providerId: varchar({ length: 64 }).notNull(),
    userId: id()
      .notNull()
      .references(() => user.id, { onDelete: "cascade" }),
    accessToken: text(),
    refreshToken: text(),
    idToken: text(),
    accessTokenExpiresAt: ts(),
    refreshTokenExpiresAt: ts(),
    scope: text(),
    password: text(),
    createdAt: ts().notNull().defaultNow(),
    updatedAt: ts().notNull().defaultNow(),
  },
  (t) => [index("account_user_id_idx").on(t.userId)],
);

export const verification = pgTable(
  "verification",
  {
    id: id().primaryKey(),
    identifier: varchar({ length: 255 }).notNull(),
    value: text().notNull(),
    expiresAt: ts().notNull(),
    createdAt: ts().notNull().defaultNow(),
    updatedAt: ts().notNull().defaultNow(),
  },
  (t) => [index("verification_identifier_idx").on(t.identifier)],
);

// --- Klatxt ------------------------------------------------------------------------------------

/** Projekt: eigene Anweisungen und Dateien, die jeder Chat im Projekt mitbekommt. */
export const project = pgTable(
  "project",
  {
    id: id().primaryKey(),
    userId: id()
      .notNull()
      .references(() => user.id, { onDelete: "cascade" }),
    name: varchar({ length: 120 }).notNull(),
    instructions: text().notNull().default(""),
    /** Verknüpftes GitHub-Repo „owner/name“; sein Code liegt als Projektdatei (kind „repo“) vor */
    githubRepo: varchar({ length: 160 }),
    githubBranch: varchar({ length: 200 }),
    /** Commit, der zuletzt eingelesen wurde */
    githubSha: varchar({ length: 40 }),
    githubSyncedAt: ts(),
    createdAt: ts().notNull().defaultNow(),
    updatedAt: ts().notNull().defaultNow(),
  },
  (t) => [index("project_user_updated_idx").on(t.userId, t.updatedAt)],
);

/** Datei im Projekt – gespeichert wird nur der ausgelesene Text, nicht die Originaldatei. */
export const projectFile = pgTable(
  "project_file",
  {
    id: id().primaryKey(),
    projectId: id()
      .notNull()
      .references(() => project.id, { onDelete: "cascade" }),
    name: varchar({ length: 255 }).notNull(),
    /** pdf | docx | xlsx | text | repo (GitHub-Code, ein Eintrag je Projekt) */
    kind: varchar({ length: 16 }).notNull(),
    bytes: integer().notNull(),
    content: text().notNull(),
    createdAt: ts().notNull().defaultNow(),
  },
  (t) => [index("project_file_project_idx").on(t.projectId)],
);

const tsvector = customType<{ data: string }>({ dataType: () => "tsvector" });
/** Rohbytes (Bedeutungssuche: float32-Vektor, siehe lib/semantic.ts) */
const bytea = customType<{ data: Buffer; driverData: Buffer }>({ dataType: () => "bytea" });

/**
 * Dateisuche (D1): Abschnitte der Projektdateien mit deutschem Volltextindex. Wird beim Upload
 * angelegt (ältere Dateien beim ersten Durchsuchen) und mit der Datei gelöscht.
 */
export const projectChunk = pgTable(
  "project_chunk",
  {
    id: id().primaryKey(),
    projectId: id()
      .notNull()
      .references(() => project.id, { onDelete: "cascade" }),
    fileId: id()
      .notNull()
      .references(() => projectFile.id, { onDelete: "cascade" }),
    idx: integer().notNull(),
    /** z. B. „Seite 3“, „Tabelle „Lager“, Zeilen 2–40“, „Abschnitt 4“ */
    label: varchar({ length: 160 }).notNull(),
    text: text().notNull(),
    tsv: tsvector().generatedAlwaysAs(sql`to_tsvector('german', "text")`),
    /** Bedeutungssuche (ab Pro): Qwen3-Embedding, 1.024 Dimensionen, normalisiert; null = noch nicht berechnet */
    embedding: bytea(),
  },
  (t) => [index("project_chunk_project_idx").on(t.projectId), index("project_chunk_tsv_idx").using("gin", t.tsv)],
);

/**
 * Gedächtnis: Fakten, die die Person ausdrücklich gespeichert hat und die – wenn eingeschaltet – in
 * allen ihren Chats mitgehen. Nie automatisch angelegt.
 */
export const memory = pgTable(
  "memory",
  {
    id: id().primaryKey(),
    userId: id()
      .notNull()
      .references(() => user.id, { onDelete: "cascade" }),
    text: varchar({ length: 300 }).notNull(),
    /** manuell (Konto) | merken (Knopf im Chat) | vorschlag (später, nur nach Klick) */
    quelle: varchar({ length: 16 }).notNull().$type<"manuell" | "merken" | "vorschlag">(),
    /** Chat, aus dem der Eintrag gemerkt wurde (nur zur Anzeige) */
    conversationId: varchar({ length: 36 }),
    createdAt: ts().notNull().defaultNow(),
    updatedAt: ts().notNull().defaultNow(),
  },
  (t) => [index("memory_user_idx").on(t.userId, t.createdAt)],
);

/** Skill im Projekt: eine benannte Arbeitsweise, die in Code-Chats des Projekts mitgeht. */
export const projectSkill = pgTable(
  "project_skill",
  {
    id: id().primaryKey(),
    projectId: id()
      .notNull()
      .references(() => project.id, { onDelete: "cascade" }),
    name: varchar({ length: 80 }).notNull(),
    description: varchar({ length: 300 }).notNull().default(""),
    content: text().notNull(),
    /** Neu angelegt ist ein Skill aus; aktivieren erst nach dem Schnelltest */
    enabled: boolean().notNull().default(false),
    /** Ergebnis des letzten Schnelltests (Ampeln, Note, Befunde) */
    pruefung: jsonb().$type<Pruefung>(),
    /** SHA-256 von Name, Beschreibung und Anweisung zum Zeitpunkt der Prüfung */
    pruefHash: varchar({ length: 64 }),
    geprueftAt: ts(),
    /** Stand (Hash), für den die Person gelbe/rote Hinweise gelesen und bestätigt hat */
    bestaetigtHash: varchar({ length: 64 }),
    createdAt: ts().notNull().defaultNow(),
    updatedAt: ts().notNull().defaultNow(),
  },
  (t) => [index("project_skill_project_idx").on(t.projectId)],
);

/**
 * Protokoll aller Skill-Vorgänge: angelegt, geändert, geprüft, aktiviert (mit/ohne Bestätigung),
 * deaktiviert, gelöscht. Nur Metadaten, kein Skill-Text. Bleibt beim Löschen von Skill oder
 * Projekt erhalten (keine Fremdschlüssel dorthin); geht mit dem Konto.
 */
export const skillAudit = pgTable(
  "skill_audit",
  {
    id: id().primaryKey(),
    userId: id()
      .notNull()
      .references(() => user.id, { onDelete: "cascade" }),
    projectId: varchar({ length: 36 }).notNull(),
    skillId: varchar({ length: 36 }).notNull(),
    skillName: varchar({ length: 80 }).notNull(),
    /** angelegt | geaendert | geprueft | aktiviert | deaktiviert | auto_deaktiviert | gesperrt | geloescht */
    aktion: varchar({ length: 24 }).notNull(),
    ampel: varchar({ length: 16 }),
    note: integer(),
    /** Regel-IDs der Befunde, kommagetrennt */
    befunde: text(),
    /** Person hat die Hinweise ausdrücklich bestätigt (Aktivierung trotz Gelb/Rot) */
    bestaetigt: boolean().notNull().default(false),
    hash: varchar({ length: 64 }),
    pruefVersion: varchar({ length: 64 }),
    createdAt: ts().notNull().defaultNow(),
  },
  (t) => [index("skill_audit_project_idx").on(t.projectId, t.createdAt)],
);

export const conversation = pgTable(
  "conversation",
  {
    id: id().primaryKey(),
    userId: id()
      .notNull()
      .references(() => user.id, { onDelete: "cascade" }),
    title: varchar({ length: 120 }),
    /** Projekt, dessen Anweisungen und Dateien der Chat mitbekommt; beim Löschen des Projekts bleibt der Chat */
    projectId: id().references(() => project.id, { onDelete: "set null" }),
    /** Gewählte Einstellung: "auto" oder ein Task (fast, assistant, german, quality) */
    model: varchar({ length: 32 }).notNull().default("auto"),
    /** Bereich: "chat" oder "code" (Programmier-Anweisung, eigene Liste in der Seitenleiste) */
    mode: varchar({ length: 16 }).notNull().default("chat").$type<"chat" | "code">(),
    /** Gegenrede-Modus (E4): Klatxt hält gegen die These der Person; nur im Bereich "chat" */
    gegenrede: boolean().notNull().default(false),
    /** Löschfrist in Tagen nach der letzten Nachricht; null = behalten, bis der Nutzer löscht */
    retentionDays: integer(),
    createdAt: ts().notNull().defaultNow(),
    updatedAt: ts().notNull().defaultNow(),
  },
  (t) => [index("conversation_user_updated_idx").on(t.userId, t.updatedAt)],
);

export const message = pgTable(
  "message",
  {
    id: id().primaryKey(),
    conversationId: id()
      .notNull()
      .references(() => conversation.id, { onDelete: "cascade" }),
    role: varchar({ length: 16 }).notNull().$type<"user" | "assistant">(),
    content: text().notNull(),
    /** Tatsächlich genutzter Task (bei Antworten) */
    task: varchar({ length: 32 }),
    /** Gewichtete Tokens laut Gateway (bei Antworten) */
    credits: integer(),
    /** done | stopped | error */
    status: varchar({ length: 16 }).notNull().default("done").$type<"done" | "stopped" | "error">(),
    createdAt: ts().notNull().defaultNow(),
  },
  (t) => [index("message_conversation_created_idx").on(t.conversationId, t.createdAt)],
);

export const userSettings = pgTable("user_settings", {
  userId: id()
    .primaryKey()
    .references(() => user.id, { onDelete: "cascade" }),
  /** Löschfrist für neue Unterhaltungen; null = behalten */
  defaultRetentionDays: integer(),
  /** Gedächtnis an (Opt-in, standardmäßig aus) */
  memoryEnabled: boolean().notNull().default(false),
  updatedAt: ts().notNull().defaultNow(),
});

export const schema = {
  user,
  session,
  account,
  verification,
  project,
  projectFile,
  conversation,
  message,
  userSettings,
};

// --- Bezahlung (Mollie, anbieterneutral; src/lib/billing) -------------------------------------

/** Kunde beim Zahlungsanbieter; geht mit dem Konto (das Abo wird vorher gekündigt). */
export const billingCustomer = pgTable("billing_customer", {
  userId: id()
    .primaryKey()
    .references(() => user.id, { onDelete: "cascade" }),
  provider: varchar({ length: 16 }).notNull(),
  customerId: varchar({ length: 64 }).notNull(),
  createdAt: ts().notNull().defaultNow(),
});

/**
 * Abo. pending (Checkout läuft) → active → canceled (läuft bis periodEnd) → ended;
 * failed bei fehlgeschlagener Folgezahlung oder Rückbuchung.
 */
export const billingSubscription = pgTable(
  "billing_subscription",
  {
    id: id().primaryKey(),
    userId: id()
      .notNull()
      .references(() => user.id, { onDelete: "cascade" }),
    provider: varchar({ length: 16 }).notNull(),
    plan: varchar({ length: 16 }).notNull().$type<"pro" | "max" | "business">(),
    interval: varchar({ length: 8 }).notNull().$type<"month" | "year">(),
    status: varchar({ length: 16 }).notNull().$type<"pending" | "active" | "canceled" | "ended" | "failed">(),
    providerSubscriptionId: varchar({ length: 64 }),
    /** Herabstufung zum Ende des Zeitraums (Tarifwechsel); gilt ab der nächsten Verlängerung */
    nextPlan: varchar({ length: 16 }).$type<"pro" | "max" | "business">(),
    periodStart: ts(),
    periodEnd: ts(),
    canceledAt: ts(),
    endedAt: ts(),
    createdAt: ts().notNull().defaultNow(),
    updatedAt: ts().notNull().defaultNow(),
  },
  (t) => [index("billing_subscription_user_idx").on(t.userId), index("billing_subscription_provider_idx").on(t.providerSubscriptionId)],
);

/**
 * Rechnungsangaben für Firmen (freiwillig). Erscheinen auf neuen Rechnungen; ältere Rechnungen
 * behalten den Stand von damals (billing_payment.recipient). Geht mit dem Konto.
 */
export const billingProfile = pgTable("billing_profile", {
  userId: id()
    .primaryKey()
    .references(() => user.id, { onDelete: "cascade" }),
  company: varchar({ length: 160 }).notNull(),
  street: varchar({ length: 160 }).notNull(),
  postalCode: varchar({ length: 10 }).notNull(),
  city: varchar({ length: 80 }).notNull(),
  country: varchar({ length: 2 }).notNull().default("DE"),
  vatId: varchar({ length: 20 }),
  updatedAt: ts().notNull().defaultNow(),
});

export const invoiceSeq = pgSequence("billing_invoice_seq", { startWith: 1 });

/**
 * Zahlung und Rechnung. Bewusst OHNE Fremdschlüssel zum Konto: Rechnungen sind 10 Jahre
 * aufzubewahren (§ 147 AO; DSGVO Art. 17 Abs. 3 b). Gespeichert sind nur Konto-ID, Tarif,
 * Betrag, Datum und Rechnungsnummer – keine Inhalte.
 */
export const billingPayment = pgTable(
  "billing_payment",
  {
    /** ID beim Anbieter (Mollie: tr_…) */
    id: varchar({ length: 64 }).primaryKey(),
    userId: varchar({ length: 36 }).notNull(),
    subscriptionId: varchar({ length: 36 }).notNull(),
    provider: varchar({ length: 16 }).notNull(),
    kind: varchar({ length: 16 }).notNull().$type<"first" | "recurring" | "upgrade">(),
    /** Bei kind = upgrade: Tarif, auf den nach Zahlung sofort gewechselt wird */
    upgradeTo: varchar({ length: 16 }).$type<"pro" | "max" | "business">(),
    description: varchar({ length: 120 }).notNull(),
    amountCents: integer().notNull(),
    status: varchar({ length: 16 }).notNull(),
    chargedBackCents: integer().notNull().default(0),
    paidAt: ts(),
    invoiceNumber: varchar({ length: 32 }),
    /** Rechnungsempfänger (Firma) zum Zeitpunkt der Rechnung – bleibt wie die Rechnung erhalten */
    recipient: text(),
    createdAt: ts().notNull().defaultNow(),
    updatedAt: ts().notNull().defaultNow(),
  },
  (t) => [index("billing_payment_user_idx").on(t.userId), uniqueIndex("billing_payment_invoice_idx").on(t.invoiceNumber)],
);

/**
 * Verbundene Apps (z. B. ein emuchat-Workspace): dürfen über /api/v1 mit dem Kontingent des Kontos
 * fragen. Gespeichert sind nur Hashes von Code und Schlüssel; der Schlüssel selbst geht einmal an die App.
 * Klatxt speichert keine Inhalte der Anfragen. Geht mit dem Konto.
 */
export const appConnection = pgTable(
  "app_connection",
  {
    id: id().primaryKey(),
    userId: id()
      .notNull()
      .references(() => user.id, { onDelete: "cascade" }),
    app: varchar({ length: 32 }).notNull(),
    /** Was die App verbindet, z. B. der Workspace-Name – nur zur Anzeige */
    label: varchar({ length: 120 }).notNull(),
    /** Einmal-Code (SHA-256) zwischen Zustimmung und Abholung, 5 Minuten gültig */
    codeHash: varchar({ length: 64 }),
    codeExpiresAt: ts(),
    /** Zugangsschlüssel (SHA-256); null, solange der Code nicht eingelöst ist */
    keyHash: varchar({ length: 64 }),
    createdAt: ts().notNull().defaultNow(),
    lastUsedAt: ts(),
    revokedAt: ts(),
  },
  (t) => [uniqueIndex("app_connection_code_idx").on(t.codeHash), uniqueIndex("app_connection_key_idx").on(t.keyHash), index("app_connection_user_idx").on(t.userId)],
);

/**
 * Konten, die eine andere App (emuchat) per E-Mail-Adresse mit Klatxt abgeglichen oder angelegt hat
 * (Variante C, 11.11.2026): ein Konto, ein Tarif, ein Kontingent. `externalId` = Nutzer-ID in der App.
 * Nur mit bestätigter Adresse auf beiden Seiten. Geht mit dem Konto.
 */
export const appAccount = pgTable(
  "app_account",
  {
    userId: id()
      .notNull()
      .references(() => user.id, { onDelete: "cascade" }),
    app: varchar({ length: 32 }).notNull(),
    externalId: varchar({ length: 64 }).notNull(),
    /** true = Klatxt-Konto ist dabei entstanden (für Datenschutz und Anzeige) */
    createdByApp: boolean().notNull().default(false),
    createdAt: ts().notNull().defaultNow(),
    lastSeenAt: ts().notNull().defaultNow(),
  },
  (t) => [uniqueIndex("app_account_external_idx").on(t.app, t.externalId), index("app_account_user_idx").on(t.userId)],
);

/** Einmal-Anmeldelinks aus einer App (z. B. „Tarif wählen“ in emuchat): nur der Hash, 5 Minuten, einmal. */
export const appLoginToken = pgTable(
  "app_login_token",
  {
    tokenHash: varchar({ length: 64 }).primaryKey(),
    userId: id()
      .notNull()
      .references(() => user.id, { onDelete: "cascade" }),
    app: varchar({ length: 32 }).notNull(),
    /** Ziel in Klatxt nach der Anmeldung (eigener Pfad) */
    next: varchar({ length: 200 }).notNull(),
    expiresAt: ts().notNull(),
  },
  (t) => [index("app_login_token_expires_idx").on(t.expiresAt)],
);

/**
 * GitHub-Verbindung (OAuth): Zugangstoken AES-256-GCM-verschlüsselt (lib/secret-box.ts), nur
 * serverseitig benutzt, um Repos aufzulisten und Code ins Projekt einzulesen. Geht mit dem Konto.
 */
export const githubConnection = pgTable("github_connection", {
  userId: id()
    .primaryKey()
    .references(() => user.id, { onDelete: "cascade" }),
  githubId: varchar({ length: 32 }).notNull(),
  login: varchar({ length: 64 }).notNull(),
  scope: varchar({ length: 200 }).notNull().default(""),
  tokenEnc: text().notNull(),
  createdAt: ts().notNull().defaultNow(),
});

/**
 * Kündigungen über „Verträge hier kündigen“ ohne Anmeldung (§ 312k BGB): Nachweis des Eingangs.
 * Passt die Adresse zu einem Konto mit laufendem Abo und ist es eine ordentliche Kündigung zum
 * nächstmöglichen Zeitpunkt, wird das Abo sofort gekündigt; sonst prüft Klatxt von Hand.
 */
export const cancellationRequest = pgTable(
  "cancellation_request",
  {
    id: id().primaryKey(),
    name: varchar({ length: 120 }).notNull(),
    email: varchar({ length: 254 }).notNull(),
    contract: varchar({ length: 200 }).notNull(),
    /** ordinary | extraordinary */
    kind: varchar({ length: 16 }).notNull(),
    reason: text().notNull().default(""),
    /** Gewünschtes Ende (JJJJ-MM-TT) oder null = nächstmöglicher Zeitpunkt */
    effectiveDate: varchar({ length: 10 }),
    /** Zugeordnetes Konto (null = keins gefunden) */
    userId: id().references(() => user.id, { onDelete: "set null" }),
    /** gekuendigt | bestaetigen (wartet auf den Link aus der Mail) | pruefen */
    result: varchar({ length: 16 }).notNull(),
    endsAt: ts(),
    /** sha256 des Bestätigungslinks; null, sobald eingelöst oder nicht nötig */
    tokenHash: varchar({ length: 64 }),
    /** Bis dahin gilt der Bestätigungslink */
    confirmBy: ts(),
    receivedAt: ts().notNull().defaultNow(),
  },
  (t) => [index("cancellation_request_email_idx").on(t.email), uniqueIndex("cancellation_request_token_idx").on(t.tokenHash)],
);
