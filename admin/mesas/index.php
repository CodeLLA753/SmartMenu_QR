<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

// Token para proteger la generación de QR
if (!isset($_SESSION['csrf_mesas'])) {
    $_SESSION['csrf_mesas'] = bin2hex(random_bytes(32));
}

// Consultar mesas
$stmt = $pdo->prepare("
    SELECT
        id_mesa,
        numero_mesa,
        token_qr,
        activa
    FROM mesas
    WHERE id_restaurante = ?
    ORDER BY numero_mesa ASC
");

$stmt->execute([$idRestaurante]);

$mesas = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Mesas | SmartMenu QR</title>

<link rel="stylesheet"
      href="/smartmenu_qr/assets/css/style.css">

<style>

.acciones-mesa {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
}

.acciones-mesa form {
    margin: 0;
}

.acciones-mesa button {
    border: 0;
    cursor: pointer;
    font-size: 14px;
}

.tabla-mesas {
    overflow-x: auto;
}

.estado-activo {
    color: #198754;
    font-weight: bold;
}

.estado-inactivo {
    color: #dc3545;
    font-weight: bold;
}

</style>

</head>

<body>

<div class="container">

<h1>🪑 Administración de Mesas</h1>

<p>
<a href="../dashboard.php">
← Volver al Dashboard
</a>
</p>

<div class="card">

<h2>Mesas registradas</h2>

<p>
Desde aquí puedes generar, visualizar y descargar
los códigos QR de cada mesa.
</p>

<div class="tabla-mesas">

<table>

<thead>

<tr>
    <th>ID</th>
    <th>Mesa</th>
    <th>Estado</th>
    <th>Código QR</th>
    <th>Acciones</th>
</tr>

</thead>

<tbody>

<?php if (count($mesas) > 0): ?>

    <?php foreach ($mesas as $mesa): ?>

    <?php

    $rutaQR = __DIR__ . '/../../assets/qr/mesa_'
        . $mesa['id_mesa'] . '.png';

    $qrGenerado = is_file($rutaQR);

    ?>

    <tr>

        <td>
            <?= (int) $mesa['id_mesa']; ?>
        </td>

        <td>
            Mesa <?= htmlspecialchars($mesa['numero_mesa'], ENT_QUOTES, 'UTF-8'); ?>
        </td>

        <td>

            <?php if ($mesa['activa']): ?>

                <span class="estado-activo">
                    ✅ Activa
                </span>

            <?php else: ?>

                <span class="estado-inactivo">
                    ❌ Inactiva
                </span>

            <?php endif; ?>

        </td>

        <td>

            <?php if ($qrGenerado): ?>

                ✅ QR generado

            <?php else: ?>

                ⏳ Sin generar

            <?php endif; ?>

        </td>

        <td>

        <div class="acciones-mesa">

            <a
                class="btn"
                href="ver_qr.php?id=<?= (int) $mesa['id_mesa']; ?>"
            >
                📱 Ver enlace
            </a>

            <?php if ($mesa['activa']): ?>

            <form
                method="POST"
                action="qr.php"
            >

                <input
                    type="hidden"
                    name="id"
                    value="<?= (int) $mesa['id_mesa']; ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_mesas'], ENT_QUOTES, 'UTF-8'); ?>"
                >

                <button
                    class="btn"
                    type="submit"
                >
                    🖨 Generar QR
                </button>

            </form>

            <?php endif; ?>

            <?php if ($qrGenerado): ?>

                <a
                    class="btn"
                    href="descargar_qr.php?id=<?= (int) $mesa['id_mesa']; ?>"
                >
                    ⬇ Ver / Descargar
                </a>

            <?php endif; ?>

        </div>

        </td>

    </tr>

    <?php endforeach; ?>

<?php else: ?>

    <tr>

        <td colspan="5">
            No hay mesas registradas.
        </td>

    </tr>

<?php endif; ?>

</tbody>

</table>

</div>

</div>

</div>

</body>

</html>