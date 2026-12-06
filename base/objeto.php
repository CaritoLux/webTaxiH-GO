<?php
// BASE · Registrar un objeto que llegó a la base sin que nadie lo hubiera reportado
// (por ejemplo, el conductor lo entregó en persona). Se crea el incidente
// «Objeto olvidado» del viaje ya como encontrado y al pasajero le llega el aviso.
session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
require_once __DIR__ . '/../includes/incidentes.php';
requerir_rol(['BASE']);

$parametros = consultar_uno($conexion, "SELECT horario_objetos FROM parametros LIMIT 1");
$horarioBase = $parametros['horario_objetos'] ?? '';
$folioViaje = trim($_GET['folio'] ?? $_POST['folio'] ?? '');
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $descripcion = trim($_POST['descripcion'] ?? '');
    $horario = trim($_POST['horario_recoger'] ?? '');
    $mensaje = trim($_POST['mensaje_base'] ?? '');

    $viaje = $folioViaje !== '' ? consultar_uno($conexion, "SELECT id_viaje, id_pasajero, id_conductor FROM viajes WHERE folio = ?", "s", [$folioViaje]) : null;
    if (!$viaje) {
        $errores['folio'] = 'No encontramos un viaje con ese folio.';
    } elseif (!$viaje['id_conductor']) {
        $errores['folio'] = 'Ese viaje no tuvo conductor.';
    }
    if (mb_strlen($descripcion) < 10 || mb_strlen($descripcion) > 500) {
        $errores['descripcion'] = 'Describe el objeto (10 a 500 caracteres).';
    }
    if (mb_strlen($horario) < 5 || mb_strlen($horario) > 200) {
        $errores['horario_recoger'] = 'Escribe cuándo puede pasar a recogerlo (5 a 200 caracteres).';
    }
    if ($mensaje !== '' && mb_strlen($mensaje) > 500) {
        $errores['mensaje_base'] = 'El mensaje puede tener hasta 500 caracteres.';
    }
    $idTipo = id_tipo_objeto_olvidado($conexion);
    if (!$idTipo) {
        $errores['folio'] = 'No existe el tipo de incidente «Objeto olvidado».';
    }

    if (!$errores) {
        $folioIncidente = nuevo_folio($conexion, 'incidentes');
        $idBase = (int) $_SESSION['usuario_id'];
        ejecutar($conexion, "INSERT INTO incidentes (folio, id_viaje, id_reportante, id_tipo_incidente, descripcion, estado,
                                                     id_atiende, fecha_atencion, objeto_estado, horario_recoger, mensaje_base)
                             VALUES (?, ?, ?, ?, ?, 'EN_ATENCION', ?, NOW(), 'ENCONTRADO', ?, ?)",
            "siiisiss", [$folioIncidente, $viaje['id_viaje'], $idBase, $idTipo, $descripcion, $idBase, $horario, $mensaje !== '' ? $mensaje : null]);
        $idIncidente = (int) mysqli_insert_id($conexion);
        crear_aviso($conexion, (int) $viaje['id_pasajero'], 'Encontramos tu objeto',
            'Pasa a recogerlo a la base: ' . rtrim($horario, '.') . '.', $idIncidente, (int) $viaje['id_viaje']);
        avisar('Registramos el objeto con el folio ' . $folioIncidente . ' y le avisamos al pasajero.');
        header('Location: incidente.php?id=' . $idIncidente);
        exit;
    }
}

$tituloPagina = 'Registrar objeto encontrado';
$paginaActiva = 'incidentes';
require __DIR__ . '/../includes/panel_arriba.php';
?>

<nav class="migas"><a href="incidentes.php?filtro=objetos"><?= icono('arrow_back') ?> Incidentes</a></nav>
<h1 class="t-headline-s mb-1">Registrar objeto encontrado</h1>
<p class="texto-secundario mb-4">Úsalo cuando un objeto llega a la base y nadie lo ha reportado. Al pasajero del viaje le llega un aviso en la app
    con el horario para recogerlo. Si el pasajero ya lo reportó, mejor márcalo como encontrado en su incidente.</p>

<form method="POST" action="objeto.php" class="tarjeta js-validar" novalidate style="max-width: 640px;">
    <div class="mb-3">
        <label for="folio" class="form-label">Folio del viaje</label>
        <input type="text" id="folio" name="folio" required maxlength="30" value="<?= e($folioViaje) ?>"
               class="form-control <?= isset($errores['folio']) ? 'is-invalid' : '' ?>" data-error="Escribe el folio del viaje."
               placeholder="Por ejemplo: THG-20261203-00008">
        <div class="form-text">El folio aparece en el detalle del viaje del conductor.</div>
        <div class="invalid-feedback" id="error-folio"><?= e($errores['folio'] ?? '') ?></div>
    </div>

    <div class="mb-3">
        <label for="descripcion" class="form-label">¿Qué objeto es?</label>
        <textarea id="descripcion" name="descripcion" rows="3" required minlength="10" maxlength="500"
                  class="form-control <?= isset($errores['descripcion']) ? 'is-invalid' : '' ?>" data-error="Describe el objeto (10 a 500 caracteres)."
                  placeholder="Por ejemplo: mochila negra que el conductor encontró en el asiento trasero."><?= e($_POST['descripcion'] ?? '') ?></textarea>
        <div class="form-text">Solo lo ve la central. Al pasajero no le describas el objeto: que él lo describa al recogerlo.</div>
        <div class="invalid-feedback" id="error-descripcion"><?= e($errores['descripcion'] ?? '') ?></div>
    </div>

    <div class="mb-3">
        <label for="horario_recoger" class="form-label">Horario para recogerlo en la base</label>
        <input type="text" id="horario_recoger" name="horario_recoger" required minlength="5" maxlength="200"
               value="<?= e($_POST['horario_recoger'] ?? $horarioBase) ?>"
               class="form-control <?= isset($errores['horario_recoger']) ? 'is-invalid' : '' ?>" data-error="Escribe cuándo puede pasar a recogerlo (5 a 200 caracteres).">
        <div class="invalid-feedback" id="error-horario_recoger"><?= e($errores['horario_recoger'] ?? '') ?></div>
    </div>

    <div class="mb-4">
        <label for="mensaje_base" class="form-label">Mensaje para el pasajero <span class="texto-secundario fw-normal">(opcional)</span></label>
        <textarea id="mensaje_base" name="mensaje_base" rows="2" maxlength="500"
                  class="form-control <?= isset($errores['mensaje_base']) ? 'is-invalid' : '' ?>"
                  placeholder="Por ejemplo: trae una identificación para recogerlo."><?= e($_POST['mensaje_base'] ?? '') ?></textarea>
        <div class="invalid-feedback" id="error-mensaje_base"><?= e($errores['mensaje_base'] ?? '') ?></div>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <button type="submit" class="btn btn-principal btn-lg"><?= icono('inventory_2') ?> Registrar y avisar</button>
        <a href="incidentes.php?filtro=objetos" class="btn btn-texto btn-lg">Cancelar</a>
    </div>
</form>

<?php require __DIR__ . '/../includes/panel_abajo.php'; ?>
