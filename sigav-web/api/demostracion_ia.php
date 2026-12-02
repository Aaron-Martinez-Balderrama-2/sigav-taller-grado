<?php
/**
 * SIGAV-UAGRM | API: Demostración IA
 * Procesa imágenes de muestra, archivos subidos o fotogramas de cámara en vivo
 * usando el microservicio YOLOv8 ONNX y contrasta con el Padrón Vehicular.
 */
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

/**
 * Envía una imagen en Base64 al microservicio Flask de inferencia IA.
 */
function llamarMotorIA(array $payload): array
{
    $hosts = array_unique([
        getenv('IA_HOST') ?: 'host.docker.internal',
        'host.docker.internal',
        '172.17.0.1',
        '127.0.0.1',
        'localhost'
    ]);
    $port = getenv('IA_PORT') ?: '5005';

    $jsonData = json_encode($payload);
    $lastError = 'No se pudo contactar el motor de inferencia IA.';

    foreach ($hosts as $host) {
        $url = "http://{$host}:{$port}/predict";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonData,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_CONNECTTIMEOUT => 3
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if (!$err && $httpCode === 200 && $response) {
            $parsed = json_decode($response, true);
            if ($parsed && ($parsed['status'] ?? '') === 'success') {
                return $parsed;
            }
        }
        if ($err) {
            $lastError = "Host {$host}: {$err}";
        }
    }

    return ['status' => 'error', 'message' => $lastError];
}

/**
 * Cruza cada detección con el Padrón Vehicular y verifica inconsistencias de tipo.
 */
function enriquecerConPadron(PDO $pdo, array &$resultadoIA): void
{
    if (empty($resultadoIA['detecciones'])) {
        return;
    }

    $stmt = $pdo->prepare("
        SELECT * FROM padron_vehicular 
        WHERE REPLACE(placa, '-', '') = :placaClean OR placa = :placa
        LIMIT 1
    ");

    foreach ($resultadoIA['detecciones'] as &$det) {
        $placa = (string) ($det['placa'] ?? '');
        $esEspecial = in_array($placa, ['SIN_PLACA', 'PEATON', 'BICICLETA', ''], true);

        if ($esEspecial) {
            $det['registrado'] = false;
            $det['inconsistencia_padron'] = false;
            $det['propietario'] = ($placa === 'PEATON') ? 'PEATÓN NO AUTORIZADO' : (($placa === 'BICICLETA') ? 'CICLISTA' : 'VEHÍCULO SIN PLACA');
            $det['tipo_usuario'] = ($placa === 'BICICLETA') ? 'Movilidad Activa' : 'Alerta de Seguridad';
            $det['estado_padron'] = 'Especial';
            continue;
        }

        $placaClean = preg_replace('/[^A-Za-z0-9]/', '', $placa);
        $stmt->execute([':placaClean' => $placaClean, ':placa' => $placa]);
        $vehiculo = $stmt->fetch();

        if ($vehiculo) {
            $det['registrado'] = true;
            $det['propietario'] = $vehiculo['propietario'];
            $det['ci'] = $vehiculo['placa'];
            $det['tipo_usuario'] = $vehiculo['tipo_propietario'];
            $det['facultad'] = $vehiculo['facultad'] ?? 'UAGRM';
            $det['estado_padron'] = $vehiculo['estado_acceso'];

            // Verificar inconsistencia de categoría (ej: Moto con placa de Auto)
            $padronEsMoto = stripos((string) ($vehiculo['tipo_vehiculo'] ?? ''), 'moto') !== false;
            $iaEsMoto     = stripos((string) ($det['tipo_vehiculo'] ?? ''), 'moto') !== false;
            $det['inconsistencia_padron'] = (!empty($vehiculo['tipo_vehiculo']) && ($padronEsMoto !== $iaEsMoto));
        } else {
            $det['registrado'] = false;
            $det['inconsistencia_padron'] = false;
            $det['propietario'] = 'VISITANTE NO REGISTRADO';
            $det['tipo_usuario'] = 'Visitante';
            $det['estado_padron'] = 'No registrado';
        }
    }
    unset($det);
}

/**
 * Envía el evento principal detectado a registrar_acceso.php (una sola vez).
 */
function registrarEnBitacora(array $resultadoIA, string $puertaDefault): ?array
{
    if (empty($resultadoIA['detecciones'])) {
        return null;
    }

    $primerDet = $resultadoIA['detecciones'][0];
    $placa = (string) ($primerDet['placa'] ?? '');
    if ($placa === '' || $placa === 'NO_IDENTIFICADA') {
        return null;
    }

    $puerta = trim((string) ($_POST['puerta'] ?? $puertaDefault));
    $postData = [
        'placa'                   => $placa,
        'tipo_vehiculo'           => $primerDet['tipo_vehiculo'] ?? 'Vehiculo',
        'color_vehiculo'          => $primerDet['color_vehiculo'] ?? '',
        'confianza'               => $primerDet['confianza_placa'] ?? 0,
        'puerta'                  => $puerta,
        'sentido'                 => 'auto',
        'evidencia_ingreso_foto'  => $resultadoIA['foto_anotada'] ?? '',
        'evidencia_ingreso_placa' => $primerDet['foto_placa'] ?? '',
        'evidencia_chofer'        => $primerDet['foto_chofer'] ?? ''
    ];

    // Soportar tanto Docker (puerto 80 interno) como XAMPP local
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? '127.0.0.1';
    $scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
    $urlLocalDocker = "http://127.0.0.1:80/api/registrar_acceso.php";
    $urlActual      = "{$scheme}://{$host}{$scriptDir}/registrar_acceso.php";

    foreach (array_unique([$urlLocalDocker, $urlActual]) as $url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($postData),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_CONNECTTIMEOUT => 2
        ]);
        $regRes = curl_exec($ch);
        $code   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200 && $regRes) {
            $decoded = json_decode($regRes, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
    }

    return null;
}

