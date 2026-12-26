<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idRestaurante = $_SESSION['usuario']['id_restaurante'];

$sql = "
SELECT
    p.id_producto,
    p.nombre,
    p.precio,
    p.stock_actual,
    p.estado_manual,
    p.activo,
    c.nombre AS categoria
FROM productos p
INNER JOIN categorias c
    ON p.id_categoria = c.id_categoria
WHERE p.id_restaurante = ?
ORDER BY p.nombre
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$idRestaurante]);

$productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Productos | SmartMenu QR</title>

    <link rel="stylesheet"
          href="/smartmenu_qr/assets/css/style.css">

</head>

<body>

<div class="container">

    <h1>📦 Productos</h1>

    <p>
        <a href="../dashboard.php">
            ← Volver al Dashboard
        </a>
    </p>

    <div class="card">

        <p>

            <a
                class="btn"
                href="crear.php">

                ➕ Nuevo Producto

            </a>

        </p>

        <table>

            <thead>

                <tr>

                    <th>ID</th>
                    <th>Producto</th>
                    <th>Categoría</th>
                    <th>Precio</th>
                    <th>Stock</th>
                    <th>Disponibilidad</th>
                    <th>Estado</th>
                    <th>Acciones</th>

                </tr>

            </thead>

            <tbody>

            <?php if(count($productos) > 0): ?>

                <?php foreach($productos as $producto): ?>

                    <tr>

                        <td>
                            <?= $producto['id_producto']; ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($producto['nombre']); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($producto['categoria']); ?>
                        </td>

                        <td>
                            $<?= number_format($producto['precio'], 2); ?>
                        </td>

                        <td>
                            <?= $producto['stock_actual']; ?>
                        </td>

                        <td>

                            <?php if($producto['estado_manual'] === 'disponible'): ?>

                                ✅ Disponible

                            <?php else: ?>

                                ❌ Agotado

                            <?php endif; ?>

                        </td>

                        <td>

                            <?php if($producto['activo']): ?>

                                ✅ Activo

                            <?php else: ?>

                                ❌ Inactivo

                            <?php endif; ?>

                        </td>

                        <td>

                            <a href="editar.php?id=<?= $producto['id_producto']; ?>">

                                ✏️ Editar

                            </a>

                            |

                            <?php if($producto['activo']): ?>

                                <a
                                    href="cambiar_estado.php?id=<?= $producto['id_producto']; ?>&estado=0"
                                    onclick="return confirm('¿Deseas desactivar este producto?');">

                                    🔴 Desactivar

                                </a>

                            <?php else: ?>

                                <a
                                    href="cambiar_estado.php?id=<?= $producto['id_producto']; ?>&estado=1">

                                    🟢 Activar

                                </a>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>

                    <td colspan="8">

                        No hay productos registrados.

                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

</body>

</html>