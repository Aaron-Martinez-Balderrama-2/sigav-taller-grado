/**
 * SIGAV-UAGRM | Dashboard AJAX en Tiempo Real + Modales Compartidos (Evidencia RF8 / Corrección RF12 / Alertas RF10)
 * Consulta al servidor cada 3 segundos en el Monitor en Vivo y provee funciones reutilizables para Bitácora.
 */

let lastId = 0;               // Último ID recibido para no repetir filas
const MAX_ROWS = 15;          // Máximo de filas visibles en la tabla en vivo
const REFRESH_MS = 3000;      // Intervalo de actualización (3 segundos)
const ALERT_SOUND = new Audio('data:audio/wav;base64,UklGRnoGAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQoGAACBhYqFbF1fdJivrJBhNjVgodDbsGY+K2GY2fDFdUQwT4PI5N+JXDg9cdDy6aFnRTpi0PTwrXVNPWPL7u+1g1hET8Dn8bqOY1BNz+vyt4pcRVbS8/a+k2VRVNfy98OYa1ha2/j8x51wW13g+/3JoHNfYeT+/syjdmFk5/7+zaZ5Y2bo/v7Op3pkaOj+/s6ne2Vp6P7+zqd7ZWno/v7Op3tlaej+/s+nfGZq6f7+0Kh8ZWrp/v7QqHxmaun+/tCofGZq6f7+');

/** Clasificación visual diferenciada por nivel de alerta (RF10) */
function getAlertMeta(nivelRaw, horaSalida, esBitacora = false) {
    const nivel = parseInt(nivelRaw, 10) || 0;
    if (nivel === 1) {
        return {
            badgeClass: 'badge-red',
            label: 'NO EMPADRONADO',
            rowClass: '',
            bannerClass: '',
            bannerMsg: ''
        };
    }
    if (nivel === 2) {
        return {
            badgeClass: 'badge-amber',
            label: 'ACCESO DENEGADO',
            rowClass: 'alert-orange',
            bannerClass: 'orange',
            bannerMsg: 'ALERTA: Vehículo con ACCESO DENEGADO — Placa '
        };
    }
    if (nivel === 3) {
        return {
            badgeClass: 'badge-dark',
            label: 'LISTA NEGRA',
            rowClass: 'alert-black',
            bannerClass: 'black',
            bannerMsg: 'ALERTA CRÍTICA (LISTA NEGRA): Vehículo boletinado detectado — Placa '
        };
    }
    if (esBitacora) {
        return { badgeClass: 'badge-green', label: 'AUTORIZADO', rowClass: 'row-authorized', bannerClass: '', bannerMsg: '' };
    }
    if (horaSalida) {
        return { badgeClass: 'badge-blue', label: 'SALIDA REGISTRADA', rowClass: 'row-authorized', bannerClass: '', bannerMsg: '' };
    }
    return { badgeClass: 'badge-green', label: 'INGRESO REGISTRADO', rowClass: 'row-authorized', bannerClass: '', bannerMsg: '' };
}

function showSecurityBanner(meta, placa) {
    const banner = document.getElementById('securityAlertBanner');
    const textEl = document.getElementById('securityAlertText');
    if (!banner || !textEl || !meta.bannerClass) return;

    banner.className = `alert-banner show ${meta.bannerClass}`;
    textEl.textContent = `${meta.bannerMsg}${placa}`;
}

function dismissSecurityBanner() {
    const banner = document.getElementById('securityAlertBanner');
    if (banner) banner.classList.remove('show');
}

function resolveEvidencePath(src) {
    if (!src) return null;
    const clean = String(src).trim();
    if (!clean) return null;
    if (clean.startsWith('data:image/') || clean.startsWith('http://') || clean.startsWith('https://') || clean.startsWith('../')) {
        return clean;
    }
    if (clean.startsWith('assets/')) {
        return '../' + clean;
    }
    return '../assets/img/evidencias/' + encodeURIComponent(clean);
}

/** Consulta las estadísticas del dashboard */
async function fetchStats() {
    if (!document.getElementById('statAforo')) return;
    try {
        const res = await fetch('../api/dashboard_stats.php');
        if (!res.ok) return;
        const data = await res.json();

        animateNumber('statAforo', data.aforo || 0);
        animateNumber('statIngresos', data.ingresos_hoy || 0);
        animateNumber('statSalidas', data.salidas_hoy || 0);
        animateNumber('statAlertas', data.alertas || 0);
    } catch (e) {
        console.warn('[SIGAV] Error al obtener estadísticas:', e);
    }
}

let hasLoadedAccesosOnce = false;

