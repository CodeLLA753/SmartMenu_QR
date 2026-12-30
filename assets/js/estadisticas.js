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
    const periodoConsumo = document.getElementById('periodoConsumo');
    const periodoCorte = document.getElementById('periodoCorteConsumo');
    const formularioCorte = document.getElementById('formCorteConsumo');
    const abrirDialogoCorte = document.getElementById('abrirDialogoCorte');
    const dialogoCorte = document.getElementById('dialogoCorteConsumo');
    const confirmarCorte = document.getElementById('confirmarCorteConsumo');
    const botonConfirmarCorte = document.getElementById('confirmarCorteBoton');
    const cancelarCorte = document.getElementById('cancelarCorteConsumo');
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

            const urlEstadisticas = new URL(url, window.location.origin);

            if (periodoConsumo) {
                urlEstadisticas.searchParams.set(
                    'periodo',
                    periodoConsumo.value
                );
            }

            const respuesta = await fetch(urlEstadisticas, {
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

    if (periodoConsumo) {
        periodoConsumo.addEventListener('change', function () {
            if (periodoCorte) {
                periodoCorte.value = periodoConsumo.value;
            }

            actualizarEstadisticas();
        });
    }

    if (formularioCorte) {
        if (abrirDialogoCorte) {
            abrirDialogoCorte.addEventListener('click', function () {
                if (
                    dialogoCorte &&
                    typeof dialogoCorte.showModal === 'function'
                ) {
                    dialogoCorte.showModal();
                    confirmarCorte.focus();
                    return;
                }

                if (confirm(
                    '¿Registrar el corte de turno? El indicador comenzará desde $0.00. ' +
                    'No se eliminarán ventas, pedidos ni cuentas.'
                )) {
                    confirmarCorte.checked = true;
                    formularioCorte.submit();
                }
            });
        }

        if (confirmarCorte && botonConfirmarCorte) {
            confirmarCorte.addEventListener('change', function () {
                botonConfirmarCorte.disabled = !confirmarCorte.checked;
            });
        }

        if (cancelarCorte && dialogoCorte) {
            cancelarCorte.addEventListener('click', function () {
                dialogoCorte.close();
            });
        }

        if (dialogoCorte && abrirDialogoCorte) {
            dialogoCorte.addEventListener('close', function () {
                confirmarCorte.checked = false;
                botonConfirmarCorte.disabled = true;
                abrirDialogoCorte.focus();
            });
        }

        formularioCorte.addEventListener('submit', function (evento) {
            if (!confirmarCorte.checked) {
                evento.preventDefault();
                abrirDialogoCorte.focus();
            }
        });
    }

});