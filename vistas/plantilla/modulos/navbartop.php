<?php
require_once dirname(__DIR__, 3).'/core/IzzySupportAccess.php';
$identidadNavbar = (new mainModel())->identidadNavbar();
$nombreNavbar = htmlspecialchars(trim((string)($identidadNavbar['nombre'] ?? '')), ENT_QUOTES, 'UTF-8');
$empresaNavbar = htmlspecialchars(trim((string)($identidadNavbar['empresa'] ?? '')), ENT_QUOTES, 'UTF-8');
$rolNavbar = htmlspecialchars(trim((string)($identidadNavbar['rol'] ?? '')), ENT_QUOTES, 'UTF-8');
?>
<nav class="sb-topnav navbar izzy-topbar nav-loading" aria-label="Barra superior">
  <div class="navbar-brand">
    <a href="<?= htmlspecialchars($izzyRutaOperativa('dashboard'), ENT_QUOTES, 'UTF-8') ?>">
      <img src="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>vistas/plantilla/img/logos/logo.svg"
           alt="IZZY" class="logo img-fluid">
    </a>
  </div>

  <div class="izzy-quick-strip"><ul class="izzy-quick-items" data-quick-inline>
    <?php if ($izzyNavegacionOperativa):
        $accesosPos = [
            'facturasRestaurante'=>['fa-shopping-cart','Punto de venta'],
            'cajas'=>['fa-cash-register','Caja'],
            'productos'=>['fa-box','Productos'],
            'inventario'=>['fa-boxes','Inventario'],
            'clientes'=>['fa-users','Clientes'],
        ];
        if (!in_array('inventario', $izzyProductoPos['capacidades'], true)) unset($accesosPos['inventario']);
        if (array_intersect(['cocina','barra'], $izzyProductoPos['capacidades'])) $accesosPos['cocina'] = ['fa-utensils','Cocina'];
        foreach ($accesosPos as $rutaAcceso => [$iconoAcceso,$textoAcceso]): ?>
            <li class="nav-item"><a class="izzy-quick-link link <?= $rutaAcceso ?>"
                href="<?= htmlspecialchars($izzyRutaOperativa($rutaAcceso === 'inventario' ? 'posInventario' : $rutaAcceso), ENT_QUOTES, 'UTF-8') ?>" style="display:none">
                <i class="fas <?= $iconoAcceso ?> mr-2" aria-hidden="true"></i><?= $textoAcceso ?>
            </a></li>
        <?php endforeach; ?>
    <?php else: ?>
    <li class="nav-item"><a class="izzy-quick-link link reporteVentas" href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>reporteVentas/" style="display:none"><i class="fas fa-file-invoice-dollar fa-lg mr-2"></i>Reporte Ventas</a></li>
    <li class="nav-item"><a class="izzy-quick-link link reporteCotizacion" href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>reporteCotizacion/" style="display:none"><i class="fas fa-file-signature fa-lg mr-2"></i>Reporte Cotización</a></li>
    <li class="nav-item"><a class="izzy-quick-link link reporteCompras" href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>reporteCompras/" style="display:none"><i class="fas fa-shopping-cart fa-lg mr-2"></i>Reporte Compras</a></li>
    <li class="nav-item"><a class="izzy-quick-link link cobrarClientes" href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>cobrarClientes/" style="display:none"><i class="fas fa-hand-holding-usd fa-lg mr-2"></i>CXC Clientes</a></li>
    <li class="nav-item"><a class="izzy-quick-link link pagarProveedores" href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>pagarProveedores/" style="display:none"><i class="fas fa-file-invoice fa-lg mr-2"></i>CXP Proveedores</a></li>
    <li class="nav-item"><a class="izzy-quick-link link inventario" href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>inventario/" style="display:none"><i class="fas fa-exchange-alt fa-lg mr-2"></i>Movimientos</a></li>
    <li class="nav-item"><a class="izzy-quick-link link transferencia" href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>transferencia/" style="display:none"><i class="fas fa-boxes fa-lg mr-2"></i>Inventario</a></li>
    <li class="nav-item"><a class="izzy-quick-link link nomina" href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>nomina/" style="display:none"><i class="fas fa-money-check-alt fa-lg mr-2"></i>Nómina</a></li>
    <li class="nav-item"><a class="izzy-quick-link link asistencia" href="#" id="marcarAsistencia"><i class="fas fa-user-clock fa-lg mr-2"></i>Asistencia</a></li>
    <?php endif; ?>
  </ul></div>
  <div class="izzy-top-more is-empty">
    <button id="mobile-mainmenu-btn" class="izzy-top-control" type="button" title="Accesos rápidos"
            aria-label="Accesos rápidos" aria-controls="mobile-mainmenu" aria-expanded="false" disabled>
      <i class="fas fa-th-large" aria-hidden="true"></i><span class="izzy-more-desktop">Más</span><span class="izzy-more-mobile">Menú</span>
    </button>
    <div id="mobile-mainmenu" class="izzy-top-panel izzy-quick-panel" aria-labelledby="mobile-mainmenu-btn" hidden>
      <strong class="izzy-panel-title">Accesos rápidos</strong>
      <ul class="izzy-quick-items"></ul>
      <p class="izzy-top-empty" data-quick-empty hidden>No hay accesos disponibles.</p>
    </div>
  </div>
  <!-- Botón de alternar menú lateral (sidebar) -->
  <button class="izzy-top-control" id="sidebarToggle"
          type="button" title="Mostrar u ocultar menú lateral"
          aria-label="Mostrar u ocultar menú lateral" aria-controls="sidenavAccordion" aria-expanded="false" disabled>
    <i class="fas fa-bars" aria-hidden="true"></i>
  </button>

  <?php if (IzzySupportAccess::operatorId() !== null): ?>
    <button class="izzy-top-control" id="izzy-nav-support" type="button" data-toggle="modal"
            data-target="#izzySupportAccessModal" title="Conexión a Cliente"
            aria-label="Conexión a Cliente">
      <i class="fas fa-headset izzy-support-icon" aria-hidden="true"></i>
    </button>
  <?php endif; ?>

  <!-- Control de pantalla completa del navbar. Se mantiene al navegar la preferencia. -->
  <button id="izzy-persistent-fullscreen" class="izzy-top-control"
          type="button" title="Activar pantalla completa" aria-label="Activar pantalla completa"
          aria-pressed="false">
    <i class="fas fa-expand" aria-hidden="true"></i>
  </button>

  <div class="izzy-top-tools">
    <button class="izzy-top-control" id="izzy-nav-search-button" type="button" title="Buscar en IZZY" aria-label="Buscar en IZZY"
            aria-controls="izzy-nav-search" aria-expanded="false" disabled><i class="fas fa-search" aria-hidden="true"></i></button>
    <section id="izzy-nav-search" class="izzy-top-panel izzy-search-panel" aria-label="Buscar en IZZY" hidden>
      <label class="sr-only" for="izzy-nav-query">Buscar módulos, reportes o funciones</label>
      <div class="izzy-search-field"><i class="fas fa-search" aria-hidden="true"></i>
        <input id="izzy-nav-query" type="search" placeholder="Buscar módulos, reportes o funciones" autocomplete="off" role="combobox"
               aria-autocomplete="list" aria-controls="izzy-nav-results" aria-expanded="false">
        <button class="izzy-top-control" type="button" data-search-clear aria-label="Borrar búsqueda" title="Borrar búsqueda" hidden><i class="fas fa-times" aria-hidden="true"></i></button>
      </div>
      <p class="izzy-top-empty" data-search-status role="status"></p>
      <ul id="izzy-nav-results" role="listbox" aria-label="Resultados"></ul>
    </section>
  </div>
  <ul class="navbar-nav-user">
    <li class="nav-item dropdown">
      <button class="izzy-top-control izzy-nav-bell" id="notification-bell" type="button" aria-label="Notificaciones" title="Notificaciones" aria-controls="izzy-notifications-panel" aria-expanded="false">
        <i class="far fa-bell"></i><span id="notification-count" class="izzy-notification-badge" style="display:none;"></span>
      </button>
      <div id="izzy-notifications-panel" class="izzy-top-panel izzy-notification-panel" aria-labelledby="notification-bell" hidden>
        <div class="izzy-panel-heading">
          <strong>Notificaciones <span id="notification-dropdown-count" class="account-pill account-pill--info" hidden></span></strong>
          <button type="button" class="izzy-panel-link" id="izzy-mark-notifications-read">Marcar como leídas</button>
        </div>
        <div id="izzy-notification-items" aria-live="polite">
          <div class="izzy-notification-card"><span class="izzy-icon"><i class="fas fa-info-circle"></i></span>
            <div class="izzy-copy"><strong>Sin avisos pendientes</strong><p>Las novedades de su cuenta aparecerán aquí.</p></div>
          </div>
        </div>
        <div id="izzy-aviso-facturacion" style="display:none" aria-live="polite">
          <span id="izzy-aviso-facturacion-texto" class="sr-only"></span>
        </div>
        <button type="button" class="izzy-all-notifications" id="izzy-view-all-notifications">Ver todas las notificaciones <i class="fas fa-arrow-right ml-2"></i></button>
      </div>
    </li>
    <li class="nav-item dropdown izzy-account-nav">
      <?php $izzyDemoPosition = 'navbar'; require __DIR__.'/indicadorDemo.php'; ?>
      <button type="button" class="izzy-top-control" id="userDropdown" title="<?= $nombreNavbar ?: 'Mi cuenta' ?>" aria-label="<?= $nombreNavbar ?: 'Mi cuenta' ?>"
              aria-controls="izzy-user-panel" aria-expanded="false">
        <span class="izzy-user-avatar"><i class="fas fa-building" aria-hidden="true"></i></span><span id="user_session" class="izzy-user-name"><?= $nombreNavbar ?></span><i class="fas fa-angle-down izzy-user-chevron" aria-hidden="true"></i>
      </button>
      <div id="izzy-user-panel" class="izzy-top-panel izzy-user-panel" aria-labelledby="userDropdown" hidden>
        <div class="izzy-user-panel-heading">
          <span class="izzy-user-panel-avatar"><i class="fas fa-building" aria-hidden="true"></i></span>
          <div class="izzy-user-panel-identity">
            <div class="izzy-user-panel-name-role">
              <strong id="izzy-user-menu-display-name"><?= $nombreNavbar ?: 'Datos de cuenta no disponibles' ?></strong>
              <span id="izzy-user-role" class="account-pill account-pill--info account-role-pill"<?= $rolNavbar === '' ? ' hidden' : '' ?>><?= $rolNavbar ?></span>
            </div>
            <?php $izzyDemoPosition = 'menu'; require __DIR__.'/indicadorDemo.php'; ?>
            <?php if ($empresaNavbar !== ''): ?><small id="izzy-user-empresa"><?= $empresaNavbar ?></small><?php endif; ?>
          </div>
        </div>
        <a class="dropdown-item izzy-account-action" href="#" id="cambiar_contraseña_usuarios_sistema"><i class="fas fa-key izzy-account-icon izzy-account-icon-key"></i> Modificar Contraseña</a>
        <a href="#izzyAccountSecurity" class="dropdown-item izzy-account-action" data-toggle="modal"><i class="fas fa-shield-alt izzy-account-icon izzy-account-icon-profile" aria-hidden="true"></i> Seguridad de la cuenta</a>
        <a class="dropdown-item izzy-account-action" href="#" id="modificar_perfil_usuario_sistema"><i class="fas fa-id-card izzy-account-icon izzy-account-icon-profile"></i> Mi Perfil</a>
        <?php require_once dirname(__DIR__, 3).'/core/IzzySupportAccess.php'; ?>
        <?php if (IzzySupportAccess::operatorId() !== null): ?>
        <button type="button" class="dropdown-item izzy-account-action" data-toggle="modal" data-target="#izzySupportAccessModal"><i class="fas fa-headset izzy-account-icon izzy-support-icon" aria-hidden="true"></i> Conexión a Cliente</button>
        <?php endif; ?>
        <a class="dropdown-item izzy-account-action" href="#" id="izzy-mi-cuenta-api" style="display:none"><i class="fas fa-plug izzy-account-icon izzy-account-icon-api"></i> Integraciones API</a>
        <div class="dropdown-divider"></div>
        <a class="dropdown-item d-flex align-items-center izzy-account-action" href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>DetallesFacturacion/"><i class="fas fa-file-invoice izzy-account-icon izzy-account-icon-billing"></i><span class="flex-grow-1 ml-2">Detalles de Facturación</span><span id="izzy-estado-cuenta-facturacion" class="badge badge-warning ml-2" style="display:none;"></span><span id="badge-facturas-pendientes-dropdown" class="badge bg-danger" style="display:none;">0</span></a>
        <a class="dropdown-item izzy-account-action" href="#" id="izzy-open-help-center"><i class="fas fa-question-circle izzy-account-icon izzy-account-icon-help"></i> Centro de Ayuda</a>
        <div class="dropdown-divider"></div>
        <a class="dropdown-item btn-exit-system izzy-account-action" href="#"><i class="fas fa-sign-out-alt izzy-account-icon izzy-account-icon-exit"></i> Salir</a>
      </div>
    </li>
  </ul>
</nav>
