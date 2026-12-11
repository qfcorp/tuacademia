#!/usr/bin/env python3
"""
(29 nov 2026) App de iPhone: revisión ESTRICTA de TODAS las pantallas, igual que TuGym y TuCondominio (regla 3.1.1 de Apple y del dueño).
En el iPhone (User-Agent «TukanIOS» o cookie canal=ios) NO puede verse NADA de planes, precios de Tukán, demo, periodo de prueba ni
enlaces para pedir demo o comprar: ni «TuAcademia · … · Demo / Plan …» arriba, ni «⏳ Demo: le quedan N días», ni «Su demo dura…»,
ni «periodo de prueba», ni «Solicitar demo». Lo que la academia cobra a SUS alumnos (pensiones, tienda…) sí se ve.
Recorre todos los enlaces admin.php?p=… (hasta MAX pantallas) de: academia en demo, academia por vencer, academia con la demo terminada,
un profesor y la academia en la web (control: en la web sigue «Demo» y Mi plan con precios). Complementa prueba_app_iphone.py.

Antes:  bash pruebas/v38/reiniciar.sh                (modo academia)
Correr: python3 pruebas/app_iphone/prueba_ios_estricta.py
"""
import html, json, os, re, subprocess, sys
import requests

PUERTO = int(os.environ.get('TA_PUERTO', '8196'))
B = 'http://127.0.0.1:%d/' % PUERTO
MAX = int(os.environ.get('TA_MAX', '250'))
DIR = os.path.dirname(os.path.abspath(__file__))
REPO = os.path.dirname(os.path.dirname(DIR))
UA_IOS = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 TukanIOS/1.0.0'
UA_WEB = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'
ERRORES_PHP = re.compile(r'(Fatal error|Warning:|Deprecated:|Uncaught|Notice:|Parse error)')
CFG = {}

