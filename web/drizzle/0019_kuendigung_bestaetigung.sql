ALTER TABLE "cancellation_request" ADD COLUMN "tokenHash" varchar(64);--> statement-breakpoint
ALTER TABLE "cancellation_request" ADD COLUMN "confirmBy" timestamp with time zone;--> statement-breakpoint
CREATE UNIQUE INDEX "cancellation_request_token_idx" ON "cancellation_request" USING btree ("tokenHash");