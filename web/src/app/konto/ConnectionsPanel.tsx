type AppAccount = { app: string; createdByApp: boolean; createdAt: string; lastSeenAt: string };
const day = new Intl.DateTimeFormat("de-DE", { dateStyle: "medium", timeZone: "Europe/Berlin" });
const NAMES: Record<string, string> = { emuchat: "emuchat" };

/** Apps, die dieses Konto nutzen (Variante C): gleicher Tarif, ein Kontingent. */
export function ConnectionsPanel({ accounts }: { accounts: AppAccount[] }) {
  if (accounts.length === 0) return null;
  return (
    <section id="apps" className="rounded-2xl border border-line bg-bubble p-5">
      <h2 className="font-semibold">Verknüpfte Apps</h2>
      <p className="mt-1 text-sm text-muted">
        Diese Apps nutzen dein Klatxt-Konto: gleicher Tarif, ein Kontingent. Klatxt speichert ihre Anfragen nicht.
      </p>
      <ul className="mt-3 divide-y divide-line text-sm">
        {accounts.map((a) => (
          <li key={a.app} className="py-2">
            <strong>{NAMES[a.app] ?? a.app}</strong>
            <span className="block text-xs text-muted">
              {a.createdByApp ? "Konto dort angelegt" : "verknüpft"} am {day.format(new Date(a.createdAt))} · zuletzt angemeldet{" "}
              {day.format(new Date(a.lastSeenAt))}
            </span>
          </li>
        ))}
      </ul>
    </section>
  );
}
