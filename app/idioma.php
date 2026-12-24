<?php
/*
 * (v28) IDIOMAS: español (base), inglés, francés, portugués e italiano.
 *
 *  - Selector 🌐 en la barra de arriba (panel y páginas públicas). Se recuerda en una cookie y, si el usuario entró
 *    al panel, en su cuenta. Cada liga o escuela elige el idioma por defecto de su página pública (Parámetros).
 *  - La traducción se hace al final, sobre la página ya armada: se traduce cada texto visible usando los diccionarios
 *    de app/idiomas/xx.php (texto en español => traducción). Los nombres de equipos, jugadores, etc. no se tocan.
 *    Los números se respetan: "Quedan 5 días" usa la entrada "Quedan {n} días".
 *  - Lo que todavía no tiene traducción se queda en español (no se rompe nada).
 */

function idiomas(): array
{
    return ['es' => ['Español', '🇪🇸'], 'en' => ['English', '🇬🇧'], 'fr' => ['Français', '🇫🇷'], 'pt' => ['Português', '🇧🇷'], 'it' => ['Italiano', '🇮🇹']];
}

/** Idioma de esta página: ?lang= (y se recuerda) › cookie › usuario › idioma de la liga › español. */
function idioma_actual(bool $refrescar = false): string
{
    $i = &$GLOBALS['__idioma'];
    if ($i !== null && !$refrescar) return $i;
    $ok = array_keys(idiomas());
    $q = (string)($_GET['lang'] ?? '');
    if (in_array($q, $ok, true)) {
        if (PHP_SAPI !== 'cli' && !headers_sent()) setcookie('idioma', $q, ['expires' => time() + 365 * 86400, 'path' => '/', 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
        $_COOKIE['idioma'] = $q;
        if (function_exists('usuario') && ($u = usuario()) && !es_usuario_demo($u) && ($u['idioma'] ?? 'es') !== $q) q('UPDATE usuarios SET idioma = ? WHERE id = ?', [$q, $u['id']]);
        return $i = $q;
    }
    $c = (string)($_COOKIE['idioma'] ?? '');
    if (in_array($c, $ok, true)) return $i = $c;
    if (!empty($_SESSION['uid']) && function_exists('usuario') && ($u = usuario()) && !es_usuario_demo($u) && in_array($u['idioma'] ?? '', $ok, true)) return $i = $u['idioma'];
    if (!empty($GLOBALS['__idioma_liga']) && in_array($GLOBALS['__idioma_liga'], $ok, true)) return $i = $GLOBALS['__idioma_liga'];
    return $i = 'es';
}

/** Idioma por defecto de la liga para su página pública (si el visitante no eligió otro). */
function aplicar_idioma_liga(?array $liga): void
{
    if (!$liga) return;
    $GLOBALS['__idioma_liga'] = (string)($liga['idioma'] ?? 'es');
    idioma_actual(true);
    iniciar_traduccion();
}

/** Diccionario del idioma (texto en español => traducción). */
function diccionario(string $idioma): array
{
    static $d = [];
    if (!isset($d[$idioma])) {
        $f = APP_DIR . '/idiomas/' . $idioma . '.php';
        $d[$idioma] = is_file($f) ? (array)(include $f) : [];
        // (4 dic 2026) Avisos de Tukán, en su propio archivo; lo ya traducido en el diccionario principal manda
        $x = APP_DIR . '/idiomas/avisos_tukan.php';
        if ($d[$idioma] && is_file($x)) $d[$idioma] += (array)((include $x)[$idioma] ?? []);
        // (11 dic 2026) Bienvenida de Tukán (nombre y descripción del módulo), en su propio archivo
        $x = APP_DIR . '/idiomas/bienvenida_tukan.php';
        if ($d[$idioma] && is_file($x)) $d[$idioma] += (array)((include $x)[$idioma] ?? []);
        // (12 dic 2026) Achicar enlaces (nombre y descripción del módulo y del menú), en su propio archivo
        $x = APP_DIR . '/idiomas/acortador.php';
        if ($d[$idioma] && is_file($x)) $d[$idioma] += (array)((include $x)[$idioma] ?? []);
        // (7 dic 2026) Eliminar mi cuenta, en su propio archivo
        $x = APP_DIR . '/idiomas/eliminar_cuenta.php';
        if ($d[$idioma] && is_file($x)) $d[$idioma] += (array)((include $x)[$idioma] ?? []);
    }
    return $d[$idioma];
}

/** Traduce un texto suelto (sin HTML). Si no hay traducción, lo devuelve igual. */
function tr(string $texto, ?string $idioma = null): string
{
    $idioma = $idioma ?? idioma_actual();
    if ($idioma === 'es') return $texto;
    $dic = diccionario($idioma);
    if (!$dic) return $texto;
    if (!preg_match('/^(\s*)(.*?)(\s*)$/su', $texto, $m)) return $texto;
    [$_, $ini, $t, $fin] = $m;
    if ($t === '' || !preg_match('/\p{L}{2}/u', $t)) return $texto;
    $t1 = preg_replace('/\s+/u', ' ', $t);
    $r = $dic[$t1] ?? null;
    if ($r === null && $idioma === 'en') $r = tr_fechas($t1, $dic); // (24 dic 2026) fechas escritas en español
    if ($r === null) $r = tr_buscar($t1, $dic);
    if ($r === null && !empty(CFG['idioma_faltantes'])) idioma_anotar_faltante($t1); // (v30) solo en la copia de desarrollo
    return $r === null ? $texto : $ini . $r . $fin;
}

/**
 * (24 dic 2026) Fechas en español dentro de un texto ("sáb 20 dic", "5 de diciembre de 2026", "Dic 2026") al inglés.
 * El texto se busca en el diccionario con {f} en el lugar de cada fecha: "Historial de {f}". Devuelve null si no hay fechas.
 */
function tr_fechas(string $t, array $dic): ?string
{
    static $meses = ['enero' => 'January', 'febrero' => 'February', 'marzo' => 'March', 'abril' => 'April', 'mayo' => 'May', 'junio' => 'June', 'julio' => 'July',
        'agosto' => 'August', 'septiembre' => 'September', 'octubre' => 'October', 'noviembre' => 'November', 'diciembre' => 'December'];
    static $cortos = ['ene' => 'Jan', 'feb' => 'Feb', 'mar' => 'Mar', 'abr' => 'Apr', 'may' => 'May', 'jun' => 'Jun', 'jul' => 'Jul', 'ago' => 'Aug', 'sep' => 'Sep', 'oct' => 'Oct', 'nov' => 'Nov', 'dic' => 'Dec'];
    static $dias = ['lunes' => 'Monday', 'martes' => 'Tuesday', 'miércoles' => 'Wednesday', 'jueves' => 'Thursday', 'viernes' => 'Friday', 'sábado' => 'Saturday', 'domingo' => 'Sunday',
        'lun' => 'Mon', 'mar' => 'Tue', 'mié' => 'Wed', 'jue' => 'Thu', 'vie' => 'Fri', 'sáb' => 'Sat', 'dom' => 'Sun'];
    $mes = implode('|', array_keys($meses));
    $mc = implode('|', array_keys($cortos));
    $re = '/(?<![\p{L}\d])(?:'
        . '(?:(?<d1>(?i:lunes|martes|miércoles|jueves|viernes|sábado|domingo)),? )?(?<n1>\d{1,2}) de (?<m1>' . $mes . ')(?: (?:de |del )?(?<a1>\d{4}))?'
        . '|(?:(?<d2>(?i:lun|mar|mié|jue|vie|sáb|dom)),? )?(?<n2>\d{1,2}) (?<m2>' . $mc . ')(?: (?<a2>\d{4}))?'
        . '|(?<m3>(?i:' . $mes . '|' . $mc . ')) (?:de )?(?<a3>\d{4})'
        . ')(?!\p{L})/u'; // los meses en minúscula: "Club 10 de Agosto" es un nombre, no una fecha
    $fechas = [];
    $k = preg_replace_callback($re, function ($m) use (&$fechas, $meses, $cortos, $dias) {
        $min = fn($x) => mb_strtolower((string)($m[$x] ?? ''));
        if ($min('m1') !== '') $f = ($min('d1') !== '' ? $dias[$min('d1')] . ', ' : '') . $meses[$min('m1')] . ' ' . $m['n1'] . (($m['a1'] ?? '') !== '' ? ', ' . $m['a1'] : '');
        elseif ($min('m2') !== '') $f = ($min('d2') !== '' ? $dias[$min('d2')] . ' ' : '') . $m['n2'] . ' ' . $cortos[$min('m2')] . (($m['a2'] ?? '') !== '' ? ' ' . $m['a2'] : '');
        else $f = ($meses[$min('m3')] ?? $cortos[$min('m3')]) . ' ' . $m['a3'];
        $fechas[] = $f;
        return '{f}';
    }, $t);
    if ($k === null || !$fechas) return null;
    $r = tr_buscar($k, $dic);
    $r = $r ?? tr_buscar($t, $dic) ?? $k; // sin entrada para la frase: se cambian al menos las fechas
    $i = 0;
    return preg_replace_callback('/\{f\}/', function () use (&$i, $fechas) { return $fechas[$i++] ?? ''; }, $r);
}

/** (v30) Solo para desarrollo (config 'idioma_faltantes' => archivo): anota los textos que no tienen traducción. */
function idioma_anotar_faltante(string $t, bool $guardar = false): void
{
    static $lista = [];
    if ($t !== '') $lista[$t] = true;
    if ($guardar && $lista) {
        @file_put_contents(CFG['idioma_faltantes'], implode("\n", array_keys($lista)) . "\n", FILE_APPEND | LOCK_EX);
        $lista = [];
    }
}

function tr_buscar(string $t, array $dic, int $nivel = 0): ?string
{
    if (isset($dic[$t])) return $dic[$t];
    // Con números: "Quedan 5 días" → "Quedan {n} días"
    if (preg_match_all('/\d+(?:[.,]\d+)*/', $t, $nums)) {
        $k = preg_replace('/\d+(?:[.,]\d+)*/', '{n}', $t);
        if (isset($dic[$k])) {
            $i = 0;
            return preg_replace_callback('/\{n\}/', function () use (&$i, $nums) { return $nums[0][$i++] ?? ''; }, $dic[$k]);
        }
    }
    if ($nivel > 2) return null;
    // Con íconos o símbolos adelante: "📋 Tomar asistencia" → se traduce "Tomar asistencia"
    if (preg_match('/^([^\p{L}\p{N}¿¡«"(]+)(\p{L}.*)$/u', $t, $m) && $m[1] !== '') {
        $x = tr_buscar($m[2], $dic, $nivel + 1);
        if ($x !== null) return $m[1] . $x;
    }
    // Con dos puntos al final: "Estado:" → "Estado"
    if (str_ends_with($t, ':') && mb_strlen($t) > 2) {
        $x = tr_buscar(rtrim(mb_substr($t, 0, -1)), $dic, $nivel + 1);
        if ($x !== null) return $x . ':';
    }
    // Plantillas con {s} (texto variable): "Resumen de {s}"
    foreach (plantillas_idioma($dic) as [$re, $dest, $tipos]) {
        if (preg_match($re, $t, $m)) {
            $val = ['{s}' => [], '{n}' => []];
            foreach ($tipos as $j => $tipo) $val[$tipo][] = $m[$j + 1] ?? '';
            return preg_replace_callback('/\{[sn]\}/', function ($x) use (&$val) { return array_shift($val[$x[0]]) ?? ''; }, $dest);
        }
    }
    // Partes separadas con " · "
    if (str_contains($t, ' · ')) {
        $partes = explode(' · ', $t);
        $alguna = false;
        foreach ($partes as $j => $p) {
            $x = tr_buscar(trim($p), $dic, $nivel + 1);
            if ($x !== null) { $partes[$j] = $x; $alguna = true; }
        }
        return $alguna ? implode(' · ', $partes) : null;
    }
    // "Etiqueta: valor" → se traduce la etiqueta
    if (preg_match('/^(.{1,40}?:)\s(.+)$/u', $t, $m)) {
        $x = tr_buscar($m[1], $dic, $nivel + 1);
        if ($x !== null) return $x . ' ' . (tr_buscar($m[2], $dic, $nivel + 1) ?? $m[2]);
    }
    return null;
}

/** Entradas del diccionario con {s} convertidas en expresiones regulares (se calculan una vez). */
function plantillas_idioma(array $dic): array
{
    static $cache = [];
    $k = md5(count($dic) . '|' . array_key_first($dic) . '|' . reset($dic));
    if (isset($cache[$k])) return $cache[$k];
    $out = [];
    foreach ($dic as $es => $tr) {
        $es = (string)$es;
        if (!str_contains($es, '{s}')) continue;
        preg_match_all('/\{[sn]\}/', $es, $tipos);
        $re = '/^' . str_replace(['\\{s\\}', '\\{n\\}'], ['(.+?)', '(\\d+(?:[.,]\\d+)*)'], preg_quote($es, '/')) . '$/u';
        $out[] = [$re, $tr, $tipos[0], mb_strlen(preg_replace('/\{[sn]\}/', '', $es))];
    }
    usort($out, fn($a, $b) => $b[3] <=> $a[3]); // primero las plantillas con más texto fijo (las más precisas)
    return $cache[$k] = array_map(fn($x) => [$x[0], $x[1], $x[2]], $out);
}

/**
 * (24 dic 2026) Idioma de un correo: el de la cuenta del destinatario; si no eligió, el de su liga o escuela.
 * A los superadministradores siempre en español. Quien todavía no tiene cuenta, el idioma con el que está navegando.
 */
function idioma_correo(string $para, ?int $liga_id = null): string
{
    $u = fila('SELECT rol, idioma, liga_id FROM usuarios WHERE lower(email) = lower(?)', [$para]);
    if ($u && $u['rol'] === 'super') return 'es';
    $ok = array_keys(idiomas());
    if ($u && $u['idioma'] !== 'es' && in_array($u['idioma'], $ok, true)) return $u['idioma'];
    $lid = $liga_id ?: (int)($u['liga_id'] ?? 0);
    if ($lid) {
        $i = (string)valor('SELECT idioma FROM ligas WHERE id = ?', [$lid]);
        return in_array($i, $ok, true) ? $i : 'es';
    }
    return !$u && PHP_SAPI !== 'cli' ? idioma_actual() : 'es';
}

/** (24 dic 2026) Traduce un mensaje de varias líneas, línea por línea. */
function tr_lineas(string $texto, string $idioma): string
{
    return implode("\n", array_map(fn($l) => tr($l, $idioma), explode("\n", $texto)));
}

/** (24 dic 2026) Los mensajes de confirm(), alert() y prompt() escritos como texto fijo. */
function traducir_dialogos(string $js, string $idioma): string
{
    return preg_replace_callback('/\b(confirm|alert|prompt)\(\s*(\'(?:[^\'\\\\\n]|\\\\.)*\'|"(?:[^"\\\\\n]|\\\\.)*")/u', function ($m) use ($idioma) {
        $comilla = $m[2][0];
        $txt = $comilla === '"' ? json_decode($m[2]) : null;
        if (!is_string($txt)) $txt = stripcslashes(substr($m[2], 1, -1));
        $tr = tr_lineas($txt, $idioma);
        if ($tr === $txt) return $m[0];
        return $m[1] . '(' . $comilla . str_replace("\r", '', addcslashes($tr, "\\\n" . $comilla)) . $comilla;
    }, $js) ?? $js;
}

/** (24 dic 2026) Textos fijos del JavaScript de la página (lista en app/idiomas/js.php). */
function traducir_script(string $bloque, string $idioma): string
{
    static $listas = null;
    $listas = $listas ?? (array)(include APP_DIR . '/idiomas/js.php');
    if (!empty($listas[$idioma])) $bloque = strtr($bloque, $listas[$idioma]);
    return traducir_dialogos($bloque, $idioma);
}

/** (24 dic 2026) El texto ya escrito de los botones «Enviar por WhatsApp» (?text=). */
function traducir_enlace_wa(string $url, string $idioma): string
{
    return preg_replace_callback('/([?&]text=)([^&#]*)/', function ($m) use ($idioma) {
        $txt = rawurldecode($m[2]);
        $tr = tr_lineas($txt, $idioma);
        return $tr === $txt ? $m[0] : $m[1] . rawurlencode($tr);
    }, $url) ?? $url;
}

/** Traduce el HTML de la página completa (textos visibles y algunos atributos). */
function traducir_html(string $html, string $idioma): string
{
    if ($idioma === 'es' || $html === '' || !diccionario($idioma)) return $html;
    // No se tocan estilos, áreas de texto, SVG ni código; en los scripts solo los textos conocidos (traducir_script)
    // (v30) tampoco lo que está entre <!--notr--> y <!--/notr--> (por ejemplo, un manual que ya está en ese idioma)
    $partes = preg_split('#(<(script|style|textarea|svg|code|pre)\b.*?</\2>|<!--notr-->.*?<!--/notr-->)#si', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    $out = '';
    for ($i = 0, $n = count($partes); $i < $n; $i++) {
        $p = $partes[$i];
        if (str_starts_with($p, '<!--notr-->')) {
            $out .= $p;
            continue;
        }
        if (preg_match('#^<(script|style|textarea|svg|code|pre)\b#i', $p)) {
            $out .= stripos($p, '<script') === 0 ? traducir_script($p, $idioma) : $p;
            $i++; // el nombre de la etiqueta capturado
            continue;
        }
        // Textos entre etiquetas
        // (24 dic 2026) también el texto que queda junto a un <code>, <svg>, etc. (principio o final del pedazo)
        $p = preg_replace_callback('/(>|\A)([^<>]+)(?=<|\z)/u', function ($m) use ($idioma) {
            $raw = $m[2];
            if (!preg_match('/\p{L}{2}/u', $raw)) return $m[0];
            $txt = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $tr = tr($txt, $idioma);
            return $tr === $txt ? $m[0] : $m[1] . htmlspecialchars($tr, ENT_NOQUOTES, 'UTF-8');
        }, $p);
        // Atributos visibles
        $p = preg_replace_callback('/\b(placeholder|title|aria-label|alt|data-confirmar|data-ocupado)="([^"]*)"/u', function ($m) use ($idioma) {
            $txt = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $tr = tr($txt, $idioma);
            return $tr === $txt ? $m[0] : $m[1] . '="' . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8') . '"';
        }, $p);
        $p = preg_replace_callback('/<input\b[^>]*\btype="(?:submit|button)"[^>]*>/iu', function ($m) use ($idioma) {
            return preg_replace_callback('/\bvalue="([^"]*)"/u', function ($v) use ($idioma) {
                $txt = html_entity_decode($v[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                return 'value="' . htmlspecialchars(tr($txt, $idioma), ENT_QUOTES, 'UTF-8') . '"';
            }, $m[0]);
        }, $p);
        // (24 dic 2026) confirm() de botones y formularios, y el mensaje de los enlaces de WhatsApp
        $p = preg_replace_callback('/\b(on[a-z]+)="([^"]*)"/u', function ($m) use ($idioma) {
            $js = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $tr = traducir_script($js, $idioma);
            return $tr === $js ? $m[0] : $m[1] . '="' . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8') . '"';
        }, $p);
        $p = preg_replace_callback('#\bhref="(https://(?:wa\.me/|api\.whatsapp\.com/)[^"]*)"#u', function ($m) use ($idioma) {
            $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $tr = traducir_enlace_wa($url, $idioma);
            return $tr === $url ? $m[0] : 'href="' . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8') . '"';
        }, $p);
        $out .= $p;
    }
    if (!empty(CFG['idioma_faltantes'])) idioma_anotar_faltante('', true); // (v30) solo en desarrollo
    return preg_replace('/<html lang="es"/', '<html lang="' . $idioma . '"', $out, 1);
}

/** Empieza a capturar la página para traducirla al final (solo si el idioma no es español). */
function iniciar_traduccion(): void
{
    if (PHP_SAPI === 'cli' || !empty($GLOBALS['__traduciendo'])) return;
    $idioma = idioma_actual();
    if ($idioma === 'es') return;
    $GLOBALS['__traduciendo'] = true;
    ob_start(function (string $buf) use ($idioma) {
        foreach (headers_list() as $h) {
            if (stripos($h, 'Content-Type:') === 0 && stripos($h, 'text/html') === false) return $buf;
            if (stripos($h, 'Content-Disposition:') === 0) return $buf;
        }
        return traducir_html($buf, $idioma);
    });
}

/** Selector de idioma (🌐) para la barra de arriba. */
function html_selector_idioma(string $clase = ''): string
{
    $act = idioma_actual();
    $q = $_GET;
    $h = '<details class="selector-idioma ' . e($clase) . '"><summary title="Idioma / Language">🌐 ' . strtoupper($act) . '</summary><div class="selector-idioma-menu">';
    foreach (idiomas() as $k => [$nom, $flag]) {
        $q['lang'] = $k;
        $h .= '<a href="' . e(basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php')) . '?' . http_build_query($q)) . '"' . ($k === $act ? ' class="activo"' : '') . ' lang="' . $k . '">' . $flag . ' ' . e($nom) . '</a>';
    }
    return $h . '</div></details>';
}

/** Guarda el idioma de la página pública de la liga o escuela (Parámetros). */
function guardar_idioma_liga(array $liga): void
{
    $l = (string)post('idioma');
    if (!isset(idiomas()[$l])) $l = 'es';
    q('UPDATE ligas SET idioma = ? WHERE id = ?', [$l, $liga['id']]);
    flash('Idioma de la página pública: ' . idiomas()[$l][0] . '. Cada visitante puede cambiarlo con el botón 🌐.');
}

/** Tarjeta "Idioma de la página pública" para Parámetros. */
function html_tarjeta_idioma_liga(array $liga): string
{
    $act = (string)($liga['idioma'] ?? 'es');
    $h = '<div class="tarjeta" id="idioma"><h2 style="margin-top:0">🌐 Idioma de la página pública</h2>'
        . '<p class="suave">El idioma con el que se abre su página para el público. Cada visitante (y cada usuario del panel) puede cambiarlo con el botón 🌐 de arriba.</p>'
        . '<form method="post" class="acciones">' . csrf_campo() . '<input type="hidden" name="accion" value="idioma_liga"><select name="idioma">';
    foreach (idiomas() as $k => [$n, $f]) $h .= '<option value="' . $k . '"' . ($k === $act ? ' selected' : '') . '>' . $f . ' ' . e($n) . '</option>';
    return $h . '</select><button class="btn btn-sec btn-chico">Guardar</button></form></div>';
}
