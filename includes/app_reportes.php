<?php
// Mis reportes (pasajero y conductor): sus reportes y, si es pasajero, los objetos
// de sus viajes que la central encontró. Aquí confirma la solución cuando la central lo habilita.
require_once __DIR__ . '/incidentes.php';
atender_confirmacion_reporte($conexion, 'reportes.php');

$filtro = [
    'pagina' => 'reportes.php',
    'columnaFecha' => 'i.fecha_reporte',
    'columnasBusqueda' => ['i.folio', 't.nombre', 'i.descripcion', 'v.folio', 'v.destino_direccion'],
    'ayudaBusqueda' => 'Folio, tipo de problema o lugar',
    'estados' => [
        '' => ['Todos los estados', ''],
        'ABIERTO' => ['Abiertos', "i.estado = 'ABIERTO'"],
        'EN_ATENCION' => ['En atención', "i.estado = 'EN_ATENCION'"],
        'POR_CONFIRMAR' => ['Por confirmar', "i.estado = 'POR_CONFIRMAR'"],
        'CERRADO' => ['Cerrados (con respuesta)', "i.estado = 'CERRADO'"],
    ],
    'periodoInicial' => 'todo',
];
require __DIR__ . '/app_filtros.php';

$desdeSql = DESDE_REPORTES_VISIBLES;
$idsUsuario = [$_SESSION['usuario_id'], $_SESSION['usuario_id']];
$tiposLista = "ii" . $tiposFiltro;
$valoresLista = array_merge($idsUsuario, $valoresFiltro);

$totalLista = (int) consultar_uno($conexion, "SELECT COUNT(*) AS n" . $desdeSql . $sqlFiltro, $tiposLista, $valoresLista)['n'];
$totalPaginas = max(1, (int) ceil($totalLista / $porPagina));
$pagina = min($pagina, $totalPaginas);
$inicioLista = ($pagina - 1) * $porPagina;

$reportes = consultar($conexion, "SELECT " . COLUMNAS_REPORTE
                                  . $desdeSql . $sqlFiltro . "
                                  ORDER BY " . $ordenSql . "
                                  LIMIT " . $porPagina . " OFFSET " . $inicioLista, $tiposLista, $valoresLista);

$resumen = consultar_uno($conexion, "SELECT COUNT(*) AS total, SUM(i.estado = 'ABIERTO') AS abiertos,
                                            SUM(i.estado IN ('EN_ATENCION', 'POR_CONFIRMAR')) AS en_atencion, SUM(i.estado = 'CERRADO') AS cerrados"
                                     . $desdeSql . $sqlPeriodo, "ii" . $tiposPeriodo, array_merge($idsUsuario, $valoresPeriodo));

// Al abrir «Mis reportes» los avisos de la central quedan como leídos (también en la app)
ejecutar($conexion, "UPDATE avisos SET leido = 1 WHERE id_usuario = ? AND leido = 0", "i", [$_SESSION['usuario_id']]);

$tituloPagina = 'Mis reportes';
$paginaActiva = 'reportes';
require __DIR__ . '/app_arriba.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
    <div>
        <h1 class="t-headline-s mb-1">Mis reportes</h1>
        <p class="texto-secundario mb-0">Aquí levantas un reporte de un viaje y ves qué te respondió la central.</p>
    </div>
    <a href="reportar.php" class="btn btn-principal"><?= icono('report') ?> Nuevo reporte</a>
</div>

<section class="row g-3 mb-4" aria-label="Resumen de tus reportes <?= e($textoPeriodo) ?>">
    <div class="col-6 col-md-3"><div class="tarjeta h-100">
        <div class="dato-etiqueta">Reportes <?= e($textoPeriodo) ?></div>
        <div class="dato-grande"><?= (int) $resumen['total'] ?></div>
    </div></div>
    <div class="col-6 col-md-3"><div class="tarjeta h-100">
        <div class="dato-etiqueta">Abiertos</div>
        <div class="dato-grande"><?= (int) $resumen['abiertos'] ?></div>
    </div></div>
    <div class="col-6 col-md-3"><div class="tarjeta h-100">
        <div class="dato-etiqueta">En atención</div>
        <div class="dato-grande"><?= (int) $resumen['en_atencion'] ?></div>
    </div></div>
    <div class="col-6 col-md-3"><div class="tarjeta h-100">
        <div class="dato-etiqueta">Resueltos</div>
        <div class="dato-grande"><?= (int) $resumen['cerrados'] ?></div>
    </div></div>
</section>

<?php mostrar_filtros($filtro, $periodos, $ordenes, $periodo, $desde, $hasta, $busqueda, $estadoFiltro, $orden); ?>

<?php if ($reportes && $hayBusqueda): ?>
    <p class="t-body-m texto-secundario mb-2"><?= $totalLista ?> reporte<?= $totalLista === 1 ? '' : 's' ?> encontrado<?= $totalLista === 1 ? '' : 's' ?> <?= e($textoPeriodo) ?></p>
<?php endif; ?>

<?php if (!$reportes && ($hayBusqueda || $periodo !== 'todo')): ?>
    <div class="vacio tarjeta">
        <?= icono('search') ?>
        <p class="t-title-m mb-1">No hay reportes con esos filtros</p>
        <p class="mb-3">Prueba con otras fechas o quita la búsqueda.</p>
        <a href="reportes.php" class="btn btn-contorno">Ver todos mis reportes</a>
    </div>
<?php elseif (!$reportes): ?>
    <div class="vacio tarjeta">
        <?= icono('report') ?>
        <p class="t-title-m mb-1">No has reportado ningún problema</p>
        <p class="mb-3">Si algo salió mal en un viaje, toca «Nuevo reporte» y cuéntale a la central qué pasó.</p>
        <a href="reportar.php" class="btn btn-contorno">Hacer un reporte</a>
    </div>
<?php else: ?>
    <?php foreach ($reportes as $r): ?>
        <?php mostrar_reporte($r, $_SESSION['usuario_id'], $_SESSION['rol']); ?>
    <?php endforeach; ?>
    <?php mostrar_paginacion($filtro, $pagina, $totalPaginas, $totalLista, 'reportes'); ?>
<?php endif; ?>

<?php require __DIR__ . '/app_abajo.php'; ?>
