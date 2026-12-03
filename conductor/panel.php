<?php
// =====================================================================
//  CONDUCTOR · Mis solicitudes
//  Las solicitudes de viaje que la base le mandó al conductor, con su
//  estado (aceptada, rechazada, no respondida), filtros por fecha,
//  buscador y páginas. Los documentos están en documentos.php.
// =====================================================================
session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
requerir_rol(['CONDUCTOR']);

$idConductor = $_SESSION['usuario_id'];
$conductor = consultar_uno($conexion, "SELECT estado_revision FROM conductores WHERE id_usuario = ?", "i", [$idConductor]);
$aprobado = $conductor && $conductor['estado_revision'] === 'APROBADO';
$filtro = [
    'pagina' => 'panel.php',
    'columnaFecha' => 'o.fecha_envio',
    'columnasBusqueda' => ['v.folio', 'v.origen_direccion', 'v.destino_direccion', "CONCAT(u.nombre, ' ', u.apellido_paterno)"],
    'ayudaBusqueda' => 'Folio, lugar o nombre del pasajero',
    'estados' => [
        '' => ['Todos los estados', ''],
        'ACEPTADA' => ['Aceptadas', "o.estado = 'ACEPTADA'"],
        'RECHAZADA' => ['Rechazadas', "o.estado = 'RECHAZADA'"],
        'VENCIDA' => ['No respondidas (vencidas)', "o.estado = 'VENCIDA'"],
        'ANULADA' => ['Anuladas', "o.estado = 'ANULADA'"],
        'ENVIADA' => ['Esperando respuesta', "o.estado = 'ENVIADA'"],
    ],
];
require __DIR__ . '/../includes/app_filtros.php';

// Solicitudes (ofertas de viaje) que recibió este conductor
$desdeSql = " FROM ofertas o
              JOIN viajes v ON v.id_viaje = o.id_viaje
              JOIN usuarios u ON u.id_usuario = v.id_pasajero
              WHERE o.id_conductor = ?";
$tiposLista = "i" . $tiposFiltro;
$valoresLista = array_merge([$idConductor], $valoresFiltro);

$totalLista = (int) consultar_uno($conexion, "SELECT COUNT(*) AS n" . $desdeSql . $sqlFiltro, $tiposLista, $valoresLista)['n'];
$totalPaginas = max(1, (int) ceil($totalLista / $porPagina));
$pagina = min($pagina, $totalPaginas);
$inicioLista = ($pagina - 1) * $porPagina;

