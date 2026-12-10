'use strict';
const relojSoporte = document.querySelector('[data-soporte-vence]');
if (relojSoporte) {
    const vencimiento = performance.now() + Number(relojSoporte.dataset.soporteVence) * 1000;
    const actualizarReloj = () => {
        const segundos = Math.max(0, Math.ceil((vencimiento - performance.now()) / 1000));
        relojSoporte.textContent = Math.floor(segundos / 60) + ':' + String(segundos % 60).padStart(2, '0');
        if (segundos === 0) {
            clearInterval(intervalo);
            location.replace(location.pathname + '?sesion=' + encodeURIComponent(new URLSearchParams(location.search).get('sesion')));
        }
    };
    const intervalo = setInterval(actualizarReloj, 1000);
    actualizarReloj();
}

const cerrarPestana = document.querySelector('[data-soporte-cerrar]');
cerrarPestana?.addEventListener('click', () => {
    document.querySelector('[data-soporte-cierre-manual]').hidden = false;
    window.close();
});
const soporteActivo = document.querySelector('[data-soporte-activo]');
if (soporteActivo) {
    window.addEventListener('pagehide', () => { soporteActivo.hidden = true; });
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
}
