"use client";

import { useState } from "react";
import { authClient } from "@/lib/auth-client";

export function LoginForm() {
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    setBusy(true);
    setError(null);
    const { error } = await authClient.signIn.email({
      email: String(form.get("email") ?? ""),
      password: String(form.get("password") ?? ""),
    });
    setBusy(false);
    if (error) {
      setError(
        error.status === 429
          ? "Zu viele Versuche. Bitte warte einen Moment."
          : "E-Mail-Adresse oder Passwort stimmen nicht.",
      );
      return;
    }
    window.location.href = "/";
  }

  const input =
    "w-full rounded-xl border border-line bg-bubble px-4 py-3 text-base outline-none focus:border-brand";

  return (
    <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
      <label className="sr-only" htmlFor="email">E-Mail-Adresse</label>
      <input id="email" name="email" type="email" autoComplete="email" required placeholder="E-Mail-Adresse" className={input} />
      <label className="sr-only" htmlFor="password">Passwort</label>
      <input id="password" name="password" type="password" autoComplete="current-password" required placeholder="Passwort" className={input} />
      {error && (
        <p role="alert" className="rounded-lg bg-warn-soft px-3 py-2 text-sm text-warn">
          {error}
        </p>
      )}
      <button
        type="submit"
        disabled={busy}
        className="mt-2 rounded-xl bg-brand px-4 py-3 font-semibold text-brand-fg disabled:opacity-60"
      >
        {busy ? "Anmelden …" : "Anmelden"}
      </button>
    </form>
  );
}
