<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idMesa = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

if (!$idMesa) {
    die('Mesa no válida.');
}

// Consultar información de la mesa
$stmt = $pdo->prepare("
    SELECT
        m.id_mesa,
        m.numero_mesa,
        m.token_qr,
        r.nombre AS restaurante
    FROM mesas m
    INNER JOIN restaurantes r
        ON m.id_restaurante = r.id_restaurante
    WHERE m.id_mesa = ?
    AND m.id_restaurante = ?
    LIMIT 1
");

$stmt->execute([
    $idMesa,
    $idRestaurante
]);

$mesa = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$mesa) {
    die('Mesa no encontrada.');
}

// Ruta del código QR
$nombreArchivo = 'mesa_' . $mesa['id_mesa'] . '.png';

$rutaFisica = __DIR__ . '/../../assets/qr/' . $nombreArchivo;

if (!is_file($rutaFisica)) {
    die('El QR todavía no está generado. Regresa a Mesas y pulsa Generar QR.');
}

// Dirección de la imagen
$urlImagen = '/smartmenu_qr/assets/qr/' . $nombreArchivo;

// Evitar mostrar imagen anterior en caché
$urlImagen .= '?v=' . filemtime($rutaFisica);

// URL del menú
$urlMenu = 'http://192.168.0.113/smartmenu_qr/cliente/menu.php?token='
    . urlencode($mesa['token_qr']);
?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>QR Mesa | SmartMenu QR</title>

<link rel="stylesheet"
      href="/smartmenu_qr/assets/css/style.css">

<style>

.qr-container {
    text-align: center;
    max-width: 600px;
    margin: 30px auto;
}

.qr-imagen {
    width: 300px;
    max-width: 100%;
    height: auto;
    margin: 20px auto;
}

.qr-mesa {
    font-size: 26px;
    font-weight: bold;
    color: #2c3e50;
}

.qr-url {
    overflow-wrap: anywhere;
    margin: 20px 0;
}

.qr-botones {
    display: flex;
    justify-content: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 25px;
}

.qr-botones button {
    border: none;
    cursor: pointer;
    font-size: 16px;
}

@media print {

    .no-imprimir {
        display: none !important;
    }

    body {
        background: white;
        padding: 0;
    }

    .card {
        box-shadow: none;
    }

    .qr-container {
        margin: 0 auto;
    }

}

</style>

</head>

<body>

<div class="container">

<div class="qr-container">

<div class="no-imprimir">

<h1>📱 Código QR</h1>

<p>
<a href="index.php">
← Volver a Mesas
</a>
</p>

</div>

<div class="card">

<h2>
<?= htmlspecialchars($mesa['restaurante'], ENT_QUOTES, 'UTF-8'); ?>
</h2>

<p class="qr-mesa">

Mesa <?= htmlspecialchars($mesa['numero_mesa'], ENT_QUOTES, 'UTF-8'); ?>

</p>

<p>Escanea el código QR para consultar nuestro menú digital.</p>

<img
    class="qr-imagen"
    src="<?= htmlspecialchars($urlImagen, ENT_QUOTES, 'UTF-8'); ?>"
    alt="Código QR de la mesa"
>

<p>Escanea con la cámara de tu celular.</p>

<div class="qr-url no-imprimir">

<strong>Enlace del menú:</strong>

<br><br>

<a
    href="<?= htmlspecialchars($urlMenu, ENT_QUOTES, 'UTF-8'); ?>"
    target="_blank"
    rel="noopener noreferrer"
>
    Abrir menú digital
</a>

</div>

<div class="qr-botones no-imprimir">

<a
    class="btn"
    href="<?= htmlspecialchars($urlImagen, ENT_QUOTES, 'UTF-8'); ?>"
    download="<?= htmlspecialchars($nombreArchivo, ENT_QUOTES, 'UTF-8'); ?>"
>
    ⬇ Descargar PNG
</a>

<button
    type="button"
    class="btn"
    onclick="window.print();"
>
    🖨 Imprimir QR
</button>

</div>

</div>

</div>

</div>

</body>

</html>