/** Consulta los últimos accesos y sincroniza ingresos/salidas en tiempo real */
async function fetchAccesos() {
    const tbody = document.getElementById('liveTableBody');
    if (!tbody) return;

    try {
        const isFirstLoad = !hasLoadedAccesosOnce;
        const res = await fetch('../api/ultimos_accesos.php?mode=sync');
        if (!res.ok) return;
        const rows = await res.json();

        hasLoadedAccesosOnce = true;
        if (!Array.isArray(rows) || rows.length === 0) return;

        // Limpiar mensaje de "esperando..."
        if (tbody.querySelector('td[colspan]')) {
            tbody.innerHTML = '';
        }

        // Insertar/actualizar en orden cronológico ascendente para que el más reciente quede arriba
        const ordered = [...rows].reverse();

        ordered.forEach(row => {
            const nivelAlerta = parseInt(row.alerta_disparada, 10) || 0;
            const meta = getAlertMeta(nivelAlerta, row.hora_salida, false);
            const hora = row.hora_salida || row.hora_ingreso;
            const puerta = row.hora_salida ? (row.puerta_salida || '-') : row.puerta_ingreso;
            const salidaStr = row.hora_salida ? '1' : '0';

            const existing = document.getElementById(`access-row-${row.id}`);
            if (existing) {
                const changedSalida = existing.dataset.salida !== salidaStr;
                const changedPuerta = existing.dataset.puerta !== String(puerta || '');
                if (changedSalida || changedPuerta) {
                    existing.dataset.salida = salidaStr;
                    existing.dataset.puerta = String(puerta || '');
                    const tds = existing.querySelectorAll('td');
                    if (tds[0]) tds[0].textContent = formatTime(hora);
                    if (tds[5]) tds[5].textContent = String(puerta || '-');
                    const badge = document.getElementById(`status-badge-${row.id}`);
                    if (badge) {
                        badge.className = `badge ${meta.badgeClass}`;
                        badge.textContent = meta.label;
                    }
                    existing.classList.remove('alert-row', 'alert-red', 'alert-orange', 'alert-black', 'row-authorized', 'new-entry');
                    if (meta.rowClass) {
                        existing.classList.add(meta.rowClass);
                    }
                    existing.classList.add('new-entry');
                    setTimeout(() => existing.classList.remove('new-entry'), 600);
                    tbody.insertBefore(existing, tbody.firstChild);
                }
                if (Number(row.id) > lastId) lastId = Number(row.id);
                return;
            }

            const tr = document.createElement('tr');
            tr.id = `access-row-${row.id}`;
            tr.dataset.salida = salidaStr;
            tr.dataset.puerta = String(puerta || '');

            if (meta.rowClass) {
                tr.classList.add(meta.rowClass);
            }
            if (!isFirstLoad) {
                if (meta.bannerClass) {
                    try { ALERT_SOUND.play(); } catch (e) {}
                    showSecurityBanner(meta, row.placa);
                }
                tr.classList.add('new-entry');
                setTimeout(() => {
                    tr.classList.remove('new-entry');
                }, 600);
            }

            tr.innerHTML = `
                <td>${formatTime(hora)}</td>
                <td style="font-weight: 700; letter-spacing: 0.05em;">
                    <span class="plate-cell-wrap">
                        <span id="plate-text-${row.id}">${esc(row.placa)}</span>
                        <button type="button" class="btn-icon-edit"
                                id="edit-plate-btn-${row.id}"
                                title="Corregir lectura de placa"
                                onclick="openCorregirModal(${row.id}, '${escAttr(row.placa)}')">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                        </button>
                    </span>
                </td>
                <td>${esc(row.tipo_vehiculo_ia || '-')}</td>
                <td>${esc(row.color_vehiculo || '-')}</td>
                <td>${row.confianza_ia ? row.confianza_ia + '%' : '-'}</td>
                <td>${esc(puerta)}</td>
                <td><span class="badge ${meta.badgeClass}" id="status-badge-${row.id}">${meta.label}</span></td>
                <td>
                    <button type="button" class="btn btn-sm btn-outline" onclick="showEvidence(${row.id})" 
                            id="evidence-btn-${row.id}" style="display:inline-flex;align-items:center;gap:4px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>
                        Ver
                    </button>
                </td>
            `;

            tbody.insertBefore(tr, tbody.firstChild);

            if (Number(row.id) > lastId) lastId = Number(row.id);
        });

        // Limitar filas visibles
        while (tbody.children.length > MAX_ROWS) {
            tbody.removeChild(tbody.lastChild);
        }

    } catch (e) {
        console.warn('[SIGAV] Error al obtener accesos:', e);
    }
}

/** Modal de evidencia fotográfica (RF8 / RF11) */
async function showEvidence(id) {
    try {
        const res = await fetch(`../api/evidencia.php?id=${id}`);
        if (!res.ok) return;
        const data = await res.json();

        document.getElementById('modalTitle').textContent = `Evidencia - Placa: ${data.placa}`;
        
        const grid = document.getElementById('evidenceGrid');
        grid.innerHTML = '';

        const fotos = [
            { src: resolveEvidencePath(data.evidencia_ingreso_foto), label: 'Foto Panorámica (Ingreso)' },
            { src: resolveEvidencePath(data.evidencia_ingreso_placa), label: 'Recorte de Placa (CLAHE)' },
            { src: resolveEvidencePath(data.evidencia_chofer), label: 'Foto de Chofer / Ocupante' },
            { src: resolveEvidencePath(data.evidencia_salida_foto), label: 'Foto Panorámica (Salida)' },
        ];

        let count = 0;
        fotos.forEach(f => {
            if (!f.src) return;
            count++;
            const card = document.createElement('div');
            card.className = 'evidence-card';
            card.innerHTML = `
                <img src="${escAttr(f.src)}" alt="${escAttr(f.label)}" 
                     onerror="this.src='../assets/img/uagrm_logo.png'">
                <div class="evidence-label">${esc(f.label)}</div>
            `;
            grid.appendChild(card);
        });

        if (count === 0) {
            grid.innerHTML = '<div style="grid-column:1/-1;text-align:center;color:var(--on-surface-muted);padding:24px;">No existen capturas fotográficas almacenadas para este registro.</div>';
        }

        document.getElementById('evidenceModal').classList.add('show');
    } catch (e) {
        console.warn('[SIGAV] Error al cargar evidencia:', e);
    }
}

function closeModal() {
    const modal = document.getElementById('evidenceModal');
    if (modal) modal.classList.remove('show');
}

/** Modal de Corrección Manual de Placa (RF12) */
async function openCorregirModal(id, fallbackPlaca) {
    const modal = document.getElementById('corregirPlacaModal');
    if (!modal) return;

    const spanPlaca = document.getElementById(`plate-text-${id}`);
    const placaActual = spanPlaca ? spanPlaca.textContent.trim() : (fallbackPlaca || '');

    document.getElementById('corregirRegistroId').value = id;
    const input = document.getElementById('placaCorregidaInput');
    input.value = placaActual;

    const feedback = document.getElementById('corregirPlacaFeedback');
    if (feedback) {
        feedback.style.display = 'none';
        feedback.textContent = '';
    }

    // Mostrar vista previa del recorte de placa si existe para facilitar la verificación visual
    const previewWrap = document.getElementById('corregirPlacaPreview');
    const previewImg = document.getElementById('corregirPlacaImg');
    if (previewWrap && previewImg) {
        previewWrap.style.display = 'none';
        fetch(`../api/evidencia.php?id=${id}`)
            .then(r => r.ok ? r.json() : null)
            .then(data => {
                if (!data) return;
                const imgPath = resolveEvidencePath(data.evidencia_ingreso_placa || data.evidencia_ingreso_foto);
                if (imgPath) {
                    previewImg.src = imgPath;
                    previewWrap.style.display = 'block';
                }
            })
            .catch(() => {});
    }

    modal.classList.add('show');
    setTimeout(() => {
        input.focus();
        input.select();
    }, 60);
}

function closeCorregirModal() {
    const modal = document.getElementById('corregirPlacaModal');
    if (modal) modal.classList.remove('show');
}

