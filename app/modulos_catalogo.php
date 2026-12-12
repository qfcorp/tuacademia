<?php
/*
 * (Anexo B, 18 oct 2026) PROGRAMAS MODULARES: encender y apagar funciones por cliente para cobrar más o menos.
 * El MISMO archivo sirve para TuVocalía y TuAcademia. Contrato: tukan-central/docs/PROTOCOLO_V2.md, Anexo B.
 *
 * - Base: lo que todo cliente tiene siempre (funciones_base() de app/v12.php). No es un módulo y no se apaga.
 * - Módulo: los de modulos_sistema() (app/v12.php: nombre, ícono y texto para vender) + lo de este archivo:
 *   precio_mensual (USD), depende_de (otros módulos que deben estar encendidos) y grupo. Los valores de fábrica están
 *   en modulos_de_fabrica(); el súper usuario los cambia (tabla modulos_catalogo, solo guarda lo cambiado).
 * - Plan: precio + módulos (planes.modulos, «*» = todos).
 * - Por cliente (tabla ligas): modulos_extra (encendidos además del plan, se cobran aparte), modulos_quitados
 *   (JSON {módulo: descuento $}: módulos del plan que se apagaron), precio_acordado (fijo, o NULL) y modulos_elegidos
 *   (1 = el súper eligió los módulos: se respetan también durante la demo; 0 = en la demo tiene todo).
 *   Activos = (módulos del plan − quitados) + extra, sin los que les falta una dependencia.
 * - Precio mensual = plan + Σ extra + deportes adicionales − Σ descuentos (o el precio acordado).
 * - (28 oct 2026, decisión de Dimitry) Planes de $20 y $45 (solo en modo academia; planes_20_45(), una sola vez con el ajuste
 *   «planes_20_45»): Básico $20 = la base + planes.modulos_elegir (3) módulos que elige el cliente, cada uno más
 *   planes.precio_modulo_extra ($5; NULL = su precio del catálogo); Completo $45 = todos, con el Asistente IA. Los primeros
 *   «modulos_elegir» extra (en el orden del catálogo) van incluidos (precio 0); los de modulos_fuera_del_cupo() (Asistente IA,
 *   $5) siempre se cobran a su precio del catálogo y no cuentan entre los elegidos. Los deportes o disciplinas adicionales
 *   (ligas.deportes, app/modulos_deporte.php) siguen igual y fuera de los elegidos. ligas.modulos_elegidos NO es esto: es la
 *   marca de «el súper eligió los módulos de la demo».
 * - planes.modulos = '-' → el plan no trae ningún módulo (vacío sigue siendo «todos», como siempre).
 * - Apagar NUNCA borra datos: solo se esconden menús, páginas, portales, PDF, tareas y avisos del módulo.
 * - Pedidos desde «Mi plan» (tabla modulos_pedidos) → solicitud «cambio_modulos» del Panel Tukán Central.
 * - Mapa de páginas y portales: modulo_de_pagina() (app/v12.php), paginas_base() y modulo_de_portal() de aquí. La prueba
 *   pruebas/tukan_central/prueba_modulos.py revisa que TODA página del panel y TODO portal tenga su módulo o diga que es base.
 */

/* ============================================================
 * 1) BASE DE DATOS (se crea sola; no usa PRAGMA user_version)
 * ============================================================ */

