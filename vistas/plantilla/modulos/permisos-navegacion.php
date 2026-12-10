<?php
$izzyPermisosVista = null;
try {
    $izzyPermisosVista = IzzyNavigationPermissions::snapshot('all', $izzyProducto);
} catch (Throwable) {
    error_log('IZZY: no se pudieron consultar los permisos de navegaciÃ³n de la vista.');
}
if ($izzyPermisosVista !== null):
?>
<script type="application/json" id="izzy-permisos-vista"><?= json_encode($izzyPermisosVista, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<?php endif; ?>
<script>
(() => {
// --- 1) Ocultar TODO (sidebar + topbar) y limpiar display inline
function ocultarTodoNavbar() {
    document.querySelectorAll('#sidenavAccordion .link, #sidenavAccordion [data-sidebar-branch], .sb-topnav .link').forEach(link => {
        link.classList.toggle('perm-hidden', link.classList.contains('link'));
        link.removeAttribute('style');
    });
}

// --- 2) Aplica visibilidad por id o clase (en cualquier zona del DOM)
function aplicarVisibilidad(filas, nivel) {
    if (!Array.isArray(filas)) return;

    const permissions = new Map();
    for (const row of filas.filter(Boolean)) {
        const clave = row[nivel];
        const plan = row.estado_menu_plan ?? row.estado_submenu_plan ?? row.estado_submenu1_plan;
        const habilitada = Number(row.estado) === 1 && (plan === undefined || Number(plan) === 1);
        permissions.set(clave, permissions.get(clave) === true || habilitada);
    }
    document.querySelectorAll('#sidenavAccordion [data-nav-level="' + nivel + '"], .izzy-topbar .link').forEach(link => {
        const key = link.dataset.navLevel ? (link.dataset.navPermission || link.id) : Array.from(link.classList).find(name => permissions.has(name));
        if (permissions.has(key)) link.classList.toggle('perm-hidden', !permissions.get(key));
    });
}

function pintarPermisosNavegacion(navigation) {
    ocultarTodoNavbar();
    for (const level of ['menu', 'submenu', 'submenu1']) aplicarVisibilidad(navigation?.[level], level);
    const sidenav = document.getElementById('sidenavAccordion');
    Array.from(sidenav?.querySelectorAll('[data-sidebar-branch]') || []).reverse().forEach(control => {
        const panel = document.getElementById(control.getAttribute('aria-controls'));
        if (control.hasAttribute('data-sidebar-soporte') && panel?.querySelector('[data-sidebar-soporte-accion]')) {
            control.classList.remove('perm-hidden');
        } else if (panel && !panel.querySelector('a.link:not(.perm-hidden)')) {
            control.classList.add('perm-hidden');
        }
    });
    document.querySelectorAll('.izzy-topbar .link').forEach(link => {
        const route = Array.from(link.classList).find(name => sidenav?.contains(document.getElementById(name)));
        if (!route) return;
        let node = document.getElementById(route);
        while (node && !node.classList.contains('perm-hidden')) {
            const branch = node.closest('.collapse');
            node = branch ? document.getElementById(branch.getAttribute('aria-labelledby')) : null;
        }
        if (node) link.classList.add('perm-hidden');
    });
    document.querySelectorAll('#sidenavAccordion, .sb-topnav').forEach(nav => nav.classList.remove('nav-loading'));
    sidenav?.querySelector('.sb-sidenav-menu')?.setAttribute('aria-busy','false');
    if (!performance.getEntriesByName('izzy-menu-listo').length) performance.mark('izzy-menu-listo');
    document.dispatchEvent(new Event('izzy:nav-permissions-ready'));
}

window.izzyPintarPermisosNavegacion = pintarPermisosNavegacion;
const datos = document.getElementById('izzy-permisos-vista');
if (datos) pintarPermisosNavegacion(JSON.parse(datos.textContent));
})();
</script>
