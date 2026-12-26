<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

/*
|--------------------------------------------------------------------------
| CONFIGURACIÓN
|--------------------------------------------------------------------------
*/

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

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

if (
    !isset($_SESSION['csrf_masivas']) ||
    !is_string($_SESSION['csrf_masivas']) ||
    $_SESSION['csrf_masivas'] === ''
) {
    $_SESSION['csrf_masivas'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_masivas'];

/*
|--------------------------------------------------------------------------
| FILTRAR CUENTAS
|--------------------------------------------------------------------------
*/

$estadosPermitidos = [
    'abierta',
    'pendiente_pago',
    'cerrada'
];

$filtro = $_GET['estado'] ?? '';

if (
    !is_string($filtro) ||
    !in_array($filtro, $estadosPermitidos, true)
) {
    $filtro = '';
}

/*
|--------------------------------------------------------------------------
| CONSULTAR CUENTAS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        c.id_cuenta,
        c.id_mesa,
        c.modo_cuenta,
        c.estado,
        c.total,
        c.fecha_apertura,
        c.fecha_cierre,
        m.numero_mesa

    FROM cuentas c

    INNER JOIN mesas m
        ON c.id_mesa = m.id_mesa

    WHERE m.id_restaurante = ?
";

$parametros = [$idRestaurante];

if ($filtro !== '') {

    $sql .= " AND c.estado = ?";

    $parametros[] = $filtro;
}

$sql .= "
    ORDER BY
        CASE
            WHEN c.estado = 'abierta' THEN 0
            WHEN c.estado = 'pendiente_pago' THEN 1
            ELSE 2
        END,
        c.fecha_apertura DESC,
        c.id_cuenta DESC
";

$stmt = $pdo->prepare($sql);

$stmt->execute($parametros);

$cuentas = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| CONTADORES
|--------------------------------------------------------------------------
*/

$totalAbiertas = 0;
$totalPendientes = 0;
$totalCerradas = 0;
$totalDineroAbierto = 0;

foreach ($cuentas as $cuenta) {

    switch ($cuenta['estado']) {

        case 'abierta':

            $totalAbiertas++;

            $totalDineroAbierto += (float) $cuenta['total'];

            break;

        case 'pendiente_pago':

            $totalPendientes++;

            break;

        case 'cerrada':

            $totalCerradas++;

            break;
    }
}

/*
|--------------------------------------------------------------------------
| MENSAJES
|--------------------------------------------------------------------------
*/

$mensaje = $_SESSION['mensaje_masivo'] ?? '';

unset($_SESSION['mensaje_masivo']);

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Cuentas | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/style.css"
>

<style>

/* RESUMEN */

.resumen-cuentas {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin: 25px 0;
}

.resumen-item {
    background: white;
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 2px 8px rgba(0,0,0,.05);
}

.resumen-item h3 {
    margin: 0;
    font-size: 27px;
    color: #2c3e50;
}

.resumen-item p {
    margin-bottom: 0;
    color: #666;
    font-size: 14px;
}

/* FILTROS */

.filtros {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin: 20px 0;
}

.filtros select {
    padding: 11px;
    border: 1px solid #ddd;
    border-radius: 8px;
}

/* ACCIONES MASIVAS */

.herramientas {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin: 20px 0;
}

.herramientas button {
    border: none;
    padding: 12px 18px;
    border-radius: 8px;
    font-weight: 600;
    cursor: pointer;
}

.btn-pendiente {
    background: #d49a32;
    color: #111;
}

.herramientas button:hover {
    opacity: .85;
}

/* TABLA */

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
    vertical-align: middle;
}

.tabla-responsive input[type="checkbox"] {
    width: 18px;
    height: 18px;
    cursor: pointer;
}

/* ESTADOS */

.estado-abierta {
    color: #198754;
    font-weight: bold;
}

.estado-pendiente {
    color: #b7791f;
    font-weight: bold;
}

.estado-cerrada {
    color: #6c757d;
    font-weight: bold;
}

/* ACCIONES INDIVIDUALES */

.acciones-individuales {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
}

.acciones-individuales .btn {
    padding: 10px 14px;
    font-size: 13px;
}

.boton-cerrar {
    background: #198754;
    border: none;
    color: white;
    padding: 10px 14px;
    border-radius: 6px;
    font-size: 13px;
    cursor: pointer;
}

.boton-cerrar:hover {
    background: #157347;
}

.cuenta-cerrada {
    color: #198754;
    font-weight: bold;
    font-size: 13px;
}

/* MENSAJES */

.mensaje {
    background: #d1e7dd;
    color: #0f5132;
    padding: 15px;
    border-radius: 8px;
    margin: 20px 0;
}

.contador-seleccion {
    color: #555;
    font-size: 14px;
    margin: 15px 0;
}

/* CELULARES */

@media(max-width: 900px) {

    .resumen-cuentas {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 600px) {

    .resumen-cuentas {
        grid-template-columns: 1fr;
    }

    .herramientas button {
        width: 100%;
    }

    .acciones-individuales {
        flex-direction: column;
        align-items: stretch;
    }
}

</style>

</head>

<body>

<div class="container">

<h1>💰 Administración de Cuentas</h1>

<p>

    <a href="../dashboard.php">
        ← Volver al Dashboard
    </a>

</p>

<!-- RESUMEN -->

<div class="resumen-cuentas">

    <div class="resumen-item">

        <h3><?= $totalAbiertas; ?></h3>

        <p>Cuentas abiertas</p>

    </div>

    <div class="resumen-item">

        <h3><?= $totalPendientes; ?></h3>

        <p>Pendientes de pago</p>

    </div>

    <div class="resumen-item">

        <h3><?= $totalCerradas; ?></h3>

        <p>Cuentas cerradas</p>

    </div>

    <div class="resumen-item">

        <h3>
            $<?= number_format($totalDineroAbierto, 2); ?>
        </h3>

        <p>Consumo en cuentas abiertas</p>

    </div>

</div>

<!-- PANEL PRINCIPAL -->

<div class="card">

<h2>Cuentas registradas</h2>

<?php if ($mensaje): ?>

    <div class="mensaje" role="status">

        <?= escapar($mensaje); ?>

    </div>

<?php endif; ?>

<!-- FILTROS -->

<form method="GET" class="filtros">

    <label for="estado">
        Estado:
    </label>

    <select name="estado" id="estado">

        <option value="">
            Todas las cuentas
        </option>

        <?php foreach ($estadosPermitidos as $estado): ?>

            <option
                value="<?= escapar($estado); ?>"
                <?= $filtro === $estado ? 'selected' : ''; ?>
            >

                <?= ucfirst(
                    str_replace('_', ' ', $estado)
                ); ?>

            </option>

        <?php endforeach; ?>

    </select>

    <button
        class="btn"
        type="submit"
    >
        Filtrar
    </button>

</form>

<p>

    <strong>
        <?= count($cuentas); ?>
    </strong>

    cuentas encontradas.

</p>

<!-- FORMULARIO DE ACCIONES MASIVAS -->

<form
    method="POST"
    action="../acciones_masivas.php"
    id="formMasivo"
>

<input
    type="hidden"
    name="modulo"
    value="cuentas"
>

<input
    type="hidden"
    name="csrf_token"
    value="<?= escapar($csrfToken); ?>"
>

<div class="herramientas">

    <button
        type="submit"
        name="accion"
        value="pendiente_pago"
        class="btn-pendiente"
    >

        Marcar seleccionadas como pendientes de pago

    </button>

</div>

<p
    id="contadorSeleccion"
    class="contador-seleccion"
    aria-live="polite"
>
    0 registros seleccionados
</p>

<!-- TABLA -->

<div class="tabla-responsive">

<table>

<thead>

<tr>

    <th>

        <input
            type="checkbox"
            id="seleccionarTodas"
            aria-label="Seleccionar todas las cuentas abiertas"
        >

    </th>

    <th>Mesa</th>

    <th>Modo</th>

    <th>Estado</th>

    <th>Total</th>

    <th>Fecha de apertura</th>

    <th>Acciones</th>

</tr>

</thead>

<tbody>

<?php if (empty($cuentas)): ?>

    <tr>

        <td colspan="7">

            No hay cuentas registradas.

        </td>

    </tr>

<?php else: ?>

    <?php foreach ($cuentas as $cuenta): ?>

        <tr>

            <!-- SELECCIÓN -->

            <td>

                <?php if ($cuenta['estado'] === 'abierta'): ?>

                    <input
                        type="checkbox"
                        name="ids[]"
                        class="seleccionar-registro"
                        value="<?= (int) $cuenta['id_cuenta']; ?>"
                        aria-label="Seleccionar cuenta"
                    >

                <?php endif; ?>

            </td>

            <!-- MESA -->

            <td>

                Mesa <?= escapar($cuenta['numero_mesa']); ?>

            </td>

            <!-- MODO -->

            <td>

                <?= ucfirst(
                    escapar($cuenta['modo_cuenta'])
                ); ?>

            </td>

            <!-- ESTADO -->

            <td>

                <?php if ($cuenta['estado'] === 'abierta'): ?>

                    <span class="estado-abierta">
                        🟢 Abierta
                    </span>

                <?php elseif ($cuenta['estado'] === 'pendiente_pago'): ?>

                    <span class="estado-pendiente">
                        🟡 Pendiente de pago
                    </span>

                <?php else: ?>

                    <span class="estado-cerrada">
                        ✅ Cerrada
                    </span>

                <?php endif; ?>

            </td>

            <!-- TOTAL -->

            <td>

                <strong>

                    $<?= number_format(
                        (float) $cuenta['total'],
                        2
                    ); ?>

                </strong>

            </td>

            <!-- FECHA -->

            <td>

                <?= escapar($cuenta['fecha_apertura']); ?>

            </td>

            <!-- ACCIONES -->

            <td>

                <div class="acciones-individuales">

                    <!-- VER DETALLE -->

                    <a
                        class="btn"
                        href="ver.php?id=<?= (int) $cuenta['id_cuenta']; ?>"
                    >

                        Ver detalle

                    </a>

                    <!-- CERRAR CUENTA -->

                    <?php if ($cuenta['estado'] !== 'cerrada'): ?>

                        <button
                            type="button"
                            class="boton-cerrar"
                            onclick="cerrarCuenta(<?= (int) $cuenta['id_cuenta']; ?>)"
                        >

                            Cerrar cuenta

                        </button>

                    <?php else: ?>

                        <span class="cuenta-cerrada">

                            Cuenta cerrada

                        </span>

                    <?php endif; ?>

                </div>

            </td>

        </tr>

    <?php endforeach; ?>

<?php endif; ?>

</tbody>

</table>

</div>

</form>

</div>

</div>

<!-- FORMULARIO INDEPENDIENTE PARA CERRAR -->

<form
    id="formCerrarCuenta"
    method="POST"
    action="cerrar.php"
    style="display:none;"
>

    <input
        type="hidden"
        name="id_cuenta"
        id="idCuentaCerrar"
    >

    <input
        type="hidden"
        name="csrf_token"
        value="<?= escapar($csrfToken); ?>"
    >

</form>

<!-- JAVASCRIPT -->

<script src="/smartmenu_qr/assets/js/seleccion_masiva.js"></script>

<script>

function cerrarCuenta(id) {

    const confirmado = confirm(
        '¿Deseas cerrar esta cuenta? ' +
        'Asegúrate de que el pago esté registrado antes de continuar.'
    );

    if (!confirmado) {
        return;
    }

    document.getElementById('idCuentaCerrar').value = id;

    document.getElementById('formCerrarCuenta').submit();
}

</script>

</body>

</html>