# ---- Lo que NUNCA puede salir en el iPhone (texto visible + atributos) ----
PROHIBIDO = [
    (r'\bUSD\b', 'USD'), (r'd[oó]lares', 'dólares'),
    (r'\bplan(es)?\b', 'plan'), (r'precios? (del|de tu|de su|de los|de este|de cada) (plan|m[oó]dulo|sistema|programa|software|sede)|precios? de Tuk|planes y precios|\bprecios?\b[^.\n]{0,30}\b(plan|m[oó]dulo|suscrip)', 'precio del software'),
    (r'\bcontrat(ar|a|e|en|ación|acion|ando|ado)\b', 'contratar'), (r'\bmejorar\b', 'mejorar'), (r'mejor(a|e) (tu|su|el|de) plan', 'mejorar el plan'), (r'\bsuscripci', 'suscripción'),
    (r'\bgratis\b', 'gratis'), (r'prueba gratuita', 'prueba gratuita'), (r'\bdemos?\b', 'demo'),
    (r'(Plux|Payphone)[^.\n]{0,40}Tuk[aá]n|Tuk[aá]n[^.\n]{0,40}(Plux|Payphone)|Tuk[aá]n cobra', 'Plux/Payphone de Tukán'), (r'pagos\.tukanec', 'pagos.tukanec.com'),
    (r'wa\.me/(593)?983662181', 'WhatsApp de ventas'), (r'098 366 2181', 'WhatsApp de ventas'),
    (r'play_compra', 'compra de Google Play'), (r'Google Play', 'Google Play'),
    (r'cotiz', 'cotizar'), (r'\brecarg', 'recarga'), (r'renov\w* (el|tu|su|mi|de) (plan|cuenta|sistema|programa|suscrip)', 'renovar el plan'), (r'Renovar (ahora|mi plan)', 'renovar'),
    (r'\bIVA al mes\b', 'IVA al mes'), (r'r=registro\b', 'registro de negocios'), (r'/manual\.pdf', 'PDF del manual'),
    (r'/primeros_pasos\.pdf', 'PDF de primeros pasos'), (r'Manual_\w+\.pdf', 'PDF del manual'), (r'Presentaci[oó]n\.pdf', 'PDF de presentación'),
    (r'tukansoftware\.com/(?!terminos|privacidad)', 'web de ventas de Tukán'), (r'\bcomprar\b', 'comprar'), (r'transferencia a Tuk', 'pago a Tukán'),
    (r'(?-i:\bPaga\b)', '«Paga»'), (r'(?-i:\bPagar\b) (el|tu|su|mi) (plan|sistema|programa|m[oó]dulo)', 'pagar el software'),
    (r'(pague|pag[aá]|pagar)\w* (a|con) Tuk', 'pagar a Tukán'), (r'factura de Tuk', 'factura de Tukán'), (r'\bpor el sistema\b', 'cobro del sistema'),
    (r'sede[s]? (extra|de m[aá]s|adicional)', 'sede extra'), (r'm[oó]dulos? (extra|adicional)', 'módulo extra'),
]
# Dinero junto a palabras del software (en cualquier pantalla)
SOFT = r'(\bplan(es)?\b|m[oó]dulo|Tuk[aá]n|suscrip|al mes \+|IVA al mes|cada sede|por sede|sedes? de m[aá]s|(?-i:\bIA\b))'
DINERO_SOFTWARE = re.compile(r'\$\s*\d[\d.,]*[^.\n$]{0,50}' + SOFT + '|' + SOFT + r'[^.\n$]{0,50}\$\s*\d', re.I)
DINERO = re.compile(r'\$\s*\d|\d+[.,]\d{2}\s*(USD|d[oó]lares)', re.I)
# Acciones de formularios (POST) que pagan, contratan, piden módulos, recargan o cancelan el software
ACCIONES_PROHIBIDAS = re.compile(r'name="accion" value="(pagar|pagar_[a-z_]+|pedir|pedir_modulo|recargar|recarga[a-z_]*|cancelar_plan|seguir_plan|'
                                 r'cancelar_tarjeta|comprar|cotizar|pedir_cotizacion|cambiar_plan|mejorar|pasar_completo|comprobante|transferencia)"')

# Primero los nombres que puso el negocio (literales) y después las frases (regex), que pueden mirar lo que sigue
EXCEPCIONES = []   # se llenan abajo con los nombres de la base (ligas, usuarios, alumnos…) y las frases del negocio
SOFTWARE = re.compile(r'(?:^|[?&])p=(mi_plan|ayuda|soporte|novedades)(?:&|$)')
ok, fallos = 0, []


def chk(cond, nombre):
    global ok
    if cond:
        ok += 1
        print('  OK   ', nombre)
    else:
        fallos.append(nombre)
        print('  FALLA', nombre)


def visible(h):
    """Lo que ve la persona + los atributos que llevan a otro lado o se leen (href, action, value de botones, placeholder, title, alt)."""
    # La Bienvenida de Tukán (11 dic 2026) SÍ sale en el iPhone a una cuenta nueva: es un contacto de soporte por WhatsApp, no una compra. Se quita su bloque.
    h = re.sub(r'(?is)<!--notr--><div id="tkb".*?<!--/notr-->', ' ', h)
    h = re.sub(r'(?is)<(script|style|template)\b.*?</\1>', ' ', h)
    h = re.sub(r'(?is)<!--.*?-->', ' ', h)
    attrs = ' '.join(m.group(2) for m in re.finditer(r'\b(href|action|placeholder|title|alt|aria-label|content|src)="([^"]*)"', h))
    attrs += ' ' + ' '.join(re.findall(r'<(?:input|button)[^>]*type="(?:submit|button)"[^>]*value="([^"]*)"', h))
    attrs += ' ' + ' '.join(re.findall(r'<input[^>]*type="hidden"[^>]*name="(?:texto|mensaje|text)"[^>]*value="([^"]*)"', h))
    t = re.sub(r'<[^>]+>', ' ', h) + ' \n ' + attrs
    t = html.unescape(t)
    for ex in EXCEPCIONES:
        t = ex.sub(' ', t)
    return re.sub(r'[ \t\r\f\v]+', ' ', t)


