#!/usr/bin/env python3
"""
(15 dic 2026) Apple 2.1(a): «no pudimos entrar a las cuentas de Padres y de Academia». El revisor recibe una cuenta por cada tipo de acceso
en la Academia Ejemplo Tukán: dueño, profesor (misma clave) y portal de padres (cédula 0999999999 + PIN sacado de la clave).
Revisa: las 3 entran en el iPhone (TukanIOS), ven sus pantallas y datos, «Eliminar mi cuenta» es SIMULADA para las 3, volver a correr «crear»
deja todo igual, la regla del PIN es la misma que usa tukan-iphone, y «borrar» no deja nada.

Antes:  bash pruebas/v38/reiniciar.sh
Correr: python3 pruebas/app_iphone/prueba_revisor_cuentas.py
"""
import importlib.util, os, re, subprocess, sys
import requests

DIR = os.path.dirname(os.path.abspath(__file__))
REPO = os.path.dirname(os.path.dirname(DIR))
PUERTO = int(os.environ.get('TA_PUERTO', '8196'))
B = 'http://127.0.0.1:%d/' % PUERTO
ERRORES = re.compile(r'(Fatal error|Warning:|Deprecated:|Uncaught|Notice:|Parse error)')
UA_IOS = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 TukanIOS/1.0.0'
CLAVE = 'Revisor-clave-4821937'
DUENO, PROFE, CEDULA = 'revisor.google@tukanec.com', 'profesor.revisor@tukanec.com', '0999999999'
ok, fallos = 0, []


def chk(c, n):
    global ok
    if c: ok += 1; print('  OK   ', n)
    else: fallos.append(n); print('  FALLA', n)


def php(codigo, clave=CLAVE):
    r = subprocess.run(['php', '-r', 'require "app/bootstrap.php"; ' + codigo], cwd=REPO, capture_output=True, text=True, env=dict(os.environ, REVISOR_CLAVE=clave))
    if r.returncode != 0 or ERRORES.search(r.stdout + r.stderr): print('PHP CLI:', r.stdout[-800:], r.stderr[-800:])
    return r.stdout.strip()


def val(sql, *p):
    import json
    return php('echo valor(%s, %s);' % (json.dumps(sql), json.dumps(list(p))))


def csrf(h):
    m = re.search(r'name="csrf" value="([^"]+)"', h)
    return m.group(1) if m else ''


def entrar(email, clave=CLAVE):
    s = requests.Session(); s.headers['User-Agent'] = UA_IOS
    r = s.get(B + 'admin.php?p=login&origen=ios')
    s.post(B + 'admin.php?p=login', data={'csrf': csrf(r.text), 'email': email, 'clave': clave})
    return s


def dentro(s):
    return 'Mi cuenta y seguridad' in s.get(B + 'admin.php?p=seguridad').text


def padres(cedula, pin):
    s = requests.Session(); s.headers['User-Agent'] = UA_IOS
    r = s.get(B + 'familia.php')
    s.post(B + 'familia.php', data={'csrf': csrf(r.text), 'accion': 'ingresar', 'cedula': cedula, 'pin': pin})
    return s


assert 'SOLO PRUEBAS' in open(os.path.join(REPO, 'app/config.php')).read(), 'primero: bash pruebas/v38/reiniciar.sh'

print('== Regla del PIN (igual que tukan-iphone/herramientas/publicar_app_store.py pin_padres)')
for clave, pin in (('Revisor-clave-4821937', '821937'), ('Demo-123456', '123456'), ('ab12cd34', '1234'), ('a1b2c3d4e5', '12345'), ('sinnumeros', '2580'), ('x12y', '2580'), ('12345678901', '678901')):
    chk(php('echo revisor_pin_padres(%r);' % clave) == pin, 'pin(%s) = %s' % (clave, pin))
PIN = php('echo revisor_pin_padres(getenv("REVISOR_CLAVE"));')

print('\n== Crear (dos veces: la segunda debe dejar todo igual)')
out = subprocess.run(['php', 'app/revisor_google.php', 'crear'], cwd=REPO, capture_output=True, text=True, env=dict(os.environ, REVISOR_CLAVE=CLAVE)).stdout
chk(PROFE in out and CEDULA in out and PIN in out, 'la salida de crear muestra profesor, cédula y clave de padres')
out = subprocess.run(['php', 'app/revisor_google.php', 'crear'], cwd=REPO, capture_output=True, text=True, env=dict(os.environ, REVISOR_CLAVE=CLAVE)).stdout
chk('Listo' in out, 'crear otra vez funciona')
L = val('SELECT liga_id FROM usuarios WHERE email = ?', DUENO)
chk(L.isdigit() and val('SELECT liga_id FROM usuarios WHERE email = ?', PROFE) == L, 'dueño y profesor en la misma academia de ejemplo')
chk(val('SELECT COUNT(*) FROM usuarios WHERE email = ?', PROFE) == '1' and val('SELECT COUNT(*) FROM esc_familias WHERE cedula = ?', CEDULA) == '1', 'sin duplicados')
chk(val("SELECT perfil FROM usuarios WHERE email = ?", PROFE) == 'profesor', 'el profesor tiene perfil profesor')
chk(val('SELECT COUNT(*) FROM esc_profesores WHERE liga_id = ? AND usuario_id = (SELECT id FROM usuarios WHERE email = ?)', L, PROFE) == '1', 'el profesor está ligado a su ficha de profesora')
chk(int(val('SELECT COUNT(*) FROM esc_alumnos WHERE liga_id = ? AND representante_cedula = ?', L, CEDULA) or 0) >= 1, 'la familia del revisor tiene hijos en la academia')

