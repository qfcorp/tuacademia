<?php
/*
 * (24 dic 2026) Pasa al inglés los DATOS DE EJEMPLO de la «Academia Demo» (cursos, salones, recital, vestuario, temas de clase…) para las
 * capturas en inglés de Google Play. Los nombres de personas no se tocan. SOLO en una base LOCAL de prueba:
 *   bash pruebas/v38/reiniciar.sh && php -r 'require "app/bootstrap.php"; crear_academia_demo();' && php pruebas/capturas_tienda/datos_ingles.php
 */
if (PHP_SAPI !== 'cli') exit;
$raiz = dirname(__DIR__, 2);
if (is_file("$raiz/data/.servidor") || !str_contains((string)@file_get_contents("$raiz/app/config.php"), 'SOLO PRUEBAS')) { fwrite(STDERR, "Solo se usa en una base local de prueba.\n"); exit(1); }
require "$raiz/app/bootstrap.php";
$frases = [
    'Academia Demo' => 'Demo Academy', 'Dueña de la academia' => 'Valeria Andrade', 'Sede Norte' => 'North campus', 'Salón de espejos' => 'Mirror room', 'Salón 2' => 'Room 2',
    'Aula 1 (piano)' => 'Room 1 (piano)', 'Aula 2' => 'Room 2', 'Ballet infantil' => "Children's ballet", 'Ballet juvenil' => 'Teen ballet', 'Salsa adultos' => 'Adult salsa', 'Piano nivel 1' => 'Piano level 1',
    'Guitarra y canto' => 'Guitar and singing', 'Guitarra acústica' => 'Acoustic guitar', 'Ballet y contemporáneo' => 'Ballet and contemporary', 'Salsa y bachata' => 'Salsa and bachata', 'Piano y teoría' => 'Piano and theory',
    'Recital de fin de año' => 'Year-end recital', 'Teatro de la ciudad' => 'City Theater', 'El lago de los cisnes' => 'Swan Lake', 'Variación de Paquita' => 'Paquita variation', 'Salsa caleña' => 'Cali-style salsa', 'Chaikovski' => 'Tchaikovsky',
    'Tutú blanco' => 'White tutu', 'Tutú rojo' => 'Red tutu', 'Vestido de flecos' => 'Fringe dress', 'Con vestuario completo' => 'In full costume',
    'Llegar 1 hora antes. Peinado con moño alto y maquillaje natural.' => 'Arrive 1 hour early. Hair in a high bun and natural makeup.',
    'Vestuario «' => 'Costume «', 'Inscripción: ' => 'Registration: ', ' (talla ' => ' (size ', 'Para Elisa, primera parte' => 'Für Elise, first part', 'Escalas y arpegios' => 'Scales and arpeggios', 'Lectura a primera vista' => 'Sight reading',
    'Pliés y tendus en la barra' => 'Pliés and tendus at the barre', 'Port de bras y equilibrio' => 'Port de bras and balance', 'Saltos pequeños en el centro' => 'Small jumps in the center', 'Paso básico y vueltas' => 'Basic step and turns',
    'Figuras en pareja' => 'Partner figures', 'Coreografía del recital' => 'Recital choreography', 'Escalas de Do y Sol' => 'C and G scales', 'Acordes de Do, Sol y Re' => 'C, G and D chords', 'Rasgueo de balada' => 'Ballad strumming',
    'Canción completa con voz' => 'Full song with vocals', 'Calentamiento, trabajo del día y repaso para el recital.' => 'Warm-up, work of the day and run-through for the recital.',
];
$columnas = ['ligas' => ['nombre'], 'usuarios' => ['nombre'], 'esc_sedes' => ['nombre'], 'esc_grupos' => ['nombre', 'cancha'], 'esc_profesores' => ['especialidad'], 'esc_alumnos' => ['instrumento'], 'esc_sesiones' => ['tema', 'notas', 'objetivo', 'contenido'],
    'esc_cargos' => ['descripcion'], 'acad_eventos' => ['nombre', 'lugar', 'descripcion'], 'acad_numeros' => ['titulo', 'autor', 'vestuario'], 'acad_ensayos' => ['lugar', 'notas'], 'acad_horario' => ['lugar'], 'acad_clases' => ['tema']];
$n = 0;
foreach ($columnas as $tabla => $cols) {
    $hay = array_column(filas("PRAGMA table_info($tabla)"), 'name');
    foreach (array_intersect($cols, $hay) as $c) {
        foreach (filas("SELECT rowid AS r, $c AS v FROM $tabla WHERE $c <> ''") as $f) {
            $v = strtr((string)$f['v'], $frases);
            if ($v !== (string)$f['v']) { q("UPDATE $tabla SET $c = ? WHERE rowid = ?", [$v, $f['r']]); $n++; }
        }
    }
}
// La academia de ejemplo ya está lista: el Inicio muestra las cifras y no los «Primeros pasos»
foreach (filas('SELECT id FROM ligas WHERE es_demo = 1') as $l) guardar_ajuste('pasos_ocultos_' . (int)$l['id'], '1');
echo "datos de ejemplo en inglés: $n textos\n";
