<?php require __DIR__.'/modulos/salonCsrf.php'; ?>
<?php
// Contexto cifrado para administrar el enlace de Cocina desde una sesión normal de Restaurante.
// No modifica login, plantilla ni el loader del POS.
$restCocinaAdminContext = '';
try {
    require_once dirname(__DIR__, 2) . '/core/cocina/cocinaTokenService.php';
    $restTenantDb = trim((string)($GLOBALS['db'] ?? (defined('DB') ? DB : '')));
    $restEmpresaId = (int)($_SESSION['empresa_id_sd'] ?? 0);
    if ($restTenantDb !== '' && $restEmpresaId > 0 && session_id() !== ''
        && in_array((int)($_SESSION['privilegio_sd'] ?? 0), [1,2], true)) {
        $restCocinaAdminContext = CocinaTokenService::createAdminContext($restTenantDb, $restEmpresaId, session_id());
    }
} catch (Throwable $e) {
    error_log('[Restaurante][CocinaContext] ' . $e->getMessage());
}
?>
<?php
$restAdmin = in_array((int)($_SESSION['privilegio_sd'] ?? 0), [1, 2], true);
$restEsPos = ($izzyProducto['producto'] ?? '') === 'pos';
$restPermisos = new mainModel();
$restVerVentas = (bool)$restPermisos->getSubMenu1AccesoLoginConsulta((int)($_SESSION['privilegio_sd'] ?? 0),'reporteVentas')->num_rows;
$restCapacidades = $izzyProducto['capacidades'] ?? [];
$restCuentas = !$restEsPos || in_array('cuentas_abiertas',$restCapacidades,true);
$restEditarReceta = $restAdmin && (!$restEsPos || in_array('recetas', $restCapacidades, true));
$restPuedeProducir = $restAdmin && (!$restEsPos || in_array('produccion', $restCapacidades, true));
if ($restEditarReceta || $restPuedeProducir) {
    $_SESSION['izzy_recetas_csrf'] ??= bin2hex(random_bytes(32));
}
?>
  <script>var SERVERURL = '<?php echo SERVERURL; ?>';</script>
  <div class="restaurante-container rs-workspace" data-cuentas-abiertas="<?= $restCuentas ? '1' : '0' ?>">
    <!-- Barra superior de control -->
    <div class="control-bar" id="rs-control-operativo">
      <div class="control-user">
        <span class="rs-pos-heading-icon"><i class="fas fa-shopping-cart" aria-hidden="true"></i></span>
        <div class="rs-pos-heading">
          <h1><?= empty($izzySinMesas) ? '<span class="rs-titulo-desktop">Restaurante</span><span class="rs-titulo-movil">Punto de venta</span>' : 'Punto de venta' ?></h1>
          <span><span class="rs-titulo-desktop"><?= !empty($izzySinMesas) ? 'Productos y cobros' : 'Punto de venta' ?></span><span class="rs-titulo-movil">Mesas, productos y cobros</span></span>
        </div>
        <img class="rs-brand" src="<?= htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') ?>vistas/plantilla/img/logos/logo.svg" alt="IZZY">
        <span id="cajero-actual">
          <i class="fas fa-user"></i> <span id="cajero-nombre"></span>
        </span>
      </div>


      <div class="control-center rs-mobile-controls">
        <button type="button" class="rs-pos-caja" id="btn-apertura-caja" disabled aria-busy="true" aria-haspopup="dialog" title="Consultando el estado de caja">
          <i class="fas fa-clock" aria-hidden="true"></i><span aria-live="polite">Caja…</span>
        </button>
        <details id="factura-counter" class="control-counter counter-normal">
          <summary aria-label="Consultar disponibilidad fiscal y vigencia del CAI">
            <i class="fas fa-file-invoice" aria-hidden="true"></i>
            <span id="factura-disponibles" class="counter-value">Consultando CAI…</span><span class="rs-facturas-movil" aria-hidden="true">Facturas</span>
          </summary>
          <div class="rs-fiscal-detail">
            <strong><i class="fas fa-file-invoice text-info" aria-hidden="true"></i> Disponibilidad fiscal</strong>
            <span id="rs-fiscal-info" role="status">Consultando autorización…</span>
            <span data-rs-fiscal-vigencia hidden><i class="fas fa-calendar-check text-info" aria-hidden="true"></i> Vigencia del CAI <time></time></span>
          </div>
        </details>

        <button type="button" class="btn btn-secondary" id="btn-pantalla-cliente-pos" data-toggle="modal" data-target="#izzy-pantalla-cliente" title="Pantalla de cliente" aria-label="Pantalla de cliente">
          <i class="fas fa-display" aria-hidden="true"></i><span class="rs-titulo-desktop">Pantalla de cliente</span><span class="rs-titulo-movil">Cliente</span>
        </button>
        <div class="dropdown rs-pos-actions">
          <button type="button" class="btn btn-primary dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
            <i class="fas fa-th-large" aria-hidden="true"></i> <span class="rs-mas-acciones">Más </span>Acciones
          </button>
          <div class="dropdown-menu dropdown-menu-right">
            <?php if (empty($izzySinMesas) && $restPermisos->puedeAbrirModuloPos('posConfiguracion') && $restPermisos->puedeGestionarRestaurante('configuracion')): ?>
            <button type="button" class="dropdown-item" data-izzy-menu-qr="configuracion"><i class="fas fa-qrcode" aria-hidden="true"></i> Menú digital QR</button>
            <?php endif; ?>
            <?php if (empty($izzySinMesas)): ?>
            <button type="button" class="dropdown-item" data-izzy-menu-qr="pedidos"><i class="fas fa-inbox" aria-hidden="true"></i> Pedidos del menú digital</button>
            <?php endif; ?>
            <?php if ($restCuentas): ?>
            <button type="button" class="dropdown-item" id="btn-cuentas-abiertas"><i class="fas fa-folder-open" aria-hidden="true"></i> Cuentas abiertas</button>
            <?php endif; ?>
            <?php if ($restPermisos->puedeGestionarRestaurante('productos')): ?>
            <button type="button" class="dropdown-item" id="btn-nuevo-producto"><i class="fas fa-box" aria-hidden="true"></i> Nuevo producto</button>
            <?php endif; ?>
            <?php if ($restVerVentas): ?>
            <button type="button" class="dropdown-item" data-toggle="modal" data-target="#rs-ventas-dia"><i class="fas fa-chart-bar" aria-hidden="true"></i> Ventas del día</button>
            <?php endif; ?>
            <?php if ($restPermisos->puedeAbrirModuloPos('posConfiguracion')): ?>
            <button type="button" class="dropdown-item" data-rs-accion="btn-configuracion-restaurante"><i class="fas fa-cog" aria-hidden="true"></i> Configuración POS</button>
            <?php endif; ?>
            <button type="button" class="dropdown-item rs-accion-compacta" data-rs-accion="btn-help"><i class="fas fa-circle-question" aria-hidden="true"></i> Ayuda</button>
          </div>
        </div>
        <button id="btn-help" class="btn btn-info" aria-label="Ayuda" title="Ayuda">
          <i class="fas fa-circle-question"></i> Ayuda
        </button>
      </div>
    </div>

    <!-- Contenido principal -->
    <div class="restaurante-content">
      <!-- Sidebar de Mesas -->
      <div class="mesas-sidebar" id="rs-panel-mesas"<?= !empty($izzySinMesas) ? ' hidden' : '' ?>>
        <div class="sidebar-header">
          <h3><span class="rs-section-icon"><i class="fas fa-chair" aria-hidden="true"></i></span> Mesas</h3>
          <span class="mesas-count" id="mesas-count" title="Mesas visibles">0</span>
        </div>
        <div class="mesas-toolbar" id="mesas-toolbar">
          <div class="mesas-search">
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" id="buscar-mesa-rapido" placeholder="Buscar mesa..." autocomplete="off" aria-label="Buscar mesa">
          </div>
        </div>
        <div class="rs-table-filters rs-mobile-controls" role="group" aria-label="Filtrar mesas por estado">
          <button type="button" data-mesa-filtro="" aria-pressed="true"><i class="fas fa-th-large" aria-hidden="true"></i><span>Todas</span></button>
          <button type="button" data-mesa-filtro="disponible" aria-pressed="false"><i class="fas fa-check-circle" aria-hidden="true"></i><span>Libres</span></button>
          <button type="button" data-mesa-filtro="ocupada" aria-pressed="false"><i class="fas fa-user-clock" aria-hidden="true"></i><span>Ocupadas</span></button>
          <button type="button" data-mesa-filtro="reservada" aria-pressed="false"><i class="fas fa-calendar-check" aria-hidden="true"></i><span>Reservas</span></button>
        </div>
        <div class="mesas-list" id="mesas-container">
        </div>
        <div class="rs-mesas-footer rs-mobile-controls">
          <nav id="rs-mesas-paginas" class="rs-catalogo-paginas" aria-label="Páginas de mesas" hidden>
            <button type="button" class="btn btn-sm" data-mesa-pagina="-1" aria-label="Página anterior de mesas" title="Página anterior"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
            <span id="rs-mesas-pagina-actual" class="rs-numeros-pagina"></span>
            <button type="button" class="btn btn-sm" data-mesa-pagina="1" aria-label="Siguiente página de mesas" title="Página siguiente"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
          </nav>
<?php if ((new mainModel())->puedeAbrirModuloPos('posMesas')): ?>
          <button id="btn-nueva-mesa" class="btn btn-primary btn-sm" type="button">
            <i class="fas fa-plus" aria-hidden="true"></i> Nueva mesa
          </button>
