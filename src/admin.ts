import { limitsFor } from "./budget.js";
import type { GatewayConfig, Priority } from "./config.js";
import { monthKey, monthStart } from "./month.js";
import type { ReportRow, UsageStore } from "./store.js";

interface Line {
  used: number;
  budget?: number;
  ratio?: number;
}

export interface UsageReport {
  month: string;
  global: Line;
  apps: (Line & { app: string; requests: number })[];
  tenants: (Line & { app: string; tenant_id: string; requests: number })[];
  tasks: { task: string; requests: number; prompt_tokens: number; completion_tokens: number; weighted_tokens: number }[];
}

const ratio = (used: number, budget?: number) => (budget ? used / budget : undefined);

export async function usageReport(
  store: UsageStore,
  config: GatewayConfig,
  globalBudget: number,
  now: Date,
): Promise<UsageReport> {
  const rows: ReportRow[] = await store.report(monthStart(now));
  const apps = new Map<string, { used: number; requests: number }>();
  const tenants = new Map<string, { app: string; tenant_id: string; used: number; requests: number }>();
  const tasks = new Map<string, UsageReport["tasks"][number]>();
  let global = 0;

  for (const r of rows) {
    global += r.weighted_tokens;
    const a = apps.get(r.app) ?? { used: 0, requests: 0 };
    a.used += r.weighted_tokens;
    a.requests += r.requests;
    apps.set(r.app, a);
    const tk = JSON.stringify([r.app, r.tenant_id]);
    const t = tenants.get(tk) ?? { app: r.app, tenant_id: r.tenant_id, used: 0, requests: 0 };
    t.used += r.weighted_tokens;
    t.requests += r.requests;
    tenants.set(tk, t);
    const k = tasks.get(r.task) ?? { task: r.task, requests: 0, prompt_tokens: 0, completion_tokens: 0, weighted_tokens: 0 };
    k.requests += r.requests;
    k.prompt_tokens += r.prompt_tokens;
    k.completion_tokens += r.completion_tokens;
    k.weighted_tokens += r.weighted_tokens;
    tasks.set(r.task, k);
  }

  // Apps mit Budget, aber ohne Verbrauch, trotzdem zeigen
  for (const name of Object.keys(config.budgets.apps)) if (!apps.has(name)) apps.set(name, { used: 0, requests: 0 });

  return {
    month: monthKey(now),
    global: { used: global, budget: globalBudget, ratio: ratio(global, globalBudget) },
    apps: [...apps]
      .map(([app, a]) => {
        const budget = limitsFor(config, globalBudget, app, "").app;
        return { app, ...a, budget, ratio: ratio(a.used, budget) };
      })
      .sort((x, y) => y.used - x.used),
    tenants: [...tenants.values()]
      .map((t) => {
        const budget = limitsFor(config, globalBudget, t.app, t.tenant_id).tenant;
        return { ...t, budget, ratio: ratio(t.used, budget) };
      })
      .sort((x, y) => (y.ratio ?? 0) - (x.ratio ?? 0) || y.used - x.used)
      .slice(0, 200),
    tasks: [...tasks.values()].sort((x, y) => y.weighted_tokens - x.weighted_tokens),
  };
}

const esc = (s: string) =>
  s.replace(/[&<>"']/g, (ch) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[ch]!);
const fmt = (n: number) => new Intl.NumberFormat("de-DE", { maximumFractionDigits: 1 }).format(n);
const pct = (r?: number) => (r === undefined ? "–" : `${fmt(r * 100)} %`);
const bar = (r?: number) =>
  r === undefined
    ? ""
    : `<div class="bar"><span class="${r >= 1 ? "over" : r >= 0.8 ? "warn" : ""}" style="width:${Math.min(100, r * 100).toFixed(1)}%"></span></div>`;

export function renderAdmin(report: UsageReport, status: { mock: boolean; queue: Record<Priority, number> }): string {
  const row = (cells: string[]) => `<tr>${cells.map((c) => `<td>${c}</td>`).join("")}</tr>`;
  return `<!doctype html>
<html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>AI-Gateway</title>
<style>
:root{--bg:#fff;--fg:#1a1a1a;--muted:#666;--line:#e5e5e5;--ok:#2f7d4f;--warn:#b7791f;--over:#c53030}
@media (prefers-color-scheme:dark){:root{--bg:#141414;--fg:#eee;--muted:#999;--line:#333}}
body{background:var(--bg);color:var(--fg);font:15px/1.5 system-ui,sans-serif;margin:0 auto;max-width:1000px;padding:16px}
h1{font-size:1.4rem}h2{font-size:1.1rem;margin-top:2rem}small,.muted{color:var(--muted)}
table{border-collapse:collapse;width:100%}td,th{border-bottom:1px solid var(--line);padding:6px 8px;text-align:left}
td:not(:first-child),th:not(:first-child){text-align:right}.wrap{overflow-x:auto}
.bar{background:var(--line);border-radius:3px;height:6px;min-width:80px}.bar span{background:var(--ok);border-radius:3px;display:block;height:100%}
.bar .warn{background:var(--warn)}.bar .over{background:var(--over)}
</style></head><body>
<h1>AI-Gateway · ${esc(report.month)}</h1>
<p class="muted">${status.mock ? "Mock-Modus (keine echten Anfragen an mittwald)" : "Echtbetrieb"} · Warteschlange: ${status.queue.high} high, ${status.queue.low} low · gewichtete Tokens</p>
<h2>Global</h2>
<p><strong>${fmt(report.global.used)}</strong> von ${fmt(report.global.budget ?? 0)} (${pct(report.global.ratio)})</p>${bar(report.global.ratio)}
<h2>Apps</h2><div class="wrap"><table><tr><th>App</th><th>Anfragen</th><th>Verbrauch</th><th>Budget</th><th>Anteil</th><th></th></tr>
${report.apps.map((a) => row([esc(a.app), fmt(a.requests), fmt(a.used), a.budget ? fmt(a.budget) : "–", pct(a.ratio), bar(a.ratio)])).join("\n")}
</table></div>
<h2>Tenants</h2><div class="wrap"><table><tr><th>App · Tenant</th><th>Anfragen</th><th>Verbrauch</th><th>Budget</th><th>Anteil</th><th></th></tr>
${report.tenants.map((t) => row([`${esc(t.app)} · ${esc(t.tenant_id)}`, fmt(t.requests), fmt(t.used), t.budget ? fmt(t.budget) : "–", pct(t.ratio), bar(t.ratio)])).join("\n") || row(["<span class=muted>noch kein Verbrauch</span>", "", "", "", "", ""])}
</table></div>
<h2>Tasks</h2><div class="wrap"><table><tr><th>Task</th><th>Anfragen</th><th>Prompt</th><th>Antwort</th><th>Gewichtet</th></tr>
${report.tasks.map((t) => row([esc(t.task), fmt(t.requests), fmt(t.prompt_tokens), fmt(t.completion_tokens), fmt(t.weighted_tokens)])).join("\n") || row(["<span class=muted>noch kein Verbrauch</span>", "", "", "", ""])}
</table></div>
<p><small>Budgets je Kalendermonat (UTC). JSON: <a href="/admin/usage.json">/admin/usage.json</a></small></p>
</body></html>`;
}
