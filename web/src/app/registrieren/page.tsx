import Link from "next/link";
import { redirect } from "next/navigation";
import { Alert, AuthShell } from "@/components/AuthShell";
import { Recaptcha } from "@/components/Recaptcha";
import { recaptchaSiteKey, registrationOpen } from "@/lib/auth";
import { MIN_PASSWORD } from "@/lib/password";
import { currentUser } from "@/lib/session";
import { SignupForm } from "./SignupForm";

export const dynamic = "force-dynamic";
export const metadata = { title: "Registrieren – Klatxt" };

export default async function RegisterPage() {
  if (await currentUser()) redirect("/");
  return (
    <AuthShell title="Konto anlegen" intro="Kostenlos starten – mit täglichem Kontingent für „Klatxt Schnell“.">
      {registrationOpen() ? (
        <SignupForm minPassword={MIN_PASSWORD} />
      ) : (
        <Alert>Klatxt ist gerade in einer geschlossenen Testphase. Die Registrierung öffnet bald.</Alert>
      )}
      <p className="mt-6 text-center text-sm text-muted">
        Schon ein Konto?{" "}
        <Link href="/login" className="font-medium text-fg underline">
          Anmelden
        </Link>
      </p>
      <Recaptcha siteKey={recaptchaSiteKey()} />
    </AuthShell>
  );
}
