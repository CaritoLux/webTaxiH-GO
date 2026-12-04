<?php
// =====================================================================
//  BASE · Taxis autorizados: dónde está cada taxi, si va en un viaje y
//  con qué pasajero. El mapa y los estados se actualizan solos cada
//  10 segundos (assets/js/taxis.js + taxis_ubicaciones.php).
// =====================================================================
session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
requerir_rol(['BASE']);
require_once __DIR__ . '/../includes/taxis_datos.php';

$filtros = [
    'todos'        => 'Todos',
    'EN_VIAJE'     => 'En viaje',
    'DISPONIBLE'   => 'Disponibles',
    'SIN_SENAL'    => 'Sin señal',
    'DESCONECTADO' => 'Desconectados',
];
$filtro = array_key_exists($_GET['filtro'] ?? '', $filtros) ? $_GET['filtro'] : 'todos';
$busqueda = trim($_GET['q'] ?? '');

$todos = consultar_taxis($conexion);

// Cuántos taxis hay en cada estado (se muestran en los chips)
$cuantos = array_fill_keys(array_keys($filtros), 0);
$cuantos['todos'] = count($todos);
foreach ($todos as $t) {
    $cuantos[$t['estado']]++;
}

// Taxis que van en un viaje y dejaron de mandar su ubicación: se avisa arriba
$alertas = array_filter($todos, fn($t) => $t['estado'] === 'SIN_SENAL' && $t['id_viaje']);

// Filtro por estado y búsqueda por conductor, placas o número económico
$taxis = [];
foreach ($todos as $t) {
    if ($filtro !== 'todos' && $t['estado'] !== $filtro) {
        continue;
    }
    if ($busqueda !== '') {
        $texto = mb_strtolower(nombre_completo($t) . ' ' . $t['placas'] . ' ' . $t['numero_economico']);
        if (mb_strpos($texto, mb_strtolower($busqueda)) === false) {
            continue;
        }
    }
    $taxis[] = $t;
}
$extraBusqueda = $busqueda !== '' ? '&q=' . urlencode($busqueda) : '';

$tituloPagina = 'Taxis autorizados';
$paginaActiva = 'taxis';
$usaMapa = true;
$estilos = ['assets/css/taxis.css'];
$scripts = ['assets/js/taxis.js'];
require __DIR__ . '/../includes/panel_arriba.php';
?>

<h1 class="t-headline-s mb-1">Taxis autorizados</h1>
<p class="texto-secundario mb-4">Dónde está cada taxi, si va en un viaje y con quién. Toca un taxi para ver su perfil y su historial.</p>

<?php foreach ($alertas as $a): ?>
    <div class="aviso aviso-error mb-3" role="alert">
        <?= icono('error') ?>
        <div><strong>El taxi <?= e($a['numero_economico']) ?> va en un viaje y dejó de mandar su ubicación (última: <?= e(hace_tiempo($a['segundos'])) ?>).</strong>
            Conductor <?= e($a['nombre'] . ' ' . $a['apellido_paterno']) ?>
            (<a href="tel:<?= e($a['telefono']) ?>"><?= e(telefono_bonito($a['telefono'])) ?></a>) ·
            pasajero <?= e($a['p_nombre'] . ' ' . $a['p_paterno']) ?>
            (<a href="tel:<?= e($a['p_telefono']) ?>"><?= e(telefono_bonito($a['p_telefono'])) ?></a>).
            <a href="taxi.php?id=<?= $a['id_usuario'] ?>">Ver dónde se perdió</a></div>
    </div>
<?php endforeach; ?>

<div class="d-flex flex-wrap gap-3 justify-content-between align-items-end mb-4">
    <nav class="chips" aria-label="Filtrar taxis por estado">
        <?php foreach ($filtros as $valor => $texto): ?>
            <a href="taxis.php?filtro=<?= $valor ?><?= $extraBusqueda ?>" class="chip <?= $filtro === $valor ? 'chip-activo' : '' ?>" <?= $filtro === $valor ? 'aria-current="true"' : '' ?>>
                <?= $filtro === $valor ? icono('check') : '' ?> <?= $texto ?> (<?= $cuantos[$valor] ?>)
            </a>
        <?php endforeach; ?>
    </nav>

    <form method="GET" action="taxis.php" class="d-flex align-items-end gap-2" role="search">
        <input type="hidden" name="filtro" value="<?= e($filtro) ?>">
        <div>
            <label for="q" class="form-label mb-0 t-body-m">Buscar</label>
            <input type="search" id="q" name="q" value="<?= e($busqueda) ?>" class="form-control form-control-sm" placeholder="Conductor, placas o número">
        </div>
        <button type="submit" class="btn btn-contorno btn-sm"><?= icono('search') ?> Buscar</button>
        <?php if ($busqueda !== ''): ?>
            <a href="taxis.php?filtro=<?= e($filtro) ?>" class="btn btn-texto btn-sm">Limpiar</a>
        <?php endif; ?>
    </form>
