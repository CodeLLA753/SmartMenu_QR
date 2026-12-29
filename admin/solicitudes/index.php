<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

function escapar($valor): string {
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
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

/* FILTROS */

$estados = ['pendiente', 'atendida', 'cancelada'];

$filtro = $_GET['estado'] ?? '';

if (!is_string($filtro) || !in_array($filtro, $estados, true)) {
    $filtro = '';
}

/* CONTADORES GENERALES */

$stmt = $pdo->prepare("
    SELECT
        s.estado,
        COUNT(*) AS cantidad
    FROM solicitudes s
    INNER JOIN cuentas c ON s.id_cuenta = c.id_cuenta
    INNER JOIN mesas m ON c.id_mesa = m.id_mesa
    WHERE m.id_restaurante = ?
    GROUP BY s.estado
");

$stmt->execute([$idRestaurante]);

$conteos = [
    'pendiente' => 0,
    'atendida' => 0,
    'cancelada' => 0
];

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
    if (isset($conteos[$fila['estado']])) {
        $conteos[$fila['estado']] = (int) $fila['cantidad'];
    }
}

$totalGeneral = array_sum($conteos);

/* CONSULTAR SOLICITUDES */

$sql = "
    SELECT
        s.id_solicitud,
        s.tipo,
        s.estado,
        s.mensaje,
        s.fecha_solicitud,
        m.numero_mesa
    FROM solicitudes s
    INNER JOIN cuentas c ON s.id_cuenta = c.id_cuenta
    INNER JOIN mesas m ON c.id_mesa = m.id_mesa
    WHERE m.id_restaurante = ?
";

$parametros = [$idRestaurante];

if ($filtro !== '') {
    $sql .= " AND s.estado = ?";
    $parametros[] = $filtro;
}

$sql .= "
    ORDER BY
        CASE WHEN s.estado = 'pendiente' THEN 0 ELSE 1 END,
        s.fecha_solicitud DESC,
        s.id_solicitud DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);

$solicitudes = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* MENSAJES */

$mensaje = $_SESSION['mensaje_masivo'] ?? '';
unset($_SESSION['mensaje_masivo']);

/* ETIQUETAS */

$etiquetas = [
    'pendiente' => 'Pendiente',
    'atendida' => 'Atendida',
    'cancelada' => 'Cancelada'
];

?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Solicitudes | SmartMenu QR</title>

<link rel="stylesheet"
      href="/smartmenu_qr/assets/css/admin.css?v=4">

<style>
.panel-solicitudes {
    max-width: 1250px;
    margin: auto;
}

.solicitudes-encabezado {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 25px;
}

.solicitudes-encabezado h1 {
    margin: 0;
}

.resumen-solicitudes {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 15px;
    margin: 20px 0 28px;
}

.resumen-solicitudes .resumen-item {
    background: #1e2024;
    border: 1px solid #303238;
    border-radius: 14px;
    padding: 20px;
    text-align: left;
}

.resumen-solicitudes .resumen-item strong {
    display: block;
    font-size: 30px;
    color: #f5f3ef;
}

.resumen-solicitudes .resumen-item span {
    color: #a1a1a6;
    font-size: 13px;
}

.filtros-rapidos {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 22px;
}

.filtro-enlace {
    padding: 9px 15px;
    border: 1px solid #303238;
    border-radius: 30px;
    color: #a1a1a6;
    font-size: 13px;
    text-decoration: none;
}

.filtro-enlace:hover,
.filtro-enlace.activo {
    background: #30291f;
    border-color: #c59d65;
    color: #c59d65;
}

.solicitud-item {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    gap: 15px;
    align-items: center;
    background: #25272b;
    border: 1px solid #303238;
    border-radius: 13px;
    padding: 18px;
    margin-bottom: 12px;
}

.solicitud-item:hover {
    border-color: #5d4b35;
}

.solicitud-seleccion {
    display: flex;
    align-items: center;
}

.solicitud-principal {
    min-width: 0;
}

.solicitud-superior {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 8px;
}

.solicitud-mesa {
    font-size: 17px;
    font-weight: 700;
    color: #f5f3ef;
}

.solicitud-tipo {
    font-size: 12px;
    color: #c59d65;
}

.solicitud-mensaje {
    color: #a1a1a6;
    font-size: 13px;
    margin: 8px 0;
    overflow-wrap: anywhere;
}

.solicitud-meta {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    font-size: 12px;
    color: #a1a1a6;
}

.solicitud-acciones {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    justify-content: flex-end;
}

.solicitud-acciones button {
    padding: 9px 13px;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}

.btn-atender {
    background: #254735;
    color: #a7e4bd;
    border: 1px solid #38684e;
}

.btn-cancelar {
    background: #4a292d;
    color: #f1aaaa;
    border: 1px solid #704047;
}

