#!/usr/bin/env python3
"""
(7 dic 2026) ELIMINAR MI CUENTA (Apple 5.1.1(v)): admin.php?p=eliminar_cuenta, en la web Y en la app de iPhone (User-Agent «TukanIOS»).
Cubre: (a) la página abre con y sin TukanIOS y el enlace sale en Mi cuenta (iPhone); (b) contraseña mala o sin ELIMINAR se rechaza;
(c) usuario normal: ya no entra y su fila queda anonimizada; administrador con otro administrador: la academia sigue;
(d) último administrador: la academia va a la papelera y otras academias no se tocan; (e) el correo del revisor: eliminación SIMULADA (sigue entrando);
(f) el superadministrador no puede; (g) en el iPhone la pantalla no muestra precios, planes ni demo; (h) portal de padres.

Antes:  bash pruebas/v38/reiniciar.sh                (modo academia)
Correr: python3 pruebas/app_iphone/prueba_eliminar_cuenta.py   (deja cuentas de prueba: córrela DESPUÉS de las otras pruebas o reinicie antes de ellas)
"""
import html, json, os, re, subprocess, sys
import requests

PUERTO = int(os.environ.get('TA_PUERTO', '8196'))
B = 'http://127.0.0.1:%d/' % PUERTO
DIR = os.path.dirname(os.path.abspath(__file__))
REPO = os.path.dirname(os.path.dirname(DIR))
ERRORES = re.compile(r'(Fatal error|Warning:|Deprecated:|Uncaught|Notice:|Parse error)')
UA_IOS = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 TukanIOS/1.0.0'
UA_WEB = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'
CLAVE = 'clave12345'
REVISOR = 'revisor.google@tukanec.com'
CLAVE_REVISOR = 'Revisor-clave-123'
PROHIBIDO = re.compile(r'\$\s?\d|\bUSD\b|\bplan(es)?\b|\bdemos?\b|demostraci[oó]n|precio|contrat|suscripci|Google Play|cotiz|\bgratis\b|\bcomprar\b|periodo de prueba', re.I)
ok, fallos = 0, []


def chk(cond, nombre):
    global ok
    if cond:
        ok += 1
        print('  OK   ', nombre)
    else:
        fallos.append(nombre)
        print('  FALLA', nombre)


def php(codigo):
    r = subprocess.run(['php', '-r', 'require "app/bootstrap.php"; ' + codigo], cwd=REPO, capture_output=True, text=True,
                       env=dict(os.environ, REVISOR_CLAVE=CLAVE_REVISOR))
    if r.returncode != 0 or ERRORES.search(r.stdout + r.stderr):
        print('PHP CLI:', r.stdout[-800:], r.stderr[-800:])
    return r.stdout.strip()


def val(sql, *p):
    return php('echo valor(%s, %s);' % (json.dumps(sql), json.dumps(list(p))))


def csrf(h):
    m = re.search(r'name="csrf" value="([^"]+)"', h)
    return m.group(1) if m else ''


def visible(h):
    h = re.sub(r'(?is)<(script|style|template)\b.*?</\1>', ' ', h)
    h = re.sub(r'(?is)<!--.*?-->', ' ', h)
    attrs = ' '.join(m.group(2) for m in re.finditer(r'\b(href|action|placeholder|title|alt|aria-label)="([^"]*)"', h))
    t = html.unescape(re.sub(r'<[^>]+>', ' ', h) + ' ' + attrs)
    return re.sub(r'Mi plan|Plan y módulos encendidos|p=mi_plan', ' ', t)  # el menú de siempre del iPhone (neutro, ya revisado en prueba_ios_estricta)


def limpio(r):
    return r.status_code < 500 and not ERRORES.search(r.text)


def entrar(email, ua, clave=CLAVE):
    s = requests.Session()
    s.headers['User-Agent'] = ua
    r = s.get(B + 'admin.php?p=login' + ('&origen=ios' if ua == UA_IOS else ''))
    s.post(B + 'admin.php?p=login', data={'csrf': csrf(r.text), 'email': email, 'clave': clave})
    return s


def dentro(s):
    r = s.get(B + 'admin.php?p=seguridad')
    return 'Mi cuenta y seguridad' in r.text


