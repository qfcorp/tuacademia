<?php
/*
 * (12 dic 2026) 🔗 ACHICAR ENLACES con el acortador propio de Tukán (YOURLS): ir.tukansoftware.com, ec.qfproducciones.com o ir.qfcorp.pro.
 * Esta es la CONEXIÓN de TuAcademia con la pieza compartida app/tukan_acortador.php (copia SIN CAMBIOS de tukan-central/compartido;
 * guía: compartido/LEEME_ACORTADOR.md). Se conecta igual que la Bienvenida de Tukán (app/bienvenida_tukan.php).
 *
 *  - Pantalla: Mi cuenta → 🔗 Achicar enlaces (admin.php?p=acortador; app/admin/acortador.php). GET = pantalla; POST = pedidos JSON (campo «csrf»).
 *  - Botón «🔗 Achicar enlaces» bajo las cajas de texto y botones «Enviar por WhatsApp» achicados: pie_admin() (app/layout.php).
 *  - Correos: enviar_correo() (app/v33.php) achica los enlaces de los correos a una cuenta ($liga_id), salvo los que llevan contraseña o códigos.
 *  - La cuenta («cliente» de la pieza) es la liga / escuela / academia en trabajo; cualquier perfil de la cuenta la usa; los Ajustes los cambia
 *    el administrador de la cuenta o el superadministrador.
 *  - El módulo «acortador» (precio 0, en todos los planes: modulos_incluidos_siempre() de app/avisos_tukan.php) se apaga por cuenta.
 *  - En la app de iPhone se ve igual (es una herramienta, no una venta).
 *  - Textos de la pantalla: dentro de la pieza (es, en, fr, pt, it). Nombre y descripción del módulo: app/idiomas/acortador.php.
 *  - Configuración del servidor (Docker): el contenedor solo ve /var/www/…, así que se guarda en data/tukan-acortador.env
 *    (sudo bash vps/conectar_acortador.sh). Orden: variables TUKAN_ACORTADOR_URL / TUKAN_ACORTADOR_TOKEN del contenedor, TUKAN_ACORTADOR_ENV,
 *    'tukan_acortador_env' de app/config.php, data/tukan-acortador.env y por último /etc/tukan-acortador.env. Sin nada: todo sale con el enlace largo.
 */

require_once __DIR__ . '/tukan_acortador.php';

/** Archivo de configuración del acortador para este servidor (null = el de siempre, /etc/tukan-acortador.env). */
function acortador_tukan_env(): ?string
{
    if ((string)getenv('TUKAN_ACORTADOR_ENV') !== '') return (string)getenv('TUKAN_ACORTADOR_ENV');
    $cfg = defined('CFG') ? (string)(CFG['tukan_acortador_env'] ?? '') : '';
    if ($cfg !== '') return $cfg;
    $datos = RAIZ . '/data/tukan-acortador.env';
    return is_file($datos) ? $datos : null;
}

/** ¿Quien mira cambia los Ajustes? El administrador de la cuenta o el superadministrador. */
function acortador_tukan_admin(): bool
{
    $u = usuario();
    if (!$u) return false;
    return es_super() || (($u['rol'] ?? '') === 'liga' && ($u['perfil'] ?? 'admin') === 'admin');
}

/** ¿La cuenta en trabajo tiene el módulo encendido? */
function acortador_tukan_activo(): bool
{
    $l = liga_trabajo();
    return $l !== null && modulo_activo($l, 'acortador');
}

function acortador_tukan_configurar(): void
{
    $o = [
        'programa'   => marca(),
        'pdo'        => fn() => db(),
        'cliente'    => function (): ?string { $l = liga_trabajo(); return $l ? (string)$l['id'] : null; },
        'usuario'    => function (): ?string { $u = usuario(); return $u ? (string)$u['id'] : null; },
        'activo'     => fn(): bool => acortador_tukan_activo(),   // la pieza solo llama Closure o [objeto, método], no nombres sueltos
        'admin'      => fn(): bool => acortador_tukan_admin(),
        'url'        => 'admin.php?p=acortador',
        'csrf'       => fn(): string => PHP_SAPI === 'cli' ? '' : csrf_token(),
        'csrf_campo' => 'csrf',
        'idioma'     => fn(): string => idioma_actual(),   // TuAcademia tiene su propio traductor (v28): no usa tukan_idioma_actual()
    ];
    if (($env = acortador_tukan_env()) !== null) $o['env'] = $env;
    tukan_acortador_config($o);
}

