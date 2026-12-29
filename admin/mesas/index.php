<?php

/*
|--------------------------------------------------------------------------
| SMARTMENU QR
| Administración de mesas
|--------------------------------------------------------------------------
*/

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
| RESTAURANTE AUTENTICADO
|--------------------------------------------------------------------------
*/

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

/*
|--------------------------------------------------------------------------
| TOKEN CSRF
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['csrf_mesas']) ||
    !is_string($_SESSION['csrf_mesas']) ||
    $_SESSION['csrf_mesas'] === ''
) {
    $_SESSION['csrf_mesas'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_mesas'];

/*
|--------------------------------------------------------------------------
| CONSULTAR MESAS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        m.id_mesa,
        m.numero_mesa,
        m.token_qr,
        m.activa,

        COUNT(c.id_cuenta) AS total_cuentas,

        COALESCE(
            SUM(
                CASE
                    WHEN c.estado IN ('abierta', 'pendiente_pago')
                    THEN 1
                    ELSE 0
                END
            ),
            0
        ) AS cuentas_activas

    FROM mesas m

    LEFT JOIN cuentas c
        ON c.id_mesa = m.id_mesa

    WHERE m.id_restaurante = ?

    GROUP BY
        m.id_mesa,
        m.numero_mesa,
        m.token_qr,
        m.activa

    ORDER BY m.numero_mesa ASC
");

$stmt->execute([$idRestaurante]);

$mesas = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| CONTADORES
|--------------------------------------------------------------------------
*/

$totalMesas = count($mesas);
$totalActivas = 0;
$totalInactivas = 0;
$totalConCuentas = 0;

foreach ($mesas as $mesa) {

    if ((int) $mesa['activa'] === 1) {
        $totalActivas++;
    } else {
        $totalInactivas++;
    }

    if ((int) $mesa['cuentas_activas'] > 0) {
        $totalConCuentas++;
    }
}

/*
|--------------------------------------------------------------------------
| MENSAJES
|--------------------------------------------------------------------------
*/

$mensaje = $_SESSION['mensaje_mesas'] ?? '';

unset($_SESSION['mensaje_mesas']);

/*
|--------------------------------------------------------------------------
| PREPARAR DATOS PARA LA VISTA
|--------------------------------------------------------------------------
*/

$mesasVista = [];

foreach ($mesas as $mesa) {

    $idMesa = (int) $mesa['id_mesa'];

    $rutaQR = __DIR__
        . '/../../assets/qr/mesa_'
        . $idMesa
        . '.png';

    $mesa['qr_generado'] = is_file($rutaQR);

    $mesa['id_mesa'] = $idMesa;

    $mesa['activa'] = (int) $mesa['activa'];

    $mesa['cuentas_activas'] = (int) $mesa['cuentas_activas'];

    $mesa['total_cuentas'] = (int) $mesa['total_cuentas'];

    $mesasVista[] = $mesa;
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

<title>Mesas | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/admin.css?v=9"
>

<style>

/*
|--------------------------------------------------------------------------
| ENCABEZADO
|--------------------------------------------------------------------------
*/

.mesas-encabezado {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 28px;
}

.mesas-encabezado h1 {
    margin: 0;
    font-size: 30px;
    color: var(--texto);
}

.mesas-encabezado p {
    margin: 8px 0 0;
    color: var(--secundario);
}

/*
|--------------------------------------------------------------------------
| RESUMEN
|--------------------------------------------------------------------------
*/

.mesas-resumen {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 15px;
    margin-bottom: 28px;
}

.mesas-resumen .resumen-item {
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 14px;
    padding: 20px;
    text-align: left;
}

.mesas-resumen .resumen-item strong {
    display: block;
    font-size: 29px;
    color: var(--texto);
    margin-bottom: 5px;
}

.mesas-resumen .resumen-item span {
    color: var(--secundario);
    font-size: 13px;
}

/*
|--------------------------------------------------------------------------
| PANEL
|--------------------------------------------------------------------------
*/

.panel-mesas {
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 16px;
    padding: 25px;
}

.panel-mesas h2 {
    margin: 0 0 20px;
    font-size: 20px;
    color: var(--texto);
}

/*
|--------------------------------------------------------------------------
| TARJETAS
|--------------------------------------------------------------------------
*/

.mesas-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 18px;
}