def eliminar(s, actual=CLAVE, confirmar='ELIMINAR'):
    r = s.get(B + 'admin.php?p=eliminar_cuenta')
    return s.post(B + 'admin.php?p=eliminar_cuenta', data={'csrf': csrf(r.text), 'accion': 'eliminar', 'actual': actual, 'confirmar': confirmar})


assert 'SOLO PRUEBAS' in open(os.path.join(REPO, 'app/config.php')).read(), 'primero: bash pruebas/v38/reiniciar.sh'
assert not os.path.exists(os.path.join(REPO, 'data/.servidor'))

# ---- Preparación: cuentas propias de esta prueba (no toca las demás) ----
def usuario_extra(liga, nombre, email, perfil):
    php('q("INSERT INTO usuarios (nombre, email, clave, rol, liga_id, perfil) VALUES (?,?,?, \'liga\', ?, ?)", ["%s", "%s", password_hash("%s", PASSWORD_DEFAULT), %s, "%s"]);' % (nombre, email, CLAVE, liga, perfil))


def academia(nombre, email, tipo='escuela'):
    return php('echo crear_liga_completa(["nombre"=>"%s","modalidad"=>"F7","admin_nombre"=>"Admin %s","admin_email"=>"%s","admin_clave"=>"%s","tipo"=>"%s","plan_id"=>5,"vence"=>date("Y-m-d", strtotime("+90 days")),"deportes"=>["futbol"]])["liga_id"];' % (nombre, nombre, email, CLAVE, tipo))

if val("SELECT COUNT(*) FROM usuarios WHERE email = 'borrar@prueba.com'") != '0':
    print('Ya se corrió esta prueba: primero bash pruebas/v38/reiniciar.sh'); sys.exit(2)
L_A = academia('Academia Borrar', 'borrar@prueba.com')
L_O = academia('Academia Otra', 'otra@prueba.com')
L_C = academia('Academia Dos Admins', 'dos1@prueba.com')
usuario_extra(L_C, 'Segundo Admin', 'dos2@prueba.com', 'admin')
usuario_extra(L_A, 'Profe Uno', 'profe@prueba.com', 'profesor')
usuario_extra(L_C, 'Profe Dos', 'profe2@prueba.com', 'profesor')
usuario_extra(L_O, 'Profe Tres', 'profe3@prueba.com', 'profesor')
php('revisor_google_crear();')
chk(all(x.isdigit() and int(x) > 0 for x in (L_A, L_O, L_C)), 'cuentas de prueba creadas (%s, %s, %s)' % (L_A, L_O, L_C))
L_R = val("SELECT liga_id FROM usuarios WHERE email = ?", REVISOR)
chk(L_R.isdigit(), 'academia del revisor creada')

print('\n== a. La página abre con y sin TukanIOS; el enlace sale en Mi cuenta')
for nombre, ua in (('iPhone', UA_IOS), ('web', UA_WEB)):
    s = entrar('profe@prueba.com', ua)
    chk(dentro(s), '%s: el profesor entra' % nombre)
    r = s.get(B + 'admin.php?p=eliminar_cuenta')
    chk(limpio(r) and r.status_code == 200 and 'name="confirmar"' in r.text and 'name="actual"' in r.text and 'Eliminar mi cuenta' in r.text, '%s: admin.php?p=eliminar_cuenta abre con el formulario' % nombre)
    r = s.get(B + 'admin.php?p=seguridad')
    chk('href="admin.php?p=eliminar_cuenta"' in r.text and 'Eliminar mi cuenta' in r.text, '%s: Mi cuenta tiene el enlace «Eliminar mi cuenta»' % nombre)
    chk(r.text.count('admin.php?p=eliminar_cuenta') >= 2, '%s: también está en el menú de usuario' % nombre)
r = entrar('profe@prueba.com', UA_IOS).get(B + 'admin.php?p=eliminar_cuenta')
chk('tukan-ios' in r.text and 'Esta sección no está disponible' not in r.text, 'iPhone: la ruta no se esconde como pantalla del negocio')
chk(php('echo in_array("eliminar_cuenta", PAGINAS_NEGOCIO_IOS, true) ? "si" : "no";') == 'no', 'eliminar_cuenta no está en PAGINAS_NEGOCIO_IOS')

