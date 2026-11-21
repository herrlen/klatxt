import type { GatewayConfig, TierConfig } from "./config.js";
import { periodWindow, type Window } from "./period.js";
import type { UsageStore } from "./store.js";

export interface TierContext {
  name: string;
  group: TierConfig["groups"][string];
  window: Window;
  messages: TierConfig["messages"];
  /** Apps, deren Verbrauch zum Kontingent zählt (eigene App + alle mit tiers_from auf sie) */
  pool: string[];
}

export function hasTiers(config: GatewayConfig, app: string): boolean {
  return Object.hasOwn(config.tiers, app);
}

/** Die App, deren Tarife für `app` gelten: sie selbst oder ihr `tiers_from` */
export function tierOwner(config: GatewayConfig, app: string): string {
  const own = Object.hasOwn(config.budgets.apps, app) ? config.budgets.apps[app]?.tiers_from : undefined;
  return own ?? app;
}

/** Alle Apps, die sich die Tarife von `owner` teilen (owner zuerst) */
export function tierPool(config: GatewayConfig, owner: string): string[] {
  const others = Object.entries(config.budgets.apps)
    .filter(([name, a]) => name !== owner && a.tiers_from === owner)
    .map(([name]) => name)
    .sort();
  return [owner, ...others];
}

/**
 * Tarif eines Tenants: gespeicherte Zuordnung, sonst der Standardtarif der App.
 * Eine Zuordnung auf einen Tarif, den die Config nicht mehr kennt, fällt auf
 * den Standard zurück – nie auf „unbegrenzt“. Apps mit `tiers_from` lesen den
 * Tarif der anderen App (gleiche Tenant-ID = dasselbe Konto).
 */
export async function resolveTier(
  config: GatewayConfig,
  store: UsageStore,
  app: string,
  tenant: string,
  now: Date,
): Promise<TierContext | undefined> {
  const owner = tierOwner(config, app);
  if (!hasTiers(config, owner)) return undefined;
  const tc = config.tiers[owner]!;
  const assigned = await store.getTier(owner, tenant);
  const known = assigned !== undefined && Object.hasOwn(tc.groups, assigned.tier);
  const name = known ? assigned.tier : tc.default;
  const group = tc.groups[name]!;
  const window = periodWindow(group.period, now, {
    timeZone: tc.time_zone,
    anchor: known ? (assigned.anchor ?? undefined) : undefined,
  });
  const own = group.messages ?? {};
  const messages = {
    ...tc.messages,
    ...(own.task_not_in_tier ? { task_not_in_tier: own.task_not_in_tier } : {}),
    ...(own.quota_exhausted ? { quota_exhausted: own.quota_exhausted } : {}),
  };
  return { name, group, window, messages, pool: tierPool(config, owner) };
}
