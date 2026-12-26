<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$id = isset($_GET['id'])
    ? (int)$_GET['id']
    : 0;

$stmt = $pdo->prepare("
    UPDATE notificaciones
    SET leida = 1
    WHERE id_notificacion = ?
");

$stmt->execute([
    $id
]);

header('Location: index.php');
exit;