$solicitudes = consultar($conexion, "SELECT o.estado, o.distancia_m, o.fecha_envio, o.fecha_respuesta,
                                            v.folio, v.origen_direccion, v.destino_direccion, v.tarifa_estimada,
                                            u.nombre, u.apellido_paterno"
                                     . $desdeSql . $sqlFiltro . "
                                     ORDER BY " . $ordenSql . "
                                     LIMIT " . $porPagina . " OFFSET " . $inicioLista, $tiposLista, $valoresLista);

$resumen = consultar_uno($conexion, "SELECT COUNT(*) AS total, SUM(o.estado = 'ACEPTADA') AS aceptadas,
                                            SUM(o.estado = 'RECHAZADA') AS rechazadas, SUM(o.estado = 'VENCIDA') AS vencidas"
                                     . $desdeSql . $sqlPeriodo, "i" . $tiposPeriodo, array_merge([$idConductor], $valoresPeriodo));
$porcentaje = $resumen['total'] > 0 ? round($resumen['aceptadas'] * 100 / $resumen['total']) : 0;

function etiqueta_solicitud($estado)
{
    $estados = [
        'ENVIADA' => ['Esperando respuesta', 'activo'],
        'ACEPTADA' => ['Aceptada', 'exito'],
        'RECHAZADA' => ['Rechazada', 'error'],
        'VENCIDA' => ['No respondida', 'neutro'],
        'ANULADA' => ['Anulada', 'neutro'],
    ];
    $datos = $estados[$estado] ?? [$estado, 'neutro'];
    return '<span class="estado estado-' . $datos[1] . '">' . e($datos[0]) . '</span>';
}

$tituloPagina = 'Mis solicitudes';
$paginaActiva = 'solicitudes';
require __DIR__ . '/../includes/app_arriba.php';
?>

<h1 class="t-headline-s mb-1">Mis solicitudes</h1>
<p class="texto-secundario mb-4">Las solicitudes de viaje que te mandó la base. Las aceptas o rechazas desde la app.</p>

<?php if (!$aprobado): ?>
    <div class="aviso aviso-info mb-4"><?= icono('badge') ?>
               <div>Todavía no puedes recibir solicitudes. Primero la central tiene que aprobar tu taxi y tus documentos:
            revisa <a href="documentos.php">Mis documentos</a>.</div>
    </div>
<?php endif; ?>

<!-- Resumen de solicitudes -->
<section class="row g-3 mb-4" aria-label="Resumen de tus solicitudes <?= e($textoPeriodo) ?>">
    <div class="col-6 col-md-3"><div class="tarjeta h-100">
        <div class="dato-etiqueta">Recibidas <?= e($textoPeriodo) ?></div>
        <div class="dato-grande"><?= (int) $resumen['total'] ?></div>
    </div></div>
    <div class="col-6 col-md-3"><div class="tarjeta h-100">
        <div class="dato-etiqueta">Aceptadas</div>
        <div class="dato-grande"><?= (int) $resumen['aceptadas'] ?></div>
        <?php if ($resumen['total'] > 0): ?><div class="meta"><?= $porcentaje ?>% de las recibidas</div><?php endif; ?>
    </div></div>
    <div class="col-6 col-md-3"><div class="tarjeta h-100">
        <div class="dato-etiqueta">Rechazadas</div>
        <div class="dato-grande"><?= (int) $resumen['rechazadas'] ?></div>
    </div></div>
    <div class="col-6 col-md-3"><div class="tarjeta h-100">
        <div class="dato-etiqueta">No respondidas</div>
        <div class="dato-grande"><?= (int) $resumen['vencidas'] ?></div>
    </div></div>
</section>

<?php mostrar_filtros($filtro, $periodos, $ordenes, $periodo, $desde, $hasta, $busqueda, $estadoFiltro, $orden); ?>

<?php if ($solicitudes && $hayBusqueda): ?>
    <p class="t-body-m texto-secundario mb-2"><?= $totalLista ?> solicitud<?= $totalLista === 1 ? '' : 'es' ?> encontrada<?= $totalLista === 1 ? '' : 's' ?> <?= e($textoPeriodo) ?></p>
<?php endif; ?>

<?php if (!$solicitudes): ?>
    <div class="vacio tarjeta">
        <?= icono('local_taxi') ?>
        <p class="t-title-m mb-1">No tienes solicitudes <?= e($textoPeriodo) ?></p>
        <p class="mb-3"><?= $hayBusqueda ? 'Prueba con otras fechas o quita la búsqueda.' : 'Cuando la base te mande un viaje en la app, aparecerá aquí.' ?></p>
        <?php if ($hayBusqueda || $periodo !== 'todo'): ?>
            <a href="<?= e(url_filtros($filtro, ['periodo' => 'todo', 'desde' => null, 'hasta' => null, 'q' => null, 'estado' => null, 'pagina' => null])) ?>" class="btn btn-contorno">Ver todas mis solicitudes</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <ul class="lista tarjeta p-0">
        <?php foreach ($solicitudes as $s): ?>
            <li>
                <?php if ($s['estado'] === 'ACEPTADA'): ?>
                    <a class="lista-fila" href="detalle.php?folio=<?= urlencode($s['folio']) ?>">
                <?php else: ?>
                    <div class="lista-fila">
                <?php endif; ?>
                    <?= icono('local_taxi') ?>
                    <div class="lista-texto">
                        <div class="lista-titulo"><?= e(lugar_corto($s['origen_direccion'])) ?> → <?= e(lugar_corto($s['destino_direccion'])) ?></div>
                        <div class="lista-detalle"><?= fecha_hora($s['fecha_envio']) ?> · <?= e($s['nombre'] . ' ' . $s['apellido_paterno']) ?></div>
                        <div class="lista-detalle">
                            Estabas a <?= kilometros($s['distancia_m']) ?> del pasajero
                            <?php if ($s['fecha_respuesta']): ?>
                                · respondiste en <?= max(1, strtotime($s['fecha_respuesta']) - strtotime($s['fecha_envio'])) ?> s
                            <?php endif; ?>
                        </div>
                    </div>
                                        <div class="text-end">
                        <div class="t-body-l"><?= dinero($s['tarifa_estimada']) ?></div>
                        <?= etiqueta_solicitud($s['estado']) ?>
                    </div>
                <?php if ($s['estado'] === 'ACEPTADA'): ?>
                    </a>
                <?php else: ?>
                    </div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php mostrar_paginacion($filtro, $pagina, $totalPaginas, $totalLista, 'solicitudes'); ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/app_abajo.php'; ?>