async function submitCorregirPlaca(event) {
    event.preventDefault();
    const id = parseInt(document.getElementById('corregirRegistroId').value, 10);
    const input = document.getElementById('placaCorregidaInput');
    const placa = (input.value || '').trim().toUpperCase();
    const feedback = document.getElementById('corregirPlacaFeedback');
    const btn = document.getElementById('guardarCorreccionBtn');

    if (!id || !/^[A-Z0-9\-]{3,15}$/.test(placa)) {
        if (feedback) {
            feedback.textContent = 'Ingrese una placa alfanumérica válida (3 a 15 caracteres).';
            feedback.style.display = 'block';
        }
        return;
    }

    if (btn) btn.disabled = true;
    try {
        const res = await fetch('../api/corregir_placa.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id, placa })
        });
        const data = await res.json();

        if (!res.ok || !data.success) {
            if (feedback) {
                feedback.textContent = data.error || 'No se pudo guardar la corrección.';
                feedback.style.display = 'block';
            }
            return;
        }

        // Actualizar texto de placa en la fila y en la tarjeta de galería sin recargar
        const spanPlaca = document.getElementById(`plate-text-${id}`);
        if (spanPlaca) spanPlaca.textContent = data.placa;
        const galleryPlaca = document.getElementById(`gallery-plate-text-${id}`);
        if (galleryPlaca) galleryPlaca.textContent = data.placa;

        // Actualizar insignia y color de alerta recalculado (RF10)
        const tr = document.getElementById(`access-row-${id}`);
        const badge = document.getElementById(`status-badge-${id}`);
        const gCard = document.getElementById(`gallery-card-${id}`);
        const gBadge = document.getElementById(`gallery-status-badge-${id}`);
        const esBitacora = !!document.getElementById('bitacoraTable');
        const tieneSalida = tr ? (tr.dataset.salida === '1' || !!data.hora_salida) : !!data.hora_salida;
        const meta = getAlertMeta(data.alerta_disparada, tieneSalida, esBitacora);

        if (tr) {
            tr.classList.remove('alert-row', 'alert-red', 'alert-orange', 'alert-black', 'row-authorized');
            if (meta.rowClass) tr.classList.add(meta.rowClass);
        }
        if (badge) {
            badge.className = `badge ${meta.badgeClass}`;
            badge.textContent = meta.label;
        }
        if (gCard) {
            gCard.classList.remove('alert-row', 'alert-red', 'alert-orange', 'alert-black', 'row-authorized');
            if (meta.rowClass) gCard.classList.add(meta.rowClass);
        }
        if (gBadge) {
            gBadge.className = `badge ${meta.badgeClass} gallery-stage-alert`;
            gBadge.textContent = meta.label;
        }

        closeCorregirModal();
        fetchStats();
    } catch (e) {
        if (feedback) {
            feedback.textContent = 'Error de conexión con el servidor.';
            feedback.style.display = 'block';
        }
    } finally {
        if (btn) btn.disabled = false;
    }
}

// Cerrar modales con Escape o clic fuera
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        closeModal();
        closeCorregirModal();
        closeGrabacionModal();
    }
});

const grabacionModalEl = document.getElementById('grabacionModal');
if (grabacionModalEl) {
    grabacionModalEl.addEventListener('click', function(e) {
        if (e.target === this) closeGrabacionModal();
    });
}

const evidenceModalEl = document.getElementById('evidenceModal');
if (evidenceModalEl) {
    evidenceModalEl.addEventListener('click', function(e) {
        if (e.target === this) closeModal();
    });
}

const corregirModalEl = document.getElementById('corregirPlacaModal');
if (corregirModalEl) {
    corregirModalEl.addEventListener('click', function(e) {
        if (e.target === this) closeCorregirModal();
    });
}

/** Utilidades */
function esc(str) {
    const div = document.createElement('div');
    div.textContent = str || '';
    return div.innerHTML;
}