def malos_de(h, ruta):
    t = visible(h)
    hallados = []
    for pat, nombre in PROHIBIDO:
        if nombre == 'Google Play' and 'r=privacidad' in ruta:
            continue   # la política de privacidad nombra a Google como encargado de datos
        if nombre == 'WhatsApp de ventas' and 'r=privacidad' in ruta and 'wa.me' not in pat:
            continue   # contacto de Tukán en la política (sin enlace de WhatsApp)
        m = re.search(pat, t, re.I)
        if m:
            hallados.append('%s: «%s»' % (nombre, t[max(0, m.start() - 40):m.end() + 40].replace('\n', ' ').strip()))
    m = DINERO_SOFTWARE.search(t)
    if m:
        hallados.append('dinero del software: «%s»' % t[max(0, m.start() - 20):m.end() + 20].replace('\n', ' ').strip())
    if SOFTWARE.search(ruta):
        m = DINERO.search(t) or re.search(r'Plux|Payphone|pagoplux|transferencia|\btarjeta\b|\bprecio', t, re.I)
        if m:
            hallados.append('dinero en una pantalla del plan: «%s»' % t[max(0, m.start() - 40):m.end() + 40].replace('\n', ' ').strip())
    m = ACCIONES_PROHIBIDAS.search(h)
    if m:
        hallados.append('formulario para %s' % m.group(1))
    return hallados



# Además de lo de TuGym: «periodo de prueba», «Solicitar» (demo o cuenta), «demostración», «Su demo», «cuentas pagadas»
PROHIBIDO += [(r'periodo de prueba|prueba gratis|d[ií]as de prueba', 'periodo de prueba'), (r'\bSolicit(ar|e)\b[^.\n]{0,25}(demo|cuenta)', 'Solicitar demo/cuenta'),
              (r'demostraci[oó]n', 'demostración'), (r'cuentas? pagadas?|plan pagado', 'cuentas pagadas')]


def php(codigo):
    r = subprocess.run(['php', '-r', 'require "app/bootstrap.php"; ' + codigo], cwd=REPO, capture_output=True, text=True)
    if r.returncode != 0 or ERRORES_PHP.search(r.stdout + r.stderr):
        print('PHP CLI:', r.stdout[-800:], r.stderr[-800:])
    return r.stdout.strip()


def csrf(h):
    m = re.search(r'name="csrf" value="([^"]+)"', h)
    return m.group(1) if m else ''


def entrar(email, ua, clave='clave12345'):
    s = requests.Session()
    s.headers['User-Agent'] = ua
    r = s.get(B + 'admin.php?p=login' + ('&origen=ios' if ua == UA_IOS else ''))
    s.post(B + 'admin.php?p=login', data={'csrf': csrf(r.text), 'email': email, 'clave': clave})
    return s


SALTAR = re.compile(r'p=(salir|exportar|descargar|respaldo|mis_datos_zip)\b|[?&](csv|pdf|xlsx|excel|descargar|imprimir|accion|borrar|eliminar|lang|idioma)=')


