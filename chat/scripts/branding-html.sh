#!/usr/bin/env bash
# Erzeugt branding/index.html (+ .gz, .br) aus dem LibreChat-Image mit Klatxt-Titel und -Beschreibung.
# Nach jedem LibreChat-Update neu ausführen – index.html verweist auf versionsabhängige Bundles.
set -euo pipefail
cd "$(dirname "$0")/.."
IMAGE="$(grep -m1 -o 'registry.librechat.ai/librechat-ai/librechat:[^ ]*' docker-compose.yml)"
docker run --rm --user "$(id -u):$(id -g)" -v "$PWD/branding:/out" --entrypoint node "$IMAGE" -e '
const fs = require("fs"), zlib = require("zlib");
let html = fs.readFileSync("/app/client/dist/index.html", "utf8");
const before = html;
html = html.replace(/<title>[^<]*<\/title>/, "<title>Klatxt – KI, betrieben in Deutschland</title>")
           .replace(/(<meta name="description" content=")[^"]*(")/, "$1Klatxt – KI-Chat aus deutschen Rechenzentren.$2")
           .replace(/<html lang="[^"]*"/, "<html lang=\"de\"");
if (html === before) { console.error("Nichts ersetzt – hat sich index.html geändert?"); process.exit(1); }
fs.writeFileSync("/out/index.html", html);
fs.writeFileSync("/out/index.html.gz", zlib.gzipSync(html, { level: 9 }));
fs.writeFileSync("/out/index.html.br", zlib.brotliCompressSync(html));
console.log("branding/index.html erzeugt aus", process.env.npm_package_version || "Image");
'
