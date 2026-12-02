<?php
/**
 * SIGAV-UAGRM | Dashboard - Monitor en Vivo
 * Muestra estadísticas en tiempo real y la tabla de últimos accesos.
 * Los datos se actualizan mediante AJAX sin recargar la página.
 */
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../config/database.php';

$puertasRegistradas = [];
try {
    $pdoDash = getDBConnection();
    $puertasRegistradas = $pdoDash->query("SELECT DISTINCT nombre FROM camaras ORDER BY nombre ASC")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $puertasRegistradas = [];
}
?>

<style>
.live-rec-panel {
    display: none;
    margin-bottom: 24px;
}
.live-rec-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    padding: 14px 20px;
    border-bottom: 1px solid var(--outline-variant);
}
.live-rec-title-group {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.live-rec-title-group h3 {
    margin: 0;
    font-size: 0.98rem;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}
.live-rec-controls {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.live-rec-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    padding: 16px 20px;
}
.live-rec-card {
    background: var(--surface-2);
    border: 1px solid var(--outline-variant);
    border-radius: var(--radius-sm);
    padding: 12px;
    display: flex;
    flex-direction: column;
    gap: 10px;
    transition: border-color 0.25s ease, box-shadow 0.25s ease;
}
.live-rec-card.is-active {
    border-color: var(--primary);
    box-shadow: 0 0 0 1px var(--primary);
}
.live-rec-card-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.live-rec-filename {
    font-size: 0.74rem;
    color: var(--on-surface-muted);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 100%;
}
.live-rec-video-box {
    position: relative;
    width: 100%;
    background: #0b0e14;
    border-radius: var(--radius-sm);
    overflow: hidden;
    border: 1px solid var(--outline-variant);
}
.live-rec-video-box video {
    width: 100%;
    height: auto;
    max-height: 250px;
    object-fit: contain;
    display: block;
}
.live-rec-overlay {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    pointer-events: none;
}
.live-rec-progress-track {
    width: 100%;
    height: 5px;
    background: var(--surface-3);
    border-radius: 99px;
    overflow: hidden;
}
.live-rec-progress-fill {
    height: 100%;
    width: 0%;
    background: var(--primary);
    border-radius: 99px;
    transition: width 0.08s linear;
}
.live-rec-time {
    font-size: 0.74rem;
    font-variant-numeric: tabular-nums;
    color: var(--on-surface-muted);
    font-weight: 600;
}
.live-rec-analyze-banner {
    display: none;
    padding: 12px 20px;
    background: var(--surface-2);
    border-bottom: 1px solid var(--outline-variant);
    flex-direction: column;
    gap: 8px;
}
.live-rec-analyze-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    font-size: 0.84rem;
    color: var(--on-surface);
}
.live-rec-analyze-track {
    width: 100%;
    height: 7px;
    background: var(--surface-3);
    border-radius: 99px;
    overflow: hidden;
}
.live-rec-analyze-fill {
    height: 100%;
    width: 0%;
    background: var(--primary);
    border-radius: 99px;
    transition: width 0.3s ease;
}
.live-rec-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    padding: 10px 20px;
    background: var(--surface-2);
    border-bottom: 1px solid var(--outline-variant);
}
.live-rec-btn-group {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.live-rec-speed-group {
    display: inline-flex;
    align-items: center;
    background: var(--surface-1);
    border: 1px solid var(--outline-variant);
    border-radius: var(--radius-sm);
    padding: 2px;
    gap: 2px;
}
.live-rec-speed-btn {
    border: none;
    background: transparent;
    color: var(--on-surface-variant);
    font-size: 0.74rem;
    font-weight: 600;
    padding: 4px 8px;
    border-radius: calc(var(--radius-sm) - 2px);
    cursor: pointer;
    transition: background var(--transition), color var(--transition);
}
.live-rec-speed-btn:hover {
    color: var(--on-surface);
    background: var(--surface-overlay);
}
.live-rec-speed-btn.active {
    background: var(--primary);
    color: #ffffff;
}
.live-rec-loop-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 0.78rem;
    color: var(--on-surface-variant);
    background: var(--surface-1);
    border: 1px solid var(--outline-variant);
    padding: 4px 10px;
    border-radius: var(--radius-sm);
    cursor: pointer;
    user-select: none;
}
.live-rec-loop-pill input {
    accent-color: var(--primary);
    cursor: pointer;
}
.live-rec-ticker {
    padding: 10px 20px 14px;
    border-top: 1px solid var(--outline-variant);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    font-size: 0.82rem;
    color: var(--on-surface-variant);
}
@media (max-width: 768px) {
    .live-rec-grid {
        grid-template-columns: 1fr;
        padding: 12px;
    }
    .live-rec-header,
    .live-rec-toolbar,
    .live-rec-analyze-banner {
        padding: 12px 14px;
    }
    .live-rec-ticker {
        padding: 10px 14px 12px;
    }
}
</style>

