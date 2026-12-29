<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método no permitido.');
}

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

$idDetalle = filter_input(
    INPUT_POST,
    'id_detalle',
    FILTER_VALIDATE_INT
);

$csrf = $_POST['csrf_token'] ?? '';
$csrfSesion = $_SESSION['csrf_pedidos'] ?? '';

if (
    !$idDetalle ||
    !is_string($csrf) ||
    !is_string($csrfSesion) ||
    $csrf === '' ||
    $csrfSesion === '' ||
    !hash_equals($csrfSesion, $csrf)
) {
    http_response_code(403);
    exit('Solicitud no autorizada.');
}

$idPedido = 0;

try {

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | LOCALIZAR PEDIDO Y BLOQUEAR CUENTA
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT
            p.id_pedido,
            p.id_cuenta,
            p.estado AS estado_pedido,
            c.estado AS estado_cuenta,
            c.total AS total_cuenta
        FROM pedidos p
        INNER JOIN cuentas c
            ON p.id_cuenta = c.id_cuenta
        INNER JOIN mesas m
            ON c.id_mesa = m.id_mesa
        INNER JOIN detalle_pedido d
            ON d.id_pedido = p.id_pedido
        WHERE d.id_detalle = ?
          AND m.id_restaurante = ?
        LIMIT 1
    ");

    $stmt->execute([$idDetalle, $idRestaurante]);

    $pedido = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pedido) {
        throw new RuntimeException('Producto no encontrado.');
    }

    $idPedido = (int) $pedido['id_pedido'];
    $idCuenta = (int) $pedido['id_cuenta'];

    $stmt = $pdo->prepare("
        SELECT id_cuenta, total, estado
        FROM cuentas
        WHERE id_cuenta = ?
        FOR UPDATE
    ");

    $stmt->execute([$idCuenta]);

    $cuenta = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$cuenta || $cuenta['estado'] !== 'abierta') {
        throw new RuntimeException(
            'Solo se pueden cancelar productos de cuentas abiertas.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | BLOQUEAR PEDIDO
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id_pedido, total, estado
        FROM pedidos
        WHERE id_pedido = ?
        FOR UPDATE
    ");

    $stmt->execute([$idPedido]);

    $pedidoActual = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pedidoActual || $pedidoActual['estado'] !== 'pendiente') {
        throw new RuntimeException(
            'Solo se pueden cancelar productos de pedidos pendientes.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | BLOQUEAR DETALLE
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT
            id_detalle,
            id_producto,
            cantidad,
            precio_unitario,
            estado
        FROM detalle_pedido
        WHERE id_detalle = ?
          AND id_pedido = ?
        FOR UPDATE
    ");

    $stmt->execute([$idDetalle, $idPedido]);

    $detalle = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$detalle || $detalle['estado'] !== 'activo') {
        throw new RuntimeException(
            'Este producto ya fue cancelado o no está disponible.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CALCULAR IMPORTE
    |--------------------------------------------------------------------------
    */

    $cantidad = (int) $detalle['cantidad'];

    $importeCentavos = (int) round(
        (float) $detalle['precio_unitario'] * 100
    ) * $cantidad;

    $importe = number_format(
        $importeCentavos / 100,
        2,
        '.',
        ''
    );

    $totalPedidoCentavos = (int) round(
        (float) $pedidoActual['total'] * 100
    );

    $totalCuentaCentavos = (int) round(
        (float) $cuenta['total'] * 100
    );

    if (
        $cantidad <= 0 ||
        $importeCentavos <= 0 ||
        $importeCentavos > $totalPedidoCentavos ||
        $importeCentavos > $totalCuentaCentavos
    ) {
        throw new RuntimeException(
            'El importe de cancelación no es válido.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | COMPROBAR PAGOS EXISTENTES
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(a.monto_aplicado), 0)
        FROM aplicaciones_pago a
        INNER JOIN pagos pg
            ON a.id_pago = pg.id_pago
        WHERE a.id_cuenta = ?
          AND pg.estado = 'completado'
    ");

    $stmt->execute([$idCuenta]);

    $pagadoCentavos = (int) round(
        (float) $stmt->fetchColumn() * 100
    );

    if ($totalCuentaCentavos - $importeCentavos < $pagadoCentavos) {
        throw new RuntimeException(
            'La cancelación requiere revisar los pagos existentes.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CANCELAR PRODUCTO
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        UPDATE detalle_pedido
        SET estado = 'cancelado'
        WHERE id_detalle = ?
          AND estado = 'activo'
    ");

    $stmt->execute([$idDetalle]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            'No se pudo cancelar el producto.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | AJUSTAR TOTALES
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        UPDATE pedidos
        SET total = total - ?
        WHERE id_pedido = ?
          AND total >= ?
    ");

    $stmt->execute([$importe, $idPedido, $importe]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            'No se pudo actualizar el total del pedido.'
        );
    }

    $stmt = $pdo->prepare("
        UPDATE cuentas
        SET total = total - ?
        WHERE id_cuenta = ?
          AND estado = 'abierta'
          AND total >= ?
    ");

    $stmt->execute([$importe, $idCuenta, $importe]);

    if ($stmt->rowCount() !== 1) {
        throw new RuntimeException(
            'No se pudo actualizar el total de la cuenta.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | DEVOLVER INVENTARIO
    |--------------------------------------------------------------------------
    */

    $idProducto = (int) $detalle['id_producto'];

    if ($idProducto > 0) {

        $stmt = $pdo->prepare("
            SELECT
                id_producto,
                controlar_stock,
                stock_actual
            FROM productos
            WHERE id_producto = ?
              AND id_restaurante = ?
            FOR UPDATE
        ");

        $stmt->execute([$idProducto, $idRestaurante]);

        $producto = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            $producto &&
            (int) $producto['controlar_stock'] === 1
        ) {

            // Comprobar que existió una salida por venta
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM movimientos_inventario
                WHERE id_detalle = ?
                  AND tipo_movimiento = 'venta'
            ");

            $stmt->execute([$idDetalle]);

            $ventaRegistrada = (int) $stmt->fetchColumn() > 0;

            if ($ventaRegistrada) {

                $stmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM movimientos_inventario
                    WHERE id_detalle = ?
                      AND tipo_movimiento = 'devolucion'
                ");

                $stmt->execute([$idDetalle]);

                if ((int) $stmt->fetchColumn() === 0) {

                    $stockAnterior = (int) $producto['stock_actual'];
                    $stockNuevo = $stockAnterior + $cantidad;

                    $stmt = $pdo->prepare("
                        UPDATE productos
                        SET stock_actual = stock_actual + ?
                        WHERE id_producto = ?
                          AND id_restaurante = ?
                    ");

                    $stmt->execute([
                        $cantidad,
                        $idProducto,
                        $idRestaurante
                    ]);

                    $stmt = $pdo->prepare("
                        INSERT INTO movimientos_inventario
                        (
                            id_producto,
                            id_usuario,
                            id_detalle,
                            tipo_movimiento,
                            cantidad,
                            existencia_anterior,
                            existencia_nueva,
                            motivo
                        )
                        VALUES
                        (
                            ?, NULL, ?, 'devolucion', ?, ?, ?, ?
                        )
                    ");

                    $stmt->execute([
                        $idProducto,
                        $idDetalle,
                        $cantidad,
                        $stockAnterior,
                        $stockNuevo,
                        'Cancelación de producto del pedido #' . $idPedido
                    ]);
                }
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | COMPROBAR SI QUEDAN PRODUCTOS ACTIVOS
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM detalle_pedido
        WHERE id_pedido = ?
          AND estado = 'activo'
    ");

    $stmt->execute([$idPedido]);

    if ((int) $stmt->fetchColumn() === 0) {

        $stmt = $pdo->prepare("
            UPDATE pedidos
            SET estado = 'cancelado'
            WHERE id_pedido = ?
        ");

        $stmt->execute([$idPedido]);
    }

    $pdo->commit();

    $_SESSION['mensaje_pedidos'] =
        'Producto cancelado y totales actualizados correctamente.';

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'SmartMenu QR - Cancelar detalle: ' . $e->getMessage()
    );

    $_SESSION['mensaje_pedidos'] =
        'No se pudo cancelar el producto. Comprueba que el pedido esté pendiente y la cuenta abierta.';
}

header(
    'Location: ver.php?id=' . $idPedido
);

exit;