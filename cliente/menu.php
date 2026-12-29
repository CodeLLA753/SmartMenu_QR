<?php

session_start();

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| FUNCIONES
|--------------------------------------------------------------------------
*/

function escapar($valor) {
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function iconoCategoria($categoria) {

    $categoria = mb_strtolower(
        (string) $categoria,
        'UTF-8'
    );

    if (
        str_contains($categoria, 'café') ||
        str_contains($categoria, 'cafe')
    ) {
        return '☕';
    }

    if (str_contains($categoria, 'bebida')) {
        return '🥤';
    }

    if (str_contains($categoria, 'postre')) {
        return '🍰';
    }

    if (str_contains($categoria, 'alimento')) {
        return '🥪';
    }

    return '🍽️';
}

/*
|--------------------------------------------------------------------------
| VALIDAR TOKEN QR
|--------------------------------------------------------------------------
*/

$token = $_GET['token'] ?? '';

if (
    !is_string($token) ||
    !preg_match('/^[a-f0-9]{64}$/i', $token)
) {
    http_response_code(400);
    die('Mesa no válida.');
}

/*
|--------------------------------------------------------------------------
| OBTENER MESA Y RESTAURANTE
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        m.id_mesa,
        m.numero_mesa,
        m.id_restaurante,
        r.nombre AS restaurante
    FROM mesas m
    INNER JOIN restaurantes r
        ON m.id_restaurante = r.id_restaurante
    WHERE m.token_qr = ?
    AND m.activa = 1
    LIMIT 1
");

$stmt->execute([$token]);

$mesa = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$mesa) {
    http_response_code(404);
    die('Mesa no encontrada.');
}

/*
|--------------------------------------------------------------------------
| CONSULTAR PRODUCTOS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        p.id_producto,
        p.nombre,
        p.descripcion,
        p.precio,
        p.imagen,
        p.controlar_stock,
        p.stock_actual,
        p.estado_manual,
        c.id_categoria,
        c.nombre AS categoria
    FROM productos p
    INNER JOIN categorias c
        ON p.id_categoria = c.id_categoria
        AND p.id_restaurante = c.id_restaurante
    WHERE p.id_restaurante = ?
    AND p.activo = 1
    AND c.activa = 1
    ORDER BY c.nombre ASC, p.nombre ASC
");

$stmt->execute([
    $mesa['id_restaurante']
]);

$productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| AGRUPAR PRODUCTOS POR CATEGORÍA
|--------------------------------------------------------------------------
*/

$categorias = [];

foreach ($productos as $producto) {

    $idCategoria = (int) $producto['id_categoria'];

    if (!isset($categorias[$idCategoria])) {

        $categorias[$idCategoria] = [
            'nombre' => $producto['categoria'],
            'productos' => []
        ];
    }

    $categorias[$idCategoria]['productos'][] = $producto;
}

$categoriaInicialId = array_key_first($categorias);

/*
|--------------------------------------------------------------------------
| CONTADOR DEL CARRITO
|--------------------------------------------------------------------------
*/

$totalCarrito = 0;

if (
    isset($_SESSION['carrito']) &&
    is_array($_SESSION['carrito'])
) {

    foreach ($_SESSION['carrito'] as $cantidad) {

        if (
            is_numeric($cantidad) &&
            (int) $cantidad > 0
        ) {
            $totalCarrito += (int) $cantidad;
        }
    }
}

/*
|--------------------------------------------------------------------------
| COMPROBAR SI HAY PEDIDOS EN SEGUIMIENTO
|--------------------------------------------------------------------------
*/

$tieneCuentaSeguimiento = false;

$idCuentaSeguimiento = (int) (
    $_SESSION['cuentas_cliente'][$mesa['id_mesa']] ?? 0
);

if ($idCuentaSeguimiento > 0) {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM pedidos p
        INNER JOIN cuentas c
            ON p.id_cuenta = c.id_cuenta
        WHERE c.id_cuenta = ?
        AND c.id_mesa = ?
    ");

    $stmt->execute([
        $idCuentaSeguimiento,
        $mesa['id_mesa']
    ]);

    $tieneCuentaSeguimiento = (int) $stmt->fetchColumn() > 0;
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
Menú | <?= escapar($mesa['restaurante']); ?>
</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/menu.css?v=2"
>

<style>

/* SEGUIMIENTO */

.barra-seguimiento {
    margin-top: 15px;
}

.barra-seguimiento .boton {
    width: 100%;
    min-height: 52px;
}

.seguimiento-disponible {
    border: 1px solid var(--dorado);
    background: #30291f;
    color: var(--dorado);
}

.seguimiento-disponible:hover {
    background: #403321;
}

</style>

</head>

<body>

<div class="contenedor">

<!-- ENCABEZADO -->

<header class="encabezado">

    <div class="logo-cafe">
        ☕
    </div>

    <h1 class="nombre-cafe">

        <?= escapar($mesa['restaurante']); ?>

    </h1>

    <p class="subtitulo">
        Bienvenido a nuestro menú digital
    </p>

    <div class="mesa">

        Mesa <?= escapar($mesa['numero_mesa']); ?>

    </div>

</header>

<!-- CARRITO -->

<section class="barra-carrito">

    <p>

        🛒 Tu carrito

        <span class="contador">

            <?= $totalCarrito; ?>

        </span>

    </p>

    <a
        class="boton"
        href="ver_carrito.php?token=<?= urlencode($token); ?>"
    >
        Ver carrito
    </a>

</section>

<!-- SEGUIMIENTO DE PEDIDOS -->

<div class="barra-seguimiento">

    <a
        class="boton boton-secundario <?= $tieneCuentaSeguimiento ? 'seguimiento-disponible' : ''; ?>"
        href="seguimiento.php?token=<?= urlencode($token); ?>"
    >

        📋 Consultar mis pedidos

    </a>

</div>

<!-- SOLICITUDES -->

<div class="acciones-cliente">

    <a
        href="solicitar.php?tipo=asistencia&token=<?= urlencode($token); ?>"
    >
        🙋 Solicitar asistencia
    </a>

    <a
        href="solicitar.php?tipo=cuenta&token=<?= urlencode($token); ?>"
    >
        📄 Solicitar cuenta
    </a>

</div>

<!-- MENÚ -->

<main class="seccion-menu">

    <h2 class="titulo-seccion">
        Nuestro menú
    </h2>

    <p class="descripcion-seccion">
        Descubre nuestros productos preparados para ti.
    </p>

    <?php if (empty($categorias)): ?>

        <div class="producto-info">

            <p>
                No hay productos disponibles por el momento.
            </p>

        </div>

    <?php else: ?>

        <nav
            class="navegacion-categorias"
            role="tablist"
            aria-label="Categorías del menú"
        >
            <?php foreach ($categorias as $idCategoria => $categoria): ?>
                <?php $categoriaActiva = (int) $idCategoria === (int) $categoriaInicialId; ?>
                <button
                    type="button"
                    id="pestana-categoria-<?= (int) $idCategoria; ?>"
                    class="pestana-categoria"
                    role="tab"
                    aria-controls="categoria-<?= (int) $idCategoria; ?>"
                    aria-selected="<?= $categoriaActiva ? 'true' : 'false'; ?>"
                    tabindex="<?= $categoriaActiva ? '0' : '-1'; ?>"
                >
                    <span aria-hidden="true"><?= iconoCategoria($categoria['nombre']); ?></span>
                    <?= escapar($categoria['nombre']); ?>
                </button>
            <?php endforeach; ?>
        </nav>

        <?php foreach ($categorias as $idCategoria => $categoria): ?>
            <?php $categoriaActiva = (int) $idCategoria === (int) $categoriaInicialId; ?>

            <section
                class="categoria"
                id="categoria-<?= (int) $idCategoria; ?>"
                role="tabpanel"
                aria-labelledby="pestana-categoria-<?= (int) $idCategoria; ?>"
                <?= $categoriaActiva ? '' : 'hidden'; ?>
            >

                <h3 class="nombre-categoria">

                    <?= iconoCategoria($categoria['nombre']); ?>

                    <?= escapar($categoria['nombre']); ?>

                </h3>

                <div class="grid-productos">

                    <?php foreach ($categoria['productos'] as $producto): ?>

                        <?php

                        $idProducto = (int) $producto['id_producto'];

                        /*
                        |--------------------------------------------------------------------------
                        | DISPONIBILIDAD
                        |--------------------------------------------------------------------------
                        */

                        $disponible =
                            $producto['estado_manual'] === 'disponible';

                        if (
                            (int) $producto['controlar_stock'] === 1 &&
                            (int) $producto['stock_actual'] <= 0
                        ) {
                            $disponible = false;
                        }

                        /*
                        |--------------------------------------------------------------------------
                        | IMAGEN
                        |--------------------------------------------------------------------------
                        */

                        $imagen = trim(
                            (string) ($producto['imagen'] ?? '')
                        );

                        $tieneImagen = false;
                        $urlImagen = '';

                        if (
                            $imagen !== '' &&
                            basename($imagen) === $imagen &&
                            preg_match(
                                '/^[a-zA-Z0-9_.-]+\.(jpg|jpeg|png|webp)$/i',
                                $imagen
                            )
                        ) {

                            $rutaImagen = __DIR__
                                . '/../assets/uploads/productos/'
                                . $imagen;

                            if (is_file($rutaImagen)) {

                                $tieneImagen = true;

                                $urlImagen =
                                    '/smartmenu_qr/assets/uploads/productos/'
                                    . rawurlencode($imagen);
                            }
                        }

                        ?>

                        <article class="producto">

                            <!-- IMAGEN -->

                            <div class="producto-imagen">

                                <?php if ($tieneImagen): ?>

                                    <img
                                        src="<?= escapar($urlImagen); ?>"
                                        alt="<?= escapar($producto['nombre']); ?>"
                                        loading="lazy"
                                    >

                                <?php else: ?>

                                    <?= iconoCategoria($categoria['nombre']); ?>

                                <?php endif; ?>

                            </div>

                            <!-- INFORMACIÓN -->

                            <div class="producto-info">

                                <h4 class="producto-nombre">

                                    <?= escapar($producto['nombre']); ?>

                                </h4>

                                <p class="producto-descripcion">

                                    <?= escapar(
                                        $producto['descripcion']
                                        ?: 'Preparado especialmente para ti.'
                                    ); ?>

                                </p>

                                <div class="producto-precio">

                                    $<?= number_format(
                                        (float) $producto['precio'],
                                        2
                                    ); ?>

                                </div>

                                <!-- DISPONIBILIDAD -->

                                <?php if ($disponible): ?>

                                    <div class="disponibilidad">

                                        ● Disponible

                                    </div>

                                <?php else: ?>

                                    <div class="disponibilidad agotado">

                                        ● Agotado

                                    </div>

                                <?php endif; ?>

                                <!-- BOTÓN AGREGAR -->

                                <?php if ($disponible): ?>

                                    <a
                                        class="boton-agregar"
                                        href="carrito.php?id=<?= $idProducto; ?>&token=<?= urlencode($token); ?>"
                                    >
                                        + Agregar al carrito
                                    </a>

                                <?php else: ?>

                                    <span
                                        class="boton-agregar boton-agotado"
                                    >
                                        No disponible
                                    </span>

                                <?php endif; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            </section>

        <?php endforeach; ?>

    <?php endif; ?>

</main>

<!-- PIE DE PÁGINA -->

<footer class="pie">

    <p>
        <?= escapar($mesa['restaurante']); ?>
    </p>

    <p>
        Menú digital impulsado por SmartMenu QR
    </p>

</footer>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const pestañas = Array.from(
        document.querySelectorAll('.pestana-categoria')
    );

    function seleccionarCategoria(pestaña, moverFoco) {

        pestañas.forEach(function (elemento) {

            const activa = elemento === pestaña;
            const panel = document.getElementById(
                elemento.getAttribute('aria-controls')
            );

            elemento.setAttribute('aria-selected', String(activa));
            elemento.setAttribute('tabindex', activa ? '0' : '-1');
            panel.hidden = !activa;
        });

        if (moverFoco) {
            pestaña.focus();
        }
    }

    pestañas.forEach(function (pestaña, indice) {

        pestaña.addEventListener('click', function () {
            seleccionarCategoria(pestaña, false);
        });

        pestaña.addEventListener('keydown', function (evento) {

            let nuevoIndice = indice;

            if (evento.key === 'ArrowRight') {
                nuevoIndice = (indice + 1) % pestañas.length;
            } else if (evento.key === 'ArrowLeft') {
                nuevoIndice = (indice - 1 + pestañas.length) % pestañas.length;
            } else if (evento.key === 'Home') {
                nuevoIndice = 0;
            } else if (evento.key === 'End') {
                nuevoIndice = pestañas.length - 1;
            } else {
                return;
            }

            evento.preventDefault();
            seleccionarCategoria(pestañas[nuevoIndice], true);
        });
    });
});
</script>

</body>

</html>