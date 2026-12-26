<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

$idCuenta = filter_input(
    INPUT_POST,
    'id_cuenta',
    FILTER_VALIDATE_INT
);

$csrf = $_POST['csrf_token'] ?? '';

if (
    !$idCuenta ||
    !is_string($csrf) ||
    !isset($_SESSION['csrf_masivas']) ||
    !hash_equals($_SESSION['csrf_masivas'], $csrf)
) {
    http_response_code(403);
    exit('Solicitud no autorizada.');
}

try {

    $pdo->beginTransaction();

    // Consultar cuenta del restaurante
    $stmt = $pdo->prepare("
        SELECT
            c.id_cuenta,
            c.total,
            c.estado
        FROM cuentas c
        INNER JOIN mesas m
            ON c.id_mesa = m.id_mesa
        WHERE c.id_cuenta = ?
        AND m.id_restaurante = ?
        FOR UPDATE
    ");

    $stmt->execute([
        $idCuenta,
        $idRestaurante
    ]);

    $cuenta = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$cuenta) {
        throw new Exception('Cuenta no encontrada.');
    }

    if ($cuenta['estado'] === 'cerrada') {
        throw new Exception('Esta cuenta ya está cerrada.');
    }

    // Consultar pagos completados aplicados a la cuenta
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(a.monto_aplicado), 0)
        FROM aplicaciones_pago a
        INNER JOIN pagos p
            ON a.id_pago = p.id_pago
        WHERE a.id_cuenta = ?
        AND p.estado = 'completado'
    ");

    $stmt->execute([$idCuenta]);

    $totalPagado = (float) $stmt->fetchColumn();
    $totalCuenta = (float) $cuenta['total'];

    // Comprobar saldo pendiente
    if (round($totalPagado, 2) < round($totalCuenta, 2)) {

        throw new Exception(
            'No puedes cerrar esta cuenta porque todavía tiene saldo pendiente.'
        );
    }

    // Cerrar cuenta
    $stmt = $pdo->prepare("
        UPDATE cuentas
        SET
            estado = 'cerrada',
            fecha_cierre = NOW()
        WHERE id_cuenta = ?
        AND estado IN ('abierta', 'pendiente_pago')
    ");

    $stmt->execute([$idCuenta]);

    $pdo->commit();

    $_SESSION['mensaje_masivo'] =
        'Cuenta cerrada correctamente.';

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    $_SESSION['mensaje_masivo'] =
        $e->getMessage();
}

header('Location: index.php');
exit;