print('\n== b. Contraseña mala o sin ELIMINAR: se rechaza')
s = entrar('profe@prueba.com', UA_IOS)
eliminar(s, actual='mala-clave-1')
chk(dentro(s) and val("SELECT activo FROM usuarios WHERE email = 'profe@prueba.com'") == '1', 'contraseña incorrecta: no se elimina')
eliminar(s, confirmar='')
chk(dentro(s) and val("SELECT activo FROM usuarios WHERE email = 'profe@prueba.com'") == '1', 'sin escribir ELIMINAR: no se elimina')
eliminar(s, confirmar='eliminame')
chk(dentro(s) and val("SELECT activo FROM usuarios WHERE email = 'profe@prueba.com'") == '1', 'otra palabra: no se elimina')
r = s.post(B + 'admin.php?p=eliminar_cuenta', data={'accion': 'eliminar', 'actual': CLAVE, 'confirmar': 'ELIMINAR'})
chk(dentro(s) and val("SELECT activo FROM usuarios WHERE email = 'profe@prueba.com'") == '1', 'sin token CSRF: no se elimina')

print('\n== c. Usuario normal (profesor): ya no entra y su fila queda anonimizada')
uid = val("SELECT id FROM usuarios WHERE email = 'profe@prueba.com'")
r = eliminar(s)
chk(limpio(r) and 'Su cuenta fue eliminada' in r.text, 'iPhone: aparece la confirmación')
chk('Sus datos se borran de forma definitiva' not in r.text, 'iPhone: el profesor no ve el texto de cerrar la academia')
chk(not dentro(s), 'la sesión quedó cerrada')
chk(val('SELECT activo FROM usuarios WHERE id = ?', uid) == '0', 'fila: activo = 0')
chk(re.fullmatch(r'eliminado-%s-\d+@borrado\.invalid' % uid, val('SELECT email FROM usuarios WHERE id = ?', uid)) is not None, 'fila: correo anonimizado (no se puede usar para entrar)')
chk(val('SELECT nombre FROM usuarios WHERE id = ?', uid) == 'Usuario eliminado' and val('SELECT totp_activo FROM usuarios WHERE id = ?', uid) == '0', 'fila: nombre «Usuario eliminado» y sin doble verificación')
chk(val("SELECT COUNT(*) FROM usuarios WHERE id = ? AND clave LIKE '$2y$%'", uid) == '1' and php('echo password_verify("%s", valor("SELECT clave FROM usuarios WHERE id = %s")) ? 1 : 0;' % (CLAVE, uid)) == '0', 'fila: clave reemplazada por una al azar')
chk(not dentro(entrar('profe@prueba.com', UA_WEB)), 'ya no puede iniciar sesión con su correo y clave')
chk(val('SELECT COUNT(*) FROM bitacora WHERE registro_id = ? AND descripcion LIKE ?', uid, '%propia cuenta%') != '0', 'quedó anotado en la bitácora')
chk(val('SELECT eliminada FROM ligas WHERE id = ?', L_A) == '' and val("SELECT COUNT(*) FROM usuarios WHERE liga_id = ? AND activo = 1", L_A) == '1', 'la academia sigue activa con su administrador')

print('\n== c2. Administrador con otro administrador activo: solo se borra su usuario')
s = entrar('dos1@prueba.com', UA_WEB)
r = s.get(B + 'admin.php?p=eliminar_cuenta')
chk('cierra la cuenta de la academia completa' not in r.text, 'la pantalla no habla de cerrar la academia')
r = eliminar(s)
chk('Su cuenta fue eliminada' in r.text and not dentro(s), 'web: confirmación y sesión cerrada')
chk(val('SELECT eliminada FROM ligas WHERE id = ?', L_C) == '' and dentro(entrar('dos2@prueba.com', UA_WEB)), 'la academia sigue y el otro administrador entra')
chk(val("SELECT activo FROM usuarios WHERE email = 'dos2@prueba.com'") == '1', 'el otro administrador no se tocó')

