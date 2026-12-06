<?php
require_once __DIR__ . '/incidentes.php';
$idUsuario = $_SESSION['usuario_id'];
$campoViaje = ($_SESSION['rol'] === 'CONDUCTOR') ? 'id_conductor' : 'id_pasajero';

$sqlReportables = "SELECT id_viaje, folio, estado, origen_direccion, destino_direccion, fecha_solicitud
                   FROM viajes
                   WHERE " . $campoViaje . " = ? AND id_conductor IS NOT NULL AND estado IN ('FINALIZADO', 'CANCELADO')";
$viajesReportables = consultar($conexion, $sqlReportables . " ORDER BY fecha_solicitud DESC LIMIT 50", "i", [$idUsuario]);

$folioElegido = $_GET['folio'] ?? $_POST['folio'] ?? '';
if ($folioElegido !== '' && !consultar_uno($conexion, $sqlReportables . " AND folio = ?", "is", [$idUsuario, $folioElegido])) {
    avisar('Solo puedes reportar viajes tuyos que ya terminaron y que tuvieron conductor.', 'error');
    header('Location: reportes.php');
    exit;
}

$tipos = consultar($conexion, "SELECT id_tipo_incidente, nombre FROM tipos_incidente WHERE activo = 1 AND es_emergencia = 0 ORDER BY id_tipo_incidente");
// «Encontré un objeto» llega con ?objeto=1 y deja elegido «Objeto olvidado»
$idTipoObjeto = id_tipo_objeto_olvidado($conexion);
$tipoElegido = (string) ($_POST['id_tipo_incidente'] ?? (!empty($_GET['objeto']) ? $idTipoObjeto : ''));
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idTipo = $_POST['id_tipo_incidente'] ?? '';
    $descripcion = trim($_POST['descripcion'] ?? '');
    $evidencia = null;

    $viaje = $folioElegido !== '' ? consultar_uno($conexion, $sqlReportables . " AND folio = ?", "is", [$idUsuario, $folioElegido]) : null;
    if (!$viaje) {
        $errores['folio'] = 'Elige el viaje del que quieres reportar.';
    }
    $tipoValido = is_numeric($idTipo) && consultar_uno($conexion, "SELECT 1 FROM tipos_incidente WHERE id_tipo_incidente = ? AND activo = 1 AND es_emergencia = 0", "i", [$idTipo]);
    if (!$tipoValido) {
        $errores['id_tipo_incidente'] = 'Elige qué pasó.';
    }
    if (mb_strlen($descripcion) < 10 || mb_strlen($descripcion) > 500) {
        $errores['descripcion'] = 'Cuéntanos qué pasó (10 a 500 caracteres).';
    }

    if (!$errores && isset($_FILES['evidencia']) && $_FILES['evidencia']['error'] !== UPLOAD_ERR_NO_FILE) {
        $subida = subir_archivo($_FILES['evidencia'], 'evidencias', 'evidencia', false, 5);
        if ($subida['error']) {
            $errores['evidencia'] = $subida['error'];
        } else {
            $evidencia = $subida['nombre'];
        }
    }

    if (!$errores) {
        $folioIncidente = nuevo_folio($conexion, 'incidentes');
        ejecutar($conexion, "INSERT INTO incidentes (folio, id_viaje, id_reportante, id_tipo_incidente, descripcion, archivo_evidencia)
                             VALUES (?, ?, ?, ?, ?, ?)",
            "siiiss", [$folioIncidente, $viaje['id_viaje'], $idUsuario, $idTipo, $descripcion, $evidencia]);
        if ((int) $idTipo === $idTipoObjeto) {
            // El objeto olvidado empieza «buscando» (así lo sigue la central y lo ve la app)
            ejecutar($conexion, "UPDATE incidentes SET objeto_estado = 'BUSCANDO' WHERE folio = ?", "s", [$folioIncidente]);
        }
        avisar('Enviamos tu reporte con el folio ' . $folioIncidente . '. '
            . ((int) $idTipo === $idTipoObjeto && $_SESSION['rol'] === 'CONDUCTOR'
                ? 'Lleva el objeto a la base; ahí lo revisarán y avisarán al pasajero.'
                : 'La respuesta de la central aparecerá aquí.'));
        header('Location: reportes.php');
        exit;
    }
}

$tituloPagina = 'Nuevo reporte';
$paginaActiva = 'reportes';
require __DIR__ . '/app_arriba.php';
?>

