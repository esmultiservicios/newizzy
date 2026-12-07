  <!-- MODAL: NUEVO/EDITAR CLIENTE -->
  <div id="modal-nuevo-cliente" class="modal <?= !empty($posClientesPagina) ? 'izzy-pos-dialog' : 'rs-modal' ?>" <?= !empty($posClientesPagina) ? 'tabindex="-1" data-izzy-modal-portal' : '' ?> data-backdrop="static" role="dialog" aria-modal="true" aria-labelledby="titulo-modal-cliente">
    <?php if (!empty($posClientesPagina)): ?><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><?php endif; ?>
    <div class="modal-content">
      <div class="modal-header">
        <div><h3 id="titulo-modal-cliente" class="modal-title h5"><i class="fas fa-user-edit" aria-hidden="true"></i> <span>Nuevo cliente</span></h3>
        <p class="mb-0">Registra los datos de contacto y facturación.</p></div>
        <button type="button" class="close" <?= !empty($posClientesPagina) ? 'data-dismiss="modal"' : 'data-close="#modal-nuevo-cliente"' ?> aria-label="Cerrar" title="Cerrar"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">
        <form id="form-nuevo-cliente" autocomplete="off"<?= empty($posClientesPagina) ? ' novalidate onsubmit="return false;"' : '' ?>>
          <input type="hidden" id="cli-id">
          <div class="form-group">
            <label class="required" for="cli-nombre"><i class="fas fa-quote-left" aria-hidden="true"></i> Nombre / Razón social</label>
            <input class="form-control" type="text" id="cli-nombre" required>
          </div>
          <div class="form-group">
            <label for="cli-rtn"><i class="fas fa-id-card"></i> Identificación / RTN</label>
            <input type="text" class="form-control" id="cli-rtn" placeholder="Opcional">
          </div>
          <div class="form-group">
            <label for="cli-localidad"><i class="fas fa-map-marker-alt"></i> Localidad</label>
            <input type="text" class="form-control" id="cli-localidad" placeholder="Barrio/Colonia">
          </div>
          <div class="form-group">
            <label for="cli-telefono"><i class="fas fa-phone"></i> Teléfono</label>
            <input type="text" class="form-control" id="cli-telefono" placeholder="+504 ...">
          </div>
          <div class="form-group">
            <label for="cli-correo"><i class="fas fa-envelope"></i> Correo</label>
            <input type="email" class="form-control" id="cli-correo" placeholder="cliente@correo.com">
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" <?= !empty($posClientesPagina) ? 'data-dismiss="modal"' : 'data-close="#modal-nuevo-cliente"' ?> type="button">
          <i class="fas fa-times"></i> Cerrar
        </button>
        <button class="btn btn-success" type="submit" form="form-nuevo-cliente">
          <i class="fas fa-save"></i> Guardar
        </button>
      </div>
    </div>
    <?php if (!empty($posClientesPagina)): ?></div><?php endif; ?>
  </div>

