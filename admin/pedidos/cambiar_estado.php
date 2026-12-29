
<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

// Solo permitir solicitudes POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$idRestaurante = (int)($_SESSION['usuario']['id_restaurante'] ?? 0);

$idPedido = filter_input(
    INPUT_POST,
    'id',
    FILTER_VALIDATE_INT
);

$estado = $_POST['estado'] ?? '';
$csrf = $_POST['csrf_token'] ?? '';

// Estados permitidos para cambios normales.
// La cancelación se gestiona desde cancelar_detalle.php.
$estadosValidos = [
    'pendiente',
    'preparando',
    'listo',
    'entregado'
];

// Validar solicitud
if (
    !$idPedido ||
    $idRestaurante <= 0 ||
    !is_string($estado) ||
    !in_array($estado, $estadosValidos, true) ||
    !is_string($csrf) ||
    empty($_SESSION['csrf_pedidos']) ||
    !hash_equals($_SESSION['csrf_pedidos'], $csrf)
) {
    $_SESSION['mensaje_pedidos'] = 'La solicitud no es válida.';
    header('Location: index.php');
    exit;
}

try {

    // Actualizar únicamente pedidos pertenecientes al restaurante
    $stmt = $pdo->prepare("
        UPDATE pedidos p

        INNER JOIN cuentas c
            ON p.id_cuenta = c.id_cuenta

        INNER JOIN mesas m
            ON c.id_mesa = m.id_mesa

        SET p.estado = ?

        WHERE p.id_pedido = ?
          AND m.id_restaurante = ?
    ");

    $stmt->execute([
        $estado,
        $idPedido,
        $idRestaurante
    ]);

    if ($stmt->rowCount() === 0) {
        $_SESSION['mensaje_pedidos'] =
            'No se encontró el pedido o no fue posible actualizarlo.';
    } else {
        $_SESSION['mensaje_pedidos'] =
            'Estado del pedido actualizado correctamente.';
    }

} catch (Throwable $e) {

    $_SESSION['mensaje_pedidos'] =
        'Ocurrió un error al actualizar el estado del pedido.';
}

header('Location: ver.php?id=' . $idPedido);
exit;
