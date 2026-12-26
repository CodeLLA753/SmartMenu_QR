document.addEventListener('DOMContentLoaded', function () {

    const contador = document.getElementById('contadorNotificaciones');
    const lista = document.getElementById('listaNotificaciones');
    const estado = document.getElementById('estadoNotificaciones');
    const botonSonido = document.getElementById('botonSonido');
    const aviso = document.getElementById('avisoPedido');

    if (!contador || !lista || !estado) {
        return;
    }

    const url = '/smartmenu_qr/admin/notificaciones/consultar.php';

    let sonidoActivo = false;
    let audioContext = null;
    let ultimoId = 0;
    let primeraConsulta = true;
    let consultando = false;

    /*
    |--------------------------------------------------------------------------
    | SONIDO
    |--------------------------------------------------------------------------
    */

    function reproducirSonido() {

        if (!sonidoActivo || !audioContext) {
            return;
        }

        if (audioContext.state !== 'running') {
            return;
        }

        const ahora = audioContext.currentTime;

        [0, 0.22].forEach(function (retraso) {

            const oscilador = audioContext.createOscillator();
            const volumen = audioContext.createGain();

            oscilador.type = 'sine';
            oscilador.frequency.value = 880;

            volumen.gain.setValueAtTime(
                0.0001,
                ahora + retraso
            );

            volumen.gain.exponentialRampToValueAtTime(
                0.18,
                ahora + retraso + 0.02
            );

            volumen.gain.exponentialRampToValueAtTime(
                0.0001,
                ahora + retraso + 0.18
            );

            oscilador.connect(volumen);
            volumen.connect(audioContext.destination);

            oscilador.start(ahora + retraso);
            oscilador.stop(ahora + retraso + 0.2);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | ACTIVAR SONIDO
    |--------------------------------------------------------------------------
    */

    if (botonSonido) {

        botonSonido.addEventListener('click', async function () {

            if (sonidoActivo) {

                sonidoActivo = false;
                botonSonido.textContent = '🔇 Activar sonido';
                botonSonido.setAttribute('aria-pressed', 'false');

                return;
            }

            try {

                const AudioContextClass =
                    window.AudioContext || window.webkitAudioContext;

                if (!AudioContextClass) {
                    alert('Tu navegador no admite sonido.');
                    return;
                }

                if (!audioContext) {
                    audioContext = new AudioContextClass();
                }

                await audioContext.resume();

                sonidoActivo = audioContext.state === 'running';

                botonSonido.textContent = sonidoActivo
                    ? '🔊 Sonido activado'
                    : '🔇 Activar sonido';

                botonSonido.setAttribute(
                    'aria-pressed',
                    String(sonidoActivo)
                );

                if (sonidoActivo) {
                    reproducirSonido();
                }

            } catch (error) {

                console.error(error);
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | CREAR ELEMENTOS
    |--------------------------------------------------------------------------
    */

    function crearElemento(etiqueta, clase, texto) {

        const elemento = document.createElement(etiqueta);

        elemento.className = clase;
        elemento.textContent = texto;

        return elemento;
    }

    /*
    |--------------------------------------------------------------------------
    | MOSTRAR PEDIDO
    |--------------------------------------------------------------------------
    */

    function crearTarjetaPedido(notificacion) {

        const pedido = notificacion.pedido;

        const tarjeta = document.createElement('article');
        tarjeta.className = 'notificacion-item pedido-notificacion';

        // Encabezado
        const encabezado = document.createElement('div');
        encabezado.className = 'pedido-notificacion-header';

        const titulo = crearElemento(
            'strong',
            'pedido-notificacion-mesa',
            '🪑 Mesa ' + pedido.mesa
        );

        const hora = crearElemento(
            'span',
            'pedido-notificacion-hora',
            '🕒 ' + pedido.hora
        );

        encabezado.append(titulo, hora);

        tarjeta.appendChild(encabezado);

        // Etiqueta
        tarjeta.appendChild(
            crearElemento(
                'span',
                'pedido-notificacion-etiqueta',
                'Nuevo pedido'
            )
        );

        // Productos
        const productos = document.createElement('ul');
        productos.className = 'pedido-notificacion-productos';

        pedido.productos.forEach(function (producto) {

            const elemento = document.createElement('li');

            const nombre = crearElemento(
                'span',
                '',
                producto.nombre_producto
            );

            const cantidad = crearElemento(
                'strong',
                '',
                'x' + producto.cantidad
            );

            elemento.append(nombre, cantidad);

            productos.appendChild(elemento);
        });

        tarjeta.appendChild(productos);

        // Total
        const total = crearElemento(
            'div',
            'pedido-notificacion-total',
            'Total: ' + new Intl.NumberFormat('es-MX', {
                style: 'currency',
                currency: 'MXN'
            }).format(pedido.total)
        );

        tarjeta.appendChild(total);

        // Ver pedido
        const enlace = document.createElement('a');

        enlace.className = 'boton pedido-notificacion-boton';

        enlace.href =
            '/smartmenu_qr/admin/pedidos/ver.php?id=' +
            encodeURIComponent(pedido.id_pedido);

        enlace.textContent = 'Ver pedido';

        tarjeta.appendChild(enlace);

        return tarjeta;
    }

    /*
    |--------------------------------------------------------------------------
    | MOSTRAR NOTIFICACIÓN NORMAL
    |--------------------------------------------------------------------------
    */

    function crearTarjetaNormal(notificacion) {

        const tarjeta = document.createElement('article');
        tarjeta.className = 'notificacion-item';

        tarjeta.appendChild(
            crearElemento(
                'strong',
                'notificacion-titulo',
                notificacion.titulo
            )
        );

        tarjeta.appendChild(
            crearElemento(
                'p',
                'notificacion-mensaje',
                notificacion.mensaje
            )
        );

        tarjeta.appendChild(
            crearElemento(
                'small',
                'notificacion-fecha',
                notificacion.fecha
            )
        );

        return tarjeta;
    }

    /*
    |--------------------------------------------------------------------------
    | MOSTRAR LISTA
    |--------------------------------------------------------------------------
    */

    function mostrarNotificaciones(notificaciones) {

        lista.replaceChildren();

        if (notificaciones.length === 0) {

            lista.appendChild(
                crearElemento(
                    'p',
                    'sin-notificaciones',
                    'No tienes notificaciones pendientes.'
                )
            );

            return;
        }

        notificaciones.forEach(function (notificacion) {

            if (
                notificacion.tipo === 'pedido' &&
                notificacion.pedido
            ) {

                lista.appendChild(
                    crearTarjetaPedido(notificacion)
                );

            } else {

                lista.appendChild(
                    crearTarjetaNormal(notificacion)
                );
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | CONSULTAR NOTIFICACIONES
    |--------------------------------------------------------------------------
    */

    async function consultarNotificaciones() {

        if (consultando) {
            return;
        }

        consultando = true;

        try {

            const respuesta = await fetch(url, {
                cache: 'no-store',
                credentials: 'same-origin'
            });

            if (!respuesta.ok) {
                throw new Error('Error HTTP ' + respuesta.status);
            }

            const datos = await respuesta.json();

            if (!datos.ok) {
                throw new Error('Respuesta inválida.');
            }

            contador.textContent = datos.total;

            mostrarNotificaciones(datos.notificaciones);

            const ids = datos.notificaciones
                .map(n => Number(n.id_notificacion))
                .filter(id => Number.isSafeInteger(id) && id > 0);

            const mayorId = ids.length > 0
                ? Math.max(...ids)
                : 0;

            if (primeraConsulta) {

                ultimoId = mayorId;
                primeraConsulta = false;

            } else {

                const nuevosPedidos = datos.notificaciones.filter(
                    n =>
                        Number(n.id_notificacion) > ultimoId &&
                        n.tipo === 'pedido'
                );

                if (nuevosPedidos.length > 0) {

                    reproducirSonido();

                    const nuevo = nuevosPedidos[0];

                    if (aviso) {

                        aviso.textContent = nuevo.pedido
                            ? 'Nuevo pedido de Mesa ' +
                              nuevo.pedido.mesa +
                              ' · ' +
                              nuevo.pedido.hora
                            : 'Ha llegado un nuevo pedido.';

                        aviso.hidden = false;
                    }

                    estado.textContent =
                        '¡Ha llegado un nuevo pedido!';

                } else {

                    estado.textContent = datos.total > 0
                        ? 'Notificaciones pendientes: ' + datos.total
                        : 'Todo al día.';
                }

                ultimoId = Math.max(ultimoId, mayorId);
            }

        } catch (error) {

            console.error('Error consultando notificaciones:', error);

            estado.textContent =
                'No se pudieron actualizar las notificaciones.';

        } finally {

            consultando = false;
        }
    }

    consultarNotificaciones();

    setInterval(consultarNotificaciones, 5000);

});