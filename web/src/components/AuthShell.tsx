import Link from "next/link";
import { Logo } from "./Logo";

/** Rahmen für Login, Registrierung und Passwort-Seiten. */
export function AuthShell({
  title,
  intro,
  children,
  legalLive = false,
}: {
  title: string;
  intro?: string;
  children: React.ReactNode;
  /** Link „KI & Sicherheit“ nur, wenn /sicherheit freigeschaltet ist */
  legalLive?: boolean;
}) {
  return (
    <main className="flex min-h-full flex-col items-center justify-center px-4 py-12">
      <div className="w-full max-w-sm">
        <div className="mb-8 flex flex-col items-center gap-3 text-center">
          <Link href="/login" aria-label="Klatxt">
            <Logo className="size-12" />
          </Link>
          <h1 className="text-2xl font-semibold">{title}</h1>
          {intro && <p className="text-sm text-muted">{intro}</p>}
        </div>
        {children}
        {legalLive && (
          <p className="mt-8 text-center text-xs text-muted">
            <Link href="/sicherheit" className="underline">
              KI &amp; Sicherheit
            </Link>
          </p>
        )}
      </div>
    </main>
  );
}

export const inputClass =
  "w-full rounded-xl border border-line bg-bubble px-4 py-3 text-base outline-none focus:border-brand";
export const buttonClass =
  "mt-2 w-full rounded-xl bg-brand px-4 py-3 font-semibold text-brand-fg disabled:opacity-60";

export function Alert({ kind = "warn", children }: { kind?: "warn" | "ok"; children: React.ReactNode }) {
  return (
    <p
      role={kind === "warn" ? "alert" : "status"}
      className={`rounded-lg px-3 py-2 text-sm ${kind === "warn" ? "bg-warn-soft text-warn" : "bg-brand-soft text-fg"}`}
    >
      {children}
    </p>
  );
}

/** POST an Better Auth – mit gelöstem Captcha (ALTCHA, selbst gehostet) im Header. */
export async function authPost(path: string, body: unknown): Promise<{ ok: boolean; status: number; code?: string }> {
  const { solveAltcha } = await import("@/lib/altcha-client");
  const token = await solveAltcha().catch(() => null);
  let res: Response;
  try {
    res = await fetch(`/api/auth${path}`, {
      method: "POST",
      headers: { "content-type": "application/json", ...(token ? { "x-captcha-response": token } : {}) },
      body: JSON.stringify(body),
    });
  } catch {
    // Ohne Netz bliebe der Knopf sonst für immer auf „… lädt“ stehen.
    return { ok: false, status: 0, code: "NETWORK" };
  }
  if (res.ok) return { ok: true, status: res.status };
  const data = (await res.json().catch(() => ({}))) as { code?: string };
  return { ok: false, status: res.status, code: data.code };
}
