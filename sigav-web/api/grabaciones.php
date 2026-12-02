<?php
/**
 * SIGAV-UAGRM | API: Gestión de Grabaciones Simuladas (Entrada / Salida)
 * Sube pares de videos, inicia/detiene reproducción en ciclo continuo en el motor IA
 * y expone telemetría en vivo para el Monitor en Vivo.
 */
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Debe iniciar sesión para operar grabaciones.']);
    exit;
}

require_once __DIR__ . '/../config/database.php';

function ensureGrabacionesTable(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS grabaciones_simulacion (
            id INT AUTO_INCREMENT PRIMARY KEY,
            puerta VARCHAR(100) NOT NULL,
            video_ingreso VARCHAR(255) NOT NULL,
            video_salida VARCHAR(255) NOT NULL,
            ciclo_continuo BOOLEAN DEFAULT TRUE,
            estado VARCHAR(30) DEFAULT 'DETENIDO',
            fecha_creacion DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
}

function callIaService(string $path, string $method = 'GET', ?array $payload = null): array
{
    $hosts = array_unique([
        getenv('IA_HOST') ?: 'host.docker.internal',
        'host.docker.internal',
        '172.17.0.1',
        '127.0.0.1',
        'localhost'
    ]);
    $port = getenv('IA_PORT') ?: '5005';
    $lastErr = 'No se pudo contactar con el motor de IA.';

    foreach ($hosts as $host) {
        $url = "http://{$host}:{$port}{$path}";
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 2,
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = json_encode($payload ?? []);
            $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if (!$err && $code >= 200 && $code < 300 && $resp) {
            $decoded = json_decode($resp, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        if ($err) {
            $lastErr = $err;
        }
    }

    return ['status' => 'error', 'message' => $lastErr];
}

function getCallbackUrl(): string
{
    // En Docker de GCP, servidor_ia corre en el host y sigav-web escucha en 127.0.0.1:8080
    if (getenv('DB_HOST')) {
        return 'http://127.0.0.1:8080/api/registrar_acceso.php';
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
    $dir    = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
    return "{$scheme}://{$host}{$dir}/registrar_acceso.php";
}

function guardarVideoSubido(array $file, string $prefijo): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $permitidas = ['mp4', 'webm', 'mov', 'avi', 'mkv', 'm4v'];
    if (!in_array($ext, $permitidas, true)) {
        return null;
    }

    $dir = __DIR__ . '/../uploads/grabaciones';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }

    $nombre = $prefijo . '_' . time() . '_' . substr(bin2hex(random_bytes(3)), 0, 6) . '.' . $ext;
    $dest   = $dir . '/' . $nombre;
    if (!@move_uploaded_file($file['tmp_name'], $dest)) {
        return null;
    }
    return $nombre;
}

function enrichGrabacionRow(array $row, array $jobs, ?PDO $pdo = null): array
{
    $jid = (string) $row['id'];
    $originalDbEstado = (string) ($row['estado'] ?? 'DETENIDO');
    $timelineName = "timeline_{$jid}.json";
    $timelineDiskPath = __DIR__ . '/../uploads/grabaciones/' . $timelineName;
    $timelineExists = is_file($timelineDiskPath);

    $row['url_ingreso']    = '../uploads/grabaciones/' . rawurlencode(basename((string) $row['video_ingreso']));
    $row['url_salida']     = '../uploads/grabaciones/' . rawurlencode(basename((string) $row['video_salida']));
    $row['timeline_ready'] = $timelineExists;
    $row['timeline_url']   = $timelineExists ? ('../uploads/grabaciones/' . rawurlencode($timelineName)) : null;

    if (isset($jobs[$jid])) {
        $live = $jobs[$jid];
        $row['estado']            = $live['estado'] ?? $originalDbEstado;
        $row['fase_actual']       = $live['fase_actual'] ?? '-';
        $row['progreso_pct']      = (int) ($live['progreso_pct'] ?? ($timelineExists ? 100 : 0));
        $row['frames_procesados'] = (int) ($live['frames_procesados'] ?? 0);
        $row['frames_totales']    = (int) ($live['frames_totales'] ?? 0);
        $row['eventos_ingreso']   = (int) ($live['eventos_ingreso'] ?? 0);
        $row['eventos_salida']    = (int) ($live['eventos_salida'] ?? 0);
        $row['total_detecciones'] = (int) ($live['total_detecciones'] ?? 0);
        $row['ultimo_evento']     = $live['ultimo_evento'] ?? '';
        $row['actualizado_en']    = $live['actualizado_en'] ?? '';

        if ($pdo && $row['estado'] === 'LISTO' && $originalDbEstado === 'ANALIZANDO') {
            $pdo->prepare("UPDATE grabaciones_simulacion SET estado = 'LISTO' WHERE id = ?")->execute([$row['id']]);
        }
    } else {
        if ($timelineExists) {
            $row['estado']        = 'LISTO';
            $row['progreso_pct']  = 100;
            $row['ultimo_evento'] = 'Listo para reproducción sincronizada';
            if ($pdo && in_array($originalDbEstado, ['ANALIZANDO', 'REPRODUCIENDO'], true)) {
                $pdo->prepare("UPDATE grabaciones_simulacion SET estado = 'LISTO' WHERE id = ?")->execute([$row['id']]);
            }
        } else {
            $row['estado']        = ($originalDbEstado === 'ANALIZANDO') ? 'DETENIDO' : $originalDbEstado;
            $row['progreso_pct']  = 0;
            $row['ultimo_evento'] = 'Requiere re-análisis';
            if ($pdo && $originalDbEstado === 'ANALIZANDO') {
                $pdo->prepare("UPDATE grabaciones_simulacion SET estado = 'DETENIDO' WHERE id = ?")->execute([$row['id']]);
            }
        }
        $row['fase_actual']       = '-';
        $row['frames_procesados'] = 0;
        $row['frames_totales']    = 0;
        $row['eventos_ingreso']   = 0;
        $row['eventos_salida']    = 0;
        $row['total_detecciones'] = 0;
        $row['actualizado_en']    = $row['fecha_creacion'] ?? '';
    }
    return $row;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    $pdo = getDBConnection();
    ensureGrabacionesTable($pdo);

    if ($action === 'estado') {
        $rows = $pdo->query("SELECT * FROM grabaciones_simulacion ORDER BY id DESC")->fetchAll();
        $iaStatus = callIaService('/video_job/status', 'GET');
        $jobs = $iaStatus['jobs'] ?? [];

        foreach ($rows as &$row) {
            $row = enrichGrabacionRow($row, $jobs, $pdo);
        }
        unset($row);

        echo json_encode(['status' => 'success', 'grabaciones' => $rows]);
        exit;
    }

    if ($action === 'subir' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $puerta = htmlspecialchars(trim((string) ($_POST['puerta'] ?? '')), ENT_QUOTES, 'UTF-8');
        $ciclo  = !empty($_POST['ciclo_continuo']) ? 1 : 0;

        if ($puerta === '') {
            echo json_encode(['status' => 'error', 'message' => 'Debe seleccionar una puerta registrada.']);
            exit;
        }
        if (empty($_FILES['video_ingreso']['name']) || empty($_FILES['video_salida']['name'])) {
            echo json_encode(['status' => 'error', 'message' => 'Debe subir ambas grabaciones (Entrada y Salida).']);
            exit;
        }

        $fileIngreso = guardarVideoSubido($_FILES['video_ingreso'], 'ingreso');
        $fileSalida  = guardarVideoSubido($_FILES['video_salida'], 'salida');
        if (!$fileIngreso || !$fileSalida) {
            if ($fileIngreso) @unlink(__DIR__ . '/../uploads/grabaciones/' . $fileIngreso);
            if ($fileSalida)  @unlink(__DIR__ . '/../uploads/grabaciones/' . $fileSalida);
            echo json_encode(['status' => 'error', 'message' => 'Formato o tamaño de video no válido (permitido: MP4, WEBM, MOV, AVI).']);
            exit;
        }

        // Detener análisis previos activos para mantener el Monitor en Vivo limpio
        $activas = $pdo->query("SELECT id FROM grabaciones_simulacion WHERE estado IN ('ANALIZANDO', 'REPRODUCIENDO')")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($activas as $prevId) {
            callIaService('/video_job/stop', 'POST', ['job_id' => (int) $prevId]);
            $pdo->prepare("UPDATE grabaciones_simulacion SET estado = 'DETENIDO' WHERE id = ?")->execute([(int) $prevId]);
        }

        $stmt = $pdo->prepare("
            INSERT INTO grabaciones_simulacion (puerta, video_ingreso, video_salida, ciclo_continuo, estado)
            VALUES (:puerta, :ing, :sal, :ciclo, 'ANALIZANDO')
        ");
        $stmt->execute([
            ':puerta' => $puerta,
            ':ing'    => $fileIngreso,
            ':sal'    => $fileSalida,
            ':ciclo'  => $ciclo
        ]);
        $jobId = (int) $pdo->lastInsertId();

        $iaRes = callIaService('/video_job/start', 'POST', [
            'job_id'         => $jobId,
            'puerta'         => html_entity_decode($puerta, ENT_QUOTES, 'UTF-8'),
            'video_ingreso'  => 'sigav-web/uploads/grabaciones/' . $fileIngreso,
            'video_salida'   => 'sigav-web/uploads/grabaciones/' . $fileSalida,
            'ciclo_continuo' => (bool) $ciclo,
            'callback_url'   => getCallbackUrl()
        ]);

        if (($iaRes['status'] ?? '') !== 'success') {
            $pdo->prepare("UPDATE grabaciones_simulacion SET estado = 'DETENIDO' WHERE id = ?")->execute([$jobId]);
            echo json_encode([
                'status'  => 'error',
                'message' => 'Videos guardados pero no inició el motor IA: ' . ($iaRes['message'] ?? 'Error desconocido')
            ]);
            exit;
        }

        $rowStmt = $pdo->prepare("SELECT * FROM grabaciones_simulacion WHERE id = ?");
        $rowStmt->execute([$jobId]);
        $createdRow = $rowStmt->fetch() ?: [
            'id' => $jobId,
            'puerta' => $puerta,
            'video_ingreso' => $fileIngreso,
            'video_salida' => $fileSalida,
            'ciclo_continuo' => $ciclo,
            'estado' => 'ANALIZANDO',
        ];
        $iaStatus = callIaService('/video_job/status', 'GET');
        $enriched = enrichGrabacionRow($createdRow, $iaStatus['jobs'] ?? [], $pdo);

        echo json_encode([
            'status'    => 'success',
            'id'        => $jobId,
            'grabacion' => $enriched,
            'message'   => "Videos subidos para '{$puerta}'. Pre-analizando cuadros con YOLOv8 + OCR..."
        ]);
        exit;
    }

    if ($action === 'detener' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int) ($_POST['id'] ?? 0);
        callIaService('/video_job/stop', 'POST', ['job_id' => $id]);
        $pdo->prepare("UPDATE grabaciones_simulacion SET estado = 'DETENIDO' WHERE id = ?")->execute([$id]);
        echo json_encode(['status' => 'success', 'message' => 'Análisis de grabación detenido.']);
        exit;
    }

    if ($action === 'reanudar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM grabaciones_simulacion WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            echo json_encode(['status' => 'error', 'message' => 'Grabación no encontrada.']);
            exit;
        }

        $ciclo = isset($_POST['ciclo_continuo']) ? (bool) $_POST['ciclo_continuo'] : (bool) $row['ciclo_continuo'];
        $timelinePath = __DIR__ . '/../uploads/grabaciones/timeline_' . $id . '.json';

        if (is_file($timelinePath) && empty($_POST['forzar'])) {
            $pdo->prepare("UPDATE grabaciones_simulacion SET estado = 'LISTO', ciclo_continuo = ? WHERE id = ?")
                ->execute([$ciclo ? 1 : 0, $id]);
            $row['estado'] = 'LISTO';
            $row['ciclo_continuo'] = $ciclo ? 1 : 0;
            $enriched = enrichGrabacionRow($row, [], $pdo);

            echo json_encode([
                'status'    => 'success',
                'grabacion' => $enriched,
                'message'   => 'Timeline ya procesado y listo para reproducción.'
            ]);
            exit;
        }

        $iaRes = callIaService('/video_job/start', 'POST', [
            'job_id'         => $id,
            'puerta'         => html_entity_decode((string) $row['puerta'], ENT_QUOTES, 'UTF-8'),
            'video_ingreso'  => 'sigav-web/uploads/grabaciones/' . $row['video_ingreso'],
            'video_salida'   => 'sigav-web/uploads/grabaciones/' . $row['video_salida'],
            'ciclo_continuo' => $ciclo,
            'callback_url'   => getCallbackUrl()
        ]);

        if (($iaRes['status'] ?? '') !== 'success') {
            echo json_encode(['status' => 'error', 'message' => $iaRes['message'] ?? 'No se pudo iniciar el pre-análisis.']);
            exit;
        }

        $pdo->prepare("UPDATE grabaciones_simulacion SET estado = 'ANALIZANDO', ciclo_continuo = ? WHERE id = ?")
            ->execute([$ciclo ? 1 : 0, $id]);

        $row['estado'] = 'ANALIZANDO';
        $row['ciclo_continuo'] = $ciclo ? 1 : 0;
        $iaStatus = callIaService('/video_job/status', 'GET');
        $enriched = enrichGrabacionRow($row, $iaStatus['jobs'] ?? [], $pdo);

        echo json_encode([
            'status'    => 'success',
            'grabacion' => $enriched,
            'message'   => 'Re-analizando grabaciones con YOLOv8 + OCR...'
        ]);
        exit;
    }

    if ($action === 'eliminar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $id = (int) ($_POST['id'] ?? 0);
        callIaService('/video_job/stop', 'POST', ['job_id' => $id]);

        $stmt = $pdo->prepare("SELECT video_ingreso, video_salida FROM grabaciones_simulacion WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row) {
            @unlink(__DIR__ . '/../uploads/grabaciones/' . basename((string) $row['video_ingreso']));
            @unlink(__DIR__ . '/../uploads/grabaciones/' . basename((string) $row['video_salida']));
            @unlink(__DIR__ . '/../uploads/grabaciones/timeline_' . $id . '.json');
            $pdo->prepare("DELETE FROM grabaciones_simulacion WHERE id = ?")->execute([$id]);
        }

        echo json_encode(['status' => 'success', 'message' => 'Grabación eliminada correctamente.']);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Acción no válida.']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
