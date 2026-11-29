#!/usr/bin/env python3
"""
Pruebas de las operaciones de SOLO LECTURA del bot de soporte (29 nov 2026): consultar_clases_hoy y consultar_deudores,
por «ejecutar» firmado v2 contra php -S (igual que prueba_central_v2.py).

Antes:  TA_PUERTO=8272 TA_SIM=8273 bash pruebas/v38/reiniciar.sh
Correr: TA_PUERTO=8272 python3 pruebas/tukan_central/prueba_central_lectura.py

Prueba: ok y resultado.mensajes (lista de textos de WhatsApp, cada uno ≤ 3500 letras, ≤ 6); clases del día con alumno, profesor y estado;
fecha opcional; academia sin clases / sin deudores → «No hay …»; deudores ordenados y con total; acotado a la academia del cliente;
operación desconocida rechazada; cliente que no existe → 404; firma mala → 401; que NINGUNA tabla del negocio cambie.
"""
import base64, hashlib, hmac, json, os, re, secrets, subprocess, sys, time
from datetime import date, timedelta
import requests

PUERTO = os.environ.get('TA_PUERTO', '8196')
B = 'http://127.0.0.1:' + PUERTO + '/'
DIR = os.path.dirname(os.path.abspath(__file__))
REPO = os.path.dirname(os.path.dirname(DIR))
ENV = os.path.join(REPO, 'data', 'tukan_central.env')
SECRETO = secrets.token_hex(32)
INST = 'academia'
ok, fallos = 0, []


def chk(cond, nombre):
    global ok
    if cond:
        ok += 1
    else:
        fallos.append(nombre)
        print('FALLA:', nombre)


def php(codigo):
    r = subprocess.run(['php', '-r', 'require "app/bootstrap.php"; ' + codigo], cwd=REPO, capture_output=True, text=True)
    if r.returncode != 0 or re.search(r'(Fatal error|Warning:|Uncaught|Parse error)', r.stdout + r.stderr):
        print('PHP CLI:', r.stdout[-1500:], r.stderr[-1500:])
    return r.stdout.strip()


def b64(b):
    return base64.urlsafe_b64encode(b).decode().rstrip('=')


def token2(tipo, cuerpo, secreto=None):
    ahora = int(time.time())
    p = {'v': 2, 'tipo': tipo, 'inst': INST, 'email': 'dimitry+lectura@tukanec.com', 'nombre': 'Dimitry', 'rol': 'dueno', 'iat': ahora,
         'exp': ahora + 30, 'nonce': secrets.token_hex(16), 'bh': b64(hashlib.sha256(cuerpo).digest())}
    a = b64(json.dumps(p, separators=(',', ':'), ensure_ascii=False).encode())
    return a + '.' + b64(hmac.new((secreto or SECRETO).encode(), a.encode(), hashlib.sha256).digest())


def ejecutar(accion, datos=None, cliente_id=None, secreto=None):
    cuerpo = {'operacion_id': secrets.token_hex(16), 'accion': accion, 'datos': datos or {}}
    if cliente_id is not None:
        cuerpo['cliente_id'] = str(cliente_id)
    raw = json.dumps(cuerpo, ensure_ascii=False).encode()
    ip = '10.%d.%d.%d' % (secrets.randbelow(250), secrets.randbelow(250), 1 + secrets.randbelow(250))
    r = requests.post(B + 'tukan_central.php', params={'accion': 'ejecutar'}, data=raw, timeout=30, allow_redirects=False,
                      headers={'Content-Type': 'application/json; charset=utf-8', 'X-Tukan-Token': token2('ejecutar', raw, secreto), 'CF-Connecting-IP': ip})
    try:
        return r, r.json()
    except Exception:
        return r, {}


def mensajes_ok(d):
    m = d.get('resultado', {}).get('mensajes')
    return isinstance(m, list) and 1 <= len(m) <= 6 and all(isinstance(x, str) and x and len(x) <= 3500 for x in m)


INST = php('echo tc_producto()[0];')
with open(ENV, 'w') as f:
    f.write('TUKAN_CENTRAL_ID=%s\nTUKAN_CENTRAL_SECRET=%s\nTUKAN_CENTRAL_URL=https://panel.tukanec.com\n' % (INST, SECRETO))

