<?php
/**
 * SIGAV-UAGRM | Gestión de Cámaras y Grabaciones de Simulación
 * Acceso exclusivo para Administrador del Sistema.
 */
$requireAdmin = true;
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$esAdminPre = isset($_SESSION['user_id']) &&
    ((($_SESSION['user_role'] ?? '') === 'Administrador') || ((int) ($_SESSION['id_rol'] ?? 0) === 1));
if (!$esAdminPre) {
    header('Location: dashboard.php?error=acceso_denegado');
    exit;
}

require_once __DIR__ . '/../config/database.php';

$pdo = getDBConnection();

// Auto-crear tabla de cámaras si no existe
$pdo->exec("
CREATE TABLE IF NOT EXISTS camaras (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    ip_url VARCHAR(255) NOT NULL,
    sentido ENUM('ingreso', 'salida') NOT NULL,
    activa BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

// Procesar POST con PRG (Post/Redirect/Get) para evitar reenvíos y permitir flash limpio
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $flashMsg = '';
    $flashType = 'success';

    if ($action === 'crear' || $action === 'editar') {
        $id      = (int) ($_POST['id'] ?? 0);
        $nombre  = htmlspecialchars(trim((string) ($_POST['nombre'] ?? '')), ENT_QUOTES, 'UTF-8');
        $ip_url  = trim((string) ($_POST['ip_url'] ?? ''));
        $sentido = in_array($_POST['sentido'] ?? '', ['ingreso', 'salida'], true) ? $_POST['sentido'] : 'ingreso';

        if ($nombre === '' || $ip_url === '') {
            $flashMsg = 'El nombre de la puerta y la IP/URL son obligatorios.';
            $flashType = 'error';
        } elseif ($action === 'editar' && $id > 0) {
            $stmt = $pdo->prepare("UPDATE camaras SET nombre = :nombre, ip_url = :ip, sentido = :sentido WHERE id = :id");
            $stmt->execute([':nombre' => $nombre, ':ip' => $ip_url, ':sentido' => $sentido, ':id' => $id]);
            $flashMsg = "Cámara '{$nombre}' actualizada exitosamente.";
        } else {
            $stmt = $pdo->prepare("INSERT INTO camaras (nombre, ip_url, sentido, activa) VALUES (:nombre, :ip, :sentido, 1)");
            $stmt->execute([':nombre' => $nombre, ':ip' => $ip_url, ':sentido' => $sentido]);
            $flashMsg = "Cámara '{$nombre}' añadida exitosamente.";
        }
    } elseif ($action === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        $estado = (int) ($_POST['estado'] ?? 0);
        $stmt = $pdo->prepare("UPDATE camaras SET activa = :estado WHERE id = :id");
        $stmt->execute([':estado' => $estado, ':id' => $id]);
        $flashMsg = "Estado de cámara actualizado.";
    } elseif ($action === 'eliminar') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("DELETE FROM camaras WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $flashMsg = "Cámara eliminada correctamente.";
    }

    $_SESSION['camaras_flash'] = ['msg' => $flashMsg, 'type' => $flashType];
    header('Location: camaras.php');
    exit;
}

$flash = $_SESSION['camaras_flash'] ?? null;
unset($_SESSION['camaras_flash']);
$msg = $flash['msg'] ?? '';
$msgType = $flash['type'] ?? 'success';

require_once __DIR__ . '/../includes/header.php';

$camaras = $pdo->query("SELECT * FROM camaras ORDER BY id DESC")->fetchAll();
?>

<style>
#camarasTable { min-width: 0; }
#camarasTable thead th, #camarasTable tbody td {
    padding: 10px 11px;
}
#camarasTable td:nth-child(3) {
    white-space: normal;
    word-break: break-word;
}
</style>

<div id="flashContainer">
<?php if ($msg): ?>
    <div class="<?php echo $msgType === 'success' ? 'msg-success' : 'login-error auto-dismiss'; ?>" id="camFlashMsg" style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
        <span><?php echo $msg; ?></span>
        <button type="button" onclick="this.parentElement.style.display='none'" style="background:none;border:none;color:inherit;font-size:1.1rem;cursor:pointer;line-height:1;" aria-label="Cerrar">&times;</button>
    </div>
<?php endif; ?>
</div>

