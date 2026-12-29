<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idRestaurante = $_SESSION['usuario']['id_restaurante'];

if (!isset($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$idProducto = (int) $_GET['id'];

$stmt = $pdo->prepare("
    SELECT *
    FROM productos
    WHERE id_producto = ?
    AND id_restaurante = ?
");

$stmt->execute([
    $idProducto,
    $idRestaurante
]);

$producto = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$producto) {
    die('Producto no encontrado');
}

$stmt = $pdo->prepare("
    SELECT id_categoria, nombre
    FROM categorias
    WHERE id_restaurante = ?
    ORDER BY nombre
");

$stmt->execute([$idRestaurante]);

$categorias = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $sql = "
        UPDATE productos
        SET
            id_categoria = ?,
            nombre = ?,
            descripcion = ?,
            precio = ?,
            controlar_stock = ?,
            stock_actual = ?,
            stock_minimo = ?,
            estado_manual = ?,
            activo = ?
        WHERE id_producto = ?
        AND id_restaurante = ?
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $_POST['id_categoria'],
        trim($_POST['nombre']),
        trim($_POST['descripcion']),
        $_POST['precio'],
        isset($_POST['controlar_stock']) ? 1 : 0,
        $_POST['stock_actual'],
        $_POST['stock_minimo'],
        $_POST['estado_manual'],
        isset($_POST['activo']) ? 1 : 0,
        $idProducto,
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar producto | SmartMenu QR</title>
    <link rel="stylesheet" href="/smartmenu_qr/assets/css/admin.css?v=15">

    <style>
        .editar-producto {
            width: min(100%, 780px);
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
            gap: 18px;
        }

        .editar-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .editar-campo {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 0;
        }

        .editar-campo label,
        .editar-check label {
            margin: 0;
            font-size: 13px;
        }

        .editar-campo input,
        .editar-campo select,
        .editar-campo textarea {
            width: 100%;
        }

        .editar-campo textarea {
            min-height: 78px;
        }

        .editar-seccion {
            padding-top: 16px;
            border-top: 1px solid var(--borde);
        }

        .editar-seccion h2 {
            margin: 0 0 12px;
            color: var(--texto);
            font-size: 15px;
        }

        .editar-checks {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 14px;
        }

        .editar-check {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 11px 13px;
            background: #25272b;
            border: 1px solid var(--borde);
            border-radius: 9px;
        }

        .editar-check input {
            flex: 0 0 auto;
            margin: 0;
        }

        .editar-acciones {
            display: flex;
            justify-content: flex-end;
            gap: 9px;
            padding-top: 16px;
            border-top: 1px solid var(--borde);
        }

        @media (max-width: 600px) {
            .editar-card {
                padding: 17px;
            }

            .editar-grid,
            .editar-checks {
                grid-template-columns: 1fr;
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
        <div class="editar-producto">

            <a class="volver" href="index.php">← Volver a productos</a>

            <header class="editar-encabezado">
                <h1>Editar producto</h1>
                <p>Actualiza los datos y la disponibilidad de este producto.</p>
            </header>

            <section class="card editar-card">
                <form method="POST" class="editar-formulario">

                    <div class="editar-grid">
                        <div class="editar-campo">
                            <label for="nombre">Nombre</label>
                            <input
                                type="text"
                                id="nombre"
                                name="nombre"
                                value="<?= htmlspecialchars($producto['nombre']); ?>"
                                required
                            >
                        </div>

                        <div class="editar-campo">
                            <label for="id_categoria">Categoría</label>
                            <select name="id_categoria" id="id_categoria">
                                <?php foreach ($categorias as $categoria): ?>
                                    <option
                                        value="<?= $categoria['id_categoria']; ?>"
                                        <?= $categoria['id_categoria'] == $producto['id_categoria'] ? 'selected' : ''; ?>
                                    >
                                        <?= htmlspecialchars($categoria['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="editar-campo">
                            <label for="precio">Precio</label>
                            <input
                                type="number"
                                id="precio"
                                step="0.01"
                                name="precio"
                                value="<?= $producto['precio']; ?>"
                                required
                            >
                        </div>

                        <div class="editar-campo">
                            <label for="descripcion">Descripción</label>
                            <textarea
                                id="descripcion"
                                name="descripcion"
                                rows="3"
                            ><?= htmlspecialchars($producto['descripcion']); ?></textarea>
                        </div>
                    </div>

                    <section class="editar-seccion" aria-labelledby="inventario-titulo">
                        <h2 id="inventario-titulo">Inventario y disponibilidad</h2>

                        <div class="editar-checks">
                            <div class="editar-check">
                                <input
                                    type="checkbox"
                                    id="controlar_stock"
                                    name="controlar_stock"
                                    <?= $producto['controlar_stock'] ? 'checked' : ''; ?>
                                >
                                <label for="controlar_stock">Controlar stock</label>
                            </div>

                            <div class="editar-check">
                                <input
                                    type="checkbox"
                                    id="activo"
                                    name="activo"
                                    <?= $producto['activo'] ? 'checked' : ''; ?>
                                >
                                <label for="activo">Producto activo</label>
                            </div>
                        </div>

                        <div class="editar-grid">
                            <div class="editar-campo">
                                <label for="stock_actual">Stock actual</label>
                                <input
                                    type="number"
                                    id="stock_actual"
                                    name="stock_actual"
                                    value="<?= $producto['stock_actual']; ?>"
                                >
                            </div>

                            <div class="editar-campo">
                                <label for="stock_minimo">Stock mínimo</label>
                                <input
                                    type="number"
                                    id="stock_minimo"
                                    name="stock_minimo"
                                    value="<?= $producto['stock_minimo']; ?>"
                                >
                            </div>

                            <div class="editar-campo">
                                <label for="estado_manual">Disponibilidad</label>
                                <select name="estado_manual" id="estado_manual">
                                    <option
                                        value="disponible"
                                        <?= $producto['estado_manual'] === 'disponible' ? 'selected' : ''; ?>
                                    >
                                        Disponible
                                    </option>
                                    <option
                                        value="agotado"
                                        <?= $producto['estado_manual'] === 'agotado' ? 'selected' : ''; ?>
                                    >
                                        Agotado
                                    </option>
                                </select>
                            </div>
                        </div>
                    </section>

                    <div class="editar-acciones">
                        <a class="btn btn-secundario" href="index.php">Cancelar</a>
                        <button class="btn" type="submit">Guardar cambios</button>
                    </div>

                </form>
            </section>

        </div>
    </div>
</body>

</html>
