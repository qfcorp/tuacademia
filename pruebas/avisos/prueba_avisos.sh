#!/usr/bin/env bash
# =====================================================================
#  PRUEBA de los Avisos de Tukán (app/tukan_avisos.php + app/avisos_tukan.php): el administrador de la academia ve la ventana y la
#  campanita; otros perfiles, el súper usuario, sin sesión y la app de las tiendas no; Panel caído: la página abre normal; apagado: nada.
#  Trabaja en una COPIA temporal del programa (base SQLite propia) y levanta un Panel de mentira (panel_simulado.php) y 3 copias del sitio.
#  Uso:  bash pruebas/avisos/prueba_avisos.sh        (puertos: PUERTO_AVISOS, por defecto 8390 + 0..3)
# =====================================================================
set -u
REPO="$(cd "$(dirname "$0")/../.." && pwd)"
P=${PUERTO_AVISOS:-8390}
TMP="$(mktemp -d)"; COPIA="$TMP/prog"
OK=0; FALLAS=0
check() { if [ "$2" == "$3" ]; then OK=$((OK+1)); echo "  OK    $1"; else FALLAS=$((FALLAS+1)); echo "  FALLA $1 — esperado [$2], salió [$3]"; fi; }
contiene() { if grep -q -- "$3" "$2"; then OK=$((OK+1)); echo "  OK    $1"; else FALLAS=$((FALLAS+1)); echo "  FALLA $1 — no aparece [$3]"; fi; }
no_contiene() { if grep -q -- "$3" "$2"; then FALLAS=$((FALLAS+1)); echo "  FALLA $1 — aparece [$3]"; else OK=$((OK+1)); echo "  OK    $1"; fi; }
PIDS=(); limpiar() { for p in "${PIDS[@]}"; do kill "$p" 2>/dev/null; done; rm -rf "$TMP"; }; trap limpiar EXIT
mkdir -p "$COPIA" "$TMP/estado" "$TMP/t1" "$TMP/t2" "$TMP/t3"
(cd "$REPO" && tar --exclude=.git --exclude=data --exclude=public/uploads --exclude=android -cf - .) | (cd "$COPIA" && tar xf -)
mkdir -p "$COPIA/data"; rm -f "$COPIA/app/config.php"
SECRETO=$(printf 'ab%.0s' $(seq 32))
php_copia() { (cd "$COPIA" && php -r 'require "app/bootstrap.php"; '"$1"); }
php_copia '
$r = crear_liga_completa(["nombre" => "Academia de Avisos", "admin_nombre" => "Ana Admin", "admin_email" => "ana@avisos.test", "admin_clave" => "claveSegura1", "telefono" => "0999999999", "modalidad" => "F7"]);
q("INSERT INTO usuarios (nombre, email, clave, rol, liga_id, perfil) VALUES (?,?,?,?,?,?)", ["Pedro Asistente", "pedro@avisos.test", password_hash("claveSegura1", PASSWORD_DEFAULT), "liga", $r["liga_id"], "asistente"]);
q("INSERT INTO usuarios (nombre, email, clave, rol) VALUES (?,?,?,?)", ["Super Prueba", "super@avisos.test", password_hash("claveSegura1", PASSWORD_DEFAULT), "super"]);' > /dev/null
AV_SECRETO=$SECRETO AV_ESTADO="$TMP/estado" php -S "127.0.0.1:$P" "$REPO/pruebas/avisos/panel_simulado.php" > /dev/null 2>&1 & PIDS+=($!)
sitio() { # puerto url-del-panel carpeta-temporal [apagado]
  (cd "$COPIA/public" && TUKAN_CENTRAL_ID=academia-avisos TUKAN_CENTRAL_SECRET=$SECRETO TUKAN_CENTRAL_URL=$2 TUKAN_AVISOS=${4:-1} TMPDIR=$3 \
    exec php -d log_errors=1 -d error_log="$TMP/php.log" -d error_reporting=E_ALL -S "127.0.0.1:$1" > "$TMP/servidor_$1.log" 2>&1) & PIDS+=($!)
}
sitio $((P+1)) "http://127.0.0.1:$P" "$TMP/t1"; sitio $((P+2)) "http://127.0.0.1:1" "$TMP/t2"; sitio $((P+3)) "http://127.0.0.1:$P" "$TMP/t3" 0
for q in $((P+1)) $((P+2)) $((P+3)); do for _ in $(seq 1 80); do curl -s -o /dev/null "http://127.0.0.1:$q/admin.php?p=login" && break; sleep 0.1; done; done
entrar() { # url correo jar
  rm -f "$3"; curl -s -c "$3" -b "$3" -o "$TMP/l.html" "$1/admin.php?p=login"
  local t; t=$(grep -o 'name="csrf" value="[^"]*"' "$TMP/l.html" | head -1 | sed 's/.*value="//;s/"$//')
  curl -s -c "$3" -b "$3" -o /dev/null -w '%{http_code}' --data-urlencode "csrf=$t" --data-urlencode "email=$2" --data-urlencode "clave=claveSegura1" "$1/admin.php?p=login"
}
pag() { curl -s -b "$2" -c "$2" -o "$TMP/pag.html" -w '%{http_code}' "$1"; }