print('\n== Las 3 cuentas entran en el iPhone')
s = entrar(DUENO); chk(dentro(s), 'dueño (academia) entra')
r = s.get(B + 'admin.php'); chk(r.status_code == 200 and not ERRORES.search(r.text), 'dueño: el Resumen abre sin errores')
s = entrar(PROFE); chk(dentro(s), 'profesor entra con la misma clave')
r = s.get(B + 'admin.php'); chk(r.status_code == 200 and not ERRORES.search(r.text), 'profesor: su inicio abre sin errores')
chk(not dentro(entrar(PROFE, 'mala-clave-999')), 'profesor con clave mala no entra')
f = padres(CEDULA, PIN); r = f.get(B + 'familia.php')
chk('name="cedula"' not in r.text and 'Emilia' in r.text and not ERRORES.search(r.text), 'padres: entra con cédula + PIN y ve a sus hijas')
chk('name="cedula"' in padres(CEDULA, '000000').get(B + 'familia.php').text, 'padres con PIN malo no entra')

print('\n== «Eliminar mi cuenta» SIMULADA para las 3')
for email in (DUENO, PROFE):
    s = entrar(email); r = s.get(B + 'admin.php?p=eliminar_cuenta')
    s.post(B + 'admin.php?p=eliminar_cuenta', data={'csrf': csrf(r.text), 'accion': 'eliminar', 'actual': CLAVE, 'confirmar': 'ELIMINAR'})
    chk(not dentro(s) and dentro(entrar(email)) and val('SELECT activo FROM usuarios WHERE email = ?', email) == '1', '%s: se cierra la sesión y puede volver a entrar' % email)
f = padres(CEDULA, PIN); r = f.get(B + 'familia.php')
f.post(B + 'familia.php', data={'csrf': csrf(r.text), 'accion': 'eliminar_cuenta', 'pin': PIN, 'confirmar': 'ELIMINAR'})
chk('name="cedula"' in f.get(B + 'familia.php').text, 'padres: la sesión se cerró')
chk(val('SELECT pin FROM esc_familias WHERE cedula = ?', CEDULA) != '' and 'name="cedula"' not in padres(CEDULA, PIN).get(B + 'familia.php').text, 'padres: puede volver a entrar (no se borró la clave)')
chk(val("SELECT COUNT(*) FROM bitacora WHERE liga_id = ? AND descripcion LIKE '%SIMULADA%'", L) >= '3', 'las 3 quedaron anotadas como SIMULADA')

print('\n== Una familia de verdad sí se elimina (no se rompió lo de siempre)')
php('$l = crear_liga_completa(["nombre"=>"Academia Real","modalidad"=>"F7","admin_nombre"=>"Admin Real","admin_email"=>"real@prueba.com","admin_clave"=>"clave12345","tipo"=>"escuela","plan_id"=>5,"vence"=>date("Y-m-d", strtotime("+90 days")),"deportes"=>["futbol"]])["liga_id"]; q("INSERT INTO esc_familias (liga_id, cedula, pin, ultimo) VALUES (?, ?, ?, ?)", [$l, "1700000088", password_hash("4321", PASSWORD_DEFAULT), date("Y-m-d H:i")]);')
f = padres('1700000088', '4321'); r = f.get(B + 'familia.php')
f.post(B + 'familia.php', data={'csrf': csrf(r.text), 'accion': 'eliminar_cuenta', 'pin': '4321', 'confirmar': 'ELIMINAR'})
chk(val("SELECT pin FROM esc_familias WHERE cedula = '1700000088'") == '', 'familia real: su clave se borra')

print('\n== Borrar no deja nada')
php('revisor_google_borrar();')
chk(val('SELECT COUNT(*) FROM usuarios WHERE email IN (?, ?)', DUENO, PROFE) == '0' and val('SELECT COUNT(*) FROM esc_familias WHERE cedula = ?', CEDULA) == '0', 'usuarios y familia del revisor borrados')

log = os.path.join(REPO, 'pruebas', 'v38', 'web.log')
if os.path.exists(log): chk(not ERRORES.search(open(log, errors='ignore').read()), 'el registro del servidor web no tiene errores de PHP')
print('\nRESULTADO: %d bien, %d mal' % (ok, len(fallos)))
for x in fallos: print('  -', x)
sys.exit(1 if fallos else 0)
