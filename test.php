<?php

require_once 'config/database.php';

$sql = "SELECT * FROM restaurantes";

$stmt = $pdo->query($sql);

while ($fila = $stmt->fetch(PDO::FETCH_ASSOC)) {

    echo $fila['nombre'];
    echo "<br>";

}