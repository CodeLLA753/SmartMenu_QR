<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idRestaurante = $_SESSION['usuario']['id_restaurante'];

$idProducto = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;

$estado = isset($_GET['estado'])
    ? (int) $_GET['estado']
    : 0;

$sql = "
UPDATE productos
SET activo = ?
WHERE id_producto = ?
AND id_restaurante = ?
";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    $estado,
    $idProducto,
    $idRestaurante
]);

header('Location: index.php');
exit;