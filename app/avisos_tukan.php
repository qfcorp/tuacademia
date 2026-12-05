<?php
/*
 * Avisos de Tukán (5 dic 2026): Dimitry escribe un aviso en el Panel Tukán Central y le aparece al ADMINISTRADOR de cada academia al
 * entrar al panel (ventana del día, urgentes, franja de recordatorio o campanita 🔔). Pieza compartida app/tukan_avisos.php (copia SIN
 * CAMBIOS de tukan-central/compartido/tukan_avisos.php; guía compartido/LEEME_AVISOS.md de ese repo). No necesita tablas.
 *
 *  - Solo el administrador de la cuenta (rol «liga» con perfil «admin»): no el súper usuario, ni la vista previa, ni los demás perfiles
 *    (asistente, finanzas…), ni los árbitros, delegados o vendedores, ni la app de Google Play o iPhone (sin promociones ni precios del software).
 *  - Cliente = el id de la cuenta (liga), el mismo que ve el Panel; plan = el id del plan.
 *  - Usa TUKAN_CENTRAL_ID, TUKAN_CENTRAL_SECRET y TUKAN_CENTRAL_URL del conector (tc_config()). TUKAN_AVISOS=0 los apaga en el servidor.
 *  - Se llama en public/admin.php (antes de revisar el formulario, porque atiende los clics ?tukan_avisos=evento); el diseño
 *    (app/layout.php) imprime la campanita en la barra y la ventana antes de </body>.
 */
require_once __DIR__ . '/tukan_avisos.php';

function avisos_tukan_iniciar(): void
{
    $c = tc_config();
    tukan_avisos_iniciar([
        'id'       => $c['id'] ?: null,
        'secreto'  => $c['secreto'] ?: null,
        'url'      => $c['url'] ?: null,
        'es_admin' => function (): bool {
            $u = usuario();
            if (!$u || ($u['rol'] ?? '') !== 'liga' || !empty($u['vista_super']) || es_usuario_demo($u)) return false;
            if (function_exists('en_app_tienda') && en_app_tienda()) return false;
            return perfil_actual() === 'admin';
        },
        'admin'    => fn () => ['id' => (string)(usuario()['id'] ?? ''), 'nombre' => (string)(usuario()['nombre'] ?? '')],
        'cliente'  => fn () => (string)(usuario()['liga_id'] ?? ''),
        'plan'     => fn () => (string)((liga_trabajo()['plan_id'] ?? '') ?: ''),
        't'        => fn (string $s) => tr($s),
    ]);
}
