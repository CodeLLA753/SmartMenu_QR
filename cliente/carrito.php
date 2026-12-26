<?php

session_start();

$idProducto = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;

$token = $_GET['token'];

if (!isset($_SESSION['carrito'])) {
    $_SESSION['carrito'] = [];
}

if (!isset($_SESSION['carrito'][$idProducto])) {

    $_SESSION['carrito'][$idProducto] = 1;

} else {

    $_SESSION['carrito'][$idProducto]++;

}

header("Location: menu.php?token=$token");
exit;