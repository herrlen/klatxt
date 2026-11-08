-- Verbrauch je Anfrage. Nur Metadaten, keine Inhalte.
create table if not exists ai_usage (
  id                bigserial primary key,
  app               text        not null,
  tenant_id         text        not null,
  task              text        not null,
  model             text        not null,
  prompt_tokens     integer     not null,
  completion_tokens integer     not null,
  weighted_tokens   numeric(16, 1) not null,
  created_at        timestamptz not null default now()
);

create index if not exists ai_usage_created_at_idx on ai_usage (created_at);
create index if not exists ai_usage_app_tenant_created_at_idx on ai_usage (app, tenant_id, created_at);
