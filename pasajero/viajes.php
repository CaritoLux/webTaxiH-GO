<?php
// PASAJERO · Mis viajes (historial con filtro de periodo)
session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
requerir_rol(['PASAJERO']);

$idPasajero = $_SESSION['usuario_id'];

// Lee ?periodo= o ?fecha= y prepara $sqlPeriodo, $tiposPeriodo y $valoresPeriodo
require __DIR__ . '/../includes/periodo_viajes.php';

$tipos = "i" . $tiposPeriodo;
$valores = array_merge([$idPasajero], $valoresPeriodo);

$viajes = consultar($conexion, "SELECT v.folio, v.origen_direccion, v.destino_direccion, v.tarifa_estimada, v.estado, v.fecha_solicitud
                                FROM viajes v
                                WHERE v.id_pasajero = ?" . $sqlPeriodo . "
                                ORDER BY v.fecha_solicitud DESC", $tipos, $valores);

// Resumen del mismo periodo (SUM de una condición cuenta cuántas filas la cumplen)
$resumen = consultar_uno($conexion, "SELECT COUNT(*) AS total,
                                            SUM(v.estado = 'FINALIZADO') AS finalizados,
                                            SUM(v.estado = 'CANCELADO') AS cancelados,
                                            SUM(v.estado = 'CANCELADO' AND v.cancelado_por = 'PASAJERO') AS cancelados_por_mi,
                                            SUM(v.estado = 'CANCELADO' AND v.cancelado_por = 'CONDUCTOR') AS cancelados_por_conductor,
                                            SUM(CASE WHEN v.estado = 'FINALIZADO' THEN v.tarifa_estimada ELSE 0 END) AS gastado
                                     FROM viajes v
                                     WHERE v.id_pasajero = ?" . $sqlPeriodo, $tipos, $valores);

// Para mostrar solo la primera parte de una dirección larga
function lugar_corto($direccion)
{
    return explode(',', $direccion)[0];
}

$tituloPagina = 'Mis viajes';
$paginaActiva = 'viajes';
require __DIR__ . '/../includes/app_arriba.php';
?>

<h1 class="t-headline-s mb-4">Mis viajes</h1>

<?php mostrar_filtro_periodo($periodos, $periodo, $fechaElegida); ?>

<!-- Resumen del periodo -->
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

<?php if (!$viajes): ?>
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
                    </div>
                    <div class="text-end">
                        <div class="t-body-l"><?= dinero($v['tarifa_estimada']) ?></div>
                        <?= etiqueta($v['estado']) ?>
                    </div>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<?php require __DIR__ . '/../includes/app_abajo.php'; ?>
