<link rel="stylesheet" href="<?php echo SERVERURL; ?>vistas/plantilla/css/registrarPlanes.css?v=<?php echo @filemtime(__DIR__ . '/../plantilla/css/registrarPlanes.css') ?: time(); ?>">

<div class="container-fluid planes-page">
    <div class="breadcrumb-container">
        <ol class="breadcrumb-harmony">
            <li class="breadcrumb-item">
                <a class="breadcrumb-link" href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>dashboard/">
                    <i class="fas fa-home breadcrumb-icon"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li class="breadcrumb-separator">/</li>
            <li class="breadcrumb-item active">
                <i class="fas fa-tasks breadcrumb-icon"></i>
                <span>Administrar Planes</span>
            </li>
        </ol>
    </div>

    <div class="modal fade planes-editor-modal" id="cardFormularioPlan" data-backdrop="static" tabindex="-1"
         aria-labelledby="form-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content planes-aux-modal">
            <div class="modal-header planes-aux-modal-header">
                <div class="planes-aux-modal-heading">
                    <span class="planes-aux-modal-icon"><i class="fas fa-layer-group" aria-hidden="true"></i></span>
                    <div>
                        <h5 class="modal-title" id="form-title">Registrar Nuevo Plan</h5>
                        <p>Administre los datos y las capacidades del plan.</p>
                    </div>
                </div>
                <button type="button" class="close planes-aux-close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body planes-aux-modal-body">
            <form id="formulario_plan" data-reset-nativo="1">
                <?php $editarComercial = !IZZY_PUBLIC_DEMO && (($_SESSION['db_cliente'] ?? '') ?: DB_MAIN) === DB_MAIN; ?>
                <h6 class="planes-editor-heading"><i class="fas fa-file-alt" aria-hidden="true"></i> Información del plan</h6>
                <div class="form-row align-items-end">
                    <?php if ($editarComercial): ?>
                    <div class="form-group col-lg-4 col-md-6 mb-2">
                        <label class="required" for="familia_plan"><i class="fas fa-layer-group" aria-hidden="true"></i> Producto comercial</label>
                        <select class="form-control" name="producto" id="familia_plan" data-no-empty-option="1" required>
                            <option value="empresarial">IZZY Empresarial</option><option value="pos">IZZY POS</option>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="form-group col-lg-5 col-md-6 mb-2">
                        <label class="required" for="nombre_plan"><i class="fas fa-pen" aria-hidden="true"></i> Nombre del plan</label>
                        <input type="text" class="form-control" id="nombre_plan" name="nombre_plan" required maxlength="40" autofocus>
                    </div>

                    <div class="form-group col-lg-3 col-md-6 mb-2">
                        <label for="estado_plan"><i class="fas fa-power-off" aria-hidden="true"></i> Estado</label>
                        <div class="d-flex align-items-center planes-switch-line">
                            <label class="switch mb-0 mr-2">
                                <input type="checkbox" id="estado_plan" name="estado_plan" value="1" checked>
                                <div class="slider round"></div>
                            </label>
                            <span id="estado_label" class="font-weight-bold mb-0">Activo</span>
                        </div>
                    </div>

                </div>

                <div class="planes-config-block">
                    <div class="planes-config-heading">
                        <div>
                            <h6 class="planes-editor-heading"><i class="fas fa-sliders-h" aria-hidden="true"></i> Configuraciones del plan</h6>
                            <p>Defina las cantidades permitidas para cada característica del plan.</p>
                        </div>

                        <button type="button" class="btn btn-primary" id="administrar-limites" aria-haspopup="dialog" aria-controls="editor-limites">
                            <i class="fas fa-cog"></i> Administrar configuraciones (<span id="total-limites">0</span>)
                        </button>
                    </div>

                    <div id="configuraciones-container" tabindex="0" aria-label="Resumen de configuraciones"></div><input type="hidden" name="configuraciones_json" value="{}">
                </div>

                <input type="hidden" name="plan_id" id="plan_id" value="">
                <?php if ($editarComercial):
                    require_once __DIR__.'/../../core/planes/IzzyPlanComercial.php'; ?>
                <fieldset id="plan-comercial" class="planes-config-block mt-2" aria-labelledby="plan-comercial-titulo"
                      data-endpoint="<?= htmlspecialchars(SERVERURL.'core/planes/comercial.php', ENT_QUOTES, 'UTF-8') ?>">
                    <legend class="h6 planes-editor-heading" id="plan-comercial-titulo"><i class="fas fa-tags" aria-hidden="true"></i> Información comercial</legend>
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['token_sd'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <div role="status" aria-live="polite" class="planes-editor-status"></div>
                    <div class="form-row">
                        <div class="form-group col-md-6 mb-2">
                            <label for="precio_plan"><i class="fas fa-tag" aria-hidden="true"></i> Precio</label>
                            <div class="input-group">
                                <div class="input-group-prepend"><span class="input-group-text" title="Lempiras">L</span></div>
                                <input class="form-control" id="precio_plan" name="precio" type="number" min="0" max="999999999999.99" step="0.01" value="0.00" required>
                            </div>
                        </div>
                        <label class="col-md-6"><i class="fas fa-calendar"  aria-hidden="true"></i>Periodicidad
                            <select class="form-control" name="periodicidad" data-no-empty-option="1">
                                <?php foreach (IzzyPlanComercial::PERIODOS as $clave=>$nombre): ?><option value="<?= $clave ?>"><?= $nombre ?></option><?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <label class="d-block mb-0"><i class="fas fa-align-left" aria-hidden="true"></i> Descripción <input name="descripcion" class="form-control" maxlength="255"></label>
                    <details class="planes-editor-capacidades" data-seccion-capacidades hidden>
                        <summary><i class="fas fa-sliders-h" aria-hidden="true"></i> Capacidades de IZZY POS</summary>
                        <fieldset data-capacidades disabled aria-label="Capacidades de IZZY POS">
                        <?php foreach (IzzyPlanComercial::CAPACIDADES as $clave=>$nombre): ?>
                            <label class="form-check form-check-inline"><input type="checkbox" class="form-check-input" name="capacidades[]" value="<?= $clave ?>"><?= $nombre ?></label>
                        <?php endforeach; ?>
                        </fieldset>
                    </details>
                </fieldset>
                <?php endif; ?>
            </form>
            <dialog id="editor-limites" aria-labelledby="titulo-limites">
                <header><i class="fas fa-sliders-h"></i><div><h5 id="titulo-limites">Configuraciones del plan</h5>
                    <small id="nombre-limites"></small></div>
                    <button type="button" class="btn btn-secondary" data-descartar aria-label="Cerrar sin aplicar"><i class="fas fa-times"></i></button>
                </header>
                <div class="limites-cuerpo">
                    <form id="fila-limite" autocomplete="off">
                        <label>Configuración<select class="form-control" id="clave-limite" required autofocus></select></label>
                        <label>Cantidad<input class="form-control" id="valor-limite" type="number" min="0" max="2147483647" step="1" required></label>
                        <div><button class="btn btn-info" type="submit"></button>
                        <button type="button" class="btn btn-secondary" id="cancelar-fila" hidden><i class="fas fa-undo"></i> Descartar fila</button></div>
                    </form>
                    <div class="limites-lista" tabindex="0" aria-label="Configuraciones del borrador">
                        <table><thead><tr><th>Configuración</th><th>Cantidad</th><th>Acciones</th></tr></thead><tbody></tbody></table>
                    </div>
                    <small role="status"></small>
                    <div popover="auto" id="acciones-limite">
                        <button type="button" class="btn btn-primary" data-editar><i class="fas fa-pen"></i> Editar</button>
                        <button type="button" class="btn btn-danger" data-quitar><i class="fas fa-trash-alt"></i> Quitar</button>
                    </div>
                </div>
                <footer><button type="button" class="btn btn-secondary" data-descartar><i class="fas fa-times"></i> Cancelar</button>
                    <button type="button" class="btn btn-primary" id="aplicar-limites"><i class="fas fa-check"></i> Aplicar cambios</button>
                </footer>
            </dialog>
            </div>
            <div class="modal-footer planes-aux-modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times" aria-hidden="true"></i><span>Cancelar</span>
                </button>
                <button type="submit" class="btn btn-primary" id="btn-submit" form="formulario_plan">
                    <i class="fas fa-save" aria-hidden="true"></i><span>Registrar plan</span>
                </button>
            </div>
        </div>
        </div>
    </div>

    <div class="card mb-4 planes-section-card">
        <div class="planes-section-header">
            <div class="planes-section-title">
                <div class="planes-section-icon"><i class="fas fa-filter"></i></div>
                <div>
                    <h5>Filtros de planes</h5>
                    <p>Refine los planes por estado o por configuración incluida.</p>
                </div>
            </div>

            <button type="button"
                    class="btn btn-primary planes-toggle-btn"
                    id="btnToggleFiltrosPlanes"
                    aria-expanded="true">
                <i class="fas fa-chevron-up mr-1"></i>
                <span>Ocultar</span>
            </button>
        </div>

        <div class="planes-section-body" id="planesFiltrosContenido">
            <form id="formFiltrosPlanes">
                <div class="row align-items-end">
                    <div class="form-group col-md-4">
                        <label for="filtroProductoPlanes" class="small mb-1"><i class="fas fa-layer-group mr-2" aria-hidden="true"></i>Producto comercial</label>
                        <select id="filtroProductoPlanes" class="form-control izzy-select2">
                            <option value="">Todos los productos</option>
                            <option value="empresarial">IZZY Empresarial</option>
                            <option value="pos">IZZY POS</option>
                        </select>
                    </div>
                    <div class="col-xl-4 col-md-6 mb-3">
                        <label for="filtroEstadoPlanes" class="small mb-1">
                            <i class="fas fa-toggle-on mr-1"></i> Estado
                        </label>
                        <select id="filtroEstadoPlanes" class="form-control izzy-select2" data-placeholder="Filtrar por estado">
                            <option value="todos">Todos</option>
                            <option value="1">Activos</option>
                            <option value="0">Inactivos</option>
                        </select>
                    </div>

                    <div class="col-xl-4 col-md-6 mb-3">
                        <label for="filtroConfiguracionPlanes" class="small mb-1">
                            <i class="fas fa-sliders-h mr-1"></i> Configuración
                        </label>
                        <select id="filtroConfiguracionPlanes" class="form-control izzy-select2" data-placeholder="Buscar configuración">
                            <option value="">Todas las configuraciones</option>
                            <option value="usuarios">Usuarios</option>
                            <option value="clientes">Clientes</option>
                            <option value="proveedores">Proveedores</option>
                            <option value="productos">Productos</option>
                            <option value="facturas">Facturas</option>
                            <option value="compras">Compras</option>
                            <option value="cotizaciones">Cotizaciones</option>
                            <option value="perfiles">Puntos de Venta</option>
                            <option value="almacenes">Almacenes</option>
                            <option value="categorias">Categorías</option>
                            <option value="colaboradores">Colaboradores</option>
                            <option value="ubicaciones">Ubicaciones</option>
                            <option value="contratos">Contratos</option>
                            <option value="cuentas">Cuentas Contables</option>
                            <option value="ingresos">Ingresos Contables</option>
                            <option value="egresos">Egresos Contables</option>
                            <option value="secuencia">Secuencias de Facturación</option>
                        </select>
                    </div>

                    <div class="col-xl-4 col-md-12 mb-3">
                        <div class="planes-filter-actions">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-filter mr-1"></i> Filtrar
                            </button>
                            <button type="reset" class="btn btn-secondary" id="btnLimpiarFiltrosPlanes">
                                <i class="fas fa-broom mr-1"></i> Limpiar
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card mb-4 planes-section-card">
        <div class="planes-section-header">
            <div class="planes-section-title">
                <div class="planes-section-icon"><i class="fas fa-chart-line"></i></div>
                <div>
                    <h5>Resumen de planes</h5>
                    <p>Indicadores calculados sobre los registros actualmente filtrados.</p>
                </div>
            </div>

            <button type="button"
                    class="btn btn-primary planes-toggle-btn"
                    id="btnToggleKpisPlanes"
                    aria-expanded="true">
                <i class="fas fa-chevron-up mr-1"></i>
                <span>Ocultar</span>
            </button>
        </div>

        <div class="planes-section-body" id="planesKpisContenido">
            <div class="row">
                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="planes-kpi-card planes-kpi-registros">
                        <div>
                            <span class="planes-kpi-label"><i class="fas fa-list-ul mr-1"></i> Registros</span>
                            <h3 id="planesKpiRegistros">0</h3>
                            <p>Planes filtrados</p>
                        </div>
                        <div class="planes-kpi-icon"><i class="fas fa-layer-group"></i></div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="planes-kpi-card planes-kpi-activos">
                        <div>
                            <span class="planes-kpi-label"><i class="fas fa-check-circle mr-1"></i> Activos</span>
                            <h3 id="planesKpiActivos">0</h3>
                            <p>Planes disponibles</p>
                        </div>
                        <div class="planes-kpi-icon"><i class="fas fa-toggle-on"></i></div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="planes-kpi-card planes-kpi-config">
                        <div>
                            <span class="planes-kpi-label"><i class="fas fa-sliders-h mr-1"></i> Configurados</span>
                            <h3 id="planesKpiConfigurados">0</h3>
                            <p>Con límites/configuraciones</p>
                        </div>
                        <div class="planes-kpi-icon"><i class="fas fa-cogs"></i></div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6 mb-3">
                    <div class="planes-kpi-card planes-kpi-accesos">
                        <div>
                            <span class="planes-kpi-label"><i class="fas fa-link mr-1"></i> Accesos asignados</span>
                            <h3 id="planesKpiAccesos">0</h3>
                            <p>Menús y submenús habilitados</p>
                        </div>
                        <div class="planes-kpi-icon"><i class="fas fa-sitemap"></i></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-4 planes-list-card">
        <div class="planes-section-header">
            <div class="planes-section-title">
                <div class="planes-section-icon"><i class="fas fa-ranking-star"></i></div>
                <div>
                    <h5>Planes registrados</h5>
                    <p>Configuraciones, accesos, estado y administración de cada plan.</p>
                </div>
            </div>
        </div>

        <div class="card-body">
            <div class="planes-list-toolbar">
                <div class="planes-list-actions">
                    <button type="button" class="btn btn-info table_actualizar ocultar" id="btnActualizarPlanes">
                        <i class="fas fa-sync-alt mr-1"></i> Actualizar
                    </button>
                    <button type="button" class="btn btn-primary table_crear ocultar" id="btnIngresarPlan">
                        <i class="fas fa-plus mr-1"></i> Ingresar
                    </button>
                    <button type="button" class="btn btn-success table_reportes ocultar" id="btnExcelPlanes">
                        <i class="fas fa-file-excel mr-1"></i> Excel
                    </button>
                    <button type="button" class="btn btn-danger table_reportes ocultar" id="btnPdfPlanes">
                        <i class="fas fa-file-pdf mr-1"></i> PDF
                    </button>
                </div>

                <div class="planes-list-tools">
                    <div class="planes-page-size">
                        <label for="planesPageSize">Mostrar</label>
                        <select id="planesPageSize" class="form-control form-control-sm"></select>
                        <span>registros</span>
                    </div>

                    <div class="planes-view-switch" role="group" aria-label="Tipo de vista de planes">
                        <button type="button" class="planes-view-btn active" data-view="detalle" aria-pressed="true">
                            <i class="fas fa-list-ul"></i><span>Detalle</span>
                        </button>
                        <button type="button" class="planes-view-btn" data-view="miniatura" aria-pressed="false">
                            <i class="fas fa-th-large"></i><span>Miniatura</span>
                        </button>
                    </div>

                    <div class="planes-search-box">
                        <div class="input-group">
                            <div class="input-group-prepend">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                            </div>
                            <input type="search"
                                   id="buscarPlanes"
                                   class="form-control"
                                   placeholder="Buscar plan..."
                                   autocomplete="off">
                        </div>
                    </div>
                </div>
            </div>

            <div id="planesListado" class="planes-listado vista-detalle"></div>

            <div id="planesVacio" class="planes-empty-state" style="display:none;">
                <i class="fas fa-layer-group"></i>
                <h5>No se encontraron planes</h5>
                <p>No hay registros que coincidan con los filtros aplicados.</p>
            </div>

            <div class="planes-list-footer">
                <div id="planesInfo" class="planes-list-info">0 registros</div>
                <nav id="planesPaginacion" class="planes-pagination" aria-label="Paginación de planes"></nav>
            </div>
        </div>

        <div class="card-footer small text-muted">
            <?php
                require_once "./core/mainModel.php";
                $insMainModel = new mainModel();
                $entidad = "planes";

                if($insMainModel->getlastUpdate($entidad)->num_rows > 0){
                    $consulta = $insMainModel->getlastUpdate($entidad)->fetch_assoc();
                    $fecha = htmlspecialchars($consulta['fecha_registro'], ENT_QUOTES, 'UTF-8');
                    $hora = date('g:i:s a', strtotime($fecha));
                    echo "Última actualización: " . $insMainModel->getTheDay($fecha, $hora);
                } else {
                    echo "No hay registros recientes";
                }
            ?>
        </div>
    </div>


</div>

<!-- Modal moderno: Configuraciones del Plan -->
<div class="modal fade planes-aux-modal-root"
     id="modalConfiguraciones"
     tabindex="-1"
     role="dialog"
     aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content planes-aux-modal">
            <div class="modal-header planes-aux-modal-header">
                <div class="planes-aux-modal-heading">
                    <span class="planes-aux-modal-icon" aria-hidden="true">
                        <i class="fas fa-sliders-h"></i>
                    </span>
                    <div>
                        <h5 class="modal-title">Configuraciones del Plan</h5>
                        <p>Revise y administre las cantidades configuradas para este plan.</p>
                    </div>
                </div>

                <button type="button"
                        class="close planes-aux-close"
                        data-dismiss="modal"
                        aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body planes-aux-modal-body">
                <div class="planes-config-context" id="planes-config-context"></div>
                <div class="planes-aux-toolbar">
                    <div class="planes-aux-actions">
                        <button type="button" id="planes-aux-agregar-config" class="btn btn-primary table_actualizar ocultar">
                            <i class="fas fa-plus" aria-hidden="true"></i> Agregar configuración
                        </button>
                        <button type="button"
                                class="btn btn-success"
                                data-planes-aux-excel="configuraciones">
                            <i class="fas fa-file-excel mr-1"></i> Excel
                        </button>

                        <button type="button"
                                class="btn btn-danger"
                                data-planes-aux-pdf="configuraciones">
                            <i class="fas fa-file-pdf mr-1"></i> PDF
                        </button>
                    </div>

                    <div class="planes-aux-tools">
                        <div class="planes-aux-page-size">
                            <label for="planesConfiguracionesPageSize">Mostrar</label>
                            <select id="planesConfiguracionesPageSize"
                                    class="form-control form-control-sm"
                                    data-planes-aux-page-size="configuraciones"></select>
                            <span>registros</span>
                        </div>

                        <div class="planes-aux-view-switch" role="group" aria-label="Tipo de vista">
                            <button type="button"
                                    class="planes-aux-view-btn active"
                                    data-planes-aux-view="configuraciones"
                                    data-view="detalle"
                                    aria-pressed="true">
                                <i class="fas fa-list-ul"></i>
                                <span>Detalle</span>
                            </button>

                            <button type="button"
                                    class="planes-aux-view-btn"
                                    data-planes-aux-view="configuraciones"
                                    data-view="miniatura"
                                    aria-pressed="false">
                                <i class="fas fa-th-large"></i>
                                <span>Miniatura</span>
                            </button>
                        </div>

                        <div class="planes-aux-search">
                            <div class="planes-aux-search-wrap">
                                <span class="planes-aux-search-icon" aria-hidden="true">
                                    <i class="fas fa-search"></i>
                                </span>

                                <input type="search"
                                       class="form-control"
                                       data-planes-aux-search="configuraciones"
                                       placeholder="Buscar..."
                                       autocomplete="off">

                                <button type="button"
                                        class="planes-aux-search-clear"
                                        data-planes-aux-clear="configuraciones"
                                        aria-label="Limpiar búsqueda"
                                        title="Limpiar búsqueda"
                                        style="display:none;">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="planesAuxListado_configuraciones"
                     class="planes-aux-list vista-detalle"
                     data-kind="configuraciones"></div>

                <div id="planesAuxVacio_configuraciones"
                     class="planes-aux-empty"
                     style="display:none;">
                    <i class="fas fa-inbox"></i>
                    <div>
                        <strong>Sin resultados</strong>
                        <small>No hay registros que coincidan con la búsqueda actual.</small>
                    </div>
                </div>

                <div class="planes-aux-footer">
                    <div id="planesAuxInfo_configuraciones" class="planes-aux-info">0 registros</div>
                    <nav id="planesAuxPaginacion_configuraciones"
                         class="planes-aux-pagination"
                         aria-label="Paginación"></nav>
                </div>
            </div>

            <div class="modal-footer planes-aux-modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Cerrar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal moderno: Menús Principales -->
<div class="modal fade planes-aux-modal-root"
     id="modalAsignarMenus"
     tabindex="-1"
     role="dialog"
     aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content planes-aux-modal">
            <div class="modal-header planes-aux-modal-header">
                <div class="planes-aux-modal-heading">
                    <span class="planes-aux-modal-icon" aria-hidden="true">
                        <i class="fas fa-sitemap"></i>
                    </span>
                    <div>
                        <h5 class="modal-title">Asignar Menús Principales</h5>
                        <p>Administre los menús principales habilitados para este plan.</p>
                    </div>
                </div>

                <button type="button"
                        class="close planes-aux-close"
                        data-dismiss="modal"
                        aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body planes-aux-modal-body">
                <input type="hidden" id="plan_id_menus" value="">
                <div class="planes-aux-toolbar">
                    <div class="planes-aux-actions">
                        <button type="button"
                                class="btn btn-success"
                                data-planes-aux-excel="menus">
                            <i class="fas fa-file-excel mr-1"></i> Excel
                        </button>

                        <button type="button"
                                class="btn btn-danger"
                                data-planes-aux-pdf="menus">
                            <i class="fas fa-file-pdf mr-1"></i> PDF
                        </button>
                    </div>

                    <div class="planes-aux-tools">
                        <div class="planes-aux-page-size">
                            <label for="planesMenusPageSize">Mostrar</label>
                            <select id="planesMenusPageSize"
                                    class="form-control form-control-sm"
                                    data-planes-aux-page-size="menus"></select>
                            <span>registros</span>
                        </div>

                        <div class="planes-aux-view-switch" role="group" aria-label="Tipo de vista">
                            <button type="button"
                                    class="planes-aux-view-btn active"
                                    data-planes-aux-view="menus"
                                    data-view="detalle"
                                    aria-pressed="true">
                                <i class="fas fa-list-ul"></i>
                                <span>Detalle</span>
                            </button>

                            <button type="button"
                                    class="planes-aux-view-btn"
                                    data-planes-aux-view="menus"
                                    data-view="miniatura"
                                    aria-pressed="false">
                                <i class="fas fa-th-large"></i>
                                <span>Miniatura</span>
                            </button>
                        </div>

                        <div class="planes-aux-search">
                            <div class="planes-aux-search-wrap">
                                <span class="planes-aux-search-icon" aria-hidden="true">
                                    <i class="fas fa-search"></i>
                                </span>

                                <input type="search"
                                       class="form-control"
                                       data-planes-aux-search="menus"
                                       placeholder="Buscar..."
                                       autocomplete="off">

                                <button type="button"
                                        class="planes-aux-search-clear"
                                        data-planes-aux-clear="menus"
                                        aria-label="Limpiar búsqueda"
                                        title="Limpiar búsqueda"
                                        style="display:none;">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="planesAuxListado_menus"
                     class="planes-aux-list vista-detalle"
                     data-kind="menus"></div>

                <div id="planesAuxVacio_menus"
                     class="planes-aux-empty"
                     style="display:none;">
                    <i class="fas fa-inbox"></i>
                    <div>
                        <strong>Sin resultados</strong>
                        <small>No hay registros que coincidan con la búsqueda actual.</small>
                    </div>
                </div>

                <div class="planes-aux-footer">
                    <div id="planesAuxInfo_menus" class="planes-aux-info">0 registros</div>
                    <nav id="planesAuxPaginacion_menus"
                         class="planes-aux-pagination"
                         aria-label="Paginación"></nav>
                </div>
            </div>

            <div class="modal-footer planes-aux-modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Cerrar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal moderno: Submenús Nivel 1 -->
<div class="modal fade planes-aux-modal-root"
     id="modalAsignarSubmenus"
     tabindex="-1"
     role="dialog"
     aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content planes-aux-modal">
            <div class="modal-header planes-aux-modal-header">
                <div class="planes-aux-modal-heading">
                    <span class="planes-aux-modal-icon" aria-hidden="true">
                        <i class="fas fa-stream"></i>
                    </span>
                    <div>
                        <h5 class="modal-title">Asignar Submenús Nivel 1</h5>
                        <p>Administre los submenús de primer nivel habilitados para este plan.</p>
                    </div>
                </div>

                <button type="button"
                        class="close planes-aux-close"
                        data-dismiss="modal"
                        aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body planes-aux-modal-body">
                <input type="hidden" id="plan_id_submenus" value="">
                <div class="planes-aux-toolbar">
                    <div class="planes-aux-actions">
                        <button type="button"
                                class="btn btn-success"
                                data-planes-aux-excel="submenus">
                            <i class="fas fa-file-excel mr-1"></i> Excel
                        </button>

                        <button type="button"
                                class="btn btn-danger"
                                data-planes-aux-pdf="submenus">
                            <i class="fas fa-file-pdf mr-1"></i> PDF
                        </button>
                    </div>

                    <div class="planes-aux-tools">
                        <div class="planes-aux-page-size">
                            <label for="planesSubmenusPageSize">Mostrar</label>
                            <select id="planesSubmenusPageSize"
                                    class="form-control form-control-sm"
                                    data-planes-aux-page-size="submenus"></select>
                            <span>registros</span>
                        </div>

                        <div class="planes-aux-view-switch" role="group" aria-label="Tipo de vista">
                            <button type="button"
                                    class="planes-aux-view-btn active"
                                    data-planes-aux-view="submenus"
                                    data-view="detalle"
                                    aria-pressed="true">
                                <i class="fas fa-list-ul"></i>
                                <span>Detalle</span>
                            </button>

                            <button type="button"
                                    class="planes-aux-view-btn"
                                    data-planes-aux-view="submenus"
                                    data-view="miniatura"
                                    aria-pressed="false">
                                <i class="fas fa-th-large"></i>
                                <span>Miniatura</span>
                            </button>
                        </div>

                        <div class="planes-aux-search">
                            <div class="planes-aux-search-wrap">
                                <span class="planes-aux-search-icon" aria-hidden="true">
                                    <i class="fas fa-search"></i>
                                </span>

                                <input type="search"
                                       class="form-control"
                                       data-planes-aux-search="submenus"
                                       placeholder="Buscar..."
                                       autocomplete="off">

                                <button type="button"
                                        class="planes-aux-search-clear"
                                        data-planes-aux-clear="submenus"
                                        aria-label="Limpiar búsqueda"
                                        title="Limpiar búsqueda"
                                        style="display:none;">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="planesAuxListado_submenus"
                     class="planes-aux-list vista-detalle"
                     data-kind="submenus"></div>

                <div id="planesAuxVacio_submenus"
                     class="planes-aux-empty"
                     style="display:none;">
                    <i class="fas fa-inbox"></i>
                    <div>
                        <strong>Sin resultados</strong>
                        <small>No hay registros que coincidan con la búsqueda actual.</small>
                    </div>
                </div>

                <div class="planes-aux-footer">
                    <div id="planesAuxInfo_submenus" class="planes-aux-info">0 registros</div>
                    <nav id="planesAuxPaginacion_submenus"
                         class="planes-aux-pagination"
                         aria-label="Paginación"></nav>
                </div>
            </div>

            <div class="modal-footer planes-aux-modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Cerrar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modal moderno: Submenús Nivel 2 -->
<div class="modal fade planes-aux-modal-root"
     id="modalAsignarSubmenus2"
     tabindex="-1"
     role="dialog"
     aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content planes-aux-modal">
            <div class="modal-header planes-aux-modal-header">
                <div class="planes-aux-modal-heading">
                    <span class="planes-aux-modal-icon" aria-hidden="true">
                        <i class="fas fa-project-diagram"></i>
                    </span>
                    <div>
                        <h5 class="modal-title">Asignar Submenús Nivel 2</h5>
                        <p>Administre los accesos de segundo nivel habilitados para este plan.</p>
                    </div>
                </div>

                <button type="button"
                        class="close planes-aux-close"
                        data-dismiss="modal"
                        aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body planes-aux-modal-body">
                <input type="hidden" id="plan_id_submenus2" value="">
                <div class="planes-aux-toolbar">
                    <div class="planes-aux-actions">
                        <button type="button"
                                class="btn btn-success"
                                data-planes-aux-excel="submenus2">
                            <i class="fas fa-file-excel mr-1"></i> Excel
                        </button>

                        <button type="button"
                                class="btn btn-danger"
                                data-planes-aux-pdf="submenus2">
                            <i class="fas fa-file-pdf mr-1"></i> PDF
                        </button>
                    </div>

                    <div class="planes-aux-tools">
                        <div class="planes-aux-page-size">
                            <label for="planesSubmenus2PageSize">Mostrar</label>
                            <select id="planesSubmenus2PageSize"
                                    class="form-control form-control-sm"
                                    data-planes-aux-page-size="submenus2"></select>
                            <span>registros</span>
                        </div>

                        <div class="planes-aux-view-switch" role="group" aria-label="Tipo de vista">
                            <button type="button"
                                    class="planes-aux-view-btn active"
                                    data-planes-aux-view="submenus2"
                                    data-view="detalle"
                                    aria-pressed="true">
                                <i class="fas fa-list-ul"></i>
                                <span>Detalle</span>
                            </button>

                            <button type="button"
                                    class="planes-aux-view-btn"
                                    data-planes-aux-view="submenus2"
                                    data-view="miniatura"
                                    aria-pressed="false">
                                <i class="fas fa-th-large"></i>
                                <span>Miniatura</span>
                            </button>
                        </div>

                        <div class="planes-aux-search">
                            <div class="planes-aux-search-wrap">
                                <span class="planes-aux-search-icon" aria-hidden="true">
                                    <i class="fas fa-search"></i>
                                </span>

                                <input type="search"
                                       class="form-control"
                                       data-planes-aux-search="submenus2"
                                       placeholder="Buscar..."
                                       autocomplete="off">

                                <button type="button"
                                        class="planes-aux-search-clear"
                                        data-planes-aux-clear="submenus2"
                                        aria-label="Limpiar búsqueda"
                                        title="Limpiar búsqueda"
                                        style="display:none;">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="planesAuxListado_submenus2"
                     class="planes-aux-list vista-detalle"
                     data-kind="submenus2"></div>

                <div id="planesAuxVacio_submenus2"
                     class="planes-aux-empty"
                     style="display:none;">
                    <i class="fas fa-inbox"></i>
                    <div>
                        <strong>Sin resultados</strong>
                        <small>No hay registros que coincidan con la búsqueda actual.</small>
                    </div>
                </div>

                <div class="planes-aux-footer">
                    <div id="planesAuxInfo_submenus2" class="planes-aux-info">0 registros</div>
                    <nav id="planesAuxPaginacion_submenus2"
                         class="planes-aux-pagination"
                         aria-label="Paginación"></nav>
                </div>
            </div>

            <div class="modal-footer planes-aux-modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Cerrar
                </button>
            </div>
        </div>
    </div>
</div>
