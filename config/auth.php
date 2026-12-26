<?php

require_once __DIR__ . '/session.php';

if (!isset($_SESSION['usuario'])) {

    header('Location: /smartmenu_qr/admin/login.php');
    exit;

}