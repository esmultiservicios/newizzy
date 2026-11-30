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

    const dock = matchMedia('(min-width: 768px)');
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
    let desktopCompact = root.classList.contains('izzy-sidebar-pref-compact');
    let mobileCompact = false;
    let mobileOpen = false;

    const compact = () => dock.matches ? desktopCompact : mobileCompact;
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
        root.classList.toggle('izzy-sidebar-pref-compact', desktopCompact);
        sidebar.classList.toggle('show-mobile', drawer);
        sidebar.classList.toggle('collapsed', rail);
        sidebar.classList.toggle('izzy-sidebar-inline-open', drawer && panels.length > 0);
        sidebar.inert = !dock.matches && !drawer;
        body.classList.toggle('sb-sidenav-toggled', drawer);
        body.classList.toggle('izzy-sidebar-drawer', drawer);
        const loading = !available();
        menu.setAttribute('aria-busy', String(loading));
        toggle.disabled = compactButton.disabled = loading;
        toggle.setAttribute('aria-expanded', String(drawer));
        const label = rail ? 'Expandir menú lateral' : 'Mostrar solo iconos';
        compactButton.setAttribute('aria-label', label);
        compactButton.setAttribute('aria-pressed', String(rail));
        compactButton.title = label;
        compactButton.querySelector('i').className = rail ? 'fas fa-angle-double-right' : 'fas fa-angle-double-left';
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

    function openBranch(control) {
        const group = groupFor(control);
        if (!group) return;
        const depth = panels[0]?.group.contains(control) ? 1 : 0;
        const opened = panels[depth]?.control === control;
        closePanels(depth);
        if (opened) return;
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
        panels.push({control, group, marker});
        render();
        if (dock.matches) {
            placePanels();
            if (panels[depth]?.group === group) group.querySelector('a.nav-link:not(.perm-hidden)')?.focus({preventScroll:true});
        }
    }

    function closeDrawer(restoreFocus = false) {
        if (!mobileOpen) return;
        mobileOpen = false;
        closePanels();
        if (restoreFocus) toggle.focus();
    }

    toggle.addEventListener('click', () => {
        if (!available() || hasModal() || dock.matches) return;
        if (mobileOpen) { closeDrawer(true); return; }
        mobileOpen = true;
        render();
        requestAnimationFrame(() => { if (mobileOpen) closeButton.focus(); });
    });
    compactButton.addEventListener('click', () => {
        if (dock.matches) {
            desktopCompact = !desktopCompact;
            try { localStorage.setItem('izzy.sidebar.compact', desktopCompact ? '1' : '0'); } catch {}
            closePanels();
        } else {
            mobileCompact = !mobileCompact;
            render();
        }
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
    document.addEventListener('izzy:nav-permissions-start', resetLayout);
    document.addEventListener('izzy:nav-permissions-ready', render);
    render();
    sidebar.dataset.ready = 'true';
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

// === Botón "Menú principal" para el topnav (sin tocar tu HTML) ===
(function () {
    // Evita duplicar si el script se inyecta dos veces
    if (window.__topMenuInjected) return;
    window.__topMenuInjected = true;
  
    // 1) Localizar la topbar y el UL del menú principal (el PRIMERO, no el de usuario)
    var $topbar   = $('.sb-topnav').first();
    var $menuUL   = $topbar.find('> ul.navbar-nav').first(); // tu UL de Reporte Ventas, etc.
    var $fsBtn    = $('#global-fullscreen-btn');             // para insertar el botón después
    if (!$topbar.length || !$menuUL.length || !$fsBtn.length) return;
  
    // 2) Crear botón y contenedor colapsable
    var $btn = $(
      '<button id="topMenuBtn" type="button" class="btn btn-outline-light btn-sm ml-3 d-none" ' +
        'data-toggle="collapse" data-target="#mainTopMenu" ' +
        'aria-controls="mainTopMenu" aria-expanded="false" aria-label="Menú principal">' +
        '<i class="fas fa-list mr-2"></i> Menú principal' +
      '</button>'
    );
  
    var $wrap = $('<div id="mainTopMenu" class="collapse navbar-collapse"></div>');
  
    // 3) Insertar en el DOM (después del botón de fullscreen)
    $btn.insertAfter($fsBtn);
    $wrap.insertAfter($btn);
  
    // 4) Mover TU UL dentro del contenedor colapsable
    //    (le ponemos un id para referencias futuras)
    $menuUL.attr('id', 'topMenuList').appendTo($wrap);
  
    // 5) Mostrar/ocultar el botón SOLO si hay items visibles (tras permisos)
    function updateTopMenuVisibility() {
      // .menu-item es la clase que ya tienen tus <a>; evaluamos si están visibles
      var visibles = $wrap.find('.menu-item:visible').length;
      if (visibles > 0) {
        $btn.removeClass('d-none').show();
      } else {
        $btn.addClass('d-none').hide();
        $wrap.collapse('hide');
      }
    }
  
    // 6) Cerrar al hacer clic fuera (cuando esté abierto)
    $(document).on('click', function (e) {
      var abierto = $wrap.hasClass('show');
      if (!abierto) return;
      var clickEnWrap = $wrap.is(e.target) || $wrap.has(e.target).length > 0;
      var clickEnBtn  = $btn.is(e.target)  || $btn.has(e.target).length > 0;
      if (!clickEnWrap && !clickEnBtn) $wrap.collapse('hide');
    });
  
    // 7) Desktop vs móvil
    function syncDesktopMobile() {
      var isDesktop = window.innerWidth >= 992; // >= lg
      if (isDesktop) {
        // en desktop mantenemos el menú visible inline
        if (!$wrap.hasClass('show')) $wrap.addClass('show');
      } else {
        // en tablet/móvil arranca cerrado
        $wrap.removeClass('show');
      }
    }
  
    // 8) Observador de cambios de estilo/permisos (si tus permisos cambian display:none)
    var node = $wrap.get(0);
    if (node && 'MutationObserver' in window) {
      var obs = new MutationObserver(function (muts) {
        var needs = muts.some(function (m) {
          return (m.type === 'attributes' && m.attributeName === 'style') || m.type === 'childList';
        });
        if (needs) updateTopMenuVisibility();
      });
      obs.observe(node, { subtree: true, childList: true, attributes: true, attributeFilter: ['style', 'class'] });
    }
  
    // 9) Hooks públicos: llama esto después de actualizar permisos
    window.updateTopMenuVisibility = updateTopMenuVisibility;
    window.syncTopMenuLayout = syncDesktopMobile;
  
    // 10) Arranque
    $(function () {
      syncDesktopMobile();
      updateTopMenuVisibility();
    });
  
    // 11) Redimensionado
    var t;
    $(window).on('resize', function () {
      clearTimeout(t);
      t = setTimeout(function () {
        syncDesktopMobile();
        updateTopMenuVisibility();
      }, 120);
    });
  })();

  // ===== Menú principal móvil: clona los .menu-item del menú desktop =====
(function () {
    function buildMobileMenu() {
      var container = document.getElementById('mobile-mainmenu');
      if (!container) return;
  
      container.innerHTML = '';
      // Todos los links con clase .menu-item del menú grande
      var links = document.querySelectorAll('.navbar-nav.d-none.d-lg-flex .nav-link.menu-item');
  
      links.forEach(function (a) {
        var item = a.cloneNode(true);           // conserva clases (reporteVentas, transferencia, etc.)
        item.classList.remove('nav-link');
        item.classList.add('dropdown-item');
  
        // Respeta display:none (permisos)
        var s = window.getComputedStyle(a);
        item.style.display = (s.display === 'none') ? 'none' : '';
  
        container.appendChild(item);
      });
  
      // Cerrar dropdown al hacer clic en un ítem visible
      container.addEventListener('click', function (e) {
        var t = e.target.closest('.dropdown-item');
        if (t && t.style.display !== 'none') {
          var btn = document.getElementById('mobile-mainmenu-btn');
          if (btn && typeof $ === 'function' && $.fn.dropdown) $(btn).dropdown('hide');
        }
      });
    }
  
    // Construir al cargar
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', buildMobileMenu);
    } else {
      buildMobileMenu();
    }
  
    // Si tu app llama a actualizarPermisos(), reconstruir después
    if (typeof window.actualizarPermisos === 'function') {
      var original = window.actualizarPermisos;
      window.actualizarPermisos = function () {
        var p = original.apply(this, arguments);
        try {
          if (p && typeof p.then === 'function') {
            p.finally(buildMobileMenu);
          } else {
            setTimeout(buildMobileMenu, 0);
          }
        } catch (_) {
          setTimeout(buildMobileMenu, 0);
        }
        return p;
      };
    }
  })();
  