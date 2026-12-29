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

    <link
        rel="stylesheet"
        href="/smartmenu_qr/assets/css/admin.css?v=15"
    >

    <style>
        .editar-categoria {
            width: min(100%, 620px);
            margin: 0 auto;
        }

        .editar-encabezado {
            margin-bottom: 20px;
        }

        .editar-encabezado h1 {
            margin: 0 0 5px;
            font-size: clamp(23px, 4vw, 29px);
            letter-spacing: -.4px;
        }

        .editar-encabezado p {
            margin: 0;
            color: var(--secundario);
            font-size: 13px;
        }

        .editar-card {
            padding: 22px;
        }

        .editar-formulario {
            display: grid;
            gap: 16px;
        }

        .editar-campo {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .editar-campo label {
            margin: 0;
            font-size: 13px;
        }

        .editar-campo input,
        .editar-campo textarea {
            width: 100%;
        }

        .editar-campo textarea {
            min-height: 78px;
        }

        .editar-estado {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 14px;
            background: #25272b;
            border: 1px solid var(--borde);
            border-radius: 10px;
        }

        .editar-estado input {
            flex: 0 0 auto;
            margin: 2px 0 0;
        }

        .editar-estado label {
            margin: 0;
            font-size: 13px;
        }

        .editar-estado small {
            display: block;
            margin-top: 2px;
            color: var(--secundario);
            font-size: 12px;
            font-weight: 400;
        }

        .editar-acciones {
            display: flex;
            justify-content: flex-end;
            gap: 9px;
            padding-top: 15px;
            border-top: 1px solid var(--borde);
        }

        @media (max-width: 520px) {
            .editar-card {
                padding: 17px;
            }

            .editar-acciones {
                flex-direction: column-reverse;
            }

            .editar-acciones .btn {
                width: 100%;
            }
        }
    </style>

</head>

<body>

<div class="container">

    <div class="editar-categoria">

        <a class="volver" href="index.php">← Volver a Categorías</a>

        <header class="editar-encabezado">
            <h1>Editar categoría</h1>
            <p>Actualiza el nombre, la descripción y la visibilidad en tu menú.</p>
        </header>

        <section class="card editar-card">
            <form method="POST" class="editar-formulario">

                <div class="editar-campo">
                    <label for="nombre">Nombre</label>
                    <input
                        type="text"
                        id="nombre"
                        name="nombre"
                        value="<?= htmlspecialchars($categoria['nombre']); ?>"
                        required
                    >
                </div>

                <div class="editar-campo">
                    <label for="descripcion">Descripción</label>
                    <textarea
                        id="descripcion"
                        name="descripcion"
                        rows="3"
                    ><?= htmlspecialchars($categoria['descripcion']); ?></textarea>
                </div>

                <div class="editar-estado">
                    <input
                        type="checkbox"
                        id="activa"
                        name="activa"
                        <?= $categoria['activa'] ? 'checked' : ''; ?>
                    >
                    <label for="activa">
                        Categoría activa
                        <small>Visible para los clientes en el menú digital.</small>
                    </label>
                </div>

                <div class="editar-acciones">
                    <a class="btn btn-secundario" href="index.php">Cancelar</a>
                    <button type="submit" class="btn">Guardar cambios</button>
                </div>

            </form>
        </section>

    </div>

</div>

</body>

</html>