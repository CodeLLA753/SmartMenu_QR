<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$csrfFormulario = $_POST['csrf_token'] ?? '';
$csrfSesion = $_SESSION['csrf_masivas'] ?? '';

if (
    !is_string($csrfFormulario) ||
    !is_string($csrfSesion) ||
    $csrfFormulario === '' ||
    !hash_equals($csrfSesion, $csrfFormulario)
) {
    http_response_code(403);
    exit('Solicitud no autorizada.');
}

$diasRecibidos = $_POST['dias_retencion'] ?? '';
$diasRetencion = is_string($diasRecibidos)
    ? filter_var(
        $diasRecibidos,
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1,
                'max_range' => 3650
            ]
        ]
    )
    : false;

$limpiezaAutomatica = $_POST['limpieza_automatica'] ?? '0';

if (
    $diasRetencion === false ||
    !is_string($limpiezaAutomatica) ||
    !in_array($limpiezaAutomatica, ['0', '1'], true)
) {
    $_SESSION['mensaje_masivo'] =
        'Indica un plazo válido entre 1 y 3650 días.';
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';

    header('Location: index.php');
    exit;
}

try {

    $stmt = $pdo->prepare("
        INSERT INTO configuracion_limpieza_solicitudes
            (id_restaurante, limpieza_automatica, dias_retencion)
        VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE
            limpieza_automatica = VALUES(limpieza_automatica),
            dias_retencion = VALUES(dias_retencion)
    ");

    $stmt->execute([
        (int) $_SESSION['usuario']['id_restaurante'],
        (int) $limpiezaAutomatica,
        $diasRetencion
    ]);

    $_SESSION['mensaje_masivo'] = $limpiezaAutomatica === '1'
        ? "Limpieza automática activada. Se conservarán las solicitudes durante $diasRetencion días."
        : 'Configuración guardada. La limpieza automática está desactivada.';
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-exito';

} catch (Throwable $e) {

    error_log(
        'SmartMenu QR - Configurar limpieza de solicitudes: ' .
        $e->getMessage()
    );

    $_SESSION['mensaje_masivo'] =
        'No se pudo guardar la configuración de limpieza.';
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';
}

header('Location: index.php');
exit;