<div id="dashFlashContainer"></div>

<?php if (($_GET['error'] ?? '') === 'acceso_denegado'): ?>
    <div class="login-error" id="accessDeniedMsg" style="display:flex;align-items:center;gap:8px;">
        <?php echo sigav_icon('alerta', 18); ?> Acceso restringido: su rol operativo no tiene permisos para acceder a módulos administrativos.
    </div>
<?php endif; ?>

<!-- Banner de Alerta de Seguridad en Tiempo Real (RF10) -->
<div class="alert-banner" id="securityAlertBanner" role="alert">
    <span id="securityAlertText"></span>
    <button type="button" class="modal-close" onclick="dismissSecurityBanner()" aria-label="Cerrar alerta">&times;</button>
</div>

<!-- Tarjetas de Estadísticas -->
<div class="stats-grid" id="statsGrid">
    <div class="stat-card blue">
        <div class="stat-icon"><?php echo sigav_icon('car', 24); ?></div>
        <div class="stat-value" id="statAforo">0</div>
        <div class="stat-label">Vehículos Adentro (Aforo)</div>
    </div>
    <div class="stat-card green">
        <div class="stat-icon"><?php echo sigav_icon('ingreso', 24); ?></div>
        <div class="stat-value" id="statIngresos">0</div>
        <div class="stat-label">Ingresos Hoy</div>
    </div>
    <div class="stat-card amber">
        <div class="stat-icon"><?php echo sigav_icon('salida', 24); ?></div>
        <div class="stat-value" id="statSalidas">0</div>
        <div class="stat-label">Salidas Hoy</div>
    </div>
    <div class="stat-card red">
        <div class="stat-icon"><?php echo sigav_icon('alerta', 24); ?></div>
        <div class="stat-value" id="statAlertas">0</div>
        <div class="stat-label">Alertas Críticas</div>
    </div>
</div>

