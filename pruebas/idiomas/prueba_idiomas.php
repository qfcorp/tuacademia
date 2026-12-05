<?php
// (v31) Prueba de los diccionarios de idiomas. Uso: php pruebas/idiomas/prueba_idiomas.php
// Revisa que cada diccionario cargue, que cada texto conserve los mismos {n} y {s} que el original,
// que tr() y traducir_html() funcionen y que los portales con 🌐 tengan el selector.
define('PRUEBA_IDIOMAS', 1);
require __DIR__ . '/../../app/bootstrap.php';
$ok = 0; $fallos = [];
function chk(bool $c, string $n): void { global $ok, $fallos; if ($c) $ok++; else { $fallos[] = $n; echo "FALLA: $n\n"; } }

foreach (['en', 'fr', 'pt', 'it'] as $l) {
    $d = diccionario($l);
    chk(count($d) > 1000, "$l: el diccionario carga (" . count($d) . " textos)");
    $mal = 0; $vacios = 0;
    foreach ($d as $k => $v) {
        if (substr_count($k, '{n}') !== substr_count($v, '{n}') || substr_count($k, '{s}') !== substr_count($v, '{s}')) { $mal++; if ($mal <= 3) echo "  $l: {n}/{s} distintos en «" . mb_substr($k, 0, 60) . "»\n"; }
        if (trim($v) === '') $vacios++;
    }
    chk($mal === 0, "$l: todos los textos conservan sus {n} y {s} ($mal con diferencia)");
    chk($vacios === 0, "$l: ninguna traducción vacía");
}
$_COOKIE['idioma'] = 'en'; $GLOBALS['__idioma'] = 'en';
chk(tr('Mis ventas') === 'My sales', 'tr(): «Mis ventas» → My sales');
chk(tr('Pensión de diciembre 2026') !== '', 'tr(): texto con número');
$h = traducir_html('<main><h1>Mis ligas</h1><p>sáb 5 dic</p><a title="Mis comisiones">x</a></main>', 'en');
chk(str_contains($h, 'My leagues') && str_contains($h, 'Sat 5 Dec') && str_contains($h, 'title="My commissions"'), 'traducir_html(): texto, fecha y atributo');
foreach (['delegado', 'vendedor', 'vocal'] as $p) chk(str_contains((string)file_get_contents(__DIR__ . "/../../public/$p.php"), 'html_selector_idioma'), "$p.php tiene el selector 🌐");
echo "\nRESULTADO prueba_idiomas: $ok/" . ($ok + count($fallos)) . "\n";
exit($fallos ? 1 : 0);
