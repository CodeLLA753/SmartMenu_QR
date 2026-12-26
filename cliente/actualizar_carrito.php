<?php

session_start();

require_once '../config/database.php';

// Solo permitir modificaciones mediante POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit;
}

$token = $_POST['token'] ?? '';
$accion = $_POST['accion'] ?? '';
$idProducto = filter_var(
    $_POST['id_producto'] ?? null,
    FILTER_VALIDATE_INT
);

// Validar parámetros
if (
    !is_string($token) ||
    !preg_match('/^[a-f0-9]{64}$/i', $token) ||
    !$idProducto ||
    !in_array($accion, ['aumentar', 'disminuir', 'eliminar'], true)
) {
    http_response_code(400);
    die('Solicitud no válida.');
}

// Validar token de seguridad del formulario
$csrf = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrf) ||
    !isset($_SESSION['csrf_carrito']) ||
    !hash_equals($_SESSION['csrf_carrito'], $csrf)
) {
    http_response_code(403);
    die('Solicitud no autorizada.');
}

// Verificar mesa activa
$stmt = $pdo->prepare("
    SELECT id_mesa, id_restaurante
    FROM mesas
    WHERE token_qr = ?
    AND activa = 1
    LIMIT 1
");

$stmt->execute([$token]);

$mesa = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$mesa) {
    die('Mesa no encontrada.');
}

// Verificar que el producto pertenece al restaurante
$stmt = $pdo->prepare("
    SELECT
        p.id_producto,
        p.activo,
        p.controlar_stock,
        p.stock_actual,
        p.estado_manual,
        c.activa AS categoria_activa
    FROM productos p
    INNER JOIN categorias c
        ON c.id_categoria = p.id_categoria
        AND c.id_restaurante = p.id_restaurante
    WHERE p.id_producto = ?
    AND p.id_restaurante = ?
    LIMIT 1
");

$stmt->execute([
    $idProducto,
    $mesa['id_restaurante']
]);

$producto = $stmt->fetch(PDO::FETCH_ASSOC);

// Preparar carrito
if (
    !isset($_SESSION['carrito']) ||
    !is_array($_SESSION['carrito'])
) {
    $_SESSION['carrito'] = [];
}

$cantidadActual = max(
    0,
    (int) ($_SESSION['carrito'][$idProducto] ?? 0)
);

// No permitir manipular productos inexistentes en el carrito
if ($cantidadActual <= 0) {
    header('Location: ver_carrito.php?token=' . urlencode($token));
    exit;
}

/*
|--------------------------------------------------------------------------
| MODIFICAR CANTIDAD
|--------------------------------------------------------------------------
*/

switch ($accion) {

    case 'aumentar':

        if (
            !$producto ||
            !$producto['activo'] ||
            !$producto['categoria_activa'] ||
            $producto['estado_manual'] !== 'disponible'
        ) {
            $_SESSION['error_carrito'] =
                'Este producto no está disponible.';
            break;
        }

        $nuevaCantidad = $cantidadActual + 1;

        // Límite de unidades por producto
        if ($nuevaCantidad > 99) {
            $_SESSION['error_carrito'] =
                'El máximo permitido es 99 unidades.';
            break;
        }

        // Verificar existencias
        if (
            $producto['controlar_stock'] &&
            $nuevaCantidad > (int) $producto['stock_actual']
        ) {
            $_SESSION['error_carrito'] =
                'No hay existencias suficientes.';
            break;
        }

        $_SESSION['carrito'][$idProducto] = $nuevaCantidad;

        break;

    case 'disminuir':

        $nuevaCantidad = $cantidadActual - 1;

        if ($nuevaCantidad <= 0) {

            unset($_SESSION['carrito'][$idProducto]);

        } else {

            $_SESSION['carrito'][$idProducto] = $nuevaCantidad;

        }

        break;

    case 'eliminar':

        unset($_SESSION['carrito'][$idProducto]);

        break;
}

// Redirigir al carrito actualizado
header(
    'Location: ver_carrito.php?token=' . urlencode($token)
);

exit;