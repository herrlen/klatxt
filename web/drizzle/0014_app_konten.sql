CREATE TABLE "app_account" (
	"userId" varchar(36) NOT NULL,
	"app" varchar(32) NOT NULL,
	"externalId" varchar(64) NOT NULL,
	"createdByApp" boolean DEFAULT false NOT NULL,
	"createdAt" timestamp with time zone DEFAULT now() NOT NULL,
	"lastSeenAt" timestamp with time zone DEFAULT now() NOT NULL
);
--> statement-breakpoint
CREATE TABLE "app_login_token" (
	"tokenHash" varchar(64) PRIMARY KEY NOT NULL,
	"userId" varchar(36) NOT NULL,
	"app" varchar(32) NOT NULL,
	"next" varchar(200) NOT NULL,
	"expiresAt" timestamp with time zone NOT NULL
);
--> statement-breakpoint
ALTER TABLE "app_account" ADD CONSTRAINT "app_account_userId_user_id_fk" FOREIGN KEY ("userId") REFERENCES "public"."user"("id") ON DELETE cascade ON UPDATE no action;--> statement-breakpoint
ALTER TABLE "app_login_token" ADD CONSTRAINT "app_login_token_userId_user_id_fk" FOREIGN KEY ("userId") REFERENCES "public"."user"("id") ON DELETE cascade ON UPDATE no action;--> statement-breakpoint
CREATE UNIQUE INDEX "app_account_external_idx" ON "app_account" USING btree ("app","externalId");--> statement-breakpoint
CREATE INDEX "app_account_user_idx" ON "app_account" USING btree ("userId");--> statement-breakpoint
CREATE INDEX "app_login_token_expires_idx" ON "app_login_token" USING btree ("expiresAt");