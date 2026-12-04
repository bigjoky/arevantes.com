#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

# Puerto 8000 es la única entrada; 5173 solo sirve recursos de Vite.
if lsof -nP -iTCP:8000 -sTCP:LISTEN >/dev/null 2>&1; then
    pid=$(lsof -tiTCP:8000 -sTCP:LISTEN | head -n 1)
    directory=$(lsof -a -p "$pid" -d cwd -Fn 2>/dev/null | sed -n 's/^n//p' | head -n 1)
    echo "Ya hay una instancia en http://localhost:8000 (proceso $pid, directorio ${directory:-desconocido}). Reutilízala e integra allí los cambios antes de probarlos." >&2
    exit 1
fi
if lsof -nP -iTCP:5173 -sTCP:LISTEN >/dev/null 2>&1; then
    echo 'El puerto auxiliar 5173 está ocupado. Revisa el proceso existente; no abras otro puerto.' >&2
    exit 1
fi
if [[ ! -f .env || ! -x node_modules/.bin/concurrently || ! -f vendor/autoload.php ]]; then
    echo 'Faltan .env o dependencias. Prepara esta copia y comprueba que su base de datos es local antes de arrancar.' >&2
    exit 1
fi

# La revisión aislada no ejecuta colas ni tareas programadas.
if [[ ${AREVANTES_PREVIEW_ONLY:-0} == 1 ]]; then
    exec node_modules/.bin/concurrently --kill-others --names=app,vite \
        'php artisan serve --host=localhost --port=8000 --tries=1' \
        'npm run dev -- --host localhost --port 5173 --strictPort'
fi

exec node_modules/.bin/concurrently --kill-others --names=app,queue,logs,vite,scheduler \
    'php artisan serve --host=localhost --port=8000 --tries=1' \
    'php artisan queue:listen --tries=1 --timeout=0' \
    'php artisan pail --timeout=0' \
    'npm run dev -- --host localhost --port 5173 --strictPort' \
    'php artisan schedule:work'
