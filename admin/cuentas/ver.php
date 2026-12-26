<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

/* =====================================================
   FUNCIONES
===================================================== */

function escapar($valor) {
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function dinero($valor) {
    return '$' . number_format((float) $valor, 2);
}

/* =====================================================
   CONFIGURACIÓN
===================================================== */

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

/* =====================================================
   TOKEN CSRF
===================================================== */

if (
    !isset($_SESSION['csrf_masivas']) ||
    !is_string($_SESSION['csrf_masivas']) ||
    $_SESSION['csrf_masivas'] === ''
) {
    $_SESSION['csrf_masivas'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_masivas'];

/* =====================================================
   CONSULTAR CUENTA
===================================================== */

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

$stmt->execute([
    $idCuenta,
    $idRestaurante
]);

$cuenta = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$cuenta) {
    http_response_code(404);
    die('Cuenta no encontrada.');
}

/* =====================================================
   CONSULTAR PEDIDOS
===================================================== */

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

/* =====================================================
   CONSULTAR PRODUCTOS CONSUMIDOS
===================================================== */

$stmt = $pdo->prepare("
    SELECT
        d.id_detalle,
        d.nombre_producto,
        d.cantidad,
        d.precio_unitario,
        d.estado,
        p.codigo_pedido
    FROM detalle_pedido d
    INNER JOIN pedidos p
        ON d.id_pedido = p.id_pedido
    WHERE p.id_cuenta = ?
    ORDER BY d.id_detalle DESC
");

$stmt->execute([$idCuenta]);

$detalles = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   CONSULTAR HISTORIAL DE PAGOS
===================================================== */

$stmt = $pdo->prepare("
    SELECT
        p.id_pago,
        p.metodo,
        p.estado,
        p.fecha_pago,
        p.monto AS monto_pago,
        a.monto_aplicado
    FROM aplicaciones_pago a
    INNER JOIN pagos p
        ON a.id_pago = p.id_pago
    WHERE a.id_cuenta = ?
    AND p.id_cuenta = ?
    ORDER BY p.fecha_pago DESC, p.id_pago DESC
");

$stmt->execute([
    $idCuenta,
    $idCuenta
]);

$pagos = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   CALCULAR SALDOS
===================================================== */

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

$saldoPendienteCentavos = max(
    0,
    $totalCuentaCentavos - $totalPagadoCentavos
);

$totalPagado = $totalPagadoCentavos / 100;
$saldoPendiente = $saldoPendienteCentavos / 100;

$cuentaCerrada = $cuenta['estado'] === 'cerrada';

$puedeCerrar = !$cuentaCerrada &&
    $saldoPendienteCentavos === 0;

/* =====================================================
   ESTADOS
===================================================== */

$etiquetasEstado = [
    'abierta' => 'Abierta',
    'pendiente_pago' => 'Pendiente de pago',
    'cerrada' => 'Cerrada'
];

$estadoTexto = $etiquetasEstado[$cuenta['estado']]
    ?? $cuenta['estado'];

/* =====================================================
   MENSAJES
===================================================== */

$mensaje = $_SESSION['mensaje_masivo'] ?? '';

unset($_SESSION['mensaje_masivo']);

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Detalle de Cuenta | SmartMenu QR</title>

<link rel="stylesheet"
      href="/smartmenu_qr/assets/css/style.css">

<style>

/* CONTENEDOR */

.cuenta-encabezado {
    margin-bottom: 25px;
}

.cuenta-encabezado h1 {
    margin-bottom: 10px;
}

.cuenta-subtitulo {
    color: #6c757d;
}

/* RESUMEN */

.resumen-cuenta {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin: 25px 0;
}

.resumen-item {
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 14px;
    padding: 24px;
    text-align: center;
}

.resumen-item span {
    display: block;
    color: #6c757d;
    font-size: 14px;
    margin-bottom: 12px;
}

.resumen-item strong {
    font-size: 28px;
    color: #2c3e50;
}

.resumen-item.pagado strong {
    color: #198754;
}

.resumen-item.pendiente strong {
    color: #dc3545;
}

/* INFORMACIÓN */

.info-cuenta {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.info-cuenta p {
    margin: 10px 0;
}

/* ESTADOS */

.estado-cuenta {
    display: inline-block;
    padding: 8px 15px;
    border-radius: 25px;
    font-size: 13px;
    font-weight: bold;
}

.estado-abierta {
    background: #d1e7dd;
    color: #0f5132;
}

.estado-pendiente_pago {
    background: #fff3cd;
    color: #856404;
}

.estado-cerrada {
    background: #e2e3e5;
    color: #41464b;
}

/* TABLAS */

.tabla-responsive {
    overflow-x: auto;
}

.tabla-responsive table {
    width: 100%;
    border-collapse: collapse;
}

.tabla-responsive th,
.tabla-responsive td {
    padding: 13px;
    text-align: left;
    vertical-align: middle;
}

/* FORMULARIO */

.formulario-pago {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
    margin-top: 20px;
}

.campo {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.campo label {
    font-weight: 600;
}

.campo input,
.campo select {
    padding: 13px;
    border: 1px solid #d1d5db;
    border-radius: 9px;
    font-size: 15px;
}

.formulario-acciones {
    grid-column: 1 / -1;
}

/* BOTONES */

.boton-pago,
.boton-cerrar {
    background: #198754;
    color: white;
    border: none;
    border-radius: 8px;
    padding: 13px 22px;
    cursor: pointer;
    font-weight: 600;
}

.boton-pago:hover,
.boton-cerrar:hover {
    background: #157347;
}

/* MENSAJES */

.mensaje,
.aviso-exito {
    padding: 16px;
    background: #d1e7dd;
    color: #0f5132;
    border-radius: 9px;
    margin: 20px 0;
}

.aviso {
    padding: 16px;
    background: #fff3cd;
    color: #856404;
    border-radius: 9px;
    margin: 20px 0;
}

/* CELULARES */

@media(max-width: 800px) {

    .resumen-cuenta {
        grid-template-columns: 1fr;
    }

    .info-cuenta {
        grid-template-columns: 1fr;
    }

    .formulario-pago {
        grid-template-columns: 1fr;
    }

}

</style>

</head>

<body>

<div class="container">

<!-- ENCABEZADO -->

<div class="cuenta-encabezado">

    <h1>💰 Detalle de Cuenta</h1>

    <p class="cuenta-subtitulo">
        <?= escapar($cuenta['restaurante']); ?>
    </p>

    <p>
        <a href="index.php">
            ← Volver a Cuentas
        </a>
    </p>

</div>

<!-- MENSAJE -->

<?php if ($mensaje): ?>

    <div class="mensaje" role="status">
        <?= escapar($mensaje); ?>
    </div>

<?php endif; ?>

<!-- INFORMACIÓN GENERAL -->

<div class="card">

    <h2>
        🪑 Mesa <?= escapar($cuenta['numero_mesa']); ?>
    </h2>

    <div class="info-cuenta">

        <div>

            <p>
                <strong>Número de cuenta:</strong>
                #<?= (int) $cuenta['id_cuenta']; ?>
            </p>

            <p>
                <strong>Modo:</strong>
                <?= ucfirst(escapar($cuenta['modo_cuenta'])); ?>
            </p>

        </div>

        <div>

            <p>
                <strong>Estado:</strong>

                <span class="estado-cuenta estado-<?= escapar($cuenta['estado']); ?>">
                    <?= escapar($estadoTexto); ?>
                </span>
            </p>

            <p>
                <strong>Apertura:</strong>
                <?= escapar($cuenta['fecha_apertura']); ?>
            </p>

            <?php if ($cuenta['fecha_cierre']): ?>

                <p>
                    <strong>Cierre:</strong>
                    <?= escapar($cuenta['fecha_cierre']); ?>
                </p>

            <?php endif; ?>

        </div>

    </div>

</div>

<!-- RESUMEN FINANCIERO -->

<div class="resumen-cuenta">

    <div class="resumen-item">

        <span>Total consumido</span>

        <strong>
            <?= dinero($cuenta['total']); ?>
        </strong>

    </div>

    <div class="resumen-item pagado">

        <span>Total pagado</span>

        <strong>
            <?= dinero($totalPagado); ?>
        </strong>

    </div>

    <div class="resumen-item pendiente">

        <span>Saldo pendiente</span>

        <strong>
            <?= dinero($saldoPendiente); ?>
        </strong>

    </div>

</div>

<!-- PEDIDOS -->

<div class="card">

    <h2>📋 Pedidos de la cuenta</h2>

    <div class="tabla-responsive">

        <table>

            <thead>
                <tr>
                    <th>Código</th>
                    <th>Estado</th>
                    <th>Total</th>
                    <th>Fecha</th>
                    <th>Acciones</th>
                </tr>
            </thead>

            <tbody>

            <?php if (empty($pedidos)): ?>

                <tr>
                    <td colspan="5">
                        No hay pedidos registrados.
                    </td>
                </tr>

            <?php else: ?>

                <?php foreach ($pedidos as $pedido): ?>

                    <tr>

                        <td>
                            <?= escapar($pedido['codigo_pedido']); ?>
                        </td>

                        <td>
                            <?= ucfirst(escapar($pedido['estado'])); ?>
                        </td>

                        <td>
                            <?= dinero($pedido['total']); ?>
                        </td>

                        <td>
                            <?= escapar($pedido['fecha_pedido']); ?>
                        </td>

                        <td>

                            <a
                                class="btn"
                                href="../pedidos/ver.php?id=<?= (int) $pedido['id_pedido']; ?>"
                            >
                                Ver pedido
                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<!-- PRODUCTOS CONSUMIDOS -->

<div class="card">

    <h2>☕ Productos consumidos</h2>

    <div class="tabla-responsive">

        <table>

            <thead>
                <tr>
                    <th>Pedido</th>
                    <th>Producto</th>
                    <th>Cantidad</th>
                    <th>Precio</th>
                    <th>Subtotal</th>
                    <th>Estado</th>
                </tr>
            </thead>

            <tbody>

            <?php if (empty($detalles)): ?>

                <tr>
                    <td colspan="6">
                        No hay productos registrados.
                    </td>
                </tr>

            <?php else: ?>

                <?php foreach ($detalles as $detalle): ?>

                    <tr>

                        <td>
                            <?= escapar($detalle['codigo_pedido']); ?>
                        </td>

                        <td>
                            <?= escapar($detalle['nombre_producto']); ?>
                        </td>

                        <td>
                            <?= (int) $detalle['cantidad']; ?>
                        </td>

                        <td>
                            <?= dinero($detalle['precio_unitario']); ?>
                        </td>

                        <td>
                            <?= dinero(
                                $detalle['cantidad'] *
                                $detalle['precio_unitario']
                            ); ?>
                        </td>

                        <td>
                            <?= ucfirst(escapar($detalle['estado'])); ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<!-- HISTORIAL DE PAGOS -->

<div class="card">

    <h2>💳 Historial de pagos</h2>

    <div class="tabla-responsive">

        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Método</th>
                    <th>Monto aplicado</th>
                    <th>Estado</th>
                    <th>Fecha</th>
                </tr>
            </thead>

            <tbody>

            <?php if (empty($pagos)): ?>

                <tr>
                    <td colspan="5">
                        No hay pagos registrados.
                    </td>
                </tr>

            <?php else: ?>

                <?php foreach ($pagos as $pago): ?>

                    <tr>

                        <td>
                            #<?= (int) $pago['id_pago']; ?>
                        </td>

                        <td>
                            <?= ucfirst(escapar($pago['metodo'])); ?>
                        </td>

                        <td>
                            <?= dinero($pago['monto_aplicado']); ?>
                        </td>

                        <td>
                            <?= ucfirst(escapar($pago['estado'])); ?>
                        </td>

                        <td>
                            <?= escapar($pago['fecha_pago']); ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<!-- REGISTRAR PAGO -->

<?php if (!$cuentaCerrada && $saldoPendienteCentavos > 0): ?>

<div class="card">

    <h2>💵 Registrar pago</h2>

    <p>
        Saldo pendiente:
        <strong><?= dinero($saldoPendiente); ?></strong>
    </p>

    <form
        method="POST"
        action="registrar_pago.php"
        class="formulario-pago"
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

            <label for="monto">
                Monto recibido
            </label>

            <input
                type="number"
                id="monto"
                name="monto"
                step="0.01"
                min="0.01"
                max="<?= number_format($saldoPendiente, 2, '.', ''); ?>"
                value="<?= number_format($saldoPendiente, 2, '.', ''); ?>"
                required
            >

        </div>

        <div class="campo">

            <label for="metodo">
                Método de pago
            </label>

            <select
                name="metodo"
                id="metodo"
                required
            >

                <option value="efectivo">
                    Efectivo
                </option>

                <option value="tarjeta">
                    Tarjeta
                </option>

                <option value="transferencia">
                    Transferencia
                </option>

                <option value="otro">
                    Otro
                </option>

            </select>

        </div>

        <div class="formulario-acciones">

            <button
                type="submit"
                class="boton-pago"
                onclick="return confirm('¿Confirmas que este pago ya fue recibido?');"
            >
                Registrar pago
            </button>

        </div>

    </form>

</div>

<?php endif; ?>

<!-- CERRAR CUENTA -->

<div class="card">

    <h2>✅ Cierre de cuenta</h2>

    <?php if ($cuentaCerrada): ?>

        <div class="aviso-exito">
            Esta cuenta ya está cerrada.
        </div>

    <?php elseif ($puedeCerrar): ?>

        <div class="aviso-exito">
            La cuenta está completamente pagada
            y puede cerrarse.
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

            <button
                type="submit"
                class="boton-cerrar"
            >
                Cerrar cuenta
            </button>

        </form>

    <?php else: ?>

        <div class="aviso">

            Esta cuenta todavía tiene un saldo pendiente
            de <?= dinero($saldoPendiente); ?>.

            Registra el pago correspondiente
            antes de cerrarla.

        </div>

    <?php endif; ?>

</div>

</div>

</body>

</html>