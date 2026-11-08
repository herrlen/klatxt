CREATE TABLE "skill_audit" (
	"id" varchar(36) PRIMARY KEY NOT NULL,
	"userId" varchar(36) NOT NULL,
	"projectId" varchar(36) NOT NULL,
	"skillId" varchar(36) NOT NULL,
	"skillName" varchar(80) NOT NULL,
	"aktion" varchar(24) NOT NULL,
	"ampel" varchar(16),
	"note" integer,
	"befunde" text,
	"bestaetigt" boolean DEFAULT false NOT NULL,
	"hash" varchar(64),
	"pruefVersion" varchar(64),
	"createdAt" timestamp with time zone DEFAULT now() NOT NULL
);
--> statement-breakpoint
ALTER TABLE "project_skill" ALTER COLUMN "enabled" SET DEFAULT false;--> statement-breakpoint
ALTER TABLE "project_skill" ADD COLUMN "pruefung" jsonb;--> statement-breakpoint
ALTER TABLE "project_skill" ADD COLUMN "pruefHash" varchar(64);--> statement-breakpoint
ALTER TABLE "project_skill" ADD COLUMN "geprueftAt" timestamp with time zone;--> statement-breakpoint
ALTER TABLE "project_skill" ADD COLUMN "bestaetigtHash" varchar(64);--> statement-breakpoint
ALTER TABLE "skill_audit" ADD CONSTRAINT "skill_audit_userId_user_id_fk" FOREIGN KEY ("userId") REFERENCES "public"."user"("id") ON DELETE cascade ON UPDATE no action;--> statement-breakpoint
CREATE INDEX "skill_audit_project_idx" ON "skill_audit" USING btree ("projectId","createdAt");--> statement-breakpoint
-- Skills ohne Schnelltest sind aus, bis sie geprüft und aktiviert werden
UPDATE "project_skill" SET "enabled" = false WHERE "pruefung" IS NULL;
