<?php
/*
 * SMARTMENU QR
 * Dashboard administrativo
 * PHP 8.2 + MySQL + PDO
 */

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';

/* =====================================================
   FUNCIONES
===================================================== */

function escapar($valor): string
{
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function consultarNumero(
    PDO $pdo,
    string $sql,
    int $idRestaurante
): int {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$idRestaurante]);

    return (int) $stmt->fetchColumn();
}

/* =====================================================
   USUARIO Y RESTAURANTE
===================================================== */

$usuario = $_SESSION['usuario'];

$idRestaurante = (int) $usuario['id_restaurante'];

$stmt = $pdo->prepare("
    SELECT nombre
    FROM restaurantes
    WHERE id_restaurante = ?
    LIMIT 1
");

$stmt->execute([$idRestaurante]);

$nombreRestaurante = $stmt->fetchColumn();

if (!$nombreRestaurante) {
    $nombreRestaurante = 'SmartMenu QR';
}

/* =====================================================
   ESTADÍSTICAS
===================================================== */

// Categorías
$totalCategorias = consultarNumero(
    $pdo,
    "SELECT COUNT(*)
     FROM categorias
     WHERE id_restaurante = ?",
    $idRestaurante
);

// Productos
$totalProductos = consultarNumero(
    $pdo,
    "SELECT COUNT(*)
     FROM productos
     WHERE id_restaurante = ?",
    $idRestaurante
);

// Mesas
$totalMesas = consultarNumero(
    $pdo,
    "SELECT COUNT(*)
     FROM mesas
     WHERE id_restaurante = ?",
    $idRestaurante
);

// Pedidos pendientes
$totalPedidos = consultarNumero(
    $pdo,
    "SELECT COUNT(*)
     FROM pedidos p
     INNER JOIN cuentas c
         ON p.id_cuenta = c.id_cuenta
     INNER JOIN mesas m
         ON c.id_mesa = m.id_mesa
     WHERE m.id_restaurante = ?
     AND p.estado = 'pendiente'",
    $idRestaurante
);

// Solicitudes pendientes
$totalSolicitudes = consultarNumero(
    $pdo,
    "SELECT COUNT(*)
     FROM solicitudes s
     INNER JOIN cuentas c
         ON s.id_cuenta = c.id_cuenta
     INNER JOIN mesas m
         ON c.id_mesa = m.id_mesa
     WHERE m.id_restaurante = ?
     AND s.estado = 'pendiente'",
    $idRestaurante
);

// Notificaciones sin leer
$totalNotificaciones = consultarNumero(
    $pdo,
    "SELECT COUNT(*)
     FROM notificaciones
     WHERE id_restaurante = ?
     AND leida = 0",
    $idRestaurante
);

// Cuentas abiertas
$totalCuentas = consultarNumero(
    $pdo,
    "SELECT COUNT(*)
     FROM cuentas c
     INNER JOIN mesas m
         ON c.id_mesa = m.id_mesa
     WHERE m.id_restaurante = ?
     AND c.estado = 'abierta'",
    $idRestaurante
);

// Consumo acumulado
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(c.total), 0)
    FROM cuentas c
    INNER JOIN mesas m
        ON c.id_mesa = m.id_mesa
    WHERE m.id_restaurante = ?
");

$stmt->execute([$idRestaurante]);

$totalConsumo = (float) $stmt->fetchColumn();

/* =====================================================
   MENÚ
===================================================== */

$modulos = [
    [
        'nombre' => 'Dashboard',
        'icono' => '⌂',
        'url' => 'dashboard.php'
    ],
    [
        'nombre' => 'Categorías',
        'icono' => '▦',
        'url' => 'categorias/index.php'
    ],
    [
        'nombre' => 'Productos',
        'icono' => '◈',
        'url' => 'productos/index.php'
    ],
    [
        'nombre' => 'Mesas',
        'icono' => '▤',
        'url' => 'mesas/index.php'
    ],
    [
        'nombre' => 'Pedidos',
        'icono' => '▣',
        'url' => 'pedidos/index.php'
    ],
    [
        'nombre' => 'Solicitudes',
        'icono' => '◎',
        'url' => 'solicitudes/index.php'
    ],
    [
        'nombre' => 'Notificaciones',
        'icono' => '◉',
        'url' => 'notificaciones/index.php'
    ],
    [
        'nombre' => 'Cuentas',
        'icono' => '◇',
        'url' => 'cuentas/index.php'
    ]
];

