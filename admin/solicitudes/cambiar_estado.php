<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idSolicitud = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;

$estado = $_GET['estado'] ?? '';

$estadosValidos = [
    'pendiente',
    'atendida',
    'cancelada'
];

if (!in_array($estado, $estadosValidos)) {

    die('Estado inválido');

}

$stmt = $pdo->prepare("
    UPDATE solicitudes
    SET estado = ?
    WHERE id_solicitud = ?
");

$stmt->execute([
    $estado,
    $idSolicitud
]);

header('Location: index.php');
exit;