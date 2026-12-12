<?php
/*
 * (4 dic 2026) AVISOS DE TUKÁN: las novedades, promociones y recordatorios que Dimitry escribe en el Panel Tukán Central → Más → Avisos.
 * Esta es la CONEXIÓN de TuAcademia (hermano de TuVocalía; mismo código base) con la pieza compartida app/tukan_avisos.php (copia sin cambios de tukan-central/compartido;
 * guía: compartido/LEEME_AVISOS.md). No confundir con app/avisos.php (avisos por Telegram, módulo «avisos»): este módulo se llama «avisos_tukan».
 *
 *  - Los ven SOLO los administradores de una liga, escuela o federación (usuario con rol «liga» y perfil «administrador»): una ventana al entrar
 *    (máximo una por día) y la campanita 🔔 de la barra de arriba (app/layout.php). No los ven: árbitros, delegados, vendedores, asistentes y demás
 *    perfiles, el superadministrador (ni mirando una cuenta con la vista previa), las demos del sistema ni la app de iPhone (Apple 3.1.1: sin promociones).
 *  - El módulo «avisos_tukan» (precio 0, en todos los planes: modulos_incluidos_siempre()) se apaga por cuenta desde el Panel Tukán Central o Ligas → Editar.
 *  - Datos (copia y lo leído por cada administrador): data/avisos (fuera de public/, no va a GitHub). El conector sale de data/tukan_central.env.
 *  - Si el Panel Tukán Central no contesta, TuAcademia sigue igual: la consulta la hace el JavaScript con tiempos cortos (nunca al armar la página).
 *  - Las frases de la pantalla se traducen con tukan_tr() (aquí es un puente a tr() de app/idioma.php; las frases están en app/idiomas/avisos_tukan.php).
 */

require_once __DIR__ . '/tukan_avisos.php';

if (!function_exists('tukan_tr')) {
    /** Puente para la pieza compartida: traduce un texto con el diccionario de TuAcademia (tr() de app/idioma.php). Sin traducción, el mismo texto. */
    function tukan_tr(string $texto): string
    {
        return tr($texto);
    }
}

/** Módulos que TODO plan trae (aunque su lista de módulos sea corta o esté vacía), sin precio y sin gastar los «módulos a elegir». Se pueden apagar por cuenta. */
function modulos_incluidos_siempre(): array
{
    return ['avisos_tukan', 'bienvenida_tukan', 'acortador']; // (11 dic 2026) + Bienvenida de Tukán (app/bienvenida_tukan.php) · (12 dic 2026) + Achicar enlaces (app/acortador_tukan.php)
}

/** Los módulos que se ofrecen y se comparan al vender (landing, comparar planes, editor de planes): sin los que todo plan trae. */
function modulos_a_la_venta(string $tipo = ''): array
{
    return array_diff_key(modulos_sistema($tipo), array_flip(modulos_incluidos_siempre()));
}

/** ¿Este usuario es administrador de una cuenta real (y no está en la app de iPhone ni mirando como el súper)? Quien mira los avisos. */
function avisos_tukan_admin(): ?array
{
    $u = usuario();
    if (!$u || ($u['rol'] ?? '') !== 'liga' || ($u['perfil'] ?? 'admin') !== 'admin' || !empty($u['vista_super']) || en_app_ios()) return null;
    $liga = liga_trabajo();
    if (!$liga || !empty($liga['es_demo']) || es_usuario_demo($u)) return null;
    return ['id' => (string)$u['id'], 'nombre' => (string)$u['nombre']];
}

function avisos_tukan_configurar(): void
{
    tukan_avisos_config([
        'dir'     => RAIZ . '/data/avisos',
        'env'     => RAIZ . '/data/tukan_central.env',   // lo escribe vps/conectar_central.sh (TUKAN_CENTRAL_ID, TUKAN_CENTRAL_SECRET, TUKAN_CENTRAL_URL)
        'admin'   => 'avisos_tukan_admin',
        'cliente' => function (): ?array {
            $l = liga_trabajo();
            return $l ? ['ref' => (string)$l['id'], 'plan' => !empty($l['plan_id']) ? (string)$l['plan_id'] : null] : null;
        },
        'activo'  => fn(): bool => modulo_activo(liga_trabajo(), 'avisos_tukan'),
    ]);
}
