<?php

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/consumo_helper.php';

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

$usuario = $_SESSION['usuario'];
$idRestaurante = (int) $usuario['id_restaurante'];
$periodosConsumo = [
    'hoy' => 'Hoy',
    'semana' => 'Esta semana',
    'mes' => 'Este mes',
    'historico' => 'Histórico (Todo)'
];
$periodoConsumo = validarPeriodoConsumo($_GET['periodo'] ?? 'hoy');

if (
    !isset($_SESSION['csrf_corte_consumo']) ||
    !is_string($_SESSION['csrf_corte_consumo']) ||
    $_SESSION['csrf_corte_consumo'] === ''
) {
    $_SESSION['csrf_corte_consumo'] = bin2hex(random_bytes(32));
}

$csrfCorteConsumo = $_SESSION['csrf_corte_consumo'];
$mensajeCorteConsumo = $_SESSION['mensaje_corte_consumo'] ?? '';
unset($_SESSION['mensaje_corte_consumo']);

/* RESTAURANTE */

$stmt = $pdo->prepare("
    SELECT nombre, fecha_ultimo_corte
    FROM restaurantes
    WHERE id_restaurante = ?
    LIMIT 1
");

$stmt->execute([$idRestaurante]);

$restaurante = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
$nombreRestaurante = $restaurante['nombre'] ?? 'SmartMenu QR';
$fechaUltimoCorte = $restaurante['fecha_ultimo_corte'] ?? null;
$fechaUltimoCorteTimestamp = $fechaUltimoCorte
    ? strtotime($fechaUltimoCorte)
    : false;
$textoUltimoCorte = $fechaUltimoCorteTimestamp !== false
    ? date('d/m/Y H:i', $fechaUltimoCorteTimestamp)
    : 'Sin cortes realizados';

/* ESTADÍSTICAS */

$totalCategorias = consultarNumero(
    $pdo,
    "SELECT COUNT(*) FROM categorias WHERE id_restaurante = ?",
    $idRestaurante
);

$totalProductos = consultarNumero(
    $pdo,
    "SELECT COUNT(*) FROM productos WHERE id_restaurante = ?",
    $idRestaurante
);

$totalMesas = consultarNumero(
    $pdo,
    "SELECT COUNT(*) FROM mesas WHERE id_restaurante = ?",
    $idRestaurante
);

$totalPedidos = consultarNumero(
    $pdo,
    "
    SELECT COUNT(*)
    FROM pedidos p
    INNER JOIN cuentas c ON p.id_cuenta = c.id_cuenta
    INNER JOIN mesas m ON c.id_mesa = m.id_mesa
    WHERE m.id_restaurante = ?
    AND p.estado = 'pendiente'
    ",
    $idRestaurante
);

$totalSolicitudes = consultarNumero(
    $pdo,
    "
    SELECT COUNT(*)
    FROM solicitudes s
    INNER JOIN cuentas c ON s.id_cuenta = c.id_cuenta
    INNER JOIN mesas m ON c.id_mesa = m.id_mesa
    WHERE m.id_restaurante = ?
    AND s.estado = 'pendiente'
    ",
    $idRestaurante
);

$totalNotificaciones = consultarNumero(
    $pdo,
    "
    SELECT COUNT(*)
    FROM notificaciones
    WHERE id_restaurante = ?
    AND leida = 0
    ",
    $idRestaurante
);

$totalCuentas = consultarNumero(
    $pdo,
    "
    SELECT COUNT(*)
    FROM cuentas c
    INNER JOIN mesas m ON c.id_mesa = m.id_mesa
    WHERE m.id_restaurante = ?
    AND c.estado = 'abierta'
    ",
    $idRestaurante
);

$totalConsumo = consultarConsumoPeriodo(
    $pdo,
    $idRestaurante,
    $periodoConsumo
);

/* NAVEGACIÓN */

$modulos = [
    ['nombre' => 'Dashboard', 'icono' => '⌂', 'url' => 'dashboard.php'],
    ['nombre' => 'Categorías', 'icono' => '▦', 'url' => 'categorias/index.php'],
    ['nombre' => 'Productos', 'icono' => '◈', 'url' => 'productos/index.php'],
    ['nombre' => 'Mesas', 'icono' => '▤', 'url' => 'mesas/index.php'],
    ['nombre' => 'Pedidos', 'icono' => '▣', 'url' => 'pedidos/index.php'],
    ['nombre' => 'Solicitudes', 'icono' => '◎', 'url' => 'solicitudes/index.php'],
    ['nombre' => 'Notificaciones', 'icono' => '◉', 'url' => 'notificaciones/index.php'],
    ['nombre' => 'Cuentas', 'icono' => '◇', 'url' => 'cuentas/index.php']
];

$tarjetas = [
    ['titulo' => 'Categorías', 'valor' => $totalCategorias, 'id' => 'totalCategorias', 'icono' => '▦', 'url' => 'categorias/index.php'],
    ['titulo' => 'Productos', 'valor' => $totalProductos, 'id' => 'totalProductos', 'icono' => '◈', 'url' => 'productos/index.php'],
    ['titulo' => 'Mesas', 'valor' => $totalMesas, 'id' => 'totalMesas', 'icono' => '▤', 'url' => 'mesas/index.php'],
    ['titulo' => 'Pedidos pendientes', 'valor' => $totalPedidos, 'id' => 'totalPedidos', 'icono' => '▣', 'url' => 'pedidos/index.php'],
    ['titulo' => 'Solicitudes pendientes', 'valor' => $totalSolicitudes, 'id' => 'totalSolicitudes', 'icono' => '◎', 'url' => 'solicitudes/index.php'],
    ['titulo' => 'Notificaciones nuevas', 'valor' => $totalNotificaciones, 'id' => 'contadorNotificaciones', 'icono' => '◉', 'url' => 'notificaciones/index.php'],
    ['titulo' => 'Cuentas abiertas', 'valor' => $totalCuentas, 'id' => 'totalCuentas', 'icono' => '◇', 'url' => 'cuentas/index.php']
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
    --fondo: #101113;
    --sidebar: #181a1d;
    --tarjeta: #1e2024;
    --tarjeta-hover: #282b30;
    --borde: #303238;
    --texto: #f5f3ef;
    --secundario: #a1a1a6;
    --dorado: #c59d65;
    --dorado-hover: #dbb782;
    --verde: #78ba92;
    --rojo: #d77d7d;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: var(--fondo);
    color: var(--texto);
    font-family: 'Segoe UI', Arial, sans-serif;
    line-height: 1.5;
}

body.menu-abierto {
    overflow: hidden;
}

a {
    color: inherit;
    text-decoration: none;
}

button {
    font: inherit;
    cursor: pointer;
}

a:focus-visible,
button:focus-visible {
    outline: 2px solid var(--dorado);
    outline-offset: 3px;
}

/* ESTRUCTURA */

.dashboard {
    display: grid;
    grid-template-columns: 250px minmax(0, 1fr);
    min-height: 100vh;
}

/* SIDEBAR */

.sidebar {
    background: var(--sidebar);
    border-right: 1px solid var(--borde);
    padding: 26px 17px;
}

.sidebar-logo {
    color: var(--dorado);
    font-size: 22px;
    font-weight: 700;
    margin-bottom: 7px;
}

.sidebar-subtitulo {
    color: var(--secundario);
    font-size: 12px;
    margin: 0 0 30px;
}

.sidebar-menu {
    display: grid;
    gap: 7px;
}

.sidebar-menu a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 12px 14px;
    border-radius: 10px;
    color: var(--secundario);
    transition: background .2s, color .2s;
}

