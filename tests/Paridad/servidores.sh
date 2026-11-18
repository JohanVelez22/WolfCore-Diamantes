#!/usr/bin/env bash
# Levanta (o detiene) los 4 servidores de la verificación de paridad, todos contra las bases _prueba:
#   8201 CodeIgniter Diamantes · 8202 Laravel Diamantes · 8211 CodeIgniter Dollar · 8212 Laravel Dollar
# Uso (Git Bash):  sh tests/Paridad/servidores.sh [iniciar|detener|estado]
# CodeIgniter corre desde su repositorio original SIN modificarlo (las variables de entorno ganan sobre su .env).
set -u
PHP="${PHP:-/c/Users/Zen-Pas/AppData/Local/Programs/FlyEnv-Data/app/php-8.3.36/php.exe}"
RAIZ="$(cd "$(dirname "$0")/../.." && pwd)"
LOGS="${TMPDIR:-${TEMP:-/tmp}}/wolfcore-paridad"
mkdir -p "$LOGS"
SERVER_PHP="../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"

responde() { curl -s -m 3 -o /dev/null -w '%{http_code}' "http://127.0.0.1:$1/" 2>/dev/null; }

iniciar_ci() { # puerto carpeta base
  [ "$(responde "$1")" != "000" ] && { echo "$1 ya responde"; return; }
  (cd "/c/Proyectos/$2" && DB_NAME="$3" APP_BASE_URL="http://127.0.0.1:$1/" INTEGRACIONES_EXTERNAS=0 \
    nohup "$PHP" -d extension=gd -S "127.0.0.1:$1" -t . tests/dev_router.php > "$LOGS/$1.log" 2>&1 &)
}
iniciar_laravel() { # puerto instancia base
  [ "$(responde "$1")" != "000" ] && { echo "$1 ya responde"; return; }
  (cd "$RAIZ/public" && WOLFCORE_INSTANCIA="$2" DB_DATABASE="$3" APP_URL="http://127.0.0.1:$1" CI_BASE_URL="http://127.0.0.1:$1/" \
    nohup "$PHP" -S "127.0.0.1:$1" "$SERVER_PHP" > "$LOGS/$1.log" 2>&1 &)
}

case "${1:-iniciar}" in
  iniciar)
    iniciar_ci 8201 "WolfCore Diamantes" wolfcore_diamantes_prueba
    iniciar_laravel 8202 diamantes wolfcore_diamantes_prueba
    iniciar_ci 8211 "WolfCore Dollar" wolfcore_dollar_prueba
    iniciar_laravel 8212 dollar wolfcore_dollar_prueba
    sleep 2 ;;
  detener)
    powershell -NoProfile -Command "Get-CimInstance Win32_Process | Where-Object { \$_.Name -eq 'php.exe' -and \$_.CommandLine -match '127\.0\.0\.1:82(0[12]|1[12])' } | ForEach-Object { Stop-Process -Id \$_.ProcessId -Force }"
    ;;
esac
for p in 8201 8202 8211 8212; do echo "$p: $(responde $p)"; done
