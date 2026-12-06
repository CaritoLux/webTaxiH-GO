<?php
// BASE · Detalle de un incidente: responderlo, seguir el objeto olvidado,
// habilitar que el usuario confirme la solución y cerrarlo.
// Todo lo que se guarda aquí lo ve el usuario en la app y en la web (con un aviso).
session_start();
require_once __DIR__ . '/../config/conexion.php';
require_once __DIR__ . '/../includes/funciones.php';
require_once __DIR__ . '/../includes/incidentes.php';
requerir_rol(['BASE']);

$idIncidente = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$sql = "SELECT i.*, t.nombre AS tipo, t.prioridad, t.es_emergencia,
               r.nombre AS r_nombre, r.apellido_paterno AS r_paterno, r.telefono AS r_telefono, r.rol AS r_rol,
               a.nombre AS a_nombre, cf.nombre AS cf_nombre, cf.apellido_paterno AS cf_paterno,
               v.folio AS v_folio, v.estado AS v_estado, v.origen_direccion, v.destino_direccion, v.tarifa_estimada, v.fecha_solicitud,
               v.origen_lat, v.origen_lng, v.destino_lat, v.destino_lng, v.ruta, v.id_pasajero, v.id_conductor,
               p.nombre AS p_nombre, p.apellido_paterno AS p_paterno, p.telefono AS p_telefono,
               c.nombre AS c_nombre, c.apellido_paterno AS c_paterno, c.telefono AS c_telefono,
               ve.numero_economico, ve.placas, ma.nombre AS marca, ve.modelo, co.nombre AS color
        FROM incidentes i
        JOIN tipos_incidente t ON t.id_tipo_incidente = i.id_tipo_incidente
        JOIN usuarios r ON r.id_usuario = i.id_reportante
        LEFT JOIN usuarios a ON a.id_usuario = i.id_atiende
        LEFT JOIN usuarios cf ON cf.id_usuario = i.id_confirma
        JOIN viajes v ON v.id_viaje = i.id_viaje
        JOIN usuarios p ON p.id_usuario = v.id_pasajero
        LEFT JOIN usuarios c ON c.id_usuario = v.id_conductor
        LEFT JOIN vehiculos ve ON ve.id_conductor = v.id_conductor
        LEFT JOIN marcas ma ON ma.id_marca = ve.id_marca
        LEFT JOIN colores co ON co.id_color = ve.id_color
        WHERE i.id_incidente = ?";
$inc = consultar_uno($conexion, $sql, "i", [$idIncidente]);
if (!$inc) {
    header('Location: incidentes.php');
    exit;
}

$idBase = (int) $_SESSION['usuario_id'];
$idViaje = (int) $inc['id_viaje'];
$esObjeto = es_objeto_olvidado($inc['tipo']);
$abierto = $inc['estado'] !== 'CERRADO';
$volver = 'incidente.php?id=' . $idIncidente;
$parametros = consultar_uno($conexion, "SELECT horario_objetos FROM parametros LIMIT 1");
$horarioBase = $parametros['horario_objetos'] ?? '';

// Si estaba abierto, quien hace algo aquí queda como quien lo atiende
$sqlAtiende = "estado = IF(estado = 'ABIERTO', 'EN_ATENCION', estado),
               id_atiende = COALESCE(id_atiende, ?), fecha_atencion = COALESCE(fecha_atencion, NOW())";

