#!/usr/bin/env python3
"""klatxt.de: setzt die Seiten aus _seiten/*.html mit gemeinsamem Kopf und Fuß zusammen.
Aufruf: python3 _build.py  → index.html, impressum.html, datenschutz.html, agb.html, sitemap.xml, robots.txt
im selben Ordner.
Preise und Kontingente: wie web/src/lib/billing/plans.ts – bei Änderungen dort hier mitziehen."""
import datetime, pathlib, re, subprocess

HERE = pathlib.Path(__file__).parent
LOGO = ('<svg viewBox="0 0 512 512" aria-hidden="true"><rect width="512" height="512" rx="112" fill="#1f5f4a"/>'
        '<path d="M136 112h240a40 40 0 0 1 40 40v168a40 40 0 0 1-40 40H222l-74 58v-58h-12a40 40 0 0 1-40-40V152a40 40 0 0 1 40-40z" fill="#fff"/>'
        '<g stroke="#1f5f4a" stroke-width="38" stroke-linecap="round" fill="none"><line x1="206" y1="172" x2="206" y2="300"/>'
        '<line x1="312" y1="172" x2="222" y2="238"/><line x1="240" y1="228" x2="316" y2="300"/></g></svg>')

HEAD = """<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{title}</title>
<meta name="description" content="{desc}">
{robots}<link rel="canonical" href="https://klatxt.de{path}">
<link rel="icon" href="/favicon-32x32.png" sizes="32x32">
<link rel="icon" href="/logo.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon-180x180.png">
<meta property="og:title" content="{title}">
<meta property="og:description" content="{desc}">
<meta property="og:url" content="https://klatxt.de{path}">
<meta property="og:locale" content="de_DE">
<link rel="stylesheet" href="/site.css">
<script src="/consent.js" defer></script>
</head>
<body>
<header class="top">
  <a class="logo" href="/">""" + LOGO + """Klatxt</a>
  <nav class="top">
    <a class="hide-sm" href="/#funktionen">Funktionen</a>
    <a class="hide-sm" href="/#tarife">Tarife</a>
    <a class="hide-sm" href="/#faq">Fragen</a>
    <a href="https://chat.klatxt.de/login">Anmelden</a>
    <a class="btn primary" href="https://chat.klatxt.de/registrieren">Kostenlos starten</a>
  </nav>
</header>
"""

FOOT = """<footer class="site">
  <div class="cols">
    <span>© 2026 Studio Luy UG (haftungsbeschränkt) · KI, betrieben in Deutschland</span>
    <nav>
      <a href="/impressum">Impressum</a>
      <a href="/datenschutz">Datenschutz</a>
      <a href="/agb">Nutzungsbedingungen</a>
      <a href="https://chat.klatxt.de/sicherheit">KI &amp; Sicherheit</a>
      <a href="https://chat.klatxt.de/tarife/kuendigen">Verträge hier kündigen</a>
      <a href="https://chat.klatxt.de/melden">Inhalt melden</a>
      <a href="#" data-consent-open>Statistik-Einstellungen</a>
      <a href="mailto:hello@klatxt.de">hello@klatxt.de</a>
    </nav>
  </div>
</footer>
</body>
</html>
"""

PAGES = {
    "impressum": ("/impressum", "Impressum – Klatxt", "Anbieterkennzeichnung von Klatxt (Studio Luy UG).", False),
    "datenschutz": ("/datenschutz", "Datenschutzerklärung – Klatxt", "Wie Klatxt mit deinen Daten umgeht.", False),
    "agb": ("/agb", "Nutzungsbedingungen – Klatxt", "Nutzungsbedingungen und Widerrufsbelehrung für Klatxt.", False),
}

for name, (path, title, desc, draft) in PAGES.items():
    body = (HERE / "_seiten" / f"{name}.html").read_text(encoding="utf-8")
    robots = '<meta name="robots" content="noindex">\n' if draft else ""
    html = HEAD.format(title=title, desc=desc, path=path, robots=robots) + body + FOOT
    (HERE / f"{name}.html").write_text(html, encoding="utf-8")
    print(f"{name}.html", len(html))

# Startseite (Gestaltung Len, 14.11.2026): eigenständige Seite mit eigenem Stil, wird unverändert übernommen
start = (HERE / "_seiten" / "start.html").read_text(encoding="utf-8")
(HERE / "index.html").write_text(start, encoding="utf-8")
print("index.html", len(start))


# robots.txt und sitemap.xml (Google Search Console). Seiten mit noindex (Entwurf) fehlen in der Sitemap;
# lastmod ist der letzte Commit der Quelldatei in _seiten/, ohne Git das heutige Datum.
def lastmod(name):
    try:
        out = subprocess.run(["git", "log", "-1", "--format=%cs", "--", f"_seiten/{name}.html"],
                             cwd=HERE, capture_output=True, text=True, check=True).stdout.strip()
    except (OSError, subprocess.CalledProcessError):
        out = ""
    return out or datetime.date.today().isoformat()


urls = [("/", lastmod("start"))] + [(p, lastmod(n)) for n, (p, _, _, draft) in PAGES.items() if not draft]
sitemap = ('<?xml version="1.0" encoding="UTF-8"?>\n'
           '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n'
           + "".join(f"  <url><loc>https://klatxt.de{p}</loc><lastmod>{d}</lastmod></url>\n" for p, d in urls)
           + "</urlset>\n")
(HERE / "sitemap.xml").write_text(sitemap, encoding="utf-8")
(HERE / "robots.txt").write_text(
    "User-agent: *\nAllow: /\n\nSitemap: https://klatxt.de/sitemap.xml\n", encoding="utf-8")
print("sitemap.xml", len(urls), "Seiten; robots.txt")
