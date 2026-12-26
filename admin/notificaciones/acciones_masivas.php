<?php

require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

$csrfFormulario = $_POST['csrf_token'] ?? '';
$csrfSesion = $_SESSION['csrf_notificaciones'] ?? '';

if (
    !is_string($csrfFormulario) ||
    !is_string($csrfSesion) ||
    $csrfFormulario === '' ||
    $csrfSesion === '' ||
    !hash_equals($csrfSesion, $csrfFormulario)
) {
    http_response_code(403);
    exit('Solicitud no autorizada.');
}

$accion = $_POST['accion'] ?? '';

$accionesPermitidas = [
    'marcar_leidas',
    'eliminar_seleccionadas',
    'eliminar_todas'
];

if (!in_array($accion, $accionesPermitidas, true)) {
    http_response_code(400);
    exit('Acción no válida.');
}

$ids = $_POST['notificaciones'] ?? [];

if (!is_array($ids)) {
    $ids = [];
}

$idsValidos = [];

foreach ($ids as $id) {

    $valor = filter_var($id, FILTER_VALIDATE_INT);

    if ($valor !== false && $valor > 0) {
        $idsValidos[] = (int) $valor;
    }
}

$idsValidos = array_values(array_unique($idsValidos));

try {

    if ($accion === 'eliminar_todas') {

        $stmt = $pdo->prepare("
            DELETE FROM notificaciones
            WHERE id_restaurante = ?
        ");

        $stmt->execute([$idRestaurante]);

        $_SESSION['mensaje_notificaciones'] =
            'Todas las notificaciones fueron eliminadas.';

    } elseif (!empty($idsValidos)) {

        $marcadores = implode(
            ',',
            array_fill(0, count($idsValidos), '?')
        );

        if ($accion === 'marcar_leidas') {

            $sql = "
                UPDATE notificaciones
                SET leida = 1
                WHERE id_restaurante = ?
                AND id_notificacion IN ($marcadores)
            ";

        } else {

            $sql = "
                DELETE FROM notificaciones
                WHERE id_restaurante = ?
                AND id_notificacion IN ($marcadores)
            ";
        }

        $stmt = $pdo->prepare($sql);

        $stmt->execute(
            array_merge([$idRestaurante], $idsValidos)
        );

        $_SESSION['mensaje_notificaciones'] =
            'Operación completada correctamente.';

    } else {

        $_SESSION['mensaje_notificaciones'] =
            'Selecciona al menos una notificación.';
    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    $_SESSION['mensaje_notificaciones'] =
        'No se pudo completar la operación.';
}

header('Location: index.php');
exit;