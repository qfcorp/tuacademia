#!/bin/bash
# =====================================================================
#  TuAcademia - CONECTAR CON EL ACORTADOR PROPIO (ir.tukansoftware.com / ec.qfproducciones.com / ir.qfcorp.pro) para «🔗 Achicar enlaces»
#  El contenedor de PHP (Docker) solo ve /var/www/... : NO ve /etc/tukan-acortador.env.
#  Por eso la configuracion se guarda en DATOS/tukan-acortador.env (carpeta data/, no va a GitHub); el programa la lee sola
#  (app/acortador_tukan.php). Se puede repetir (por ejemplo, para cambiar el token).
#
#  Uso (en el VPS):
#    sudo bash /var/www/tuacademia/vps/conectar_acortador.sh            copia /etc/tukan-acortador.env si existe (lo deja
#                                                                       tukan-central/deploy/conectar_acortador.sh); si no, pregunta
#                                                                       la direccion y el token (el token no se ve al escribir)
#    sudo bash /var/www/tuacademia/vps/conectar_acortador.sh --preguntar   pregunta aunque exista /etc/tukan-acortador.env
#    sudo bash /var/www/tuacademia/vps/conectar_acortador.sh --probar      solo prueba la conexion desde el contenedor
#    sudo bash /var/www/tuacademia/vps/conectar_acortador.sh --quitar      borra el archivo (todo sigue con los enlaces largos)
#  Otra forma (sin archivo): pasar al contenedor las variables TUKAN_ACORTADOR_URL y TUKAN_ACORTADOR_TOKEN (docker run -e ...).
#  Variables para pruebas: TC_DESTINO, TC_CONTENEDOR (vacio = sin Docker), TC_SIN_ROOT=1, TC_USUARIO_WEB, AC_ORIGEN, AC_URL, AC_TOKEN.
# =====================================================================
DESTINO="${TC_DESTINO:-/var/www/tuacademia}"
CONTENEDOR="${TC_CONTENEDOR-tuacademia-php}"
USUARIO_WEB="${TC_USUARIO_WEB:-www-data}"
ORIGEN="${AC_ORIGEN:-/etc/tukan-acortador.env}"
ENV="$DESTINO/data/tukan-acortador.env"
verde()    { echo -e "\e[32m$1\e[0m"; }
rojo()     { echo -e "\e[31m$1\e[0m"; }

if [ "${TC_SIN_ROOT:-0}" != "1" ] && [ "$(id -u)" != "0" ]; then rojo "ERROR: ejecute con sudo:  sudo bash $0"; exit 1; fi
[ -d "$DESTINO/data" ] && [ -f "$DESTINO/app/tukan_acortador.php" ] || { rojo "ERROR: esta version de TuAcademia no tiene «Achicar enlaces» (falta app/tukan_acortador.php). Primero actualice con vps_2_codigo.sh."; exit 1; }
leer() { [ -f "$2" ] && grep -E "^$1=" "$2" | tail -n1 | cut -d= -f2- | tr -d '\r"'"'"; }
limpio() { printf '%s' "$1" | tr -d ' \r\n\t'; }

probar() {
  # La prueba corre DENTRO del contenedor, como www-data, con el archivo que ve el programa
  if [ -n "$CONTENEDOR" ]; then
    docker exec -u "$USUARIO_WEB" -e TUKAN_ACORTADOR_ENV="$ENV" "$CONTENEDOR" php "$DESTINO/app/tukan_acortador.php" probar
  else
    TUKAN_ACORTADOR_ENV="$ENV" php "$DESTINO/app/tukan_acortador.php" probar
  fi
}

case "${1:-}" in
  --probar) probar; exit $? ;;
  --quitar) rm -f "$ENV"; verde "Listo: se borro $ENV (todo sigue con los enlaces largos)."; exit 0 ;;
esac

U="$(limpio "${AC_URL:-}")"; T="$(limpio "${AC_TOKEN:-}")"
if [ -z "$U$T" ] && [ "${1:-}" != "--preguntar" ] && [ -f "$ORIGEN" ]; then
  U="$(limpio "$(leer TUKAN_ACORTADOR_URL "$ORIGEN")")"; T="$(limpio "$(leer TUKAN_ACORTADOR_TOKEN "$ORIGEN")")"
  [ -n "$U" ] && [ -n "$T" ] && echo "Uso los datos de $ORIGEN"
fi
if [ -z "$U" ]; then
  A="$(leer TUKAN_ACORTADOR_URL "$ENV")"
  printf 'Direccion del acortador [%s]: ' "${A:-https://ir.tukansoftware.com}"
  read -r U < /dev/tty; U="$(limpio "$U")"; U="${U:-${A:-https://ir.tukansoftware.com}}"
fi
U="${U%/}"
echo "$U" | grep -qE '^(https://[A-Za-z0-9.-]+|http://(127\.0\.0\.1|localhost))(:[0-9]{1,5})?$' || { rojo "ERROR: la direccion debe ser como https://ir.tukansoftware.com. No se cambio nada."; exit 1; }
if [ -z "$T" ]; then
  YA=""; [ -n "$(leer TUKAN_ACORTADOR_TOKEN "$ENV")" ] && YA=" (Enter = dejar el que ya esta)"
  printf 'Token del acortador (YOURLS: Herramientas -> Su token de firma secreto; no se ve al escribir)%s: ' "$YA"
  stty -echo 2>/dev/null; read -r T < /dev/tty; stty echo 2>/dev/null; echo
  T="$(limpio "$T")"; [ -z "$T" ] && T="$(leer TUKAN_ACORTADOR_TOKEN "$ENV")"
fi
echo "$T" | grep -qE '^[A-Za-z0-9]{8,64}$' || { rojo "ERROR: el token son solo letras y numeros (8 a 64). No se cambio nada."; exit 1; }

tmp="$ENV.nuevo.$$"; umask 027
{ echo "# Acortador propio para «Achicar enlaces» (lo escribe vps/conectar_acortador.sh). NO compartir: tiene el token."
  echo "TUKAN_ACORTADOR_URL=$U"; echo "TUKAN_ACORTADOR_TOKEN=$T"; } > "$tmp" || { rojo "ERROR: no se pudo escribir $ENV"; rm -f "$tmp"; exit 1; }
unset T
[ "${TC_SIN_ROOT:-0}" != "1" ] && chown "$USUARIO_WEB:$USUARIO_WEB" "$tmp" 2>/dev/null
chmod 640 "$tmp"; mv -f "$tmp" "$ENV" || { rojo "ERROR: no se pudo guardar $ENV"; exit 1; }
verde "Guardado en $ENV"

probar || { rojo "ERROR: el acortador no acepta la conexion (revise la direccion y el token)."; exit 1; }
verde "LISTO: menu Mi cuenta -> 🔗 Achicar enlaces. Los ajustes los cambia el administrador de cada cuenta en esa misma pantalla."
