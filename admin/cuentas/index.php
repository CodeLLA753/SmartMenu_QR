<?php
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

function escapar($valor): string {
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function dinero($valor): string {
    return '$' . number_format((float) $valor, 2);
}

if (
    !isset($_SESSION['csrf_masivas']) ||
    !is_string($_SESSION['csrf_masivas']) ||
    $_SESSION['csrf_masivas'] === ''
) {
    $_SESSION['csrf_masivas'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_masivas'];

$estados = [
    'abierta' => 'Abierta',
    'pendiente_pago' => 'Pendiente de pago',
    'cerrada' => 'Cerrada'
];

$filtro = $_GET['estado'] ?? '';

if (!is_string($filtro) || !array_key_exists($filtro, $estados)) {
    $filtro = '';
}

/* CONTADORES GENERALES */

$stmt = $pdo->prepare("
    SELECT c.estado, COUNT(*) AS cantidad
    FROM cuentas c
    INNER JOIN mesas m ON c.id_mesa = m.id_mesa
    WHERE m.id_restaurante = ?
    GROUP BY c.estado
");
$stmt->execute([$idRestaurante]);

$conteos = array_fill_keys(array_keys($estados), 0);

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $fila) {
    if (isset($conteos[$fila['estado']])) {
        $conteos[$fila['estado']] = (int) $fila['cantidad'];
    }
}

$totalGeneral = array_sum($conteos);

/* CONSULTAR CUENTAS CON PAGOS */

$sql = "
    SELECT
        c.id_cuenta,
        c.estado,
        c.modo_cuenta,
        c.total,
        c.fecha_apertura,
        m.numero_mesa,
        COALESCE(pg.pagado, 0) AS total_pagado
    FROM cuentas c
    INNER JOIN mesas m ON c.id_mesa = m.id_mesa
    LEFT JOIN (
        SELECT
            a.id_cuenta,
            SUM(a.monto_aplicado) AS pagado
        FROM aplicaciones_pago a
        INNER JOIN pagos p ON a.id_pago = p.id_pago
        WHERE p.estado = 'completado'
        GROUP BY a.id_cuenta
    ) pg ON pg.id_cuenta = c.id_cuenta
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

foreach ($cuentas as &$cuenta) {
    $totalCentavos = (int) round((float) $cuenta['total'] * 100);
    $pagadoCentavos = (int) round((float) $cuenta['total_pagado'] * 100);
    $saldoCentavos = max(0, $totalCentavos - $pagadoCentavos);

    $cuenta['saldo'] = $saldoCentavos / 100;
    $cuenta['puede_cerrar'] =
        $cuenta['estado'] !== 'cerrada' && $saldoCentavos === 0;
}
unset($cuenta);

$mensaje = $_SESSION['mensaje_masivo'] ?? '';
unset($_SESSION['mensaje_masivo']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Cuentas | SmartMenu QR</title>
<link rel="stylesheet" href="/smartmenu_qr/assets/css/admin.css?v=6">

<style>
.cuentas-resumen {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin: 22px 0;
}
.cuentas-resumen .resumen-item {
    text-align: left;
    padding: 20px;
}
.cuentas-resumen strong {
    display: block;
    font-size: 29px;
    color: var(--texto);
}
.cuentas-resumen span {
    color: var(--secundario);
    font-size: 13px;
}
.filtros-rapidos {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin: 18px 0 25px;
}
.filtro {
    padding: 9px 14px;
    border: 1px solid var(--borde);
    border-radius: 30px;
    color: var(--secundario);
    font-size: 13px;
}
.filtro:hover,
.filtro.activo {
    color: var(--dorado);
    border-color: var(--dorado);
    background: #30291f;
}
.barra-masiva {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin: 20px 0;
}
.barra-masiva label {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0;
}
.lista-cuentas {
    display: grid;
    gap: 12px;
}
.cuenta-item {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: 17px;
    padding: 19px;
    background: #25272b;
    border: 1px solid var(--borde);
    border-radius: 14px;
}
.cuenta-item:hover {
    border-color: #725a3d;
}
.cuenta-superior {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    margin-bottom: 10px;
}
.cuenta-mesa {
    font-size: 18px;
    font-weight: 700;
}
.cuenta-meta {
    color: var(--secundario);
    font-size: 12px;
    margin: 7px 0 13px;
}
.cuenta-importes {
    display: flex;
    flex-wrap: wrap;
    gap: 22px;
}
.importe {
    display: grid;
    gap: 4px;
}
.importe span {
    font-size: 12px;
    color: var(--secundario);
}
.importe strong {
    font-size: 16px;
}
.importe.saldo strong {
    color: var(--dorado);
}
.cuenta-acciones {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 8px;
}
.cuenta-acciones .btn {
    font-size: 12px;
}
.estado-cuenta {
    display: inline-flex;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}
.estado-cuenta.abierta {
    background: #203328;
    color: #78ba92;
}
.estado-cuenta.pendiente_pago {
    background: #39301e;
    color: #e8bd67;
}
.estado-cuenta.cerrada {
    background: #28332d;
    color: #a3d5b4;
}
@media (max-width: 800px) {
    .cuenta-item {
        grid-template-columns: auto minmax(0, 1fr);
    }
    .cuenta-acciones {
        grid-column: 2;
        justify-content: flex-start;
    }
}
@media (max-width: 600px) {
    .cuentas-resumen {
        gap: 8px;
    }
    .cuentas-resumen .resumen-item {
        padding: 12px;
    }
    .cuentas-resumen strong {
        font-size: 23px;
    }
    .cuenta-importes {
        gap: 14px;
    }
}
@media (max-width: 380px) {
    .cuentas-resumen {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>
<div class="container">

    <a class="volver" href="../dashboard.php">
        ← Volver al Dashboard
    </a>

    <header class="encabezado-admin">
        <div>
            <h1>Cuentas</h1>
            <p class="subtitulo-admin">
                Control de consumos, pagos y cierres.
            </p>
        </div>
    </header>

    <section class="cuentas-resumen">
        <div class="resumen-item">
            <strong><?= $conteos['abierta']; ?></strong>
            <span>Abiertas</span>
        </div>
        <div class="resumen-item">
            <strong><?= $conteos['pendiente_pago']; ?></strong>
            <span>Pendientes de pago</span>
        </div>
        <div class="resumen-item">
            <strong><?= $conteos['cerrada']; ?></strong>
            <span>Cerradas</span>
        </div>
    </section>

    <section class="card">

        <h2>Cuentas registradas</h2>

        <?php if ($mensaje): ?>
            <div class="mensaje mensaje-exito" role="status">
                <?= escapar($mensaje); ?>
            </div>
        <?php endif; ?>

        <nav class="filtros-rapidos" aria-label="Filtrar cuentas">
            <a class="filtro <?= $filtro === '' ? 'activo' : ''; ?>"
               href="index.php">
                Todas (<?= $totalGeneral; ?>)
            </a>

            <?php foreach ($estados as $estado => $etiqueta): ?>
                <a class="filtro <?= $filtro === $estado ? 'activo' : ''; ?>"
                   href="?estado=<?= urlencode($estado); ?>">
                    <?= escapar($etiqueta); ?>
                    (<?= $conteos[$estado]; ?>)
                </a>
            <?php endforeach; ?>
        </nav>

        <p class="subtitulo-admin">
            <?= count($cuentas); ?> cuentas encontradas.
        </p>

        <form method="POST"
              action="../acciones_masivas.php"
              id="formMasivo">

            <input type="hidden" name="modulo" value="cuentas">
            <input type="hidden" name="csrf_token"
                   value="<?= escapar($csrfToken); ?>">

            <div class="barra-masiva">
                <label>
                    <input type="checkbox" id="seleccionarTodas">
                    Seleccionar abiertas
                </label>

                <button class="btn" type="submit"
                        name="accion" value="pendiente_pago">
                    Marcar pendientes de pago
                </button>

                <span id="contadorSeleccion"
                      class="contador-seleccion"
                      aria-live="polite">
                    0 registros seleccionados
                </span>
            </div>

            <?php if (empty($cuentas)): ?>

                <div class="estado-vacio">
                    <h3>Sin cuentas</h3>
                    <p>No hay registros para este filtro.</p>
                </div>

            <?php else: ?>

                <div class="lista-cuentas">

                <?php foreach ($cuentas as $cuenta): ?>

                    <?php
                    $idCuenta = (int) $cuenta['id_cuenta'];
                    $abierta = $cuenta['estado'] === 'abierta';
                    $fecha = strtotime($cuenta['fecha_apertura']);
                    $fechaTexto = $fecha !== false
                        ? date('d/m/Y H:i', $fecha)
                        : $cuenta['fecha_apertura'];
                    ?>

                    <article class="cuenta-item">

                        <div>
                            <?php if ($abierta): ?>
                                <input type="checkbox"
                                       name="ids[]"
                                       value="<?= $idCuenta; ?>"
                                       class="seleccionar-registro"
                                       aria-label="Seleccionar cuenta <?= $idCuenta; ?>">
                            <?php endif; ?>
                        </div>

                        <div>
                            <div class="cuenta-superior">
                                <strong class="cuenta-mesa">
                                    Mesa <?= escapar($cuenta['numero_mesa']); ?>
                                </strong>

                                <span class="estado-cuenta <?= escapar($cuenta['estado']); ?>">
                                    <?= escapar($estados[$cuenta['estado']] ?? $cuenta['estado']); ?>
                                </span>
                            </div>

                            <p class="cuenta-meta">
                                Cuenta #<?= $idCuenta; ?>
                                · <?= escapar($fechaTexto); ?>
                            </p>

                            <div class="cuenta-importes">
                                <div class="importe">
                                    <span>Consumo</span>
                                    <strong><?= dinero($cuenta['total']); ?></strong>
                                </div>

                                <div class="importe">
                                    <span>Pagado</span>
                                    <strong><?= dinero($cuenta['total_pagado']); ?></strong>
                                </div>

                                <div class="importe saldo">
                                    <span>Pendiente</span>
                                    <strong><?= dinero($cuenta['saldo']); ?></strong>
                                </div>
                            </div>
                        </div>

                        <div class="cuenta-acciones">
                            <a class="btn btn-secundario"
                               href="ver.php?id=<?= $idCuenta; ?>">
                                Ver detalle
                            </a>

                            <?php if ($cuenta['puede_cerrar']): ?>
                                <button type="button"
                                        class="btn btn-verde"
                                        data-cerrar="<?= $idCuenta; ?>">
                                    Cerrar cuenta
                                </button>
                            <?php elseif ($cuenta['estado'] !== 'cerrada'): ?>
                                <a class="btn"
                                   href="ver.php?id=<?= $idCuenta; ?>">
                                    Registrar pago
                                </a>
                            <?php endif; ?>
                        </div>

                    </article>

                <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </form>
    </section>
</div>

<form id="formCerrarCuenta"
      method="POST"
      action="cerrar.php"
      hidden>

    <input type="hidden" name="id_cuenta" id="idCuentaCerrar">
    <input type="hidden" name="csrf_token"
           value="<?= escapar($csrfToken); ?>">
</form>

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
            alert('Selecciona al menos una cuenta abierta.');
            return;
        }

        if (!confirm(
            '¿Marcar las ' + seleccionadas +
            ' cuentas seleccionadas como pendientes de pago?'
        )) {
            evento.preventDefault();
        }
    });

    document.querySelectorAll('[data-cerrar]').forEach(boton => {
        boton.addEventListener('click', function () {
            const id = Number(boton.dataset.cerrar);

            if (!Number.isSafeInteger(id) || id <= 0) {
                return;
            }

            if (!confirm(
                '¿Cerrar esta cuenta? Comprueba que todos los pagos estén registrados.'
            )) {
                return;
            }

            document.getElementById('idCuentaCerrar').value = id;
            document.getElementById('formCerrarCuenta').submit();
        });
    });

    actualizarContador();
});
</script>

</body>
</html>