FIX = r'''
$d = fn(int $n) => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days'));
$pl = (int)valor("SELECT id FROM planes WHERE activo = 1 ORDER BY id LIMIT 1");
$ligas = [];
foreach (['A' => 'Academia Lectura Uno', 'B' => 'Academia Lectura Vacia', 'C' => 'Academia Lectura Otra', 'D' => 'Academia Lectura Sin Datos'] as $k => $n) {
    q("INSERT INTO ligas (nombre, slug, vence, es_prueba, activa, es_demo, creado, tipo, plan_id, ciudad) VALUES (?, ?, ?, 0, 1, 0, ?, 'escuela', ?, 'Quito')", [$n, 'lec-' . strtolower($k) . '-' . bin2hex(random_bytes(3)), $d(30), gmdate('Y-m-d H:i:s'), $pl]);
    $ligas[$k] = (int)db()->lastInsertId();
}
// las academias de prueba están en demo (con todos los módulos encendidos, entre ellos «clases particulares»)
q('UPDATE ligas SET es_prueba = 1 WHERE id IN (?, ?, ?)', [$ligas['A'], $ligas['C'], $ligas['D']]);
$al = function (int $lid, string $nom, string $ape, string $rep, string $tel) {
    q("INSERT INTO esc_alumnos (liga_id, nombres, apellidos, estado, representante_nombre, representante_telefono) VALUES (?, ?, ?, 'activo', ?, ?)", [$lid, $nom, $ape, $rep, $tel]);
    return (int)db()->lastInsertId();
};
$pr = function (int $lid, string $n) { q('INSERT INTO esc_profesores (liga_id, nombre) VALUES (?, ?)', [$lid, $n]); return (int)db()->lastInsertId(); };
$a1 = $al($ligas['A'], 'Sofía', 'Mora', 'Carmen Mora', '0991110001');
$a2 = $al($ligas['A'], 'Mateo', 'Rivas', 'Pedro Rivas', '0991110002');
$a3 = $al($ligas['A'], 'Lucía', 'Paz', '', '');
$a4 = $al($ligas['C'], 'Ajeno', 'Otra Academia', 'Rep Ajena', '0990000000');
$p1 = $pr($ligas['A'], 'Profe Andrea');
$dow = (int)date('N');
q("INSERT INTO acad_horario (liga_id, alumno_id, profesor_id, dia, hora_inicio, hora_fin, lugar, disciplina, activo) VALUES (?, ?, ?, ?, '15:00', '16:00', 'Sala 1', 'Piano', 1)", [$ligas['A'], $a1, $p1, $dow]);
q("INSERT INTO acad_horario (liga_id, alumno_id, profesor_id, dia, hora_inicio, hora_fin, lugar, disciplina, activo) VALUES (?, ?, ?, ?, '17:30', '', '', 'Guitarra', 1)", [$ligas['A'], $a2, $p1, $dow]);
q("INSERT INTO acad_horario (liga_id, alumno_id, profesor_id, dia, hora_inicio, hora_fin, lugar, disciplina, activo) VALUES (?, ?, ?, ?, '10:00', '', '', 'Canto', 1)", [$ligas['A'], $a3, $p1, ($dow % 7) + 1]);
q("INSERT INTO acad_horario (liga_id, alumno_id, profesor_id, dia, hora_inicio, hora_fin, lugar, disciplina, activo) VALUES (?, ?, NULL, ?, '09:00', '', '', 'Ajena', 1)", [$ligas['C'], $a4, $dow]);
q("INSERT INTO acad_clases (liga_id, alumno_id, profesor_id, fecha, hora, estado) VALUES (?, ?, ?, ?, '15:00', 'asistio')", [$ligas['A'], $a1, $p1, date('Y-m-d')]);
$cg = function (int $lid, int $aid, string $desc, float $m, float $dsc, string $vence, string $est) {
    q("INSERT INTO esc_cargos (liga_id, alumno_id, tipo, periodo, descripcion, monto, descuento, vence, estado) VALUES (?, ?, 'mensualidad', ?, ?, ?, ?, ?, ?)", [$lid, $aid, substr($vence, 0, 7), $desc, $m, $dsc, $vence, $est]);
};
$cg($ligas['A'], $a1, 'Pensión vieja', 40, 0, $d(-40), 'pendiente');
$cg($ligas['A'], $a1, 'Pensión pasada', 40, 0, $d(-10), 'pendiente');
$cg($ligas['A'], $a2, 'Pensión vencida', 50, 10, $d(-3), 'pendiente');
$cg($ligas['A'], $a3, 'Pensión por vencer', 40, 0, $d(3), 'pendiente');
$cg($ligas['A'], $a3, 'Pensión pagada', 40, 0, $d(-20), 'pagado');
$cg($ligas['C'], $a4, 'Pensión ajena vencida', 99, 0, $d(-30), 'pendiente');
// academia grande: muchos deudores para probar el corte de mensajes
for ($i = 1; $i <= 90; $i++) { $x = $al($ligas['B'], 'Alumno' . $i, 'Apellido Largo Numero ' . $i, 'Representante Con Nombre Largo ' . $i, '09911' . sprintf('%05d', $i)); $cg($ligas['B'], $x, 'Pensión', 30 + $i, 0, $d(-5), 'pendiente'); }
echo json_encode(['ligas' => $ligas, 'dow' => $dow]);
'''
fx = json.loads(php(FIX))
L = fx['ligas']

