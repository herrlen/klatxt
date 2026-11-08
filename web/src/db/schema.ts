import { boolean, index, integer, pgTable, text, timestamp, varchar } from "drizzle-orm/pg-core";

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
  createdAt: ts().notNull().defaultNow(),
  updatedAt: ts().notNull().defaultNow(),
});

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
    /** pdf | docx | xlsx | text */
    kind: varchar({ length: 16 }).notNull(),
    bytes: integer().notNull(),
    content: text().notNull(),
    createdAt: ts().notNull().defaultNow(),
  },
  (t) => [index("project_file_project_idx").on(t.projectId)],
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
