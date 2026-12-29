<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

/*
|--------------------------------------------------------------------------
| FUNCIONES
|--------------------------------------------------------------------------
*/

function escapar($valor): string
{
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| CONFIGURACIÓN
|--------------------------------------------------------------------------
*/

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

if (
    !isset($_SESSION['csrf_categorias']) ||
    !is_string($_SESSION['csrf_categorias']) ||
    $_SESSION['csrf_categorias'] === ''
) {
    $_SESSION['csrf_categorias'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_categorias'];

/*
|--------------------------------------------------------------------------
| FILTROS
|--------------------------------------------------------------------------
*/

$busqueda = $_GET['buscar'] ?? '';
$estado = $_GET['estado'] ?? 'todas';

if (!is_string($busqueda)) {
    $busqueda = '';
}

$busqueda = trim($busqueda);

if (strlen($busqueda) > 100) {
    $busqueda = substr($busqueda, 0, 100);
}

if (
    !is_string($estado) ||
    !in_array($estado, ['todas', 'activas', 'inactivas'], true)
) {
    $estado = 'todas';
}

/*
|--------------------------------------------------------------------------
| CAMBIAR ESTADO DE CATEGORÍA
|--------------------------------------------------------------------------
|
| Procesamos la acción directamente en este archivo.
| No necesitamos crear otro endpoint.
|
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $accion = $_POST['accion'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    $idCategoria = filter_input(
        INPUT_POST,
        'id_categoria',
        FILTER_VALIDATE_INT
    );

    if (
        !is_string($csrf) ||
        !hash_equals($csrfToken, $csrf)
    ) {
        http_response_code(403);
        exit('Solicitud no autorizada.');
    }

    if (
        $accion !== 'cambiar_estado' ||
        !$idCategoria ||
        $idCategoria <= 0
    ) {
        http_response_code(400);
        exit('Acción no válida.');
    }

    try {

        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT
                id_categoria,
                activa
            FROM categorias
            WHERE id_categoria = ?
              AND id_restaurante = ?
            FOR UPDATE
        ");

        $stmt->execute([
            $idCategoria,
            $idRestaurante
        ]);

        $categoria = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$categoria) {
            throw new RuntimeException(
                'La categoría no existe.'
            );
        }

        $nuevoEstado = (int) $categoria['activa'] === 1
            ? 0
            : 1;

        $stmt = $pdo->prepare("
            UPDATE categorias
            SET activa = ?
            WHERE id_categoria = ?
              AND id_restaurante = ?
        ");

        $stmt->execute([
            $nuevoEstado,
            $idCategoria,
            $idRestaurante
        ]);

        $pdo->commit();

        $_SESSION['mensaje_categorias'] = $nuevoEstado
            ? 'Categoría activada correctamente.'
            : 'Categoría desactivada correctamente.';

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'SmartMenu QR - Categorías: ' .
            $e->getMessage()
        );

        $_SESSION['mensaje_categorias'] =
            'No se pudo actualizar la categoría.';
    }

    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| CONTADORES GENERALES
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(
            SUM(CASE WHEN activa = 1 THEN 1 ELSE 0 END),
            0
        ) AS activas,
        COALESCE(
            SUM(CASE WHEN activa = 0 THEN 1 ELSE 0 END),
            0
        ) AS inactivas
    FROM categorias
    WHERE id_restaurante = ?
");

$stmt->execute([$idRestaurante]);

$resumen = $stmt->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| CONSULTAR CATEGORÍAS Y PRODUCTOS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        c.id_categoria,
        c.nombre,
        c.activa,
        COUNT(p.id_producto) AS total_productos

    FROM categorias c

    LEFT JOIN productos p
        ON p.id_categoria = c.id_categoria
       AND p.id_restaurante = c.id_restaurante

    WHERE c.id_restaurante = ?
";

$parametros = [$idRestaurante];

if ($busqueda !== '') {

    $sql .= " AND c.nombre LIKE ?";

    $parametros[] = '%' . $busqueda . '%';
}

if ($estado === 'activas') {

    $sql .= " AND c.activa = 1";

} elseif ($estado === 'inactivas') {

    $sql .= " AND c.activa = 0";
}

$sql .= "
    GROUP BY
        c.id_categoria,
        c.nombre,
        c.activa

    ORDER BY
        c.activa DESC,
        c.nombre ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);

$categorias = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| MENSAJES
|--------------------------------------------------------------------------
*/

$mensaje = $_SESSION['mensaje_categorias'] ?? '';

unset($_SESSION['mensaje_categorias']);

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Categorías | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/admin.css?v=14"
>

<style>

/* ENCABEZADO */

.categorias-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 25px;
}

.categorias-header h1 {
    margin: 0;
    font-size: clamp(25px, 4vw, 32px);
}

/* RESUMEN */

.categorias-resumen {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 25px;
}

.categorias-resumen .resumen-item {
    text-align: left;
    padding: 20px;
}

.categorias-resumen strong {
    display: block;
    font-size: 29px;
    color: var(--texto);
}

.categorias-resumen span {
    color: var(--secundario);
    font-size: 13px;
}

/* FILTROS */

.categorias-filtros {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin: 20px 0;
}

.categorias-filtros input {
    flex: 1;
    min-width: 180px;
}

.categorias-pestanas {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin-bottom: 23px;
}

.categoria-filtro {
    padding: 9px 15px;
    border: 1px solid var(--borde);
    border-radius: 25px;
    color: var(--secundario);
    font-size: 13px;
}

.categoria-filtro:hover,
.categoria-filtro.activo {
    background: #30291f;
    border-color: var(--dorado);
    color: var(--dorado);
}

/* TARJETAS */

.categorias-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 17px;
}

.categoria-card {
    min-width: 0;
    background: #25272b;
    border: 1px solid var(--borde);
    border-radius: 15px;
    padding: 21px;
    transition: border-color .2s;
}

.categoria-card:hover {
    border-color: var(--dorado);
}

.categoria-superior {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 10px;
}

.categoria-icono {
    width: 46px;
    height: 46px;
    display: flex;
    justify-content: center;
    align-items: center;
    background: #30291f;
    color: var(--dorado);
    border-radius: 12px;
    font-size: 23px;
}

.categoria-estado {
    display: inline-flex;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}

.categoria-estado.activa {
    background: #203328;
    color: #78ba92;
}

.categoria-estado.inactiva {
    background: #392326;
    color: #d77d7d;
}

.categoria-nombre {
    color: var(--texto);
    font-size: 19px;
    font-weight: 700;
    margin: 20px 0 8px;
    overflow-wrap: anywhere;
}

.categoria-productos {
    color: var(--secundario);
    font-size: 13px;
    margin-bottom: 20px;
}

.categoria-acciones {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 9px;
}

.categoria-acciones form {
    margin: 0;
}

.categoria-acciones .btn {
    width: 100%;
    min-height: 43px;
    padding: 10px;
    font-size: 12px;
}

/* ESTADO VACÍO */

.categorias-vacias {
    text-align: center;
    padding: 45px 20px;
    color: var(--secundario);
}

.categorias-vacias h3 {
    color: var(--texto);
}

/* RESPONSIVE */

@media (max-width: 1100px) {

    .categorias-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 700px) {

    .categorias-grid {
        grid-template-columns: 1fr;
    }

    .categorias-filtros {
        flex-direction: column;
        align-items: stretch;
    }

    .categorias-filtros input,
    .categorias-filtros button {
        width: 100%;
    }

    .categoria-card {
        padding: 18px;
    }
}

@media (max-width: 420px) {

    .categorias-resumen {
        grid-template-columns: 1fr;
    }

    .categorias-resumen .resumen-item {
        padding: 15px;
    }
}

</style>

</head>

<body>

<div class="container">

    <a
        class="volver"
        href="../dashboard.php"
    >
        ← Volver al Dashboard
    </a>

    <!-- ENCABEZADO -->

    <header class="categorias-header">

        <div>

            <h1>Categorías</h1>

            <p class="subtitulo-admin">
                Organiza las secciones del menú digital.
            </p>

        </div>

        <a
            class="btn"
            href="crear.php"
        >
            + Agregar categoría
        </a>

    </header>

    <!-- RESUMEN -->

    <section class="categorias-resumen">

        <div class="resumen-item">

            <strong>
                <?= (int) $resumen['total']; ?>
            </strong>

            <span>Total de categorías</span>

        </div>

        <div class="resumen-item">

            <strong>
                <?= (int) $resumen['activas']; ?>
            </strong>

            <span>Activas</span>

        </div>

        <div class="resumen-item">

            <strong>
                <?= (int) $resumen['inactivas']; ?>
            </strong>

            <span>Inactivas</span>

        </div>

    </section>

    <!-- PANEL PRINCIPAL -->

    <section class="card">

        <h2>Catálogo de categorías</h2>

        <?php if ($mensaje): ?>

            <div
                class="mensaje mensaje-exito"
                role="status"
            >
                <?= escapar($mensaje); ?>
            </div>

        <?php endif; ?>

        <!-- BUSCADOR -->

        <form
            method="GET"
            class="categorias-filtros"
        >

            <input
                type="search"
                name="buscar"
                placeholder="Buscar categoría..."
                value="<?= escapar($busqueda); ?>"
                aria-label="Buscar categoría"
            >

            <input
                type="hidden"
                name="estado"
                value="<?= escapar($estado); ?>"
            >

            <button
                type="submit"
                class="btn"
            >
                Buscar
            </button>

            <a
                class="btn btn-secundario"
                href="index.php"
            >
                Limpiar
            </a>

        </form>

        <!-- FILTROS DE ESTADO -->

        <nav
            class="categorias-pestanas"
            aria-label="Filtrar categorías"
        >

            <a
                class="categoria-filtro <?= $estado === 'todas' ? 'activo' : ''; ?>"
                href="?estado=todas&buscar=<?= urlencode($busqueda); ?>"
            >
                Todas
            </a>

            <a
                class="categoria-filtro <?= $estado === 'activas' ? 'activo' : ''; ?>"
                href="?estado=activas&buscar=<?= urlencode($busqueda); ?>"
            >
                Activas
            </a>

            <a
                class="categoria-filtro <?= $estado === 'inactivas' ? 'activo' : ''; ?>"
                href="?estado=inactivas&buscar=<?= urlencode($busqueda); ?>"
            >
                Inactivas
            </a>

        </nav>

        <p class="subtitulo-admin">
            <?= count($categorias); ?> categorías encontradas.
        </p>

        <!-- LISTADO -->

        <?php if (empty($categorias)): ?>

            <div class="categorias-vacias">

                <h3>No hay categorías</h3>

                <p>
                    No encontramos categorías con los filtros seleccionados.
                </p>

                <a
                    class="btn"
                    href="crear.php"
                >
                    Agregar categoría
                </a>

            </div>

        <?php else: ?>

            <div class="categorias-grid">

                <?php foreach ($categorias as $categoria): ?>

                    <?php

                    $idCategoria = (int) $categoria['id_categoria'];

                    $activa = (int) $categoria['activa'] === 1;

                    $totalProductos = (int) $categoria['total_productos'];

                    ?>

                    <article class="categoria-card">

                        <!-- ENCABEZADO -->

                        <div class="categoria-superior">

                            <div
                                class="categoria-icono"
                                aria-hidden="true"
                            >
                                ▦
                            </div>

                            <span
                                class="categoria-estado <?= $activa ? 'activa' : 'inactiva'; ?>"
                            >
                                <?= $activa ? 'Activa' : 'Inactiva'; ?>
                            </span>

                        </div>

                        <!-- INFORMACIÓN -->

                        <h3 class="categoria-nombre">
                            <?= escapar($categoria['nombre']); ?>
                        </h3>

                        <p class="categoria-productos">

                            <?= $totalProductos; ?>

                            <?= $totalProductos === 1
                                ? 'producto registrado'
                                : 'productos registrados'; ?>

                        </p>

                        <!-- ACCIONES -->

                        <div class="categoria-acciones">

                            <a
                                class="btn btn-secundario"
                                href="editar.php?id=<?= $idCategoria; ?>"
                            >
                                Editar
                            </a>

                            <form
                                method="POST"
                                action="index.php"
                                onsubmit="return confirm('¿Cambiar el estado de esta categoría?');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= escapar($csrfToken); ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id_categoria"
                                    value="<?= $idCategoria; ?>"
                                >

                                <input
                                    type="hidden"
                                    name="accion"
                                    value="cambiar_estado"
                                >

                                <button
                                    type="submit"
                                    class="btn <?= $activa ? 'btn-rojo' : 'btn-verde'; ?>"
                                >
                                    <?= $activa ? 'Desactivar' : 'Activar'; ?>
                                </button>

                            </form>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</div>

</body>

</html>