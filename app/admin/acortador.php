<?php
/*
 * (12 dic 2026) 🔗 ACHICAR ENLACES (módulo «acortador», sin precio, en todos los planes). Pieza compartida app/tukan_acortador.php (app/acortador_tukan.php).
 *  GET  → la pantalla dentro del diseño del panel: pegar un enlace, dirección corta, palabra opcional, copiar, QR e historial de la cuenta;
 *         el administrador (o el superadministrador) ve también los Ajustes.
 *  POST → los pedidos de esa pantalla y del botón bajo las cajas de texto (JSON). El token («csrf»), la sesión y el módulo ya los revisó
 *         acortador_tukan_revisar_post() en public/admin.php (si fallan: JSON 401/403, nunca una página).
 */
$liga = requiere_liga();
if (es_post()) {
    $r = tukan_acortador_atender($_POST);
    if (post('accion') === 'ajustes' && !empty($r['ok'])) {
        $a = $r['ajustes'] ?? [];
        bitacora_evento('ajustes', 'Cambió los ajustes de Achicar enlaces: dirección ' . ($a['dominio'] ?? '') . ', botón ' . ($a['boton'] ?? '') . ', WhatsApp ' . ($a['auto_whatsapp'] ?? '') . ', correos ' . ($a['auto_correo'] ?? ''), (int)$liga['id']);
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($r, JSON_UNESCAPED_UNICODE);
    exit;
}
cabecera_admin('Achicar enlaces');
?>
<div class="tarjeta" style="max-width:900px">
<!--notr--><?= acortador_tukan_ios(tukan_acortador_pagina_html()) /* textos ya traducidos por la pieza (es, en, fr, pt, it); en el iPhone sin el WhatsApp de Tukán */ ?><!--/notr-->
</div>
<?php
pie_admin();