<!-- Panel En Vivo de Grabaciones Subidas (Entrada / Salida) — Desplaza abajo la tabla al activarse -->
<div class="table-wrapper live-rec-panel" id="liveRecordingsPanel">
    <div class="live-rec-header">
        <div class="live-rec-title-group">
            <h3><?php echo sigav_icon('film', 18); ?> Grabaciones en Vivo</h3>
            <span class="badge badge-blue" id="liveRecPuertaBadge">Puerta</span>
            <span class="badge badge-green" id="liveRecEstadoBadge">ANALIZANDO</span>
        </div>
        <div class="live-rec-controls">
            <span id="liveRecCounter" style="font-size:0.78rem;color:var(--on-surface-muted);font-weight:600;">Ciclo #1 · 0 eventos enviados</span>
        </div>
    </div>

    <div class="live-rec-analyze-banner" id="liveRecAnalyzeBanner">
        <div class="live-rec-analyze-row">
            <div style="display:flex;align-items:center;gap:8px;min-width:0;">
                <span class="sigav-spinner" style="width:16px;height:16px;margin:0;flex-shrink:0;"></span>
                <span id="liveRecAnalyzeText" style="font-weight:600;">Pre-analizando cuadros con YOLOv8 + OCR...</span>
            </div>
            <span id="liveRecAnalyzePct" style="font-weight:700;font-variant-numeric:tabular-nums;">0%</span>
        </div>
        <div class="live-rec-analyze-track">
            <div class="live-rec-analyze-fill" id="liveRecAnalyzeFill"></div>
        </div>
    </div>

    <div class="live-rec-toolbar" id="liveRecToolbar">
        <div class="live-rec-btn-group">
            <button type="button" class="btn btn-primary btn-sm" id="liveRecPlayPauseBtn" onclick="togglePlayPauseGrabacion()" disabled>
                <?php echo sigav_icon('play', 13); ?> <span>Reproducir</span>
            </button>
            <button type="button" class="btn btn-outline btn-sm" id="liveRecStopBtn" onclick="stopGrabacionPlayback()" disabled>
                <?php echo sigav_icon('square', 13); ?> Stop
            </button>
            <div class="live-rec-speed-group" id="liveRecSpeedGroup" role="group" aria-label="Velocidad de reproducción">
                <button type="button" class="live-rec-speed-btn" data-speed="0.25" onclick="setGrabacionSpeed(0.25)">0.25x</button>
                <button type="button" class="live-rec-speed-btn" data-speed="0.5" onclick="setGrabacionSpeed(0.5)">0.5x</button>
                <button type="button" class="live-rec-speed-btn" data-speed="0.75" onclick="setGrabacionSpeed(0.75)">0.75x</button>
                <button type="button" class="live-rec-speed-btn active" data-speed="1" onclick="setGrabacionSpeed(1)">1x</button>
            </div>
        </div>
        <div class="live-rec-btn-group">
            <label class="live-rec-loop-pill" for="liveRecLoopToggle">
                <input type="checkbox" id="liveRecLoopToggle" onchange="onLoopToggleChange()" checked>
                <span>Ciclo continuo</span>
            </label>
            <button type="button" class="btn btn-outline btn-sm" id="liveRecDeleteBtn" onclick="deleteActiveGrabacion()" title="Quitar grabaciones del monitor">
                <?php echo sigav_icon('trash', 14); ?> Quitar
            </button>
        </div>
    </div>

    <div class="live-rec-grid">
        <div class="live-rec-card" id="liveRecCardIngreso">
            <div class="live-rec-card-head">
                <div style="display:flex;align-items:center;gap:8px;">
                    <span class="badge badge-blue">ENTRADA</span>
                    <span id="liveRecPhaseIngreso" style="font-size:0.74rem;font-weight:600;color:var(--primary);display:none;">En reproducción · YOLO activo</span>
                </div>
                <span class="live-rec-time" id="liveRecTimeIngreso">0:00 / 0:00</span>
            </div>
            <div class="live-rec-video-box">
                <video id="liveVideoIngreso" muted playsinline preload="auto"></video>
                <canvas id="overlayVideoIngreso" class="live-rec-overlay"></canvas>
            </div>
            <div class="live-rec-progress-track">
                <div class="live-rec-progress-fill" id="liveRecBarIngreso"></div>
            </div>
            <span class="live-rec-filename" id="liveRecFileIngreso"></span>
        </div>

        <div class="live-rec-card" id="liveRecCardSalida">
            <div class="live-rec-card-head">
                <div style="display:flex;align-items:center;gap:8px;">
                    <span class="badge badge-red">SALIDA</span>
                    <span id="liveRecPhaseSalida" style="font-size:0.74rem;font-weight:600;color:var(--primary);display:none;">En reproducción · YOLO activo</span>
                </div>
                <span class="live-rec-time" id="liveRecTimeSalida">0:00 / 0:00</span>
            </div>
            <div class="live-rec-video-box">
                <video id="liveVideoSalida" muted playsinline preload="auto"></video>
                <canvas id="overlayVideoSalida" class="live-rec-overlay"></canvas>
            </div>
            <div class="live-rec-progress-track">
                <div class="live-rec-progress-fill" id="liveRecBarSalida"></div>
            </div>
            <span class="live-rec-filename" id="liveRecFileSalida"></span>
        </div>
    </div>

    <div class="live-rec-ticker">
        <div style="display:flex;align-items:center;gap:8px;min-width:0;">
            <span class="live-dot"></span>
            <span id="liveRecLastEvent" style="overflow:hidden;text-overflow:ellipsis;">Esperando inicio de reproducción sincronizada...</span>
        </div>
        <span id="liveRecUpdatedAt" style="font-size:0.74rem;color:var(--on-surface-muted);"></span>
    </div>
</div>

<!-- Tabla de Últimos Accesos en Vivo -->
<div class="table-wrapper" id="liveTableWrapper">
    <div class="table-header">
        <h3 style="display:flex;align-items:center;gap:8px;"><?php echo sigav_icon('activity', 20); ?> Últimos Accesos Detectados</h3>
        <div class="table-actions" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
            <button type="button" class="btn btn-primary btn-sm" id="openUploadRecordingBtn" onclick="openGrabacionModal()">
                <?php echo sigav_icon('film', 14); ?> Subir grabación
            </button>
            <div class="live-indicator">
                <span class="live-dot"></span> Actualización automática
            </div>
        </div>
    </div>
    <div class="table-scroll">
    <table class="data-table" id="liveTable">
        <thead>
            <tr>
                <th>Hora</th>
                <th>Placa</th>
                <th>Tipo</th>
                <th>Color</th>
                <th>Confianza IA</th>
                <th>Puerta</th>
                <th>Estado</th>
                <th>Evidencia</th>
            </tr>
        </thead>
        <tbody id="liveTableBody">
            <tr>
                <td colspan="8" style="text-align: center; color: var(--on-surface-muted); padding: 40px;">
                    Esperando detecciones de la IA...
                </td>
            </tr>
        </tbody>
    </table>
    </div>
</div>

<!-- Modal de Evidencia Fotográfica -->
<div class="modal-overlay" id="evidenceModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 id="modalTitle">Evidencia - Placa: ---</h3>
            <button class="modal-close" onclick="closeModal()" id="modalCloseBtn">&times;</button>
        </div>
        <div class="modal-body">
            <div class="evidence-grid" id="evidenceGrid">
                <!-- Se llena dinámicamente por JS -->
            </div>
        </div>
    </div>
