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
| FILTROS
|--------------------------------------------------------------------------
*/

$estadosPermitidos = [
    'pendiente',
    'atendida',
    'cancelada'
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
| CONSULTAR SOLICITUDES
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        s.id_solicitud,
        s.tipo,
        s.estado,
        s.mensaje,
        s.fecha_solicitud,
        m.numero_mesa

    FROM solicitudes s

    INNER JOIN cuentas c
        ON s.id_cuenta = c.id_cuenta

    INNER JOIN mesas m
        ON c.id_mesa = m.id_mesa

    WHERE m.id_restaurante = ?
";

$parametros = [$idRestaurante];

if ($filtro !== '') {

    $sql .= " AND s.estado = ?";

    $parametros[] = $filtro;
}

$sql .= "
    ORDER BY
        CASE
            WHEN s.estado = 'pendiente' THEN 0
            ELSE 1
        END,
        s.fecha_solicitud DESC,
        s.id_solicitud DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);

$solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| CONTADORES
|--------------------------------------------------------------------------
*/

$totalPendientes = 0;
$totalAtendidas = 0;
$totalCanceladas = 0;

foreach ($solicitudes as $solicitud) {

    switch ($solicitud['estado']) {

        case 'pendiente':
            $totalPendientes++;
            break;

        case 'atendida':
            $totalAtendidas++;
            break;

        case 'cancelada':
            $totalCanceladas++;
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

<title>Solicitudes | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/style.css"
>

<style>

.resumen-solicitudes {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.resumen-item {
    background: white;
    border-radius: 12px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 2px 8px rgba(0,0,0,.05);
}

.resumen-item h3 {
    font-size: 28px;
    color: #2c3e50;
    margin: 0;
}

.resumen-item p {
    color: #666;
}

.filtros {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    align-items: center;
    margin: 20px 0;
}

.filtros select {
    padding: 10px;
    border: 1px solid #ddd;
    border-radius: 8px;
}

.herramientas {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin: 20px 0;
}

.herramientas button {
    padding: 12px 18px;
    border: none;
    border-radius: 8px;
    color: white;
    font-weight: 600;
    cursor: pointer;
}

.btn-atender {
    background: #198754;
}

.btn-cancelar {
    background: #dc3545;
}

.tabla-responsive {
    overflow-x: auto;
}

.tabla-responsive table {
    width: 100%;
    border-collapse: collapse;
}

.tabla-responsive th,
.tabla-responsive td {
    padding: 12px;
    vertical-align: middle;
}

.tabla-responsive input[type="checkbox"] {
    width: 18px;
    height: 18px;
    cursor: pointer;
}

.estado-pendiente {
    color: #a66b18;
    font-weight: bold;
}

.estado-atendida {
    color: #198754;
    font-weight: bold;
}

.estado-cancelada {
    color: #dc3545;
    font-weight: bold;
}

.acciones-individuales {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.acciones-individuales button {
    padding: 9px 12px;
    border: none;
    border-radius: 7px;
    color: white;
    cursor: pointer;
}

.accion-atender {
    background: #198754;
}

.accion-cancelar {
    background: #dc3545;
}

.mensaje {
    padding: 15px;
    background: #d1e7dd;
    color: #0f5132;
    border-radius: 8px;
    margin-bottom: 20px;
}

.contador-seleccion {
    color: #555;
    margin: 15px 0;
}

@media(max-width:600px) {

    .resumen-solicitudes {
        grid-template-columns: 1fr;
    }

    .herramientas {
        flex-direction: column;
    }

    .herramientas button {
        width: 100%;
    }
}

</style>

</head>

<body>

<div class="container">

<h1>🙋 Administración de Solicitudes</h1>

<p>
<a href="../dashboard.php">
    ← Volver al Dashboard
</a>
</p>

<!-- RESUMEN -->

<div class="resumen-solicitudes">

    <div class="resumen-item">

        <h3><?= $totalPendientes; ?></h3>
        <p>Pendientes</p>

    </div>

    <div class="resumen-item">

        <h3><?= $totalAtendidas; ?></h3>
        <p>Atendidas</p>

    </div>

    <div class="resumen-item">

        <h3><?= $totalCanceladas; ?></h3>
        <p>Canceladas</p>

    </div>

</div>

<div class="card">

<h2>Solicitudes registradas</h2>

<?php if ($mensaje): ?>

    <div class="mensaje" role="status">
        <?= escapar($mensaje); ?>
    </div>

<?php endif; ?>

<!-- FILTRAR -->

<form method="GET" class="filtros">

    <label for="estado">
        Filtrar por estado:
    </label>

    <select name="estado" id="estado">

        <option value="">
            Todas las solicitudes
        </option>

        <?php foreach ($estadosPermitidos as $estado): ?>

            <option
                value="<?= escapar($estado); ?>"
                <?= $filtro === $estado ? 'selected' : ''; ?>
            >
                <?= ucfirst($estado); ?>
            </option>

        <?php endforeach; ?>

    </select>

    <button class="btn" type="submit">
        Filtrar
    </button>

</form>

<p>
    <?= count($solicitudes); ?> solicitudes encontradas.
</p>

<!-- FORMULARIO MASIVO -->

<form
    method="POST"
    action="../acciones_masivas.php"
    id="formMasivo"
>

<input
    type="hidden"
    name="modulo"
    value="solicitudes"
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
        value="atendida"
        class="btn-atender"
    >
        ✅ Atender seleccionadas
    </button>

    <button
        type="submit"
        name="accion"
        value="cancelada"
        class="btn-cancelar"
    >
        ❌ Cancelar seleccionadas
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
            aria-label="Seleccionar todas las solicitudes pendientes"
        >
    </th>

    <th>Mesa</th>
    <th>Tipo</th>
    <th>Mensaje</th>
    <th>Estado</th>
    <th>Fecha</th>
    <th>Acciones</th>

</tr>

</thead>

<tbody>

<?php if (empty($solicitudes)): ?>

    <tr>
        <td colspan="7">
            No hay solicitudes registradas.
        </td>
    </tr>

<?php else: ?>

    <?php foreach ($solicitudes as $solicitud): ?>

        <tr>

            <td>

                <?php if ($solicitud['estado'] === 'pendiente'): ?>

                    <input
                        type="checkbox"
                        name="ids[]"
                        class="seleccionar-registro"
                        value="<?= (int) $solicitud['id_solicitud']; ?>"
                        aria-label="Seleccionar solicitud"
                    >

                <?php endif; ?>

            </td>

            <td>
                Mesa <?= escapar($solicitud['numero_mesa']); ?>
            </td>

            <td>

                <?= $solicitud['tipo'] === 'asistencia'
                    ? '🙋 Asistencia'
                    : '📄 Cuenta'; ?>

            </td>

            <td>
                <?= escapar($solicitud['mensaje']); ?>
            </td>

            <td>

                <?php if ($solicitud['estado'] === 'pendiente'): ?>

                    <span class="estado-pendiente">
                        🟡 Pendiente
                    </span>

                <?php elseif ($solicitud['estado'] === 'atendida'): ?>

                    <span class="estado-atendida">
                        ✅ Atendida
                    </span>

                <?php else: ?>

                    <span class="estado-cancelada">
                        ❌ Cancelada
                    </span>

                <?php endif; ?>

            </td>

            <td>
                <?= escapar($solicitud['fecha_solicitud']); ?>
            </td>

            <td>

                <?php if ($solicitud['estado'] === 'pendiente'): ?>

                    <div class="acciones-individuales">

                        <button
                            type="submit"
                            name="accion"
                            value="atendida"
                            class="accion-atender"
                            onclick="return procesarIndividual(event, <?= (int) $solicitud['id_solicitud']; ?>, 'atendida');"
                        >
                            ✅ Atender
                        </button>

                        <button
                            type="submit"
                            name="accion"
                            value="cancelada"
                            class="accion-cancelar"
                            onclick="return procesarIndividual(event, <?= (int) $solicitud['id_solicitud']; ?>, 'cancelada');"
                        >
                            ❌ Cancelar
                        </button>

                    </div>

                <?php else: ?>

                    Sin acciones

                <?php endif; ?>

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

<script src="/smartmenu_qr/assets/js/seleccion_masiva.js"></script>

<script>

// Procesar una solicitud individual
function procesarIndividual(event, id, accion) {

    event.preventDefault();
    event.stopPropagation();

    const mensaje = accion === 'atendida'
        ? '¿Marcar esta solicitud como atendida?'
        : '¿Cancelar esta solicitud?';

    if (!confirm(mensaje)) {
        return false;
    }

    const formulario = document.getElementById('formMasivo');

    // Trabajar únicamente con el registro seleccionado
    const casillas = formulario.querySelectorAll(
        '.seleccionar-registro'
    );

    casillas.forEach(function(casilla) {
        casilla.checked = false;
    });

    const casilla = Array.from(casillas).find(
        elemento => Number(elemento.value) === id
    );

    if (!casilla) {
        return false;
    }

    casilla.checked = true;

    // Crear formulario temporal para enviar la acción
    const temporal = document.createElement('form');

    temporal.method = 'POST';
    temporal.action = '../acciones_masivas.php';

    const datos = {
        modulo: 'solicitudes',
        csrf_token: formulario.querySelector(
            '[name="csrf_token"]'
        ).value,
        accion: accion,
        'ids[]': id
    };

    Object.entries(datos).forEach(function([nombre, valor]) {

        const input = document.createElement('input');

        input.type = 'hidden';
        input.name = nombre;
        input.value = valor;

        temporal.appendChild(input);
    });

    document.body.appendChild(temporal);
    temporal.submit();

    return false;
}

</script>

</body>

</html>