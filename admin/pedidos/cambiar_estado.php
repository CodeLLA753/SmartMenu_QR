<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

$idPedido = filter_input(
    INPUT_POST,
    'id',
    FILTER_VALIDATE_INT
);

$estado = $_POST['estado'] ?? '';
$csrf = $_POST['csrf_token'] ?? '';

$estadosValidos = [
    'pendiente',
    'preparando',
    'listo',
    'entregado',
    'cancelado'
];

if (
    !$idPedido ||
    !is_string($estado) ||
    !in_array($estado, $estadosValidos, true) ||
    !is_string($csrf) ||
    !isset($_SESSION['csrf_pedidos']) ||
    !hash_equals($_SESSION['csrf_pedidos'], $csrf)
) {
    http_response_code(400);
    die('Solicitud no válida.');
}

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

header('Location: ver.php?id=' . $idPedido);
exit;