$error = '';
$errorMensaje = '';
$errorHorario = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'atender' && $inc['estado'] === 'ABIERTO') {
        ejecutar($conexion, "UPDATE incidentes SET estado = 'EN_ATENCION', id_atiende = ?, fecha_atencion = NOW() WHERE id_incidente = ?",
            "ii", [$idBase, $idIncidente]);
        avisar('Marcaste el incidente como en atención.');
        header('Location: ' . $volver);
        exit;
    }

    // Mensaje para quien reportó (lo ve en su reporte y le llega un aviso)
    if ($accion === 'mensaje' && $abierto) {
        $mensaje = trim($_POST['mensaje_base'] ?? '');
        if (mb_strlen($mensaje) < 5 || mb_strlen($mensaje) > 500) {
            $errorMensaje = 'Escribe el mensaje (5 a 500 caracteres).';
        } else {
            ejecutar($conexion, "UPDATE incidentes SET mensaje_base = ?, " . $sqlAtiende . " WHERE id_incidente = ?",
                "sii", [$mensaje, $idBase, $idIncidente]);
            foreach (destinatarios_incidente($inc) as $idUsuario) {
                crear_aviso($conexion, $idUsuario, 'La central respondió tu reporte', $mensaje, $idIncidente, $idViaje);
            }
            avisar('Enviamos el mensaje. Ya aparece en su reporte, en la app y en la web.');
            header('Location: ' . $volver);
            exit;
        }
    }

    // Objeto olvidado: la base ya lo tiene
    if ($accion === 'encontrado' && $abierto && $esObjeto) {
        $horario = trim($_POST['horario_recoger'] ?? '');
        if (mb_strlen($horario) < 5 || mb_strlen($horario) > 200) {
            $errorHorario = 'Escribe cuándo puede pasar a recogerlo (5 a 200 caracteres).';
        } else {
            ejecutar($conexion, "UPDATE incidentes SET objeto_estado = 'ENCONTRADO', horario_recoger = ?, " . $sqlAtiende . " WHERE id_incidente = ?",
                "sii", [$horario, $idBase, $idIncidente]);
            crear_aviso($conexion, (int) $inc['id_pasajero'], 'Encontramos tu objeto',
                'Pasa a recogerlo a la base: ' . rtrim($horario, '.') . '.', $idIncidente, $idViaje);
            avisar('Marcaste el objeto como encontrado y le avisamos al pasajero con el horario.');
            header('Location: ' . $volver);
            exit;
        }
    }

    // Objeto olvidado: no apareció (se sigue buscando)
    if ($accion === 'no_encontrado' && $abierto && $esObjeto && $inc['objeto_estado'] !== 'ENCONTRADO') {
        ejecutar($conexion, "UPDATE incidentes SET objeto_estado = 'NO_ENCONTRADO', horario_recoger = NULL, " . $sqlAtiende . " WHERE id_incidente = ?",
            "ii", [$idBase, $idIncidente]);
        crear_aviso($conexion, (int) $inc['id_pasajero'], 'No encontramos tu objeto',
            'Lo seguimos buscando y haremos lo posible por encontrarlo. Te avisaremos aquí.', $idIncidente, $idViaje);
        avisar('Le avisamos al pasajero que el objeto no se ha encontrado.');
        header('Location: ' . $volver);
        exit;
    }

    // La persona ya está en la base: se habilita su botón para confirmar en la app o en la web
    $puedeHabilitar = $abierto && $inc['estado'] !== 'POR_CONFIRMAR' && (!$esObjeto || $inc['objeto_estado'] === 'ENCONTRADO');
    if ($accion === 'habilitar' && $puedeHabilitar) {
        ejecutar($conexion, "UPDATE incidentes SET estado = 'POR_CONFIRMAR',
                                    id_atiende = COALESCE(id_atiende, ?), fecha_atencion = COALESCE(fecha_atencion, NOW())
                             WHERE id_incidente = ?", "ii", [$idBase, $idIncidente]);
        $dueno = $esObjeto ? (int) $inc['id_pasajero'] : (int) $inc['id_reportante'];
        if (!$esObjeto && !in_array($inc['r_rol'], ['PASAJERO', 'CONDUCTOR'], true)) {
            $dueno = 0;
        }
        if ($dueno) {
            crear_aviso($conexion, $dueno,
                $esObjeto ? 'Confirma que recibiste tu objeto' : 'Confirma que te dieron solución',
                $esObjeto ? 'Cuando lo tengas contigo, toca «Sí, me lo regresaron» en tu reporte.'
                          : 'Si ya te dieron solución, toca «Sí, me dieron solución» en tu reporte.',
                $idIncidente, $idViaje);
        }
        avisar('Listo: ya puede confirmarlo desde la app o la web.');
        header('Location: ' . $volver);
        exit;
    }

    // La base lo cierra (por ejemplo, si la persona no puede confirmar)
    if ($accion === 'cerrar' && $abierto) {
        $resolucion = trim($_POST['resolucion'] ?? '');
        $entregado = $esObjeto && !empty($_POST['entregado']);
        if (mb_strlen($resolucion) < 10 || mb_strlen($resolucion) > 500) {
            $error = 'Escribe cómo se resolvió (10 a 500 caracteres). Lo verá quien hizo el reporte.';
        } else {
            ejecutar($conexion, "UPDATE incidentes SET estado = 'CERRADO', resolucion = ?, fecha_cierre = NOW(),
                                        objeto_estado = IF(? = 1, 'ENTREGADO', objeto_estado),
                                        id_atiende = COALESCE(id_atiende, ?), fecha_atencion = COALESCE(fecha_atencion, NOW())
                                 WHERE id_incidente = ?", "siii", [$resolucion, $entregado ? 1 : 0, $idBase, $idIncidente]);
            foreach (destinatarios_incidente($inc, $entregado ? 'ENTREGADO' : null) as $idUsuario) {
                crear_aviso($conexion, $idUsuario, 'Tu reporte fue resuelto', $resolucion, $idIncidente, $idViaje);
            }
            avisar('Cerraste el incidente ' . $inc['folio'] . '.');
            header('Location: incidentes.php');
            exit;
        }
    }
}
$puedeHabilitar = $abierto && $inc['estado'] !== 'POR_CONFIRMAR' && (!$esObjeto || $inc['objeto_estado'] === 'ENCONTRADO');

// Otros reportes del mismo viaje (por ejemplo, la versión del conductor y la del pasajero)
$otros = consultar($conexion, "SELECT i.id_incidente, i.folio, i.estado, i.descripcion, i.fecha_reporte, t.nombre AS tipo, u.rol
                               FROM incidentes i
                               JOIN tipos_incidente t ON t.id_tipo_incidente = i.id_tipo_incidente
                               JOIN usuarios u ON u.id_usuario = i.id_reportante
                               WHERE i.id_viaje = ? AND i.id_incidente <> ?
                               ORDER BY i.fecha_reporte", "ii", [$idViaje, $idIncidente]);

$tieneMapa = ($inc['latitud'] !== null);
$tituloPagina = 'Incidente ' . $inc['folio'];
$paginaActiva = 'incidentes';
$ocultarAlerta = true;
$usaMapa = $tieneMapa;
$scripts = $tieneMapa ? ['assets/js/incidente.js'] : [];
require __DIR__ . '/../includes/panel_arriba.php';
?>

<nav class="migas"><a href="incidentes.php"><?= icono('arrow_back') ?> Incidentes</a></nav>
<div class="d-flex flex-wrap align-items-center gap-3 mb-1">
    <h1 class="t-headline-s mb-0"><?= e($inc['tipo']) ?></h1>
    <?php if ($inc['prioridad'] === 'ALTA'): ?><span class="estado estado-error">Prioridad alta</span><?php endif; ?>
    <?= etiqueta($inc['estado']) ?>
    <?= etiqueta_objeto($inc['objeto_estado']) ?>
</div>
<p class="texto-secundario mb-4">Folio <?= e($inc['folio']) ?> · reportado el <?= fecha_hora($inc['fecha_reporte']) ?></p>

<div class="row g-4">
    <div class="col-lg-7">
        <section class="tarjeta mb-4">
            <h2 class="t-title-m mb-3">Qué pasó</h2>
            <p class="mb-3"><?= nl2br(e($inc['descripcion'] ?? 'Sin descripción.')) ?></p>
            <p class="t-body-m texto-secundario mb-0">
                <?php if (in_array($inc['r_rol'], ['PASAJERO', 'CONDUCTOR'], true)): ?>
                    Reportó <?= e($inc['r_nombre'] . ' ' . $inc['r_paterno']) ?> (<?= mb_strtolower(nombre_rol($inc['r_rol'])) ?>) ·
                    <a href="tel:<?= e($inc['r_telefono']) ?>"><?= e(telefono_bonito($inc['r_telefono'])) ?></a>
                <?php else: ?>
                    Lo registró <?= e($inc['r_nombre'] . ' ' . $inc['r_paterno']) ?> (central).
                <?php endif; ?>
            </p>
            <?php if ($inc['archivo_evidencia']): ?>
                <a href="../archivo.php?evidencia=<?= $inc['id_incidente'] ?>" target="_blank" class="d-block mt-3" style="max-width: 360px;">
                    <img src="../archivo.php?evidencia=<?= $inc['id_incidente'] ?>" class="vista-documento" alt="Foto que envió quien reportó">
                </a>
            <?php endif; ?>
        </section>

        <?php if ($tieneMapa): ?>
            <section class="tarjeta mb-4">
                <h2 class="t-title-m mb-3">Ubicación al enviar la alerta</h2>
                <div id="mapaIncidente" class="mapa" style="height: 320px;"
                     data-punto="<?= e(json_encode([(float) $inc['latitud'], (float) $inc['longitud']])) ?>"
                     data-origen="<?= e(json_encode([(float) $inc['origen_lat'], (float) $inc['origen_lng']])) ?>"
                     data-destino="<?= e(json_encode([(float) $inc['destino_lat'], (float) $inc['destino_lng']])) ?>"
                     role="region" aria-label="Mapa con la ubicación de la alerta"></div>
                <a href="https://www.google.com/maps?q=<?= e($inc['latitud']) ?>,<?= e($inc['longitud']) ?>" target="_blank" rel="noopener" class="btn btn-texto mt-2">
                    <?= icono('open_in_new') ?> Abrir en Google Maps
                </a>
            </section>
        <?php endif; ?>

        <section class="tarjeta mb-4">
            <h2 class="t-title-m mb-3">Viaje <?= e($inc['v_folio']) ?></h2>
            <ul class="list-unstyled mb-0 t-body-m">
                <li class="mb-2"><span class="texto-secundario">Fecha:</span> <?= fecha_hora($inc['fecha_solicitud']) ?> · <?= etiqueta($inc['v_estado']) ?></li>
                <li class="mb-2"><span class="texto-secundario">De:</span> <?= e($inc['origen_direccion']) ?></li>
                <li class="mb-2"><span class="texto-secundario">A:</span> <?= e($inc['destino_direccion']) ?></li>
                <li class="mb-2"><span class="texto-secundario">Tarifa estimada:</span> <?= dinero($inc['tarifa_estimada']) ?></li>
                <li class="mb-2"><span class="texto-secundario">Pasajero:</span> <?= e($inc['p_nombre'] . ' ' . $inc['p_paterno']) ?> ·
                    <a href="tel:<?= e($inc['p_telefono']) ?>"><?= e(telefono_bonito($inc['p_telefono'])) ?></a></li>
                <?php if ($inc['c_nombre']): ?>
                    <li><span class="texto-secundario">Conductor:</span> <?= e($inc['c_nombre'] . ' ' . $inc['c_paterno']) ?> ·
                        <a href="tel:<?= e($inc['c_telefono']) ?>"><?= e(telefono_bonito($inc['c_telefono'])) ?></a>
                        · <?= e($inc['marca'] . ' ' . $inc['modelo'] . ' ' . mb_strtolower($inc['color'])) ?>, No. <?= e($inc['numero_economico']) ?>, <?= e($inc['placas']) ?></li>
                <?php endif; ?>
            </ul>
        </section>

        <?php if ($otros): ?>
            <section class="tarjeta">
                <h2 class="t-title-m mb-1">Otros reportes de este viaje</h2>
                <p class="t-body-m texto-secundario mb-3">Compara lo que dijo cada uno antes de resolver.</p>
                <?php foreach ($otros as $o): ?>
                    <div class="border-top pt-2 mt-2">
                        <div class="d-flex justify-content-between gap-2">
                            <a href="incidente.php?id=<?= $o['id_incidente'] ?>" class="t-body-m"><?= e($o['tipo']) ?> · <?= e($o['folio']) ?></a>
                            <?= etiqueta($o['estado']) ?>
                        </div>
                        <div class="meta">Lo reportó el <?= mb_strtolower(nombre_rol($o['rol'])) ?> · <?= fecha_hora($o['fecha_reporte']) ?></div>
                        <?php if ($o['descripcion']): ?><p class="t-body-m texto-secundario mb-0 mt-1">«<?= e($o['descripcion']) ?>»</p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </div>

    <div class="col-lg-5">
        <?php if (!$abierto): ?>
            <section class="tarjeta tarjeta-gris mb-4">
                <h2 class="t-title-m mb-2">Resolución</h2>
                <p class="mb-2"><?= nl2br(e($inc['resolucion'])) ?></p>
                <?php if ($inc['fecha_confirmacion']): ?>
                    <p class="meta mb-0">Lo confirmó <?= e(trim($inc['cf_nombre'] . ' ' . $inc['cf_paterno'])) ?> el <?= fecha_hora($inc['fecha_confirmacion']) ?></p>
                <?php else: ?>
                    <p class="meta mb-0">Cerró <?= e($inc['a_nombre'] ?? 'la central') ?> el <?= fecha_hora($inc['fecha_cierre']) ?></p>
                <?php endif; ?>
            </section>
            <?php if (trim((string) $inc['mensaje_base']) !== ''): ?>
                <section class="tarjeta">
                    <h2 class="t-title-m mb-2">Mensaje que se envió</h2>
                    <p class="mb-0"><?= nl2br(e($inc['mensaje_base'])) ?></p>
                </section>
            <?php endif; ?>
        <?php else: ?>
            <?php if ($inc['estado'] === 'ABIERTO'): ?>
                <form method="POST" action="incidente.php" class="tarjeta mb-4">
                    <input type="hidden" name="id" value="<?= $idIncidente ?>">
                    <input type="hidden" name="accion" value="atender">
                    <h2 class="t-title-m mb-2">Atender</h2>
                    <p class="t-body-m texto-secundario">Márcalo para que el resto de la central sepa que tú lo estás atendiendo.</p>
                    <button type="submit" class="btn btn-contorno">Lo estoy atendiendo</button>
                </form>
            <?php else: ?>
                <div class="aviso aviso-info mb-4"><?= icono('schedule') ?>
                    <div>Lo atiende <?= e($inc['a_nombre'] ?? 'la central') ?><?= $inc['fecha_atencion'] ? ' desde el ' . fecha_hora($inc['fecha_atencion']) : '' ?>.</div></div>
            <?php endif; ?>

            <?php if ($inc['estado'] === 'POR_CONFIRMAR'): ?>
                <div class="aviso aviso-exito mb-4"><?= icono('how_to_reg') ?>
                    <div>Esperando que <?= $esObjeto ? 'el pasajero confirme que recibió su objeto' : 'quien reportó confirme que le dieron solución' ?>
                        en la app o en la web. Si no puede hacerlo, cierra tú el incidente.</div></div>
            <?php endif; ?>

            <?php if ($esObjeto): ?>
                <section class="tarjeta mb-4">
                    <h2 class="t-title-m mb-2">Objeto olvidado</h2>
                    <?php if ($inc['objeto_estado'] === 'ENCONTRADO'): ?>
                        <p class="t-body-m mb-3">Ya se le avisó al pasajero. Puede recogerlo: <strong><?= e($inc['horario_recoger']) ?></strong>.</p>
                    <?php elseif ($inc['objeto_estado'] === 'NO_ENCONTRADO'): ?>
                        <p class="t-body-m mb-3">Se le avisó al pasajero que no se ha encontrado. Si aparece, márcalo como encontrado.</p>
                    <?php else: ?>
                        <p class="t-body-m texto-secundario mb-3">Revisa con el conductor y en la base. Al marcarlo, al pasajero le llega un aviso en la app.</p>
                    <?php endif; ?>

                    <form method="POST" action="incidente.php" class="js-validar" novalidate>
                        <input type="hidden" name="id" value="<?= $idIncidente ?>">
                        <input type="hidden" name="accion" value="encontrado">
                        <label for="horario_recoger" class="form-label">Horario para recogerlo en la base</label>
                        <input type="text" id="horario_recoger" name="horario_recoger" maxlength="200" required minlength="5"
                               class="form-control <?= $errorHorario ? 'is-invalid' : '' ?>"
                               value="<?= e($_POST['horario_recoger'] ?? ($inc['horario_recoger'] ?: $horarioBase)) ?>"
                               data-error="Escribe cuándo puede pasar a recogerlo (5 a 200 caracteres).">
                        <div class="invalid-feedback" id="error-horario_recoger"><?= e($errorHorario) ?></div>
                        <button type="submit" class="btn btn-principal w-100 mt-3">
                            <?= icono('inventory_2') ?> <?= $inc['objeto_estado'] === 'ENCONTRADO' ? 'Actualizar horario y avisar' : 'Lo encontramos: avisar al pasajero' ?>
                        </button>
                    </form>

                    <?php if ($inc['objeto_estado'] !== 'ENCONTRADO'): ?>
                        <form method="POST" action="incidente.php" class="mt-2"
                              onsubmit="return confirm('¿Avisar al pasajero que no se ha encontrado el objeto?');">
                            <input type="hidden" name="id" value="<?= $idIncidente ?>">
                            <input type="hidden" name="accion" value="no_encontrado">
                            <button type="submit" class="btn btn-contorno w-100">No lo encontramos</button>
                        </form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <form method="POST" action="incidente.php" class="tarjeta mb-4 js-validar" novalidate>
                <input type="hidden" name="id" value="<?= $idIncidente ?>">
                <input type="hidden" name="accion" value="mensaje">
                <h2 class="t-title-m mb-2">Mensaje para quien reportó</h2>
                <label for="mensaje_base" class="form-label">¿Qué le quieres decir?</label>
                <textarea name="mensaje_base" id="mensaje_base" rows="3" class="form-control <?= $errorMensaje ? 'is-invalid' : '' ?>"
                          required minlength="5" maxlength="500" data-error="Escribe el mensaje (5 a 500 caracteres)."
                          placeholder="Por ejemplo: ya lo estamos resolviendo, pasa a la base con tu identificación."><?= e($_POST['mensaje_base'] ?? $inc['mensaje_base'] ?? '') ?></textarea>
                <div class="form-text">Lo verá en su reporte, en la app y en la web, y le llegará un aviso.</div>
                <div class="invalid-feedback" id="error-mensaje_base"><?= e($errorMensaje) ?></div>
                <button type="submit" class="btn btn-contorno w-100 mt-3"><?= icono('send') ?> Enviar mensaje</button>
            </form>

            <?php if ($puedeHabilitar): ?>
                <form method="POST" action="incidente.php" class="tarjeta mb-4">
                    <input type="hidden" name="id" value="<?= $idIncidente ?>">
                    <input type="hidden" name="accion" value="habilitar">
                    <h2 class="t-title-m mb-2"><?= $esObjeto ? 'Entregar el objeto' : 'Confirmar la solución' ?></h2>
                    <p class="t-body-m texto-secundario">
                        <?= $esObjeto
                            ? 'Cuando el pasajero esté en la base y revises que el objeto es suyo, habilita su botón «Sí, me lo regresaron».'
                            : 'Cuando ya le hayas dado solución, habilita su botón «Sí, me dieron solución» para que lo confirme.' ?>
                    </p>
                    <button type="submit" class="btn btn-principal w-100"><?= icono('how_to_reg') ?> Habilitar confirmación</button>
                </form>
            <?php elseif ($esObjeto && $inc['estado'] !== 'POR_CONFIRMAR'): ?>
                <p class="t-body-m texto-secundario mb-4">Para entregar el objeto, primero márcalo como encontrado.</p>
            <?php endif; ?>

            <form method="POST" action="incidente.php" class="tarjeta js-validar" novalidate>
                <input type="hidden" name="id" value="<?= $idIncidente ?>">
                <input type="hidden" name="accion" value="cerrar">
                <h2 class="t-title-m mb-3">Cerrar incidente</h2>
                <label for="resolucion" class="form-label">¿Cómo se resolvió?</label>
                <textarea name="resolucion" id="resolucion" rows="4" class="form-control <?= $error ? 'is-invalid' : '' ?>" required minlength="10" maxlength="500"
                          data-error="Escribe cómo se resolvió (10 a 500 caracteres)."><?= e($_POST['resolucion'] ?? '') ?></textarea>
                <div class="form-text">Lo verá quien hizo el reporte. Úsalo si no puede confirmar desde la app o la web.</div>
                <div class="invalid-feedback" id="error-resolucion"><?= e($error) ?></div>
                <?php if ($esObjeto): ?>
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="entregado" id="entregado" value="1"
                               <?= $inc['objeto_estado'] === 'ENCONTRADO' ? 'checked' : '' ?>>
                        <label class="form-check-label" for="entregado">El objeto ya se le entregó a su dueño</label>
                    </div>
                <?php endif; ?>
                <button type="submit" class="btn btn-principal btn-lg w-100 mt-3">Cerrar incidente</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/panel_abajo.php'; ?>