SNAP = r'''
$o = [];
foreach (filas("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $t) {
    $n = $t['name'];
    if (in_array($n, ['tukan_central_operaciones', 'tukan_nonces', 'intentos']) || str_contains($n, 'limite')) continue;
    $h = ''; foreach (filas('SELECT * FROM "' . $n . '"') as $f) $h .= json_encode($f);
    $o[$n] = md5($h);
}
echo json_encode($o);
'''
antes = json.loads(php(SNAP))

# --- consultar_clases_hoy ---
r, d = ejecutar('consultar_clases_hoy', {}, L['A'])
txt = '\n'.join(d.get('resultado', {}).get('mensajes', []))
chk(r.status_code == 200 and d.get('ok') is True and d.get('sin_cambios') is True and mensajes_ok(d), 'clases_hoy: ok, sin_cambios y mensajes de WhatsApp')
chk(d['resultado']['total'] == 2 and 'Sofía Mora' in txt and 'Mateo Rivas' in txt and 'Profe Andrea' in txt and 'Sala 1' in txt, 'clases_hoy: las 2 clases de hoy con alumno, profesor y lugar')
chk('Lucía' not in txt and 'Ajeno' not in txt, 'clases_hoy: no mezcla otro día ni otra academia')
chk('asistió' in txt and 'por dictar' in txt, 'clases_hoy: dice cuál ya se marcó y cuál falta')
chk(txt.index('15:00') < txt.index('17:30'), 'clases_hoy: ordenadas por hora')
manana = (date.today() + timedelta(days=1)).isoformat()
r, d = ejecutar('consultar_clases_hoy', {'fecha': manana}, L['A'])
chk(r.status_code == 200 and d['resultado']['total'] == 1 and 'Lucía Paz' in d['resultado']['mensajes'][0], 'clases_hoy: con fecha de otro día lista ese día')
r, d = ejecutar('consultar_clases_hoy', {}, L['D'])
chk(r.status_code == 200 and d['resultado']['total'] == 0 and 'No hay clases' in d['resultado']['mensajes'][0], 'clases_hoy: sin clases → «No hay clases…»')
r, d = ejecutar('consultar_clases_hoy', {'fecha': 'mañana'}, L['A'])
chk(r.status_code == 422 and d.get('codigo') == 'invalido', 'clases_hoy: fecha mala → 422 claro')
r, d = ejecutar('consultar_clases_hoy', {}, L['C'])
chk(d['resultado']['total'] == 1 and 'Ajeno' in d['resultado']['mensajes'][0] and 'Sofía' not in d['resultado']['mensajes'][0], 'clases_hoy: acotado a la academia del cliente')

