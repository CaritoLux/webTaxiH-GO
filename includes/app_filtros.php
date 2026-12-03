<?php
$periodos = ['hoy' => 'Hoy', '7' => 'Últimos 7 días', '30' => 'Últimos 30 días', 'mes_pasado' => 'Mes pasado', 'todo' => 'Todo'];
$ordenes = ['recientes' => 'Más recientes primero', 'antiguos' => 'Más antiguos primero'];
$col = $filtro['columnaFecha'];

function fecha_valida($texto)
{
    $f = DateTime::createFromFormat('Y-m-d', (string) $texto);
    return $f && $f->format('Y-m-d') === $texto;
}

$desde = $_GET['desde'] ?? ($_GET['fecha'] ?? '');
$hasta = $_GET['hasta'] ?? ($_GET['fecha'] ?? '');
$desde = fecha_valida($desde) ? $desde : '';
$hasta = fecha_valida($hasta) ? $hasta : '';
if ($desde !== '' && $hasta === '') {
    $hasta = $desde;
}
if ($hasta !== '' && $desde === '') {
    $desde = $hasta;
}
if ($desde > $hasta) {
    [$desde, $hasta] = [$hasta, $desde];
}

if ($desde !== '') {
    $periodo = 'rango';
} else {
    $periodo = $_GET['periodo'] ?? ($filtro['periodoInicial'] ?? '30');
    if (!array_key_exists($periodo, $periodos)) {
        $periodo = $filtro['periodoInicial'] ?? '30';
    }
}

$sqlPeriodo = '';
$tiposPeriodo = '';
$valoresPeriodo = [];

if ($periodo === 'rango') {
    $sqlPeriodo = " AND DATE(" . $col . ") BETWEEN ? AND ?";
    $tiposPeriodo = 'ss';
    $valoresPeriodo = [$desde, $hasta];
    $textoPeriodo = ($desde === $hasta) ? 'el ' . fecha_corta($desde) : 'del ' . fecha_corta($desde) . ' al ' . fecha_corta($hasta);
} elseif ($periodo === 'hoy') {
    $sqlPeriodo = " AND DATE(" . $col . ") = CURDATE()";
    $textoPeriodo = 'hoy';
} elseif ($periodo === 'mes_pasado') {
    $sqlPeriodo = " AND " . $col . " >= DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-01')
                    AND " . $col . " < DATE_FORMAT(CURDATE(), '%Y-%m-01')";
    $textoPeriodo = 'el mes pasado';
} elseif ($periodo === 'todo') {
    $textoPeriodo = 'en total';
} else {
    $sqlPeriodo = " AND " . $col . " >= DATE_SUB(NOW(), INTERVAL " . (int) $periodo . " DAY)";
    $textoPeriodo = 'en los últimos ' . (int) $periodo . ' días';
}

$busqueda = trim($_GET['q'] ?? '');
if (mb_strlen($busqueda) > 60) {
    $busqueda = mb_substr($busqueda, 0, 60);
}
$estadoFiltro = $_GET['estado'] ?? '';
if (!array_key_exists($estadoFiltro, $filtro['estados'])) {
    $estadoFiltro = '';
}
$orden = $_GET['orden'] ?? 'recientes';
if (!array_key_exists($orden, $ordenes)) {
    $orden = 'recientes';
}
$ordenSql = $col . ($orden === 'antiguos' ? ' ASC' : ' DESC');
$pagina = max(1, (int) ($_GET['pagina'] ?? 1));
$porPagina = 20;

$sqlFiltro = $sqlPeriodo;
$tiposFiltro = $tiposPeriodo;
$valoresFiltro = $valoresPeriodo;

if ($busqueda !== '') {
    $partes = [];
    foreach ($filtro['columnasBusqueda'] as $columna) {
        $partes[] = $columna . " LIKE ?";
        $tiposFiltro .= 's';
        $valoresFiltro[] = '%' . $busqueda . '%';
    }
    $sqlFiltro .= " AND (" . implode(' OR ', $partes) . ")";
}
if ($estadoFiltro !== '') {
    $sqlFiltro .= " AND " . $filtro['estados'][$estadoFiltro][1];
}
$hayBusqueda = ($busqueda !== '' || $estadoFiltro !== '');

$filtro['actuales'] = [
    'periodo' => $periodo === 'rango' ? null : $periodo,
    'desde' => $desde ?: null,
    'hasta' => $hasta ?: null,
    'q' => $busqueda ?: null,
    'estado' => $estadoFiltro ?: null,
    'orden' => $orden === 'recientes' ? null : $orden,
];

