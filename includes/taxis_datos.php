<?php
// =====================================================================
//  Datos del módulo Taxis de la base. Lo usan base/taxis.php,
//  base/taxi.php y base/taxis_ubicaciones.php. Necesita $conexion.
// =====================================================================

// La app guarda las horas con la hora de Huejutla (UTC-6).
// Esta conexión usa la misma para que NOW() y CURDATE() coincidan con ella.
mysqli_query($conexion, "SET time_zone = '-06:00'");

// La app manda la ubicación cada 5 segundos. Si pasa 1 minuto sin
// recibirla, el taxi está conectado pero "Sin señal".
const SEGUNDOS_SIN_SENAL = 60;


// Taxis autorizados con su última ubicación y el viaje que llevan ahora.
// Con $idTaxi solo regresa ese taxi. A cada fila le agrega 'estado'.
function consultar_taxis($conexion, $idTaxi = 0)
{
    // El viaje "de ahora" es el más reciente que sigue activo
    $sql = "SELECT u.id_usuario, u.nombre, u.apellido_paterno, u.apellido_materno, u.telefono, u.correo, u.calle, u.colonia,
                   u.estado AS estado_cuenta, c.disponibilidad, c.latitud, c.longitud, c.fecha_ubicacion, c.fecha_revision,
                   TIMESTAMPDIFF(SECOND, c.fecha_ubicacion, NOW()) AS segundos,
                   ve.numero_economico, ve.placas, ve.modelo, ve.anio, ma.nombre AS marca, co.nombre AS color,
                   vj.id_viaje, vj.folio, vj.estado AS estado_viaje, vj.origen_direccion, vj.destino_direccion,
                   vj.origen_lat, vj.origen_lng, vj.destino_lat, vj.destino_lng, vj.ruta, vj.referencia, vj.tarifa_estimada,
                   vj.fecha_solicitud, vj.fecha_asignacion, vj.fecha_llegada, vj.fecha_inicio, vj.pin_verificado, vj.pin_intentos,
                   p.nombre AS p_nombre, p.apellido_paterno AS p_paterno, p.telefono AS p_telefono
            FROM conductores c
            JOIN usuarios u ON u.id_usuario = c.id_usuario
            LEFT JOIN vehiculos ve ON ve.id_conductor = c.id_usuario
            LEFT JOIN marcas ma ON ma.id_marca = ve.id_marca
            LEFT JOIN colores co ON co.id_color = ve.id_color
            LEFT JOIN viajes vj ON vj.id_viaje = (SELECT MAX(v2.id_viaje) FROM viajes v2
                                                  WHERE v2.id_conductor = c.id_usuario
                                                    AND v2.estado IN ('ASIGNADO', 'EN_ORIGEN', 'EN_CURSO'))
            LEFT JOIN usuarios p ON p.id_usuario = vj.id_pasajero
            WHERE c.estado_revision = 'APROBADO'";

    if ($idTaxi > 0) {
        $taxis = consultar($conexion, $sql . " AND c.id_usuario = ?", "i", [$idTaxi]);
    } else {
        $taxis = consultar($conexion, $sql . " ORDER BY ve.numero_economico + 0, ve.numero_economico");
    }

    foreach ($taxis as $i => $t) {
        $taxis[$i]['estado'] = estado_taxi($t);
    }
    return $taxis;
}

// Lo que ve la central: EN_VIAJE, DISPONIBLE, SIN_SENAL o DESCONECTADO
function estado_taxi($t)
{
    if ($t['disponibilidad'] === 'DESCONECTADO') {
        return 'DESCONECTADO';
    }
    if ($t['segundos'] === null || $t['segundos'] > SEGUNDOS_SIN_SENAL) {
        return 'SIN_SENAL';
    }
    if ($t['id_viaje'] || $t['disponibilidad'] === 'OCUPADO') {
        return 'EN_VIAJE';
    }
    return 'DISPONIBLE';
}

// Texto y color (clase de .estado) de cada estado del taxi
function datos_estado_taxi($estado)
{
    $estados = [
        'EN_VIAJE'     => ['En viaje', 'activo'],
        'DISPONIBLE'   => ['Disponible', 'exito'],
        'SIN_SENAL'    => ['Sin señal', 'error'],
        'DESCONECTADO' => ['Desconectado', 'neutro'],
    ];
    return $estados[$estado] ?? [$estado, 'neutro'];
}

function etiqueta_taxi($estado)
{
    [$texto, $clase] = datos_estado_taxi($estado);
    return '<span class="estado estado-' . $clase . '" data-campo="estado">' . e($texto) . '</span>';
}

