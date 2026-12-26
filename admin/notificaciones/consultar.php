<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

try {

    // Contar notificaciones pendientes
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM notificaciones
        WHERE id_restaurante = ?
        AND leida = 0
    ");

    $stmt->execute([$idRestaurante]);

    $total = (int) $stmt->fetchColumn();

    // Obtener últimas notificaciones
    $stmt = $pdo->prepare("
        SELECT
            id_notificacion,
            tipo,
            titulo,
            mensaje,
            fecha
        FROM notificaciones
        WHERE id_restaurante = ?
        AND leida = 0
        ORDER BY id_notificacion DESC
        LIMIT 10
    ");

    $stmt->execute([$idRestaurante]);

    $notificaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | OBTENER DETALLES DE LOS PEDIDOS
    |--------------------------------------------------------------------------
    */

    $consultaPedido = $pdo->prepare("
        SELECT
            p.id_pedido,
            p.codigo_pedido,
            p.total,
            p.fecha_pedido,
            p.estado,
            m.numero_mesa
        FROM pedidos p
        INNER JOIN cuentas c
            ON p.id_cuenta = c.id_cuenta
        INNER JOIN mesas m
            ON c.id_mesa = m.id_mesa
        WHERE p.codigo_pedido = ?
        AND m.id_restaurante = ?
        LIMIT 1
    ");

    $consultaProductos = $pdo->prepare("
        SELECT
            nombre_producto,
            cantidad
        FROM detalle_pedido
        WHERE id_pedido = ?
        AND estado = 'activo'
        ORDER BY id_detalle ASC
    ");

    foreach ($notificaciones as &$notificacion) {

        $notificacion['pedido'] = null;

        if ($notificacion['tipo'] !== 'pedido') {
            continue;
        }

        /*
         * Las notificaciones actuales guardan
         * el código del pedido dentro del mensaje.
         */

        $mensaje = $notificacion['mensaje'];

        if (!preg_match(
            '/PED-[A-Za-z0-9-]+/',
            $mensaje,
            $coincidencias
        )) {
            continue;
        }

        $codigoPedido = $coincidencias[0];

        $consultaPedido->execute([
            $codigoPedido,
            $idRestaurante
        ]);

        $pedido = $consultaPedido->fetch(PDO::FETCH_ASSOC);

        if (!$pedido) {
            continue;
        }

        $consultaProductos->execute([
            $pedido['id_pedido']
        ]);

        $productos = $consultaProductos->fetchAll(PDO::FETCH_ASSOC);

        $notificacion['pedido'] = [
            'id_pedido' => (int) $pedido['id_pedido'],
            'mesa' => $pedido['numero_mesa'],
            'hora' => date(
                'H:i',
                strtotime($pedido['fecha_pedido'])
            ),
            'total' => (float) $pedido['total'],
            'estado' => $pedido['estado'],
            'productos' => $productos
        ];
    }

    unset($notificacion);

    echo json_encode([
        'ok' => true,
        'total' => $total,
        'notificaciones' => $notificaciones
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    error_log(
        'Error consultando notificaciones: ' .
        $e->getMessage()
    );

    http_response_code(500);

    echo json_encode([
        'ok' => false,
        'mensaje' => 'No se pudieron consultar las notificaciones.'
    ], JSON_UNESCAPED_UNICODE);
}