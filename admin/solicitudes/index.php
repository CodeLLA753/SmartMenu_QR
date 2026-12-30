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

/* LIMPIEZA AUTOMÁTICA */

$mensaje = $_SESSION['mensaje_masivo'] ?? '';
$tipoMensaje = $_SESSION['mensaje_masivo_tipo'] ?? 'mensaje-exito';
unset($_SESSION['mensaje_masivo'], $_SESSION['mensaje_masivo_tipo']);

$stmt = $pdo->prepare("
    SELECT limpieza_automatica, dias_retencion
    FROM configuracion_limpieza_solicitudes
    WHERE id_restaurante = ?
");

$stmt->execute([$idRestaurante]);

$configuracionLimpieza = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
    'limpieza_automatica' => 0,
    'dias_retencion' => 90
];

$solicitudesEliminadasAutomaticamente = 0;

if ((int) $configuracionLimpieza['limpieza_automatica'] === 1) {

    try {

        for ($lote = 0; $lote < 10; $lote++) {

            $stmt = $pdo->prepare("
                SELECT s.id_solicitud
                FROM solicitudes s
                INNER JOIN cuentas c
                    ON s.id_cuenta = c.id_cuenta
                INNER JOIN mesas m
                    ON c.id_mesa = m.id_mesa
                WHERE m.id_restaurante = ?
                  AND s.estado IN ('atendida', 'cancelada')
                  AND s.fecha_solicitud < DATE_SUB(NOW(), INTERVAL ? DAY)
                ORDER BY s.fecha_solicitud ASC, s.id_solicitud ASC
                LIMIT 500
            ");

            $stmt->execute([
                $idRestaurante,
                (int) $configuracionLimpieza['dias_retencion']
            ]);

            $idsAntiguos = array_map(
                'intval',
                $stmt->fetchAll(PDO::FETCH_COLUMN)
            );

            if (empty($idsAntiguos)) {
                break;
            }

            $marcadores = implode(
                ',',
                array_fill(0, count($idsAntiguos), '?')
            );

            $stmt = $pdo->prepare("
                DELETE s
                FROM solicitudes s
                INNER JOIN cuentas c
                    ON s.id_cuenta = c.id_cuenta
                INNER JOIN mesas m
                    ON c.id_mesa = m.id_mesa
                WHERE m.id_restaurante = ?
                  AND s.estado IN ('atendida', 'cancelada')
                  AND s.fecha_solicitud < DATE_SUB(NOW(), INTERVAL ? DAY)
                  AND s.id_solicitud IN ($marcadores)
            ");

            $stmt->execute(array_merge(
                [
                    $idRestaurante,
                    (int) $configuracionLimpieza['dias_retencion']
                ],
                $idsAntiguos
            ));

            $solicitudesEliminadasAutomaticamente += $stmt->rowCount();

            if (count($idsAntiguos) < 500) {
                break;
            }
        }

        if ($solicitudesEliminadasAutomaticamente > 0) {
            $mensaje = sprintf(
                'Limpieza automática: se eliminaron %d solicitudes antiguas.',
                $solicitudesEliminadasAutomaticamente
            );
            $tipoMensaje = 'mensaje-exito';
        }

    } catch (Throwable $e) {

        error_log(
            'SmartMenu QR - Limpieza automática de solicitudes: ' .
            $e->getMessage()
        );

        $mensaje = 'No se pudo completar la limpieza automática de solicitudes.';
        $tipoMensaje = 'mensaje-error';
    }
}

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

.mensaje-resultado.mensaje-error {
    background: #392326;
    color: #f1aaaa;
    border-color: #704047;
}

.configuracion-limpieza h2 {
    margin-top: 0;
}

.configuracion-limpieza p {
    color: var(--secundario);
}

.formulario-limpieza {
    display: flex;
    align-items: flex-end;
    flex-wrap: wrap;
    gap: 12px;
}

.opcion-limpieza {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0;
}

.campo-retencion {
    display: grid;
    gap: 5px;
}

.campo-retencion label {
    margin: 0;
    font-size: 13px;
}

.campo-retencion input {
    width: 130px;
}

.nota-eliminar {
    color: var(--secundario);
    font-size: 12px;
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

    .formulario-limpieza {
        align-items: stretch;
        flex-direction: column;
    }

    .campo-retencion input {
        width: 100%;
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

    <section class="card configuracion-limpieza">
        <h2>Limpieza automática del historial</h2>
        <p>
            Se ejecuta al abrir este panel y solo elimina solicitudes atendidas
            o canceladas que superen el plazo indicado.
        </p>

        <form
            method="POST"
            action="configurar_limpieza.php"
            class="formulario-limpieza"
        >
            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapar($csrfToken); ?>"
            >

            <label class="opcion-limpieza">
                <input
                    type="checkbox"
                    name="limpieza_automatica"
                    value="1"
                    <?= (int) $configuracionLimpieza['limpieza_automatica'] === 1 ? 'checked' : ''; ?>
                >
                Activar eliminación automática
            </label>

            <div class="campo-retencion">
                <label for="dias_retencion">Conservar durante</label>
                <input
                    type="number"
                    id="dias_retencion"
                    name="dias_retencion"
                    min="1"
                    max="3650"
                    value="<?= (int) $configuracionLimpieza['dias_retencion']; ?>"
                    required
                >
            </div>

            <span class="nota-eliminar">días</span>

            <button type="submit" class="btn">
                Guardar configuración
            </button>
        </form>
    </section>

    <!-- PANEL -->

    <section class="card">

        <h2>Solicitudes registradas</h2>

        <?php if ($mensaje): ?>
            <div class="mensaje-resultado <?= escapar($tipoMensaje); ?>" role="status">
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
                    Seleccionar todas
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

                <button
                    class="btn btn-rojo"
                    type="submit"
                    id="eliminarSeleccionadas"
                    formaction="eliminar_masivo.php"
                    data-delete="true"
                >
                    Eliminar seleccionadas
                </button>

                <span
                    id="contadorSeleccion"
                    class="contador-seleccion"
                    aria-live="polite"
                >
                    0 registros seleccionados
                </span>

            </div>

            <p class="nota-eliminar">
                Puedes eliminar solicitudes de cualquier estado. Las acciones
                Atender y Cancelar solo se aplican a solicitudes pendientes.
            </p>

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

                                <input
                                    type="checkbox"
                                    name="ids[]"
                                    value="<?= $idSolicitud; ?>"
                                    class="seleccionar-registro"
                                    data-estado="<?= escapar($solicitud['estado']); ?>"
                                    aria-label="Seleccionar solicitud <?= $idSolicitud; ?>"
                                >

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
            alert('Selecciona al menos una solicitud.');
            return;
        }

        const botonEnviar = evento.submitter;

        if (
            botonEnviar &&
            botonEnviar.dataset.delete === 'true'
        ) {
            if (!confirm(
                '¿Eliminar permanentemente las ' + seleccionadas +
                ' solicitudes seleccionadas? Esta acción no se puede deshacer.'
            )) {
                evento.preventDefault();
            }

            return;
        }

        const noPendientesSeleccionadas = casillas.some(
            c => c.checked && c.dataset.estado !== 'pendiente'
        );

        if (noPendientesSeleccionadas) {
            evento.preventDefault();
            alert(
                'Atender y Cancelar solo se aplican a solicitudes pendientes. ' +
                'Selecciona únicamente solicitudes pendientes o usa Eliminar seleccionadas.'
            );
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