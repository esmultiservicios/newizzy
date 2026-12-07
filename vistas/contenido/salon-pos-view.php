<?php require __DIR__.'/modulos/salonCsrf.php'; ?>
<?php $mesas = $izzyPanelPos === 'mesas'; ?>
<section class="pos-administracion salon-pos" data-salon="<?= $izzyPanelPos ?>" data-base="<?= $serverUrlSafe ?>" data-venta="<?= htmlspecialchars($izzyRutaOperativa('facturasRestaurante'), ENT_QUOTES, 'UTF-8') ?>">
  <header class="pos-admin-heading">
    <i class="fas fa-<?= $mesas?'chair':'clipboard-list' ?>"></i>
    <div><h1><?= $mesas?'Mesas':'Comandas' ?></h1><p><?= $mesas?'Organiza el salón, la capacidad y las reservas.':'Consulta los pedidos, su preparación y sus cuentas.' ?></p></div>
    <div class="ml-auto"><button class="btn btn-secondary" data-op="actualizar"><i class="fas fa-sync"></i> Actualizar</button>
    <?php if ($mesas): ?><button class="btn btn-info" data-op="salones"><i class="fas fa-layer-group"></i> Salones</button> <button class="btn btn-primary" data-op="nueva"><i class="fas fa-plus"></i> Nueva mesa</button><?php endif; ?></div>
  </header>
  <div class="salon-kpi"></div>
  <div class="salon-directorio">
    <div class="salon-filtros">
      <label>Buscar<input class="form-control" type="search" name="buscar" placeholder="<?= $mesas?'Mesa, salón o reserva':'Número, cliente o responsable' ?>"></label>
      <label>Estado<select class="form-control" name="estado"><option value="">Todos</option></select></label>
      <label><?= $mesas?'Salón':'Estación' ?><select class="form-control" name="zona"><option value="">Todas las áreas</option></select></label>
      <?php if (!$mesas): ?><label>Desde<input class="form-control" type="date" name="desde"></label><label>Hasta<input class="form-control" type="date" name="hasta"></label><?php endif; ?>
      <div class="btn-group"><button class="btn btn-secondary" data-op="detalle"><i class="fas fa-list"></i> Detalle</button><button class="btn btn-secondary" data-op="miniatura"><i class="fas fa-th"></i> Miniatura</button></div>
    </div>
    <p role="status"></p><div data-lista></div>
    <div class="pos-gestion-paginacion"><label>Mostrar <select data-no-empty-option="1" name="tamano"><option>12</option><option>24</option><option>48</option><option value="0">Todos</option></select></label>
      <button class="btn btn-secondary" data-op="anterior"><i class="fas fa-chevron-left"></i> Anterior</button><span data-pagina></span>
      <button class="btn btn-secondary" data-op="siguiente">Siguiente <i class="fas fa-chevron-right"></i></button>
    </div>
  </div>
  <div id="salon-dialogo" class="modal" tabindex="-1" data-backdrop="static" aria-labelledby="salon-titulo">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
      <form class="modal-content">
        <div class="modal-header"><div><h2 id="salon-titulo"></h2><small><?= $mesas?'Administración del salón':'Detalle del pedido' ?></small></div>
          <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar" title="Cerrar">×</button></div>
        <div class="modal-body"></div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times"></i> Cerrar</button>
          <button type="button" class="btn btn-info" data-op="imprimir"><i class="fas fa-print"></i> Imprimir pedido</button>
          <button class="btn btn-success" type="submit"><i class="fas fa-save"></i> Guardar</button></div>
      </form>
    </div>
  </div>
</section>