echo "1. El administrador ve la ventana y la campanita"
U="http://127.0.0.1:$((P+1))"; J="$TMP/jar_admin"
check "Entra al panel (redirige)" "302" "$(entrar "$U" ana@avisos.test "$J")"
check "El inicio abre" "200" "$(pag "$U/admin.php" "$J")"
contiene "Ventana al centro" "$TMP/pag.html" 'id="tka-ventana"'
contiene "...con el título del aviso" "$TMP/pag.html" 'Aviso de prueba Tukán'
contiene "...el texto escapado (no se ejecuta)" "$TMP/pag.html" '&lt;b&gt;prueba&lt;/b&gt;'
contiene "Campanita en la barra de arriba" "$TMP/pag.html" 'class="tka-campana"'
contiene "...con 1 sin leer" "$TMP/pag.html" 'class="tka-num">1<'
LID=$(php_copia 'echo valor("SELECT liga_id FROM usuarios WHERE email = ?", ["ana@avisos.test"]);')
contiene "El Panel recibió el cliente (id de la academia)" "$TMP/estado/pedidos.log" "\"cliente\":\"$LID\""
F=$(grep -o '"f":"[0-9a-f]*"' "$TMP/pag.html" | head -1 | sed 's/"f":"//;s/"//')
r=$(curl -s -b "$J" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' --data "{\"aviso\":7,\"tipo\":\"cerrado\",\"f\":\"$F\"}" "$U/admin.php?tukan_avisos=evento")
check "Clic «Entendido» llega al programa (200, aunque no lleva el token de formulario)" "200" "$r"
contiene "...y se manda al Panel" "$TMP/estado/eventos.log" '"tipo":"cerrado"'
r=$(curl -s -b "$J" -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' --data '{"aviso":7,"tipo":"cerrado","f":"mala"}' "$U/admin.php?tukan_avisos=evento")
check "Clic con clave mala: 403" "403" "$r"
r=$(curl -s -H 'Content-Type: application/json' -o /dev/null -w '%{http_code}' --data "{\"aviso\":7,\"tipo\":\"cerrado\",\"f\":\"$F\"}" "$U/admin.php?tukan_avisos=evento")
check "Clic sin sesión: 403" "403" "$r"
check "Otra pantalla del panel (Mi plan) también la lleva" "200" "$(pag "$U/admin.php?p=mi_plan" "$J")"
contiene "...con la campanita" "$TMP/pag.html" 'class="tka-campana"'

echo "2. Otros perfiles, el súper usuario, sin sesión y la app de iPhone: nada"
JP="$TMP/jar_asistente"; entrar "$U" pedro@avisos.test "$JP" > /dev/null
check "El asistente entra" "200" "$(pag "$U/admin.php" "$JP")"
no_contiene "Asistente: sin ventana" "$TMP/pag.html" 'id="tka-ventana"'
no_contiene "Asistente: sin campanita" "$TMP/pag.html" 'tka-campana'
JS="$TMP/jar_super"; entrar "$U" super@avisos.test "$JS" > /dev/null
check "El súper usuario entra" "200" "$(pag "$U/admin.php" "$JS")"
no_contiene "Súper usuario: sin ventana" "$TMP/pag.html" 'id="tka-ventana"'
no_contiene "Súper usuario: sin campanita" "$TMP/pag.html" 'tka-campana'
check "Sin sesión (login) abre" "200" "$(curl -s -o "$TMP/pag.html" -w '%{http_code}' "$U/admin.php?p=login")"
no_contiene "Sin sesión: sin ventana" "$TMP/pag.html" 'id="tka-ventana"'
curl -s -b "$J" -c "$J" -o /dev/null -H 'User-Agent: TukanIOS' "$U/admin.php"
check "App de iPhone abre" "200" "$(curl -s -b "$J" -H 'User-Agent: TukanIOS' -o "$TMP/pag.html" -w '%{http_code}' "$U/admin.php")"
no_contiene "App de iPhone: sin ventana" "$TMP/pag.html" 'id="tka-ventana"'
no_contiene "App de iPhone: sin campanita" "$TMP/pag.html" 'tka-campana'

echo "3. Panel caído: la página abre normal"
U2="http://127.0.0.1:$((P+2))"; J2="$TMP/jar_caido"; entrar "$U2" ana@avisos.test "$J2" > /dev/null
T0=$(date +%s)
check "El inicio abre" "200" "$(pag "$U2/admin.php" "$J2")"
contiene "...con el contenido normal" "$TMP/pag.html" 'tk-contenido'
no_contiene "...sin ventana (no hay copia)" "$TMP/pag.html" 'id="tka-ventana"'
check "...y sin demorarse (menos de 8 s)" "1" "$([ $(( $(date +%s) - T0 )) -lt 8 ] && echo 1 || echo 0)"

echo "4. Apagado en el servidor (TUKAN_AVISOS=0)"
U3="http://127.0.0.1:$((P+3))"; J3="$TMP/jar_apagado"; entrar "$U3" ana@avisos.test "$J3" > /dev/null
check "El inicio abre" "200" "$(pag "$U3/admin.php" "$J3")"
no_contiene "Sin ventana" "$TMP/pag.html" 'id="tka-ventana"'
no_contiene "Sin campanita" "$TMP/pag.html" 'tka-campana'

echo "5. Sin errores de PHP"
check "Ni avisos ni errores en los sitios de prueba" "0" "$(cat "$TMP"/servidor_*.log "$TMP/php.log" 2>/dev/null | grep -ciE 'fatal|warning|deprecated|notice')"

echo; echo "Avisos de Tukán — correctas: $OK  ·  Fallas: $FALLAS"
[ "$FALLAS" -eq 0 ]
