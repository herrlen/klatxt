# SearXNG für die Websuche des ai-gateway (POST /v1/search): nur intern im Stack, ohne öffentliche
# Adresse. Fest eingestellt: JSON-Ausgabe, kein Limiter (einziger Client ist das Gateway), deutsch.
FROM searxng/searxng:2026.10.30-ffa88e3ba
COPY settings.yml /etc/searxng/settings.yml
