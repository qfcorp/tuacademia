<?php
/*
 * TUKÁN CENTRAL — operaciones de SOLO LECTURA para el bot de soporte (29 nov 2026).
 * Cada una devuelve resultado.mensajes = lista de textos listos para WhatsApp (máximo 6, cada uno de 3500 letras o menos),
 * en español y con emojis simples. NO escriben nada en las tablas del negocio. Se piden con «ejecutar» (firmado v2 como las demás)
 * y cliente_id: solo ven la academia de ese cliente (liga_id).
 *   consultar_clases_hoy   datos: fecha? (AAAA-MM-DD, por defecto hoy)   → clases particulares del día (acad_horario, horario_particular_del_dia)
 *   consultar_deudores     sin datos                                       → alumnos con pagos vencidos (esc_cargos pendientes, estado_pagos)
 * Se carga desde app/tukan_central.php (require_once al final); tc2_operacion() las despacha.
 */

const TC_WA_MAX_LETRAS = 3500;
const TC_WA_MAX_MENSAJES = 6;

/** Cabecera de las operaciones de lectura: cliente (de esta instancia) y estado. */
function tc2_lectura_inicio(array $ctx): array
{
    $l = tc2_op_liga($ctx);
    if (tc2_estado_de($l)['estado'] === 'suspendido') throw new TcError('no_permitido', $l['nombre'] . ' está suspendida: primero reactívela.', 403, null, ['motivo' => 'suspendido']);
    return [$l, (int)$l['id']];
}

/** Parte un título + bloques de texto en mensajes de WhatsApp (≤ 3500 letras, ≤ 6). Devuelve [mensajes, bloques_que_no_cupieron]. */
function tc2_wa_paginar(string $titulo, array $bloques, string $pie = ''): array
{
    $mensajes = [];
    $act = $titulo;
    $usados = 0;
    foreach ($bloques as $b) {
        $b = mb_substr($b, 0, 1200);
        if (mb_strlen($act . $b . $pie) > TC_WA_MAX_LETRAS - 90) {
            if (count($mensajes) + 1 >= TC_WA_MAX_MENSAJES) break;
            $mensajes[] = $act;
            $act = '*(continúa)*' . "\n";
        }
        $act .= $b;
        $usados++;
    }
    $resto = count($bloques) - $usados;
    if ($resto > 0) $act .= "\n\n…y " . $resto . ' más (se ven completos en el programa).';
    $mensajes[] = mb_substr($act . $pie, 0, TC_WA_MAX_LETRAS);
    return [$mensajes, $resto];
}

function tc2_lectura_resp(array $l, string $mensaje, array $mensajes, int $total, array $extra = []): array
{
    return ['mensaje' => $mensaje, 'sin_cambios' => true, 'liga_id' => (int)$l['id'], 'resultado' => ['mensajes' => $mensajes, 'total' => $total] + $extra, 'bitacora' => ''];
}

