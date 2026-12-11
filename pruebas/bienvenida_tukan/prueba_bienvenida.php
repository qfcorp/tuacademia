<?php
/*
 * PRUEBA de la BIENVENIDA DE TUKÁN (11 dic 2026): el módulo «bienvenida_tukan» existe y va en todos los planes; el administrador de una cuenta
 * recién creada ve la ventana (id="tkb" y wa.me/593983662181) en la página interna; con una cuenta vieja (> 30 días), un árbitro o un perfil que
 * no es administrador, el súper, la demo, la liga de ejemplo del revisor o con el módulo apagado, no.
 * Correr (solo en un clon de pruebas; borra data/; sirve también con TA_PRODUCTO=ligas):  bash pruebas/v38/reiniciar.sh && php pruebas/bienvenida_tukan/prueba_bienvenida.php
 * Zona horaria de la prueba: TZ=America/Guayaquil (como el servidor).
 */
chdir(dirname(__DIR__, 2));
require 'app/bootstrap.php';

/* ---- Modo «hijo»: arma la página interna como esa persona y escribe SI o NO (usuario() guarda su resultado, por eso un proceso por caso). ---- */
if (($argv[1] ?? '') === 'hijo') {
    $_SESSION['uid'] = (int)$argv[2];
    if (($argv[3] ?? '') === 'ios') $GLOBALS['__forzar_app_ios'] = true;
    ob_start();
    pie_admin();
    $h = ob_get_clean();
    echo (str_contains($h, 'id="tkb"') && str_contains($h, 'wa.me/593983662181') ? 'SI' : 'NO') . (substr_count($h, 'id="tkb"') > 1 ? ' (REPETIDA)' : '');
    exit;
}

$ok = 0; $fallos = [];
function chk($c, $n) { global $ok, $fallos; if ($c) { $ok++; echo "  OK    $n\n"; } else { $fallos[] = $n; echo "  FALLA $n\n"; } return $c; }
function ve(int $uid, string $extra = ''): string { return trim((string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' hijo ' . $uid . ' ' . $extra . ' 2>&1')); }
function nueva(string $nombre, string $email, array $mas = []): array {
    $r = crear_liga_completa($mas + ['nombre' => $nombre, 'modalidad' => 'F7', 'admin_nombre' => 'Admin ' . $nombre, 'admin_email' => $email, 'admin_clave' => 'clave12345', 'tipo' => 'liga', 'vence' => date('Y-m-d', strtotime('+90 days'))]);
    return ['liga' => (int)$r['liga_id'], 'uid' => (int)valor('SELECT id FROM usuarios WHERE email = ?', [$email])];
}

echo "== El módulo ==\n";
chk(isset(modulos_sistema()['bienvenida_tukan']) && modulos_sistema()['bienvenida_tukan'][1] === 'Bienvenida de Tukán', 'el módulo bienvenida_tukan está en el sistema con su nombre');
chk(in_array('bienvenida_tukan', modulos_incluidos_siempre(), true), 'va en modulos_incluidos_siempre()');
chk(!isset(modulos_a_la_venta()['bienvenida_tukan']), 'no se ofrece ni se compara al vender (landing, planes)');
chk((float)(modulos_de_fabrica()['bienvenida_tukan'][0] ?? -1) === 0.0, 'sin precio');
foreach (['*', '-', 'vocalia', ''] as $lista) chk(in_array('bienvenida_tukan', modulos_plan(['modulos' => $lista]), true), "va en un plan con la lista de módulos «{$lista}»");
foreach (filas('SELECT * FROM planes') as $pl) chk(in_array('bienvenida_tukan', modulos_plan($pl), true), 'va en el plan «' . $pl['nombre'] . '»');
foreach (['en', 'fr', 'pt', 'it'] as $i) chk(tr('Bienvenida de Tukán', $i) !== 'Bienvenida de Tukán', "el nombre del módulo está traducido ($i)");
chk(str_contains((string)file_get_contents('app/layout.php'), 'tukan_bienvenida_html()'), 'pie_admin() dibuja la bienvenida');

