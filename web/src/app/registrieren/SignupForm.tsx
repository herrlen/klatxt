"use client";

import { useState } from "react";
import { Alert, authPost, buttonClass, inputClass } from "@/components/AuthShell";

export function SignupForm({ minPassword }: { minPassword: number }) {
  const [error, setError] = useState<string | null>(null);
  const [sentTo, setSentTo] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit(e: React.FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = new FormData(e.currentTarget);
    const email = String(form.get("email") ?? "").trim();
    const password = String(form.get("password") ?? "");
    if (password.length < minPassword) {
      setError(`Das Passwort braucht mindestens ${minPassword} Zeichen.`);
      return;
    }
    if (form.get("terms") !== "on" || form.get("age") !== "on") {
      setError("Bitte stimme den Nutzungsbedingungen zu und bestätige dein Alter.");
      return;
    }
    setBusy(true);
    setError(null);
    const res = await authPost("/sign-up/email", {
      name: String(form.get("name") ?? "").trim() || email.split("@")[0],
      email,
      password,
      callbackURL: "/?willkommen=1",
      acceptTerms: true,
      confirmAge: true,
    });
    setBusy(false);
    // Auch bei schon vergebener Adresse dieselbe Antwort – verrät nicht, wer ein Konto hat.
    if (res.ok || res.code === "USER_ALREADY_EXISTS" || res.code === "USER_ALREADY_EXISTS_USE_ANOTHER_EMAIL") {
      setSentTo(email);
      return;
    }
    if (res.status === 429) setError("Zu viele Versuche. Bitte warte ein paar Minuten.");
    else if (res.status === 0) setError("Keine Verbindung zum Server. Bitte prüfe dein Netz und versuche es noch einmal.");
    else if (res.code === "INVALID_EMAIL") setError("Diese E-Mail-Adresse sieht nicht richtig aus.");
    else if (res.code === "PASSWORD_TOO_SHORT") setError(`Das Passwort braucht mindestens ${minPassword} Zeichen.`);
    else setError("Das hat nicht geklappt. Bitte versuche es noch einmal.");
  }

  if (sentTo) {
    return (
      <Alert kind="ok">
        Fast geschafft! Wir haben dir eine Mail an <strong>{sentTo}</strong> geschickt. Bestätige darin deine Adresse,
        dann kannst du loslegen.
      </Alert>
    );
  }

  return (
    <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
      <label className="sr-only" htmlFor="name">Name</label>
      <input id="name" name="name" autoComplete="name" maxLength={120} placeholder="Wie dürfen wir dich nennen?" className={inputClass} />
      <label className="sr-only" htmlFor="email">E-Mail-Adresse</label>
      <input id="email" name="email" type="email" autoComplete="email" required placeholder="E-Mail-Adresse" className={inputClass} />
      <label className="sr-only" htmlFor="password">Passwort</label>
      <input
        id="password"
        name="password"
        type="password"
        autoComplete="new-password"
        required
        minLength={minPassword}
        placeholder={`Passwort (mindestens ${minPassword} Zeichen)`}
        className={inputClass}
      />
      <label className="mt-1 flex items-start gap-2 text-sm">
        <input type="checkbox" name="terms" required className="mt-1" />
        <span>
          Ich stimme den{" "}
          <a href="https://klatxt.de/agb" target="_blank" rel="noopener noreferrer" className="underline">
            Nutzungsbedingungen
          </a>{" "}
          zu und habe die{" "}
          <a href="https://klatxt.de/datenschutz" target="_blank" rel="noopener noreferrer" className="underline">
            Datenschutzerklärung
          </a>{" "}
          gelesen. Mir ist klar, dass ich mit einer KI chatte, deren Antworten Fehler enthalten können.
        </span>
      </label>
      <label className="flex items-start gap-2 text-sm">
        <input type="checkbox" name="age" required className="mt-1" />
        <span>Ich bin mindestens 16 Jahre alt.</span>
      </label>
      {error && <Alert>{error}</Alert>}
      <button type="submit" disabled={busy} className={buttonClass}>
        {busy ? "Konto wird angelegt …" : "Kostenlos registrieren"}
      </button>
    </form>
  );
}
