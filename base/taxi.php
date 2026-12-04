<?php
// =====================================================================
//  BASE · Un taxi (taxi.php?id=): dónde está ahora o dónde se desconectó,
//  el viaje que lleva y con qué pasajero, el perfil del conductor y su
//  historial: rutas que toma, lugares donde se detiene, viajes y conexiones.
//  Es para la seguridad del conductor y del pasajero. Del pasajero solo se
//  muestran sus datos dentro de cada viaje: su historial no se consulta aquí.
// =====================================================================
session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
requerir_rol(['BASE']);
require_once __DIR__ . '/../includes/taxis_datos.php';

$idTaxi = (int) ($_GET['id'] ?? 0);
$taxi = consultar_taxis($conexion, $idTaxi)[0] ?? null;
if (!$taxi) {
    header('Location: taxis.php');
    exit;
}

$nombreConductor = nombre_completo($taxi);
$vehiculoTexto = trim(($taxi['marca'] ?? '') . ' ' . ($taxi['modelo'] ?? '') . ' ' . ($taxi['anio'] ?? '') . ' ' . mb_strtolower($taxi['color'] ?? ''));
$reloj = consultar_uno($conexion, "SELECT NOW() AS ahora, CURDATE() AS hoy");   // hora de Huejutla
$hoy = $reloj['hoy'];