.sidebar-menu a:hover {
    background: var(--tarjeta-hover);
    color: var(--texto);
}

.sidebar-menu a.activo {
    background: #30291f;
    color: var(--dorado);
}

.nav-icono {
    width: 22px;
    text-align: center;
    font-size: 19px;
}

.sidebar-salir {
    border-top: 1px solid var(--borde);
    padding: 20px 12px;
    margin-top: 30px;
}

.sidebar-salir a {
    color: var(--rojo);
}

/* CONTENIDO */

.contenido {
    width: 100%;
    max-width: 1600px;
    min-width: 0;
    margin: 0 auto;
    padding: 32px;
}

.encabezado {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 12px;
}

.encabezado h1 {
    margin: 0 0 7px;
    font-size: 30px;
}

.encabezado p {
    margin: 0;
    color: var(--secundario);
}

.restaurante-badge {
    padding: 9px 15px;
    border: 1px solid var(--dorado);
    border-radius: 25px;
    color: var(--dorado);
    font-size: 13px;
}

.estado-estadisticas {
    color: var(--secundario);
    font-size: 12px;
    margin: 12px 0 27px;
}

.estado-estadisticas::before {
    content: '●';
    color: var(--verde);
    margin-right: 8px;
}

/* ESTADÍSTICAS */

