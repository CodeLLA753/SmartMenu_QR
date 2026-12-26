<?php

require_once '../../config/auth.php';
require_once '../../config/database.php';

$idRestaurante = $_SESSION['usuario']['id_restaurante'];

if (!isset($_GET['id'])) {
    header('Location: index.php');
    exit;
}

$idProducto = (int) $_GET['id'];

$stmt = $pdo->prepare("
    SELECT *
    FROM productos
    WHERE id_producto = ?
    AND id_restaurante = ?
");

$stmt->execute([
    $idProducto,
    $idRestaurante
]);

$producto = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$producto) {
    die('Producto no encontrado');
}

$stmt = $pdo->prepare("
    SELECT id_categoria, nombre
    FROM categorias
    WHERE id_restaurante = ?
    ORDER BY nombre
");

$stmt->execute([$idRestaurante]);

$categorias = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $sql = "
        UPDATE productos
        SET
            id_categoria = ?,
            nombre = ?,
            descripcion = ?,
            precio = ?,
            controlar_stock = ?,
            stock_actual = ?,
            stock_minimo = ?,
            estado_manual = ?,
            activo = ?
        WHERE id_producto = ?
        AND id_restaurante = ?
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $_POST['id_categoria'],
        trim($_POST['nombre']),
        trim($_POST['descripcion']),
        $_POST['precio'],
        isset($_POST['controlar_stock']) ? 1 : 0,
        $_POST['stock_actual'],
        $_POST['stock_minimo'],
        $_POST['estado_manual'],
        isset($_POST['activo']) ? 1 : 0,
        $idProducto,
        $idRestaurante
    ]);

    header('Location: index.php');
    exit;
}

?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Editar Producto</title>
<link rel="stylesheet" href="/smartmenu_qr/assets/css/style.css">
</head>
<body>

<div class="container">

<h1>✏️ Editar Producto</h1>

<p>
<a href="index.php">← Volver</a>
</p>

<div class="card">

<form method="POST">

<p>
Nombre<br>
<input
type="text"
name="nombre"
value="<?= htmlspecialchars($producto['nombre']); ?>"
required>
</p>

<p>
Categoría<br>

<select name="id_categoria">

<?php foreach($categorias as $categoria): ?>

<option
value="<?= $categoria['id_categoria']; ?>"
<?= $categoria['id_categoria'] == $producto['id_categoria'] ? 'selected' : ''; ?>>

<?= htmlspecialchars($categoria['nombre']); ?>

</option>

<?php endforeach; ?>

</select>

</p>

<p>
Descripción<br>

<textarea
name="descripcion"
rows="4"><?= htmlspecialchars($producto['descripcion']); ?></textarea>

</p>

<p>
Precio<br>

<input
type="number"
step="0.01"
name="precio"
value="<?= $producto['precio']; ?>"
required>

</p>

<p>

<label>

<input
type="checkbox"
name="controlar_stock"
<?= $producto['controlar_stock'] ? 'checked' : ''; ?>>

Controlar stock

</label>

</p>

<p>
Stock actual<br>

<input
type="number"
name="stock_actual"
value="<?= $producto['stock_actual']; ?>">

</p>

<p>
Stock mínimo<br>

<input
type="number"
name="stock_minimo"
value="<?= $producto['stock_minimo']; ?>">

</p>

<p>

Estado manual<br>

<select name="estado_manual">

<option
value="disponible"
<?= $producto['estado_manual'] === 'disponible' ? 'selected' : ''; ?>>

Disponible

</option>

<option
value="agotado"
<?= $producto['estado_manual'] === 'agotado' ? 'selected' : ''; ?>>

Agotado

</option>

</select>

</p>

<p>

<label>

<input
type="checkbox"
name="activo"
<?= $producto['activo'] ? 'checked' : ''; ?>>

Producto activo

</label>

</p>

<button
class="btn"
type="submit">

💾 Guardar Cambios

</button>

</form>

</div>

</div>

</body>
</html>