function escAttr(str) {
    return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function formatTime(datetime) {
    if (!datetime) return '-';
    const d = new Date(datetime.replace(' ', 'T'));
    if (isNaN(d.getTime())) return datetime;
    return d.toLocaleTimeString('es-BO', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}

function animateNumber(elementId, targetValue) {
    const el = document.getElementById(elementId);
    if (!el) return;
    const current = parseInt(el.textContent, 10) || 0;
    if (current === targetValue) return;

    const diff = targetValue - current;
    const steps = 15;
    const increment = diff / steps;
    let step = 0;

    const timer = setInterval(() => {
        step++;
        el.textContent = Math.round(current + (increment * step));
        if (step >= steps) {
            el.textContent = targetValue;
            clearInterval(timer);
        }
    }, 30);
}

/** Conmutar panel de filtros avanzados en Bitácora */
function toggleAdvancedFilters() {
    const panel = document.getElementById('advancedFiltersPanel');
    const icon = document.getElementById('filterToggleIcon');
    if (!panel) return;
    panel.classList.toggle('open');
    if (icon) {
        icon.textContent = panel.classList.contains('open') ? '▴' : '▾';
    }
}

/** Alternar instantáneamente entre Vista Tabla y Vista Galería en Bitácora */
function setBitacoraView(mode) {
    const view = (mode === 'galeria') ? 'galeria' : 'tabla';
    const tableView = document.getElementById('bitacoraTableView');
    const galleryView = document.getElementById('bitacoraGalleryView');
    const btnTabla = document.getElementById('btnVistaTabla');
    const btnGaleria = document.getElementById('btnVistaGaleria');
    const vistaInput = document.getElementById('vistaInput');

    if (tableView) tableView.style.display = (view === 'tabla') ? '' : 'none';
    if (galleryView) galleryView.style.display = (view === 'galeria') ? '' : 'none';
    if (btnTabla) btnTabla.classList.toggle('active', view === 'tabla');
    if (btnGaleria) btnGaleria.classList.toggle('active', view === 'galeria');
    if (vistaInput) vistaInput.value = view;

    // Actualizar URL actual sin recargar para persistir si el usuario presiona F5
    try {
        const url = new URL(window.location.href);
        url.searchParams.set('vista', view);
        window.history.replaceState({}, '', url.toString());
    } catch (e) {}

    // Sincronizar enlaces de paginación y restablecimiento de filtros
    document.querySelectorAll('.pagination a.page-btn').forEach(link => {
        try {
            const linkUrl = new URL(link.href, window.location.origin);
            linkUrl.searchParams.set('vista', view);
            link.setAttribute('href', linkUrl.search);
        } catch (e) {}
    });
    document.querySelectorAll('.js-reset-filters-link').forEach(link => {
        link.setAttribute('href', view === 'galeria' ? 'bitacora.php?vista=galeria' : 'bitacora.php');
    });
}

/** Ir a una captura específica dentro de una tarjeta de Galería */
function goToGallerySlide(id, targetIndex, event) {
    if (event) event.stopPropagation();
    const card = document.getElementById(`gallery-card-${id}`);
    if (!card) return;

    const count = parseInt(card.dataset.slideCount, 10) || 0;
    if (count <= 1) return;

    const nextIdx = ((targetIndex % count) + count) % count;
    card.dataset.slideIndex = String(nextIdx);

    const imgs = card.querySelectorAll('.gallery-slide-img');
    let activeCaption = '';
    imgs.forEach((img, idx) => {
        const isActive = (idx === nextIdx);
        img.classList.toggle('active', isActive);
        if (isActive) {
            activeCaption = img.dataset.caption || '';
        }
    });

    card.querySelectorAll('.gallery-dot-btn').forEach((dot, idx) => {
        dot.classList.toggle('active', idx === nextIdx);
    });

    const captionEl = document.getElementById(`gallery-caption-${id}`);
    if (captionEl && activeCaption) {
        captionEl.textContent = `${activeCaption} (${nextIdx + 1}/${count})`;
    }
}

/** Avanzar o retroceder entre las capturas de una tarjeta de Galería */
function stepGallerySlide(id, delta, event) {
    if (event) event.stopPropagation();
    const card = document.getElementById(`gallery-card-${id}`);
    if (!card) return;

    const current = parseInt(card.dataset.slideIndex, 10) || 0;
    goToGallerySlide(id, current + delta, null);
}

/** Control de Grabaciones en Vivo Sincronizadas (Timeline JSON + Master-Clock + Canvas YOLO) */
const ICON_PLAY_SVG = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>';
const ICON_PAUSE_SVG = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>';

const simPlayer = {
    job: null,
    timeline: null,
    loadedJobId: null,
    loadingJobId: null,
    state: 'IDLE', // IDLE | ANALYZING | READY | PLAYING | PAUSED | FINISHED | ERROR
    phase: 'ingreso', // 'ingreso' | 'salida'
    speed: 1.0,
    loop: true,
    cycle: 1,
    sentCount: 0,
    firedKeys: new Set(),
    rafId: null,
    autoPlayPending: false,
    analyzeTimer: null,
    listenersBound: false,
    lastFrameDrawn: { ingreso: null, salida: null }
};

function decodeEntities(str) {
    const t = document.createElement('textarea');
    t.innerHTML = str || '';
    return t.value;
}

function formatSec(sec) {
    const s = Math.max(0, Math.floor(Number(sec) || 0));
    const m = Math.floor(s / 60);
    const r = s % 60;
    return `${m}:${r < 10 ? '0' : ''}${r}`;
}

function showDashFlash(msg, isError = false) {
    const cont = document.getElementById('dashFlashContainer');
    if (!cont) return;
    const div = document.createElement('div');
    div.className = isError ? 'login-error auto-dismiss' : 'msg-success';
    div.style.cssText = 'display:flex;justify-content:space-between;align-items:center;gap:12px;';
    div.innerHTML = `<span>${esc(msg)}</span><button type="button" onclick="this.parentElement.style.display='none'" style="background:none;border:none;color:inherit;font-size:1.1rem;cursor:pointer;line-height:1;" aria-label="Cerrar">&times;</button>`;
    cont.innerHTML = '';
    cont.appendChild(div);
    if (typeof scheduleAutoDismissAlerts === 'function') {
        scheduleAutoDismissAlerts(cont);
    }
}

function openGrabacionModal() {
    const fb = document.getElementById('grabacionFeedback');
    if (fb) fb.style.display = 'none';
    const modal = document.getElementById('grabacionModal');
    if (modal) modal.classList.add('show');
}

function closeGrabacionModal() {
    const modal = document.getElementById('grabacionModal');
    if (modal) modal.classList.remove('show');
}

function clearSimCanvas(canvasEl) {
    if (!canvasEl) return;
    const ctx = canvasEl.getContext('2d');
    if (ctx) ctx.clearRect(0, 0, canvasEl.width, canvasEl.height);
}

function findFrameAtTime(frames, t) {
    if (!Array.isArray(frames) || frames.length === 0) return null;
    let best = null;
    for (let i = 0; i < frames.length; i++) {
        if (frames[i].t <= t + 0.05) {
            best = frames[i];
        } else {
            break;
        }
    }
    if (!best || (t - best.t) > 0.65) return null;
    return best;
}

function drawYoloOverlay(videoEl, canvasEl, frameData, fw, fh) {
    if (!videoEl || !canvasEl) return;
    const rect = videoEl.getBoundingClientRect();
    if (!rect.width || !rect.height) return;

    canvasEl.width = rect.width;
    canvasEl.height = rect.height;
    const ctx = canvasEl.getContext('2d');
    if (!ctx) return;
    ctx.clearRect(0, 0, canvasEl.width, canvasEl.height);

    if (!frameData || !Array.isArray(frameData.detecciones) || frameData.detecciones.length === 0) {
        return;
    }

    const srcW = fw || videoEl.videoWidth || 640;
    const srcH = fh || videoEl.videoHeight || 480;
    const videoAspect = srcW / srcH;
    const boxAspect = rect.width / rect.height;

    let drawW = rect.width;
    let drawH = rect.height;
    let offX = 0;
    let offY = 0;
    if (boxAspect > videoAspect) {
        drawH = rect.height;
        drawW = drawH * videoAspect;
        offX = (rect.width - drawW) / 2;
    } else {
        drawW = rect.width;
        drawH = drawW / videoAspect;
        offY = (rect.height - drawH) / 2;
    }
    const sx = drawW / srcW;
    const sy = drawH / srcH;

    const drawTag = (text, x, y, color) => {
        ctx.font = 'bold 12px sans-serif';
        const padX = 6;
        const h = 19;
        const w = ctx.measureText(text).width + padX * 2;
        const cx = Math.max(2, Math.min(x, canvasEl.width - w - 2));
        const cy = Math.max(h + 2, y);
        ctx.fillStyle = color;
        ctx.fillRect(cx, cy - h, w, h);
        ctx.fillStyle = '#ffffff';
        ctx.fillText(text, cx + padX, cy - 5);
    };

    frameData.detecciones.forEach(det => {
        if (det.bbox) {
            const [x1, y1, x2, y2] = det.bbox;
            const bx = offX + x1 * sx;
            const by = offY + y1 * sy;
            const bw = (x2 - x1) * sx;
            const bh = (y2 - y1) * sy;
            const isPeaton = det.tipo_vehiculo === 'Peaton';
            const isSinPlaca = det.placa === 'SIN_PLACA';
            const boxColor = isPeaton ? '#ef4444' : (isSinPlaca ? '#f97316' : '#3b82f6');
            ctx.strokeStyle = boxColor;
            ctx.lineWidth = 2.5;
            ctx.strokeRect(bx, by, bw, bh);

            const label = isPeaton
                ? `PEATON (${det.confianza_vehiculo || 0}%)`
                : `${det.tipo_vehiculo || 'Vehiculo'}${det.color_vehiculo ? ' · ' + det.color_vehiculo : ''}`;
            drawTag(label, bx, by - 3, boxColor);
        }

        if (det.placa_bbox) {
            const [px1, py1, px2, py2] = det.placa_bbox;
            const pbx = offX + px1 * sx;
            const pby = offY + py1 * sy;
            ctx.strokeStyle = '#22c55e';
            ctx.lineWidth = 2.5;
            ctx.strokeRect(pbx, pby, (px2 - px1) * sx, (py2 - py1) * sy);
            drawTag(`PLACA: ${det.placa}`, pbx, pby - 3, '#16a34a');
        }

        if (det.chofer_bbox && det.tipo_vehiculo !== 'Peaton') {
            const [cx1, cy1, cx2, cy2] = det.chofer_bbox;
            const cbx = offX + cx1 * sx;
            const cby = offY + cy1 * sy;
            ctx.strokeStyle = '#a855f7';
            ctx.lineWidth = 2;
            ctx.strokeRect(cbx, cby, (cx2 - cx1) * sx, (cy2 - cy1) * sy);
            drawTag('Chofer', cbx, cby - 3, '#9333ea');
        }
    });
}

function updateVideoTimeUi(phaseName) {
    const v = document.getElementById(phaseName === 'ingreso' ? 'liveVideoIngreso' : 'liveVideoSalida');
    const timeEl = document.getElementById(phaseName === 'ingreso' ? 'liveRecTimeIngreso' : 'liveRecTimeSalida');
    const barEl = document.getElementById(phaseName === 'ingreso' ? 'liveRecBarIngreso' : 'liveRecBarSalida');
    if (!v) return;

    const tlPhase = simPlayer.timeline ? simPlayer.timeline[phaseName] : null;
    const dur = (isFinite(v.duration) && v.duration > 0) ? v.duration : (tlPhase ? Number(tlPhase.duration || 0) : 0);
    const cur = Number(v.currentTime || 0);
    const pct = dur > 0 ? Math.min(100, Math.max(0, (cur / dur) * 100)) : 0;

    if (timeEl) timeEl.textContent = `${formatSec(cur)} / ${formatSec(dur)}`;
    if (barEl) barEl.style.width = `${pct.toFixed(1)}%`;
}

function updateSimControlsUi() {
    const job = simPlayer.job;
    if (!job) return;

    const puertaBadge = document.getElementById('liveRecPuertaBadge');
    const estadoBadge = document.getElementById('liveRecEstadoBadge');
    const counterEl = document.getElementById('liveRecCounter');
    const analyzeBanner = document.getElementById('liveRecAnalyzeBanner');
    const analyzeText = document.getElementById('liveRecAnalyzeText');
    const analyzePct = document.getElementById('liveRecAnalyzePct');
    const analyzeFill = document.getElementById('liveRecAnalyzeFill');
    const playBtn = document.getElementById('liveRecPlayPauseBtn');
    const stopBtn = document.getElementById('liveRecStopBtn');
    const cardIn = document.getElementById('liveRecCardIngreso');
    const cardOut = document.getElementById('liveRecCardSalida');
    const phIn = document.getElementById('liveRecPhaseIngreso');
    const phOut = document.getElementById('liveRecPhaseSalida');

    if (puertaBadge) puertaBadge.textContent = `Puerta: ${decodeEntities(job.puerta || '-')}`;

    const isAnalyzing = (simPlayer.state === 'ANALYZING');
    const isPlaying = (simPlayer.state === 'PLAYING');
    const isPaused = (simPlayer.state === 'PAUSED');
    const isFinished = (simPlayer.state === 'FINISHED');

    if (analyzeBanner) analyzeBanner.style.display = isAnalyzing ? 'flex' : 'none';
    if (isAnalyzing) {
        const pct = Math.max(0, Math.min(100, parseInt(job.progreso_pct, 10) || 0));
        if (analyzeText) analyzeText.textContent = job.ultimo_evento || 'Pre-analizando cuadros con YOLOv8 + OCR...';
        if (analyzePct) analyzePct.textContent = `${pct}%`;
        if (analyzeFill) analyzeFill.style.width = `${pct}%`;
    }

    let badgeLabel = 'LISTO';
    let badgeClass = 'badge-blue';
    if (isAnalyzing) {
        badgeLabel = 'ANALIZANDO';
        badgeClass = 'badge-amber';
    } else if (isPlaying) {
        badgeLabel = 'REPRODUCIENDO';
        badgeClass = 'badge-green';
    } else if (isPaused) {
        badgeLabel = 'PAUSADO';
        badgeClass = 'badge-amber';
    } else if (isFinished) {
        badgeLabel = 'FINALIZADO';
        badgeClass = 'badge-blue';
    } else if (simPlayer.state === 'STOPPED') {
        badgeLabel = 'DETENIDO';
        badgeClass = 'badge-amber';
    } else if (simPlayer.state === 'ERROR') {
        badgeLabel = 'ERROR';
        badgeClass = 'badge-red';
    }
    if (estadoBadge) {
        estadoBadge.textContent = badgeLabel;
        estadoBadge.className = `badge ${badgeClass}`;
    }

    if (counterEl) {
        counterEl.textContent = `Ciclo #${simPlayer.cycle} · ${simPlayer.sentCount} eventos enviados`;
    }

    const canControl = Boolean(simPlayer.timeline) && !isAnalyzing;
    if (playBtn) {
        playBtn.disabled = !canControl;
        if (isPlaying) {
            playBtn.innerHTML = `${ICON_PAUSE_SVG} <span>Pausar</span>`;
            playBtn.className = 'btn btn-danger btn-sm';
        } else if (isPaused) {
            playBtn.innerHTML = `${ICON_PLAY_SVG} <span>Reanudar</span>`;
            playBtn.className = 'btn btn-primary btn-sm';
        } else {
            playBtn.innerHTML = `${ICON_PLAY_SVG} <span>Reproducir</span>`;
            playBtn.className = 'btn btn-primary btn-sm';
        }
    }
    if (stopBtn) stopBtn.disabled = !canControl;

    if (cardIn) cardIn.classList.toggle('is-active', isPlaying && simPlayer.phase === 'ingreso');
    if (cardOut) cardOut.classList.toggle('is-active', isPlaying && simPlayer.phase === 'salida');
    if (phIn) phIn.style.display = (isPlaying && simPlayer.phase === 'ingreso') ? 'inline' : 'none';
    if (phOut) phOut.style.display = (isPlaying && simPlayer.phase === 'salida') ? 'inline' : 'none';
}

async function dispatchTimelineEvent(ev, job) {
    if (!ev || !job) return;
    try {
        const res = await fetch('../api/registrar_acceso.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                placa: ev.placa,
                tipo_vehiculo: ev.tipo_vehiculo || 'Vehiculo',
                color_vehiculo: ev.color_vehiculo || '',
                confianza: ev.confianza || 0,
                puerta: decodeEntities(job.puerta || 'Puerta Principal'),
                sentido: ev.sentido,
                foto_panoramica: ev.evidencia_foto || '',
                foto_placa: ev.evidencia_placa || '',
                foto_chofer: ev.evidencia_chofer || ''
            })
        });
        if (res.ok) {
            simPlayer.sentCount += 1;
            const lastEvt = document.getElementById('liveRecLastEvent');
            if (lastEvt) {
                lastEvt.textContent = `Último evento (${formatSec(ev.t)}): [${String(ev.sentido || '').toUpperCase()}] ${ev.placa} (${ev.tipo_vehiculo || 'Vehiculo'})`;
            }
            const upd = document.getElementById('liveRecUpdatedAt');
            if (upd) upd.textContent = new Date().toLocaleTimeString('es-BO');
            updateSimControlsUi();
            fetchAccesos();
            fetchStats();
        }
    } catch (e) {
        console.warn('[SIGAV] Error despachando evento sincronizado:', e);
    }
}

