# Setup (Sprint 0)

Auf dem Server (Ubuntu + Docker):

```bash
git clone https://github.com/danny-avila/LibreChat.git
cd LibreChat
git checkout <aktuelles-release-tag>   # feste Version, nicht main
cp .env.example .env
```

Dann aus diesem Ordner kopieren:
- `librechat.yaml`, `docker-compose.override.yml`, `Caddyfile` → in den LibreChat-Ordner
- Werte aus `env.ergaenzungen.txt` in die `.env` übernehmen, Secrets neu erzeugen

API-Key testen:
```bash
curl https://llm.aihosting.mittwald.de/v1/models -H "Authorization: Bearer $MITTWALD_API_KEY"
```

Starten:
```bash
docker compose up -d
```

Admin anlegen (Registrierung ist aus):
```bash
docker compose exec api npm run create-user
```

Guthaben eines Nutzers manuell erhöhen:
```bash
docker compose exec api npm run add-balance
```
