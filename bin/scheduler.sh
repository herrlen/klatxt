#!/usr/bin/env bash
# Wird minuetlich per mittwald-Cronjob aufgerufen.
# mittwald uebergibt dem Interpreter nur einen Pfad ohne Argumente,
# deshalb dieser Wrapper.
set -euo pipefail
cd "$(dirname "$0")/.."
exec php artisan schedule:run --no-interaction
