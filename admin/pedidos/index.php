<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';
require_once __DIR__ . '/limpieza.php';

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

if (!isset($_SESSION['csrf_masivas'])) {
    $_SESSION['csrf_masivas'] = bin2hex(random_bytes(32));
}

$mensaje = $_SESSION['mensaje_masivo'] ?? '';
$claseMensaje = $_SESSION['mensaje_masivo_tipo'] ?? 'mensaje-exito';
unset($_SESSION['mensaje_masivo']);
unset($_SESSION['mensaje_masivo_tipo']);

$stmt = $pdo->prepare("
    SELECT limpieza_automatica, dias_retencion
    FROM configuracion_limpieza_pedidos
    WHERE id_restaurante = ?
");

$stmt->execute([$idRestaurante]);

$configuracionLimpieza = $stmt->fetch(PDO::FETCH_ASSOC) ?: [
    'limpieza_automatica' => 0,
    'dias_retencion' => 90
];

$pedidosEliminadosAutomaticamente = 0;

if ((int) $configuracionLimpieza['limpieza_automatica'] === 1) {

    try {

        for ($lote = 0; $lote < 10; $lote++) {

            $stmt = $pdo->prepare("
                SELECT p.id_pedido
                FROM pedidos p
                INNER JOIN cuentas c
                    ON p.id_cuenta = c.id_cuenta
                INNER JOIN mesas m
                    ON c.id_mesa = m.id_mesa
                WHERE m.id_restaurante = ?
                AND c.estado = 'cerrada'
                AND p.estado IN ('entregado', 'cancelado')
                AND p.fecha_pedido < DATE_SUB(NOW(), INTERVAL ? DAY)
                ORDER BY p.fecha_pedido ASC, p.id_pedido ASC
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

            $pedidosEliminadosAutomaticamente += eliminarPedidosTerminados(
                $pdo,
                $idRestaurante,
                $idsAntiguos
            );

            if (count($idsAntiguos) < 500) {
                break;
            }
        }

        if ($pedidosEliminadosAutomaticamente > 0) {
            $mensaje = sprintf(
                'Limpieza automática: se eliminaron %d pedidos antiguos.',
                $pedidosEliminadosAutomaticamente
            );
        }

    } catch (Throwable $e) {

        error_log(
            'SmartMenu QR - Limpieza automática de pedidos: ' .
            $e->getMessage()
        );

        $mensaje = 'No se pudo completar la limpieza automática de pedidos.';
        $claseMensaje = 'mensaje-error';
    }
}

$estados = [
    'pendiente',
    'preparando',
    'listo',
    'entregado',
    'cancelado'
];

$filtro = $_GET['estado'] ?? '';

if (!in_array($filtro, $estados, true)) {
    $filtro = '';
}

$sql = "
    SELECT
        p.id_pedido,
        p.codigo_pedido,
        p.estado,
        p.total,
        p.fecha_pedido,
        m.numero_mesa
    FROM pedidos p
    INNER JOIN cuentas c
        ON p.id_cuenta = c.id_cuenta
    INNER JOIN mesas m
        ON c.id_mesa = m.id_mesa
    WHERE m.id_restaurante = ?
";

$parametros = [$idRestaurante];

if ($filtro !== '') {
    $sql .= " AND p.estado = ?";
    $parametros[] = $filtro;
}

$sql .= " ORDER BY p.fecha_pedido DESC, p.id_pedido DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);

$pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Pedidos | SmartMenu QR</title>

<link rel="stylesheet" href="/smartmenu_qr/assets/css/admin.css?v=3">

<style>

.herramientas {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin: 20px 0;
}

.herramientas button {
    border: none;
    padding: 11px 16px;
    border-radius: 8px;
    background: #0d6efd;
    color: white;
    cursor: pointer;
}

.herramientas button:hover {
    opacity: .85;
}

.herramientas .btn-rojo {
    background: #4a292d;
    color: #f1aaaa;
    border: 1px solid #704047;
}

.herramientas .btn-rojo:hover {
    background: #60343a;
    color: #fff;
}

.configuracion-limpieza p {
    color: var(--secundario);
}

.configuracion-limpieza h2 {
    margin-top: 0;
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

.tabla-responsive {
    overflow-x: auto;
}

.nota-eliminar {
    color: var(--secundario);
    font-size: 12px;
}

.filtros {
    margin: 20px 0;
}

.filtros select {
    padding: 10px;
    border-radius: 8px;
}

@media(max-width:600px) {
    .herramientas button {
        width: 100%;
    }

    .formulario-limpieza {
        align-items: stretch;
        flex-direction: column;
    }

    .campo-retencion input {
        width: 100%;
    }
}

</style>

</head>

<body>

<div class="container">

<h1>📋 Administración de Pedidos</h1>

<p>
<a href="../dashboard.php">← Volver al Dashboard</a>
</p>

<?php if ($mensaje): ?>

<div class="mensaje <?= escapar($claseMensaje); ?>" role="status">
    <?= escapar($mensaje); ?>
</div>

<?php endif; ?>

<section class="card configuracion-limpieza">

    <h2>Limpieza automática</h2>

    <p>
        La limpieza se ejecuta al abrir este panel y solo elimina pedidos
        entregados o cancelados de cuentas cerradas.
    </p>

    <form
        method="POST"
        action="configurar_limpieza.php"
        class="formulario-limpieza"
    >
        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapar($_SESSION['csrf_masivas']); ?>"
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

<div class="card">

<h2>Pedidos registrados</h2>

<form method="GET" class="filtros">

<label for="estado">Filtrar por estado:</label>

<select name="estado" id="estado">

<option value="">Todos los pedidos</option>

<?php foreach ($estados as $estado): ?>

<option
    value="<?= escapar($estado); ?>"
    <?= $filtro === $estado ? 'selected' : ''; ?>
>
    <?= ucfirst($estado); ?>
</option>

<?php endforeach; ?>

</select>

<button class="btn" type="submit">Filtrar</button>

</form>

<p>
<strong>
<?= count($pedidos); ?>
</strong>
pedidos encontrados.
</p>

<form
    method="POST"
    action="../acciones_masivas.php"
    id="formMasivo"
>

<input type="hidden" name="modulo" value="pedidos">

<input
    type="hidden"
    name="csrf_token"
    value="<?= escapar($_SESSION['csrf_masivas']); ?>"
>

<div class="herramientas">

<button type="submit" name="accion" value="preparando">
    Preparando
</button>

<button type="submit" name="accion" value="listo">
    Listo
</button>

<button type="submit" name="accion" value="entregado">
    Entregado
</button>

<button type="submit" name="accion" value="cancelado"
        style="background:#dc3545;">
    Cancelar pendientes
</button>

<button
    type="submit"
    name="accion"
    value="eliminar"
    class="btn btn-rojo"
    formaction="eliminar_masivo.php"
    data-confirm-message="¿Eliminar permanentemente los {cantidad} pedidos seleccionados? Esta acción no se puede deshacer."
>
    Eliminar seleccionados
</button>

</div>

<p class="nota-eliminar">
    Solo se permiten borrar pedidos entregados o cancelados de cuentas cerradas.
</p>

<p id="contadorSeleccion" aria-live="polite">
0 registros seleccionados
</p>

<div class="tabla-responsive">

<table>

<thead>

<tr>
    <th>
        <input
            type="checkbox"
            id="seleccionarTodas"
            aria-label="Seleccionar todos"
        >
    </th>
    <th>Código</th>
    <th>Mesa</th>
    <th>Total</th>
    <th>Estado</th>
    <th>Fecha</th>
    <th>Acciones</th>
</tr>

</thead>

<tbody>

<?php if (empty($pedidos)): ?>

<tr>
<td colspan="7">No hay pedidos registrados.</td>
</tr>

<?php else: ?>

<?php foreach ($pedidos as $pedido): ?>

<tr>

<td>
<input
    type="checkbox"
    class="seleccionar-registro"
    name="ids[]"
    value="<?= (int) $pedido['id_pedido']; ?>"
    aria-label="Seleccionar pedido"
>
</td>

<td><?= escapar($pedido['codigo_pedido']); ?></td>

<td>Mesa <?= escapar($pedido['numero_mesa']); ?></td>

<td>
$<?= number_format((float) $pedido['total'], 2); ?>
</td>

<td>
<?= ucfirst(escapar($pedido['estado'])); ?>
</td>

<td><?= escapar($pedido['fecha_pedido']); ?></td>

<td>
<a
    class="btn"
    href="ver.php?id=<?= (int) $pedido['id_pedido']; ?>"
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

</form>

</div>

</div>

<script src="/smartmenu_qr/assets/js/seleccion_masiva.js?v=2"></script>

</body>
</html>