$tarjetas = [
    [
        'titulo' => 'Categorías',
        'valor' => $totalCategorias,
        'icono' => '▦',
        'id' => 'totalCategorias',
        'url' => 'categorias/index.php'
    ],
    [
        'titulo' => 'Productos',
        'valor' => $totalProductos,
        'icono' => '◈',
        'id' => 'totalProductos',
        'url' => 'productos/index.php'
    ],
    [
        'titulo' => 'Mesas',
        'valor' => $totalMesas,
        'icono' => '▤',
        'id' => 'totalMesas',
        'url' => 'mesas/index.php'
    ],
    [
        'titulo' => 'Pedidos pendientes',
        'valor' => $totalPedidos,
        'icono' => '▣',
        'id' => 'totalPedidos',
        'url' => 'pedidos/index.php'
    ],
    [
        'titulo' => 'Solicitudes pendientes',
        'valor' => $totalSolicitudes,
        'icono' => '◎',
        'id' => 'totalSolicitudes',
        'url' => 'solicitudes/index.php'
    ],
    [
        'titulo' => 'Notificaciones nuevas',
        'valor' => $totalNotificaciones,
        'icono' => '◉',
        'id' => 'contadorNotificaciones',
        'url' => 'notificaciones/index.php'
    ],
    [
        'titulo' => 'Cuentas abiertas',
        'valor' => $totalCuentas,
        'icono' => '◇',
        'id' => 'totalCuentas',
        'url' => 'cuentas/index.php'
    ],
    [
        'titulo' => 'Consumo acumulado',
        'valor' => '$' . number_format($totalConsumo, 2),
        'icono' => '$',
        'id' => 'totalConsumo',
        'url' => 'cuentas/index.php'
    ]
];

?>
<!DOCTYPE html>
<html lang="es">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Dashboard | SmartMenu QR</title>

<style>
:root {
    --fondo: #0f1012;
    --lateral: #17191c;
    --tarjeta: #1d2024;
    --tarjeta-hover: #25292e;
    --borde: #30343a;
    --texto: #f4f2ed;
    --secundario: #a0a3aa;
    --dorado: #c59d65;
    --dorado-claro: #e0ba84;
    --verde: #78ba92;
    --rojo: #e38b8b;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: 'Segoe UI', Arial, sans-serif;
    background: var(--fondo);
    color: var(--texto);
    line-height: 1.5;
}

a {
    text-decoration: none;
    color: inherit;
}

button {
    font: inherit;
}

a:focus-visible,
button:focus-visible {
    outline: 2px solid var(--dorado);
    outline-offset: 3px;
}

.layout {
    display: grid;
    grid-template-columns: 250px minmax(0, 1fr);
    min-height: 100vh;
}

/* BARRA LATERAL */

.sidebar {
    background: var(--lateral);
    border-right: 1px solid var(--borde);
    padding: 28px 18px;
}

.marca {
    padding: 5px 12px 28px;
    border-bottom: 1px solid var(--borde);
    margin-bottom: 25px;
}

.marca h2 {
    color: var(--dorado);
    font-size: 23px;
    margin: 0;
}

.marca p {
    color: var(--secundario);
    font-size: 12px;
    margin: 8px 0 0;
}

.navegacion {
    display: grid;
    gap: 7px;
}

.navegacion a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 13px 15px;
    border-radius: 10px;
    color: var(--secundario);
    transition: background .2s, color .2s;
}

.navegacion a:hover {
    background: var(--tarjeta-hover);
    color: var(--texto);
}

.navegacion a.activo {
    background: #30291f;
    color: var(--dorado);
}

.nav-icono {
    width: 22px;
    text-align: center;
    font-size: 19px;
}

.salir {
    margin-top: 30px;
    padding: 20px 12px;
    border-top: 1px solid var(--borde);
}

.salir a {
    color: var(--rojo);
}

/* CONTENIDO */

.contenido {
    min-width: 0;
    padding: 35px;
    max-width: 1600px;
    width: 100%;
    margin: 0 auto;
}

.encabezado {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 15px;
}

.encabezado h1 {
    font-size: 32px;
    margin: 0 0 8px;
}

.encabezado p {
    margin: 0;
    color: var(--secundario);
}

.restaurante {
    color: var(--dorado);
    border: 1px solid var(--dorado);
    border-radius: 30px;
    padding: 10px 18px;
    font-size: 13px;
}

.estado-conexion {
    font-size: 12px;
    color: var(--secundario);
    margin: 10px 0 30px;
}

.estado-conexion::before {
    content: '●';
    color: var(--verde);
    margin-right: 8px;
}

/* ESTADÍSTICAS */

