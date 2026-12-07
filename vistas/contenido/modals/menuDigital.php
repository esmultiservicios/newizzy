<?php
$izzyMenuQrAdmin = ($izzyMenuQrModelo->puedeAbrirModuloPos('posConfiguracion')
    && $izzyMenuQrModelo->puedeGestionarRestaurante('configuracion'));
if (!$izzyMenuQrAdmin && empty($izzyMenuQrRecepcion)) return;
$_SESSION['izzy_menu_qr_csrf'] ??= bin2hex(random_bytes(32));
?>
<div class="modal izzy-pos-dialog" id="izzy-menu-digital" data-izzy-modal-portal data-backdrop="static"
     tabindex="-1" aria-labelledby="izzy-menu-digital-titulo"
     data-url="<?= htmlspecialchars(SERVERURL.'core/menuDigitalAjax.php',ENT_QUOTES,'UTF-8') ?>"
     data-csrf="<?= htmlspecialchars($_SESSION['izzy_menu_qr_csrf'],ENT_QUOTES,'UTF-8') ?>">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <header class="modal-header">
                <div><h2 class="h5 mb-1" id="izzy-menu-digital-titulo"><i class="fas fa-qrcode" aria-hidden="true"></i> <span data-menu-titulo>Menú digital QR</span></h2>
                <p class="mb-0" data-menu-subtitulo></p></div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar" title="Cerrar"><span aria-hidden="true">&times;</span></button>
            </header>
            <div class="modal-body">
                <div data-menu-estado-config><div class="izzy-listado-estado" role="status" data-menu-estado hidden></div></div>
                <?php if ($izzyMenuQrAdmin): ?>
                <section data-menu-config hidden>
                    <div class="rs-qr-modalidades" role="group" aria-label="Modalidad">
                        <button type="button" data-menu-tipo="general" aria-pressed="true"><i class="fas fa-keyboard" aria-hidden="true"></i><strong>QR general</strong><small>El cliente selecciona el número de mesa.</small></button>
                        <button type="button" data-menu-tipo="individual" aria-pressed="false"><i class="fas fa-qrcode" aria-hidden="true"></i><strong>QR por mesa</strong><small>Identifica automáticamente la mesa.</small></button>
                    </div>
                    <div data-menu-seleccion hidden>
                        <label for="izzy-menu-mesa">Mesa</label>
                        <select id="izzy-menu-mesa" class="form-control mb-3 izzy-select2" data-placeholder="Seleccione una mesa"><option value="">Seleccione una mesa</option></select>
                    </div>
                    <figure class="text-center mt-3 mb-0" data-menu-vista-previa hidden>
                        <img data-menu-imagen alt="Código QR del menú digital" width="184" height="184">
                        <figcaption><a data-menu-enlace target="_blank" rel="noopener noreferrer"><i class="fas fa-external-link-alt" aria-hidden="true"></i> Abrir menú digital</a></figcaption>
                    </figure>
                </section>
                <?php endif; ?>
                <section data-menu-pedidos hidden aria-label="Pedidos del menú digital">
                    <div class="izzy-form-filtros mb-3">
                        <div class="form-row">
                            <div class="col-sm-8">
                                <label for="izzy-menu-buscar">Buscar pedido</label>
                                <div class="input-group">
                                    <div class="input-group-prepend"><span class="input-group-text"><i class="fas fa-search" aria-hidden="true"></i></span></div>
                                    <input class="form-control" type="search" id="izzy-menu-buscar" data-menu-buscar placeholder="Pedido, mesa o producto">
                                </div>
                            </div>
                            <div class="col-sm-4">
                                <label for="izzy-menu-filtro">Estado</label>
                                <select class="form-control izzy-select2" id="izzy-menu-filtro" data-menu-filtro data-no-empty-option="1">
                                    <option value="todos">Todos los estados</option>
                                    <option value="pendiente">Pendiente</option>
                                    <option value="recibido">Recibido</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div data-menu-estado-pedidos></div>
                    <div class="table-responsive" data-menu-tabla hidden>
                        <table class="table table-hover pos-admin-tabla">
                            <thead><tr><th scope="col">Pedido</th><th scope="col">Mesa</th><th scope="col">Productos</th>
                                <th scope="col" class="text-right">Importe de productos</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead>
                            <tbody data-menu-filas></tbody>
                        </table>
                    </div>
                </section>
            </div>
        <footer class="modal-footer izzy-listado-footer">
            <?php require __DIR__ . '/listadoPaginacion.php'; ?>
            <div class="izzy-listado-acciones">
                <button type="button" class="btn btn-danger" data-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i> Cerrar</button>
                <button type="button" class="btn btn-primary" data-menu-actualizar hidden><i class="fas fa-sync" aria-hidden="true"></i> Actualizar</button>
                <button type="button" class="btn btn-info" data-menu-imprimir hidden><i class="fas fa-print" aria-hidden="true"></i> Imprimir</button>
                <a class="btn btn-success" data-menu-descargar download="menu-digital-qr.svg" hidden><i class="fas fa-download" aria-hidden="true"></i> Descargar</a>
                <button type="button" class="btn btn-success" data-menu-cambiar hidden></button>
            </div>
        </footer>
        </div>
    </div>
</div>
