# TuAcademia (código)
Versión de TuVocalía para academias (baile, música, natación y deportes). Ver README.md y BLOC_DE_NOTAS.md.
No contiene la base de datos, fotos, sesiones, claves (app/config.php) ni la llave de firma de Android.

### Seguridad de los usuarios del panel (21 oct 2026)
Código en `app/perfiles.php` (`validar_perfil_cuenta`, `exigir_otro_admin_activo`), igual en TuAcademia y TuVocalía; lo usan
`crear_usuario_liga()` (`app/admin/comun.php`), **Usuarios** (`app/admin/usuarios.php`, el administrador de la cuenta y el súper) y
**Ligas → Editar → Usuarios** (`app/admin/ligas.php`, el súper).
- **Perfil**: tiene que estar en `perfiles_para()` del tipo de cuenta (liga o escuela), revisado en el servidor al **crear** y al
  **cambiar**. Si no, sale el error «El perfil elegido no es válido para esta cuenta» y no se crea ni se cambia nada. Antes un perfil
  inventado (o ninguno) se guardaba como **Administrador** en silencio. Las listas de perfiles del súper ahora muestran solo los de
  la cuenta de cada usuario.
- **Su propia cuenta** (se mantiene): nadie se cambia el perfil, se desactiva ni se elimina a sí mismo.
- **Siempre al menos 1 Administrador activo por liga o escuela**: al último no se le quita el perfil Administrador, no se desactiva
  ni se elimina (tampoco el súper). Un Administrador desactivado no cuenta.
- Prueba: `TA_PUERTO=8241 TA_SIM=8242 bash pruebas/v38/reiniciar.sh && TA_PUERTO=8241 python3 pruebas/usuarios/prueba_usuarios.py` → **43/43 en modo academia y en modo ligas** (con el código anterior fallan 26).

### Ayuda, Asistente IA y «Enviar por correo» (21 oct 2026)
Ver BLOC_DE_NOTAS §16. Código en `app/asistente_ia.php` (igual que en TuVocalía) con las librerías del Panel `app/tukan_ia.php` y
`app/tukan_correo.php` (copias sin cambios). Ayuda para todos (`admin.php?p=ayuda`), preguntas frecuentes del súper (`ayuda_faq`),
módulo «Asistente IA» (`asistente_ia`: incluido en el plan Completo; desde el 28 oct 2026, $5 al mes en el Básico, fuera de los 3 módulos a elegir; tope de IA $4 al mes por academia; en demo, $0,50 en total), `ia_uso` / `ia_tope` en el conector (revisión 4) y «Enviar por correo» en
«Demo lista». Configuración del VPS: `sudo bash /var/www/tuacademia/vps/configurar_ia_correo.sh` (escribe `data/tukan-ia.env` y
`data/tukan-correo.env`). Prueba: `TA_PUERTO=8441 TA_SIM=8462 bash pruebas/v38/reiniciar.sh && TA_PUERTO=8441 python3 pruebas/ia/prueba_ia.py`
(necesita `../tukan-central/tests`, o `TUKAN_CENTRAL_DIR`).


### App de Android para Google Play (13 nov 2026)
La app (repositorio `qfcorp/tukan-apps`, `apps/tuacademia`, paquete `com.tukansoftware.tuacademia`, firmada con la **llave de subida de
Tukán**) abre `https://tuacademia.tukanec.com/app.php?origen=play`. Código: `app/play.php` (`PLAY_PAQUETE`, `PLAY_HUELLA_SUBIDA`,
`play_huellas()`, `play_assetlinks()` y, al final, la cuenta del revisor), `public/assetlinks.php`, `vps/app_android.sh`,
`app/revisor_google.php` (y `app/demo_google.php`, el mismo programa con el nombre de la guía de tukan-apps).
- **Assetlinks**: `/.well-known/assetlinks.json` sale con la app solo si Google Play está encendido (`app/config.php` `'google_play' => true`).
  La huella de la llave de subida de Tukán (`39:0C:08:...:40:DC`) va siempre; la de «Firma de apps» de Google se agrega después de la
  primera subida (Súper → 📱 Google Play, o `vps/app_android.sh` con la huella). `vps/app_android.sh` enciende Google Play en
  `app/config.php` (sin tocar lo demás), pone el paquete, revisa la regla de nginx y prueba con curl; se puede repetir.