.estadisticas {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 32px;
}

.tarjeta {
    display: block;
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 16px;
    padding: 23px;
    min-width: 0;
    transition: border-color .2s, transform .2s;
}

.tarjeta:hover {
    border-color: var(--dorado);
    transform: translateY(-2px);
}

.tarjeta-icono {
    color: var(--dorado);
    font-size: 26px;
    margin-bottom: 17px;
}

.tarjeta-titulo {
    color: var(--secundario);
    font-size: 13px;
    margin-bottom: 10px;
}

.tarjeta-valor {
    font-size: 29px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.tarjeta.destacada {
    border-color: #725a3d;
}

.tarjeta.destacada .tarjeta-valor {
    color: var(--dorado);
}

/* SECCIONES */

.panel {
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 18px;
    padding: 26px;
    margin-bottom: 25px;
}

.panel h2 {
    font-size: 21px;
    margin: 0 0 20px;
}

.panel-encabezado {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
}

.etiqueta {
    background: #30291f;
    color: var(--dorado);
    border-radius: 30px;
    padding: 8px 14px;
    font-size: 12px;
}

/* NOTIFICACIONES */

#estadoNotificaciones {
    color: var(--secundario);
    font-size: 14px;
}

.notificacion-item {
    background: #26292d;
    border: 1px solid var(--borde);
    border-left: 3px solid var(--dorado);
    border-radius: 12px;
    padding: 17px;
    margin: 12px 0;
}

.notificacion-titulo {
    display: block;
    font-size: 15px;
}

.notificacion-mensaje {
    color: var(--secundario);
    font-size: 14px;
    margin: 8px 0;
}

.notificacion-fecha {
    color: var(--secundario);
    font-size: 12px;
}

.sin-notificaciones {
    color: var(--secundario);
}

.notificacion-alerta {
    color: var(--dorado) !important;
    font-weight: 700;
}

.aviso-pedido {
    background: #30291f;
    border: 1px solid var(--dorado);
    border-left: 4px solid var(--dorado);
    border-radius: 12px;
    padding: 18px;
    margin: 18px 0;
    font-weight: 600;
}

.aviso-pedido[hidden] {
    display: none;
}

/* NOTIFICACIONES DE PEDIDOS */

.pedido-notificacion {
    border-left: 3px solid var(--dorado);
    padding: 20px;
}

.pedido-notificacion-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 12px;
}

.pedido-notificacion-mesa {
    color: var(--texto);
    font-size: 19px;
    font-weight: 700;
}

.pedido-notificacion-hora {
    color: var(--secundario);
    font-size: 13px;
}

.pedido-notificacion-etiqueta {
    display: inline-block;
    background: #30291f;
    color: var(--dorado);
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 12px;
    margin-bottom: 15px;
}

.pedido-notificacion-productos {
    list-style: none;
    padding: 0;
    margin: 10px 0 15px;
}

.pedido-notificacion-productos li {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 8px 0;
    border-bottom: 1px solid var(--borde);
    color: var(--secundario);
    font-size: 14px;
}

.pedido-notificacion-productos strong {
    color: var(--texto);
}

.pedido-notificacion-total {
    color: var(--dorado);
    font-size: 17px;
    font-weight: 700;
    margin: 15px 0;
}

.pedido-notificacion-boton {
    font-size: 13px;
    padding: 9px 15px;
}

@media (max-width: 600px) {
    .pedido-notificacion {
        padding: 15px;
    }

    .pedido-notificacion-mesa {
        font-size: 17px;
    }
}

/* BOTONES */

.boton {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    padding: 12px 19px;
    border-radius: 10px;
    background: var(--dorado);
    color: #111;
    font-weight: 700;
    font-size: 14px;
    border: none;
    cursor: pointer;
}

.boton:hover {
    background: var(--dorado-claro);
}

.boton-secundario {
    background: transparent;
    color: var(--texto);
    border: 1px solid var(--borde);
}

.boton-secundario:hover {
    background: var(--tarjeta-hover);
}

.controles {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin: 20px 0;
}

.accesos {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}

.pie {
    color: var(--secundario);
    font-size: 12px;
    margin-top: 35px;
}

/* RESPONSIVE */

