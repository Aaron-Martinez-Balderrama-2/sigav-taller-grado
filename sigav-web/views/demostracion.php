<?php
/**
 * SIGAV-UAGRM | Módulo de Demostración y Pruebas IA
 * Permite ejecutar la inferencia YOLOv8 ONNX sobre imágenes de prueba,
 * subir fotos personalizadas o activar la cámara del celular/laptop en vivo.
 * Totalmente compatible con Modo Claro, Modo Oscuro y dispositivos móviles.
 */
require_once __DIR__ . '/../includes/header.php';
?>

<div class="demo-container">
    <div class="demo-header">
        <div>
            <h2 class="demo-title">
                <span class="demo-title-icon"><?php echo sigav_icon('cpu', 26); ?></span>
                Demostración de Modelos IA (YOLOv8 + OCR)
            </h2>
            <p class="demo-subtitle">
                Detección inteligente de vehículos, personas/choferes, placas bolivianas y cruce con el Padrón Institucional.
            </p>
        </div>
        <div>
            <label class="demo-auto-toggle" for="chkAutoRegistrar">
                <input type="checkbox" id="chkAutoRegistrar" checked>
                <span>Registrar en Bitácora en Vivo</span>
            </label>
        </div>
    </div>

    <!-- Pestañas de Selección de Modo -->
    <div class="demo-tabs" role="tablist">
        <button type="button" class="demo-tab active" id="tabBtnMuestras" onclick="cambiarPestana('muestras')">
            <?php echo sigav_icon('image', 16); ?> Fotos de Muestra
        </button>
        <button type="button" class="demo-tab" id="tabBtnUpload" onclick="cambiarPestana('upload')">
            <?php echo sigav_icon('upload', 16); ?> Subir Archivo
        </button>
        <button type="button" class="demo-tab" id="tabBtnCamara" onclick="cambiarPestana('camara')">
            <?php echo sigav_icon('camera', 16); ?> Cámara Móvil / En Vivo
        </button>
    </div>

    <!-- PESTAÑA 1: FOTOS DE MUESTRA -->
    <div id="panelMuestras" class="demo-panel">
        <div class="demo-samples-grid">
            <div class="demo-sample-card">
                <div class="demo-sample-thumb">
                    <img src="../assets/demo_samples/foto.jpg" alt="Muestra 1 - Patrulla en vía">
                </div>
                <div class="demo-sample-body">
                    <h4>Muestra 1: Automóvil y Peatón</h4>
                    <p class="demo-sample-desc">Vehículo en vía pública con placa posterior y peatón próximo.</p>
                    <button type="button" class="btn btn-primary btn-sm" onclick="procesarMuestra('foto.jpg')">
                        <?php echo sigav_icon('zap', 14); ?> Procesar con IA
                    </button>
                </div>
            </div>

            <div class="demo-sample-card">
                <div class="demo-sample-thumb">
                    <img src="../assets/demo_samples/foto2.jpg" alt="Muestra 2 - Vehículo en carril">
                </div>
                <div class="demo-sample-body">
                    <h4>Muestra 2: Ingreso Frontal</h4>
                    <p class="demo-sample-desc">Vehículo ingresando por carril amarillo de acceso.</p>
                    <button type="button" class="btn btn-primary btn-sm" onclick="procesarMuestra('foto2.jpg')">
                        <?php echo sigav_icon('zap', 14); ?> Procesar con IA
                    </button>
                </div>
            </div>

            <div class="demo-sample-card">
                <div class="demo-sample-thumb">
                    <img src="../assets/demo_samples/foto3.jpg" alt="Muestra 3 - Tránsito mixto">
                </div>
                <div class="demo-sample-body">
                    <h4>Muestra 3: Tránsito Mixto</h4>
                    <p class="demo-sample-desc">Vehículo pesado, motocicletas y control peatonal.</p>
                    <button type="button" class="btn btn-primary btn-sm" onclick="procesarMuestra('foto3.jpg')">
                        <?php echo sigav_icon('zap', 14); ?> Procesar con IA
                    </button>
                </div>
            </div>

            <div class="demo-sample-card">
                <div class="demo-sample-thumb">
                    <img src="../assets/demo_samples/foto4.jpg" alt="Muestra 4 - Motocicletas">
                </div>
                <div class="demo-sample-body">
                    <h4>Muestra 4: Motocicletas</h4>
                    <p class="demo-sample-desc">Detección de motos, conductor y placa de 2 ruedas.</p>
                    <button type="button" class="btn btn-primary btn-sm" onclick="procesarMuestra('foto4.jpg')">
                        <?php echo sigav_icon('zap', 14); ?> Procesar con IA
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- PESTAÑA 2: SUBIR ARCHIVO -->
    <div id="panelUpload" class="demo-panel" style="display:none;">
        <div class="demo-upload-zone">
            <div class="demo-upload-icon"><?php echo sigav_icon('upload', 42); ?></div>
            <h3>Seleccionar o subir fotografía</h3>
            <p>Formatos soportados: JPG, PNG, WEBP (fotos de autos, motos, bicicletas o placas)</p>
            <input type="file" id="fileInputUpload" accept="image/*" style="display:none;" onchange="procesarArchivoSubido(this)">
            <button type="button" class="btn btn-primary" onclick="document.getElementById('fileInputUpload').click()">
                <?php echo sigav_icon('image', 16); ?> Elegir Imagen desde el Dispositivo
            </button>
        </div>
    </div>

    <!-- PESTAÑA 3: CÁMARA MÓVIL / EN VIVO (STREAMING CONTINUO IA) -->
    <div id="panelCamara" class="demo-panel" style="display:none;">
        <div class="demo-card">
            <div class="demo-camera-layout">
                <div>
                    <div class="demo-camera-stage" id="cameraStage">
                        <div class="demo-live-hud" id="liveHudBadge" style="display:none;">
                            <span class="demo-live-dot" id="liveHudDot"></span>
                            <span id="liveHudText">Cámara lista</span>
                        </div>
                        <video id="videoCamara" autoplay playsinline muted style="display:none;"></video>
                        <canvas id="overlayCamaraLive" class="demo-camera-overlay"></canvas>
                        <canvas id="canvasCaptura" style="display:none;"></canvas>
                        <div id="camaraPlaceholder" class="demo-camera-placeholder">
                            <div style="margin-bottom:10px;"><?php echo sigav_icon('camera', 48); ?></div>
                            <p style="margin:0;">Active la cámara para iniciar la <strong>detección continua en tiempo real</strong> sobre el video en vivo.</p>
                        </div>
                    </div>
                    <div class="demo-camera-actions">
                        <button type="button" class="btn btn-primary" id="btnIniciarCamara" onclick="iniciarCamara()">
                            <?php echo sigav_icon('play', 14); ?> Activar Cámara en Vivo
                        </button>
                        <button type="button" class="btn btn-primary" id="btnToggleLive" onclick="toggleDeteccionLive()" style="display:none;">
                            <?php echo sigav_icon('zap', 14); ?> Pausar IA en Vivo
                        </button>
                        <button type="button" class="btn btn-outline" id="btnCapturarCamara" onclick="capturarYProcesar()" style="display:none;">
                            <?php echo sigav_icon('camera', 14); ?> Capturar Fotograma Fijo
                        </button>
                        <button type="button" class="btn btn-danger" id="btnDetenerCamara" onclick="detenerCamara()" style="display:none;">
                            <?php echo sigav_icon('square', 14); ?> Apagar Cámara
                        </button>
                    </div>
                </div>

                <!-- Panel lateral de detecciones en vivo -->
                <div class="demo-live-feed">
                    <div class="demo-live-feed-title">
                        <span style="display:inline-flex;align-items:center;gap:6px;">
                            <?php echo sigav_icon('activity', 16); ?> Lecturas en Tiempo Real
                        </span>
                        <span class="badge badge-blue" id="liveCountBadge">0 eventos</span>
                    </div>
                    <div id="liveFeedLista" style="display:flex;flex-direction:column;gap:8px;">
                        <div style="color:var(--on-surface-muted);font-size:.82rem;text-align:center;padding:30px 10px;">
                            Al encender la cámara, el sistema analizará el video continuamente cada segundo y dibujará los recuadros en vivo sobre la imagen.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- INDICADOR DE PROCESAMIENTO (SPINNER) -->
    <div id="demoLoading" class="demo-loading" style="display:none;">
        <div class="sigav-spinner"></div>
        <h4>Ejecutando Modelos YOLOv8 en GCP...</h4>
        <p>Detección de vehículo/persona &rarr; Extracción de color HSV &rarr; Localización de placa &rarr; OCR de caracteres</p>
    </div>

    <!-- RESULTADOS DE LA INFERENCIA -->
    <div id="demoResultados" style="display:none;">
        <div class="demo-results-grid">
            <!-- Foto Anotada con Bounding Boxes -->
            <div class="demo-card">
                <div class="demo-card-header">
                    <h3><?php echo sigav_icon('image', 18); ?> Evidencia Procesada con IA</h3>
                    <span class="badge badge-green" id="badgeTotalDetecciones">1 Detección</span>
                </div>
                <div class="demo-evidence-frame">
                    <img id="imgFotoAnotada" src="" alt="Detección IA">
                </div>
                <div class="demo-legend">
                    <span style="color:#60a5fa;">■ Vehículo</span>
                    <span style="color:#4ade80;">■ Placa Metálica</span>
                    <span style="color:#facc15;">■ Caracteres OCR</span>
                    <span style="color:#c084fc;">■ Chofer</span>
                    <span style="color:#f87171;">■ Peatón / Alerta</span>
                </div>
            </div>

            <!-- Ficha Detallada de Inferencia y Cruce con Padrón -->
            <div class="demo-card">
                <div class="demo-card-header">
                    <h3><?php echo sigav_icon('clipboard', 18); ?> Resultados de Reconocimiento</h3>
                </div>

                <div id="contenedorDetecciones"></div>

                <!-- Notificación de Registro en Bitácora -->
                <div id="alertaBitacora" class="demo-banner-ok" style="display:none;">
                    <span style="display:inline-flex;"><?php echo sigav_icon('check', 20); ?></span>
                    <div>
                        <strong>Acceso registrado en la Bitácora de la UAGRM</strong>
                        <div style="font-size:0.82rem; margin-top:2px;">
                            <a href="dashboard.php">Ver en Monitor en Vivo</a> &bull;
                            <a href="bitacora.php">Ver en Bitácora Histórica</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let videoStream = null;
