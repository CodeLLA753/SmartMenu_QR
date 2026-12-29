document.addEventListener('DOMContentLoaded', function () {

    const formulario = document.getElementById('formMasivo');

    if (!formulario) {
        return;
    }

    const seleccionarTodas =
        document.getElementById('seleccionarTodas');

    const casillas = Array.from(
        formulario.querySelectorAll('.seleccionar-registro')
    );

    const contador =
        document.getElementById('contadorSeleccion');

    function actualizar() {

        const seleccionadas = casillas.filter(
            casilla => casilla.checked
        ).length;

        contador.textContent =
            seleccionadas + ' registros seleccionados';

        seleccionarTodas.checked =
            casillas.length > 0 &&
            seleccionadas === casillas.length;

        seleccionarTodas.indeterminate =
            seleccionadas > 0 &&
            seleccionadas < casillas.length;
    }

    seleccionarTodas.addEventListener('change', function () {

        casillas.forEach(function (casilla) {
            casilla.checked = seleccionarTodas.checked;
        });

        actualizar();
    });

    casillas.forEach(function (casilla) {

        casilla.addEventListener('change', actualizar);
    });

    formulario.addEventListener('submit', function (evento) {

        const cantidad = casillas.filter(
            casilla => casilla.checked
        ).length;

        if (cantidad === 0) {
            evento.preventDefault();
            alert('Selecciona al menos un registro.');
            return;
        }

        const boton = evento.submitter;

        const accion = boton
            ? boton.value
            : 'actualizar';

        const mensajePersonalizado =
            boton && boton.dataset.confirmMessage;

        const confirmado = confirm(
            mensajePersonalizado
                ? mensajePersonalizado.replace('{cantidad}', cantidad)
                : '¿Aplicar "' + accion + '" a los ' +
                  cantidad + ' registros seleccionados?'
        );

        if (!confirmado) {
            evento.preventDefault();
        }
    });

    actualizar();
});