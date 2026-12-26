<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$id = isset($_GET['id'])
    ? (int)$_GET['id']
    : 0;

$stmt = $pdo->prepare("
    DELETE FROM notificaciones
    WHERE id_notificacion = ?
");

$stmt->execute([
    $id
]);

header('Location: index.php');
exit;