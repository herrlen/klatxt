"use client";

import Link from "next/link";
import { useState } from "react";
import { Alert, AuthShell, authPost, buttonClass, inputClass } from "@/components/AuthShell";

const MIN = 10;

export default function NewPasswordPage() {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const password = String(form.get("password") ?? "");
    if (password.length < MIN) return setError(`Das Passwort braucht mindestens ${MIN} Zeichen.`);
    if (password !== String(form.get("repeat") ?? "")) return setError("Die beiden Passwörter stimmen nicht überein.");
    const token = new URLSearchParams(window.location.search).get("token") ?? "";
    setBusy(true);
    setError(null);
    const res = await authPost("/reset-password", { newPassword: password, token });
    setBusy(false);
    if (res.ok) {
      window.location.href = "/login?passwort=1";
      return;
    }
    setError(
      res.code === "INVALID_TOKEN"
        ? "Der Link ist ungültig oder abgelaufen. Fordere bitte einen neuen an."
        : res.status === 0
          ? "Keine Verbindung zum Server. Bitte prüfe dein Netz und versuche es noch einmal."
          : "Das hat nicht geklappt. Bitte versuche es noch einmal.",
    );
  }

  return (
    <AuthShell title="Neues Passwort" intro="Danach meldest du dich überall neu an.">
      <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
        <label className="sr-only" htmlFor="password">Neues Passwort</label>
        <input id="password" name="password" type="password" autoComplete="new-password" required minLength={MIN} placeholder={`Neues Passwort (mindestens ${MIN} Zeichen)`} className={inputClass} />
        <label className="sr-only" htmlFor="repeat">Wiederholen</label>
        <input id="repeat" name="repeat" type="password" autoComplete="new-password" required placeholder="Wiederholen" className={inputClass} />
        {error && <Alert>{error}</Alert>}
        <button type="submit" disabled={busy} className={buttonClass}>
          {busy ? "Speichere …" : "Passwort speichern"}
        </button>
      </form>
      <p className="mt-6 text-center text-sm">
        <Link href="/passwort-vergessen" className="text-muted underline">Neuen Link anfordern</Link>
      </p>
    </AuthShell>
  );
}
