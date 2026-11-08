ALTER TABLE "user" ADD COLUMN "termsAcceptedAt" timestamp with time zone;--> statement-breakpoint
ALTER TABLE "user" ADD COLUMN "termsVersion" varchar(32);