# --- consultar_deudores ---
r, d = ejecutar('consultar_deudores', {}, L['A'])
txt = '\n'.join(d.get('resultado', {}).get('mensajes', []))
chk(r.status_code == 200 and d.get('ok') is True and d.get('sin_cambios') is True and mensajes_ok(d), 'deudores: ok, sin_cambios y mensajes de WhatsApp')
chk(d['resultado']['total'] == 2 and 'Sofía Mora' in txt and 'Mateo Rivas' in txt and 'Lucía' not in txt, 'deudores: solo los que tienen pagos VENCIDOS (no por vencer ni pagados)')
chk(abs(d['resultado']['total_vencido'] - 120.0) < 0.001 and '$120.00' in txt and '$80.00' in txt and '$40.00' in txt, 'deudores: sumas con descuento (80 + 40 = 120)')
chk(txt.index('Sofía') < txt.index('Mateo'), 'deudores: de mayor a menor deuda')
chk('Ajeno' not in txt, 'deudores: no mezcla otra academia')
r, d = ejecutar('consultar_deudores', {}, L['B'])
ms = d.get('resultado', {}).get('mensajes', [])
chk(r.status_code == 200 and d['resultado']['total'] == 90 and mensajes_ok(d) and len(ms) <= 6, 'deudores: 90 deudores → máximo 6 mensajes de 3500 letras o menos (%d mensajes)' % len(ms))
r, d = ejecutar('consultar_deudores', {}, L['C'])
chk(d['resultado']['total'] == 1 and 'Ajeno' in d['resultado']['mensajes'][0], 'deudores: acotado a su academia')
r, d = ejecutar('consultar_deudores', {}, L['D'])
chk(r.status_code == 200 and d['resultado']['total'] == 0 and 'No hay pagos vencidos' in d['resultado']['mensajes'][0], 'deudores: sin deudores → mensaje amable')

# --- seguridad y reglas ---
r, d = ejecutar('consultar_cosas_raras', {}, L['A'])
chk(r.status_code == 403 and d.get('codigo') == 'no_permitido', 'operación desconocida → 403 no_permitido')
r, d = ejecutar('consultar_deudores', {}, 999999)
chk(r.status_code == 404 and d.get('codigo') == 'no_encontrado', 'cliente que no existe → 404')
r, d = ejecutar('consultar_deudores', {})
chk(r.status_code == 422, 'sin cliente_id → 422')
r, d = ejecutar('consultar_deudores', {}, L['A'], secreto=secrets.token_hex(32))
chk(r.status_code == 401 and d.get('codigo') == 'firma', 'firma mala → 401')
cap = requests.post(B + 'tukan_central.php', params={'accion': 'capacidades'}, data=b'{}', headers={'Content-Type': 'application/json', 'X-Tukan-Token': token2('capacidades', b'{}'), 'CF-Connecting-IP': '10.9.9.9'}).json()
chk('consultar_clases_hoy' in cap.get('ejecutar', []) and 'consultar_deudores' in cap.get('ejecutar', []) and 'registrar_pago' in cap.get('ejecutar', []), 'capacidades: lista las operaciones nuevas y sigue con las de siempre')

# --- no cambió nada (todas las lecturas se repitieron con los mismos datos; se compara desde la foto anterior) ---
for k in ('consultar_clases_hoy', 'consultar_deudores'):
    for lid in L.values():
        ejecutar(k, {}, lid)
despues = json.loads(php(SNAP))
cambiadas = [t for t in despues if despues[t] != antes.get(t)]
chk(not cambiadas, 'NINGUNA tabla del negocio cambió con las lecturas (salvo la cuenta de pedidos por minuto y los nonces del conector) (cambiaron: %s)' % cambiadas)
n_ops = php('echo (int)valor("SELECT COUNT(*) FROM tukan_central_operaciones WHERE accion LIKE \'consultar_%\'");')
chk(int(n_ops or 0) >= 10, 'la operación queda en el registro de operaciones del conector (idempotencia)')

os.remove(ENV)
print()
print('Resultado: %d/%d bien' % (ok, ok + len(fallos)))
if fallos:
    print('Fallaron:', *fallos, sep='\n - ')
sys.exit(1 if fallos else 0)
