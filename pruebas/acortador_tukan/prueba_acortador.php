<?php
/*
 * PRUEBA de 🔗 ACHICAR ENLACES (12 dic 2026): pieza compartida app/tukan_acortador.php (sin cambios) + app/acortador_tukan.php, con un acortador
 * YOURLS DE MENTIRA (pruebas/acortador_tukan/acortador_falso.php): nunca se llama al de verdad. La configuración va en data/tukan-acortador.env,
 * como en el servidor con Docker (vps/conectar_acortador.sh).
 * Comprueba: el módulo «acortador» (en todos los planes, sin precio, traducido); GET admin.php?p=acortador muestra la pantalla dentro del panel
 * (Ajustes solo el administrador); POST sin token → JSON 403; POST con token achica; el menú y el botón bajo las cajas de texto; con el módulo
 * apagado: sin menú, sin pantalla y POST 403; un correo a una cuenta con enlace largo sale achicado y uno con contraseña / accesos NO.
 * Correr (solo en un clon de pruebas; borra data/):  bash pruebas/v38/reiniciar.sh && php pruebas/acortador_tukan/prueba_acortador.php
 * Usa el servidor web de reiniciar.sh (TA_PUERTO, por defecto 8196).
 */
chdir(dirname(__DIR__, 2));
require 'app/bootstrap.php';

/* ---- Modo «hijo»: el correo como lo arma enviar_correo() (un proceso aparte para leer la configuración nueva) ---- */
if (($argv[1] ?? '') === 'correo') {
    [$p, $b] = acortador_tukan_correo($argv[2], [$argv[3]], ['Abrir', $argv[3]], (int)$argv[4] ?: null);
    echo json_encode(['p' => $p, 'b' => $b], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$ok = 0; $fallos = [];
function chk($c, $n) { global $ok, $fallos; if ($c) { $ok++; echo "  OK    $n\n"; } else { $fallos[] = $n; echo "  FALLA $n\n"; } return $c; }
$BASE = 'http://127.0.0.1:' . (getenv('TA_PUERTO') ?: '8196') . '/';
$TMP = sys_get_temp_dir() . '/ta_acortador_' . getmypid();
@mkdir($TMP);
$jar = "$TMP/jar";
function web(string $ruta, ?array $post = null, array $cab = []): array {
    global $BASE, $jar;
    $c = curl_init($BASE . $ruta);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_HTTPHEADER => $cab, CURLOPT_TIMEOUT => 30]);
    if ($post !== null) { curl_setopt($c, CURLOPT_POST, true); curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $t = (string)curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c);
    return [$code, $t];
}
function entrar(string $email): bool {
    global $jar; @unlink($jar);
    [, $h] = web('admin.php?p=login');
    preg_match('/name="csrf" value="([^"]+)"/', $h, $m);
    [, $h] = web('admin.php?p=login', ['csrf' => $m[1] ?? '', 'email' => $email, 'clave' => 'clave12345']);
    return str_contains(mb_strtolower($h), 'salir');
}
function pedir(array $datos): array { [$c, $t] = web('admin.php?p=acortador', $datos, ['X-Requested-With: XMLHttpRequest', 'Accept: application/json']); return [$c, json_decode($t, true), $t]; }
function token(string $h): string { return preg_match('/data-csrf="([^"]+)"/', $h, $m) ? $m[1] : ''; }
function correo(string $asunto, string $url, int $liga): array { return json_decode((string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' correo ' . escapeshellarg($asunto) . ' ' . escapeshellarg($url) . ' ' . $liga . ' 2>&1'), true) ?: []; }
$CORTO = '~https://(ir\.tukansoftware\.com|ec\.qfproducciones\.com|ir\.qfcorp\.pro)/[a-km-np-z2-9]{7}~';
$LARGO = 'https://www.google.com/maps/place/Estadio+Olimpico+Atahualpa/@-0.1771,-78.4767,17z/data=partido-123';

/* acortador de mentira + la configuración en data/ (como el contenedor de Docker) */
$s = stream_socket_server('tcp://127.0.0.1:0'); $n = stream_socket_get_name($s, false); fclose($s); $PA = (int)substr($n, strrpos($n, ':') + 1);
$proc = proc_open(['env', 'YF_DATOS=' . "$TMP/yourls.json", 'YF_TOKEN=TokenPrueba2026', PHP_BINARY, '-S', "127.0.0.1:$PA", 'pruebas/acortador_tukan/acortador_falso.php'], [1 => ['file', "$TMP/yf.log", 'a'], 2 => ['file', "$TMP/yf.log", 'a']], $tubos);
for ($i = 0; $i < 80 && !@fsockopen('127.0.0.1', $PA); $i++) usleep(100000);
file_put_contents('data/tukan-acortador.env', "TUKAN_ACORTADOR_URL=http://127.0.0.1:$PA\nTUKAN_ACORTADOR_TOKEN=TokenPrueba2026\n");
$fin = function () use ($proc, $TMP) { $st = proc_get_status($proc); if ($st['running']) { posix_kill($st['pid'], SIGTERM); } proc_close($proc); @unlink('data/tukan-acortador.env'); };
register_shutdown_function(function () use (&$fin) { $fin(); });   // también si la prueba se cae a la mitad

