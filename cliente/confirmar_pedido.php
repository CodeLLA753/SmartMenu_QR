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

/*
|--------------------------------------------------------------------------
| VALIDACIONES INICIALES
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

if (
    !isset($_SESSION['carrito']) ||
    !is_array($_SESSION['carrito']) ||
    empty($_SESSION['carrito'])
) {
    header(
        'Location: ver_carrito.php?token=' . urlencode($token)
    );
    exit;
}

$carrito = $_SESSION['carrito'];

$error = '';
$pedidoConfirmado = false;
$codigoPedido = '';
$totalPedido = 0;
$totalCuenta = 0;
$mesa = null;

/*
|--------------------------------------------------------------------------
| PROCESAR PEDIDO
|--------------------------------------------------------------------------
*/

try {

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | 1. VALIDAR MESA
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT
            m.id_mesa,
            m.id_restaurante,
            m.numero_mesa,
            r.nombre AS restaurante
        FROM mesas m
        INNER JOIN restaurantes r
            ON r.id_restaurante = m.id_restaurante
        WHERE m.token_qr = ?
        AND m.activa = 1
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$token]);

    $mesa = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$mesa) {
        throw new Exception('Mesa no encontrada o inactiva.');
    }

    /*
    |--------------------------------------------------------------------------
    | 2. VALIDAR CARRITO
    |--------------------------------------------------------------------------
    */

    $idsProductos = [];

    foreach ($carrito as $id => $cantidad) {

        $idValidado = filter_var(
            $id,
            FILTER_VALIDATE_INT
        );

        $cantidadValidada = filter_var(
            $cantidad,
            FILTER_VALIDATE_INT
        );

        if (
            $idValidado === false ||
            $idValidado <= 0 ||
            $cantidadValidada === false ||
            $cantidadValidada <= 0
        ) {
            throw new Exception(
                'El carrito contiene productos no válidos.'
            );
        }

        $idsProductos[] = (int) $idValidado;
    }

    if (empty($idsProductos)) {
        throw new Exception('El carrito está vacío.');
    }

    /*
    |--------------------------------------------------------------------------
    | 3. CONSULTAR PRODUCTOS
    |--------------------------------------------------------------------------
    */

    $marcadores = implode(
        ',',
        array_fill(0, count($idsProductos), '?')
    );

    $sql = "
        SELECT
            p.id_producto,
            p.nombre,
            p.precio,
            p.controlar_stock,
            p.stock_actual,
            p.estado_manual
        FROM productos p
        INNER JOIN categorias c
            ON c.id_categoria = p.id_categoria
            AND c.id_restaurante = p.id_restaurante
        WHERE p.id_producto IN ($marcadores)
        AND p.id_restaurante = ?
        AND p.activo = 1
        AND c.activa = 1
        FOR UPDATE
    ";

    $stmt = $pdo->prepare($sql);

    $parametros = array_merge(
        $idsProductos,
        [(int) $mesa['id_restaurante']]
    );

    $stmt->execute($parametros);

    $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($productos) !== count($idsProductos)) {
        throw new Exception(
            'Uno o más productos ya no están disponibles.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 4. VALIDAR DISPONIBILIDAD Y CALCULAR TOTAL
    |--------------------------------------------------------------------------
    */

    $totalCentavos = 0;

    foreach ($productos as $producto) {

        $idProducto = (int) $producto['id_producto'];

        $cantidad = (int) $carrito[$idProducto];

        if ($producto['estado_manual'] !== 'disponible') {
            throw new Exception(
                'El producto ' . $producto['nombre'] .
                ' está agotado.'
            );
        }

        if (
            (int) $producto['controlar_stock'] === 1 &&
            (int) $producto['stock_actual'] < $cantidad
        ) {
            throw new Exception(
                'No hay existencias suficientes de ' .
                $producto['nombre'] . '.'
            );
        }

        $precioCentavos = (int) round(
            (float) $producto['precio'] * 100
        );

        $totalCentavos += $precioCentavos * $cantidad;
    }

    $totalPedido = $totalCentavos / 100;

    if ($totalCentavos <= 0) {
        throw new Exception(
            'El total del pedido debe ser mayor que cero.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 5. BUSCAR CUENTA ABIERTA
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT id_cuenta
        FROM cuentas
        WHERE id_mesa = ?
        AND estado = 'abierta'
        ORDER BY id_cuenta DESC
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$mesa['id_mesa']]);

    $cuenta = $stmt->fetch(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | 6. CREAR CUENTA SI NO EXISTE
    |--------------------------------------------------------------------------
    */

    if ($cuenta) {

        $idCuenta = (int) $cuenta['id_cuenta'];

    } else {

        $stmt = $pdo->prepare("
            INSERT INTO cuentas
            (
                id_mesa,
                modo_cuenta,
                estado,
                total
            )
            VALUES
            (
                ?,
                'compartida',
                'abierta',
                0
            )
        ");

        $stmt->execute([
            $mesa['id_mesa']
        ]);

        $idCuenta = (int) $pdo->lastInsertId();
    }

    /*
    |--------------------------------------------------------------------------
    | 7. GENERAR CÓDIGO DE PEDIDO
    |--------------------------------------------------------------------------
    */

    $codigoPedido =
        'PED-' .
        date('YmdHis') .
        '-' .
        strtoupper(bin2hex(random_bytes(4)));

    /*
    |--------------------------------------------------------------------------
    | 8. CREAR PEDIDO
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        INSERT INTO pedidos
        (
            id_cuenta,
            codigo_pedido,
            estado,
            total
        )
        VALUES
        (
            ?,
            ?,
            'pendiente',
            ?
        )
    ");

    $stmt->execute([
        $idCuenta,
        $codigoPedido,
        number_format($totalPedido, 2, '.', '')
    ]);

    $idPedido = (int) $pdo->lastInsertId();

        /*
    |--------------------------------------------------------------------------
    | 9. GUARDAR DETALLES DEL PEDIDO
    |--------------------------------------------------------------------------
    */

    // Preparar consulta para guardar productos
    $stmtDetalle = $pdo->prepare("
        INSERT INTO detalle_pedido
        (
            id_pedido,
            id_producto,
            nombre_producto,
            cantidad,
            precio_unitario,
            estado
        )
        VALUES
        (
            ?, ?, ?, ?, ?, 'activo'
        )
    ");

    // Guardar los identificadores de cada detalle
    $idsDetalles = [];

    foreach ($productos as $producto) {

        $idProducto = (int) $producto['id_producto'];

        $cantidad = (int) $carrito[$idProducto];

        // Registrar producto dentro del pedido
        $stmtDetalle->execute([
            $idPedido,
            $idProducto,
            $producto['nombre'],
            $cantidad,
            $producto['precio']
        ]);

        // Obtener el ID del detalle recién insertado
        $idDetalle = (int) $pdo->lastInsertId();

        if ($idDetalle <= 0) {
            throw new RuntimeException(
                'No se pudo obtener el identificador del detalle.'
            );
        }

        // Relacionar producto con su detalle
        $idsDetalles[$idProducto] = $idDetalle;
    }
    
        /*
    |--------------------------------------------------------------------------
    | 9.1 DESCONTAR Y REGISTRAR INVENTARIO
    |--------------------------------------------------------------------------
    */

    $stmtDescontarStock = $pdo-*prepare("
        UPDATE productos*        SET stock_actual = stock_a*tual - ?
        WHERE id_producto*= ?
          AND id_restaurante =*?
          AND controlar_stock = *
          AND stock_actual >= ?
 *  ");

    $stmtMovimiento = $pdo-*prepare("
        INSERT INTO movi*ientos_inventario
        (
      *     id_producto,
            id_u*uario,
            id_detalle,
   *        tipo_movimiento,
         *  cantidad,
            existencia*anterior,
            existencia_n*eva,
            motivo
        )
*       VALUES
        (
          * ?, NULL, ?, 'venta', ?, ?, ?, ?
 *      )
    ");

    foreach ($pro*uctos as $producto) {

        $id*roducto = (int) $producto['id_producto'];
        $cantidad = (int) $*arrito[$idProducto];

        if (*int) $producto['controlar_stock'] *== 1) {
            continue;
    *   }

        // Stock obtenido me*iante SELECT ... FOR UPDATE
      * $stockAnterior = (int) $producto['stock_actual'];

        if ($stoc*Anterior < $cantidad) {
          * throw new RuntimeException(
     *          'Existencias insuficient*s de ' .
                $producto*'nombre']
            );
        }*
        $stockNuevo = $stockAnter*or - $cantidad;

        // Descon*ar existencias
        $stmtDescon*arStock->execute([
            $cantidad,
            $idProducto,
            (int) $mesa['id_restaurante'],
            $cantidad
       *]);

        if ($stmtDescontarSto*k->rowCount() !== 1) {
           *throw new RuntimeException(
      *         'No se pudo descontar el *nventario de ' .
                $*roducto['nombre']
            );
 *      }

        // Registrar movi*iento
        $stmtMovimiento->exe*ute([
            $idProducto,
            $idsDetalles[$idProducto],
            $cantidad,
            $stockAnterior,
            $stockNuevo,
            'Venta del pedido ' . $codigoPedido
        ]);
   *}

    /*
    |--------------------------------------------------------------------------
    | 10. ACTUALIZAR TOTAL ACUMULADO
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        UPDATE cuentas
        SET total = total + ?
        WHERE id_cuenta = ?
        AND estado = 'abierta'
    ");

    $stmt->execute([
        number_format($totalPedido, 2, '.', ''),
        $idCuenta
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception(
            'No se pudo actualizar la cuenta.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | 11. CONSULTAR TOTAL ACUMULADO
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT total
        FROM cuentas
        WHERE id_cuenta = ?
    ");

    $stmt->execute([$idCuenta]);

    $totalCuenta = (float) $stmt->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | 12. GENERAR NOTIFICACIÓN
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        INSERT INTO notificaciones
        (
            id_restaurante,
            tipo,
            titulo,
            mensaje,
            leida
        )
        VALUES
        (
            ?,
            'pedido',
            ?,
            ?,
            0
        )
    ");

    $stmt->execute([
        $mesa['id_restaurante'],
        'Nuevo pedido',
        'Mesa ' . $mesa['numero_mesa'] .
        ' realizó el pedido ' . $codigoPedido
    ]);

    /*
    |--------------------------------------------------------------------------
    | 13. CONFIRMAR TRANSACCIÓN
    |--------------------------------------------------------------------------
    */

    $pdo->commit();

    /*
    |--------------------------------------------------------------------------
    | 14. ASOCIAR CUENTA A LA SESIÓN
    |--------------------------------------------------------------------------
    */

    if (
        !isset($_SESSION['cuentas_cliente']) ||
        !is_array($_SESSION['cuentas_cliente'])
    ) {
        $_SESSION['cuentas_cliente'] = [];
    }

    $_SESSION['cuentas_cliente'][
        (int) $mesa['id_mesa']
    ] = $idCuenta;

    /*
    |--------------------------------------------------------------------------
    | 15. VACIAR CARRITO
    |--------------------------------------------------------------------------
    */

    unset($_SESSION['carrito']);

    $pedidoConfirmado = true;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'SmartMenu QR - Error al confirmar pedido: ' .
        $e->getMessage()
    );

    $error = 'No se pudo confirmar el pedido. ' .
             'Comprueba los productos e inténtalo de nuevo.';
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Pedido confirmado | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/menu.css"
>

<style>

.confirmacion-pagina {
    min-height: 85vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 30px 15px;
}

.confirmacion-card {
    width: 100%;
    max-width: 500px;
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 22px;
    padding: 35px 25px;
    text-align: center;
}

.confirmacion-icono {
    width: 84px;
    height: 84px;
    margin: 0 auto 25px;
    border-radius: 50%;
    background: #203328;
    color: var(--verde);
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 45px;
}

.confirmacion-icono.error {
    background: #392326;
    color: var(--rojo);
}

.confirmacion-marca {
    color: var(--dorado);
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 2px;
}

.confirmacion-titulo {
    font-size: 28px;
    margin: 20px 0 10px;
}

.confirmacion-descripcion {
    color: var(--secundario);
    font-size: 14px;
    line-height: 1.7;
}

.confirmacion-codigo {
    margin: 25px 0;
    padding: 20px 12px;
    border: 1px dashed var(--dorado);
    border-radius: 12px;
}

.confirmacion-codigo small {
    display: block;
    color: var(--secundario);
    margin-bottom: 10px;
}

.confirmacion-codigo strong {
    color: var(--dorado);
    font-size: 18px;
    overflow-wrap: anywhere;
}

.confirmacion-datos {
    margin-top: 25px;
}

.confirmacion-fila {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid var(--borde);
    text-align: left;
}

.confirmacion-fila span {
    color: var(--secundario);
}

.confirmacion-total {
    color: var(--dorado);
    font-size: 21px;
}

.confirmacion-aviso {
    background: #252c27;
    color: var(--verde);
    border-radius: 12px;
    padding: 14px;
    margin: 25px 0;
    font-size: 13px;
}

.confirmacion-botones {
    display: grid;
    gap: 12px;
    margin-top: 25px;
}

.confirmacion-botones .boton {
    width: 100%;
    min-height: 52px;
}

@media (max-width: 600px) {

    .confirmacion-card {
        padding: 28px 18px;
    }

    .confirmacion-titulo {
        font-size: 24px;
    }

    .confirmacion-total {
        font-size: 19px;
    }

}

</style>

</head>

<body>

<div class="contenedor">

<main class="confirmacion-pagina">

<section class="confirmacion-card">

<?php if ($pedidoConfirmado): ?>

    <div class="confirmacion-marca">
        <?= escapar($mesa['restaurante']); ?>
    </div>

    <div class="confirmacion-icono">
        ✓
    </div>

    <h1 class="confirmacion-titulo">
        ¡Pedido confirmado!
    </h1>

    <p class="confirmacion-descripcion">
        Tu pedido ha sido enviado correctamente al restaurante.
    </p>

    <div class="confirmacion-codigo">

        <small>Código de pedido</small>

        <strong>
            <?= escapar($codigoPedido); ?>
        </strong>

    </div>

    <div class="confirmacion-datos">

        <div class="confirmacion-fila">

            <span>Mesa</span>

            <strong>
                <?= escapar($mesa['numero_mesa']); ?>
            </strong>

        </div>

        <div class="confirmacion-fila">

            <span>Importe del pedido</span>

            <strong>
                $<?= number_format($totalPedido, 2); ?>
            </strong>

        </div>

        <div class="confirmacion-fila">

            <span>Total acumulado</span>

            <strong class="confirmacion-total">
                $<?= number_format($totalCuenta, 2); ?>
            </strong>

        </div>

    </div>

    <div class="confirmacion-aviso">
        Tu pedido está registrado y pendiente de preparación.
    </div>

    <!-- BOTONES -->

    <div class="confirmacion-botones">

        <a
            class="boton"
            href="seguimiento.php?token=<?= urlencode($token); ?>"
        >
            📋 Seguir mi pedido
        </a>

        <a
            class="boton boton-secundario"
            href="menu.php?token=<?= urlencode($token); ?>"
        >
            Volver al menú
        </a>

    </div>

<?php else: ?>

    <div class="confirmacion-icono error">
        !
    </div>

    <h1 class="confirmacion-titulo">
        No se pudo confirmar el pedido
    </h1>

    <p class="confirmacion-descripcion">
        <?= escapar($error); ?>
    </p>

    <div class="confirmacion-botones">

        <a
            class="boton"
            href="ver_carrito.php?token=<?= urlencode($token); ?>"
        >
            Volver al carrito
        </a>

    </div>

<?php endif; ?>

</section>

</main>

</div>

</body>

</html>