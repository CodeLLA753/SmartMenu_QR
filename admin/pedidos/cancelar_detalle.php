
<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

// Solo permitir solicitudes POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Datos de sesión
$usuario = $_SESSION['usuario'];
$id_restaurante = (int)($usuario['id_restaurante'] ?? 0);
$id_usuario = isset($usuario['id_usuario'])
    ? (int)$usuario['id_usuario']
    : null;

$id_detalle = filter_input(INPUT_POST, 'id_detalle', FILTER_VALIDATE_INT);
$csrf = $_POST['csrf_token'] ?? '';

function regresarPedido($id_pedido, $mensaje)
{
    $_SESSION['mensaje_pedidos'] = $mensaje;

    header('Location: ver.php?id=' . (int)$id_pedido);
    exit;
}

// Validaciones iniciales
if (!$id_detalle || $id_restaurante <= 0) {
    $_SESSION['mensaje_pedidos'] = 'Datos de cancelación inválidos.';
    header('Location: index.php');
    exit;
}

if (
    empty($_SESSION['csrf_pedidos']) ||
    !hash_equals($_SESSION['csrf_pedidos'], $csrf)
) {
    $_SESSION['mensaje_pedidos'] = 'La solicitud no es válida. Intenta nuevamente.';
    header('Location: index.php');
    exit;
}

