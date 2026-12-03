<?php
// =====================================================================
// TaxiH-GO! Web · rastreo.php  (Central · Rastreo GPS en tiempo real)
// Súbelo a la raíz de la web:  public_html/webtaxihgo/rastreo.php
// Lo usan la BASE y el ADMINISTRADOR. Consulta la API cada 5 s:
//   rastreo_tiempo_real.php  → taxis conectados, viajes activos con su recorrido y emergencias
// Inicia sesión con la misma cuenta de la web (iniciar_sesion.php, plataforma WEB).
// =====================================================================
header("Cache-Control: no-store");
header("X-Frame-Options: SAMEORIGIN");
header("X-Content-Type-Options: nosniff");

// Dirección de la API (misma dominio). Cámbiala si la API se mueve de carpeta.
$API_URL = getenv("TAXIHGO_API_URL") ?: "/taxihgo/taxihgo_api/";
?>
<!doctype html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Rastreo en tiempo real · TaxiH-GO!</title>
    <link rel="icon" href="assets/img/favicon.png">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0..1,0&icon_names=check_circle,close,directions_car,error,local_taxi,location_on,logout,my_location,person,refresh,schedule,sos,trip_origin,visibility&display=block">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link rel="stylesheet" href="assets/css/taxihgo.css">
    <style>
        html, body { height: 100%; }
        body { background: var(--color-surface-c, #F2F4F7); }
        .rastreo { display: flex; flex-direction: column; height: 100vh; }
        .rastreo-barra { display: flex; align-items: center; gap: 12px; min-height: 64px; padding: 8px 20px; background: #fff; border-bottom: 1px solid var(--color-outline-v, #C4C6CF); }
        .rastreo-barra img { width: 40px; height: auto; }
        .rastreo-barra .titulo { font-weight: 700; font-size: 18px; }
        .rastreo-barra .meta { margin-left: auto; display: flex; align-items: center; gap: 6px; }
        .punto-vivo { width: 10px; height: 10px; border-radius: 50%; background: #2E7D32; box-shadow: 0 0 0 0 rgba(46,125,50,.6); animation: latido 2s infinite; }
        .punto-vivo.pausa { background: #9AA0A6; animation: none; }
        .punto-vivo.error { background: #B3261E; animation: none; }
        @keyframes latido { 0% { box-shadow: 0 0 0 0 rgba(46,125,50,.6); } 70% { box-shadow: 0 0 0 10px rgba(46,125,50,0); } 100% { box-shadow: 0 0 0 0 rgba(46,125,50,0); } }
        .kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; padding: 12px 20px; }
        .kpis .kpi { background: #fff; border: 1px solid #E5E7EB; border-radius: 16px; padding: 12px 16px; }
        .kpis .kpi .kpi-numero { font-size: 28px; line-height: 34px; }
        .kpi .muestra { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 6px; }
        .cuerpo { flex: 1; min-height: 0; display: flex; gap: 12px; padding: 0 20px 16px; }
        #mapa { flex: 1; min-width: 0; height: 100%; border-radius: 16px; border: 1px solid var(--color-outline-v, #C4C6CF); background: #E8EBEF; }
        .lateral { width: 380px; display: flex; flex-direction: column; background: #fff; border: 1px solid #E5E7EB; border-radius: 16px; overflow: hidden; }
        .lateral .chips { padding: 12px; border-bottom: 1px solid #E5E7EB; }
        .lateral .chip { cursor: pointer; }
        .lateral .contenido { flex: 1; overflow-y: auto; }
        .fila { padding: 12px 16px; border-bottom: 1px solid #EEF0F3; cursor: pointer; }
        .fila:hover { background: #F7F8FA; }
        .fila.sel { background: var(--color-brand-soft, #FDEBB3); }
        .fila .linea1 { display: flex; align-items: center; gap: 8px; font-weight: 600; }
        .fila .linea1 .estado { margin-left: auto; }
        .fila .detalle { font-size: 13px; color: var(--color-on-surface-v, #44474E); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .taxi-icono { display: flex; flex-direction: column; align-items: center; }
        .taxi-icono .burbuja { width: 34px; height: 34px; border-radius: 50%; display: flex; align-items: center; justify-content: center; border: 3px solid #fff; box-shadow: 0 1px 4px rgba(0,0,0,.4); }
        .taxi-icono .burbuja .material-symbols-outlined { font-size: 20px; font-variation-settings: 'FILL' 1; }
        .taxi-icono .numero { margin-top: 2px; background: #111; color: #fff; font-size: 11px; font-weight: 700; padding: 0 6px; border-radius: 6px; white-space: nowrap; }
        .taxi-disponible .burbuja { background: #2E7D32; color: #fff; }
        .taxi-ocupado .burbuja { background: #F1B919; color: #111; }
        .taxi-sinsenal .burbuja { background: #9AA0A6; color: #fff; }
        .taxi-seleccionado .burbuja { outline: 3px solid #17324D; }
        .sos-icono { width: 40px; height: 40px; border-radius: 50%; background: #B3261E; color: #fff; display: flex; align-items: center; justify-content: center; border: 3px solid #fff; animation: latidoRojo 1.2s infinite; }
        @keyframes latidoRojo { 0% { box-shadow: 0 0 0 0 rgba(179,38,30,.7); } 70% { box-shadow: 0 0 0 16px rgba(179,38,30,0); } 100% { box-shadow: 0 0 0 0 rgba(179,38,30,0); } }
        .leyenda { position: absolute; z-index: 500; bottom: 16px; left: 16px; background: #fff; border-radius: 12px; padding: 8px 12px; font-size: 12px; box-shadow: 0 1px 4px rgba(0,0,0,.2); }
        .leyenda span { display: inline-flex; align-items: center; gap: 4px; margin-right: 10px; }
        .leyenda i { display: inline-block; width: 10px; height: 10px; border-radius: 50%; }
        .leyenda .lin { width: 18px; height: 0; border-radius: 0; border-top: 3px solid #17324D; }
        .leyenda .lin.plan { border-top: 3px dashed #74777F; }
        .contenedor-mapa { position: relative; flex: 1; min-width: 0; display: flex; }
        #ingreso { max-width: 420px; margin: 10vh auto; }
        @media (max-width: 991px) {
            .kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .cuerpo { flex-direction: column; }
            .contenedor-mapa { min-height: 55vh; }
            .lateral { width: 100%; max-height: 45vh; }
        }
    </style>
</head>
<body>

<!-- ============================================================ Inicio de sesión -->
<main id="ingreso" class="d-none px-3">
    <div class="text-center mb-4">
        <img src="assets/img/logo.png" alt="TaxiH-GO!" width="96">
        <h1 class="t-headline-s mt-3 mb-1">Rastreo en tiempo real</h1>
        <p class="texto-secundario mb-0">Solo para la base y el administrador.</p>
    </div>
    <form id="formIngreso" class="card-suave p-4" novalidate>
        <div class="mb-3">
            <label for="correo" class="form-label">Correo electrónico</label>
            <input id="correo" type="email" class="form-control" autocomplete="username" required>
        </div>
        <div class="mb-3">
            <label for="contrasena" class="form-label">Contraseña</label>
            <input id="contrasena" type="password" class="form-control" autocomplete="current-password" required>
        </div>
        <div id="errorIngreso" class="aviso aviso-error mb-3 d-none" role="alert">
            <span class="material-symbols-outlined">error</span><span id="textoErrorIngreso"></span>
        </div>
        <button id="btnIngresar" type="submit" class="btn btn-principal w-100 btn-lg">Iniciar sesión</button>
    </form>
</main>

<!-- ============================================================ Panel de rastreo -->
<div id="panel" class="rastreo d-none">
    <header class="rastreo-barra">
        <img src="assets/img/logo.png" alt="">
        <span class="titulo">Rastreo en tiempo real</span>
        <div class="meta">
            <span id="puntoVivo" class="punto-vivo" aria-hidden="true"></span>
            <span id="actualizado" class="t-body-s texto-secundario">Conectando…</span>
            <button id="btnCentrar" class="btn-icono" title="Ver todo" aria-label="Ver todos los taxis"><span class="material-symbols-outlined">my_location</span></button>
            <button id="btnSalir" class="btn-icono" title="Cerrar sesión" aria-label="Cerrar sesión"><span class="material-symbols-outlined">logout</span></button>
        </div>
    </header>

    <div id="avisoEmergencias" class="aviso aviso-error mx-3 mt-3 d-none" role="alert">
        <span class="material-symbols-outlined">sos</span>
        <div id="listaEmergencias" class="flex-grow-1"></div>
    </div>

    <section class="kpis" aria-label="Resumen">
        <div class="kpi"><div class="kpi-numero" id="kDisponibles">–</div><div class="kpi-texto"><i class="muestra" style="background:#2E7D32"></i>Taxis disponibles</div></div>
        <div class="kpi"><div class="kpi-numero" id="kOcupados">–</div><div class="kpi-texto"><i class="muestra" style="background:#F1B919"></i>Taxis en viaje</div></div>
        <div class="kpi"><div class="kpi-numero" id="kSinSenal">–</div><div class="kpi-texto"><i class="muestra" style="background:#9AA0A6"></i>Sin señal GPS</div></div>
        <div class="kpi"><div class="kpi-numero" id="kViajes">–</div><div class="kpi-texto" id="kViajesTexto">Viajes activos</div></div>
        <div class="kpi"><div class="kpi-numero" id="kEmergencias">–</div><div class="kpi-texto">Emergencias (24 h)</div></div>
    </section>

    <div class="cuerpo">
        <div class="contenedor-mapa">
            <div id="mapa" role="application" aria-label="Mapa de taxis"></div>
            <div class="leyenda">
                <span><i style="background:#2E7D32"></i>Disponible</span>
                <span><i style="background:#F1B919"></i>En viaje</span>
                <span><i style="background:#9AA0A6"></i>Sin señal</span>
                <span><i class="lin"></i>Recorrido real</span>
                <span><i class="lin plan"></i>Ruta planeada</span>
            </div>
        </div>
        <aside class="lateral">
            <div class="chips">
                <button class="chip chip-activo" data-pestana="viajes"><span class="material-symbols-outlined">trip_origin</span>Viajes activos</button>
                <button class="chip" data-pestana="conductores"><span class="material-symbols-outlined">local_taxi</span>Taxis</button>
            </div>
            <div id="detalle" class="p-3 border-bottom d-none"></div>
            <div id="lista" class="contenido"></div>
        </aside>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script>
(function () {
    "use strict";
    var API = <?php echo json_encode($API_URL, JSON_UNESCAPED_SLASHES); ?>;
    var CLAVE_TOKEN = "taxihgo_rastreo_token";
    var SEGUNDOS = 5;
    var HUEJUTLA = [21.1404, -98.4197];

    var mapa = null, capaTaxis, capaViajes, capaEmergencias;
    var marcadoresTaxi = {};
    var datos = null, pestana = "viajes", seleccion = null, temporizador = null, encuadrado = false, ultimaOk = null;

    // ------------------------------------------------------------ utilidades
    function $(id) { return document.getElementById(id); }
    function esc(t) {
        return String(t === null || t === undefined ? "" : t)
            .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#39;");
    }
    function token() { return sessionStorage.getItem(CLAVE_TOKEN) || ""; }
    function hora(f) { return f ? String(f).substring(11, 16) : "—"; }
    function hace(seg) {
        if (seg === null || seg === undefined) return "sin reporte";
        if (seg < 60) return "hace " + seg + " s";
        if (seg < 3600) return "hace " + Math.floor(seg / 60) + " min";
        return "hace " + Math.floor(seg / 3600) + " h";
    }
    function claseEstado(e) {
        if (e === "EN_CURSO") return "estado-exito";
        if (e === "BUSCANDO") return "estado-neutro";
        return "estado-activo";
    }

    function llamar(archivo, opciones) {
        opciones = opciones || {};
        var cab = { "Accept": "application/json" };
        if (opciones.cuerpo) cab["Content-Type"] = "application/json";
        if (token()) cab["Authorization"] = "Bearer " + token();
        return fetch(API + archivo, {
            method: opciones.metodo || "GET",
            headers: cab,
            body: opciones.cuerpo ? JSON.stringify(opciones.cuerpo) : undefined,
            cache: "no-store"
        }).then(function (r) {
            return r.json().catch(function () { return { exito: false, mensaje: "Respuesta no válida del servidor." }; })
                .then(function (j) { j._http = r.status; return j; });
        });
    }

    // ------------------------------------------------------------ sesión
    function mostrarIngreso(mensaje) {
        detener();
        $("panel").classList.add("d-none");
        $("ingreso").classList.remove("d-none");
        if (mensaje) {
            $("textoErrorIngreso").textContent = mensaje;
            $("errorIngreso").classList.remove("d-none");
        }
    }

    $("formIngreso").addEventListener("submit", function (ev) {
        ev.preventDefault();
        var correo = $("correo").value.trim().toLowerCase();
        var contrasena = $("contrasena").value;
        $("errorIngreso").classList.add("d-none");
        if (!correo || !contrasena) {
            $("textoErrorIngreso").textContent = "Escribe tu correo y tu contraseña.";
            $("errorIngreso").classList.remove("d-none");
            return;
        }
        $("btnIngresar").disabled = true;
        $("btnIngresar").textContent = "Iniciando…";
        llamar("iniciar_sesion.php", { metodo: "POST", cuerpo: { correo: correo, contrasena: contrasena, plataforma: "WEB" } })
            .then(function (r) {
                if (!r.exito) throw new Error(r.mensaje || "Correo o contraseña incorrectos.");
                var rol = r.datos && r.datos.usuario ? r.datos.usuario.rol : "";
                if (rol !== "BASE" && rol !== "ADMINISTRADOR") {
                    sessionStorage.setItem(CLAVE_TOKEN, r.datos.token);
                    llamar("cerrar_sesion.php", { metodo: "POST" });
                    sessionStorage.removeItem(CLAVE_TOKEN);
                    throw new Error("Esta cuenta no tiene acceso desde aquí.");
                }
                sessionStorage.setItem(CLAVE_TOKEN, r.datos.token);
                $("contrasena").value = "";
                iniciarPanel();
            })
            .catch(function (e) {
                $("textoErrorIngreso").textContent = e.message || "No pudimos conectar con el servidor.";
                $("errorIngreso").classList.remove("d-none");
            })
            .then(function () {
                $("btnIngresar").disabled = false;
                $("btnIngresar").textContent = "Iniciar sesión";
            });
    });

    $("btnSalir").addEventListener("click", function () {
        llamar("cerrar_sesion.php", { metodo: "POST" }).catch(function () {});
        sessionStorage.removeItem(CLAVE_TOKEN);
        mostrarIngreso();
    });

    // ------------------------------------------------------------ mapa
    function iniciarMapa() {
        if (mapa) return;
        mapa = L.map("mapa", { zoomControl: true }).setView(HUEJUTLA, 14);
        L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
            maxZoom: 19,
            attribution: "&copy; <a href=\"https://www.openstreetmap.org/copyright\">OpenStreetMap</a>"
        }).addTo(mapa);
        capaViajes = L.layerGroup().addTo(mapa);
        capaTaxis = L.layerGroup().addTo(mapa);
        capaEmergencias = L.layerGroup().addTo(mapa);
    }

    function iconoTaxi(c, seleccionado) {
        var clase = c.sin_senal ? "taxi-sinsenal" : (c.disponibilidad === "OCUPADO" ? "taxi-ocupado" : "taxi-disponible");
        return L.divIcon({
            className: "",
            iconSize: [60, 52],
            iconAnchor: [30, 20],
            html: "<div class=\"taxi-icono " + clase + (seleccionado ? " taxi-seleccionado" : "") + "\">" +
                "<div class=\"burbuja\"><span class=\"material-symbols-outlined\">local_taxi</span></div>" +
                "<div class=\"numero\">" + esc(c.numero_economico || "s/n") + "</div></div>"
        });
    }

    function dibujarTaxis() {
        var vistos = {};
        (datos.conductores || []).forEach(function (c) {
            if (c.lat === null || c.lng === null) return;
            vistos[c.id_usuario] = true;
            var sel = seleccion && ((seleccion.tipo === "taxi" && seleccion.id === c.id_usuario) ||
                (seleccion.tipo === "viaje" && c.id_viaje === seleccion.id));
            var m = marcadoresTaxi[c.id_usuario];
            if (!m) {
                m = L.marker([c.lat, c.lng], { icon: iconoTaxi(c, sel), zIndexOffset: 500 });
                m.on("click", function () { seleccionar("taxi", c.id_usuario, true); });
                m.addTo(capaTaxis);
                marcadoresTaxi[c.id_usuario] = m;
            } else {
                m.setLatLng([c.lat, c.lng]);   // el taxi se mueve sin parpadear
                m.setIcon(iconoTaxi(c, sel));
            }
            m.bindTooltip(esc(c.nombre) + " · " + esc(c.placas || "") + "<br>" + hace(c.segundos_sin_reportar), { direction: "top", offset: [0, -18] });
        });
        Object.keys(marcadoresTaxi).forEach(function (id) {
            if (!vistos[id]) { capaTaxis.removeLayer(marcadoresTaxi[id]); delete marcadoresTaxi[id]; }
        });
    }

    function dibujarViajes() {
        capaViajes.clearLayers();
        (datos.viajes || []).forEach(function (v) {
            var sel = seleccion && seleccion.tipo === "viaje" && seleccion.id === v.id_viaje;
            var tenue = seleccion && !sel;
            // Ruta planeada (OSRM) en gris punteado: viene [lng, lat]
            var plan = (v.ruta || []).filter(function (p) { return p && p.length >= 2; }).map(function (p) { return [p[1], p[0]]; });
            if (plan.length >= 2) {
                L.polyline(plan, { color: "#74777F", weight: 3, dashArray: "6 8", opacity: tenue ? 0.3 : 0.9 }).addTo(capaViajes);
            }
            // Recorrido real del taxi (ubicaciones_viaje) en azul noche
            var real = (v.recorrido || []).map(function (p) { return [p[1], p[0]]; });
            if (real.length >= 2) {
                L.polyline(real, { color: "#17324D", weight: sel ? 6 : 4, opacity: tenue ? 0.35 : 0.95 }).addTo(capaViajes);
            }
            L.marker([v.origen.lat, v.origen.lng], {
                icon: L.divIcon({ className: "", iconSize: [20, 20], iconAnchor: [10, 10], html: "<div class=\"marcador-origen\"></div>" }),
                opacity: tenue ? 0.4 : 1
            }).bindTooltip("Recogida: " + esc(v.origen.direccion)).on("click", function () { seleccionar("viaje", v.id_viaje, true); }).addTo(capaViajes);
            L.marker([v.destino.lat, v.destino.lng], {
                icon: L.divIcon({ className: "", iconSize: [40, 40], iconAnchor: [20, 38], html: "<div class=\"marcador-destino\"><span class=\"material-symbols-outlined\">location_on</span></div>" }),
                opacity: tenue ? 0.4 : 1
            }).bindTooltip("Destino: " + esc(v.destino.direccion)).on("click", function () { seleccionar("viaje", v.id_viaje, true); }).addTo(capaViajes);
        });
    }

    function dibujarEmergencias() {
        capaEmergencias.clearLayers();
        var lista = datos.emergencias || [];
        $("avisoEmergencias").classList.toggle("d-none", lista.length === 0);
        $("listaEmergencias").innerHTML = lista.map(function (e) {
            return "<div><strong>Alerta " + esc(e.folio) + "</strong> · viaje " + esc(e.folio_viaje) + " · " + esc(e.reporta) +
                " · tel. " + esc(e.telefono) + " · " + hora(e.fecha) +
                " <a href=\"#\" data-viaje=\"" + e.id_viaje + "\">Ver en el mapa</a></div>";
        }).join("");
        lista.forEach(function (e) {
            if (e.lat === null || e.lng === null) return;
            L.marker([e.lat, e.lng], {
                zIndexOffset: 1000,
                icon: L.divIcon({ className: "", iconSize: [40, 40], iconAnchor: [20, 20], html: "<div class=\"sos-icono\"><span class=\"material-symbols-outlined\">sos</span></div>" })
            }).bindTooltip("Emergencia " + esc(e.folio) + " · " + esc(e.reporta)).addTo(capaEmergencias);
        });
    }

    $("listaEmergencias").addEventListener("click", function (ev) {
        var a = ev.target.closest("a[data-viaje]");
        if (!a) return;
        ev.preventDefault();
        cambiarPestana("viajes");
        seleccionar("viaje", parseInt(a.getAttribute("data-viaje"), 10), true);
    });

    // ------------------------------------------------------------ lista lateral
    function cambiarPestana(nueva) {
        pestana = nueva;
        document.querySelectorAll("[data-pestana]").forEach(function (b) {
            b.classList.toggle("chip-activo", b.getAttribute("data-pestana") === nueva);
        });
        pintarLista();
    }
    document.querySelectorAll("[data-pestana]").forEach(function (b) {
        b.addEventListener("click", function () { cambiarPestana(b.getAttribute("data-pestana")); });
    });

    function pintarLista() {
        if (!datos) return;
        var html = "";
        if (pestana === "viajes") {
            var vs = datos.viajes || [];
            if (!vs.length) html = "<div class=\"vacio\"><span class=\"material-symbols-outlined\">trip_origin</span>No hay viajes activos en este momento.</div>";
            vs.forEach(function (v) {
                var sel = seleccion && seleccion.tipo === "viaje" && seleccion.id === v.id_viaje;
                html += "<div class=\"fila" + (sel ? " sel" : "") + "\" data-tipo=\"viaje\" data-id=\"" + v.id_viaje + "\">" +
                    "<div class=\"linea1\">" + esc(v.folio) + "<span class=\"estado " + claseEstado(v.estado) + "\">" + esc(v.estado_texto) + "</span></div>" +
                    "<div class=\"detalle\">" + esc(v.pasajero) + (v.conductor ? " · taxi " + esc(v.numero_economico || "") + " (" + esc(v.conductor) + ")" : " · sin taxi") + "</div>" +
                    "<div class=\"detalle\">" + esc(v.origen.direccion) + " → " + esc(v.destino.direccion) + "</div></div>";
            });
        } else {
            var cs = datos.conductores || [];
            if (!cs.length) html = "<div class=\"vacio\"><span class=\"material-symbols-outlined\">local_taxi</span>No hay taxis conectados.</div>";
            cs.forEach(function (c) {
                var sel = seleccion && seleccion.tipo === "taxi" && seleccion.id === c.id_usuario;
                var est = c.sin_senal ? ["estado-neutro", "Sin señal"] : (c.disponibilidad === "OCUPADO" ? ["estado-activo", "En viaje"] : ["estado-exito", "Disponible"]);
                html += "<div class=\"fila" + (sel ? " sel" : "") + "\" data-tipo=\"taxi\" data-id=\"" + c.id_usuario + "\">" +
                    "<div class=\"linea1\">Taxi " + esc(c.numero_economico || "s/n") + "<span class=\"estado " + est[0] + "\">" + est[1] + "</span></div>" +
                    "<div class=\"detalle\">" + esc(c.nombre) + " · " + esc(c.placas || "") + " · " + esc(c.vehiculo || "") + "</div>" +
                    "<div class=\"detalle\">GPS " + hace(c.segundos_sin_reportar) + "</div></div>";
            });
        }
        $("lista").innerHTML = html;
    }

    $("lista").addEventListener("click", function (ev) {
        var f = ev.target.closest(".fila");
        if (!f) return;
        seleccionar(f.getAttribute("data-tipo"), parseInt(f.getAttribute("data-id"), 10), true);
    });

    function buscarViaje(id) { return (datos.viajes || []).filter(function (v) { return v.id_viaje === id; })[0] || null; }
    function buscarTaxi(id) { return (datos.conductores || []).filter(function (c) { return c.id_usuario === id; })[0] || null; }

    function seleccionar(tipo, id, enfocar) {
        if (seleccion && seleccion.tipo === tipo && seleccion.id === id && enfocar) {
            seleccion = null;   // segundo clic: quita la selección
        } else {
            seleccion = { tipo: tipo, id: id };
        }
        redibujar();
        if (seleccion && enfocar) enfocarSeleccion();
    }

    function enfocarSeleccion() {
        if (!seleccion || !mapa) return;
        var puntos = [];
        if (seleccion.tipo === "viaje") {
            var v = buscarViaje(seleccion.id);
            if (!v) return;
            puntos.push([v.origen.lat, v.origen.lng], [v.destino.lat, v.destino.lng]);
            (v.recorrido || []).forEach(function (p) { puntos.push([p[1], p[0]]); });
            var t = v.id_conductor ? buscarTaxi(v.id_conductor) : null;
            if (t && t.lat !== null) puntos.push([t.lat, t.lng]);
        } else {
            var c = buscarTaxi(seleccion.id);
            if (!c || c.lat === null) return;
            mapa.setView([c.lat, c.lng], Math.max(mapa.getZoom(), 16));
            return;
        }
        if (puntos.length) mapa.fitBounds(L.latLngBounds(puntos), { padding: [48, 48], maxZoom: 17 });
    }

    function pintarDetalle() {
        var d = $("detalle");
        if (!seleccion) { d.classList.add("d-none"); return; }
        var html = "";
        if (seleccion.tipo === "viaje") {
            var v = buscarViaje(seleccion.id);
            if (!v) { seleccion = null; d.classList.add("d-none"); return; }
            html = "<div class=\"d-flex align-items-center mb-2\"><strong>" + esc(v.folio) + "</strong>" +
                "<span class=\"estado ms-2 " + claseEstado(v.estado) + "\">" + esc(v.estado_texto) + "</span>" +
                "<button class=\"btn-icono ms-auto\" data-cerrar aria-label=\"Cerrar\"><span class=\"material-symbols-outlined\">close</span></button></div>" +
                "<div class=\"meta\">Pasajero</div><div>" + esc(v.pasajero) + " · " + esc(v.telefono_pasajero || "") + "</div>" +
                "<div class=\"meta mt-2\">Taxi</div><div>" + (v.conductor ? esc(v.numero_economico) + " · " + esc(v.placas) + " · " + esc(v.conductor) : "Buscando taxi…") + "</div>" +
                "<div class=\"meta mt-2\">Recogida → destino</div><div>" + esc(v.origen.direccion) + "<br>→ " + esc(v.destino.direccion) + "</div>" +
                (v.referencia ? "<div class=\"meta mt-2\">Referencia</div><div>" + esc(v.referencia) + "</div>" : "") +
                "<div class=\"meta mt-2\">Horario</div><div>Pedido " + hora(v.fecha_solicitud) + " · asignado " + hora(v.fecha_asignacion) +
                " · llegó " + hora(v.fecha_llegada) + " · abordó " + hora(v.fecha_inicio) + "</div>" +
                "<div class=\"meta mt-2\">PIN de abordaje</div><div>" +
                (v.pin_verificado ? "<span class=\"estado estado-exito\">Verificado</span>" :
                    (v.pin_intentos > 0 ? "<span class=\"estado estado-error\">" + v.pin_intentos + " intento(s) fallido(s)</span>" : "<span class=\"estado estado-neutro\">Pendiente</span>")) +
                "</div><div class=\"meta mt-2\">Tarifa estimada</div><div>$" + esc(v.tarifa) + " · " + (v.recorrido || []).length + " puntos GPS</div>";
        } else {
            var c = buscarTaxi(seleccion.id);
            if (!c) { seleccion = null; d.classList.add("d-none"); return; }
            html = "<div class=\"d-flex align-items-center mb-2\"><strong>Taxi " + esc(c.numero_economico || "s/n") + "</strong>" +
                "<button class=\"btn-icono ms-auto\" data-cerrar aria-label=\"Cerrar\"><span class=\"material-symbols-outlined\">close</span></button></div>" +
                "<div class=\"meta\">Conductor</div><div>" + esc(c.nombre) + " · " + esc(c.telefono || "") + "</div>" +
                "<div class=\"meta mt-2\">Vehículo</div><div>" + esc(c.vehiculo || "") + " " + esc(c.color || "") + " · " + esc(c.placas || "") + "</div>" +
                "<div class=\"meta mt-2\">Última ubicación</div><div>" + (c.lat !== null ? c.lat.toFixed(5) + ", " + c.lng.toFixed(5) : "—") + " · " + hace(c.segundos_sin_reportar) + "</div>" +
                (c.id_viaje ? "<div class=\"mt-2\"><a href=\"#\" data-ver-viaje=\"" + c.id_viaje + "\">Ver su viaje activo</a></div>" : "");
        }
        d.innerHTML = html;
        d.classList.remove("d-none");
    }

    $("detalle").addEventListener("click", function (ev) {
        if (ev.target.closest("[data-cerrar]")) { seleccion = null; redibujar(); return; }
        var a = ev.target.closest("[data-ver-viaje]");
        if (a) { ev.preventDefault(); cambiarPestana("viajes"); seleccionar("viaje", parseInt(a.getAttribute("data-ver-viaje"), 10), true); }
    });

    $("btnCentrar").addEventListener("click", function () { seleccion = null; redibujar(); encuadrarTodo(); });

    function encuadrarTodo() {
        var puntos = [];
        (datos && datos.conductores || []).forEach(function (c) { if (c.lat !== null) puntos.push([c.lat, c.lng]); });
        (datos && datos.viajes || []).forEach(function (v) { puntos.push([v.origen.lat, v.origen.lng]); });
        if (puntos.length) mapa.fitBounds(L.latLngBounds(puntos), { padding: [48, 48], maxZoom: 16 });
        else mapa.setView(HUEJUTLA, 14);
    }

    function redibujar() {
        if (!datos) return;
        dibujarViajes();
        dibujarTaxis();
        dibujarEmergencias();
        pintarLista();
        pintarDetalle();
    }

    // ------------------------------------------------------------ consulta periódica
    function pintarResumen(r) {
        $("kDisponibles").textContent = r.disponibles;
        $("kOcupados").textContent = r.ocupados;
        $("kSinSenal").textContent = r.sin_senal;
        $("kViajes").textContent = r.viajes_activos;
        $("kViajesTexto").textContent = "Viajes activos" + (r.buscando ? " · " + r.buscando + " buscando taxi" : "");
        $("kEmergencias").textContent = r.emergencias;
    }

    function consultar() {
        var extra = seleccion && seleccion.tipo === "viaje" ? "?id_viaje=" + seleccion.id : "";
        return llamar("rastreo_tiempo_real.php" + extra).then(function (r) {
            if (r._http === 401 || r._http === 403) {
                sessionStorage.removeItem(CLAVE_TOKEN);
                mostrarIngreso(r.mensaje);
                return;
            }
            if (!r.exito) throw new Error(r.mensaje);
            datos = r.datos;
            ultimaOk = Date.now();
            pintarResumen(datos.resumen);
            redibujar();
            if (!encuadrado) { encuadrado = true; encuadrarTodo(); }
            $("puntoVivo").className = "punto-vivo";
            $("actualizado").textContent = "En vivo · " + datos.hora_servidor.substring(11, 19) +
                (datos.rastro_habilitado ? "" : " · falta correr la migración 01 (sin recorrido)");
        }).catch(function () {
            $("puntoVivo").className = "punto-vivo error";
            $("actualizado").textContent = "Sin conexión · reintentando" + (ultimaOk ? " (último dato " + hace(Math.round((Date.now() - ultimaOk) / 1000)) + ")" : "");
        });
    }

    function ciclo() {
        consultar().then(function () {
            if (temporizador !== null) temporizador = setTimeout(ciclo, SEGUNDOS * 1000);
        });
    }
    function iniciarCiclo() { detener(); temporizador = 0; ciclo(); }
    function detener() { if (temporizador) clearTimeout(temporizador); temporizador = null; }

    // Si la pestaña no está visible no se consulta (ahorra datos al servidor)
    document.addEventListener("visibilitychange", function () {
        if ($("panel").classList.contains("d-none")) return;
        if (document.hidden) {
            detener();
            $("puntoVivo").className = "punto-vivo pausa";
            $("actualizado").textContent = "En pausa";
        } else {
            iniciarCiclo();
        }
    });

    function iniciarPanel() {
        $("ingreso").classList.add("d-none");
        $("panel").classList.remove("d-none");
        iniciarMapa();
        setTimeout(function () { mapa.invalidateSize(); }, 50);
        iniciarCiclo();
    }

    if (token()) iniciarPanel(); else mostrarIngreso();
})();
</script>
</body>
</html>
