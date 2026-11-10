import { redirect } from "next/navigation";
import { Alert, AuthShell, buttonClass } from "@/components/AuthShell";
import { TIER_LABEL } from "@/lib/billing/plans";
import { appSettings, grantConnection } from "@/lib/connect";
import { cleanLabel, CONNECT_APPS, isConnectApp, redirectAllowed, returnUrl } from "@/lib/connect-rules";
import { env } from "@/lib/env";
import { usage } from "@/lib/gateway";
import { currentUser } from "@/lib/session";

export const dynamic = "force-dynamic";
export const metadata = { title: "App verbinden – Klatxt" };

type Params = { app?: string; redirect_uri?: string; state?: string; label?: string };

/** Anfrage prüfen; ungültige Rückkehr-Adressen bekommen nie einen Code (kein offener Redirect). */
function check(p: Params) {
  if (!isConnectApp(p.app)) return null;
  const redirectUri = p.redirect_uri ?? "";
  if (!redirectAllowed(redirectUri, appSettings(p.app).redirect)) return null;
  const state = (p.state ?? "").slice(0, 200);
  if (state.length < 16) return null;
  return { app: p.app, redirectUri, state, label: cleanLabel(p.label) || CONNECT_APPS[p.app].name };
}

async function decide(form: FormData) {
  "use server";
  const user = await currentUser();
  const req = check(Object.fromEntries(["app", "redirect_uri", "state", "label"].map((k) => [k, String(form.get(k) ?? "")])) as Params);
  if (!user || !req) redirect("/");
  if (form.get("decision") !== "allow") redirect(returnUrl(req.redirectUri, { error: "access_denied", state: req.state }));
  const code = await grantConnection(user.id, req.app, req.label);
  console.log(JSON.stringify({ event: "connect.granted", app: req.app }));
  redirect(returnUrl(req.redirectUri, { code, state: req.state }));
}

/** Zustimmung: eine App (z. B. ein emuchat-Workspace) darf mit dem Kontingent dieses Kontos fragen. */
export default async function VerbindenPage({ searchParams }: { searchParams: Promise<Params> }) {
  const p = await searchParams;
  const user = await currentUser();
  if (!user) {
    const here = `/verbinden?${new URLSearchParams(Object.entries(p).filter(([, v]) => typeof v === "string") as [string, string][])}`;
    redirect(`/login?next=${encodeURIComponent(here)}`);
  }
  const req = check(p);
  const legalLive = env().LEGAL_PAGES_LIVE;
  if (!req) {
    return (
      <AuthShell legalLive={legalLive} title="Verbinden nicht möglich" intro="Die Anfrage ist unvollständig oder kommt nicht von einer bekannten App.">
        <Alert>Bitte starte das Verbinden noch einmal in der App.</Alert>
      </AuthShell>
    );
  }
  const app = CONNECT_APPS[req.app];
  const tier = await usage(user.id)
    .then((u) => TIER_LABEL[u.tier ?? "free"] ?? u.tier)
    .catch(() => null);

  return (
    <AuthShell legalLive={legalLive} title={`${app.name} mit Klatxt verbinden`} intro={`„${req.label}“ möchte dein Klatxt-Kontingent nutzen.`}>
      <ul className="flex list-disc flex-col gap-2 pl-5 text-sm">
        <li>
          {app.name} nutzt Klatxt für {app.purpose}. Alle Anfragen aus „{req.label}“ zählen gegen deinen Tarif
          {tier ? ` (Klatxt ${tier})` : ""} – auch die deiner Kolleginnen und Kollegen dort.
        </li>
        <li>Die KI läuft bei mittwald in Deutschland. Klatxt speichert die Inhalte dieser Anfragen nicht.</li>
        <li>{app.name} sieht nichts aus deinen Klatxt-Chats, Projekten oder deinem Gedächtnis.</li>
        <li>Trennen kannst du jederzeit unter „Konto &amp; Daten“.</li>
      </ul>
      <p className="mt-4 text-xs text-muted">Angemeldet als {user.email}</p>
      <form action={decide} className="mt-2 flex flex-col">
        {(["app", "redirect_uri", "state", "label"] as const).map((k) => (
          <input key={k} type="hidden" name={k} value={k === "app" ? req.app : k === "redirect_uri" ? req.redirectUri : k === "state" ? req.state : req.label} />
        ))}
        <button name="decision" value="allow" className={buttonClass}>
          Erlauben
        </button>
        <button name="decision" value="deny" className="mt-2 w-full rounded-xl border border-line px-4 py-3 font-medium">
          Abbrechen
        </button>
      </form>
    </AuthShell>
  );
}