<div class="table-wrapper">
    <div class="table-header">
        <h3 style="display:flex;align-items:center;gap:8px;"><?php echo sigav_icon('video', 20); ?> Conexión de Cámaras (<?php echo count($camaras); ?>)</h3>
        <div class="table-actions">
            <button type="button" class="btn btn-primary btn-sm" id="openCreateCameraBtn" onclick="openCreateCamModal()">
                + Conectar Nueva Cámara
            </button>
        </div>
    </div>
    <div class="table-scroll">
    <table class="data-table" id="camarasTable">
        <thead>
            <tr>
                <th>ID</th>
                <th>Puerta / Ubicación</th>
                <th>IP o URL</th>
                <th>Tipo (Sentido)</th>
                <th>Estado</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if(empty($camaras)): ?>
                <tr><td colspan="6" style="text-align:center;padding:30px;color:var(--on-surface-muted)">No hay cámaras configuradas. Usa el botón superior para registrar una puerta/cámara.</td></tr>
            <?php endif; ?>
            <?php foreach ($camaras as $c): ?>
                <tr>
                    <td><?php echo (int) $c['id']; ?></td>
                    <td style="font-weight:600"><?php echo htmlspecialchars($c['nombre']); ?></td>
                    <td style="font-family:monospace;color:var(--primary)"><?php echo htmlspecialchars($c['ip_url']); ?></td>
                    <td>
                        <span class="badge <?php echo $c['sentido'] === 'ingreso' ? 'badge-blue' : 'badge-red'; ?>">
                            <?php echo strtoupper($c['sentido']); ?>
                        </span>
                    </td>
                    <td>
                        <form method="POST" style="display:inline-block;">
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
                            <input type="hidden" name="estado" value="<?php echo $c['activa'] ? '0' : '1'; ?>">
                            <button type="submit" class="btn btn-sm <?php echo $c['activa'] ? 'btn-success' : 'btn-outline'; ?>" style="font-size:0.7rem;padding:4px 8px;">
                                <?php echo $c['activa'] ? 'ACTIVA' : 'INACTIVA'; ?>
                            </button>
                        </form>
                    </td>
                    <td>
                        <div style="display:inline-flex;align-items:center;gap:6px;">
                            <button type="button" class="btn btn-outline btn-sm"
                                    style="font-size:0.72rem;padding:4px 10px;"
                                    data-id="<?php echo (int) $c['id']; ?>"
                                    data-nombre="<?php echo htmlspecialchars($c['nombre'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-ip="<?php echo htmlspecialchars($c['ip_url'], ENT_QUOTES, 'UTF-8'); ?>"
                                    data-sentido="<?php echo htmlspecialchars($c['sentido'], ENT_QUOTES, 'UTF-8'); ?>"
                                    onclick="openEditCamModal(this)"
                                    title="Editar cámara">
                                <?php echo sigav_icon('edit', 13); ?> Editar
                            </button>
                            <form method="POST" style="display:inline-block;" onsubmit="return confirm('¿Eliminar esta cámara?');">
                                <input type="hidden" name="action" value="eliminar">
                                <input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
                                <button type="submit" class="btn btn-danger btn-sm" style="font-size:0.72rem;padding:4px 8px;" title="Eliminar cámara">
                                    <?php echo sigav_icon('trash', 13); ?>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<!-- Modal Crear / Editar Cámara -->
<div class="modal-overlay" id="camModal">
    <div class="modal-box">
        <div class="modal-header">
            <h3 id="camModalTitle">Conectar Nueva Cámara</h3>
            <button type="button" class="modal-close" onclick="closeCamModal()">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" action="" id="camForm">
                <input type="hidden" name="action" id="camAction" value="crear">
                <input type="hidden" name="id" id="camId" value="">
                <div class="form-group">
                    <label for="camNombre">Nombre de Puerta / Ubicación (Ej: Puerta Norte)</label>
                    <input type="text" name="nombre" id="camNombre" required>
                </div>
                <div class="form-group">
                    <label for="camIpUrl">IP de la Cámara / Celular (Ej: http://192.168.1.10:8080/video)</label>
                    <input type="text" name="ip_url" id="camIpUrl" required placeholder="También puedes usar 0 para la webcam local">
                </div>
                <div class="form-group">
                    <label for="camSentido">Sentido (¿Qué detecta esta cámara?)</label>
                    <select name="sentido" id="camSentido">
                        <option value="ingreso">Ingreso de Vehículos</option>
                        <option value="salida">Salida de Vehículos</option>
                    </select>
                </div>
                <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:16px">
                    <button type="button" class="btn btn-outline btn-sm" onclick="closeCamModal()">Cancelar</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="camSubmitBtn">Guardar Cámara</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openCreateCamModal() {
    document.getElementById('camModalTitle').textContent = 'Conectar Nueva Cámara';
    document.getElementById('camAction').value = 'crear';
    document.getElementById('camId').value = '';
    document.getElementById('camNombre').value = '';
    document.getElementById('camIpUrl').value = '';
    document.getElementById('camSentido').value = 'ingreso';
    document.getElementById('camSubmitBtn').textContent = 'Guardar Cámara';
    document.getElementById('camModal').classList.add('show');
}

function openEditCamModal(btn) {
    document.getElementById('camModalTitle').textContent = 'Editar Cámara';
    document.getElementById('camAction').value = 'editar';
    document.getElementById('camId').value = btn.dataset.id || '';
    document.getElementById('camNombre').value = btn.dataset.nombre || '';
    document.getElementById('camIpUrl').value = btn.dataset.ip || '';
    document.getElementById('camSentido').value = btn.dataset.sentido || 'ingreso';
    document.getElementById('camSubmitBtn').textContent = 'Guardar Cambios';
    document.getElementById('camModal').classList.add('show');
}

function closeCamModal() {
    document.getElementById('camModal').classList.remove('show');
}

document.getElementById('camModal').addEventListener('click', function(e) { if (e.target === this) closeCamModal(); });
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeCamModal();
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
