<?php if ($restEditarReceta || $restPuedeProducir): ?>
<?php $etiquetaRecetas = !empty($posRecetasPagina) ? 'section' : 'dialog'; ?>
<<?= $etiquetaRecetas ?> class="<?= !empty($posRecetasPagina) ? 'pos-recetas-editor' : 'rs-receta-dialog' ?>" id="rs-recetas" aria-labelledby="<?= !empty($posRecetasPagina) ? 'pos-produccion-titulo' : 'rs-recetas-titulo' ?>"
        data-pagina="<?= !empty($posRecetasPagina) ? '1' : '0' ?>"
        data-csrf="<?= htmlspecialchars($_SESSION['izzy_recetas_csrf'], ENT_QUOTES, 'UTF-8') ?>"
        data-editar="<?= $restEditarReceta ? '1' : '0' ?>" data-producir="<?= $restPuedeProducir ? '1' : '0' ?>">
  <form id="rs-receta-form">
    <?php if (empty($posRecetasPagina)): ?><header class="rs-receta-cabecera">
      <i class="fas fa-clipboard-list" aria-hidden="true"></i>
      <div><h3 id="rs-recetas-titulo">Recetas y producción</h3><p>Configura ingredientes y registra productos terminados.</p></div>
      <button type="button" class="btn btn-secondary" data-receta-cerrar aria-label="Cerrar" title="Cerrar"><i class="fas fa-times" aria-hidden="true"></i></button>
    </header><?php endif; ?>
    <div class="rs-receta-contenido">
      <?php if (!empty($posRecetasPagina)): ?><header data-recetas-ficha class="pos-recetas-ficha" aria-live="polite"></header><?php endif; ?>
      <label for="rs-receta-producto" class="required">Producto</label>
      <select id="rs-receta-producto" class="form-control izzy-select2" required></select>
      <p class="rs-receta-estado" id="rs-receta-estado" role="status" aria-live="polite"></p>
      <fieldset data-receta-editar hidden>
        <legend>Composición</legend>
        <div class="rs-receta-campos">
          <label>Uso de la receta <select id="rs-receta-modo" class="form-control" data-no-empty-option="1"><option value="preparacion">Preparar por pedido</option><option value="produccion">Producir para inventario</option></select></label>
          <label id="rs-receta-armado-opcion" hidden><input type="checkbox" id="rs-receta-armar-venta"> Armar al emitir la venta</label>
          <label>Unidades que rinde <input id="rs-receta-rendimiento" class="form-control" type="number" min="0.000001" step="0.000001" value="1"></label>
        </div>
        <div id="rs-receta-insumos"></div>
        <button type="button" class="btn btn-info" data-receta-agregar><i class="fas fa-plus" aria-hidden="true"></i> Agregar ingrediente</button>
        <?php if (!empty($posRecetasPagina)): ?>
        <details class="mt-3" data-receta-duplicar><summary><i class="fas fa-copy text-primary" aria-hidden="true"></i> Duplicar composición</summary>
          <label for="rs-receta-destino" class="mt-2">Producto sin receta</label>
          <div class="input-group"><select id="rs-receta-destino" class="form-control izzy-select2"></select><div class="input-group-append"><button class="btn btn-info" type="button" data-receta-copiar><i class="fas fa-copy" aria-hidden="true"></i> Duplicar</button></div></div>
        </details><?php endif; ?>
      </fieldset>
      <fieldset data-receta-produccion hidden>
        <legend><?= empty($posRecetasPagina) ? 'Registrar producción' : 'Órdenes de producción' ?></legend>
        <?php if (!empty($posRecetasPagina)): ?>
        <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#rs-produccion-dialogo"><i class="fas fa-plus" aria-hidden="true"></i> Registrar orden</button>
        <div class="modal izzy-pos-dialog" id="rs-produccion-dialogo" tabindex="-1" data-backdrop="static" aria-labelledby="rs-produccion-titulo">
          <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content account-card">
            <div class="modal-header account-section-heading">
              <div><h3 class="modal-title h5" id="rs-produccion-titulo"><i class="fas fa-industry text-info" aria-hidden="true"></i> Registrar orden de producción</h3><p class="mb-0">Indica el almacén, el rendimiento real y el lote obtenido.</p></div>
              <button type="button" class="close" aria-label="Cerrar" title="Cerrar" data-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i></button>
            </div>
            <div class="modal-body">
        <?php endif; ?>
        <div class="rs-receta-campos">
          <label>Almacén <select id="rs-produccion-almacen" class="form-control"></select></label>
          <label>Tandas de la receta <input id="rs-produccion-tandas" class="form-control" type="number" min="0.000001" step="0.000001" value="1"></label>
          <label>Cantidad obtenida <input id="rs-produccion-cantidad" class="form-control" type="number" min="0.000001" step="0.000001"></label>
          <label>Lote del producto terminado <input id="rs-produccion-lote" class="form-control" maxlength="50"></label>
          <label>Peso inicial (kg) <input id="rs-produccion-peso-inicial" class="form-control" type="number" min="0.000001" step="0.000001"></label>
          <label>Peso final (kg) <input id="rs-produccion-peso-final" class="form-control" type="number" min="0.000001" step="0.000001"></label>
        </div>
        <?php if (!empty($posRecetasPagina)): ?>
            <p class="rs-receta-estado mt-2" data-produccion-estado role="status"></p></div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i> Cancelar</button>
        <?php endif; ?>
        <button type="button" class="btn btn-success" data-receta-producir><i class="fas fa-industry" aria-hidden="true"></i> Registrar producción</button>
        <?php if (!empty($posRecetasPagina)): ?></div></div></div></div><?php endif; ?>
        <details class="mt-2" id="rs-historial-produccion">
          <summary><i class="fas fa-boxes text-info mr-1" aria-hidden="true"></i> Lotes producidos</summary>
          <ul class="list-group mt-2" aria-live="polite"></ul>
        </details>
      </fieldset>
    </div>
    <footer class="rs-receta-pie">
      <?php if (empty($posRecetasPagina)): ?><button type="button" class="btn btn-secondary" data-receta-cerrar><i class="fas fa-times" aria-hidden="true"></i> Cerrar</button><?php endif; ?>
      <button type="button" class="btn btn-danger" data-receta-retirar hidden><i class="fas fa-archive" aria-hidden="true"></i> Retirar receta</button>
      <button type="submit" class="btn btn-primary" data-receta-guardar hidden><i class="fas fa-save" aria-hidden="true"></i> Guardar receta</button>
    </footer>
  </form>
</<?= $etiquetaRecetas ?>>
<?php endif; ?>

