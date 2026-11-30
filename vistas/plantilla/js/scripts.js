/*!
 * Start Bootstrap - SB Admin v6.0.1 (https://startbootstrap.com/templates/sb-admin)
 * Copyright 2013-2020 Start Bootstrap
 * Licensed under MIT (https://github.com/StartBootstrap/startbootstrap-sb-admin/blob/master/LICENSE)
 */

// ===== Pantalla completa =====
function toggleFullscreen() {
    const elem = document.documentElement;

    if (!document.fullscreenElement &&
        !document.webkitFullscreenElement &&
        !document.msFullscreenElement) {

        (elem.requestFullscreen ||
         elem.webkitRequestFullscreen ||
         elem.msRequestFullscreen ||
         function(){}).call(elem);

    } else {
        (document.exitFullscreen ||
         document.webkitExitFullscreen ||
         document.msExitFullscreen ||
         function(){})();

    }
}

function saveFullscreenState(isFullscreen) {
    try { localStorage.setItem('isFullscreen', !!isFullscreen); } catch(e){}
}

function loadFullscreenState() {
    try { return localStorage.getItem('isFullscreen') === 'true'; } catch(e){ return false; }
}

function restoreFullscreenIfNeeded() {
    if (loadFullscreenState()) {
        // Por seguridad no forzamos automáticamente, algunos navegadores lo bloquean
    }
}

$(function() {
    const fullscreenBtn = $('#global-fullscreen-btn');

    fullscreenBtn.on('click', function() {
        toggleFullscreen();
    });

    function updateFullscreenButton() {
        const isFullscreen = document.fullscreenElement ||
                             document.webkitFullscreenElement ||
                             document.msFullscreenElement;

        const icon = fullscreenBtn.find('i');
        if (isFullscreen) {
            icon.removeClass('fa-expand').addClass('fa-compress');
            fullscreenBtn.attr('title', 'Salir de pantalla completa');
            fullscreenBtn.addClass('fullscreen-active');
        } else {
            icon.removeClass('fa-compress').addClass('fa-expand');
            fullscreenBtn.attr('title', 'Pantalla completa');
            fullscreenBtn.removeClass('fullscreen-active');
        }
        saveFullscreenState(!!isFullscreen);
    }

    document.addEventListener('fullscreenchange', updateFullscreenButton);
    document.addEventListener('webkitfullscreenchange', updateFullscreenButton);
    document.addEventListener('msfullscreenchange', updateFullscreenButton);

    restoreFullscreenIfNeeded();
    try { updateFullscreenButton(); } catch(e){}
});