.estadisticas {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 28px;
}

.estadistica {
    display: block;
    min-width: 0;
    padding: 20px;
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 15px;
    transition: border-color .2s;
}

.estadistica:hover {
    border-color: var(--dorado);
}

.estadistica-icono {
    font-size: 23px;
    color: var(--dorado);
    margin-bottom: 10px;
}

.estadistica-nombre {
    color: var(--secundario);
    font-size: 12px;
    margin-bottom: 8px;
}

.estadistica-valor {
    color: var(--texto);
    font-size: 27px;
    font-weight: 700;
    overflow-wrap: anywhere;
}

.estadistica.destacada {
    border-color: #725a3d;
}

.estadistica.destacada .estadistica-valor {
    color: var(--dorado);
}

.consumo-panel {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 18px;
    padding: 22px;
    margin: -8px 0 28px;
    background:
        radial-gradient(ellipse at 100% 0, rgba(197, 157, 101, .08), transparent 48%),
        var(--tarjeta);
    border: 1px solid #725a3d;
    border-radius: 16px;
}

.consumo-panel h2 {
    margin: 0 0 4px;
    font-size: 16px;
}

.consumo-valor {
    color: var(--dorado);
    font-size: clamp(28px, 5vw, 36px);
    font-weight: 700;
    line-height: 1.2;
}

.consumo-corte-info {
    margin: 7px 0 0;
    color: var(--secundario);
    font-size: 12px;
}

.consumo-mensaje {
    margin: 9px 0 0;
    color: var(--verde);
    font-size: 13px;
}

.consumo-controles {
    display: flex;
    align-items: flex-end;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
}

.consumo-controles form {
    display: flex;
    align-items: flex-end;
    flex-wrap: wrap;
    gap: 8px;
}

.consumo-controles label {
    display: grid;
    gap: 5px;
    color: var(--secundario);
    font-size: 12px;
}

.consumo-controles select {
    min-height: 43px;
    padding: 9px 12px;
    background: #272a2f;
    color: var(--texto);
    border: 1px solid var(--borde);
    border-radius: 9px;
    font: inherit;
}

.consumo-controles .boton-corte {
    background: #4a292d;
    color: #f1aaaa;
    border-color: #704047;
}

.consumo-controles .boton-corte:hover {
    background: #60343a;
    color: #fff;
}

.dialogo-corte {
    width: min(440px, calc(100% - 32px));
    padding: 24px;
    background: var(--tarjeta);
    color: var(--texto);
    border: 1px solid var(--borde);
    border-radius: 16px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, .45);
}

.dialogo-corte::backdrop {
    background: rgba(0, 0, 0, .72);
    backdrop-filter: blur(3px);
}

.dialogo-corte h2 {
    margin: 0 0 9px;
    font-size: 19px;
}

.dialogo-corte p {
    margin: 0 0 17px;
    color: var(--secundario);
    font-size: 13px;
}

.confirmar-corte-check {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin-bottom: 20px;
    color: var(--texto);
    font-size: 13px;
}

