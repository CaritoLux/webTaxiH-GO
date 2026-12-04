// =====================================================================
//  Módulo Taxis de la base (base/taxis.php y base/taxi.php).
//  Usa las funciones de mapas.js. Cada 10 segundos le pregunta a
//  taxis_ubicaciones.php dónde está cada taxi y lo mueve en el mapa
//  sin recargar la página.
// =====================================================================
const SEGUNDOS_ACTUALIZAR = 10;

// Escapa un texto antes de ponerlo dentro del HTML de un marcador
function escapar(texto) {
    const caja = document.createElement('div');
    caja.textContent = texto ?? '';
    return caja.innerHTML;
}

// Taxi en el mapa: círculo del color de su estado y su número económico abajo
function iconoTaxi(taxi) {
    return L.divIcon({
        className: '',
        html: '<div class="marcador-taxi taxi-' + taxi.estado_clase + '">' +
              '<div class="burbuja"><span class="material-symbols-outlined" aria-hidden="true">local_taxi</span></div>' +
              '<div class="numero">' + escapar(taxi.numero) + '</div></div>',
        iconSize: [60, 52],
        iconAnchor: [30, 20]
    });
}

// Pide las ubicaciones, se las da a alRecibir(lista) y escribe la hora en cajaHora
function pedirUbicaciones(url, alRecibir, cajaHora) {
    fetch(url, { cache: 'no-store', credentials: 'same-origin' })
        .then(function (respuesta) {
            // Si la sesión terminó, el servidor manda al login en lugar del JSON
            if (respuesta.redirected) {
                throw new Error('sesion');
            }
            return respuesta.json();
        })
        .then(function (datos) {
            alRecibir(datos.taxis);
            cajaHora.textContent = 'En vivo · actualizado a las ' + new Date().toLocaleTimeString('es-MX');
        })
        .catch(function (error) {
            cajaHora.textContent = error.message === 'sesion'
                ? 'Tu sesión terminó. Vuelve a iniciar sesión.'
                : 'Sin conexión. Se vuelve a intentar en ' + SEGUNDOS_ACTUALIZAR + ' s.';
        });
}

// Pide las ubicaciones ahora y luego cada 10 s (si la pestaña está a la vista)
function actualizarCada10s(url, alRecibir, cajaHora) {
    pedirUbicaciones(url, alRecibir, cajaHora);
    setInterval(function () {
        if (!document.hidden) {
            pedirUbicaciones(url, alRecibir, cajaHora);
        }
    }, SEGUNDOS_ACTUALIZAR * 1000);
}


// ---------------------------------------------- taxis.php: todos los taxis
const cajaTaxis = document.getElementById('mapaTaxis');

if (cajaTaxis) {
    const mapa = crearMapa('mapaTaxis', HUEJUTLA, 14);
    const marcadores = {};
    const filas = {};
    let primeraVez = true;

    // Solo se dibujan los taxis que están en la tabla (respeta el filtro y la búsqueda)
    document.querySelectorAll('tr[data-taxi]').forEach(function (fila) {
        filas[fila.dataset.taxi] = fila;
    });

    function mostrarTaxis(lista) {
        const puntos = [];
        lista.forEach(function (t) {
            const fila = filas[t.id];
            if (!fila) {
                return;
            }
            // Fila de la tabla: estado y hace cuánto mandó su ubicación
            const etiqueta = fila.querySelector('[data-campo="estado"]');
            etiqueta.textContent = t.estado_texto;
            etiqueta.className = 'estado estado-' + t.estado_clase;
            fila.querySelector('[data-campo="senal"]').textContent = t.senal;
            if (String(t.id_viaje ?? '') !== fila.dataset.viaje) {
                document.getElementById('avisoCambios').classList.remove('d-none');
            }

            // Marcador del taxi
            if (t.lat === null) {
                return;
            }
            puntos.push([t.lat, t.lng]);
            if (!marcadores[t.id]) {
                marcadores[t.id] = L.marker([t.lat, t.lng], { icon: iconoTaxi(t), title: 'Taxi ' + t.numero, riseOnHover: true })
                    .addTo(mapa)
                    .on('click', function () { window.location.href = 'taxi.php?id=' + t.id; });
            } else {
                marcadores[t.id].setLatLng([t.lat, t.lng]).setIcon(iconoTaxi(t));
            }
            marcadores[t.id].bindTooltip('Taxi ' + escapar(t.numero) + ' · ' + escapar(t.conductor) +
                '<br>' + escapar(t.estado_texto) + ' · ' + escapar(t.senal), { direction: 'top', offset: [0, -18] });
        });

        // La primera vez el mapa se acomoda para que se vean todos
        if (primeraVez && puntos.length) {
            mapa.fitBounds(L.latLngBounds(puntos), { padding: [48, 48], maxZoom: 16 });
        }
        primeraVez = false;
    }

    actualizarCada10s(cajaTaxis.dataset.url, mostrarTaxis, document.getElementById('estadoMapa'));
}


