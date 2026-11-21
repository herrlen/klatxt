"use client";

import { useState } from "react";
import { Alert, authPost, buttonClass, inputClass } from "@/components/AuthShell";

export function LoginForm({ next = "/" }: { next?: string }) {
  const [error, setError] = useState<string | null>(null);
  const [unverified, setUnverified] = useState<string | null>(null);
  const [resent, setResent] = useState(false);
  const [busy, setBusy] = useState(false);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const email = String(form.get("email") ?? "").trim();
    setBusy(true);
    setError(null);
    setUnverified(null);
    const res = await authPost("/sign-in/email", { email, password: String(form.get("password") ?? "") });
    setBusy(false);
    if (res.ok) {
      window.location.href = next;
      return;
    }
    if (res.code === "EMAIL_NOT_VERIFIED") setUnverified(email);
    else if (res.code === "ACCOUNT_BANNED") setError("Dein Konto ist gesperrt. Fragen dazu an hello@klatxt.de.");
    else if (res.status === 429) setError("Zu viele Versuche. Bitte warte einen Moment.");
    else if (res.status === 0) setError("Keine Verbindung zum Server. Bitte prüfe dein Netz und versuche es noch einmal.");
    else setError("E-Mail-Adresse oder Passwort stimmen nicht.");
  }

  async function resend() {
    if (!unverified) return;
    await authPost("/send-verification-email", { email: unverified, callbackURL: "/?willkommen=1" });
    setResent(true);
  }

  return (
    <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
      <label className="sr-only" htmlFor="email">E-Mail-Adresse</label>
      <input id="email" name="email" type="email" autoComplete="email" required placeholder="E-Mail-Adresse" className={inputClass} />
      <label className="sr-only" htmlFor="password">Passwort</label>
      <input id="password" name="password" type="password" autoComplete="current-password" required placeholder="Passwort" className={inputClass} />
      {error && <Alert>{error}</Alert>}
      {unverified && (
        <Alert>
          Bitte bestätige zuerst deine E-Mail-Adresse – der Link steht in der Mail von Klatxt.{" "}
          {resent ? (
            "Wir haben dir einen neuen Link geschickt."
          ) : (
            <button type="button" className="underline" onClick={() => void resend()}>
              Link erneut senden
            </button>
          )}
        </Alert>
      )}
      <button type="submit" disabled={busy} className={buttonClass}>
        {busy ? "Anmelden …" : "Anmelden"}
      </button>
    </form>
  );
}
