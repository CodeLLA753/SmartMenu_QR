<?php

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| VALIDAR PETICIÓN
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

$modulo = $_POST['modulo'] ?? '';
$accion = $_POST['accion'] ?? '';

/*
|--------------------------------------------------------------------------
| VALIDAR MÓDULO
|--------------------------------------------------------------------------
*/

$modulosPermitidos = [
    'solicitudes',
    'pedidos',
    'cuentas'
];

if (
    !is_string($modulo) ||
    !in_array($modulo, $modulosPermitidos, true)
) {
    http_response_code(400);
    exit('Módulo no válido.');
}

$destino = $modulo . '/index.php';

/*
|--------------------------------------------------------------------------
| VALIDAR TOKEN CSRF
|--------------------------------------------------------------------------
*/

$csrfFormulario = $_POST['csrf_token'] ?? '';
$csrfSesion = $_SESSION['csrf_masivas'] ?? '';

if (
    !is_string($csrfFormulario) ||
    !is_string($csrfSesion) ||
    $csrfFormulario === '' ||
    $csrfSesion === '' ||
    !hash_equals($csrfSesion, $csrfFormulario)
) {

    $_SESSION['mensaje_masivo'] =
        'La sesión de seguridad ha cambiado. Inténtalo nuevamente.';

    header('Location: ' . $destino);
    exit;
}

/*
|--------------------------------------------------------------------------
| VALIDAR ACCIÓN
|--------------------------------------------------------------------------
*/

$transiciones = [

    'solicitudes' => [
        'atendida' => 'pendiente',
        'cancelada' => 'pendiente'
    ],

    'pedidos' => [
        'preparando' => 'pendiente',
        'listo' => 'preparando',
        'entregado' => 'listo',
        'cancelado' => 'pendiente'
    ],

    'cuentas' => [
        'pendiente_pago' => 'abierta'
    ]

];

if (
    !is_string($accion) ||
    !isset($transiciones[$modulo][$accion])
) {
    http_response_code(400);
    exit('Acción no permitida.');
}

$estadoAnterior = $transiciones[$modulo][$accion];

/*
|--------------------------------------------------------------------------
| VALIDAR REGISTROS SELECCIONADOS
|--------------------------------------------------------------------------
*/

$ids = $_POST['ids'] ?? [];

if (!is_array($ids)) {
    $ids = [];
}

$idsValidos = [];

foreach ($ids as $id) {

    $idValidado = filter_var(
        $id,
        FILTER_VALIDATE_INT
    );

    if (
        $idValidado !== false &&
        $idValidado > 0
    ) {
        $idsValidos[] = (int) $idValidado;
    }
}

$idsValidos = array_values(
    array_unique($idsValidos)
);

if (empty($idsValidos)) {

    $_SESSION['mensaje_masivo'] =
        'Debes seleccionar al menos un registro.';

    header('Location: ' . $destino);
    exit;
}

if (count($idsValidos) > 500) {

    $_SESSION['mensaje_masivo'] =
        'No puedes procesar más de 500 registros a la vez.';

    header('Location: ' . $destino);
    exit;
}

/*
|--------------------------------------------------------------------------
| PREPARAR OPERACIÓN
|--------------------------------------------------------------------------
*/

$marcadores = implode(
    ',',
    array_fill(0, count($idsValidos), '?')
);

try {

    $pdo->beginTransaction();

    /*
    |--------------------------------------------------------------------------
    | SOLICITUDES
    |--------------------------------------------------------------------------
    */

    if ($modulo === 'solicitudes') {

        $sql = "
            UPDATE solicitudes s
            INNER JOIN cuentas c
                ON s.id_cuenta = c.id_cuenta
            INNER JOIN mesas m
                ON c.id_mesa = m.id_mesa

            SET s.estado = ?

            WHERE m.id_restaurante = ?
            AND s.estado = ?
            AND s.id_solicitud IN ($marcadores)
        ";

    }

    /*
    |--------------------------------------------------------------------------
    | PEDIDOS
    |--------------------------------------------------------------------------
    */

    elseif ($modulo === 'pedidos') {

        $sql = "
            UPDATE pedidos p
            INNER JOIN cuentas c
                ON p.id_cuenta = c.id_cuenta
            INNER JOIN mesas m
                ON c.id_mesa = m.id_mesa

            SET p.estado = ?

            WHERE m.id_restaurante = ?
            AND p.estado = ?
            AND p.id_pedido IN ($marcadores)
        ";

    }

    /*
    |--------------------------------------------------------------------------
    | CUENTAS
    |--------------------------------------------------------------------------
    */

    else {

        $sql = "
            UPDATE cuentas c
            INNER JOIN mesas m
                ON c.id_mesa = m.id_mesa

            SET c.estado = ?

            WHERE m.id_restaurante = ?
            AND c.estado = ?
            AND c.id_cuenta IN ($marcadores)
        ";

    }

    /*
    |--------------------------------------------------------------------------
    | EJECUTAR CONSULTA
    |--------------------------------------------------------------------------
    */

    $parametros = array_merge(
        [
            $accion,
            $idRestaurante,
            $estadoAnterior
        ],
        $idsValidos
    );

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametros);

    $actualizados = $stmt->rowCount();

    $pdo->commit();

    $_SESSION['mensaje_masivo'] =
        "Operación completada. Registros actualizados: $actualizados.";

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'SmartMenu QR - Acciones masivas: ' .
        $e->getMessage()
    );

    $_SESSION['mensaje_masivo'] =
        'Ocurrió un error al procesar los registros.';
}

/*
|--------------------------------------------------------------------------
| REGRESAR AL MÓDULO
|--------------------------------------------------------------------------
*/

header('Location: ' . $destino);
exit;