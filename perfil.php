<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php?error=acceso_denegado');
    exit;
}

require_once __DIR__ . '/config/conexion.php';

$id_usuario = (int)$_SESSION['usuario_id'];
$mensajeExito = '';
$mensajeError = '';

// Procesar formulario de actualización si se envió por POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre           = trim($_POST['nombre'] ?? '');
    $apellido_paterno = trim($_POST['apellido_paterno'] ?? '');
    $apellido_materno = trim($_POST['apellido_materno'] ?? '');
    $telefono         = trim($_POST['telefono'] ?? '');
    $calle            = trim($_POST['calle'] ?? '');
    $colonia          = trim($_POST['colonia'] ?? '');
    $codigo_postal    = trim($_POST['codigo_postal'] ?? '');

    // Validación básica
    if ($nombre === '' || $apellido_paterno === '' || $telefono === '' || $calle === '' || $colonia === '' || $codigo_postal === '') {
        $mensajeError = 'Completa todos los campos obligatorios para actualizar tu perfil.';
    } elseif (!preg_match('/^\d{10}$/', $telefono)) {
        $mensajeError = 'Escribe un teléfono válido de 10 dígitos.';
    } elseif (!preg_match('/^\d{5}$/', $codigo_postal)) {
        $mensajeError = 'El código postal debe tener 5 números.';
    } else {
        $sqlTel = "SELECT id_usuario FROM usuarios WHERE telefono = ? AND id_usuario != ?";
        $stmtTel = mysqli_prepare($conexion, $sqlTel);
        mysqli_stmt_bind_param($stmtTel, "si", $telefono, $id_usuario);
        mysqli_stmt_execute($stmtTel);
        mysqli_stmt_store_result($stmtTel);

        if (mysqli_stmt_num_rows($stmtTel) > 0) {
            $mensajeError = 'Este número de teléfono ya está registrado.';
            mysqli_stmt_close($stmtTel);
        } else {
            mysqli_stmt_close($stmtTel);
            // Ejecutar actualización
            $sqlUpd = "UPDATE usuarios SET nombre = ?, apellido_paterno = ?, apellido_materno = ?, telefono = ?, calle = ?, colonia = ?, codigo_postal = ? WHERE id_usuario = ?";
            $stmtUpd = mysqli_prepare($conexion, $sqlUpd);
            mysqli_stmt_bind_param($stmtUpd, "sssssssi", $nombre, $apellido_paterno, $apellido_materno, $telefono, $calle, $colonia, $codigo_postal, $id_usuario);
            
            if (mysqli_stmt_execute($stmtUpd)) {
                $mensajeExito = 'Perfil actualizado correctamente.';
                // Opcional: Actualizar el nombre en la sesión actual
                $_SESSION['nombre'] = $nombre;
            } else {
                $mensajeError = 'Error al guardar los cambios. Intenta de nuevo.';
            }
            mysqli_stmt_close($stmtUpd);
        }
    }
}

// Obtener datos frescos del usuario
$sql = "SELECT id_usuario, rol, nombre, apellido_paterno, apellido_materno, telefono, calle, colonia, codigo_postal, correo, fecha_registro 
        FROM usuarios WHERE id_usuario = ?";
$stmt = mysqli_prepare($conexion, $sql);
mysqli_stmt_bind_param($stmt, "i", $id_usuario);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$usuario = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

// Lógica de calificación para conductores
$calificacion = 5.0;
if ($usuario && $usuario['rol'] === 'CONDUCTOR') {
    $sqlCal = "SELECT AVG(estrellas) AS promedio FROM calificaciones WHERE id_calificado = ?";
    $stmtCal = mysqli_prepare($conexion, $sqlCal);
    mysqli_stmt_bind_param($stmtCal, "i", $id_usuario);
    mysqli_stmt_execute($stmtCal);
    $resCal = mysqli_stmt_get_result($stmtCal);
    $filaCal = mysqli_fetch_assoc($resCal);
    if ($filaCal && $filaCal['promedio']) {
        $calificacion = round((float)$filaCal['promedio'], 1);
    }
    mysqli_stmt_close($stmtCal);
}

$iniciales = strtoupper(substr($usuario['nombre'], 0, 1) . substr($usuario['apellido_paterno'], 0, 1));
$nombreCompleto = trim($usuario['nombre'] . ' ' . $usuario['apellido_paterno'] . ' ' . ($usuario['apellido_materno'] ?? ''));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil - TaxiH-GO!</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link href="assets/css/perfil.css" rel="stylesheet">
    <style>
        .campo-bloqueado {
            background-color: #f3f4f6 !important;
            cursor: not-allowed;
            color: #6b7280;
        }
        .btn-amarillo {
            background-color: #F5B800;
            color: #111111;
            border: none;
        }
        .btn-amarillo:hover {
            background-color: #e5a900;
            color: #111111;
        }
    </style>
