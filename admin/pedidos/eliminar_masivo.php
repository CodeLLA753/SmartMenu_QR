<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/limpieza.php';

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

$idsRecibidos = $_POST['ids'] ?? [];

if (!is_array($idsRecibidos) || empty($idsRecibidos)) {
    $_SESSION['mensaje_masivo'] =
        'Selecciona al menos un pedido para eliminar.';
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';

    header('Location: index.php');
    exit;
}

$ids = [];

foreach ($idsRecibidos as $idRecibido) {

    if (!is_string($idRecibido)) {
        $_SESSION['mensaje_masivo'] = 'La selección de pedidos no es válida.';
        $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';

        header('Location: index.php');
        exit;
    }

    $id = filter_var($idRecibido, FILTER_VALIDATE_INT);

    if ($id === false || $id < 1) {
        $_SESSION['mensaje_masivo'] = 'La selección de pedidos no es válida.';
        $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';

        header('Location: index.php');
        exit;
    }

    $ids[] = (int) $id;
}

$ids = array_values(array_unique($ids));

if (count($ids) > 500) {
    $_SESSION['mensaje_masivo'] =
        'Solo puedes eliminar hasta 500 pedidos por operación.';
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';

    header('Location: index.php');
    exit;
}

try {

    $eliminados = eliminarPedidosTerminados(
        $pdo,
        (int) $_SESSION['usuario']['id_restaurante'],
        $ids
    );

    $_SESSION['mensaje_masivo'] =
        "Pedidos eliminados correctamente: $eliminados.";
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-exito';

} catch (DomainException $e) {

    $_SESSION['mensaje_masivo'] = $e->getMessage();
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';

} catch (Throwable $e) {

    error_log(
        'SmartMenu QR - Eliminar pedidos: ' .
        $e->getMessage()
    );

    $_SESSION['mensaje_masivo'] =
        'Ocurrió un error al eliminar los pedidos seleccionados.';
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';
}

header('Location: index.php');
exit;
