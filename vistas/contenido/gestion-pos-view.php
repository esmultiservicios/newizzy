<?php
$ent = static fn($v) => htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
[$tituloGestion,$subtituloGestion,$iconoGestion] = match ($izzyPanelPos) {
    'combos'=>['Productos / Combos','Gestiona paquetes y componentes del catálogo.','layer-group'],
    'promociones'=>['Promociones','Administra descuentos, asignaciones y vigencias.','tags'],
    'configuracion'=>['Configuración del módulo','Ajusta la operación de IZZY POS y consulta sus configuraciones institucionales.','sliders-h']
};
$izzyMenuQrModelo = $izzyPanelPos === 'configuracion' ? new mainModel() : null;
$izzyMenuQrRecepcion = false;
$mostrarMenuQr = $izzyMenuQrModelo && empty($izzySinMesas) && $izzyMenuQrModelo->puedeGestionarRestaurante('configuracion');
if ($izzyPanelPos === 'promociones') $_SESSION['izzy_promociones_csrf'] ??= bin2hex(random_bytes(32));
?>
<section class="pos-administracion pos-gestion" data-pos-gestion="<?= $izzyPanelPos ?>" data-base="<?= $serverUrlSafe ?>" data-csrf="<?= $ent($_SESSION['izzy_promociones_csrf'] ?? '') ?>">
    <header class="pos-admin-heading">
        <i class="fas fa-<?= $iconoGestion ?>" aria-hidden="true"></i><div><h1><?= $tituloGestion ?></h1><p><?= $subtituloGestion ?></p></div>
        <?php if ($mostrarMenuQr): ?>
        <button type="button" class="btn btn-primary ml-auto" data-izzy-menu-qr="configuracion"><i class="fas fa-qrcode" aria-hidden="true"></i> Menú digital QR</button>
        <?php endif; ?>
        <?php if ($izzyPanelPos !== 'configuracion'): ?><div class="pos-gestion-acciones ml-auto">
            <label for="pos-gestion-periodo" class="sr-only">Período de desempeño</label><select data-no-empty-option="1" id="pos-gestion-periodo" class="form-control"><option value="7">Últimos 7 días</option><option value="14">Últimos 14 días</option><option value="30">Últimos 30 días</option></select>
            <button type="button" class="btn btn-secondary" data-gestion-exportar><i class="fas fa-file-csv" aria-hidden="true"></i> Exportar</button>
            <?php if ($izzyPanelPos==='combos'): ?>
            <input hidden type="file" accept=".json,application/json" data-combo-archivo>
            <button type="button" class="btn btn-info" data-combo-importar><i class="fas fa-file-import"></i> Importar combo</button>
            <?php endif; ?>
            <button type="button" class="btn btn-primary" data-gestion-nuevo disabled><i class="fas fa-plus" aria-hidden="true"></i> <?= $izzyPanelPos === 'combos' ? 'Nuevo combo' : 'Nueva promoción' ?></button>
        </div><?php endif; ?>
    </header>
    <p role="status" data-gestion-estado></p>
    <?php if ($izzyPanelPos === 'configuracion'): ?>
        <form data-gestion-form>
            <div class="pos-gestion-config">
                <?php
                $opciones = [
                    'General y modalidad'=>['store',['usar_mesas'=>'Habilitar mesas','permitir_facturas_credito'=>'Permitir facturas al crédito']],
                    'Cocina y barra'=>['utensils',['usar_comandas'=>'Enviar comandas a preparación','etiqueta_cocina'=>'Nombre de Cocina','etiqueta_barra'=>'Nombre de Barra','flujo_cocina'=>['Flujo de preparación',['pasos'=>'Por etapas','directo'=>'Despacho directo']]]],
                    'Impresión y reportes'=>['print',['destino_comanda'=>['Destino de comanda',['pantalla'=>'Pantalla','ticket'=>'Impresión','ambos'=>'Pantalla e impresión']],'momento_ticket'=>['Imprimir ticket al',['enviar'=>'Enviar','cobrar'=>'Cobrar']]]],
                    'Usuarios, roles y permisos'=>['user-shield',['solicitar_clave_gestion'=>'Solicitar credenciales para operaciones de gestión']]
                ];
                foreach ($opciones as $grupo=>[$icono,$campos]): ?>
                    <section class="pos-gestion-tarjeta"><h2><i class="fas fa-<?= $icono ?> text-primary" aria-hidden="true"></i> <?= $grupo ?></h2>
                        <?php foreach ($campos as $id=>$campo): ?>
                            <?php if (is_array($campo)): ?>
                                <label for="pos-config-<?= $id ?>"><?= $campo[0] ?></label><select id="pos-config-<?= $id ?>" name="<?= $id ?>" class="form-control"><?php foreach($campo[1] as $valor=>$etiqueta): ?><option value="<?= $valor ?>"><?= $etiqueta ?></option><?php endforeach; ?></select>
                            <?php elseif (str_starts_with($id,'etiqueta_')): ?>
                                <label for="pos-config-<?= $id ?>"><?= $campo ?></label><input id="pos-config-<?= $id ?>" name="<?= $id ?>" class="form-control" maxlength="30" required>
                            <?php else: ?>
                                <div class="custom-control custom-switch"><input class="custom-control-input" type="checkbox" name="<?= $id ?>" id="pos-config-<?= $id ?>"><label class="custom-control-label" for="pos-config-<?= $id ?>"><?= $campo ?></label></div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </section>
                <?php endforeach; ?>
                <section class="pos-gestion-tarjeta"><h2><i class="fas fa-file-invoice text-primary" aria-hidden="true"></i> Facturación, CAI e impuestos</h2>
                    <?php foreach (['secuencia'=>['Secuencia y CAI','file-invoice'],'confImpuestos'=>['Impuestos','percentage'],'confTipoPago'=>['Métodos de pago','credit-card'],'confImpresora'=>['Impresoras','print'],'users'=>['Usuarios y permisos','users']] as $ruta=>[$label,$icono]): ?>
                        <?php if ($vt->getVistasControlador($ruta) === './vistas/contenido/'.$ruta.'-view.php' && IzzyProductoEmpresa::permiteRutaPos($modeloPos->connection(),$ruta,['capacidades'=>$capacidadesPos])): ?>
                            <a class="pos-gestion-acceso" href="<?= $ent($izzyRutaOperativa($ruta)) ?>"><i class="fas fa-<?= $icono ?> text-info" aria-hidden="true"></i> <?= $label ?></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </section>
                <section class="pos-gestion-tarjeta"><h2><i class="fas fa-desktop text-info" aria-hidden="true"></i> Pantalla de cliente</h2>
                    <button type="button" class="btn btn-info" data-toggle="modal" data-target="#izzy-pantalla-cliente"><i class="fas fa-link" aria-hidden="true"></i> Administrar pantallas</button>
                    <?php if (in_array('inventario',$capacidadesPos,true)): ?><a class="pos-gestion-acceso" href="<?= $ent($izzyRutaOperativa('posInventario')) ?>"><i class="fas fa-boxes text-success" aria-hidden="true"></i> Inventario</a><?php endif; ?>
                    <?php if (array_intersect(['recetas','produccion'],$capacidadesPos)): ?><a class="pos-gestion-acceso" href="<?= $ent($izzyRutaOperativa('posProduccion')) ?>"><i class="fas fa-industry text-warning" aria-hidden="true"></i> Recetas y producción</a><?php endif; ?>
                </section>
            </div>
            <footer class="pos-gestion-acciones"><button class="btn btn-primary" type="submit" disabled><i class="fas fa-save" aria-hidden="true"></i> Guardar cambios</button></footer>
        </form>

    <?php else: ?>
        <div class="pos-gestion-indicadores" data-gestion-indicadores></div>
        <div class="pos-gestion-columnas">
            <section class="pos-gestion-tarjeta" aria-labelledby="pos-gestion-listado-titulo">
                <h2 id="pos-gestion-listado-titulo"><i class="fas fa-list text-primary" aria-hidden="true"></i> <?= $izzyPanelPos === 'combos' ? 'Combos existentes' : 'Lista de promociones' ?></h2>
                <div class="gestion-filtros">
                <div class="input-group"><div class="input-group-prepend"><span class="input-group-text"><i class="fas fa-search"  aria-hidden="true"></i></span></div><input type="search" class="form-control" data-gestion-buscar placeholder="Buscar por nombre" aria-label="Buscar por nombre"></div>
                <label class="sr-only" for="pos-gestion-filtro">Estado</label><select class="form-control mt-2" data-no-empty-option="1" id="pos-gestion-filtro"><option value="">Todos los estados</option><option value="1">Activos</option><option value="0">Inactivos</option></select>
                <?php if ($izzyPanelPos==='promociones'): ?>
                <label>Tipo<select class="form-control" data-tipo data-no-empty-option="1"><option value="">Todos</option><option value="PORC">Porcentual</option><option value="MONTO">Monetario</option></select></label>
                <label>Vigente desde<input type="date" class="form-control" data-inicio></label>
                <label>Hasta<input type="date" class="form-control" data-fin></label>
                <button type="button" class="btn btn-secondary" data-limpiar><i class="fas fa-eraser"></i> Limpiar</button>
                <?php endif; ?>
                </div>
                <div class="pos-gestion-lista" data-gestion-lista></div>
                <footer class="pos-gestion-paginacion"><small data-gestion-contador aria-live="polite"></small><div>
                    <button class="btn btn-secondary btn-sm" type="button" data-gestion-anterior title="Página anterior" aria-label="Página anterior"><i class="fas fa-angle-left" aria-hidden="true"></i></button>
                    <button class="btn btn-secondary btn-sm" type="button" data-gestion-siguiente title="Página siguiente" aria-label="Página siguiente"><i class="fas fa-angle-right" aria-hidden="true"></i></button></div>
                    <label class="sr-only" for="pos-gestion-cantidad">Registros por página</label><select data-no-empty-option="1" id="pos-gestion-cantidad" class="form-control form-control-sm"><option value="6">Mostrar 6</option><option value="12">Mostrar 12</option><option value="0">Todos</option></select>
                </footer>
            </section>
            <section class="pos-gestion-tarjeta" aria-labelledby="pos-gestion-editor-titulo">
                <h2 id="pos-gestion-editor-titulo"><i class="fas fa-pen text-primary" aria-hidden="true"></i> <?= $izzyPanelPos === 'combos' ? 'Constructor de combos' : 'Editor de promociones' ?></h2>
                <p data-gestion-instruccion>Selecciona un registro o crea uno nuevo.</p>
                <form data-gestion-form data-reset-nativo hidden>
                    <?php if ($izzyPanelPos === 'combos'): ?>
                        <div class="pos-gestion-campos">
                            <label class="required" for="pos-combo-padre">Producto maestro<select class="form-control izzy-select2" id="pos-combo-padre" name="productos_id" required></select></label>
                            <label for="pos-combo-precio">Precio propio <input class="form-control" type="number" name="precio_venta" min="0" step=".01" id="pos-combo-precio" placeholder="Heredar del producto"></label>
                            <div class="custom-control custom-switch"><input type="checkbox" class="custom-control-input" name="activo" id="pos-combo-activo" checked><label class="custom-control-label" for="pos-combo-activo">Activo en el POS</label></div>
                        </div>
                        <fieldset><legend><i class="fas fa-calendar-alt text-primary"></i> Vigencia y horario</legend>
                            <div class="pos-gestion-campos">
                                <label>Desde<input type="date" name="vigente_desde" class="form-control"></label>
                                <label>Hasta<input type="date" name="vigente_hasta" class="form-control"></label>
                                <label>Hora inicial<input type="time" name="hora_desde" class="form-control"></label>
                                <label>Hora final<input type="time" name="hora_hasta" class="form-control"></label>
                            </div>
                            <small>Hora de Honduras. Deje los límites vacíos para vender sin restricción. Si la hora final es anterior a la inicial, el turno termina al día siguiente.</small>
                        </fieldset>
                        <fieldset><legend><i class="fas fa-boxes text-primary"></i> Productos incluidos</legend>
                            <input type="search" class="form-control" data-combo-buscar aria-label="Buscar componente" placeholder="Buscar por nombre, código o categoría">
                            <div data-combo-catalogo class="pos-gestion-eleccion"></div>
                            <div data-combo-items></div><button type="button" class="btn btn-info" data-combo-agregar><i class="fas fa-plus" aria-hidden="true"></i> Agregar componente</button></fieldset>
                        <button type="button" class="btn btn-secondary" data-combo-exportar><i class="fas fa-file-export"></i> Exportar composición</button>
                        <fieldset><legend>Reglas de selección</legend><div data-combo-reglas></div><button type="button" class="btn btn-info" data-combo-regla><i class="fas fa-plus" aria-hidden="true"></i> Agregar regla</button></fieldset>
                    <?php else: ?>
                        <nav class="pos-gestion-pasos" aria-label="Pasos de la promoción">
                            <?php foreach (['general'=>'General','productos'=>'Productos','categorias'=>'Categorías','reglas'=>'Reglas','vigencia'=>'Vigencia'] as $id=>$paso): ?><button type="button" class="btn btn-secondary" data-promo-paso="<?= $id ?>"><?= $paso ?></button><?php endforeach; ?>
                        </nav>
                        <fieldset data-promo-panel="general"><legend>Información general</legend>
                            <label for="pos-promo-nombre" class="required">Nombre</label><input class="form-control" id="pos-promo-nombre" name="nombre" maxlength="120" required>
                            <label for="pos-promo-descripcion">Descripción</label><textarea class="form-control" id="pos-promo-descripcion" name="descripcion" maxlength="255" rows="2"></textarea>
                            <div class="pos-gestion-campos"><label>Tipo<select class="form-control" name="tipo_descuento"><option value="PORC">Descuento porcentual</option><option value="MONTO">Descuento monetario</option></select></label><label>Descuento<input class="form-control" name="valor" type="number" min="0.01" step="0.01" required></label></div>
                            <label for="pos-promo-imagen">Imagen de la promoción</label><input id="pos-promo-imagen" type="file" class="form-control-file" accept="image/jpeg,image/png,image/webp" name="imagen_promocion">
                            <div class="custom-control custom-switch"><input class="custom-control-input" type="checkbox" name="retirar_imagen" id="pos-promo-retirar-imagen"><label class="custom-control-label" for="pos-promo-retirar-imagen">Retirar imagen guardada</label></div>
                        </fieldset>
                        <?php foreach (['productos'=>'Productos','categorias'=>'Categorías'] as $id=>$texto): ?>
                            <fieldset data-promo-panel="<?= $id ?>" hidden><legend>Asignar <?= mb_strtolower($texto) ?></legend><input type="search" class="form-control mb-2" data-promo-buscar="<?= $id ?>" placeholder="Buscar <?= mb_strtolower($texto) ?>" aria-label="Buscar <?= mb_strtolower($texto) ?>"><div data-promo-eleccion="<?= $id ?>" class="pos-gestion-eleccion"></div></fieldset>
                        <?php endforeach; ?>
                        <fieldset data-promo-panel="reglas" hidden><legend>Reglas de aplicación</legend>
                            <div class="pos-gestion-campos"><label>Aplicar a<select class="form-control" name="aplica_a"><option value="PRODUCTO">Productos seleccionados</option><option value="CATEGORIA">Categorías seleccionadas</option><option value="TODOS">Todos los productos</option></select></label><label>Prioridad<input class="form-control" name="prioridad" type="number" value="0"></label></div>
                            <div class="custom-control custom-switch"><input class="custom-control-input" type="checkbox" name="acumula_con_mayoreo" id="pos-promo-mayoreo"><label class="custom-control-label" for="pos-promo-mayoreo">Compatible con precio de mayoreo</label></div>
                            <div class="custom-control custom-switch"><input class="custom-control-input" type="checkbox" name="estado" id="pos-promo-estado" checked><label class="custom-control-label" for="pos-promo-estado">Activar promoción</label></div>
                        </fieldset>
                        <fieldset data-promo-panel="vigencia" hidden><legend>Vigencia y horarios</legend>
                            <div class="pos-gestion-campos"><label>Fecha inicial<input class="form-control" type="date" name="fecha_inicio" required></label><label>Fecha final<input class="form-control" type="date" name="fecha_fin" required></label><label>Desde<input class="form-control" type="time" name="hora_inicio"></label><label>Hasta<input class="form-control" type="time" name="hora_fin"></label></div>
                            <div class="pos-gestion-dias" aria-label="Días de la semana"><?php foreach(['mon'=>'Lun','tue'=>'Mar','wed'=>'Mié','thu'=>'Jue','fri'=>'Vie','sat'=>'Sáb','sun'=>'Dom'] as $dia=>$etiqueta): ?><label><input type="checkbox" name="dias_semana" value="<?= $dia ?>"> <?= $etiqueta ?></label><?php endforeach; ?></div>
                        </fieldset>
                    <?php endif; ?>
                    <footer class="pos-gestion-acciones">
                        <button type="button" class="btn btn-secondary" data-gestion-cancelar><i class="fas fa-times" aria-hidden="true"></i> Cancelar</button>
                        <?php if ($izzyPanelPos === 'promociones'): ?>
                            <button type="button" class="btn btn-secondary" data-promo-previo><i class="fas fa-angle-left" aria-hidden="true"></i> Atrás</button>
                            <button type="button" class="btn btn-primary" data-promo-siguiente>Siguiente <i class="fas fa-angle-right" aria-hidden="true"></i></button>
                        <?php endif; ?>
                        <button type="button" class="btn btn-info" data-gestion-duplicar hidden><i class="fas fa-copy" aria-hidden="true"></i> Duplicar</button>
                        <button type="button" class="btn btn-danger" data-gestion-retirar hidden><i class="fas fa-archive" aria-hidden="true"></i> <?= $izzyPanelPos === 'combos' ? 'Eliminar' : 'Retirar' ?></button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save" aria-hidden="true"></i> Guardar</button>
                    </footer>
                </form>
            </section>
            <aside class="pos-gestion-tarjeta" aria-labelledby="pos-gestion-vista-titulo"><h2 id="pos-gestion-vista-titulo"><i class="fas fa-eye text-info" aria-hidden="true"></i> Vista previa en POS</h2><div data-gestion-vista></div></aside>
        </div>
    <?php endif; ?>
</section>
<?php if (!$izzyNavegacionParcial): ?><script defer src="<?= $serverUrlSafe ?>vistas/plantilla/js/gestion-pos.js?v=<?= $izzyAssetVersion('vistas/plantilla/js/gestion-pos.js') ?>"></script><?php endif; ?>

<?php if ($mostrarMenuQr) require __DIR__.'/modals/menuDigital.php'; ?>