function flushPhaseEvents(phaseName) {
    const tlPhase = simPlayer.timeline ? simPlayer.timeline[phaseName] : null;
    if (!tlPhase || !Array.isArray(tlPhase.events)) return;
    tlPhase.events.forEach(ev => {
        const key = `${phaseName}_${ev.idx}`;
        if (!simPlayer.firedKeys.has(key)) {
            simPlayer.firedKeys.add(key);
            dispatchTimelineEvent(ev, simPlayer.job);
        }
    });
}

function tickPlayback() {
    if (simPlayer.state !== 'PLAYING') return;

    const phase = simPlayer.phase;
    const videoEl = document.getElementById(phase === 'ingreso' ? 'liveVideoIngreso' : 'liveVideoSalida');
    const canvasEl = document.getElementById(phase === 'ingreso' ? 'overlayVideoIngreso' : 'overlayVideoSalida');
    const tlPhase = simPlayer.timeline ? simPlayer.timeline[phase] : null;

    if (videoEl && tlPhase) {
        const t = Number(videoEl.currentTime || 0);
        updateVideoTimeUi(phase);

        const frameData = findFrameAtTime(tlPhase.frames, t);
        simPlayer.lastFrameDrawn[phase] = frameData;
        drawYoloOverlay(videoEl, canvasEl, frameData, tlPhase.width, tlPhase.height);

        if (Array.isArray(tlPhase.events)) {
            tlPhase.events.forEach(ev => {
                const key = `${phase}_${ev.idx}`;
                if (ev.t <= t + 0.08 && !simPlayer.firedKeys.has(key)) {
                    simPlayer.firedKeys.add(key);
                    dispatchTimelineEvent(ev, simPlayer.job);
                }
            });
        }
    }

    simPlayer.rafId = requestAnimationFrame(tickPlayback);
}

