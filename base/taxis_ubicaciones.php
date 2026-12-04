<?php
// =====================================================================
//  BASE · Ubicación actual de los taxis en JSON.
//  La pide assets/js/taxis.js cada 10 segundos para mover los taxis en
//  el mapa sin recargar la página. Con ?id= regresa solo ese taxi.
// =====================================================================
session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
requerir_rol(['BASE']);
require_once __DIR__ . '/../includes/taxis_datos.php';

$idTaxi = (int) ($_GET['id'] ?? 0);

$lista = [];
foreach (consultar_taxis($conexion, $idTaxi) as $t) {
    [$texto, $clase] = datos_estado_taxi($t['estado']);
    $lista[] = [
        'id'           => (int) $t['id_usuario'],
        'numero'       => $t['numero_economico'] ?? 's/n',
        'conductor'    => $t['nombre'] . ' ' . $t['apellido_paterno'],
        'lat'          => $t['latitud'] !== null ? (float) $t['latitud'] : null,
        'lng'          => $t['longitud'] !== null ? (float) $t['longitud'] : null,
        'estado'       => $t['estado'],
        'estado_texto' => $texto,
        'estado_clase' => $clase,
        'senal'        => hace_tiempo($t['segundos']),
        'id_viaje'     => $t['id_viaje'] ? (int) $t['id_viaje'] : null,
    ];
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['taxis' => $lista]);
