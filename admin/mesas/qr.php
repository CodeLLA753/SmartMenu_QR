<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

// Solo permitir solicitudes POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Validar token de seguridad
$csrf = $_POST['csrf_token'] ?? '';

if (
    !isset($_SESSION['csrf_mesas']) ||
    !hash_equals($_SESSION['csrf_mesas'], $csrf)
) {
    http_response_code(403);
    die('Solicitud no autorizada.');
}

// Obtener datos
$idMesa = filter_input(
    INPUT_POST,
    'id',
    FILTER_VALIDATE_INT
);

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

if (!$idMesa) {
    die('Mesa no válida.');
}

// Buscar mesa perteneciente al restaurante
$stmt = $pdo->prepare("
    SELECT
        id_mesa,
        numero_mesa,
        token_qr,
        activa
    FROM mesas
    WHERE id_mesa = ?
    AND id_restaurante = ?
    LIMIT 1
");

$stmt->execute([
    $idMesa,
    $idRestaurante
]);

$mesa = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$mesa) {
    die('Mesa no encontrada.');
}

if (!$mesa['activa']) {
    die('No se puede generar el QR de una mesa inactiva.');
}

// Verificar librería
$rutaLibreria = __DIR__ . '/../../lib/phpqrcode/qrlib.php';

if (!file_exists($rutaLibreria)) {
    die('No se encontró la librería phpqrcode.');
}

require_once $rutaLibreria;

// Verificar extensión GD
if (!extension_loaded('gd')) {
    die('Debes habilitar la extensión GD de PHP en XAMPP.');
}

// Construir URL del menú
$url = 'http://192.168.0.113/smartmenu_qr/cliente/menu.php?token='
    . urlencode($mesa['token_qr']);
    
// Carpeta donde se guardarán los QR
$carpetaQR = __DIR__ . '/../../assets/qr/';

// Crear carpeta si no existe
if (!is_dir($carpetaQR)) {

    if (!mkdir($carpetaQR, 0755, true) && !is_dir($carpetaQR)) {
        die('No se pudo crear la carpeta para guardar los QR.');
    }

}

// Nombre del archivo
$nombreArchivo = 'mesa_' . $mesa['id_mesa'] . '.png';

$rutaArchivo = $carpetaQR . $nombreArchivo;

// Generar código QR
try {

    QRcode::png(
        $url,
        $rutaArchivo,
        QR_ECLEVEL_M,
        6,
        4
    );

    if (!is_file($rutaArchivo) || filesize($rutaArchivo) === 0) {
        die('No se pudo generar el archivo PNG.');
    }

} catch (Throwable $e) {

    error_log('Error generando QR: ' . $e->getMessage());

    die('Ocurrió un error al generar el código QR.');

}

// Redireccionar a la vista del QR
header(
    'Location: descargar_qr.php?id=' . $idMesa
);

exit;