<nav class="migas"><a href="reportes.php"><?= icono('arrow_back') ?> Mis reportes</a></nav>
<h1 class="t-headline-s mb-1">Nuevo reporte</h1>
<p class="texto-secundario mb-4">Cuéntale a la central qué pasó en un viaje. Te responderá en «Mis reportes».
    Si estás en peligro, usa el botón de emergencia de la app o llama al 911.</p>

<?php if (!$viajesReportables): ?>
    <div class="vacio tarjeta">
        <?= icono('report') ?>
        <p class="t-title-m mb-1">Todavía no tienes viajes para reportar</p>
        <p class="mb-3">Solo se pueden reportar viajes que ya terminaron o se cancelaron y que tuvieron conductor.</p>
        <a href="viajes.php" class="btn btn-contorno">Ir a mis viajes</a>
    </div>
<?php else: ?>
    <form method="POST" action="reportar.php" enctype="multipart/form-data" class="tarjeta js-validar" novalidate style="max-width: 640px;">
        <div class="mb-3">
            <label for="folio" class="form-label">¿De qué viaje?</label>
            <select id="folio" name="folio" class="form-select <?= isset($errores['folio']) ? 'is-invalid' : '' ?>" required data-error="Elige el viaje del que quieres reportar.">
                <option value="">Elige un viaje</option>
                <?php foreach ($viajesReportables as $v): ?>
                    <option value="<?= e($v['folio']) ?>" <?= $folioElegido === $v['folio'] ? 'selected' : '' ?>>
                        <?= fecha_hora($v['fecha_solicitud']) ?> · <?= e(explode(',', $v['origen_direccion'])[0]) ?> → <?= e(explode(',', $v['destino_direccion'])[0]) ?><?= $v['estado'] === 'CANCELADO' ? ' (cancelado)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <div class="form-text">Aparecen tus últimos 50 viajes terminados o cancelados.</div>
            <div class="invalid-feedback" id="error-folio"><?= e($errores['folio'] ?? '') ?></div>
        </div>

        <div class="mb-3">
            <label for="id_tipo_incidente" class="form-label">¿Qué pasó?</label>
            <select id="id_tipo_incidente" name="id_tipo_incidente" class="form-select <?= isset($errores['id_tipo_incidente']) ? 'is-invalid' : '' ?>" required data-error="Elige qué pasó.">
                <option value="">Elige una opción</option>
                <?php foreach ($tipos as $t): ?>
                    <option value="<?= $t['id_tipo_incidente'] ?>" <?= $tipoElegido === (string) $t['id_tipo_incidente'] ? 'selected' : '' ?>><?= e($t['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="invalid-feedback" id="error-id_tipo_incidente"><?= e($errores['id_tipo_incidente'] ?? '') ?></div>
        </div>

        <div class="mb-3">
            <label for="descripcion" class="form-label">Cuéntanos qué pasó</label>
            <textarea id="descripcion" name="descripcion" rows="4" class="form-control <?= isset($errores['descripcion']) ? 'is-invalid' : '' ?>"
                      required minlength="10" maxlength="500" data-error="Cuéntanos qué pasó (10 a 500 caracteres)."><?= e($_POST['descripcion'] ?? '') ?></textarea>
            <div class="form-text">Entre más detalles nos des, más rápido lo resolvemos.</div>
            <div class="invalid-feedback" id="error-descripcion"><?= e($errores['descripcion'] ?? '') ?></div>
        </div>

        <div class="mb-4">
            <label for="evidencia" class="form-label">Foto <span class="texto-secundario fw-normal">(opcional)</span></label>
            <input type="file" id="evidencia" name="evidencia" class="form-control <?= isset($errores['evidencia']) ? 'is-invalid' : '' ?>" accept="image/jpeg,image/png,image/webp">
            <div class="form-text">JPG, PNG o WEBP de hasta 5 MB. Por ejemplo, el ticket o el objeto olvidado.</div>
            <div class="invalid-feedback" id="error-evidencia"><?= e($errores['evidencia'] ?? '') ?></div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-principal btn-lg">Enviar reporte</button>
            <a href="reportes.php" class="btn btn-texto btn-lg">Cancelar</a>
        </div>
    </form>
<?php endif; ?>

<?php require __DIR__ . '/app_abajo.php'; ?>
