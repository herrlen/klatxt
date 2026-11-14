CREATE TABLE "cancellation_request" (
	"id" varchar(36) PRIMARY KEY NOT NULL,
	"name" varchar(120) NOT NULL,
	"email" varchar(254) NOT NULL,
	"contract" varchar(200) NOT NULL,
	"kind" varchar(16) NOT NULL,
	"reason" text DEFAULT '' NOT NULL,
	"effectiveDate" varchar(10),
	"userId" varchar(36),
	"result" varchar(16) NOT NULL,
	"endsAt" timestamp with time zone,
	"receivedAt" timestamp with time zone DEFAULT now() NOT NULL
);
--> statement-breakpoint
ALTER TABLE "cancellation_request" ADD CONSTRAINT "cancellation_request_userId_user_id_fk" FOREIGN KEY ("userId") REFERENCES "public"."user"("id") ON DELETE set null ON UPDATE no action;--> statement-breakpoint
CREATE INDEX "cancellation_request_email_idx" ON "cancellation_request" USING btree ("email");