/** Bot de soporte: clases particulares (1 a 1) de un día con alumno, profesor, lugar y si ya se marcó. datos: fecha? */
function tc2_op_consultar_clases_hoy(array $d, array $ctx): array
{
    [$l, $lid] = tc2_lectura_inicio($ctx);
    $f = trim((string)($d['fecha'] ?? ''));
    $valida = (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && checkdate((int)substr($f, 5, 2), (int)substr($f, 8, 2), (int)substr($f, 0, 4));
    if ($f !== '' && !$valida) throw tc2_mal('datos.fecha', 'La fecha debe ser AAAA-MM-DD.');
    $fecha = $valida ? $f : date('Y-m-d');
    $dia_n = (int)date('N', strtotime($fecha));
    $dia = ['', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'][$dia_n];
    $mes = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'][(int)date('n', strtotime($fecha))];
    $cuando = ($fecha === date('Y-m-d') ? 'hoy, ' : '') . $dia . ' ' . (int)date('j', strtotime($fecha)) . ' de ' . $mes;
    $titulo = '🎶 *' . mb_strtoupper($l['nombre']) . ' — CLASES DE ' . ($fecha === date('Y-m-d') ? 'HOY' : 'ESE DÍA') . "*\n" . $cuando . "\n";
    $cs = modulo_activo($l, 'acad_particulares') ? horario_particular_del_dia($lid, $fecha) : [];
    if (!$cs) {
        $m = $titulo . "\nNo hay clases particulares programadas para " . ($fecha === date('Y-m-d') ? 'hoy' : 'ese día') . '.';
        return tc2_lectura_resp($l, 'Sin clases ese día.', [$m], 0, ['fecha' => $fecha, 'clases' => []]);
    }
    $marca = ['asistio' => '✅ asistió', 'falto' => '❌ faltó', 'aviso' => '📞 avisó que no viene', 'cancelada' => '🚫 cancelada', 'repone' => '🔁 reposición'];
    $bloques = []; $lista = [];
    foreach ($cs as $c) {
        $nom = trim($c['nombres'] . ' ' . $c['apellidos']);
        $est = $c['marcada'] ? ($marca[$c['estado_marcado']] ?? 'marcada') : '⏳ por dictar';
        $bloques[] = "\n🕒 " . $c['hora_inicio'] . ($c['hora_fin'] !== '' ? '–' . $c['hora_fin'] : '') . ' · *' . $nom . '*' . ($c['disciplina'] !== '' ? ' (' . $c['disciplina'] . ')' : ($c['instrumento'] !== '' ? ' (' . $c['instrumento'] . ')' : ''))
            . ($c['profesor'] ? "\n   👤 " . $c['profesor'] : '') . ($c['lugar'] !== '' ? ' · 📍 ' . $c['lugar'] : '') . "\n   " . $est . "\n";
        $lista[] = ['alumno' => $nom, 'hora' => $c['hora_inicio'], 'hora_fin' => $c['hora_fin'], 'profesor' => $c['profesor'], 'lugar' => $c['lugar'], 'estado' => $c['marcada'] ? $c['estado_marcado'] : 'por_dictar'];
    }
    [$ms] = tc2_wa_paginar($titulo, $bloques);
    return tc2_lectura_resp($l, count($cs) . ' clase(s) particular(es).', $ms, count($cs), ['fecha' => $fecha, 'clases' => $lista]);
}

/** Bot de soporte: alumnos con pagos VENCIDOS (cargos pendientes con fecha pasada), de mayor a menor deuda vencida. Sin datos. */
function tc2_op_consultar_deudores(array $d, array $ctx): array
{
    [$l, $lid] = tc2_lectura_inicio($ctx);
    $titulo = '💵 *' . mb_strtoupper($l['nombre']) . " — PAGOS VENCIDOS*\n";
    $hoy = date('Y-m-d');
    $als = filas("SELECT DISTINCT a.id, a.nombres, a.apellidos, a.representante_nombre, a.representante_telefono
                  FROM esc_alumnos a JOIN esc_cargos c ON c.alumno_id = a.id
                  WHERE a.liga_id = ? AND a.estado = 'activo' AND c.estado = 'pendiente' AND (c.monto - c.descuento) > 0 AND c.vence < ?", [$lid, $hoy]);
    $deu = [];
    foreach ($als as $a) {
        $e = estado_pagos((int)$a['id']);
        if ($e['vencido'] <= 0) continue;
        $a['e'] = $e;
        $deu[] = $a;
    }
    if (!$deu) {
        $m = $titulo . "\nNo hay pagos vencidos. ¡Todos los alumnos están al día! 🎉";
        return tc2_lectura_resp($l, 'Sin deudores.', [$m], 0, ['deudores' => [], 'total_vencido' => 0.0]);
    }
    usort($deu, fn($x, $y) => $y['e']['vencido'] <=> $x['e']['vencido'] ?: strcmp($x['nombres'], $y['nombres']));
    $suma = array_sum(array_map(fn($x) => $x['e']['vencido'], $deu));
    $titulo .= count($deu) . ' alumno(s) · total vencido *$' . number_format($suma, 2, '.', '') . "*\n";
    $bloques = []; $lista = [];
    foreach ($deu as $a) {
        $nom = trim($a['nombres'] . ' ' . $a['apellidos']);
        $bloques[] = "\n• *" . $nom . '* — $' . number_format($a['e']['vencido'], 2, '.', '') . ' (' . $a['e']['n_vencidos'] . ' pago' . ($a['e']['n_vencidos'] === 1 ? '' : 's') . ')'
            . ($a['representante_nombre'] !== '' ? "\n   👤 " . $a['representante_nombre'] . ($a['representante_telefono'] !== '' ? ' · ' . $a['representante_telefono'] : '') : '');
        $lista[] = ['alumno' => $nom, 'vencido' => round($a['e']['vencido'], 2), 'deuda' => round($a['e']['deuda'], 2), 'pagos_vencidos' => $a['e']['n_vencidos'], 'desde' => $a['e']['proximo']];
    }
    [$ms] = tc2_wa_paginar($titulo, $bloques);
    return tc2_lectura_resp($l, count($deu) . ' alumno(s) con pagos vencidos.', $ms, count($deu), ['deudores' => $lista, 'total_vencido' => round($suma, 2)]);
}