function url_filtros($filtro, $cambios)
{
    $datos = array_filter(array_merge($filtro['actuales'], $cambios), function ($valor) {
        return $valor !== null && $valor !== '';
    });
    return $filtro['pagina'] . ($datos ? '?' . http_build_query($datos) : '');
}

function mostrar_filtros($filtro, $periodos, $ordenes, $periodo, $desde, $hasta, $busqueda, $estadoFiltro, $orden)
{
    ?>
    <section class="tarjeta tarjeta-gris mb-4" aria-label="Filtros">
        <nav class="chips mb-3" aria-label="Periodo">
            <?php foreach ($periodos as $valor => $texto): ?>
                <?php $activo = ($periodo === (string) $valor); ?>
                <a href="<?= e(url_filtros($filtro, ['periodo' => $valor, 'desde' => null, 'hasta' => null, 'pagina' => null])) ?>"
                   class="chip <?= $activo ? 'chip-activo' : '' ?>" <?= $activo ? 'aria-current="true"' : '' ?>>
                    <?= $activo ? icono('check') : '' ?> <?= $texto ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <form method="GET" action="<?= e($filtro['pagina']) ?>" role="search">
            <?php if ($periodo !== 'rango'): ?><input type="hidden" name="periodo" value="<?= e($periodo) ?>"><?php endif; ?>
            <div class="row g-2 align-items-end">
                <div class="col-6 col-md-3">
                    <label for="desde" class="form-label mb-1">Desde</label>
                    <input type="date" id="desde" name="desde" class="form-control" value="<?= e($desde) ?>" max="<?= date('Y-m-d') ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label for="hasta" class="form-label mb-1">Hasta</label>
                    <input type="date" id="hasta" name="hasta" class="form-control" value="<?= e($hasta) ?>" max="<?= date('Y-m-d') ?>">
                </div>
                <div class="col-md-6">
                    <label for="q" class="form-label mb-1">Buscar</label>
                    <input type="search" id="q" name="q" class="form-control" maxlength="60"
                           value="<?= e($busqueda) ?>" placeholder="<?= e($filtro['ayudaBusqueda']) ?>">
                </div>
                <div class="col-6 col-md-4">
                    <label for="estado" class="form-label mb-1">Estado</label>
                    <select id="estado" name="estado" class="form-select">
                        <?php foreach ($filtro['estados'] as $valor => $datos): ?>
                            <option value="<?= e($valor) ?>" <?= $estadoFiltro === (string) $valor ? 'selected' : '' ?>><?= e($datos[0]) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-4">
                    <label for="orden" class="form-label mb-1">Ordenar</label>
                    <select id="orden" name="orden" class="form-select">
                        <?php foreach ($ordenes as $valor => $texto): ?>
                            <option value="<?= $valor ?>" <?= $orden === $valor ? 'selected' : '' ?>><?= $texto ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-principal w-100"><?= icono('search') ?> Buscar</button>
                </div>
            </div>
        </form>

        <?php if ($periodo === 'rango' || $busqueda !== '' || $estadoFiltro !== '' || $orden !== 'recientes'): ?>
            <a href="<?= e($filtro['pagina']) ?>" class="d-inline-block mt-3 t-body-m"><?= icono('close') ?> Quitar filtros</a>
        <?php endif; ?>
    </section>
    <?php
}

function mostrar_paginacion($filtro, $pagina, $totalPaginas, $total, $nombre)
{
    if ($totalPaginas <= 1) {
        return;
    }
    ?>
    <nav class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3" aria-label="Páginas">
        <?php if ($pagina > 1): ?>
            <a class="btn btn-contorno" href="<?= e(url_filtros($filtro, ['pagina' => $pagina - 1])) ?>"><?= icono('arrow_back') ?> Anterior</a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
        <span class="t-body-m texto-secundario">Página <?= $pagina ?> de <?= $totalPaginas ?> · <?= $total ?> <?= e($nombre) ?></span>
        <?php if ($pagina < $totalPaginas): ?>
            <a class="btn btn-contorno" href="<?= e(url_filtros($filtro, ['pagina' => $pagina + 1])) ?>">Siguiente <span class="material-symbols-outlined" aria-hidden="true" style="transform: scaleX(-1);">arrow_back</span></a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
    </nav>
    <?php
}

function lugar_corto($direccion)
{
    return explode(',', (string) $direccion)[0];
}