- **Cuenta del revisor**: `crear` arma la **Academia Ejemplo Tukán** aparte (dirección `academia-ejemplo-tukan`, origen `google_play`, datos
  inventados con la receta de la Academia Demo: 5 cursos, ~34 alumnos, asistencia, pensiones, niveles, recital, clases particulares),
  plan **Completo** activo por 1 año sin pagos a Tukán, usuario `revisor.google@tukanec.com` (administrador, sin doble verificación).
  La contraseña (`Demo-` + 6 números) sale **una sola vez**; `crear` otra vez rehace todo con clave nueva; `borrar` lo quita. Nunca toca
  otra academia: si el correo es de otra cuenta o la dirección es de otra academia, se niega. Solo por consola (por la web: 404).
- **Dentro de la app** (`en_app_play()`): el plan solo se paga con Google Play (Básico y Completo; sin disciplinas adicionales). No se ven
  el valor del software de la web («Su mensual», «Lo que paga hoy»), cotizaciones, «Solicitar este módulo», transferencia ni WhatsApp de
  ventas; la portada, pedir demo, planes y comparar llevan al inicio de la app. Las pensiones, matrículas y vestuario que los padres pagan
  a la academia sí se quedan (servicio presencial).

En el VPS del ERP (PuTTY), una línea a la vez:
```bash
cd $HOME/tuacademia && git pull && cd $HOME && sudo bash tuacademia/vps/vps/vps_2_codigo.sh && sudo bash /var/www/tuacademia/vps/app_android.sh
```
Debe terminar en `OK: la app de Android ya puede abrir https://tuacademia.tukanec.com ...`. Después, la cuenta del revisor (copiar la contraseña):
```bash
sudo docker exec -u www-data tuacademia-php php /var/www/tuacademia/app/revisor_google.php crear
```
Ver si existe / borrarla cuando ya no se necesite:
```bash
sudo docker exec -u www-data tuacademia-php php /var/www/tuacademia/app/revisor_google.php estado
sudo docker exec -u www-data tuacademia-php php /var/www/tuacademia/app/revisor_google.php borrar
```
Cuando Google dé la huella de «Firma de apps» (Play Console → Integridad de la app), Claude arma el comando
`sudo bash /var/www/tuacademia/vps/app_android.sh` seguido de esa huella (la agrega sin borrar la de Tukán).
Prueba: `bash pruebas/v38/reiniciar.sh && python3 pruebas/app_android/prueba_app_android.py` → **73/73**.