echo "== Cuenta recién creada ==\n";
$a = nueva('Liga Bienvenida Nueva', 'nueva@prueba.com');
chk(modulo_activo(fila('SELECT * FROM ligas WHERE id = ?', [$a['liga']]), 'bienvenida_tukan'), 'la cuenta nueva tiene el módulo encendido');
chk(ve($a['uid']) === 'SI', 'el administrador de una cuenta nueva ve la ventana (id="tkb" y wa.me/593983662181)');
chk(ve($a['uid'], 'ios') === 'SI', 'en la app de iPhone también se muestra (es soporte, no una compra)');
$escuela = nueva('Escuela Bienvenida Nueva', 'escuela@bienvenida.com', ['tipo' => 'escuela']);
chk(ve($escuela['uid']) === 'SI', 'una escuela nueva también');

echo "== Quién NO la ve ==\n";
q("UPDATE ligas SET creado = datetime('now', '-45 days') WHERE id = ?", [$a['liga']]);
chk(ve($a['uid']) === 'NO', 'cuenta vieja (creada hace 45 días): no');
q("UPDATE ligas SET creado = datetime('now', '-29 days') WHERE id = ?", [$a['liga']]);
chk(ve($a['uid']) === 'SI', 'cuenta de hace 29 días: todavía sí');
q("UPDATE ligas SET creado = datetime('now') WHERE id = ?", [$a['liga']]);
q("INSERT INTO usuarios (nombre, email, clave, rol, liga_id) VALUES (?,?,?,?,?)", ['Arturo Árbitro', 'arbitro@bienvenida.com', password_hash('clave12345', PASSWORD_DEFAULT), 'arbitro', $a['liga']]);
chk(ve((int)valor('SELECT id FROM usuarios WHERE email = ?', ['arbitro@bienvenida.com'])) === 'NO', 'árbitro: no');
q("INSERT INTO usuarios (nombre, email, clave, rol, liga_id, perfil) VALUES (?,?,?,?,?,?)", ['Carla Consulta', 'consulta@bienvenida.com', password_hash('clave12345', PASSWORD_DEFAULT), 'liga', $a['liga'], 'consulta']);
chk(ve((int)valor('SELECT id FROM usuarios WHERE email = ?', ['consulta@bienvenida.com'])) === 'NO', 'empleado de la liga (perfil que no es administrador): no');
$super = (int)valor("SELECT id FROM usuarios WHERE rol = 'super' LIMIT 1");
chk($super > 0 && ve($super) === 'NO', 'el súper (sin cuenta en trabajo): no');
$d = nueva('Liga Demo Bienvenida', 'demo@bienvenida.com');
q('UPDATE ligas SET es_demo = 1 WHERE id = ?', [$d['liga']]);
chk(ve($d['uid']) === 'NO', 'demo del sistema: no');
$r = nueva('Liga Ejemplo Tukán', 'revisor@bienvenida.com', ['slug' => REVISOR_GOOGLE_SLUG]);
chk(ve($r['uid']) === 'NO', 'liga de ejemplo del revisor de Google: no');
cambiar_modulos_cuenta(fila('SELECT * FROM ligas WHERE id = ?', [$a['liga']]), [], ['bienvenida_tukan'], ['por' => 'prueba']);   // como lo apaga el Panel / Ligas → Editar
chk(!modulo_activo(fila('SELECT * FROM ligas WHERE id = ?', [$a['liga']]), 'bienvenida_tukan'), 'se puede apagar por cuenta (cambiar_modulos_cuenta)');
chk(ve($a['uid']) === 'NO', 'con el módulo apagado: no');
cambiar_modulos_cuenta(fila('SELECT * FROM ligas WHERE id = ?', [$a['liga']]), ['bienvenida_tukan'], [], ['por' => 'prueba']);
chk(ve($a['uid']) === 'SI', 'al encenderlo otra vez: sí');

echo "== La pieza ==\n";
chk(str_contains((string)shell_exec(escapeshellarg(PHP_BINARY) . ' app/tukan_bienvenida.php probar 2>&1'), 'BIENVENIDA: FUNCIONA'), 'php app/tukan_bienvenida.php probar → BIENVENIDA: FUNCIONA');

echo "\n$ok pruebas bien, " . count($fallos) . " con falla\n";
foreach ($fallos as $f) echo "  - $f\n";
exit($fallos ? 1 : 0);