def rastrear(s, inicio='admin.php'):
    vistos, cola, por_p, salida = set(), [inicio], {}, {}
    while cola and len(vistos) < MAX:
        ruta = cola.pop(0)
        clave = re.sub(r'&(csrf|pag|pagina)=[^&]*', '', ruta)
        if clave in vistos:
            continue
        pp = (re.search(r'p=([a-z_0-9]+)', ruta) or re.search(r'(.*)', ruta)).group(1)
        por_p[pp] = por_p.get(pp, 0) + 1
        if por_p[pp] > 3:
            continue
        vistos.add(clave)
        try:
            r = s.get(B + ruta, timeout=60)
        except requests.RequestException as e:
            salida[ruta] = (599, str(e))
            continue
        ct = r.headers.get('Content-Type', '')
        salida[ruta] = (r.status_code, r.text if 'html' in ct or not ct else '')
        if 'html' not in ct:
            continue
        for href in re.findall(r'href="(admin\.php\?p=[^"#]+)"', r.text):
            href = html.unescape(href)
            if not SALTAR.search(href):
                cola.append(href)
    return salida


assert 'SOLO PRUEBAS' in open(os.path.join(REPO, 'app/config.php')).read(), 'primero: bash pruebas/v38/reiniciar.sh'
assert not os.path.exists(os.path.join(REPO, 'data/.servidor'))
ESC = php("echo valor(\"SELECT liga_id FROM usuarios WHERE email = 'escuela@prueba.com'\");")
LIGA = php("echo valor(\"SELECT liga_id FROM usuarios WHERE email = 'liga@prueba.com'\");")
# Cuentas: la escuela en demo (5 días), la liga por vencer (pagada, 3 días) y una academia con la demo terminada
php('q("UPDATE ligas SET vence = ?, es_prueba = 1, activa = 1 WHERE id = %s", [date("Y-m-d", strtotime("+5 days"))]);' % ESC)
php('q("UPDATE ligas SET vence = ?, es_prueba = 0, activa = 1 WHERE id = %s", [date("Y-m-d", strtotime("+3 days"))]);' % LIGA)
php('crear_liga_completa(["nombre"=>"Academia Terminada","modalidad"=>"F7","admin_nombre"=>"Tere Terminada","admin_email"=>"terminada@ejemplo.ec","admin_clave"=>"clave12345","tipo"=>"escuela","plan_id"=>5,"vence"=>date("Y-m-d", strtotime("-2 days")),"deportes"=>["futbol"]]);'
    ' q("UPDATE ligas SET es_prueba = 1 WHERE nombre = \'Academia Terminada\'");')
php('q("UPDATE ligas SET vence = ?, es_prueba = 1 WHERE nombre = \'Academia Terminada\'", [date("Y-m-d", strtotime("-30 days"))]);')
# Nombres que puso el negocio (ligas, usuarios, alumnos, grupos, productos…): no cuentan («Escuela Prueba Play», «Plan de clases»…)
nombres = json.loads(php('$n = []; foreach (["SELECT nombre FROM ligas", "SELECT nombre FROM usuarios", "SELECT email FROM usuarios", "SELECT slug FROM ligas"] as $sq) { try { foreach (filas($sq) as $f) $n[] = (string)reset($f); } catch (Throwable $e) {} } echo json_encode(array_values(array_unique(array_filter($n))));') or '[]')
EXCEPCIONES[:] = [re.compile(re.escape(x), re.I) for x in sorted(nombres, key=len, reverse=True)] + [re.compile(x, re.I) for x in [
    r'Mi plan', r'Tu plan', r'My plan', r'Mon forfait', r'Il mio piano', r'Meu plano', r'qu[eé] mejorar', r'Cobros con tarjeta', r'Card payments', r'Pago con tarjeta por Payphone', r'\bplan(es)? de (clase|clases|entrenamiento|estudios?|trabajo|pagos? de la academia)', r'planificaci[oó]n', r'planific', r'r=planificacion',
    r'Precio \(\$\)', r'\bPrecio\b(?=\s*(Stock|Talla|\(|\$))', r'precio (del producto|de venta|al alumno|de la clase|del paquete)', r'Paga ahora', r'Pensi[oó]n',
    r'prueba de (cada autorizaci[oó]n|nivel|ingreso)', r'clase de prueba', r'prueba_hasta', r'escuela-prueba-play', r'liga-prueba-play', r'@prueba\.com',
    r'p=demos?\b', r'data-plan-[a-z]+',
]]


