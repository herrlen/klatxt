CREATE TABLE "billing_profile" (
	"userId" varchar(36) PRIMARY KEY NOT NULL,
	"company" varchar(160) NOT NULL,
	"street" varchar(160) NOT NULL,
	"postalCode" varchar(10) NOT NULL,
	"city" varchar(80) NOT NULL,
	"country" varchar(2) DEFAULT 'DE' NOT NULL,
	"vatId" varchar(20),
	"updatedAt" timestamp with time zone DEFAULT now() NOT NULL
);
--> statement-breakpoint
ALTER TABLE "billing_payment" ADD COLUMN "recipient" text;--> statement-breakpoint
ALTER TABLE "billing_profile" ADD CONSTRAINT "billing_profile_userId_user_id_fk" FOREIGN KEY ("userId") REFERENCES "public"."user"("id") ON DELETE cascade ON UPDATE no action;