.confirmar-corte-check input {
    flex: 0 0 auto;
    margin: 3px 0 0;
    accent-color: var(--dorado);
}

.dialogo-corte-acciones {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 9px;
}

.dialogo-corte button:disabled {
    opacity: .45;
    cursor: not-allowed;
}

/* SECCIONES */

.seccion {
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 17px;
    padding: 23px;
    margin-bottom: 22px;
}

.seccion h2 {
    margin: 0;
    font-size: 20px;
}

.seccion-encabezado {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 18px;
}

.etiqueta {
    color: var(--dorado);
    background: #30291f;
    border-radius: 20px;
    padding: 7px 12px;
    font-size: 12px;
}

/* BOTONES */

.boton {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    padding: 11px 17px;
    min-height: 43px;
    background: var(--dorado);
    border: 1px solid transparent;
    border-radius: 10px;
    color: #111;
    font-size: 13px;
    font-weight: 700;
}

.boton:hover {
    background: var(--dorado-hover);
}

.boton-secundario {
    background: transparent;
    color: var(--texto);
    border-color: var(--borde);
}

.boton-secundario:hover {
    background: var(--tarjeta-hover);
}

.acciones-notificaciones,
.accesos-rapidos {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin: 17px 0;
}

/* NOTIFICACIONES */

#estadoNotificaciones {
    color: var(--secundario);
    font-size: 13px;
}

.notificacion-item {
    background: #25272b;
    border: 1px solid var(--borde);
    border-left: 3px solid var(--dorado);
    border-radius: 12px;
    padding: 16px;
    margin-bottom: 11px;
}

.notificacion-titulo {
    display: block;
    font-size: 15px;
    color: var(--texto);
}

.notificacion-mensaje,
.notificacion-fecha {
    color: var(--secundario);
    font-size: 12px;
}

.notificacion-alerta {
    color: var(--dorado) !important;
    font-weight: 700;
}

.sin-notificaciones {
    color: var(--secundario);
    padding: 12px 0;
}

.aviso-pedido {
    background: #30291f;
    border: 1px solid var(--dorado);
    border-left: 4px solid var(--dorado);
    padding: 16px;
    border-radius: 11px;
    margin: 17px 0;
}

.aviso-pedido[hidden] {
    display: none;
}

/* TARJETAS DE PEDIDOS EN NOTIFICACIONES */

.pedido-notificacion-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 12px;
}

.pedido-notificacion-mesa {
    font-size: 18px;
    color: var(--texto);
}

.pedido-notificacion-hora {
    color: var(--secundario);
    font-size: 12px;
}

.pedido-notificacion-etiqueta {
    display: inline-block;
    color: var(--dorado);
    background: #30291f;
    border-radius: 20px;
    padding: 5px 11px;
    font-size: 12px;
    margin-bottom: 12px;
}

.pedido-notificacion-productos {
    list-style: none;
    padding: 0;
    margin: 8px 0 13px;
}

.pedido-notificacion-productos li {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 8px 0;
    border-bottom: 1px solid var(--borde);
    color: var(--secundario);
    font-size: 13px;
}

.pedido-notificacion-productos strong {
    color: var(--texto);
}

.pedido-notificacion-total {
    color: var(--dorado);
    font-size: 17px;
    font-weight: 700;
    margin: 12px 0;
}

.pedido-notificacion-boton {
    font-size: 12px;
    padding: 9px 13px;
}

/* MENÚ MÓVIL */

.barra-movil,
.menu-overlay {
    display: none;
}

.barra-movil {
    align-items: center;
    gap: 12px;
    padding: 13px 16px;
    background: var(--sidebar);
    border-bottom: 1px solid var(--borde);
}

.barra-movil-titulo {
    flex: 1;
    min-width: 0;
    font-weight: 700;
    color: var(--dorado);
}

.boton-menu {
    width: 43px;
    height: 43px;
    border: 1px solid var(--borde);
    border-radius: 10px;
    background: var(--tarjeta);
    color: var(--texto);
    font-size: 23px;
}

