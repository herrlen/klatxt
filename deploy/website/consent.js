// klatxt.de: Einwilligung in die Statistik (Matomo, cookielos). Gemeinsames Cookie mit
// chat.klatxt.de (klatxt_statistik auf .klatxt.de, 12 Monate) – Logik wie web/src/lib/consent.ts.
// Eigene Datei statt Inline-Skript, damit die CSP ohne 'unsafe-inline' für Skripte auskommt.
(function () {
  var NAME = "klatxt_statistik";
  // „Do Not Track“ oder Global Privacy Control: weder Hinweis noch Erfassung.
  if (navigator.doNotTrack === "1" || navigator.globalPrivacyControl) return;
  function read() {
    var m = new RegExp("(?:^|;\\s*)" + NAME + "=(ja|nein)(?:;|$)").exec(document.cookie);
    return m ? m[1] : null;
  }
  function write(v) {
    var domain = /(^|\.)klatxt\.de$/.test(location.hostname) ? "; Domain=.klatxt.de" : "";
    var secure = location.protocol === "https:" ? "; Secure" : "";
    document.cookie = NAME + "=" + v + "; Path=/; Max-Age=31536000; SameSite=Lax" + domain + secure;
  }
  var loaded = false;
  function track() {
    if (loaded) return;
    loaded = true;
    var _paq = (window._paq = window._paq || []);
    _paq.push(["disableCookies"]);
    _paq.push(["disableBrowserFeatureDetection"]);
    _paq.push(["setDoNotTrack", true]);
    _paq.push(["setDomains", ["*.klatxt.de"]]);
    _paq.push(["setDocumentTitle", location.hostname + " / " + document.title]);
    _paq.push(["trackPageView"]);
    _paq.push(["enableLinkTracking"]);
    var u = "https://analytics.klatxt.de/";
    _paq.push(["setTrackerUrl", u + "matomo.php"]);
    _paq.push(["setSiteId", "2"]);
    var g = document.createElement("script");
    g.async = true;
    g.src = u + "matomo.js";
    document.head.appendChild(g);
  }
  var box = null;
  function hide() {
    if (box) box.remove();
    box = null;
  }
  function show() {
    if (box) return;
    box = document.createElement("div");
    box.className = "consent";
    box.setAttribute("role", "dialog");
    box.setAttribute("aria-labelledby", "consent-title");
    box.innerHTML =
      '<p class="consent-title" id="consent-title">Statistik erlauben?</p>' +
      "<p>Wir zählen Seitenaufrufe mit Matomo auf unserem eigenen Server in Deutschland – ohne Werbung, ohne Weitergabe. Du kannst das jederzeit unter " +
      '„Statistik-Einstellungen“ ändern. <a href="/datenschutz#statistik">Datenschutz</a></p>' +
      '<div class="consent-btns"><button type="button" data-v="nein">Ablehnen</button><button type="button" data-v="ja">Erlauben</button></div>';
    box.addEventListener("click", function (e) {
      var v = e.target && e.target.getAttribute && e.target.getAttribute("data-v");
      if (!v) return;
      write(v);
      hide();
      if (v === "ja") track();
    });
    document.body.appendChild(box);
  }
  function init() {
    var c = read();
    if (c === "ja") track();
    else if (c === null) show();
    var links = document.querySelectorAll("[data-consent-open]");
    for (var i = 0; i < links.length; i++)
      links[i].addEventListener("click", function (e) {
        e.preventDefault();
        show();
      });
  }
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();