print('\n== d. Último administrador: la academia va a la papelera')
chk(val("SELECT activo FROM usuarios WHERE email = 'dos2@prueba.com'") == '1', 'el segundo administrador es ahora el último')
s = entrar('borrar@prueba.com', UA_IOS)
r = s.get(B + 'admin.php?p=eliminar_cuenta')
chk('cierra la cuenta de la academia completa' in r.text and 'info@tukansoftware.com' in r.text, 'iPhone: avisa que se cierra la academia y 30 días / info@tukansoftware.com')
antes_otra = val('SELECT COUNT(*) FROM esc_alumnos WHERE liga_id = ?', L_O)
uid = val("SELECT id FROM usuarios WHERE email = 'borrar@prueba.com'")
r = eliminar(s)
chk(limpio(r) and 'Su cuenta fue eliminada' in r.text and 'después de 30 días' in r.text and 'info@tukansoftware.com' in r.text, 'confirmación: datos borrados después de 30 días y correo para deshacer')
chk(val('SELECT eliminada FROM ligas WHERE id = ?', L_A) != '' and val('SELECT eliminada_hasta FROM ligas WHERE id = ?', L_A) != '', 'la academia quedó en la papelera con fecha de borrado')
chk(val("SELECT COUNT(*) FROM ligas_borradas WHERE cuenta_id = ? AND estado = 'papelera'", L_A) == '1', 'ligas_borradas la lista en papelera')
copia = val('SELECT eliminada_copia FROM ligas WHERE id = ?', L_A)
chk(copia != '' and os.path.exists(os.path.join(REPO, copia)), 'hay copia de seguridad de la academia')
chk(val('SELECT activo FROM usuarios WHERE id = ?', uid) == '0' and val('SELECT nombre FROM usuarios WHERE id = ?', uid) == 'Usuario eliminado', 'su usuario quedó anonimizado')
chk(not dentro(entrar('borrar@prueba.com', UA_WEB)), 'ya no entra')
chk(val('SELECT eliminada FROM ligas WHERE id = ?', L_O) == '' and val('SELECT eliminada FROM ligas WHERE id = ?', L_C) == '' and val('SELECT eliminada FROM ligas WHERE id = ?', L_R) == '', 'las otras academias no se tocaron')
chk(dentro(entrar('otra@prueba.com', UA_WEB)) and val('SELECT COUNT(*) FROM esc_alumnos WHERE liga_id = ?', L_O) == antes_otra, 'otra academia: su administrador sigue entrando y sus datos igual')
chk(dentro(entrar('liga@prueba.com', UA_WEB)) and dentro(entrar('escuela@prueba.com', UA_WEB)), 'las cuentas de prueba originales siguen entrando')
chk(val("SELECT COUNT(*) FROM usuarios WHERE liga_id = ? AND activo = 1", L_O) == '2', 'los demás usuarios de otra academia siguen activos')

print('\n== e. Correo del revisor: eliminación SIMULADA')
s = entrar(REVISOR, UA_IOS, CLAVE_REVISOR)
chk(dentro(s), 'el revisor entra en el iPhone')
r = eliminar(s, actual=CLAVE_REVISOR)
chk(limpio(r) and 'Su cuenta fue eliminada' in r.text and 'después de 30 días' in r.text, 've la misma confirmación')
chk(not dentro(s), 'la sesión se cerró')
chk(dentro(entrar(REVISOR, UA_IOS, CLAVE_REVISOR)), 'puede volver a iniciar sesión')
chk(val("SELECT activo FROM usuarios WHERE email = ?", REVISOR) == '1' and val('SELECT eliminada FROM ligas WHERE id = ?', L_R) == '', 'usuario y academia intactos')
chk(val("SELECT COUNT(*) FROM bitacora WHERE liga_id = ? AND descripcion LIKE '%SIMULADA%'", L_R) != '0', 'quedó anotado como SIMULADA en la bitácora')

print('\n== f. Superadministrador: bloqueado')
s = entrar('super@prueba.com', UA_WEB)
r = s.get(B + 'admin.php?p=eliminar_cuenta')
chk(limpio(r) and 'no se puede eliminar desde aquí' in r.text and 'name="confirmar"' not in r.text, 'la pantalla dice que no se puede y no trae formulario')
r = s.post(B + 'admin.php?p=eliminar_cuenta', data={'csrf': csrf(r.text), 'accion': 'eliminar', 'actual': CLAVE, 'confirmar': 'ELIMINAR'})
chk(val("SELECT activo FROM usuarios WHERE email = 'super@prueba.com'") == '1' and dentro(s), 'un POST directo no lo elimina')
chk('href="admin.php?p=eliminar_cuenta"' not in s.get(B + 'admin.php?p=seguridad').text, 'su Mi cuenta no ofrece el enlace')

