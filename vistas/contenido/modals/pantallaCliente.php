<?php
$_SESSION['izzy_pantalla_cliente_csrf'] ??= bin2hex(random_bytes(32));
$izzyPantallaBase = htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8');
$izzyPantallaAmbito = hash('sha256', implode(':', [
    (string)($_SESSION['db_cliente'] ?? DB_MAIN),
    (int)($_SESSION['empresa_id_sd'] ?? 0),
    (int)($_SESSION['user_sd'] ?? 0)
]));
?>
<div class="modal izzy-pos-dialog" id="izzy-pantalla-cliente" data-izzy-modal-portal tabindex="-1" data-backdrop="static" aria-labelledby="izzy-pantalla-titulo">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content account-card"
         data-base="<?= $izzyPantallaBase ?>"
         data-ambito="<?= $izzyPantallaAmbito ?>"
         data-csrf="<?= htmlspecialchars($_SESSION['izzy_pantalla_cliente_csrf'], ENT_QUOTES, 'UTF-8') ?>">
      <div class="modal-header account-section-heading">
        <div class="d-flex align-items-start">
          <i class="fas fa-display text-info mr-2 mt-1" aria-hidden="true"></i>
          <div><h3 class="modal-title h5" id="izzy-pantalla-titulo">Pantalla de cliente</h3><p class="mb-0">Administra las pantallas vinculadas a esta caja.</p></div>
        </div>
        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar" title="Cerrar"><i class="fas fa-times" aria-hidden="true"></i></button>
      </div>
      <div class="modal-body">
        <p class="account-context" data-pantalla-estado role="status">Consultando conexiones de esta caja…</p>
        <section data-pantalla-lista hidden aria-labelledby="izzy-pantalla-dispositivos">
          <h4 id="izzy-pantalla-dispositivos"><i class="fas fa-display text-success" aria-hidden="true"></i> Pantallas vinculadas</h4>
          <ul data-pantalla-dispositivos></ul>
        </section>
        <form id="izzy-pantalla-vincular">
          <h4><i class="fas fa-link text-info" aria-hidden="true"></i> <span data-pantalla-titulo>Vincular dispositivo</span></h4>
          <p data-pantalla-instrucciones>Abre la <a href="<?= $izzyPantallaBase ?>pantalla-cliente/" target="_blank" rel="noopener noreferrer">página del visor</a> en el otro dispositivo y escribe el código que aparece allí.</p>
          <div class="form-row">
            <div class="form-group col-sm-7">
              <label class="required" for="izzy-pantalla-nombre">Nombre de la pantalla</label>
              <input id="izzy-pantalla-nombre" class="form-control" maxlength="100" required>
            </div>
            <div class="form-group col-sm-5" data-pantalla-campo-codigo>
              <label class="required" for="izzy-pantalla-codigo">Código temporal</label>
              <input id="izzy-pantalla-codigo" class="form-control" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="off" required>
            </div>
          </div>
        </form>
        <div class="pantalla-conexion-opciones">
          <button type="button" class="btn pantalla-conexion-opcion" data-pantalla-monitor disabled>
            <i class="fas fa-display" aria-hidden="true"></i><span><strong>Segundo monitor</strong><small>Abre el visor en otra ventana de esta computadora.</small></span><i class="fas fa-external-link-alt" aria-hidden="true"></i>
          </button>
        </div>
        <p class="pantalla-conexion-privacidad"><i class="fas fa-shield-alt" aria-hidden="true"></i> El visor muestra solo productos, cantidades e importes de la venta.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i> Cerrar</button>
        <button type="submit" form="izzy-pantalla-vincular" class="btn btn-primary" data-pantalla-vincular disabled><i class="fas fa-link" aria-hidden="true"></i><span>Vincular</span></button>
      </div>
    </div>
  </div>
</div>
<?php if (empty($izzyPantallaDinamica)): ?><script defer src="<?= $izzyPantallaBase ?>vistas/plantilla/js/pantalla-cliente-emisor.js?v=<?= filemtime(__DIR__.'/../../plantilla/js/pantalla-cliente-emisor.js') ?>"></script><?php endif; ?>
