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

$idsRecibidos = $_POST['ids'] ?? [];

if (!is_array($idsRecibidos) || empty($idsRecibidos)) {
    $_SESSION['mensaje_masivo'] =
        'Selecciona al menos una solicitud para eliminar.';
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';

    header('Location: index.php');
    exit;
}

$ids = [];

foreach ($idsRecibidos as $idRecibido) {

    if (!is_string($idRecibido)) {
        $_SESSION['mensaje_masivo'] = 'La selección no es válida.';
        $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';

        header('Location: index.php');
        exit;
    }

    $id = filter_var($idRecibido, FILTER_VALIDATE_INT);

    if ($id === false || $id < 1) {
        $_SESSION['mensaje_masivo'] = 'La selección no es válida.';
        $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';

        header('Location: index.php');
        exit;
    }

    $ids[] = (int) $id;
}

$ids = array_values(array_unique($ids));

if (count($ids) > 500) {
    $_SESSION['mensaje_masivo'] =
        'Solo puedes eliminar hasta 500 solicitudes por operación.';
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';

    header('Location: index.php');
    exit;
}

$marcadores = implode(',', array_fill(0, count($ids), '?'));
$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT s.id_solicitud
        FROM solicitudes s
        INNER JOIN cuentas c
            ON s.id_cuenta = c.id_cuenta
        INNER JOIN mesas m
            ON c.id_mesa = m.id_mesa
        WHERE m.id_restaurante = ?
          AND s.id_solicitud IN ($marcadores)
        FOR UPDATE
    ");

    $stmt->execute(array_merge([$idRestaurante], $ids));

    $idsEncontrados = array_map(
        'intval',
        $stmt->fetchAll(PDO::FETCH_COLUMN)
    );

    if (count($idsEncontrados) !== count($ids)) {
        throw new DomainException(
            'Una o más solicitudes no existen o no pertenecen a tu restaurante.'
        );
    }

    $stmt = $pdo->prepare("
        DELETE s
        FROM solicitudes s
        INNER JOIN cuentas c
            ON s.id_cuenta = c.id_cuenta
        INNER JOIN mesas m
            ON c.id_mesa = m.id_mesa
        WHERE m.id_restaurante = ?
          AND s.id_solicitud IN ($marcadores)
    ");

    $stmt->execute(array_merge([$idRestaurante], $ids));
    $eliminadas = $stmt->rowCount();

    if ($eliminadas !== count($ids)) {
        throw new RuntimeException(
            'No se pudieron eliminar todas las solicitudes seleccionadas.'
        );
    }

    $pdo->commit();

    $_SESSION['mensaje_masivo'] =
        "Solicitudes eliminadas correctamente: $eliminadas.";
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-exito';

} catch (DomainException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['mensaje_masivo'] = $e->getMessage();
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'SmartMenu QR - Eliminar solicitudes: ' .
        $e->getMessage()
    );

    $_SESSION['mensaje_masivo'] =
        'Ocurrió un error al eliminar las solicitudes seleccionadas.';
    $_SESSION['mensaje_masivo_tipo'] = 'mensaje-error';
}

header('Location: index.php');
exit;
