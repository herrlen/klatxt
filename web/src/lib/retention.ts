// Löschfristen: Eine Unterhaltung mit Frist wird gelöscht, wenn ihre letzte Nachricht länger als
// die Frist zurückliegt. Die Frist gilt ab der letzten Aktivität, nicht ab dem Anlegen – wer einen
// Chat weiterführt, verliert ihn nicht mittendrin.

export const RETENTION_OPTIONS = [
  { days: null, label: "Behalten" },
  { days: 30, label: "Nach 30 Tagen löschen" },
  { days: 7, label: "Nach 7 Tagen löschen" },
] as const;

export type RetentionDays = (typeof RETENTION_OPTIONS)[number]["days"];

export function isRetention(value: unknown): value is RetentionDays {
  return value === null || value === 7 || value === 30;
}

export function retentionLabel(days: number | null | undefined): string {
  return RETENTION_OPTIONS.find((o) => o.days === (days ?? null))?.label ?? "Behalten";
}

/** Läuft die Frist ab? (für Tests und Anzeige; gelöscht wird per SQL in purgeExpired) */
export function isExpired(updatedAt: Date, retentionDays: number | null, now: Date): boolean {
  if (retentionDays === null) return false;
  return now.getTime() - updatedAt.getTime() > retentionDays * 86_400_000;
}

/** SQL für den stündlichen Lauf (src/instrumentation.ts). */
export const PURGE_SQL = `delete from conversation
  where "retentionDays" is not null
    and "updatedAt" < now() - make_interval(days => "retentionDays")`;
