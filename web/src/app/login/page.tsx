import Link from "next/link";
import { redirect } from "next/navigation";
import { Alert, AuthShell } from "@/components/AuthShell";
import { registrationOpen } from "@/lib/auth";
import { env } from "@/lib/env";
import { safeNext } from "@/lib/connect-rules";
import { currentUser } from "@/lib/session";
import { LoginForm } from "./LoginForm";

export const dynamic = "force-dynamic";

const NOTICES: Record<string, string> = {
  geloescht: "Dein Konto ist gelöscht. Alles Gute!",
  passwort: "Dein neues Passwort ist gespeichert. Melde dich damit an.",
};

export default async function LoginPage({ searchParams }: { searchParams: Promise<Record<string, string | undefined>> }) {
  const params = await searchParams;
  const next = safeNext(params.next);
  if (await currentUser()) redirect(next);
  const notice = Object.keys(NOTICES).find((k) => k in params);
  const open = registrationOpen();
  return (
    <AuthShell legalLive={env().LEGAL_PAGES_LIVE} title="Willkommen bei Klatxt" intro="KI, betrieben in Deutschland – melde dich an, um weiterzuschreiben.">
      {notice && (
        <div className="mb-4">
          <Alert kind="ok">{NOTICES[notice]}</Alert>
        </div>
      )}
      {params.error && (
        <div className="mb-4">
          <Alert>Der Bestätigungslink ist ungültig oder abgelaufen. Melde dich an, um einen neuen zu bekommen.</Alert>
        </div>
      )}
      <LoginForm next={next} />
      <div className="mt-6 flex flex-col items-center gap-2 text-sm">
        <Link href="/passwort-vergessen" className="text-muted underline">
          Passwort vergessen?
        </Link>
        {open ? (
          <p className="text-muted">
            Noch kein Konto?{" "}
            <Link href="/registrieren" className="font-medium text-fg underline">
              Kostenlos registrieren
            </Link>
          </p>
        ) : (
          <p className="text-center text-xs text-muted">Klatxt ist derzeit eine geschlossene Testphase. Zugang auf Einladung.</p>
        )}
      </div>
    </AuthShell>
  );
}