## App de iPhone: sin precios ni pagos (regla de Apple), se reconoce por TukanIOS (13 nov 2026)
`app/app_ios.php` (igual en TuVocalía). La app de iPhone abre `/app.php?origen=ios` (cookie `canal=ios`) y su User-Agent trae `TukanIOS`.
Ahí no se ve ningún precio del software ni nada para pagar, contratar, cotizar, mejorar o cancelar, ni dónde pagar: Mi plan neutro
(`html_mi_plan_ios()`), avisos sin valor ni WhatsApp de ventas, páginas de venta → `app.php`, manual y Ayuda sin los capítulos de Mi plan,
POST de pago/cotización/cancelación rechazados, `pagar.php`/`plux_pagar.php` de la suscripción y `play.php` cerrados. `en_app_tienda()` (Google
Play o iPhone) reemplaza a `en_app_play()` donde solo se escondía; el cobro de Google Play nunca va en el iPhone. `<html class="tukan-ios">`.
Lo que la academia cobra a sus alumnos sigue. Detalle en `BLOC_DE_NOTAS.md`. Viene con el código (`vps_2_codigo.sh` de siempre).
Prueba: `TA_PUERTO=8641 TA_SIM=8642 bash pruebas/v38/reiniciar.sh && TA_PUERTO=8641 python3 pruebas/app_iphone/prueba_app_iphone.py` → **58/58**.
(25 nov 2026, segunda parte, igual que TuVocalía #18 y más): en el iPhone el súper no ve ni abre Negocio, Ventas, Planes, Vendedores,
Disciplinas, Embudo, Ajustes, Cobros, Recomiende y gane ni Google Play (`PAGINAS_NEGOCIO_IOS`, `pagina_negocio_ios()`); no crea ni edita cuentas
(planes y precios); `ver_precios_software()` = no. Novedades, tickets «Pagos, plan o factura», bitácora, Parámetros, login, manual (nota de la demo,
PDF) y Ayuda IA sin nada del plan del software (`ios_filtrar_novedades()`, `ios_bitacora_oculta()`, `ios_limpiar_manual()`).
Prueba → **113/113** (revisión estricta de todas las pantallas del dueño y del súper, y la misma revisión en la web encuentra los precios).

## Avisos de Tukán (4 dic 2026)
Tukán Software manda avisos (novedad, promoción, recordatorio, urgente) desde **Tukán Central** (Más → Avisos). Aquí los ven **solo los administradores** de la academia, escuela o liga:
- **Ventana al entrar**: como máximo **una por día** por administrador. Los urgentes no se cierran hasta tocar «Entendido».
- **Campanita 🔔** en la barra de arriba, con el número de avisos sin leer, y una franja para los recordatorios.
- Si Central no responde, el programa sigue igual que siempre (la consulta la hace el JavaScript con tiempos cortos).
- No se muestra a profesores, delegados, árbitros, perfiles de solo consulta, cuentas demo, el superadministrador mirando una cuenta, ni dentro de la app de iPhone (regla 3.1.1 de Apple; se cambia en `avisos_tukan_admin()`).
- **Módulo `avisos_tukan`** («Avisos de Tukán»): sin precio, incluido en todos los planes (`modulos_incluidos_siempre()`), no se ofrece como módulo a la venta (`modulos_a_la_venta()`), se apaga por cuenta. No es el módulo `avisos` (Telegram a los padres).
- Archivos: `app/tukan_avisos.php` (pieza común sin cambios), `app/avisos_tukan.php` (conexión), `app/idiomas/avisos_tukan.php` (frases en en/fr/pt/it). `tukan_avisos_iniciar()` va en `public/admin.php` antes del CSRF; `tukan_avisos_html()` en `app/layout.php`.
- Datos: `data/avisos/` (fuera de `public/`, no va a git; `vps_1_preparar.sh` y `vps_2_codigo.sh` la crean). Conector: `data/tukan_central.env` (lo escribe `conectar_central.sh`).
- Probar: `php -l app/tukan_avisos.php`, `php app/tukan_avisos.php probar data/tukan_central.env`, `bash pruebas/avisos_tukan/prueba_avisos.sh` (levanta un Central de prueba y Chromium; 47 pruebas).
- **Servidor**: viene con el código; en un VPS ya instalado basta correr de nuevo `vps_2_codigo.sh` (crea `data/avisos`) y tener el conector de Central.
- Manual: sección «Avisos de Tukán» en el capítulo 15 del manual de academias, y en los manuales de ligas y escuelas (5 idiomas); PDF regenerado.

## Bienvenida de Tukán (11 dic 2026)
Cuando alguien crea una cuenta nueva (academia, escuela o liga, demo o prueba), el **administrador** ve una ventana «¡Bienvenido a TuAcademia! Estamos para ayudarte en tus primeros pasos» con un botón verde al WhatsApp de soporte de Tukán (098 366 2181, `wa.me/593983662181`) y el mensaje ya escrito. Sale sola una vez (se recuerda en el navegador) y después queda un botoncito «💬 ¿Ayuda?» abajo a la izquierda mientras la cuenta tenga **30 días o menos**.
- **Fecha de creación**: `ligas.creado` (no hizo falta migración).
- **Quién la ve**: solo el administrador (rol «liga», perfil administrador). No: otros perfiles, el superadministrador (ni mirando una cuenta), las demos del sistema ni la cuenta de ejemplo del revisor de Google. En la app de iPhone **sí** se muestra (es un contacto de soporte, no una compra).
- **Módulo `bienvenida_tukan`** («👋 Bienvenida de Tukán»): sin precio, en todos los planes (`modulos_incluidos_siempre()`, también en el Básico con lista «-»), no se ofrece a la venta, se apaga por cuenta como `avisos_tukan`. Las cuentas existentes lo tienen encendido solas (lo trae todo plan; sin migración).
- Archivos: `app/tukan_bienvenida.php` (pieza común sin cambios), `app/bienvenida_tukan.php` (conexión; idioma con `idioma_actual()`), `app/idiomas/bienvenida_tukan.php` (nombre y descripción del módulo). Se dibuja en `pie_admin()` (`app/layout.php`).
- Probar: `php -l app/tukan_bienvenida.php`, `php app/tukan_bienvenida.php probar` y `bash pruebas/v38/reiniciar.sh && TZ=America/Guayaquil php pruebas/bienvenida_tukan/prueba_bienvenida.php`.

## 🔗 Achicar enlaces (12 dic 2026)
Enlaces cortos con el acortador propio de Tukán (YOURLS: ir.tukansoftware.com, ec.qfproducciones.com, ir.qfcorp.pro) para WhatsApp, redes o un QR.
- **Pantalla**: Mi cuenta → 🔗 Achicar enlaces (`admin.php?p=acortador`, `app/admin/acortador.php`). GET = pantalla dentro del panel; POST = JSON con el token `csrf` (token malo, sin sesión o módulo apagado → JSON 401/403, `acortador_tukan_revisar_post()` antes de `csrf_verificar()`). Todos los perfiles de la cuenta la usan; los Ajustes, el administrador de la cuenta o el superadministrador.
- **Botón bajo las cajas de texto** y botones de WhatsApp achicados: `tukan_acortador_html()` en `pie_admin()` (`app/layout.php`).
- **Correos**: `enviar_correo()` (`app/v33.php`) achica los enlaces de los correos a una cuenta (`$liga_id`), salvo los que llevan contraseña, códigos, verificación o accesos (`acortador_tukan_correo_privado()`). Sin cuenta (correos al equipo) no se tocan. TuAcademia no manda WhatsApp por una API desde el servidor (solo enlaces wa.me que arma la pieza), así que no hay otro automático.
- **Módulo `acortador`** («🔗 Achicar enlaces»): sin precio, en todos los planes (`modulos_incluidos_siempre()`), se apaga por cuenta; con el módulo apagado no hay menú, ni pantalla (`modulo_de_pagina()`), ni botón, ni automático. Traducciones en `app/idiomas/acortador.php`.
- Archivos: `app/tukan_acortador.php` (pieza común de tukan-central, **sin cambios**), `app/acortador_tukan.php` (conexión). Las 2 tablas (`tukan_acortador_enlaces`, `tukan_acortador_ajustes`) las crea la pieza sola en la base SQLite.
- **Servidor (Docker)**: el contenedor `tuacademia-php` no ve `/etc/tukan-acortador.env`; la configuración va en `data/tukan-acortador.env` (640, www-data). Paso único después de `vps_2_codigo.sh`: `sudo bash /var/www/tuacademia/vps/conectar_acortador.sh` (copia `/etc/tukan-acortador.env` si ya existe en el VPS, si no pregunta dirección y token; prueba desde el contenedor con `docker exec -u www-data -e TUKAN_ACORTADOR_ENV=... tuacademia-php php app/tukan_acortador.php probar`). Otra forma: pasar `TUKAN_ACORTADOR_URL` y `TUKAN_ACORTADOR_TOKEN` al contenedor (`docker run -e ...`).
- Probar: `bash pruebas/v38/reiniciar.sh && TZ=America/Guayaquil php pruebas/acortador_tukan/prueba_acortador.php` (acortador de mentira `pruebas/acortador_tukan/acortador_falso.php`).
