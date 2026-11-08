import { AuthShell } from "@/components/AuthShell";
import { Recaptcha } from "@/components/Recaptcha";
import { recaptchaSiteKey } from "@/lib/auth";
import { ForgotForm } from "./ForgotForm";

export const dynamic = "force-dynamic";
export const metadata = { title: "Passwort vergessen – Klatxt" };

export default function ForgotPasswordPage() {
  return (
    <AuthShell title="Passwort vergessen" intro="Wir schicken dir einen Link, mit dem du ein neues Passwort festlegst.">
      <ForgotForm />
      <Recaptcha siteKey={recaptchaSiteKey()} />
    </AuthShell>
  );
}