function startRafLoop() {
    if (simPlayer.rafId) cancelAnimationFrame(simPlayer.rafId);
    simPlayer.rafId = requestAnimationFrame(tickPlayback);
}

function stopRafLoop() {
    if (simPlayer.rafId) {
        cancelAnimationFrame(simPlayer.rafId);
        simPlayer.rafId = null;
    }
}

function bindSimVideoListeners() {
    if (simPlayer.listenersBound) return;
    const vIn = document.getElementById('liveVideoIngreso');
    const vOut = document.getElementById('liveVideoSalida');
    if (!vIn || !vOut) return;
    simPlayer.listenersBound = true;

    vIn.addEventListener('loadedmetadata', () => updateVideoTimeUi('ingreso'));
    vOut.addEventListener('loadedmetadata', () => updateVideoTimeUi('salida'));

    vIn.addEventListener('ended', () => {
        if (simPlayer.state !== 'PLAYING' || simPlayer.phase !== 'ingreso') return;
        flushPhaseEvents('ingreso');
        clearSimCanvas(document.getElementById('overlayVideoIngreso'));
        simPlayer.phase = 'salida';
        vOut.currentTime = 0;
        vOut.playbackRate = simPlayer.speed;
        vOut.play().catch(() => {});
        updateSimControlsUi();
    });

    vOut.addEventListener('ended', () => {
        if (simPlayer.state !== 'PLAYING' || simPlayer.phase !== 'salida') return;
        flushPhaseEvents('salida');
        clearSimCanvas(document.getElementById('overlayVideoSalida'));

        if (simPlayer.loop) {
            simPlayer.cycle += 1;
            simPlayer.firedKeys.clear();
            simPlayer.phase = 'ingreso';
            vIn.currentTime = 0;
            vIn.playbackRate = simPlayer.speed;
            vIn.play().catch(() => {});
            updateSimControlsUi();
        } else {
            simPlayer.state = 'FINISHED';
            stopRafLoop();
            updateSimControlsUi();
        }
    });
}

