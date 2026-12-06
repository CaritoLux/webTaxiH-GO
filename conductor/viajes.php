<?php

session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
requerir_rol(['CONDUCTOR']);

$idConductor = $_SESSION['usuario_id'];

// Configura los filtros; app_filtros.php prepara $sqlPeriodo, $sqlFiltro y la página
$filtro = [
    'pagina' => 'viajes.php',
    'columnaFecha' => 'v.fecha_solicitud',
    'columnasBusqueda' => ['v.folio', 'v.origen_direccion', 'v.destino_direccion',
        "(SELECT CONCAT(nombre, ' ', apellido_paterno) FROM usuarios WHERE id_usuario = v.id_pasajero)"],
    'ayudaBusqueda' => 'Folio, lugar o nombre del pasajero',
    'estados' => [
        '' => ['Todos los estados', ''],
        'FINALIZADO' => ['Finalizados', "v.estado = 'FINALIZADO'"],
        'CANCELADO' => ['Cancelados', "v.estado = 'CANCELADO'"],
        'ACTIVO' => ['En marcha', "v.estado IN ('BUSCANDO', 'ASIGNADO', 'EN_ORIGEN', 'EN_CURSO')"],
        'SIN_CONDUCTOR' => ['Sin conductor', "v.estado = 'SIN_CONDUCTOR'"],
    ],
];
require __DIR__ . '/../includes/app_filtros.php';

$tipos = "i" . $tiposPeriodo;
$valores = array_merge([$idConductor], $valoresPeriodo);