<?php endif; ?>
        </div>
      </div>

      <!-- Área principal de trabajo -->
      <div class="main-content">
        <!-- Header de la factura -->
      <section id="rs-mobile-assistant" class="rs-mobile-assistant" aria-label="Asistente de venta">
        <div class="rs-mobile-progress">
        <button type="button" class="rs-mobile-progress-step" data-rs-step="servicio">
          <span class="rs-mobile-step-number">1</span><span>Servicio</span>
        </button>
        <button type="button" class="rs-mobile-progress-step" data-rs-step="productos">
          <span class="rs-mobile-step-number">2</span><span>Productos</span>
        </button>
        <button type="button" class="rs-mobile-progress-step" data-rs-step="pedido">
          <span class="rs-mobile-step-number">3</span><span>Pedido</span>
        </button>
        <button type="button" class="rs-mobile-progress-step" data-rs-step="caja">
          <span class="rs-mobile-step-number">4</span><span>Cliente / Caja</span>
        </button>
      </div>

      <div class="rs-mobile-context">
        <span><i class="fas fa-concierge-bell"></i><b id="rs-mobile-context-service">Para llevar</b></span>
        <span><i class="fas fa-user"></i><b id="rs-mobile-context-client">Consumidor final</b></span>
      </div>

      <div class="rs-mobile-quick-actions">
        <button type="button" data-rs-proxy="#btn-cuentas-abiertas"><i class="fas fa-folder-open"></i><span>Cuentas</span></button>
        <button type="button" data-rs-proxy="#btn-factura-recurrente"><i class="fas fa-calendar-alt"></i><span>Recurrente</span></button>
      </div>
      </section>
        <div class="factura-header">
          <!-- Fila superior: Título a la izquierda / Acciones a la derecha -->
          <div class="fh-row fh-row-top">
            <div class="factura-info">
              <h2 id="factura-title"><i class="fas fa-receipt" aria-hidden="true"></i> Nueva Comanda</h2>
            </div>

            <!-- Acciones de la factura (MISMA LÍNEA, DERECHA) -->
            <div class="factura-actions">
              <button id="btn-guardar-cuenta" class="btn btn-warning" type="button" hidden disabled>
                <i class="fas fa-bookmark"></i> Guardar cuenta
              </button>
              <?php if (in_array((int)($_SESSION['planes_id_sistema'] ?? 0), [3, 4, 5, 7], true)): ?>
                <button id="btn-factura-recurrente" class="btn btn-primary" type="button" disabled aria-disabled="true" title="Disponible únicamente con la caja abierta">
                  <i class="fas fa-calendar-alt"></i> Recurrente
                </button>
              <?php endif; ?>
              <button id="btn-cobrar-mesa" class="btn btn-success" type="button" style="display:none;" title="Finalizar la cuenta y abrir el método de pago">
                <i class="fas fa-cash-register"></i> Cobrar mesa
              </button>
              <button id="btn-imprimir" class="btn btn-info" type="button" style="display:none;" aria-label="Imprimir ticket de la comanda" title="Imprimir ticket">
                <i class="fas fa-receipt"></i> <span id="texto-btn-ticket">Ticket comanda</span>
              </button>
              <button id="btn-cerrar" class="btn btn-danger" type="button" style="display:none;">
                <i class="fas fa-times"></i> Cancelar cuenta
              </button>

            </div>
          </div>

          <!-- Fila inferior: Servicio + (Mesa/Cliente/Cambiar) en la misma línea -->
          <div class="fh-row fh-row-bottom">
            <!-- selector de tipo de servicio -->
            <div class="factura-servicio" id="servicio-switch" title="Elige si es para llevar o en mesa">
              <div class="segmented-control rs-mobile-controls" aria-label="Tipo de servicio">
                <input type="radio" name="servicioTipo" id="srv-llevar" value="llevar" checked>
                <label for="srv-llevar" title="Cobro sin mesa. Cocina imprime con 'PARA LLEVAR' si aplica"><i class="fas fa-shopping-bag" aria-hidden="true"></i><span>Para llevar</span></label>

                <input type="radio" name="servicioTipo" id="srv-mesa" value="mesa">
                <label for="srv-mesa" title="Requiere elegir una mesa. El pedido puede quedar abierto."><i class="fas fa-chair" aria-hidden="true"></i><span>En mesa</span></label>
              </div>
            </div>

            <!-- Meta compacta a la par del servicio -->
            <div class="factura-meta">
              <span id="rs-selector-mesa" class="rs-selector-mesa">
                <select id="mesa-seleccionada" class="form-control izzy-select2" aria-label="Mesa de la comanda" data-placeholder="Seleccione una mesa" disabled>
                  <option value="">Seleccione una mesa</option>
                </select>
              </span>

              <span id="cliente-info" class="cliente-info">
                <input type="hidden" class="cli-id" id="clientes_id" name="clientes_id" value="0">
                <span class="cli-datos">
                  <span class="cli-nombre-wrap"><i class="fas fa-user"></i><span class="cli-nombre">Consumidor final</span></span>
                  <small class="cli-rtn-wrap is-hidden"><i class="fas fa-id-card"></i><span class="cli-rtn-label">RTN</span><span class="cli-rtn"></span></small>
                </span>
              </span>

              <div id="tipo-factura-restaurante-wrap" class="rs-invoice-type" style="display:none;" aria-label="Condición de la factura">
                <span class="rs-invoice-type-label"><i class="fas fa-file-invoice-dollar"></i> Factura</span>
                <div class="rs-invoice-type-options" role="group" aria-label="Contado o crédito">
                  <button type="button" id="btn-rest-tipo-contado" class="rs-invoice-type-btn is-active" data-tipo-factura="contado" aria-pressed="true">
                    <i class="fas fa-money-bill-wave"></i><span>Contado</span>
                  </button>
                  <button type="button" id="btn-rest-tipo-credito" class="rs-invoice-type-btn" data-tipo-factura="credito" aria-pressed="false">
                    <i class="fas fa-calendar-check"></i><span>Crédito</span>
                  </button>
                </div>
              </div>

              <button id="btn-cambiar-cliente" class="btn btn-sm btn-primary">
                <i class="fa-solid fa-right-left"></i> Cambiar
              </button>

              <div hidden>
                <button type="button" id="btn-nuevo-cliente-rapido">Crear cliente</button>
                <button type="button" id="btn-nueva-categoria">Categorías</button>
                <button type="button" id="btn-gestionar-combos">Combos</button>
                <button type="button" id="btn-gestionar-inventario">Existencias y movimientos</button>
                <?php if ($restEditarReceta || $restPuedeProducir): ?>
                <button type="button" id="rs-abrir-recetas">Recetas y producción</button>
                <?php endif; ?>
                <button type="button" id="btn-gestionar-promos">Ver promociones</button>
                <button type="button" id="btn-nueva-promocion">Nueva promoción</button>
                <button type="button" id="btn-asignar-promo-productos">Asignar productos</button>
                <button type="button" id="btn-asignar-promo-categorias">Asignar categorías</button>
                <button type="button" id="btn-facturas-emitidas-restaurante">Facturas emitidas / Nota de crédito</button>
                <button type="button" id="btn-configuracion-restaurante">Configuración del módulo</button>
              </div>
            </div>
          </div>
        </div>

        <!-- Botones móviles para alternar vistas -->
        <button id="btn-mostrar-productos" class="btn btn-primary btn-mostrar-productos" style="display:none;">
          <i class="fas fa-box-open"></i> Ver Productos
        </button>
        <button id="btn-mostrar-comanda" class="btn btn-info btn-mostrar-comanda" style="display:none;">
          <i class="fas fa-clipboard-list"></i> <span id="texto-btn-mostrar-comanda">Ver Comanda</span>
        </button>

        <!-- Cuerpo -->
        <div class="factura-body">
          <!-- Panel de productos -->
          <div class="productos-panel" id="panel-productos">
            <div class="productos-header">
              <div class="rs-catalog-heading">
                <h3><span class="rs-section-icon"><i class="fas fa-boxes" aria-hidden="true"></i></span> Catálogo <small id="rs-catalogo-mesa"></small></h3>
                <div class="rs-view-control rs-mobile-controls" role="group" aria-label="Vista del catálogo">
                  <button type="button" id="rs-filtros-catalogo" aria-expanded="false" aria-controls="filtro-estacion categorias-tabs rs-catalogo-tipos" aria-label="Filtros del catálogo" title="Filtros del catálogo"><i class="fas fa-sliders-h" aria-hidden="true"></i><span class="rs-titulo-movil">Filtros</span></button>
                  <button type="button" data-catalogo-vista="cuadricula" aria-pressed="true" aria-label="Miniatura" title="Miniatura"><i class="fas fa-th-large" aria-hidden="true"></i></button>
                  <button type="button" data-catalogo-vista="lista" aria-pressed="false" aria-label="Detalle" title="Detalle"><i class="fas fa-list" aria-hidden="true"></i></button>
                  <button type="button" id="rs-expandir-catalogo" aria-pressed="false" aria-label="Expandir catálogo" title="Expandir catálogo"><i class="fas fa-expand" aria-hidden="true"></i></button>
                  <button type="button" class="rs-catalogo-acciones" id="rs-catalogo-acciones" aria-controls="rs-control-operativo" aria-expanded="false" aria-label="Acciones de Punto de venta" title="Acciones de Punto de venta"><i class="fas fa-ellipsis-h" aria-hidden="true"></i></button>
                </div>
              </div>

              <div class="productos-search">
                <div class="search-group input-group" id="sg-name">
                  <input type="search" id="buscar-producto" class="input-lg" aria-label="Buscar producto o escanear código" autocomplete="off"
                        placeholder="Buscar producto, código o referencia…">
                  <button type="button" id="rs-escanear" class="btn btn-secondary" aria-label="Enfocar el escáner de código de barras" title="Escanear código de barras"><i class="fas fa-barcode" aria-hidden="true"></i></button>
                  <button type="button" id="btn-buscar" class="btn btn-primary" aria-label="Buscar producto" title="Buscar producto"><i class="fas fa-search" aria-hidden="true"></i></button>
                </div>
                <div class="input-group" id="categorias-tabs">
                  <select id="rs-categoria" class="form-control izzy-select2" aria-label="Categoría del catálogo" data-placeholder="Todas las categorías"><option value="">Todas las categorías</option></select>
                  <button type="button" class="btn btn-secondary" id="rs-editar-categoria" aria-label="Editar la categoría seleccionada" title="Editar categoría" hidden><i class="fas fa-pen" aria-hidden="true"></i></button>
                </div>
              </div>
            </div>

            <div class="rs-catalogo-filtros">
              <!-- Filtro por estación (Todas / Cocina / Barra) -->
              <div class="estacion-filter" id="filtro-estacion">
                <div class="segmented-control rs-mobile-controls">
                  <input type="radio" name="filEst" id="fil-est-todas" value="todas" checked>
                  <label for="fil-est-todas"><i class="fas fa-th-large" aria-hidden="true"></i><span>Todas</span></label>
                  <input type="radio" name="filEst" id="fil-est-cocina" value="cocina">
                  <label for="fil-est-cocina"><i class="fas fa-utensils" aria-hidden="true"></i><span id="label-fil-est-cocina">Cocina</span></label>
                  <input type="radio" name="filEst" id="fil-est-barra" value="barra">
                  <label for="fil-est-barra"><i class="fas fa-glass-martini-alt" aria-hidden="true"></i><span id="label-fil-est-barra">Barra</span></label>
                </div>
              </div>

              <div id="rs-catalogo-tipos" class="rs-view-control rs-catalogo-tipos rs-mobile-controls" role="group" aria-label="Tipo de producto">
                <button type="button" data-catalogo-tipo="todos" aria-pressed="true"><i class="fas fa-th-large" aria-hidden="true"></i> Todos</button>
                <button type="button" data-catalogo-tipo="productos" aria-pressed="false"><i class="fas fa-box" aria-hidden="true"></i> Productos</button>
                <?php if (!$restEsPos || in_array('combos',$restCapacidades,true)): ?>
                <button type="button" data-catalogo-tipo="combos" aria-pressed="false"><i class="fas fa-layer-group" aria-hidden="true"></i> Combos</button>
                <?php endif; ?>
                <?php if (!$restEsPos || array_intersect(['promociones','ofertas'],$restCapacidades)): ?>
                <button type="button" data-catalogo-tipo="promociones" aria-label="Promociones" aria-pressed="false"><i class="fas fa-tags" aria-hidden="true"></i><span class="rs-titulo-desktop">Promociones</span><span class="rs-titulo-movil">Promos</span></button>
                <?php endif; ?>
                <button type="button" data-catalogo-tipo="favoritos" aria-pressed="false"><i class="fas fa-heart" aria-hidden="true"></i> Favoritos</button>
              </div>
            </div>
            <div class="productos-grid" id="productos-container" aria-busy="false">
              <?php for ($i = 0; $i < 8; $i++): ?>
              <div class="producto-item rs-catalogo-esqueleto" aria-hidden="true">
                <div class="producto-imagen-container"></div>
                <div class="producto-contenido"><span></span><span></span><span></span></div>
              </div>
              <?php endfor; ?>
              <div class="rs-catalog-status" data-catalogo-error role="status" hidden>
                <strong>No se pudo actualizar el catálogo.</strong>
                <button type="button" class="btn btn-primary">Volver a intentar</button>
              </div>
            </div>
            <nav class="rs-catalogo-paginacion" id="rs-catalogo-paginacion" aria-label="Páginas del catálogo">
              <span id="rs-catalogo-conteo" role="status" aria-live="polite"><span class="rs-titulo-desktop"></span><span class="rs-titulo-movil"></span></span>
              <label><span class="rs-catalogo-mostrar">Mostrar</span> <select id="rs-catalogo-limite" class="form-control form-control-sm izzy-select2" data-izzy-page-size aria-label="Productos por página">
                <option value="6">6</option><option value="8" selected>8</option><option value="16">16</option><option value="32">32</option><option value="todos">Todos</option>
              </select></label>
              <div class="rs-catalogo-paginas rs-mobile-controls">
                <button type="button" class="btn btn-secondary btn-sm" data-catalogo-pagina="-1" aria-label="Página anterior" title="Página anterior"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
                <span id="rs-catalogo-pagina" class="rs-numeros-pagina"></span>
                <button type="button" class="btn btn-secondary btn-sm" data-catalogo-pagina="1" aria-label="Página siguiente" title="Página siguiente"><i class="fas fa-chevron-right" aria-hidden="true"></i></button>
              </div>
            </nav>
          </div>

          <!-- Panel de la comanda -->
      <section id="rs-mobile-caja-card" class="rs-mobile-caja-card">
        <div class="rs-mobile-caja-title"><i class="fas fa-user-check"></i><span>Cliente de la venta</span></div>
      <div class="rs-mobile-caja-client">
        <strong id="rs-mobile-caja-client-name">Consumidor final</strong>
        <span id="rs-mobile-caja-client-rtn" style="display:none"></span>
      </div>
      <button type="button" id="rs-mobile-change-client"><i class="fas fa-exchange-alt"></i> Cambiar cliente</button>
      <div id="rs-mobile-invoice-type" class="rs-mobile-invoice-type" style="display:none;">
        <span><i class="fas fa-file-invoice-dollar"></i> Condición de factura</span>
        <div class="rs-mobile-invoice-type-options">
          <button type="button" id="rs-mobile-tipo-contado" data-rs-tipo-factura="contado" class="is-active" aria-pressed="true"><i class="fas fa-money-bill-wave"></i> Contado</button>
          <button type="button" id="rs-mobile-tipo-credito" data-rs-tipo-factura="credito" aria-pressed="false"><i class="fas fa-calendar-check"></i> Crédito</button>
        </div>
      </div>
      <div class="rs-mobile-caja-note">Puedes cambiar el cliente y, si está habilitado, la condición de factura antes de finalizar.</div>
      </section>
          <div class="comanda-panel" id="panel-comanda">
            <div class="comanda-header rs-mobile-controls">
              <div class="rs-comanda-encabezado">
                <h3 id="titulo-panel-comanda"><i class="fas fa-clipboard-list"></i> Comanda</h3>
                <span id="rs-comanda-contexto"></span>
              </div>
              <button id="btn-limpiar" class="btn btn-warning btn-sm">
                <i class="fas fa-broom"></i> Limpiar
              </button>
            </div>
            <div class="comanda-items" id="comanda-items"></div>
            <div class="comanda-totales">
              <div class="totales-row">
                <span>Subtotal:</span>
                <span id="subtotal">L 0.00</span>
              </div>
              <div class="totales-row">
                <span id="impuesto1-label">Impuesto (ISV 1):</span>
                <span id="impuesto1">L 0.00</span>
              </div>
              <div class="totales-row">
                <span id="impuesto2-label">Impuesto (ISV 2):</span>
                <span id="impuesto2">L 0.00</span>
              </div>
              <div class="totales-row total">
                <span>Total a pagar</span>
                <span id="total">L 0.00</span>
              </div>
            </div>
            <div class="comanda-observaciones">
              <label for="observaciones"><i class="fas fa-sticky-note" aria-hidden="true"></i> Observaciones:</label>
              <button class="rs-observaciones-control" type="button" aria-controls="rs-observaciones-campo" aria-expanded="false">
                <i class="far fa-comment" aria-hidden="true"></i><span>Observaciones</span><i class="fas fa-chevron-down" aria-hidden="true"></i>
              </button>
              <div id="rs-observaciones-campo">
                <textarea id="observaciones" placeholder="Notas especiales..."></textarea>
              </div>
            </div>
            <div class="rs-checkout-actions">
              <button id="btn-guardar" class="btn btn-success" type="button" disabled title="Acción principal del pedido">
                <i class="fas fa-cash-register" aria-hidden="true"></i> <span data-rs-accion-principal>Cobrar</span>
              </button>
            </div>
          </div>
        </div> <!-- /factura-body -->
      </div> <!-- /main-content -->
    </div> <!-- /restaurante-content -->
      <nav id="rs-mobile-bottom" class="rs-mobile-bottom rs-mobile-controls" aria-label="Acciones del asistente">
        <button type="button" id="rs-mobile-back" class="rs-mobile-action rs-mobile-action-back">
        <i class="fas fa-arrow-left"></i><span>Atrás</span>
      </button>
      <div class="rs-mobile-sale-summary">
        <small id="rs-mobile-count">0 productos</small>
        <strong id="rs-mobile-total">L 0.00</strong>
      </div>
      <button type="button" id="rs-mobile-secondary" class="rs-mobile-action rs-mobile-action-secondary" hidden></button>
      <button type="button" id="rs-mobile-next" class="rs-mobile-action rs-mobile-action-next">
        <span>Continuar</span><i class="fas fa-arrow-right"></i>
      </button>
      </nav>
    <nav class="rs-pos-mobile-nav rs-mobile-controls" aria-label="Accesos de Punto de venta">
        <button type="button" aria-label="Punto de venta" data-rs-vista="<?= empty($izzySinMesas) ? 'servicio' : 'pedido' ?>"><i class="fas fa-shopping-cart" aria-hidden="true"></i> POS</button>
        <?php if ($restPermisos->puedeAbrirModuloPos('posComandas')): ?>
        <a href="<?= htmlspecialchars(IzzyRutasPos::url('posComandas'), ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-clipboard-list" aria-hidden="true"></i> Comandas</a>
        <?php endif; ?>
        <button type="button" data-rs-vista="productos"><i class="fas fa-th-large" aria-hidden="true"></i> Catálogo</button>
        <?php if (empty($izzySinPreparacion) && $restPermisos->getMenuAccesoLoginConsulta((int)($_SESSION['privilegio_sd'] ?? 0),'cocina')->num_rows): ?>
        <a href="<?= htmlspecialchars(IzzyRutasPos::url('cocina'), ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-utensils" aria-hidden="true"></i> Cocina</a>
        <?php endif; ?>
        <button type="button" data-rs-accion="sidebarToggle"><i class="fas fa-ellipsis-h" aria-hidden="true"></i> Más</button>
    </nav>
  </div> <!-- /restaurante-container -->

  <?php
  if (empty($izzySinMesas)) {
      $izzyMenuQrModelo = $restPermisos;
      $izzyMenuQrRecepcion = true;
      require __DIR__.'/modals/menuDigital.php';
  }
  ?>
  <?php if ($restVerVentas): ?>
  <div class="modal izzy-pos-dialog" id="rs-ventas-dia" data-izzy-modal-portal data-backdrop="static" tabindex="-1" aria-labelledby="rs-ventas-dia-titulo" style="--izzy-pos-dialog-height:min(76dvh, 680px)">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
      <header class="modal-header">
        <div><h2 id="rs-ventas-dia-titulo" class="h5 mb-1"><i class="fas fa-chart-bar" aria-hidden="true"></i> Ventas del día</h2><p class="mb-0">Comprobantes emitidos desde Punto de venta.</p></div>
        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar" title="Cerrar"><span aria-hidden="true">&times;</span></button>
      </header>
      <div class="modal-body">
        <div class="izzy-listado-estado" data-ventas-estado role="status" hidden></div>
        <div data-ventas-datos hidden>
          <p data-ventas-fecha></p>
          <dl class="rs-ventas-indicadores"><div><dt>Total facturado</dt><dd data-ventas-total></dd></div><div><dt>Comprobantes</dt><dd data-ventas-cantidad></dd></div></dl>
          <div class="table-responsive"><table class="table table-sm mb-0"><caption>Hasta 20 comprobantes recientes</caption>
            <thead><tr><th scope="col">Correlativo</th><th scope="col">Estado</th><th scope="col" class="text-right">Importe</th></tr></thead><tbody></tbody>
          </table></div>
        </div>
      </div>
      <footer class="modal-footer izzy-listado-footer">
        <?php require __DIR__ . '/modals/listadoPaginacion.php'; ?>
        <div class="izzy-listado-acciones">
        <button type="button" class="btn btn-danger" data-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i> Cerrar</button>
        <a class="btn btn-primary" href="<?= htmlspecialchars(IzzyRutasPos::url('reporteVentas',['periodo'=>'hoy']), ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-external-link-alt" aria-hidden="true"></i> Abrir reporte</a>
        <button type="button" class="btn btn-primary" data-ventas-actualizar><i class="fas fa-sync" aria-hidden="true"></i> Actualizar</button>
        </div>
      </footer>
    </div></div>
  </div>
  <?php endif; ?>
  <!-- ============== MODALES ============== -->
  <div class="modal izzy-pos-dialog" id="modal-caja-activa" data-izzy-modal-portal data-backdrop="static" tabindex="-1" aria-labelledby="caja-activa-titulo">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content">
        <header class="modal-header">
          <div class="rs-caja-heading"><i class="fas fa-wallet" aria-hidden="true"></i>
            <div><h4 class="modal-title" id="caja-activa-titulo">Administrar caja</h4>
              <p class="rs-caja-subtitle">Consulta y administra tu turno actual.</p></div>
          </div>
          <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar" title="Cerrar"><span aria-hidden="true">&times;</span></button>
        </header>
        <div class="modal-body">
          <div class="rs-caja-turno"><strong><i class="fas fa-check-circle" aria-hidden="true"></i> Caja abierta</strong><span id="caja-activa-numero"></span></div>
          <dl class="rs-caja-activa-datos">
            <div><dt><i class="fas fa-user" aria-hidden="true"></i> Responsable</dt><dd id="caja-activa-usuario"></dd></div>
            <div><dt><i class="fas fa-calendar-alt" aria-hidden="true"></i> Fecha de apertura</dt><dd><time id="caja-activa-fecha"></time><small id="caja-activa-hora"></small></dd></div>
          </dl>
          <dl class="rs-caja-importes">
            <div><dt><i class="fas fa-money-bill-wave" aria-hidden="true"></i> Monto inicial</dt><dd id="caja-activa-monto"></dd></div>
            <div><dt><i class="fas fa-wallet" aria-hidden="true"></i> Efectivo esperado</dt><dd id="caja-activa-efectivo" role="status"></dd></div>
          </dl>
          <section id="caja-activa-movimientos" aria-labelledby="caja-activa-movimientos-titulo" hidden>
            <h5 id="caja-activa-movimientos-titulo">Movimientos del turno</h5>
            <dl id="caja-activa-movimientos-lista" class="rs-caja-activa-datos"></dl>
          </section>
        </div>
        <footer class="modal-footer rs-mobile-controls">
          <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i><span>Cancelar</span></button>
          <button type="button" class="btn btn-primary" id="btn-movimientos-caja-activa" aria-controls="caja-activa-movimientos" aria-expanded="false" disabled><i class="fas fa-clipboard-list" aria-hidden="true"></i><span>Ver movimientos</span></button>
          <button type="button" class="btn btn-warning" id="btn-cierre-caja-activa"><i class="fas fa-lock" aria-hidden="true"></i><span>Cerrar caja</span></button>
        </footer>
      </div>
    </div>
  </div>



  <!-- Modal reserva de mesa -->
  <div id="modal-reserva-mesa" class="modal rs-modal" role="dialog" aria-modal="true" style="display:none;">
    <div class="modal-content modal-content--reserva">
      <div class="modal-header">
        <h3><i class="fas fa-calendar-check"></i> Reservar mesa</h3>
        <span class="close" data-close="#modal-reserva-mesa" title="Cerrar">&times;</span>
      </div>
      <div class="modal-body">
        <form id="form-reserva-mesa" novalidate onsubmit="return false;">
          <input type="hidden" id="reserva-mesa-id">
          <div class="reserva-grid">
            <div class="form-group reserva-cliente-field">
              <label for="reserva-cliente"><i class="fas fa-user"></i> Cliente</label>
              <select id="reserva-cliente" class="form-control select2" required><option value="">Seleccione un cliente…</option></select>
            </div>
            <div class="form-group">
              <label for="reserva-personas"><i class="fas fa-users"></i> Personas</label>
              <input type="number" id="reserva-personas" class="form-control" min="1" value="2" required>
            </div>
            <div class="form-group">
              <label for="reserva-fecha"><i class="fas fa-calendar"></i> Fecha</label>
              <input type="date" id="reserva-fecha" class="form-control" required>
            </div>
            <div class="form-group">
              <label for="reserva-hora"><i class="fas fa-clock"></i> Hora</label>
              <input type="time" id="reserva-hora" class="form-control" required>
            </div>
            <div class="form-group reserva-notas-field">
              <label for="reserva-notas"><i class="fas fa-sticky-note"></i> Nota</label>
              <textarea id="reserva-notas" class="form-control" maxlength="250" rows="3" placeholder="Ej. cumpleaños, silla para bebé, ubicación preferida…"></textarea>
            </div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-danger" data-close="#modal-reserva-mesa"><i class="fas fa-times"></i> Cancelar</button>
        <button type="button" class="btn btn-success" id="btn-guardar-reserva-mesa"><i class="fas fa-calendar-check"></i> Guardar reserva</button>
      </div>
    </div>
  </div>

  <!-- Modal para nueva/editar mesa -->
  <div id="modal-mesa" class="modal rs-modal">
    <div class="modal-content">
      <div class="modal-header">
        <h3><i class="fas fa-plus-circle"></i> <span id="titulo-modal-mesa">Nueva Mesa</span></h3>
        <span class="close" data-close="#modal-mesa">&times;</span>
      </div>
      <div class="modal-body">
        <form id="form-mesa" novalidate onsubmit="return false;">
          <input type="hidden" class="form-control" id="mesa-id" value="">
          <div class="form-group">
            <label for="numero-mesa"><i class="fas fa-hashtag"></i> Número de Mesa</label>
            <input type="text" class="form-control" id="numero-mesa" required>
          </div>
          <div class="form-group">
            <label for="capacidad-mesa"><i class="fas fa-users"></i> Capacidad</label>
            <input type="number" class="form-control" id="capacidad-mesa" min="1" value="4" required>
          </div>
          <div class="form-group">
            <label for="ubicacion-mesa"><i class="fas fa-map-marker-alt"></i> Ubicación</label>
            <select id="ubicacion-mesa" class="form-control select2" required>
              <option value="">Seleccione…</option>
              <option value="Interior">Interior</option>
              <option value="Terraza">Terraza</option>
              <option value="Barra">Barra</option>
            </select>
          </div>
          <div class="form-group">
            <label for="estado-mesa"><i class="fas fa-traffic-light"></i> Estado</label>
            <select id="estado-mesa" class="form-control select2">
              <option value="">(auto)</option>
              <option value="disponible">Disponible</option>
              <option value="mantenimiento">Mantenimiento</option>
            </select>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-danger" data-close="#modal-mesa" type="button">
          <i class="fas fa-times"></i> Cerrar
        </button>
        <button class="btn btn-success" type="submit" form="form-mesa">
          <i class="fas fa-save"></i> Guardar Mesa
        </button>
      </div>
    </div>
  </div>

  <!-- MODAL: SELECCIONAR CLIENTE -->
  <div id="modal-cliente" class="modal rs-modal" role="dialog" aria-modal="true" aria-labelledby="titulo-modal-selector-cliente">
    <div class="modal-content">
      <div class="modal-header">
        <h3 id="titulo-modal-selector-cliente"><i class="fas fa-user-friends"></i> Seleccionar cliente</h3>
        <span class="close" data-close="#modal-cliente">&times;</span>
      </div>
      <div class="modal-body">
        <div class="search-container">
          <input type="text" id="buscar-cliente" placeholder="Buscar por nombre o identificación">
          <button id="btn-buscar-cliente" type="button"><i class="fas fa-search"></i></button>
        </div>
        <div id="clientes-container" class="clientes-list"></div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-danger" data-close="#modal-cliente" type="button"><i class="fas fa-times"></i> Cerrar</button>
        <button id="btn-nuevo-cliente" class="btn btn-primary" type="button">
          <i class="fas fa-user-plus"></i> Nuevo cliente
        </button>
        <button id="btn-editar-cliente-seleccionado" class="btn btn-info" type="button" disabled>
          <i class="fas fa-user-edit"></i> Editar seleccionado
        </button>
        <button id="btn-seleccionar-cliente" class="btn btn-success" type="button" disabled>
          <i class="fas fa-check"></i> Seleccionar
        </button>
      </div>
    </div>
  </div>

