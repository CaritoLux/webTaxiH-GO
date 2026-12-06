<?php
// =====================================================================
//  Seguimiento de incidentes (reportes) y avisos a la app.
//  Lo usan la base (atender, objeto encontrado, habilitar confirmación)
//  y el pasajero / conductor (ver su reporte y confirmar la solución).
//  Funciona igual que en la app: las dos leen las mismas columnas.
//
//  Estados:  ABIERTO -> EN_ATENCION -> POR_CONFIRMAR -> CERRADO
//  Objeto olvidado (objeto_estado): BUSCANDO, ENCONTRADO, NO_ENCONTRADO, ENTREGADO
// =====================================================================

// Nota legal de los objetos olvidados (la misma que muestra la app)
define('AVISO_LEGAL_OBJETOS', 'TaxiH-GO! y los conductores no asumen responsabilidad legal por objetos olvidados una vez terminado el viaje; la entrega se acuerda en la base. Si hay diferencias entre lo reportado, la autoridad puede pedir a la central, por los canales oficiales, la información del viaje y del reporte.');

// Resolución que se guarda sola cuando el usuario confirma (queda para la base; al usuario no se le repite)
define('RESOLUCION_AUTO_OBJETO', 'Objeto entregado al pasajero en la base.');
define('RESOLUCION_AUTO_SOLUCION', 'El usuario confirmó que le dieron solución.');

