  <div id="modal-inventario-restaurante" data-pagina="<?= !empty($posInventarioPagina) ? '1' : '0' ?>" <?= !empty($posInventarioPagina) ? 'class="pos-inventario-panel" aria-labelledby="titulo-pos-inventario"' : 'class="modal rs-modal modal--xl" role="dialog" aria-modal="true" aria-labelledby="titulo-modal-inventario-restaurante"' ?>>
    <div class="<?= empty($posInventarioPagina) ? 'modal-content inventory-modal-content' : 'pos-inventario-contenido' ?>">
      <?php if (empty($posInventarioPagina)): ?><div class="modal-header">
        <h3 id="titulo-modal-inventario-restaurante"><i class="fas fa-boxes-stacked"></i> Inventario</h3>
        <?php if (empty($posInventarioPagina)): ?><span class="close" data-close="#modal-inventario-restaurante">&times;</span><?php endif; ?>
      </div><?php endif; ?>
      <div class="<?= empty($posInventarioPagina) ? 'modal-body inventory-modal-body' : 'pos-inventario-cuerpo' ?>">
        <?php if (!empty($posInventarioPagina)): ?><div class="pos-gestion-indicadores" data-inventario-indicadores aria-live="polite"></div><?php endif; ?>
        <div class="inventory-toolbar">
          <?php if (empty($posInventarioPagina)): ?><div>
            <strong>Inventario del restaurante</strong>
            <small>Existencias, entradas, transferencias y lotes desde un solo lugar.</small>
          </div><?php endif; ?>
          <button type="button" class="btn btn-secondary btn-sm" id="btn-inv-refrescar"><i class="fas fa-rotate"></i> Actualizar</button>
        </div>
        <div class="inventory-tabs" role="tablist">
          <button type="button" class="inventory-tab active" data-inv-tab="existencias"><i class="fas fa-chart-column"></i> Existencias</button>
          <button type="button" class="inventory-tab" data-inv-tab="entrada"><i class="fas fa-arrow-down"></i> Entrada</button>
          <button type="button" class="inventory-tab" data-inv-tab="transferencia"><i class="fas fa-right-left"></i> Transferir</button>
          <button type="button" class="inventory-tab" data-inv-tab="lotes"><i class="fas fa-calendar-days"></i> Lotes</button>
          <?php if (!empty($posInventarioPagina)): ?>
          <button type="button" class="inventory-tab" data-inv-tab="importar"><i class="fas fa-file-import"></i> Importar lotes</button>
          <?php endif; ?>
        </div>
        <?php if (!empty($posInventarioPagina)): $_SESSION['izzy_lotes_csrf'] ??= bin2hex(random_bytes(32)); ?>
        <section class="inventory-pane" data-inv-pane="importar">
          <h2>Importar entradas por lote</h2>
          <p>Use un CSV UTF-8 de hasta 500 filas. La primera fila debe ser <code>codigo,lote,cantidad,vencimiento</code>.</p>
          <p>Indique el código de barras, un lote nuevo y la cantidad con punto decimal. El vencimiento admite AAAA-MM-DD o un campo vacío. Si falla una fila se revierte el archivo completo.</p>
          <label for="inv-importar-almacen">Almacén de destino</label><select class="form-control" id="inv-importar-almacen"></select>
          <label for="inv-csv">Archivo CSV</label><input class="form-control" type="file" accept=".csv,text/csv" id="inv-csv">
          <button class="btn btn-primary mt-3" id="inv-importar" type="button" data-csrf="<?= $_SESSION['izzy_lotes_csrf'] ?>"><i class="fas fa-file-import"></i> Registrar lotes</button>
        </section>
        <?php endif; ?>

        <section class="inventory-pane active" data-inv-pane="existencias">
          <?php if (!empty($posInventarioPagina)): ?><div class="inv-alertas" data-inv-alertas></div><?php endif; ?>
          <div class="inventory-filter-row">
            <div class="input-group"><div class="input-group-prepend"><span class="input-group-text"><i class="fas fa-search" aria-hidden="true"></i></span></div><input type="search" id="inv-buscar" class="form-control" placeholder="Buscar producto, código o categoría" aria-label="Buscar producto, código o categoría"></div>
            <?php if (!empty($posInventarioPagina)): ?><select id="inv-categoria" class="form-control" aria-label="Categoría"></select>
            <select class="form-control" id="inv-vencimiento" aria-label="Vencimiento de lotes" data-no-empty-option="1"><option value="">Todos los vencimientos</option><option value="por_vencer">Próximos 7 días</option><option value="vencidos">Vencidos</option></select>
            <label class="inv-bajo"><input type="checkbox" id="inv-bajo"> Solo stock bajo</label><?php endif; ?>
            <select aria-label="Almacén" id="inv-filtro-almacen" class="form-control"><option value="0">Todos los almacenes</option></select>
          </div>
          <?php if (!empty($posInventarioPagina)): ?><div class="pos-gestion-paginacion mb-2">
              <div class="btn-group" role="group" aria-label="Vista de existencias">
                <button type="button" class="btn btn-secondary btn-sm" data-inv-vista="detalle" aria-pressed="true"><i class="fas fa-list" aria-hidden="true"></i> Detalle</button>
                <button type="button" class="btn btn-secondary btn-sm" data-inv-vista="miniatura" aria-pressed="false"><i class="fas fa-th-large" aria-hidden="true"></i> Miniatura</button>
              </div>
              <button type="button" id="inv-exportar-existencias" class="btn btn-secondary btn-sm"><i class="fas fa-file-csv" aria-hidden="true"></i> Exportar existencias</button>
          </div><?php endif; ?>
          <div id="inv-resumen" class="inventory-summary-grid" aria-live="polite"></div>
          <?php if (!empty($posInventarioPagina)): ?><footer class="pos-gestion-paginacion">
              <small id="inv-registros" aria-live="polite"></small><div>
                <button type="button" class="btn btn-secondary btn-sm" id="inv-pagina-anterior" title="Página anterior" aria-label="Página anterior"><i class="fas fa-angle-left" aria-hidden="true"></i></button>
                <button type="button" class="btn btn-secondary btn-sm" id="inv-pagina-siguiente" title="Página siguiente" aria-label="Página siguiente"><i class="fas fa-angle-right" aria-hidden="true"></i></button></div>
              <label class="sr-only" for="inv-por-pagina">Registros por página</label><select id="inv-por-pagina" data-no-empty-option="1" class="form-control form-control-sm"><option value="10">Mostrar 10</option><option value="25">Mostrar 25</option><option value="0">Todos</option></select>
          </footer><section data-valoracion></section><?php endif; ?>
        </section>

        <section class="inventory-pane" data-inv-pane="entrada">
          <div class="inventory-form-card">
            <h4><i class="fas fa-box-open"></i> Registrar entrada</h4>
            <div class="form-row">
              <div class="form-group col-md-6"><label>Producto</label><select id="inv-entrada-producto" class="form-control"></select></div>
              <?php if (!empty($posInventarioPagina)): ?><div class="form-group col-md-6"><label for="inv-entrada-lote">Número de lote</label><input id="inv-entrada-lote" class="form-control" maxlength="50"></div><?php endif; ?>
              <div class="form-group col-md-6"><label>Almacén</label><select id="inv-entrada-almacen" class="form-control"></select></div>
            </div>
            <div class="form-row">
              <div class="form-group col-md-6"><label>Cantidad</label><input type="number" id="inv-entrada-cantidad" class="form-control" min="0.000001" step="0.000001"></div>
              <div class="form-group col-md-6">
                <label>Fecha de vencimiento (opcional)</label>
                <input type="date" id="inv-entrada-vencimiento" class="form-control">
                <small class="inventory-field-help"><i class="fas fa-barcode"></i> Si usa vencimiento, el número de lote se genera automáticamente.</small>
              </div>
            </div>
            <div class="form-group"><label>Comentario</label><input type="text" id="inv-entrada-comentario" class="form-control" maxlength="254" value="Entrada de inventario desde Restaurante"></div>
            <div id="inv-entrada-policy" class="inventory-policy-note"></div>
            <div class="inventory-form-actions"><button type="button" class="btn btn-success" id="btn-inv-registrar-entrada"><i class="fas fa-save"></i> Registrar entrada</button></div>
          </div>
        </section>

        <section class="inventory-pane" data-inv-pane="transferencia">
          <div class="inventory-form-card">
            <h4><i class="fas fa-right-left"></i> Transferir entre almacenes</h4>
            <div class="form-row">
              <div class="form-group col-md-6"><label>Producto</label><select id="inv-transfer-producto" class="form-control"></select></div>
              <div class="form-group col-md-3"><label>Origen</label><select id="inv-transfer-origen" class="form-control"></select></div>
              <div class="form-group col-md-3"><label>Destino</label><select id="inv-transfer-destino" class="form-control"></select></div>
            </div>
            <div class="form-row">
              <div class="form-group col-md-4"><label>Cantidad</label><input type="number" id="inv-transfer-cantidad" class="form-control" min="0.000001" step="0.000001"></div>
              <div class="form-group col-md-8"><label>Comentario</label><input type="text" id="inv-transfer-comentario" class="form-control" maxlength="254" value="Transferencia desde Restaurante"></div>
            </div>
            <label class="inventory-check"><input type="checkbox" id="inv-transfer-default"> Usar el almacén destino como predeterminado para futuras ventas de este producto</label>
            <div id="inv-transfer-policy" class="inventory-policy-note"></div>
            <div class="inventory-form-actions"><button type="button" class="btn btn-primary" id="btn-inv-transferir"><i class="fas fa-right-left"></i> Transferir inventario</button></div>
          </div>
        </section>

        <section class="inventory-pane" data-inv-pane="lotes">
          <div class="inventory-filter-row">
            <select id="inv-lotes-producto" class="form-control"></select>
            <select id="inv-lotes-almacen" class="form-control"><option value="0">Todos los almacenes</option></select>
            <?php if (!empty($posInventarioPagina)): ?><label class="sr-only" for="inv-lotes-estado">Estado del lote</label><select id="inv-lotes-estado" class="form-control"><option value="">Todos los lotes</option><option value="vigente">Vigentes</option><option value="porvencer">Por vencer en siete días</option><option value="vencido">Vencidos</option></select><?php endif; ?>
          </div>
          <div id="inv-lotes-list" class="inventory-lots-list"></div>
          <?php if (!empty($posInventarioPagina)): ?><button type="button" id="inv-exportar-lotes" class="btn btn-secondary btn-sm mt-2"><i class="fas fa-file-csv" aria-hidden="true"></i> Exportar lotes</button><?php endif; ?>
        </section>
      </div>
      <?php if (empty($posInventarioPagina)): ?><div class="modal-footer">
        <button class="btn btn-danger" data-close="#modal-inventario-restaurante" type="button"><i class="fas fa-times"></i> Cerrar</button>
      </div><?php endif; ?>
    </div>
  </div>

