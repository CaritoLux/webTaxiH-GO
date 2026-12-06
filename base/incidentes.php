<?php
// BASE · Incidentes y alertas de emergencia (las de prioridad alta van primero)
session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
require_once __DIR__ . '/../includes/incidentes.php';
requerir_rol(['BASE']);

$filtros = [
    'pendientes'  => 'Por atender',
    'emergencias' => 'Emergencias',
    'objetos'     => 'Objetos olvidados',
    'cerrados'    => 'Cerrados',
    'todos'       => 'Todos',
];
$filtro = array_key_exists($_GET['filtro'] ?? '', $filtros) ? $_GET['filtro'] : 'pendientes';

$fechaValida = fn($f) => (($d = DateTime::createFromFormat('Y-m-d', $f)) && $d->format('Y-m-d') === $f) ? $f : '';
$desde = $fechaValida($_GET['desde'] ?? '');
$hasta = $fechaValida($_GET['hasta'] ?? '');
if ($desde && $hasta && $desde > $hasta) {
    [$desde, $hasta] = [$hasta, $desde];
}
$extraFechas = ($desde ? '&desde=' . $desde : '') . ($hasta ? '&hasta=' . $hasta : '');

$sql = "SELECT i.id_incidente, i.folio, i.estado, i.objeto_estado, i.fecha_reporte, t.nombre AS tipo, t.prioridad, t.es_emergencia,
               u.nombre, u.apellido_paterno, u.rol, v.folio AS folio_viaje
        FROM incidentes i
        JOIN tipos_incidente t ON t.id_tipo_incidente = i.id_tipo_incidente
        JOIN usuarios u ON u.id_usuario = i.id_reportante
        JOIN viajes v ON v.id_viaje = i.id_viaje";

$condiciones = [];
$tipos = '';
$valores = [];
if ($filtro === 'pendientes') {
    $condiciones[] = "i.estado <> 'CERRADO'";
} elseif ($filtro === 'emergencias') {
    $condiciones[] = "t.es_emergencia = 1";
} elseif ($filtro === 'objetos') {
    $condiciones[] = "LOWER(t.nombre) = 'objeto olvidado'";
} elseif ($filtro === 'cerrados') {
    $condiciones[] = "i.estado = 'CERRADO'";
}
if ($desde !== '') {
    $condiciones[] = "DATE(i.fecha_reporte) >= ?";
    $tipos .= 's';
    $valores[] = $desde;
}
if ($hasta !== '') {
    $condiciones[] = "DATE(i.fecha_reporte) <= ?";
    $tipos .= 's';
    $valores[] = $hasta;
}
if ($condiciones) {
    $sql .= " WHERE " . implode(' AND ', $condiciones);
}
$sql .= " ORDER BY i.estado = 'CERRADO', t.prioridad = 'ALTA' DESC, i.fecha_reporte DESC";
$incidentes = consultar($conexion, $sql, $tipos, $valores);

$tituloPagina = 'Incidentes';
$paginaActiva = 'incidentes';
require __DIR__ . '/../includes/panel_arriba.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="t-headline-s mb-1">Incidentes y alertas</h1>
        <p class="texto-secundario mb-0">Reportes de pasajeros y conductores sobre un viaje. Las emergencias y la prioridad alta aparecen primero.</p>
    </div>
    <a href="objeto.php" class="btn btn-contorno"><?= icono('inventory_2') ?> Registrar objeto encontrado</a>
</div>

<div class="d-flex flex-wrap gap-3 justify-content-between align-items-end mb-4">
    <nav class="chips" aria-label="Filtrar incidentes">
        <?php foreach ($filtros as $valor => $texto): ?>
            <a href="incidentes.php?filtro=<?= $valor ?><?= $extraFechas ?>" class="chip <?= $filtro === $valor ? 'chip-activo' : '' ?>" <?= $filtro === $valor ? 'aria-current="true"' : '' ?>>
                <?= $filtro === $valor ? icono('check') : '' ?> <?= $texto ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <!-- Filtro por fecha del reporte -->
    <form method="GET" action="incidentes.php" class="d-flex flex-wrap align-items-end gap-2">
        <input type="hidden" name="filtro" value="<?= e($filtro) ?>">
        <div>
            <label for="desde" class="form-label mb-0 t-body-m">Desde</label>
            <input type="date" id="desde" name="desde" value="<?= e($desde) ?>" class="form-control form-control-sm">
        </div>
        <div>
            <label for="hasta" class="form-label mb-0 t-body-m">Hasta</label>
            <input type="date" id="hasta" name="hasta" value="<?= e($hasta) ?>" class="form-control form-control-sm">
        </div>
        <button type="submit" class="btn btn-contorno btn-sm">Filtrar</button>
        <?php if ($desde || $hasta): ?>
            <a href="incidentes.php?filtro=<?= e($filtro) ?>" class="btn btn-texto btn-sm">Limpiar</a>
        <?php endif; ?>
    </form>
</div>

<?php if (!$incidentes): ?>
    <div class="vacio tarjeta"><?= icono('check_circle') ?><p class="mb-0">No hay incidentes en «<?= e($filtros[$filtro]) ?>».</p></div>
<?php else: ?>
    <div class="tabla-contenedor">
        <div class="table-responsive">
            <table class="table tabla">
                <thead>
                    <tr><th>Tipo</th><th>Folio</th><th>Reportó</th><th>Viaje</th><th>Fecha</th><th>Estado</th><th><span class="visually-hidden">Acción</span></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($incidentes as $i): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?= icono($i['es_emergencia'] ? 'sos' : 'report', $i['prioridad'] === 'ALTA' ? '' : 'texto-secundario') ?>
                                    <span><?= e($i['tipo']) ?></span>
                                </div>
                                <?php if ($i['prioridad'] === 'ALTA'): ?><span class="estado estado-error mt-1">Prioridad alta</span><?php endif; ?>
                            </td>
                            <td><?= e($i['folio']) ?></td>
                            <td><?= e($i['nombre'] . ' ' . $i['apellido_paterno']) ?><div class="meta"><?= nombre_rol($i['rol']) ?></div></td>
                            <td><?= e($i['folio_viaje']) ?></td>
                            <td><?= fecha_hora($i['fecha_reporte']) ?></td>
                            <td><?= etiqueta($i['estado']) ?><?php if ($i['objeto_estado']): ?><div class="mt-1"><?= etiqueta_objeto($i['objeto_estado']) ?></div><?php endif; ?></td>
                            <td class="text-end"><a href="incidente.php?id=<?= $i['id_incidente'] ?>" class="btn btn-texto btn-sm">
                                <?= $i['estado'] === 'CERRADO' ? 'Ver' : 'Atender' ?><span class="visually-hidden"> <?= e($i['folio']) ?></span></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/panel_abajo.php'; ?>