echo "== La pieza ==\n";
chk(hash_file('sha256', 'app/tukan_acortador.php') === 'd2bb77135e489c7f05844770e0c3b3e0c39e6b04c409ecebd3cf784e16d702d5', 'app/tukan_acortador.php es la versión 1.1 de tukan-central, sin cambios');
chk(str_contains((string)shell_exec('TUKAN_ACORTADOR_ENV=data/tukan-acortador.env ' . escapeshellarg(PHP_BINARY) . ' app/tukan_acortador.php probar 2>&1'), 'ACORTADOR: FUNCIONA'), 'php app/tukan_acortador.php probar (con data/tukan-acortador.env) → ACORTADOR: FUNCIONA');
chk(acortador_tukan_env() === RAIZ . '/data/tukan-acortador.env', 'lee data/tukan-acortador.env (lo que ve el contenedor)');

echo "== El módulo ==\n";
chk((modulos_sistema()['acortador'][1] ?? '') === 'Achicar enlaces' && (modulos_sistema()['acortador'][0] ?? '') === '🔗', 'el módulo acortador está en el sistema («🔗 Achicar enlaces»)');
chk(in_array('acortador', modulos_incluidos_siempre(), true), 'va en modulos_incluidos_siempre()');
chk((float)(modulos_de_fabrica()['acortador'][0] ?? -1) === 0.0, 'sin precio');
foreach (filas('SELECT * FROM planes') as $pl) chk(in_array('acortador', modulos_plan($pl), true), 'va en el plan «' . $pl['nombre'] . '»');
foreach (['en' => 'Shorten links', 'fr' => 'Raccourcir les liens', 'pt' => 'Encurtar links', 'it' => 'Accorcia link'] as $i => $t) chk(tr('Achicar enlaces', $i) === $t, "nombre traducido ($i: $t)");
$liga = fila("SELECT * FROM ligas WHERE nombre = 'Liga Prueba Play'");
chk($liga && modulo_activo($liga, 'acortador'), 'la liga de prueba lo tiene encendido');

echo "== El administrador de la liga ==\n";
chk(entrar('liga@prueba.com'), 'entra');
[$c, $h] = web('admin.php');
chk(str_contains($h, 'admin.php?p=acortador'), 'menú: 🔗 Achicar enlaces');
chk(str_contains($h, 'data-modo="barra"'), 'botón bajo las cajas de texto (script de la pieza en pie_admin)');
[$c, $h] = web('admin.php?p=acortador');
chk($c === 200 && str_contains($h, 'id="tka-pantalla"'), 'GET admin.php?p=acortador muestra la pantalla');
chk(str_contains($h, 'class="tarjeta"') && str_contains($h, '<!--notr-->'), 'dentro del diseño del panel (tarjeta) y fuera del traductor');
chk(str_contains($h, 'id="tka-ajustes"'), 'con los Ajustes (administrador)');
chk(str_contains($h, 'data-url="admin.php?p=acortador"') && str_contains($h, 'data-campo="csrf"'), 'pide a admin.php?p=acortador con el campo csrf');
$T = token($h);
[$c, $j] = pedir(['accion' => 'achicar', 'url' => $LARGO]);
chk($c === 403 && ($j['ok'] ?? null) === false, 'POST sin token → 403 en JSON (no una página)');
[$c, $j] = pedir(['csrf' => 'malo', 'accion' => 'achicar', 'url' => $LARGO]);
chk($c === 403 && ($j['ok'] ?? null) === false, 'POST con token malo → 403 en JSON');
[$c, $j] = pedir(['csrf' => $T, 'accion' => 'achicar', 'url' => $LARGO]);
chk($c === 200 && ($j['ok'] ?? null) === true && preg_match($CORTO . 'A', (string)($j['corto'] ?? '')), 'POST con token achica (' . ($j['corto'] ?? '?') . ')');
chk((int)valor("SELECT count(*) FROM tukan_acortador_enlaces WHERE cliente_ref = ?", [(string)$liga['id']]) === 1, 'queda en el historial de ESA cuenta');
[$c, $j] = pedir(['csrf' => $T, 'accion' => 'ajustes', 'dominio_def' => 'ec.qfproducciones.com', 'boton' => '1', 'auto_whatsapp' => '1', 'auto_correo' => '1']);
chk(($j['ok'] ?? null) === true, 'guarda los Ajustes');
chk((int)valor("SELECT count(*) FROM bitacora WHERE descripcion LIKE '%Achicar enlaces%'") >= 1, 'los Ajustes quedan en la bitácora');

