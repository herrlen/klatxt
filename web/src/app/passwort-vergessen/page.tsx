"use client";

import Link from "next/link";
import { useState } from "react";
import { Alert, AuthShell, authPost, buttonClass, inputClass } from "@/components/AuthShell";

export default function ForgotPasswordPage() {
  const [sent, setSent] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const email = String(new FormData(e.currentTarget).get("email") ?? "").trim();
    setBusy(true);
    setError(null);
    const res = await authPost("/request-password-reset", { email, redirectTo: "/passwort-neu" });
    setBusy(false);
    if (res.status === 429) setError("Zu viele Anfragen. Bitte warte ein paar Minuten.");
    // Immer dieselbe Antwort – verrät nicht, ob es ein Konto gibt.
    else setSent(true);
  }

  return (
    <AuthShell title="Passwort vergessen" intro="Wir schicken dir einen Link, mit dem du ein neues Passwort festlegst.">
      {sent ? (
        <Alert kind="ok">Wenn es zu dieser Adresse ein Konto gibt, ist die Mail unterwegs. Der Link gilt 30 Minuten.</Alert>
      ) : (
        <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
          <label className="sr-only" htmlFor="email">E-Mail-Adresse</label>
          <input id="email" name="email" type="email" autoComplete="email" required placeholder="E-Mail-Adresse" className={inputClass} />
          {error && <Alert>{error}</Alert>}
          <button type="submit" disabled={busy} className={buttonClass}>
            {busy ? "Sende …" : "Link schicken"}
          </button>
        </form>
      )}
      <p className="mt-6 text-center text-sm">
        <Link href="/login" className="text-muted underline">Zurück zur Anmeldung</Link>
      </p>
    </AuthShell>
  );
}