.menu-cerrar {
    display: none;
}

.pie {
    margin-top: 30px;
    color: var(--secundario);
    font-size: 12px;
}

/* TABLETS */

@media (max-width: 1100px) {
    .estadisticas {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .consumo-panel {
        grid-template-columns: 1fr;
        align-items: start;
    }

    .consumo-controles {
        justify-content: flex-start;
    }
}

/* MÓVILES */

@media (max-width: 760px) {

    .dashboard {
        display: block;
    }

    .barra-movil {
        display: flex;
        position: sticky;
        top: 0;
        z-index: 30;
    }

    .sidebar {
        position: fixed;
        top: 0;
        left: 0;
        bottom: 0;
        width: min(290px, 85vw);
        z-index: 50;
        overflow-y: auto;
        transform: translateX(-105%);
        transition: transform .25s ease;
        box-shadow: 12px 0 30px rgba(0,0,0,.25);
    }

    .sidebar.abierta {
        transform: translateX(0);
    }

    .menu-cerrar {
        display: block;
        float: right;
        background: transparent;
        border: none;
        color: var(--texto);
        font-size: 24px;
    }

    .menu-overlay {
        position: fixed;
        inset: 0;
        z-index: 40;
        background: rgba(0,0,0,.65);
    }

    .menu-overlay.visible {
        display: block;
    }

    .contenido {
        padding: 20px 15px;
    }

    .encabezado h1 {
        font-size: 25px;
    }

    .restaurante-badge {
        font-size: 12px;
    }

    .estadisticas {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .consumo-panel {
        padding: 17px;
    }

    .consumo-controles {
        align-items: stretch;
        flex-direction: column;
    }

    .consumo-controles select,
    .consumo-controles .boton {
        width: 100%;
    }

    .consumo-controles form {
        align-items: stretch;
        flex-direction: column;
        width: 100%;
    }

    .dialogo-corte-acciones {
        flex-direction: column-reverse;
    }

    .dialogo-corte-acciones .boton {
        width: 100%;
    }

    .estadistica {
        padding: 15px;
    }

    .estadistica-icono {
        font-size: 20px;
    }

    .estadistica-valor {
        font-size: 23px;
    }

    .seccion {
        padding: 17px;
    }

    .seccion h2 {
        font-size: 18px;
    }
}

@media (max-width: 380px) {
    .estadisticas {
        grid-template-columns: 1fr;
    }

    .acciones-notificaciones .boton {
        width: 100%;
    }
}

@media (prefers-reduced-motion: reduce) {
    .sidebar {
        transition: none;
    }
}
</style>
</head>

<body>

<!-- BARRA MÓVIL -->

<div class="barra-movil">

    <button
        type="button"
        class="boton-menu"
        id="abrirMenu"
        aria-label="Abrir menú"
        aria-controls="sidebar"
        aria-expanded="false"
    >
        ☰
    </button>

    <span class="barra-movil-titulo">
        SmartMenu QR
    </span>

    <a
        href="notificaciones/index.php"
        aria-label="Ver notificaciones"
        style="color:var(--dorado);font-size:21px;"
    >
        ♧
    </a>

</div>

<div class="menu-overlay" id="menuOverlay" hidden></div>

<div class="dashboard">

    <!-- NAVEGACIÓN -->

    <aside class="sidebar" id="sidebar">

        <button
            type="button"
            class="menu-cerrar"
            id="cerrarMenu"
            aria-label="Cerrar menú"
        >
            ×
        </button>

        <div class="sidebar-logo">
            ☕ SmartMenu QR
        </div>

        <p class="sidebar-subtitulo">
            Panel de administración
        </p>

        <nav class="sidebar-menu" aria-label="Navegación principal">

            <?php foreach ($modulos as $modulo): ?>

                <a
                    href="<?= escapar($modulo['url']); ?>"
                    class="<?= $modulo['nombre'] === 'Dashboard' ? 'activo' : ''; ?>"
                >
                    <span class="nav-icono" aria-hidden="true">
                        <?= escapar($modulo['icono']); ?>
                    </span>

                    <?= escapar($modulo['nombre']); ?>
                </a>

            <?php endforeach; ?>

        </nav>

        <div class="sidebar-salir">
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
                    <strong><?= escapar($usuario['nombre'] ?? 'Administrador'); ?></strong>
                </p>
            </div>

            <span class="restaurante-badge">
                <?= escapar($nombreRestaurante); ?>
            </span>

        </header>

        <p
            id="estadoEstadisticas"
            class="estado-estadisticas"
            role="status"
        >
            Conectando con el servidor...
        </p>

        <!-- ESTADÍSTICAS -->

        <section class="estadisticas" aria-label="Resumen del restaurante">

            <?php foreach ($tarjetas as $tarjeta): ?>

                <a
                    href="<?= escapar($tarjeta['url']); ?>"
                    class="estadistica <?= in_array(
                        $tarjeta['id'],
                        ['contadorNotificaciones', 'totalConsumo'],
                        true
                    ) ? 'destacada' : ''; ?>"
                >

                    <div class="estadistica-icono">
                        <?= escapar($tarjeta['icono']); ?>
                    </div>

                    <div class="estadistica-nombre">
                        <?= escapar($tarjeta['titulo']); ?>
                    </div>

                    <div
                        class="estadistica-valor"
                        id="<?= escapar($tarjeta['id']); ?>"
                    >
                        <?= escapar($tarjeta['valor']); ?>
                    </div>

                </a>

            <?php endforeach; ?>

        </section>

        <section class="consumo-panel" aria-labelledby="consumoTitulo">

            <div>
                <h2 id="consumoTitulo">
                    Consumo acumulado · <?= escapar($periodosConsumo[$periodoConsumo]); ?>
                </h2>

                <div
                    class="consumo-valor"
                    id="totalConsumo"
                    aria-live="polite"
                >
                    $<?= number_format($totalConsumo, 2); ?>
                </div>

                <p class="consumo-corte-info" id="fechaUltimoCorte">
                    Último corte de turno: <?= escapar($textoUltimoCorte); ?>
                </p>

                <?php if ($mensajeCorteConsumo !== ''): ?>
                    <p class="consumo-mensaje" role="status">
                        <?= escapar($mensajeCorteConsumo); ?>
                    </p>
                <?php endif; ?>
            </div>

            <div class="consumo-controles">
                <form method="GET" action="dashboard.php">
                    <label for="periodoConsumo">
                        Período
                        <select
                            id="periodoConsumo"
                            name="periodo"
                        >
                            <?php foreach ($periodosConsumo as $valor => $etiqueta): ?>
                                <option
                                    value="<?= escapar($valor); ?>"
                                    <?= $periodoConsumo === $valor ? 'selected' : ''; ?>
                                >
                                    <?= escapar($etiqueta); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" class="boton boton-secundario">
                        Aplicar período
                    </button>
                </form>

                <form
                    method="POST"
                    action="corte_consumo.php"
                    id="formCorteConsumo"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= escapar($csrfCorteConsumo); ?>"
                    >
                    <input
                        type="hidden"
                        name="periodo"
                        id="periodoCorteConsumo"
                        value="<?= escapar($periodoConsumo); ?>"
                    >
                    <button
                        type="button"
                        class="boton boton-corte"
                        id="abrirDialogoCorte"
                    >
                        Reiniciar contador / Corte de turno
                    </button>

                    <dialog
                        class="dialogo-corte"
                        id="dialogoCorteConsumo"
                        aria-labelledby="tituloDialogoCorte"
                        aria-describedby="descripcionDialogoCorte"
                    >
                        <h2 id="tituloDialogoCorte">Confirmar corte de turno</h2>
                        <p id="descripcionDialogoCorte">
                            El indicador empezará desde $0.00 a partir de este
                            momento. No se borrará ni modificará ninguna venta,
                            cuenta o pedido.
                        </p>

                        <label class="confirmar-corte-check">
                            <input
                                type="checkbox"
                                name="confirmar_corte"
                                id="confirmarCorteConsumo"
                                value="1"
                                required
                            >
                            Confirmo que quiero registrar el corte ahora.
                        </label>

                        <div class="dialogo-corte-acciones">
                            <button
                                type="button"
                                class="boton boton-secundario"
                                id="cancelarCorteConsumo"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                class="boton boton-corte"
                                id="confirmarCorteBoton"
                                disabled
                            >
                                Confirmar corte
                            </button>
                        </div>
                    </dialog>
                </form>
            </div>

        </section>

        <!-- NOTIFICACIONES -->

        <section class="seccion">

            <div class="seccion-encabezado">

                <h2>Notificaciones en tiempo real</h2>

                <span class="etiqueta">
                    Actualización automática
                </span>

            </div>

            <p id="estadoNotificaciones" aria-live="polite">
                Consultando notificaciones...
            </p>

            <div class="acciones-notificaciones">

                <a
                    class="boton boton-secundario"
                    href="pedidos/index.php"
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

            <a
                class="boton"
                href="notificaciones/index.php"
            >
                Ver todas las notificaciones
            </a>

        </section>

        <!-- ACCESOS RÁPIDOS -->

        <section class="seccion">

            <div class="seccion-encabezado">
                <h2>Accesos rápidos</h2>
            </div>

            <div class="accesos-rapidos">

                <a class="boton" href="pedidos/index.php">
                    Pedidos
                </a>

                <a class="boton" href="solicitudes/index.php">
                    Solicitudes
                </a>

                <a class="boton" href="cuentas/index.php">
                    Cuentas
                </a>

                <a class="boton" href="mesas/index.php">
                    Mesas
                </a>

                <a class="boton" href="productos/index.php">
                    Productos
                </a>

            </div>

        </section>

        <footer class="pie">
            SmartMenu QR | Sistema de gestión para restaurantes
        </footer>

    </main>

</div>

<!-- JAVASCRIPT EXISTENTE -->

<script src="/smartmenu_qr/assets/js/notificaciones.js?v=4"></script>
<script src="/smartmenu_qr/assets/js/estadisticas.js?v=3"></script>

<!-- NAVEGACIÓN MÓVIL -->

<script>
document.addEventListener('DOMContentLoaded', function () {

    const abrir = document.getElementById('abrirMenu');
    const cerrar = document.getElementById('cerrarMenu');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('menuOverlay');

    if (!abrir || !cerrar || !sidebar || !overlay) {
        return;
    }

    let ultimoFoco = null;

    function abrirMenu() {
        ultimoFoco = document.activeElement;
        sidebar.classList.add('abierta');
        overlay.classList.add('visible');
        overlay.hidden = false;
        document.body.classList.add('menu-abierto');
        abrir.setAttribute('aria-expanded', 'true');
        cerrar.focus();
    }

    function cerrarMenu() {
        sidebar.classList.remove('abierta');
        overlay.classList.remove('visible');
        overlay.hidden = true;
        document.body.classList.remove('menu-abierto');
        abrir.setAttribute('aria-expanded', 'false');

        if (ultimoFoco && typeof ultimoFoco.focus === 'function') {
            ultimoFoco.focus();
        }
    }

    abrir.addEventListener('click', abrirMenu);
    cerrar.addEventListener('click', cerrarMenu);
    overlay.addEventListener('click', cerrarMenu);

    document.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape' && sidebar.classList.contains('abierta')) {
            cerrarMenu();
        }
    });

    sidebar.querySelectorAll('a').forEach(function (enlace) {
        enlace.addEventListener('click', function () {
            if (sidebar.classList.contains('abierta')) {
                cerrarMenu();
            }
        });
    });

    const media = window.matchMedia('(min-width: 761px)');

    media.addEventListener('change', function (evento) {
        if (evento.matches && sidebar.classList.contains('abierta')) {
            cerrarMenu();
        }
    });

});
</script>

</body>
</html>