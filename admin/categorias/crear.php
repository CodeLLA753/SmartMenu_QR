<?php

/*
|--------------------------------------------------------------------------
| SMARTMENU QR
| Crear categoría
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
| CONFIGURACIÓN
|--------------------------------------------------------------------------
*/

$idRestaurante = (int) $_SESSION['usuario']['id_restaurante'];

$error = '';
$nombre = '';
$activa = 1;

/*
|--------------------------------------------------------------------------
| TOKEN CSRF
|--------------------------------------------------------------------------
*/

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
| PROCESAR FORMULARIO
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nombreRecibido = $_POST['nombre'] ?? '';
    $estadoRecibido = $_POST['activa'] ?? '1';
    $csrfRecibido = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfRecibido) ||
        !hash_equals($csrfToken, $csrfRecibido)
    ) {

        $error = 'La sesión de seguridad no es válida. Actualiza la página.';

    } elseif (!is_string($nombreRecibido)) {

        $error = 'El nombre de la categoría no es válido.';

    } elseif (
        !is_string($estadoRecibido) ||
        !in_array($estadoRecibido, ['0', '1'], true)
    ) {

        $error = 'Selecciona un estado válido.';

    } else {

        $nombre = trim($nombreRecibido);
        $activa = (int) $estadoRecibido;

        /*
        |--------------------------------------------------------------------------
        | VALIDAR NOMBRE
        |--------------------------------------------------------------------------
        */

        if ($nombre === '') {

            $error = 'Introduce el nombre de la categoría.';

        } elseif (mb_strlen($nombre, 'UTF-8') > 100) {

            $error = 'El nombre no puede superar los 100 caracteres.';

        } else {

            try {

                /*
                |--------------------------------------------------------------------------
                | COMPROBAR DUPLICADOS
                |--------------------------------------------------------------------------
                */

                $stmt = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM categorias
                    WHERE id_restaurante = ?
                    AND LOWER(nombre) = LOWER(?)
                ");

                $stmt->execute([
                    $idRestaurante,
                    $nombre
                ]);

                if ((int) $stmt->fetchColumn() > 0) {

                    $error = 'Ya existe una categoría con ese nombre.';

                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | GUARDAR CATEGORÍA
                    |--------------------------------------------------------------------------
                    */

                    $stmt = $pdo->prepare("
                        INSERT INTO categorias
                        (
                            id_restaurante,
                            nombre,
                            activa
                        )
                        VALUES (?, ?, ?)
                    ");

                    $stmt->execute([
                        $idRestaurante,
                        $nombre,
                        $activa
                    ]);

                    $_SESSION['mensaje_categorias'] =
                        'Categoría creada correctamente.';

                    header('Location: index.php');
                    exit;
                }

            } catch (PDOException $e) {

                error_log(
                    'SmartMenu QR - Crear categoría: ' .
                    $e->getMessage()
                );

                if ($e->getCode() === '23000') {

                    $error = 'Ya existe una categoría con ese nombre.';

                } else {

                    $error = 'No se pudo guardar la categoría.';
                }
            }
        }
    }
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

<title>Agregar categoría | SmartMenu QR</title>

<link
    rel="stylesheet"
    href="/smartmenu_qr/assets/css/admin.css?v=15"
>

<style>

/* CONTENEDOR */

.crear-categoria {
    max-width: 720px;
    margin: 0 auto;
}

/* ENCABEZADO */

.crear-encabezado {
    margin-bottom: 28px;
}

.crear-encabezado h1 {
    margin: 0 0 10px;
    color: var(--texto);
    font-size: clamp(25px, 4vw, 32px);
}

.crear-encabezado p {
    margin: 0;
    color: var(--secundario);
    font-size: 14px;
}

/* TARJETA */

.crear-card {
    background: var(--tarjeta);
    border: 1px solid var(--borde);
    border-radius: 18px;
    padding: 30px;
}

/* ICONO */

.crear-icono {
    display: flex;
    align-items: center;
    justify-content: center;

    width: 60px;
    height: 60px;

    background: #30291f;
    color: var(--dorado);

    border-radius: 16px;
    font-size: 30px;

    margin-bottom: 25px;
}

/* FORMULARIO */

.crear-formulario {
    display: grid;
    gap: 25px;
}

.crear-campo {
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.crear-campo label {
    color: var(--texto);
    font-size: 14px;
    font-weight: 700;
    margin: 0;
}

.crear-campo input,
.crear-campo select {
    width: 100%;
    min-height: 48px;

    background: #272a2f;
    color: var(--texto);

    border: 1px solid var(--borde);
    border-radius: 10px;

    padding: 12px 15px;
    font-size: 15px;
}

.crear-campo input:focus,
.crear-campo select:focus {
    border-color: var(--dorado);
    outline: 2px solid rgba(197,157,101,.2);
}

.crear-ayuda {
    color: var(--secundario);
    font-size: 12px;
    line-height: 1.6;
}

/* ESTADO */

.crear-estado {
    background: #25272b;
    border: 1px solid var(--borde);
    border-radius: 12px;
    padding: 18px;
}

.crear-estado h3 {
    margin: 0 0 8px;
    color: var(--texto);
    font-size: 15px;
}

.crear-estado p {
    margin: 0 0 15px;
    color: var(--secundario);
    font-size: 12px;
}

.crear-estado select {
    width: 100%;
}

/* ACCIONES */

.crear-acciones {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 12px;

    padding-top: 22px;
    border-top: 1px solid var(--borde);
}

.crear-acciones .btn {
    min-height: 46px;
    padding: 12px 22px;
}

/* ERRORES */

.crear-error {
    background: #392326;
    border: 1px solid #704047;
    color: #f1aaaa;

    padding: 15px;
    border-radius: 10px;
    margin-bottom: 22px;
    font-size: 13px;
}

/* RESPONSIVE */

@media (max-width: 600px) {

    .crear-card {
        padding: 20px;
    }

    .crear-acciones {
        flex-direction: column-reverse;
    }

    .crear-acciones .btn {
        width: 100%;
    }

    .crear-icono {
        width: 52px;
        height: 52px;
        font-size: 25px;
    }
}

</style>

</head>

<body>

<div class="container">

    <div class="crear-categoria">

        <!-- VOLVER -->

        <a
            class="volver"
            href="index.php"
        >
            ← Volver a Categorías
        </a>

        <!-- ENCABEZADO -->

        <header class="crear-encabezado">

            <h1>Agregar categoría</h1>

            <p>
                Crea una nueva sección para organizar los productos
                de tu menú digital.
            </p>

        </header>

        <!-- FORMULARIO -->

        <section class="crear-card">

            <div
                class="crear-icono"
                aria-hidden="true"
            >
                ▦
            </div>

            <?php if ($error): ?>

                <div
                    class="crear-error"
                    role="alert"
                >
                    <?= escapar($error); ?>
                </div>

            <?php endif; ?>

            <form
                method="POST"
                class="crear-formulario"
            >

                <!-- TOKEN CSRF -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapar($csrfToken); ?>"
                >

                <!-- NOMBRE -->

                <div class="crear-campo">

                    <label for="nombre">
                        Nombre de la categoría
                    </label>

                    <input
                        type="text"
                        id="nombre"
                        name="nombre"
                        maxlength="100"
                        placeholder="Ejemplo: Bebidas calientes"
                        value="<?= escapar($nombre); ?>"
                        autocomplete="off"
                        required
                        autofocus
                    >

                    <span class="crear-ayuda">
                        Utiliza un nombre breve y descriptivo
                        para que los clientes identifiquen fácilmente
                        los productos.
                    </span>

                </div>

                <!-- ESTADO -->

                <div class="crear-estado">

                    <h3>Visibilidad de la categoría</h3>

                    <p>
                        Decide si esta categoría estará disponible
                        inmediatamente en el menú del cliente.
                    </p>

                    <div class="crear-campo">

                        <label for="activa">
                            Estado inicial
                        </label>

                        <select
                            name="activa"
                            id="activa"
                            required
                        >

                            <option
                                value="1"
                                <?= $activa === 1 ? 'selected' : ''; ?>
                            >
                                Activa
                            </option>

                            <option
                                value="0"
                                <?= $activa === 0 ? 'selected' : ''; ?>
                            >
                                Inactiva
                            </option>

                        </select>

                    </div>

                </div>

                <!-- ACCIONES -->

                <div class="crear-acciones">

                    <a
                        class="btn btn-secundario"
                        href="index.php"
                    >
                        Cancelar
                    </a>

                    <button
                        type="submit"
                        class="btn"
                    >
                        Guardar categoría
                    </button>

                </div>

            </form>

        </section>

    </div>

</div>

</body>

</html>