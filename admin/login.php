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
    <title>Login | SmartMenu QR</title>

    <link rel="stylesheet"
          href="/smartmenu_qr/assets/css/style.css">
</head>

<body>

<h1>SmartMenu QR</h1>

<h2>Iniciar sesión</h2>

<form method="POST">

    <label>Correo</label>

    <br>

    <input
        type="email"
        name="correo"
        required
    >

    <br><br>

    <label>Contraseña</label>

    <br>

    <input
        type="password"
        name="contrasena"
        required
    >

    <br><br>

    <button type="submit">
        Entrar
    </button>

</form>

<p style="color:red;">
    <?= $error ?>
</p>

</body>
</html>