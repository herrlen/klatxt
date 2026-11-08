-- Tarif je Tenant (z. B. Klatxt Free/Plus/Pro). Gesetzt vom Billing-Dienst der App.
-- anchor: Beginn des Abos; Monatskontingente laufen ab hier jeweils einen Monat.
create table if not exists tenant_tiers (
  app        text        not null,
  tenant_id  text        not null,
  tier       text        not null,
  anchor     timestamptz,
  updated_at timestamptz not null default now(),
  primary key (app, tenant_id)
);
