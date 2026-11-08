/**
 * Strukturierte Logs, eine JSON-Zeile je Ereignis. Hier landen nur Metadaten
 * (App, Tenant, Task, Modell, Zahlen) – nie Prompts, Antworten oder Dateien.
 */
export type LogLevel = "info" | "warn" | "error";
export type Logger = (level: LogLevel, event: string, fields?: Record<string, unknown>) => void;

export const consoleLogger: Logger = (level, event, fields = {}) => {
  const line = JSON.stringify({ time: new Date().toISOString(), level, event, ...fields });
  if (level === "info") console.log(line);
  else console.error(line);
};

export const silentLogger: Logger = () => {};