print('\n== g. iPhone: sin precios, planes ni demo en la pantalla')
for email, que in (('profe3@prueba.com', 'profesor'), ('otra@prueba.com', 'administrador')):
    s = entrar(email, UA_IOS)
    for ruta in ('admin.php?p=eliminar_cuenta', 'admin.php?p=seguridad'):
        r = s.get(B + ruta)
        v = visible(r.text)
        m = PROHIBIDO.search(v)
        chk(limpio(r) and 'tukan-ios' in r.text and not m, 'iPhone (%s) %s: sin precios, planes ni demo%s' % (que, ruta, ' -> «%s»' % v[max(0, m.start() - 30):m.end() + 30].replace('\n', ' ') if m else ''))
r = requests.get(B + 'admin.php?p=eliminar_cuenta', headers={'User-Agent': UA_IOS}, allow_redirects=False)
chk(r.status_code in (301, 302, 303) and 'login' in r.headers.get('Location', ''), 'sin sesión pide iniciar sesión')
# la confirmación del iPhone tampoco tiene nada de planes (se vio arriba: la de «otra» se prueba con una cuenta nueva)
php('crear_liga_completa(["nombre"=>"Academia Confirma","modalidad"=>"F7","admin_nombre"=>"Admin Confirma","admin_email"=>"confirma@prueba.com","admin_clave"=>"%s","tipo"=>"escuela","plan_id"=>5,"vence"=>date("Y-m-d", strtotime("+90 days")),"deportes"=>["futbol"]]);' % CLAVE)
r = eliminar(entrar('confirma@prueba.com', UA_IOS))
m = PROHIBIDO.search(visible(r.text))
chk('Su cuenta fue eliminada' in r.text and not m, 'iPhone: la confirmación sin precios, planes ni demo%s' % (' -> «%s»' % m.group(0) if m else ''))

print('\n== h. Portal de padres')
php('$l = %s; q("INSERT INTO esc_familias (liga_id, cedula, pin, ultimo) VALUES (?, ?, ?, ?)", [$l, "1700000099", password_hash("1234", PASSWORD_DEFAULT), date("Y-m-d H:i")]);' % L_O)
fam = requests.Session()
fam.headers['User-Agent'] = UA_IOS
r = fam.get(B + 'familia.php')
fam.post(B + 'familia.php', data={'csrf': csrf(r.text), 'accion': 'ingresar', 'cedula': '1700000099', 'pin': '1234'})
r = fam.get(B + 'familia.php')
chk(limpio(r) and 'Eliminar mi cuenta de padres' in r.text and 'name="accion" value="eliminar_cuenta"' in r.text and 'index.php?v=derechos' in r.text, 'el portal de padres ofrece eliminar la cuenta y enlaza a Mis datos')
tok = csrf(r.text)
fam.post(B + 'familia.php', data={'csrf': tok, 'accion': 'eliminar_cuenta', 'pin': '9999', 'confirmar': 'ELIMINAR'})
chk(val("SELECT pin FROM esc_familias WHERE cedula = '1700000099'") != '', 'clave mala: no se elimina')
fam.post(B + 'familia.php', data={'csrf': tok, 'accion': 'eliminar_cuenta', 'pin': '1234', 'confirmar': 'ELIMINAR'})
chk(val("SELECT pin FROM esc_familias WHERE cedula = '1700000099'") == '', 'clave buena: se borra su clave')
r = fam.get(B + 'familia.php')
chk('name="cedula"' in r.text, 'la sesión de la familia quedó cerrada')

php('revisor_google_borrar();')  # no dejar la academia del revisor (menciona Google Play) para las otras pruebas
log = os.path.join(REPO, 'pruebas', 'v38', 'web.log')
if os.path.exists(log):
    chk(not ERRORES.search(open(log, encoding='utf-8', errors='replace').read()), 'el servidor web no registró errores de PHP')

print('\nRESULTADO prueba_eliminar_cuenta: %d/%d' % (ok, ok + len(fallos)))
if fallos:
    print('Fallas:\n - ' + '\n - '.join(fallos))
sys.exit(1 if fallos else 0)