document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('sidenavAccordion');
    const toggle = document.getElementById('sidebarToggle');
    if (!sidebar || !toggle || sidebar.dataset.ready) return;

    const {dock, compact, toggle: toggleCompact} = izzySidebarPreferences;
    const body = document.body;
    const root = document.documentElement;
    const compactButton = sidebar.querySelector('[data-sidebar-compact]');
    const closeButton = sidebar.querySelector('[data-sidebar-close]');
    const menu = sidebar.querySelector('.sb-sidenav-menu');
    const controls = new Map(Array.from(sidebar.querySelectorAll('[data-sidebar-branch]'),
        control => [control.getAttribute('aria-controls'), control]));
    const panels = [];
    const colors = [
        [/dashboard|inicio/, 'cyan'], [/venta|factura/, 'green'], [/compra|proveedor|restaurante/, 'orange'],
        [/almacen|inventario|producto|categoria/, 'violet'], [/contabil|banc|caja/, 'indigo'],
        [/recursos|usuario|cliente|personal|empleado/, 'cyan'], [/reporte|consulta/, 'yellow'],
        [/cocina|produccion/, 'red'], [/conf|sistema|permiso/, 'blue']
    ];
    let mobileOpen = false;
    let iconsReady = !document.fonts;

    const path = value => value.replace(/\/+$/, '');
    const hasModal = () => document.querySelector('.modal.show, .swal-overlay--show-modal');
    const available = () => !sidebar.classList.contains('nav-loading');
    const groupFor = control => document.getElementById(control.getAttribute('aria-controls'));

    sidebar.querySelectorAll('a.nav-link').forEach(link => {
        const label = link.querySelector('.menu-text')?.textContent.trim() || '';
        const key = (link.id + ' ' + label).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
        link.dataset.sidebarTone = colors.find(([pattern]) => pattern.test(key))?.[1] || 'blue';
        if (label) {
            link.setAttribute('aria-label', label);
            link.title = label;
        }
        if (link.hasAttribute('data-sidebar-branch') || link.origin !== location.origin || path(link.pathname) !== path(location.pathname)) return;
        link.setAttribute('aria-current', 'page');
        for (let group = link.closest('.collapse'); group; group = group.parentElement.closest('.collapse')) {
            controls.get(group.id)?.classList.add('is-current-section');
        }
    });

    function render() {
        const drawer = !dock.matches && mobileOpen;
        const rail = compact();
        sidebar.classList.toggle('show-mobile', drawer);
        sidebar.classList.toggle('izzy-sidebar-inline-open', drawer && panels.length > 0);
        sidebar.inert = !dock.matches && !drawer;
        body.classList.toggle('sb-sidenav-toggled', drawer);
        body.classList.toggle('izzy-sidebar-drawer', drawer);
        menu.setAttribute('aria-busy', String(!available() || (rail && !iconsReady)));
        toggle.setAttribute('aria-expanded', String(drawer));
        const label = rail ? 'Expandir menú' : 'Contraer menú';
        compactButton.setAttribute('aria-label', label);
        compactButton.setAttribute('aria-pressed', String(rail));
        compactButton.title = label;
    }

    function closePanels(from = 0, restoreFocus = false) {
        const trigger = panels[from]?.control;
        for (const {group, control, marker} of panels.splice(from).reverse()) {
            group.classList.remove('show', 'izzy-sidebar-flyout');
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
        if (!dock.matches) return;
        const gap = 8;
        const rail = sidebar.getBoundingClientRect();
        const width = Math.min(288, Math.floor((root.clientWidth - rail.right - 3 * gap) / 2));
        const top = Math.max(gap, document.querySelector('.sb-topnav')?.getBoundingClientRect().bottom || 0) + gap;
        const bottom = root.clientHeight - gap;
        panels.forEach(({control, group}, depth) => {
            const anchor = control.getBoundingClientRect();
            const previous = depth ? panels[depth - 1].group.getBoundingClientRect() : rail;
            group.style.setProperty('--flyout-width', width + 'px');
            group.style.setProperty('--flyout-height', Math.max(0, bottom - top) + 'px');
            group.style.setProperty('--flyout-left', previous.right + gap + 'px');
            group.style.setProperty('--flyout-top', Math.max(top, Math.min(anchor.top, bottom - group.offsetHeight)) + 'px');
        });
    }

    function openBranch(control, byHover = false) {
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
        if (dock.matches) {
            marker = document.createComment('submenú lateral');
            group.before(marker);
            body.append(group);
            group.classList.add('izzy-sidebar-flyout');
        }
        group.classList.add('show');
        control.classList.remove('collapsed');
        control.setAttribute('aria-expanded', 'true');
        panels.push({control, group, marker, byHover});
        render();
        if (dock.matches) {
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
        else render();
    });
    closeButton.addEventListener('click', () => closeDrawer(true));

    document.addEventListener('click', event => {
        const target = event.target;
        const link = target.closest?.('.nav-link');
        const inside = sidebar.contains(target) || panels.some(item => item.group.contains(target));
        if (inside && link?.hasAttribute('data-sidebar-branch')) {
            event.preventDefault();
            if (available() && !hasModal() && !link.classList.contains('perm-hidden')) openBranch(link);
        } else if (inside && link?.matches('a[href]')) {
            closePanels();
            closeDrawer();
        } else if (!inside && !toggle.contains(target) && !hasModal()) {
            if (mobileOpen) closeDrawer(true);
            else if (panels.length) closePanels();
        }
    }, true);
    document.addEventListener('pointerover', event => {
        if (event.pointerType !== 'mouse' || !dock.matches || !available() || hasModal() ||
            document.querySelector('.izzy-topbar [aria-expanded="true"]')) return;
        const link = event.target.closest('a.nav-link');
        if (!link || link.contains(event.relatedTarget) || link.classList.contains('perm-hidden')) return;
        const siblingPanel = panels.find(item => item.group.contains(link));
        if (!sidebar.contains(link) && !siblingPanel) return;
        if (link.hasAttribute('data-sidebar-branch')) openBranch(link, true);
        else {
            const depth = siblingPanel ? 1 : 0;
            if (panels[depth]?.byHover) closePanels(depth);
        }
    });
    document.addEventListener('pointermove', event => {
        if (event.pointerType !== 'mouse') return;
        const firstHover = panels.findIndex(item => item.byHover);
        if (firstHover < 0 || sidebar.contains(event.target) || panels.some(item => item.group.contains(event.target))) return;
        const crossesGap = panels.some(({group}, depth) => {
            const from = (depth ? panels[depth - 1].group : sidebar).getBoundingClientRect();
            const to = group.getBoundingClientRect();
            return event.clientX >= from.right && event.clientX <= to.left &&
                event.clientY >= Math.min(from.top, to.top) && event.clientY <= Math.max(from.bottom, to.bottom);
        });
        if (!crossesGap) closePanels(firstHover);
    }, {passive:true});
    document.addEventListener('izzy:top-panel-open', () => {
        if (mobileOpen) closeDrawer();
        else closePanels();
    });
    document.addEventListener('keydown', event => {
        if (event.key === ' ' && event.target.matches?.('[data-sidebar-branch]')) {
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
    menu.addEventListener('scroll', placePanels, {passive:true});
    document.addEventListener('scroll', event => {
        if (panels.some(item => item.group === event.target)) placePanels();
    }, true);
    $(document).on('show.bs.modal', () => { if (mobileOpen) closeDrawer(); else closePanels(); });
    document.addEventListener('izzy:nav-permissions-start', () => closePanels());
    document.addEventListener('izzy:nav-permissions-ready', render);
    render();
    sidebar.dataset.ready = 'true';
    toggle.disabled = compactButton.disabled = false;

    // The compact menu needs the glyphs to identify links when labels are hidden.
    if (document.fonts) {
        const finishIcons = () => {
            iconsReady = true;
            render();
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
