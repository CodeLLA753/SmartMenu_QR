<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idRestaurante = $_SESSION['usuario']['id_restaurante'];

$idCategoria = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;

$estado = isset($_GET['estado'])
    ? (int) $_GET['estado']
    : 0;

$sql = "
    UPDATE categorias
    SET activa = ?
    WHERE id_categoria = ?
    AND id_restaurante = ?
";

$stmt = $pdo->prepare($sql);

$stmt->execute([
    $estado,
    $idCategoria,
    $idRestaurante
]);

header('Location: index.php');
exit;