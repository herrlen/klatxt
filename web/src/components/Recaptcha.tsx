"use client";

import Script from "next/script";

type Grecaptcha = {
  ready: (cb: () => void) => void;
  execute: (siteKey: string, opts: { action: string }) => Promise<string>;
};

declare global {
  interface Window {
    grecaptcha?: Grecaptcha;
    __klatxtRecaptchaKey?: string;
  }
}

/**
 * Lädt Google reCAPTCHA v3 (unsichtbar) – nur auf den Anmelde-Seiten und nur mit Site-Key.
 * Google verlangt bei ausgeblendetem Badge den Hinweis unten.
 */
export function Recaptcha({ siteKey }: { siteKey: string | null }) {
  if (!siteKey) return null;
  if (typeof window !== "undefined") window.__klatxtRecaptchaKey = siteKey;
  return (
    <>
      <Script
        src={`https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(siteKey)}`}
        strategy="afterInteractive"
        onLoad={() => {
          window.__klatxtRecaptchaKey = siteKey;
        }}
      />
      <style>{".grecaptcha-badge{visibility:hidden}"}</style>
      <p className="mt-6 text-center text-xs text-muted">
        Geschützt durch reCAPTCHA. Es gelten die{" "}
        <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer" className="underline">
          Datenschutzerklärung
        </a>{" "}
        und{" "}
        <a href="https://policies.google.com/terms" target="_blank" rel="noopener noreferrer" className="underline">
          Nutzungsbedingungen
        </a>{" "}
        von Google.
      </p>
    </>
  );
}

/** Token für eine Aktion – oder null, wenn kein Captcha aktiv ist. */
export async function captchaToken(action: string): Promise<string | null> {
  const key = window.__klatxtRecaptchaKey;
  const g = window.grecaptcha;
  if (!key || !g) return null;
  await new Promise<void>((resolve) => g.ready(resolve));
  return g.execute(key, { action });
}
