<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

// Restaurante autenticado
$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

// Token CSRF
if (!isset($_SESSION['csrf_notificaciones'])) {
    $_SESSION['csrf_notificaciones'] = bin2hex(random_bytes(32));
}

// Consultar notificaciones
$stmt = $pdo->prepare("
    SELECT
        id_notificacion,
        tipo,
        titulo,
        mensaje,
        leida,
        fecha
    FROM notificaciones
    WHERE id_restaurante = ?
    ORDER BY fecha DESC, id_notificacion DESC
");

$stmt->execute([$idRestaurante]);

$notificaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Contar notificaciones
$totalNotificaciones = count($notificaciones);

$totalSinLeer = 0;

foreach ($notificaciones as $n) {
    if (!$n['leida']) {
        $totalSinLeer++;
    }
}

// Mostrar mensaje
$mensaje = $_SESSION['mensaje_notificaciones'] ?? '';

unset($_SESSION['mensaje_notificaciones']);

// Escapar texto
function escapar($valor) {
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Notificaciones | SmartMenu QR</title>

<link rel="stylesheet"
      href="/smartmenu_qr/assets/css/style.css">

<style>

.notificaciones-resumen {
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.resumen-item {
    background: #f4f6f9;
    padding: 15px 22px;
    border-radius: 10px;
    border: 1px solid #ddd;
}

.resumen-item strong {
    font-size: 22px;
    color: #2c3e50;
}

.acciones-masivas {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin: 20px 0;
}

.acciones-masivas button {
    padding: 11px 16px;
    border: none;
    border-radius: 7px;
    color: white;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}

.btn-leer {
    background: #198754;
}

.btn-eliminar {
    background: #dc3545;
}

.btn-vaciar {
    background: #343a40;
}

.acciones-masivas button:hover {
    opacity: .85;
}

.tabla-notificaciones {
    overflow-x: auto;
}

.tabla-notificaciones table {
    width: 100%;
    border-collapse: collapse;
}

.tabla-notificaciones th,
.tabla-notificaciones td {
    padding: 13px;
    text-align: left;
}

.tabla-notificaciones input[type="checkbox"] {
    width: 18px;
    height: 18px;
    cursor: pointer;
}

.notificacion-nueva {
    background: #fff8e6;
}

.notificacion-leida {
    background: #ffffff;
}

.estado-nueva {
    color: #b7791f;
    font-weight: 600;
}

.estado-leida {
    color: #198754;
    font-weight: 600;
}

.mensaje-resultado {
    background: #d1e7dd;
    color: #0f5132;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.seleccion-contador {
    margin-top: 15px;
    color: #555;
    font-size: 14px;
}

@media(max-width: 600px) {

    .acciones-masivas {
        flex-direction: column;
    }

    .acciones-masivas button {
        width: 100%;
    }

}

</style>

</head>

<body>

<div class="container">

<h1>🔔 Centro de Notificaciones</h1>

<p>
    <a href="../dashboard.php">
        ← Volver al Dashboard
    </a>
</p>

<div class="card">

    <h2>Resumen</h2>

    <div class="notificaciones-resumen">

        <div class="resumen-item">

            <p>Total de notificaciones</p>

            <strong>
                <?= $totalNotificaciones; ?>
            </strong>

        </div>

        <div class="resumen-item">

            <p>Sin leer</p>

            <strong>
                <?= $totalSinLeer; ?>
            </strong>

        </div>

    </div>

</div>

<div class="card">

    <h2>Administrar notificaciones</h2>

    <?php if ($mensaje): ?>

        <div class="mensaje-resultado" role="status">

            <?= escapar($mensaje); ?>

        </div>

    <?php endif; ?>

    <?php if ($totalNotificaciones > 0): ?>

    <form
        method="POST"
        action="acciones_masivas.php"
        id="formNotificaciones"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapar($_SESSION['csrf_notificaciones']); ?>"
        >

        <!-- BOTONES -->

        <div class="acciones-masivas">

            <button
                type="submit"
                name="accion"
                value="marcar_leidas"
                class="btn-leer"
            >
                ✅ Marcar seleccionadas como leídas
            </button>

            <button
                type="submit"
                name="accion"
                value="eliminar_seleccionadas"
                class="btn-eliminar"
            >
                🗑 Eliminar seleccionadas
            </button>

            <button
                type="submit"
                name="accion"
                value="eliminar_todas"
                class="btn-vaciar"
            >
                🧹 Vaciar todas
            </button>

        </div>

        <p class="seleccion-contador" id="contadorSeleccion">
            0 notificaciones seleccionadas
        </p>

        <!-- TABLA -->

        <div class="tabla-notificaciones">

        <table>

            <thead>

            <tr>

                <th>

                    <input
                        type="checkbox"
                        id="seleccionarTodas"
                        aria-label="Seleccionar todas las notificaciones"
                    >

                </th>

                <th>Tipo</th>
                <th>Título</th>
                <th>Mensaje</th>
                <th>Estado</th>
                <th>Fecha</th>

            </tr>

            </thead>

            <tbody>

            <?php foreach ($notificaciones as $n): ?>

                <tr class="<?= $n['leida']
                    ? 'notificacion-leida'
                    : 'notificacion-nueva'; ?>">

                    <td>

                        <input
                            type="checkbox"
                            name="notificaciones[]"
                            value="<?= (int) $n['id_notificacion']; ?>"
                            class="checkbox-notificacion"
                            aria-label="Seleccionar notificación <?= (int) $n['id_notificacion']; ?>"
                        >

                    </td>

                    <td>

                        <?php

                        switch ($n['tipo']) {

                            case 'pedido':
                                echo '📋 Pedido';
                                break;

                            case 'asistencia':
                                echo '🙋 Asistencia';
                                break;

                            case 'cuenta':
                                echo '📄 Cuenta';
                                break;

                            default:
                                echo escapar($n['tipo']);
                        }

                        ?>

                    </td>

                    <td>

                        <?= escapar($n['titulo']); ?>

                    </td>

                    <td>

                        <?= escapar($n['mensaje']); ?>

                    </td>

                    <td>

                        <?php if ($n['leida']): ?>

                            <span class="estado-leida">
                                ✅ Leída
                            </span>

                        <?php else: ?>

                            <span class="estado-nueva">
                                🔔 Nueva
                            </span>

                        <?php endif; ?>

                    </td>

                    <td>

                        <?= escapar($n['fecha']); ?>

                    </td>

                </tr>

            <?php endforeach; ?>

            </tbody>

        </table>

        </div>

    </form>

    <?php else: ?>

        <p>
            No hay notificaciones registradas.
        </p>

    <?php endif; ?>

</div>

</div>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const formulario = document.getElementById('formNotificaciones');

    if (!formulario) {
        return;
    }

    const seleccionarTodas =
        document.getElementById('seleccionarTodas');

    const checkboxes =
        formulario.querySelectorAll('.checkbox-notificacion');

    const contador =
        document.getElementById('contadorSeleccion');

    function actualizarSeleccion() {

        let seleccionadas = 0;

        checkboxes.forEach(function (checkbox) {

            if (checkbox.checked) {
                seleccionadas++;
            }

        });

        contador.textContent =
            seleccionadas + ' notificaciones seleccionadas';

        seleccionarTodas.checked =
            seleccionadas === checkboxes.length;

        seleccionarTodas.indeterminate =
            seleccionadas > 0 &&
            seleccionadas < checkboxes.length;
    }

    // Seleccionar todas
    seleccionarTodas.addEventListener('change', function () {

        checkboxes.forEach(function (checkbox) {
            checkbox.checked = seleccionarTodas.checked;
        });

        actualizarSeleccion();
    });

    // Seleccionar individualmente
    checkboxes.forEach(function (checkbox) {

        checkbox.addEventListener('change', actualizarSeleccion);

    });

    // Confirmación de operaciones
    formulario.addEventListener('submit', function (event) {

        const accion = event.submitter
            ? event.submitter.value
            : '';

        const seleccionadas = Array.from(checkboxes)
            .filter(function (checkbox) {
                return checkbox.checked;
            }).length;

        if (accion !== 'eliminar_todas' && seleccionadas === 0) {

            alert('Selecciona al menos una notificación.');

            event.preventDefault();

            return;
        }

        if (accion === 'eliminar_todas') {

            const confirmar = confirm(
                '¿Seguro que deseas eliminar TODAS las notificaciones? Esta acción no se puede deshacer.'
            );

            if (!confirmar) {
                event.preventDefault();
            }

        } else if (accion === 'eliminar_seleccionadas') {

            const confirmar = confirm(
                '¿Eliminar las ' + seleccionadas +
                ' notificaciones seleccionadas?'
            );

            if (!confirmar) {
                event.preventDefault();
            }

        }

    });

});

</script>

</body>

</html>