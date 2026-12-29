<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

if (
    !isset($_SESSION['csrf_mesas']) ||
    !is_string($_SESSION['csrf_mesas'])
) {
    $_SESSION['csrf_mesas'] = bin2hex(random_bytes(32));
}

function escapar($valor) {
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$error = '';
$numeroMesa = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrf = $_POST['csrf_token'] ?? '';
    $numeroMesa = trim((string) ($_POST['numero_mesa'] ?? ''));

    if (
        !is_string($csrf) ||
        !hash_equals($_SESSION['csrf_mesas'], $csrf)
    ) {
        $error = 'Solicitud no autorizada.';

    } elseif (
        $numeroMesa === '' ||
        mb_strlen($numeroMesa) > 20
    ) {
        $error = 'Introduce un número de mesa válido (máximo 20 caracteres).';

    } else {

        try {

            $tokenQR = bin2hex(random_bytes(32));

            $stmt = $pdo->prepare("
                INSERT INTO mesas
                (
                    id_restaurante,
                    numero_mesa,
                    token_qr,
                    activa
                )
                VALUES (?, ?, ?, 1)
            ");

            $stmt->execute([
                $idRestaurante,
                $numeroMesa,
                $tokenQR
            ]);

            $_SESSION['mensaje_mesas'] =
                'Mesa agregada correctamente.';

            header('Location: index.php');
            exit;

        } catch (PDOException $e) {

            if ($e->getCode() === '23000') {
                $error = 'Ya existe una mesa con ese número.';
            } else {
                error_log($e->getMessage());
                $error = 'No se pudo registrar la mesa.';
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Agregar mesa | SmartMenu QR</title>
<link rel="stylesheet" href="/smartmenu_qr/assets/css/admin.css">
</head>

<body>

<div class="container" style="max-width:650px;">

    <a class="volver" href="index.php">← Volver a Mesas</a>

    <div class="card">

        <h1>Agregar mesa</h1>

        <p>Registra una nueva mesa para tu restaurante.</p>

        <?php if ($error): ?>
            <div class="mensaje mensaje-error" role="alert">
                <?= escapar($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapar($_SESSION['csrf_mesas']); ?>"
            >

            <div class="campo">

                <label for="numero_mesa">Número de mesa</label>

                <input
                    type="text"
                    id="numero_mesa"
                    name="numero_mesa"
                    maxlength="20"
                    placeholder="Ejemplo: 04"
                    value="<?= escapar($numeroMesa); ?>"
                    required
                >

            </div>

            <p>El código QR se podrá generar después de registrar la mesa.</p>

            <button class="btn" type="submit">
                Guardar mesa
            </button>

        </form>

    </div>

</div>

</body>
</html>
