<?php
declare(strict_types=1);
/**
 * (12 dic 2026) Acortador YOURLS FALSO para las pruebas de «🔗 Achicar enlaces» (pieza tukan_acortador.php). Nunca habla con el de verdad.
 * Servirlo con:  YF_DATOS=/tmp/x.json YF_TOKEN=Token123456 php -S 127.0.0.1:PUERTO acortador_falso.php
 * y apuntar la pieza a él con TUKAN_ACORTADOR_URL=http://127.0.0.1:PUERTO y TUKAN_ACORTADOR_TOKEN=Token123456.
 * Contesta /yourls-api.php (action=shorturl | db-stats) y guarda los enlaces en YF_DATOS (JSON). Si existe el archivo YF_CAIDO responde 500.
 */
$datos = (string) getenv('YF_DATOS');
header('Content-Type: application/json');
if (is_file((string) getenv('YF_CAIDO'))) { http_response_code(500); echo '{"error":"caido"}'; exit; }
if (!str_ends_with(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '', '/yourls-api.php')) { http_response_code(404); echo '{}'; exit; }
if (($_REQUEST['signature'] ?? '') !== getenv('YF_TOKEN')) { http_response_code(403); echo '{"message":"Please log in","errorCode":403}'; exit; }
$h = fopen($datos . '.lock', 'c'); flock($h, LOCK_EX);
$db = is_file($datos) ? (json_decode((string) file_get_contents($datos), true) ?: []) : [];
$accion = (string) ($_REQUEST['action'] ?? '');
if ($accion === 'db-stats') { echo json_encode(['db-stats' => ['total_links' => (string) count($db), 'total_clicks' => '0'], 'statusCode' => 200]); exit; }
if ($accion !== 'shorturl') { http_response_code(400); echo '{"message":"Unknown action"}'; exit; }
$url = (string) ($_REQUEST['url'] ?? ''); $kw = strtolower((string) ($_REQUEST['keyword'] ?? ''));
foreach ($db as $k => $u) { if ($u === $url) { http_response_code(409); echo json_encode(['status' => 'fail', 'code' => 'error:url', 'url' => ['keyword' => $k, 'url' => $u], 'message' => 'already exists', 'statusCode' => 409]); exit; } }
if (isset($db[$kw]) || in_array($kw, ['admin', 'api'], true)) { http_response_code(400); echo json_encode(['status' => 'fail', 'code' => 'error:keyword', 'message' => "Short URL $kw already exists", 'statusCode' => 400]); exit; }
$db[$kw] = $url; file_put_contents($datos, json_encode($db));
echo json_encode(['status' => 'success', 'url' => ['keyword' => $kw, 'url' => $url], 'message' => 'added', 'statusCode' => 200]);