let liveActive = false;
let liveLoopToken = 0;
let liveEventCount = 0;
const lastRegisteredAt = {}; // Cooldown de 12s por placa para evitar duplicados en BD

function escDemo(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
}

function cambiarPestana(pestana) {
    document.getElementById('panelMuestras').style.display = (pestana === 'muestras') ? 'block' : 'none';
    document.getElementById('panelUpload').style.display   = (pestana === 'upload')   ? 'block' : 'none';
    document.getElementById('panelCamara').style.display   = (pestana === 'camara')   ? 'block' : 'none';

    document.getElementById('tabBtnMuestras').classList.toggle('active', pestana === 'muestras');
    document.getElementById('tabBtnUpload').classList.toggle('active',   pestana === 'upload');
    document.getElementById('tabBtnCamara').classList.toggle('active',   pestana === 'camara');

    if (pestana !== 'camara' && videoStream) {
        detenerCamara();
    }
}

function mostrarLoading(mostrar) {
    document.getElementById('demoLoading').style.display = mostrar ? 'block' : 'none';
    if (mostrar) {
        document.getElementById('demoResultados').style.display = 'none';
    }
}

function procesarMuestra(nombreArchivo) {
    mostrarLoading(true);
    const autoReg = document.getElementById('chkAutoRegistrar').checked ? 1 : 0;

    const fd = new FormData();
    fd.append('action', 'procesar_muestra');
    fd.append('nombre', nombreArchivo);
    fd.append('auto_registrar', autoReg);

    fetch('../api/demostracion_ia.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => { mostrarLoading(false); renderizarResultados(data); })
        .catch(err => { mostrarLoading(false); alert('Error al procesar con IA: ' + err.message); });
}

function procesarArchivoSubido(input) {
    if (!input.files || !input.files[0]) return;
    mostrarLoading(true);

    const autoReg = document.getElementById('chkAutoRegistrar').checked ? 1 : 0;
    const fd = new FormData();
    fd.append('action', 'procesar_upload');
    fd.append('foto', input.files[0]);
    fd.append('auto_registrar', autoReg);

    fetch('../api/demostracion_ia.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => { mostrarLoading(false); renderizarResultados(data); })
        .catch(err => { mostrarLoading(false); alert('Error al subir y procesar: ' + err.message); });
}

async function iniciarCamara() {
    try {
        const constraints = {
            video: {
                facingMode: { ideal: 'environment' },
                width: { ideal: 1280 },
                height: { ideal: 720 }
            }
        };
        videoStream = await navigator.mediaDevices.getUserMedia(constraints);
        const video = document.getElementById('videoCamara');
        video.srcObject = videoStream;
        video.style.display = 'block';
        await video.play().catch(() => {});

        document.getElementById('camaraPlaceholder').style.display = 'none';
        document.getElementById('liveHudBadge').style.display = 'inline-flex';
        document.getElementById('btnIniciarCamara').style.display = 'none';
        document.getElementById('btnToggleLive').style.display = 'inline-flex';
        document.getElementById('btnCapturarCamara').style.display = 'inline-flex';
        document.getElementById('btnDetenerCamara').style.display = 'inline-flex';

        liveActive = true;
        actualizarEstadoLiveUI();
        iniciarBucleLive();
    } catch (e) {
        alert('No se pudo acceder a la cámara: ' + e.message + '\nAsegúrese de abrir el sistema por HTTPS y otorgar permisos de cámara.');
    }
}

function detenerCamara() {
    liveActive = false;
    liveLoopToken++;
    if (videoStream) {
        videoStream.getTracks().forEach(t => t.stop());
        videoStream = null;
    }
    const video = document.getElementById('videoCamara');
    video.srcObject = null;
    video.style.display = 'none';

    const overlay = document.getElementById('overlayCamaraLive');
    overlay.getContext('2d').clearRect(0, 0, overlay.width, overlay.height);

    document.getElementById('liveHudBadge').style.display = 'none';
    document.getElementById('camaraPlaceholder').style.display = 'block';
    document.getElementById('btnIniciarCamara').style.display = 'inline-flex';
    document.getElementById('btnToggleLive').style.display = 'none';
    document.getElementById('btnCapturarCamara').style.display = 'none';
    document.getElementById('btnDetenerCamara').style.display = 'none';
}

function toggleDeteccionLive() {
    liveActive = !liveActive;
    actualizarEstadoLiveUI();
    if (liveActive) {
        iniciarBucleLive();
    } else {
        liveLoopToken++;
        const overlay = document.getElementById('overlayCamaraLive');
        overlay.getContext('2d').clearRect(0, 0, overlay.width, overlay.height);
    }
}

function actualizarEstadoLiveUI() {
    const dot = document.getElementById('liveHudDot');
    const txt = document.getElementById('liveHudText');
    const btn = document.getElementById('btnToggleLive');
    if (liveActive) {
        dot.classList.add('active');
        txt.textContent = 'IA EN VIVO · Analizando...';
        btn.textContent = 'Pausar IA en Vivo';
    } else {
        dot.classList.remove('active');
        txt.textContent = 'IA en Pausa';
        btn.textContent = 'Reanudar IA en Vivo';
    }
}

function obtenerFotogramaCamara(maxWidth = 640, quality = 0.72) {
    const video = document.getElementById('videoCamara');
    const canvas = document.getElementById('canvasCaptura');
    const vw = video.videoWidth || 640;
    const vh = video.videoHeight || 480;
    const scale = Math.min(1, maxWidth / vw);
    canvas.width = Math.round(vw * scale);
    canvas.height = Math.round(vh * scale);
    canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
    return canvas.toDataURL('image/jpeg', quality);
}

function dibujarOverlayEnVivo(data) {
    const video = document.getElementById('videoCamara');
    const overlay = document.getElementById('overlayCamaraLive');
    const rect = video.getBoundingClientRect();
    if (!rect.width || !rect.height) return;

    overlay.width = rect.width;
    overlay.height = rect.height;
    const ctx = overlay.getContext('2d');
    ctx.clearRect(0, 0, overlay.width, overlay.height);

    const fw = data.frame_width || 640;
    const fh = data.frame_height || 480;
    const videoAspect = fw / fh;
    const boxAspect = rect.width / rect.height;
    let drawW = rect.width, drawH = rect.height, offX = 0, offY = 0;
    if (boxAspect > videoAspect) {
        drawH = rect.height;
        drawW = drawH * videoAspect;
        offX = (rect.width - drawW) / 2;
    } else {
        drawW = rect.width;
        drawH = drawW / videoAspect;
        offY = (rect.height - drawH) / 2;
    }
    const sx = drawW / fw;
    const sy = drawH / fh;

    const drawTag = (text, x, y, color) => {
        ctx.font = 'bold 13px sans-serif';
        const padX = 6, h = 20;
        const w = ctx.measureText(text).width + padX * 2;
        const cx = Math.max(2, Math.min(x, overlay.width - w - 2));
        const cy = Math.max(h + 2, y);
        ctx.fillStyle = color;
        ctx.fillRect(cx, cy - h, w, h);
        ctx.fillStyle = '#ffffff';
        ctx.fillText(text, cx + padX, cy - 5);
    };

    (data.detecciones || []).forEach(det => {
        if (det.bbox) {
            const [x1, y1, x2, y2] = det.bbox;
            const bx = offX + x1 * sx, by = offY + y1 * sy, bw = (x2 - x1) * sx, bh = (y2 - y1) * sy;
            const isPeaton = det.tipo_vehiculo === 'Peaton';
            const isSinPlaca = det.placa === 'SIN_PLACA';
            const boxColor = isPeaton ? '#ef4444' : (isSinPlaca ? '#f97316' : '#3b82f6');
            ctx.strokeStyle = boxColor;
            ctx.lineWidth = 3;
            ctx.strokeRect(bx, by, bw, bh);

            const label = isPeaton
                ? `PEATON (${det.confianza_vehiculo}%)`
                : `${det.tipo_vehiculo} · ${det.color_vehiculo}`;
            drawTag(label, bx, by - 4, boxColor);
        }

        if (det.placa_bbox) {
            const [px1, py1, px2, py2] = det.placa_bbox;
            const pbx = offX + px1 * sx, pby = offY + py1 * sy, pbw = (px2 - px1) * sx, pbh = (py2 - py1) * sy;
            ctx.strokeStyle = '#22c55e';
            ctx.lineWidth = 2.5;
            ctx.strokeRect(pbx, pby, pbw, pbh);
            drawTag(`PLACA: ${det.placa}`, pbx, pby - 4, '#16a34a');
        }

        if (det.chofer_bbox && det.tipo_vehiculo !== 'Peaton') {
            const [cx1, cy1, cx2, cy2] = det.chofer_bbox;
            ctx.strokeStyle = '#a855f7';
            ctx.lineWidth = 2;
            ctx.strokeRect(offX + cx1 * sx, offY + cy1 * sy, (cx2 - cx1) * sx, (cy2 - cy1) * sy);
            drawTag('Chofer', offX + cx1 * sx, offY + cy1 * sy - 4, '#9333ea');
        }
    });
}

function agregarEventoLiveFeed(det, registradoBD) {
    const lista = document.getElementById('liveFeedLista');
    if (liveEventCount === 0) {
        lista.innerHTML = '';
    }
    liveEventCount++;
    document.getElementById('liveCountBadge').textContent = `${liveEventCount} evento${liveEventCount === 1 ? '' : 's'}`;

    const hora = new Date().toLocaleTimeString();
    const isAlert = det.placa === 'SIN_PLACA' || det.tipo_vehiculo === 'Peaton';
    const badgeCls = isAlert ? 'badge-red' : (det.registrado ? 'badge-green' : 'badge-amber');
    const estadoTxt = det.tipo_vehiculo === 'Peaton'
        ? 'PEATÓN EN CARRIL'
        : (det.placa === 'SIN_PLACA' ? 'SIN PLACA' : (det.registrado ? 'PADRÓN UAGRM' : 'VISITANTE'));

    const html = `
        <div class="demo-live-item">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
                <strong style="color:var(--on-surface);font-size:.92rem;">${escDemo(det.placa)}</strong>
                <span class="badge ${badgeCls}">${estadoTxt}</span>
            </div>
            <div style="color:var(--on-surface-variant);">
                ${escDemo(det.tipo_vehiculo)} &bull; ${escDemo(det.color_vehiculo)} &bull; ${hora}
            </div>
            ${registradoBD ? '<div style="color:var(--success);font-weight:600;font-size:.76rem;">Guardado en Bitácora en Vivo</div>' : ''}
        </div>
    `;
    lista.insertAdjacentHTML('afterbegin', html);
    while (lista.children.length > 15) {
        lista.removeChild(lista.lastChild);
    }
}

async function iniciarBucleLive() {
    const token = ++liveLoopToken;
    while (liveActive && token === liveLoopToken && videoStream) {
        const video = document.getElementById('videoCamara');
        if (video.readyState >= 2) {
            const t0 = performance.now();
            try {
                const b64 = obtenerFotogramaCamara(640, 0.72);
                const fd = new FormData();
                fd.append('action', 'procesar_camara');
                fd.append('foto_b64', b64);
                fd.append('modo_live', '1');
                fd.append('auto_registrar', '0');

                const res = await fetch('../api/demostracion_ia.php', { method: 'POST', body: fd });
                const data = await res.json();
                if (!liveActive || token !== liveLoopToken) break;

                const ms = Math.round(performance.now() - t0);
                document.getElementById('liveHudText').textContent =
                    `IA EN VIVO · ${ms} ms · ${data.total_detecciones || 0} obj.`;

                if (data.status === 'success') {
                    dibujarOverlayEnVivo(data);

                    if (data.detecciones && data.detecciones.length > 0) {
                        const principal = data.detecciones[0];
                        const clave = principal.placa || principal.tipo_vehiculo;
                        const ahora = Date.now();
                        const ultimo = lastRegisteredAt[clave] || 0;

                        if ((ahora - ultimo) > 12000) {
                            lastRegisteredAt[clave] = ahora;
                            const autoReg = document.getElementById('chkAutoRegistrar').checked;
                            let savedInDb = false;

                            if (autoReg) {
                                const fdReg = new FormData();
                                fdReg.append('action', 'procesar_camara');
                                fdReg.append('foto_b64', obtenerFotogramaCamara(800, 0.85));
                                fdReg.append('modo_live', '0');
                                fdReg.append('auto_registrar', '1');
                                const rReg = await fetch('../api/demostracion_ia.php', { method: 'POST', body: fdReg });
                                const dReg = await rReg.json();
                                savedInDb = !!(dReg && dReg.registro_bitacora);
                            }
                            agregarEventoLiveFeed(principal, savedInDb);
                        }
                    }
                }
            } catch (err) {
                if (liveActive && token === liveLoopToken) {
                    document.getElementById('liveHudText').textContent = 'Reconectando IA...';
                }
            }
        }
        await new Promise(r => setTimeout(r, 150));
    }
}

function capturarYProcesar() {
    const b64 = obtenerFotogramaCamara(1280, 0.90);
    mostrarLoading(true);

    const autoReg = document.getElementById('chkAutoRegistrar').checked ? 1 : 0;
    const fd = new FormData();
    fd.append('action', 'procesar_camara');
    fd.append('foto_b64', b64);
    fd.append('auto_registrar', autoReg);

    fetch('../api/demostracion_ia.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => { mostrarLoading(false); renderizarResultados(data); })
        .catch(err => { mostrarLoading(false); alert('Error al procesar captura: ' + err.message); });
}

function renderizarResultados(data) {
    if (data.status !== 'success') {
        alert('Error: ' + (data.message || 'No se pudo completar el análisis'));
        return;
    }

    const resPanel = document.getElementById('demoResultados');
    resPanel.style.display = 'block';
    resPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });

    document.getElementById('imgFotoAnotada').src = data.foto_anotada;
    document.getElementById('badgeTotalDetecciones').textContent =
        data.total_detecciones + (data.total_detecciones === 1 ? ' Detección' : ' Detecciones');

    const cont = document.getElementById('contenedorDetecciones');
    cont.innerHTML = '';

    if (!data.detecciones || data.detecciones.length === 0) {
        cont.innerHTML = `
            <div class="demo-banner-warn">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                <span>No se detectó ningún vehículo, persona ni placa con suficiente confianza en esta imagen.</span>
            </div>
        `;
        document.getElementById('alertaBitacora').style.display = 'none';
        return;
    }

    data.detecciones.forEach(det => {
        const esSinPlaca = (det.placa === 'SIN_PLACA');
        const esPeaton   = (det.tipo_vehiculo === 'Peaton');
        const esBici     = (det.tipo_vehiculo === 'Bicicleta');
        let badgeClass   = 'badge-amber';
        let estadoTexto  = 'VISITANTE NO REGISTRADO';

        if (esSinPlaca) {
            badgeClass  = 'badge-red';
            estadoTexto = 'VEHÍCULO SIN PLACA (SOSPECHOSO)';
        } else if (esPeaton) {
            badgeClass  = 'badge-red';
            estadoTexto = 'PEATÓN NO AUTORIZADO EN CARRIL';
        } else if (det.inconsistencia_padron) {
            badgeClass  = 'badge-red';
            estadoTexto = 'ALERTA: POSIBLE PLACA CLONADA';
        } else if (esBici) {
            badgeClass  = 'badge-blue';
            estadoTexto = 'CICLISTA (MOVILIDAD ACTIVA)';
        } else if (det.registrado) {
            badgeClass  = 'badge-green';
            estadoTexto = 'REGISTRADO EN PADRÓN';
        }

        const esAlerta = esSinPlaca || esPeaton || det.inconsistencia_padron;
        const ocupanteHtml = esPeaton
            ? '<span style="color:var(--error);font-weight:600;">Peatón en vía</span>'
            : (det.tiene_chofer
                ? '<span style="color:var(--info);font-weight:600;">Detectado en cabina</span>'
                : 'No visible');

        const infoBlock = det.registrado
            ? `<div class="demo-owner-box">
                   <div class="owner-icon">
                       <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                   </div>
                   <div>
                       <div><strong>Titular:</strong> ${escDemo(det.propietario)}</div>
                       <div><strong>Categoría:</strong> ${escDemo(det.tipo_usuario)} &bull; <strong>Facultad:</strong> ${escDemo(det.facultad)}</div>
                   </div>
               </div>`
            : (esAlerta
                ? `<div class="demo-banner-danger">
                       <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="7.86 2 16.14 2 22 7.86 22 16.14 16.14 22 7.86 22 2 16.14 2 7.86 7.86 2"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                       <span><strong>Alerta Crítica:</strong> Se registrará como evento de riesgo en la bitácora de seguridad.</span>
                   </div>`
                : `<div class="demo-banner-warn">
                       <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                       <span>El vehículo no figura en el padrón UAGRM. Ingresará como <strong>Visitante</strong>.</span>
                   </div>`);

        const itemHtml = `
            <div class="demo-det-card">
                <div class="demo-det-top">
                    <span class="demo-plate-pill ${esAlerta ? 'is-alert' : ''}">${escDemo(det.placa)}</span>
                    <span class="badge ${badgeClass}">${estadoTexto}</span>
                </div>

                <div class="demo-det-specs">
                    <div><strong>Tipo:</strong> ${escDemo(det.tipo_vehiculo)} (${escDemo(det.confianza_vehiculo)}%)</div>
                    <div><strong>Color Carrocería:</strong> ${escDemo(det.color_vehiculo)}</div>
                    <div><strong>Confianza OCR:</strong> ${escDemo(det.confianza_placa)}%</div>
                    <div><strong>Ocupante / Chofer:</strong> ${ocupanteHtml}</div>
                </div>

                ${infoBlock}

                <div class="demo-crops-row">
                    ${det.foto_placa ? `
                        <div>
                            <div class="demo-crop-label">Recorte Placa (CLAHE):</div>
                            <img class="demo-crop-img" src="${det.foto_placa}" alt="Placa">
                        </div>` : ''}
                    ${det.foto_chofer ? `
                        <div>
                            <div class="demo-crop-label">${esPeaton ? 'Peatón Detectado:' : 'Chofer / Ocupante:'}</div>
                            <img class="demo-crop-img" src="${det.foto_chofer}" alt="Persona">
                        </div>` : ''}
                </div>
            </div>
        `;
        cont.insertAdjacentHTML('beforeend', itemHtml);
    });

    document.getElementById('alertaBitacora').style.display = data.registro_bitacora ? 'flex' : 'none';
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
