<?php
// Parte de arriba de las páginas del PASAJERO y del CONDUCTOR
// (barra superior en computadora y barra inferior en celular).
// La página define antes: $tituloPagina y $paginaActiva.
// En la web el pasajero solo ve su cuenta, sus viajes y sus reportes:
// el taxi se pide desde la app.
$sitio = obtener_sitio($conexion);

if ($_SESSION['rol'] === 'PASAJERO') {
    $opcionesApp = [
        ['inicio', 'Inicio', 'home', 'pasajero/panel.php'],
        ['viajes', 'Mis viajes', 'history', 'pasajero/viajes.php'],
        ['reportes', 'Mis reportes', 'report', 'pasajero/reportes.php'],
        ['perfil', 'Mi perfil', 'person', 'perfil.php'],
    ];
} else {
    $opcionesApp = [
        ['solicitudes', 'Mis solicitudes', 'local_taxi', 'conductor/panel.php'],
        ['documentos', 'Mis documentos', 'article', 'conductor/documentos.php'],
        ['viajes', 'Mis viajes', 'history', 'conductor/viajes.php'],
        ['reportes', 'Mis reportes', 'report', 'conductor/reportes.php'],
        ['perfil', 'Mi perfil', 'person', 'perfil.php'],
    ];
}
$partesNombre = explode(' ', trim($_SESSION['nombre']));
$inicialesMenu = mb_strtoupper(mb_substr($partesNombre[0], 0, 1) . (isset($partesNombre[1]) ? mb_substr($partesNombre[1], 0, 1) : ''));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <?php require __DIR__ . '/head.php'; ?>
    <style>
        .app-marco { display: flex; min-height: 100vh; }
        .app-principal { flex: 1; min-width: 0; }
        .menu-lateral { background: var(--color-surface-c); }
        @media (min-width: 768px) {
            .menu-lateral { width: 260px; flex-shrink: 0; position: sticky; top: 0; height: 100vh; border-right: 1px solid var(--color-outline-v); }
        }
        .menu-lateral .offcanvas-body { display: flex; flex-direction: column; height: 100%; padding: 16px 12px; }
        .menu-lateral .marca { display: flex; align-items: center; gap: 8px; color: var(--color-on-surface); text-decoration: none; font-size: 1.25rem; font-weight: 700; padding: 4px 12px 16px; }
        .menu-lateral .marca img { width: 42px; height: auto; }
        .menu-lateral .usuario { display: flex; align-items: center; gap: 12px; padding: 12px; margin-bottom: 12px; border-radius: 12px; background: #fff; border: 1px solid var(--color-outline-v); }
        .menu-lateral .usuario .circulo { width: 40px; height: 40px; border-radius: 50%; background: var(--color-brand-soft); display: flex; align-items: center; justify-content: center; font-weight: 700; flex-shrink: 0; }
        .menu-lateral .usuario .rol { font-size: 12px; color: var(--color-on-surface-v); }
        .menu-lateral .enlace-menu {
            display: flex; align-items: center; gap: 12px; min-height: 48px; padding: 0 16px; border-radius: 999px;
            color: var(--color-on-surface-v); text-decoration: none; font-size: 14px; font-weight: 500;
        }
        .menu-lateral .enlace-menu:hover { background: rgba(27, 28, 31, .06); color: var(--color-on-surface); }
        .menu-lateral .enlace-menu.active { background: var(--color-brand-soft); color: var(--color-on-surface); font-weight: 600; }
        .menu-lateral .enlace-menu.active .material-symbols-outlined { font-variation-settings: 'FILL' 1, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .menu-lateral .salir { margin-top: auto; border-top: 1px solid var(--color-outline-v); padding-top: 12px; }
        .barra-celular { background: #fff; border-bottom: 1px solid var(--color-outline-v); min-height: 56px; position: sticky; top: 0; z-index: 1020; }
        .barra-celular .marca { display: flex; align-items: center; gap: 8px; color: var(--color-on-surface); text-decoration: none; font-weight: 700; }
        .barra-celular .marca img { width: 34px; height: auto; }
        .app-contenido { padding-bottom: 48px; }
    </style>
</head>
<body>
    <a class="saltar" href="#contenido">Saltar al contenido</a>

       <div class="app-marco">
        <aside class="menu-lateral offcanvas-md offcanvas-start" tabindex="-1" id="menuLateral" aria-labelledby="tituloMenu">
            <div class="offcanvas-header d-md-none">
                <h2 class="offcanvas-title t-title-m" id="tituloMenu">Menú</h2>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#menuLateral" aria-label="Cerrar menú"></button>
            </div>
            <div class="offcanvas-body">
                <a class="marca d-none d-md-flex" href="<?= RAIZ . panel_de_rol($_SESSION['rol']) ?>">
                    <img src="<?= e($sitio['logo_url']) ?>" alt="">
                    <span><?= e($sitio['nombre']) ?></span>
                </a>

                            <div class="usuario">
                    <span class="circulo" aria-hidden="true"><?= e($inicialesMenu) ?></span>
                    <div>
                        <div class="t-body-m fw-semibold"><?= e($_SESSION['nombre']) ?></div>
                        <div class="rol"><?= $_SESSION['rol'] === 'PASAJERO' ? 'Pasajero' : 'Conductor' ?></div>
                    </div>
                </div>

                <nav aria-label="Menú principal">
                    <?php foreach ($opcionesApp as $op): ?>
                        <a href="<?= RAIZ . $op[3] ?>" class="enlace-menu <?= $op[0] === $paginaActiva ? 'active' : '' ?>"
                           <?= $op[0] === $paginaActiva ? 'aria-current="page"' : '' ?>><?= icono($op[2]) ?> <?= e($op[1]) ?></a>
                                        <?php endforeach; ?>
                </nav>

                            <div class="salir">
                    <a href="<?= RAIZ ?>logout.php" class="enlace-menu"><?= icono('logout') ?> Cerrar sesión</a>
                </div>
            </div>
       </aside>

          <div class="app-principal">
            <header class="barra-celular d-md-none">
                <div class="container-fluid px-3 d-flex align-items-center gap-2" style="min-height: 56px;">
                    <button class="btn btn-texto" type="button" data-bs-toggle="offcanvas" data-bs-target="#menuLateral" aria-controls="menuLateral" aria-label="Abrir menú">
                        <?= icono('menu') ?>
                    </button>
                    <a class="marca" href="<?= RAIZ . panel_de_rol($_SESSION['rol']) ?>">
                        <img src="<?= e($sitio['logo_url']) ?>" alt="">
                        <span><?= e($sitio['nombre']) ?></span>
                    </a>
                </div>
            </header>
            <main id="contenido">
                <div class="container app-contenido px-3 px-md-4" style="max-width: 960px;">
                    <?php mostrar_aviso(); ?>
                    <?php
                    // Avisos de la central sobre sus reportes (los mismos que llegan a la app).
                    // Se marcan como leídos al abrir «Mis reportes».
                    $avisosNuevos = [];
                    try {
                        $avisosNuevos = consultar($conexion, "SELECT a.titulo, a.mensaje, i.folio
                                                              FROM avisos a LEFT JOIN incidentes i ON i.id_incidente = a.id_incidente
                                                              WHERE a.id_usuario = ? AND a.leido = 0
                                                              ORDER BY a.id_aviso DESC LIMIT 3", "i", [$_SESSION['usuario_id']]);
                    } catch (Throwable $sinAvisos) {
                        $avisosNuevos = []; // la tabla avisos todavía no existe: la página sigue normal
                    }
                    $carpetaRol = ($_SESSION['rol'] === 'CONDUCTOR') ? 'conductor' : 'pasajero';
                    foreach ($avisosNuevos as $avisoNuevo): ?>
                        <div class="aviso aviso-info mb-3" role="status">
                            <?= icono('notifications') ?>
                            <div><strong><?= e($avisoNuevo['titulo']) ?>.</strong> <?= e($avisoNuevo['mensaje']) ?>
                                <a href="<?= RAIZ . $carpetaRol ?>/reportes.php<?= $avisoNuevo['folio'] ? '#' . e($avisoNuevo['folio']) : '' ?>">Ver reporte</a></div>
                        </div>
                    <?php endforeach; ?>
