// Matomo (analytics.klatxt.de) – cookielos, gleiche Website wie chat.klatxt.de (ID 2).
// Als eigene Datei statt Inline-Skript, damit die CSP ohne 'unsafe-inline' auskommt.
var _paq = (window._paq = window._paq || []);
_paq.push(["disableCookies"]);
_paq.push(["setDoNotTrack", true]);
_paq.push(["setDomains", ["*.klatxt.de"]]);
_paq.push(["setDocumentTitle", location.hostname + " / " + document.title]);
_paq.push(["trackPageView"]);
_paq.push(["enableLinkTracking"]);
(function () {
  var u = "https://analytics.klatxt.de/";
  _paq.push(["setTrackerUrl", u + "matomo.php"]);
  _paq.push(["setSiteId", "2"]);
  var g = document.createElement("script");
  g.async = true;
  g.src = u + "matomo.js";
  document.head.appendChild(g);
})();
