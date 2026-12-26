<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idRestaurante = $_SESSION['usuario']['id_restaurante'];

$sql = "
    SELECT
        id_categoria,
        nombre,
        descripcion,
        activa
    FROM categorias
    WHERE id_restaurante = ?
    ORDER BY nombre ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$idRestaurante]);

$categorias = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Categorías | SmartMenu QR</title>

    <link rel="stylesheet"
          href="/smartmenu_qr/assets/css/style.css">

</head>

<body>

<div class="container">

    <h1>📂 Categorías</h1>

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

                ➕ Nueva Categoría

            </a>

        </p>

        <table>

            <thead>

                <tr>

                    <th>ID</th>
                    <th>Nombre</th>
                    <th>Descripción</th>
                    <th>Estado</th>
                    <th>Acciones</th>

                </tr>

            </thead>

            <tbody>

            <?php if(count($categorias) > 0): ?>

                <?php foreach($categorias as $categoria): ?>

                    <tr>

                        <td>
                            <?= $categoria['id_categoria']; ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($categoria['nombre']); ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($categoria['descripcion']); ?>
                        </td>

                        <td>

                            <?php if($categoria['activa']): ?>

                                ✅ Activa

                            <?php else: ?>

                                ❌ Inactiva

                            <?php endif; ?>

                        </td>

                        <td>

                            <a href="editar.php?id=<?= $categoria['id_categoria']; ?>">
                                ✏️ Editar
                            </a>

                            |

                            <?php if($categoria['activa']): ?>

                                <a
                                   href="cambiar_estado.php?id=<?= $categoria['id_categoria']; ?>&estado=0"
                                   onclick="return confirm('¿Deseas desactivar esta categoría?');">

                                    🔴 Desactivar

                                </a>

                            <?php else: ?>

                                <a
                                   href="cambiar_estado.php?id=<?= $categoria['id_categoria']; ?>&estado=1">

                                    🟢 Activar

                                </a>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>

                    <td colspan="5">

                        No hay categorías registradas.

                    </td>

                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

</body>

</html>