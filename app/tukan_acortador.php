<?php
declare(strict_types=1);

/**
 * Tukán Acortador: «🔗 Achicar enlaces» con el acortador propio de Tukán / QF (YOURLS en ec.qfproducciones.com).
 * Pieza de UN SOLO ARCHIVO (sin composer). Cada programa guarda una COPIA SIN CAMBIOS. Guía: compartido/LEEME_ACORTADOR.md
 *
 *   require_once __DIR__ . '/tukan_acortador.php';
 *   tukan_acortador_config(['programa' => 'TuSalón', 'pdo' => fn () => db(), 'cliente' => fn () => ..., 'usuario' => fn () => ...,
 *                           'activo' => fn () => modulo('acortador'), 'admin' => fn () => es_dueno(), 'url' => '/?r=acortador',
 *                           'csrf' => fn () => csrf_token(), 'csrf_campo' => 'csrf']);
 *   $texto = tukan_acortador_auto($texto, 'whatsapp');      // mensajes que manda el programa (si falla, sale igual)
 *   $html  = tukan_acortador_auto_html($html, 'correo');    // correos que manda el programa
 *   echo tukan_acortador_pagina_html();                     // la pantalla «🔗 Achicar enlaces» (dentro del diseño del programa)
 *   echo json_encode(tukan_acortador_atender($_POST));      // los pedidos (POST) de esa pantalla y del botón; CSRF lo revisa el programa
 *   <?= tukan_acortador_html() ?>                           // antes de </body>: botón bajo las cajas de texto + botones de WhatsApp
 *
 * Direcciones (el mismo enlace sirve con las tres): ir.tukansoftware.com, ec.qfproducciones.com, ir.qfcorp.pro.
 * Configuración del servidor: /etc/tukan-acortador.env (lo escribe deploy/conectar_acortador.sh del Panel, root:www-data 640):
 *   TUKAN_ACORTADOR_URL=https://ec.qfproducciones.com     TUKAN_ACORTADOR_TOKEN=<token de firma de YOURLS>
 *   Otro archivo: variable TUKAN_ACORTADOR_ENV (o la opción 'env'). Una variable de entorno con el mismo nombre gana.
 * Reglas de oro:
 *   - Nunca rompe el programa: si el acortador no contesta o no está configurado, todo sale con el enlace largo.
 *   - Los enlaces automáticos y los del botón llevan 7 letras al azar (nadie adivina enlaces privados probando).
 *   - El token nunca sale en pantallas, errores ni registros.
 * Probar desde la consola:  sudo -u www-data php tukan_acortador.php probar
 *
 * Versión 1.1 (2026-12-12): avisos sin número de WhatsApp (apps de iPhone/Android), pantalla entera sin traducir por la página.
 */

