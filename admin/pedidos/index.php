<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

if (!isset($_SESSION['csrf_masivas'])) {
    $_SESSION['csrf_masivas'] = bin2hex(random_bytes(32));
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

$mensaje = $_SESSION['mensaje_masivo'] ?? '';
unset($_SESSION['mensaje_masivo']);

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

<link rel="stylesheet" href="/smartmenu_qr/assets/css/style.css">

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

.tabla-responsive {
    overflow-x: auto;
}

.mensaje {
    background: #d1e7dd;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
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
}

</style>

</head>

<body>

<div class="container">

<h1>📋 Administración de Pedidos</h1>

<p>
<a href="../dashboard.php">← Volver al Dashboard</a>
</p>

<div class="card">

<h2>Pedidos registrados</h2>

<?php if ($mensaje): ?>

<div class="mensaje">
    <?= escapar($mensaje); ?>
</div>

<?php endif; ?>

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

</div>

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

<script src="/smartmenu_qr/assets/js/seleccion_masiva.js"></script>

</body>
</html>