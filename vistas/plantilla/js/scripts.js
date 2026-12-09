/*!
 * Start Bootstrap - SB Admin v6.0.1 (https://startbootstrap.com/templates/sb-admin)
 * Copyright 2013-2020 Start Bootstrap
 * Licensed under MIT (https://github.com/StartBootstrap/startbootstrap-sb-admin/blob/master/LICENSE)
 */

window.IzzyFullscreen?.bind(document.getElementById('global-fullscreen-btn'),
    active => document.getElementById('global-fullscreen-btn')?.classList.toggle('fullscreen-active', active));

// The initial load and existing partial views share the same visual route state.
window.izzyActualizarRutaActiva = (url = new URL(location.href)) => {
    const lateral = [...document.querySelectorAll('#sidenavAccordion a.nav-link, .izzy-sidebar-flyout a.nav-link')];
    const superior = [...document.querySelectorAll('.izzy-topbar .izzy-quick-items a.nav-link')];
    const eligible = link => {
        if (link.matches('.perm-hidden,[data-sidebar-branch],[data-sidebar-env-switch],[data-pos-accion], [target]:not([target="_self"])')) return false;
        const href = link.getAttribute('href');
        return href && !href.startsWith('#');
    };
    const normalizarRuta = ruta => ruta.replace(/\/+$/, '');
    const elegir = enlaces => {
        const candidatos = enlaces.filter(link => eligible(link) && link.origin === url.origin &&
            normalizarRuta(link.pathname) === normalizarRuta(url.pathname));
        return candidatos.find(link => link.hash === url.hash) || candidatos.find(link => !link.hash);
    };
    const actualLateral = elegir(lateral);
    const actualSuperior = elegir(superior);
    for (const enlace of [...lateral,...superior]) {
        enlace.classList.remove('active', 'top-active', 'side-active');
        if (enlace === actualLateral || enlace === actualSuperior) enlace.setAttribute('aria-current','page');
        else enlace.removeAttribute('aria-current');
        if (!enlace.hasAttribute('data-sidebar-branch')) continue;
        const grupo = document.getElementById(enlace.getAttribute('aria-controls'));
        enlace.classList.toggle('is-current-section',Boolean(actualLateral && grupo?.contains(actualLateral)));
    }
};
document.addEventListener('izzy:nav-permissions-ready', () => window.izzyActualizarRutaActiva());
window.addEventListener('pageshow', () => window.izzyActualizarRutaActiva());
window.addEventListener('hashchange', () => window.izzyActualizarRutaActiva());
window.addEventListener('popstate', () => window.izzyActualizarRutaActiva());