<?php require __DIR__.'/modals/restauranteCliente.php'; ?>

  <!-- Modal Nueva/Editar Categoría -->
  <div id="modal-categoria" class="modal rs-modal">
    <div class="modal-content" style="max-width:480px;">
      <div class="modal-header">
        <h3><i class="fas fa-folder-plus"></i> <span id="titulo-modal-categoria">Nueva Categoría</span></h3>
        <span class="close" data-close="#modal-categoria">&times;</span>
      </div>
      <div class="modal-body">
        <!-- FORM CATEGORÍA -->
        <form id="form-categoria" novalidate onsubmit="return false;">
          <input type="hidden" id="cat-id" value="">
          <div class="form-group">
            <label for="cat-nombre"><i class="fas fa-tag"></i> Nombre de la categoría</label>
            <input type="text" class="form-control" id="cat-nombre" placeholder="Ej. Bebidas" required />
          </div>
          <div class="form-group" id="cat-estacion-wrap">
            <label class="label-strong" for="cat-estacion">Grupo / estación</label>
            <div class="segmented-control" id="cat-estacion">
              <input type="radio" name="catEstacion" id="cat-est-cocina" value="cocina" checked>
              <label for="cat-est-cocina" id="label-cat-est-cocina">Cocina</label>
              <input type="radio" name="catEstacion" id="cat-est-barra" value="barra">
              <label for="cat-est-barra" id="label-cat-est-barra">Barra</label>
            </div>
            <small class="hint">
              Este grupo organiza los productos. Cuando las comandas están activas, también define la ruta de preparación sugerida.
            </small>
          </div>
        </form>
        <!-- /FORM CATEGORÍA -->
      </div>
      <div class="modal-footer">
        <button class="btn btn-danger" data-close="#modal-categoria" type="button">
          <i class="fas fa-times"></i> Cerrar
        </button>
        <!-- Sigue como button; valida desde JS con validateForm('form-categoria') -->
        <button id="btn-guardar-categoria" class="btn btn-success" type="button">
          <i class="fas fa-save"></i> Guardar
        </button>
      </div>
    </div>
  </div>

