// Einwilligung in die Statistik (Matomo) – gemeinsam für klatxt.de und chat.klatxt.de: ein
// technisch notwendiges Cookie auf .klatxt.de (§ 25 Abs. 2 Nr. 2 TDDDG), 12 Monate.
// Gleiche Logik wie deploy/website/consent.js.
export const CONSENT_COOKIE = "klatxt_statistik";
export type Consent = "ja" | "nein" | null;
export const CONSENT_EVENT = "klatxt:einwilligung";
/** Banner erneut öffnen (Link „Statistik-Einstellungen“) */
export const CONSENT_OPEN_EVENT = "klatxt:einwilligung-oeffnen";

export function parseConsent(cookie: string): Consent {
  const m = new RegExp(`(?:^|;\\s*)${CONSENT_COOKIE}=(ja|nein)(?:;|$)`).exec(cookie);
  return (m?.[1] as Consent) ?? null;
}

/** Cookie-Zeile; auf klatxt.de-Hosts für alle Subdomains, lokal ohne Domain. */
export function consentCookie(value: "ja" | "nein", host: string, secure: boolean): string {
  const domain = /(^|\.)klatxt\.de$/.test(host) ? "; Domain=.klatxt.de" : "";
  return `${CONSENT_COOKIE}=${value}; Path=/; Max-Age=${60 * 60 * 24 * 365}; SameSite=Lax${domain}${secure ? "; Secure" : ""}`;
}

/** „Do Not Track“ oder Global Privacy Control gesetzt – dann nie zählen und nicht fragen. */
export function trackingRefused(): boolean {
  if (typeof navigator === "undefined") return true;
  return navigator.doNotTrack === "1" || Boolean((navigator as { globalPrivacyControl?: boolean }).globalPrivacyControl);
}

export function readConsent(): Consent {
  return typeof document === "undefined" ? null : parseConsent(document.cookie);
}

export function writeConsent(value: "ja" | "nein") {
  document.cookie = consentCookie(value, location.hostname, location.protocol === "https:");
  window.dispatchEvent(new CustomEvent(CONSENT_EVENT, { detail: value }));
}