.mesa-card {
    min-width: 0;
    background: #25272b;
    border: 1px solid var(--borde);
    border-radius: 15px;
    padding: 22px;
    transition: border-color .2s;
}

.mesa-card:hover {
    border-color: var(--dorado);
}

.mesa-superior {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.mesa-numero {
    font-size: 22px;
    font-weight: 700;
    color: var(--texto);
}

.mesa-id {
    font-size: 12px;
    color: var(--secundario);
    margin-top: 6px;
}

/*
|--------------------------------------------------------------------------
| ESTADOS
|--------------------------------------------------------------------------
*/

.estado-mesa {
    display: inline-flex;
    align-items: center;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
}

.estado-mesa.activa {
    background: #203328;
    color: #78ba92;
}

.estado-mesa.inactiva {
    background: #392326;
    color: #d77d7d;
}

/*
|--------------------------------------------------------------------------
| INFORMACIÓN
|--------------------------------------------------------------------------
*/

.mesa-informacion {
    display: grid;
    gap: 12px;
    margin: 22px 0;
}

.mesa-dato {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding-bottom: 10px;
    border-bottom: 1px solid var(--borde);
    font-size: 13px;
}

.mesa-dato span {
    color: var(--secundario);
}

.mesa-dato strong {
    color: var(--texto);
    text-align: right;
}

.qr-listo {
    color: #78ba92;
}

.qr-pendiente {
    color: #e8bd67;
}

/*
|--------------------------------------------------------------------------
| ACCIONES
|--------------------------------------------------------------------------
*/

.mesa-acciones {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 9px;
}

.mesa-acciones form {
    margin: 0;
    min-width: 0;
}

.mesa-acciones .btn {
    width: 100%;
    min-height: 42px;
    padding: 10px;
    font-size: 12px;
    text-align: center;
}

.mesa-acciones button {
    cursor: pointer;
}

.mesa-acciones .accion-completa {
    grid-column: 1 / -1;
}

/*
|--------------------------------------------------------------------------
| MENSAJES
|--------------------------------------------------------------------------
*/

.mensaje-mesas {
    background: #203328;
    border: 1px solid #38684e;
    color: #a7e4bd;
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 22px;
}

/*
|--------------------------------------------------------------------------
| ESTADO VACÍO
|--------------------------------------------------------------------------
*/

.mesas-vacias {
    text-align: center;
    padding: 45px 20px;
}

.mesas-vacias h3 {
    color: var(--texto);
}

.mesas-vacias p {
    color: var(--secundario);
}

/*
|--------------------------------------------------------------------------
| RESPONSIVE
|--------------------------------------------------------------------------
*/

@media (max-width: 1100px) {

    .mesas-resumen {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .mesas-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 700px) {

    .mesas-grid {
        grid-template-columns: 1fr;
    }

    .panel-mesas {
        padding: 17px;
    }

    .mesa-card {
        padding: 18px;
    }

    .mesas-encabezado {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media (max-width: 420px) {

    .mesas-resumen {
        grid-template-columns: 1fr;
    }

    .mesas-encabezado h1 {
        font-size: 26px;
    }
}

</style>

</head>

<body>

<div class="container">

    <!-- VOLVER -->

    <a
        class="volver"
        href="../dashboard.php"
    >
        ← Volver al Dashboard
    </a>

    <!-- ENCABEZADO -->

    <header class="mesas-encabezado">

        <div>

            <h1>Administración de Mesas</h1>

            <p>
                Gestiona las mesas y sus códigos QR.
            </p>

        </div>

        <a
            class="btn"
            href="crear.php"
        >
            + Agregar mesa
        </a>

    </header>

    <!-- RESUMEN -->

    <section class="mesas-resumen">

        <div class="resumen-item">

            <strong>
                <?= $totalMesas; ?>
            </strong>

            <span>
                Total de mesas
            </span>

        </div>

        <div class="resumen-item">

            <strong>
                <?= $totalActivas; ?>
            </strong>

            <span>
                Mesas activas
            </span>

        </div>

        <div class="resumen-item">

            <strong>
                <?= $totalInactivas; ?>
            </strong>

            <span>
                Mesas inactivas
            </span>

        </div>

        <div class="resumen-item">

            <strong>
                <?= $totalConCuentas; ?>
            </strong>

            <span>
                Mesas con cuentas pendientes
            </span>

        </div>

    </section>

    <!-- PANEL PRINCIPAL -->

    <section class="panel-mesas">

        <h2>Mesas registradas</h2>

        <?php if ($mensaje): ?>

            <div
                class="mensaje-mesas"
                role="status"
            >
                <?= escapar($mensaje); ?>
            </div>

        <?php endif; ?>

        <!-- LISTADO -->

        <?php if (empty($mesasVista)): ?>

            <div class="mesas-vacias">

                <h3>No hay mesas registradas</h3>

                <p>
                    Agrega una mesa para comenzar a utilizar SmartMenu QR.
                </p>

                <a
                    class="btn"
                    href="crear.php"
                >
                    Agregar primera mesa
                </a>

            </div>

        <?php else: ?>

            <div class="mesas-grid">

                <?php foreach ($mesasVista as $mesa): ?>

                    <?php

                    $idMesa = $mesa['id_mesa'];

                    $activa = $mesa['activa'] === 1;

                    $qrGenerado = $mesa['qr_generado'];

                    $cuentasActivas = $mesa['cuentas_activas'];

                    ?>

                    <article class="mesa-card">

                        <!-- INFORMACIÓN PRINCIPAL -->

                        <div class="mesa-superior">

                            <div>

                                <div class="mesa-numero">

                                    Mesa <?= escapar($mesa['numero_mesa']); ?>

                                </div>

                                <div class="mesa-id">

                                    ID: <?= $idMesa; ?>

                                </div>

                            </div>

                            <span
                                class="estado-mesa <?= $activa ? 'activa' : 'inactiva'; ?>"
                            >
                                <?= $activa ? 'Activa' : 'Inactiva'; ?>
                            </span>

                        </div>

                        <!-- INFORMACIÓN DE LA MESA -->

                        <div class="mesa-informacion">

                            <div class="mesa-dato">

                                <span>Estado QR</span>

                                <strong>

                                    <?php if ($qrGenerado): ?>

                                        <span class="qr-listo">
                                            Generado
                                        </span>

                                    <?php else: ?>

                                        <span class="qr-pendiente">
                                            Sin generar
                                        </span>

                                    <?php endif; ?>

                                </strong>

                            </div>

                            <div class="mesa-dato">

                                <span>Cuentas sin cerrar</span>

                                <strong>
                                    <?= $cuentasActivas; ?>
                                </strong>

                            </div>

                            <div class="mesa-dato">

                                <span>Historial de cuentas</span>

                                <strong>
                                    <?= $mesa['total_cuentas']; ?>
                                </strong>

                            </div>

                        </div>

                        <!-- ACCIONES -->

                        <div class="mesa-acciones">

                            <!-- EDITAR -->

                            <a
                                class="btn btn-secundario"
                                href="editar.php?id=<?= $idMesa; ?>"
                            >
                                Editar
                            </a>

                            <!-- VER ENLACE QR -->

                            <a
                                class="btn btn-secundario"
                                href="ver_qr.php?id=<?= $idMesa; ?>"
                            >
                                Ver enlace
                            </a>

                            <!-- GENERAR QR -->

                            <?php if ($activa): ?>

                                <form
                                    method="POST"
                                    action="qr.php"
                                >

                                    <input
                                        type="hidden"
                                        name="id"
                                        value="<?= $idMesa; ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= escapar($csrfToken); ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="btn"
                                    >
                                        Generar QR
                                    </button>

                                </form>

                            <?php endif; ?>

                            <!-- DESCARGAR QR -->

                            <?php if ($qrGenerado): ?>

                                <a
                                    class="btn btn-secundario"
                                    href="descargar_qr.php?id=<?= $idMesa; ?>"
                                >
                                    Ver / Descargar
                                </a>

                            <?php endif; ?>

                            <!-- ACTIVAR O DESACTIVAR -->

                            <form
                                method="POST"
                                action="cambiar_estado.php"
                                class="accion-completa"
                                onsubmit="return confirm('¿Cambiar el estado de esta mesa?');"
                            >

                                <input
                                    type="hidden"
                                    name="id_mesa"
                                    value="<?= $idMesa; ?>"
                                >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= escapar($csrfToken); ?>"
                                >

                                <button
                                    type="submit"
                                    class="btn <?= $activa ? 'btn-rojo' : 'btn-verde'; ?>"
                                >
                                    <?= $activa ? 'Desactivar mesa' : 'Activar mesa'; ?>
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