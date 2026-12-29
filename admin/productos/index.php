<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

/* FUNCIONES */

function escapar($valor): string {
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function dinero($valor): string {
    return '$' . number_format((float) $valor, 2);
}

/* CONSULTAR CATEGORÍAS */

$stmt = $pdo->prepare("
    SELECT
        id_categoria,
        nombre
    FROM categorias
    WHERE id_restaurante = ?
    ORDER BY nombre ASC
");

$stmt->execute([$idRestaurante]);

$categorias = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* FILTROS */

$busqueda = trim((string) ($_GET['buscar'] ?? ''));

$idCategoria = filter_input(
    INPUT_GET,
    'categoria',
    FILTER_VALIDATE_INT
);

$disponibilidad = $_GET['disponibilidad'] ?? '';

if (!in_array(
    $disponibilidad,
    ['', 'disponible', 'agotado', 'inactivo'],
    true
)) {
    $disponibilidad = '';
}

/* CONSULTAR PRODUCTOS */

$sql = "
    SELECT
        p.id_producto,
        p.nombre,
        p.descripcion,
        p.precio,
        p.imagen,
        p.controlar_stock,
        p.stock_actual,
        p.stock_minimo,
        p.estado_manual,
        p.activo,
        c.nombre AS categoria
    FROM productos p
    INNER JOIN categorias c
        ON p.id_categoria = c.id_categoria
        AND p.id_restaurante = c.id_restaurante
    WHERE p.id_restaurante = ?
";

$parametros = [$idRestaurante];

if ($busqueda !== '') {
    $sql .= " AND p.nombre LIKE ?";
    $parametros[] = '%' . $busqueda . '%';
}

if ($idCategoria && $idCategoria > 0) {
    $sql .= " AND p.id_categoria = ?";
    $parametros[] = $idCategoria;
}

if ($disponibilidad === 'inactivo') {

    $sql .= " AND p.activo = 0";

} elseif ($disponibilidad === 'agotado') {

    $sql .= "
        AND p.activo = 1
        AND (
            p.estado_manual = 'agotado'
            OR (
                p.controlar_stock = 1
                AND p.stock_actual = 0
            )
        )
    ";

} elseif ($disponibilidad === 'disponible') {

    $sql .= "
        AND p.activo = 1
        AND p.estado_manual = 'disponible'
        AND (
            p.controlar_stock = 0
            OR p.stock_actual > 0
        )
    ";
}

$sql .= " ORDER BY p.nombre ASC, p.id_producto DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);

$productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* CONTADORES GENERALES */

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(
            CASE
                WHEN activo = 1
                AND estado_manual = 'disponible'
                AND (
                    controlar_stock = 0
                    OR stock_actual > 0
                )
                THEN 1 ELSE 0
            END
        ), 0) AS disponibles,
        COALESCE(SUM(
            CASE
                WHEN activo = 1
                AND (
                    estado_manual = 'agotado'
                    OR (
                        controlar_stock = 1
                        AND stock_actual = 0
                    )
                )
                THEN 1 ELSE 0
            END
        ), 0) AS agotados,
        COALESCE(SUM(
            CASE
                WHEN activo = 0
                THEN 1 ELSE 0
            END
        ), 0) AS inactivos
    FROM productos
    WHERE id_restaurante = ?
");

$stmt->execute([$idRestaurante]);

$resumen = $stmt->fetch(PDO::FETCH_ASSOC);

/* MENSAJES */

$mensaje = $_SESSION['mensaje_productos'] ?? '';
unset($_SESSION['mensaje_productos']);

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Productos | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/admin.css?v=7"
>

<style>

/* ENCABEZADO */

.productos-encabezado {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.productos-encabezado h1 {
    margin: 0;
}

/* RESUMEN */

.productos-resumen {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin: 25px 0;
}

.productos-resumen .resumen-item {
    text-align: left;
}

.productos-resumen strong {
    display: block;
    font-size: 29px;
    color: var(--texto);
}

.productos-resumen span {
    color: var(--secundario);
    font-size: 13px;
}

/* FILTROS */

.productos-filtros {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin: 20px 0 25px;
}

.productos-filtros input {
    flex: 1;
    min-width: 180px;
}

.productos-filtros select {
    min-width: 160px;
}

/* TARJETAS */

.productos-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}

.producto-card {
    min-width: 0;
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 16px;
    overflow: hidden;
    transition: border-color .2s;
}

.producto-card:hover {
    border-color: var(--dorado);
}

.producto-imagen {
    height: 170px;
    background: #292b30;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 48px;
    overflow: hidden;
}

.producto-imagen img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.producto-contenido {
    padding: 20px;
}

.producto-categoria {
    color: var(--dorado);
    font-size: 12px;
    margin-bottom: 9px;
}

.producto-nombre {
    font-size: 18px;
    font-weight: 700;
    margin: 0 0 8px;
    color: var(--texto);
}

.producto-descripcion {
    color: var(--secundario);
    font-size: 13px;
    line-height: 1.6;
    min-height: 42px;
    margin-bottom: 15px;
}

.producto-precio {
    font-size: 23px;
    font-weight: 700;
    color: var(--dorado);
    margin-bottom: 15px;
}

.producto-info {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 18px;
}

.producto-etiqueta {
    display: inline-flex;
    align-items: center;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}

.etiqueta-disponible {
    background: #203328;
    color: #78ba92;
}

.etiqueta-agotado {
    background: #392326;
    color: #d77d7d;
}

.etiqueta-inactivo {
    background: #303238;
    color: #a1a1a6;
}

.etiqueta-stock {
    background: #30291f;
    color: #c59d65;
}

.producto-acciones {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
}

.producto-acciones .btn {
    flex: 1;
}

/* RESPONSIVE */

@media(max-width: 1100px) {
    .productos-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 750px) {
    .productos-resumen {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width: 600px) {
    .productos-grid {
        grid-template-columns: 1fr;
    }

    .producto-imagen {
        height: 190px;
    }

    .productos-filtros {
        flex-direction: column;
    }

    .productos-filtros input,
    .productos-filtros select,
    .productos-filtros button {
        width: 100%;
    }
}

</style>

</head>

<body>

<div class="container">

    <a class="volver" href="../dashboard.php">
        ← Volver al Dashboard
    </a>

    <!-- ENCABEZADO -->

    <header class="productos-encabezado">

        <div>

            <h1>Productos</h1>

            <p class="subtitulo-admin">
                Administra el menú de tu restaurante.
            </p>

        </div>

        <a
            class="btn"
            href="crear.php"
        >
            + Agregar producto
        </a>

    </header>

    <!-- RESUMEN -->

    <section class="productos-resumen">

        <div class="resumen-item">
            <strong><?= (int) $resumen['total']; ?></strong>
            <span>Total de productos</span>
        </div>

        <div class="resumen-item">
            <strong><?= (int) $resumen['disponibles']; ?></strong>
            <span>Disponibles</span>
        </div>

        <div class="resumen-item">
            <strong><?= (int) $resumen['agotados']; ?></strong>
            <span>Agotados</span>
        </div>

        <div class="resumen-item">
            <strong><?= (int) $resumen['inactivos']; ?></strong>
            <span>Inactivos</span>
        </div>

    </section>

    <!-- PANEL -->

    <section class="card">

        <h2>Catálogo de productos</h2>

        <!-- FILTROS -->

        <form
            method="GET"
            class="productos-filtros"
        >

            <input
                type="search"
                name="buscar"
                placeholder="Buscar producto..."
                value="<?= escapar($busqueda); ?>"
                aria-label="Buscar producto"
            >

            <select
                name="categoria"
                aria-label="Filtrar por categoría"
            >

                <option value="">
                    Todas las categorías
                </option>

                <?php foreach ($categorias as $categoria): ?>

                    <option
                        value="<?= (int) $categoria['id_categoria']; ?>"
                        <?= $idCategoria == $categoria['id_categoria']
                            ? 'selected'
                            : ''; ?>
                    >
                        <?= escapar($categoria['nombre']); ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <select
                name="disponibilidad"
                aria-label="Filtrar por disponibilidad"
            >

                <option value="">Todos los estados</option>

                <option value="disponible"
                    <?= $disponibilidad === 'disponible' ? 'selected' : ''; ?>>
                    Disponibles
                </option>

                <option value="agotado"
                    <?= $disponibilidad === 'agotado' ? 'selected' : ''; ?>>
                    Agotados
                </option>

                <option value="inactivo"
                    <?= $disponibilidad === 'inactivo' ? 'selected' : ''; ?>>
                    Inactivos
                </option>

            </select>

            <button class="btn" type="submit">
                Buscar
            </button>

        </form>

        <p class="subtitulo-admin">
            <?= count($productos); ?> productos encontrados.
        </p>

        <!-- PRODUCTOS -->

        <?php if (empty($productos)): ?>

            <div class="estado-vacio">

                <h3>No hay productos</h3>

                <p>
                    No se encontraron productos con los filtros seleccionados.
                </p>

            </div>

        <?php else: ?>

            <div class="productos-grid">

                <?php foreach ($productos as $producto): ?>

                    <?php

                    $idProducto = (int) $producto['id_producto'];

                    $activo = (int) $producto['activo'] === 1;

                    $disponible =
                        $activo &&
                        $producto['estado_manual'] === 'disponible' &&
                        (
                            (int) $producto['controlar_stock'] === 0 ||
                            (int) $producto['stock_actual'] > 0
                        );

                    $imagen = trim(
                        (string) ($producto['imagen'] ?? '')
                    );

                    $urlImagen = '';
                    $tieneImagen = false;

                    if (
                        $imagen !== '' &&
                        basename($imagen) === $imagen &&
                        preg_match(
                            '/^[a-zA-Z0-9_.-]+\.(jpg|jpeg|png|webp)$/i',
                            $imagen
                        )
                    ) {

                        $rutaImagen = __DIR__
                            . '/../../assets/uploads/productos/'
                            . $imagen;

                        if (is_file($rutaImagen)) {

                            $tieneImagen = true;

                            $urlImagen =
                                '/smartmenu_qr/assets/uploads/productos/'
                                . rawurlencode($imagen);
                        }
                    }

                    ?>

                    <article class="producto-card">

                        <!-- IMAGEN -->

                        <div class="producto-imagen">

                            <?php if ($tieneImagen): ?>

                                <img
                                    src="<?= escapar($urlImagen); ?>"
                                    alt="<?= escapar($producto['nombre']); ?>"
                                    loading="lazy"
                                >

                            <?php else: ?>

                                📦

                            <?php endif; ?>

                        </div>

                        <!-- INFORMACIÓN -->

                        <div class="producto-contenido">

                            <div class="producto-categoria">
                                <?= escapar($producto['categoria']); ?>
                            </div>

                            <h3 class="producto-nombre">
                                <?= escapar($producto['nombre']); ?>
                            </h3>

                            <p class="producto-descripcion">
                                <?= escapar(
                                    $producto['descripcion']
                                    ?: 'Sin descripción.'
                                ); ?>
                            </p>

                            <div class="producto-precio">
                                <?= dinero($producto['precio']); ?>
                            </div>

                            <!-- ESTADOS -->

                            <div class="producto-info">

                                <?php if (!$activo): ?>

                                    <span class="producto-etiqueta etiqueta-inactivo">
                                        Inactivo
                                    </span>

                                <?php elseif ($disponible): ?>

                                    <span class="producto-etiqueta etiqueta-disponible">
                                        Disponible
                                    </span>

                                <?php else: ?>

                                    <span class="producto-etiqueta etiqueta-agotado">
                                        Agotado
                                    </span>

                                <?php endif; ?>

                                <?php if ((int) $producto['controlar_stock'] === 1): ?>

                                    <span class="producto-etiqueta etiqueta-stock">
                                        Stock: <?= (int) $producto['stock_actual']; ?>
                                    </span>

                                <?php endif; ?>

                            </div>

                            <!-- ACCIONES -->

                            <div class="producto-acciones">

                                <a
                                    class="btn btn-secundario"
                                    href="editar.php?id=<?= $idProducto; ?>"
                                >
                                    Editar
                                </a>

                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</div>

</body>

</html>