// Qué hace el conductor con el pasajero según el estado del viaje
function texto_viaje($estadoViaje)
{
    $textos = [
        'ASIGNADO'  => 'Va a recoger a',
        'EN_ORIGEN' => 'Está esperando a',
        'EN_CURSO'  => 'Lleva a',
    ];
    return $textos[$estadoViaje] ?? 'Viaje con';
}

// hace 12 s · hace 5 min · hace 3 h · hace 2 días
function hace_tiempo($segundos)
{
    if ($segundos === null) {
        return 'sin ubicación';
    }
    $segundos = max(0, (int) $segundos);
    if ($segundos < 60) {
        return "hace $segundos s";
    }
    if ($segundos < 3600) {
        return 'hace ' . floor($segundos / 60) . ' min';
    }
    if ($segundos < 86400) {
        return 'hace ' . floor($segundos / 3600) . ' h';
    }
    $dias = floor($segundos / 86400);
    return $dias == 1 ? 'hace 1 día' : "hace $dias días";
}

// 2 h 15 min · 35 min · menos de 1 min
function duracion($segundos)
{
    $minutos = (int) floor($segundos / 60);
    if ($minutos < 1) {
        return 'menos de 1 min';
    }
    if ($minutos < 60) {
        return "$minutos min";
    }
    return floor($minutos / 60) . ' h ' . ($minutos % 60) . ' min';
}

// La ruta del viaje (JSON) como lista de puntos [[lat, lng], ...].
// En Huejutla la longitud (-98) es mayor que la latitud (21) sin signo:
// así se sabe si cada punto viene como [lat, lng] o como [lng, lat].
function puntos_ruta($ruta)
{
    $puntos = json_decode((string) $ruta, true);
    if (isset($puntos['coordinates'])) {
        $puntos = $puntos['coordinates'];
    }
    if (!is_array($puntos)) {
        return [];
    }
    $lista = [];
    foreach ($puntos as $p) {
        if (isset($p['lat'], $p['lng'])) {
            $p = [$p['lat'], $p['lng']];
        }
        if (!is_array($p) || !isset($p[0], $p[1]) || !is_numeric($p[0]) || !is_numeric($p[1])) {
            continue;
        }
        $lista[] = abs($p[0]) > abs($p[1]) ? [(float) $p[1], (float) $p[0]] : [(float) $p[0], (float) $p[1]];
    }
    return $lista;
}

// Deja como máximo $maximo puntos (toma uno de cada tantos y siempre el último),
// para que una ruta muy larga no haga lenta la página
function reducir_puntos($puntos, $maximo)
{
    $total = count($puntos);
    if ($total <= $maximo) {
        return $puntos;
    }
    $salto = (int) ceil($total / $maximo);
    $lista = [];
    for ($i = 0; $i < $total; $i += $salto) {
        $lista[] = $puntos[$i];
    }
    if (end($lista) !== $puntos[$total - 1]) {
        $lista[] = $puntos[$total - 1];
    }
    return $lista;
}

// Segundos que pasaron entre la última señal y la desconexión de una conexión.
// Si fue mucho, el conductor perdió la señal antes de que lo desconectaran.
function sin_senal_antes($c)
{
    if (!$c || !$c['fecha_desconexion'] || !$c['ultima_senal']) {
        return 0;
    }
    return strtotime($c['fecha_desconexion']) - strtotime($c['ultima_senal']);
}

// Puntos GPS del conductor entre dos fechas (incluidas), ordenados por hora.
// Salen de dos tablas sin repetirse: ubicaciones_viaje (los guarda la API durante
// cada viaje) y, si ya se importó bd/historial_taxis.sql, ubicaciones_conductor
// (cuando anda sin viaje). Cada punto trae id_viaje, latitud, longitud y fecha.
function puntos_conductor($conexion, $idTaxi, $desde, $hasta, $conHistorial)
{
    $sql = "SELECT id_viaje, latitud, longitud, fecha FROM ubicaciones_viaje
            WHERE id_conductor = ? AND fecha BETWEEN ? AND ?";
    $tipos = "iss";
    $valores = [$idTaxi, $desde, $hasta];
    if ($conHistorial) {
        $sql = "SELECT NULL AS id_viaje, latitud, longitud, fecha FROM ubicaciones_conductor
                WHERE id_conductor = ? AND fecha BETWEEN ? AND ?
                UNION ALL " . $sql;
        $tipos .= "iss";
        array_push($valores, $idTaxi, $desde, $hasta);
    }
    return consultar($conexion, $sql . " ORDER BY fecha", $tipos, $valores);
}

// Enlace para abrir un punto en Google Maps
function enlace_mapa($lat, $lng)
{
    return 'https://www.google.com/maps?q=' . (float) $lat . ',' . (float) $lng;
}
?>