if (!function_exists('tukan_acortador_config')) {

    define('TUKAN_ACORTADOR_VERSION', '1.1');
    define('TUKAN_ACORTADOR_DOMINIOS', ['ir.tukansoftware.com', 'ec.qfproducciones.com', 'ir.qfcorp.pro']);
    define('TUKAN_ACORTADOR_MINIMO', 30);   // enlaces más cortos que esto no se achican

    /**
     * Configura (o lee) la pieza. Opciones:
     *   programa   nombre del programa ('TuSalón').
     *   pdo        PDO o fn(): PDO  la base del programa (historial y ajustes; las tablas se crean solas).
     *   cliente    fn(): ?string  la cuenta (negocio/empresa) de quien mira; null = sin cuenta (no se muestra nada).
     *   usuario    fn(): ?string  quien mira (para el historial); null = nadie conectado.
     *   activo     fn(): bool  ¿la cuenta tiene encendido el módulo «Achicar enlaces»? (por defecto sí)
     *   admin      fn(): bool  ¿quien mira puede cambiar los ajustes de la cuenta? (dueño / administrador)
     *   url        dirección de la pantalla del programa que atiende los pedidos (GET muestra la pantalla, POST = atender).
     *   csrf       fn(): string  el token CSRF del programa;  csrf_campo  el nombre del campo ('csrf').
     *   nonce      fn(): string  el nonce de la política de seguridad (CSP), si el programa usa uno.
     *   idioma     fn(): string  idioma de la página (por defecto tukan_idioma_actual() si existe, si no 'es').
     *   env        otro archivo de configuración.   http  SOLO pruebas: fn(array $datos): array{0:int,1:?array}.
     */
    function tukan_acortador_config(?array $nuevo = null): array
    {
        static $cfg = ['programa' => '', 'pdo' => null, 'cliente' => null, 'usuario' => null, 'activo' => null, 'admin' => null,
                       'url' => '', 'csrf' => null, 'csrf_campo' => 'csrf', 'nonce' => null, 'idioma' => null, 'env' => null, 'http' => null];
        if ($nuevo !== null) {
            $cfg = array_replace($cfg, array_intersect_key($nuevo, $cfg));
            tukan_acortador_servidor(true);
        }
        return $cfg;
    }

    /** @internal Llama a una opción que puede ser valor o función, sin romper nunca. */
    function tukan_acortador_opcion(string $k, $defecto = null)
    {
        $v = tukan_acortador_config()[$k] ?? null;
        try {
            if ($v instanceof Closure || (is_array($v) && is_callable($v))) $v = $v();
        } catch (Throwable $e) {
            return $defecto;
        }
        return $v ?? $defecto;
    }

    /** @internal URL y token del acortador (archivo + entorno). El token nunca se muestra. */
    function tukan_acortador_servidor(bool $recargar = false): array
    {
        static $c = null;
        if ($c !== null && !$recargar) return $c;
        $archivo = (string) (tukan_acortador_config()['env'] ?? '') ?: ((string) getenv('TUKAN_ACORTADOR_ENV') ?: '/etc/tukan-acortador.env');
        $v = [];
        if (@is_file($archivo) && @is_readable($archivo)) {
            foreach (preg_split('/\r?\n/', (string) @file_get_contents($archivo)) ?: [] as $l) {
                $l = trim($l);
                if ($l === '' || $l[0] === '#' || !str_contains($l, '=')) continue;
                [$k, $val] = explode('=', $l, 2);
                $v[trim($k)] = trim(trim($val), "\"'");
            }
        }
        $leer = function (string $k) use ($v): string {
            $e = getenv($k);
            return is_string($e) && trim($e) !== '' ? trim($e) : trim((string) ($v[$k] ?? ''));
        };
        return $c = ['url' => rtrim($leer('TUKAN_ACORTADOR_URL'), '/'), 'token' => $leer('TUKAN_ACORTADOR_TOKEN')];
    }

    /** ¿El servidor tiene el acortador configurado? (no mira el módulo del cliente) */
    function tukan_acortador_configurado(): bool
    {
        if (tukan_acortador_config()['http'] !== null) return true;   // pruebas
        $s = tukan_acortador_servidor();
        return (bool) preg_match('~^(https://[A-Za-z0-9.-]+|http://(127\.0\.0\.1|localhost))(:\d{1,5})?$~', $s['url'])
            && preg_match('/^[A-Za-z0-9]{8,64}$/', $s['token']) === 1;
    }

    /** ¿Se puede usar ahora? (servidor configurado + hay cuenta + módulo encendido) */
    function tukan_acortador_listo(): bool
    {
        try {
            return tukan_acortador_configurado() && tukan_acortador_cliente() !== null && (bool) tukan_acortador_opcion('activo', true);
        } catch (Throwable $e) {
            return false;
        }
    }

    /** @internal */
    function tukan_acortador_cliente(): ?string
    {
        $c = tukan_acortador_opcion('cliente');
        return $c === null || $c === '' ? null : mb_substr((string) $c, 0, 60);
    }

    // =========================================================================================== Base (historial y ajustes)

    /** @internal PDO del programa, o null. */
    function tukan_acortador_pdo(): ?PDO
    {
        $p = tukan_acortador_opcion('pdo');
        return $p instanceof PDO ? $p : null;
    }

    /** Crea las 2 tablas (PostgreSQL, MySQL o SQLite). Se llama sola la primera vez; también se puede llamar en la migración. */
    function tukan_acortador_crear_tablas(PDO $pdo): bool
    {
        $d = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $id = $d === 'pgsql' ? 'BIGSERIAL PRIMARY KEY' : ($d === 'mysql' ? 'BIGINT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT');
        $fecha = $d === 'pgsql' ? 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP' : ($d === 'mysql' ? 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP' : "TEXT NOT NULL DEFAULT (datetime('now'))");
        $motor = $d === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS tukan_acortador_enlaces (id $id, cliente_ref VARCHAR(60) NOT NULL, usuario_ref VARCHAR(60),
                url_larga TEXT NOT NULL, palabra VARCHAR(100) NOT NULL, dominio VARCHAR(60) NOT NULL, origen VARCHAR(20) NOT NULL, creado $fecha)$motor");
            $pdo->exec("CREATE TABLE IF NOT EXISTS tukan_acortador_ajustes (cliente_ref VARCHAR(60) NOT NULL, clave VARCHAR(30) NOT NULL,
                valor VARCHAR(100) NOT NULL, PRIMARY KEY (cliente_ref, clave))$motor");
            try {
                $pdo->exec('CREATE INDEX ' . ($d === 'mysql' ? '' : 'IF NOT EXISTS ') . 'tukan_acortador_enlaces_cli ON tukan_acortador_enlaces (cliente_ref, id)');
            } catch (Throwable $e) { /* MySQL: ya existe */ }
            return true;
        } catch (Throwable $e) {
            error_log('tukan_acortador: no se pudieron crear las tablas: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * @internal Corre una consulta; crea las tablas la primera vez. Nunca rompe: null si falla.
     * Dentro de una transacción del programa NO crea tablas (en MySQL eso confirma la transacción) y usa un SAVEPOINT,
     * para que un error aquí no eche a perder la transacción del programa (PostgreSQL).
     */
    function tukan_acortador_sql(string $sql, array $params = []): ?PDOStatement
    {
        static $creadas = [];
        $pdo = tukan_acortador_pdo();
        if (!$pdo) return null;
        $k = spl_object_id($pdo);
        try {
            if (!$pdo->inTransaction()) {
                if (empty($creadas[$k])) { $creadas[$k] = true; tukan_acortador_crear_tablas($pdo); }
                $st = $pdo->prepare($sql);
                $st->execute($params);
                return $st;
            }
            $pdo->exec('SAVEPOINT tukan_acortador');
            try {
                $st = $pdo->prepare($sql);
                $st->execute($params);
                $pdo->exec('RELEASE SAVEPOINT tukan_acortador');
                return $st;
            } catch (Throwable $e) {
                try { $pdo->exec('ROLLBACK TO SAVEPOINT tukan_acortador'); } catch (Throwable $e2) { /* nada */ }
                throw $e;
            }
        } catch (Throwable $e) {
            error_log('tukan_acortador: ' . $e->getMessage());
            return null;
        }
    }

    /** Ajustes de la cuenta: dominio, boton, auto_whatsapp, auto_correo. */
    function tukan_acortador_ajustes(?string $cliente = null): array
    {
        $a = ['dominio' => TUKAN_ACORTADOR_DOMINIOS[0], 'boton' => '1', 'auto_whatsapp' => '1', 'auto_correo' => '1'];
        $cliente ??= tukan_acortador_cliente();
        if ($cliente === null) return $a;
        $st = tukan_acortador_sql('SELECT clave, valor FROM tukan_acortador_ajustes WHERE cliente_ref = ?', [$cliente]);
        foreach ($st ? $st->fetchAll(PDO::FETCH_NUM) : [] as [$k, $v]) if (isset($a[$k])) $a[$k] = (string) $v;
        if (!in_array($a['dominio'], TUKAN_ACORTADOR_DOMINIOS, true)) $a['dominio'] = TUKAN_ACORTADOR_DOMINIOS[0];
        return $a;
    }

    /** Guarda los ajustes de la cuenta (solo claves conocidas). */
    function tukan_acortador_guardar_ajustes(array $nuevos, ?string $cliente = null): bool
    {
        $cliente ??= tukan_acortador_cliente();
        if ($cliente === null) return false;
        $ok = true;
        foreach (['dominio', 'boton', 'auto_whatsapp', 'auto_correo'] as $k) {
            if (!array_key_exists($k, $nuevos)) continue;
            $v = $k === 'dominio' ? (in_array((string) $nuevos[$k], TUKAN_ACORTADOR_DOMINIOS, true) ? (string) $nuevos[$k] : TUKAN_ACORTADOR_DOMINIOS[0])
                                  : (in_array((string) $nuevos[$k], ['1', 'on', 'true', 'si'], true) ? '1' : '0');
            $ok = tukan_acortador_sql('DELETE FROM tukan_acortador_ajustes WHERE cliente_ref = ? AND clave = ?', [$cliente, $k]) !== null
                && tukan_acortador_sql('INSERT INTO tukan_acortador_ajustes (cliente_ref, clave, valor) VALUES (?, ?, ?)', [$cliente, $k, $v]) !== null && $ok;
        }
        return $ok;
    }

    /** Últimos enlaces de la cuenta. */
    function tukan_acortador_historial(int $cuantos = 30, ?string $cliente = null): array
    {
        $cliente ??= tukan_acortador_cliente();
        if ($cliente === null) return [];
        $st = tukan_acortador_sql('SELECT url_larga, palabra, dominio, origen, creado FROM tukan_acortador_enlaces WHERE cliente_ref = ? ORDER BY id DESC LIMIT ' . max(1, min(200, $cuantos)), [$cliente]);
        return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    // =========================================================================================== Achicar

    /** @internal Pedido a la API de YOURLS. @return array{0:int, 1:?array} */
    function tukan_acortador_llamar(array $datos): array
    {
        $http = tukan_acortador_config()['http'];
        if ($http !== null) return $http($datos);
        $s = tukan_acortador_servidor();
        if (!function_exists('curl_init')) return [0, null];
        $datos += ['signature' => $s['token'], 'format' => 'json'];
        $ch = curl_init($s['url'] . '/yourls-api.php');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($datos), CURLOPT_RETURNTRANSFER => true,
                                CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 6, CURLOPT_USERAGENT => 'Tukan acortador/' . TUKAN_ACORTADOR_VERSION]);
        $r = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $j = is_string($r) ? json_decode($r, true) : null;
        return [$code, is_array($j) ? $j : null];
    }

    /** Prueba la conexión. @return array{0:bool, 1:string} */
    function tukan_acortador_probar(): array
    {
        if (!tukan_acortador_configurado()) return [false, 'Falta configurar el acortador en el servidor (deploy/conectar_acortador.sh del Panel).'];
        [$c, $j] = tukan_acortador_llamar(['action' => 'db-stats']);
        if ($c === 200 && isset($j['db-stats'])) return [true, 'ACORTADOR: FUNCIONA. Tiene ' . (int) ($j['db-stats']['total_links'] ?? 0) . ' enlaces.'];
        return [false, $c === 403 ? 'El acortador no acepta el token.' : 'El acortador no contesta (código ' . $c . ').'];
    }

    /** ¿Ya es un enlace corto nuestro? */
    function tukan_acortador_es_corto(string $url): bool
    {
        return in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), TUKAN_ACORTADOR_DOMINIOS, true);
    }

    /**
     * Achica un enlace. $palabra vacía = 7 letras al azar. No mira el módulo (eso lo hace quien llama).
     * @return array{ok:bool, corto:string, palabra:string, error:string}
     */
    function tukan_acortador_achicar(string $url, ?string $dominio = null, string $palabra = '', string $origen = 'manual'): array
    {
        $url = trim($url);
        $cliente = tukan_acortador_cliente() ?? '0';
        $dominio = in_array(strtolower(trim((string) $dominio)), TUKAN_ACORTADOR_DOMINIOS, true) ? strtolower(trim((string) $dominio)) : tukan_acortador_ajustes()['dominio'];
        $mal = fn (string $e) => ['ok' => false, 'corto' => $url, 'palabra' => '', 'error' => $e];
        if (!preg_match('~^https?://[^\s<>"]+$~i', $url) || strlen($url) > 4000) return $mal(tukan_acortador_t('err_url'));
        if (tukan_acortador_es_corto($url)) {
            $p = trim((string) parse_url($url, PHP_URL_PATH), '/');
            return ['ok' => true, 'corto' => 'https://' . $dominio . '/' . $p, 'palabra' => $p, 'error' => ''];
        }
        $palabra = strtolower(trim($palabra));
        if ($palabra !== '' && !preg_match('/^[a-z0-9-]{2,60}$/', $palabra)) return $mal(tukan_acortador_t('err_palabra'));
        if (!tukan_acortador_configurado()) return $mal(tukan_acortador_t('err_config'));
        if ($palabra === '') {   // el mismo enlace de la misma cuenta = la misma palabra (no se llena el acortador)
            $st = tukan_acortador_sql('SELECT palabra FROM tukan_acortador_enlaces WHERE cliente_ref = ? AND url_larga = ? AND palabra <> \'\' ORDER BY id DESC LIMIT 1', [$cliente, $url]);
            $p = $st ? (string) $st->fetchColumn() : '';
            if ($p !== '') return ['ok' => true, 'corto' => 'https://' . $dominio . '/' . $p, 'palabra' => $p, 'error' => ''];
        }
        $letras = 'abcdefghijkmnpqrstuvwxyz23456789';
        $p = '';
        for ($i = 0; $i < ($palabra === '' ? 3 : 1); $i++) {
            $prueba = $palabra;
            if ($prueba === '') for ($j = 0; $j < 7; $j++) $prueba .= $letras[random_int(0, strlen($letras) - 1)];
            [$c, $r] = tukan_acortador_llamar(['action' => 'shorturl', 'url' => $url, 'keyword' => $prueba]);
            if ($r === null || $c === 0 || $c === 403 || $c >= 500) return $mal($c === 403 ? tukan_acortador_t('err_token') : tukan_acortador_t('err_caido'));
            $code = (string) ($r['code'] ?? '');
            // éxito, o el acortador ya tenía ese enlace (YOURLS_UNIQUE_URLS): se usa el que ya existe
            if ((($r['status'] ?? '') === 'success' || $code === 'error:url') && !empty($r['url']['keyword'])) { $p = (string) $r['url']['keyword']; break; }
            if ($code === 'error:keyword') {
                if ($palabra !== '') return $mal(tukan_acortador_t('err_usada'));
                continue;
            }
            return $mal(tukan_acortador_t('err_caido'));
        }
        if ($p === '') return $mal(tukan_acortador_t('err_caido'));
        $u = tukan_acortador_opcion('usuario');
        tukan_acortador_sql('INSERT INTO tukan_acortador_enlaces (cliente_ref, usuario_ref, url_larga, palabra, dominio, origen) VALUES (?, ?, ?, ?, ?, ?)',
            [$cliente, $u === null ? null : mb_substr((string) $u, 0, 60), $url, $p, $dominio, mb_substr($origen, 0, 20)]);
        return ['ok' => true, 'corto' => 'https://' . $dominio . '/' . $p, 'palabra' => $p, 'error' => ''];
    }

    /** Achica los enlaces largos de un texto (los cortos y la puntuación final se dejan). Nunca rompe. @return array{0:string, 1:int} */
    function tukan_acortador_texto(string $texto, ?string $dominio = null, string $origen = 'boton'): array
    {
        $n = 0;
        $hechos = [];
        try {
            $nuevo = preg_replace_callback('~https?://[^\s<>"\']+~i', function (array $m) use ($dominio, $origen, &$n, &$hechos): string {
                $u = $m[0];
                $resto = '';
                while ($u !== '' && str_contains('.,;:!?)]}>\'"»*_~', substr($u, -1))) {
                    if (substr($u, -1) === ')' && substr_count($u, '(') >= substr_count($u, ')')) break;
                    $resto = substr($u, -1) . $resto;
                    $u = substr($u, 0, -1);
                }
                if (strlen($u) < TUKAN_ACORTADOR_MINIMO || tukan_acortador_es_corto($u) || count($hechos) >= 20) return $m[0];
                if (!isset($hechos[$u])) {
                    $r = tukan_acortador_achicar($u, $dominio, '', $origen);
                    $hechos[$u] = $r['ok'] ? $r['corto'] : $u;
                    $n += $r['ok'] ? 1 : 0;
                }
                return $hechos[$u] . $resto;
            }, $texto);
            return [$nuevo ?? $texto, $n];
        } catch (Throwable $e) {
            error_log('tukan_acortador texto: ' . $e->getMessage());
            return [$texto, 0];
        }
    }

    /** Automático: lo que MANDA el programa ('whatsapp' o 'correo'), si el módulo y el ajuste están encendidos. Nunca rompe. */
    function tukan_acortador_auto(string $texto, string $tipo = 'whatsapp'): string
    {
        try {
            if ($texto === '' || stripos($texto, 'http') === false || !tukan_acortador_listo()) return $texto;
            $a = tukan_acortador_ajustes();
            if (($a[$tipo === 'correo' ? 'auto_correo' : 'auto_whatsapp'] ?? '0') !== '1') return $texto;
            return tukan_acortador_texto($texto, $a['dominio'], 'auto_' . ($tipo === 'correo' ? 'correo' : 'wa'))[0];
        } catch (Throwable $e) {
            return $texto;
        }
    }

    /** Automático para HTML (correos): achica los href="..." y los enlaces del texto, iguales en los dos lados. Nunca rompe. */
    function tukan_acortador_auto_html(string $html, string $tipo = 'correo'): string
    {
        try {
            if ($html === '' || stripos($html, 'http') === false || !tukan_acortador_listo()) return $html;
            $a = tukan_acortador_ajustes();
            if (($a[$tipo === 'correo' ? 'auto_correo' : 'auto_whatsapp'] ?? '0') !== '1') return $html;
            $mapa = [];
            $achicar = function (string $u) use (&$mapa, $a): string {
                $u2 = html_entity_decode($u, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (strlen($u2) < TUKAN_ACORTADOR_MINIMO || tukan_acortador_es_corto($u2) || !preg_match('~^https?://~i', $u2)) return $u;
                if (preg_match('~(unsubscribe|desuscrib|baja|darse-de-baja)~i', $u2)) return $u;   // los enlaces de baja se dejan como están
                if (!isset($mapa[$u2])) { if (count($mapa) >= 20) return $u; $r = tukan_acortador_achicar($u2, $a['dominio'], '', 'auto_correo'); $mapa[$u2] = $r['ok'] ? $r['corto'] : $u2; }
                return $mapa[$u2] === $u2 ? $u : htmlspecialchars($mapa[$u2], ENT_QUOTES, 'UTF-8');
            };
            $html = (string) preg_replace_callback('~(href\s*=\s*)(["\'])(https?://[^"\']+)\2~i', fn ($m) => $m[1] . $m[2] . $achicar($m[3]) . $m[2], $html);
            // enlaces escritos en el texto (fuera de etiquetas)
            $html = (string) preg_replace_callback('~(>[^<]*)~', function ($m) use ($achicar) {
                return (string) preg_replace_callback('~https?://[^\s<>"\']+~i', function ($x) use ($achicar) {
                    $u = $x[0]; $resto = '';
                    while ($u !== '' && str_contains('.,;:!?)]}', substr($u, -1))) { $resto = substr($u, -1) . $resto; $u = substr($u, 0, -1); }
                    return $achicar($u) . $resto;
                }, $m[1]);
            }, $html);
            return $html;
        } catch (Throwable $e) {
            return $html;
        }
    }

    // =========================================================================================== Pantalla y pedidos

    /**
     * Atiende un POST de la pantalla o del botón (el programa ya revisó su CSRF y que haya alguien conectado).
     * accion = achicar (url, dominio, palabra) | texto (texto, dominio) | textos (textos[k], dominio) | ajustes (...) | historial
     * @return array  respuesta para json_encode
     */
    function tukan_acortador_atender(array $post): array
    {
        if (!tukan_acortador_listo()) return ['ok' => false, 'error' => tukan_acortador_t('err_config')];
        $accion = (string) ($post['accion'] ?? '');
        $dominio = isset($post['dominio']) ? (string) $post['dominio'] : null;
        switch ($accion) {
            case 'achicar':
                $r = tukan_acortador_achicar((string) ($post['url'] ?? ''), $dominio, (string) ($post['palabra'] ?? ''), 'manual');
                return $r + ['qr' => $r['ok'] ? $r['corto'] . '.qr' : ''];
            case 'texto':
                $t = mb_substr((string) ($post['texto'] ?? ''), 0, 20000);
                [$nuevo, $n] = tukan_acortador_texto($t, $dominio, 'boton');
                return ['ok' => true, 'texto' => $nuevo, 'cuantos' => $n];
            case 'textos':
                $a = tukan_acortador_ajustes();
                if ($a['auto_whatsapp'] !== '1') return ['ok' => true, 'textos' => new stdClass()];
                $sal = [];
                foreach (array_slice((array) ($post['textos'] ?? []), 0, 30, true) as $k => $t) {
                    if (!is_string($t) || !preg_match('/^t\d{1,3}$/', (string) $k)) continue;
                    $sal[$k] = tukan_acortador_texto(mb_substr($t, 0, 5000), $a['dominio'], 'auto_wa')[0];
                }
                return ['ok' => true, 'textos' => (object) $sal];
            case 'ajustes':
                if (!tukan_acortador_opcion('admin', false)) return ['ok' => false, 'error' => tukan_acortador_t('err_admin')];
                $ok = tukan_acortador_guardar_ajustes(['dominio' => $post['dominio_def'] ?? tukan_acortador_ajustes()['dominio'], 'boton' => $post['boton'] ?? '0',
                                                       'auto_whatsapp' => $post['auto_whatsapp'] ?? '0', 'auto_correo' => $post['auto_correo'] ?? '0']);
                return ['ok' => $ok, 'error' => $ok ? '' : tukan_acortador_t('err_guardar'), 'ajustes' => tukan_acortador_ajustes()];
            case 'historial':
                return ['ok' => true, 'historial' => tukan_acortador_historial()];
        }
        return ['ok' => false, 'error' => 'accion'];
    }

    /** @internal */
    function tukan_acortador_e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

    /** @internal Atributos comunes del script (dirección, CSRF, nonce). */
    function tukan_acortador_datos_js(): string
    {
        $cfg = tukan_acortador_config();
        $a = tukan_acortador_ajustes();
        return ' data-url="' . tukan_acortador_e((string) $cfg['url']) . '" data-csrf="' . tukan_acortador_e((string) tukan_acortador_opcion('csrf', ''))
            . '" data-campo="' . tukan_acortador_e((string) ($cfg['csrf_campo'] ?: 'csrf')) . '" data-dominio="' . tukan_acortador_e($a['dominio'])
            . '" data-dominios="' . tukan_acortador_e(implode(',', TUKAN_ACORTADOR_DOMINIOS)) . '" data-minimo="' . TUKAN_ACORTADOR_MINIMO
            . '" data-boton="' . $a['boton'] . '" data-whatsapp="' . $a['auto_whatsapp'] . '" data-t="' . tukan_acortador_e((string) json_encode(tukan_acortador_textos(), JSON_UNESCAPED_UNICODE)) . '"';
    }

    /** @internal */
    function tukan_acortador_nonce(): string
    {
        $n = (string) tukan_acortador_opcion('nonce', '');
        return $n !== '' ? ' nonce="' . tukan_acortador_e($n) . '"' : '';
    }

    /** Pantalla «🔗 Achicar enlaces» (va dentro del diseño del programa). */
    function tukan_acortador_pagina_html(): string
    {
        try {
            if (!tukan_acortador_cliente() || !(bool) tukan_acortador_opcion('activo', true)) return '<p>' . tukan_acortador_e(tukan_acortador_t('apagado')) . '</p>';
            $T = fn (string $k) => tukan_acortador_e(tukan_acortador_t($k));
            if (!tukan_acortador_configurado()) return '<div class="tka-caja"><h2>🔗 ' . $T('titulo') . '</h2><p>' . $T('err_config') . '</p></div>';
            $a = tukan_acortador_ajustes();
            $op = '';
            foreach (TUKAN_ACORTADOR_DOMINIOS as $d) $op .= '<option value="' . $d . '"' . ($d === $a['dominio'] ? ' selected' : '') . '>' . $d . '</option>';
            $filas = '';
            foreach (tukan_acortador_historial(30) as $h) {
                $c = 'https://' . $h['dominio'] . '/' . $h['palabra'];
                $filas .= '<tr><td><a href="' . tukan_acortador_e($c) . '" target="_blank" rel="noopener">' . tukan_acortador_e($c) . '</a></td><td class="tka-largo" title="'
                    . tukan_acortador_e($h['url_larga']) . '">' . tukan_acortador_e(mb_strimwidth($h['url_larga'], 0, 70, '…')) . '</td><td>' . tukan_acortador_e(substr((string) $h['creado'], 0, 16))
                    . '</td><td><button type="button" class="tka-copiar" data-copiar="' . tukan_acortador_e($c) . '">' . $T('copiar') . '</button> <a href="' . tukan_acortador_e($c) . '.qr" target="_blank" rel="noopener">QR</a></td></tr>';
            }
            $h = '<style' . tukan_acortador_nonce() . '>.tka-caja{max-width:860px}.tka-form{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:10px 0}.tka-form input[type=url]{flex:1 1 320px;min-width:0;padding:9px}'
                . '.tka-form input[name=palabra]{width:170px;padding:9px}.tka-form select{padding:9px}.tka-btn{padding:9px 16px;border:none;border-radius:8px;background:#0E9AA7;color:#fff;font-weight:700;cursor:pointer}'
                . '.tka-res{display:none;margin:12px 0;padding:12px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0}.tka-res.ver{display:block}.tka-res.mal{background:#fef2f2;border-color:#fecaca}'
                . '.tka-res b{font-size:1.15em;word-break:break-all}.tka-tabla{width:100%;border-collapse:collapse;font-size:.92em}.tka-tabla td,.tka-tabla th{padding:6px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top}'
                . '.tka-largo{max-width:320px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#6b7280}.tka-copiar{padding:3px 8px;border-radius:6px;border:1px solid #cbd5e1;background:#fff;cursor:pointer}'
                . '.tka-ajustes{margin-top:18px;padding:12px;border:1px solid #e5e7eb;border-radius:10px}.tka-ajustes label{display:block;margin:6px 0}@media(max-width:600px){.tka-largo{display:none}}</style>'
                . '<div class="tka-caja" id="tka-pantalla"><h2>🔗 ' . $T('titulo') . '</h2><p>' . $T('intro') . '</p>'
                . '<form class="tka-form" id="tka-form" data-no-achicar><input type="url" name="url" required placeholder="https://..." aria-label="' . $T('pegar') . '">'
                . '<select name="dominio" aria-label="' . $T('direccion') . '">' . $op . '</select><input type="text" name="palabra" maxlength="60" pattern="[A-Za-z0-9-]{2,60}" placeholder="' . $T('palabra') . '" aria-label="' . $T('palabra') . '">'
                . '<button class="tka-btn" type="submit">' . $T('boton') . '</button></form>'
                . '<div class="tka-res" id="tka-res"><b id="tka-corto"></b> <button type="button" class="tka-copiar" id="tka-copiar">' . $T('copiar') . '</button> <a id="tka-qr" target="_blank" rel="noopener">QR</a><div id="tka-error"></div></div>'
                . '<h3>' . $T('historial') . '</h3>' . ($filas === '' ? '<p class="tka-vacio">' . $T('vacio') . '</p>' : '<table class="tka-tabla"><tbody>' . $filas . '</tbody></table>');
            if (tukan_acortador_opcion('admin', false)) {
                $ck = fn (string $k) => $a[$k] === '1' ? ' checked' : '';
                $h .= '<form class="tka-ajustes" id="tka-ajustes" data-no-achicar><h3>' . $T('ajustes') . '</h3><label>' . $T('dir_def') . ' <select name="dominio_def">' . $op . '</select></label>'
                    . '<label><input type="checkbox" name="boton" value="1"' . $ck('boton') . '> ' . $T('aj_boton') . '</label>'
                    . '<label><input type="checkbox" name="auto_whatsapp" value="1"' . $ck('auto_whatsapp') . '> ' . $T('aj_wa') . '</label>'
                    . '<label><input type="checkbox" name="auto_correo" value="1"' . $ck('auto_correo') . '> ' . $T('aj_correo') . '</label>'
                    . '<button class="tka-btn" type="submit">' . $T('guardar') . '</button> <span id="tka-aj-aviso"></span></form>';
            }
            $h .= '</div>' . tukan_acortador_script('pantalla');
            return '<!--notr-->' . $h . '<!--/notr-->';
        } catch (Throwable $e) {
            error_log('tukan_acortador pantalla: ' . $e->getMessage());
            return '';
        }
    }

    /** Antes de </body> de las páginas internas: botón «🔗 Achicar enlaces» bajo las cajas de texto y botones de WhatsApp achicados. */
    function tukan_acortador_html(): string
    {
        try {
            if (!tukan_acortador_listo() || tukan_acortador_opcion('usuario') === null || (string) tukan_acortador_config()['url'] === '') return '';
            $a = tukan_acortador_ajustes();
            if ($a['boton'] !== '1' && $a['auto_whatsapp'] !== '1') return '';
            return tukan_acortador_script('barra');
        } catch (Throwable $e) {
            return '';
        }
    }

    /** @internal El JavaScript (uno solo para la pantalla y la barra). */
    function tukan_acortador_script(string $modo): string
    {
        $js = <<<'JS'
(function(){var s=document.currentScript;if(!s||window['tka_'+s.dataset.modo]){return;}window['tka_'+s.dataset.modo]=1;
var D=s.dataset,T=JSON.parse(D.t||'{}'),DOMS=(D.dominios||'').split(','),MIN=parseInt(D.minimo||'30',10),RX=/https?:\/\/[^\s<>"']+/gi;
function corto(u){for(var i=0;i<DOMS.length;i++){if(u.toLowerCase().indexOf('://'+DOMS[i]+'/')>0){return true;}}return false;}
function largo(t){var m=(t||'').match(RX)||[];for(var i=0;i<m.length;i++){if(m[i].length>=MIN&&!corto(m[i])){return true;}}return false;}
function pedir(d){var f=new FormData();f.append(D.campo,D.csrf);Object.keys(d).forEach(function(k){f.append(k,d[k]);});
return fetch(D.url,{method:'POST',body:f,credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}}).then(function(r){return r.json();});}
function copiar(t,b){var ok=function(){var v=b.textContent;b.textContent='✓ '+T.copiado;setTimeout(function(){b.textContent=v;},1500);};
if(navigator.clipboard){navigator.clipboard.writeText(t).then(ok,function(){});}else{var x=document.createElement('textarea');x.value=t;document.body.appendChild(x);x.select();try{document.execCommand('copy');ok();}catch(e){}x.remove();}}
if(D.modo==='pantalla'){var f=document.getElementById('tka-form'),res=document.getElementById('tka-res');
document.querySelectorAll('.tka-copiar[data-copiar]').forEach(function(b){b.addEventListener('click',function(){copiar(b.dataset.copiar,b);});});
if(f){f.addEventListener('submit',function(ev){ev.preventDefault();var b=f.querySelector('button');b.disabled=true;
pedir({accion:'achicar',url:f.url.value,dominio:f.dominio.value,palabra:f.palabra.value}).then(function(j){b.disabled=false;res.className='tka-res ver'+(j.ok?'':' mal');
document.getElementById('tka-corto').textContent=j.ok?j.corto:'';document.getElementById('tka-error').textContent=j.ok?'':(j.error||T.error);
var q=document.getElementById('tka-qr'),c=document.getElementById('tka-copiar');q.style.display=c.style.display=j.ok?'':'none';if(j.ok){q.href=j.qr;c.onclick=function(){copiar(j.corto,c);};}
}).catch(function(){b.disabled=false;res.className='tka-res ver mal';document.getElementById('tka-error').textContent=T.sin_conexion;});});}
var aj=document.getElementById('tka-ajustes');if(aj){aj.addEventListener('submit',function(ev){ev.preventDefault();var av=document.getElementById('tka-aj-aviso');
pedir({accion:'ajustes',dominio_def:aj.dominio_def.value,boton:aj.boton.checked?'1':'0',auto_whatsapp:aj.auto_whatsapp.checked?'1':'0',auto_correo:aj.auto_correo.checked?'1':'0'})
.then(function(j){av.textContent=j.ok?('✓ '+T.guardado):(j.error||T.error);}).catch(function(){av.textContent=T.sin_conexion;});});}
return;}
if(D.boton==='1'){var st=document.createElement('style');if(s.nonce){st.nonce=s.nonce;}
st.textContent='.tka-barra{display:none;gap:6px;align-items:center;flex-wrap:wrap;margin:4px 0 8px;font-size:12px}.tka-barra.ver{display:flex}.tka-barra select{padding:3px 6px;font-size:12px;border-radius:6px;width:auto;max-width:190px}'+
'.tka-barra button{padding:5px 10px;font-size:12px;font-weight:700;border:none;border-radius:6px;background:#0E9AA7;color:#fff;cursor:pointer}.tka-barra button:disabled{opacity:.6}.tka-barra .tka-av{color:#15803d;font-weight:700}.tka-barra .tka-av.mal{color:#b91c1c}@media print{.tka-barra{display:none!important}}';
document.head.appendChild(st);
var poner=function(ta){if(ta.dataset.tkaPuesto||ta.readOnly||ta.disabled||ta.closest('[data-no-achicar]')||ta.type==='hidden'){return;}ta.dataset.tkaPuesto='1';
var b=document.createElement('div');b.className='tka-barra';var btn=document.createElement('button');btn.type='button';btn.textContent='🔗 '+T.titulo;
var sel=document.createElement('select');sel.title=T.direccion;DOMS.forEach(function(d){var o=document.createElement('option');o.value=d;o.textContent=d;if(d===D.dominio){o.selected=true;}sel.appendChild(o);});
var av=document.createElement('span');av.className='tka-av';b.appendChild(btn);b.appendChild(sel);b.appendChild(av);ta.insertAdjacentElement('afterend',b);
var rev=function(){b.classList.toggle('ver',largo(ta.value)||!!b.dataset.aviso);};ta.addEventListener('input',rev);ta.addEventListener('change',rev);rev();
btn.addEventListener('click',function(){btn.disabled=true;av.className='tka-av';av.textContent=T.achicando;
pedir({accion:'texto',texto:ta.value,dominio:sel.value}).then(function(j){btn.disabled=false;if(!j.ok){av.className='tka-av mal';av.textContent=j.error||T.error;return;}
if(j.texto!==ta.value){ta.value=j.texto;ta.dispatchEvent(new Event('input',{bubbles:true}));ta.dispatchEvent(new Event('change',{bubbles:true}));}
av.textContent=j.cuantos?('✓ '+j.cuantos+' '+(j.cuantos===1?T.uno:T.varios)):T.ninguno;b.dataset.aviso='1';rev();setTimeout(function(){delete b.dataset.aviso;av.textContent='';rev();},6000);
}).catch(function(){btn.disabled=false;av.className='tka-av mal';av.textContent=T.sin_conexion;});});};
var todos=function(r){(r||document).querySelectorAll('textarea').forEach(poner);};todos();
new MutationObserver(function(ms){ms.forEach(function(m){m.addedNodes.forEach(function(n){if(n.nodeType!==1){return;}if(n.tagName==='TEXTAREA'){poner(n);}else if(n.querySelectorAll){todos(n);}});});}).observe(document.body,{childList:true,subtree:true});
setInterval(function(){document.querySelectorAll('textarea[data-tka-puesto]').forEach(function(ta){var b=ta.nextElementSibling;if(b&&b.classList.contains('tka-barra')){b.classList.toggle('ver',largo(ta.value)||!!b.dataset.aviso);}});},1500);}
if(D.whatsapp==='1'){var lista=[],datos={accion:'textos'};document.querySelectorAll('a[href*="wa.me/"],a[href*="api.whatsapp.com/send"],a[href*="whatsapp://send"]').forEach(function(a){
if(a.closest('[data-no-achicar]')){return;}var u;try{u=new URL(a.href);}catch(e){return;}var t=u.searchParams.get('text');if(!t||!largo(t)){return;}
var k='t'+lista.length;lista.push([a,u,k]);datos['textos['+k+']']=t;});
if(lista.length){pedir(datos).then(function(j){if(!j.ok||!j.textos){return;}lista.forEach(function(x){var n=j.textos[x[2]];if(typeof n!=='string'||n===''){return;}
var o=[];x[1].searchParams.forEach(function(v,k){if(k!=='text'){o.push(encodeURIComponent(k)+'='+encodeURIComponent(v));}});o.push('text='+encodeURIComponent(n));
x[0].href=(x[1].protocol==='whatsapp:'?'whatsapp://send':x[1].origin+x[1].pathname)+'?'+o.join('&');x[0].dataset.tkaAchicado='1';});}).catch(function(){});}}})();
JS;
        $s = '<script' . tukan_acortador_nonce() . ' data-modo="' . ($modo === 'pantalla' ? 'pantalla' : 'barra') . '"' . tukan_acortador_datos_js() . '>' . $js . '</script>';
        return $modo === 'pantalla' ? $s : '<!--notr-->' . $s . '<!--/notr-->';   // la pantalla ya va entera entre notr
    }

    // =========================================================================================== Idiomas

    /** @internal */
    function tukan_acortador_idioma(): string
    {
        $f = tukan_acortador_config()['idioma'];
        try {
            $l = is_callable($f) ? (string) $f() : (function_exists('tukan_idioma_actual') ? (string) tukan_idioma_actual() : 'es');
        } catch (Throwable $e) {
            $l = 'es';
        }
        $l = strtolower(substr($l, 0, 2));
        return in_array($l, ['es', 'en', 'fr', 'pt', 'it'], true) ? $l : 'es';
    }

    /** Textos en los 5 idiomas de Tukán. */
    function tukan_acortador_textos(?string $idioma = null): array
    {
        static $t = [
            'es' => ['titulo' => 'Achicar enlaces', 'intro' => 'Pegue un enlace largo y le damos uno corto para WhatsApp, redes o un código QR.', 'pegar' => 'Enlace largo', 'direccion' => 'Dirección corta',
                     'palabra' => 'Palabra (opcional)', 'boton' => 'Achicar', 'copiar' => 'Copiar', 'copiado' => 'Copiado', 'historial' => 'Últimos enlaces', 'vacio' => 'Todavía no hay enlaces.',
                     'ajustes' => 'Ajustes', 'dir_def' => 'Dirección por defecto:', 'aj_boton' => 'Botón «Achicar enlaces» debajo de las cajas de texto', 'aj_wa' => 'Achicar solos los enlaces de los mensajes de WhatsApp',
                     'aj_correo' => 'Achicar solos los enlaces de los correos', 'guardar' => 'Guardar', 'guardado' => 'Guardado', 'achicando' => 'Achicando...', 'uno' => 'enlace achicado', 'varios' => 'enlaces achicados',
                     'ninguno' => 'No había enlaces largos.', 'error' => 'No se pudo. Intente de nuevo.', 'sin_conexion' => 'Sin conexión. Intente de nuevo.', 'apagado' => 'Este módulo no está encendido en su cuenta.',
                     'err_url' => 'El enlace debe empezar con http:// o https:// y no tener espacios.', 'err_palabra' => 'La palabra solo puede tener letras sin tildes, números y guiones (2 a 60).',
                     'err_config' => 'El acortador todavía no está conectado en este servidor. Intente más tarde.', 'err_token' => 'El acortador no acepta la conexión ahora. Intente más tarde.',
                     'err_caido' => 'El acortador no contesta ahora. Use el enlace largo o intente en un momento.', 'err_usada' => 'Esa palabra ya está usada. Elija otra.',
                     'err_admin' => 'Solo el dueño o un administrador cambia los ajustes.', 'err_guardar' => 'No se pudo guardar.'],
            'en' => ['titulo' => 'Shorten links', 'intro' => 'Paste a long link and get a short one for WhatsApp, social media or a QR code.', 'pegar' => 'Long link', 'direccion' => 'Short address',
                     'palabra' => 'Word (optional)', 'boton' => 'Shorten', 'copiar' => 'Copy', 'copiado' => 'Copied', 'historial' => 'Latest links', 'vacio' => 'No links yet.',
                     'ajustes' => 'Settings', 'dir_def' => 'Default address:', 'aj_boton' => '«Shorten links» button under text boxes', 'aj_wa' => 'Shorten links in WhatsApp messages automatically',
                     'aj_correo' => 'Shorten links in emails automatically', 'guardar' => 'Save', 'guardado' => 'Saved', 'achicando' => 'Shortening...', 'uno' => 'link shortened', 'varios' => 'links shortened',
                     'ninguno' => 'There were no long links.', 'error' => 'It did not work. Try again.', 'sin_conexion' => 'No connection. Try again.', 'apagado' => 'This module is not turned on in your account.',
                     'err_url' => 'The link must start with http:// or https:// and have no spaces.', 'err_palabra' => 'The word can only have letters without accents, numbers and hyphens (2 to 60).',
                     'err_config' => 'The link shortener is not connected on this server yet. Try again later.', 'err_token' => 'The link shortener refused the connection. Try again later.',
                     'err_caido' => 'The link shortener is not answering now. Use the long link or try again shortly.', 'err_usada' => 'That word is already used. Choose another one.',
                     'err_admin' => 'Only the owner or an administrator can change the settings.', 'err_guardar' => 'It could not be saved.'],
            'fr' => ['titulo' => 'Raccourcir les liens', 'intro' => 'Collez un lien long et obtenez un lien court pour WhatsApp, les réseaux ou un code QR.', 'pegar' => 'Lien long', 'direccion' => 'Adresse courte',
                     'palabra' => 'Mot (facultatif)', 'boton' => 'Raccourcir', 'copiar' => 'Copier', 'copiado' => 'Copié', 'historial' => 'Derniers liens', 'vacio' => 'Aucun lien pour le moment.',
                     'ajustes' => 'Réglages', 'dir_def' => 'Adresse par défaut :', 'aj_boton' => 'Bouton « Raccourcir les liens » sous les zones de texte', 'aj_wa' => 'Raccourcir automatiquement les liens des messages WhatsApp',
                     'aj_correo' => 'Raccourcir automatiquement les liens des e-mails', 'guardar' => 'Enregistrer', 'guardado' => 'Enregistré', 'achicando' => 'En cours...', 'uno' => 'lien raccourci', 'varios' => 'liens raccourcis',
                     'ninguno' => 'Il n\'y avait pas de liens longs.', 'error' => 'Échec. Réessayez.', 'sin_conexion' => 'Pas de connexion. Réessayez.', 'apagado' => 'Ce module n\'est pas activé sur votre compte.',
                     'err_url' => 'Le lien doit commencer par http:// ou https:// et ne pas contenir d\'espaces.', 'err_palabra' => 'Le mot ne peut contenir que des lettres sans accents, des chiffres et des tirets (2 à 60).',
                     'err_config' => 'Le raccourcisseur n\'est pas encore connecté sur ce serveur. Réessayez plus tard.', 'err_token' => 'Le raccourcisseur refuse la connexion. Réessayez plus tard.',
                     'err_caido' => 'Le raccourcisseur ne répond pas. Utilisez le lien long ou réessayez bientôt.', 'err_usada' => 'Ce mot est déjà utilisé. Choisissez-en un autre.',
                     'err_admin' => 'Seul le propriétaire ou un administrateur peut modifier les réglages.', 'err_guardar' => 'Impossible d\'enregistrer.'],
            'pt' => ['titulo' => 'Encurtar links', 'intro' => 'Cole um link longo e receba um curto para WhatsApp, redes sociais ou um código QR.', 'pegar' => 'Link longo', 'direccion' => 'Endereço curto',
                     'palabra' => 'Palavra (opcional)', 'boton' => 'Encurtar', 'copiar' => 'Copiar', 'copiado' => 'Copiado', 'historial' => 'Últimos links', 'vacio' => 'Ainda não há links.',
                     'ajustes' => 'Ajustes', 'dir_def' => 'Endereço padrão:', 'aj_boton' => 'Botão «Encurtar links» abaixo das caixas de texto', 'aj_wa' => 'Encurtar automaticamente os links das mensagens de WhatsApp',
                     'aj_correo' => 'Encurtar automaticamente os links dos e-mails', 'guardar' => 'Salvar', 'guardado' => 'Salvo', 'achicando' => 'Encurtando...', 'uno' => 'link encurtado', 'varios' => 'links encurtados',
                     'ninguno' => 'Não havia links longos.', 'error' => 'Não deu certo. Tente de novo.', 'sin_conexion' => 'Sem conexão. Tente de novo.', 'apagado' => 'Este módulo não está ativado na sua conta.',
                     'err_url' => 'O link deve começar com http:// ou https:// e não ter espaços.', 'err_palabra' => 'A palavra só pode ter letras sem acentos, números e hífens (2 a 60).',
                     'err_config' => 'O encurtador ainda não está conectado neste servidor. Tente mais tarde.', 'err_token' => 'O encurtador recusou a conexão. Tente mais tarde.',
                     'err_caido' => 'O encurtador não responde agora. Use o link longo ou tente em instantes.', 'err_usada' => 'Essa palavra já está em uso. Escolha outra.',
                     'err_admin' => 'Só o dono ou um administrador muda os ajustes.', 'err_guardar' => 'Não foi possível salvar.'],
            'it' => ['titulo' => 'Accorcia link', 'intro' => 'Incolla un link lungo e ricevi un link corto per WhatsApp, i social o un codice QR.', 'pegar' => 'Link lungo', 'direccion' => 'Indirizzo corto',
                     'palabra' => 'Parola (facoltativa)', 'boton' => 'Accorcia', 'copiar' => 'Copia', 'copiado' => 'Copiato', 'historial' => 'Ultimi link', 'vacio' => 'Ancora nessun link.',
                     'ajustes' => 'Impostazioni', 'dir_def' => 'Indirizzo predefinito:', 'aj_boton' => 'Pulsante «Accorcia link» sotto le caselle di testo', 'aj_wa' => 'Accorcia automaticamente i link dei messaggi WhatsApp',
                     'aj_correo' => 'Accorcia automaticamente i link delle e-mail', 'guardar' => 'Salva', 'guardado' => 'Salvato', 'achicando' => 'Accorciando...', 'uno' => 'link accorciato', 'varios' => 'link accorciati',
                     'ninguno' => 'Non c\'erano link lunghi.', 'error' => 'Non è riuscito. Riprova.', 'sin_conexion' => 'Nessuna connessione. Riprova.', 'apagado' => 'Questo modulo non è attivo nel tuo account.',
                     'err_url' => 'Il link deve iniziare con http:// o https:// e non avere spazi.', 'err_palabra' => 'La parola può avere solo lettere senza accenti, numeri e trattini (da 2 a 60).',
                     'err_config' => 'L\'accorciatore non è ancora collegato su questo server. Riprova più tardi.', 'err_token' => 'L\'accorciatore ha rifiutato la connessione. Riprova più tardi.',
                     'err_caido' => 'L\'accorciatore non risponde ora. Usa il link lungo o riprova tra poco.', 'err_usada' => 'Quella parola è già usata. Scegline un\'altra.',
                     'err_admin' => 'Solo il proprietario o un amministratore può cambiare le impostazioni.', 'err_guardar' => 'Impossibile salvare.'],
        ];
        return $t[$idioma ?? tukan_acortador_idioma()] ?? $t['es'];
    }

    /** @internal */
    function tukan_acortador_t(string $k): string
    {
        return tukan_acortador_textos()[$k] ?? (tukan_acortador_textos('es')[$k] ?? $k);
    }
}

// Consola:  php tukan_acortador.php probar
if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__ && ($argv[1] ?? '') === 'probar') {
    [$ok, $msg] = tukan_acortador_probar();
    echo $msg, PHP_EOL;
    exit($ok ? 0 : 1);
}