try {

    $pdo->beginTransaction();

    /*
     * 1. Obtener y bloquear el detalle, pedido y cuenta.
     * También verificamos que pertenezcan al restaurante.
     */

    $sql = "
        SELECT
            dp.id_detalle,
            dp.id_pedido,
            dp.id_producto,
            dp.nombre_producto,
            dp.cantidad,
            dp.precio_unitario,
            dp.estado AS estado_detalle,

            p.id_cuenta,
            p.estado AS estado_pedido,
            p.total AS total_pedido,

            c.estado AS estado_cuenta,
            c.total AS total_cuenta

        FROM detalle_pedido dp

        INNER JOIN pedidos p
            ON dp.id_pedido = p.id_pedido

        INNER JOIN cuentas c
            ON p.id_cuenta = c.id_cuenta

        INNER JOIN mesas m
            ON c.id_mesa = m.id_mesa

        WHERE dp.id_detalle = ?
          AND m.id_restaurante = ?

        FOR UPDATE
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$id_detalle, $id_restaurante]);

    $detalle = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$detalle) {
        throw new Exception('No se encontró el producto o no pertenece a tu restaurante.');
    }

    $id_pedido = (int)$detalle['id_pedido'];
    $id_cuenta = (int)$detalle['id_cuenta'];
    $id_producto = (int)$detalle['id_producto'];
    $cantidad = (int)$detalle['cantidad'];

    // 2. Verificar estados

    if ($detalle['estado_detalle'] !== 'activo') {
        throw new Exception('Este producto ya fue cancelado.');
    }

    if ($detalle['estado_pedido'] !== 'pendiente') {
        throw new Exception('Solo se pueden cancelar productos de pedidos pendientes.');
    }

    if ($detalle['estado_cuenta'] !== 'abierta') {
        throw new Exception('La cuenta ya no está abierta.');
    }

    // 3. Calcular importe de cancelación

    $importe = round(
        (float)$detalle['precio_unitario'] * $cantidad,
        2
    );

    $nuevo_total_pedido = round(
        (float)$detalle['total_pedido'] - $importe,
        2
    );

    $nuevo_total_cuenta = round(
        (float)$detalle['total_cuenta'] - $importe,
        2
    );

    if ($nuevo_total_pedido < -0.001 || $nuevo_total_cuenta < -0.001) {
        throw new Exception('Los totales no permiten realizar esta cancelación.');
    }

    // Evitar pequeños negativos por precisión decimal
    $nuevo_total_pedido = max(0, $nuevo_total_pedido);
    $nuevo_total_cuenta = max(0, $nuevo_total_cuenta);

    // 4. Comprobar pagos completados aplicados a la cuenta

    $sqlPagos = "
        SELECT COALESCE(SUM(ap.monto_aplicado), 0)
        FROM aplicaciones_pago ap

        INNER JOIN pagos pa
            ON ap.id_pago = pa.id_pago

        WHERE ap.id_cuenta = ?
          AND pa.estado = 'completado'
    ";

    $stmtPagos = $pdo->prepare($sqlPagos);
    $stmtPagos->execute([$id_cuenta]);

    $total_pagado = (float)$stmtPagos->fetchColumn();

    if ($nuevo_total_cuenta + 0.001 < $total_pagado) {
        throw new Exception(
            'No se puede cancelar este producto porque el importe ya pagado supera el nuevo total de la cuenta.'
        );
    }

    // 5. Revisar si existe un movimiento de venta

    $sqlVenta = "
        SELECT id_movimiento, cantidad
        FROM movimientos_inventario
        WHERE id_detalle = ?
          AND tipo_movimiento = 'venta'
        FOR UPDATE
    ";

    $stmtVenta = $pdo->prepare($sqlVenta);
    $stmtVenta->execute([$id_detalle]);

    $venta = $stmtVenta->fetch(PDO::FETCH_ASSOC);

    // 6. Si existe venta, devolver existencias

    if ($venta) {

        $cantidad_devolver = (int)$venta['cantidad'];

        if ($cantidad_devolver <= 0) {
            throw new Exception('La cantidad del movimiento de venta no es válida.');
        }

        // Bloquear producto
        $stmtProducto = $pdo->prepare("
            SELECT stock_actual
            FROM productos
            WHERE id_producto = ?
              AND id_restaurante = ?
            FOR UPDATE
        ");

        $stmtProducto->execute([$id_producto, $id_restaurante]);

        $producto = $stmtProducto->fetch(PDO::FETCH_ASSOC);

        if (!$producto) {
            throw new Exception('No se encontró el producto en el inventario.');
        }

        // Verificar que no exista una devolución anterior
        $stmtDevolucion = $pdo->prepare("
            SELECT id_movimiento
            FROM movimientos_inventario
            WHERE id_detalle = ?
              AND tipo_movimiento = 'devolucion'
            FOR UPDATE
        ");

        $stmtDevolucion->execute([$id_detalle]);

        if ($stmtDevolucion->fetch()) {
            throw new Exception('Este producto ya tiene una devolución registrada.');
        }

        $stock_anterior = (int)$producto['stock_actual'];
        $stock_nuevo = $stock_anterior + $cantidad_devolver;

        // Actualizar inventario
        $stmtActualizarStock = $pdo->prepare("
            UPDATE productos
            SET stock_actual = ?
            WHERE id_producto = ?
              AND id_restaurante = ?
        ");

        $stmtActualizarStock->execute([
            $stock_nuevo,
            $id_producto,
            $id_restaurante
        ]);

        // Registrar devolución
        $stmtMovimiento = $pdo->prepare("
            INSERT INTO movimientos_inventario (
                id_producto,
                id_usuario,
                id_detalle,
                tipo_movimiento,
                cantidad,
                existencia_anterior,
                existencia_nueva,
                motivo
            ) VALUES (?, ?, ?, 'devolucion', ?, ?, ?, ?)
        ");

        $stmtMovimiento->execute([
            $id_producto,
            $id_usuario ?: null,
            $id_detalle,
            $cantidad_devolver,
            $stock_anterior,
            $stock_nuevo,
            'Cancelación individual de producto del pedido'
        ]);
    }

    // 7. Actualizar total del pedido

    $stmtActualizarPedido = $pdo->prepare("
        UPDATE pedidos
        SET total = ?
        WHERE id_pedido = ?
    ");

    $stmtActualizarPedido->execute([
        $nuevo_total_pedido,
        $id_pedido
    ]);

    // 8. Actualizar total de la cuenta

    $stmtActualizarCuenta = $pdo->prepare("
        UPDATE cuentas
        SET total = ?
        WHERE id_cuenta = ?
    ");

    $stmtActualizarCuenta->execute([
        $nuevo_total_cuenta,
        $id_cuenta
    ]);

    // 9. Marcar detalle como cancelado

    $stmtCancelar = $pdo->prepare("
        UPDATE detalle_pedido
        SET estado = 'cancelado'
        WHERE id_detalle = ?
          AND estado = 'activo'
    ");

    $stmtCancelar->execute([$id_detalle]);

    if ($stmtCancelar->rowCount() !== 1) {
        throw new Exception('No fue posible cancelar el producto.');
    }

    // 10. Verificar si quedan productos activos

    $stmtActivos = $pdo->prepare("
        SELECT COUNT(*)
        FROM detalle_pedido
        WHERE id_pedido = ?
          AND estado = 'activo'
    ");

    $stmtActivos->execute([$id_pedido]);

    $productos_activos = (int)$stmtActivos->fetchColumn();

    if ($productos_activos === 0) {

        $stmtCancelarPedido = $pdo->prepare("
            UPDATE pedidos
            SET estado = 'cancelado'
            WHERE id_pedido = ?
        ");

        $stmtCancelarPedido->execute([$id_pedido]);
    }

    // 11. Confirmar todos los cambios

    $pdo->commit();

    regresarPedido(
        $id_pedido,
        'Producto cancelado correctamente. Se actualizaron los totales y el inventario cuando correspondía.'
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if (isset($id_pedido) && $id_pedido > 0) {
        regresarPedido(
            $id_pedido,
            'No se pudo cancelar el producto: ' . $e->getMessage()
        );
    }

    $_SESSION['mensaje_pedidos'] = 'Ocurrió un error al procesar la cancelación.';
    header('Location: index.php');
    exit;
}
