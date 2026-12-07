<?php
$posRecetasPagina = $izzyPanelPos === 'produccion';
$posInventarioPagina = $izzyPanelPos === 'inventario';
$posClientesPagina = $izzyPanelPos === 'clientes';
$restEditarReceta = $posRecetasPagina && in_array('recetas', $capacidadesPos, true);
$restPuedeProducir = $posRecetasPagina && in_array('produccion', $capacidadesPos, true);
if ($posRecetasPagina) $_SESSION['izzy_recetas_csrf'] ??= bin2hex(random_bytes(32));
$puedeEditarCliente = false;
if ($posClientesPagina) {
    $_SESSION['izzy_clientes_pos_csrf'] ??= bin2hex(random_bytes(32));
    $puedeEditarCliente = $modeloPos->puedeGestionarClientesRestaurante((int)($_SESSION['tipo_user_id_sd'] ?? 0));
}
?>
<section class="pos-administracion" data-pos-administracion="<?= $izzyPanelPos ?>" data-base="<?= $serverUrlSafe ?>"
         data-editar-cliente="<?= $puedeEditarCliente ? '1' : '0' ?>"<?= $posClientesPagina ? ' data-clientes-csrf="'.htmlspecialchars($_SESSION['izzy_clientes_pos_csrf'],ENT_QUOTES,'UTF-8').'"' : '' ?>>
  <?php if ($posRecetasPagina): ?>
    <header class="pos-admin-heading">
      <i class="fas fa-industry" aria-hidden="true"></i>
      <div><h1 id="pos-produccion-titulo">Recetas y producción</h1><p>Administra ingredientes, elaboración y productos terminados.</p></div>
    </header>
    <nav class="pos-admin-opciones" aria-label="Secciones de producción">
      <button type="button" class="btn" data-produccion-seccion="recetas" aria-pressed="true"><i class="fas fa-clipboard-list" aria-hidden="true"></i> Recetas <small>Ingredientes y composición</small></button>
      <button type="button" class="btn" data-produccion-seccion="insumos" aria-pressed="false"><i class="fas fa-boxes" aria-hidden="true"></i> Materias primas <small>Existencias y costos</small></button>
      <?php if ($restPuedeProducir): ?><button type="button" class="btn" data-produccion-seccion="ordenes" aria-pressed="false"><i class="fas fa-industry" aria-hidden="true"></i> Órdenes de producción <small>Transformación, rendimientos y mermas</small></button><?php endif; ?>
      <button type="button" class="btn" data-produccion-seccion="terminados" aria-pressed="false"><i class="fas fa-box-open" aria-hidden="true"></i> Productos terminados <small>Disponibilidad para venta</small></button>
    </nav>
    <div class="pos-recetas-distribucion">
      <aside data-recetas-directorio class="pos-gestion-tarjeta">
        <h2><i class="fas fa-search text-primary" aria-hidden="true"></i> Buscar producto</h2>
        <label class="sr-only" for="pos-recetas-buscar">Buscar por nombre, código o categoría</label>
        <input id="pos-recetas-buscar" class="form-control" type="search" placeholder="Nombre, código o categoría">
        <label class="sr-only" for="pos-recetas-filtro">Estado de receta</label><select class="form-control mt-2" id="pos-recetas-filtro"><option value="">Todos</option><option value="si">Con receta</option><option value="no">Sin receta</option></select>
        <div data-recetas-productos class="pos-recetas-productos"></div>
        <div class="pos-gestion-paginacion"><small data-recetas-contador aria-live="polite"></small><div>
          <button type="button" class="btn btn-secondary btn-sm" data-recetas-anterior title="Página anterior" aria-label="Página anterior"><i class="fas fa-angle-left" aria-hidden="true"></i></button>
          <button type="button" class="btn btn-secondary btn-sm" data-recetas-siguiente title="Página siguiente" aria-label="Página siguiente"><i class="fas fa-angle-right" aria-hidden="true"></i></button></div></div>
      </aside>
      <?php require __DIR__.'/modals/restauranteRecetas.php'; ?>
    </div>
    <section id="pos-produccion-listado" hidden aria-live="polite"></section>
  <?php elseif ($posInventarioPagina): ?>
    <header class="pos-admin-heading"><i class="fas fa-warehouse" aria-hidden="true"></i>
      <div><h1 id="titulo-pos-inventario">Inventario / Existencias y lotes</h1><p>Consulta existencias y lotes, registra entradas o transfiere entre almacenes.</p></div>
      <a class="btn btn-primary ml-auto" href="<?= htmlspecialchars($izzyRutaOperativa('inventario'),ENT_QUOTES,'UTF-8') ?>"><i class="fas fa-exchange-alt" aria-hidden="true"></i> Ver movimientos</a>
    </header>
    <?php require __DIR__.'/modals/restauranteInventario.php'; ?>
  <?php else: ?>
    <header class="pos-admin-heading"><i class="fas fa-users" aria-hidden="true"></i>
      <div><h1>Clientes</h1><p>Consulta y administra clientes del punto de venta.</p></div>
      <?php if ($puedeEditarCliente): ?><button type="button" id="pos-cliente-nuevo" class="btn btn-primary ml-auto"><i class="fas fa-user-plus" aria-hidden="true"></i> Nuevo cliente</button><?php endif; ?>
    </header>
    <label for="pos-cliente-buscar">Buscar cliente</label>
    <div class="input-group mb-3">
      <div class="input-group-prepend"><span class="input-group-text"><i class="fas fa-search" aria-hidden="true"></i></span></div>
      <input type="search" id="pos-cliente-buscar" class="form-control" placeholder="Nombre o RTN">
    </div>
    <p id="pos-clientes-estado" role="status"></p>
    <div class="table-responsive"><table class="table pos-admin-tabla">
      <thead><tr><th scope="col">Cliente</th><th scope="col">Identificación</th><th scope="col">Contacto</th><th scope="col">Acciones</th></tr></thead>
      <tbody id="pos-cliente-lista"></tbody>
    </table></div>
    <?php if ($puedeEditarCliente) require __DIR__.'/modals/restauranteCliente.php'; ?>
  <?php endif; ?>
</section>

