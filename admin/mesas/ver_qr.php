<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idMesa = (int) $_GET['id'];

$stmt = $pdo->prepare("
    SELECT *
    FROM mesas
    WHERE id_mesa = ?
");

$stmt->execute([$idMesa]);

$mesa = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$mesa){

    die('Mesa no encontrada');

}

$url = "http://localhost/smartmenu_qr/cliente/menu.php?token=" . $mesa['token_qr'];

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<title>QR Mesa</title>

<link rel="stylesheet"
href="/smartmenu_qr/assets/css/style.css">

</head>

<body>

<div class="container">

<h1>📱 Mesa <?= $mesa['numero_mesa']; ?></h1>

<div class="card">

<p>

Token QR:

</p>

<p>

<?= $mesa['token_qr']; ?>

</p>

<hr>

<p>

URL del menú:

</p>

<p>

<a target="_blank"
href="<?= $url; ?>">

<?= $url; ?>

</a>

</p>

</div>

</div>

</body>

</html>