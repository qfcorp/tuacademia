<?php
/*
 * ELIMINAR MI CUENTA (Apple 5.1.1(v): quien tiene cuenta puede iniciar su eliminación dentro de la app). Ruta: admin.php?p=eliminar_cuenta
 * También se ve en la app de iPhone (no tiene precios, planes ni pagos, así que no está en PAGINAS_NEGOCIO_IOS).
 *  - Usuario normal (profesor, secretaría… o un administrador cuando hay otro administrador activo): se desactiva y se anonimiza SU fila de usuarios.
 *  - Dueño / último administrador activo: es cerrar la cuenta de la academia → borrar_cuenta() la manda a la PAPELERA (30 días, recuperable; luego se borra
 *    de verdad) y después se anonimiza el usuario. Nunca se toca otra cuenta.
 *  - Superadministrador (rol 'super'): no puede usar esto.
 *  - REVISOR DE APPLE/GOOGLE (REVISOR_GOOGLE_CORREO, app/play.php): es una cuenta real, pero para que quien revisa la app no destruya la academia de
 *    demostración, la eliminación es SIMULADA: muestra el mismo flujo y la misma confirmación y cierra la sesión, sin borrar ni anonimizar nada
 *    (queda anotado en la bitácora).
 * Los textos están separados en elementos simples para que tr() (app/idioma.php, app/idiomas/eliminar_cuenta.php) los pueda traducir.
 */
const ELIMINAR_CUENTA_FRASE = 'ELIMINAR';
const ELIMINAR_CUENTA_CORREO = 'info@tukansoftware.com';

/** Anonimiza y desactiva al usuario (no se puede volver a entrar con esa fila). */
function eliminar_cuenta_anonimizar(int $id): void
{
    q("UPDATE usuarios SET activo = 0, nombre = 'Usuario eliminado', email = ?, clave = ?, totp_secreto = '', totp_activo = 0, totp_respaldo = '', tg_chat = '' WHERE id = ?",
        ['eliminado-' . $id . '-' . time() . '@borrado.invalid', password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $id]);
}

/** Cierra la sesión y muestra la confirmación (página pública, sin menú). $cierra = true si se cerró la cuenta de la academia. */
function eliminar_cuenta_confirmacion(bool $cierra): never
{
    $_SESSION = [];
    @session_destroy();
    cabecera_publica('Cuenta eliminada');
    ?>
<div class="tarjeta login">
  <h1>Su cuenta fue eliminada</h1>
  <?php if ($cierra): ?>
    <p>Cerramos la cuenta de su academia y su usuario. Sus datos se borran de forma definitiva después de 30 días.</p>
    <p>Si fue un error, escriba en estos 30 días a <?= e(ELIMINAR_CUENTA_CORREO) ?> y la recuperamos.</p>
  <?php else: ?>
    <p>Su usuario fue desactivado y sus datos personales de acceso fueron borrados. Ya no puede ingresar con esta cuenta.</p>
    <p>Si fue un error, pida a la persona que administra su academia que le cree un usuario nuevo.</p>
  <?php endif; ?>
  <p><a class="btn" href="admin.php?p=login">Volver al inicio</a></p>
</div>
<?php
    pie_publico();
    exit;
}

$u = fila('SELECT * FROM usuarios WHERE id = ?', [(int)usuario()['id']]);
$mirando = !empty(usuario()['vista_super']); // el súper mirando como otra persona: nunca borra
$liga = $u && $u['liga_id'] ? fila('SELECT * FROM ligas WHERE id = ?', [(int)$u['liga_id']]) : null;
$es_super_u = ($u['rol'] ?? '') === 'super' || es_super();
$es_revisor = $u && es_correo_revisor((string)$u['email']); // (15 dic 2026) dueño o profesor del revisor
$otros_admins = $u ? (int)valor("SELECT COUNT(*) FROM usuarios WHERE liga_id = ? AND rol = 'liga' AND perfil = 'admin' AND activo = 1 AND id <> ?", [(int)($u['liga_id'] ?? 0), (int)$u['id']]) : 0;
$cierra = $liga && !$es_super_u && es_admin_activo_liga($u) && $otros_admins === 0;
$bloqueo = $es_super_u ? 'super' : ($mirando ? 'mirando' : ($liga ? '' : 'sin_cuenta'));

