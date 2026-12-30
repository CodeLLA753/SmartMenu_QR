<?php

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/consumo_helper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];
$periodoRecibido = $_GET['periodo'] ?? 'hoy';
$periodoConsumo = validarPeriodoConsumo($periodoRecibido);

if ($periodoConsumo !== $periodoRecibido) {
    http_response_code(400);

    echo json_encode([
        'ok' => false,
        'mensaje' => 'Período no válido.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

function consultarValor(PDO $pdo, string $sql, int $idRestaurante) {

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idRestaurante]);

    return $stmt->fetchColumn();
}

try {

    $categorias = consultarValor(
        $pdo,
        "SELECT COUNT(*)
         FROM categorias
         WHERE id_restaurante = ?",
        $idRestaurante
    );

    $productos = consultarValor(
        $pdo,
        "SELECT COUNT(*)
         FROM productos
         WHERE id_restaurante = ?",
        $idRestaurante
    );

    $mesas = consultarValor(
        $pdo,
        "SELECT COUNT(*)
         FROM mesas
         WHERE id_restaurante = ?",
        $idRestaurante
    );

    $pedidos = consultarValor(
        $pdo,
        "SELECT COUNT(*)
         FROM pedidos p
         INNER JOIN cuentas c
             ON p.id_cuenta = c.id_cuenta
         INNER JOIN mesas m
             ON c.id_mesa = m.id_mesa
         WHERE m.id_restaurante = ?
         AND p.estado = 'pendiente'",
        $idRestaurante
    );

    $solicitudes = consultarValor(
        $pdo,
        "SELECT COUNT(*)
         FROM solicitudes s
         INNER JOIN cuentas c
             ON s.id_cuenta = c.id_cuenta
         INNER JOIN mesas m
             ON c.id_mesa = m.id_mesa
         WHERE m.id_restaurante = ?
         AND s.estado = 'pendiente'",
        $idRestaurante
    );

    $notificaciones = consultarValor(
        $pdo,
        "SELECT COUNT(*)
         FROM notificaciones
         WHERE id_restaurante = ?
         AND leida = 0",
        $idRestaurante
    );

    $cuentas = consultarValor(
        $pdo,
        "SELECT COUNT(*)
         FROM cuentas c
         INNER JOIN mesas m
             ON c.id_mesa = m.id_mesa
         WHERE m.id_restaurante = ?
         AND c.estado = 'abierta'",
        $idRestaurante
    );

    $consumo = consultarConsumoPeriodo(
        $pdo,
        $idRestaurante,
        $periodoConsumo
    );

    echo json_encode([
        'ok' => true,
        'estadisticas' => [
            'categorias' => (int) $categorias,
            'productos' => (int) $productos,
            'mesas' => (int) $mesas,
            'pedidos' => (int) $pedidos,
            'solicitudes' => (int) $solicitudes,
            'notificaciones' => (int) $notificaciones,
            'cuentas' => (int) $cuentas,
            'consumo' => $consumo,
            'periodo' => $periodoConsumo
        ]
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    error_log(
        'SmartMenu QR - Estadísticas: ' . $e->getMessage()
    );

    http_response_code(500);

    echo json_encode([
        'ok' => false,
        'mensaje' => 'No se pudieron consultar las estadísticas.'
    ]);
}