function esquema_modulos(PDO $pdo): void
{
    $cols = array_column($pdo->query('PRAGMA table_info(ligas)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!$cols) return;
    foreach (['modulos_quitados' => "TEXT NOT NULL DEFAULT ''", 'precio_acordado' => 'REAL', 'modulos_elegidos' => 'INTEGER NOT NULL DEFAULT 0',
              'modulos_extra' => "TEXT NOT NULL DEFAULT ''"] as $c => $def) {
        if (in_array($c, $cols, true)) continue;
        try {
            $pdo->exec("ALTER TABLE ligas ADD COLUMN $c $def");
        } catch (PDOException $e) {
            if (!str_contains($e->getMessage(), 'duplicate column')) throw $e;
        }
    }
    // (18 oct 2026) la nota del dominio ya no dice «gratis» (se cambia una sola vez el texto de fábrica guardado)
    try {
        $pdo->exec("UPDATE ajustes SET valor = replace(valor, 'El dominio gratis se da al pagar', 'El dominio propio viene incluido al pagar') WHERE clave = 'nota_dominio' AND valor LIKE 'El dominio gratis se da al pagar%'");
    } catch (PDOException) {
    }
    // novedad para los clientes (se ve una sola vez) y el texto viejo de «meses gratis» de los referidos
    try {
        $pdo->exec("UPDATE novedades SET texto = replace(texto, 'gane meses gratis', 'gane meses de descuento') WHERE texto LIKE '%gane meses gratis%'");
        $pdo->prepare("INSERT INTO novedades (titulo, texto, para, enlace, version, fecha) SELECT ?, ?, 'todos', 'admin.php?p=mi_plan#modulos', 'anexo_b', ? WHERE NOT EXISTS (SELECT 1 FROM novedades WHERE titulo = ?)")
            ->execute(['🧩 Mis módulos', 'En ⭐ Mi plan → Mis módulos ve las funciones que tiene encendidas y las que puede agregar, con su precio. Toque «Pedir este módulo» y se lo encendemos (normalmente el mismo día). Si un módulo se apaga, sus datos no se borran.', date('Y-m-d'), '🧩 Mis módulos']);
    } catch (PDOException) {
    }
    $hay = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('modulos_catalogo', 'modulos_pedidos')")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('modulos_catalogo', $hay, true)) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS modulos_catalogo (
            clave TEXT PRIMARY KEY,
            precio_mensual REAL,
            depende_de TEXT,
            grupo TEXT,
            descripcion TEXT NOT NULL DEFAULT '',
            orden INTEGER,
            actualizado TEXT NOT NULL DEFAULT '',
            por TEXT NOT NULL DEFAULT ''
        )");
    }
    if (!in_array('modulos_pedidos', $hay, true)) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS modulos_pedidos (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            liga_id INTEGER NOT NULL REFERENCES ligas(id) ON DELETE CASCADE,
            encender TEXT NOT NULL DEFAULT '',
            apagar TEXT NOT NULL DEFAULT '',
            mensaje TEXT NOT NULL DEFAULT '',
            estado TEXT NOT NULL DEFAULT 'pendiente',
            pedido_por TEXT NOT NULL DEFAULT '',
            creado TEXT NOT NULL,
            atendido_por TEXT NOT NULL DEFAULT '',
            atendido_en TEXT NOT NULL DEFAULT '',
            respuesta TEXT NOT NULL DEFAULT ''
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_modulos_pedidos_liga ON modulos_pedidos (liga_id, estado)');
    }
    // (28 oct 2026) planes de $20 y $45: módulos a elección del cliente y precio de cada módulo más
    $cp = array_column($pdo->query('PRAGMA table_info(planes)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if ($cp) {
        foreach (['modulos_elegir' => 'INTEGER NOT NULL DEFAULT 0', 'precio_modulo_extra' => 'REAL'] as $c => $def) {
            if (in_array($c, $cp, true)) continue;
            try {
                $pdo->exec("ALTER TABLE planes ADD COLUMN $c $def");
            } catch (PDOException $e) {
                if (!str_contains($e->getMessage(), 'duplicate column')) throw $e;
            }
        }
        planes_20_45($pdo);
        planes_1299_25($pdo);
    }
}

/** Precios de los planes de $20 y $45 por período (semestral: paga 5 y recibe 6; anual: paga 10 y recibe 12). */
function planes_20_45_precios(): array
{
    return ['academia-basico' => ['mensual' => 20, 'semestral' => 100, 'anual' => 200, 'modulos' => '-', 'elegir' => 3, 'extra' => 5.0],
            'academia-completo' => ['mensual' => 45, 'semestral' => 225, 'anual' => 450, 'modulos' => '*,asistente_ia', 'elegir' => 0, 'extra' => null]];
}

/**
 * (28 oct 2026, decisión de Dimitry) Solo dos planes en TuAcademia: Básico $20 (la base + 3 módulos a elegir, $5 cada uno más)
 * y Completo $45 (todo, con el Asistente IA). UNA sola vez (ajuste «planes_20_45»): si después Dimitry cambia precios o planes
 * desde el panel, no se pisan. En modo ligas (como TuVocalía) no hace nada: TuVocalía tiene otros precios.
 *  - Quien ya pagaba el Básico conserva sus módulos: los del plan (menos los que se le quitaron) pasan a sus extras (cuentan
 *    entre los 3 elegidos; si eran más de 3, cada uno más a $5).
 *  - Las cuentas de academia en otro plan (uno intermedio u otro que ya no se vende) pasan al Completo; las de un plan más
 *    barato que el Básico de antes pasan al Básico con sus módulos como extras. Las demos con todo encendido no cambian.
 *  - Cualquier otro plan de academias que estuviera visible se oculta. El Asistente IA pasa de $0 (por cotización) a $5.
 */
function planes_20_45(PDO $pdo): void
{
    if ((defined('PRODUCTO') ? PRODUCTO : 'academia') !== 'academia') return;
    $hay = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('planes', 'ajustes', 'ligas')")->fetchAll(PDO::FETCH_COLUMN);
    if (count($hay) < 3) return;
    $st = $pdo->prepare("SELECT valor FROM ajustes WHERE clave = 'planes_20_45'");
    $st->execute();
    if ((string)$st->fetchColumn() !== '') return;
    $cl = array_column($pdo->query('PRAGMA table_info(ligas)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('modulos_extra', $cl, true)) return;
    $plan = fn(string $slug) => ($s = $pdo->prepare('SELECT * FROM planes WHERE slug = ?')) && $s->execute([$slug]) ? $s->fetch(PDO::FETCH_ASSOC) : null;
    $basico = $plan('academia-basico');
    $completo = $plan('academia-completo');
    if (!$basico || !$completo) return; // base sin los planes de academia (no debería pasar): no se marca, se intenta la próxima vez
    $pdo->beginTransaction();
    try {
        $precio_basico_viejo = (float)$basico['precio_mensual'];
        // OJO: esto corre en la primera conexión, a veces antes de cargar app/academia.php: solo funciones que no la necesitan
        $base_mods = modulos_sistema_base();
        $regulares = array_values(array_filter(array_keys($base_mods), fn($k) => $base_mods[$k][2] !== 'liga' && $k !== 'asistente_ia'));
        $mods_de = function (array $pl) use ($regulares): array {
            $m = trim((string)$pl['modulos']);
            $lista = $m === '' ? ['*'] : array_map('trim', explode(',', $m));
            return in_array('*', $lista, true) ? $regulares : array_values(array_intersect($regulares, $lista));
        };
        $orden = array_flip(array_keys($base_mods));
        $upd = $pdo->prepare('UPDATE ligas SET plan_id = ?, modulos_extra = ?, modulos_quitados = ? WHERE id = ?');
        $q = $pdo->prepare("SELECT l.*, p.modulos AS plan_modulos, p.precio_mensual AS plan_precio, p.slug AS plan_slug FROM ligas l JOIN planes p ON p.id = l.plan_id
                            WHERE COALESCE(l.es_demo, 0) = 0 AND COALESCE(l.tipo, 'liga') = 'escuela' AND p.slug <> 'academia-completo'");
        $q->execute();
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $todo = !empty($l['es_prueba']) && (int)($l['modulos_elegidos'] ?? 0) !== 1; // demo con todo encendido: no cambia nada
            $al_completo = $l['plan_slug'] !== 'academia-basico' && ($mods_de(['modulos' => $l['plan_modulos']]) === $regulares || (float)$l['plan_precio'] > $precio_basico_viejo);
            if ($al_completo) {
                $upd->execute([$completo['id'], (string)$l['modulos_extra'], (string)$l['modulos_quitados'], $l['id']]);
                continue;
            }
            $extra = array_values(array_filter(array_map('trim', explode(',', (string)$l['modulos_extra']))));
            $quit = json_decode((string)$l['modulos_quitados'], true);
            $quit = is_array($quit) ? $quit : [];
            if (!$todo) {
                foreach ($mods_de(['modulos' => $l['plan_modulos']]) as $k) if (!array_key_exists($k, $quit) && !in_array($k, $extra, true)) $extra[] = $k;
            }
            usort($extra, fn($a, $b) => ($orden[$a] ?? 999) <=> ($orden[$b] ?? 999));
            // el Básico nuevo no trae módulos: los descuentos de los quitados ya no aplican (esos módulos no se pagan)
            $upd->execute([$basico['id'], implode(',', $extra), '', $l['id']]);
        }
        $pp = $pdo->prepare('UPDATE planes SET precio_mensual = ?, precio_trimestral = 0, precio_semestral = ?, precio_anual = ?, modulos = ?, modulos_elegir = ?, precio_modulo_extra = ?, activo = 1 WHERE id = ?');
        foreach (planes_20_45_precios() as $slug => $x) {
            $pp->execute([$x['mensual'], $x['semestral'], $x['anual'], $x['modulos'], $x['elegir'], $x['extra'], $slug === 'academia-basico' ? $basico['id'] : $completo['id']]);
        }
        $pdo->prepare("UPDATE planes SET eslogan = ? WHERE id = ? AND eslogan = 'Alumnos, cursos, asistencia, pensiones y portal de padres'")
            ->execute(['Alumnos, cursos, asistencia, pensiones y portal de padres, más 3 módulos a su elección', $basico['id']]);
        // un solo par de planes para academias: los demás se ocultan (las cuentas ya se pasaron arriba)
        $pdo->prepare("UPDATE planes SET activo = 0, destacado = 0 WHERE id NOT IN (?, ?) AND COALESCE(NULLIF(tipo_cuenta, ''), 'ambos') IN ('escuela', 'ambos')")->execute([$basico['id'], $completo['id']]);
        // Asistente IA: de «por cotización» ($0) a $5 al mes (si el súper ya le había puesto otro precio, se respeta)
        $t = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'modulos_catalogo'")->fetchColumn();
        if ($t) $pdo->exec("UPDATE modulos_catalogo SET precio_mensual = NULL WHERE clave = 'asistente_ia' AND precio_mensual = 0");
        $pdo->prepare("INSERT INTO ajustes (clave, valor) VALUES ('planes_20_45', ?) ON CONFLICT(clave) DO UPDATE SET valor = excluded.valor")->execute([date('Y-m-d H:i:s')]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/**
 * (10 nov 2026, decisión de Dimitry, Excel «Precios y planes Tukán») TuAcademia queda igual que los demás programas:
 * Básico $12,99 (la base + 3 módulos a elegir, $5 cada uno más) y Completo $25 (todo, con el Asistente IA).
 * Semestral: paga 5 y recibe 6. Anual: paga 10 y recibe 12. UNA sola vez (ajuste «planes_1299_25»), solo en modo academia.
 *  - Cada precio se cambia solo si seguía en el de antes ($20 / $45): si Dimitry ya lo cambió desde el panel, no se pisa.
 *  - Los planes viejos de TuVocalía que seguían a la vista (Liga Grande, Escuela Básico, Escuela Completo) se apagan.
 *    No se borran: así una cuenta vieja que los tuviera no se rompe. El Panel ya no los muestra (tc2_planes()).
 */
function planes_1299_25_precios(): array
{
    return ['academia-basico' => ['antes' => 20, 'mensual' => 12.99, 'semestral' => 64.95, 'anual' => 129.9],
            'academia-completo' => ['antes' => 45, 'mensual' => 25, 'semestral' => 125, 'anual' => 250]];
}

function planes_1299_25(PDO $pdo): void
{
    if ((defined('PRODUCTO') ? PRODUCTO : 'academia') !== 'academia') return;
    $hay = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('planes', 'ajustes')")->fetchAll(PDO::FETCH_COLUMN);
    if (count($hay) < 2) return;
    if ((string)$pdo->query("SELECT valor FROM ajustes WHERE clave = 'planes_20_45'")->fetchColumn() === '') return; // primero la de $20 y $45
    if ((string)$pdo->query("SELECT valor FROM ajustes WHERE clave = 'planes_1299_25'")->fetchColumn() !== '') return;
    $pdo->beginTransaction();
    try {
        $pp = $pdo->prepare('UPDATE planes SET precio_mensual = ?, precio_trimestral = 0, precio_semestral = ?, precio_anual = ? WHERE slug = ? AND precio_mensual = ?');
        foreach (planes_1299_25_precios() as $slug => $x) $pp->execute([$x['mensual'], $x['semestral'], $x['anual'], $slug, $x['antes']]);
        $pdo->exec("UPDATE planes SET activo = 0, destacado = 0 WHERE slug NOT IN ('academia-basico', 'academia-completo')");
        $pdo->prepare("INSERT INTO ajustes (clave, valor) VALUES ('planes_1299_25', ?) ON CONFLICT(clave) DO UPDATE SET valor = excluded.valor")->execute([date('Y-m-d H:i:s')]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/* ============================================================
 * 2) CATÁLOGO
 * ============================================================ */

/** Grupos para ordenar en pantalla: clave => nombre. */
function grupos_modulos(): array
{
    return ['partidos' => 'Partidos y campeonatos', 'personas' => 'Jugadores, alumnos y familias', 'clases' => 'Clases y avance',
            'dinero' => 'Dinero y cobros', 'difusion' => 'Difusión y público', 'equipo' => 'Equipo de trabajo', 'herramientas' => 'Herramientas', 'extras' => 'Extras'];
}

/** Valores de fábrica: módulo => [precio mensual USD, depende_de, grupo, orden]. */
function modulos_de_fabrica(): array
{
    return [
        'vocalia' => [5, [], 'partidos', 10], 'fixture_pro' => [3, [], 'partidos', 12], 'arbitros' => [4, [], 'partidos', 14],
        'carnets' => [3, [], 'personas', 20], 'inscripcion' => [4, [], 'personas', 22], 'esc_familias' => [4, [], 'personas', 24],
        'esc_entrenamientos' => [3, [], 'clases', 30], 'esc_evaluaciones' => [4, [], 'clases', 32], 'esc_formativas' => [5, ['esc_evaluaciones'], 'clases', 34],
        'acad_niveles' => [4, [], 'clases', 36], 'acad_recitales' => [3, [], 'clases', 38], 'acad_particulares' => [3, [], 'clases', 39],
        'finanzas' => [4, [], 'dinero', 40], 'pagos_tarjeta' => [5, [], 'dinero', 42], 'pago_payphone' => [4, ['esc_familias'], 'dinero', 43],
        'reservas' => [4, ['finanzas'], 'dinero', 44], 'entradas' => [5, [], 'dinero', 46], 'esc_tienda' => [3, [], 'dinero', 47], 'contabilidad' => [4, [], 'dinero', 48],
        'redes' => [3, [], 'difusion', 50], 'publico' => [3, [], 'difusion', 52], 'avisos' => [3, [], 'difusion', 54], 'avisos_tukan' => [0, [], 'difusion', 55], 'bienvenida_tukan' => [0, [], 'difusion', 57], // (11 dic 2026) sin precio y en todos los planes
        'acortador' => [0, [], 'difusion', 59], // (12 dic 2026) Achicar enlaces: sin precio y en todos los planes
         'videos' => [3, [], 'difusion', 56], 'dominio' => [2, [], 'difusion', 58],
        'esc_profesores' => [4, [], 'equipo', 60],
        'carga_masiva' => [2, [], 'herramientas', 70],
        // (21 oct 2026) fuera de los planes («*» no lo trae) y de la demo. (28 oct 2026) En TuAcademia: $5 al mes en el Básico, sin contar entre los
        // 3 módulos a elegir; incluido en el Completo. En modo ligas sigue por cotización (precio 0: el valor va como precio acordado).
        'asistente_ia' => [(defined('PRODUCTO') ? PRODUCTO : 'academia') === 'academia' ? 5 : 0, [], 'extras', 90],
        'facturacion' => [0, [], 'extras', 92], // (9 nov 2026) TuFactura se paga aparte; fuera de los planes y de la demo
    ];
}

/** Lo que el súper cambió del catálogo (tabla modulos_catalogo). */
function modulos_catalogo_guardado(bool $recargar = false): array
{
    static $c = null;
    if ($c !== null && !$recargar) return $c;
    try {
        return $c = array_column(filas('SELECT * FROM modulos_catalogo'), null, 'clave');
    } catch (Throwable) {
        return $c = [];
    }
}

/** Tipo de cuenta para los módulos: 'liga' o 'escuela'. */
function tipo_modulos(?array $l): string
{
    return ($l['tipo'] ?? 'liga') === 'escuela' ? 'escuela' : 'liga';
}

/**
 * Catálogo de módulos: id => [id, nombre, icono, descripcion, precio_mensual, depende_de, grupo, grupo_nombre, orden, para].
 * Con $tipo ('liga' | 'escuela') solo los de ese tipo y las dependencias que existen en ese tipo. Ordenado por grupo y orden.
 */
function catalogo_modulos(string $tipo = ''): array
{
    $fab = modulos_de_fabrica();
    $g = modulos_catalogo_guardado();
    $grupos = grupos_modulos();
    $orden_g = array_flip(array_keys($grupos));
    $r = [];
    foreach (modulos_sistema($tipo) as $k => $m) {
        [$ico, $nom, $para, $desc] = $m;
        [$precio, $dep, $grupo, $orden] = $fab[$k] ?? [3, [], 'herramientas', 90];
        $x = $g[$k] ?? null;
        if ($x) {
            if ($x['precio_mensual'] !== null && $x['precio_mensual'] !== '') $precio = (float)$x['precio_mensual'];
            if ($x['depende_de'] !== null) $dep = array_values(array_filter(array_map('trim', explode(',', (string)$x['depende_de']))));
            if ($x['grupo'] !== null && isset($grupos[$x['grupo']])) $grupo = (string)$x['grupo'];
            if (trim((string)$x['descripcion']) !== '') $desc = (string)$x['descripcion'];
            if ($x['orden'] !== null && $x['orden'] !== '') $orden = (int)$x['orden'];
        }
        $r[$k] = ['id' => $k, 'nombre' => $nom, 'icono' => $ico, 'descripcion' => $desc, 'precio_mensual' => round((float)$precio, 2), 'depende_de' => $dep,
                  'grupo' => $grupo, 'grupo_nombre' => $grupos[$grupo] ?? $grupo, 'orden' => $orden, 'para' => $para];
    }
    foreach ($r as $k => $m) $r[$k]['depende_de'] = array_values(array_filter($m['depende_de'], fn($d) => $d !== $k && isset($r[$d])));
    uasort($r, fn($a, $b) => [($orden_g[$a['grupo']] ?? 99), $a['orden'], $a['id']] <=> [($orden_g[$b['grupo']] ?? 99), $b['orden'], $b['id']]);
    return $r;
}

/** Todas las dependencias (directas y de las dependencias) de un módulo. */
function dependencias_modulo(string $id, array $cat): array
{
    $r = [];
    $pend = $cat[$id]['depende_de'] ?? [];
    while ($pend) {
        $d = array_shift($pend);
        if (isset($r[$d]) || $d === $id || !isset($cat[$d])) continue;
        $r[$d] = true;
        foreach ($cat[$d]['depende_de'] as $x) $pend[] = $x;
    }
    return array_keys($r);
}

/* ============================================================
 * 3) MÓDULOS DE UN CLIENTE
 * ============================================================ */

/** Módulos del plan de una cuenta (solo los de su tipo). */
function modulos_del_plan_cuenta(?array $l, ?array $pl = null, ?array $cat = null): array
{
    $cat ??= catalogo_modulos(tipo_modulos($l));
    $pl ??= $l ? plan_de_liga($l) : null;
    return array_values(array_intersect(array_keys($cat), modulos_plan($pl)));
}

/** Extra guardados de una cuenta (lista). */
function modulos_extra_cuenta(?array $l): array
{
    return array_values(array_unique(array_filter(array_map('trim', explode(',', (string)($l['modulos_extra'] ?? ''))))));
}

/** Quitados de una cuenta: [módulo => descuento $ por mes]. */
function modulos_quitados_cuenta(?array $l): array
{
    $j = json_decode((string)($l['modulos_quitados'] ?? ''), true);
    if (!is_array($j)) return [];
    $r = [];
    foreach ($j as $k => $v) if (is_string($k) && $k !== '') $r[$k] = round(max(0, (float)$v), 2);
    return $r;
}

function precio_acordado_cuenta(?array $l): ?float
{
    $v = $l['precio_acordado'] ?? null;
    return $v === null || $v === '' ? null : round((float)$v, 2);
}

/** Activos = (del plan − quitados) + extra, en el orden del catálogo, sin los que les falta una dependencia. */
function calcular_activos(array $del_plan, array $extra, array $quitados, array $cat): array
{
    $set = array_flip(array_merge(array_diff($del_plan, array_keys($quitados)), $extra));
    $r = array_values(array_filter(array_keys($cat), fn($k) => isset($set[$k])));
    // sin dependencias que falten (un plan armado a mano no regala lo que no paga): se repite hasta que no cambie
    do {
        $antes = count($r);
        $s = array_flip($r);
        $r = array_values(array_filter($r, fn($k) => !array_diff($cat[$k]['depende_de'], array_keys($s))));
    } while (count($r) !== $antes);
    return $r;
}

/** Precio mensual de un plan (el mensual, o el más barato por mes de sus períodos). */
function precio_mensual_plan(?array $pl): float
{
    if (!$pl) return 0.0;
    if ((float)$pl['precio_mensual'] > 0) return round((float)$pl['precio_mensual'], 2);
    $min = null;
    foreach (periodos_plan() as $k => [$meses]) {
        $p = (float)($pl['precio_' . $k] ?? 0);
        if ($p > 0) $min = $min === null ? $p / $meses : min($min, $p / $meses);
    }
    return round((float)$min, 2);
}

/** ¿La cuenta tiene todo encendido por ser demo (prueba o demo del sistema) sin módulos elegidos por el súper? */
function cuenta_con_todo(?array $l): bool
{
    if (!$l) return true;
    if (!empty($l['es_demo'])) return true;
    if ((int)($l['modulos_elegidos'] ?? 0) === 1) return false;
    return empty($l['plan_id']) || estado_suscripcion($l)['estado'] === 'prueba';
}

/** (28 oct 2026) Módulos que NO cuentan entre los que elige el cliente en el Básico: siempre a su precio del catálogo. */
function modulos_fuera_del_cupo(): array
{
    return modulos_fuera_de_planes(); // el Asistente IA ($5 al mes en el Básico, incluido en el Completo)
}

/** Módulos que el cliente elige con su plan (incluidos en el precio): planes.modulos_elegir. */
function modulos_elegir_plan(?array $pl): int
{
    return $pl ? max(0, min(50, (int)($pl['modulos_elegir'] ?? 0))) : 0;
}

/** Precio de cada módulo más después de los elegidos (planes.precio_modulo_extra), o null = el precio del catálogo. */
function precio_modulo_extra_plan(?array $pl): ?float
{
    $v = $pl['precio_modulo_extra'] ?? null;
    return $v === null || $v === '' ? null : round((float)$v, 2);
}

/**
 * Lo que cuesta al mes cada módulo extra con un plan (mismo cálculo que el Panel Tukán Central, Modulos::precioExtras):
 * los primeros planes.modulos_elegir (en el orden del catálogo, sin los de modulos_fuera_del_cupo()) van incluidos (0);
 * los demás cuestan planes.precio_modulo_extra (o su precio del catálogo); los de fuera del cupo, su precio del catálogo.
 * Devuelve [elegidos, precio_por_extra (id => $)].
 */
function precio_extras_plan(?array $pl, array $extra, array $cat): array
{
    $orden = array_values(array_filter(array_keys($cat), fn($k) => in_array($k, $extra, true)));
    $fuera = modulos_fuera_del_cupo();
    $elegidos = array_slice(array_values(array_diff($orden, $fuera)), 0, modulos_elegir_plan($pl));
    $fijo = precio_modulo_extra_plan($pl);
    $r = [];
    foreach ($orden as $k) {
        $r[$k] = in_array($k, $elegidos, true) ? 0.0 : (in_array($k, $fuera, true) || $fijo === null ? round((float)$cat[$k]['precio_mensual'], 2) : $fijo);
    }
    return [$elegidos, $r];
}

/**
 * Módulos de un cliente (Anexo B.2, igual en el conector y en Mi plan):
 * {del_plan, extra, quitados, activos, precio_plan, precio_extra, precio_deportes, descuento, precio_acordado, mensual, todos_en_demo,
 *  modulos_elegir, elegidos, por_elegir, precio_por_extra}. Con $pl: cómo quedaría con ese plan (para cotizar otro plan).
 * (28 oct 2026) elegidos = los extra que entran en los módulos a elegir del plan (no se cobran); por_elegir = los que le quedan.
 */
function modulos_cliente(array $l, ?array $pl = null): array
{
    $cat = catalogo_modulos(tipo_modulos($l));
    $pl ??= plan_de_liga($l);
    $del_plan = modulos_del_plan_cuenta($l, $pl, $cat);
    $extra = array_values(array_filter(modulos_extra_cuenta($l), fn($k) => isset($cat[$k]) && !in_array($k, $del_plan, true)));
    $quit = array_filter(modulos_quitados_cuenta($l), fn($k) => in_array($k, $del_plan, true), ARRAY_FILTER_USE_KEY);
    $todo = cuenta_con_todo($l);
    $activos = $todo ? array_values(array_diff(array_keys($cat), array_diff(modulos_fuera_de_planes(), $extra))) : calcular_activos($del_plan, $extra, $quit, $cat);
    $p_plan = precio_mensual_plan($pl);
    [$elegidos, $por_extra] = precio_extras_plan($pl, $extra, $cat);
    $p_extra = round(array_sum($por_extra), 2);
    $p_dep = empty($l['es_demo']) && function_exists('precio_modulos') ? (float)precio_modulos(deportes_cobrados($l))['extra'] : 0.0;
    $desc = round(array_sum($quit), 2);
    $acordado = precio_acordado_cuenta($l);
    $elegir = modulos_elegir_plan($pl);
    return [
        'del_plan' => $del_plan, 'extra' => $extra, 'quitados' => array_keys($quit), 'descuentos' => (object)$quit, 'activos' => $activos,
        'precio_plan' => $p_plan, 'precio_extra' => $p_extra, 'precio_deportes' => round($p_dep, 2), 'descuento' => $desc,
        'precio_acordado' => $acordado, 'mensual' => $acordado ?? round(max(0, $p_plan + $p_extra + $p_dep - $desc), 2),
        'todos_en_demo' => $todo && empty($l['es_demo']),
        'modulos_elegir' => $elegir, 'elegidos' => $elegidos, 'por_elegir' => max(0, $elegir - count($elegidos)),
        'precio_por_extra' => (object)$por_extra, 'precio_modulo_extra' => precio_modulo_extra_plan($pl),
    ];
}

/** ¿La cuenta cambió algo de su plan (extra, quitados o precio acordado)? */
function modulos_personalizados(array $l): bool
{
    $m = modulos_cliente($l);
    return $m['extra'] || $m['quitados'] || $m['precio_acordado'] !== null;
}

/**
 * Lo que se suma (o resta) por mes al precio de un plan por los módulos de la cuenta: extra que ese plan no trae − descuento
 * de los quitados que ese plan sí trae. Lo usa opciones_precio() (app/v12.php) para Mi plan, cotizar y registrar pago.
 */
function modulos_ajuste_mes(?array $l, ?array $pl): float
{
    if (!$l || !empty($l['es_demo']) || empty($l['id'])) return 0.0;
    $m = modulos_cliente($l, $pl); // (28 oct 2026) con los módulos a elegir de ese plan (incluidos) y el precio de cada uno más
    return round($m['precio_extra'] - $m['descuento'], 2);
}

/** (28 oct 2026) Qué módulos trae un plan, en corto: «20 de 21 módulos» o «La base + 3 módulos a su elección». */
function texto_modulos_plan(?array $pl, string $tipo = ''): string
{
    // (4 dic 2026) sin contar los que todo plan trae (Avisos de Tukán): no se venden ni se eligen
    $cat_t = array_diff_key(catalogo_modulos($tipo), array_flip(modulos_incluidos_siempre()));
    $total = count($cat_t);
    $n = count(array_intersect(modulos_plan($pl), array_keys($cat_t)));
    $el = modulos_elegir_plan($pl);
    if ($el > 0) return ($n ? $n . ' módulo' . ($n === 1 ? '' : 's') . ' + ' : 'La base + ') . $el . ' módulo' . ($el === 1 ? '' : 's') . ' a su elección';
    return $n . ' de ' . $total . ' módulos';
}

/** Nombres de una lista de módulos: «📱 Vocalía en vivo, 🪪 Carnets». */
function nombres_modulos(array $ids, ?array $cat = null): string
{
    $cat ??= catalogo_modulos();
    return implode(', ', array_map(fn($k) => isset($cat[$k]) ? $cat[$k]['icono'] . ' ' . $cat[$k]['nombre'] : $k, $ids));
}

/**
 * Enciende y apaga módulos de una cuenta (Mi plan aprobado, Ligas → Editar y el Panel Tukán Central).
 * $o: precio_acordado (si viene la clave: número o null para quitarlo), descuentos [módulo => $] para los quitados,
 *     motivo, por (quién). Valida dependencias (no se apaga uno del que depende otro encendido) y enciende las
 *     dependencias que falten. NUNCA borra datos. Devuelve [antes, despues, encendidos, apagados, auto, sin_cambios, texto].
 */
function cambiar_modulos_cuenta(array $l, array $encender, array $apagar, array $o = []): array
{
    $cat = catalogo_modulos(tipo_modulos($l));
    $antes = modulos_cliente($l);
    foreach ([$encender, $apagar] as $lista) {
        foreach ($lista as $k) {
            if (!is_string($k) || !isset($cat[$k])) throw new RuntimeException('El módulo «' . (is_scalar($k) ? (string)$k : '?') . '» no existe para ' . (tipo_modulos($l) === 'escuela' ? 'escuelas y academias' : 'ligas') . '.');
        }
    }
    $encender = array_values(array_unique($encender));
    $apagar = array_values(array_unique($apagar));
    if ($ambos = array_intersect($encender, $apagar)) throw new RuntimeException('No se puede encender y apagar a la vez: ' . nombres_modulos($ambos, $cat) . '.');
    $del_plan = $antes['del_plan'];
    // en la demo sin módulos elegidos tiene TODO: se parte de lo que ve (todo encendido) para que solo cambie lo pedido
    $extra = $antes['todos_en_demo'] ? array_values(array_diff(array_keys($cat), $del_plan)) : $antes['extra'];
    $quit = $antes['todos_en_demo'] ? [] : (array)$antes['descuentos'];
    $activos_antes = $antes['activos'];
    $auto = [];
    foreach ($encender as $k) {
        foreach (array_merge([$k], dependencias_modulo($k, $cat)) as $x) {
            if (in_array($x, $apagar, true)) throw new RuntimeException('No se puede apagar ' . nombres_modulos([$x], $cat) . ': lo necesita ' . nombres_modulos([$k], $cat) . '.');
            if ($x !== $k && !in_array($x, $activos_antes, true) && !in_array($x, $encender, true)) $auto[] = $x;
            if (in_array($x, $del_plan, true)) unset($quit[$x]);
            elseif (!in_array($x, $extra, true)) $extra[] = $x;
        }
    }
    $desc_in = is_array($o['descuentos'] ?? null) ? $o['descuentos'] : [];
    foreach ($desc_in as $k => $v) {
        if (!isset($cat[$k]) || !is_numeric($v) || (float)$v < 0 || (float)$v > 10000) throw new RuntimeException('Descuento no válido para ' . (isset($cat[$k]) ? $cat[$k]['nombre'] : (string)$k) . '.');
    }
    foreach ($apagar as $k) {
        if (in_array($k, $del_plan, true)) $quit[$k] = round((float)($desc_in[$k] ?? $quit[$k] ?? 0), 2);
        $extra = array_values(array_diff($extra, [$k]));
    }
    foreach ($desc_in as $k => $v) if (isset($quit[$k])) $quit[$k] = round((float)$v, 2);
    $despues_activos = calcular_activos($del_plan, $extra, $quit, $cat);
    // nadie que estaba encendido puede quedar sin lo que necesita (si se cae, es porque se apagó una dependencia suya)
    foreach (array_diff($activos_antes, $despues_activos, $apagar) as $k) {
        $falta = array_intersect(dependencias_modulo($k, $cat), $apagar);
        if ($falta) throw new RuntimeException('No se puede apagar ' . nombres_modulos(array_values($falta), $cat) . ': ' . nombres_modulos([$k], $cat) . ' depende de él. Apague también ' . $cat[$k]['nombre'] . '.');
    }
    $acordado = precio_acordado_cuenta($l);
    if (array_key_exists('precio_acordado', $o)) {
        $v = $o['precio_acordado'];
        if ($v === null || $v === '') $acordado = null;
        elseif (!is_numeric($v) || (float)$v < 0 || (float)$v > 100000) throw new RuntimeException('El precio acordado debe ser un número de 0 a 100000 (o vacío para quitarlo).');
        else $acordado = round((float)$v, 2);
    }
    $orden = fn(array $ks) => implode(',', array_values(array_filter(array_keys($cat), fn($k) => in_array($k, $ks, true))));
    $json = function (array $q): string { ksort($q); return $q ? json_encode(array_map(fn($x) => round((float)$x, 2), $q), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION) : ''; };
    $extra_txt = $orden($extra);
    $quit_txt = $json($quit);
    $sin = $extra_txt === $orden(modulos_extra_cuenta($l)) && $quit_txt === $json(modulos_quitados_cuenta($l))
        && $acordado === precio_acordado_cuenta($l) && (int)($l['modulos_elegidos'] ?? 0) === 1;
    if (!$sin) {
        q('UPDATE ligas SET modulos_extra = ?, modulos_quitados = ?, precio_acordado = ?, modulos_elegidos = 1 WHERE id = ?', [$extra_txt, $quit_txt, $acordado, $l['id']]);
    }
    $l2 = fila('SELECT * FROM ligas WHERE id = ?', [$l['id']]) ?? $l;
    $despues = modulos_cliente($l2);
    $enc = array_values(array_diff($despues['activos'], $activos_antes));
    $apg = array_values(array_diff($activos_antes, $despues['activos']));
    $partes = [];
    if ($enc) $partes[] = 'encendió ' . nombres_modulos($enc, $cat);
    if ($apg) $partes[] = 'apagó ' . nombres_modulos($apg, $cat);
    if ($auto) $partes[] = 'también encendió (los necesita) ' . nombres_modulos(array_values(array_unique($auto)), $cat);
    if ($acordado !== $antes['precio_acordado']) $partes[] = $acordado === null ? 'quitó el precio acordado' : 'precio acordado ' . dinero($acordado) . ' al mes';
    $texto = $partes ? ucfirst(implode('; ', $partes)) . '. Mensual: ' . dinero($despues['mensual']) . '.' : 'Los módulos ya estaban así.';
    if (!$sin) {
        bitacora_evento('ventas', 'Módulos de ' . $l['nombre'] . ': ' . $texto . (($o['motivo'] ?? '') !== '' ? ' Motivo: ' . mb_substr((string)$o['motivo'], 0, 200) : '') . (($o['por'] ?? '') !== '' ? ' (' . $o['por'] . ')' : ''), (int)$l['id']);
    }
    return ['antes' => $antes, 'despues' => $despues, 'encendidos' => $enc, 'apagados' => $apg, 'auto' => array_values(array_unique($auto)), 'sin_cambios' => $sin, 'texto' => $texto];
}

/**
 * Guarda el catálogo (precio, descripción, orden, grupo, dependencias) y los módulos de cada plan.
 * $mods: [{id, precio_mensual?, descripcion?, orden?, grupo?, depende_de?}] · $planes: [{codigo, modulos: [ids] | "*"}].
 * Devuelve la cantidad de cambios. Revisa que las dependencias no formen un círculo.
 */
function guardar_catalogo_modulos(array $mods, array $planes, string $por): int
{
    $cat = catalogo_modulos();
    $g = modulos_catalogo_guardado(true);
    $n = 0;
    foreach ($mods as $i => $m) {
        if (!is_array($m) || !is_string($m['id'] ?? null) || !isset($cat[$m['id']])) throw new RuntimeException('Módulo ' . ($i + 1) . ': no existe.');
        $k = $m['id'];
        $fila = $g[$k] ?? ['precio_mensual' => null, 'depende_de' => null, 'grupo' => null, 'descripcion' => '', 'orden' => null];
        $nuevo = $fila;
        if (array_key_exists('precio_mensual', $m)) {
            if (!is_numeric($m['precio_mensual']) || (float)$m['precio_mensual'] < 0 || (float)$m['precio_mensual'] > 10000) throw new RuntimeException('Precio no válido para ' . $cat[$k]['nombre'] . ' (0 a 10000).');
            $nuevo['precio_mensual'] = round((float)$m['precio_mensual'], 2);
        }
        if (array_key_exists('descripcion', $m)) {
            if (!is_string($m['descripcion']) || mb_strlen($m['descripcion']) > 400) throw new RuntimeException('La descripción de ' . $cat[$k]['nombre'] . ' puede tener hasta 400 caracteres.');
            $nuevo['descripcion'] = trim(strip_tags($m['descripcion']));
        }
        if (array_key_exists('orden', $m)) {
            if (!is_numeric($m['orden']) || (int)$m['orden'] < 0 || (int)$m['orden'] > 999) throw new RuntimeException('Orden no válido para ' . $cat[$k]['nombre'] . ' (0 a 999).');
            $nuevo['orden'] = (int)$m['orden'];
        }
        if (array_key_exists('grupo', $m)) {
            if (!is_string($m['grupo']) || !isset(grupos_modulos()[$m['grupo']])) throw new RuntimeException('Grupo no válido para ' . $cat[$k]['nombre'] . ' (' . implode(', ', array_keys(grupos_modulos())) . ').');
            $nuevo['grupo'] = $m['grupo'];
        }
        if (array_key_exists('depende_de', $m)) {
            if (!is_array($m['depende_de']) || array_diff($m['depende_de'], array_keys($cat)) || in_array($k, $m['depende_de'], true)) throw new RuntimeException('Dependencias no válidas para ' . $cat[$k]['nombre'] . '.');
            $nuevo['depende_de'] = implode(',', array_values(array_unique($m['depende_de'])));
        }
        if ($nuevo == $fila && isset($g[$k])) continue;
        if ($nuevo == $fila) continue;
        q('INSERT OR REPLACE INTO modulos_catalogo (clave, precio_mensual, depende_de, grupo, descripcion, orden, actualizado, por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$k, $nuevo['precio_mensual'], $nuevo['depende_de'], $nuevo['grupo'], (string)$nuevo['descripcion'], $nuevo['orden'], date('Y-m-d H:i:s'), mb_substr($por, 0, 120)]);
        $n++;
    }
    modulos_catalogo_guardado(true);
    // sin círculos de dependencias
    $cat2 = catalogo_modulos();
    foreach ($cat2 as $k => $x) {
        if (in_array($k, dependencias_modulo($k, $cat2), true)) throw new RuntimeException('Las dependencias forman un círculo en ' . $x['nombre'] . '.');
        foreach ($x['depende_de'] as $d) if (in_array($k, dependencias_modulo($d, $cat2), true)) throw new RuntimeException('Las dependencias forman un círculo entre ' . $x['nombre'] . ' y ' . $cat2[$d]['nombre'] . '.');
    }
    foreach ($planes as $i => $p) {
        if (!is_array($p)) throw new RuntimeException('Plan ' . ($i + 1) . ': no válido.');
        $cod = $p['codigo'] ?? null;
        $pl = (is_string($cod) || is_int($cod)) && ctype_digit((string)$cod) ? fila('SELECT * FROM planes WHERE id = ?', [(int)$cod]) : null;
        if (!$pl) throw new RuntimeException('Plan ' . ($i + 1) . ': no existe.');
        $ms = $p['modulos'] ?? null;
        $regulares = array_values(array_diff(array_keys($cat2), modulos_fuera_de_planes())); // (21 oct 2026) «*» no incluye el Asistente IA: se nombra aparte
        if ($ms === '*') $txt = '*';
        elseif (is_array($ms) && !array_diff($ms, array_keys($cat2))) $txt = !array_diff($regulares, $ms)
            ? '*' . implode('', array_map(fn($k) => ',' . $k, array_values(array_intersect(modulos_fuera_de_planes(), $ms))))
            : (implode(',', array_values(array_filter(array_keys($cat2), fn($k) => in_array($k, $ms, true)))) ?: '-'); // (28 oct 2026) '-' = ninguno (vacío sería «todos»)
        elseif ($ms === null && !array_key_exists('modulos', $p)) $txt = (string)$pl['modulos']; // (28 oct 2026) solo cambia el precio o los módulos a elegir
        else throw new RuntimeException('Módulos no válidos en el plan ' . $pl['nombre'] . '.');
        // (28 oct 2026) módulos que elige el cliente (incluidos) y precio de cada módulo más (null = el del catálogo)
        if (array_key_exists('modulos_elegir', $p)) {
            $v = $p['modulos_elegir'];
            if ($v === null || $v === '') $v = 0;
            if (!is_numeric($v) || (int)$v != $v || (int)$v < 0 || (int)$v > 50) throw new RuntimeException('Los módulos que elige el cliente deben ser de 0 a 50 en el plan ' . $pl['nombre'] . '.');
            if ((int)$v !== (int)($pl['modulos_elegir'] ?? 0)) {
                q('UPDATE planes SET modulos_elegir = ? WHERE id = ?', [(int)$v, $pl['id']]);
                $n++;
            }
        }
        if (array_key_exists('precio_modulo_extra', $p)) {
            $v = $p['precio_modulo_extra'];
            if ($v !== null && $v !== '' && (!is_numeric($v) || (float)$v < 0 || (float)$v > 10000)) throw new RuntimeException('El precio de cada módulo más no es válido en el plan ' . $pl['nombre'] . ' (0 a 10000, o vacío = el del catálogo).');
            $v = $v === null || $v === '' ? null : round((float)$v, 2);
            if ($v !== precio_modulo_extra_plan($pl)) {
                q('UPDATE planes SET precio_modulo_extra = ? WHERE id = ?', [$v, $pl['id']]);
                $n++;
            }
        }
        if (array_key_exists('precio_mensual', $p)) {
            if (!is_numeric($p['precio_mensual']) || (float)$p['precio_mensual'] < 0 || (float)$p['precio_mensual'] > 100000) throw new RuntimeException('Precio no válido en el plan ' . $pl['nombre'] . '.');
            if (round((float)$p['precio_mensual'], 2) !== round((float)$pl['precio_mensual'], 2)) {
                q('UPDATE planes SET precio_mensual = ? WHERE id = ?', [round((float)$p['precio_mensual'], 2), $pl['id']]);
                $n++;
            }
        }
        if ($txt !== (string)$pl['modulos']) {
            q('UPDATE planes SET modulos = ? WHERE id = ?', [$txt, $pl['id']]);
            $n++;
        }
    }
    if ($n) bitacora_evento('ventas', 'Cambió el catálogo de módulos y planes (' . $n . ' cambio' . ($n === 1 ? '' : 's') . ') · ' . $por);
    return $n;
}

/* ============================================================
 * 4) PEDIDOS DESDE «MI PLAN» (solicitud cambio_modulos)
 * ============================================================ */

/** El cliente pide encender módulos (y, si quiere, apagar). Crea el pedido y avisa al súper. Devuelve el id. */
function crear_pedido_modulos(array $l, string $quien, array $encender, array $apagar = [], string $mensaje = ''): int
{
    $cat = catalogo_modulos(tipo_modulos($l));
    $act = modulos_cliente($l)['activos'];
    $encender = array_values(array_unique(array_filter($encender, fn($k) => is_string($k) && isset($cat[$k]))));
    $apagar = array_values(array_unique(array_filter($apagar, fn($k) => is_string($k) && isset($cat[$k]) && in_array($k, $act, true))));
    if (!$encender && !$apagar) throw new RuntimeException('Elija el módulo que quiere.');
    if (cuenta_con_todo($l) && !$apagar && !array_diff($encender, $act)) {
        // en la demo ya tiene todo encendido: igual se anota (es lo que quiere contratar)
    }
    $ya = fila("SELECT id FROM modulos_pedidos WHERE liga_id = ? AND estado = 'pendiente' AND encender = ? AND apagar = ?", [$l['id'], implode(',', $encender), implode(',', $apagar)]);
    if ($ya) throw new RuntimeException('Ya pidió eso y está por revisar. Le avisamos apenas lo atendamos.');
    if ((int)valor("SELECT COUNT(*) FROM modulos_pedidos WHERE liga_id = ? AND estado = 'pendiente'", [$l['id']]) >= 10) throw new RuntimeException('Tiene 10 pedidos por revisar. Espere a que los atendamos.');
    q('INSERT INTO modulos_pedidos (liga_id, encender, apagar, mensaje, pedido_por, creado) VALUES (?, ?, ?, ?, ?, ?)',
        [$l['id'], implode(',', $encender), implode(',', $apagar), mb_substr(trim(strip_tags($mensaje)), 0, 500), mb_substr($quien, 0, 160), date('Y-m-d H:i:s')]);
    $id = (int)db()->lastInsertId();
    // (28 oct 2026) cuánto sube el mensual (los que entran en los módulos a elegir del plan no suben nada)
    $antes = modulos_cliente($l);
    $l2 = $l;
    $l2['modulos_extra'] = implode(',', array_merge($antes['extra'], array_values(array_diff($encender, $act, $antes['del_plan']))));
    $precio = round(modulos_cliente($l2)['precio_extra'] - $antes['precio_extra'], 2);
    bitacora_evento('ventas', 'Pidió módulos desde Mi plan: ' . nombres_modulos($encender ?: $apagar, $cat) . ($apagar && $encender ? ' (y quitar ' . nombres_modulos($apagar, $cat) . ')' : ($apagar ? ' (quitar)' : '')), (int)$l['id'], $id);
    if (function_exists('aviso_super')) {
        aviso_super('🧩 <b>Pedido de módulos</b>' . "\n" . e($l['nombre']) . ': ' . e(nombres_modulos($encender, $cat)) . ($apagar ? "\nQuitar: " . e(nombres_modulos($apagar, $cat)) : '')
            . ($precio > 0 ? "\n+" . dinero($precio) . ' al mes' : ($antes['por_elegir'] > 0 ? "\nEntra en los módulos a elegir de su plan" : '')) . "\nRevíselo en el Panel Tukán Central o en Ligas → Editar.", 'modped:' . $id);
    }
    return $id;
}

function estados_pedido_modulos(): array
{
    return ['pendiente' => 'Por revisar', 'aprobada' => 'Aprobado', 'rechazada' => 'No aprobado'];
}

/** Aprueba un pedido: enciende/apaga (con las mismas reglas) y le avisa al cliente. */
function aprobar_pedido_modulos(int $id, string $por, array $o = []): array
{
    $p = fila('SELECT * FROM modulos_pedidos WHERE id = ?', [$id]) ?? throw new RuntimeException('Ese pedido ya no existe.');
    if ($p['estado'] !== 'pendiente') throw new RuntimeException('Ese pedido ya fue atendido (' . (estados_pedido_modulos()[$p['estado']] ?? $p['estado']) . ').');
    $l = fila('SELECT * FROM ligas WHERE id = ?', [$p['liga_id']]) ?? throw new RuntimeException('La cuenta ya no existe.');
    $enc = $o['encender'] ?? array_values(array_filter(explode(',', (string)$p['encender'])));
    $apg = $o['apagar'] ?? array_values(array_filter(explode(',', (string)$p['apagar'])));
    $r = cambiar_modulos_cuenta($l, $enc, $apg, ['por' => $por, 'motivo' => 'Pedido #' . $id . ' desde Mi plan'] + array_intersect_key($o, array_flip(['precio_acordado', 'descuentos'])));
    q("UPDATE modulos_pedidos SET estado = 'aprobada', atendido_por = ?, atendido_en = ?, respuesta = ? WHERE id = ?", [mb_substr($por, 0, 160), date('Y-m-d H:i:s'), mb_substr((string)($o['nota'] ?? $r['texto']), 0, 500), $id]);
    foreach (tg_chats_admins((int)$l['id']) as $c) tg_encolar((int)$l['id'], $c, '🧩 <b>Módulos activados</b>' . "\n" . e($r['texto']) . "\nVer: " . url_base() . 'admin.php?p=mi_plan', '', 'modok:' . $id . ':' . $c);
    return $r + ['liga' => $l, 'pedido' => $p];
}

function rechazar_pedido_modulos(int $id, string $por, string $motivo): array
{
    $p = fila('SELECT * FROM modulos_pedidos WHERE id = ?', [$id]) ?? throw new RuntimeException('Ese pedido ya no existe.');
    if ($p['estado'] !== 'pendiente') throw new RuntimeException('Ese pedido ya fue atendido (' . (estados_pedido_modulos()[$p['estado']] ?? $p['estado']) . ').');
    $motivo = trim(strip_tags($motivo));
    if (mb_strlen($motivo) < 3) throw new RuntimeException('Escriba el motivo para el cliente.');
    q("UPDATE modulos_pedidos SET estado = 'rechazada', atendido_por = ?, atendido_en = ?, respuesta = ? WHERE id = ?", [mb_substr($por, 0, 160), date('Y-m-d H:i:s'), mb_substr($motivo, 0, 500), $id]);
    $l = fila('SELECT * FROM ligas WHERE id = ?', [$p['liga_id']]);
    bitacora_evento('ventas', 'No aprobó el pedido de módulos #' . $id . ': ' . $motivo . ' (' . $por . ')', (int)$p['liga_id'], $id);
    if ($l) foreach (tg_chats_admins((int)$l['id']) as $c) tg_encolar((int)$l['id'], $c, '🧩 <b>Pedido de módulos no aprobado</b>' . "\n" . e($motivo), '', 'modno:' . $id . ':' . $c);
    return ['pedido' => $p, 'liga' => $l];
}

/* ============================================================
 * 5) MAPA DE PÁGINAS Y PORTALES (qué es base y qué es de un módulo)
 * ============================================================ */

/** Páginas del panel (admin.php?p=…) que son BASE (no dependen de ningún módulo) o solo del súper usuario. */
function paginas_base(): array
{
    return [
        // entrar y cuenta
        'login', 'salir', 'inicio', 'clave', 'seguridad', 'eliminar_cuenta', 'mis_datos', 'usuarios', 'bitacora', 'config', 'mi_plan', 'soporte', 'novedades', 'datos', 'referidos', 'indicadores',
        'tufactura', // (9 nov 2026) Factura electrónica: apagada muestra qué es TuFactura y cómo pedirla
        'ayuda', // (21 oct 2026) Ayuda con preguntas frecuentes: para todos los planes
        // liga: equipos, jugadores, campeonatos (base)
        'equipos', 'equipo', 'jugador', 'torneos', 'torneo', 'partido', 'planilla', 'programar', 'acumuladas', 'competencias', 'carrera', 'duelo', 'bolos', 'pruebas', 'indiv',
        'federacion', 'olimpiadas', 'requisitos', 'requisito_doc', 'examenes', 'imprimir',
        // escuela (base)
        'alumnos', 'alumno', 'grupos', 'asistencia', 'cobros', 'esc_recibo', 'escuela_config', 'escuela_inicio', 'mensajes',
        // solo el súper usuario de Tukán
        'ligas', 'planes', 'suscripciones', 'ajustes', 'vendedores', 'negocio', 'demos', 'portales', 'embudo', 'modulos', 'pasarela', 'google_play', 'ayuda_faq',
    ];
}

/**
 * Portales y archivos de public/: módulo que exigen, o 'base'. Los que dicen «firmado:…» solo funcionan con enlaces que
 * crean las páginas de ese módulo. pagar/plux: el cobro de la SUSCRIPCIÓN es base; el de equipos y familias exige el módulo.
 */
function mapa_portales(): array
{
    return [
        'admin.php' => 'base (cada página: modulo_de_pagina / paginas_base)', 'index.php' => 'base (las pestañas de cada módulo se revisan adentro)',
        'app.php' => 'base', 'calendario.php' => 'base', 'foto.php' => 'base', 'manifest.php' => 'base', 'push.php' => 'base', 'sitemap.php' => 'base',
        'tukan_central.php' => 'base', 'vendedor.php' => 'base', 'descargar.php' => 'base', 'assetlinks.php' => 'base', 'play.php' => 'base (app de Google Play)',
        'vocal.php' => 'vocalia', 'arbitro.php' => 'arbitros', 'delegado.php' => 'inscripcion', 'mi.php' => 'carnets', 'carnet.php' => 'carnets', 'familia.php' => 'esc_familias',
        'e.php' => 'entradas', 'puerta.php' => 'entradas', 'widget.php' => 'publico', 'imagen.php' => 'redes', 'certificado.php' => 'acad_niveles',
        'pagar.php' => 'pagos_tarjeta', 'plux_pagar.php' => 'pagos_tarjeta', 'plux_3ds.php' => 'firmado:pagos_tarjeta', 'payphone.php' => 'firmado:pago_payphone',
        'video.php' => 'firmado:videos',
    ];
}

function modulo_de_portal(string $archivo): string
{
    $m = mapa_portales()[$archivo] ?? '';
    if ($m === '' || str_starts_with($m, 'base')) return '';
    return str_starts_with($m, 'firmado:') ? substr($m, 8) : $m;
}

/** Pestañas de la página pública de una liga que son de un módulo: v => módulo. */
function modulo_de_vista_publica(string $v): string
{
    return ['votar' => 'publico', 'polla' => 'publico', 'reservar' => 'reservas', 'entradas' => 'entradas', 'fixture_pdf' => 'fixture_pro', 'esquema' => 'fixture_pro'][$v] ?? '';
}

/**
 * ¿La cuenta tiene encendido el módulo? Si el módulo no es de su tipo (p. ej. «Patrocinadores» en una escuela), se respeta
 * lo de siempre: lo tiene si su plan lo trae (así no se le quita nada a nadie con el modelo nuevo).
 */
function modulo_encendido(?array $liga, string $m): bool
{
    if (!$liga || $m === '') return true;
    if (!isset(catalogo_modulos(tipo_modulos($liga))[$m])) return cuenta_con_todo($liga) || in_array($m, modulos_plan(plan_de_liga($liga)), true) || in_array($m, modulos_extra_cuenta($liga), true);
    return modulo_activo($liga, $m);
}

/** Dentro del panel: si la cuenta no tiene el módulo, error con el texto de siempre (admin.php lo muestra y vuelve). */
function exigir_modulo_panel(?array $liga, string $m): void
{
    if (!$liga || $m === '' || es_super() || modulo_encendido($liga, $m)) return;
    throw new RuntimeException(texto_app_ios('Su plan no incluye «' . nombre_modulo($m) . '». Puede pedirlo en ⭐ Mi plan.', '«' . nombre_modulo($m) . '» no está activo en esta cuenta.')); // (29 nov 2026) iPhone: sin «plan»
}

/** Para los portales que no muestran página (JSON o imagen): 403 corto si la cuenta no tiene el módulo. */
function exigir_modulo_corto(?array $liga, string $m, bool $json = false): void
{
    if (!$liga || $m === '' || modulo_encendido($liga, $m)) return;
    http_response_code(403);
    header('Cache-Control: no-store');
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'status' => 'failed', 'message' => 'No disponible en el plan de ' . $liga['nombre'] . '.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    exit('No disponible en el plan de ' . $liga['nombre'] . '.');
}

/* ============================================================
 * 6) TEXTOS DE VENTA (18 oct 2026: «nada se da gratis, todo se pide demo»)
 * ============================================================ */

/** Ahorro de pagar varios meses juntos: «ahorra 1 mes» / «ahorra 2 meses» (antes decía «meses gratis»). */
function texto_ahorro(int|float|string $meses): string
{
    $n = (int)$meses;
    return 'ahorra ' . $n . ' mes' . ($n === 1 ? '' : 'es');
}

/* ============================================================
 * 6.1) PRECIOS DEL SOFTWARE: SOLO TUKÁN LOS VE (20 oct 2026)
 *  Regla del dueño: los precios del software Tukán nunca se publican; siempre se pide cotización. El cliente ve solo el
 *  total que ya paga por su propio plan. Lo que no tiene (módulos, planes, deportes o disciplinas) dice «Pedir cotización»
 *  y el pedido llega al Panel Tukán Central (módulos: cambio_modulos; planes y deportes: ticket de soporte «Pagos, plan o
 *  factura»). El súper usuario y el Panel Tukán Central siguen viendo todos los precios.
 * ============================================================ */

/** ¿Puede ver los precios del software? Solo el súper usuario de Tukán (el panel central los lee por el conector). */
function ver_precios_software(): bool
{
    return function_exists('es_super') && es_super() && !(function_exists('en_app_ios') && en_app_ios()); // (25 nov 2026) en el iPhone, ni el súper
}

/** Lo que se puede cotizar desde Mi plan: 'plan' (el suyo), 'plan:ID', 'deporte:CLAVE' o 'deportes'. Devuelve [asunto, texto] o lanza. */
function tema_cotizacion(array $l, string $que): array
{
    $tipo = ($l['tipo'] ?? 'liga') === 'escuela' ? 'escuela' : 'liga';
    $disc = function_exists('es_academia') && es_academia() ? 'disciplina' : 'deporte';
    if (preg_match('/^plan:(\d+)$/', $que, $m)) {
        $pl = fila("SELECT * FROM planes WHERE id = ? AND activo = 1 AND tipo_cuenta IN ('ambos', ?)", [(int)$m[1], $tipo]) ?? throw new RuntimeException('Ese plan ya no está disponible.');
        return ['Cotización: plan ' . $pl['nombre'], 'Hola, queremos la cotización del plan ' . $pl['nombre'] . ' para ' . $l['nombre'] . '.'];
    }
    if (preg_match('/^deporte:([a-z0-9_]+)$/', $que, $m) && function_exists('modulos_deporte')) {
        $md = modulos_deporte(true)[$m[1]] ?? throw new RuntimeException('Elija el ' . $disc . ' que quiere agregar.');
        return ['Cotización: ' . $disc . ' ' . $md['nombre'], 'Hola, queremos agregar ' . $md['nombre'] . ' a ' . $l['nombre'] . '. ¿Nos envían la cotización?'];
    }
    if ($que === 'plan') return ['Cotización: mi plan', 'Hola, queremos la cotización del plan para ' . $l['nombre'] . '.'];
    if ($que === 'deportes') return ['Cotización: otro ' . $disc, 'Hola, queremos agregar otro ' . $disc . ' a ' . $l['nombre'] . '. ¿Nos envían la cotización?'];
    throw new RuntimeException('Elija qué quiere cotizar.');
}

/** El cliente pide una cotización: queda como ticket «Pagos, plan o factura» (llega al súper y al Panel Tukán Central). */
function pedir_cotizacion(array $l, string $que, string $mensaje = ''): int
{
    if (function_exists('en_app_tienda') && en_app_tienda()) throw new RuntimeException('Esta acción no está disponible en la app.'); // (13 nov 2026) Google Play o iPhone
    [$asunto, $texto] = tema_cotizacion($l, $que);
    $ya = fila("SELECT id FROM soporte_tickets WHERE liga_id = ? AND asunto = ? AND estado NOT IN ('resuelto', 'cerrado')", [$l['id'], mb_substr($asunto, 0, 120)]);
    if ($ya) throw new RuntimeException('Ya pidió esa cotización. Le respondemos en ❓ Soporte apenas la tengamos.');
    $mensaje = trim(strip_tags($mensaje));
    return crear_ticket($l, ['tipo' => 'pagos', 'asunto' => $asunto, 'texto' => $texto . ($mensaje !== '' ? "\n\n" . $mensaje : ''), 'pagina' => 'mi_plan', 'detalle' => ['cotizacion' => $que]]);
}

/** Botón «Pedir cotización» (formulario a Mi plan). */
function html_boton_cotizacion(string $que, string $etiqueta = 'Pedir cotización', string $clase = 'btn btn-chico'): string
{
    if (function_exists('en_app_tienda') && en_app_tienda()) return ''; // (13 nov 2026) en la app de Google Play o de iPhone no se cotiza el software por fuera
    if (function_exists('puede') && !puede('config', true)) return '<span class="etiqueta">Por cotización</span>';
    return '<form method="post" action="admin.php?p=mi_plan" class="inline">' . csrf_campo() . '<input type="hidden" name="accion" value="pedir_cotizacion">'
        . '<input type="hidden" name="que" value="' . e($que) . '"><button class="' . e($clase) . '">' . e($etiqueta) . '</button></form>';
}

/* ============================================================
 * 7) PANTALLAS
 * ============================================================ */

/**
 * Interruptores de módulos de una cuenta (Ligas → Editar, solo el súper): encendido/apagado, precio, descuento del
 * quitado, precio acordado y total. Se guarda con accion=modulos_cuenta (app/admin/ligas.php).
 */
function html_interruptores_modulos(array $l): string
{
    $cat = catalogo_modulos(tipo_modulos($l));
    $m = modulos_cliente($l);
    $act = array_flip($m['activos']);
    $plan = array_flip($m['del_plan']);
    $desc = (array)$m['descuentos'];
    $pl = plan_de_liga($l);
    $por_extra = (array)$m['precio_por_extra'];
    $fijo = $m['precio_modulo_extra'];
    // (28 oct 2026) lo que costaría un módulo que no tiene: entra en los que elige (si le quedan) o cuesta «cada módulo más»
    $costaria = fn(string $k) => in_array($k, modulos_fuera_del_cupo(), true) || $fijo === null ? (float)$cat[$k]['precio_mensual'] : $fijo;
    ob_start();
    ?>
    <div class="tarjeta" id="modulos-cuenta" style="margin-top:14px">
      <h2 style="margin-top:0">🧩 Módulos de <?= e($l['nombre']) ?></h2>
      <p class="suave" style="margin-top:0">Plan: <b><?= $pl ? e($pl['nombre']) . ' (' . dinero($m['precio_plan']) . ' al mes)' : 'sin plan' ?></b>.<?= $m['modulos_elegir'] > 0 ? ' Trae <b>' . (int)$m['modulos_elegir'] . ' módulos a elección del cliente</b> (elegidos: ' . count($m['elegidos']) . '; le quedan ' . (int)$m['por_elegir'] . '); cada uno más: ' . ($fijo === null ? 'su precio del catálogo' : dinero($fijo) . ' al mes') . '. ' . e(nombres_modulos(modulos_fuera_del_cupo(), $cat)) . ' no cuenta entre los elegidos.' : '' ?> Apagar un módulo <b>no borra nada</b>: solo se esconde; si lo vuelve a encender, todo sigue como estaba.
        <?= $m['todos_en_demo'] ? '<br>Ahora está en <b>demo con todos los módulos</b>. Si guarda aquí, desde ya ve solo los que deje encendidos.' : '' ?></p>
      <form method="post" action="admin.php?p=ligas" onsubmit="return confirm('¿Guardar los módulos de <?= e(addslashes($l['nombre'])) ?>?')">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="modulos_cuenta"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
        <?php $grupo = null; foreach ($cat as $k => $x): if ($x['grupo'] !== $grupo): $grupo = $x['grupo']; ?><h3 class="mod-grupo"><?= e($x['grupo_nombre']) ?></h3><?php endif; $en_plan = isset($plan[$k]); ?>
          <div class="mod-fila<?= isset($act[$k]) ? ' mod-on' : '' ?>">
            <label class="interruptor"><input type="checkbox" name="mod[<?= e($k) ?>]" value="1" <?= isset($act[$k]) ? 'checked' : '' ?>><span></span></label>
            <div class="mod-texto"><b><?= $x['icono'] ?> <?= e($x['nombre']) ?></b> <?= $en_plan ? '<span class="etiqueta verde">en su plan</span>' : (in_array($k, $m['elegidos'], true) ? '<span class="etiqueta verde">elegido · incluido</span>'
                : (isset($por_extra[$k]) ? '<span class="etiqueta">+' . dinero($por_extra[$k]) . ' al mes</span>'
                : ($m['por_elegir'] > 0 && !in_array($k, modulos_fuera_del_cupo(), true) ? '<span class="etiqueta">entra en los ' . (int)$m['modulos_elegir'] . ' a elegir</span>' : '<span class="etiqueta">+' . dinero($costaria($k)) . ' al mes</span>'))) ?>
              <?= $x['depende_de'] ? '<small class="suave">· necesita ' . e(nombres_modulos($x['depende_de'], $cat)) . '</small>' : '' ?></div>
            <?php if ($en_plan): ?><div class="mod-desc"><label class="suave" style="font-size:.8rem">Descuento si se apaga ($)</label><input type="number" name="desc[<?= e($k) ?>]" min="0" step="0.01" value="<?= e((string)($desc[$k] ?? 0)) ?>" style="width:90px"></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
        <div class="campos" style="margin-top:12px">
          <div><label>Precio acordado ($ al mes)</label><input type="number" name="precio_acordado" min="0" step="0.01" value="<?= $m['precio_acordado'] === null ? '' : e((string)$m['precio_acordado']) ?>" placeholder="vacío = el calculado"><div class="ayuda">Si lo llena, se cobra ese valor fijo en vez del calculado.</div></div>
          <div><label>Motivo (queda en la bitácora)</label><input type="text" name="motivo" maxlength="200"></div>
        </div>
        <p class="mod-total">Plan <?= dinero($m['precio_plan']) ?> + extra <?= dinero($m['precio_extra']) ?><?= $m['elegidos'] ? ' (' . count($m['elegidos']) . ' elegido' . (count($m['elegidos']) === 1 ? '' : 's') . ' incluido' . (count($m['elegidos']) === 1 ? '' : 's') . ')' : '' ?><?= $m['precio_deportes'] > 0 ? ' + deportes ' . dinero($m['precio_deportes']) : '' ?> − descuentos <?= dinero($m['descuento']) ?> = <b><?= dinero($m['mensual']) ?> al mes</b><?= $m['precio_acordado'] !== null ? ' (precio acordado)' : '' ?></p>
        <button class="btn">Guardar módulos</button>
      </form>
    </div>
    <?php
    return (string)ob_get_clean();
}

/** Pedidos de módulos por revisar de una cuenta (para Ligas → Editar), con Aprobar / No aprobar. */
function html_pedidos_modulos(array $l): string
{
    $ps = filas("SELECT * FROM modulos_pedidos WHERE liga_id = ? ORDER BY (estado = 'pendiente') DESC, id DESC LIMIT 10", [$l['id']]);
    if (!$ps) return '';
    $cat = catalogo_modulos(tipo_modulos($l));
    ob_start();
    ?>
    <div class="tarjeta" id="pedidos-modulos" style="margin-top:14px">
      <h2 style="margin-top:0">🧩 Pedidos de módulos (desde Mi plan)</h2>
      <?php foreach ($ps as $p): ?>
        <div class="mod-fila" style="flex-wrap:wrap">
          <div class="mod-texto"><b>#<?= (int)$p['id'] ?></b> · <?= e(substr((string)$p['creado'], 0, 16)) ?> · <?= e(nombres_modulos(array_filter(explode(',', (string)$p['encender'])), $cat)) ?><?= $p['apagar'] !== '' ? ' · quitar: ' . e(nombres_modulos(explode(',', (string)$p['apagar']), $cat)) : '' ?>
            <?= $p['mensaje'] !== '' ? '<br><small>«' . e($p['mensaje']) . '»</small>' : '' ?> <span class="etiqueta<?= $p['estado'] === 'pendiente' ? ' amarilla' : ($p['estado'] === 'aprobada' ? ' verde' : ' gris') ?>"><?= e(estados_pedido_modulos()[$p['estado']] ?? $p['estado']) ?></span>
            <?= $p['respuesta'] !== '' ? '<br><small class="suave">' . e($p['respuesta']) . '</small>' : '' ?></div>
          <?php if ($p['estado'] === 'pendiente'): ?>
            <form method="post" action="admin.php?p=ligas" class="inline"><?= csrf_campo() ?><input type="hidden" name="accion" value="pedido_modulos_aprobar"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="pedido" value="<?= (int)$p['id'] ?>"><button class="btn btn-chico">Aprobar</button></form>
            <form method="post" action="admin.php?p=ligas" class="inline"><?= csrf_campo() ?><input type="hidden" name="accion" value="pedido_modulos_rechazar"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="pedido" value="<?= (int)$p['id'] ?>"><input type="text" name="motivo" required minlength="3" maxlength="300" placeholder="Motivo para el cliente" style="width:180px"> <button class="btn btn-sec btn-chico">No aprobar</button></form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php
    return (string)ob_get_clean();
}

/**
 * Mi plan: módulos encendidos y los que puede agregar. Regla de Tukán: al cliente NUNCA se le muestra el precio de lo que no tiene
 * («Pedir cotización» / «Solicitar este módulo»); de lo que sí tiene ve lo que paga. (28 oct 2026) Con un plan de módulos a elegir:
 * «Su plan trae 3 módulos a su elección: le quedan X por elegir», los elegidos dicen «Incluido» y los que puede elegir no dicen precio.
 */
function html_mi_plan_modulos(array $l, bool $puede_pedir): string
{
    $ver = ver_precios_software(); // (20 oct 2026) solo el súper ve el precio de cada módulo que el cliente no tiene
    $cat = catalogo_modulos(tipo_modulos($l));
    $m = modulos_cliente($l);
    $act = array_flip($m['activos']);
    $por_extra = (array)$m['precio_por_extra'];
    $elegir = !$m['todos_en_demo'] && $m['modulos_elegir'] > 0;
    $pend = [];
    foreach (filas("SELECT encender FROM modulos_pedidos WHERE liga_id = ? AND estado = 'pendiente'", [$l['id']]) as $p) foreach (array_filter(explode(',', (string)$p['encender'])) as $k) $pend[$k] = true;
    $paga = !$m['todos_en_demo'] && empty($l['es_prueba']);
    // (13 nov 2026) En la app de Google Play: sin precios del software ni pedidos que se cobran por fuera (solo «Elegir» lo que trae su plan)
    $app = function_exists('en_app_tienda') && en_app_tienda(); // (13 nov 2026) también en el iPhone
    if ($app) { $paga = false; $puede_pedir_extra = false; } else $puede_pedir_extra = $puede_pedir;
    $no_incluido = function_exists('es_academia') && es_academia() ? 'Viene en el plan Completo' : 'No incluido en su plan';
    ob_start();
    ?>
    <div class="tarjeta" id="modulos" style="margin-top:14px">
      <h2 style="margin-top:0">🧩 Mis módulos</h2>
      <?php if ($m['todos_en_demo']): ?><p class="aviso aviso-info">Está en <b>demo</b>: tiene todos los módulos encendidos para que vea todo. Al contratar queda con los de su plan y los que pida aquí.</p><?php endif; ?>
      <?php if ($elegir): ?><p class="aviso aviso-info" data-por-elegir="<?= (int)$m['por_elegir'] ?>">Su plan trae <b><?= (int)$m['modulos_elegir'] ?> módulos a su elección</b><?= $m['por_elegir'] > 0
          ? ': le ' . ($m['por_elegir'] === 1 ? 'queda 1 por elegir' : 'quedan ' . (int)$m['por_elegir'] . ' por elegir') . '. Elíjalo abajo con «Elegir este módulo».' : ' y ya los eligió.' ?></p><?php endif; ?>
      <p class="suave" style="margin-top:0">Su plan trae lo básico siempre. Cada módulo es una función que se enciende o se apaga; si apaga uno, <b>sus datos no se borran</b>.</p>
      <?php foreach ([true, false] as $encendidos):
          $lista = array_filter($cat, fn($x) => isset($act[$x['id']]) === $encendidos);
          if (!$lista) continue; ?>
        <h3><?= $encendidos ? '✅ Encendidos' : '➕ Puede agregar' ?></h3>
        <div class="rejilla-mods">
          <?php foreach ($lista as $k => $x):
              $puede_elegir = !$encendidos && $elegir && $m['por_elegir'] > 0 && !in_array($k, modulos_fuera_del_cupo(), true); ?>
            <div class="mod-tarjeta<?= $encendidos ? ' mod-on' : '' ?>">
              <div class="mod-cab"><span class="mod-ico"><?= $x['icono'] ?></span> <b><?= e($x['nombre']) ?></b></div>
              <p><?= e($x['descripcion']) ?></p>
              <?php if ($x['depende_de']): ?><p class="suave" style="font-size:.82rem">Necesita: <?= e(nombres_modulos($x['depende_de'], $cat)) ?></p><?php endif; ?>
              <div class="mod-pie">
                <?php if ($encendidos): ?><span class="etiqueta verde"><?= in_array($k, $m['del_plan'], true) ? 'En su plan' : (in_array($k, $m['elegidos'], true) ? 'Elegido · Incluido'
                      : 'Extra' . (($ver || $paga) && isset($por_extra[$k]) ? ' · ' . dinero($por_extra[$k]) . ' al mes' : '')) ?></span>
                <?php else: ?><b><?= $k === 'facturacion' ? 'Próximamente' : ($puede_elegir ? 'Puede elegirlo en su plan' : ($ver ? dinero($x['precio_mensual']) . ' al mes' : ($app ? $no_incluido : 'Pedir cotización'))) ?></b>
                  <?php if (isset($pend[$k])): ?><span class="etiqueta amarilla">Pedido, por revisar</span>
                  <?php elseif ($puede_pedir && $k !== 'facturacion' && ($puede_elegir || $puede_pedir_extra)): /* (12 nov 2026) TuFactura: Próximamente, no se pide */ ?><form method="post" class="inline"><?= csrf_campo() ?><input type="hidden" name="accion" value="pedir_modulo"><input type="hidden" name="modulo" value="<?= e($k) ?>"><button class="btn btn-chico"><?= $puede_elegir ? 'Elegir este módulo' : 'Solicitar este módulo' ?></button></form><?php endif; ?>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
      <?php
      // lo que paga hoy: solo lo que tiene (plan, elegidos incluidos, módulos más, deportes, descuentos)
      $mas = array_filter($por_extra, fn($v) => $v > 0);
      $partes = 'plan ' . dinero($m['precio_plan']) . ($m['elegidos'] ? ' (con ' . count($m['elegidos']) . ' módulo' . (count($m['elegidos']) === 1 ? '' : 's') . ' elegido' . (count($m['elegidos']) === 1 ? '' : 's') . ')' : '')
          . ($mas ? ' + ' . count($mas) . ' módulo' . (count($mas) === 1 ? '' : 's') . ' más (' . e(nombres_modulos(array_keys($mas), $cat)) . ') ' . dinero(array_sum($mas)) : '')
          . ($m['precio_deportes'] > 0 ? ' + ' . (function_exists('es_academia') && es_academia() ? 'disciplinas' : 'deportes') . ' ' . dinero($m['precio_deportes']) : '')
          . ($m['descuento'] > 0 ? ' − descuentos ' . dinero($m['descuento']) : ''); ?>
      <?php if ($ver): ?><p class="mod-total">Su mensual: <?= $partes ?> = <b data-total-mensual><?= dinero($m['mensual']) ?> al mes</b><?= $m['precio_acordado'] !== null ? ' (precio acordado con ' . e(ajuste('empresa', 'QF Producciones')) . ')' : '' ?></p>
      <?php elseif ($app): if (function_exists('en_app_play') && en_app_play()): // (13 nov 2026) en el iPhone, nada de cómo se paga ?><p class="mod-total" id="mod-total-app">Su plan se paga y se renueva con Google Play (más abajo, en «Renovar o cambiar de plan»).</p><?php endif; ?>
      <?php elseif ($paga): ?><p class="mod-total">Lo que paga hoy por su plan: <?= $m['precio_acordado'] === null ? $partes . ' = ' : '' ?><b data-total-mensual><?= dinero($m['mensual']) ?> al mes</b>. Lo que agregue fuera de su plan se lo cotizamos y le confirmamos el nuevo valor.</p>
      <?php else: ?><p class="mod-total">El valor de su plan se lo cotizamos a su medida, con los módulos que elija.</p><?php endif; ?>
    </div>
    <?php
    return (string)ob_get_clean();
}