document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('sidenavAccordion');
    const toggle = document.getElementById('sidebarToggle');
    if (!sidebar || !toggle || sidebar.dataset.ready) return;

    const {dock, compact, pos, toggle: toggleCompact} = izzySidebarPreferences;
    const body = document.body;
    const root = document.documentElement;
    const compactButton = sidebar.querySelector('[data-sidebar-compact]');
    const closeButton = sidebar.querySelector('[data-sidebar-close]');
    const menu = sidebar.querySelector('.sb-sidenav-menu');
    const controls = new Map(Array.from(sidebar.querySelectorAll('[data-sidebar-branch]'),
        control => [control.getAttribute('aria-controls'), control]));
    const panels = [];
    const hover = izzyHoverNavigation.schedule();
    let lastPointer;
    let candidate = null;
    let closing = false;
    const colors = [
        [/dashboard|inicio/, 'cyan'], [/venta|factura/, 'green'], [/compra|proveedor|restaurante/, 'orange'],
        [/almacen|inventario|producto|categoria/, 'violet'], [/contabil|banc|caja/, 'indigo'],
        [/recursos|usuario|cliente|personal|empleado/, 'cyan'], [/reporte|consulta/, 'yellow'],
        [/cocina|produccion/, 'red'], [/conf|sistema|permiso/, 'blue']
    ];
    let mobileOpen = false;
    let iconsReady = !document.fonts;

    const hasModal = () => document.querySelector('.modal.show, .swal-overlay--show-modal');
    const available = () => !sidebar.classList.contains('nav-loading');
    const groupFor = control => document.getElementById(control.getAttribute('aria-controls'));

    sidebar.querySelectorAll('a.nav-link').forEach(link => {
        const label = link.querySelector('.menu-text')?.textContent.trim() || '';
        const key = (link.id + ' ' + label).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        let section = link;
        for (let group = link.closest('.collapse'); group; group = group.parentElement.closest('.collapse')) {
            section = controls.get(group.id) || section;
        }
        const accounting = /contabil/.test(section.id.toLowerCase()) && section !== link;
        const tone = colors.find(([pattern]) => pattern.test(key))?.[1] || 'blue';
        const semanticTone = /ingreso/.test(key) ? 'green' : /gasto|egreso|cheque/.test(key) ? 'orange' : 'accounting';
        link.dataset.sidebarTone = accounting ? semanticTone : tone;
        if (label) {
            link.setAttribute('aria-label', label);
            link.title = label;
        }
    });

    window.izzyActualizarRutaActiva();

    function render() {
        const drawer = !dock.matches && mobileOpen;
        const rail = compact();
        sidebar.classList.toggle('show-mobile', drawer);
        sidebar.classList.toggle('izzy-sidebar-inline-open', panels.some(panel => !panel.marker));
        sidebar.inert = !dock.matches && !drawer;
        body.classList.toggle('sb-sidenav-toggled', drawer);
        body.classList.toggle('izzy-sidebar-drawer', drawer);
        body.classList.toggle('izzy-sidebar-mobile-panel', Boolean(pos && drawer && panels[0]?.marker));
        if (panels[0]) panels[0].group.inert = Boolean(pos && drawer && panels[1]?.marker);
        menu.setAttribute('aria-busy', String(!available() || (rail && !iconsReady)));
        toggle.setAttribute('aria-expanded', String(drawer));
        if (pos) {
            const accion = drawer ? 'Ocultar menú lateral' : 'Mostrar menú lateral';
            toggle.title = accion;
            toggle.setAttribute('aria-label', accion);
        }
        const label = rail ? 'Expandir menú' : 'Contraer menú';
        compactButton.setAttribute('aria-label', label);
        compactButton.setAttribute('aria-pressed', String(rail));
        compactButton.title = label;
    }

    function closePanels(from = 0, restoreFocus = false) {
        hover.cancel();
        candidate = null;
        closing = false;
        const trigger = panels[from]?.control;
        for (const {group, control, marker, back} of panels.splice(from).reverse()) {
            group.classList.remove('show', 'izzy-sidebar-flyout');
            group.inert = false;
            back?.remove();
            if (marker) marker.replaceWith(group);
            for (const key of ['left','top','width','height']) group.style.removeProperty('--flyout-' + key);
            control.setAttribute('aria-expanded', 'false');
            control.classList.add('collapsed');
        }
        render();
        if (restoreFocus && trigger) {
            trigger.focus({preventScroll:true});
            // Reparenting a focused submenu may finish clearing focus after the key handler.
            requestAnimationFrame(() => {
                if (document.activeElement === body && trigger.getClientRects().length) trigger.focus({preventScroll:true});
            });
        }
    }

    function placePanels() {
        const lateralMovil = pos && !dock.matches && mobileOpen;
        if (!dock.matches && !lateralMovil) return;
        const gap = 8;
        const rail = sidebar.getBoundingClientRect();
        const width = lateralMovil ? root.clientWidth - rail.right - 2 * gap
            : Math.min(288, Math.floor((root.clientWidth - rail.right - 3 * gap) / 2));
        const top = Math.max(gap, document.querySelector('.sb-topnav')?.getBoundingClientRect().bottom || 0) + gap;
        const bottom = root.clientHeight - gap;
        panels.forEach(({control, group}, depth) => {
            if (!group.classList.contains('izzy-sidebar-flyout')) return;
            const anchor = control.getBoundingClientRect();
            const previous = depth && !lateralMovil ? panels[depth - 1].group.getBoundingClientRect() : rail;
            group.style.setProperty('--flyout-width', width + 'px');
            group.style.setProperty('--flyout-height', Math.max(0, bottom - top) + 'px');
            group.style.setProperty('--flyout-left', previous.right + gap + 'px');
            group.style.setProperty('--flyout-top', (lateralMovil ? top : Math.max(top, Math.min(anchor.top, bottom - group.offsetHeight))) + 'px');
        });
    }

    function openBranch(control, byHover = false, flyout = (pos && mobileOpen) || (dock.matches && (pos || matchMedia('(any-hover: hover)').matches))) {
        const group = groupFor(control);
        if (!group) return;
        const depth = panels[0]?.group.contains(control) ? 1 : 0;
        const previous = panels[depth];
        if (previous?.control === control) {
            if (byHover) return;
            if (previous.byHover) {
                previous.byHover = false;
                group.querySelector('a.nav-link:not(.perm-hidden)')?.focus({preventScroll:true});
                return;
            }
            closePanels(depth);
            return;
        }
        closePanels(depth);
        let marker;
        let back;
        if (flyout) {
            marker = document.createComment('submenú lateral');
            group.before(marker);
            body.append(group);
            group.classList.add('izzy-sidebar-flyout');
            if (pos && mobileOpen && depth) {
                back = document.createElement('button');
                back.type = 'button';
                back.className = 'izzy-sidebar-submenu-back';
                back.innerHTML = '<i class="fas fa-arrow-left" aria-hidden="true"></i> Atrás';
                back.addEventListener('click', () => closePanels(depth, true));
                group.prepend(back);
            }
        }
        group.classList.add('show');
        control.classList.remove('collapsed');
        control.setAttribute('aria-expanded', 'true');
        panels.push({control, group, marker, byHover, back});
        render();
        if (flyout) {
            placePanels();
            if (!byHover && panels[depth]?.group === group) group.querySelector('a.nav-link:not(.perm-hidden)')?.focus({preventScroll:true});
        }
    }

    function closeDrawer(restoreFocus = false) {
        if (!mobileOpen) return;
        mobileOpen = false;
        closePanels();
        if (restoreFocus) toggle.focus();
    }

    toggle.addEventListener('click', () => {
        if (hasModal() || dock.matches) return;
        if (mobileOpen) { closeDrawer(true); return; }
        document.dispatchEvent(new Event('izzy:sidebar-open'));
        mobileOpen = true;
        render();
        requestAnimationFrame(() => { if (mobileOpen) closeButton.focus(); });
    });
    compactButton.addEventListener('click', () => {
        toggleCompact();
        if (dock.matches) closePanels();
        else {
            render();
            placePanels();
        }
    });
    closeButton.addEventListener('click', () => closeDrawer(true));

    document.addEventListener('click', event => {
        const target = event.target;
        const link = target.closest?.('.nav-link');
        const inside = sidebar.contains(target) || panels.some(item => item.group.contains(target));
        if (inside && link?.hasAttribute('data-sidebar-branch')) {
            event.preventDefault();
            hover.cancel();
            candidate = null;
            closing = false;
            if (available() && !hasModal() && !link.classList.contains('perm-hidden')) {
                const touch = event.pointerType === 'touch' || event.pointerType === 'pen';
                if (!pos && touch && panels.some(panel => panel.marker)) {
                    const parent = panels.find(panel => panel.group.contains(link))?.control;
                    closePanels();
                    if (parent && parent !== link) openBranch(parent, false, false);
                }
                if (pos) openBranch(link);
                else if (!touch && dock.matches && panels.some(panel => !panel.marker)) openBranch(link, false, false);
                else openBranch(link, false, dock.matches && !touch && (event.detail > 0 || matchMedia('(any-hover: hover)').matches));
            }
        } else if (inside && link?.matches('a[href]')) {
            closePanels();
            closeDrawer();
        } else if (!inside && !toggle.contains(target) && !hasModal()) {
            if (mobileOpen) closeDrawer(true);
            else if (panels.length) closePanels();
        }
    }, true);
    function processPointer() {
        if (!lastPointer || !dock.matches || !available() || menu.getAttribute('aria-busy') === 'true' ||
            hasModal() || document.querySelector('.izzy-topbar > :not(#sidebarToggle) [aria-expanded="true"]')) return;
        const {x, y, target} = lastPointer;
        const inside = sidebar.contains(target) || panels.some(panel => panel.group.contains(target));
        if (inside) {
            hover.cancelClose();
            closing = false;
            const link = target.closest('a.nav-link');
            if (!link || !link.hasAttribute('data-sidebar-branch') || link.classList.contains('perm-hidden')) {
                candidate = null;
                hover.cancelOpen();
                if (link?.matches('[data-nav-level="menu"]') && panels[0]?.byHover && !panels[0].group.contains(document.activeElement)) {
                    hover.close(() => {
                        if (lastPointer?.target.closest('a.nav-link') === link) closePanels();
                    });
                }
                return;
            }
            const depth = panels.findIndex(panel => panel.group.contains(link)) + 1;
            if (panels[depth]?.control === link || candidate === link) return;
            candidate = link;
            hover.open(() => {
                if (candidate === link && !hasModal() && available()) {
                    if (panels.some(panel => !panel.marker)) closePanels();
                    openBranch(link, true, true);
                }
            });
            return;
        }
        candidate = null;
        hover.cancelOpen();
        const firstHover = panels.findIndex(panel => panel.byHover);
        if (firstHover < 0 || panels.some(panel => panel.group.contains(document.activeElement))) return;
        const bridge = panels.some(({group}, depth) => {
            const from = (depth ? panels[depth - 1].group : sidebar).getBoundingClientRect();
            const to = group.getBoundingClientRect();
            return x >= from.right && x <= to.left && y >= Math.min(from.top, to.top) && y <= Math.max(from.bottom, to.bottom);
        });
        // The dismissal delay lets the pointer cross the gap and approach either level diagonally.
        if (!bridge && !closing) {
            closing = true;
            hover.close(() => closePanels(firstHover));
        } else if (bridge && closing) {
            hover.cancelClose();
            closing = false;
        }
    }
    document.addEventListener('pointermove', event => {
        if (!izzyHoverNavigation.isMouse(event)) return;
        const changed = lastPointer?.target !== event.target;
        lastPointer = {x:event.clientX, y:event.clientY, target:event.target};
        if (changed || candidate === null) processPointer();
    }, {passive:true});
    document.addEventListener('izzy:top-panel-open', () => {
        if (mobileOpen) closeDrawer();
        else closePanels();
    });
    document.addEventListener('keydown', event => {
        const branch = event.target.closest?.('[data-sidebar-branch]');
        if (branch && (event.key === 'ArrowRight' || event.key === 'ArrowDown') && available() && !hasModal()) {
            event.preventDefault();
            if (branch.getAttribute('aria-expanded') !== 'true') openBranch(branch);
            groupFor(branch)?.querySelector('a.nav-link:not(.perm-hidden)')?.focus({preventScroll:true});
        } else if (branch && event.key === ' ') {
            event.preventDefault();
            event.target.click();
        } else if (event.key === 'Escape' && !event.defaultPrevented && !hasModal()) {
            if (panels.length) {
                event.preventDefault();
                closePanels(panels.length - 1, true);
            } else closeDrawer(true);
        }
    });
    function resetLayout() {
        mobileOpen = false;
        closePanels();
    }
    dock.addEventListener('change', resetLayout);
    window.addEventListener('resize', placePanels);
    sidebar.addEventListener('transitionend', placePanels);
    menu.addEventListener('scroll', placePanels, {passive:true});
    document.addEventListener('scroll', event => {
        if (panels.some(item => item.group === event.target)) placePanels();
    }, true);
    $(document).on('show.bs.modal', () => { if (mobileOpen) closeDrawer(); else closePanels(); });
    document.addEventListener('izzy:nav-permissions-start', () => closePanels());
    function refreshLoadedMenu() {
        render();
        if (lastPointer) lastPointer.target = document.elementFromPoint(lastPointer.x, lastPointer.y);
        if (lastPointer?.target) processPointer();
    }
    document.addEventListener('izzy:nav-permissions-ready', refreshLoadedMenu);
    render();
    sidebar.dataset.ready = 'true';
    toggle.disabled = compactButton.disabled = false;

    // The compact menu needs the glyphs to identify links when labels are hidden.
    if (document.fonts) {
        const finishIcons = () => {
            iconsReady = true;
            refreshLoadedMenu();
        };
        document.fonts.load('900 1rem "Font Awesome 6 Free"').then(finishIcons, finishIcons);
    }
});

document.addEventListener('DOMContentLoaded', function () {
    const {sessionActivity, sessionActivityToken} = document.body.dataset;
    if (!sessionActivity || !sessionActivityToken) return;
    let next = 0;
    function trackActivity(event) {
        if (!event.isTrusted || document.hidden || Date.now() < next) return;
        next = Date.now() + 30000;
        fetch(sessionActivity, {method:'POST', credentials:'same-origin', headers:{'X-Izzy-Activity':sessionActivityToken}})
            .then(response => {
                if (response.status === 401) {
                    document.removeEventListener('pointerdown', trackActivity, true);
                    document.removeEventListener('keydown', trackActivity, true);
                    if (typeof showNotify === 'function') showNotify('warning', 'Sesión expirada', 'Vuelve a iniciar sesión para continuar.');
                }
            }).catch(() => {});
    }
    document.addEventListener('pointerdown', trackActivity, true);
    document.addEventListener('keydown', trackActivity, true);
});