@media (max-width: 1150px) {
    .estadisticas {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 760px) {
    .layout {
        grid-template-columns: 1fr;
    }

    .sidebar {
        border-right: none;
        border-bottom: 1px solid var(--borde);
    }

    .navegacion {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .contenido {
        padding: 20px;
    }

    .encabezado {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media (max-width: 480px) {
    .estadisticas,
    .navegacion {
        grid-template-columns: 1fr;
    }

    .encabezado h1 {
        font-size: 26px;
    }

    .panel {
        padding: 18px;
    }

    .controles .boton {
        width: 100%;
    }
}
</style>

</head>

<body>

<div class="layout">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <div class="marca">
            <h2>☕ SmartMenu QR</h2>
            <p>Panel de administración</p>
        </div>

        <nav class="navegacion" aria-label="Navegación principal">

            <?php foreach ($modulos as $modulo): ?>

                <a
                    href="<?= escapar($modulo['url']); ?>"
                    class="<?= $modulo['nombre'] === 'Dashboard' ? 'activo' : ''; ?>"
                >

                    <span class="nav-icono">
                        <?= escapar($modulo['icono']); ?>
                    </span>

                    <?= escapar($modulo['nombre']); ?>

                </a>

            <?php endforeach; ?>

        </nav>

        <div class="salir">
            <a href="logout.php">
                Cerrar sesión
            </a>
        </div>

    </aside>

    <!-- CONTENIDO -->

    <main class="contenido">

        <header class="encabezado">

            <div>
                <h1>Dashboard</h1>

                <p>
                    Bienvenido,
                    <strong>
                        <?= escapar($usuario['nombre']); ?>
                    </strong>
                </p>
            </div>

            <span class="restaurante">
                <?= escapar($nombreRestaurante); ?>
            </span>

        </header>

        <p
            id="estadoEstadisticas"
            class="estado-conexion"
            role="status"
        >
            Conectando con el servidor...
        </p>

        <!-- ESTADÍSTICAS -->

        <section class="estadisticas" aria-label="Resumen general">

            <?php foreach ($tarjetas as $tarjeta): ?>

                <a
                    class="tarjeta <?= in_array(
                        $tarjeta['id'],
                        ['contadorNotificaciones', 'totalConsumo'],
                        true
                    ) ? 'destacada' : ''; ?>"
                    href="<?= escapar($tarjeta['url']); ?>"
                >

                    <div class="tarjeta-icono">
                        <?= escapar($tarjeta['icono']); ?>
                    </div>

                    <div class="tarjeta-titulo">
                        <?= escapar($tarjeta['titulo']); ?>
                    </div>

                    <div
                        class="tarjeta-valor"
                        id="<?= escapar($tarjeta['id']); ?>"
                    >
                        <?= escapar($tarjeta['valor']); ?>
                    </div>

                </a>

            <?php endforeach; ?>

        </section>

        <!-- NOTIFICACIONES -->

        <section class="panel">

            <div class="panel-encabezado">

                <h2>Notificaciones en tiempo real</h2>

                <span class="etiqueta">
                    Actualización automática
                </span>

            </div>

            <p id="estadoNotificaciones" aria-live="polite">
                Consultando notificaciones...
            </p>

            <div class="controles">

                <button
                    type="button"
                    id="botonSonido"
                    class="boton"
                    aria-pressed="false"
                >
                    🔇 Activar sonido
                </button>

                <a
                    href="pedidos/index.php"
                    class="boton boton-secundario"
                >
                    Ver pedidos
                </a>

            </div>

            <div
                id="avisoPedido"
                class="aviso-pedido"
                role="alert"
                hidden
            ></div>

            <div id="listaNotificaciones">

                <p class="sin-notificaciones">
                    Cargando notificaciones...
                </p>

            </div>

            <div class="controles">

                <a
                    href="notificaciones/index.php"
                    class="boton"
                >
                    Ver todas las notificaciones
                </a>

            </div>

        </section>

        <!-- ACCESOS RÁPIDOS -->

        <section class="panel">

            <h2>Accesos rápidos</h2>

            <div class="accesos">

                <a class="boton" href="pedidos/index.php">
                    Pedidos
                </a>

                <a class="boton" href="solicitudes/index.php">
                    Solicitudes
                </a>

                <a class="boton" href="cuentas/index.php">
                    Cuentas
                </a>

                <a class="boton" href="productos/index.php">
                    Productos
                </a>

                <a class="boton" href="mesas/index.php">
                    Mesas
                </a>

            </div>

        </section>

        <footer class="pie">
            SmartMenu QR | Sistema de gestión para restaurantes
        </footer>

    </main>

</div>

<!-- ACTUALIZACIONES AUTOMÁTICAS -->

<script src="/smartmenu_qr/assets/js/notificaciones.js?v=3"></script>
<script src="/smartmenu_qr/assets/js/estadisticas.js"></script>

</body>
</html>