<?php

session_start();

require_once '../config/database.php';

/*
|--------------------------------------------------------------------------
| FUNCIONES
|--------------------------------------------------------------------------
*/

function escapar($valor) {
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| VALIDAR TOKEN
|--------------------------------------------------------------------------
*/

$token = $_GET['token'] ?? '';

if (
    !is_string($token) ||
    !preg_match('/^[a-f0-9]{64}$/i', $token)
) {
    die('Mesa no válida.');
}

/*
|--------------------------------------------------------------------------
| CONSULTAR MESA
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        m.id_mesa,
        m.id_restaurante,
        m.numero_mesa,
        r.nombre AS restaurante
    FROM mesas m
    INNER JOIN restaurantes r
        ON r.id_restaurante = m.id_restaurante
    WHERE m.token_qr = ?
    AND m.activa = 1
    LIMIT 1
");

$stmt->execute([$token]);

$mesa = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$mesa) {
    die('Mesa no encontrada.');
}

/*
|--------------------------------------------------------------------------
| PREPARAR CARRITO
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['carrito']) ||
    !is_array($_SESSION['carrito'])
) {
    $_SESSION['carrito'] = [];
}

$carrito = $_SESSION['carrito'];

if (!isset($_SESSION['csrf_carrito'])) {
    $_SESSION['csrf_carrito'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_carrito'];

/*
|--------------------------------------------------------------------------
| MENSAJES
|--------------------------------------------------------------------------
*/

$errorCarrito = $_SESSION['error_carrito'] ?? '';

unset($_SESSION['error_carrito']);

/*
|--------------------------------------------------------------------------
| OBTENER PRODUCTOS
|--------------------------------------------------------------------------
*/

$items = [];
$totalCentavos = 0;
$totalUnidades = 0;
$puedeConfirmar = true;

$ids = [];

foreach ($carrito as $id => $cantidad) {

    $idValidado = filter_var($id, FILTER_VALIDATE_INT);

    if ($idValidado !== false && $idValidado > 0) {
        $ids[] = (int) $idValidado;
    }
}

if (!empty($ids)) {

    $marcadores = implode(
        ',',
        array_fill(0, count($ids), '?')
    );

    $stmt = $pdo->prepare("
        SELECT
            p.id_producto,
            p.nombre,
            p.descripcion,
            p.precio,
            p.controlar_stock,
            p.stock_actual,
            p.estado_manual,
            p.activo,
            c.activa AS categoria_activa
        FROM productos p
        INNER JOIN categorias c
            ON c.id_categoria = p.id_categoria
            AND c.id_restaurante = p.id_restaurante
        WHERE p.id_producto IN ($marcadores)
        AND p.id_restaurante = ?
    ");

    $parametros = array_merge(
        $ids,
        [(int) $mesa['id_restaurante']]
    );

    $stmt->execute($parametros);

    $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($productos as $producto) {

        $idProducto = (int) $producto['id_producto'];

        $cantidad = (int) ($carrito[$idProducto] ?? 0);

        if ($cantidad <= 0) {
            continue;
        }

        $precioCentavos = (int) round(
            (float) $producto['precio'] * 100
        );

        $subtotalCentavos = $precioCentavos * $cantidad;

        $disponible =
            (int) $producto['activo'] === 1 &&
            (int) $producto['categoria_activa'] === 1 &&
            $producto['estado_manual'] === 'disponible';

        if (
            $producto['controlar_stock'] &&
            $producto['stock_actual'] < $cantidad
        ) {
            $disponible = false;
        }

        $producto['cantidad'] = $cantidad;
        $producto['subtotal'] = $subtotalCentavos / 100;
        $producto['disponible'] = $disponible;

        $items[] = $producto;

        $totalCentavos += $subtotalCentavos;
        $totalUnidades += $cantidad;

        if (!$disponible || $precioCentavos < 0) {
            $puedeConfirmar = false;
        }
    }
}

if (
    empty($items) ||
    count($items) !== count($carrito)
) {
    $puedeConfirmar = false;
}

$total = $totalCentavos / 100;

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Mi carrito | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/menu.css"
>

<style>

.carrito-contenedor {
    max-width: 800px;
    margin: auto;
}

.carrito-encabezado {
    text-align: center;
    padding: 35px 0 25px;
    border-bottom: 1px solid var(--borde);
}

.carrito-encabezado h1 {
    font-size: 30px;
    margin-bottom: 8px;
}

.carrito-encabezado p {
    color: var(--secundario);
}

.enlace-volver {
    display: inline-block;
    margin: 25px 0;
    color: var(--dorado);
}

.producto-carrito {
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 16px;
    padding: 20px;
    margin-bottom: 15px;
}

.producto-superior {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
}

.producto-superior h3 {
    margin: 0 0 8px;
    font-size: 18px;
}

.producto-superior p {
    color: var(--secundario);
    font-size: 13px;
    margin: 0;
}

.precio-producto {
    color: var(--dorado);
    font-size: 18px;
    font-weight: bold;
    white-space: nowrap;
}

.producto-inferior {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-top: 20px;
    padding-top: 18px;
    border-top: 1px solid var(--borde);
    flex-wrap: wrap;
}

/* CONTROLES DE CANTIDAD */

.controles-cantidad {
    display: flex;
    align-items: center;
    gap: 12px;
}

.controles-cantidad form {
    margin: 0;
}

.boton-cantidad {
    width: 40px;
    height: 40px;
    border: 1px solid var(--borde);
    border-radius: 10px;
    background: #292b2f;
    color: var(--texto);
    font-size: 23px;
    cursor: pointer;
    transition: background .2s;
}

.boton-cantidad:hover {
    background: var(--dorado);
    color: #111;
}

.numero-cantidad {
    min-width: 25px;
    text-align: center;
    font-size: 18px;
    font-weight: bold;
}

/* ELIMINAR */

.boton-eliminar {
    background: transparent;
    border: none;
    color: var(--rojo);
    font-size: 13px;
    cursor: pointer;
    padding: 8px 0;
}

.boton-eliminar:hover {
    text-decoration: underline;
}

.subtotal-producto {
    font-size: 16px;
    font-weight: bold;
    text-align: right;
}

/* RESUMEN */

.resumen-carrito {
    margin-top: 30px;
    background: var(--tarjeta);
    border: 1px solid var(--dorado);
    border-radius: 18px;
    padding: 25px;
}

.resumen-carrito h2 {
    margin-top: 0;
}

.resumen-fila {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    margin: 18px 0;
    color: var(--secundario);
}

.resumen-total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    border-top: 1px solid var(--borde);
    margin-top: 22px;
    padding-top: 22px;
}

.resumen-total strong {
    color: var(--dorado);
    font-size: 26px;
}

.acciones-carrito {
    display: grid;
    gap: 12px;
    margin-top: 25px;
}

.acciones-carrito .boton {
    width: 100%;
    min-height: 52px;
}

.boton-vaciar {
    background: transparent;
    color: var(--rojo);
    border: 1px solid var(--borde);
}

.boton-vaciar:hover {
    background: #352426;
    color: var(--texto);
}

/* MENSAJES */

.mensaje-error {
    padding: 15px;
    background: #382428;
    border: 1px solid var(--rojo);
    color: #f2b4b4;
    border-radius: 12px;
    margin: 20px 0;
}

.carrito-vacio {
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 18px;
    padding: 45px 20px;
    text-align: center;
}

.carrito-vacio p {
    color: var(--secundario);
}

@media(max-width: 600px) {

    .producto-carrito {
        padding: 17px;
    }

    .producto-inferior {
        align-items: flex-start;
    }

    .resumen-carrito {
        padding: 20px;
    }

    .resumen-total strong {
        font-size: 22px;
    }

}

</style>

</head>

<body>

<div class="contenedor">

<div class="carrito-contenedor">

    <header class="carrito-encabezado">

        <h1>🛒 Mi carrito</h1>

        <p>
            <?= escapar($mesa['restaurante']); ?>
        </p>

        <div class="mesa">

            Mesa <?= escapar($mesa['numero_mesa']); ?>

        </div>

    </header>

    <main>

        <a
            class="enlace-volver"
            href="menu.php?token=<?= urlencode($token); ?>"
        >
            ← Seguir comprando
        </a>

        <?php if ($errorCarrito): ?>

            <div class="mensaje-error" role="alert">

                <?= escapar($errorCarrito); ?>

            </div>

        <?php endif; ?>

        <?php if (empty($items)): ?>

            <section class="carrito-vacio">

                <h2>Tu carrito está vacío</h2>

                <p>
                    Agrega productos desde nuestro menú.
                </p>

                <a
                    class="boton"
                    href="menu.php?token=<?= urlencode($token); ?>"
                >
                    Explorar menú
                </a>

            </section>

        <?php else: ?>

            <h2 class="titulo-seccion">
                Tu pedido
            </h2>

            <p class="descripcion-seccion">
                Ajusta las cantidades antes de confirmar.
            </p>

            <?php foreach ($items as $item): ?>

                <?php
                $idProducto = (int) $item['id_producto'];
                ?>

                <article class="producto-carrito">

                    <div class="producto-superior">

                        <div>

                            <h3>
                                <?= escapar($item['nombre']); ?>
                            </h3>

                            <p>
                                <?= escapar(
                                    $item['descripcion']
                                    ?: 'Preparado especialmente para ti.'
                                ); ?>
                            </p>

                        </div>

                        <div class="precio-producto">

                            $<?= number_format(
                                (float) $item['precio'],
                                2
                            ); ?>

                        </div>

                    </div>

                    <div class="producto-inferior">

                        <!-- CONTROLES -->

                        <div class="controles-cantidad">

                            <!-- DISMINUIR -->

                            <form
                                method="POST"
                                action="actualizar_carrito.php"
                            >

                                <input
                                    type="hidden"
                                    name="token"
                                    value="<?= escapar($token); ?>"
                                >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= escapar($csrfToken); ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id_producto"
                                    value="<?= $idProducto; ?>"
                                >

                                <input
                                    type="hidden"
                                    name="accion"
                                    value="disminuir"
                                >

                                <button
                                    type="submit"
                                    class="boton-cantidad"
                                    aria-label="Disminuir cantidad de <?= escapar($item['nombre']); ?>"
                                >
                                    −
                                </button>

                            </form>

                            <!-- CANTIDAD -->

                            <span class="numero-cantidad">

                                <?= (int) $item['cantidad']; ?>

                            </span>

                            <!-- AUMENTAR -->

                            <form
                                method="POST"
                                action="actualizar_carrito.php"
                            >

                                <input
                                    type="hidden"
                                    name="token"
                                    value="<?= escapar($token); ?>"
                                >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= escapar($csrfToken); ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id_producto"
                                    value="<?= $idProducto; ?>"
                                >

                                <input
                                    type="hidden"
                                    name="accion"
                                    value="aumentar"
                                >

                                <button
                                    type="submit"
                                    class="boton-cantidad"
                                    aria-label="Aumentar cantidad de <?= escapar($item['nombre']); ?>"
                                >
                                    +
                                </button>

                            </form>

                        </div>

                        <div class="subtotal-producto">

                            $<?= number_format(
                                (float) $item['subtotal'],
                                2
                            ); ?>

                        </div>

                    </div>

                    <!-- ELIMINAR PRODUCTO -->

                    <form
                        method="POST"
                        action="actualizar_carrito.php"
                        onsubmit="return confirm('¿Eliminar este producto?');"
                    >

                        <input
                            type="hidden"
                            name="token"
                            value="<?= escapar($token); ?>"
                        >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= escapar($csrfToken); ?>"
                        >

                        <input
                            type="hidden"
                            name="id_producto"
                            value="<?= $idProducto; ?>"
                        >

                        <input
                            type="hidden"
                            name="accion"
                            value="eliminar"
                        >

                        <button
                            type="submit"
                            class="boton-eliminar"
                        >
                            Eliminar producto
                        </button>

                    </form>

                    <?php if (!$item['disponible']): ?>

                        <div class="mensaje-error">

                            Este producto no tiene disponibilidad suficiente.

                        </div>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

            <!-- RESUMEN -->

            <section class="resumen-carrito">

                <h2>Resumen del pedido</h2>

                <div class="resumen-fila">

                    <span>Productos</span>

                    <strong>
                        <?= $totalUnidades; ?>
                    </strong>

                </div>

                <div class="resumen-fila">

                    <span>Subtotal</span>

                    <strong>
                        $<?= number_format($total, 2); ?>
                    </strong>

                </div>

                <div class="resumen-total">

                    <span>Total</span>

                    <strong>
                        $<?= number_format($total, 2); ?>
                    </strong>

                </div>

                <div class="acciones-carrito">

                    <?php if ($puedeConfirmar): ?>

                        <a
                            class="boton"
                            href="confirmar_pedido.php?token=<?= urlencode($token); ?>"
                        >
                            Confirmar pedido
                        </a>

                    <?php else: ?>

                        <div class="mensaje-error">

                            Revisa los productos y sus existencias
                            antes de confirmar.

                        </div>

                    <?php endif; ?>

                    <a
                        class="boton boton-vaciar"
                        href="vaciar_carrito.php?token=<?= urlencode($token); ?>"
                        onclick="return confirm('¿Vaciar todo el carrito?');"
                    >
                        Vaciar carrito
                    </a>

                </div>

            </section>

        <?php endif; ?>

    </main>

    <footer class="pie">

        <p>
            <?= escapar($mesa['restaurante']); ?>
        </p>

        <p>
            Menú digital impulsado por SmartMenu QR
        </p>

    </footer>

</div>

</div>

</body>

</html>