</head>
<body class="d-flex flex-column min-vh-100">

    <!-- Encabezado -->
    <nav class="navbar navbar-expand-lg bg-white border-bottom sticky-top py-3">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="index.php">
                <img src="assets/img/logo.png" alt="" width="42">
                <span>TaxiH-GO!</span>
            </a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuPerfil">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="menuPerfil">
                <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-3">
                    <li class="nav-item"><a class="nav-link text-dark fw-medium" href="index.php#tarifa">Tarifa</a></li>
                    <li class="nav-item"><a class="nav-link text-dark fw-medium" href="index.php#contacto">Contacto</a></li>

                    <li class="nav-item dropdown ms-lg-2">
                        <a class="btn btn-outline-dark rounded-pill px-3 fw-semibold dropdown-toggle d-inline-flex align-items-center gap-2" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle"></i>
                            <?= htmlspecialchars($usuario['nombre']) ?>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 mt-2">
                            <li>
                                <a class="dropdown-item py-2 active bg-warning-subtle text-dark fw-semibold" href="perfil.php">
                                    <i class="bi bi-person me-2"></i>Mi perfil
                                </a>
                            </li>
                            <?php if ($usuario['rol'] === 'ADMINISTRADOR'): ?>
                                <li>
                                    <a class="dropdown-item py-2" href="admin/dashboard.php">
                                        <i class="bi bi-speedometer2 me-2"></i>Panel Admin
                                    </a>
                                </li>
                            <?php elseif ($usuario['rol'] === 'BASE'): ?>
                                <li>
                                    <a class="dropdown-item py-2" href="base/operacion.php">
                                        <i class="bi bi-grid me-2"></i>Panel Base
                                    </a>
                                </li>
                            <?php elseif ($usuario['rol'] === 'CONDUCTOR'): ?>
                                <li>
                                    <a class="dropdown-item py-2" href="conductor/panel.php">
                                        <i class="bi bi-car-front me-2"></i>Panel Conductor
                                    </a>
                                </li>
                            <?php elseif ($usuario['rol'] === 'PASAJERO'): ?>
                                <li>
                                    <a class="dropdown-item py-2" href="pasajero/viajes.php">
                                        <i class="bi bi-clock-history me-2"></i>Mis viajes
                                    </a>
                                </li>
                            <?php endif; ?>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <a class="dropdown-item py-2 text-danger" href="logout.php">
                                    <i class="bi bi-box-arrow-right me-2"></i>Cerrar sesión
                                </a>
                            </li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Contenido principal -->
    <main class="flex-grow-1 d-flex align-items-center py-5">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-11 col-sm-10 col-md-8 col-lg-6 col-xl-5">
                    <div class="card shadow-sm border-0 rounded-4">
                        <div class="card-body p-4 p-md-5">

                            <!-- Flechas y cerrar sesión -->
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <a href="index.php" class="btn-regresar" title="Volver al inicio" aria-label="Volver al inicio">
                                    <i class="bi bi-arrow-left fs-4"></i>
                                </a>
                                <a href="logout.php" class="btn btn-outline-danger btn-sm rounded-pill px-3 fw-semibold">
                                    Cerrar sesión
                                </a>
                            </div>

                            <!-- Avatar y nombre actualizado -->
                            <div class="d-flex align-items-center mb-4">
                                <div class="avatar-circulo me-3"><?= htmlspecialchars($iniciales) ?></div>
                                <div>
                                    <h1 class="h4 fw-bold mb-1"><?= htmlspecialchars($nombreCompleto) ?></h1>
                                    <span class="badge rounded-pill px-3 py-1" style="background-color: #FEF3C7; color: #111827;">
                                        <?= htmlspecialchars($usuario['rol']) ?>
                                    </span>
                                    <?php if ($usuario['rol'] === 'CONDUCTOR'): ?>
                                        <span class="ms-2 text-muted fw-semibold">★ <?= $calificacion ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Alertas -->
                            <?php if ($mensajeExito !== ''): ?>
                                <div class="alert alert-success py-2 small rounded-3 border-0"><i class="bi bi-check-circle me-1"></i> <?= htmlspecialchars($mensajeExito) ?></div>
                            <?php endif; ?>
                            <?php if ($mensajeError !== ''): ?>
                                <div class="alert alert-danger py-2 small rounded-3 border-0"><i class="bi bi-exclamation-triangle me-1"></i> <?= htmlspecialchars($mensajeError) ?></div>
                            <?php endif; ?>

                            <!-- Formulario de edición -->
                            <form id="formPerfil" method="POST" action="">
                                
                                <h6 class="fw-bold mb-3 mt-2 text-dark border-bottom pb-2">Información de contacto</h6>

                                <!-- Campos Bloqueados -->
                                <div class="row g-3 mb-3">
                                    <div class="col-sm-6">
                                        <label class="form-label fw-semibold small text-secondary">Correo electrónico</label>
                                        <input type="text" class="form-control campo-input campo-bloqueado" value="<?= htmlspecialchars($usuario['correo']) ?>" readonly>
                                        <div class="form-text" style="font-size: 0.70rem;">No modificable</div>
                                    </div>
                                    <div class="col-sm-6">
                                        <label for="telefono" class="form-label fw-semibold small text-secondary">Teléfono celular</label>
                                        <input type="tel" id="telefono" name="telefono" maxlength="10" inputmode="numeric" class="form-control campo-input" value="<?= htmlspecialchars($usuario['telefono']) ?>" required>
                                    </div>
                                </div>

                                <h6 class="fw-bold mb-3 mt-4 text-dark border-bottom pb-2">Datos personales</h6>

                                <!-- Campos Modificables -->
                                <div class="mb-3">
                                    <label for="nombre" class="form-label fw-semibold small text-secondary">Nombre(s)</label>
                                    <input type="text" id="nombre" name="nombre" class="form-control campo-input" value="<?= htmlspecialchars($usuario['nombre']) ?>" required>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-sm-6">
                                        <label for="apellido_paterno" class="form-label fw-semibold small text-secondary">Apellido paterno</label>
                                        <input type="text" id="apellido_paterno" name="apellido_paterno" class="form-control campo-input" value="<?= htmlspecialchars($usuario['apellido_paterno']) ?>" required>
                                    </div>
                                    <div class="col-sm-6">
                                        <label for="apellido_materno" class="form-label fw-semibold small text-secondary">Apellido materno <span class="fw-normal">(opcional)</span></label>
                                        <input type="text" id="apellido_materno" name="apellido_materno" class="form-control campo-input" value="<?= htmlspecialchars($usuario['apellido_materno'] ?? '') ?>">
                                    </div>
                                </div>

                                <h6 class="fw-bold mb-3 mt-4 text-dark border-bottom pb-2">Dirección</h6>

                                <div class="mb-3">
                                    <label for="calle" class="form-label fw-semibold small text-secondary">Calle y número</label>
                                    <input type="text" id="calle" name="calle" class="form-control campo-input" placeholder="Ej. Av. Juárez 15" value="<?= htmlspecialchars($usuario['calle'] ?? '') ?>" required>
                                </div>
                                <div class="row g-3 mb-4">
                                    <div class="col-sm-7">
                                        <label for="colonia" class="form-label fw-semibold small text-secondary">Colonia</label>
                                        <input type="text" id="colonia" name="colonia" class="form-control campo-input" placeholder="Ej. Centro" value="<?= htmlspecialchars($usuario['colonia'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-sm-5">
                                        <label for="codigo_postal" class="form-label fw-semibold small text-secondary">Código Postal</label>
                                        <input type="text" id="codigo_postal" name="codigo_postal" maxlength="5" inputmode="numeric" class="form-control campo-input" placeholder="Ej. 43000" value="<?= htmlspecialchars($usuario['codigo_postal'] ?? '') ?>" required>
                                    </div>
                                </div>

                                <!-- Botones -->
                                <div class="d-grid gap-2">
                                    <button type="submit" class="btn btn-amarillo rounded-pill py-2 fw-bold shadow-sm">
                                        <i class="bi bi-save me-1"></i> Guardar cambios
                                    </button>
                                    <a href="recuperar_contrasena.php" class="btn btn-outline-dark rounded-pill py-2 fw-semibold">
                                        <i class="bi bi-shield-lock me-1"></i> Cambiar contraseña
                                    </a>
                                </div>
                            </form>
                            
                            <?php if (!empty($usuario['fecha_registro'])): ?>
                                <div class="text-center mt-4 pt-3 border-top">
                                    <small class="text-muted d-block">Miembro de TaxiH-GO! desde <?= date('d/m/Y', strtotime($usuario['fecha_registro'])) ?></small>
                                </div>
                            <?php endif; ?>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Pie de página -->
    <footer class="border-top py-4 bg-white mt-auto">
        <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 small text-muted">
            <span>TaxiH-GO! · Central de taxis por aplicación de Huejutla de Reyes, Hidalgo.</span>
            <a href="politicas.php" class="text-muted text-decoration-underline">Aviso de privacidad</a>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const inputTelefono = document.getElementById('telefono');
        inputTelefono.addEventListener('input', function () {
            this.value = this.value.replace(/\D/g, '').slice(0, 10);
        });

        // Restringir a números el código postal
        const inputCP = document.getElementById('codigo_postal');
        inputCP.addEventListener('input', function () {
            this.value = this.value.replace(/\D/g, '').slice(0, 5);
        });
    </script>
</body>
</html>