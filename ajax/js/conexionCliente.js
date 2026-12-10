'use strict';
(() => {
    const central = document.getElementById('izzySupportAccessForm');
    const perfil = document.getElementById('izzySupportPinForm');
    if (!central && !perfil) return;

    async function enviar(formulario, accion, soloCsrf = false) {
        const datos = soloCsrf ? new FormData() : new FormData(formulario);
        datos.set('csrf', formulario.elements.csrf.value);
        datos.set('action', accion);
        const respuesta = await fetch(formulario.action, {method: 'POST', body: datos});
        const result = await respuesta.json();
        if (!result.ok) throw new Error(result.mensaje || 'No se pudo completar la operación.');
        return result.datos;
    }

    if (central) {
        const modal = document.getElementById('izzySupportAccessModal');
        const mensaje = document.getElementById('supportAccessMessage');
        const boton = document.querySelector('[form="izzySupportAccessForm"]');
        const limpiarCentral = () => {
            window.IzzyPasswordVisibility?.conceal(central);
            central.reset();
        };
        central.addEventListener('submit', async evento => {
            evento.preventDefault();
            if (boton.disabled) return;
            const pestaña = window.open('about:blank', '_blank');
            if (!pestaña) {
                mensaje.textContent = 'Habilita la apertura de una pestaña para continuar.';
                return;
            }
            boton.disabled = true;
            boton.setAttribute('aria-busy', 'true');
            mensaje.textContent = 'Verificando acceso…';
            try {
                const resultado = await enviar(central, 'autorizar');
                const traspaso = pestaña.document.createElement('form');
                traspaso.action = new URL('../core/soporte/index.php', central.action).href;
                traspaso.method = 'POST';
                for (const [nombre, valor] of Object.entries({...resultado, accion: 'abrir'})) {
                    const campo = pestaña.document.createElement('input');
                    campo.type = 'hidden';
                    campo.name = nombre;
                    campo.value = valor;
                    traspaso.append(campo);
                }
                pestaña.opener = null;
                pestaña.document.body.append(traspaso);
                traspaso.submit();
                limpiarCentral();
                mensaje.textContent = 'El acceso se abrió en otra pestaña.';
                window.jQuery(modal).trigger('izzy:form-baseline');
            } catch (error) {
                pestaña.close();
                mensaje.textContent = error.message;
            } finally {
                boton.removeAttribute('aria-busy');
                boton.disabled = false;
            }
        });
        window.jQuery(modal).on('hide.bs.modal', event => {
            if (boton.getAttribute('aria-busy') === 'true') event.preventDefault();
        }).on('hidden.bs.modal', () => {
            limpiarCentral();
            mensaje.textContent = '';
        });
    }

    if (!perfil) return;
    const modal = document.getElementById('izzySupportPinModal');
    const enlace = document.getElementById('izzy-perfil-enlace-soporte');
    const estado = modal.querySelector('[data-pin-estado]');
    const resultado = modal.querySelector('[data-pin-resultado]');
    const valor = modal.querySelector('[data-pin-valor]');
    const generar = modal.querySelector('button[type=submit]');
    const revocar = modal.querySelector('[data-pin-revocar]');
    let solicitud = null;
    let temporizador = null;

    async function preparar() {
        enlace.hidden = true;
        if (!solicitud) solicitud = enviar(perfil, 'perfil', true).finally(() => { solicitud = null; });
        try {
            const datos = await solicitud;
            document.querySelectorAll('[data-perfil-codigo]').forEach(nodo => { nodo.textContent = datos.codigo; });
            modal.querySelector('[data-pin-factor]').hidden = !datos.dos_factores;
            perfil.elements.otp.required = datos.dos_factores;
            perfil.elements.alcance.options[1].disabled = !datos.escritura;
            modal.querySelector('[data-pin-entrega]').hidden = !datos.canales.length;
            Array.from(perfil.elements.canal.options).slice(1).forEach(opcion => {
                opcion.disabled = !datos.canales.includes(opcion.value);
            });
            enlace.hidden = false;
        } catch {
            enlace.hidden = true;
        }
    }

    window.jQuery('#modal_registrar_colaboradores').on('shown.bs.modal', function () {
        if (this.classList.contains('izzy-profile-modal')) preparar();
    });
    const limpiar = () => {
        clearTimeout(temporizador);
        valor.textContent = '';
        resultado.hidden = true;
    };
    window.jQuery(modal).on('hide.bs.modal', event => {
        if (generar.disabled) event.preventDefault();
    }).on('hidden.bs.modal', () => {
        limpiar();
        perfil.reset();
        estado.textContent = '';
    });

    async function copiar(texto) {
        try {
            await navigator.clipboard.writeText(texto);
            window.showNotify('success', 'Soporte', 'Copiado al portapapeles.');
        } catch {
            window.showNotify('warning', 'Soporte', 'Selecciona el código para copiarlo.');
        }
    }

    enlace.querySelector('[data-copiar-codigo]').addEventListener('click', () => copiar(enlace.querySelector('[data-perfil-codigo]').textContent));
    resultado.querySelector('[data-pin-copiar]').addEventListener('click', () => copiar(valor.textContent));

    async function actuar(accion) {
        if (generar.disabled) return;
        generar.disabled = revocar.disabled = true;
        estado.textContent = 'Procesando…';
        try {
            const datos = await enviar(perfil, accion, accion === 'revocar');
            limpiar();
            if (accion === 'generar') {
                valor.textContent = datos.pin;
                resultado.hidden = false;
                temporizador = setTimeout(limpiar, Math.max(0, datos.vence * 1000 - Date.now()));
                estado.textContent = datos.entrega === 'aceptada' ? 'PIN generado. El canal aceptó el envío.'
                    : datos.entrega === 'fallida' ? 'PIN generado. El envío no se confirmó.' : 'PIN generado.';
            } else {
                estado.textContent = 'PIN y sesiones de soporte revocados.';
            }
            perfil.reset();
            window.jQuery(modal).trigger('izzy:form-baseline');
        } catch (error) {
            estado.textContent = error.message;
        } finally {
            generar.disabled = revocar.disabled = false;
        }
    }

    perfil.addEventListener('submit', evento => { evento.preventDefault(); actuar('generar'); });
    revocar.addEventListener('click', async () => {
        if (await window.confirmarAccionCuenta('Revocar accesos de soporte', 'Los PIN vigentes y las sesiones delegadas de tu usuario dejarán de funcionar.', 'Revocar')) {
            actuar('revocar');
        }
    });
})();