/**
 * Pipeline común para procesar cualquier imagen Base64 y responder JSON.
 */
function procesarYResponder(PDO $pdo, string $b64, string $puertaDefault, bool $incluirImagenes = true): void
{
    $resultadoIA = llamarMotorIA([
        'foto_b64'         => $b64,
        'incluir_imagenes' => $incluirImagenes
    ]);
    if (($resultadoIA['status'] ?? '') !== 'success') {
        echo json_encode($resultadoIA);
        exit;
    }

    enriquecerConPadron($pdo, $resultadoIA);

    if (!empty($_POST['auto_registrar'])) {
        $resultadoIA['registro_bitacora'] = registrarEnBitacora($resultadoIA, $puertaDefault);
    }

    echo json_encode($resultadoIA);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    $pdo = getDBConnection();

    if ($action === 'listar_muestras') {
        $samplesDir = __DIR__ . '/../assets/demo_samples';
        $muestras = [];
        if (is_dir($samplesDir)) {
            foreach (scandir($samplesDir) as $f) {
                if (in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $muestras[] = [
                        'nombre' => $f,
                        'url'    => '../assets/demo_samples/' . $f
                    ];
                }
            }
        }
        echo json_encode(['status' => 'success', 'muestras' => $muestras]);
        exit;
    }

    if ($action === 'procesar_muestra') {
        $nombre = basename((string) ($_POST['nombre'] ?? ''));
        $samplePath = __DIR__ . '/../assets/demo_samples/' . $nombre;
        if (!file_exists($samplePath)) {
            echo json_encode(['status' => 'error', 'message' => 'Archivo de muestra no encontrado.']);
            exit;
        }
        $b64 = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($samplePath));
        procesarYResponder($pdo, $b64, 'Puerta Demostración');
    }

    if ($action === 'procesar_upload') {
        if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['status' => 'error', 'message' => 'No se subió ninguna imagen válida.']);
            exit;
        }
        $b64 = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($_FILES['foto']['tmp_name']));
        procesarYResponder($pdo, $b64, 'Subida de Archivo');
    }

    if ($action === 'procesar_camara') {
        $raw_b64 = (string) ($_POST['foto_b64'] ?? '');
        if ($raw_b64 === '') {
            echo json_encode(['status' => 'error', 'message' => 'No se recibió fotograma de la cámara.']);
            exit;
        }
        $incluirImagenes = (($_POST['modo_live'] ?? '0') !== '1');
        procesarYResponder($pdo, $raw_b64, 'Cámara Móvil', $incluirImagenes);
    }

    echo json_encode(['status' => 'error', 'message' => 'Acción no válida.']);

} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