// ------------------------------------------------------ perfil del conductor
$documentos = consultar($conexion, "SELECT d.id_documento, d.vigencia, t.clave, t.nombre
                                    FROM documentos d
                                    JOIN tipos_documento t ON t.id_tipo_documento = d.id_tipo_documento
                                    WHERE d.id_conductor = ?
                                    ORDER BY t.orden", "i", [$idTaxi]);
$idFoto = null;
foreach ($documentos as $d) {
    if ($d['clave'] === 'FOTO_PERFIL') {
        $idFoto = $d['id_documento'];
    }
}
$enUnMes = date('Y-m-d', strtotime("$hoy +30 days"));

$terminados = consultar_uno($conexion, "SELECT COUNT(*) AS n FROM viajes WHERE id_conductor = ? AND estado = 'FINALIZADO'", "i", [$idTaxi])['n'];
$calificacion = consultar_uno($conexion, "SELECT AVG(c.estrellas) AS promedio, COUNT(*) AS total
                                          FROM calificaciones c
                                          JOIN viajes v ON v.id_viaje = c.id_viaje
                                          WHERE v.id_conductor = ? AND c.id_autor = v.id_pasajero", "i", [$idTaxi]);
$reportes = consultar_uno($conexion, "SELECT COUNT(*) AS n FROM incidentes i
                                      JOIN viajes v ON v.id_viaje = i.id_viaje
                                      WHERE v.id_conductor = ?", "i", [$idTaxi])['n'];


// ------------------------------------------------- periodo del historial
// Por omisión los últimos 7 días; como máximo 31 para que el mapa no se haga lento
$fechaValida = fn($f) => (($d = DateTime::createFromFormat('Y-m-d', $f)) && $d->format('Y-m-d') === $f) ? $f : '';
$desde = $fechaValida($_GET['desde'] ?? '') ?: date('Y-m-d', strtotime("$hoy -6 days"));
$hasta = $fechaValida($_GET['hasta'] ?? '') ?: $hoy;
if ($desde > $hasta) {
    [$desde, $hasta] = [$hasta, $desde];
}
if ($desde < date('Y-m-d', strtotime("$hasta -30 days"))) {
    $desde = date('Y-m-d', strtotime("$hasta -30 days"));
}
$finPeriodo = date('Y-m-d', strtotime("$hasta +1 day"));   // las consultas usan "fecha < día siguiente"

// Viajes del periodo: con qué pasajero iba o a quién iba a recoger.
// Solo los que él aceptó (tienen fecha de asignación); no los que se le ofrecieron.
$viajes = consultar($conexion, "SELECT v.id_viaje, v.folio, v.estado, v.fecha_solicitud, v.origen_direccion, v.destino_direccion,
                                       v.origen_lat, v.origen_lng, v.destino_lat, v.destino_lng, v.ruta, v.tarifa_estimada,
                                       p.nombre, p.apellido_paterno, p.telefono
                                FROM viajes v
                                JOIN usuarios p ON p.id_usuario = v.id_pasajero
                                WHERE v.id_conductor = ? AND v.fecha_asignacion IS NOT NULL
                                  AND v.fecha_solicitud >= ? AND v.fecha_solicitud < ?
                                ORDER BY v.fecha_solicitud DESC LIMIT 100", "iss", [$idTaxi, $desde, $finPeriodo]);

// Donde más recoge o deja pasaje (viajes terminados del periodo)
$lugaresViajes = consultar($conexion, "SELECT direccion, COUNT(*) AS veces FROM (
                                            SELECT origen_direccion AS direccion FROM viajes
                                            WHERE id_conductor = ? AND estado = 'FINALIZADO' AND fecha_solicitud >= ? AND fecha_solicitud < ?
                                            UNION ALL
                                            SELECT destino_direccion FROM viajes
                                            WHERE id_conductor = ? AND estado = 'FINALIZADO' AND fecha_solicitud >= ? AND fecha_solicitud < ?
                                       ) AS l
                                       GROUP BY direccion ORDER BY veces DESC, direccion LIMIT 5",
    "ississ", [$idTaxi, $desde, $finPeriodo, $idTaxi, $desde, $finPeriodo]);


// ------------------------------------------------------------ historial GPS
// Los puntos salen de dos tablas, sin repetirse:
//  - ubicaciones_viaje: los que guarda la API mientras lleva un viaje;
//  - ubicaciones_conductor: los de cuando anda sin viaje (bd/historial_taxis.sql).
$historialListo = (bool) consultar_uno($conexion, "SHOW TABLES LIKE 'conexiones_conductor'");
$conexionActual = null;
$recorridoAhora = [];
$recorridos = [];
$recorridoViaje = [];
$totalPuntos = 0;
$lugares = [];
$conexiones = [];

if ($historialListo) {
    // Su conexión más reciente: la de ahora o la última antes de desconectarse
    $conexionActual = consultar_uno($conexion, "SELECT * FROM conexiones_conductor WHERE id_conductor = ?
                                                ORDER BY fecha_conexion DESC LIMIT 1", "i", [$idTaxi]);
    if ($conexionActual) {
        $puntos = consultar($conexion, "SELECT latitud, longitud, fecha FROM ubicaciones_conductor
                                        WHERE id_conductor = ? AND fecha >= ? - INTERVAL 1 MINUTE AND fecha <= COALESCE(?, NOW())
                                        UNION ALL
                                        SELECT latitud, longitud, fecha FROM ubicaciones_viaje
                                        WHERE id_conductor = ? AND fecha >= ? - INTERVAL 1 MINUTE AND fecha <= COALESCE(?, NOW())
                                        ORDER BY fecha", "ississ",
            [$idTaxi, $conexionActual['fecha_conexion'], $conexionActual['fecha_desconexion'],
             $idTaxi, $conexionActual['fecha_conexion'], $conexionActual['fecha_desconexion']]);
        foreach ($puntos as $p) {
            $recorridoAhora[] = [(float) $p['latitud'], (float) $p['longitud']];
        }
        $recorridoAhora = reducir_puntos($recorridoAhora, 1500);
    }

    // Lugares donde más se detiene (sin viaje): cuadros de unos 100 m. Se guarda
    // un punto por minuto, así que cada punto es 1 minuto en ese lugar (5 min o más).
    $lugares = consultar($conexion, "SELECT ROUND(latitud, 3) AS lat, ROUND(longitud, 3) AS lng, COUNT(*) AS minutos,
                                            COUNT(DISTINCT DATE(fecha)) AS dias, MAX(fecha) AS ultima
                                     FROM ubicaciones_conductor
                                     WHERE id_conductor = ? AND fecha >= ? AND fecha < ?
                                     GROUP BY lat, lng
                                     HAVING minutos >= 5
                                     ORDER BY minutos DESC LIMIT 8", "iss", [$idTaxi, $desde, $finPeriodo]);

    // Conexiones que tocan el periodo (la más reciente primero)
    $conexiones = consultar($conexion, "SELECT * FROM conexiones_conductor
                                        WHERE id_conductor = ? AND fecha_conexion < ?
                                          AND (fecha_desconexion IS NULL OR fecha_desconexion >= ?)
                                        ORDER BY fecha_conexion DESC LIMIT 60", "iss", [$idTaxi, $finPeriodo, $desde]);
}

// Recorridos del periodo: una línea por tramo (se corta si pasan más de 5 min
// sin puntos). Los de ubicaciones_viaje también se guardan por viaje para resaltarlo.
$sqlPuntos = "SELECT id_viaje, latitud, longitud, fecha FROM ubicaciones_viaje
              WHERE id_conductor = ? AND fecha >= ? AND fecha < ?";
$tiposPuntos = "iss";
$valoresPuntos = [$idTaxi, $desde, $finPeriodo];
if ($historialListo) {
    $sqlPuntos = "SELECT NULL AS id_viaje, latitud, longitud, fecha FROM ubicaciones_conductor
                  WHERE id_conductor = ? AND fecha >= ? AND fecha < ?
                  UNION ALL " . $sqlPuntos;
    $tiposPuntos .= "iss";
    array_push($valoresPuntos, $idTaxi, $desde, $finPeriodo);
}
$puntos = consultar($conexion, $sqlPuntos . " ORDER BY fecha", $tiposPuntos, $valoresPuntos);
$totalPuntos = count($puntos);
$tramo = [];
$anterior = null;
foreach ($puntos as $p) {
    $punto = [round((float) $p['latitud'], 5), round((float) $p['longitud'], 5)];
    $momento = strtotime($p['fecha']);
    if ($anterior !== null && $momento - $anterior > 300) {
        $recorridos[] = $tramo;
        $tramo = [];
    }
    $tramo[] = $punto;
    $anterior = $momento;
    if ($p['id_viaje']) {
        $recorridoViaje[$p['id_viaje']][] = $punto;
    }
}
if ($tramo) {
    $recorridos[] = $tramo;
}
foreach ($recorridos as $i => $r) {
    $recorridos[$i] = reducir_puntos($r, 800);
}


// ------------------------------------------------ datos para los mapas (JS)
[, $claseEstado] = datos_estado_taxi($taxi['estado']);
$tieneUbicacion = ($taxi['latitud'] !== null);
$datosTaxi = [
    'id'           => $idTaxi,
    'numero'       => $taxi['numero_economico'] ?? 's/n',
    'lat'          => $tieneUbicacion ? (float) $taxi['latitud'] : null,
    'lng'          => $tieneUbicacion ? (float) $taxi['longitud'] : null,
    'estado'       => $taxi['estado'],
    'estado_clase' => $claseEstado,
    'id_viaje'     => $taxi['id_viaje'] ? (int) $taxi['id_viaje'] : null,
];
$datosViaje = null;
if ($taxi['id_viaje']) {
    $datosViaje = [
        'origen'  => [(float) $taxi['origen_lat'], (float) $taxi['origen_lng']],
        'destino' => [(float) $taxi['destino_lat'], (float) $taxi['destino_lng']],
        'ruta'    => reducir_puntos(puntos_ruta($taxi['ruta']), 300),
    ];
}
$viajesMapa = [];
foreach ($viajes as $v) {
    $viajesMapa[] = [
        'id'       => (int) $v['id_viaje'],
        'folio'    => $v['folio'],
        'pasajero' => $v['nombre'] . ' ' . $v['apellido_paterno'],
        'fecha'    => fecha_hora($v['fecha_solicitud']),
        'origen'   => [(float) $v['origen_lat'], (float) $v['origen_lng']],
        'destino'  => [(float) $v['destino_lat'], (float) $v['destino_lng']],
        'ruta'     => reducir_puntos(puntos_ruta($v['ruta']), 150),
        'real'     => reducir_puntos($recorridoViaje[$v['id_viaje']] ?? [], 300),
    ];
}
$lugaresMapa = [];
foreach ($lugares as $i => $l) {
    $lugaresMapa[] = ['n' => $i + 1, 'lat' => (float) $l['lat'], 'lng' => (float) $l['lng'], 'tiempo' => duracion($l['minutos'] * 60)];
}

$tituloPagina = 'Taxi ' . ($taxi['numero_economico'] ?? '');
$paginaActiva = 'taxis';
$usaMapa = true;
$scripts = ['assets/js/taxis.js'];
require __DIR__ . '/../includes/panel_arriba.php';
?>

<nav class="migas"><a href="taxis.php"><?= icono('arrow_back') ?> Taxis</a></nav>
<div class="d-flex flex-wrap align-items-center gap-3 mb-1">
    <h1 class="t-headline-s mb-0">Taxi <?= e($taxi['numero_economico'] ?? 's/n') ?></h1>
    <span id="estadoTaxi"><?= etiqueta_taxi($taxi['estado']) ?></span>
    <?php if ($taxi['estado_cuenta'] === 'SUSPENDIDO'): ?><span class="estado estado-error">Cuenta suspendida</span><?php endif; ?>
</div>
<p class="texto-secundario mb-4"><?= e($nombreConductor) ?> · <?= e($vehiculoTexto) ?> · placas <?= e($taxi['placas'] ?? '—') ?></p>

<?php if ($taxi['estado'] === 'SIN_SENAL' && $taxi['id_viaje']): ?>
    <div class="aviso aviso-error mb-4" role="alert">
        <?= icono('error') ?>
        <div><strong>Va en un viaje y dejó de mandar su ubicación (última: <?= e(hace_tiempo($taxi['segundos'])) ?>).</strong>
            Llama al conductor (<a href="tel:<?= e($taxi['telefono']) ?>"><?= e(telefono_bonito($taxi['telefono'])) ?></a>)
            y al pasajero (<a href="tel:<?= e($taxi['p_telefono']) ?>"><?= e(telefono_bonito($taxi['p_telefono'])) ?></a>).
            Si no contestan y crees que están en peligro, llama al 911 y dales la última ubicación del mapa.</div>
    </div>
<?php endif; ?>

<?php if (!$historialListo): ?>
    <div class="aviso aviso-info mb-4" role="status">
        <?= icono('history') ?>
        <div>Para ver sus conexiones, sus recorridos y los lugares donde se detiene, falta importar
            <strong>historial_taxis.sql</strong> en la base de datos.</div>
    </div>
<?php endif; ?>

<div id="avisoCambios" class="aviso aviso-info mb-4 d-none" role="status">
    <?= icono('schedule') ?>
    <div>El taxi cambió de estado o de viaje. <a href="taxi.php?id=<?= $idTaxi ?>">Actualizar la página</a></div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <section class="tarjeta" aria-labelledby="tituloAhora">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="t-title-m mb-0" id="tituloAhora"><?= $taxi['estado'] === 'DESCONECTADO' ? 'Dónde se desconectó por última vez' : 'Dónde está ahora' ?></h2>
                <span class="meta" id="estadoMapa"></span>
            </div>
            <div id="mapaTaxi" class="mapa" style="height: 380px;"
                 data-url="taxis_ubicaciones.php?id=<?= $idTaxi ?>"
                 data-taxi="<?= e(json_encode($datosTaxi)) ?>"
                 data-viaje="<?= e(json_encode($datosViaje)) ?>"
                 data-recorrido="<?= e(json_encode($recorridoAhora)) ?>"
                 role="region" aria-label="Mapa con la ubicación del taxi <?= e($taxi['numero_economico']) ?>"></div>
            <div class="leyenda-mapa">
                <span><i class="taxi-<?= $claseEstado ?>"></i>Taxi</span>
                <span><i class="linea"></i><?= $taxi['estado'] === 'DESCONECTADO' ? 'Recorrido antes de desconectarse' : 'Recorrido desde que se conectó' ?></span>
                <?php if ($datosViaje): ?>
                    <span><i class="linea linea-punteada"></i>Ruta del viaje</span>
                    <span><i class="punto-origen"></i>Recogida</span>
                <?php endif; ?>
            </div>

            <ul class="list-unstyled t-body-m mt-3 mb-0">
                <?php if ($tieneUbicacion): ?>
                    <li class="mb-2"><span class="texto-secundario">Última ubicación:</span> <?= fecha_hora($taxi['fecha_ubicacion']) ?>
                        · <span id="senalTaxi"><?= e(hace_tiempo($taxi['segundos'])) ?></span>
                        · <a href="<?= e(enlace_mapa($taxi['latitud'], $taxi['longitud'])) ?>" target="_blank" rel="noopener">Abrir en Google Maps</a></li>
                <?php else: ?>
                    <li class="mb-2">Este taxi todavía no ha mandado su ubicación desde la app.</li>
                <?php endif; ?>
                <?php if ($conexionActual): ?>
                    <?php if ($conexionActual['fecha_desconexion']): ?>
                        <li class="mb-2"><span class="texto-secundario">Se desconectó:</span> <?= fecha_hora($conexionActual['fecha_desconexion']) ?>
                            (estuvo conectado <?= duracion(strtotime($conexionActual['fecha_desconexion']) - strtotime($conexionActual['fecha_conexion'])) ?>)</li>
                        <?php if (sin_senal_antes($conexionActual) > 120): ?>
                            <li class="mb-2"><span class="estado estado-error">Perdió la señal <?= duracion(sin_senal_antes($conexionActual)) ?> antes de desconectarse</span></li>
                        <?php endif; ?>
                    <?php else: ?>
                        <li class="mb-2"><span class="texto-secundario">Conectado desde:</span> <?= fecha_hora($conexionActual['fecha_conexion']) ?>
                            (<?= duracion(strtotime($reloj['ahora']) - strtotime($conexionActual['fecha_conexion'])) ?>)</li>
                    <?php endif; ?>
                <?php endif; ?>
            </ul>
        </section>
    </div>

    <div class="col-lg-5">
        <section class="tarjeta mb-4" aria-labelledby="tituloViaje">
            <?php if ($taxi['id_viaje']): ?>
                <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                    <h2 class="t-title-m mb-0" id="tituloViaje">Viaje en este momento</h2>
                    <?= etiqueta($taxi['estado_viaje']) ?>
                </div>
                <p class="t-body-m texto-secundario mb-0"><?= e(texto_viaje($taxi['estado_viaje'])) ?></p>
                <p class="t-title-l mb-1"><?= e($taxi['p_nombre'] . ' ' . $taxi['p_paterno']) ?></p>
                <p class="mb-3"><a href="tel:<?= e($taxi['p_telefono']) ?>"><?= icono('call') ?> <?= e(telefono_bonito($taxi['p_telefono'])) ?></a></p>
                <ul class="list-unstyled t-body-m mb-0">
                    <li class="mb-2"><span class="texto-secundario">Folio:</span> <?= e($taxi['folio']) ?></li>
                    <li class="mb-2"><span class="texto-secundario">Recoge en:</span> <?= e($taxi['origen_direccion']) ?></li>
                    <?php if ($taxi['referencia']): ?>
                        <li class="mb-2"><span class="texto-secundario">Referencia:</span> <?= e($taxi['referencia']) ?></li>
                    <?php endif; ?>
                    <li class="mb-2"><span class="texto-secundario">Destino:</span> <?= e($taxi['destino_direccion']) ?></li>
                    <li class="mb-2"><span class="texto-secundario">Horario:</span> pedido <?= date('H:i', strtotime($taxi['fecha_solicitud'])) ?>
                        <?= $taxi['fecha_asignacion'] ? ' · asignado ' . date('H:i', strtotime($taxi['fecha_asignacion'])) : '' ?>
                        <?= $taxi['fecha_llegada'] ? ' · llegó ' . date('H:i', strtotime($taxi['fecha_llegada'])) : '' ?>
                        <?= $taxi['fecha_inicio'] ? ' · abordó ' . date('H:i', strtotime($taxi['fecha_inicio'])) : '' ?></li>
                    <li class="mb-2"><span class="texto-secundario">Tarifa estimada:</span> <?= dinero($taxi['tarifa_estimada']) ?></li>
                    <li><span class="texto-secundario">PIN de abordaje:</span>
                        <?php if ($taxi['pin_verificado']): ?><span class="estado estado-exito">Verificado</span>
                        <?php elseif ($taxi['pin_intentos'] > 0): ?><span class="estado estado-error"><?= (int) $taxi['pin_intentos'] ?> intento(s) fallido(s)</span>
                        <?php else: ?><span class="estado estado-neutro">Sin verificar</span><?php endif; ?></li>
                </ul>
                <p class="meta mt-3 mb-0">Del pasajero solo se muestran los datos de este viaje. Su historial no se consulta desde aquí.</p>
            <?php else: ?>
                <h2 class="t-title-m mb-2" id="tituloViaje">Viaje en este momento</h2>
                <p class="texto-secundario mb-0">No lleva ningún viaje.</p>
            <?php endif; ?>
        </section>

        <section class="tarjeta" aria-labelledby="tituloConductor">
            <h2 class="t-title-m mb-3" id="tituloConductor">Conductor</h2>
            <div class="d-flex align-items-center gap-3 mb-3">
                <?php if ($idFoto): ?>
                    <img src="../archivo.php?doc=<?= $idFoto ?>" class="foto-conductor" alt="Foto de perfil de <?= e($taxi['nombre']) ?>">
                <?php else: ?>
                    <div class="foto-conductor foto-iniciales" aria-hidden="true"><?= e(mb_substr($taxi['nombre'], 0, 1) . mb_substr($taxi['apellido_paterno'], 0, 1)) ?></div>
                <?php endif; ?>
                <div>
                    <div class="t-title-m"><?= e($nombreConductor) ?></div>
                    <div class="t-body-m"><a href="tel:<?= e($taxi['telefono']) ?>"><?= e(telefono_bonito($taxi['telefono'])) ?></a></div>
                    <div class="meta text-break"><?= e($taxi['correo']) ?></div>
                </div>
            </div>
            <ul class="list-unstyled t-body-m mb-3">
                <?php if (!empty($taxi['calle'])): ?>
                    <li class="mb-2"><span class="texto-secundario">Domicilio:</span> <?= e($taxi['calle'] . ', ' . $taxi['colonia']) ?></li>
                <?php endif; ?>
                <li class="mb-2"><span class="texto-secundario">Autorizado desde:</span> <?= $taxi['fecha_revision'] ? fecha_corta($taxi['fecha_revision']) : '—' ?></li>
                <li class="mb-2"><span class="texto-secundario">Calificación:</span>
                    <?php if ($calificacion['total'] > 0): ?>
                        <?= icono('star', 'estrella-llena') ?> <?= number_format((float) $calificacion['promedio'], 1) ?> de 5 (<?= (int) $calificacion['total'] ?>)
                    <?php else: ?>
                        sin calificaciones
                    <?php endif; ?></li>
                <li class="mb-2"><span class="texto-secundario">Viajes terminados:</span> <?= (int) $terminados ?></li>
                <li class="mb-2"><span class="texto-secundario">Reportes en sus viajes:</span> <?= (int) $reportes ?></li>
                <li class="mb-2"><span class="texto-secundario">Taxi:</span> <?= e($vehiculoTexto) ?> · No. <?= e($taxi['numero_economico']) ?> · <?= e($taxi['placas']) ?></li>
                <?php foreach ($documentos as $d): ?>
                    <?php if ($d['vigencia']): ?>
                        <li class="mb-2"><span class="texto-secundario"><?= e($d['nombre']) ?>:</span> vence <?= fecha_corta($d['vigencia']) ?>
                            <?php if ($d['vigencia'] < $hoy): ?><span class="estado estado-error">Vencido</span>
                            <?php elseif ($d['vigencia'] <= $enUnMes): ?><span class="estado estado-activo">Por vencer</span><?php endif; ?></li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>
            <a href="solicitud.php?id=<?= $idTaxi ?>" class="btn btn-contorno btn-sm"><?= icono('badge') ?> Ver sus documentos</a>
        </section>
    </div>
</div>


<!-- =============================================== Historial del conductor -->
<h2 class="t-title-l mt-5 mb-1" id="historial">Historial del conductor</h2>
<p class="texto-secundario mb-3">Rutas que toma, lugares donde se detiene, con qué pasajeros viajó y cuándo se conectó.
    Sirve para la seguridad del conductor y del pasajero si pasa algo en el camino.</p>

<form method="GET" action="taxi.php#historial" class="d-flex flex-wrap align-items-end gap-2 mb-4">
    <input type="hidden" name="id" value="<?= $idTaxi ?>">
    <div>
        <label for="desde" class="form-label mb-0 t-body-m">Desde</label>
        <input type="date" id="desde" name="desde" value="<?= e($desde) ?>" max="<?= e($hoy) ?>" class="form-control form-control-sm">
    </div>
    <div>
        <label for="hasta" class="form-label mb-0 t-body-m">Hasta</label>
        <input type="date" id="hasta" name="hasta" value="<?= e($hasta) ?>" max="<?= e($hoy) ?>" class="form-control form-control-sm">
    </div>
    <button type="submit" class="btn btn-contorno btn-sm">Ver periodo</button>
    <span class="meta">Hasta 31 días seguidos. Los recorridos se guardan 60 días.</span>
</form>

<div class="row g-4">
    <div class="col-lg-8">
        <section class="tarjeta h-100" aria-labelledby="tituloRutas">
            <h3 class="t-title-m mb-1" id="tituloRutas">Rutas que toma</h3>
            <p class="meta mb-3">Del <?= fecha_corta($desde) ?> al <?= fecha_corta($hasta) ?>: <?= $totalPuntos ?> puntos GPS y <?= count($viajes) ?> viajes.
                Con los cuadros del mapa muestras u ocultas cada capa.</p>
            <div id="mapaHistorial" class="mapa" style="height: 420px;"
                 data-recorridos="<?= e(json_encode($recorridos)) ?>"
                 data-viajes="<?= e(json_encode($viajesMapa)) ?>"
                 data-lugares="<?= e(json_encode($lugaresMapa)) ?>"
                 role="region" aria-label="Mapa con los recorridos, los viajes y los lugares donde se detiene el conductor"></div>
            <div class="leyenda-mapa">
                <span><i class="linea"></i>Recorrido GPS (con y sin viaje)</span>
                <span><i class="linea linea-punteada"></i>Ruta de un viaje</span>
                <span><i class="punto-origen"></i>Recogió al pasajero</span>
                <span><i class="punto-lugar"></i>Lugar donde se detiene</span>
            </div>
        </section>
    </div>

    <div class="col-lg-4">
        <section class="tarjeta h-100" aria-labelledby="tituloLugares">
            <h3 class="t-title-m mb-1" id="tituloLugares">Lugares donde más se detiene</h3>
            <p class="meta mb-3">Cuando anda sin viaje, 5 minutos o más en el mismo lugar.</p>
            <?php if (!$historialListo): ?>
                <p class="t-body-m texto-secundario">Se verán al importar historial_taxis.sql.</p>
            <?php elseif (!$lugares): ?>
                <p class="t-body-m texto-secundario">No se detuvo 5 minutos o más en un mismo lugar en este periodo.</p>
            <?php else: ?>
                <ol class="lista-lugares">
                    <?php foreach ($lugares as $i => $l): ?>
                        <li>
                            <span class="punto-lugar" aria-hidden="true"><?= $i + 1 ?></span>
                            <div>
                                <div class="t-body-m"><strong><?= duracion($l['minutos'] * 60) ?></strong> en <?= (int) $l['dias'] ?> <?= $l['dias'] == 1 ? 'día' : 'días' ?></div>
                                <div class="meta">Última vez: <?= fecha_hora($l['ultima']) ?></div>
                                <button type="button" class="btn btn-texto btn-sm ps-0" data-ver-lugar="<?= $i + 1 ?>">Ver en el mapa<span class="visually-hidden"> el lugar <?= $i + 1 ?></span></button>
                                <a href="<?= e(enlace_mapa($l['lat'], $l['lng'])) ?>" target="_blank" rel="noopener" class="t-body-m">Google Maps</a>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>

            <h3 class="t-title-m mt-4 mb-3">Donde más recoge o deja pasaje</h3>
            <?php if (!$lugaresViajes): ?>
                <p class="t-body-m texto-secundario mb-0">Sin viajes terminados en este periodo.</p>
            <?php else: ?>
                <ul class="list-unstyled t-body-m mb-0">
                    <?php foreach ($lugaresViajes as $l): ?>
                        <li class="mb-2"><?= e($l['direccion']) ?> <span class="meta">· <?= (int) $l['veces'] ?> <?= $l['veces'] == 1 ? 'vez' : 'veces' ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</div>

<section class="mt-4" aria-labelledby="tituloViajes">
    <h3 class="t-title-m mb-3" id="tituloViajes">Viajes del periodo (<?= count($viajes) ?>)</h3>
    <?php if (!$viajes): ?>
        <div class="vacio tarjeta"><?= icono('local_taxi') ?><p class="mb-0">No tuvo viajes del <?= fecha_corta($desde) ?> al <?= fecha_corta($hasta) ?>.</p></div>
    <?php else: ?>
        <div class="tabla-contenedor">
            <div class="table-responsive">
                <table class="table tabla">
                    <thead>
                        <tr><th>Fecha</th><th>Pasajero</th><th>Recogida y destino</th><th>Estado</th><th><span class="visually-hidden">Acción</span></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($viajes as $v): ?>
                            <tr>
                                <td><?= fecha_hora($v['fecha_solicitud']) ?><div class="meta"><?= e($v['folio']) ?></div></td>
                                <td><?= e($v['nombre'] . ' ' . $v['apellido_paterno']) ?>
                                    <div class="meta"><a href="tel:<?= e($v['telefono']) ?>"><?= e(telefono_bonito($v['telefono'])) ?></a></div></td>
                                <td><?= e($v['origen_direccion']) ?><div class="meta">→ <?= e($v['destino_direccion']) ?></div></td>
                                <td><?= etiqueta($v['estado']) ?></td>
                                <td class="text-end"><button type="button" class="btn btn-texto btn-sm" data-ver-viaje="<?= $v['id_viaje'] ?>">Ver en el mapa<span class="visually-hidden"> el viaje <?= e($v['folio']) ?></span></button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</section>

<section class="mt-4" aria-labelledby="tituloConexiones">
    <h3 class="t-title-m mb-3" id="tituloConexiones">Conexiones (<?= count($conexiones) ?>)</h3>
    <?php if (!$historialListo): ?>
        <p class="t-body-m texto-secundario">Se verán al importar historial_taxis.sql.</p>
    <?php elseif (!$conexiones): ?>
        <div class="vacio tarjeta"><?= icono('history') ?><p class="mb-0">No se conectó del <?= fecha_corta($desde) ?> al <?= fecha_corta($hasta) ?>.</p></div>
    <?php else: ?>
        <div class="tabla-contenedor">
            <div class="table-responsive">
                <table class="table tabla">
                    <thead>
                        <tr><th>Se conectó</th><th>Se desconectó</th><th>Tiempo conectado</th><th>Señal</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($conexiones as $c): ?>
                            <?php $perdio = sin_senal_antes($c); ?>
                            <tr>
                                <td><?= fecha_hora($c['fecha_conexion']) ?>
                                    <?php if ($c['lat_conexion'] !== null): ?>
                                        <div class="meta"><a href="<?= e(enlace_mapa($c['lat_conexion'], $c['lng_conexion'])) ?>" target="_blank" rel="noopener">Ver lugar</a></div>
                                    <?php endif; ?></td>
                                <td>
                                    <?php if ($c['fecha_desconexion']): ?>
                                        <?= fecha_hora($c['fecha_desconexion']) ?>
                                        <?php if ($c['lat_desconexion'] !== null): ?>
                                            <div class="meta"><a href="<?= e(enlace_mapa($c['lat_desconexion'], $c['lng_desconexion'])) ?>" target="_blank" rel="noopener">Ver lugar</a></div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="texto-secundario">Sigue conectado</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= duracion(strtotime($c['fecha_desconexion'] ?? $reloj['ahora']) - strtotime($c['fecha_conexion'])) ?></td>
                                <td>
                                    <?php if ($perdio > 120): ?>
                                        <span class="estado estado-error">Perdió la señal <?= duracion($perdio) ?> antes</span>
                                    <?php elseif (!$c['fecha_desconexion'] && $taxi['estado'] === 'SIN_SENAL'): ?>
                                        <span class="estado estado-error">Sin señal ahora</span>
                                    <?php else: ?>
                                        <span class="estado estado-neutro">Normal</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/panel_abajo.php'; ?>
