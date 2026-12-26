<?php

session_start();

require_once '../config/database.php';

$token = $_GET['token'] ?? '';
$tipo = $_GET['tipo'] ?? '';

if (
    !is_string($token) ||
    !preg_match('/^[a-f0-9]{64}$/i', $token)
) {
    die('Mesa no válida.');
}

if (!in_array($tipo, ['asistencia', 'cuenta'], true)) {
    die('Solicitud no válida.');
}

function escapar($valor) {
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| BUSCAR MESA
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
    die('Mesa no encontrada.');
}

/*
|--------------------------------------------------------------------------
| BUSCAR CUENTA ABIERTA
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT id_cuenta
    FROM cuentas
    WHERE id_mesa = ?
    AND estado = 'abierta'
    ORDER BY id_cuenta DESC
    LIMIT 1
");

$stmt->execute([$mesa['id_mesa']]);

$cuenta = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$cuenta) {
    die('No existe una cuenta abierta para esta mesa.');
}

/*
|--------------------------------------------------------------------------
| REGISTRAR SOLICITUD Y NOTIFICACIÓN
|--------------------------------------------------------------------------
*/

$solicitudExistente = false;
$error = '';

try {

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id_solicitud
        FROM solicitudes
        WHERE id_cuenta = ?
        AND tipo = ?
        AND estado = 'pendiente'
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([
        $cuenta['id_cuenta'],
        $tipo
    ]);

    $solicitudExistente = (bool) $stmt->fetch();

    if (!$solicitudExistente) {

        $mensaje = $tipo === 'asistencia'
            ? 'Cliente solicita asistencia.'
            : 'Cliente solicita cuenta.';

        $stmt = $pdo->prepare("
            INSERT INTO solicitudes
            (
                id_cuenta,
                tipo,
                estado,
                mensaje
            )
            VALUES (?, ?, 'pendiente', ?)
        ");

        $stmt->execute([
            $cuenta['id_cuenta'],
            $tipo,
            $mensaje
        ]);

        $titulo = $tipo === 'asistencia'
            ? 'Solicitud de asistencia'
            : 'Solicitud de cuenta';

        $stmt = $pdo->prepare("
            INSERT INTO notificaciones
            (
                id_restaurante,
                tipo,
                titulo,
                mensaje
            )
            VALUES (?, ?, ?, ?)
        ");

        $stmt->execute([
            $mesa['id_restaurante'],
            $tipo,
            $titulo,
            'Mesa ' . $mesa['numero_mesa']
        ]);
    }

    $pdo->commit();

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    $error = 'No se pudo registrar la solicitud.';
}

/*
|--------------------------------------------------------------------------
| CONTENIDO SEGÚN SOLICITUD
|--------------------------------------------------------------------------
*/

if ($tipo === 'asistencia') {

    $icono = '🙋';
    $titulo = 'Asistencia solicitada';
    $descripcion = 'Nuestro personal atenderá tu solicitud.';

} else {

    $icono = '📄';
    $titulo = 'Cuenta solicitada';
    $descripcion = 'El personal preparará tu cuenta.';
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

<title>Solicitud | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/menu.css"
>

<style>

.pagina-confirmacion {
    min-height: 85vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 25px 0;
}

.confirmacion-card {
    width: 100%;
    max-width: 480px;
    padding: 38px 25px;
    text-align: center;
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 22px;
}

.confirmacion-icono {
    width: 85px;
    height: 85px;
    margin: 0 auto 25px;
    border-radius: 50%;
    background: #30291f;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 40px;
}

.confirmacion-marca {
    color: var(--dorado);
    font-size: 13px;
    letter-spacing: 2px;
    text-transform: uppercase;
}

.confirmacion-titulo {
    color: var(--texto);
    font-size: 27px;
    margin: 20px 0 12px;
}

.confirmacion-descripcion {
    color: var(--secundario);
    font-size: 15px;
    line-height: 1.7;
}

.confirmacion-mesa {
    display: inline-block;
    margin: 25px 0;
    padding: 10px 22px;
    border: 1px solid var(--dorado);
    border-radius: 30px;
    color: var(--dorado);
    font-weight: 600;
}

.confirmacion-aviso {
    background: #30291f;
    border-radius: 12px;
    padding: 15px;
    color: var(--dorado);
    font-size: 13px;
    margin-bottom: 25px;
}

.confirmacion-error {
    color: var(--rojo);
}

.confirmacion-acciones {
    margin-top: 15px;
}

.confirmacion-acciones .boton {
    width: 100%;
    min-height: 50px;
}

</style>

</head>

<body>

<div class="contenedor">

<main class="pagina-confirmacion">

    <section class="confirmacion-card">

        <div class="confirmacion-marca">
            <?= escapar($mesa['restaurante']); ?>
        </div>

        <div class="confirmacion-icono">
            <?= $error ? '!' : $icono; ?>
        </div>

        <?php if ($error): ?>

            <h1 class="confirmacion-titulo">
                No se pudo enviar
            </h1>

            <p class="confirmacion-error">
                <?= escapar($error); ?>
            </p>

        <?php else: ?>

            <h1 class="confirmacion-titulo">
                <?= escapar($titulo); ?>
            </h1>

            <p class="confirmacion-descripcion">
                <?= escapar($descripcion); ?>
            </p>

            <div class="confirmacion-mesa">
                Mesa <?= escapar($mesa['numero_mesa']); ?>
            </div>

            <?php if ($solicitudExistente): ?>

                <div class="confirmacion-aviso">
                    Ya tienes una solicitud pendiente de este tipo.
                </div>

            <?php else: ?>

                <div class="confirmacion-aviso">
                    Tu solicitud se registró correctamente.
                </div>

            <?php endif; ?>

        <?php endif; ?>

        <div class="confirmacion-acciones">

            <a
                class="boton"
                href="menu.php?token=<?= urlencode($token); ?>"
            >
                Volver al menú
            </a>

        </div>

    </section>

</main>

</div>

</body>

</html>