echo "== Un empleado de la liga (no administrador) ==\n";
q("INSERT INTO usuarios (nombre, email, clave, rol, liga_id, perfil) VALUES (?,?,?,?,?,?)", ['Carla Consulta', 'consulta@acortador.com', password_hash('clave12345', PASSWORD_DEFAULT), 'liga', $liga['id'], 'consulta']);
chk(entrar('consulta@acortador.com'), 'entra');
[$c, $h] = web('admin.php?p=acortador');
chk(str_contains($h, 'id="tka-pantalla"') && !str_contains($h, 'id="tka-ajustes"'), 've la pantalla, sin los Ajustes');
[$c, $j] = pedir(['csrf' => token($h), 'accion' => 'texto', 'texto' => "Ubicación: $LARGO&x=1"]);
chk(($j['ok'] ?? null) === true && str_contains((string)($j['texto'] ?? ''), 'https://ec.qfproducciones.com/'), 'achica un texto con la dirección elegida por el administrador');
[$c, $j] = pedir(['csrf' => token($h), 'accion' => 'ajustes', 'dominio_def' => 'ir.qfcorp.pro']);
chk(($j['ok'] ?? null) === false, 'Ajustes → no (solo el administrador)');

echo "== Correos de enviar_correo() ==\n";
chk(str_contains((string)file_get_contents('app/v33.php'), 'acortador_tukan_correo($asunto, $parrafos, $boton, $liga_id)'), 'enviar_correo() pasa por acortador_tukan_correo()');
$r = correo('Resultados de la fecha 3', "$LARGO&c=1", (int)$liga['id']);
chk(preg_match($CORTO, (string)($r['p'][0] ?? '')) && !str_contains((string)($r['p'][0] ?? ''), 'c=1'), 'correo a la cuenta con enlace largo: sale achicado');
chk(preg_match($CORTO . 'A', (string)($r['b'][1] ?? '')) === 1, '...también el botón');
$r = correo('Recuperar su contraseña', "$LARGO&token=abc", (int)$liga['id']);
chk(str_contains((string)($r['p'][0] ?? ''), 'token=abc'), 'correo de contraseña: NO se achica');
$r = correo('Bienvenido a TuAcademia: accesos de Liga Prueba Play', "$LARGO&c=2", (int)$liga['id']);
chk(str_contains((string)($r['p'][0] ?? ''), 'c=2'), 'correo de bienvenida con los accesos (lleva la contraseña): NO se achica');
$r = correo('Nueva solicitud de demo', "$LARGO&c=3", 0);
chk(str_contains((string)($r['p'][0] ?? ''), 'c=3'), 'correo sin cuenta (al equipo): sale igual');

echo "== Módulo apagado ==\n";
cambiar_modulos_cuenta(fila('SELECT * FROM ligas WHERE id = ?', [$liga['id']]), [], ['acortador'], ['por' => 'prueba']);   // como lo apaga el Panel / Ligas → Editar
chk(!modulo_activo(fila('SELECT * FROM ligas WHERE id = ?', [$liga['id']]), 'acortador'), 'se apaga por cuenta (cambiar_modulos_cuenta)');
chk(entrar('liga@prueba.com'), 'entra el administrador');
[$c, $h] = web('admin.php');
chk(!str_contains($h, 'admin.php?p=acortador'), 'sin el menú');
chk(!str_contains($h, 'data-modo="barra"'), 'sin el botón bajo las cajas');
preg_match('/name="csrf" value="([^"]+)"/', $h, $m);
[$c, $h2] = web('admin.php?p=acortador');
chk(!str_contains($h2, 'id="tka-pantalla"'), 'sin la pantalla (lo manda a Mi plan)');
[$c, $j] = pedir(['csrf' => $m[1] ?? '', 'accion' => 'achicar', 'url' => $LARGO]);
chk($c === 403 && ($j['ok'] ?? null) === false, 'POST con token → 403 en JSON');
$r = correo('Resultados de la fecha 4', "$LARGO&c=4", (int)$liga['id']);
chk(str_contains((string)($r['p'][0] ?? ''), 'c=4'), 'correo: sale con el enlace largo');
cambiar_modulos_cuenta(fila('SELECT * FROM ligas WHERE id = ?', [$liga['id']]), ['acortador'], [], ['por' => 'prueba']);
[$c, $h] = web('admin.php?p=acortador');
chk(str_contains($h, 'id="tka-pantalla"'), 'al encenderlo otra vez vuelve la pantalla');

echo "== El acortador caído no rompe nada ==\n";
$fin(); $fin = fn() => null;
file_put_contents('data/tukan-acortador.env', "TUKAN_ACORTADOR_URL=http://127.0.0.1:$PA\nTUKAN_ACORTADOR_TOKEN=TokenPrueba2026\n");
$r = correo('Resultados de la fecha 5', "$LARGO&c=5", (int)$liga['id']);
chk(str_contains((string)($r['p'][0] ?? ''), 'c=5'), 'correo con el acortador caído: sale igual con el enlace largo');
[$c, $h] = web('admin.php');
chk($c === 200 && str_contains(mb_strtolower($h), 'salir'), 'el panel sigue abriendo');
@unlink('data/tukan-acortador.env');
array_map('unlink', glob("$TMP/*") ?: []); @rmdir($TMP);

echo "\n$ok pruebas bien, " . count($fallos) . " con falla\n";
foreach ($fallos as $f) echo "  - $f\n";
exit($fallos ? 1 : 0);