// ---------------------------------------------- taxi.php: un taxi ahora
const cajaTaxi = document.getElementById('mapaTaxi');

if (cajaTaxi) {
    const taxi = JSON.parse(cajaTaxi.dataset.taxi);
    const viaje = JSON.parse(cajaTaxi.dataset.viaje);
    const recorrido = JSON.parse(cajaTaxi.dataset.recorrido);
    const mapa = crearMapa('mapaTaxi', taxi.lat !== null ? [taxi.lat, taxi.lng] : HUEJUTLA, 16);
    const puntos = [];

    // Por dónde ha andado desde que se conectó (o antes de desconectarse)
    const linea = L.polyline(recorrido, { color: '#17324D', weight: 4, opacity: 0.8 }).addTo(mapa);
    recorrido.forEach(function (p) { puntos.push(p); });

    // El viaje que lleva: ruta, recogida y destino
    if (viaje) {
        if (viaje.ruta.length >= 2) {
            L.polyline(viaje.ruta, { color: '#74777F', weight: 4, dashArray: '6 8' }).addTo(mapa);
        }
        L.marker(viaje.origen, { icon: iconoOrigen(), keyboard: false }).bindTooltip('Recogida').addTo(mapa);
        L.marker(viaje.destino, { icon: iconoDestino(), keyboard: false }).bindTooltip('Destino').addTo(mapa);
        puntos.push(viaje.origen, viaje.destino);
    }

    let marcador = null;
    if (taxi.lat !== null) {
        marcador = L.marker([taxi.lat, taxi.lng], { icon: iconoTaxi(taxi), title: 'Taxi ' + taxi.numero, zIndexOffset: 500 }).addTo(mapa);
        puntos.push([taxi.lat, taxi.lng]);
    }
    if (puntos.length > 1) {
        mapa.fitBounds(L.latLngBounds(puntos), { padding: [40, 40], maxZoom: 17 });
    }

    function mostrarTaxi(lista) {
        const t = lista[0];
        if (!t) {
            return;
        }
        if (t.lat !== null) {
            if (!marcador) {
                marcador = L.marker([t.lat, t.lng], { icon: iconoTaxi(t), title: 'Taxi ' + t.numero, zIndexOffset: 500 }).addTo(mapa);
            } else {
                marcador.setLatLng([t.lat, t.lng]).setIcon(iconoTaxi(t));
            }
            // Mientras esté conectado, su recorrido crece con cada ubicación nueva
            if (t.estado !== 'DESCONECTADO') {
                linea.addLatLng([t.lat, t.lng]);
            }
        }
        const senal = document.getElementById('senalTaxi');
        if (senal) {
            senal.textContent = t.senal;
        }
        const etiqueta = document.querySelector('#estadoTaxi [data-campo="estado"]');
        etiqueta.textContent = t.estado_texto;
        etiqueta.className = 'estado estado-' + t.estado_clase;

        // Si empezó o terminó un viaje, o se conectó o desconectó, se avisa para recargar
        if (t.id_viaje !== taxi.id_viaje || (t.estado === 'DESCONECTADO') !== (taxi.estado === 'DESCONECTADO')) {
            document.getElementById('avisoCambios').classList.remove('d-none');
        }
    }

    actualizarCada10s(cajaTaxi.dataset.url, mostrarTaxi, document.getElementById('estadoMapa'));
}


