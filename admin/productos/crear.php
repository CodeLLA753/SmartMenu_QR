<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idRestaurante = $_SESSION['usuario']['id_restaurante'];

$stmt = $pdo->prepare("
    SELECT
        id_categoria,
        nombre
    FROM categorias
    WHERE id_restaurante = ?
    AND activa = 1
    ORDER BY nombre
");

$stmt->execute([$idRestaurante]);

$categorias = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $stmt = $pdo->prepare("
        INSERT INTO productos
        (
            id_restaurante,
            id_categoria,
            nombre,
            descripcion,
            precio,
            controlar_stock,
            stock_actual,
            stock_minimo,
            estado_manual
        )
        VALUES
        (
            ?, ?, ?, ?, ?, ?, ?, ?, ?
        )
    ");

    $stmt->execute([

        $idRestaurante,
        $_POST['id_categoria'],
        trim($_POST['nombre']),
        trim($_POST['descripcion']),
        $_POST['precio'],

        isset($_POST['controlar_stock']) ? 1 : 0,

        $_POST['stock_actual'] ?: 0,
        $_POST['stock_minimo'] ?: 3,

        $_POST['estado_manual']

    ]);

    header('Location: index.php');
    exit;
}

?>

<!DOCTYPE html>
<html lang="es">
<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Nuevo Producto</title>

<link rel="stylesheet"
      href="/smartmenu_qr/assets/css/style.css">

</head>

<body>

<div class="container">

    <h1>➕ Nuevo Producto</h1>

    <p>
        <a href="index.php">
            ← Volver
        </a>
    </p>

    <div class="card">

        <form method="POST">

            <p>

                Nombre

                <br>

                <input
                    type="text"
                    name="nombre"
                    required>

            </p>

            <p>

                Categoría

                <br>

                <select
                    name="id_categoria"
                    required>

                    <?php foreach($categorias as $categoria): ?>

                        <option
                            value="<?= $categoria['id_categoria']; ?>">

                            <?= htmlspecialchars($categoria['nombre']); ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </p>

            <p>

                Descripción

                <br>

                <textarea
                    name="descripcion"
                    rows="4"></textarea>

            </p>

            <p>

                Precio

                <br>

                <input
                    type="number"
                    step="0.01"
                    min="0"
                    name="precio"
                    required>

            </p>

            <hr>

            <h3>Inventario</h3>

            <p>

                <label>

                    <input
                        type="checkbox"
                        name="controlar_stock">

                    Controlar stock

                </label>

            </p>

            <p>

                Stock actual

                <br>

                <input
                    type="number"
                    name="stock_actual"
                    value="0">

            </p>

            <p>

                Stock mínimo

                <br>

                <input
                    type="number"
                    name="stock_minimo"
                    value="3">

            </p>

            <p>

                Disponibilidad

                <br>

                <select name="estado_manual">

                    <option value="disponible">
                        Disponible
                    </option>

                    <option value="agotado">
                        Agotado
                    </option>

                </select>

            </p>

            <button
                class="btn"
                type="submit">

                💾 Guardar Producto

            </button>

        </form>

    </div>

</div>

</body>
</html>