<?php
/*
 * (11 dic 2026) BIENVENIDA DE TUKÁN: cuando alguien crea una cuenta nueva (liga, escuela o federación), sale una ventana «¡Bienvenido! Estamos para
 * ayudarte en tus primeros pasos» con un botón al WhatsApp de soporte de Tukán, y después un botoncito «💬 ¿Ayuda?» mientras la cuenta es nueva.
 * Esta es la CONEXIÓN de TuAcademia (hermano de TuVocalía; mismo código base) con la pieza compartida app/tukan_bienvenida.php (copia sin cambios de
 * tukan-central/compartido; guía: compartido/LEEME_BIENVENIDA.md). Se conecta igual que Avisos de Tukán (app/avisos_tukan.php).
 *
 *  - La ve SOLO el administrador de una cuenta (usuario con rol «liga» y perfil «administrador») creada hace 30 días o menos (ligas.creado).
 *    No la ven: árbitros, delegados, vendedores, asistentes y demás perfiles, el superadministrador (ni mirando una cuenta con la vista previa),
 *    las demos del sistema ni la liga de ejemplo del revisor de Google. En la app de iPhone SÍ se muestra (es un contacto de soporte, no una compra).
 *  - El módulo «bienvenida_tukan» (precio 0, en todos los planes: modulos_incluidos_siempre() de app/avisos_tukan.php) se apaga por cuenta.
 *  - Los textos vienen traducidos dentro de la pieza (es, en, fr, pt, it): no van en app/idiomas. El idioma es el de la página (idioma_actual()).
 *  - No guarda nada en la base de datos: lo que se recuerda (ventana ya vista) queda en el navegador.
 */

require_once __DIR__ . '/tukan_bienvenida.php';

/** Quien ve la bienvenida: el administrador de una cuenta real (no el súper mirando, ni las demos ni la liga de ejemplo del revisor). */
function bienvenida_tukan_usuario(): ?array
{
    $u = usuario();
    if (!$u || ($u['rol'] ?? '') !== 'liga' || ($u['perfil'] ?? 'admin') !== 'admin' || !empty($u['vista_super'])) return null;
    $liga = liga_trabajo();
    if (!$liga || !empty($liga['es_demo']) || es_usuario_demo($u)) return null;
    if (defined('REVISOR_GOOGLE_SLUG') && ($liga['slug'] ?? '') === REVISOR_GOOGLE_SLUG) return null;
    return ['id' => (string)$u['id'], 'nombre' => (string)$u['nombre']];
}

function bienvenida_tukan_configurar(): void
{
    tukan_bienvenida_config([
        'programa' => marca(),   // «TuAcademia» o el nombre de marca configurado
        'usuario'  => 'bienvenida_tukan_usuario',
        'cliente'  => function (): ?array {
            $l = liga_trabajo();
            return $l ? ['ref' => (string)$l['id'], 'nombre' => (string)$l['nombre'], 'creado' => (string)($l['creado'] ?? '')] : null;
        },
        'activo'   => fn(): bool => modulo_activo(liga_trabajo(), 'bienvenida_tukan'),
        'idioma'   => fn(): string => idioma_actual(),   // TuVocalía tiene su propio traductor (v28): no usa tukan_idioma_actual()
    ]);
}
