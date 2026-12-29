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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nuevo producto | SmartMenu QR</title>
    <link rel="stylesheet" href="/smartmenu_qr/assets/css/admin.css?v=15">

    <style>
        .formulario-producto {
            width: min(100%, 780px);
            margin: 0 auto;
        }

        .formulario-encabezado {
            margin-bottom: 20px;
        }

        .formulario-encabezado h1 {
            margin: 0 0 5px;
            font-size: clamp(23px, 4vw, 29px);
            letter-spacing: -.4px;
        }

        .formulario-encabezado p {
            margin: 0;
            color: var(--secundario);
            font-size: 13px;
        }

        .producto-card {
            padding: 22px;
        }

        .producto-formulario {
            display: grid;
            gap: 18px;
        }

        .producto-campo {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 0;
        }

        .producto-campo label,
        .producto-check label {
            margin: 0;
            font-size: 13px;
        }

        .producto-campo input,
        .producto-campo select,
        .producto-campo textarea {
            width: 100%;
        }

        .producto-campo textarea {
            min-height: 78px;
        }

        .producto-inventario {
            padding-top: 16px;
            border-top: 1px solid var(--borde);
        }

        .producto-inventario h2 {
            margin: 0 0 12px;
            color: var(--texto);
            font-size: 15px;
        }

        .producto-check {
            display: flex;
            align-items: center;
            gap: 9px;
            min-height: 42px;
            padding: 9px 13px;
            background: #25272b;
            border: 1px solid var(--borde);
            border-radius: 9px;
        }

        .producto-check input {
            flex: 0 0 auto;
            margin: 0;
        }

        .producto-acciones {
            display: flex;
            justify-content: flex-end;
            gap: 9px;
            padding-top: 16px;
            border-top: 1px solid var(--borde);
        }

        @media (max-width: 600px) {
            .producto-card {
                padding: 17px;
            }

            .producto-acciones {
                flex-direction: column-reverse;
            }

            .producto-acciones .btn {
                width: 100%;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="formulario-producto">

            <a class="volver" href="index.php">← Volver a productos</a>

            <header class="formulario-encabezado">
                <h1>Nuevo producto</h1>
                <p>Agrega un producto y define su precio e inventario.</p>
            </header>

            <section class="card producto-card">
                <form method="POST" class="producto-formulario">

                    <div class="form-grid">
                        <div class="producto-campo">
                            <label for="nombre">Nombre</label>
                            <input
                                type="text"
                                id="nombre"
                                name="nombre"
                                required
                            >
                        </div>

                        <div class="producto-campo">
                            <label for="id_categoria">Categoría</label>
                            <select
                                name="id_categoria"
                                id="id_categoria"
                                required
                            >
                                <?php foreach ($categorias as $categoria): ?>
                                    <option value="<?= $categoria['id_categoria']; ?>">
                                        <?= htmlspecialchars($categoria['nombre']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="producto-campo">
                            <label for="precio">Precio</label>
                            <input
                                type="number"
                                id="precio"
                                step="0.01"
                                min="0"
                                name="precio"
                                required
                            >
                        </div>

                        <div class="producto-campo">
                            <label for="descripcion">Descripción</label>
                            <textarea
                                id="descripcion"
                                name="descripcion"
                                rows="3"
                            ></textarea>
                        </div>
                    </div>

                    <section class="producto-inventario" aria-labelledby="inventario-titulo">
                        <h2 id="inventario-titulo">Inventario y disponibilidad</h2>

                        <div class="form-grid">
                            <div class="producto-check">
                                <input
                                    type="checkbox"
                                    id="controlar_stock"
                                    name="controlar_stock"
                                >
                                <label for="controlar_stock">Controlar stock</label>
                            </div>

                            <div class="producto-campo">
                                <label for="stock_actual">Stock actual</label>
                                <input
                                    type="number"
                                    id="stock_actual"
                                    name="stock_actual"
                                    value="0"
                                >
                            </div>

                            <div class="producto-campo">
                                <label for="stock_minimo">Stock mínimo</label>
                                <input
                                    type="number"
                                    id="stock_minimo"
                                    name="stock_minimo"
                                    value="3"
                                >
                            </div>

                            <div class="producto-campo">
                                <label for="estado_manual">Disponibilidad</label>
                                <select name="estado_manual" id="estado_manual">
                                    <option value="disponible">Disponible</option>
                                    <option value="agotado">Agotado</option>
                                </select>
                            </div>
                        </div>
                    </section>

                    <div class="producto-acciones">
                        <a class="btn btn-secundario" href="index.php">Cancelar</a>
                        <button class="btn" type="submit">Guardar producto</button>
                    </div>

                </form>
            </section>

        </div>
    </div>
</body>

</html>
