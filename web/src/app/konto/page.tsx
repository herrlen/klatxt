import Link from "next/link";
import { AppShell } from "@/components/AppShell";
import { loadShell } from "@/lib/shell";
import { getSettings } from "@/lib/conversations";
import { usage, type Usage } from "@/lib/gateway";
import { TIER_LABEL } from "@/lib/billing/plans";
import { hasBusiness } from "@/lib/billing/service";
import { listAppAccounts } from "@/lib/app-accounts";
import { ConnectionsPanel } from "./ConnectionsPanel";
import { GithubPanel } from "./GithubPanel";
import { env } from "@/lib/env";
import { requireUser } from "@/lib/session";
import { isAdminUser } from "@/lib/admin";
import { AccountPanel } from "./AccountPanel";
import { MemoryPanel } from "./MemoryPanel";
import { BillingProfilePanel } from "./BillingProfilePanel";
import { getBillingProfile } from "@/lib/billing/profile";
import { listMemories, memoryEnabled } from "@/lib/memories";
import { memoryLimit } from "@/lib/memory-rules";

export const dynamic = "force-dynamic";
export const metadata = { title: "Konto & Daten – Klatxt" };

const fmt = new Intl.NumberFormat("de-DE");
const day = new Intl.DateTimeFormat("de-DE", { dateStyle: "long", timeStyle: "short", timeZone: "Europe/Berlin" });

export default async function KontoPage() {
  const user = await requireUser();
  const shell = await loadShell();
  const [settings, quota, memOn, memories, firma] = await Promise.all([
    getSettings(user.id),
    usage(user.id).catch((): Usage | null => null),
    memoryEnabled(user.id),
    listMemories(user.id),
    getBillingProfile(user.id),
  ]);
  const apps = await listAppAccounts(user.id);
  const business = await hasBusiness(user.id, quota?.tier);

  return (
    <AppShell user={shell.user} conversations={shell.conversations} projects={shell.projects} legalLive={shell.legalLive}>
    <main className="mx-auto flex max-w-2xl flex-col gap-8 px-4 py-8">

      <h1 className="text-2xl font-semibold">Konto &amp; Daten</h1>

      {isAdminUser(user) && (
        <Link href="/verwaltung" className="rounded-2xl border border-line bg-bubble p-5 hover:border-brand">
          <span className="font-semibold">Verwaltung</span>
          <span className="block text-sm text-muted">Konten, Anmeldungen, Abos – sperren und helfen</span>
        </Link>
      )}

      <section className="rounded-2xl border border-line bg-bubble p-5">
        <h2 className="font-semibold">Dein Konto</h2>
        <dl className="mt-3 grid grid-cols-[8rem_1fr] gap-y-1 text-sm">
          <dt className="text-muted">Name</dt>
          <dd>{user.name}</dd>
          <dt className="text-muted">E-Mail</dt>
          <dd>{user.email}</dd>
          <dt className="text-muted">Tarif</dt>
          <dd>
            {quota?.tier ? (TIER_LABEL[quota.tier] ?? quota.tier) : "–"} ·{" "}
            <Link href="/tarife" className="underline">
              Tarif &amp; Abo
            </Link>
          </dd>
          {quota && quota.budget !== null && quota.remaining !== null && (
            <>
              <dt className="text-muted">Kontingent</dt>
              <dd>
                {fmt.format(Math.round(quota.used))} von {fmt.format(quota.budget)} Credits verbraucht
                {quota.period === "day" ? " (heute)" : " (in diesem Zeitraum)"} – neu ab{" "}
                {day.format(new Date(quota.period_end))} Uhr
              </dd>
            </>
          )}
        </dl>
      </section>

      <BillingProfilePanel profile={firma} avLive={env().LEGAL_PAGES_LIVE} business={business} />

      <ConnectionsPanel
        accounts={apps.map((a) => ({ ...a, createdAt: a.createdAt.toISOString(), lastSeenAt: a.lastSeenAt.toISOString() }))}
      />

      <GithubPanel github={shell.github} />

      <MemoryPanel
        enabled={memOn}
        limit={memoryLimit(quota?.tier)}
        entries={memories.map((m) => ({ ...m, createdAt: m.createdAt.toISOString() }))}
      />

      <AccountPanel defaultRetention={settings.defaultRetentionDays} />

      <section className="rounded-2xl border border-line bg-bubble p-5 text-sm text-muted">
        <h2 className="font-semibold text-fg">Was Klatxt speichert</h2>
        <ul className="mt-2 list-disc space-y-1 pl-5">
          <li>Verbundene Apps: Name, Zeitpunkte und ein Hash des Schlüssels – keine Inhalte ihrer Anfragen.</li>
          <li>Dein Konto (Name, E-Mail, Passwort als Argon2id-Hash) und deine Anmeldungen.</li>
          <li>Deine Unterhaltungen – bis du sie löschst oder ihre Löschfrist abläuft. Im Vergessen-Modus nichts.</li>
          <li>Deine Projekte (Anweisungen, Text deiner Dateien, Skills) – bis du sie löschst.</li>
          <li>Wenn du Klatxt für eine Firma nutzt: Firmenname, Anschrift und USt-IdNr. für Rechnungen.</li>
          <li>
            Wenn du GitHub verbindest: deinen GitHub-Namen und einen verschlüsselten Zugangsschlüssel. Klatxt liest damit nur
            Repos, die du einem Projekt zuordnest, und speichert deren Text wie Projektdateien.
          </li>
          <li>Dein Gedächtnis – nur Einträge, die du selbst gespeichert hast; genutzt nur, wenn es eingeschaltet ist.</li>
          <li>
            Für die Abrechnung: wie viele Credits du wann mit welchem Modell verbraucht hast – ohne Inhalte.
          </li>
        </ul>
        <p className="mt-2">
          Alles läuft in deutschen Rechenzentren. Klatxt nutzt deine Chats nicht zum Training von KI-Modellen und gibt sie
          dafür an niemanden weiter.
        </p>
      </section>
    </main>
    </AppShell>
  );
}
