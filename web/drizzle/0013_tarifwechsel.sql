ALTER TABLE "billing_payment" ADD COLUMN "upgradeTo" varchar(16);--> statement-breakpoint
ALTER TABLE "billing_subscription" ADD COLUMN "nextPlan" varchar(16);