def revisar(nombre, s, minimo, inicio='admin.php'):
    print('\n== %s en el iPhone' % nombre)
    pags = rastrear(s, inicio)
    chk(len(pags) >= minimo, '%s: se recorrieron %d pantallas' % (nombre, len(pags)))
    malas = {}
    for ruta, (cod, h) in pags.items():
        if cod >= 500 or ERRORES_PHP.search(h):
            malas[ruta] = 'error %d' % cod
        elif h and '<html' in h and 'tukan-ios' not in h[:3000]:
            malas[ruta] = 'sin la marca tukan-ios'
        elif h:
            m = malos_de(h, ruta)
            if m:
                malas[ruta] = m
    for ruta, m in sorted(malas.items()):
        print('        %s → %s' % (ruta, m))
    chk(not malas, '%s: ninguna pantalla con plan, demo, periodo de prueba, precios de Tukán ni cómo pedir o comprar (%d con falla)' % (nombre, len(malas)))
    return pags


print('== 1. Sin sesión en el iPhone')
s = requests.Session()
s.headers['User-Agent'] = UA_IOS
r = s.get(B + 'admin.php?p=login&origen=ios')
chk(r.status_code == 200 and 'tukan-ios' in r.text and not malos_de(r.text, 'login'), 'Entrar: sin «Solicitar demo», planes ni precios %s' % malos_de(r.text, 'login'))
for ruta in ('index.php?v=solicitar', 'index.php?v=comparar'):
    r = s.get(B + ruta)
    chk(r.status_code < 500 and 'name="organizacion"' not in r.text and not malos_de(r.text, ruta), 'iPhone %s: sin formulario para pedir demo ni textos de venta' % ruta)

p1 = revisar('Academia en demo (5 días)', entrar('escuela@prueba.com', UA_IOS), 25)
ini = p1.get('admin.php', (0, ''))[1]
chk('tarjeta-demo' in ini and 'Su acceso termina en 5 días' in ini, 'iPhone: la tira de arriba dice «Su acceso termina en 5 días» (sin «Demo»)')
chk(re.search(r'TuAcademia · Academia de [^<·]+</', ini) is not None, 'iPhone: arriba solo el programa y el tipo de academia (sin «· Demo» ni «· Plan …»)')
mp = p1.get('admin.php?p=mi_plan', (0, ''))[1] or entrar('escuela@prueba.com', UA_IOS).get(B + 'admin.php?p=mi_plan').text
chk('mi-plan-ios' in mp and 'Tu cuenta está activa hasta el' in mp, 'iPhone: Mi plan neutro («Tu cuenta está activa hasta el …»)')
revisar('Academia por vencer (pagada)', entrar('liga@prueba.com', UA_IOS), 20)
revisar('Academia con la demo terminada', entrar('terminada@ejemplo.ec', UA_IOS), 1)

print('\n== Control: en la web (sin TukanIOS) todo sigue igual')
w = entrar('escuela@prueba.com', UA_WEB)
r = w.get(B + 'admin.php')
chk('tukan-ios' not in r.text and '· Demo' in r.text and 'Su demo dura hasta' in r.text, 'web: arriba sigue «· Demo» y la tira «Su demo dura hasta…»')
r = w.get(B + 'admin.php?p=mi_plan')
chk('mi-plan-ios' not in r.text and re.search(r'\$\s?\d', r.text) is not None, 'web: Mi plan sigue con precios')
r = requests.get(B + 'admin.php?p=login', headers={'User-Agent': UA_WEB})
chk('tukan-ios' not in r.text, 'web: Entrar sin la marca tukan-ios')

print('\nRESULTADO prueba_ios_estricta: %d/%d' % (ok, ok + len(fallos)))
for f in fallos:
    print('  FALLA', f)
sys.exit(1 if fallos else 0)
