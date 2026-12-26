<?php

session_start();

$token = $_GET['token'];

unset($_SESSION['carrito']);

header("Location: menu.php?token=$token");
exit;