</div>

<div id="avisoCambios" class="aviso aviso-info mb-3 d-none" role="status">
    <?= icono('schedule') ?>
    <div>Un taxi empezó o terminó un viaje. <a href="taxis.php?filtro=<?= e($filtro) ?><?= $extraBusqueda ?>">Actualizar la lista</a></div>
</div>

<section class="tarjeta mb-4" aria-labelledby="tituloMapa">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="t-title-m mb-0" id="tituloMapa">Mapa en tiempo real</h2>
        <span class="meta" id="estadoMapa">Cargando ubicaciones…</span>
    </div>
    <div id="mapaTaxis" class="mapa" style="height: 420px;" data-url="taxis_ubicaciones.php"
         role="region" aria-label="Mapa con la ubicación de los taxis de la lista"></div>
    <div class="leyenda-mapa">
        <span><i class="taxi-activo"></i>En viaje</span>
        <span><i class="taxi-exito"></i>Disponible</span>
        <span><i class="taxi-error"></i>Sin señal (última ubicación)</span>
        <span><i class="taxi-neutro"></i>Desconectado (dónde se desconectó)</span>
    </div>
</section>

<?php if (!$taxis): ?>
    <div class="vacio tarjeta"><?= icono('local_taxi') ?><p class="mb-0">No hay taxis en «<?= e($filtros[$filtro]) ?>»<?= $busqueda !== '' ? ' con «' . e($busqueda) . '»' : '' ?>.</p></div>
<?php else: ?>
    <div class="tabla-contenedor">
        <div class="table-responsive">
            <table class="table tabla">
                <thead>
                    <tr><th>Taxi</th><th>Conductor</th><th>Estado</th><th>Última ubicación</th><th>Viaje ahora</th><th><span class="visually-hidden">Acción</span></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($taxis as $t): ?>
                        <tr data-taxi="<?= $t['id_usuario'] ?>" data-viaje="<?= $t['id_viaje'] ?>">
                            <td>
                                <strong>Taxi <?= e($t['numero_economico'] ?? 's/n') ?></strong>
                                <div class="meta"><?= e($t['placas'] ?? '') ?> · <?= e(trim(($t['marca'] ?? '') . ' ' . ($t['modelo'] ?? '') . ' ' . mb_strtolower($t['color'] ?? ''))) ?></div>
                            </td>
                            <td>
                                <?= e($t['nombre'] . ' ' . $t['apellido_paterno']) ?>
                                <div class="meta"><a href="tel:<?= e($t['telefono']) ?>"><?= e(telefono_bonito($t['telefono'])) ?></a></div>
                                <?php if ($t['estado_cuenta'] === 'SUSPENDIDO'): ?><span class="estado estado-error mt-1">Cuenta suspendida</span><?php endif; ?>
                            </td>
                            <td><?= etiqueta_taxi($t['estado']) ?></td>
                            <td>
                                <span data-campo="senal"><?= e(hace_tiempo($t['segundos'])) ?></span>
                                <?php if ($t['fecha_ubicacion']): ?><div class="meta"><?= fecha_hora($t['fecha_ubicacion']) ?></div><?php endif; ?>
                            </td>
                            <td>
                                <?php if ($t['id_viaje']): ?>
                                    <?= e(texto_viaje($t['estado_viaje'])) ?> <strong><?= e($t['p_nombre'] . ' ' . $t['p_paterno']) ?></strong>
                                    <div class="meta"><?= e($t['folio']) ?> · hacia <?= e($t['destino_direccion']) ?></div>
                                <?php else: ?>
                                    <span class="texto-secundario">Sin viaje</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><a href="taxi.php?id=<?= $t['id_usuario'] ?>" class="btn btn-texto btn-sm">Ver<span class="visually-hidden"> el taxi <?= e($t['numero_economico']) ?></span></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/panel_abajo.php'; ?>
