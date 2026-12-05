<?php
declare(strict_types=1);
/**
 * Panel Tukán Central DE MENTIRA para probar los Avisos de Tukán (pruebas/avisos/prueba_avisos.sh). Imita a public/avisos_api.php del Panel:
 * responde FIRMADO (X-Tukan-Firma: sha256=HMAC(secreto, "avisos|<inst>|" + cuerpo)) con el nonce del pedido, y anota los clics.
 * Variables: AV_SECRETO (el secreto del programa), AV_ESTADO (carpeta de pruebas: pedidos.log, eventos.log).
 * Con AV_ESTADO/urgente existente, el aviso es urgente. No verifica el token (eso lo prueba el Panel); sí exige el encabezado.
 */
$secreto = (string) getenv('AV_SECRETO');
$estado = (string) getenv('AV_ESTADO');
$cuerpo = (string) file_get_contents('php://input');
$token = (string) ($_SERVER['HTTP_X_TUKAN_TOKEN'] ?? '');
$partes = explode('.', $token);
$p = count($partes) === 2 ? json_decode((string) base64_decode(strtr($partes[0], '-_', '+/')), true) : null;
if (!is_array($p) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(401); exit('{"ok":false}'); }
$b = json_decode($cuerpo, true) ?: [];
$base = ['ok' => true, 'protocolo' => 2, 'inst' => $p['inst'], 'pedido' => $p['nonce'], 'generado' => date('c')];
if (($b['accion'] ?? '') === 'pendientes') {
    @file_put_contents("$estado/pedidos.log", json_encode(['cliente' => $b['cliente'] ?? '', 'plan' => $b['plan'] ?? '', 'admin' => $b['admin'] ?? '']) . "\n", FILE_APPEND);
    $urgente = is_file("$estado/urgente");
    $r = $base + ['avisos' => [['id' => 7, 'tipo' => $urgente ? 'urgente' : 'novedad', 'como' => 'ventana', 'titulo' => 'Aviso de prueba Tukán',
        'texto' => 'Texto de <b>prueba</b>.', 'imagen' => null, 'boton' => null, 'inicio' => date('c'), 'vence' => null, 'urgente' => $urgente, 'leido' => false]],
        'ventana' => 7, 'franjas' => [], 'no_leidos' => 1];
} else {
    @file_put_contents("$estado/eventos.log", json_encode($b['eventos'] ?? []) . "\n", FILE_APPEND);
    $r = $base + ['anotados' => count($b['eventos'] ?? [])];
}
$json = json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
header('Content-Type: application/json; charset=utf-8');
header('X-Tukan-Firma: sha256=' . hash_hmac('sha256', 'avisos|' . $p['inst'] . '|' . $json, $secreto));
echo $json;
