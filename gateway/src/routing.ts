import type { GatewayConfig, Kind, Priority } from "./config.js";

export interface Route {
  task: string;
  model: string;
  factor: number;
  priority: Priority;
  params: Record<string, unknown>;
}

export class RoutingError extends Error {
  constructor(
    readonly code: "unknown_task" | "wrong_endpoint",
    message: string,
  ) {
    super(message);
  }
}

/** Sucht das Modell für einen Task. Der Task muss zum Endpunkt passen. */
export function resolveRoute(config: GatewayConfig, task: string, kind: Kind): Route {
  const t = Object.hasOwn(config.tasks, task) ? config.tasks[task] : undefined;
  if (!t) throw new RoutingError("unknown_task", `Unbekannter Task: ${task}`);
  if (t.kind !== kind) {
    throw new RoutingError("wrong_endpoint", `Task ${task} gehört an /v1/${t.kind}`);
  }
  return { task, model: t.model, factor: t.factor, priority: t.priority, params: t.params };
}

export function weightedTokens(promptTokens: number, completionTokens: number, factor: number): number {
  return (promptTokens + completionTokens) * factor;
}
