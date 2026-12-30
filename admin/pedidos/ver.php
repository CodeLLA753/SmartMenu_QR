<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

$idPedido = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$idPedido || $idPedido <= 0) {
    header('Location: index.php');
    exit;
}

function escapar($valor) {
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| TOKEN DE SEGURIDAD
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['csrf_pedidos'])) {
    $_SESSION['csrf_pedidos'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| MENSAJES
|--------------------------------------------------------------------------
*/

$mensajePedido = $_SESSION['mensaje_pedidos'] ?? '';
unset($_SESSION['mensaje_pedidos']);

/*
|--------------------------------------------------------------------------
| CONSULTAR PEDIDO
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        p.id_pedido,
        p.codigo_pedido,
        p.estado,
        p.total,
        p.fecha_pedido,
        p.instrucciones,
        m.numero_mesa
    FROM pedidos p
    INNER JOIN cuentas c
        ON p.id_cuenta = c.id_cuenta
    INNER JOIN mesas m
        ON c.id_mesa = m.id_mesa
    WHERE p.id_pedido = ?
      AND m.id_restaurante = ?
    LIMIT 1
");

$stmt->execute([
    $idPedido,
    $idRestaurante
]);

$pedido = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pedido) {
    http_response_code(404);
    die('Pedido no encontrado.');
}

/*
|--------------------------------------------------------------------------
| CONSULTAR PRODUCTOS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        id_detalle,
        nombre_producto,
        cantidad,
        precio_unitario,
        estado
    FROM detalle_pedido
    WHERE id_pedido = ?
    ORDER BY id_detalle ASC
");

$stmt->execute([$idPedido]);

$detalles = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| ESTADOS
|--------------------------------------------------------------------------
*/

$estados = [
    'pendiente' => 'Pendiente',
    'preparando' => 'Preparando',
    'listo' => 'Listo',
    'entregado' => 'Entregado',
    'cancelado' => 'Cancelado'
];

$estadoActual = $pedido['estado'];

$hora = date(
    'H:i',
    strtotime($pedido['fecha_pedido'])
);

?>
<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Detalle de Pedido | SmartMenu QR</title>

<style>

:root {
    --fondo: #101113;
    --tarjeta: #1e2024;
    --borde: #303238;
    --texto: #f5f3ef;
    --secundario: #a1a1a6;
    --dorado: #c59d65;
    --verde: #78ba92;
    --rojo: #d77d7d;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--fondo);
    color: var(--texto);
    font-family: 'Segoe UI', Arial, sans-serif;
}

.contenedor {
    max-width: 850px;
    margin: 0 auto;
    padding: 35px 20px;
}

a {
    color: inherit;
    text-decoration: none;
}

.volver {
    display: inline-block;
    color: var(--dorado);
    margin-bottom: 25px;
}

.encabezado {
    margin-bottom: 25px;
}

.encabezado h1 {
    font-size: 30px;
    margin: 0 0 10px;
}

.encabezado p {
    color: var(--secundario);
}

.tarjeta {
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 18px;
    padding: 25px;
    margin-bottom: 20px;
}

.mensaje {
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 20px;
    background: #26332e;
    color: var(--verde);
    border: 1px solid #365343;
}

.mensaje-error {
    background: #392326;
    color: var(--rojo);
    border: 1px solid #754348;
}

.pedido-resumen {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

.mesa {
    font-size: 24px;
    font-weight: bold;
}

.hora {
    color: var(--secundario);
    font-size: 14px;
}

.estado {
    display: inline-block;
    margin-top: 18px;
    padding: 9px 15px;
    border-radius: 25px;
    font-size: 13px;
    font-weight: 700;
}

.estado-pendiente {
    background: #39301e;
    color: #e8bd67;
}

.estado-preparando {
    background: #3b291d;
    color: #e9a16c;
}

.estado-listo {
    background: #203328;
    color: var(--verde);
}

.estado-entregado {
    background: #26332e;
    color: #9ed3b0;
}

.estado-cancelado {
    background: #392326;
    color: var(--rojo);
}

/* ACTUALIZAR ESTADO */

.actualizar-titulo {
    font-size: 19px;
    margin: 0 0 18px;
}

.formulario-estado {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.formulario-estado select {
    flex: 1;
    min-width: 180px;
    padding: 13px;
    border: 1px solid var(--borde);
    border-radius: 10px;
    background: #292b30;
    color: var(--texto);
    font-size: 15px;
}

.boton {
    padding: 13px 20px;
    border: none;
    border-radius: 10px;
    background: var(--dorado);
    color: #111;
    font-weight: 700;
    cursor: pointer;
}

.boton:hover {
    background: #dbb782;
}

/* PRODUCTOS */

.producto {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 18px 0;
    border-bottom: 1px solid var(--borde);
}

.producto:last-child {
    border-bottom: none;
}

.producto-info {
    flex: 1;
    min-width: 0;
}

.producto-nombre {
    font-weight: 600;
}

.producto-cantidad {
    color: var(--secundario);
    font-size: 13px;
    margin-top: 5px;
}

.producto-subtotal {
    font-weight: 700;
    white-space: nowrap;
}

.producto-cancelado .producto-nombre,
.producto-cancelado .producto-subtotal {
    color: var(--secundario);
    text-decoration: line-through;
}

.estado-producto {
    display: inline-block;
    font-size: 12px;
    margin-top: 8px;
    color: var(--verde);
}

.estado-producto.cancelado {
    color: var(--rojo);
}

.formulario-cancelar {
    margin-top: 12px;
}

.boton-cancelar {
    padding: 9px 12px;
    border: 1px solid #754348;
    border-radius: 8px;
    background: #392326;
    color: #f1aaaa;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}

.boton-cancelar:hover {
    background: #503035;
}

.total {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding-top: 20px;
    margin-top: 15px;
    border-top: 1px solid var(--borde);
    font-size: 20px;
}

.total strong {
    color: var(--dorado);
}

.instrucciones {
    color: var(--secundario);
    line-height: 1.6;
}

a:focus-visible,
button:focus-visible,
select:focus-visible {
    outline: 2px solid var(--dorado);
    outline-offset: 3px;
}

@media (max-width: 600px) {

    .contenedor {
        padding: 20px 15px;
    }

    .encabezado h1 {
        font-size: 25px;
    }

    .tarjeta {
        padding: 20px;
    }

    .formulario-estado {
        flex-direction: column;
    }

    .formulario-estado select,
    .formulario-estado button {
        width: 100%;
    }

    .producto {
        align-items: flex-start;
    }

}

</style>

</head>

<body>

<div class="contenedor">

<a class="volver" href="index.php">
    ← Volver a pedidos
</a>

<header class="encabezado">

    <h1>Detalle del pedido</h1>

    <p>
        Información y seguimiento del pedido.
    </p>

</header>

<?php if ($mensajePedido): ?>

    <?php $esError = str_starts_with($mensajePedido, 'No se pudo') || str_starts_with($mensajePedido, 'La solicitud'); ?>

    <div class="mensaje <?= $esError ? 'mensaje-error' : ''; ?>" role="status">
        <?= escapar($mensajePedido); ?>
    </div>

<?php endif; ?>

<!-- RESUMEN -->

<section class="tarjeta">

    <div class="pedido-resumen">

        <div class="mesa">
            🪑 Mesa <?= escapar($pedido['numero_mesa']); ?>
        </div>

        <div class="hora">
            <?= escapar($hora); ?>
        </div>

    </div>

    <span class="estado estado-<?= escapar($estadoActual); ?>">
        <?= escapar($estados[$estadoActual] ?? $estadoActual); ?>
    </span>

</section>

<!-- ACTUALIZAR ESTADO -->

<?php if ($estadoActual !== 'cancelado'): ?>

<section class="tarjeta">

    <h2 class="actualizar-titulo">
        Actualizar estado
    </h2>

    <form
        class="formulario-estado"
        method="POST"
        action="cambiar_estado.php"
    >

        <input
            type="hidden"
            name="id"
            value="<?= (int) $pedido['id_pedido']; ?>"
        >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapar($_SESSION['csrf_pedidos']); ?>"
        >

        <select name="estado" required>

            <?php foreach ($estados as $valor => $etiqueta): ?>

                <?php if ($valor === 'cancelado') continue; ?>

                <option
                    value="<?= escapar($valor); ?>"
                    <?= $estadoActual === $valor ? 'selected' : ''; ?>
                >
                    <?= escapar($etiqueta); ?>
                </option>

            <?php endforeach; ?>

        </select>

        <button class="boton" type="submit">
            Guardar estado
        </button>

    </form>

</section>

<?php endif; ?>

<!-- PRODUCTOS -->

<section class="tarjeta">

    <h2>Productos del pedido</h2>

    <?php if (empty($detalles)): ?>

        <p>No hay productos registrados.</p>

    <?php else: ?>

        <?php foreach ($detalles as $detalle): ?>

            <?php
                $cancelado = $detalle['estado'] === 'cancelado';

                $subtotal = (float) $detalle['cantidad']
                    * (float) $detalle['precio_unitario'];
            ?>

            <div class="producto <?= $cancelado ? 'producto-cancelado' : ''; ?>">

                <div class="producto-info">

                    <div class="producto-nombre">
                        <?= escapar($detalle['nombre_producto']); ?>
                    </div>

                    <div class="producto-cantidad">
                        Cantidad: <?= (int) $detalle['cantidad']; ?>
                    </div>

                    <?php if ($cancelado): ?>

                        <span class="estado-producto cancelado">
                            Producto cancelado
                        </span>

                    <?php else: ?>

                        <span class="estado-producto">
                            Producto activo
                        </span>

                        <form
                            class="formulario-cancelar"
                            method="POST"
                            action="cancelar_detalle.php"
                            onsubmit="return confirm('¿Seguro que deseas cancelar este producto del pedido?');"
                        >

                            <input
                                type="hidden"
                                name="id_detalle"
                                value="<?= (int) $detalle['id_detalle']; ?>"
                            >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= escapar($_SESSION['csrf_pedidos']); ?>"
                            >

                            <button
                                class="boton-cancelar"
                                type="submit"
                            >
                                Cancelar producto
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

                <div class="producto-subtotal">
                    $<?= number_format($subtotal, 2); ?>
                </div>

            </div>

        <?php endforeach; ?>

        <div class="total">
            <span>Total</span>
            <strong>$<?= number_format((float) $pedido['total'], 2); ?></strong>
        </div>

    <?php endif; ?>

</section>

<?php if (!empty($pedido['instrucciones'])): ?>

    <section class="tarjeta">

        <h2>Indicaciones del cliente</h2>

        <p class="instrucciones">
            <?= nl2br(escapar($pedido['instrucciones'])); ?>
        </p>

    </section>

<?php endif; ?>

</div>

</body>

</html>