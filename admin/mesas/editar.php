<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

$idMesa = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idMesa) {
    header('Location: index.php');
    exit;
}

if (!isset($_SESSION['csrf_mesas'])) {
    $_SESSION['csrf_mesas'] = bin2hex(random_bytes(32));
}

function escapar($valor) {
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$stmt = $pdo->prepare("
    SELECT id_mesa, numero_mesa
    FROM mesas
    WHERE id_mesa = ?
    AND id_restaurante = ?
    LIMIT 1
");

$stmt->execute([$idMesa, $idRestaurante]);

$mesa = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$mesa) {
    http_response_code(404);
    die('Mesa no encontrada.');
}

$error = '';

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
        $error = 'Introduce un número de mesa válido.';

    } else {

        try {

            $stmt = $pdo->prepare("
                UPDATE mesas
                SET numero_mesa = ?
                WHERE id_mesa = ?
                AND id_restaurante = ?
            ");

            $stmt->execute([
                $numeroMesa,
                $idMesa,
                $idRestaurante
            ]);

            $_SESSION['mensaje_mesas'] =
                'Mesa actualizada correctamente.';

            header('Location: index.php');
            exit;

        } catch (PDOException $e) {

            if ($e->getCode() === '23000') {
                $error = 'Ya existe una mesa con ese número.';
            } else {
                error_log($e->getMessage());
                $error = 'No se pudo actualizar la mesa.';
            }
        }
    }

    $mesa['numero_mesa'] = $numeroMesa;
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Editar mesa | SmartMenu QR</title>
<link rel="stylesheet" href="/smartmenu_qr/assets/css/admin.css">
</head>

<body>

<div class="container" style="max-width:650px;">

    <a class="volver" href="index.php">← Volver a Mesas</a>

    <div class="card">

        <h1>Editar mesa</h1>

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
                    value="<?= escapar($mesa['numero_mesa']); ?>"
                    required
                >

            </div>

            <p>El token QR de esta mesa no cambiará.</p>

            <button class="btn" type="submit">
                Guardar cambios
            </button>

        </form>

    </div>

</div>

</body>
</html>