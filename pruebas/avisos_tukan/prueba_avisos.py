"""Avisos de Tukán en TuAcademia con un navegador de verdad (Playwright/Chromium). Lo llama pruebas/avisos_tukan/prueba_avisos.sh, que deja corriendo el
Panel Tukán Central de prueba y TuAcademia. Variables: BASE, REPO, N1 (liga), N2 (escuela), AVISOS_DIR, SALIDA, CENTRAL_DB, CENTRAL_PID.
Sale con código 1 si algo falla o si el navegador ve errores de JavaScript."""
import hashlib, json, os, signal, sqlite3, subprocess, sys, time
from playwright.sync_api import sync_playwright

BASE, REPO, N1, N2 = os.environ['BASE'], os.environ['REPO'], os.environ['N1'], os.environ['N2']
AVISOS_DIR, SALIDA, CENTRAL_DB, CENTRAL_PID = os.environ['AVISOS_DIR'], os.environ['SALIDA'], os.environ['CENTRAL_DB'], int(os.environ['CENTRAL_PID'])
CLAVE = 'clave12345'
URGENTE, PROMO, NOVEDAD, RECORDATORIO = 'Urgente: mantenimiento esta noche', f'Promo solo para el cliente {N1}', 'Nuevo: **facturas** al exterior', 'Recuerda renovar tu plan'
ok, fallas, errores = 0, [], []


def check(nombre, esperado, real):
    global ok
    if esperado == real:
        ok += 1
        print(f'  OK    {nombre}')
    else:
        fallas.append(nombre)
        print(f'  FALLA {nombre} — esperado {esperado!r}, salió {real!r}')


def db():
    return sqlite3.connect(os.path.join(REPO, 'data', 'ligas.sqlite'))


def uid(email):
    return db().execute('SELECT id FROM usuarios WHERE email = ?', (email,)).fetchone()[0]


def otro_dia(liga, email):
    """Simula que pasó un día: la ventana de hoy ya no cuenta (el programa guarda el día en el archivo de ese administrador)."""
    f = os.path.join(AVISOS_DIR, 'admin_' + hashlib.sha256(f'{liga}|{uid(email)}'.encode()).hexdigest()[:24] + '.json')
    d = json.load(open(f))
    d['dia'] = '2000-01-01'
    json.dump(d, open(f, 'w'))


def php(codigo):
    return subprocess.run(['php', '-r', 'require "app/bootstrap.php"; ' + codigo], cwd=REPO, capture_output=True, text=True).stdout.strip()


def nueva(nav, ancho=1100, **kw):
    ctx = nav.new_context(viewport={'width': ancho, 'height': 800}, locale='es-EC', **kw)
    ctx.route('https://tukansoftware.com/**', lambda r: r.fulfill(status=200, content_type='text/html', body='<p>destino de prueba</p>'))
    pg = ctx.new_page()
    pg.on('console', lambda m: errores.append(f'{pg.url}: {m.text}') if m.type == 'error' else None)
    pg.on('pageerror', lambda e: errores.append(f'{pg.url}: {e}'))
    return ctx, pg


def entrar(pg, email, clave=CLAVE):
    pg.goto(f'{BASE}/admin.php?p=login')
    pg.fill('input[name=email][autocomplete=username] >> nth=-1', email)
    pg.fill('input[name=clave]', clave)
    pg.press('input[name=clave]', 'Enter')
    pg.wait_for_load_state('networkidle')


def lista_a_mano(pg):
    return pg.request.get(f'{BASE}/admin.php?tukan_avisos=lista', headers={'X-Tukan-Avisos': '1'}).json()


def sin_avisos(pg):
    pg.wait_for_timeout(900)
    return [pg.locator('#tkav-raiz').count(), pg.locator('.tkav-campana').count(), pg.locator('.tkav-modal').count()]