function togglePlayPauseGrabacion() {
    if (!simPlayer.timeline || simPlayer.state === 'ANALYZING') return;
    bindSimVideoListeners();

    const vIn = document.getElementById('liveVideoIngreso');
    const vOut = document.getElementById('liveVideoSalida');
    if (!vIn || !vOut) return;

    if (simPlayer.state === 'PLAYING') {
        const activeV = (simPlayer.phase === 'ingreso') ? vIn : vOut;
        activeV.pause();
        stopRafLoop();
        simPlayer.state = 'PAUSED';
        updateSimControlsUi();
        return;
    }

    if (simPlayer.state === 'PAUSED') {
        const activeV = (simPlayer.phase === 'ingreso') ? vIn : vOut;
        simPlayer.state = 'PLAYING';
        activeV.playbackRate = simPlayer.speed;
        activeV.play().catch(() => {});
        updateSimControlsUi();
        startRafLoop();
        return;
    }

    // Desde READY o FINISHED iniciar desde Entrada 0:00
    if (simPlayer.state === 'FINISHED') {
        simPlayer.cycle += 1;
    }
    simPlayer.firedKeys.clear();
    simPlayer.phase = 'ingreso';
    clearSimCanvas(document.getElementById('overlayVideoIngreso'));
    clearSimCanvas(document.getElementById('overlayVideoSalida'));
    vOut.pause();
    vOut.currentTime = 0;
    updateVideoTimeUi('salida');

    vIn.currentTime = 0;
    vIn.playbackRate = simPlayer.speed;
    simPlayer.state = 'PLAYING';
    vIn.play().catch(() => {});
    updateSimControlsUi();
    startRafLoop();
}

function stopGrabacionPlayback() {
    stopRafLoop();
    const vIn = document.getElementById('liveVideoIngreso');
    const vOut = document.getElementById('liveVideoSalida');
    [vIn, vOut].forEach(v => {
        if (v) {
            v.pause();
            v.currentTime = 0;
        }
    });
    clearSimCanvas(document.getElementById('overlayVideoIngreso'));
    clearSimCanvas(document.getElementById('overlayVideoSalida'));
    simPlayer.lastFrameDrawn = { ingreso: null, salida: null };
    simPlayer.phase = 'ingreso';
    simPlayer.firedKeys.clear();
    if (simPlayer.timeline) {
        simPlayer.state = 'STOPPED';
    }
    updateVideoTimeUi('ingreso');
    updateVideoTimeUi('salida');
    updateSimControlsUi();
}

function setGrabacionSpeed(rate) {
    const spd = Math.max(0.25, Math.min(2.0, Number(rate) || 1.0));
    simPlayer.speed = spd;
    document.querySelectorAll('#liveRecSpeedGroup .live-rec-speed-btn').forEach(btn => {
        btn.classList.toggle('active', Number(btn.dataset.speed) === spd);
    });
    const vIn = document.getElementById('liveVideoIngreso');
    const vOut = document.getElementById('liveVideoSalida');
    if (vIn) vIn.playbackRate = spd;
    if (vOut) vOut.playbackRate = spd;
}

function onLoopToggleChange() {
    const chk = document.getElementById('liveRecLoopToggle');
    if (chk) simPlayer.loop = Boolean(chk.checked);
}

function hideLiveRecordingsPanel() {
    stopRafLoop();
    if (simPlayer.analyzeTimer) {
        clearTimeout(simPlayer.analyzeTimer);
        simPlayer.analyzeTimer = null;
    }
    simPlayer.job = null;
    simPlayer.timeline = null;
    simPlayer.loadedJobId = null;
    simPlayer.loadingJobId = null;
    simPlayer.state = 'IDLE';
    simPlayer.firedKeys.clear();
    simPlayer.lastFrameDrawn = { ingreso: null, salida: null };

    const panel = document.getElementById('liveRecordingsPanel');
    if (panel) panel.style.display = 'none';

    ['liveVideoIngreso', 'liveVideoSalida'].forEach(vidId => {
        const v = document.getElementById(vidId);
        if (v) {
            v.pause();
            v.removeAttribute('src');
            delete v.dataset.loadedSrc;
        }
    });
    clearSimCanvas(document.getElementById('overlayVideoIngreso'));
    clearSimCanvas(document.getElementById('overlayVideoSalida'));
}

async function loadTimelineAndPrepare(job) {
    const jid = Number(job.id);
    if (!job.timeline_url || simPlayer.loadingJobId === jid || simPlayer.loadedJobId === jid) {
        return;
    }
    simPlayer.loadingJobId = jid;
    try {
        const res = await fetch(`${job.timeline_url}?t=${Date.now()}`);
        if (!res.ok) throw new Error('Timeline no disponible');
        const tl = await res.json();

        simPlayer.timeline = tl;
        simPlayer.loadedJobId = jid;
        simPlayer.state = 'READY';
        simPlayer.phase = 'ingreso';
        simPlayer.cycle = 1;
        simPlayer.sentCount = 0;
        simPlayer.firedKeys.clear();

        const vIn = document.getElementById('liveVideoIngreso');
        const vOut = document.getElementById('liveVideoSalida');
        const srcIn = job.url_ingreso || (`../uploads/grabaciones/${encodeURIComponent(job.video_ingreso || '')}`);
        const srcOut = job.url_salida || (`../uploads/grabaciones/${encodeURIComponent(job.video_salida || '')}`);

        if (vIn && vIn.dataset.loadedSrc !== srcIn) {
            vIn.dataset.loadedSrc = srcIn;
            vIn.src = srcIn;
            vIn.load();
        }
        if (vOut && vOut.dataset.loadedSrc !== srcOut) {
            vOut.dataset.loadedSrc = srcOut;
            vOut.src = srcOut;
            vOut.load();
        }

        updateVideoTimeUi('ingreso');
        updateVideoTimeUi('salida');

        const lastEvt = document.getElementById('liveRecLastEvent');
        if (lastEvt) {
            const evIn = (tl.ingreso && tl.ingreso.events) ? tl.ingreso.events.length : 0;
            const evOut = (tl.salida && tl.salida.events) ? tl.salida.events.length : 0;
            lastEvt.textContent = `Timeline cargado: ${evIn} entrada(s) y ${evOut} salida(s) listas para reproducir`;
        }
        updateSimControlsUi();

        if (simPlayer.autoPlayPending) {
            simPlayer.autoPlayPending = false;
            togglePlayPauseGrabacion();
        }
    } catch (e) {
        simPlayer.state = 'ERROR';
        updateSimControlsUi();
    } finally {
        simPlayer.loadingJobId = null;
    }
}

function scheduleAnalyzePoll() {
    if (simPlayer.analyzeTimer) clearTimeout(simPlayer.analyzeTimer);
    simPlayer.analyzeTimer = setTimeout(() => {
        fetchLiveRecordingsStatus();
    }, 1200);
}