.barra-masiva {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}

.barra-masiva select {
    min-width: 170px;
}

.seleccionar-todas {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    font-size: 13px;
}

.seleccionar-todas input {
    margin: 0;
}

.contador-seleccion {
    margin: 0;
    color: #a1a1a6;
    font-size: 13px;
}

.estado {
    display: inline-flex;
    padding: 5px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}

.estado-pendiente {
    background: #39301e;
    color: #e8bd67;
}

.estado-atendida {
    background: #203328;
    color: #78ba92;
}

.estado-cancelada {
    background: #392326;
    color: #d77d7d;
}

.mensaje-resultado {
    background: #203328;
    color: #a7e4bd;
    border: 1px solid #38684e;
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 20px;
}

@media (max-width: 750px) {
    .resumen-solicitudes {
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
    }

    .resumen-solicitudes .resumen-item {
        padding: 13px;
    }

    .resumen-solicitudes .resumen-item strong {
        font-size: 23px;
    }

    .solicitud-item {
        grid-template-columns: auto minmax(0, 1fr);
        padding: 14px;
    }

    .solicitud-acciones {
        grid-column: 2;
        justify-content: flex-start;
    }

    .barra-masiva {
        align-items: stretch;
    }
}

@media (max-width: 380px) {
    .resumen-solicitudes {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<div class="container panel-solicitudes">

    <a class="volver" href="../dashboard.php">
        ← Volver al Dashboard
    </a>

    <header class="solicitudes-encabezado">
        <div>
            <h1>Solicitudes</h1>
            <p class="subtitulo-admin">
                Gestiona las solicitudes de las mesas.
            </p>
        </div>
    </header>

    <!-- RESUMEN -->

    <section class="resumen-solicitudes">

        <div class="resumen-item">
            <strong><?= $conteos['pendiente']; ?></strong>
            <span>Pendientes</span>
        </div>

        <div class="resumen-item">
            <strong><?= $conteos['atendida']; ?></strong>
            <span>Atendidas</span>
        </div>

        <div class="resumen-item">
            <strong><?= $conteos['cancelada']; ?></strong>
            <span>Canceladas</span>
        </div>

    </section>

    <!-- PANEL -->

    <section class="card">

        <h2>Solicitudes registradas</h2>

        <?php if ($mensaje): ?>
            <div class="mensaje-resultado" role="status">
                <?= escapar($mensaje); ?>
            </div>
        <?php endif; ?>

        <!-- FILTROS -->

        <nav class="filtros-rapidos" aria-label="Filtrar solicitudes">

            <a class="filtro-enlace <?= $filtro === '' ? 'activo' : ''; ?>"
               href="index.php">
                Todas (<?= $totalGeneral; ?>)
            </a>

            <?php foreach ($estados as $estado): ?>

                <a
                    class="filtro-enlace <?= $filtro === $estado ? 'activo' : ''; ?>"
                    href="?estado=<?= urlencode($estado); ?>"
                >
                    <?= escapar($etiquetas[$estado]); ?>
                    (<?= $conteos[$estado]; ?>)
                </a>

            <?php endforeach; ?>

        </nav>

        <p class="subtitulo-admin">
            <?= count($solicitudes); ?> solicitudes encontradas.
        </p>

        <!-- ACCIONES MASIVAS -->

        <form
            method="POST"
            action="../acciones_masivas.php"
            id="formMasivo"
        >

            <input type="hidden" name="modulo" value="solicitudes">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapar($csrfToken); ?>"
            >

            <div class="barra-masiva">

                <label class="seleccionar-todas">
                    <input
                        type="checkbox"
                        id="seleccionarTodas"
                    >
                    Seleccionar pendientes
                </label>

                <select
                    name="accion"
                    id="accionMasiva"
                    aria-label="Acción masiva"
                >
                    <option value="atendida">Atender</option>
                    <option value="cancelada">Cancelar</option>
                </select>

                <button
                    class="btn"
                    type="submit"
                    id="aplicarMasiva"
                >
                    Aplicar
                </button>

                <span
                    id="contadorSeleccion"
                    class="contador-seleccion"
                    aria-live="polite"
                >
                    0 registros seleccionados
                </span>

            </div>

            <!-- LISTADO -->

            <?php if (empty($solicitudes)): ?>

                <div class="estado-vacio">
                    <div class="estado-vacio-icono">◎</div>
                    <h3>Sin solicitudes</h3>
                    <p>No hay registros para este filtro.</p>
                </div>

            <?php else: ?>

                <div class="lista-solicitudes">

                    <?php foreach ($solicitudes as $solicitud): ?>

                        <?php
                        $idSolicitud = (int) $solicitud['id_solicitud'];
                        $pendiente = $solicitud['estado'] === 'pendiente';

                        $fecha = strtotime($solicitud['fecha_solicitud']);
                        $hora = $fecha !== false
                            ? date('H:i', $fecha)
                            : $solicitud['fecha_solicitud'];

                        $tipoTexto = $solicitud['tipo'] === 'asistencia'
                            ? 'Asistencia'
                            : 'Solicitud de cuenta';
                        ?>

                        <article class="solicitud-item">

                            <div class="solicitud-seleccion">

                                <?php if ($pendiente): ?>

                                    <input
                                        type="checkbox"
                                        name="ids[]"
                                        value="<?= $idSolicitud; ?>"
                                        class="seleccionar-registro"
                                        aria-label="Seleccionar solicitud <?= $idSolicitud; ?>"
                                    >

                                <?php endif; ?>

                            </div>

                            <div class="solicitud-principal">

                                <div class="solicitud-superior">

                                    <span class="solicitud-mesa">
                                        Mesa <?= escapar($solicitud['numero_mesa']); ?>
                                    </span>

                                    <span class="solicitud-tipo">
                                        <?= escapar($tipoTexto); ?>
                                    </span>

                                </div>

                                <?php if (!empty($solicitud['mensaje'])): ?>

                                    <p class="solicitud-mensaje">
                                        <?= escapar($solicitud['mensaje']); ?>
                                    </p>

                                <?php endif; ?>

                                <div class="solicitud-meta">

                                    <span class="estado estado-<?= escapar($solicitud['estado']); ?>">
                                        <?= escapar($etiquetas[$solicitud['estado']] ?? $solicitud['estado']); ?>
                                    </span>

                                    <span>
                                        <?= escapar($hora); ?>
                                    </span>

                                </div>

                            </div>

                            <div class="solicitud-acciones">

                                <?php if ($pendiente): ?>

                                    <button
                                        type="button"
                                        class="btn-atender"
                                        data-id="<?= $idSolicitud; ?>"
                                        data-accion="atendida"
                                    >
                                        Atender
                                    </button>

                                    <button
                                        type="button"
                                        class="btn-cancelar"
                                        data-id="<?= $idSolicitud; ?>"
                                        data-accion="cancelada"
                                    >
                                        Cancelar
                                    </button>

                                <?php endif; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </form>

    </section>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const formulario = document.getElementById('formMasivo');
    const seleccionarTodas = document.getElementById('seleccionarTodas');
    const contador = document.getElementById('contadorSeleccion');

    const casillas = Array.from(
        formulario.querySelectorAll('.seleccionar-registro')
    );

    function actualizarContador() {
        const seleccionadas = casillas.filter(c => c.checked).length;

        contador.textContent =
            seleccionadas + ' registros seleccionados';

        seleccionarTodas.checked =
            casillas.length > 0 &&
            seleccionadas === casillas.length;

        seleccionarTodas.indeterminate =
            seleccionadas > 0 &&
            seleccionadas < casillas.length;
    }

    seleccionarTodas.addEventListener('change', function () {
        casillas.forEach(c => {
            c.checked = seleccionarTodas.checked;
        });

        actualizarContador();
    });

    casillas.forEach(c => {
        c.addEventListener('change', actualizarContador);
    });

    formulario.addEventListener('submit', function (evento) {

        const seleccionadas = casillas.filter(c => c.checked).length;

        if (seleccionadas === 0) {
            evento.preventDefault();
            alert('Selecciona al menos una solicitud pendiente.');
            return;
        }

        const accion = document.getElementById('accionMasiva').value;

        if (!confirm(
            '¿Deseas ' +
            (accion === 'atendida' ? 'atender' : 'cancelar') +
            ' las ' + seleccionadas + ' solicitudes seleccionadas?'
        )) {
            evento.preventDefault();
        }
    });

    // Acciones individuales con el mismo endpoint seguro
    document.querySelectorAll('[data-id][data-accion]').forEach(boton => {

        boton.addEventListener('click', function () {

            const id = Number(boton.dataset.id);
            const accion = boton.dataset.accion;

            if (!Number.isSafeInteger(id) || id <= 0) {
                return;
            }

            if (!confirm(
                accion === 'atendida'
                    ? '¿Marcar esta solicitud como atendida?'
                    : '¿Cancelar esta solicitud?'
            )) {
                return;
            }

            const temporal = document.createElement('form');
            temporal.method = 'POST';
            temporal.action = '../acciones_masivas.php';

            const campos = {
                modulo: 'solicitudes',
                csrf_token: formulario.querySelector(
                    '[name="csrf_token"]'
                ).value,
                accion: accion,
                'ids[]': String(id)
            };

            Object.entries(campos).forEach(([nombre, valor]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = nombre;
                input.value = valor;
                temporal.appendChild(input);
            });

            document.body.appendChild(temporal);
            temporal.submit();
        });
    });

    actualizarContador();
});
</script>

</body>
</html>