// ---------------------------------------------- taxi.php: historial
const cajaHistorial = document.getElementById('mapaHistorial');

if (cajaHistorial) {
    const recorridos = JSON.parse(cajaHistorial.dataset.recorridos);
    const viajes = JSON.parse(cajaHistorial.dataset.viajes);
    const lugares = JSON.parse(cajaHistorial.dataset.lugares);
    const mapa = crearMapa('mapaHistorial', HUEJUTLA, 14);
    const capaRecorridos = L.layerGroup().addTo(mapa);
    const capaViajes = L.layerGroup().addTo(mapa);
    const capaLugares = L.layerGroup().addTo(mapa);
    const todos = [];
    const lineaViaje = {};
    const posicionLugar = {};
    let resaltado = null;

    // Recorridos GPS: una línea por tramo
    recorridos.forEach(function (tramo) {
        L.polyline(tramo, { color: '#17324D', weight: 3, opacity: 0.55 }).addTo(capaRecorridos);
        tramo.forEach(function (p) { todos.push(p); });
    });

    // Viajes: ruta, dónde recogió y dónde dejó al pasajero
    viajes.forEach(function (v) {
        const texto = escapar(v.folio) + ' · ' + escapar(v.pasajero) + '<br>' + escapar(v.fecha);
        if (v.ruta.length >= 2) {
            L.polyline(v.ruta, { color: '#74777F', weight: 3, dashArray: '6 8' }).addTo(capaViajes);
        }
        L.marker(v.origen, { icon: iconoOrigen(), keyboard: false }).bindTooltip('Recogió: ' + texto).addTo(capaViajes);
        L.marker(v.destino, { icon: iconoDestino(), keyboard: false }).bindTooltip('Destino: ' + texto).addTo(capaViajes);
        // Para resaltarlo: el recorrido real del taxi, si no, la ruta planeada
        // y si tampoco hay, una línea de la recogida al destino
        if (v.real.length >= 2) {
            lineaViaje[v.id] = v.real;
        } else if (v.ruta.length >= 2) {
            lineaViaje[v.id] = v.ruta;
        } else {
            lineaViaje[v.id] = [v.origen, v.destino];
        }
        todos.push(v.origen, v.destino);
    });

    // Lugares donde más se detiene, con el mismo número de la lista
    lugares.forEach(function (l) {
        L.marker([l.lat, l.lng], {
            icon: L.divIcon({ className: '', html: '<div class="punto-lugar">' + l.n + '</div>', iconSize: [28, 28], iconAnchor: [14, 14] }),
            keyboard: false
        }).bindTooltip('Lugar ' + l.n + ' · ' + escapar(l.tiempo)).addTo(capaLugares);
        posicionLugar[l.n] = [l.lat, l.lng];
        todos.push([l.lat, l.lng]);
    });

    // Cuadros para mostrar u ocultar cada capa
    L.control.layers(null, {
        'Recorridos GPS': capaRecorridos,
        'Viajes': capaViajes,
        'Lugares donde se detiene': capaLugares
    }, { collapsed: false }).addTo(mapa);

    if (todos.length) {
        mapa.fitBounds(L.latLngBounds(todos), { padding: [40, 40], maxZoom: 16 });
    }

    // Botón "Ver en el mapa" de cada viaje: resalta su ruta y la centra
    document.querySelectorAll('[data-ver-viaje]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            const puntos = lineaViaje[boton.dataset.verViaje];
            if (resaltado) {
                mapa.removeLayer(resaltado);
            }
            resaltado = L.polyline(puntos, { color: '#F1B919', weight: 7, opacity: 0.9 }).addTo(mapa);
            mapa.fitBounds(L.latLngBounds(puntos), { padding: [40, 40], maxZoom: 17 });
            cajaHistorial.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });

    // Botón "Ver en el mapa" de cada lugar
    document.querySelectorAll('[data-ver-lugar]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            mapa.setView(posicionLugar[boton.dataset.verLugar], 17);
            cajaHistorial.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });
}
