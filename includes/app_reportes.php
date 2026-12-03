<?php
$filtro = [
    'pagina' => 'reportes.php',
    'columnaFecha' => 'i.fecha_reporte',
    'columnasBusqueda' => ['i.folio', 't.nombre', 'i.descripcion', 'v.folio', 'v.destino_direccion'],
    'ayudaBusqueda' => 'Folio, tipo de problema o lugar',
    'estados' => [
        '' => ['Todos los estados', ''],
        'ABIERTO' => ['Abiertos', "i.estado = 'ABIERTO'"],
        'EN_ATENCION' => ['En atención', "i.estado = 'EN_ATENCION'"],
        'CERRADO' => ['Cerrados (con respuesta)', "i.estado = 'CERRADO'"],
    ],
    'periodoInicial' => 'todo',
];
require __DIR__ . '/app_filtros.php';

$desdeSql = " FROM incidentes i
              JOIN tipos_incidente t ON t.id_tipo_incidente = i.id_tipo_incidente
              JOIN viajes v ON v.id_viaje = i.id_viaje
              WHERE i.id_reportante = ?";
$tiposLista = "i" . $tiposFiltro;
$valoresLista = array_merge([$_SESSION['usuario_id']], $valoresFiltro);

$totalLista = (int) consultar_uno($conexion, "SELECT COUNT(*) AS n" . $desdeSql . $sqlFiltro, $tiposLista, $valoresLista)['n'];
$totalPaginas = max(1, (int) ceil($totalLista / $porPagina));
$pagina = min($pagina, $totalPaginas);
$inicioLista = ($pagina - 1) * $porPagina;

$reportes = consultar($conexion, "SELECT i.folio, i.estado, i.descripcion, i.resolucion, i.fecha_reporte, i.fecha_atencion, i.fecha_cierre,
                                         t.nombre AS tipo, v.folio AS folio_viaje, v.destino_direccion, v.fecha_solicitud"
                                  . $desdeSql . $sqlFiltro . "
                                  ORDER BY " . $ordenSql . "
                                  LIMIT " . $porPagina . " OFFSET " . $inicioLista, $tiposLista, $valoresLista);

$resumen = consultar_uno($conexion, "SELECT COUNT(*) AS total, SUM(i.estado = 'ABIERTO') AS abiertos,
                                            SUM(i.estado = 'EN_ATENCION') AS en_atencion, SUM(i.estado = 'CERRADO') AS cerrados"
                                     . $desdeSql . $sqlPeriodo, "i" . $tiposPeriodo, array_merge([$_SESSION['usuario_id']], $valoresPeriodo));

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
        <div class="dato-etiqueta">Con respuesta</div>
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
        <article class="tarjeta mb-3" id="<?= e($r['folio']) ?>">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                <div>
                    <h2 class="t-title-m mb-0"><?= e($r['tipo']) ?></h2>
                    <div class="meta">Folio <?= e($r['folio']) ?> · reportado el <?= fecha_hora($r['fecha_reporte']) ?></div>
                </div>
                <?= etiqueta($r['estado']) ?>
            </div>

            <?php if ($r['descripcion']): ?>
                <p class="t-body-m texto-secundario mb-3">«<?= e($r['descripcion']) ?>»</p>
            <?php endif; ?>

            <?php if ($r['resolucion']): ?>
                <div class="aviso aviso-exito mb-3">
                    <?= icono('check_circle') ?>
                    <div><strong>Respuesta de la central<?= $r['fecha_cierre'] ? ' (' . fecha_corta($r['fecha_cierre']) . ')' : '' ?>:</strong> <?= e($r['resolucion']) ?></div>
                </div>
            <?php elseif ($r['estado'] === 'EN_ATENCION'): ?>
                <div class="aviso aviso-info mb-3">
                    <?= icono('schedule') ?>
                    <div>La central ya lo está atendiendo<?= $r['fecha_atencion'] ? ' desde el ' . fecha_corta($r['fecha_atencion']) : '' ?>. Te responderemos aquí.</div>
                </div>
            <?php else: ?>
                <div class="aviso aviso-info mb-3">
                    <?= icono('schedule') ?>
                    <div>La central todavía no lo revisa. Te responderemos aquí.</div>
                </div>
            <?php endif; ?>

            <a href="detalle.php?folio=<?= urlencode($r['folio_viaje']) ?>" class="t-body-m">
                Viaje del <?= fecha_corta($r['fecha_solicitud']) ?> a <?= e(explode(',', $r['destino_direccion'])[0]) ?>
            </a>
        </article>
    <?php endforeach; ?>
    <?php mostrar_paginacion($filtro, $pagina, $totalPaginas, $totalLista, 'reportes'); ?>
<?php endif; ?>

<?php require __DIR__ . '/app_abajo.php'; ?>
