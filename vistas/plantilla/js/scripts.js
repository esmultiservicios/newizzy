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
    if (!sidebar || !toggle) return;

    const desktop = window.matchMedia('(min-width: 992px)');
    const body = document.body;
    const path = value => value.replace(/\/+$/, '');
    const controls = Array.from(sidebar.querySelectorAll('a[data-toggle="collapse"]'));
    let mobileOpen = false;
    let compact = false;

    sidebar.querySelectorAll('a.nav-link').forEach(link => {
        const label = link.querySelector('.menu-text')?.textContent.trim();
        if (label) link.setAttribute('aria-label', label);
        if (link.hasAttribute('data-toggle') || link.origin !== location.origin || path(link.pathname) !== path(location.pathname)) return;
        link.classList.add('active');
        link.setAttribute('aria-current', 'page');
        for (let group = link.closest('.collapse'); group && sidebar.contains(group); group = group.parentElement.closest('.collapse')) {
            const parent = controls.find(control => control.getAttribute('aria-controls') === group.id);
            if (!parent || parent.style.display === 'none') continue;
            group.classList.add('show');
            parent.classList.remove('collapsed');
            parent.classList.add('is-current-section');
            parent.setAttribute('aria-expanded', 'true');
        }
    });

    function render() {
        const drawer = !desktop.matches && mobileOpen;
        const rail = desktop.matches && compact;
        sidebar.classList.toggle('show-mobile', drawer);
        sidebar.classList.toggle('collapsed', rail);
        sidebar.inert = !desktop.matches && !drawer;
        body.classList.toggle('sb-sidenav-toggled', drawer);
        body.classList.toggle('izzy-sidebar-drawer', drawer);
        body.classList.toggle('izzy-sidebar-compact', rail);
        toggle.setAttribute('aria-expanded', String(desktop.matches ? !compact : drawer));
    }

    function closeDrawer(restoreFocus) {
        if (!mobileOpen) return;
        mobileOpen = false;
        render();
        if (restoreFocus) toggle.focus();
    }

    toggle.addEventListener('click', function () {
        if (desktop.matches) compact = !compact;
        else mobileOpen = !mobileOpen;
        render();
        if (mobileOpen) {
            const selected = sidebar.querySelector('.nav-link[aria-current="page"]');
            const first = Array.from(sidebar.querySelectorAll('.nav-link')).find(link => link.getClientRects().length);
            (selected?.getClientRects().length ? selected : first)?.focus();
        }
    });

    sidebar.addEventListener('click', function (event) {
        const control = event.target.closest('a[data-toggle="collapse"]');
        if (!desktop.matches || !compact || !control) return;
        compact = false;
        render();
        const group = document.getElementById(control.getAttribute('aria-controls'));
        if (group?.classList.contains('show')) event.stopPropagation();
    });

    document.addEventListener('click', function (event) {
        if (!sidebar.contains(event.target) && !toggle.contains(event.target) && !document.querySelector('.modal.show, .swal-overlay--show-modal')) closeDrawer(true);
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !event.defaultPrevented && !document.querySelector('.modal.show, .swal-overlay--show-modal')) closeDrawer(true);
    });

    desktop.addEventListener('change', function () {
        mobileOpen = false;
        render();
    });
    render();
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
  