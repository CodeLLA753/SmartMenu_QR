<?php

function eliminarPedidosTerminados(
    PDO $pdo,
    int $idRestaurante,
    array $ids
): int {
    $ids = array_values(array_unique(array_map('intval', $ids)));

    if (empty($ids) || count($ids) > 500) {
        throw new RuntimeException('La selección de pedidos no es válida.');
    }

    $marcadores = implode(',', array_fill(0, count($ids), '?'));

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT p.id_pedido
            FROM pedidos p
            INNER JOIN cuentas c
                ON p.id_cuenta = c.id_cuenta
            INNER JOIN mesas m
                ON c.id_mesa = m.id_mesa
            WHERE m.id_restaurante = ?
            AND c.estado = 'cerrada'
            AND p.estado IN ('entregado', 'cancelado')
            AND p.id_pedido IN ($marcadores)
            FOR UPDATE
        ");

        $stmt->execute(array_merge([$idRestaurante], $ids));

        $idsElegibles = array_map(
            'intval',
            $stmt->fetchAll(PDO::FETCH_COLUMN)
        );

        if (count($idsElegibles) !== count($ids)) {
            throw new DomainException(
                'Solo puedes eliminar pedidos entregados o cancelados '
                . 'pertenecientes a cuentas cerradas.'
            );
        }

        $stmt = $pdo->prepare("
            UPDATE movimientos_inventario mi
            INNER JOIN detalle_pedido dp
                ON dp.id_detalle = mi.id_detalle
            SET mi.id_detalle = NULL
            WHERE dp.id_pedido IN ($marcadores)
        ");

        $stmt->execute($ids);

        $stmt = $pdo->prepare("
            DELETE FROM detalle_pedido
            WHERE id_pedido IN ($marcadores)
        ");

        $stmt->execute($ids);

        $stmt = $pdo->prepare("
            DELETE FROM pedidos
            WHERE id_pedido IN ($marcadores)
        ");

        $stmt->execute($ids);
        $eliminados = $stmt->rowCount();

        if ($eliminados !== count($ids)) {
            throw new RuntimeException(
                'No se pudieron eliminar todos los pedidos seleccionados.'
            );
        }

        $pdo->commit();

        return $eliminados;

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
}
