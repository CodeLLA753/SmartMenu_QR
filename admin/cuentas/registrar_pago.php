<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$idCuenta = filter_input(
    INPUT_POST,
    'id_cuenta',
    FILTER_VALIDATE_INT
);

$metodo = $_POST['metodo'] ?? '';
$montoTexto = $_POST['monto'] ?? '';
$csrf = $_POST['csrf_token'] ?? '';

$metodosValidos = [
    'efectivo',
    'tarjeta',
    'transferencia',
    'otro'
];

if (
    !$idCuenta ||
    !is_string($metodo) ||
    !in_array($metodo, $metodosValidos, true) ||
    !is_string($montoTexto) ||
    !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $montoTexto) ||
    !is_string($csrf) ||
    !isset($_SESSION['csrf_masivas']) ||
    !hash_equals($_SESSION['csrf_masivas'], $csrf)
) {
    http_response_code(400);
    exit('Datos de pago no válidos.');
}

$montoCentavos = (int) round((float) $montoTexto * 100);

if ($montoCentavos <= 0) {
    exit('El monto debe ser mayor que cero.');
}

try {

    $pdo->beginTransaction();

    // Validar cuenta y bloquearla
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
        throw new Exception('La cuenta ya está cerrada.');
    }

    // Consultar pagos completados
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(a.monto_aplicado), 0)
        FROM aplicaciones_pago a
        INNER JOIN pagos p
            ON a.id_pago = p.id_pago
        WHERE a.id_cuenta = ?
        AND p.estado = 'completado'
    ");

    $stmt->execute([$idCuenta]);

    $pagadoCentavos = (int) round(
        (float) $stmt->fetchColumn() * 100
    );

    $totalCentavos = (int) round(
        (float) $cuenta['total'] * 100
    );

    $pendienteCentavos = max(
        0,
        $totalCentavos - $pagadoCentavos
    );

    if ($montoCentavos > $pendienteCentavos) {
        throw new Exception(
            'El pago supera el saldo pendiente.'
        );
    }

    // Registrar pago
    $stmt = $pdo->prepare("
        INSERT INTO pagos
        (
            id_cuenta,
            monto,
            metodo,
            estado
        )
        VALUES
        (
            ?, ?, ?, 'completado'
        )
    ");

    $stmt->execute([
        $idCuenta,
        number_format($montoCentavos / 100, 2, '.', ''),
        $metodo
    ]);

    $idPago = $pdo->lastInsertId();

    // Aplicar pago a la cuenta
    $stmt = $pdo->prepare("
        INSERT INTO aplicaciones_pago
        (
            id_pago,
            id_cuenta,
            monto_aplicado
        )
        VALUES (?, ?, ?)
    ");

    $stmt->execute([
        $idPago,
        $idCuenta,
        number_format($montoCentavos / 100, 2, '.', '')
    ]);

    // Actualizar estado
    $nuevoSaldo = $pendienteCentavos - $montoCentavos;

    if ($nuevoSaldo === 0) {

        $stmt = $pdo->prepare("
            UPDATE cuentas
            SET estado = 'pendiente_pago'
            WHERE id_cuenta = ?
        ");

        $stmt->execute([$idCuenta]);
    }

    $pdo->commit();

    $_SESSION['mensaje_masivo'] =
        'Pago registrado correctamente.';

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    $_SESSION['mensaje_masivo'] =
        'No se pudo registrar el pago: ' .
        $e->getMessage();
}

header('Location: ver.php?id=' . $idCuenta);
exit;