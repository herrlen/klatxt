"use client";

// Matomo (analytics.klatxt.de, gleiche Website-ID wie klatxt.de) – datensparsam:
// - nur nach Einwilligung (Banner, Cookie klatxt_statistik auf .klatxt.de); trotzdem ohne Matomo-Cookies
// - Besuche über die Subdomains hinweg erkennt Matomo über dieselbe Website-ID und `setDomains`
// - nie Chat-Inhalte: Titel und Adressen werden ersetzt („/c/:id“, „Unterhaltung“), Suchparameter
//   außer dem Bereich fallen weg. Unterhaltungs-Titel stammen aus den Nachrichten der Nutzer.
import { usePathname, useSearchParams } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { CONSENT_EVENT, readConsent, trackingRefused } from "@/lib/consent";
import { pageName, trackedPath } from "@/lib/matomo";

type Paq = unknown[][];
declare global {
  interface Window {
    _paq?: Paq;
  }
}

export function Matomo({ url, siteId }: { url: string; siteId: string }) {
  const pathname = usePathname();
  const search = useSearchParams();
  const started = useRef(false);
  const last = useRef<string | null>(null);
  const [allowed, setAllowed] = useState(false);

  // Erst zählen, wenn die Person der Statistik zugestimmt hat
  useEffect(() => {
    setAllowed(!trackingRefused() && readConsent() === "ja");
    const on = (e: Event) => setAllowed((e as CustomEvent<string>).detail === "ja");
    window.addEventListener(CONSENT_EVENT, on);
    return () => window.removeEventListener(CONSENT_EVENT, on);
  }, []);

  useEffect(() => {
    if (!allowed || started.current) return;
    started.current = true;
    const paq = (window._paq = window._paq || []);
    paq.push(["disableCookies"]);
    paq.push(["disableBrowserFeatureDetection"]);
    paq.push(["setDoNotTrack", true]);
    paq.push(["setDomains", ["*.klatxt.de"]]);
    // Kein enableLinkTracking: Links in Antworten und der Export-Link (mit der ID der Unterhaltung)
    // gingen sonst als „Outlink“ bzw. „Download“ an Matomo – das wären Chat-Inhalte.
    paq.push(["setTrackerUrl", `${url}matomo.php`]);
    paq.push(["setSiteId", siteId]);
    const s = document.createElement("script");
    s.async = true;
    s.src = `${url}matomo.js`;
    document.head.appendChild(s);
  }, [url, siteId, allowed]);

  // Jede Seite einmal zählen – auch Wechsel ohne Neuladen (App Router, pushState)
  const modus = search.get("modus");
  useEffect(() => {
    if (!allowed) return;
    const paq = (window._paq = window._paq || []);
    const path = trackedPath(pathname, modus);
    const full = `${window.location.origin}${path}`;
    if (full === last.current) return; // dieselbe Seite nicht doppelt zählen
    // Herkunft (Google, klatxt.de …) beim ersten Aufruf; danach die vorige – bereinigte – Adresse
    if (last.current) paq.push(["setReferrerUrl", last.current]);
    paq.push(["setCustomUrl", full]);
    last.current = full;
    paq.push(["setDocumentTitle", `${window.location.hostname} / ${pageName(pathname)}`]);
    paq.push(["trackPageView"]);
  }, [pathname, modus, allowed]);

  return null;
}
