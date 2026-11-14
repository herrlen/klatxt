CREATE TABLE "github_connection" (
	"userId" varchar(36) PRIMARY KEY NOT NULL,
	"githubId" varchar(32) NOT NULL,
	"login" varchar(64) NOT NULL,
	"scope" varchar(200) DEFAULT '' NOT NULL,
	"tokenEnc" text NOT NULL,
	"createdAt" timestamp with time zone DEFAULT now() NOT NULL
);
--> statement-breakpoint
ALTER TABLE "project" ADD COLUMN "githubRepo" varchar(160);--> statement-breakpoint
ALTER TABLE "project" ADD COLUMN "githubBranch" varchar(200);--> statement-breakpoint
ALTER TABLE "project" ADD COLUMN "githubSha" varchar(40);--> statement-breakpoint
ALTER TABLE "project" ADD COLUMN "githubSyncedAt" timestamp with time zone;--> statement-breakpoint
ALTER TABLE "github_connection" ADD CONSTRAINT "github_connection_userId_user_id_fk" FOREIGN KEY ("userId") REFERENCES "public"."user"("id") ON DELETE cascade ON UPDATE no action;