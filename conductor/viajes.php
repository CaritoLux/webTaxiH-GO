<?php
// =====================================================================
//  CONDUCTOR · Mis viajes (historial)
//  Los viajes que el conductor hizo en la app, con filtro (hoy, 7 días,
//  30 días, todo o un día específico) y un resumen del periodo:
//  viajes realizados, cancelados, lo ganado y su calificación promedio.
// =====================================================================
session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
requerir_rol(['CONDUCTOR']);

$idConductor = $_SESSION['usuario_id'];

// Lee ?periodo= o ?fecha= y prepara $sqlPeriodo, $tiposPeriodo y $valoresPeriodo
require __DIR__ . '/../includes/periodo_viajes.php';

$tipos = "i" . $tiposPeriodo;
$valores = array_merge([$idConductor], $valoresPeriodo);

// Cada viaje con el pasajero y las estrellas que el pasajero le dio
$viajes = consultar($conexion, "SELECT v.folio, v.origen_direccion, v.destino_direccion, v.tarifa_estimada, v.estado,
                                       v.fecha_solicitud, v.distancia_m, v.duracion_s, v.cancelado_por,
                                       u.nombre, u.apellido_paterno, c.estrellas
                                FROM viajes v
                                JOIN usuarios u ON u.id_usuario = v.id_pasajero
                                LEFT JOIN calificaciones c ON c.id_viaje = v.id_viaje AND c.id_autor = v.id_pasajero
                                WHERE v.id_conductor = ?" . $sqlPeriodo . "
                                ORDER BY v.fecha_solicitud DESC", $tipos, $valores);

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

// Para mostrar solo la primera parte de una dirección larga
function lugar_corto($direccion)
{
    return explode(',', $direccion)[0];
}

$tituloPagina = 'Mis viajes';
$paginaActiva = 'viajes';
require __DIR__ . '/../includes/app_arriba.php';
?>

<h1 class="t-headline-s mb-2">Mis viajes</h1>
<p class="texto-secundario mb-4">Los viajes que has hecho desde la app. Toca uno para ver todos sus datos.</p>

<?php mostrar_filtro_periodo($periodos, $periodo, $fechaElegida); ?>

<!-- Resumen del periodo -->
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

<?php if (!$viajes): ?>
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
