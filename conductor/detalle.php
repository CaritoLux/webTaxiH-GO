<?php
// =====================================================================
//  CONDUCTOR · Detalle de un viaje
//  Todo lo que pasó en el viaje: pasajero, recorrido, horarios de cada
//  paso, tarifa, la calificación que le dio el pasajero y, si se
//  canceló, quién lo canceló y por qué.
// =====================================================================
session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
require_once __DIR__ . '/../includes/incidentes.php';
requerir_rol(['CONDUCTOR']);

$idConductor = $_SESSION['usuario_id'];

// Solo puede ver los viajes que él hizo (v.id_conductor = su id)
$viaje = consultar_uno($conexion, "SELECT v.*, m.descripcion AS motivo,
                                          u.nombre, u.apellido_paterno, u.apellido_materno,
                                          ve.numero_economico, ve.placas, ve.modelo, ma.nombre AS marca, co.nombre AS color
                                   FROM viajes v
                                   JOIN usuarios u ON u.id_usuario = v.id_pasajero
                                   LEFT JOIN motivos_cancelacion m ON m.id_motivo = v.id_motivo_cancelacion
                                   LEFT JOIN vehiculos ve ON ve.id_conductor = v.id_conductor
                                   LEFT JOIN marcas ma ON ma.id_marca = ve.id_marca
                                   LEFT JOIN colores co ON co.id_color = ve.id_color
                                   WHERE v.folio = ? AND v.id_conductor = ?", "si", [$_GET['folio'] ?? '', $idConductor]);
if (!$viaje) {
    header('Location: viajes.php');
    exit;
}

atender_confirmacion_reporte($conexion, 'detalle.php?folio=' . urlencode($viaje['folio']));

$activo = in_array($viaje['estado'], ['ASIGNADO', 'EN_ORIGEN', 'EN_CURSO']);

// Lo que él reportó de este viaje y cómo va (la central le responde aquí y en la app)
$reportes = consultar($conexion, "SELECT " . COLUMNAS_REPORTE . DESDE_REPORTES_VISIBLES . " AND i.id_viaje = ? ORDER BY i.fecha_reporte DESC",
    "iii", [$idConductor, $idConductor, $viaje['id_viaje']]);

// La calificación que el pasajero le dio en este viaje
$calificacion = consultar_uno($conexion, "SELECT estrellas, comentario, fecha FROM calificaciones WHERE id_viaje = ? AND id_autor = ?",
    "ii", [$viaje['id_viaje'], $viaje['id_pasajero']]);

// Cuántos viajes ha hecho este pasajero con él (para saber si es cliente frecuente)
$conEste = consultar_uno($conexion, "SELECT COUNT(*) AS n FROM viajes WHERE id_pasajero = ? AND id_conductor = ? AND estado = 'FINALIZADO'",
    "ii", [$viaje['id_pasajero'], $idConductor])['n'];

// Minutos entre dos fechas (o null si falta alguna)
function minutos_entre($inicio, $fin)
{
    if (empty($inicio) || empty($fin)) {
        return null;
    }
    return max(0, round((strtotime($fin) - strtotime($inicio)) / 60));
}

// Pasos del viaje con su hora (solo los que sí pasaron)
$pasos = [
    ['schedule', 'El pasajero pidió el taxi', $viaje['fecha_solicitud']],
    ['check', 'Aceptaste el viaje', $viaje['fecha_asignacion']],
    ['location_on', 'Llegaste por el pasajero', $viaje['fecha_llegada']],
    ['navigation', 'Inició el viaje', $viaje['fecha_inicio']],
    ['check_circle', 'Terminó el viaje', $viaje['fecha_fin']],
    ['close', 'Se canceló el viaje', $viaje['fecha_cancelacion']],
];
$pasos = array_filter($pasos, function ($p) { return !empty($p[2]); });

$minutosLlegar = minutos_entre($viaje['fecha_asignacion'], $viaje['fecha_llegada']);
$minutosEspera = minutos_entre($viaje['fecha_llegada'], $viaje['fecha_inicio']);
$minutosViaje  = minutos_entre($viaje['fecha_inicio'], $viaje['fecha_fin']);

$tituloPagina = 'Detalle del viaje';
$paginaActiva = 'viajes';
require __DIR__ . '/../includes/app_arriba.php';
?>

<nav class="migas"><a href="viajes.php"><?= icono('arrow_back') ?> Mis viajes</a></nav>
<div class="d-flex flex-wrap align-items-center gap-3 mb-4">
    <h1 class="t-headline-s mb-0">Viaje del <?= fecha_corta($viaje['fecha_solicitud']) ?></h1>
    <?= etiqueta($viaje['estado']) ?>
</div>

<?php if ($activo): ?>
    <div class="aviso aviso-info mb-4"><?= icono('local_taxi') ?>
        <div>Este viaje está en curso. Atiéndelo desde la app.</div>
    </div>
<?php endif; ?>

<!-- Datos rápidos -->
<section class="row g-3 mb-4" aria-label="Datos del viaje">
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Tarifa · efectivo</div>
            <div class="dato-grande"><?= dinero($viaje['tarifa_estimada']) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Distancia</div>
            <div class="dato-grande"><?= kilometros($viaje['distancia_m']) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Duración del viaje</div>
            <div class="dato-grande"><?= $minutosViaje !== null ? $minutosViaje : max(1, round($viaje['duracion_s'] / 60)) ?> min</div>
            <div class="meta"><?= $minutosViaje !== null ? 'Tiempo real' : 'Tiempo estimado' ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="tarjeta h-100">
            <div class="dato-etiqueta">Llegaste en</div>
            <div class="dato-grande"><?= $minutosLlegar !== null ? $minutosLlegar . ' min' : '—' ?></div>
            <?php if ($minutosEspera !== null): ?><div class="meta">Esperaste <?= $minutosEspera ?> min al pasajero</div><?php endif; ?>
        </div>
    </div>
</section>

<div class="row g-4">
    <div class="col-md-7">
        <!-- Recorrido -->
        <ul class="lista tarjeta p-0 mb-4">
            <li class="lista-fila"><?= icono('trip_origin') ?>
                <div class="lista-texto">
                    <div class="lista-detalle">Recogida</div>
                    <div class="t-body-m"><?= e($viaje['origen_direccion']) ?></div>
                    <?php if ($viaje['referencia']): ?><div class="lista-detalle">Referencia: <?= e($viaje['referencia']) ?></div><?php endif; ?>
                </div>
            </li>
            <li class="lista-fila"><?= icono('location_on') ?>
                <div class="lista-texto">
                    <div class="lista-detalle">Destino</div>
                    <div class="t-body-m"><?= e($viaje['destino_direccion']) ?></div>
                </div>
            </li>
            <?php if ($viaje['estado'] === 'CANCELADO'): ?>
                <li class="lista-fila"><?= icono('close') ?>
                    <div class="lista-texto">
                        <div class="lista-detalle">Cancelado por <?= $viaje['cancelado_por'] === 'CONDUCTOR' ? 'ti' : 'el pasajero' ?></div>
                        <div class="t-body-m"><?= e($viaje['motivo'] ?? 'Sin motivo') ?><?= $viaje['comentario_cancelacion'] ? ': ' . e($viaje['comentario_cancelacion']) : '' ?></div>
                    </div>
                </li>
            <?php endif; ?>
        </ul>

        <!-- Horarios de cada paso -->
        <section class="tarjeta mb-4" aria-labelledby="tituloPasos">
            <h2 class="t-title-m mb-3" id="tituloPasos">Paso a paso</h2>
            <ul class="list-unstyled mb-0">
                <?php foreach ($pasos as $p): ?>
                    <li class="d-flex align-items-center gap-3 mb-2">
                        <?= icono($p[0], 'texto-secundario') ?>
                        <span class="flex-grow-1"><?= $p[1] ?></span>
                        <span class="t-body-m"><?= date('H:i', strtotime($p[2])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <p class="meta">Folio <?= e($viaje['folio']) ?></p>
    </div>

    <div class="col-md-5">
        <!-- Pasajero -->
        <section class="tarjeta mb-4" aria-labelledby="tituloPasajero">
            <h2 class="t-title-m mb-3" id="tituloPasajero">Pasajero</h2>
            <p class="mb-1"><?= icono('person', 'texto-secundario') ?> <?= e(nombre_completo($viaje)) ?></p>
            <p class="texto-secundario mb-0">
                <?= $conEste == 1 ? 'Es su primer viaje terminado contigo.' : "Ha hecho $conEste viajes terminados contigo." ?>
            </p>
        </section>

        <!-- Calificación que recibió -->
        <?php if ($viaje['estado'] === 'FINALIZADO'): ?>
            <section class="tarjeta mb-4" aria-labelledby="tituloCalificacion">
                <h2 class="t-title-m mb-2" id="tituloCalificacion">Cómo te calificó</h2>
                <?php if ($calificacion): ?>
                    <div class="d-flex gap-1 mb-2" role="img" aria-label="<?= $calificacion['estrellas'] ?> de 5 estrellas">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <?= icono('star', $i <= $calificacion['estrellas'] ? 'estrella-llena' : 'texto-secundario') ?>
                        <?php endfor; ?>
                    </div>
                    <?php if ($calificacion['comentario']): ?><p class="texto-secundario mb-0">«<?= e($calificacion['comentario']) ?>»</p><?php endif; ?>
                <?php else: ?>
                    <p class="texto-secundario mb-0">El pasajero todavía no califica este viaje.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <!-- Taxi con el que hizo el viaje -->
        <?php if ($viaje['placas']): ?>
            <section class="tarjeta mb-4" aria-labelledby="tituloTaxi">
                <h2 class="t-title-m mb-3" id="tituloTaxi">Tu taxi</h2>
                <p class="mb-1"><?= icono('directions_car', 'texto-secundario') ?> <?= e($viaje['marca'] . ' ' . $viaje['modelo'] . ' ' . mb_strtolower($viaje['color'])) ?></p>
                <p class="texto-secundario mb-0">No. <?= e($viaje['numero_economico']) ?> · Placas <?= e($viaje['placas']) ?></p>
              </section>
        <?php endif; ?>

        <?php if ($reportes): ?>
            <h2 class="t-title-m mb-3">Tus reportes</h2>
            <?php foreach ($reportes as $r): ?>
                <?php mostrar_reporte($r, $idConductor, 'CONDUCTOR', false); ?>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if (in_array($viaje['estado'], ['FINALIZADO', 'CANCELADO'])): ?>
            <section class="tarjeta" aria-labelledby="tituloReportar">
                <h2 class="t-title-m mb-2" id="tituloReportar">¿Algo salió mal?</h2>
                <p class="t-body-m texto-secundario">Cuéntale a la central qué pasó en este viaje. Si el pasajero olvidó algo, repórtalo y llévalo a la base.</p>
                <a href="reportar.php?folio=<?= urlencode($viaje['folio']) ?>&amp;objeto=1" class="btn btn-principal w-100 mb-2"><?= icono('inventory_2') ?> Encontré un objeto</a>
                <a href="reportar.php?folio=<?= urlencode($viaje['folio']) ?>" class="btn btn-contorno w-100"><?= icono('report') ?> Reportar un problema</a>
            </section>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/app_abajo.php'; ?>
