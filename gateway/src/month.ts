/** Budgets laufen pro Kalendermonat in UTC. */
export function monthStart(now: Date): Date {
  return new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), 1));
}

export function monthKey(now: Date): string {
  return now.toISOString().slice(0, 7);
}