<?php require __DIR__.'/modals/restauranteRecetas.php'; ?>

<dialog class="rs-receta-dialog" id="rs-combo-venta" aria-labelledby="rs-combo-venta-titulo">
  <form>
    <header class="rs-receta-cabecera">
      <i class="fas fa-layer-group" aria-hidden="true"></i>
      <div><h3 id="rs-combo-venta-titulo">Preparar combo</h3><p data-combo-nombre></p></div>
      <button type="button" class="btn btn-secondary" data-combo-cerrar aria-label="Cerrar" title="Cerrar"><i class="fas fa-times" aria-hidden="true"></i></button>
    </header>
    <div class="rs-receta-contenido">
      <div data-combo-componentes></div>
      <p class="rs-receta-estado" data-combo-estado role="status"></p>
    </div>
    <footer class="rs-receta-pie">
      <button type="button" class="btn btn-secondary" data-combo-cerrar><i class="fas fa-times" aria-hidden="true"></i> Cancelar</button>
      <button type="submit" class="btn btn-primary"><i class="fas fa-cart-plus" aria-hidden="true"></i> Agregar</button>
    </footer>
  </form>
</dialog>
<dialog class="rs-receta-dialog" id="rs-personalizar" aria-labelledby="rs-personalizar-titulo">
  <form id="rs-personalizar-form">
    <header class="rs-receta-cabecera">
      <i class="fas fa-utensils" aria-hidden="true"></i>
      <div><h3 id="rs-personalizar-titulo">Personalizar producto</h3><p id="rs-personalizar-producto"></p></div>
      <button type="button" class="btn btn-secondary" data-personalizacion-cerrar aria-label="Cerrar" title="Cerrar"><i class="fas fa-times" aria-hidden="true"></i></button>
    </header>
    <div class="rs-receta-contenido">
      <img id="rs-personalizar-foto" class="rs-personalizar-foto" width="112" height="84" alt="" hidden>
      <div id="rs-personalizar-ingredientes"></div>
      <div class="rs-receta-campos">
        <label>Cantidad <input id="rs-personalizar-cantidad" class="form-control" type="number" min="0.000001" max="999999999999.999999" step="0.000001" value="1" required></label>
        <label>Observaciones <input id="rs-personalizar-nota" class="form-control" maxlength="180"></label>
      </div>
      <p class="rs-receta-estado" id="rs-personalizar-estado" role="status" aria-live="polite"></p>
    </div>
    <footer class="rs-receta-pie">
      <strong id="rs-personalizar-total"></strong>
      <button class="btn btn-secondary" type="button" data-personalizacion-cerrar><i class="fas fa-times" aria-hidden="true"></i> Cancelar</button>
      <button class="btn btn-primary" type="submit"><i class="fas fa-cart-plus" aria-hidden="true"></i> Agregar a comanda</button>
    </footer>
  </form>
