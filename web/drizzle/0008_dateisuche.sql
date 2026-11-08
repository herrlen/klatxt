CREATE TABLE "project_chunk" (
	"id" varchar(36) PRIMARY KEY NOT NULL,
	"projectId" varchar(36) NOT NULL,
	"fileId" varchar(36) NOT NULL,
	"idx" integer NOT NULL,
	"label" varchar(160) NOT NULL,
	"text" text NOT NULL,
	"tsv" "tsvector" GENERATED ALWAYS AS (to_tsvector('german', "text")) STORED
);
--> statement-breakpoint
ALTER TABLE "project_chunk" ADD CONSTRAINT "project_chunk_projectId_project_id_fk" FOREIGN KEY ("projectId") REFERENCES "public"."project"("id") ON DELETE cascade ON UPDATE no action;--> statement-breakpoint
ALTER TABLE "project_chunk" ADD CONSTRAINT "project_chunk_fileId_project_file_id_fk" FOREIGN KEY ("fileId") REFERENCES "public"."project_file"("id") ON DELETE cascade ON UPDATE no action;--> statement-breakpoint
CREATE INDEX "project_chunk_project_idx" ON "project_chunk" USING btree ("projectId");--> statement-breakpoint
CREATE INDEX "project_chunk_tsv_idx" ON "project_chunk" USING gin ("tsv");