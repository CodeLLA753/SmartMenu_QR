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
      href="/smartmenu_qr/assets/css/admin.css?v=15">

<style>

.qr-container {
    width: min(100%, 560px);
    margin: 0 auto;
    text-align: center;
}

.qr-encabezado {
    margin-bottom: 18px;
    text-align: left;
}

.qr-encabezado h1 {
    margin: 0 0 7px;
    font-size: clamp(23px, 4vw, 29px);
    letter-spacing: -.4px;
}

.qr-encabezado p {
    margin: 0;
    color: var(--secundario);
    font-size: 13px;
}

.qr-card {
    padding: 22px;
}

.qr-restaurante {
    margin: 0;
    color: var(--secundario);
    font-size: 14px;
    font-weight: 600;
}

.qr-imagen {
    display: block;
    width: min(100%, 280px);
    height: auto;
    margin: 17px auto;
    padding: 10px;
    background: #fff;
    border-radius: 10px;
}

.qr-mesa {
    margin: 8px 0;
    color: var(--dorado);
    font-size: 23px;
    font-weight: 700;
}

.qr-descripcion {
    margin: 0;
    color: var(--secundario);
    font-size: 13px;
}

.qr-url {
    margin-top: 17px;
    padding: 12px;
    background: #25272b;
    border: 1px solid var(--borde);
    border-radius: 10px;
    font-size: 13px;
}

.qr-url strong {
    color: var(--texto);
}

.qr-botones {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    gap: 9px;
    margin-top: 16px;
}

@media print {

    .no-imprimir {
        display: none !important;
    }

    body {
        background: #fff !important;
        color: #111 !important;
    }

    .container {
        width: 100%;
        padding: 0;
    }

    .qr-card {
        padding: 0;
        background: #fff !important;
        color: #111 !important;
        border: 0;
        box-shadow: none;
    }

    .qr-container {
        width: 100%;
    }

    .qr-restaurante,
    .qr-mesa,
    .qr-descripcion {
        color: #111 !important;
    }

    .qr-imagen {
        margin: 12px auto;
    }

}

@media (max-width: 520px) {
    .qr-card {
        padding: 17px;
    }

    .qr-botones {
        flex-direction: column;
    }

    .qr-botones .btn {
        width: 100%;
    }
}

</style>

</head>

<body>

<div class="container">

<div class="qr-container">

<div class="no-imprimir">

<header class="qr-encabezado">
    <h1>Código QR de mesa</h1>
    <p>Descarga o imprime el código para compartir tu menú digital.</p>
</header>

<a class="volver" href="index.php">← Volver a Mesas</a>

</div>

<div class="card qr-card">

<h2 class="qr-restaurante">
<?= htmlspecialchars($mesa['restaurante'], ENT_QUOTES, 'UTF-8'); ?>
</h2>

<p class="qr-mesa">

Mesa <?= htmlspecialchars($mesa['numero_mesa'], ENT_QUOTES, 'UTF-8'); ?>

</p>

<p class="qr-descripcion">
    Escanea este código para consultar el menú digital.
</p>

<img
    class="qr-imagen"
    src="<?= htmlspecialchars($urlImagen, ENT_QUOTES, 'UTF-8'); ?>"
    alt="Código QR de la mesa"
>

<div class="qr-url no-imprimir">

<strong>Enlace del menú</strong>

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