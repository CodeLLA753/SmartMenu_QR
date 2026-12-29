<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

function escapar($valor): string
{
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function dinero($valor): string
{
    return '$' . number_format((float) $valor, 2);
}

function fechaCorta($fecha): string
{
    if (empty($fecha)) {
        return 'Sin fecha';
    }

    $timestamp = strtotime((string) $fecha);

    return $timestamp !== false
        ? date('d/m/Y H:i', $timestamp)
        : (string) $fecha;
}

/* CONFIGURACIÓN */

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

$idCuenta = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$idCuenta || $idCuenta <= 0) {
    header('Location: index.php');
    exit;
}

/* TOKEN CSRF */

if (
    !isset($_SESSION['csrf_masivas']) ||
    !is_string($_SESSION['csrf_masivas']) ||
    $_SESSION['csrf_masivas'] === ''
) {
    $_SESSION['csrf_masivas'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_masivas'];

/* CONSULTAR CUENTA */

$stmt = $pdo->prepare("
    SELECT
        c.id_cuenta,
        c.id_mesa,
        c.modo_cuenta,
        c.estado,
        c.total,
        c.fecha_apertura,
        c.fecha_cierre,
        m.numero_mesa,
        r.nombre AS restaurante
    FROM cuentas c
    INNER JOIN mesas m
        ON c.id_mesa = m.id_mesa
    INNER JOIN restaurantes r
        ON m.id_restaurante = r.id_restaurante
    WHERE c.id_cuenta = ?
      AND m.id_restaurante = ?
    LIMIT 1
");

$stmt->execute([$idCuenta, $idRestaurante]);

$cuenta = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$cuenta) {
    http_response_code(404);
    exit('Cuenta no encontrada.');
}

/* CONSULTAR PEDIDOS */

$stmt = $pdo->prepare("
    SELECT
        id_pedido,
        codigo_pedido,
        estado,
        total,
        fecha_pedido
    FROM pedidos
    WHERE id_cuenta = ?
    ORDER BY fecha_pedido DESC, id_pedido DESC
");

$stmt->execute([$idCuenta]);

$pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* CONSULTAR PRODUCTOS DE LOS PEDIDOS */

$stmt = $pdo->prepare("
    SELECT
        d.id_detalle,
        d.id_pedido,
        d.nombre_producto,
        d.cantidad,
        d.precio_unitario,
        d.estado
    FROM detalle_pedido d
    INNER JOIN pedidos p
        ON d.id_pedido = p.id_pedido
    WHERE p.id_cuenta = ?
    ORDER BY d.id_detalle ASC
");

$stmt->execute([$idCuenta]);

$detalles = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* AGRUPAR PRODUCTOS POR PEDIDO */

$productosPorPedido = [];

foreach ($detalles as $detalle) {
    $idPedidoDetalle = (int) $detalle['id_pedido'];

    if (!isset($productosPorPedido[$idPedidoDetalle])) {
        $productosPorPedido[$idPedidoDetalle] = [];
    }

    $productosPorPedido[$idPedidoDetalle][] = $detalle;
}

/* CONSULTAR PAGOS */

$stmt = $pdo->prepare("
    SELECT
        p.id_pago,
        p.metodo,
        p.estado,
        p.fecha_pago,
        a.monto_aplicado
    FROM aplicaciones_pago a
    INNER JOIN pagos p
        ON a.id_pago = p.id_pago
    WHERE a.id_cuenta = ?
      AND p.id_cuenta = ?
    ORDER BY p.fecha_pago DESC, p.id_pago DESC
");

$stmt->execute([$idCuenta, $idCuenta]);

$pagos = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* CALCULAR SALDO */

$totalPagadoCentavos = 0;

foreach ($pagos as $pago) {
    if ($pago['estado'] === 'completado') {
        $totalPagadoCentavos += (int) round(
            (float) $pago['monto_aplicado'] * 100
        );
    }
}

$totalCuentaCentavos = (int) round(
    (float) $cuenta['total'] * 100
);

$saldoCentavos = max(
    0,
    $totalCuentaCentavos - $totalPagadoCentavos
);

$totalPagado = $totalPagadoCentavos / 100;
$saldoPendiente = $saldoCentavos / 100;

$cuentaCerrada = $cuenta['estado'] === 'cerrada';

$puedeCerrar = !$cuentaCerrada && $saldoCentavos === 0;

/* ETIQUETAS */

$etiquetasEstado = [
    'abierta' => 'Abierta',
    'pendiente_pago' => 'Pendiente de pago',
    'cerrada' => 'Cerrada'
];

$etiquetasPedido = [
    'pendiente' => 'Pendiente',
    'preparando' => 'Preparando',
    'listo' => 'Listo',
    'entregado' => 'Entregado',
    'cancelado' => 'Cancelado'
];

$estadoCuenta = $etiquetasEstado[$cuenta['estado']]
    ?? $cuenta['estado'];

/* MENSAJES */

$mensaje = $_SESSION['mensaje_masivo'] ?? '';

unset($_SESSION['mensaje_masivo']);

?>
<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Detalle de Cuenta | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/admin.css?v=13"
>

<style>

.detalle-contenedor {
    max-width: 1050px;
}

/* ENCABEZADO */

.detalle-encabezado {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.detalle-encabezado h1 {
    margin: 0;
    font-size: clamp(25px, 4vw, 34px);
}

.detalle-subtitulo {
    color: var(--secundario);
    margin: 8px 0 0;
    font-size: 13px;
}

.detalle-estado {
    display: inline-flex;
    padding: 8px 15px;
    border-radius: 25px;
    font-size: 12px;
    font-weight: 700;
}

.detalle-estado.abierta {
    background: #203328;
    color: #78ba92;
}

.detalle-estado.pendiente_pago {
    background: #39301e;
    color: #e8bd67;
}

.detalle-estado.cerrada {
    background: #28332d;
    color: #a3d5b4;
}

/* INFORMACIÓN GENERAL */

.detalle-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 25px;
    color: var(--secundario);
    font-size: 13px;
    margin-bottom: 25px;
}

.detalle-meta strong {
    color: var(--texto);
}

/* RESUMEN FINANCIERO */

.detalle-resumen {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 25px;
}

.detalle-resumen .resumen-item {
    padding: 22px;
    text-align: left;
    min-width: 0;
}

.detalle-resumen span {
    display: block;
    color: var(--secundario);
    font-size: 13px;
    margin-bottom: 9px;
}

.detalle-resumen strong {
    display: block;
    font-size: clamp(21px, 3vw, 29px);
    color: var(--texto);
    overflow-wrap: anywhere;
}

.detalle-resumen .pagado strong {
    color: var(--verde);
}

.detalle-resumen .pendiente {
    border-color: var(--dorado);
}

.detalle-resumen .pendiente strong {
    color: var(--dorado);
}

/* TÍTULOS */

.detalle-seccion-titulo {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.detalle-seccion-titulo h2 {
    margin: 0;
    font-size: 20px;
}

.detalle-contador {
    background: #30291f;
    color: var(--dorado);
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
}

/* PEDIDOS AGRUPADOS */

.lista-pedidos {
    display: grid;
    gap: 12px;
}

.pedido-item {
    background: #25272b;
    border: 1px solid var(--borde);
    border-radius: 13px;
    overflow: hidden;
}

.pedido-item summary {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 17px 19px;
    cursor: pointer;
    list-style: none;
}

.pedido-item summary::-webkit-details-marker {
    display: none;
}

.pedido-item summary:hover {
    background: #2c2f34;
}

.pedido-item summary:focus-visible {
    outline: 2px solid var(--dorado);
    outline-offset: -3px;
}

.pedido-item[open] summary {
    border-bottom: 1px solid var(--borde);
}

.pedido-info {
    min-width: 0;
}

.pedido-nombre {
    font-size: 15px;
    font-weight: 700;
    color: var(--texto);
}

.pedido-meta {
    color: var(--secundario);
    font-size: 12px;
    margin-top: 6px;
}

.pedido-resumen-derecha {
    display: flex;
    align-items: center;
    gap: 13px;
    flex-wrap: wrap;
}

.pedido-importe {
    color: var(--dorado);
    font-weight: 700;
    white-space: nowrap;
}

.pedido-estado {
    display: inline-flex;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.pedido-estado.pendiente {
    background: #39301e;
    color: #e8bd67;
}

.pedido-estado.preparando {
    background: #3b291d;
    color: #e9a16c;
}

.pedido-estado.listo,
.pedido-estado.entregado {
    background: #203328;
    color: #78ba92;
}

.pedido-estado.cancelado {
    background: #392326;
    color: #d77d7d;
}

.pedido-contenido {
    padding: 17px 19px;
}

.pedido-producto {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 10px 0;
    border-bottom: 1px solid var(--borde);
}

.pedido-producto:last-of-type {
    border-bottom: none;
}

.producto-nombre {
    font-size: 14px;
    color: var(--texto);
}

.producto-cantidad {
    color: var(--secundario);
    font-size: 12px;
    margin-top: 5px;
}

.producto-precio {
    color: var(--texto);
    font-weight: 700;
    white-space: nowrap;
}

.pedido-acciones {
    display: flex;
    justify-content: flex-end;
    margin-top: 15px;
}

/* HISTORIAL DE PAGOS */

.historial-desplegable {
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 14px;
    margin-bottom: 22px;
    overflow: hidden;
}

.historial-desplegable summary {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 20px 24px;
    cursor: pointer;
    font-weight: 700;
    list-style: none;
}

.historial-desplegable summary::-webkit-details-marker {
    display: none;
}

.historial-desplegable summary::after {
    content: '+';
    color: var(--dorado);
    font-size: 22px;
    font-weight: 400;
}

.historial-desplegable[open] summary::after {
    content: '−';
}

.historial-desplegable[open] summary {
    border-bottom: 1px solid var(--borde);
}

.historial-contenido {
    padding: 20px 24px;
}

.pagos-lista {
    display: grid;
    gap: 10px;
}

.pago-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 15px;
    background: #25272b;
    border: 1px solid var(--borde);
    border-radius: 11px;
}

.pago-metodo {
    color: var(--texto);
    font-size: 14px;
    font-weight: 700;
}

.pago-meta {
    color: var(--secundario);
    font-size: 12px;
    margin-top: 5px;
}

.pago-importe {
    color: var(--verde);
    font-weight: 700;
    white-space: nowrap;
}

/* REGISTRAR PAGO */

.registrar-pago {
    border-color: #725a3d;
}

.pago-descripcion {
    color: var(--secundario);
    font-size: 13px;
}

.pago-formulario {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
    margin-top: 22px;
}

.pago-formulario .campo {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.pago-formulario input,
.pago-formulario select {
    width: 100%;
}

.acciones-pago {
    grid-column: 1 / -1;
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.acciones-pago .btn {
    min-height: 46px;
}

/* CIERRE */

.cierre-aviso {
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 18px;
    font-size: 13px;
}

.cierre-aviso.exito {
    background: #203328;
    border: 1px solid #38684e;
    color: #a7e4bd;
}

.cierre-aviso.pendiente {
    background: #39301e;
    border: 1px solid #65502c;
    color: #e8bd67;
}

/* RESPONSIVE */

@media (max-width: 750px) {
    .detalle-resumen {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .detalle-resumen .resumen-item {
        padding: 18px;
    }

    .pago-formulario {
        grid-template-columns: 1fr;
    }

    .pedido-item summary {
        align-items: flex-start;
        flex-direction: column;
    }

    .pedido-resumen-derecha {
        width: 100%;
        justify-content: space-between;
    }
}

@media (max-width: 450px) {
    .pedido-item summary,
    .pedido-contenido {
        padding: 15px;
    }

    .pago-item {
        align-items: flex-start;
    }

    .acciones-pago .btn {
        width: 100%;
    }
}

</style>

</head>

<body>

<div class="container detalle-contenedor">

    <a class="volver" href="index.php">
        ← Volver a Cuentas
    </a>

    <!-- ENCABEZADO -->

    <header class="detalle-encabezado">

        <div>
            <h1>
                Mesa <?= escapar($cuenta['numero_mesa']); ?>
            </h1>

            <p class="detalle-subtitulo">
                Cuenta #<?= (int) $cuenta['id_cuenta']; ?>
                · <?= escapar($cuenta['restaurante']); ?>
            </p>
        </div>

        <span class="detalle-estado <?= escapar($cuenta['estado']); ?>">
            <?= escapar($estadoCuenta); ?>
        </span>

    </header>

    <!-- INFORMACIÓN GENERAL -->

    <div class="detalle-meta">

        <span>
            <strong>Apertura:</strong>
            <?= escapar(fechaCorta($cuenta['fecha_apertura'])); ?>
        </span>

        <span>
            <strong>Modo:</strong>
            <?= escapar(ucfirst($cuenta['modo_cuenta'])); ?>
        </span>

        <?php if (!empty($cuenta['fecha_cierre'])): ?>
            <span>
                <strong>Cierre:</strong>
                <?= escapar(fechaCorta($cuenta['fecha_cierre'])); ?>
            </span>
        <?php endif; ?>

    </div>

    <!-- RESUMEN FINANCIERO -->

    <section class="detalle-resumen">

        <div class="resumen-item">
            <span>Consumo total</span>
            <strong><?= dinero($cuenta['total']); ?></strong>
        </div>

        <div class="resumen-item pagado">
            <span>Total pagado</span>
            <strong><?= dinero($totalPagado); ?></strong>
        </div>

        <div class="resumen-item pendiente">
            <span>Saldo pendiente</span>
            <strong><?= dinero($saldoPendiente); ?></strong>
        </div>

    </section>

    <!-- MENSAJES -->

    <?php if ($mensaje): ?>
        <div class="mensaje mensaje-exito" role="status">
            <?= escapar($mensaje); ?>
        </div>
    <?php endif; ?>

    <!-- PEDIDOS AGRUPADOS -->

    <section class="card">

        <div class="detalle-seccion-titulo">
            <h2>Pedidos de la cuenta</h2>

            <span class="detalle-contador">
                <?= count($pedidos); ?> pedidos
            </span>
        </div>

        <?php if (empty($pedidos)): ?>

            <div class="estado-vacio">
                <h3>Sin pedidos</h3>
                <p>Esta cuenta todavía no tiene pedidos.</p>
            </div>

        <?php else: ?>

            <div class="lista-pedidos">

                <?php foreach ($pedidos as $pedido): ?>

                    <?php
                    $idPedido = (int) $pedido['id_pedido'];
                    $productosPedido = $productosPorPedido[$idPedido] ?? [];
                    $estadoPedido = $pedido['estado'];
                    ?>

                    <details class="pedido-item">

                        <summary>

                            <div class="pedido-info">

                                <div class="pedido-nombre">
                                    Pedido #<?= $idPedido; ?>
                                </div>

                                <div class="pedido-meta">
                                    <?= escapar(fechaCorta($pedido['fecha_pedido'])); ?>
                                    · <?= count($productosPedido); ?> productos
                                </div>

                            </div>

                            <div class="pedido-resumen-derecha">

                                <span class="pedido-estado <?= escapar($estadoPedido); ?>">
                                    <?= escapar(
                                        $etiquetasPedido[$estadoPedido]
                                        ?? $estadoPedido
                                    ); ?>
                                </span>

                                <strong class="pedido-importe">
                                    <?= dinero($pedido['total']); ?>
                                </strong>

                            </div>

                        </summary>

                        <div class="pedido-contenido">

                            <?php if (empty($productosPedido)): ?>

                                <p class="detalle-vacio">
                                    No hay productos registrados.
                                </p>

                            <?php else: ?>

                                <?php foreach ($productosPedido as $producto): ?>

                                    <div class="pedido-producto">

                                        <div>
                                            <div class="producto-nombre">
                                                <?= escapar($producto['nombre_producto']); ?>
                                            </div>

                                            <div class="producto-cantidad">
                                                Cantidad:
                                                <?= (int) $producto['cantidad']; ?>
                                                · <?= escapar($producto['estado']); ?>
                                            </div>
                                        </div>

                                        <span class="producto-precio">
                                            <?= dinero(
                                                $producto['cantidad'] *
                                                $producto['precio_unitario']
                                            ); ?>
                                        </span>

                                    </div>

                                <?php endforeach; ?>

                            <?php endif; ?>

                            <div class="pedido-acciones">

                                <a
                                    class="btn btn-secundario btn-pequeno"
                                    href="../pedidos/ver.php?id=<?= $idPedido; ?>"
                                >
                                    Ver pedido completo
                                </a>

                            </div>

                        </div>

                    </details>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

    <!-- REGISTRAR PAGO -->

    <?php if (!$cuentaCerrada && $saldoCentavos > 0): ?>

        <section class="card registrar-pago">

            <div class="detalle-seccion-titulo">
                <h2>Registrar pago</h2>

                <span class="detalle-contador">
                    Pendiente: <?= dinero($saldoPendiente); ?>
                </span>
            </div>

            <p class="pago-descripcion">
                Registra únicamente pagos que ya hayas recibido.
            </p>

            <form
                method="POST"
                action="registrar_pago.php"
                class="pago-formulario"
                onsubmit="return confirm('¿Confirmas que ya recibiste este pago?');"
            >

                <input
                    type="hidden"
                    name="id_cuenta"
                    value="<?= (int) $idCuenta; ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapar($csrfToken); ?>"
                >

                <div class="campo">

                    <label for="monto">Importe recibido</label>

                    <input
                        type="number"
                        id="monto"
                        name="monto"
                        min="0.01"
                        step="0.01"
                        max="<?= number_format($saldoPendiente, 2, '.', ''); ?>"
                        placeholder="0.00"
                        required
                    >

                </div>

                <div class="campo">

                    <label for="metodo">Método de pago</label>

                    <select name="metodo" id="metodo" required>
                        <option value="efectivo">Efectivo</option>
                        <option value="tarjeta">Tarjeta</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="otro">Otro</option>
                    </select>

                </div>

                <div class="acciones-pago">

                    <button
                        type="button"
                        class="btn btn-secundario"
                        id="pagarCompleto"
                        data-saldo="<?= number_format(
                            $saldoPendiente,
                            2,
                            '.',
                            ''
                        ); ?>"
                    >
                        Pagar saldo completo
                    </button>

                    <button class="btn btn-verde" type="submit">
                        Registrar pago
                    </button>

                </div>

            </form>

        </section>

    <?php endif; ?>

    <!-- HISTORIAL DE PAGOS -->

    <details class="historial-desplegable">

        <summary>
            Historial de pagos (<?= count($pagos); ?>)
        </summary>

        <div class="historial-contenido">

            <?php if (empty($pagos)): ?>

                <p class="detalle-vacio">
                    No hay pagos registrados.
                </p>

            <?php else: ?>

                <div class="pagos-lista">

                    <?php foreach ($pagos as $pago): ?>

                        <div class="pago-item">

                            <div>
                                <div class="pago-metodo">
                                    <?= escapar(ucfirst($pago['metodo'])); ?>
                                </div>

                                <div class="pago-meta">
                                    <?= escapar(fechaCorta($pago['fecha_pago'])); ?>
                                    · <?= escapar($pago['estado']); ?>
                                </div>
                            </div>

                            <strong class="pago-importe">
                                <?= dinero($pago['monto_aplicado']); ?>
                            </strong>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </details>

    <!-- CIERRE DE CUENTA -->

    <section class="card">

        <div class="detalle-seccion-titulo">
            <h2>Cierre de cuenta</h2>
        </div>

        <?php if ($cuentaCerrada): ?>

            <div class="cierre-aviso exito">
                Esta cuenta ya está cerrada.
            </div>

        <?php elseif ($puedeCerrar): ?>

            <div class="cierre-aviso exito">
                La cuenta está completamente pagada y puede cerrarse.
            </div>

            <form
                method="POST"
                action="cerrar.php"
                onsubmit="return confirm('¿Cerrar definitivamente esta cuenta?');"
            >

                <input
                    type="hidden"
                    name="id_cuenta"
                    value="<?= (int) $idCuenta; ?>"
                >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapar($csrfToken); ?>"
                >

                <button class="btn btn-verde" type="submit">
                    Cerrar cuenta
                </button>

            </form>

        <?php else: ?>

            <div class="cierre-aviso pendiente">
                Esta cuenta todavía tiene un saldo pendiente de
                <strong><?= dinero($saldoPendiente); ?></strong>.
                Registra el pago correspondiente antes de cerrarla.
            </div>

        <?php endif; ?>

    </section>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const botonCompleto = document.getElementById('pagarCompleto');
    const campoMonto = document.getElementById('monto');

    if (botonCompleto && campoMonto) {

        botonCompleto.addEventListener('click', function () {

            const saldo = botonCompleto.dataset.saldo;

            if (!/^\d+(\.\d{1,2})?$/.test(saldo)) {
                return;
            }

            campoMonto.value = saldo;
            campoMonto.focus();

        });
    }

});
</script>

</body>
</html>