/**
 * POST de la pantalla (antes de csrf_verificar() de public/admin.php): token malo, sin sesión, módulo apagado o perfil sin acceso → JSON, nunca una página.
 * Si todo está bien no hace nada y sigue el camino normal (app/admin/acortador.php contesta el JSON).
 */
function acortador_tukan_revisar_post(): void
{
    $t = $_POST['csrf'] ?? '';
    $mal = null;
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) $mal = [403, 'Formulario vencido. Recargue la página e intente de nuevo.'];
    elseif (!usuario()) $mal = [401, 'Su sesión terminó. Vuelva a entrar.'];
    elseif (!es_super() && !acortador_tukan_activo()) $mal = [403, tukan_acortador_t('apagado')];
    if ($mal === null) return;
    http_response_code($mal[0]);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $mal[1]], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * En la app de iPhone no se muestra el WhatsApp de Tukán (098 366 2181, regla de Apple: pruebas/app_iphone/prueba_ios_estricta.py).
 * La pieza lo pone en sus avisos «el acortador no está conectado / no acepta la conexión»: aquí se quita esa frase (todos los idiomas).
 */
function acortador_tukan_ios(string $html): string
{
    if (!function_exists('en_app_ios') || !en_app_ios()) return $html;
    return (string)preg_replace('/\s*[^.!?<>"\'\\\\]*098 366 2181\.?/u', '', $html);
}

/** ¿Este correo lleva una contraseña, un código o un enlace de un solo uso? Esos NO se achican (se dejan largos). */
function acortador_tukan_correo_privado(string $asunto, array $parrafos): bool
{
    if (preg_match('/contrase|clave|password|c[oó]digo|verific|accesos?\b|recuper|restablec|token|un solo uso/iu', $asunto)) return true;
    $todo = json_encode($parrafos, JSON_UNESCAPED_UNICODE) ?: '';
    return (bool)preg_match('/contrase[ñn]a|password|c[oó]digo de (verificaci|acceso|seguridad)|un solo uso/iu', $todo);
}

/**
 * Correos de enviar_correo() a una cuenta: los enlaces largos de los párrafos y del botón salen achicados con los ajustes de ESA cuenta
 * (módulo y ajuste «correos» encendidos). Nunca rompe: si algo falla, sale todo igual. @return array{0:array, 1:?array}
 */
function acortador_tukan_correo(string $asunto, array $parrafos, ?array $boton, ?int $liga_id): array
{
    try {
        if (!$liga_id || acortador_tukan_correo_privado($asunto, $parrafos)) return [$parrafos, $boton];
        $liga = fila('SELECT * FROM ligas WHERE id = ?', [$liga_id]);
        if (!$liga) return [$parrafos, $boton];
        $antes = tukan_acortador_config();
        tukan_acortador_config(['cliente' => fn() => (string)$liga_id, 'activo' => fn() => modulo_activo($liga, 'acortador')]);
        try {
            $achicar = fn(string $t): string => tukan_acortador_auto($t, 'correo');
            foreach ($parrafos as $i => $p) {
                if (is_string($p)) $parrafos[$i] = $achicar($p);
                elseif (is_array($p)) foreach ($p as $j => $kv) if (is_array($kv) && isset($kv[1]) && is_string($kv[1])) $parrafos[$i][$j][1] = $achicar($kv[1]);
            }
            if ($boton && isset($boton[1]) && is_string($boton[1])) $boton[1] = trim($achicar($boton[1]));
        } finally {
            tukan_acortador_config(['cliente' => $antes['cliente'], 'activo' => $antes['activo']]);
        }
    } catch (Throwable $e) {
        error_log('acortador correo: ' . $e->getMessage());
    }
    return [$parrafos, $boton];
}
