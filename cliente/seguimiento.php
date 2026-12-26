<?php

session_start();

require_once __DIR__ . '/../config/database.php';

function escapar($valor) {
    return htmlspecialchars(
        (string) ($valor ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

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
| VALIDAR MESA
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
| VALIDAR CUENTA DE LA SESIÓN
|--------------------------------------------------------------------------
*/

$idCuenta = (int) (
    $_SESSION['cuentas_cliente'][$mesa['id_mesa']] ?? 0
);

$pedidos = [];

if ($idCuenta > 0) {

    $stmt = $pdo->prepare("
        SELECT
            p.id_pedido,
            p.codigo_pedido,
            p.estado,
            p.total,
            p.fecha_pedido
        FROM pedidos p
        INNER JOIN cuentas c
            ON p.id_cuenta = c.id_cuenta
        WHERE c.id_cuenta = ?
        AND c.id_mesa = ?
        ORDER BY p.fecha_pedido DESC, p.id_pedido DESC
    ");

    $stmt->execute([
        $idCuenta,
        $mesa['id_mesa']
    ]);

    $pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$etapas = [
    'pendiente',
    'preparando',
    'listo',
    'entregado'
];

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Mis pedidos | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/menu.css"
>

<style>

.seguimiento-header {
    text-align: center;
    padding: 35px 0;
    border-bottom: 1px solid var(--borde);
}

.seguimiento-header h1 {
    font-size: 30px;
    margin-bottom: 10px;
}

.seguimiento-header p {
    color: var(--secundario);
}

.seguimiento-contenido {
    max-width: 850px;
    margin: 30px auto;
}

.seguimiento-volver {
    display: inline-block;
    margin-bottom: 25px;
    color: var(--dorado);
}

.pedido-card {
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 18px;
    padding: 25px;
    margin-bottom: 20px;
}

.pedido-superior {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    align-items: center;
}

.pedido-superior h2 {
    margin: 0;
    font-size: 19px;
    overflow-wrap: anywhere;
}

.pedido-fecha {
    color: var(--secundario);
    font-size: 13px;
    margin: 12px 0;
}

.pedido-total {
    color: var(--dorado);
    font-size: 20px;
    font-weight: bold;
}

.estado-actual {
    display: inline-block;
    padding: 9px 15px;
    border-radius: 25px;
    background: #30291f;
    color: var(--dorado);
    font-size: 13px;
    font-weight: 600;
    margin: 15px 0;
}

.etapas {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 10px;
    margin-top: 25px;
}

.etapa {
    text-align: center;
    position: relative;
}

.etapa-circulo {
    width: 35px;
    height: 35px;
    margin: 0 auto 10px;
    border-radius: 50%;
    border: 2px solid var(--borde);
    display: flex;
    justify-content: center;
    align-items: center;
    color: var(--secundario);
    font-weight: bold;
}

.etapa.activa .etapa-circulo {
    background: var(--dorado);
    border-color: var(--dorado);
    color: #111;
}

.etapa span {
    font-size: 12px;
    color: var(--secundario);
}

.etapa.activa span {
    color: var(--texto);
}

.estado-cancelado {
    background: #392326;
    color: var(--rojo);
}

.sin-pedidos {
    text-align: center;
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 18px;
    padding: 45px 20px;
}

.sin-pedidos p {
    color: var(--secundario);
}

.actualizar {
    width: 100%;
    margin: 20px 0;
    border: none;
    cursor: pointer;
}

@media(max-width:600px) {

    .pedido-card {
        padding: 18px;
    }

    .etapas {
        gap: 4px;
    }

    .etapa span {
        font-size: 10px;
    }

    .etapa-circulo {
        width: 30px;
        height: 30px;
    }

}

</style>

</head>

<body>

<div class="contenedor">

<header class="seguimiento-header">

    <h1>📋 Mis pedidos</h1>

    <p>
        <?= escapar($mesa['restaurante']); ?>
    </p>

    <div class="mesa">
        Mesa <?= escapar($mesa['numero_mesa']); ?>
    </div>

</header>

<main class="seguimiento-contenido">

    <a
        class="seguimiento-volver"
        href="menu.php?token=<?= urlencode($token); ?>"
    >
        ← Volver al menú
    </a>

    <?php if (empty($pedidos)): ?>

        <section class="sin-pedidos">

            <h2>No hay pedidos para mostrar</h2>

            <p>
                Cuando confirmes un pedido desde este dispositivo,
                podrás consultar su estado aquí.
            </p>

        </section>

    <?php else: ?>

        <h2 class="titulo-seccion">
            Estado de tus pedidos
        </h2>

        <p class="descripcion-seccion">
            Consulta el progreso de tus pedidos.
        </p>

        <button
            type="button"
            class="boton actualizar"
            onclick="window.location.reload();"
        >
            Actualizar estados
        </button>

        <?php foreach ($pedidos as $pedido): ?>

            <?php

            $estado = $pedido['estado'];

            $indiceActual = array_search(
                $estado,
                $etapas,
                true
            );

            ?>

            <article class="pedido-card">

                <div class="pedido-superior">

                    <h2>
                        <?= escapar($pedido['codigo_pedido']); ?>
                    </h2>

                    <div class="pedido-total">
                        $<?= number_format(
                            (float) $pedido['total'],
                            2
                        ); ?>
                    </div>

                </div>

                <p class="pedido-fecha">
                    <?= escapar($pedido['fecha_pedido']); ?>
                </p>

                <?php if ($estado === 'cancelado'): ?>

                    <div class="estado-actual estado-cancelado">
                        Pedido cancelado
                    </div>

                <?php else: ?>

                    <div class="estado-actual">
                        <?= ucfirst(escapar($estado)); ?>
                    </div>

                    <div class="etapas">

                        <?php foreach ($etapas as $indice => $etapa): ?>

                            <?php
                            $completada = $indiceActual !== false
                                && $indice <= $indiceActual;
                            ?>

                            <div class="etapa <?= $completada ? 'activa' : ''; ?>">

                                <div class="etapa-circulo">

                                    <?= $completada ? '✓' : ($indice + 1); ?>

                                </div>

                                <span>
                                    <?= ucfirst($etapa); ?>
                                </span>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </article>

        <?php endforeach; ?>

    <?php endif; ?>

</main>

<footer class="pie">

    <p>
        Menú digital impulsado por SmartMenu QR
    </p>

</footer>

</div>

</body>

</html>