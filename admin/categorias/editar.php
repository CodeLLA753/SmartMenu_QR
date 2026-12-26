<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idRestaurante = $_SESSION['usuario']['id_restaurante'];

if (!isset($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$idCategoria = (int) $_GET['id'];

/*
|--------------------------------------------------------------------------
| Obtener categoría
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT *
    FROM categorias
    WHERE id_categoria = ?
    AND id_restaurante = ?
";

$stmt = $pdo->prepare($sql);
$stmt->execute([
    $idCategoria,
    $idRestaurante
]);

$categoria = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$categoria) {
    die("Categoría no encontrada");
}

/*
|--------------------------------------------------------------------------
| Guardar cambios
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nombre = trim($_POST['nombre']);
    $descripcion = trim($_POST['descripcion']);
    $activa = isset($_POST['activa']) ? 1 : 0;

    $sql = "
        UPDATE categorias
        SET
            nombre = ?,
            descripcion = ?,
            activa = ?
        WHERE id_categoria = ?
        AND id_restaurante = ?
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $nombre,
        $descripcion,
        $activa,
        $idCategoria,
        $idRestaurante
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

    <title>Editar Categoría</title>

    <link rel="stylesheet"
          href="/smartmenu_qr/assets/css/style.css">

</head>

<body>

<div class="container">

    <h1>✏️ Editar Categoría</h1>

    <div class="card">

        <form method="POST">

            <p>

                <label>Nombre</label>

                <br>

                <input
                    type="text"
                    name="nombre"
                    value="<?= htmlspecialchars($categoria['nombre']); ?>"
                    required
                >

            </p>

            <p>

                <label>Descripción</label>

                <br>

                <textarea
                    name="descripcion"
                    rows="4"
                    cols="50"
                ><?= htmlspecialchars($categoria['descripcion']); ?></textarea>

            </p>

            <p>

                <label>

                    <input
                        type="checkbox"
                        name="activa"
                        <?= $categoria['activa'] ? 'checked' : ''; ?>
                    >

                    Categoría activa

                </label>

            </p>

            <button
                type="submit"
                class="btn">

                Guardar Cambios

            </button>

            <a class="btn"
               href="index.php">

                Cancelar

            </a>

        </form>

    </div>

</div>

</body>

</html>