// Columnas y FROM de los reportes que ve un pasajero o un conductor:
// los que él hizo y, si es pasajero, los objetos de sus viajes que ya se encontraron
// (aunque los haya reportado el conductor o los haya registrado la central).
// El WHERE usa dos parámetros: id del usuario, id del usuario.
define('COLUMNAS_REPORTE', "i.id_incidente, i.folio, i.estado, i.descripcion, i.resolucion, i.mensaje_base, i.objeto_estado,
                            i.horario_recoger, i.id_reportante, i.id_confirma, i.fecha_reporte, i.fecha_atencion, i.fecha_cierre,
                            i.fecha_confirmacion, t.nombre AS tipo, ru.rol AS r_rol, v.id_viaje, v.id_pasajero,
                            v.folio AS folio_viaje, v.destino_direccion, v.fecha_solicitud");
define('DESDE_REPORTES_VISIBLES', " FROM incidentes i
                                   JOIN tipos_incidente t ON t.id_tipo_incidente = i.id_tipo_incidente
                                   JOIN viajes v ON v.id_viaje = i.id_viaje
                                   JOIN usuarios ru ON ru.id_usuario = i.id_reportante
                                   WHERE (i.id_reportante = ?
                                          OR (v.id_pasajero = ? AND i.objeto_estado IN ('ENCONTRADO', 'ENTREGADO')))");

function es_objeto_olvidado($tipo)
{
    return mb_strtolower(trim((string) $tipo)) === 'objeto olvidado';
}

function id_tipo_objeto_olvidado($conexion)
{
    $fila = consultar_uno($conexion, "SELECT id_tipo_incidente FROM tipos_incidente WHERE LOWER(nombre) = 'objeto olvidado' LIMIT 1");
    return $fila ? (int) $fila['id_tipo_incidente'] : 0;
}

// La resolución que sí se le muestra al usuario (las automáticas no aportan nada)
function resolucion_visible($resolucion)
{
    $texto = trim((string) $resolucion);
    if ($texto === '' || $texto === RESOLUCION_AUTO_OBJETO || $texto === RESOLUCION_AUTO_SOLUCION) {
        return '';
    }
    return $texto;
}

// Etiqueta del objeto olvidado para la base
function etiqueta_objeto($objetoEstado)
{
    $textos = [
        'BUSCANDO'      => ['Objeto: buscando', 'neutro'],
        'ENCONTRADO'    => ['Objeto encontrado', 'activo'],
        'NO_ENCONTRADO' => ['Objeto no encontrado', 'error'],
        'ENTREGADO'     => ['Objeto entregado', 'exito'],
    ];
    if (!isset($textos[$objetoEstado])) {
        return '';
    }
    return '<span class="estado estado-' . $textos[$objetoEstado][1] . '">' . e($textos[$objetoEstado][0]) . '</span>';
}

// Aviso para el usuario: lo ve en la app (Cuenta > Avisos y notificación) y arriba de sus páginas en la web
function crear_aviso($conexion, $idUsuario, $titulo, $mensaje, $idIncidente = null, $idViaje = null)
{
    ejecutar($conexion, "INSERT INTO avisos (id_usuario, id_incidente, id_viaje, titulo, mensaje) VALUES (?, ?, ?, ?, ?)",
        "iiiss", [$idUsuario, $idIncidente, $idViaje, mb_substr($titulo, 0, 80), mb_substr($mensaje, 0, 500)]);
}

// A quién avisarle de un cambio: a quien lo reportó (si es pasajero o conductor)
// y, si es un objeto ya encontrado o entregado, también al pasajero del viaje.
// $inc necesita: tipo, r_rol, id_reportante, id_pasajero, objeto_estado
function destinatarios_incidente($inc, $objetoEstado = null)
{
    $objetoEstado = $objetoEstado ?? $inc['objeto_estado'];
    $ids = [];
    if (in_array($inc['r_rol'], ['PASAJERO', 'CONDUCTOR'], true)) {
        $ids[] = (int) $inc['id_reportante'];
    }
    if (es_objeto_olvidado($inc['tipo']) && in_array($objetoEstado, ['ENCONTRADO', 'ENTREGADO'], true)) {
        $ids[] = (int) $inc['id_pasajero'];
    }
    return array_values(array_unique($ids));
}

// Solo el dueño confirma, y solo cuando la base ya lo habilitó:
// en un objeto, el pasajero del viaje; en lo demás, quien hizo el reporte.
function puede_confirmar_incidente($r, $idUsuario)
{
    if ($r['estado'] !== 'POR_CONFIRMAR') {
        return false;
    }
    $dueno = es_objeto_olvidado($r['tipo']) ? (int) $r['id_pasajero'] : (int) $r['id_reportante'];
    return $dueno === (int) $idUsuario;
}

// Lo que ve el pasajero o el conductor sobre su reporte (los mismos textos que la app)
function seguimiento_incidente($r, $idUsuario, $rol)
{
    $esObjeto = es_objeto_olvidado($r['tipo']);
    $objeto = $r['objeto_estado'];
    $estado = $r['estado'];
    $esPasajero = ($rol === 'PASAJERO');
    $mio = ((int) $r['id_reportante'] === (int) $idUsuario);

    $estados = [
        'ABIERTO'       => ['Recibido', 'neutro'],
        'EN_ATENCION'   => ['En atención', 'activo'],
        'POR_CONFIRMAR' => ['Por confirmar', 'activo'],
        'CERRADO'       => ['Resuelto', 'exito'],
    ];
    [$etiqueta, $clase] = $estados[$estado] ?? [$estado, 'neutro'];
    $icono = 'schedule';
    $tipoAviso = 'info';

    if ($estado === 'CERRADO') {
        $icono = 'check_circle';
        $tipoAviso = 'exito';
        if ($esObjeto && $objeto === 'ENTREGADO') {
            $texto = $esPasajero ? 'Tu objeto ya fue entregado.' : 'El objeto ya se entregó a su dueño.';
        } elseif ((int) $r['id_confirma'] === (int) $idUsuario) {
            $texto = 'Confirmaste que te dieron solución.';
        } else {
            $texto = 'La central resolvió tu reporte.';
        }
    } elseif ($estado === 'POR_CONFIRMAR') {
        if ($esObjeto) {
            $texto = $esPasajero ? 'Cuando la central te entregue tu objeto, confírmalo aquí.' : 'La central está entregando el objeto al pasajero.';
        } else {
            $texto = 'Cuando te den solución en la central, confírmalo aquí.';
        }
    } elseif ($esObjeto && $objeto === 'ENCONTRADO') {
        if ($esPasajero) {
            $etiqueta = 'Objeto encontrado';
            $icono = 'check_circle';
            $tipoAviso = 'exito';
            $texto = '¡Encontramos tu objeto! Pasa a recogerlo a la base' . ($r['horario_recoger'] ? ': ' . rtrim($r['horario_recoger'], '.') . '.' : '.');
        } else {
            $texto = 'La central ya tiene el objeto y avisó al pasajero.';
        }
    } elseif ($esObjeto && $objeto === 'NO_ENCONTRADO') {
        $etiqueta = 'En búsqueda';
        $clase = 'neutro';
        $texto = 'No encontramos el objeto, pero haremos lo posible por encontrarlo. Te avisaremos aquí.';
    } elseif ($estado === 'ABIERTO') {
        if ($esObjeto && $mio && !$esPasajero) {
            $texto = 'Lleva el objeto a la base; ahí lo revisarán y avisarán al pasajero.';
        } elseif ($esObjeto) {
            $texto = 'Estamos buscando el objeto. Te avisaremos aquí.';
        } else {
            $texto = 'La central todavía no lo revisa. Te responderemos aquí.';
        }
    } else {
        $texto = 'La central ya está resolviendo tu reporte.';
    }

    return [
        'etiqueta'   => $etiqueta,
        'clase'      => $clase,
        'texto'      => $texto,
        'icono'      => $icono,
        'tipoAviso'  => $tipoAviso,
        'resolucion' => $estado === 'CERRADO' ? resolucion_visible($r['resolucion']) : '',
    ];
}

// El usuario confirma que le dieron solución (o que le regresaron su objeto).
// Regresa [tipo de aviso, texto] para avisar().
function confirmar_incidente($conexion, $folio, $idUsuario)
{
    $r = consultar_uno($conexion, "SELECT i.id_incidente, i.estado, i.id_reportante, t.nombre AS tipo, v.id_pasajero
                                   FROM incidentes i
                                   JOIN tipos_incidente t ON t.id_tipo_incidente = i.id_tipo_incidente
                                   JOIN viajes v ON v.id_viaje = i.id_viaje
                                   WHERE i.folio = ?", "s", [$folio]);
    if (!$r) {
        return ['error', 'No encontramos ese reporte.'];
    }
    if ($r['estado'] === 'CERRADO') {
        return ['info', 'Ese reporte ya está resuelto.'];
    }
    if (!puede_confirmar_incidente($r, $idUsuario)) {
        return ['error', 'La central todavía no habilita la confirmación de ese reporte.'];
    }
    $esObjeto = es_objeto_olvidado($r['tipo']);
    ejecutar($conexion, "UPDATE incidentes
                         SET estado = 'CERRADO', fecha_cierre = NOW(), fecha_confirmacion = NOW(), id_confirma = ?,
                             resolucion = COALESCE(NULLIF(resolucion, ''), ?),
                             objeto_estado = IF(? = 1, 'ENTREGADO', objeto_estado)
                         WHERE id_incidente = ? AND estado = 'POR_CONFIRMAR'",
        "isii", [$idUsuario, $esObjeto ? RESOLUCION_AUTO_OBJETO : RESOLUCION_AUTO_SOLUCION, $esObjeto ? 1 : 0, $r['id_incidente']]);
    return ['exito', $esObjeto ? 'Listo: registramos que recibiste tu objeto.' : 'Gracias por confirmar. Cerramos tu reporte.'];
}

// Atiende el botón «Sí, me lo regresaron» / «Sí, me dieron solución» y regresa a la misma página
function atender_confirmacion_reporte($conexion, $volverA)
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'confirmar_reporte') {
        [$tipo, $texto] = confirmar_incidente($conexion, $_POST['folio_reporte'] ?? '', $_SESSION['usuario_id']);
        avisar($texto, $tipo);
        header('Location: ' . $volverA . '#' . rawurlencode($_POST['folio_reporte'] ?? ''));
        exit;
    }
}

// Tarjeta de un reporte para el pasajero o el conductor.
// $conViaje: muestra el enlace al viaje (en «Mis reportes»; en el detalle del viaje no hace falta)
function mostrar_reporte($r, $idUsuario, $rol, $conViaje = true)
{
    $s = seguimiento_incidente($r, $idUsuario, $rol);
    $esObjeto = es_objeto_olvidado($r['tipo']);
    $mio = ((int) $r['id_reportante'] === (int) $idUsuario);
    $quien = '';
    if (!$mio) {
        $quien = $r['r_rol'] === 'CONDUCTOR' ? ' · lo reportó el conductor'
               : ($r['r_rol'] === 'PASAJERO' ? ' · lo reportó el pasajero' : ' · lo registró la central');
    }
    $puede = puede_confirmar_incidente($r, $idUsuario);
    ?>
    <article class="tarjeta mb-3" id="<?= e($r['folio']) ?>">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <h2 class="t-title-m mb-0"><?= e($r['tipo']) ?></h2>
                <div class="meta">Folio <?= e($r['folio']) ?> · <?= fecha_hora($r['fecha_reporte']) ?><?= e($quien) ?></div>
            </div>
            <span class="estado estado-<?= $s['clase'] ?>"><?= e($s['etiqueta']) ?></span>
        </div>

        <?php if ($mio && $r['descripcion']): ?>
            <p class="t-body-m texto-secundario mb-3">«<?= e($r['descripcion']) ?>»</p>
        <?php endif; ?>

        <div class="aviso aviso-<?= $s['tipoAviso'] ?> mb-3">
            <?= icono($s['icono']) ?>
            <div><?= e($s['texto']) ?></div>
        </div>

        <?php if (trim((string) $r['mensaje_base']) !== ''): ?>
            <div class="aviso aviso-info mb-3">
                <?= icono('support_agent') ?>
                <div><strong>Mensaje de la central:</strong> <?= e($r['mensaje_base']) ?></div>
            </div>
        <?php endif; ?>

        <?php if ($s['resolucion'] !== ''): ?>
            <p class="t-body-m mb-3"><strong>Respuesta de la central<?= $r['fecha_cierre'] ? ' (' . fecha_corta($r['fecha_cierre']) . ')' : '' ?>:</strong>
                <?= e($s['resolucion']) ?></p>
        <?php endif; ?>

        <?php if ($puede): ?>
            <form method="POST" class="mb-3"
                  onsubmit="return confirm('<?= $esObjeto ? '¿Ya tienes tu objeto contigo? Se cerrará el reporte.' : '¿Ya te dieron solución? Se cerrará el reporte.' ?>');">
                <input type="hidden" name="accion" value="confirmar_reporte">
                <input type="hidden" name="folio_reporte" value="<?= e($r['folio']) ?>">
                <button type="submit" class="btn btn-principal w-100">
                    <?= icono('check') ?> <?= $esObjeto ? 'Sí, me lo regresaron' : 'Sí, me dieron solución' ?>
                </button>
            </form>
        <?php endif; ?>

        <?php if ($esObjeto): ?>
            <p class="meta mb-<?= $conViaje ? '3' : '0' ?>"><?= e(AVISO_LEGAL_OBJETOS) ?></p>
        <?php endif; ?>

        <?php if ($conViaje): ?>
            <a href="detalle.php?folio=<?= urlencode($r['folio_viaje']) ?>" class="t-body-m">
                Viaje del <?= fecha_corta($r['fecha_solicitud']) ?> a <?= e(explode(',', $r['destino_direccion'])[0]) ?>
            </a>
        <?php endif; ?>
    </article>
    <?php
}
