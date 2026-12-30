<?php

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/consumo_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$csrfFormulario = $_POST['csrf_token'] ?? '';
$csrfSesion = $_SESSION['csrf_corte_consumo'] ?? '';

if (
    !is_string($csrfFormulario) ||
    !is_string($csrfSesion) ||
    $csrfFormulario === '' ||
    !hash_equals($csrfSesion, $csrfFormulario)
) {
    http_response_code(403);
    exit('Solicitud no autorizada.');
}

$periodoRecibido = $_POST['periodo'] ?? 'hoy';
$periodo = validarPeriodoConsumo($periodoRecibido);

if ($periodo !== $periodoRecibido) {
    http_response_code(400);
    exit('Período no válido.');
}

$confirmacion = $_POST['confirmar_corte'] ?? '';

if (!is_string($confirmacion) || $confirmacion !== '1') {
    http_response_code(400);
    exit('Debes confirmar el corte de turno.');
}

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

try {

    $stmt = $pdo->prepare("
        UPDATE restaurantes
        SET fecha_ultimo_corte = CURRENT_TIMESTAMP
        WHERE id_restaurante = ?
    ");

    $stmt->execute([$idRestaurante]);

    if ($stmt->rowCount() === 0) {
        $stmt = $pdo->prepare("
            SELECT 1
            FROM restaurantes
            WHERE id_restaurante = ?
        ");

        $stmt->execute([$idRestaurante]);

        if (!$stmt->fetchColumn()) {
            throw new RuntimeException('No se encontró el restaurante.');
        }
    }

    $_SESSION['mensaje_corte_consumo'] =
        'Corte de turno registrado. El consumo del indicador comienza desde cero.';

} catch (Throwable $e) {

    error_log(
        'SmartMenu QR - Corte de consumo: ' .
        $e->getMessage()
    );

    $_SESSION['mensaje_corte_consumo'] =
        'No se pudo registrar el corte de turno.';
}

header('Location: dashboard.php?periodo=' . urlencode($periodo));
exit;
