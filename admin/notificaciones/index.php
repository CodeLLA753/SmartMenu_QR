<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

function escapar($valor): string
{
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function dinero($valor): string
{
    return '$' . number_format((float) $valor, 2);
}

/* TOKEN CSRF */

if (
    !isset($_SESSION['csrf_notificaciones']) ||
    !is_string($_SESSION['csrf_notificaciones']) ||
    $_SESSION['csrf_notificaciones'] === ''
) {
    $_SESSION['csrf_notificaciones'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_notificaciones'];

/* FILTROS */

$filtrosValidos = ['todas', 'nuevas', 'leidas'];

$filtro = $_GET['filtro'] ?? 'todas';

if (
    !is_string($filtro) ||
    !in_array($filtro, $filtrosValidos, true)
) {
    $filtro = 'todas';
}

/* CONTADORES GENERALES */

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(CASE WHEN leida = 0 THEN 1 ELSE 0 END), 0)
            AS nuevas
    FROM notificaciones
    WHERE id_restaurante = ?
");

$stmt->execute([$idRestaurante]);

$resumen = $stmt->fetch(PDO::FETCH_ASSOC);

$total = (int) $resumen['total'];
$nuevas = (int) $resumen['nuevas'];
$leidas = $total - $nuevas;

/* CONSULTAR NOTIFICACIONES */

$sql = "
    SELECT
        id_notificacion,
        tipo,
        titulo,
        mensaje,
        leida,
        fecha
    FROM notificaciones
    WHERE id_restaurante = ?
";

$parametros = [$idRestaurante];

if ($filtro === 'nuevas') {
    $sql .= " AND leida = 0";
} elseif ($filtro === 'leidas') {
    $sql .= " AND leida = 1";
}

$sql .= "
    ORDER BY id_notificacion DESC
    LIMIT 100
";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametros);

$notificaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| OBTENER DETALLES DE PEDIDOS
|--------------------------------------------------------------------------
*/

$consultaPedido = $pdo->prepare("
    SELECT
        p.id_pedido,
        p.total,
        p.fecha_pedido,
        p.estado,
        m.numero_mesa
    FROM pedidos p
    INNER JOIN cuentas c
        ON p.id_cuenta = c.id_cuenta
    INNER JOIN mesas m
        ON c.id_mesa = m.id_mesa
    WHERE p.codigo_pedido = ?
    AND m.id_restaurante = ?
    LIMIT 1
");

$consultaProductos = $pdo->prepare("
    SELECT
        nombre_producto,
        cantidad
    FROM detalle_pedido
    WHERE id_pedido = ?
    AND estado = 'activo'
    ORDER BY id_detalle ASC
");

foreach ($notificaciones as &$notificacion) {

    $notificacion['pedido'] = null;

    if ($notificacion['tipo'] !== 'pedido') {
        continue;
    }

    if (!preg_match(
        '/PED-[A-Za-z0-9-]+/',
        $notificacion['mensaje'],
        $coincidencias
    )) {
        continue;
    }

    $consultaPedido->execute([
        $coincidencias[0],
        $idRestaurante
    ]);

    $pedido = $consultaPedido->fetch(PDO::FETCH_ASSOC);

    if (!$pedido) {
        continue;
    }

    $consultaProductos->execute([
        $pedido['id_pedido']
    ]);

    $notificacion['pedido'] = [
        'id' => (int) $pedido['id_pedido'],
        'mesa' => $pedido['numero_mesa'],
        'hora' => date('H:i', strtotime($pedido['fecha_pedido'])),
        'total' => (float) $pedido['total'],
        'estado' => $pedido['estado'],
        'productos' => $consultaProductos->fetchAll(PDO::FETCH_ASSOC)
    ];
}

unset($notificacion);

/* MENSAJES */

$mensaje = $_SESSION['mensaje_notificaciones'] ?? '';

unset($_SESSION['mensaje_notificaciones']);

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>Notificaciones | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/admin.css?v=10"
>

<style>

/* ENCABEZADO */

.notificaciones-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.notificaciones-header h1 {
    margin: 0;
}

/* RESUMEN */

.notificaciones-resumen {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin: 22px 0;
}

.notificaciones-resumen .resumen-item {
    text-align: left;
    padding: 20px;
}

.notificaciones-resumen strong {
    display: block;
    font-size: 29px;
    color: var(--texto);
}

.notificaciones-resumen span {
    color: var(--secundario);
    font-size: 13px;
}

/* FILTROS */

.filtros-notificaciones {
    display: flex;
    flex-wrap: wrap;
    gap: 9px;
    margin: 20px 0;
}

.filtro {
    padding: 9px 15px;
    border: 1px solid var(--borde);
    border-radius: 25px;
    color: var(--secundario);
    font-size: 13px;
}

.filtro:hover,
.filtro.activo {
    background: #30291f;
    border-color: var(--dorado);
    color: var(--dorado);
}

/* ACCIONES */

.barra-acciones {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin: 20px 0;
}

.barra-acciones select {
    min-height: 42px;
}

.seleccion-contador {
    color: var(--secundario);
    font-size: 13px;
}

/* TARJETAS */

.lista-notificaciones {
    display: grid;
    gap: 12px;
}

.notificacion-card {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr);
    gap: 15px;
    padding: 18px;
    background: #25272b;
    border: 1px solid var(--borde);
    border-radius: 14px;
}

.notificacion-card.nueva {
    border-left: 3px solid var(--dorado);
}

.notificacion-contenido {
    min-width: 0;
}

.notificacion-superior {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 10px;
}

.notificacion-titulo {
    color: var(--texto);
    font-size: 16px;
    font-weight: 700;
}

.notificacion-fecha {
    color: var(--secundario);
    font-size: 12px;
}

.notificacion-mensaje {
    color: var(--secundario);
    font-size: 13px;
    margin: 8px 0;
    overflow-wrap: anywhere;
}

.notificacion-estado {
    display: inline-flex;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.notificacion-estado.nueva {
    background: #39301e;
    color: #e8bd67;
}

.notificacion-estado.leida {
    background: #203328;
    color: #78ba92;
}

/* PEDIDOS */

.pedido-productos {
    list-style: none;
    padding: 0;
    margin: 12px 0;
}

.pedido-productos li {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 7px 0;
    border-bottom: 1px solid var(--borde);
    color: var(--secundario);
    font-size: 13px;
}

.pedido-productos strong {
    color: var(--texto);
}

.pedido-total {
    color: var(--dorado);
    font-weight: 700;
    margin: 12px 0;
}

.notificacion-acciones {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 15px;
}

/* RESPONSIVE */

@media(max-width: 650px) {

    .notificaciones-resumen {
        gap: 8px;
    }

    .notificaciones-resumen .resumen-item {
        padding: 12px;
    }

    .notificaciones-resumen strong {
        font-size: 23px;
    }

    .notificacion-card {
        padding: 14px;
        gap: 10px;
    }

    .barra-acciones {
        flex-direction: column;
        align-items: stretch;
    }

    .barra-acciones select,
    .barra-acciones button {
        width: 100%;
    }
}

@media(max-width: 380px) {
    .notificaciones-resumen {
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

    <header class="notificaciones-header">

        <div>

            <h1>Notificaciones</h1>

            <p class="subtitulo-admin">
                Actividad reciente del restaurante.
            </p>

        </div>

    </header>

    <!-- RESUMEN -->

    <section class="notificaciones-resumen">

        <div class="resumen-item">
            <strong><?= $total; ?></strong>
            <span>Total</span>
        </div>

        <div class="resumen-item">
            <strong><?= $nuevas; ?></strong>
            <span>Sin leer</span>
        </div>

        <div class="resumen-item">
            <strong><?= $leidas; ?></strong>
            <span>Leídas</span>
        </div>

    </section>

    <section class="card">

        <!-- FILTROS -->

        <nav class="filtros-notificaciones">

            <a class="filtro <?= $filtro === 'todas' ? 'activo' : ''; ?>"
               href="?filtro=todas">
                Todas
            </a>

            <a class="filtro <?= $filtro === 'nuevas' ? 'activo' : ''; ?>"
               href="?filtro=nuevas">
                Sin leer
            </a>

            <a class="filtro <?= $filtro === 'leidas' ? 'activo' : ''; ?>"
               href="?filtro=leidas">
                Leídas
            </a>

        </nav>

        <?php if ($mensaje): ?>

            <div class="mensaje mensaje-exito" role="status">
                <?= escapar($mensaje); ?>
            </div>

        <?php endif; ?>

        <!-- FORMULARIO MASIVO -->

        <form
            method="POST"
            action="acciones_masivas.php"
            id="formNotificaciones"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapar($csrfToken); ?>"
            >

            <div class="barra-acciones">

                <label>
                    <input type="checkbox" id="seleccionarTodas">
                    Seleccionar todas
                </label>

                <select id="accionMasiva" aria-label="Acción masiva">
                    <option value="marcar_leidas">Marcar como leídas</option>
                    <option value="eliminar_seleccionadas">Eliminar seleccionadas</option>
                </select>

                <button
                    class="btn"
                    type="submit"
                    name="accion"
                    value="marcar_leidas"
                    id="aplicarAccion"
                >
                    Aplicar
                </button>

                <button
                    class="btn btn-rojo"
                    type="submit"
                    name="accion"
                    value="eliminar_todas"
                >
                    Vaciar todas
                </button>

                <span
                    id="contadorSeleccion"
                    class="seleccion-contador"
                >
                    0 seleccionadas
                </span>

            </div>

            <!-- LISTADO -->

            <?php if (empty($notificaciones)): ?>

                <div class="estado-vacio">

                    <h3>No hay notificaciones</h3>

                    <p>
                        No hay registros para este filtro.
                    </p>

                </div>

            <?php else: ?>

                <div class="lista-notificaciones">

                    <?php foreach ($notificaciones as $n): ?>

                        <?php

                        $id = (int) $n['id_notificacion'];
                        $nueva = (int) $n['leida'] === 0;
                        $pedido = $n['pedido'];

                        $fecha = strtotime($n['fecha']);

                        $hora = $fecha !== false
                            ? date('d/m H:i', $fecha)
                            : $n['fecha'];

                        ?>

                        <article class="notificacion-card <?= $nueva ? 'nueva' : ''; ?>">

                            <div>

                                <input
                                    type="checkbox"
                                    name="notificaciones[]"
                                    value="<?= $id; ?>"
                                    class="checkbox-notificacion"
                                    aria-label="Seleccionar notificación <?= $id; ?>"
                                >

                            </div>

                            <div class="notificacion-contenido">

                                <div class="notificacion-superior">

                                    <strong class="notificacion-titulo">

                                        <?php if ($pedido): ?>

                                            Mesa <?= escapar($pedido['mesa']); ?>

                                        <?php else: ?>

                                            <?= escapar($n['titulo']); ?>

                                        <?php endif; ?>

                                    </strong>

                                    <span class="notificacion-estado <?= $nueva ? 'nueva' : 'leida'; ?>">
                                        <?= $nueva ? 'Nueva' : 'Leída'; ?>
                                    </span>

                                    <span class="notificacion-fecha">
                                        <?= escapar($hora); ?>
                                    </span>

                                </div>

                                <?php if ($pedido): ?>

                                    <p class="notificacion-mensaje">
                                        Pedido recibido
                                    </p>

                                    <ul class="pedido-productos">

                                        <?php foreach ($pedido['productos'] as $producto): ?>

                                            <li>

                                                <span>
                                                    <?= escapar($producto['nombre_producto']); ?>
                                                </span>

                                                <strong>
                                                    ×<?= (int) $producto['cantidad']; ?>
                                                </strong>

                                            </li>

                                        <?php endforeach; ?>

                                    </ul>

                                    <div class="pedido-total">
                                        Total: <?= dinero($pedido['total']); ?>
                                    </div>

                                <?php else: ?>

                                    <p class="notificacion-mensaje">
                                        <?= escapar($n['mensaje']); ?>
                                    </p>

                                <?php endif; ?>

                                <div class="notificacion-acciones">

                                    <?php if ($pedido): ?>

                                        <a
                                            class="btn btn-secundario btn-pequeno"
                                            href="../pedidos/ver.php?id=<?= (int) $pedido['id']; ?>"
                                        >
                                            Ver pedido
                                        </a>

                                    <?php endif; ?>

                                </div>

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

    const formulario = document.getElementById('formNotificaciones');
    const seleccionarTodas = document.getElementById('seleccionarTodas');
    const contador = document.getElementById('contadorSeleccion');
    const selectorAccion = document.getElementById('accionMasiva');
    const aplicar = document.getElementById('aplicarAccion');

    const casillas = Array.from(
        document.querySelectorAll('.checkbox-notificacion')
    );

    function actualizar() {

        const cantidad = casillas.filter(c => c.checked).length;

        contador.textContent = cantidad + ' seleccionadas';

        seleccionarTodas.checked =
            casillas.length > 0 &&
            cantidad === casillas.length;

        seleccionarTodas.indeterminate =
            cantidad > 0 &&
            cantidad < casillas.length;
    }

    seleccionarTodas.addEventListener('change', function () {

        casillas.forEach(c => {
            c.checked = seleccionarTodas.checked;
        });

        actualizar();
    });

    casillas.forEach(c => {
        c.addEventListener('change', actualizar);
    });

    // El botón Aplicar debe enviar la acción seleccionada
    selectorAccion.addEventListener('change', function () {
        aplicar.value = selectorAccion.value;
    });

    formulario.addEventListener('submit', function (evento) {

        const accion = evento.submitter
            ? evento.submitter.value
            : '';

        const seleccionadas = casillas.filter(c => c.checked).length;

        if (accion !== 'eliminar_todas' && seleccionadas === 0) {

            evento.preventDefault();

            alert('Selecciona al menos una notificación.');

            return;
        }

        if (accion === 'eliminar_todas') {

            if (!confirm(
                '¿Eliminar TODAS las notificaciones? Esta acción no se puede deshacer.'
            )) {
                evento.preventDefault();
            }

        } else if (accion === 'eliminar_seleccionadas') {

            if (!confirm(
                '¿Eliminar las ' + seleccionadas + ' notificaciones seleccionadas?'
            )) {
                evento.preventDefault();
            }
        }
    });

    actualizar();
});
</script>

</body>
</html>