</dialog>

  <div id="modal-combos" class="modal rs-modal">
    <div class="modal-content" style="max-width:980px;">
      <div class="modal-header">
        <h3><i class="fas fa-layer-group"></i> Combos</h3>
        <span class="close" data-close="#modal-combos">&times;</span>
      </div>
      <div class="modal-body">
        <div class="inline-actions" style="margin-bottom:10px;">
          <button id="btn-nuevo-combo" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Nuevo combo</button>
          <span class="muted">Define un producto "combo" y sus componentes.</span>
        </div>
        <div id="combos-grid" class="combos-grid"></div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-danger" data-close="#modal-combos" type="button">
          <i class="fas fa-times"></i> Cerrar
        </button>
      </div>
    </div>
  </div>

  <!-- =================== MODAL: EDITOR DE COMBO =================== -->
  <div id="modal-combo-editor" class="modal rs-modal" role="dialog" aria-modal="true" aria-labelledby="titulo-modal-combo">
    <div class="modal-content modal-content--combo-editor">
      <div class="modal-header">
        <h3 id="titulo-modal-combo"><i class="fas fa-layer-group"></i> Nuevo combo</h3>
        <span class="close" data-close="#modal-combo-editor">&times;</span>
      </div>

      <div class="modal-body">
        <!-- FORM COMBO (para validar si luego lo necesitas) -->
        <form id="form-combo-editor" novalidate onsubmit="return false;">
          <input type="hidden" id="combo-id" value="">
          <input type="hidden" id="combo-producto-hidden" value="">

          <div id="combo-help-message" class="mb-2"></div>
          <div id="combo-producto-display" style="display:none"></div>

          <div id="combo-producto-container" class="combo-master-card">
            <label class="label-strong">Producto que representa el combo</label>
            <div class="combo-master-row">
              <select id="combo-producto" class="form-control select2"
                      data-placeholder="Selecciona el producto combo" style="width:100%;" required>
                <option value=""></option>
              </select>
              <button type="button" class="btn btn-info"
                      onclick="calcularDisponibilidadComboUI(document.getElementById('combo-id').value, 1)">
                <i class="fas fa-boxes"></i> Disponibilidad
              </button>
            </div>
            <p id="combo-producto-help" class="help-text"></p>
          </div>

          <div id="combo-precio-wrap" class="combo-price-card"></div>

          <div class="form-group">
            <div id="combo-activo-container"></div>
          </div>

          <hr>

          <h4>Componentes del combo</h4>
          <p class="help-text">Agrega los productos o insumos que forman el combo. Define cuánto consume cada uno y si es obligatorio u opcional.</p>
          <div id="combo-items-container"></div>
          <div class="mt-2">
            <button type="button" id="btn-add-combo-item" class="btn btn-secondary">
              <i class="fas fa-plus"></i> Agregar componente
            </button>
          </div>

          <hr>

          <h4>Opciones de elección (opcional)</h4>
          <p class="help-text">Si el cliente puede elegir, limita cuántos productos puede seleccionar de cada categoría.</p>

          <div id="combo-reglas-container" class="combo-rules-panel">
            <div id="combo-reglas-rows" class="combo-rules-list"></div>
            <button type="button" class="btn btn-secondary" id="btn-add-regla">
              <i class="fas fa-plus"></i> Agregar regla
            </button>
          </div>
        </form>
        <!-- /FORM COMBO -->
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-danger" data-close="#modal-combo-editor">
          <i class="fas fa-times"></i> Cerrar
        </button>
        <button type="button" id="btn-guardar-combo" class="btn btn-success">
          <i class="fas fa-save"></i> Guardar combo
        </button>
      </div>
    </div>
  </div>


  <!-- =================== MODAL: CUENTAS ABIERTAS =================== -->
  <div id="modal-cuentas-abiertas" class="modal rs-modal modal--xl" role="dialog" aria-modal="true" style="display:none;">
    <div class="modal-content rs-open-accounts-modal">
      <div class="modal-header">
        <h3><i class="fas fa-folder-open"></i> Cuentas abiertas</h3>
        <span class="close" data-close="#modal-cuentas-abiertas" title="Cerrar">&times;</span>
      </div>
      <div class="modal-body">
        <div class="rs-open-accounts-toolbar">
          <div>
            <strong>Continúa una cuenta sin duplicar la factura</strong>
            <small>Mesas y pedidos para llevar guardados como borrador.</small>
          </div>
          <div class="rs-open-accounts-search">
            <i class="fas fa-search"></i>
            <input type="text" id="buscar-cuenta-abierta" placeholder="Buscar cliente, mesa o cuenta…">
          </div>
        </div>
        <div class="izzy-listado-estado" data-cuentas-estado role="status" hidden></div>
        <div id="cuentas-abiertas-listado" class="rs-open-accounts-grid"></div>
      </div>
      <div class="modal-footer izzy-listado-footer">
        <?php require __DIR__ . '/modals/listadoPaginacion.php'; ?>
        <div class="izzy-listado-acciones">
        <button type="button" class="btn btn-danger" data-close="#modal-cuentas-abiertas"><i class="fas fa-times"></i> Cerrar</button>
        </div>
      </div>
    </div>
  </div>

  <!-- =================== MODAL: TICKET DE COMANDA =================== -->
  <div id="modal-ticket-comanda" class="modal rs-modal" role="dialog" aria-modal="true" style="display:none;">
    <div class="modal-content rs-ticket-modal">
      <div class="modal-header">
        <h3><i class="fas fa-receipt"></i> <span id="titulo-ticket-operacion">Ticket de comanda</span></h3>
        <span class="close" data-close="#modal-ticket-comanda" title="Cerrar">&times;</span>
      </div>
      <div class="modal-body">
        <div id="ticket-comanda-preview" class="rs-ticket-paper"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-danger" data-close="#modal-ticket-comanda"><i class="fas fa-times"></i> Cerrar</button>
        <button type="button" id="btn-imprimir-ticket-comanda" class="btn btn-info"><i class="fas fa-print"></i> Imprimir ticket</button>
      </div>
    </div>
  </div>

  <!-- =================== MODAL: CONFIGURACIÓN DEL MÓDULO =================== -->
  <div id="modal-configuracion-restaurante" class="modal rs-modal" role="dialog" aria-modal="true" style="display:none;">
    <div class="modal-content rs-config-modal rs-settings-modal">
      <div class="modal-header">
        <h3><i class="fas fa-sliders-h"></i> Centro de configuración</h3>
        <span class="close" data-close="#modal-configuracion-restaurante" title="Cerrar">&times;</span>
      </div>

      <div class="modal-body rs-settings-body">
        <div class="rs-settings-topbar">
          <div class="rs-settings-search-wrap">
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" id="config-buscar-ajuste" class="form-control" placeholder="Buscar configuración: mesas, crédito, cocina, seguridad, TV..." autocomplete="off" aria-label="Buscar configuración">
            <button type="button" id="config-limpiar-busqueda" class="rs-settings-search-clear" title="Limpiar búsqueda" aria-label="Limpiar búsqueda" style="display:none;"><i class="fas fa-times"></i></button>
          </div>
          <div class="rs-settings-context">
            <span class="rs-settings-context-icon"><i class="fas fa-store"></i></span>
            <span><strong>Restaurante / POS</strong><small>Configure solo lo que necesita sin recorrer una ventana larga.</small></span>
          </div>
        </div>

        <div class="rs-settings-layout">
          <nav class="rs-settings-nav" aria-label="Categorías de configuración">
            <button type="button" class="rs-settings-nav-item is-active" data-config-tab="general">
              <span class="rs-settings-nav-icon"><i class="fas fa-sliders-h"></i></span>
              <span><b>General</b><small>Modo de operación</small></span>
              <i class="fas fa-chevron-right rs-settings-nav-arrow"></i>
            </button>
            <button type="button" class="rs-settings-nav-item" data-config-tab="operacion">
              <span class="rs-settings-nav-icon"><i class="fas fa-gears"></i></span>
              <span><b>Operación</b><small>Grupos y comandas</small></span>
              <i class="fas fa-chevron-right rs-settings-nav-arrow"></i>
            </button>
            <button type="button" class="rs-settings-nav-item" data-config-tab="facturacion">
              <span class="rs-settings-nav-icon"><i class="fas fa-file-invoice-dollar"></i></span>
              <span><b>Facturación</b><small>Contado y crédito</small></span>
              <i class="fas fa-chevron-right rs-settings-nav-arrow"></i>
            </button>
            <button type="button" class="rs-settings-nav-item" data-config-tab="cocina" data-config-requires-comandas-nav="1">
              <span class="rs-settings-nav-icon"><i class="fas fa-utensils"></i></span>
              <span><b>Cocina</b><small>Pantalla y vinculación</small></span>
              <i class="fas fa-chevron-right rs-settings-nav-arrow"></i>
            </button>
            <button type="button" class="rs-settings-nav-item" data-config-tab="dispositivos" data-config-requires-comandas-nav="1">
              <span class="rs-settings-nav-icon"><i class="fas fa-display"></i></span>
              <span><b>Dispositivos</b><small>TVs vinculadas</small></span>
              <i class="fas fa-chevron-right rs-settings-nav-arrow"></i>
            </button>
            <button type="button" class="rs-settings-nav-item" data-config-tab="seguridad">
              <span class="rs-settings-nav-icon"><i class="fas fa-shield-halved"></i></span>
              <span><b>Seguridad</b><small>Protección y accesos</small></span>
              <i class="fas fa-chevron-right rs-settings-nav-arrow"></i>
            </button>
          </nav>

          <main class="rs-settings-content" id="config-centro-contenido">
            <div class="rs-config-smartbar" data-config-search="diagnóstico diagnostico cambios pendientes restaurar recomendada plantilla perfil negocio configuración inteligente">
              <div class="rs-config-smart-status">
                <span id="config-cambios-pendientes" class="rs-config-dirty-badge is-clean"><i class="fas fa-circle-check"></i> Sin cambios pendientes</span>
                <small id="config-diagnostico-resumen">Configuración lista para revisar.</small>
              </div>
              <div class="rs-config-smart-actions">
                <select id="config-perfil-negocio" class="form-control" aria-label="Configuración recomendada">
                  <option value="">Configuración recomendada…</option>
                  <option value="restaurante">Restaurante con mesas</option>
                  <option value="rapida">Comida rápida / mostrador</option>
                  <option value="cafeteria">Cafetería</option>
                  <option value="venta_directa">Venta directa / supermercado</option>
                </select>
                <button type="button" class="btn btn-info" id="btn-aplicar-perfil-config"><i class="fas fa-wand-magic-sparkles"></i> Aplicar</button>
                <button type="button" class="btn btn-secondary" id="btn-diagnostico-config"><i class="fas fa-stethoscope"></i> Diagnóstico</button>
                <button type="button" class="btn btn-secondary" id="btn-restaurar-seccion-config"><i class="fas fa-rotate-left"></i> Restaurar sección</button>
              </div>
            </div>
            <div id="config-dependencias-aviso" class="rs-config-dependency-alert" style="display:none;"></div>
            <!-- GENERAL -->
            <section class="rs-settings-panel is-active" data-config-panel="general">
              <header class="rs-settings-panel-head">
                <span class="rs-settings-panel-icon"><i class="fas fa-sliders-h"></i></span>
                <div><strong>Configuración general</strong><small>Define cómo se comporta este punto de venta.</small></div>
              </header>

              <div class="rs-settings-item" data-config-search="general modo operación operacion mesas mesa venta directa para llevar comandas restaurante pos">
                <div class="rs-config-intro">
                  <i class="fas fa-store"></i>
                  <div><strong>Modo de operación</strong><small>Activa únicamente las herramientas que utiliza este negocio.</small></div>
                </div>
                <div class="rs-config-options">
                  <label class="rs-config-card" for="config-usar-mesas">
                    <input type="checkbox" id="config-usar-mesas">
                    <span class="rs-config-card-icon"><i class="fas fa-chair"></i></span>
                    <span><strong>Usar mesas</strong><small>Muestra mesas y selector Para llevar / En mesa.</small></span>
                  </label>
                  <label class="rs-config-card" for="config-usar-comandas">
                    <input type="checkbox" id="config-usar-comandas" checked>
                    <span class="rs-config-card-icon"><i class="fas fa-fire"></i></span>
                    <span><strong>Usar comandas</strong><small>Envía productos de Cocina/Barra a preparación.</small></span>
                  </label>
                </div>
              </div>
            </section>

            <!-- OPERACIÓN -->
            <section class="rs-settings-panel" data-config-panel="operacion">
              <header class="rs-settings-panel-head">
                <span class="rs-settings-panel-icon"><i class="fas fa-gears"></i></span>
                <div><strong>Operación</strong><small>Personaliza agrupaciones y el flujo interno de preparación.</small></div>
              </header>

              <div class="rs-settings-item" data-config-search="operación operacion nombres grupos agrupación agrupacion cocina barra productos bodega servicios mostrador etiquetas" data-config-requires-comandas="1">
                <div class="rs-config-stations" id="config-grupos-operacion">
                  <div class="rs-config-section-title">
                    <i class="fas fa-tags"></i>
                    <div><strong>Nombres de agrupación</strong><small>Personaliza los dos filtros de productos sin cambiar la lógica interna del sistema.</small></div>
                  </div>
                  <div class="rs-config-station-grid">
                    <div class="form-group">
                      <label for="config-etiqueta-cocina">Nombre del grupo 1</label>
                      <input type="text" id="config-etiqueta-cocina" class="form-control" maxlength="30" placeholder="Ej. Cocina, Productos, Bodega">
                    </div>
                    <div class="form-group">
                      <label for="config-etiqueta-barra">Nombre del grupo 2</label>
                      <input type="text" id="config-etiqueta-barra" class="form-control" maxlength="30" placeholder="Ej. Barra, Servicios, Mostrador">
                    </div>
                  </div>
                  <small class="rs-config-note"><i class="fas fa-info-circle"></i> Internamente se conservan los valores actuales para no romper productos, filtros ni comandas existentes.</small>
                </div>
              </div>

              <div class="rs-settings-item" data-config-search="operación operacion salida comanda ticket imprimir impresión impresion pantalla destino momento enviar cobrar flujo preparación preparacion pasos directo" data-config-requires-comandas="1">
                <div class="rs-config-stations" id="config-salida-comanda">
                  <div class="rs-config-section-title">
                    <i class="fas fa-print"></i>
                    <div><strong>Salida de la comanda</strong><small>Define qué ocurre con la orden de preparación cuando el negocio utiliza comandas.</small></div>
                  </div>

                  <div class="rs-config-flow-grid" aria-label="Flujo de salida de la comanda">
                    <section class="rs-config-flow-stage" data-config-stage="destino">
                      <div class="rs-config-flow-heading"><span class="rs-config-flow-number">1</span><div><strong>Destino de la orden</strong><small>¿Dónde debe llegar la comanda?</small></div></div>
                      <input type="hidden" id="config-destino-comanda" value="pantalla">
                      <div class="rs-config-choice-list" data-choice-target="config-destino-comanda">
                        <button type="button" class="rs-config-choice" data-value="pantalla"><span class="rs-config-choice-icon"><i class="fas fa-display"></i></span><span class="rs-config-choice-copy"><b>Solo pantalla</b><small>Cocina/Barra recibe la orden en pantalla.</small></span><span class="rs-config-choice-check"><i class="fas fa-check"></i></span></button>
                        <button type="button" class="rs-config-choice" data-value="ticket"><span class="rs-config-choice-icon"><i class="fas fa-print"></i></span><span class="rs-config-choice-copy"><b>Solo ticket</b><small>Imprime la orden en el equipo de caja.</small></span><span class="rs-config-choice-check"><i class="fas fa-check"></i></span></button>
                        <button type="button" class="rs-config-choice" data-value="ambos"><span class="rs-config-choice-icon"><i class="fas fa-layer-group"></i></span><span class="rs-config-choice-copy"><b>Pantalla + ticket</b><small>Usa ambas salidas al mismo tiempo.</small></span><span class="rs-config-choice-check"><i class="fas fa-check"></i></span></button>
                      </div>
                    </section>

                    <section class="rs-config-flow-stage" data-config-stage="momento">
                      <div class="rs-config-flow-heading"><span class="rs-config-flow-number">2</span><div><strong>Momento del ticket</strong><small>¿Cuándo debe generarse?</small></div></div>
                      <input type="hidden" id="config-momento-ticket" value="enviar">
                      <div class="rs-config-choice-list" data-choice-target="config-momento-ticket">
                        <button type="button" class="rs-config-choice" data-value="enviar"><span class="rs-config-choice-icon"><i class="fas fa-paper-plane"></i></span><span class="rs-config-choice-copy"><b>Al enviar</b><small>Ideal para mesas y preparación inmediata.</small></span><span class="rs-config-choice-check"><i class="fas fa-check"></i></span></button>
                        <button type="button" class="rs-config-choice" data-value="cobrar"><span class="rs-config-choice-icon"><i class="fas fa-cash-register"></i></span><span class="rs-config-choice-copy"><b>Al cobrar</b><small>Útil para venta rápida o para llevar.</small></span><span class="rs-config-choice-check"><i class="fas fa-check"></i></span></button>
                      </div>
                    </section>

                    <section class="rs-config-flow-stage" data-config-stage="flujo">
                      <div class="rs-config-flow-heading"><span class="rs-config-flow-number">3</span><div><strong>Flujo de preparación</strong><small>¿Cómo trabaja Cocina?</small></div></div>
                      <input type="hidden" id="config-flujo-cocina" value="pasos">
                      <div class="rs-config-choice-list" data-choice-target="config-flujo-cocina">
                        <button type="button" class="rs-config-choice" data-value="pasos"><span class="rs-config-choice-icon"><i class="fas fa-list-check"></i></span><span class="rs-config-choice-copy"><b>Paso a paso</b><small>Pendiente → En preparación → Finalizar.</small></span><span class="rs-config-choice-check"><i class="fas fa-check"></i></span></button>
                        <button type="button" class="rs-config-choice" data-value="directo"><span class="rs-config-choice-icon"><i class="fas fa-circle-check"></i></span><span class="rs-config-choice-copy"><b>Finalizar directo</b><small>Permite cerrar la orden sin paso intermedio.</small></span><span class="rs-config-choice-check"><i class="fas fa-check"></i></span></button>
                      </div>
                    </section>
                  </div>

                  <div class="rs-config-print-help"><i class="fas fa-info-circle"></i><span>La factura fiscal continúa usando la impresión normal de Facturas. Esta opción controla únicamente el ticket interno de la orden.</span></div>
                </div>
              </div>
            </section>

            <!-- FACTURACIÓN -->
            <section class="rs-settings-panel" data-config-panel="facturacion">
              <header class="rs-settings-panel-head">
                <span class="rs-settings-panel-icon"><i class="fas fa-file-invoice-dollar"></i></span>
                <div><strong>Facturación</strong><small>Opciones que cambian la forma en que se cobra una venta.</small></div>
              </header>

              <div class="rs-settings-item" data-config-search="facturación facturacion crédito credito contado cuentas por cobrar pago venta">
                <section class="rs-config-credit" aria-labelledby="rs-config-credit-title">
                  <div class="rs-config-credit-main">
                    <span class="rs-config-credit-icon"><i class="fas fa-file-invoice-dollar"></i></span>
                    <div class="rs-config-credit-copy"><strong id="rs-config-credit-title">Facturación al crédito</strong><small>Decide si los cajeros pueden elegir entre Contado y Crédito al facturar.</small></div>
                    <span id="config-credito-estado" class="rs-config-credit-status is-off"><i class="fas fa-money-bill-wave"></i> Solo contado</span>
                  </div>
                  <label class="rs-config-credit-toggle" for="config-permitir-facturas-credito">
                    <span><b>Permitir facturas al crédito</b><small>Desactivada por defecto. Al activarla aparecerá el selector Contado / Crédito. Cada venta nueva siempre inicia en Contado.</small></span>
                    <span class="rs-switch"><input type="checkbox" id="config-permitir-facturas-credito"><span class="rs-switch-track"><span class="rs-switch-thumb"></span></span></span>
                  </label>
                </section>
              </div>
            </section>

            <!-- COCINA -->
            <section class="rs-settings-panel" data-config-panel="cocina" data-config-requires-comandas="1">
              <header class="rs-settings-panel-head">
                <span class="rs-settings-panel-icon"><i class="fas fa-utensils"></i></span>
                <div><strong>Cocina</strong><small>Administra la pantalla independiente y vincula nuevos equipos.</small></div>
              </header>

              <div class="rs-settings-item" id="config-acceso-cocina" data-config-search="cocina pantalla independiente activar activa inactiva tv tablet computadora vincular código codigo seis dígitos digitos enlace corto">
                <div class="rs-config-stations rs-kitchen-access">
                  <div class="rs-config-section-title"><i class="fas fa-tv"></i><div><strong>Pantalla de Cocina independiente</strong><small>La TV entra por una dirección corta y se vincula con un código temporal de 6 dígitos.</small></div></div>

                  <div class="rs-kitchen-access-grid">
                    <div class="rs-kitchen-toggle-panel">
                      <div class="rs-kitchen-toggle-head">
                        <span class="rs-kitchen-toggle-icon"><i class="fas fa-power-off"></i></span>
                        <div><strong>Pantalla de Cocina</strong><small>Controla el acceso independiente de esta empresa.</small></div>
                        <span id="config-cocina-estado" class="rs-kitchen-status is-off"><i class="fas fa-circle"></i> Inactiva</span>
                      </div>
                      <label class="rs-config-security-toggle rs-kitchen-switch-row" for="config-pantalla-cocina-activa">
                        <span><b>Habilitar pantalla independiente</b><small>Permite vincular TVs, tablets o computadoras sin iniciar sesión en IZZY.</small></span>
                        <span class="rs-switch"><input type="checkbox" id="config-pantalla-cocina-activa"><span class="rs-switch-track"><span class="rs-switch-thumb"></span></span></span>
                      </label>
                    </div>

                    <div class="rs-kitchen-pair-box">
                      <div class="rs-kitchen-pair-title"><i class="fas fa-link"></i><div><strong>Vincular una nueva pantalla</strong><small>Repita este proceso para cada TV, tablet o computadora.</small></div></div>
                      <div class="rs-kitchen-tv-url">
                        <span>1. En la TV abra:</span>
                        <div class="rs-kitchen-tv-url-row"><input type="text" id="config-enlace-tv-cocina" class="form-control" readonly><button type="button" class="btn btn-secondary" id="btn-copiar-url-tv-cocina"><i class="fas fa-copy"></i> Copiar</button></div>
                      </div>
                      <div class="rs-kitchen-code-entry">
                        <label for="config-codigo-vinculacion-cocina">2. Escriba aquí el código de 6 dígitos que muestra la TV</label>
                        <div class="rs-kitchen-device-name-row"><input type="text" id="config-nombre-dispositivo-cocina" class="form-control" maxlength="100" placeholder="Nombre opcional, ej. Cocina principal" autocomplete="off"></div>
                        <div class="rs-kitchen-code-row"><input type="text" id="config-codigo-vinculacion-cocina" class="form-control" inputmode="numeric" maxlength="7" placeholder="000 000" autocomplete="off"><button type="button" class="btn btn-primary" id="btn-vincular-tv-cocina"><i class="fas fa-tv"></i> Vincular TV</button></div>
                      </div>
                      <small class="rs-config-note"><i class="fas fa-circle-info"></i> Abra la dirección indicada en cada pantalla y escriba aquí el código temporal que aparezca. Puede vincular todas las pantallas que necesite.</small>
                      <div class="rs-kitchen-test-row"><div><strong>Probar pantallas vinculadas</strong><small>Envía una tarjeta de prueba durante unos segundos sin crear una venta real.</small></div><button type="button" class="btn btn-info" id="btn-probar-pantalla-cocina"><i class="fas fa-paper-plane"></i> Enviar prueba</button></div>
                    </div>
                  </div>
                </div>
              </div>
            </section>

            <!-- DISPOSITIVOS -->
            <section class="rs-settings-panel" data-config-panel="dispositivos" data-config-requires-comandas="1">
              <header class="rs-settings-panel-head">
                <span class="rs-settings-panel-icon"><i class="fas fa-display"></i></span>
                <div><strong>Dispositivos vinculados</strong><small>Controle qué pantallas conservan acceso a Cocina.</small></div>
              </header>

              <div class="rs-settings-item" id="config-dispositivos-cocina-wrap" data-config-search="dispositivos pantallas vinculadas tv tablet computadora cocina principal secundaria última conexion ultima conexión desvincular seguridad acceso">
                <div class="rs-kitchen-devices-box">
                  <div class="rs-kitchen-devices-head">
                    <div><strong><i class="fas fa-display"></i> Pantallas vinculadas</strong><small>Desvincule un solo equipo sin afectar los demás.</small></div>
                    <button type="button" class="btn btn-secondary btn-sm" id="btn-refrescar-dispositivos-cocina"><i class="fas fa-rotate"></i> Actualizar</button>
                  </div>
                  <div id="config-dispositivos-cocina" class="rs-kitchen-devices-list"><div class="rs-kitchen-device-empty"><i class="fas fa-spinner fa-spin"></i> Cargando pantallas…</div></div>
                </div>
              </div>
            </section>

            <!-- SEGURIDAD -->
            <section class="rs-settings-panel" data-config-panel="seguridad">
              <header class="rs-settings-panel-head">
                <span class="rs-settings-panel-icon"><i class="fas fa-shield-halved"></i></span>
                <div><strong>Seguridad</strong><small>Protección de acciones administrativas y acceso independiente.</small></div>
              </header>

              <div class="rs-settings-item" data-config-search="seguridad protección proteccion clave gestión gestion administrador permisos clientes mesas categorías categorias productos promociones combos">
                <section class="rs-config-security" aria-labelledby="rs-config-security-title">
                  <div class="rs-config-security-main">
                    <span class="rs-config-security-icon"><i class="fas fa-shield-halved"></i></span>
                    <div class="rs-config-security-copy"><strong id="rs-config-security-title">Seguridad de gestión</strong><small>Decide si las acciones administrativas del módulo deben solicitar una clave adicional.</small></div>
                    <span id="config-seguridad-estado" class="rs-config-security-status"><i class="fas fa-shield-halved"></i> Protección activa</span>
                  </div>
                  <label class="rs-config-security-toggle" for="config-solicitar-clave-gestion">
                    <span><b>Solicitar clave para gestión</b><small>Si está activa, crear o editar clientes, mesas, categorías, productos, promociones y combos solicitará validación administrativa. Configuración del módulo siempre solicita clave, aunque esta opción esté desactivada. Los permisos del usuario siempre se mantienen.</small></span>
                    <span class="rs-switch"><input type="checkbox" id="config-solicitar-clave-gestion" checked><span class="rs-switch-track"><span class="rs-switch-thumb"></span></span></span>
                  </label>
                </section>
              </div>

              <div class="rs-settings-item" id="config-acceso-privado-cocina" data-config-requires-comandas="1" data-config-search="seguridad cocina regenerar invalidar accesos tv pantallas desvincular todas">
                <div class="rs-kitchen-link-box">
                  <input type="hidden" id="config-enlace-cocina" value="">
                  <div class="rs-config-section-title"><i class="fas fa-shield-halved"></i><div><strong>Acceso y revocación de Cocina</strong><small>Esta es la dirección que debe abrirse en cada TV, tablet o computadora. IZZY usa automáticamente la dirección configurada para este sistema.</small></div></div>
                  <div class="rs-kitchen-short-url-box">
                    <label for="config-url-cocina-seguridad">Dirección de Pantalla de Cocina</label>
                    <div class="rs-kitchen-short-url-row">
                      <input type="text" id="config-url-cocina-seguridad" class="form-control" value="<?php echo htmlspecialchars(rtrim((string)SERVERURL, '/') . '/cocina/', ENT_QUOTES, 'UTF-8'); ?>" readonly>
                      <button type="button" class="btn btn-info" id="btn-copiar-url-seguridad-cocina"><i class="fas fa-copy"></i> Copiar dirección</button>
                    </div>
                    <small><i class="fas fa-circle-info"></i> El usuario abre exactamente esta dirección. Si la pantalla no está vinculada, allí mismo aparecerá un código temporal de 6 dígitos.</small>
                  </div>
                  <div class="rs-kitchen-revoke-row">
                    <div><strong>Revocar todas las pantallas</strong><small>Úselo solamente si necesita invalidar todos los dispositivos vinculados.</small></div>
                    <button type="button" class="btn btn-warning" id="btn-regenerar-enlace-cocina"><i class="fas fa-sync-alt"></i> Regenerar acceso</button>
                  </div>
                  <small class="rs-config-note"><i class="fas fa-shield-alt"></i> Regenerar invalida el acceso actual y obliga a volver a vincular todas las pantallas. Desvincular un dispositivo desde la categoría Dispositivos afecta únicamente a ese equipo.</small>
                </div>
              </div>

              <div class="rs-settings-item" id="config-historial-wrap" data-config-search="historial cambios auditoría auditoria quién quien cuándo cuando seguridad configuración">
                <div class="rs-config-history-box">
                  <div class="rs-kitchen-devices-head"><div><strong><i class="fas fa-clock-rotate-left"></i> Historial de configuración</strong><small>Últimos cambios guardados en este Restaurante.</small></div><button type="button" class="btn btn-secondary btn-sm" id="btn-refrescar-historial-config"><i class="fas fa-rotate"></i> Actualizar</button></div>
                  <div id="config-historial-list" class="rs-config-history-list"><div class="rs-kitchen-device-empty">El historial aparecerá aquí después del próximo cambio guardado.</div></div>
                </div>
              </div>
            </section>

            <div id="config-sin-resultados" class="rs-settings-empty" style="display:none;">
              <i class="fas fa-search"></i>
              <strong>No encontramos esa configuración</strong>
              <small>Pruebe con palabras como “mesas”, “crédito”, “cocina”, “TV”, “ticket” o “seguridad”.</small>
            </div>
          </main>
        </div>
      </div>

      <div class="modal-footer rs-settings-footer">
        <span class="rs-settings-footer-hint" id="config-footer-estado"><i class="fas fa-circle-info"></i> Los cambios de categorías se guardan juntos.</span>
        <div class="rs-settings-footer-actions">
          <button type="button" class="btn btn-danger" data-close="#modal-configuracion-restaurante"><i class="fas fa-times"></i> Cerrar</button>
          <button type="button" class="btn btn-success" id="btn-guardar-configuracion-restaurante"><i class="fas fa-save"></i> Guardar configuración</button>
        </div>
      </div>
    </div>
  </div>

  <!-- =================== MODAL: CENTRO DE AYUDA =================== -->
  <div id="modal-help" class="modal rs-modal modal--help modal--xl" role="dialog" aria-modal="true" aria-labelledby="titulo-modal-help" style="display:none;">
    <div class="modal-content rs-help-modal">
      <div class="modal-header">
        <h3 id="titulo-modal-help">
          <i class="fas fa-circle-question"></i> Centro de ayuda
        </h3>
        <span class="close" data-close="#modal-help" title="Cerrar">&times;</span>
      </div>

      <div class="modal-body rs-help-body">
        <section class="rs-help-intro">
          <div class="rs-help-intro-icon"><i class="fas fa-compass"></i></div>
          <div class="rs-help-intro-copy">
            <h4>¿Qué necesita hacer?</h4>
            <p>Busque una palabra o seleccione un tema. La ayuda se adapta a la configuración actual del punto de venta.</p>
          </div>
          <div class="rs-help-mode" id="rs-help-mode" aria-live="polite"></div>
        </section>

        <section class="rs-help-quick-grid" aria-label="Consejos y soporte">
          <div class="rs-help-quick-card rs-help-tips-card">
            <div class="rs-help-quick-icon"><i class="fas fa-lightbulb"></i></div>
            <div class="rs-help-quick-copy">
              <strong>Consejos rápidos</strong>
              <span>Guarde una cuenta si el cliente seguirá pidiendo, revise la mesa antes de cobrar y use el buscador para encontrar cualquier función.</span>
            </div>
          </div>

          <div class="rs-help-quick-card rs-help-support-card">
            <div class="rs-help-quick-icon"><i class="fab fa-whatsapp"></i></div>
            <div class="rs-help-quick-copy">
              <strong>¿Necesita más ayuda?</strong>
              <span>Contacte al administrador del sistema: <b>+504 8913-6844</b></span>
            </div>
            <a
              class="rs-help-whatsapp"
              href="https://wa.me/50489136844?text=Hola%20ES%20MULTISERVICIOS%2C%20necesito%20ayuda%20con%20el%20m%C3%B3dulo%20Restaurante%20de%20IZZY."
              target="_blank"
              rel="noopener noreferrer"
              aria-label="Contactar soporte por WhatsApp">
              <i class="fab fa-whatsapp"></i><span>WhatsApp</span>
            </a>
          </div>
        </section>

        <div class="rs-help-search-wrap">
          <i class="fas fa-search"></i>
          <input
            id="rs-help-search"
            type="search"
            autocomplete="off"
            placeholder="Buscar: cuenta abierta, comanda, reserva, promoción, recurrente..."
            aria-label="Buscar en la ayuda">
          <button type="button" id="rs-help-clear" class="rs-help-clear" title="Limpiar búsqueda" aria-label="Limpiar búsqueda">
            <i class="fas fa-times"></i>
          </button>
        </div>

        <div class="rs-help-layout">
          <aside class="rs-help-sidebar" aria-label="Categorías de ayuda">
            <div class="rs-help-sidebar-title"><i class="fas fa-layer-group"></i> Temas</div>
            <div id="rs-help-categories" class="rs-help-categories"></div>
          </aside>

          <main class="rs-help-content">
            <div id="rs-help-summary" class="rs-help-summary" aria-live="polite"></div>
            <div id="rs-help-results" class="rs-help-results" aria-live="polite"></div>

            <div id="rs-help-empty" class="rs-help-empty" style="display:none;">
              <i class="fas fa-search"></i>
              <strong>No encontramos ese tema</strong>
              <span>Pruebe con otra palabra como “mesa”, “cocina”, “ticket”, “cliente”, “promoción” o “caja”.</span>
            </div>
          </main>
        </div>
      </div>

      <div class="modal-footer rs-help-footer">
        <div class="rs-help-footer-note">
          <i class="fas fa-info-circle"></i>
          La ayuda explica el funcionamiento; no modifica datos ni ejecuta acciones.
        </div>
        <button class="btn btn-danger" data-close="#modal-help" type="button">
          <i class="fas fa-times"></i> Cerrar
        </button>
      </div>
    </div>
  </div>

  <!-- =================== MODALES NUEVOS: PROMOCIONES =================== -->

  <!-- LISTA DE PROMOCIONES -->
  <div id="modal-promociones-list" class="modal rs-modal">
    <div class="modal-content" style="max-width:980px;">
      <div class="modal-header">
        <h3><i class="fas fa-tags"></i> Promociones</h3>
        <span class="close" data-close="#modal-promociones-list">&times;</span>
      </div>
      <div class="modal-body">
        <div class="inline-actions" style="margin-bottom:10px;">
          <button id="btn-abrir-nueva-promocion" class="btn btn-primary btn-sm">
            <i class="fas fa-plus"></i> Nueva promoción
          </button>
          <span class="muted">Administra promos, vigencia y reglas.</span>
        </div>
        <div id="promos-rows" class="responsive-record-list promos-list" aria-live="polite">
          <div class="rs-list-state"><i class="fas fa-tags"></i><span>Cargando promociones…</span></div>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-danger" data-close="#modal-promociones-list" type="button">
          <i class="fas fa-times"></i> Cerrar
        </button>
      </div>
    </div>
  </div>

  <!-- CREAR / EDITAR PROMOCIÓN -->
  <div id="modal-promocion" class="modal rs-modal">
    <div class="modal-content modal-content--promo">
      <div class="modal-header">
        <h3><i class="fas fa-tag"></i> <span id="titulo-modal-promocion">Nueva promoción</span></h3>
        <span class="close" data-close="#modal-promocion" title="Cerrar">&times;</span>
      </div>
      <div class="modal-body">
        <?php $_SESSION['izzy_promociones_csrf'] ??= bin2hex(random_bytes(32)); ?>
        <form id="form-promocion" class="promo-form" data-csrf="<?= htmlspecialchars($_SESSION['izzy_promociones_csrf'], ENT_QUOTES, 'UTF-8') ?>" autocomplete="off" novalidate onsubmit="return false;">
          <input type="hidden" id="promo-id">
          <input type="hidden" id="promo-empresa-id" value="<?php echo $_SESSION['empresa_id'] ?? 1; ?>">

          <div class="promo-section promo-section--identity">
            <div class="promo-section-title"><i class="fas fa-pen"></i><span>Información de la promoción</span></div>
            <div class="promo-grid promo-grid--2">
              <div class="form-group">
                <label for="promo-nombre"><i class="fas fa-heading"></i> Nombre</label>
                <input type="text" class="form-control" id="promo-nombre" placeholder="Ej. Happy Hour" required>
              </div>
              <div class="form-group">
                <label for="promo-descripcion"><i class="fas fa-align-left"></i> Descripción</label>
                <input type="text" class="form-control" id="promo-descripcion" placeholder="Breve descripción (opcional)">
              </div>
            </div>
            <div class="form-group promo-imagen-control">
              <img id="promo-imagen-vista" alt="Vista previa de la promoción" hidden>
              <div>
                <label for="promo-imagen"><i class="fas fa-image text-info" aria-hidden="true"></i> Imagen de la promoción</label>
                <input type="file" class="form-control-file" id="promo-imagen" accept="image/jpeg,image/png,image/gif,image/webp" aria-describedby="promo-imagen-ayuda">
                <small id="promo-imagen-ayuda" class="form-text text-muted">JPG, PNG, GIF o WebP de hasta 2 MB.</small>
                <button type="button" id="promo-retirar-imagen" class="btn btn-sm btn-secondary mt-2" hidden><i class="fas fa-image" aria-hidden="true"></i> Quitar imagen</button>
              </div>
            </div>
          </div>

          <div class="promo-section">
            <div class="promo-section-title"><i class="fas fa-percent"></i><span>Descuento y aplicación</span></div>
            <div class="promo-grid promo-grid--4">
              <div class="form-group">
                <label for="promo-tipo">Tipo</label>
                <select id="promo-tipo" class="form-control select2" required>
                  <option value="PORC" selected>Porcentaje (%)</option>
                  <option value="MONTO">Monto fijo (L)</option>
                </select>
              </div>
              <div class="form-group">
                <label for="promo-valor">Valor</label>
                <input type="number" class="form-control" id="promo-valor" step="0.01" min="0" value="0.00" required>
              </div>
              <div class="form-group">
                <label for="promo-aplica-a">Aplica a</label>
                <select id="promo-aplica-a" class="form-control select2" required>
                  <option value="PRODUCTO" selected>Productos</option>
                  <option value="CATEGORIA">Categorías</option>
                  <option value="TODOS">Todos</option>
                </select>
              </div>
              <div class="form-group">
                <label for="promo-prioridad">Prioridad</label>
                <input type="number" class="form-control" id="promo-prioridad" value="0" step="1">
              </div>
            </div>
          </div>

          <div class="promo-section">
            <div class="promo-section-title"><i class="fas fa-calendar-alt"></i><span>Vigencia</span></div>
            <div class="promo-grid promo-grid--2">
              <div class="form-group">
                <label for="promo-fecha-inicio">Fecha inicio</label>
                <input type="date" class="form-control" id="promo-fecha-inicio" required>
              </div>
              <div class="form-group">
                <label for="promo-fecha-fin">Fecha fin</label>
                <input type="date" class="form-control" id="promo-fecha-fin" required>
              </div>
            </div>
            <div class="promo-schedule-row">
              <label class="promo-switch-card" for="promo-usa-horario">
                <input type="checkbox" id="promo-usa-horario">
                <span class="promo-switch-icon"><i class="fas fa-clock"></i></span>
                <span><strong>Usar horario diario</strong><small>Actívalo si la promoción solo aplica durante ciertas horas.</small></span>
              </label>
              <div class="promo-grid promo-grid--2 promo-hours">
                <div class="form-group"><label for="promo-hora-inicio">Hora inicio</label><input type="time" class="form-control" id="promo-hora-inicio" disabled></div>
                <div class="form-group"><label for="promo-hora-fin">Hora fin</label><input type="time" class="form-control" id="promo-hora-fin" disabled></div>
              </div>
            </div>
          </div>

          <div class="promo-section">
            <div class="promo-section-title"><i class="fas fa-calendar-day"></i><span>Días de la semana</span></div>
            <div class="promo-days">
              <label><input type="checkbox" value="mon" class="promo-dia"><span>Lun</span></label>
              <label><input type="checkbox" value="tue" class="promo-dia"><span>Mar</span></label>
              <label><input type="checkbox" value="wed" class="promo-dia"><span>Mié</span></label>
              <label><input type="checkbox" value="thu" class="promo-dia"><span>Jue</span></label>
              <label><input type="checkbox" value="fri" class="promo-dia"><span>Vie</span></label>
              <label><input type="checkbox" value="sat" class="promo-dia"><span>Sáb</span></label>
              <label><input type="checkbox" value="sun" class="promo-dia"><span>Dom</span></label>
            </div>
            <small class="hint">Si no seleccionas días, la promoción aplica todos los días.</small>
          </div>

          <div class="promo-options-row">
            <label class="promo-option-card"><input type="checkbox" id="promo-acumula"><span><i class="fas fa-layer-group"></i><strong>Acumula con mayoreo</strong></span></label>
            <label class="promo-option-card"><input type="checkbox" id="promo-estado" checked><span><i class="fas fa-toggle-on"></i><strong>Promoción activa</strong></span></label>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-danger" data-close="#modal-promocion" type="button"><i class="fas fa-times"></i> Cerrar</button>
        <button id="btn-guardar-promocion" class="btn btn-success" type="button"><i class="fas fa-save"></i> Guardar promoción</button>
      </div>
    </div>
  </div>

  <!-- ASIGNAR PRODUCTOS A PROMOCIÓN -->
  <div id="modal-promo-productos" class="modal rs-modal">
    <div class="modal-content" style="max-width:980px;">
      <div class="modal-header">
        <h3><i class="fas fa-cart-plus"></i> Asignar productos a promoción</h3>
        <span class="close" data-close="#modal-promo-productos">&times;</span>
      </div>
      <div class="modal-body">
        <form id="form-promo-productos" novalidate onsubmit="return false;">
          <div class="form-group">
            <label for="pp-promocion"><i class="fas fa-tags"></i> Promoción</label>
            <select id="pp-promocion" class="select2" data-placeholder="Selecciona la promoción" required>
              <option value=""></option>
            </select>
          </div>

          <div class="form-group promo-picker-field">
            <label><i class="fas fa-boxes"></i> Selecciona los productos</label>
            <select id="pp-productos" class="promo-hidden-select" data-izzy-native-select multiple required aria-hidden="true"></select>
            <div class="promo-picker-toolbar">
              <div class="promo-picker-search"><i class="fas fa-search"></i><input type="search" id="pp-buscar-producto" placeholder="Buscar producto por nombre o código…" autocomplete="off"></div>
              <span id="pp-seleccion-count" class="promo-picker-count">0 seleccionados</span>
            </div>
            <div id="pp-productos-grid" class="promo-picker-grid promo-product-grid" aria-live="polite"></div>
            <small class="hint">Haz clic en una tarjeta para seleccionar o quitar un producto. Puedes seleccionar varios.</small>
          </div>
        </form>

        <div id="pp-listado" class="responsive-record-list assignment-list" style="margin-top:10px;" aria-live="polite">
          <div class="rs-list-state"><i class="fas fa-box-open"></i><span>Seleccione una promoción</span></div>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-danger" data-close="#modal-promo-productos" type="button">
          <i class="fas fa-times"></i> Cerrar
        </button>
        <button id="btn-guardar-promo-productos" class="btn btn-success" type="button">
          <i class="fas fa-save"></i> Guardar asignación
        </button>
      </div>
    </div>
  </div>

  <!-- ASIGNAR CATEGORÍAS A PROMOCIÓN -->
  <div id="modal-promo-categorias" class="modal rs-modal">
    <div class="modal-content" style="max-width:760px;">
      <div class="modal-header">
        <h3><i class="fas fa-sitemap"></i> Asignar categorías a promoción</h3>
        <span class="close" data-close="#modal-promo-categorias">&times;</span>
      </div>
      <div class="modal-body">
        <form id="form-promo-categorias" novalidate onsubmit="return false;">
          <div class="form-group">
            <label for="pc-promocion"><i class="fas fa-tags"></i> Promoción</label>
            <select id="pc-promocion" class="select2" data-placeholder="Selecciona la promoción" required>
              <option value=""></option>
            </select>
          </div>

          <div class="form-group promo-picker-field">
            <label><i class="fas fa-layer-group"></i> Selecciona las categorías</label>
            <select id="pc-categorias" class="promo-hidden-select" data-izzy-native-select multiple required aria-hidden="true"></select>
            <div class="promo-picker-toolbar">
              <div class="promo-picker-search"><i class="fas fa-search"></i><input type="search" id="pc-buscar-categoria" placeholder="Buscar categoría…" autocomplete="off"></div>
              <span id="pc-seleccion-count" class="promo-picker-count">0 seleccionadas</span>
            </div>
            <div id="pc-categorias-grid" class="promo-picker-grid promo-category-grid" aria-live="polite"></div>
            <small class="hint">Haz clic en una categoría para seleccionarla o quitarla.</small>
          </div>
        </form>

        <div id="pc-listado" class="responsive-record-list assignment-list" style="margin-top:10px;" aria-live="polite">
          <div class="rs-list-state"><i class="fas fa-layer-group"></i><span>Seleccione una promoción</span></div>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-danger" data-close="#modal-promo-categorias" type="button">
          <i class="fas fa-times"></i> Cerrar
        </button>
        <button id="btn-guardar-promo-categorias" class="btn btn-success" type="button">
            <i class="fas fa-save"></i> Guardar asignación
        </button>
      </div>
    </div>
  </div>


  <!-- FACTURAS EMITIDAS / NOTA DE CRÉDITO: reutiliza la lógica fiscal pública de IZZY -->
  <div id="modal-facturas-emitidas-restaurante" class="modal rs-modal modal--xl" role="dialog" aria-modal="true" aria-labelledby="titulo-facturas-emitidas-restaurante" style="display:none;">
    <div class="modal-content rs-issued-invoices-modal">
      <div class="modal-header">
        <div>
          <h3 id="titulo-facturas-emitidas-restaurante"><i class="fas fa-file-invoice-dollar"></i> Facturas emitidas</h3>
          <small>Consulte facturas de Restaurante y emita Nota de Crédito únicamente cuando exista autorización SAR válida.</small>
        </div>
        <span class="close" data-close="#modal-facturas-emitidas-restaurante" title="Cerrar">&times;</span>
      </div>
      <div class="modal-body">
        <div class="rs-issued-toolbar">
          <div class="rs-issued-search">
            <i class="fas fa-search"></i>
            <input id="buscar-facturas-emitidas-restaurante" type="search" autocomplete="off" placeholder="Buscar factura, cliente o RTN...">
            <button id="limpiar-facturas-emitidas-restaurante" type="button" aria-label="Limpiar búsqueda" title="Limpiar"><i class="fas fa-times"></i></button>
          </div>
          <button id="actualizar-facturas-emitidas-restaurante" type="button" class="btn btn-primary"><i class="fas fa-rotate"></i> Actualizar</button>
        </div>
        <div class="izzy-listado-estado" data-facturas-estado role="status" hidden></div>
        <div id="listado-facturas-emitidas-restaurante" class="rs-issued-list"></div>
      </div>
      <div class="modal-footer izzy-listado-footer">
        <?php require __DIR__ . '/modals/listadoPaginacion.php'; ?>
        <div class="izzy-listado-acciones">
          <button class="btn btn-danger" data-close="#modal-facturas-emitidas-restaurante" type="button"><i class="fas fa-times"></i> Cerrar</button>
        </div>
      </div>
    </div>
  </div>

  <script>
    window.REST_COCINA_ADMIN_CONTEXT = <?php echo json_encode($restCocinaAdminContext, JSON_UNESCAPED_SLASHES); ?>;
    window.REST_COLABORADOR_ID = <?php echo json_encode((int)($_SESSION['colaborador_id_sd'] ?? 0)); ?>;
    window.REST_EMPRESA = <?= (int)($_SESSION['empresa_id_sd'] ?? 0) ?>;
    window.REST_FECHA_SERVIDOR = <?php echo json_encode(date('Y-m-d')); ?>;
    window.REST_PRODUCTO = <?= json_encode($izzyProducto, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    window.REST_MESAS_CONTRATADAS = <?= empty($izzySinMesas) ? 'true' : 'false' ?>;
    window.REST_CONFIG = <?= json_encode($izzyConfiguracionRestaurante ?? null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    window.REST_DB = <?php echo json_encode($GLOBALS['db'] ?? (defined('DB') ? DB : '')); ?>;
  </script>
  <?php
  $__rest_js_path = dirname(__DIR__, 2) . '/ajax/js/facturasRestaurante.js';
  $__rest_js_ver = is_file($__rest_js_path) ? filemtime($__rest_js_path) : time();
?>
<script defer src="<?= htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') ?>vistas/plantilla/js/restaurante-admin.js?v=<?= filemtime(__DIR__.'/../plantilla/js/restaurante-admin.js') ?>"></script>
<script defer src="<?php echo SERVERURL; ?>ajax/js/facturasRestaurante.js?v=<?php echo $__rest_js_ver; ?>"></script>
<?php require __DIR__.'/modals/pantallaCliente.php'; ?>
<?php
// Nota de Crédito compartida: MISMO modal y MISMA lógica que Facturación normal.
require_once __DIR__ . '/modals/notaCredito-modals.php';
require_once __DIR__ . '/../../ajax/js/notaCredito.php';
?>
