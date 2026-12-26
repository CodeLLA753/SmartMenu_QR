document.addEventListener('DOMContentLoaded', function () {

    const elementos = {
        categorias: document.getElementById('totalCategorias'),
        productos: document.getElementById('totalProductos'),
        mesas: document.getElementById('totalMesas'),
        pedidos: document.getElementById('totalPedidos'),
        solicitudes: document.getElementById('totalSolicitudes'),
        cuentas: document.getElementById('totalCuentas'),
        consumo: document.getElementById('totalConsumo')
    };

    const estado = document.getElementById('estadoEstadisticas');

    const url = '/smartmenu_qr/admin/estadisticas.php';

    let consultando = false;

    const formatoDinero = new Intl.NumberFormat('es-MX', {
        style: 'currency',
        currency: 'MXN'
    });

    async function actualizarEstadisticas() {

        if (consultando) {
            return;
        }

        consultando = true;

        try {

            const respuesta = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store'
            });

            if (!respuesta.ok) {
                throw new Error('Error HTTP ' + respuesta.status);
            }

            const datos = await respuesta.json();

            if (!datos.ok || !datos.estadisticas) {
                throw new Error('Respuesta inválida.');
            }

            const estadisticas = datos.estadisticas;

            Object.keys(elementos).forEach(function (clave) {

                const elemento = elementos[clave];

                if (!elemento) {
                    return;
                }

                const valor = estadisticas[clave];

                if (
                    typeof valor !== 'number' ||
                    !Number.isFinite(valor)
                ) {
                    return;
                }

                elemento.textContent = clave === 'consumo'
                    ? formatoDinero.format(valor)
                    : String(valor);
            });

            if (estado) {
                estado.textContent = 'Estadísticas actualizadas';
            }

        } catch (error) {

            console.error('Error actualizando estadísticas:', error);

            if (estado) {
                estado.textContent =
                    'No se pudieron actualizar las estadísticas.';
            }

        } finally {

            consultando = false;
        }
    }

    actualizarEstadisticas();

    setInterval(actualizarEstadisticas, 5000);

});