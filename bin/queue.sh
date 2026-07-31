#!/usr/bin/env bash
# Wird minuetlich per mittwald-Cronjob aufgerufen und beendet sich selbst,
# sobald die Queue leer ist bzw. nach 55 Sekunden.
# mittwald uebergibt dem Interpreter nur einen Pfad ohne Argumente,
# deshalb dieser Wrapper.
set -euo pipefail
cd "$(dirname "$0")/.."
exec php artisan queue:work --stop-when-empty --max-time=55 --no-interaction
