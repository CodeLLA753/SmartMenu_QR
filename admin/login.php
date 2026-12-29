<?php

require_once '../config/database.php';
require_once '../config/session.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $correo = trim($_POST['correo']);
    $contrasena = hash('sha256', $_POST['contrasena']);

    $sql = "
        SELECT *
        FROM usuarios
        WHERE correo = ?
        AND contrasena = ?
        AND activo = 1
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $correo,
        $contrasena
    ]);

    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($usuario) {

        $_SESSION['usuario'] = $usuario;

      header('Location: dashboard.php');
exit;

    } else {

        $error = 'Correo o contraseña incorrectos';

    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar sesión | SmartMenu QR</title>

    <link
        rel="stylesheet"
        href="/smartmenu_qr/assets/css/admin.css?v=15"
    >

    <style>
        .login-page {
            display: grid;
            place-items: center;
            min-height: 100vh;
            padding: 24px;
        }

        .login-card {
            width: min(100%, 400px);
            padding: 30px;
            background: var(--tarjeta);
            border: 1px solid var(--borde);
            border-radius: 16px;
            box-shadow: var(--sombra);
        }

        .login-marca {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 25px;
            color: var(--secundario);
            font-size: 12px;
            font-weight: 600;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        .login-marca::before {
            width: 8px;
            height: 8px;
            background: var(--dorado);
            border-radius: 50%;
            content: "";
        }

        .login-encabezado {
            margin-bottom: 22px;
        }

        .login-encabezado h1 {
            margin: 0 0 6px;
            color: var(--texto);
            font-size: 25px;
            letter-spacing: -.4px;
        }

        .login-encabezado p {
            margin: 0;
            color: var(--secundario);
            font-size: 13px;
        }

        .login-formulario {
            display: grid;
            gap: 16px;
        }

        .login-campo {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .login-campo label {
            margin: 0;
            font-size: 13px;
        }

        .login-campo input {
            width: 100%;
            min-height: 44px;
        }

        .login-submit {
            width: 100%;
            margin-top: 3px;
        }

        .login-error {
            margin: 0 0 16px;
        }

        @media (max-width: 480px) {
            .login-page {
                padding: 16px;
            }

            .login-card {
                padding: 23px;
            }
        }
    </style>
</head>

<body>

<main class="login-page">
    <section class="login-card" aria-labelledby="login-titulo">
        <div class="login-marca">SmartMenu QR</div>

        <header class="login-encabezado">
            <h1 id="login-titulo">Iniciar sesión</h1>
            <p>Accede a tu panel de administración.</p>
        </header>

        <?php if ($error !== ''): ?>
            <div class="mensaje-error login-error" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="login-formulario">
            <div class="login-campo">
                <label for="correo">Correo electrónico</label>
                <input
                    type="email"
                    id="correo"
                    name="correo"
                    autocomplete="username"
                    required
                >
            </div>

            <div class="login-campo">
                <label for="contrasena">Contraseña</label>
                <input
                    type="password"
                    id="contrasena"
                    name="contrasena"
                    autocomplete="current-password"
                    required
                >
            </div>

            <button type="submit" class="btn login-submit">Entrar</button>
        </form>
    </section>
</main>

</body>
</html>