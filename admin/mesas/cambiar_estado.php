<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

$idMesa = filter_input(
    INPUT_POST,
    'id_mesa',
    FILTER_VALIDATE_INT
);

$csrf = $_POST['csrf_token'] ?? '';

if (
    !$idMesa ||
    !is_string($csrf) ||
    !isset($_SESSION['csrf_mesas']) ||
    !hash_equals($_SESSION['csrf_mesas'], $csrf)
) {
    http_response_code(403);
    exit('Solicitud no autorizada.');
}

try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id_mesa, activa
        FROM mesas
        WHERE id_mesa = ?
        AND id_restaurante = ?
        FOR UPDATE
    ");

    $stmt->execute([$idMesa, $idRestaurante]);

    $mesa = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$mesa) {
        throw new Exception('Mesa no encontrada.');
    }

    $nuevoEstado = (int) $mesa['activa'] === 1 ? 0 : 1;

    if ($nuevoEstado === 0) {

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM cuentas
            WHERE id_mesa = ?
            AND estado IN ('abierta', 'pendiente_pago')
        ");

        $stmt->execute([$idMesa]);

        if ((int) $stmt->fetchColumn() > 0) {
            throw new Exception(
                'No puedes desactivar una mesa con cuentas sin cerrar.'
            );
        }
    }

    $stmt = $pdo->prepare("
        UPDATE mesas
        SET activa = ?
        WHERE id_mesa = ?
        AND id_restaurante = ?
    ");

    $stmt->execute([
        $nuevoEstado,
        $idMesa,
        $idRestaurante
    ]);

    $pdo->commit();

    $_SESSION['mensaje_mesas'] = $nuevoEstado
        ? 'Mesa activada correctamente.'
        : 'Mesa desactivada correctamente.';

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    $_SESSION['mensaje_mesas'] = $e->getMessage();
}

header('Location: index.php');
exit;
