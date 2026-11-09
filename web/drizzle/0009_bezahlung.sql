CREATE SEQUENCE "public"."billing_invoice_seq" INCREMENT BY 1 MINVALUE 1 MAXVALUE 9223372036854775807 START WITH 1 CACHE 1;--> statement-breakpoint
CREATE TABLE "billing_customer" (
	"userId" varchar(36) PRIMARY KEY NOT NULL,
	"provider" varchar(16) NOT NULL,
	"customerId" varchar(64) NOT NULL,
	"createdAt" timestamp with time zone DEFAULT now() NOT NULL
);
--> statement-breakpoint
CREATE TABLE "billing_payment" (
	"id" varchar(64) PRIMARY KEY NOT NULL,
	"userId" varchar(36) NOT NULL,
	"subscriptionId" varchar(36) NOT NULL,
	"provider" varchar(16) NOT NULL,
	"kind" varchar(16) NOT NULL,
	"description" varchar(120) NOT NULL,
	"amountCents" integer NOT NULL,
	"status" varchar(16) NOT NULL,
	"chargedBackCents" integer DEFAULT 0 NOT NULL,
	"paidAt" timestamp with time zone,
	"invoiceNumber" varchar(32),
	"createdAt" timestamp with time zone DEFAULT now() NOT NULL,
	"updatedAt" timestamp with time zone DEFAULT now() NOT NULL
);
--> statement-breakpoint
CREATE TABLE "billing_subscription" (
	"id" varchar(36) PRIMARY KEY NOT NULL,
	"userId" varchar(36) NOT NULL,
	"provider" varchar(16) NOT NULL,
	"plan" varchar(16) NOT NULL,
	"interval" varchar(8) NOT NULL,
	"status" varchar(16) NOT NULL,
	"providerSubscriptionId" varchar(64),
	"periodStart" timestamp with time zone,
	"periodEnd" timestamp with time zone,
	"canceledAt" timestamp with time zone,
	"endedAt" timestamp with time zone,
	"createdAt" timestamp with time zone DEFAULT now() NOT NULL,
	"updatedAt" timestamp with time zone DEFAULT now() NOT NULL
);
--> statement-breakpoint
ALTER TABLE "billing_customer" ADD CONSTRAINT "billing_customer_userId_user_id_fk" FOREIGN KEY ("userId") REFERENCES "public"."user"("id") ON DELETE cascade ON UPDATE no action;--> statement-breakpoint
ALTER TABLE "billing_subscription" ADD CONSTRAINT "billing_subscription_userId_user_id_fk" FOREIGN KEY ("userId") REFERENCES "public"."user"("id") ON DELETE cascade ON UPDATE no action;--> statement-breakpoint
CREATE INDEX "billing_payment_user_idx" ON "billing_payment" USING btree ("userId");--> statement-breakpoint
CREATE UNIQUE INDEX "billing_payment_invoice_idx" ON "billing_payment" USING btree ("invoiceNumber");--> statement-breakpoint
CREATE INDEX "billing_subscription_user_idx" ON "billing_subscription" USING btree ("userId");--> statement-breakpoint
CREATE INDEX "billing_subscription_provider_idx" ON "billing_subscription" USING btree ("providerSubscriptionId");