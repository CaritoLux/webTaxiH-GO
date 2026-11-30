<?php
// =====================================================================
//  Filtro de periodo de "Mis viajes" (lo usan pasajero/viajes.php y
//  conductor/viajes.php). Lee de la URL:
//      ?periodo=hoy | 7 | 30 | todo      o bien      ?fecha=2026-11-27
//  y deja listas estas variables para armar la consulta:
//      $periodo         'hoy', '7', '30', 'todo' o 'fecha'
//      $fechaElegida    la fecha del calendario ('' si no eligió)
//      $sqlPeriodo      pedazo de WHERE que se pega a la consulta
//      $tiposPeriodo    tipos para bind_param ('' o 's')
//      $valoresPeriodo  valores para bind_param
//      $textoPeriodo    "hoy", "el 22 nov 2026", "en total"...
//  La tabla viajes debe llevar el alias v en la consulta (FROM viajes v).
// =====================================================================

$periodos = ['hoy' => 'Hoy', '7' => 'Últimos 7 días', '30' => 'Últimos 30 días', 'todo' => 'Todo'];

// ¿Eligió un día en el calendario? Solo se acepta una fecha real AAAA-MM-DD
$fechaElegida = $_GET['fecha'] ?? '';
$fechaObjeto = DateTime::createFromFormat('Y-m-d', $fechaElegida);

if ($fechaObjeto && $fechaObjeto->format('Y-m-d') === $fechaElegida) {
    $periodo = 'fecha';
} else {
    $fechaElegida = '';
    $periodo = array_key_exists($_GET['periodo'] ?? '', $periodos) ? $_GET['periodo'] : '30';
}

$sqlPeriodo = '';
$tiposPeriodo = '';
$valoresPeriodo = [];

if ($periodo === 'hoy') {
    $sqlPeriodo = " AND DATE(v.fecha_solicitud) = CURDATE()";
    $textoPeriodo = 'hoy';
} elseif ($periodo === 'fecha') {
    $sqlPeriodo = " AND DATE(v.fecha_solicitud) = ?";
    $tiposPeriodo = 's';
    $valoresPeriodo = [$fechaElegida];
    $textoPeriodo = 'el ' . fecha_corta($fechaElegida);
} elseif ($periodo === 'todo') {
    $textoPeriodo = 'en total';
} else {
    $sqlPeriodo = " AND v.fecha_solicitud >= DATE_SUB(NOW(), INTERVAL " . (int) $periodo . " DAY)";
    $textoPeriodo = 'en los últimos ' . (int) $periodo . ' días';
}

// Chips (Hoy, 7 días, 30 días, Todo) + calendario para un día específico
function mostrar_filtro_periodo($periodos, $periodo, $fechaElegida)
{
    ?>
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
        <nav class="chips" aria-label="Periodo">
            <?php foreach ($periodos as $valor => $texto): ?>
                <?php $activo = ($periodo === (string) $valor); ?>
                <a href="viajes.php?periodo=<?= $valor ?>" class="chip <?= $activo ? 'chip-activo' : '' ?>"
                   <?= $activo ? 'aria-current="true"' : '' ?>>
                    <?= $activo ? icono('check') : '' ?> <?= $texto ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <form method="GET" action="viajes.php" class="d-flex align-items-end gap-2">
            <div>
                <label for="fecha" class="form-label mb-1">Día específico</label>
                <input type="date" id="fecha" name="fecha" class="form-control" required
                       value="<?= e($fechaElegida) ?>" max="<?= date('Y-m-d') ?>">
            </div>
            <button type="submit" class="btn btn-contorno"><?= icono('search') ?> Ver</button>
        </form>
    </div>
    <?php
}
