CREATE TABLE "app_connection" (
	"id" varchar(36) PRIMARY KEY NOT NULL,
	"userId" varchar(36) NOT NULL,
	"app" varchar(32) NOT NULL,
	"label" varchar(120) NOT NULL,
	"codeHash" varchar(64),
	"codeExpiresAt" timestamp with time zone,
	"keyHash" varchar(64),
	"createdAt" timestamp with time zone DEFAULT now() NOT NULL,
	"lastUsedAt" timestamp with time zone,
	"revokedAt" timestamp with time zone
);
--> statement-breakpoint
ALTER TABLE "app_connection" ADD CONSTRAINT "app_connection_userId_user_id_fk" FOREIGN KEY ("userId") REFERENCES "public"."user"("id") ON DELETE cascade ON UPDATE no action;--> statement-breakpoint
CREATE UNIQUE INDEX "app_connection_code_idx" ON "app_connection" USING btree ("codeHash");--> statement-breakpoint
CREATE UNIQUE INDEX "app_connection_key_idx" ON "app_connection" USING btree ("keyHash");--> statement-breakpoint
CREATE INDEX "app_connection_user_idx" ON "app_connection" USING btree ("userId");