<?php
// PASAJERO · Mis viajes (historial con filtros, buscador y páginas)
session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
requerir_rol(['PASAJERO']);

$idPasajero = $_SESSION['usuario_id'];

// Configura los filtros; app_filtros.php prepara $sqlPeriodo, $sqlFiltro y la página
$filtro = [
    'pagina' => 'viajes.php',
    'columnaFecha' => 'v.fecha_solicitud',
    'columnasBusqueda' => ['v.folio', 'v.origen_direccion', 'v.destino_direccion',
        "(SELECT CONCAT(nombre, ' ', apellido_paterno) FROM usuarios WHERE id_usuario = v.id_conductor)"],
    'ayudaBusqueda' => 'Folio, lugar o nombre del conductor',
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
$valores = array_merge([$idPasajero], $valoresPeriodo);

$tiposLista = "i" . $tiposFiltro;
$valoresLista = array_merge([$_SESSION['usuario_id']], $valoresFiltro);
$totalLista = (int) consultar_uno($conexion, "SELECT COUNT(*) AS n FROM viajes v
                                              WHERE v.id_pasajero = ?" . $sqlFiltro, $tiposLista, $valoresLista)['n'];
$totalPaginas = max(1, (int) ceil($totalLista / $porPagina));
$pagina = min($pagina, $totalPaginas);
$inicioLista = ($pagina - 1) * $porPagina;

// Con las estrellas y el comentario que dejó al calificar (si dejó)
$viajes = consultar($conexion, "SELECT v.folio, v.origen_direccion, v.destino_direccion, v.tarifa_estimada, v.estado, v.fecha_solicitud,
                                       c.estrellas, c.comentario
                                FROM viajes v
                                LEFT JOIN calificaciones c ON c.id_viaje = v.id_viaje AND c.id_autor = v.id_pasajero
                                WHERE v.id_pasajero = ?" . $sqlFiltro . "
                                ORDER BY " . $ordenSql . "
                                LIMIT " . $porPagina . " OFFSET " . $inicioLista, $tiposLista, $valoresLista);

// Resumen del mismo periodo (SUM de una condición cuenta cuántas filas la cumplen)
$resumen = consultar_uno($conexion, "SELECT COUNT(*) AS total,
                                            SUM(v.estado = 'FINALIZADO') AS finalizados,
                                            SUM(v.estado = 'CANCELADO') AS cancelados,
                                            SUM(v.estado = 'CANCELADO' AND v.cancelado_por = 'PASAJERO') AS cancelados_por_mi,
                                            SUM(v.estado = 'CANCELADO' AND v.cancelado_por = 'CONDUCTOR') AS cancelados_por_conductor,
                                            SUM(CASE WHEN v.estado = 'FINALIZADO' THEN v.tarifa_estimada ELSE 0 END) AS gastado
                                     FROM viajes v
                                     WHERE v.id_pasajero = ?" . $sqlPeriodo, $tipos, $valores);

$tituloPagina = 'Mis viajes';
$paginaActiva = 'viajes';
require __DIR__ . '/../includes/app_arriba.php';
?>

<h1 class="t-headline-s mb-4">Mis viajes</h1>

<section class="row g-3 mb-4" aria-label="Resumen de tus viajes <?= e($textoPeriodo) ?>">
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Viajes <?= e($textoPeriodo) ?></div>
            <div class="dato-grande"><?= (int) $resumen['total'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Finalizados</div>
            <div class="dato-grande"><?= (int) $resumen['finalizados'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Cancelados</div>
            <div class="dato-grande"><?= (int) $resumen['cancelados'] ?></div>
            <?php if ($resumen['cancelados'] > 0): ?>
                <div class="meta"><?= (int) $resumen['cancelados_por_mi'] ?> por ti · <?= (int) $resumen['cancelados_por_conductor'] ?> por el conductor</div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Gastado</div>
            <div class="dato-grande"><?= dinero($resumen['gastado'] ?? 0) ?></div>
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
        <p class="mb-0">Cuando pidas un taxi desde la app aparecerá aquí.</p>
    </div>
<?php else: ?>
    <ul class="lista tarjeta p-0">
        <?php foreach ($viajes as $v): ?>
            <li>
                <a class="lista-fila" href="detalle.php?folio=<?= urlencode($v['folio']) ?>">
                    <?= icono('local_taxi') ?>
                    <div class="lista-texto">
                        <div class="lista-titulo"><?= e(lugar_corto($v['origen_direccion'])) ?> → <?= e(lugar_corto($v['destino_direccion'])) ?></div>
                        <div class="lista-detalle"><?= fecha_hora($v['fecha_solicitud']) ?></div>
                        <?php if ($v['estrellas']): ?>
                            <div class="lista-detalle">Calificaste <?= (int) $v['estrellas'] ?> <?= icono('star', 'estrella-llena') ?><?php if ($v['comentario']): ?> · «<?= e(mb_strimwidth($v['comentario'], 0, 90, '…')) ?>»<?php endif; ?></div>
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