function renderLiveRecordingsPanel(job) {
    const panel = document.getElementById('liveRecordingsPanel');
    if (!panel) return;
    if (!job) {
        hideLiveRecordingsPanel();
        return;
    }

    bindSimVideoListeners();
    const isNewJob = !simPlayer.job || Number(simPlayer.job.id) !== Number(job.id);
    simPlayer.job = job;
    panel.style.display = 'block';

    const fileIn = document.getElementById('liveRecFileIngreso');
    const fileOut = document.getElementById('liveRecFileSalida');
    if (fileIn) fileIn.textContent = job.video_ingreso || '';
    if (fileOut) fileOut.textContent = job.video_salida || '';

    if (isNewJob) {
        stopRafLoop();
        simPlayer.timeline = null;
        simPlayer.loadedJobId = null;
        simPlayer.loop = (parseInt(job.ciclo_continuo, 10) === 1);
        const loopChk = document.getElementById('liveRecLoopToggle');
        if (loopChk) loopChk.checked = simPlayer.loop;
        clearSimCanvas(document.getElementById('overlayVideoIngreso'));
        clearSimCanvas(document.getElementById('overlayVideoSalida'));
    }

    if (job.estado === 'ANALIZANDO') {
        simPlayer.state = 'ANALYZING';
        const srcIn = job.url_ingreso || (`../uploads/grabaciones/${encodeURIComponent(job.video_ingreso || '')}`);
        const srcOut = job.url_salida || (`../uploads/grabaciones/${encodeURIComponent(job.video_salida || '')}`);
        const vIn = document.getElementById('liveVideoIngreso');
        const vOut = document.getElementById('liveVideoSalida');
        if (vIn && vIn.dataset.loadedSrc !== srcIn) {
            vIn.dataset.loadedSrc = srcIn;
            vIn.src = srcIn;
            vIn.load();
        }
        if (vOut && vOut.dataset.loadedSrc !== srcOut) {
            vOut.dataset.loadedSrc = srcOut;
            vOut.src = srcOut;
            vOut.load();
        }
        updateSimControlsUi();
        scheduleAnalyzePoll();
        return;
    }

    if (simPlayer.analyzeTimer) {
        clearTimeout(simPlayer.analyzeTimer);
        simPlayer.analyzeTimer = null;
    }

    if (job.timeline_ready && job.timeline_url) {
        if (simPlayer.loadedJobId !== Number(job.id)) {
            loadTimelineAndPrepare(job);
        } else {
            updateSimControlsUi();
        }
    } else {
        if (job.estado === 'ERROR') {
            simPlayer.state = 'ERROR';
            const lastEvt = document.getElementById('liveRecLastEvent');
            if (lastEvt) lastEvt.textContent = job.ultimo_evento || 'Error durante pre-análisis IA';
        }
        updateSimControlsUi();
    }
}

async function fetchLiveRecordingsStatus() {
    if (!document.getElementById('liveRecordingsPanel')) return;
    try {
        const res = await fetch('../api/grabaciones.php?action=estado');
        if (!res.ok) return;
        const data = await res.json();
        if (data.status !== 'success') return;
        const rows = data.grabaciones || [];
        renderLiveRecordingsPanel(rows.length > 0 ? rows[0] : null);
    } catch (e) {}
}

async function submitGrabacion(event) {
    event.preventDefault();
    const form = document.getElementById('grabacionForm');
    const fb = document.getElementById('grabacionFeedback');
    const prog = document.getElementById('grabacionProgress');
    const btn = document.getElementById('grabSubmitBtn');

    if (fb) fb.style.display = 'none';
    if (prog) prog.style.display = 'block';
    if (btn) btn.disabled = true;

    try {
        const fd = new FormData(form);
        fd.append('action', 'subir');
        const chk = document.getElementById('chkCicloContinuo');
        if (chk && !chk.checked) {
            fd.set('ciclo_continuo', '0');
        }

        const res = await fetch('../api/grabaciones.php', { method: 'POST', body: fd });
        const data = await res.json();

        if (data.status === 'success') {
            form.reset();
            if (chk) chk.checked = true;
            closeGrabacionModal();
            showDashFlash(data.message);
            simPlayer.autoPlayPending = true;
            if (data.grabacion) {
                renderLiveRecordingsPanel(data.grabacion);
                const panel = document.getElementById('liveRecordingsPanel');
                if (panel) panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            } else {
                await fetchLiveRecordingsStatus();
            }
        } else if (fb) {
            fb.textContent = data.message || 'No se pudo iniciar la grabación.';
            fb.style.display = 'block';
        }
    } catch (e) {
        if (fb) {
            fb.textContent = 'Error de conexión al subir grabaciones: ' + e.message;
            fb.style.display = 'block';
        }
    } finally {
        if (prog) prog.style.display = 'none';
        if (btn) btn.disabled = false;
    }
}

async function deleteActiveGrabacion() {
    if (!simPlayer.job) return;
    if (!confirm('¿Detener y quitar esta grabación del Monitor en Vivo?')) return;

    const jobId = simPlayer.job.id;
    stopGrabacionPlayback();
    const fd = new FormData();
    fd.append('action', 'eliminar');
    fd.append('id', String(jobId));
    try {
        const res = await fetch('../api/grabaciones.php', { method: 'POST', body: fd });
        const data = await res.json();
        if (data.status === 'success') {
            hideLiveRecordingsPanel();
            showDashFlash(data.message);
        } else {
            showDashFlash(data.message || 'No se pudo quitar la grabación.', true);
        }
    } catch (e) {
        showDashFlash('Error de red: ' + e.message, true);
    }
}

window.addEventListener('resize', () => {
    if (simPlayer.state === 'PAUSED' && simPlayer.timeline) {
        const phase = simPlayer.phase;
        const vEl = document.getElementById(phase === 'ingreso' ? 'liveVideoIngreso' : 'liveVideoSalida');
        const cEl = document.getElementById(phase === 'ingreso' ? 'overlayVideoIngreso' : 'overlayVideoSalida');
        const tlPhase = simPlayer.timeline[phase];
        if (vEl && cEl && tlPhase) {
            drawYoloOverlay(vEl, cEl, simPlayer.lastFrameDrawn[phase], tlPhase.width, tlPhase.height);
        }
    }
});

/** Iniciar polling únicamente si estamos en el Monitor en Vivo */
if (document.getElementById('liveTableBody')) {
    fetchStats();
    fetchAccesos();
    fetchLiveRecordingsStatus();
    setInterval(() => {
        fetchStats();
        fetchAccesos();
        if (simPlayer.state !== 'PLAYING' && simPlayer.state !== 'PAUSED') {
            fetchLiveRecordingsStatus();
        }
    }, REFRESH_MS);
}
