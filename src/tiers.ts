import type { GatewayConfig, TierConfig } from "./config.js";
import { periodWindow, type Window } from "./period.js";
import type { UsageStore } from "./store.js";

export interface TierContext {
  name: string;
  group: TierConfig["groups"][string];
  window: Window;
  messages: TierConfig["messages"];
}

export function hasTiers(config: GatewayConfig, app: string): boolean {
  return Object.hasOwn(config.tiers, app);
}

/**
 * Tarif eines Tenants: gespeicherte Zuordnung, sonst der Standardtarif der App.
 * Eine Zuordnung auf einen Tarif, den die Config nicht mehr kennt, fällt auf
 * den Standard zurück – nie auf „unbegrenzt“.
 */
export async function resolveTier(
  config: GatewayConfig,
  store: UsageStore,
  app: string,
  tenant: string,
  now: Date,
): Promise<TierContext | undefined> {
  if (!hasTiers(config, app)) return undefined;
  const tc = config.tiers[app]!;
  const assigned = await store.getTier(app, tenant);
  const known = assigned !== undefined && Object.hasOwn(tc.groups, assigned.tier);
  const name = known ? assigned.tier : tc.default;
  const group = tc.groups[name]!;
  const window = periodWindow(group.period, now, {
    timeZone: tc.time_zone,
    anchor: known ? (assigned.anchor ?? undefined) : undefined,
  });
  return { name, group, window, messages: tc.messages };
}