if (es_post() && $bloqueo === '') {
    if (demasiados_intentos('eliminar_cuenta', 6, '-15 minutes')) throw new RuntimeException('Demasiados intentos. Espere 15 minutos.');
    if (!password_verify(post('actual'), $u['clave'])) { anotar_intento('eliminar_cuenta'); throw new RuntimeException('La contraseña actual no es correcta.'); }
    if (trim(post('confirmar')) !== ELIMINAR_CUENTA_FRASE) throw new RuntimeException('Para continuar escriba ' . ELIMINAR_CUENTA_FRASE . ' en el recuadro.');
    $lid = (int)$u['liga_id'];
    if ($es_revisor) { // eliminación SIMULADA: mismo flujo, no se borra nada
        bitacora_evento('seguridad', 'Eliminación de cuenta SIMULADA del revisor de la tienda (' . $u['email'] . '): solo se cerró la sesión', $lid, (int)$u['id']);
        eliminar_cuenta_confirmacion($cierra);
    }
    if ($cierra) {
        borrar_cuenta($liga, 'El propietario eliminó su cuenta desde la app (' . $u['email'] . ')', 'Autoservicio: ' . $u['email']); // papelera 30 días
    }
    bitacora_evento('seguridad', ($cierra ? 'Eliminó su cuenta y cerró la cuenta de la academia (papelera, 30 días)' : 'Eliminó su propia cuenta de usuario') . ' (' . $u['email'] . ')', $lid, (int)$u['id']);
    eliminar_cuenta_anonimizar((int)$u['id']);
    eliminar_cuenta_confirmacion($cierra);
}

cabecera_admin('Eliminar mi cuenta');
?>
<h1>🗑 Eliminar mi cuenta</h1>
<p class="suave"><a href="admin.php?p=seguridad">← Mi cuenta y seguridad</a></p>
<?php if ($bloqueo === 'super'): ?>
<div class="tarjeta"><p>La cuenta de superadministrador no se puede eliminar desde aquí.</p><p>Para cerrarla, comuníquese con <?= e(ELIMINAR_CUENTA_CORREO) ?>.</p></div>
<?php elseif ($bloqueo !== ''): ?>
<div class="tarjeta"><p>No se puede eliminar esta cuenta desde esta pantalla.</p></div>
<?php else: ?>
<div class="tarjeta">
  <h2 style="margin-top:0">¿Qué pasa si elimino mi cuenta?</h2>
  <?php if ($cierra): ?>
    <p>Usted es el único administrador de esta cuenta. Eliminar su cuenta cierra la cuenta de la academia completa.</p>
    <ul>
      <li>La academia, sus alumnos y todos sus datos pasan a la papelera.</li>
      <li>Nadie de su equipo podrá ingresar.</li>
      <li>Sus datos se borran de forma definitiva después de 30 días.</li>
      <li>Si se arrepiente, escriba en esos 30 días a <?= e(ELIMINAR_CUENTA_CORREO) ?> y la recuperamos.</li>
    </ul>
  <?php else: ?>
    <p>Su usuario se desactiva y sus datos de acceso se borran.</p>
    <ul>
      <li>Ya no podrá ingresar con este correo.</li>
      <li>La academia y sus alumnos no se borran.</li>
      <li>Esta acción no se puede deshacer desde aquí.</li>
    </ul>
  <?php endif; ?>
  <p class="ayuda">También puede pedir el borrado de sus datos en <a href="index.php?v=derechos">Mis datos</a>.</p>
</div>
<div class="tarjeta" style="border:2px solid #b3261e">
  <h2 style="margin-top:0">Confirmar</h2>
  <form method="post" onsubmit="return confirm('¿Eliminar su cuenta ahora?')">
    <?= csrf_campo() ?><input type="hidden" name="accion" value="eliminar">
    <div class="campos">
      <div><label for="ec-clave">Contraseña actual</label><input id="ec-clave" type="password" name="actual" required autocomplete="current-password"></div>
      <div><label for="ec-conf">Escriba ELIMINAR para confirmar</label><input id="ec-conf" type="text" name="confirmar" required autocomplete="off" autocapitalize="characters" placeholder="ELIMINAR"></div>
    </div>
    <button class="btn btn-peligro" type="submit">Eliminar mi cuenta</button>
  </form>
</div>
<?php endif;
pie_admin();