</div>

<!-- Modal de Corrección Manual de Placa (RF12) -->
<div class="modal-overlay" id="corregirPlacaModal">
    <div class="modal-box" style="max-width:440px;">
        <div class="modal-header">
            <h3 style="display:flex;align-items:center;gap:8px;"><?php echo sigav_icon('clipboard', 20); ?> Corregir Lectura de Placa</h3>
            <button class="modal-close" onclick="closeCorregirModal()" id="corregirCloseBtn">&times;</button>
        </div>
        <div class="modal-body">
            <div id="corregirPlacaPreview" style="display:none;margin-bottom:14px;text-align:center;">
                <img id="corregirPlacaImg" src="" alt="Captura de placa"
                     style="max-height:110px;border-radius:var(--radius-sm);border:1px solid var(--outline-variant);object-fit:contain;">
            </div>
            <div id="corregirPlacaFeedback" class="login-error" style="display:none;"></div>
            <form id="corregirPlacaForm" onsubmit="submitCorregirPlaca(event)">
                <input type="hidden" id="corregirRegistroId" value="">
                <div class="form-group">
                    <label for="placaCorregidaInput">Matrícula Correcta *</label>
                    <input type="text" id="placaCorregidaInput" maxlength="15" required
                           placeholder="Ej: 233BTP"
                           style="text-transform:uppercase;font-weight:700;letter-spacing:0.08em;font-size:1.05rem;">
                </div>
                <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px;">
                    <button type="button" class="btn btn-outline btn-sm" onclick="closeCorregirModal()">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="guardarCorreccionBtn">Guardar Corrección</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Subir Grabación (Entrada + Salida + Puerta + Ciclo Continuo) -->
<div class="modal-overlay" id="grabacionModal">
    <div class="modal-box" style="max-width:520px;">
        <div class="modal-header">
            <h3 style="display:flex;align-items:center;gap:8px;"><?php echo sigav_icon('film', 18); ?> Subir grabación (Entrada y Salida)</h3>
            <button type="button" class="modal-close" onclick="closeGrabacionModal()">&times;</button>
        </div>
        <div class="modal-body">
            <?php if (empty($puertasRegistradas)): ?>
                <div class="login-error" style="margin-bottom:14px;">
                    Primero debe registrar al menos una puerta en Gestión de Cámaras para poder asociar la grabación.
                </div>
            <?php endif; ?>

            <div id="grabacionFeedback" class="login-error" style="display:none;"></div>

            <form id="grabacionForm" onsubmit="submitGrabacion(event)">
                <div class="form-group">
                    <label for="grabPuerta">Puerta donde se originó la grabación *</label>
                    <select name="puerta" id="grabPuerta" required <?php echo empty($puertasRegistradas) ? 'disabled' : ''; ?>>
                        <?php if (empty($puertasRegistradas)): ?>
                            <option value="">Sin puertas registradas</option>
                        <?php else: ?>
                            <?php foreach ($puertasRegistradas as $pNom): ?>
                                <option value="<?php echo htmlspecialchars($pNom, ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars($pNom); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="videoIngreso">1. Grabación de Entrada (MP4, WEBM, MOV) *</label>
                    <input type="file" name="video_ingreso" id="videoIngreso" accept="video/*" required>
                </div>

                <div class="form-group">
                    <label for="videoSalida">2. Grabación de Salida (MP4, WEBM, MOV) *</label>
                    <input type="file" name="video_salida" id="videoSalida" accept="video/*" required>
                </div>

                <div class="form-group" style="margin-top:10px;">
                    <label class="demo-auto-toggle" for="chkCicloContinuo" style="width:100%;justify-content:flex-start;">
                        <input type="checkbox" name="ciclo_continuo" id="chkCicloContinuo" value="1" checked>
                        <span>Repetir en ciclo continuo (bucle infinito hasta detener el ciclo)</span>
                    </label>
                </div>

                <div id="grabacionProgress" style="display:none;text-align:center;padding:12px 0;">
                    <div class="sigav-spinner" style="width:28px;height:28px;margin-bottom:8px;"></div>
                    <span style="font-size:0.84rem;color:var(--on-surface-variant);">Subiendo videos e iniciando pre-análisis IA...</span>
                </div>

                <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
                    <button type="button" class="btn btn-outline btn-sm" onclick="closeGrabacionModal()">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="grabSubmitBtn" <?php echo empty($puertasRegistradas) ? 'disabled' : ''; ?>>
                        Subir y Pre-Analizar con IA
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="../assets/js/dashboard.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/dashboard.js') ?: '2'; ?>"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
