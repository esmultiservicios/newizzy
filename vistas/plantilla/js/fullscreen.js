(() => {
    'use strict';
    const controls = new Map();
    const hint = 'Para salir de la pantalla completa del navegador, presiona F11 o usa el menú del navegador.';
    let pending = false;
    let chromeVisible = false;

    function element() {
        return document.fullscreenElement || document.webkitFullscreenElement || null;
    }

    function navegadorCompleto() {
        if (window !== window.top || matchMedia('(pointer: coarse)').matches) return false;
        const tolerancia = 2;
        if (window.outerHeight - window.innerHeight > 8) chromeVisible = true;
        const areaReservada = screen.availHeight < screen.height || screen.availWidth < screen.width;
        if (!chromeVisible && !areaReservada) return false;
        return Math.abs(window.innerWidth - screen.width) <= tolerancia
            && Math.abs(window.innerHeight - screen.height) <= tolerancia
            && Math.abs(window.outerHeight - window.innerHeight) <= tolerancia;
    }

    function estado() {
        if (element()) return 'aplicacion';
        return navegadorCompleto() ? 'navegador' : 'normal';
    }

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
        const mode = estado();
        const active = mode !== 'normal';
        for (const [button, onChange] of controls) {
            const label = mode === 'navegador' ? 'Salir con F11' : active ? 'Salir de pantalla completa' : 'Activar pantalla completa';
            button.setAttribute('aria-pressed', String(active));
            button.setAttribute('aria-label', label);
            button.dataset.fullscreen = mode;
            button.title = mode === 'navegador' ? hint : mode === 'normal' ? label + '. ' + hint : label;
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
        if (estado() === 'navegador') {
            report(hint);
            return;
        }
        if (Boolean(element()) === active) return;
        const target = active ? document.documentElement : document;
        const standard = active ? target.requestFullscreen : target.exitFullscreen;
        const fallback = active ? target.webkitRequestFullscreen : target.webkitExitFullscreen;
        if (!standard && !fallback) {
            report('El navegador no admite este control. ' + hint);
            return;
        }
        pending = true;
        try {
            await (standard || fallback).call(target);
        } catch {
            report('El navegador no permitió el cambio. ' + hint);
        } finally {
            pending = false;
            refresh();
        }
    }

    for (const event of ['fullscreenchange','webkitfullscreenchange','fullscreenerror','webkitfullscreenerror']) {
        document.addEventListener(event, refresh);
    }
    window.addEventListener('resize', refresh);
    window.addEventListener('pageshow', refresh);
    window.addEventListener('focus', refresh);

    window.IzzyFullscreen = {
        element, change,
        bind(button, onChange) {
            if (!button || controls.has(button)) return;
            controls.set(button, onChange);
            button.addEventListener('click', event => {
                event.preventDefault();
                change(estado() === 'normal');
            });
            refresh();
        }
    };
})();
