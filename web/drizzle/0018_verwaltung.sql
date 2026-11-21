CREATE TABLE "admin_log" (
	"id" varchar(36) PRIMARY KEY NOT NULL,
	"adminId" varchar(36) NOT NULL,
	"targetUserId" varchar(36),
	"action" varchar(32) NOT NULL,
	"detail" varchar(500),
	"createdAt" timestamp with time zone DEFAULT now() NOT NULL
);
--> statement-breakpoint
ALTER TABLE "user" ADD COLUMN "bannedAt" timestamp with time zone;--> statement-breakpoint
ALTER TABLE "user" ADD COLUMN "bannedReason" varchar(500);--> statement-breakpoint
CREATE INDEX "admin_log_target_idx" ON "admin_log" USING btree ("targetUserId","createdAt");