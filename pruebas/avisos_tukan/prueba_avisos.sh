#!/bin/bash
# TuAcademia: Avisos de Tukán de punta a punta con un navegador de verdad (Chromium con Playwright) y un Panel Tukán Central DE PRUEBA
# (el de ../tukan-central con "php -S", sin internet). Comprueba la ventana al entrar (una por día), la campanita, la franja, el urgente, quién NO los ve
# (árbitro, perfil de solo consulta, súper, demo, sin sesión, app de iPhone), el módulo «avisos_tukan» apagado y el Panel caído.
# Uso:  TA_PUERTO=8341 bash pruebas/avisos_tukan/prueba_avisos.sh [carpeta de capturas]
# Variables: TUKAN_CENTRAL_DIR (carpeta de tukan-central; por defecto ../tukan-central). ¡Nunca en el servidor! (usa pruebas/v38/reiniciar.sh: borra data/).
set -u
P="$(cd "$(dirname "$0")" && pwd)"
REPO="$(cd "$P/../.." && pwd)"
CENTRAL="${TUKAN_CENTRAL_DIR:-$REPO/../tukan-central}"
[ -f "$CENTRAL/compartido/tukan_avisos.php" ] || { echo "No encuentro tukan-central en $CENTRAL (TUKAN_CENTRAL_DIR=...)"; exit 1; }
CENTRAL="$(cd "$CENTRAL" && pwd)"
PUERTO="${TA_PUERTO:-8341}"
TMP="$(mktemp -d)"
CAPTURAS="${1:-$TMP/capturas}"; mkdir -p "$CAPTURAS"
libre() { php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); $n = stream_socket_get_name($s, false); echo substr($n, strrpos($n, ":") + 1);'; }
PC="$(libre)"
PIDS=()
limpiar() { for p in "${PIDS[@]}"; do kill "$p" 2>/dev/null; done; pkill -f "php -S 127.0.0.1:$PUERTO" 2>/dev/null; pkill -f "simulador_google.php" 2>/dev/null; rm -rf "$TMP"; }
trap limpiar EXIT
esperar() { for _ in $(seq 1 60); do curl -s -o /dev/null "$1" && return 0; sleep 0.1; done; echo "No arrancó $1"; return 1; }

# --- TuAcademia: base nueva (súper, una liga y una escuela) y las cuentas extra de la prueba
TA_PUERTO="$PUERTO" TA_SIM="$(libre)" bash "$REPO/pruebas/v38/reiniciar.sh" > /dev/null || { echo "ERROR: no se pudo preparar la base"; exit 1; }
pkill -f "php -S 127.0.0.1:$PUERTO" 2>/dev/null; sleep 0.5   # el servidor se levanta de nuevo más abajo, con el conector al Panel de prueba
cd "$REPO"
php -r '
require "app/bootstrap.php";
$liga = (int)valor("SELECT id FROM ligas WHERE nombre = ?", ["Liga Prueba Play"]);
$esc = (int)valor("SELECT id FROM ligas WHERE nombre = ?", ["Escuela Prueba Play"]);
$h = fn($c) => password_hash($c, PASSWORD_DEFAULT);
// un usuario de la liga con el perfil «Solo consulta» y un árbitro: NO son administradores
q("INSERT INTO usuarios (nombre, email, clave, rol, liga_id, perfil) VALUES (?,?,?,?,?,?)", ["Carla Consulta", "consulta@prueba.com", $h("clave12345"), "liga", $liga, "consulta"]);
q("INSERT INTO usuarios (nombre, email, clave, rol, liga_id) VALUES (?,?,?,?,?)", ["Arturo Arbitro", "arbitro@prueba.com", $h("clave12345"), "arbitro", $liga]);
// una cuenta de demostración (es_demo): sus administradores no reciben avisos de Tukán
$demo = crear_liga_completa(["nombre"=>"Liga Demo Falsa","modalidad"=>"F7","admin_nombre"=>"Admin Demo","admin_email"=>"demo@prueba.com","admin_clave"=>"clave12345","tipo"=>"liga","vence"=>date("Y-m-d", strtotime("+90 days"))]);
$did = (int)valor("SELECT id FROM ligas WHERE nombre = ?", ["Liga Demo Falsa"]);
q("UPDATE ligas SET es_demo = 1 WHERE id = ?", [$did]);
echo $liga . "," . $esc;' > "$TMP/ids.txt" || { echo "ERROR preparando TuAcademia"; exit 1; }
N1="$(cut -d, -f1 "$TMP/ids.txt")"; N2="$(cut -d, -f2 "$TMP/ids.txt")"

# --- Panel Tukán Central de prueba: el programa «tuacademia» con sus dos cuentas y los avisos de siempre
export TUKAN_CENTRAL_DATOS="$TMP/central" TUKAN_CENTRAL_ENV=/no/existe TELEGRAM_BOT_TOKEN=
TUKAN_CENTRAL_KEY="$(php -r "echo bin2hex(random_bytes(32));")"; export TUKAN_CENTRAL_KEY
( cd "$CENTRAL" && php tests/avisos_preparar_central.php tuacademia "$N1,$N2" 1 ) > "$TMP/central.txt" || { echo "ERROR preparando el Panel de prueba"; cat "$TMP/central.txt"; exit 1; }
SECRETO="$(sed -n 1p "$TMP/central.txt")"
( cd "$CENTRAL" && TUKAN_CENTRAL_URL="http://127.0.0.1:$PC" exec php -S "127.0.0.1:$PC" -t public ) > "$TMP/central.log" 2>&1 & PIDS+=($!)
CENTRAL_PID=$!
esperar "http://127.0.0.1:$PC/" || exit 1

# --- TuAcademia con el conector al Panel de prueba (variables de entorno del servidor de pruebas)
( TUKAN_CENTRAL_ID=tuacademia TUKAN_CENTRAL_SECRET="$SECRETO" TUKAN_CENTRAL_URL="http://127.0.0.1:$PC" exec php -S "127.0.0.1:$PUERTO" -t public "$REPO/pruebas/router.php" ) > "$TMP/web.log" 2>&1 & PIDS+=($!)
esperar "http://127.0.0.1:$PUERTO/admin.php?p=login" || exit 1

echo "== php app/tukan_avisos.php probar"
printf 'TUKAN_CENTRAL_ID=tuacademia\nTUKAN_CENTRAL_SECRET=%s\nTUKAN_CENTRAL_URL=http://127.0.0.1:%s\n' "$SECRETO" "$PC" > "$TMP/prueba.env"
php app/tukan_avisos.php probar "$TMP/prueba.env" "$N1" | tail -3

BASE="http://127.0.0.1:$PUERTO" REPO="$REPO" N1="$N1" N2="$N2" AVISOS_DIR="$REPO/data/avisos" SALIDA="$CAPTURAS" CENTRAL_DB="$TMP/central/central.sqlite" CENTRAL_PID="$CENTRAL_PID" \
  python3 "$P/prueba_avisos.py"
RES=$?
if grep -qiE "fatal|warning|deprecated|notice" "$TMP/web.log"; then echo "AVISOS DE PHP:"; grep -hiE "fatal|warning|deprecated|notice" "$TMP/web.log" | sort | uniq -c | head; RES=1; else echo "Sin avisos de PHP."; fi
[ $RES -ne 0 ] && { echo "--- web.log"; tail -15 "$TMP/web.log"; echo "--- central.log"; tail -8 "$TMP/central.log"; }
exit $RES