// Cada viaje con el pasajero y las estrellas que el pasajero le dio
$tiposLista = "i" . $tiposFiltro;
$valoresLista = array_merge([$_SESSION['usuario_id']], $valoresFiltro);
$totalLista = (int) consultar_uno($conexion, "SELECT COUNT(*) AS n FROM viajes v
                                              WHERE v.id_conductor = ?" . $sqlFiltro, $tiposLista, $valoresLista)['n'];
$totalPaginas = max(1, (int) ceil($totalLista / $porPagina));
$pagina = min($pagina, $totalPaginas);
$inicioLista = ($pagina - 1) * $porPagina;

$viajes = consultar($conexion, "SELECT v.folio, v.origen_direccion, v.destino_direccion, v.tarifa_estimada, v.estado,
                                       v.fecha_solicitud, v.distancia_m, v.duracion_s, v.cancelado_por,
                                       u.nombre, u.apellido_paterno, c.estrellas, c.comentario
                                FROM viajes v
                                JOIN usuarios u ON u.id_usuario = v.id_pasajero
                                LEFT JOIN calificaciones c ON c.id_viaje = v.id_viaje AND c.id_autor = v.id_pasajero
                                WHERE v.id_conductor = ?" . $sqlFiltro . "
                                ORDER BY " . $ordenSql . "
                                LIMIT " . $porPagina . " OFFSET " . $inicioLista, $tiposLista, $valoresLista);

// Resumen del mismo periodo (SUM de una condición cuenta cuántas filas la cumplen)
$resumen = consultar_uno($conexion, "SELECT COUNT(*) AS total,
                                            SUM(v.estado = 'FINALIZADO') AS finalizados,
                                            SUM(v.estado = 'CANCELADO') AS cancelados,
                                            SUM(v.estado = 'CANCELADO' AND v.cancelado_por = 'CONDUCTOR') AS cancelados_por_mi,
                                            SUM(v.estado = 'CANCELADO' AND v.cancelado_por = 'PASAJERO') AS cancelados_por_pasajero,
                                            SUM(CASE WHEN v.estado = 'FINALIZADO' THEN v.tarifa_estimada ELSE 0 END) AS ganado,
                                            SUM(CASE WHEN v.estado = 'FINALIZADO' THEN v.distancia_m ELSE 0 END) AS metros,
                                            AVG(c.estrellas) AS promedio, COUNT(c.id_calificacion) AS calificaciones
                                     FROM viajes v
                                     LEFT JOIN calificaciones c ON c.id_viaje = v.id_viaje AND c.id_autor = v.id_pasajero
                                     WHERE v.id_conductor = ?" . $sqlPeriodo, $tipos, $valores);

$tituloPagina = 'Mis viajes';
$paginaActiva = 'viajes';
require __DIR__ . '/../includes/app_arriba.php';
?>

<h1 class="t-headline-s mb-2">Mis viajes</h1>
<p class="texto-secundario mb-4">Los viajes que has hecho desde la app. Toca uno para ver todos sus datos.</p>


<section class="row g-3 mb-4" aria-label="Resumen de tus viajes <?= e($textoPeriodo) ?>">
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Viajes realizados <?= e($textoPeriodo) ?></div>
            <div class="dato-grande"><?= (int) $resumen['finalizados'] ?></div>
            <div class="meta"><?= kilometros($resumen['metros'] ?? 0) ?> recorridos</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Cancelados</div>
            <div class="dato-grande"><?= (int) $resumen['cancelados'] ?></div>
            <?php if ($resumen['cancelados'] > 0): ?>
                <div class="meta"><?= (int) $resumen['cancelados_por_mi'] ?> por ti · <?= (int) $resumen['cancelados_por_pasajero'] ?> por el pasajero</div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Ganado</div>
            <div class="dato-grande"><?= dinero($resumen['ganado'] ?? 0) ?></div>
            <div class="meta">Tarifa de los viajes finalizados</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Calificación</div>
            <?php if ($resumen['calificaciones'] > 0): ?>
                <div class="dato-grande"><?= number_format($resumen['promedio'], 1) ?> <?= icono('star', 'estrella-llena') ?></div>
                <div class="meta">De <?= (int) $resumen['calificaciones'] ?> calificaciones</div>
            <?php else: ?>
                <div class="dato-grande">—</div>
                <div class="meta">Sin calificaciones</div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php mostrar_filtros($filtro, $periodos, $ordenes, $periodo, $desde, $hasta, $busqueda, $estadoFiltro, $orden); ?>

<?php if ($viajes && $hayBusqueda): ?>
    <p class="t-body-m texto-secundario mb-2"><?= $totalLista ?> viaje<?= $totalLista === 1 ? '' : 's' ?> encontrado<?= $totalLista === 1 ? '' : 's' ?> <?= e($textoPeriodo) ?></p>
<?php endif; ?>

<?php if (!$viajes && $hayBusqueda): ?>
    <div class="vacio tarjeta">
        <?= icono('search') ?>
        <p class="t-title-m mb-1">No encontramos viajes con esa búsqueda</p>
        <p class="mb-3">Revisa lo que escribiste o busca en «Todo».</p>
        <a href="<?= e(url_filtros($filtro, ['periodo' => 'todo', 'desde' => null, 'hasta' => null, 'pagina' => null])) ?>" class="btn btn-contorno">Buscar en todos mis viajes</a>
    </div>
<?php elseif (!$viajes): ?>
    <div class="vacio tarjeta">
        <?= icono('history') ?>
        <p class="t-title-m mb-1">No tienes viajes <?= e($textoPeriodo) ?></p>
        <p class="mb-0">Cuando aceptes un viaje en la app aparecerá aquí.</p>
    </div>
<?php else: ?>
    <ul class="lista tarjeta p-0">
        <?php foreach ($viajes as $v): ?>
            <li>
                <a class="lista-fila" href="detalle.php?folio=<?= urlencode($v['folio']) ?>">
                    <?= icono('local_taxi') ?>
                    <div class="lista-texto">
                        <div class="lista-titulo"><?= e(lugar_corto($v['origen_direccion'])) ?> → <?= e(lugar_corto($v['destino_direccion'])) ?></div>
                        <div class="lista-detalle">
                            <?= fecha_hora($v['fecha_solicitud']) ?> · <?= e($v['nombre'] . ' ' . $v['apellido_paterno']) ?>
                        </div>
                        <div class="lista-detalle">
                            <?= kilometros($v['distancia_m']) ?> · <?= max(1, round($v['duracion_s'] / 60)) ?> min
                            <?php if ($v['estrellas']): ?> · <?= (int) $v['estrellas'] ?> <?= icono('star', 'estrella-llena') ?><?php endif; ?>
                        </div>
                        <?php if ($v['comentario']): ?>
                            <div class="lista-detalle">«<?= e(mb_strimwidth($v['comentario'], 0, 90, '…')) ?>»</div>
                        <?php endif; ?>
                    </div>
                    <div class="text-end">
                        <div class="t-body-l"><?= dinero($v['tarifa_estimada']) ?></div>
                        <?= etiqueta($v['estado']) ?>
                    </div>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
      <?php mostrar_paginacion($filtro, $pagina, $totalPaginas, $totalLista, 'viajes'); ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/app_abajo.php'; ?>
