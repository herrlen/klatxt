"use client";

// Matomo (analytics.klatxt.de, gleiche Website-ID wie klatxt.de) – datensparsam:
// - ohne Cookies (keine Einwilligung nötig, § 25 TDDDG); Besuche über die Subdomains hinweg erkennt
//   Matomo über dieselbe Website-ID und `setDomains`
// - nie Chat-Inhalte: Titel und Adressen werden ersetzt („/c/:id“, „Unterhaltung“), Suchparameter
//   außer dem Bereich fallen weg. Unterhaltungs-Titel stammen aus den Nachrichten der Nutzer.
import { usePathname, useSearchParams } from "next/navigation";
import { useEffect, useRef } from "react";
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

  useEffect(() => {
    if (started.current) return;
    started.current = true;
    const paq = (window._paq = window._paq || []);
    paq.push(["disableCookies"]);
    paq.push(["setDoNotTrack", true]);
    paq.push(["setDomains", ["*.klatxt.de"]]);
    paq.push(["enableLinkTracking"]);
    paq.push(["setTrackerUrl", `${url}matomo.php`]);
    paq.push(["setSiteId", siteId]);
    const s = document.createElement("script");
    s.async = true;
    s.src = `${url}matomo.js`;
    document.head.appendChild(s);
  }, [url, siteId]);

  // Jede Seite einmal zählen – auch Wechsel ohne Neuladen (App Router, pushState)
  const modus = search.get("modus");
  useEffect(() => {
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
  }, [pathname, modus]);

  return null;
}
