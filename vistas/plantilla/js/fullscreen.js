(() => {
    'use strict';
    if (window.IzzyFullscreen) return;
    const controls = new Map();
    let pending = false;
    const standard = 'fullscreenElement' in document;
    const element = () => standard ? document.fullscreenElement : document.webkitFullscreenElement ?? null;
    const soporte = () => standard
        ? document.fullscreenEnabled !== false && typeof document.documentElement.requestFullscreen === 'function'
            && typeof document.exitFullscreen === 'function'
        : document.webkitFullscreenEnabled !== false && typeof document.documentElement.webkitRequestFullscreen === 'function'
            && typeof document.webkitExitFullscreen === 'function';

    function report(message) {
        let status = document.getElementById('izzy-fullscreen-status');
        if (!status) {
            status = document.createElement('span');
            status.id = 'izzy-fullscreen-status';
            status.className = 'sr-only';
            status.setAttribute('role', 'status');
            document.body.append(status);
        }
        status.textContent = message;
        if (typeof window.showNotify === 'function') window.showNotify('info', 'Pantalla completa', message);
    }

    function refresh() {
        const active = Boolean(element());
        for (const [button, onChange] of controls) {
            const label = !active && !soporte() ? 'Pantalla completa no disponible'
                : active ? 'Salir de pantalla completa' : 'Activar pantalla completa';
            button.setAttribute('aria-pressed', String(active));
            button.setAttribute('aria-label', label);
            button.setAttribute('aria-disabled', String(!active && !soporte()));
            button.dataset.fullscreen = active ? 'aplicacion' : 'normal';
            button.title = label;
            button.classList.toggle('active', active);
            const icon = button.querySelector('i');
            icon?.classList.toggle('fa-expand', !active);
            icon?.classList.toggle('fa-compress', active);
            const text = button.querySelector('span');
            if (text) text.textContent = label;
            onChange?.(active);
        }
    }

    async function change(active) {
        if (pending) return;
        if (Boolean(element()) === active) return;
        if (active && !soporte()) {
            report('El navegador no permite activar la pantalla completa de la pÃ¡gina.');
            refresh();
            return;
        }
        const target = active ? document.documentElement : document;
        const accion = standard ? (active ? target.requestFullscreen : target.exitFullscreen)
            : (active ? target.webkitRequestFullscreen : target.webkitExitFullscreen);
        if (typeof accion !== 'function') { refresh(); return; }
        pending = true;
        try {
            await accion.call(target);
        } catch {
            report('El navegador no permitiÃ³ cambiar la pantalla completa de la pÃ¡gina.');
        } finally {
            pending = false;
            refresh();
        }
    }

    for (const event of standard ? ['fullscreenchange','fullscreenerror'] : ['webkitfullscreenchange','webkitfullscreenerror']) {
        document.addEventListener(event, refresh);
    }
    window.addEventListener('pageshow', refresh);

    window.IzzyFullscreen = {
        element, change,
        bind(button, onChange) {
            if (!button || controls.has(button)) return;
            controls.set(button, onChange);
            button.addEventListener('click', event => {
                event.preventDefault();
                change(!element());
            });
            refresh();
        }
    };
})();