os.makedirs(SALIDA, exist_ok=True)
with sync_playwright() as p:
    nav = p.chromium.launch()

    print('== El administrador de la liga')
    ctx, pg = nueva(nav)
    entrar(pg, 'liga@prueba.com')
    pg.wait_for_selector('.tkav-modal', timeout=8000)
    check('Al entrar sale UNA ventana: la urgente', URGENTE, pg.inner_text('.tkav-modal h2'))
    check('La urgente no tiene ✕ ni «No mostrar más», solo «Entendido»', [0, 0, 'Entendido'], [pg.locator('.tkav-x').count(), pg.locator('.tkav-sec').count(), pg.locator('.tkav-pie button').first.inner_text()])
    check('El texto con **negrita** se dibuja con <b>', 'no habrá servicio', pg.locator('.tkav-modal .tkav-texto b').inner_text())
    check('La campanita está en la barra de arriba (una sola vez)', [1, 1], [pg.locator('.tk-usuario .tkav-campana').count(), pg.locator('.tkav-campana').count()])
    pg.keyboard.press('Escape')
    pg.mouse.click(5, 5)
    pg.wait_for_timeout(300)
    check('Escape y clic afuera NO cierran la urgente', 1, pg.locator('.tkav-modal').count())
    pg.screenshot(path=os.path.join(SALIDA, 'vocalia_ventana_urgente.png'))
    pg.reload()
    pg.wait_for_selector('.tkav-modal', timeout=8000)
    check('Si recarga sin leerla, la urgente vuelve a salir', URGENTE, pg.inner_text('.tkav-modal h2'))
    pg.click('.tkav-pie button')
    pg.wait_for_timeout(300)
    check('«Entendido» la cierra', 0, pg.locator('.tkav-modal').count())
    pg.goto(f'{BASE}/admin.php?p=equipos')
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    pg.wait_for_timeout(500)
    check('Cambiar de pantalla el mismo día: ninguna otra ventana (una por día)', 0, pg.locator('.tkav-modal').count())
    check('El recordatorio sale como franja arriba, sin molestar', [True, True], [RECORDATORIO in pg.inner_text('.tkav-franja'), pg.evaluate("document.body.firstElementChild.classList.contains('tkav-franja')")])
    check('La franja trae su botón con el enlace del programa', '/?r=mi_plan', pg.locator('.tkav-franja a').get_attribute('href'))
    check('La campanita cuenta los avisos sin leer (3: la urgente ya se leyó)', '3', pg.inner_text('.tkav-n'))
    pg.screenshot(path=os.path.join(SALIDA, 'vocalia_franja_y_campana.png'))
    pg.click('.tkav-campana')
    titulos = pg.locator('.tkav-item .tkav-it b').all_inner_texts()
    check('La lista de la campanita trae los 4 avisos que le tocan', sorted([URGENTE, PROMO, NOVEDAD, RECORDATORIO]), sorted(titulos))
    check('El aviso de OTRO cliente no sale', False, 'Aviso de otro cliente' in titulos)
    pg.screenshot(path=os.path.join(SALIDA, 'vocalia_campana_abierta.png'))
    pg.keyboard.press('Escape')
    check('Los textos de la pantalla están en español', 'Avisos', pg.get_attribute('.tkav-campana', 'aria-label').split(' (')[0])
    # idiomas: tukan_tr() es un puente a tr() de TuAcademia (app/idiomas/avisos_tukan.php)
    pg.goto(f'{BASE}/admin.php?p=equipos&lang=en')
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    check('En inglés la campanita se llama «Notices»', 'Notices', pg.get_attribute('.tkav-campana', 'aria-label').split(' (')[0])
    pg.click('.tkav-campana')
    check('…y «Marcar todo como leído» sale «Mark all as read»', 1, pg.locator('.tkav-link', has_text='Mark all as read').count())
    pg.goto(f'{BASE}/admin.php?p=equipos&lang=fr')
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    check('En francés la campanita se llama «Avis»', 'Avis', pg.get_attribute('.tkav-campana', 'aria-label').split(' (')[0])
    pg.goto(f'{BASE}/admin.php?p=equipos&lang=es')

    print('-- Otros días (una ventana por día)')
    visto = []
    for dia in range(1, 5):
        otro_dia(N1, 'liga@prueba.com')
        pg.reload()
        pg.wait_for_timeout(1200)
        if pg.locator('.tkav-modal').count():
            visto.append(pg.inner_text('.tkav-modal h2'))
            if visto[-1] == PROMO:
                check('Ventana normal: trae «Entendido» y «No mostrar más»', True, pg.locator('.tkav-sec').count() == 1)
                pg.click('.tkav-sec')
            else:
                with ctx.expect_page() as nueva_pag:
                    pg.click('.tkav-modal a.tkav-boton')
                nueva_pag.value.close()
                pg.click('.tkav-pie button')
            pg.wait_for_timeout(300)
        check(f'Día {dia + 1}: como máximo una ventana', True, pg.locator('.tkav-modal').count() <= 1)
    check('Salieron una por día, de la más nueva a la más vieja: la promo del cliente y la novedad (la del otro cliente nunca)', [PROMO, NOVEDAD], visto)

    print('== Quien NO es administrador: perfil «Solo consulta», árbitro, súper, demo, sin sesión, iPhone')
    ctx2, pc = nueva(nav)
    entrar(pc, 'consulta@prueba.com')
    check('El perfil «Solo consulta» de la misma liga no ve campanita ni ventana', [0, 0, 0], sin_avisos(pc))
    r = lista_a_mano(pc)
    check('…y si pide la lista a mano le contestan vacío', [True, False, [], None], [r['ok'], r['activo'], r['items'], r['ventana']])
    ctx3, par = nueva(nav)
    entrar(par, 'arbitro@prueba.com')
    r = lista_a_mano(par)
    check('El árbitro (portal propio) tampoco recibe nada por la consulta', [False, []], [r['activo'], r['items']])
    ctx4, psu = nueva(nav)
    entrar(psu, 'super@prueba.com')
    check('El superadministrador no ve campanita ni ventana', [0, 0, 0], sin_avisos(psu))
    ctx5, pd = nueva(nav)
    entrar(pd, 'demo@prueba.com')
    check('Una cuenta de demostración no ve nada', [0, 0, 0], sin_avisos(pd))
    ctx6, ps = nueva(nav)
    ps.goto(f'{BASE}/admin.php?p=login')
    check('Sin sesión (pantalla de entrar) no hay nada de avisos', [0, 0, 0], sin_avisos(ps))
    r = lista_a_mano(ps)
    check('…ni por la consulta', [False, []], [r['activo'], r['items']])
    ctx7, pi = nueva(nav, extra_http_headers={'User-Agent': 'Mozilla/5.0 TukanIOS/1.0'})
    entrar(pi, 'escuela@prueba.com')
    check('En la app de iPhone (Apple 3.1.1) tampoco: nada de promociones', [0, 0, 0], sin_avisos(pi))

    print('== La escuela (otro cliente)')
    ctx8, pb = nueva(nav)
    entrar(pb, 'escuela@prueba.com')
    pb.wait_for_selector('.tkav-modal', timeout=8000)
    check('La escuela también recibe la urgente (es para todo el programa)', URGENTE, pb.inner_text('.tkav-modal h2'))
    pb.click('.tkav-pie button')
    pb.click('.tkav-campana')
    tb = pb.locator('.tkav-item .tkav-it b').all_inner_texts()
    check('La promo del cliente 1 y el aviso del cliente 999 NO le salen a la escuela', sorted([URGENTE, NOVEDAD, RECORDATORIO]), sorted(tb))

    print('== El módulo «avisos_tukan» apagado para la liga')
    check('Va en el catálogo, sin precio, y el plan de la liga lo trae', [True, 0.0, True], [php('echo json_encode(isset(catalogo_modulos("liga")["avisos_tukan"]));') == 'true', float(php('echo catalogo_modulos("liga")["avisos_tukan"]["precio_mensual"];')),
           php(f'echo json_encode(in_array("avisos_tukan", modulos_liga(fila("SELECT * FROM ligas WHERE id = {N1}"))));') == 'true'])
    check('Un plan con lista corta o vacía («-») también lo trae', 'true', php('echo json_encode(in_array("avisos_tukan", modulos_plan(["modulos" => "-"])) && in_array("avisos_tukan", modulos_plan(["modulos" => "redes"])));'))
    check('No se ofrece en la página de venta ni en el editor de planes (modulos_a_la_venta)', 'false', php('echo json_encode(isset(modulos_a_la_venta()["avisos_tukan"]));'))
    php(f'cambiar_modulos_cuenta(fila("SELECT * FROM ligas WHERE id = {N1}"), [], ["avisos_tukan"], ["por" => "prueba"]);')
    pg.reload()
    check('Con el módulo apagado el administrador no ve campanita ni ventana', [0, 0, 0], sin_avisos(pg))
    r = lista_a_mano(pg)
    check('…y la consulta a mano contesta vacío', [False, []], [r['activo'], r['items']])
    php(f'cambiar_modulos_cuenta(fila("SELECT * FROM ligas WHERE id = {N1}"), ["avisos_tukan"], [], ["por" => "prueba"]);')
    pg.reload()
    pg.wait_for_selector('#tkav-raiz:not([hidden])', timeout=8000)
    check('Vuelve a encenderlo y la campanita regresa', 1, pg.locator('.tkav-campana').count())
    check('Apagarlo no borró lo que ya había leído (sin ventana nueva)', 0, pg.locator('.tkav-modal').count())

    print('== Celular (390 px)')
    ctx9, pm = nueva(nav, 390, is_mobile=True, has_touch=True)
    entrar(pm, 'escuela@prueba.com')
    otro_dia(N2, 'escuela@prueba.com')
    pm.reload()
    pm.wait_for_selector('.tkav-modal', timeout=8000)
    caja = pm.locator('.tkav-modal').bounding_box()
    check('La ventana cabe en el celular', True, caja['x'] >= 0 and caja['x'] + caja['width'] <= 390 and pm.evaluate('document.documentElement.scrollWidth') <= 390)
    pm.screenshot(path=os.path.join(SALIDA, 'vocalia_ventana_390.png'))
    pm.click('.tkav-pie button')
    pm.click('.tkav-campana')
    caja = pm.locator('.tkav-panel').bounding_box()
    check('La lista de la campanita cabe en el celular', True, caja['x'] >= 0 and caja['x'] + caja['width'] <= 390)
    pm.screenshot(path=os.path.join(SALIDA, 'vocalia_campana_390.png'))

    print('== Lo que llega al Panel Tukán Central (estadística)')
    pg.goto(f'{BASE}/admin.php?p=inicio')
    pg.wait_for_timeout(800)
    pb.reload(); pb.wait_for_timeout(800)
    filas = sqlite3.connect(CENTRAL_DB).execute('SELECT count(*) FROM avisos_entregas').fetchone()[0]
    check('El Panel recibió las entregas de los administradores (hay filas en avisos_entregas)', True, filas >= 3)

    print('== El Panel Tukán Central caído: TuAcademia sigue normal')
    os.kill(CENTRAL_PID, signal.SIGTERM)
    time.sleep(0.5)
    for f in os.listdir(AVISOS_DIR):
        if f.startswith('copia_') or f == 'panel.json':
            os.remove(os.path.join(AVISOS_DIR, f))   # sin copia guardada: peor caso
    ctx10, pk = nueva(nav)
    entrar(pk, 'liga@prueba.com')
    check('El panel abre normal (Inicio) aunque el Panel no conteste', True, pk.locator('.tk-contenido').count() == 1)
    pk.wait_for_timeout(1500)
    check('No sale ninguna ventana ni error en pantalla', 0, pk.locator('.tkav-modal').count())
    pk.goto(f'{BASE}/admin.php?p=equipos')
    check('Y las demás pantallas siguen funcionando', True, pk.locator('.tk-contenido').count() == 1)
    nav.close()

check('Sin errores de JavaScript ni de la política de seguridad en el navegador', [], [e for e in errores if 'Failed to load resource' not in e])
print(f'\n{"FALLARON " + str(len(fallas)) + ": " + " | ".join(fallas) if fallas else "TODO BIEN: " + str(ok) + " pruebas"}')
sys.exit(1 if fallas else 0)
