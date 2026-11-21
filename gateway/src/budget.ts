import type { GatewayConfig, Priority } from "./config.js";
import type { Logger } from "./log.js";
import { monthKey, monthStart } from "./month.js";
import type { UsageStore } from "./store.js";

export interface BudgetLimits {
  global: number;
  app?: number;
  tenant?: number;
}

export interface BudgetUsage {
  global: number;
  app: number;
  tenant: number;
}

export type BudgetScope = "tenant" | "app" | "global";

export type BudgetDecision =
  | { allowed: true; globalRatio: number }
  | { allowed: false; scope: BudgetScope; globalRatio: number };

/** Grenzen für eine Anfrage: global aus der Env, App und Tenant aus der Config. */
export function limitsFor(config: GatewayConfig, globalBudget: number, app: string, tenant: string): BudgetLimits {
  const appCfg = Object.hasOwn(config.budgets.apps, app) ? config.budgets.apps[app] : undefined;
  const key = `${app}:${tenant}`;
  const tenantOverride = Object.hasOwn(config.budgets.tenants, key) ? config.budgets.tenants[key] : undefined;
  return {
    global: globalBudget,
    app: appCfg?.monthly,
    tenant: tenantOverride ?? appCfg?.tenant_monthly,
  };
}

/**
 * Reine Entscheidung, ohne Seiteneffekte.
 * Tenant und App sind harte Grenzen. Ist das globale Budget erschöpft,
 * laufen nur noch Anfragen mit Priorität "high".
 */
export function decide(usage: BudgetUsage, limits: BudgetLimits, priority: Priority): BudgetDecision {
  const globalRatio = usage.global / limits.global;
  if (limits.tenant !== undefined && usage.tenant >= limits.tenant) {
    return { allowed: false, scope: "tenant", globalRatio };
  }
  if (limits.app !== undefined && usage.app >= limits.app) {
    return { allowed: false, scope: "app", globalRatio };
  }
  if (globalRatio >= 1 && priority !== "high") {
    return { allowed: false, scope: "global", globalRatio };
  }
  return { allowed: true, globalRatio };
}

/**
 * Geschätzter Verbrauch laufender Anfragen, der noch nicht in ai_usage steht.
 * Ohne ihn sähen alle gleichzeitig eintreffenden Anfragen denselben Stand und
 * kämen gemeinsam an einer fast erreichten Grenze vorbei.
 */
export class Pending {
  private global = 0;
  private readonly apps = new Map<string, number>();
  private readonly tenants = new Map<string, number>();

  usage(app: string, tenantKey: string): BudgetUsage {
    return { global: this.global, app: this.apps.get(app) ?? 0, tenant: this.tenants.get(tenantKey) ?? 0 };
  }

  /** Reserviert `amount` und gibt die Freigabe zurück (mehrfacher Aufruf ist unschädlich). */
  reserve(app: string, tenantKey: string, amount: number): () => void {
    const add = (m: Map<string, number>, k: string, n: number) => {
      const v = (m.get(k) ?? 0) + n;
      if (v > 0) m.set(k, v);
      else m.delete(k);
    };
    this.global += amount;
    add(this.apps, app, amount);
    add(this.tenants, tenantKey, amount);
    let released = false;
    return () => {
      if (released) return;
      released = true;
      this.global = Math.max(0, this.global - amount);
      add(this.apps, app, -amount);
      add(this.tenants, tenantKey, -amount);
    };
  }
}

export type Notifier = (event: string, payload: Record<string, unknown>) => Promise<void>;

export function webhookNotifier(url: string, log: Logger): Notifier {
  if (!url) return async () => {};
  return async (event, payload) => {
    try {
      const res = await fetch(url, {
        method: "POST",
        headers: { "content-type": "application/json" },
        body: JSON.stringify({ event, ...payload }),
        signal: AbortSignal.timeout(10_000),
      });
      if (!res.ok) log("warn", "webhook.failed", { event, status: res.status });
    } catch (err) {
      log("warn", "webhook.failed", { event, error: (err as Error).name });
    }
  };
}

/**
 * Prüft vor jeder Anfrage den Verbrauch im laufenden Monat und meldet
 * das Erreichen von 80 % und 100 % einmal je Monat (je Prozess).
 *
 * Geprüft wird vor der Anfrage; die Anfrage, die eine Grenze überschreitet,
 * läuft noch durch. Laufende Anfragen zählen mit ihrer Schätzung mit (`pending`),
 * damit gleichzeitige Anfragen eine Grenze nicht gemeinsam überspringen.
 */
export class BudgetGuard {
  private readonly notified = new Set<string>();
  private readonly pending = new Pending();

  constructor(
    private readonly store: UsageStore,
    private readonly config: GatewayConfig,
    private readonly globalBudget: number,
    private readonly notify: Notifier,
    private readonly log: Logger,
    private readonly now: () => Date = () => new Date(),
  ) {}

  /**
   * `tenantQuota` ersetzt bei Apps mit Tarifen das Monatsbudget des Tenants
   * durch das Kontingent des Tarifs und dessen Zeitraum (Tag oder Abo-Monat);
   * `apps` = alle Apps, deren Verbrauch in dieses Kontingent zählt.
   * Mit `reserve` wird eine erlaubte Anfrage mit ihrer Schätzung vorgemerkt, bis
   * der Aufrufer `release` aufruft (auf jedem Weg, auch im Fehlerfall).
   */
  async check(
    app: string,
    tenant: string,
    priority: Priority,
    tenantQuota?: { limit: number; since: Date; apps?: string[] },
    reserve?: { tenantKey: string; amount: number },
  ): Promise<BudgetDecision & { usage: BudgetUsage; limits: BudgetLimits; release: () => void }> {
    const now = this.now();
    const limits = limitsFor(this.config, this.globalBudget, app, tenant);
    if (tenantQuota) limits.tenant = tenantQuota.limit;
    const usage = await this.store.totals(monthStart(now), app, tenant, tenantQuota?.since, tenantQuota?.apps);
    // Ab hier ohne await bis zur Vormerkung: zwei Anfragen können sich nicht überholen.
    const open = reserve ? this.pending.usage(app, reserve.tenantKey) : { global: 0, app: 0, tenant: 0 };
    const decision = decide(
      { global: usage.global + open.global, app: usage.app + open.app, tenant: usage.tenant + open.tenant },
      limits,
      priority,
    );
    const release = reserve && decision.allowed ? this.pending.reserve(app, reserve.tenantKey, reserve.amount) : () => {};
    this.alert(now, usage.global, decision.globalRatio);
    return { ...decision, usage, limits, release };
  }

  private alert(now: Date, used: number, ratio: number): void {
    const month = monthKey(now);
    for (const [threshold, name] of [
      [1, "100"],
      [this.config.budgets.warn_at, String(Math.round(this.config.budgets.warn_at * 100))],
    ] as const) {
      if (ratio < threshold) continue;
      const key = `${month}:${name}`;
      if (this.notified.has(key)) return;
      this.notified.add(key);
      const payload = { month, used, budget: this.globalBudget, ratio: Number(ratio.toFixed(4)) };
      this.log("warn", `budget.global.${name}`, payload);
      void this.notify(`budget.global.${name}`, payload);
      return; // je Prüfung nur die höchste erreichte Stufe melden
    }
  }
}
