<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nombre = trim($_POST['nombre']);
    $descripcion = trim($_POST['descripcion']);

    $sql = "
        INSERT INTO categorias
        (
            id_restaurante,
            nombre,
            descripcion
        )
        VALUES
        (
            ?,
            ?,
            ?
        )
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $_SESSION['usuario']['id_restaurante'],
        $nombre,
        $descripcion
    ]);

    header('Location: index.php');
    exit;
}

?>

<!DOCTYPE html>
<html lang="es">

<head>
<meta charset="UTF-8">
<title>Nueva Categoría</title>
</head>

<body>

<h1>Nueva Categoría</h1>

<form method="POST">

<p>

Nombre

<br>

<input
    type="text"
    name="nombre"
    required
>

</p>

<p>

Descripción

<br>

<textarea
    name="descripcion"
></textarea>

</p>

<button type="submit">

Guardar

</button>

</form>

<p>
<a href="index.php">
Volver
</a>
</p>

</body>
</html>