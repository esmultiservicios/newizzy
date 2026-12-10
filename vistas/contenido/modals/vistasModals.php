<!--INICIO MODAL LOGIN-->
<div class="modal fade" id="modalLogin">
    <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-sign-in-alt mr-2"></i>Autorización</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="formLogin" action="" method="POST" data-form="" enctype="multipart/form-data">
                    <!-- Sección de Credenciales -->
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-user-shield mr-2"></i>Credenciales de Acceso</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="autorizacion_user"><i class="fas fa-user mr-1"></i>Usuario <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-user-tag"></i></span>
                                        </div>
                                        <input type="text" id="autorizacion_user" name="autorizacion_user" class="form-control" placeholder="Nombre de usuario" required>
                                    </div>
                                    <small class="form-text text-muted">Ingrese su nombre de usuario registrado</small>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="autorizacion_pass"><i class="fas fa-key mr-1"></i>Contraseña <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                        </div>
                                        <input type="password" id="autorizacion_pass" name="autorizacion_pass" class="form-control" placeholder="Contraseña" required>
                                        <div class="input-group-append">
                                            <button class="btn btn-outline-secondary" type="button" id="show_password_login" data-password-for="autorizacion_pass" aria-label="Mostrar u ocultar contraseña" aria-pressed="false">
                                                <i class="fas fa-eye" id="togglePasswordLogin"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Ingrese su contraseña de acceso</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button type="submit" class="btn btn-primary" form="formLogin">
                    <i class="fas fa-sign-in-alt fa-lg mr-1"></i> Iniciar Sesión
                </button>
            </div>
        </div>
    </div>
</div>

<?php
if (session_status()!==PHP_SESSION_ACTIVE) session_start(['name'=>'SD']);
if (empty($_SESSION['csrf_api_cuenta'])) $_SESSION['csrf_api_cuenta']=bin2hex(random_bytes(32));
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars(SERVERURL,ENT_QUOTES,'UTF-8'); ?>vistas/plantilla/css/miCuentaApi.css?v=<?php echo (int)filemtime(__DIR__ . '/../../plantilla/css/miCuentaApi.css'); ?>">
<div class="izzy-account-api-overlay" id="izzy-account-api-overlay" aria-hidden="true" data-csrf="<?php echo htmlspecialchars($_SESSION['csrf_api_cuenta'],ENT_QUOTES,'UTF-8'); ?>" data-url="<?php echo htmlspecialchars(SERVERURL,ENT_QUOTES,'UTF-8'); ?>ajax/miCuentaApi.php" data-base-url="<?php echo htmlspecialchars(rtrim(SERVERURL,'/').'/api/v1/',ENT_QUOTES,'UTF-8'); ?>">
  <section class="izzy-account-api-dialog" role="dialog" aria-modal="true" aria-labelledby="izzy-account-api-title">
    <header><div><small>MI CUENTA · INTEGRACIONES</small><h2 id="izzy-account-api-title">Integraciones API</h2></div><button type="button" class="izzy-account-api-close" aria-label="Cerrar"><i class="fas fa-times"></i></button></header>
    <div class="izzy-account-api-body">
      <p>Administre el acceso de otros sistemas a su empresa IZZY. Los datos permanecen aislados en su base y la autorización siempre depende de IZZY.</p>
      <div id="izzy-account-api-status" role="status"></div>
      <nav class="izzy-account-api-tabs" aria-label="Opciones de integración"><button type="button" class="is-active" data-izzy-api-tab="access"><i class="fas fa-plug"></i> Mis accesos</button><button type="button" data-izzy-api-tab="modules"><i class="fas fa-layer-group"></i> Módulos y operaciones</button><button type="button" data-izzy-api-tab="guide"><i class="fas fa-book-open"></i> Cómo conectarse</button></nav>
      <div class="izzy-account-api-tab-panel is-active" data-izzy-api-content="access">
      <div id="izzy-account-api-list"></div>
      <div class="izzy-account-api-promo"><span><i class="fas fa-cloud"></i></span><div><strong>Conecte su operación con IZZY</strong><small>Un solo acceso por integración, autorización de su empresa y credenciales revocables. Sus datos permanecen protegidos.</small></div></div>
      <form id="izzy-account-api-form" autocomplete="off">
        <h3>Nuevo acceso para un sistema externo</h3>
        <div class="izzy-account-api-fields"><div><label for="izzy-account-api-name">Nombre</label><input id="izzy-account-api-name" maxlength="100" required placeholder="Ej. Conexión con mi tienda"></div>
        <div><label for="izzy-account-api-expiry">Vencimiento</label><select id="izzy-account-api-expiry" required><option value="90">90 días</option><option value="30">30 días</option><option value="365">1 año</option><option value="0">Sin vencimiento</option></select></div></div>
        <fieldset class="izzy-account-api-scopes">
          <legend>Permisos que desea autorizar a esta integración</legend>
          <?php
          require_once dirname(__DIR__, 3).'/core/api/ApiModuleCatalog.php';
          foreach (IzzyApiModuleCatalog::items() as $apiModule):
              $checked = in_array($apiModule['clave'], ['clientes', 'productos'], true);
          ?>
          <label><input type="checkbox" value="<?php echo htmlspecialchars($apiModule['clave'].':read', ENT_QUOTES, 'UTF-8'); ?>" <?php echo $checked ? 'checked' : ''; ?>><span class="izzy-account-api-scope-icon"><i class="<?php echo htmlspecialchars($apiModule['icono'], ENT_QUOTES, 'UTF-8'); ?>"></i></span><span><strong><?php echo htmlspecialchars($apiModule['nombre'], ENT_QUOTES, 'UTF-8'); ?></strong><small>Consultar · API v1</small></span></label>
          <?php if (in_array($apiModule['clave'], ['clientes', 'proveedores'], true)): ?>
          <label><input type="checkbox" value="<?php echo htmlspecialchars($apiModule['clave'].':write', ENT_QUOTES, 'UTF-8'); ?>"><span class="izzy-account-api-scope-icon"><i class="fas fa-pen"></i></span><span><strong><?php echo htmlspecialchars($apiModule['nombre'], ENT_QUOTES, 'UTF-8'); ?></strong><small>Crear y editar · Fase 4.1</small></span></label>
          <?php endif; ?>
          <?php endforeach; ?>
        </fieldset>
        <div class="izzy-account-api-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-key"></i> Crear credenciales</button></div>
      </form>
      </div>
      <section class="izzy-account-api-tab-panel" data-izzy-api-content="modules" aria-label="Módulos de integración">
        <h3><i class="fas fa-database"></i> ¿Qué podrá conectar con IZZY?</h3>
        <p>El catálogo tiene <strong>6 recursos de datos y 8 permisos configurables</strong>: seis permisos de consulta y dos de escritura (clientes y proveedores). Aquí se muestran todas las operaciones que puede autorizar su empresa.</p>
        <?php
        require_once dirname(__DIR__, 3).'/core/api/ApiModuleCatalog.php';
        $moduleGroups=['Contactos'=>['clientes','proveedores'],'Catálogo'=>['productos'],'Facturación'=>['facturas','secuencias'],'Empresa'=>['empresa']];
        foreach ($moduleGroups as $groupName=>$groupKeys):
        ?>
        <details class="izzy-account-api-module-group">
          <summary><?=htmlspecialchars($groupName,ENT_QUOTES,'UTF-8')?></summary>
          <div class="izzy-account-api-modules">
          <?php foreach (IzzyApiModuleCatalog::items() as $apiModule):
              if (!in_array($apiModule['clave'],$groupKeys,true)) continue;
          ?>
          <article>
            <i class="<?php echo htmlspecialchars($apiModule['icono'], ENT_QUOTES, 'UTF-8'); ?>"></i>
            <strong><?php echo htmlspecialchars($apiModule['nombre'], ENT_QUOTES, 'UTF-8'); ?></strong>
            <span><?php echo htmlspecialchars($apiModule['descripcion'], ENT_QUOTES, 'UTF-8'); ?></span>
            <small><?php echo htmlspecialchars($apiModule['nota'], ENT_QUOTES, 'UTF-8'); ?></small>
            <div class="izzy-account-api-operation"><b>GET</b><code>data/<?php echo htmlspecialchars($apiModule['clave'], ENT_QUOTES, 'UTF-8'); ?>.php</code><span><?php echo htmlspecialchars($apiModule['clave'], ENT_QUOTES, 'UTF-8'); ?>:read · Consultar lista o registro</span></div>
            <button type="button" class="izzy-account-api-detail-button" data-izzy-api-detail><i class="fas fa-search-plus"></i> Ver detalles de consulta</button>
          </article>
          <?php if (in_array($apiModule['clave'], ['clientes', 'proveedores'], true)): ?>
          <article class="izzy-account-api-write-card">
            <i class="fas fa-edit"></i>
            <strong><?php echo htmlspecialchars($apiModule['nombre'], ENT_QUOTES, 'UTF-8'); ?> · Escritura</strong>
            <span>Crear y editar registros autorizados de su empresa.</span>
            <small>POST · PATCH · <?php echo htmlspecialchars($apiModule['clave'], ENT_QUOTES, 'UTF-8'); ?>:write</small>
            <div class="izzy-account-api-operation"><b>POST</b><code>data/<?php echo htmlspecialchars($apiModule['clave'], ENT_QUOTES, 'UTF-8'); ?>.php</code><span>Crear un registro con JSON.</span></div><div class="izzy-account-api-operation"><b>PATCH</b><code>data/<?php echo htmlspecialchars($apiModule['clave'], ENT_QUOTES, 'UTF-8'); ?>.php?id=N</code><span>Editar los campos enviados.</span></div><details class="izzy-account-api-module-details"><summary><i class="fas fa-plus-circle"></i> Ver ejemplo y reglas</summary><pre>{"nombre":"Registro de prueba","telefono":""}</pre><p>Requiere el permiso <code><?php echo htmlspecialchars($apiModule['clave'], ENT_QUOTES, 'UTF-8'); ?>:write</code>; la empresa se determina desde el Bearer. Para crear, el nombre es obligatorio.</p></details>
            <button type="button" class="izzy-account-api-detail-button" data-izzy-api-detail><i class="fas fa-search-plus"></i> Ver detalles de escritura</button>
          </article>
          <?php endif; ?>
          <?php endforeach; ?>
        </div></details><?php endforeach; ?>
        <aside class="izzy-account-api-module-promo"><i class="fas fa-shield-alt"></i><div><strong>IZZY API · Una sola conexión, datos protegidos</strong><p>Conecte sus herramientas con clientes, proveedores y catálogos autorizados. Cada acceso queda vinculado a su empresa y puede revocarse cuando lo necesite. Las operaciones nuevas respetan los permisos concedidos.</p></div></aside>
        <div class="izzy-account-api-warning"><i class="fas fa-shield-alt"></i><span>La API no acepta un nombre de base de datos proporcionado por el cliente. Cada credencial identifica exclusivamente su empresa. Solo puede utilizar las operaciones y permisos que autorice.</span></div>
      </section>
      <div class="izzy-account-api-tab-panel" data-izzy-api-content="guide">
      <details class="izzy-account-api-guide" id="izzy-account-api-guide" aria-labelledby="izzy-account-api-guide-title">
        <summary><i class="fas fa-book-open"></i> Guía de conexión, URL y ejemplos <span>Ver instrucciones <i class="fas fa-chevron-down"></i></span></summary>
        <div class="izzy-account-api-guide-head"><div><small>GUÍA DE CONEXIÓN</small><h3 id="izzy-account-api-guide-title">Cómo usar su API en 3 pasos</h3></div><span class="izzy-account-api-guide-badge"><i class="fas fa-lock"></i> HTTPS seguro</span></div>
        <ol><li><strong>1. Cree una integración</strong><span>Debe estar autorizada por IZZY. Elija la empresa y los datos que autoriza a compartir.</span></li><li><strong>2. Guarde sus credenciales</strong><span>El Client Secret se muestra una sola vez. Guárdelo en su servidor, nunca en una aplicación pública.</span></li><li><strong>3. Solicite un Bearer y consulte su acceso</strong><span>Su servidor se identifica con Client ID + Secret. No necesita iniciar sesión con correo y contraseña como lo hace la APK.</span></li></ol>
        <div class="izzy-account-api-endpoint"><span><b>POST</b> Obtener token</span><code id="izzy-account-api-token-url"></code><button type="button" data-izzy-copy="izzy-account-api-token-url" aria-label="Copiar URL de token"><i class="far fa-copy"></i> Copiar</button></div>
        <div class="izzy-account-api-endpoint"><span><b>GET</b> Verificar integración</span><code id="izzy-account-api-me-url"></code><button type="button" data-izzy-copy="izzy-account-api-me-url" aria-label="Copiar URL de verificación"><i class="far fa-copy"></i> Copiar</button></div>
        <div class="izzy-account-api-example"><div><strong>Ejemplo para obtener token</strong><button type="button" data-izzy-copy="izzy-account-api-json"><i class="far fa-copy"></i> Copiar JSON</button></div><pre id="izzy-account-api-json">{
  "client_id": "SU_CLIENT_ID",
  "client_secret": "SU_CLIENT_SECRET"
}</pre><small>Encabezado: Content-Type: application/json. Para verificar la integración, envíe Authorization: Bearer SU_ACCESS_TOKEN.</small></div>
        <div class="izzy-account-api-connection-map">
          <h4><i class="fas fa-project-diagram"></i> Rutas y operaciones API v1</h4>
          <p>Su servidor obtiene el Bearer con Client ID y Secret. En cada solicitud envía <code>Authorization: Bearer TOKEN</code>. IZZY identifica automáticamente la base autorizada.</p>
          <?php foreach (IzzyApiModuleCatalog::items() as $apiModule): ?>
          <div class="izzy-account-api-route-row"><span><i class="<?php echo htmlspecialchars($apiModule['icono'], ENT_QUOTES, 'UTF-8'); ?>"></i> <?php echo htmlspecialchars($apiModule['nombre'], ENT_QUOTES, 'UTF-8'); ?></span><div class="izzy-account-api-route-detail"><code>GET data/<?php echo htmlspecialchars($apiModule['clave'], ENT_QUOTES, 'UTF-8'); ?>.php</code><small>Alcance <?php echo htmlspecialchars($apiModule['clave'], ENT_QUOTES, 'UTF-8'); ?>:read</small><?php if (in_array($apiModule['clave'], ['clientes', 'proveedores'], true)): ?><code>POST data/<?php echo htmlspecialchars($apiModule['clave'], ENT_QUOTES, 'UTF-8'); ?>.php</code><code>PATCH data/<?php echo htmlspecialchars($apiModule['clave'], ENT_QUOTES, 'UTF-8'); ?>.php?id=N</code><small>Alcance <?php echo htmlspecialchars($apiModule['clave'], ENT_QUOTES, 'UTF-8'); ?>:write · JSON</small><?php endif; ?></div></div>
          <?php endforeach; ?>
          <p>Agregue la ruta a la URL base. En GET use <code>?pagina=1&amp;limite=25</code> o <code>?id=123</code>. En POST/PATCH envíe JSON. PATCH exige <code>?id=N</code>. Las escrituras requieren autorización explícita; consultar secuencias no reserva correlativos fiscales.</p>
        </div>
        <div class="izzy-account-api-warning"><i class="fas fa-shield-alt"></i><span>Clientes y proveedores permiten crear (POST) y editar (PATCH) solamente con permiso de escritura. Empresa, productos, facturas y secuencias continúan como GET. Ninguna solicitud puede seleccionar otra base de datos.</span></div>
        <div class="izzy-account-api-warning"><i class="fas fa-info-circle"></i><span>Primero valide en DEMO las operaciones autorizadas. Las secuencias solo se consultan: no se reserva ni consume un número fiscal.</span></div>
      </details>
      </div>
      <div id="izzy-account-api-credentials" hidden><strong>Guarde estas credenciales ahora; el secreto se mostrará una sola vez.</strong><label>Client ID</label><code id="izzy-account-client-id"></code><label>Client Secret</label><code id="izzy-account-client-secret"></code><button type="button" class="btn btn-primary" id="izzy-account-api-credentials-close"><i class="fas fa-check"></i> Entendido</button></div>
    </div>
    <footer><span class="izzy-account-api-footer-caption"><i class="fas fa-shield-alt"></i> IZZY · Integraciones seguras por empresa</span><button type="button" class="btn btn-secondary izzy-account-api-close"><i class="fas fa-times"></i> Cerrar</button></footer>
  </section>
  <div class="izzy-account-api-detail-overlay" id="izzy-account-api-detail-overlay" aria-hidden="true">
    <section class="izzy-account-api-detail-dialog" role="dialog" aria-modal="true" aria-labelledby="izzy-account-api-detail-title">
      <header><div><small>IZZY API · DOCUMENTACIÓN DE RECURSO</small><h2 id="izzy-account-api-detail-title">Detalle de operación</h2></div><button type="button" class="izzy-account-api-detail-close" aria-label="Cerrar detalles"><i class="fas fa-times"></i></button></header>
      <div class="izzy-account-api-detail-body" id="izzy-account-api-detail-body"></div>
      <footer><span><i class="fas fa-shield-alt"></i> Datos protegidos por empresa y permisos</span><button type="button" class="izzy-account-api-detail-close"><i class="fas fa-times"></i> Cerrar</button></footer>
    </section>
  </div>
</div>
<script src="<?php echo htmlspecialchars(SERVERURL,ENT_QUOTES,'UTF-8'); ?>ajax/js/miCuentaApi.js?v=<?php echo @filemtime(dirname(__DIR__, 3).'/ajax/js/miCuentaApi.js') ?: time(); ?>" defer></script>

<!-- Centro de Ayuda: informativo, no requiere cambios en tablas ni permisos. -->
<div class="modal fade izzy-help-dialog" id="izzy-help-center-modal" tabindex="-1" role="dialog" aria-labelledby="izzy-help-title" aria-hidden="true" data-izzy-payment-readonly-allowed="1">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="izzy-help-title"><i class="fas fa-life-ring mr-2"></i>Centro de Ayuda de IZZY</h5><button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button></div>
      <div class="modal-body">
        <p class="text-muted">Busque respuestas sobre el uso de IZZY. Esta guía inicial es informativa; las opciones disponibles dependen de su plan y permisos.</p>
        <input type="search" id="izzy-help-search" class="izzy-help-search" placeholder="Buscar ayuda: facturas, caja, inventario..." aria-label="Buscar artículos de ayuda">
        <div id="izzy-help-articles">
          <article class="izzy-help-topic"><strong><i class="fas fa-file-invoice mr-2"></i>Ventas y facturación</strong><p>Acceda a Ventas para gestionar documentos. Consulte sus reportes según los permisos disponibles. Las fechas de emisión de facturas no deben alterarse después de emitirlas.</p></article>
          <article class="izzy-help-topic"><strong><i class="fas fa-cash-register mr-2"></i>Caja y cobros</strong><p>Antes de facturar, revise la apertura de caja y los métodos de pago configurados. Las funciones disponibles dependen del perfil asignado.</p></article>
          <article class="izzy-help-topic"><strong><i class="fas fa-boxes mr-2"></i>Productos e inventario</strong><p>Desde los módulos autorizados puede consultar productos, existencias y movimientos de almacén.</p></article>
          <article class="izzy-help-topic"><strong><i class="fas fa-users mr-2"></i>Clientes y proveedores</strong><p>Registre los datos de contacto e identificación. Use la edición para actualizar información existente de forma controlada.</p></article>
          <article class="izzy-help-topic"><strong><i class="fas fa-file-invoice-dollar mr-2"></i>Facturación de su suscripción</strong><p>Abra Detalles de Facturación desde el menú del usuario para consultar documentos y pagos. El plazo habitual de pago es hasta el día 15.</p></article>
          <article class="izzy-help-topic"><strong><i class="fas fa-shield-alt mr-2"></i>Usuarios y seguridad</strong><p>Utilice Mi Perfil para revisar sus datos y Modificar Contraseña para actualizar su acceso. No comparta sus credenciales.</p></article>
          <article class="izzy-help-topic"><strong><i class="fas fa-headset mr-2"></i>Soporte técnico</strong><p>¿Necesita ayuda? Contacte a ES MULTISERVICIOS por WhatsApp. Describa el módulo y el mensaje mostrado, sin enviar contraseñas.</p></article>
        </div>
      </div>
      <div class="modal-footer"><a href="https://wa.me/50489136844" target="_blank" rel="noopener noreferrer" class="btn btn-success" data-izzy-payment-readonly-allowed="1"><i class="fab fa-whatsapp mr-1"></i> Solicitar soporte</a><button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-2" aria-hidden="true"></i>Cerrar</button></div>
    </div>
  </div>
</div>
<div class="modal fade izzy-standard-modal izzy-history-dialog" id="izzy-notifications-modal" tabindex="-1" role="dialog" aria-labelledby="izzy-notifications-title" aria-hidden="true" data-izzy-payment-readonly-allowed="1">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document"><div class="modal-content">
    <div class="modal-header">
      <div class="izzy-standard-heading">
        <span class="izzy-standard-heading-icon"><i class="far fa-bell" aria-hidden="true"></i></span>
        <div><h5 class="modal-title" id="izzy-notifications-title">Todas las notificaciones</h5>
          <p class="izzy-standard-subtitle">Consulta los avisos disponibles de tu cuenta.</p></div>
      </div>
      <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar" title="Cerrar"><i class="fas fa-times" aria-hidden="true"></i></button>
    </div>
    <div class="modal-body">
      <div class="izzy-notifications-empty" id="izzy-all-notifications-empty">
        <span><i class="far fa-bell" aria-hidden="true"></i></span>
        <h6>Sin notificaciones pendientes</h6>
        <p>Las novedades de tu cuenta aparecerán aquí.</p>
      </div>
      <div id="izzy-all-notification-items"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-2" aria-hidden="true"></i>Cerrar</button></div>
  </div></div>
</div>
<!--FIN MODAL LOGIN-->

<!--INICIO MODAL PARA EL INGRESO DE CUENTAS CONTABLES-->
<div class="modal fade" id="modalCuentascontables">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title">
                    <i class="fas fa-book mr-2"></i>
                    Registro de Cuentas Contables
                </h4>

                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <form class="FormularioAjax" id="formCuentasContables" action="" method="POST" data-form="" enctype="multipart/form-data">
                    <input type="hidden" required readonly id="cuentas_id" name="cuentas_id" />

                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="fas fa-info-circle mr-2"></i>
                                Información Básica
                            </h5>
                        </div>

                        <div class="card-body">    
                            <div class="form-row">
                                <div class="col-md-4 mb-3" style="display: none">
                                    <label for="cuenta_codigo">
                                        <i class="fas fa-barcode mr-1"></i>
                                        Código
                                    </label>

                                    <input type="text" id="cuenta_codigo" name="cuenta_codigo" placeholder="Código" class="form-control" maxlength="11" oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);">

                                    <small class="form-text text-muted">
                                        Código único de la cuenta contable
                                    </small>
                                </div>

                                <div class="col-md-12 mb-3">
                                    <label for="cuenta_nombre">
                                        <i class="fas fa-file-signature mr-1"></i>
                                        Nombre de Cuenta <span class="priority">*</span>
                                    </label>

                                    <input type="text" required id="cuenta_nombre" name="cuenta_nombre" placeholder="Nombre de la cuenta contable" class="form-control" maxlength="50" oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);">

                                    <small class="form-text text-muted">
                                        Nombre descriptivo de la cuenta contable.
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="fas fa-seedling mr-2"></i>
                                Clasificación Especial
                            </h5>
                        </div>

                        <div class="card-body">
                            <label for="es_inversion">
                                <i class="fas fa-seedling mr-1"></i>
                                Cuenta de inversión/reposición
                            </label>

                            <div class="cuenta-invest-box d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="cuenta-invest-title">Marcar como cuenta de inversión/reposición</div>
                                    <p class="cuenta-invest-help">
                                        Si activa esta opción, cualquier otra cuenta marcada como inversión se desmarcará automáticamente. Solo puede existir una.
                                    </p>
                                </div>

                                <label class="categoria-switch ml-3 mb-0">
                                    <input type="checkbox" id="es_inversion" name="es_inversion" value="1">
                                    <span class="categoria-slider"></span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="card" id="estado_cuentas_contables">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="fas fa-power-off mr-2"></i>
                                Estado de la Cuenta
                            </h5>
                        </div>

                        <div class="card-body">
                            <div class="custom-control custom-switch">
                                <input type="checkbox" class="custom-control-input" id="cuentas_activo" name="cuentas_activo" value="1" checked>
                                <label class="custom-control-label" for="cuentas_activo" id="label_cuentas_activo">Activo</label>

                                <small class="form-text text-muted">
                                    Active o desactive el estado de la cuenta contable en el sistema.
                                </small>
                            </div>
                        </div>
                    </div>
                    
                    <div class="RespuestaAjax"></div>
                </form>
            </div>

            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal" type="button">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>

                <button class="btn btn-success" type="submit" style="display: none;" id="reg_cuentas" form="formCuentasContables">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>

                <button class="btn btn-success" type="submit" style="display: none;" id="edi_cuentas" form="formCuentasContables">
                    <i class="fas fa-edit fa-lg mr-1"></i> Confirmar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL PARA EL INGRESO DE CUENTAS CONTABLES-->

<!--INICIO MODAL BUSQUEDA DE CUENTAS CONTABLES-->
<div class="modal fade" id="modal_buscar_cuentas_contables">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-search mr-2"></i> Buscar Cuentas Contables</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formulario_busqueda_cuentas_contables">
                    <!-- Sección de Resultados -->
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-list-alt mr-2"></i>Resultados de Búsqueda</h5>
                        </div>
                        <div class="card-body">
                            <div class="overflow-auto">
                                <table id="DatatableBusquedaCuentasContables" class="table table-header-gradient table-striped table-condensed table-hover" style="width:100%">
                                    <thead>
                                        <tr>
                                            <th><i class="fas fa-check-circle mr-1"></i> Seleccione</th>
                                            <th><i class="fas fa-barcode mr-1"></i> Código</th>
                                            <th><i class="fas fa-file-signature mr-1"></i> Nombre</th>
                                        </tr>
                                    </thead>
                                </table>
                            </div>
                            <small class="form-text text-muted">Seleccione una cuenta contable de la lista</small>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL BUSQUEDA DE CUENTAS CONTABLES-->

<!-- MODAL REGISTRAR USUARIOS -->
<div class="modal fade" id="modal_registrar_usuarios">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title">Registro de Usuario del Sistema</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formUsers" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="usuarios_id" name="usuarios_id">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['token_sd'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" id="server_customers_id" name="server_customers_id">
                    <input type="hidden" id="es_nuevo_colaborador" name="es_nuevo_colaborador" value="0">
                    
                    <!-- Pestañas para selección de colaborador -->
                    <div class="card mb-4">
                        <div class="card-header bg-secondary text-white">
                            <h5 class="mb-0">Selección del Colaborador</h5>
                        </div>
                        <div class="card-body">
                            <ul class="nav nav-tabs" id="myTab" role="tablist">
                                <li class="nav-item">
                                    <a class="nav-link active" id="existente-tab" data-toggle="tab" href="#existente" role="tab">
                                        <i class="fas fa-users"></i> Colaboradores Existentes
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link" id="nuevo-tab" data-toggle="tab" href="#nuevo" role="tab">
                                        <i class="fa-solid fa-user-plus"></i> Registrar Nuevo Colaborador
                                    </a>
                                </li>
                            </ul>
                            
                            <div class="tab-content mt-3" id="myTabContent">
                                <!-- Pestaña Colaborador Existente -->
                                <div class="tab-pane fade show active" id="existente" role="tabpanel">
                                    <div class="form-group">
                                        <label for="colaboradores_id">Buscar Colaborador <span class="priority">*</span></label>
                                        <select id="colaboradores_id" name="colaboradores_id" class="form-control izzy-select2" data-width="100%" title="Seleccione un colaborador de la lista" data-placeholder="Seleccione un colaborador de la lista">
                                        </select>
                                        <small class="form-text text-muted">Seleccione un colaborador existente para asignarle credenciales de usuario</small>
                                    </div>
                                        
                                    <!-- Información del colaborador seleccionado -->
                                    <div class="card border-light" id="info_colaborador" style="display: none;">
                                        <div class="card-header bg-light">
                                            <h6 class="mb-0">Información del Colaborador Seleccionado</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="row">
                                                <div class="col-md-4">
                                                    <p><strong>Nombre:</strong> <span id="info_nombre"></span></p>
                                                </div>
                                                <div class="col-md-4">
                                                    <p><strong>Identidad:</strong> <span id="info_identidad"></span></p>
                                                </div>
                                                <div class="col-md-4">
                                                    <p><strong>Teléfono:</strong> <span id="info_telefono"></span></p>
                                                </div>
                                            </div>
                                            <div class="row">
                                                <div class="col-md-4">
                                                    <p><strong>Fecha Ingreso:</strong> <span id="info_fecha_ingreso"></span></p>
                                                </div>
                                                <div class="col-md-4">
                                                    <p><strong>Estado:</strong> <span id="info_estado"></span></p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Pestaña Nuevo Colaborador -->
                                <div class="tab-pane fade" id="nuevo" role="tabpanel">
                                    <div class="form-group">
                                        <label for="nombre_colaborador">Nombre Completo</label>
                                        <input type="text" class="form-control" id="nombre_colaborador" name="nombre_colaborador">
                                        <small class="form-text text-muted">Nombre completo del nuevo colaborador</small>
                                    </div>

                                    <div class="form-row">
                                        <div class="col-md-6 form-group">
                                            <label for="identidad_colaborador">Identidad</label>
                                            <input type="text" class="form-control" id="identidad_colaborador" name="identidad_colaborador">
                                            <small class="form-text text-muted">Número de identificación personal</small>
                                        </div>
                                        <div class="col-md-6 form-group">
                                            <label for="telefono_colaborador">Teléfono</label>
                                            <input type="text" class="form-control" id="telefono_colaborador" name="telefono_colaborador">
                                            <small class="form-text text-muted">Número de contacto</small>
                                        </div>
                                    </div>

                                    <div class="form-row">
                                        <div class="col-md-6 form-group">
                                            <label for="fecha_ingreso_colaborador">Fecha Ingreso <span class="priority">*</span></label>
                                            <input type="date" class="form-control" id="fecha_ingreso_colaborador" name="fecha_ingreso_colaborador">
                                            <small class="form-text text-muted">Fecha de ingreso a la empresa</small>
                                        </div>
                                        <div class="col-md-6 form-group">
                                            <label for="puesto_colaborador">Puesto</label>
                                            <select class="form-control izzy-select2" id="puesto_colaborador" name="puesto_colaborador" 
 title="Seleccione un puesto" data-placeholder="Seleccione un puesto">
                                            </select>
                                            <small class="form-text text-muted">Cargo o posición del colaborador</small>
                                            <button type="button" class="btn btn-sm btn-outline-primary mt-2" id="btnNuevoPuesto">
                                                <i class="fas fa-plus-circle mr-1"></i> Agregar Nuevo Puesto
                                            </button>                                            
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Credenciales de Usuario -->
                    <div class="card border-primary mb-3">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">Credenciales de Acceso al Sistema</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-6 form-group">
                                    <label for="correo_usuario">Correo Electrónico <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <input type="email" class="form-control" id="correo_usuario" name="correo_usuario" required>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Será utilizado como nombre de usuario para iniciar sesión</small>
                                </div>
                                <div class="col-md-3 form-group">
                                    <label for="empresa_usuario">Empresa Asignada <span class="priority">*</span></label>
                                    <select id="empresa_usuario" name="empresa_usuario" class="form-control izzy-select2" 
 title="Seleccione una empresa" required data-placeholder="Seleccione una empresa">
                                    </select>
                                    <small class="form-text text-muted">Empresa principal del usuario</small>
                                </div>
                                <div class="col-md-3 form-group">
                                    <label for="privilegio_id">Nivel de Privilegio <span class="priority">*</span></label>
                                    <select id="privilegio_id" name="privilegio_id" class="form-control izzy-select2" 
 title="Seleccione un privilegio" required data-placeholder="Seleccione un privilegio">
                                    </select>
                                    <small class="form-text text-muted">Determina el nivel de acceso en el sistema</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-6 form-group">
                                    <label for="tipo_user">Tipo de Permisos <span class="priority">*</span></label>
                                    <select id="tipo_user" name="tipo_user" class="form-control izzy-select2" 
 title="Seleccione permisos" required data-placeholder="Seleccione permisos">
                                    </select>
                                    <small class="form-text text-muted">Define las funciones específicas disponibles</small>
                                </div>
                                <div class="col-md-6 form-group">
                                    <label>Estado de la Cuenta</label>
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="estado_usuario" name="estado_usuario" checked>
                                        <label class="custom-control-label" for="estado_usuario" id="label_usuarios_activo">Activo</label>
                                    </div>
                                    <small class="form-text text-muted">Habilite o deshabilite el acceso al sistema</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="RespuestaAjax"></div>  
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg"></i> Cancelar
                </button>
                <button type="submit" class="btn btn-success" id="reg_usuario" form="formUsers" style="display: none;">
                    <i class="fas fa-save fa-lg"></i> Registrar Usuario
                </button>
                <button type="submit" class="btn btn-success" id="edi_usuario" form="formUsers" style="display: none;">
                    <i class="fas fa-sync-alt fa-lg"></i> Actualizar Usuario
                </button>
            </div>
        </div>
    </div>
</div>

<!--INICIO MODAL PUESTO-->
<div class="modal fade" id="modal_registrar_puestos">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title">Registro de Puestos</h4> <!-- Icono removido del título -->
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formPuestos" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="puestos_id" name="puestos_id" class="form-control">   
                    
                    <!-- Sección de Información del Puesto -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">Información del Puesto</h5> <!-- Icono removido -->
                        </div>
                        <div class="card-body">                           
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="puesto"><i class="fas fa-briefcase mr-1"></i>Nombre del Puesto <span class="priority">*</span></label>
                                    <input type="text" class="form-control" id="puesto" name="puesto" placeholder="Nombre del puesto" required>          
                                    <small class="form-text text-muted">Ingrese el nombre completo del puesto</small>
                                </div>        
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Estado -->
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">Estado del Puesto</h5> <!-- Icono removido -->
                        </div>
                        <div class="card-body">
                            <div class="custom-control custom-switch">
                                <input type="checkbox" class="custom-control-input" id="puestos_activo" name="puestos_activo" checked>
                                <label class="custom-control-label" for="puestos_activo"><i class="fas fa-check-circle mr-1"></i>Puesto Activo</label>
                            </div>
                            <small class="form-text text-muted">Active o desactive el puesto en el sistema</small>
                        </div>
                    </div>
                    
                    <div class="RespuestaAjax"></div>  
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="reg_puestos" form="formPuestos">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="edi_puestos" form="formPuestos">
                    <i class="fas fa-edit fa-lg mr-1"></i> Confirmar
                </button>                  
            </div>            
        </div>
    </div>
</div>
<!--FIN MODAL PUESTO-->

<!-- MODAL PARA BUSCAR COLABORADORES -->
<div class="modal fade" id="modal_buscar_colaboradores">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Buscar Colaborador</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <div class="input-group">
                        <input type="text" class="form-control" id="buscar_colaborador_input" placeholder="Buscar por nombre, identidad o teléfono">
                        <div class="input-group-append">
                            <button class="btn btn-primary" type="button" id="btn_buscar_colaborador">
                                <i class="fas fa-search"></i> Buscar
                            </button>
                        </div>
                    </div>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-bordered table-striped" id="tabla_colaboradores">
                        <thead>
                            <tr>
                                <th>Nombre</th>
                                <th>Identidad</th>
                                <th>Teléfono</th>
                                <th>Acción</th>
                            </tr>
                        </thead>
                        <tbody id="resultados_colaboradores">
                            <!-- Resultados de búsqueda se cargarán aquí -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>

<!--INICIO MODAL BUSQUEDA DE COLABORADORES-->
<div class="modal fade" id="modal_buscar_colaboradores_usuarios">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Buscar Colaboradores</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="container"></div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formulario_busqueda_coloboradores">
                    <div class="form-group">
                        <div class="col-md-12">
                            <div class="overflow-auto">
                                <table id="DatatableColaboradoresBusqueda"
                                    class="table table-header-gradient table-striped table-condensed table-hover" style="width:100%">
                                    <thead>
                                        <tr>
                                            <th>Seleccione</th>
                                            <th>Nombre</th>
                                            <th>Identidad</th>
                                        </tr>
                                    </thead>
                                </table>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL BUSQUEDA DE COLABORADORES-->

<!--INICIO MODAL BUSQUEDA DE CLIENTES EN FACTURACION-->
<div class="modal fade fm-modal" id="modal_buscar_clientes_facturacion" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header fm-modal-header">
        <div>
          <h4 class="modal-title mb-0">Buscar Clientes</h4>
          <small>Seleccione un cliente existente o registre uno nuevo.</small>
        </div>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body fm-modal-body">
        <form class="FormularioAjax fm-form" id="formulario_busqueda_clientes_facturacion">
          <div class="fm-directory-card">
<div class="fm-list-toolbar">
  <div class="fm-toolbar-left"><button type="button" id="btnActualizarClientesFm" class="btn table_actualizar btn-secondary ocultar btn-sm mr-2 mb-2"><i class="fas fa-sync-alt mr-1"></i>Actualizar</button><button type="button" id="btnNuevoClienteFm" class="btn table_crear btn-primary ocultar btn-sm mr-2 mb-2"><i class="fas fa-plus mr-1"></i>Ingresar</button></div>
  <div class="fm-toolbar-right">
    <label class="fm-page-size">Mostrar
      <select id="clientesFacturaPageSize" class="form-control form-control-sm fm-page-size-select izzy-select2">
        <option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option>
      </select>
      registros
    </label>
    <div class="btn-group btn-group-sm fm-view-switch" role="group" aria-label="Tipo de vista">
      <button type="button" class="btn btn-outline-secondary fm-view-btn active" data-list="clientesFactura" data-view="detalle" title="Vista detalle"><i class="fas fa-list"></i></button>
      <button type="button" class="btn btn-outline-secondary fm-view-btn" data-list="clientesFactura" data-view="miniatura" title="Vista miniatura"><i class="fas fa-th-large"></i></button>
    </div>
    <div class="fm-search-wrap">
      <i class="fas fa-search"></i>
      <input type="search" id="clientesFacturaSearch" class="form-control form-control-sm" placeholder="Buscar..." autocomplete="off">
      <button type="button" class="fm-search-clear" data-list="clientesFactura" title="Limpiar búsqueda"><i class="fas fa-times"></i></button>
    </div>
  </div>
</div>
<div id="clientesFacturaListado" class="fm-listado" data-list="clientesFactura"></div>
<div class="fm-list-footer">
  <span id="clientesFacturaInfo" class="fm-list-info">0 registros</span>
  <div id="clientesFacturaPaginacion" class="fm-pagination"></div>
</div></div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="payment-nc-history-footer-btn" data-dismiss="modal"><i class="fas fa-times mr-1"></i>Cerrar</button>
      </div>
    </div>
  </div>
</div>
<!--FIN MODAL BUSQUEDA DE CLIENTES EN FACTURACION-->

<!--INICIO MODAL CAMBIAR CONTRASEÑA -->
<?php $_SESSION['izzy_password_csrf'] ??= bin2hex(random_bytes(32)); ?>
<div class="modal fade izzy-standard-modal izzy-standard-modal-md" id="ModalContraseña" tabindex="-1" aria-labelledby="ModalContraseña-title">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <div class="izzy-standard-heading"><span class="izzy-standard-heading-icon"><i class="fas fa-key" aria-hidden="true"></i></span><div><h4 class="modal-title" id="ModalContraseña-title">Cambiar contraseña</h4><p class="izzy-standard-subtitle">Confirma tu identidad y protege el acceso.</p></div></div>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <form id="form-cambiarcontra" method="POST" action="<?= htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') ?>ajax/modificarContrasenaAjax.php" autocomplete="off">
                    <div class="izzy-password-layout">
                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['izzy_password_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                        <div class="form-row account-card account-password-fields"><div class="col-12 mb-3">
                        <div class="account-section-heading"><span><i class="fas fa-lock"></i></span><div><strong>Seguridad de la cuenta</strong><p>En un campo de contraseña, presiona F2 para mostrarla u ocultarla.</p></div></div><label class="required" for="contranaterior">Contraseña actual</label>
                        <div class="input-group">
                            <input type="password" class="form-control" name="contranaterior" id="contranaterior" autocomplete="current-password" required>
                            <div class="input-group-append"><button type="button" class="btn btn-primary btn-toggle-password" aria-pressed="false" id="show_password1" data-password-for="contranaterior" aria-label="Mostrar u ocultar contraseña actual" title="Mostrar u ocultar contraseña actual"><i id="icon1" class="fas fa-eye" aria-hidden="true"></i></button></div>
                        </div>
                    </div><div class="col-12 mb-3">
                        <label class="required" for="nuevacontra">Contraseña nueva</label>
                        <div class="input-group">
                            <input type="password" class="form-control" name="nuevacontra" id="nuevacontra" autocomplete="new-password" required>
                            <div class="input-group-append"><button type="button" class="btn btn-primary btn-toggle-password" aria-pressed="false" id="show_password2" data-password-for="nuevacontra" aria-label="Mostrar u ocultar contraseña nueva" title="Mostrar u ocultar contraseña nueva"><i id="icon2" class="fas fa-eye" aria-hidden="true"></i></button></div>
                        </div>
                    </div><div class="col-12 mb-3">
                        <label class="required" for="repcontra">Confirmar contraseña</label>
                        <div class="input-group">
                            <input type="password" class="form-control" name="repcontra" id="repcontra" autocomplete="new-password" required>
                            <div class="input-group-append"><button type="button" class="btn btn-primary btn-toggle-password" aria-pressed="false" id="show_password3" data-password-for="repcontra" aria-label="Mostrar u ocultar confirmar contraseña" title="Mostrar u ocultar confirmar contraseña"><i id="icon3" class="fas fa-eye" aria-hidden="true"></i></button></div>
                        </div><small id="izzy-password-match" role="status"></small>
                    </div>
                    <div class="col-12 mb-3" id="izzy-password-factor" hidden>
                        <label class="required" for="izzy-password-code">Código de tu autenticador</label>
                        <input type="text" class="form-control" name="factor" id="izzy-password-code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" disabled>
                    </div></div>
                        <div class="izzy-password-requirements"><div class="account-section-heading"><span><i class="fas fa-shield-alt" aria-hidden="true"></i></span><div><strong>Requisitos de seguridad</strong><p>Completa los cinco requisitos de protección.</p></div></div><div class="account-progress" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>
                            <div id="mensaje_cambiar_contra" aria-live="polite">0 de 5 requisitos cumplidos</div><ul title="La contraseña debe cumplir con todas estas características" id="list">
                                        <li id="mayus"><i class="fas fa-check-circle mr-1"></i> Una mayúscula</li>
                                        <li id="special"><i class="fas fa-check-circle mr-1"></i> Un símbolo</li>
                                        <li id="numbers"><i class="fas fa-check-circle mr-1"></i> Números</li>
                                        <li id="lower"><i class="fas fa-check-circle mr-1"></i> Minúsculas</li>
                                        <li id="len"><i class="fas fa-check-circle mr-1"></i> Al menos 8 caracteres</li>
                                    </ul><p class="account-context"><i class="fas fa-info-circle" aria-hidden="true"></i> Usa una contraseña exclusiva para tu cuenta de IZZY.</p>
                        </div>
                        <div class="RespuestaAjax"></div>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button class="btn btn-success" type="submit" id="Modalcambiarcontra_Edit" form="form-cambiarcontra">
                    <i class="fas fa-save fa-lg mr-1"></i> Cambiar contraseña
                </button>

                <button class="btn btn-danger order-first" type="button" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL CAMBIAR CONTRASEÑA -->

<!--INICIO MODAL PAGOS COMPRAS---->
<div class="modal fade" id="modal_pagosPurchase">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Método de pago</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">

                <div class="row justify-content-center">
                    <div class="col-lg-12 col-12">
                        <div class="card card0">
                            <div class="d-flex" id="wrapper">
                                <!-- Sidebar -->
                                <!--<div class="bg-light border-right" id="sidebar-wrapper">
                                    <div class="sidebar-heading pt-5 pb-4"><strong>Método de pago</strong></div>
                                    <div class="list-group list-group-flush">

                                        <a data-toggle="tab" href="#menu1Purchase" id="tab1Purchase"
                                            class="tabs list-group-item bg-light active1">
                                            <div class="list-div my-2">
                                                <div class="fas fa-money-bill-alt fa-lg"></div> &nbsp;&nbsp; Efectivo
                                            </div>
                                        </a>
                                        <!--<a data-toggle="tab" href="#menu2Purchase" id="tab2Purchase"
                                            class="tabs list-group-item">
                                            <div class="list-div my-2">
                                                <div class="far fa-credit-card fa-lg"></div> &nbsp;&nbsp; Tarjeta
                                            </div>
                                        </a>
                                        <a data-toggle="tab" href="#menu3Purchase" id="tab3Purchase"
                                            class="tabs list-group-item bg-light">
                                            <div class="list-div my-2">
                                                <div class="fas fa-exchange-alt fa-lg"></div> &nbsp;&nbsp; Transferencia
                                            </div>
                                        </a>
                                        <a data-toggle="tab" href="#menu4Purchase" id="tab4Purchase"
                                            class="tabs list-group-item bg-light">
                                            <div class="list-div my-2">
                                                <div class="fas fa-money-check fa-lg"></div> &nbsp;&nbsp; Cheque
                                            </div>
                                        </a>
                                        <div class="container mt-md-0" id="GrupoPagosMultiples" style="display: none;">
                                            <p class="mb-0 mt-3">Pagos Multiples:</p>
                                            <label class="switch mb-2" data-toggle="tooltip" data-placement="top">
                                                <input type="checkbox" id="pagos_multiples_switch"
                                                    name="pagos_multiples_switch" value="0">
                                                <div class="slider round"></div>
                                            </label>
                                            <span class="question mb-2 label_pagos_multiples"
                                                id="label_pagos_multiples"></span>
                                        </div>-->

                            </div>
                            <!-- </div> Page Content -->
                            <div id="page-content-wrapper">
                                <div class="row pt-3" id="border-btm">
                                    <div class="col-2" style="display: none;">
                                        <i id="menu-toggle1Purchase"
                                            class="fas fa-angle-double-left fa-2x menu-toggle1"></i>
                                        <i id="menu-toggle2Purchase"
                                            class="fas fa-angle-double-right fa-2x menu-toggle2"></i>
                                    </div>
                                    <div class="col-10">
                                        <div class="row justify-content-right">
                                            <div class="col-12">
                                                <p class="mb-0 mr-4 mt-4 text-right" id="customer-name-Purchase">
                                                </p>
                                                <input type="hidden" name="customer_bill_pay" id="customer_Purchase_pay"
                                                    placeholder="0.00">
                                            </div>
                                        </div>
                                        <div class="row justify-content-right">
                                            <div class="col-12">
                                                <p class="mb-0 mr-4 text-right color-text-white"><b>Pagar</b> <span
                                                        class="top-highlight" id="Purchase-pay"></span> </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="tab-content" style="height: auto; overflow-y:auto;">
                                    <div id="menu1Purchase" class="tab-pane in active">
                                        <div class="row justify-content-center">
                                            <div class="col-11">
                                                <div class="form-card">
                                                    <h3 class="mt-0 mb-4 text-center">Ingrese detalles del Pago</h3>
                                                    <form class="FormularioAjax" id="formEfectivoPurchase"
                                                        action="<?php echo SERVERURL; ?>ajax/addPagoComprasEfectivoAjax.php"
                                                        method="POST" data-form="save" autocomplete="off"
                                                        enctype="multipart/form-data">
                                                        <div class="row">
                                                            <div class="col-12">
                                                                <div class="input-group">
                                                                    <label for="fecha_compras_efectivo">Fecha</label>
                                                                    <input type="date" name="fecha_compras_efectivo"
                                                                        id="fecha_compras_efectivo" class="inputfield"
                                                                        value="<?php echo date('Y-m-d'); ?>">
                                                                </div>
                                                            </div>
                                                            <div class="col-12">
                                                                <label>Método de Pago</label>
                                                                <div class="input-group">
                                                                    <select id="metodopago_efectivo_compras"
 name="metodopago_efectivo_compras"
 class="col-12 izzy-select2"
 data-width="100%"
 title="Método de Pago" required data-placeholder="Método de Pago">
                                                                    </select>
                                                                </div>
                                                            </div>
                                                            <div class="col-12">
                                                                <div class="input-group">
                                                                    <label for="monto_efectivo">Pago</label>
                                                                    <input type="hidden" class="multiple_pago"
                                                                        name="multiple_pago" value="0">
                                                                    <input type="hidden" name="compras_id_efectivo"
                                                                        id="compras_id_efectivo"
                                                                        placeholder="Compra Codigo">
                                                                    <input type="hidden" name="monto_efectivoPurchase"
                                                                        id="monto_efectivoPurchase" placeholder="0.00">
                                                                    <input type="text" name="efectivo_Purchase"
                                                                        id="efectivo_Purchase" class="inputfield"
                                                                        placeholder="0.00" step="0.01">
                                                                    <input type="hidden" name="tipo_factura"
                                                                        id="tipo_purchase_efectivo" value="1">

                                                                </div>
                                                            </div>
                                                            <div class="col-12" id="grupo_cambio_compras">
                                                                <div class="input-group">
                                                                    <label for="cambio_efectivo">Cambio</label>
                                                                    <input type="number" readonly
                                                                        name="cambio_efectivoPurchase"
                                                                        id="cambio_efectivoPurchase" class="inputfield"
                                                                        step="0.01" placeholder="0.00">
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-12">
                                                                <label>Quien Paga</label>
                                                                <div class="input-group">
                                                                    <select id="usuario_efectivo_compras"
 name="usuario_efectivo_compras"
 class="col-12 izzy-select2"
 data-width="100%"
 title="Usuario que Paga" data-placeholder="Usuario que Paga">
                                                                    </select>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-md-12">
                                                                <input type="submit" value="Efectuar Pago"
                                                                    id="pago_efectivo"
                                                                    class="mt-3 btn btn-info placeicon"
                                                                    form="formEfectivoPurchase">
                                                            </div>
                                                        </div>
                                                        <div class="RespuestaAjax"></div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div id="menu2Purchase" class="tab-pane" style="display: none;">
                                        <div class="row justify-content-center">
                                            <div class="col-11">
                                                <div class="form-card">
                                                    <h3 class="mt-0 mb-4 text-center">Ingrese detalles de la Tarjeta
                                                    </h3>
                                                    <form class="FormularioAjax" id="formTarjetaPurchase" method="POST"
                                                        data-form="save"
                                                        action="<?php echo SERVERURL; ?>ajax/addPagoComprasTarjetaAjax.php"
                                                        autocomplete="off" enctype="multipart/form-data">
                                                        <div class="row">
                                                            <div class="col-12">
                                                                <div class="input-group">
                                                                    <label for="fecha_compras_tarjeta">Fecha</label>
                                                                    <input type="date" name="fecha_compras_tarjeta"
                                                                        id="fecha_compras_tarjeta" class="inputfield"
                                                                        value="<?php echo date('Y-m-d'); ?>">
                                                                </div>
                                                            </div>
                                                            <div class="col-12">
                                                                <div class="input-group">
                                                                    <label>Número de Tarjeta</label>
                                                                    <input type="hidden" class="multiple_pago"
                                                                        name="multiple_pago" value="0">
                                                                    <input type="hidden" name="compras_id_tarjeta"
                                                                        id="compras_id_tarjeta"
                                                                        placeholder="Compra Codigo">
                                                                    <input type="text" id="cr_Purchase"
                                                                        name="cr_Purchase" class="inputfield"
                                                                        placeholder="XXXX">
                                                                    <input type="hidden" name="monto_efectivoPurchase"
                                                                        id="monto_efectivoPurchase" placeholder="0.00">
                                                                    <input type="hidden" name="monto_efectivo_tarjeta"
                                                                        id="monto_efectivo_tarjeta" class="inputfield"
                                                                        step="0.01" placeholder="0.00"
                                                                        data-toggle="tooltip" data-placement="top"
                                                                        title="Ingrese el monto">
                                                                    <input type="hidden" name="tipo_factura"
                                                                        id="tipo_purchase_efectivo" value="1">
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-6">
                                                                <div class="input-group">
                                                                    <label> Fecha de Expiración</label>
                                                                    <input type="text" name="exp" id="exp"
                                                                        class="mask inputfield" placeholder="MM/YY">
                                                                </div>
                                                            </div>
                                                            <div class="col-6">
                                                                <div class="input-group">
                                                                    <label>Número Aprobación</label>
                                                                    <input type="text" name="cvcpwd" id="cvcpwd"
                                                                        class="placeicon inputfield">
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-12">
                                                                <label>Quien Paga</label>
                                                                <div class="input-group">
                                                                    <select id="usuario_tarjeta_compras"
 name="usuario_tarjeta_compras"
 class="col-12 izzy-select2"
 data-width="100%"
 title="Usuario que Paga" data-placeholder="Usuario que Paga">
                                                                    </select>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-md-12">
                                                                <input type="submit" value="Efectuar Pago"
                                                                    id="pago_tarjeta"
                                                                    class="mt-3 btn btn-info placeicon"
                                                                    form="formTarjetaPurchase">
                                                            </div>
                                                        </div>
                                                        <div class="RespuestaAjax"></div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div id="menu3Purchase" class="tab-pane" style="display: none;">
                                        <div class="row justify-content-center">
                                            <div class="col-11">
                                                <div class="form-card">
                                                    <h3 class="mt-0 mb-4 text-center">Ingrese detalles de la
                                                        Transferencia</h3>
                                                    <form class="FormularioAjax" id="formTransferenciaPurchase"
                                                        method="POST" data-form="save"
                                                        action="<?php echo SERVERURL; ?>ajax/addPagoComprasTransferenciaAjax.php"
                                                        autocomplete="off" enctype="multipart/form-data">
                                                        <div class="row">
                                                            <div class="col-12">
                                                                <div class="input-group">
                                                                    <label
                                                                        for="fecha_compras_transferencia">Fecha</label>
                                                                    <input type="date"
                                                                        name="fecha_compras_transferencia"
                                                                        id="fecha_compras_transferencia"
                                                                        class="inputfield"
                                                                        value="<?php echo date('Y-m-d'); ?>">
                                                                </div>
                                                            </div>
                                                            <div class="col-12">
                                                                <label>Banco</label>
                                                                <div class="input-group">
                                                                    <input type="hidden" name="compras_id_transferencia"
                                                                        id="compras_id_transferencia"
                                                                        placeholder="Compra Codigo">
                                                                    <select id="bk_nm" name="bk_nm" required
 class="col-12 izzy-select2"
 data-width="100%"
 title="banco" data-placeholder="banco">
                                                                    </select>
                                                                    <input type="hidden" class="multiple_pago"
                                                                        name="multiple_pago" value="0">
                                                                    <input type="hidden" name="compras_importe_transferencia"
                                                                        id="comporas_importe_transferencia"
                                                                        class="inputfield mt-5" step="0.01"
                                                                        placeholder="0.00" data-toggle="tooltip"
                                                                        data-placement="top" title="Ingrese el monto">
                                                                    <input type="hidden" name="monto_efectivoPurchase"
                                                                        id="monto_efectivoPurchase" placeholder="0.00">
                                                                    <input type="hidden" name="tipo_factura"
                                                                        id="tipo_purchase_efectivo" value="1">

                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-12">
                                                                <div class="input-group">
                                                                    <label>Número de Autorización</label>
                                                                    <input type="text" name="ben_nm" id="ben_nm"
                                                                        class="inputfield"
                                                                        placeholder="Número de Autorización">
                                                                </div>
                                                            </div>
                                                            <div class="col-12" style="display: none;">
                                                                <div class="input-group">
                                                                    <input type="text" name="scode"
                                                                        placeholder="ABCDAB1S" class="placeicon"
                                                                        minlength="8" maxlength="11">
                                                                    <label>SWIFT CODE</label>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-12">
                                                                <label>Quien Paga</label>
                                                                <div class="input-group">
                                                                    <select id="usuario_transferencia_compras"
 name="usuario_transferencia_compras"
 class="col-12 izzy-select2"
 data-width="100%"
 title="Usuario que Paga" data-placeholder="Usuario que Paga">
                                                                    </select>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-md-12">
                                                                <input type="submit" value="Efectuar Pago"
                                                                    id="pago_transferencia"
                                                                    class="mt-3 btn btn-info placeicon"
                                                                    form="formTransferenciaPurchase">
                                                            </div>
                                                        </div>
                                                        <div class="RespuestaAjax"></div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div id="menu4Purchase" class="tab-pane" style="display: none;">
                                        <div class="row justify-content-center">
                                            <div class="col-11">
                                                <div class="form-card">
                                                    <h3 class="mt-0 mb-4 text-center">Ingrese detalles del Cheque
                                                    </h3>
                                                    <form class="FormularioAjax" id="formChequePurchase" method="POST"
                                                        data-form="save"
                                                        action="<?php echo SERVERURL; ?>ajax/addPagoComprasChequeAjax.php"
                                                        autocomplete="off" enctype="multipart/form-data">
                                                        <div class="row">
                                                            <div class="col-12">
                                                                <div class="input-group">
                                                                    <label for="fecha_compras_cheque">Fecha</label>
                                                                    <input type="date" name="fecha_compras_cheque"
                                                                        id="fecha_compras_cheque" class="inputfield"
                                                                        value="<?php echo date('Y-m-d'); ?>">
                                                                </div>
                                                            </div>
                                                            <div class="col-12">
                                                                <label>Banco</label>
                                                                <div class="input-group">
                                                                    <input type="hidden" name="compras_id_cheque"
                                                                        id="compras_id_cheque">
                                                                    <select id="bk_nm_chk" name="bk_nm_chk" required
 class="col-12 izzy-select2"
 data-width="100%"
 title="banco" data-placeholder="banco">
                                                                    </select>
                                                                    <input type="hidden" class="multiple_pago"
                                                                        name="multiple_pago" value="0">
                                                                    <input type="number" name="importe_cheque"
                                                                        id="importe_cheque" class="inputfield mt-5"
                                                                        step="0.01" placeholder="0.00"
                                                                        data-toggle="tooltip" data-placement="top"
                                                                        title="Ingrese el monto">
                                                                    <input type="hidden" name="tipo_factura"
                                                                        id="tipo_purchase_efectivo" value="1">
                                                                    <input type="hidden" name="monto_efectivoPurchase"
                                                                        id="monto_efectivoPurchase" placeholder="0.00">
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-12">
                                                                <div class="input-group">
                                                                    <label>Número de Cheque</label>
                                                                    <input type="text" name="check_num" id="check_num"
                                                                        class="inputfield"
                                                                        placeholder="Número de Cheque">
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-12">
                                                                <label>Quien Paga</label>
                                                                <div class="input-group">
                                                                    <select id="usuario_cheque_compras"
 name="usuario_cheque_compras"
 class="col-12 izzy-select2"
 data-width="100%"
 title="Usuario que Paga" data-placeholder="Usuario que Paga">
                                                                    </select>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-md-12">
                                                                <input type="submit" value="Efectuar Pago"
                                                                    id="pago_transferencia"
                                                                    class="mt-3 btn btn-info placeicon"
                                                                    form="formChequePurchase">
                                                            </div>
                                                        </div>
                                                        <div class="RespuestaAjax"></div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


        </div>
    </div>
</div>
</div>
<!--FIN MODAL PAGOS COMPRAS-->

<!--INICIO MODAL PAGOS FACTURACION---->
<div class="modal fade" id="modal_pagos">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Método de pago</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row justify-content-center">
                    <div class="col-lg-12 col-12">
                        <div class="card card0">
                            <div class="d-flex" id="wrapper">
                                <!-- Sidebar -->
                                <div class="bg-light border-right" id="sidebar-wrapper"
                                    style="scroll-behavior: smooth;">
                                    <div class="sidebar-heading pt-5 pb-4"><strong>Método de pago</strong></div>
                                    <div class="list-group list-group-flush">

                                        <a data-toggle="tab" href="#menu1" id="tab1"
                                            class="tabs list-group-item bg-light active1">
                                            <div class="list-div my-2">
                                                <div class="fas fa-money-bill-alt fa-lg"></div> &nbsp;&nbsp; Efectivo
                                            </div>
                                        </a>
                                        <a data-toggle="tab" href="#menu2" id="tab2" class="tabs list-group-item">
                                            <div class="list-div my-2">
                                                <div class="far fa-credit-card fa-lg"></div> &nbsp;&nbsp; Tarjeta
                                            </div>
                                        </a>
                                        <a data-toggle="tab" href="#menu3" id="tab3"
                                            class="tabs list-group-item bg-light">
                                            <div class="list-div my-2">
                                                <div class="fas fa-exchange-alt fa-lg"></div> &nbsp;&nbsp; Transferencia
                                            </div>
                                        </a>
                                        <a data-toggle="tab" href="#menu4" id="tab4"
                                            class="tabs list-group-item bg-light">
                                            <div class="list-div my-2">
                                                <div class="fas fa-money-check fa-lg"></div> &nbsp;&nbsp; Cheque
                                            </div>
                                        </a>
                                        <div class="container mt-md-0">
                                            <p class="mb-0 mt-3">Imprimir Comprobante de Entrega:</p>
                                            <label class="switch mb-2" data-toggle="tooltip" data-placement="top">
                                                <input type="checkbox" id="" name="comprobante_print_switch" value="0">
                                                <div class="slider round"></div>
                                            </label>
                                            <span class="question mb-2" id="label_print_comprobant"></span>
                                        </div>
                                        <div class="container mt-md-0" id="GrupoPagosMultiplesFacturas">
                                            <p class="mb-0 mt-3">Pagos Multiples:</p>
                                            <label class="switch mb-2" data-toggle="tooltip" data-placement="top">
                                                <input type="checkbox" id="pagos_multiples_switch"
                                                    name="pagos_multiples_switch" value="0">
                                                <div class="slider round"></div>
                                            </label>
                                            <span class="question mb-2" id="label_pagos_multiples"></span>
                                        </div>
                                    </div>
                                </div>
                                <!-- Page Content -->
                                <div id="page-content-wrapper" style="scroll-behavior: smooth;">
                                    <div class="row pt-3" id="border-btm">
                                        <div class="col-2">
                                            <i id="menu-toggle1"
                                                class="fas fa-angle-double-left fa-2x menu-toggle1"></i>
                                            <i id="menu-toggle2"
                                                class="fas fa-angle-double-right fa-2x menu-toggle2"></i>
                                        </div>
                                        <div class="col-10">
                                            <div class="row justify-content-right">
                                                <div class="col-12">
                                                    <p class="mb-0 mr-4 mt-4 text-right" id="customer-name-bill"></p>
                                                    <input type="hidden" name="customer_bill_pay" id="customer_bill_pay"
                                                        placeholder="0.00">
                                                </div>
                                            </div>
                                            <div class="row justify-content-right">
                                                <div class="col-12">
                                                    <p class="mb-0 mr-4 text-right color-text-white"><b>Pagar</b> <span
                                                            class="top-highlight" id="bill-pay"></span> </p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="tab-content">
                                        <div id="menu1" class="tab-pane in active">
                                            <div class="row justify-content-center">
                                                <div class="col-11">
                                                    <div class="form-card">
                                                        <h3 class="mt-0 mb-4 text-center">Ingrese detalles del Pago</h3>
                                                        <form class="FormularioAjax" id="formEfectivoBill"
                                                            action="<?php echo SERVERURL; ?>ajax/addPagoFacturasEfectivoAjax.php"
                                                            method="POST" data-form="save" autocomplete="off"
                                                            enctype="multipart/form-data">
                                                            <div class="row">
                                                                <div class="col-12">
                                                                    <div class="input-group">
                                                                        <label for="fecha_efectivo">Fecha</label>
                                                                        <input type="date" name="fecha_efectivo"
                                                                            id="fecha_efectivo" class="inputfield"
                                                                            value="<?php echo date('Y-m-d'); ?>">
                                                                    </div>
                                                                </div>
                                                                <div class="col-12">
                                                                    <div class="input-group">
                                                                        <label for="monto_efectivo">Efectivo</label>
                                                                        <input type="hidden"
                                                                            class="comprobante_print_value"
                                                                            name="comprobante_print" value="0">
                                                                        <input type="hidden"                
                                                                            name="origen_pago" 
                                                                            id="origen_pago" value="0">
                                                                        <input type="hidden" class="multiple_pago"
                                                                            name="multiple_pago" value="0">
                                                                        <input type="hidden" name="factura_id_efectivo"
                                                                            id="factura_id_efectivo">
                                                                        <input type="hidden" name="tipo_factura"
                                                                            id="tipo_factura" value="1">
                                                                        <input type="hidden" name="monto_efectivo"
                                                                            id="monto_efectivo" step="0.01"
                                                                            placeholder="0.00">
                                                                        <input type="text" name="efectivo_bill" id="efectivo_bill" class="inputfield" inputmode="decimal" placeholder="0.00">
                                                                    </div>
                                                                </div>
                                                                <div class="col-12">
                                                                    <div class="input-group" id="grupo_cambio_efectivo">
                                                                        <label for="cambio_efectivo">Cambio</label>
                                                                        <input type="number" readonly
                                                                            name="cambio_efectivo" id="cambio_efectivo"
                                                                            class="inputfield" step="0.01"
                                                                            placeholder="0.00">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-12">
                                                                    <label>Quien Recibe</label>
                                                                    <div class="input-group">
                                                                        <select id="usuario_efectivo"
 name="usuario_efectivo"
 class="col-12 izzy-select2"
 data-width="100%"
 title="Usuario que Recibe" data-placeholder="Usuario que Recibe">
                                                                            <option value=""></option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-12">
                                                                    <input type="submit" value="Efectuar Pago"
                                                                        id="pago_efectivo"
                                                                        class="mt-3 btn btn-info placeicon"
                                                                        form="formEfectivoBill">
                                                                </div>
                                                            </div>
                                                            <div class="RespuestaAjax"></div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div id="menu2" class="tab-pane">
                                            <div class="row justify-content-center">
                                                <div class="col-11">
                                                    <div class="form-card">
                                                        <h3 class="mt-0 mb-4 text-center">Ingrese detalles de la Tarjeta
                                                        </h3>
                                                        <form class="FormularioAjax" id="formTarjetaBill" method="POST"
                                                            data-form="save"
                                                            action="<?php echo SERVERURL; ?>ajax/addPagoFacturasTarjetaAjax.php"
                                                            autocomplete="off" enctype="multipart/form-data">
                                                            <div class="row">
                                                                <div class="col-12">
                                                                    <div class="input-group">
                                                                        <label for="fecha_tarjeta">Fecha</label>
                                                                        <input type="date" name="fecha_tarjeta"
                                                                            id="fecha_tarjeta" class="inputfield"
                                                                            value="<?php echo date('Y-m-d'); ?>">
                                                                    </div>
                                                                </div>
                                                                <div class="col-12">
                                                                    <div class="input-group">
                                                                        <label>Número de Tarjeta</label>
                                                                        <input type="hidden" name="factura_id_tarjeta"
                                                                            id="factura_id_tarjeta">
                                                                        <input type="hidden"                
                                                                            name="origen_pago" 
                                                                            id="origen_pago" value="0">                                                                            
                                                                        <input type="hidden"
                                                                            class="comprobante_print_value"
                                                                            name="comprobante_print" value="0">
                                                                        <input type="hidden" class="multiple_pago"
                                                                            name="multiple_pago" value="0">
                                                                        <input type="text" id="cr_bill" name="cr_bill"
                                                                            class="inputfield" placeholder="XXXX">
                                                                        <input type="number" style="display:none;"
                                                                            name="monto_efectivo"
                                                                            id="monto_efectivo_tarjeta"
                                                                            class="inputfield" step="0.01"
                                                                            placeholder="0.00" data-toggle="tooltip"
                                                                            data-placement="top"
                                                                            title="Ingrese el monto">
                                                                        <input type="hidden" name="importe"
                                                                            id="importe_tarjeta" class="inputfield"
                                                                            step="0.01" placeholder="0.00">
                                                                        <input type="hidden" name="tipo_factura"
                                                                            id="tipo_factura" value="1">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-6">
                                                                    <div class="input-group">
                                                                        <label> Fecha de Expiración</label>
                                                                        <input type="text" name="exp" id="exp"
                                                                            class="mask inputfield" placeholder="MM/YY">
                                                                    </div>
                                                                </div>
                                                                <div class="col-6">
                                                                    <div class="input-group">
                                                                        <label>Número Aprobación</label>
                                                                        <input type="text" name="cvcpwd" id="cvcpwd"
                                                                            class="placeicon inputfield">
                                                                    </div>
                                                                </div>
                                                            </div>

                                                            <div class="row">
                                                                <div class="col-md-12">
                                                                    <label>Quien Recibe</label>
                                                                    <div class="input-group">
                                                                        <select id="usuario_tarjeta"
 name="usuario_tarjeta"
 class="col-12 izzy-select2"
 data-width="100%"
 title="Usuario que Recibe" data-placeholder="Usuario que Recibe">
                                                                            <option value=""></option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>

                                                            <div class="row">
                                                                <div class="col-md-12">
                                                                    <input type="submit" value="Efectuar Pago"
                                                                        id="pago_tarjeta"
                                                                        class="mt-3 btn btn-info placeicon"
                                                                        form="formTarjetaBill">
                                                                </div>
                                                            </div>
                                                            <div class="RespuestaAjax"></div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div id="menu5" class="tab-pane">
                                            <div class="row justify-content-center">
                                                <div class="col-11">
                                                    <div class="form-card">
                                                        <h6 class="mt-0 mb-4 text-center">Ingrese Pago Mixto</h6>
                                                        <form class="FormularioAjax" id="formMixtoBill"
                                                            action="<?php echo SERVERURL; ?>ajax/addPagoMixtoAjax.php"
                                                            method="POST" data-form="save" autocomplete="off"
                                                            enctype="multipart/form-data">
                                                            <div class="row">
                                                                <div class="col-12">
                                                                    <div class="input-group">
                                                                        <label for="fecha_efectivo_mixto">Fecha</label>
                                                                        <input type="date" name="fecha_efectivo_mixto"
                                                                            id="fecha_efectivo_mixto" class="inputfield"
                                                                            value="<?php echo date('Y-m-d'); ?>">
                                                                    </div>
                                                                </div>
                                                                <div class="col-12 col-md-6">
                                                                    <div class="input-group">
                                                                        <label for="monto_efectivo">Efectivo</label>
                                                                        <input type="hidden"
                                                                            class="comprobante_print_value"
                                                                            name="comprobante_print" value="0">
                                                                            <input type="hidden"                
                                                                                name="origen_pago" 
                                                                                id="origen_pago" value="0">                                                                            
                                                                        <input type="hidden" class="multiple_pago"
                                                                            name="multiple_pago" value="0">
                                                                        <input type="hidden" name="factura_id_mixto"
                                                                            id="factura_id_mixto">
                                                                        <input type="hidden" name="monto_efectivo"
                                                                            id="monto_efectivo_mixto" step="0.01"
                                                                            placeholder="0.00" data-toggle="tooltip"
                                                                            data-placement="top"
                                                                            title="Ingrese el monto">
                                                                        <input type="number" name="efectivo_bill"
                                                                            id="efectivo_bill_mixto" class="inputfield"
                                                                            step="0.01" placeholder="0.00" step="0.01">
                                                                        <input type="hidden" readonly
                                                                            name="cambio_efectivo"
                                                                            id="cambio_efectivo_mixto"
                                                                            class="inputfield" step="0.01"
                                                                            placeholder="0.00">
                                                                    </div>
                                                                </div>

                                                                <div class="col-12 col-md-6">
                                                                    <div class="input-group">
                                                                        <label for="monto_tarjeta">Tarjeta</label>
                                                                        <input type="number" readonly
                                                                            name="monto_tarjeta" id="monto_tarjeta"
                                                                            class="inputfield" step="0.01"
                                                                            placeholder="0.00">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-12">
                                                                    <div class="input-group">
                                                                        <label>Número de Tarjeta</label>
                                                                        <input type="text" id="cr_bill_mixto"
                                                                            name="cr_bill" class="inputfield"
                                                                            placeholder="XXXX">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-6">
                                                                    <div class="input-group">
                                                                        <label> Fecha de Expiración</label>
                                                                        <input type="text" name="exp" id="exp_mixto"
                                                                            class="mask inputfield" placeholder="MM/YY">
                                                                    </div>
                                                                </div>
                                                                <div class="col-6">
                                                                    <div class="input-group">
                                                                        <label>Número Aprobación</label>
                                                                        <input type="text" name="cvcpwd"
                                                                            id="cvcpwd_mixto"
                                                                            class="placeicon inputfield">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-12">
                                                                    <label>Quien Recibe</label>
                                                                    <div class="input-group">
                                                                        <select id="usuario_pago_mixto"
 name="usuario_pago_mixto"
 class="col-12 izzy-select2"
 data-width="100%"
 title="Usuario que Recibe" data-placeholder="Usuario que Recibe">
                                                                            <option value=""></option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-12">
                                                                    <input type="submit" value="Efectuar Pago"
                                                                        id="pago_efectivo_mixto"
                                                                        class="mt-3 btn btn-info placeicon"
                                                                        form="formMixtoBill">
                                                                </div>
                                                            </div>
                                                            <div class="RespuestaAjax"></div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div id="menu3" class="tab-pane">
                                            <div class="row justify-content-center">
                                                <div class="col-11">
                                                    <div class="form-card">
                                                        <h3 class="mt-0 mb-4 text-center">Ingrese detalles de la
                                                            Transferencia</h3>
                                                        <form class="FormularioAjax" id="formTransferenciaBill"
                                                            method="POST" data-form="save"
                                                            action="<?php echo SERVERURL; ?>ajax/addPagoFacturasTransferenciaAjax.php"
                                                            autocomplete="off" enctype="multipart/form-data">
                                                            <div class="row">
                                                                <div class="col-12">
                                                                    <div class="input-group">
                                                                        <label for="fecha_transferencia">Fecha</label>
                                                                        <input type="date" name="fecha_transferencia"
                                                                            id="fecha_transferencia" class="inputfield"
                                                                            value="<?php echo date('Y-m-d'); ?>">
                                                                    </div>
                                                                </div>
                                                                <div class="col-md-12 mb-3">
                                                                    <label>Banco</label>
                                                                    <div class="input-group">
                                                                        <input type="hidden"
                                                                            name="factura_id_transferencia"
                                                                            id="factura_id_transferencia">
                                                                        <input type="hidden"                
                                                                            name="origen_pago" 
                                                                            id="origen_pago" value="0">                                                                            
                                                                        <select id="bk_nm" name="bk_nm" required
 class="col-12 izzy-select2"
 data-width="100%"
 title="Banco" data-placeholder="Banco">
                                                                        </select>
                                                                        <input type="hidden" class="multiple_pago"
                                                                            name="multiple_pago" value="0">
                                                                        <input type="hidden"
                                                                            class="comprobante_print_value"
                                                                            name="comprobante_print" value="0">
                                                                        <input type="hidden" name="monto_efectivo"
                                                                            id="monto_efectivo" placeholder="0.00">
                                                                        <input type="text" name="importe_transferencia" id="importe_transferencia" class="inputfield mt-5" placeholder="0.00">
                                                                        <input type="hidden" name="tipo_factura"
                                                                            id="tipo_factura_transferencia" value="1"
                                                                            step="0.01" placeholder="0.00">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-12">
                                                                    <div class="input-group">
                                                                        <label>Número de Autorización</label>
                                                                        <input type="text" name="ben_nm" id="ben_nm"
                                                                            class="inputfield"
                                                                            placeholder="Número de Autorización">
                                                                    </div>
                                                                </div>
                                                                <div class="col-12" style="display: none;">
                                                                    <div class="input-group">
                                                                        <input type="text" name="scode"
                                                                            placeholder="ABCDAB1S" class="placeicon"
                                                                            minlength="8" maxlength="11">
                                                                        <label>SWIFT CODE</label>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-12">
                                                                    <label>Quien Recibe</label>
                                                                    <div class="input-group">
                                                                        <select id="usuario_transferencia"
 name="usuario_transferencia"
 class="col-12 izzy-select2"
 data-width="100%"
 title="Usuario que Recibe" data-placeholder="Usuario que Recibe">
                                                                            <option value=""></option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-12">
                                                                    <input type="submit" value="Efectuar Pago"
                                                                        id="pago_transferencia"
                                                                        class="mt-3 btn btn-info placeicon"
                                                                        form="formTransferenciaBill">
                                                                </div>
                                                            </div>
                                                            <div class="RespuestaAjax"></div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div id="menu4" class="tab-pane">
                                            <div class="row justify-content-center">
                                                <div class="col-11">
                                                    <div class="form-card">
                                                        <h3 class="mt-0 mb-4 text-center">Ingrese detalles del Cheque
                                                        </h3>
                                                        <form class="FormularioAjax" id="formChequeBill" method="POST"
                                                            data-form="save"
                                                            action="<?php echo SERVERURL; ?>ajax/addPagoFacturasChequeAjax.php"
                                                            autocomplete="off" enctype="multipart/form-data">
                                                            <div class="row">
                                                                <div class="col-12">
                                                                    <div class="input-group">
                                                                        <label for="fecha_cheque">Fecha</label>
                                                                        <input type="date" name="fecha_cheque"
                                                                            id="fecha_cheque" class="inputfield"
                                                                            value="<?php echo date('Y-m-d'); ?>">
                                                                    </div>
                                                                </div>
                                                                <div class="col-12">
                                                                    <label>Banco</label>
                                                                    <div class="input-group">
                                                                        <input type="hidden" class="multiple_pago"
                                                                            name="multiple_pago" value="0">
                                                                        <input type="hidden"
                                                                            class="comprobante_print_value"
                                                                            name="comprobante_print" value="0">
                                                                        <input type="hidden"                
                                                                            name="origen_pago" 
                                                                            id="origen_pago" value="0">                                                                            
                                                                        <input type="hidden" name="factura_id_cheque"
                                                                            id="factura_id_cheque">
                                                                        <select id="bk_nm_chk" name="bk_nm_chk" required
 class="col-12 izzy-select2"
 data-width="100%"
 title="Banco" data-placeholder="Banco">
                                                                        </select>
                                                                        <input type="hidden" name="monto_efectivo"
                                                                            id="monto_efectivo" placeholder="0.00">
                                                                        <input type="text" name="importe_cheque" id="importe_cheque" class="inputfield mt-5" placeholder="0.00">
                                                                        <input type="hidden" name="tipo_factura"
                                                                            id="tipo_factura_cheque" value="1"
                                                                            step="0.01" placeholder="0.00">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-12">
                                                                    <div class="input-group">
                                                                        <label>Número de Cheque</label>
                                                                        <input type="text" name="check_num"
                                                                            id="check_num" class="inputfield"
                                                                            placeholder="Número de Cheque">
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-12">
                                                                    <label>Quien Recibe</label>
                                                                    <div class="input-group">
                                                                        <select id="usuario_cheque"
 name="usuario_cheque"
 class="col-12 izzy-select2"
 data-width="100%"
 title="Usuario que Recibe" data-placeholder="Usuario que Recibe">
                                                                            <option value=""></option>
                                                                        </select>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="row">
                                                                <div class="col-md-12">
                                                                    <input type="submit" value="Efectuar Pago"
                                                                        id="pago_transferencia"
                                                                        class="mt-3 btn btn-info placeicon"
                                                                        form="formChequeBill">
                                                                </div>
                                                            </div>
                                                            <div class="RespuestaAjax"></div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL PAGOS FACTURACION-->

<!-- MODAL PAGOS UNIFICADO -->


<?php $_SESSION['izzy_pago_mixto_csrf'] ??= bin2hex(random_bytes(32)); ?>
<div class="modal fade" id="modal_pagos_unificado" data-izzy-modal-portal tabindex="-1" role="dialog" aria-hidden="true" aria-labelledby="izzy-pago-titulo"
     data-pago-mixto-csrf="<?= htmlspecialchars($_SESSION['izzy_pago_mixto_csrf'], ENT_QUOTES, 'UTF-8') ?>">
  <div class="modal-dialog payment-modal modal-dialog-centered modal-dialog-scrollable" role="document">
    <div class="payment-content modal-content">

      <!-- Header -->
      <div class="payment-header">
        <h4 id="izzy-pago-titulo" class="mb-2 d-flex align-items-center">
          <i class="far fa-credit-card mr-2" aria-hidden="true"></i> Método de pago
        </h4>
        <?php if (!empty($izzyVistaRestaurante)): ?>
          <p class="mb-1">Selecciona y confirma cómo se pagará la cuenta.</p>
        <?php endif; ?>

        <div class="payment-steps" id="paymentSteps" style="--progress-width: 33%;">
          <div class="step active" data-step="1"><div class="step-icon">1</div><div class="step-label">Elegir método</div></div>
          <div class="step" data-step="2"><div class="step-icon">2</div><div class="step-label">Detalles</div></div>
          <div class="step" data-step="3"><div class="step-icon">3</div><div class="step-label">Confirmar</div></div>
        </div>

        <button type="button" class="payment-close" data-dismiss="modal" aria-label="Cerrar" title="Cerrar">
          <span aria-hidden="true"><i class="fas fa-times"></i></span>
        </button>
      </div>

      <!-- Body -->
      <div class="payment-body">

        <!-- Pills Cliente / Total -->
        <div class="payment-info-card" id="pills_info">
          <div class="customer-info">
            <i class="far fa-user"></i>
            <span class="label">Cliente: </span>
            <span class="value" id="customer-name-bill">—</span>
          </div>
          <div class="amount-info">
            <i class="far fa-credit-card"></i>
            <span class="label" id="payment_pay_label">Pagar: </span>
            <span class="amount" id="bill-pay">L. 0.00</span>
          </div>
          <input type="hidden" name="customer_bill_pay" id="customer_bill_pay">
        </div>

        <!-- Crédito a favor de Nota de Crédito -->
        <section class="payment-nc-credit-box" id="payment_nc_credit_box" aria-live="polite">
          <div class="payment-nc-summary">
            <div class="payment-nc-metric payment-nc-invoice">
              <div class="payment-nc-metric-head"><i class="fas fa-file-invoice"></i><span>Total factura / saldo</span></div>
              <div class="payment-nc-value" id="payment_nc_factura_valor">L. 0.00</div>
            </div>
            <button type="button" class="payment-nc-metric payment-nc-credit-btn" id="payment_nc_detail_btn" aria-expanded="false" aria-controls="modal_detalle_credito_nc_pago" title="Ver composición e historial del crédito NC">
              <div class="payment-nc-metric-head"><i class="fas fa-receipt"></i><span>Crédito NC a aplicar</span><span class="payment-nc-count" id="payment_nc_count">0</span></div>
              <div class="payment-nc-credit-line"><span class="payment-nc-value payment-nc-value-credit" id="payment_nc_credito_valor">L. 0.00</span><i class="fas fa-eye payment-nc-view-icon" aria-hidden="true"></i></div>
            </button>
            <div class="payment-nc-metric payment-nc-total">
              <div class="payment-nc-metric-head"><i class="fas fa-hand-holding-usd"></i><span>Total real a cobrar</span></div>
              <div class="payment-nc-value payment-nc-value-total" id="payment_nc_total_valor">L. 0.00</div>
            </div>
          </div>
        </section>

        <!-- Opciones -->
        <div class="payment-options-card" id="global_options_bar">
          <div class="option-item" id="opt_print_wrap">
            <label class="payment-switch mb-0">
              <span class="switch-label">Imprimir comprobante</span>
              <input type="checkbox" id="comprobante_print_switch" value="0">
              <span class="payment-slider round"></span>
            </label>
            <span class="question mb-0 ml-2" id="label_print_comprobant">No</span>
          </div>

          <!-- PAGO MÚLTIPLE: visible en paso 1, oculto en 2–3 (JS) -->
          <div class="option-item" id="opt_multi_wrap">
            <label class="payment-switch mb-0">
              <span class="switch-label">Pagos múltiples</span>
              <input type="checkbox" id="pagos_multiples_switch" value="0">
              <span class="payment-slider round"></span>
            </label>
            <span class="question mb-0 ml-2" id="label_pagos_multiples">Desactivado</span>
          </div>
        </div>

        <!-- PASO 1: métodos (centrados) -->
        <div class="section-methods" id="section_methods">
          <div class="payment-methods-container">
            <div class="payment-methods-grid" id="paymentMethodsGrid">

              <div class="method-card default-focus selected" data-method="cash" tabindex="0" role="button" aria-pressed="true">
                <i class="fas fa-money-bill-wave method-icon" style="color:#26a269;"></i>
                <div class="method-name">Efectivo</div>
                <div class="method-badge">Rápido</div>
                <i class="fas fa-info-circle info-icon" data-toggle="tooltip" title="Pagos en efectivo"></i>
              </div>

              <div class="method-card" data-method="card" tabindex="0" role="button" aria-pressed="false">
                <i class="far fa-credit-card method-icon" style="color:#2d7ef7;"></i>
                <div class="method-name">Tarjeta</div>
                <div class="method-badge">POS</div>
                <i class="fas fa-info-circle info-icon" data-toggle="tooltip" title="Débito/Crédito"></i>
              </div>

              <div class="method-card" data-method="transfer" tabindex="0" role="button" aria-pressed="false">
                <i class="fas fa-exchange-alt method-icon" style="color:#06b6d4;"></i>
                <div class="method-name">Transferencia</div>
                <div class="method-badge">Bancaria</div>
                <i class="fas fa-info-circle info-icon" data-toggle="tooltip" title="Transferencia bancaria"></i>
              </div>

              <div class="method-card" data-method="check" tabindex="0" role="button" aria-pressed="false">
                <i class="fas fa-money-check method-icon" style="color:#8b5cf6;"></i>
                <div class="method-name">Cheque</div>
                <div class="method-badge">Empresarial</div>
                <i class="fas fa-info-circle info-icon" data-toggle="tooltip" title="Pago con cheque"></i>
              </div>

              <?php if ($_SESSION['planes_id_sistema'] == 5 || $_SESSION['planes_id_sistema'] == 7): ?>
                <div class="method-card premium" data-method="points" tabindex="0" role="button" aria-pressed="false">
                    <i class="fas fa-coins method-icon"></i>
                    <div class="method-name">Puntos</div>
                    <div class="method-badge">Loyalty</div>
                    <i class="fas fa-info-circle info-icon" data-toggle="tooltip" title="Redimir puntos (solo con Efectivo)"></i>
                </div>
              <?php endif; ?>

            </div>
          </div>

          <!-- Publicidad -->
          <div class="ad-space mt-3 p-2 text-center">
            <small class="text-muted">
              <i class="fas fa-star text-warning"></i>
              Potenciado por <strong>Su Sistema Premium</strong> · <a href="#" class="ad-link">Conozca más</a>
              <i class="fas fa-star text-warning"></i>
            </small>
          </div>
        </div>

        <!-- PASO 2: Detalles -->
        <div id="section_details" style="display:none;">
          <div class="payment-details-container">

            <!-- EFECTIVO -->
            <section class="payment-details payment-step active" id="payment_cash" data-method="cash">
              <div class="detail-header"><div class="method-display">
                <i class="fas fa-money-bill-wave"></i><span>Efectivo</span></div>
              </div>

              <form class="FormularioAjax" id="formEfectivoBill"
                    action="<?php echo SERVERURL; ?>ajax/addPagoFacturasEfectivoAjax.php"
                    method="POST" data-form="save" autocomplete="off" enctype="multipart/form-data">

                <div class="payment-form-group">
                  <input type="date" name="fecha_efectivo" id="fecha_efectivo" class="payment-form-control"
                         value="<?php echo date('Y-m-d'); ?>" placeholder=" ">
                  <label for="fecha_efectivo">Fecha</label>
                </div>

                <input type="hidden" class="comprobante_print_value" name="comprobante_print" value="0">
                <input type="hidden" class="multiple_pago" name="multiple_pago" value="0">
                <input type="hidden" name="factura_id_efectivo" id="factura_id_efectivo">
				<input type="hidden" name="origen_pago" id="origen_pago_efectivo" value="0">
				<input type="hidden" name="tipo_factura" id="tipo_factura_efectivo" value="1">
				<input type="hidden" name="monto_efectivo" id="monto_efectivo_efectivo">

                <div class="payment-form-group">
                  <input type="text" inputmode="decimal" name="efectivo_bill" id="efectivo_bill"
                         class="payment-form-control" placeholder=" " required>
                  <label for="efectivo_bill">Efectivo <span class="payment-required">*</span></label>
                  <span class="currency-symbol">L.</span>
                </div>

                <div class="payment-form-group" id="grupo_cambio_efectivo">
                  <input type="text" readonly name="cambio_efectivo" id="cambio_efectivo"
                         class="payment-form-control" placeholder=" ">
                  <label for="cambio_efectivo">Cambio</label>
                  <span class="currency-symbol">L.</span>
                </div>

                <div class="payment-form-group">
                  <select id="usuario_efectivo" name="usuario_efectivo" class="form-control izzy-select2"
 title="Usuario que Recibe" data-width="100%" data-placeholder="Usuario que Recibe">
                    <option value=""></option>
                  </select>
                  <small class="payment-help-text"><i class="fas fa-info-circle"></i>Opcional, pero recomendado para control y auditoría.</small>
                </div>

                <button type="submit" id="pago_efectivo" class="btn btn-info btn-block mt-2">
                  <i class="fas fa-check mr-1"></i> Efectuar Pago
                </button>
                <div class="RespuestaAjax"></div>
              </form>
            </section>

            <!-- TARJETA -->
            <section class="payment-details payment-step" id="payment_card" data-method="card">
              <div class="detail-header"><div class="method-display">
                <i class="far fa-credit-card"></i><span>Tarjeta</span></div>
              </div>

              <form class="FormularioAjax" id="formTarjetaBill" method="POST" data-form="save"
                    action="<?php echo SERVERURL; ?>ajax/addPagoFacturasTarjetaAjax.php"
                    autocomplete="off" enctype="multipart/form-data">

                <div class="payment-form-group">
                  <input type="date" name="fecha_tarjeta" id="fecha_tarjeta" class="payment-form-control"
                         value="<?php echo date('Y-m-d'); ?>" placeholder=" ">
                  <label for="fecha_tarjeta">Fecha</label>
                </div>

                <input type="hidden" name="factura_id_tarjeta" id="factura_id_tarjeta">
                <input type="hidden" class="comprobante_print_value" name="comprobante_print" value="0">
                <input type="hidden" class="multiple_pago" name="multiple_pago" value="0">
                <input type="number" style="display:none;" name="monto_efectivo" id="monto_efectivo_tarjeta" step="0.01">                
				<input type="hidden" name="origen_pago" id="origen_pago_tarjeta" value="0">
				<input type="hidden" name="tipo_factura" id="tipo_factura_tarjeta" value="1">

                <div class="payment-form-group">
                <input type="text" inputmode="decimal" name="importe_tarjeta" id="importe_tarjeta" class="payment-form-control" placeholder=" " step="0.01">
                  <label for="cr_bill">Importe</label>
                </div>

                <div class="payment-form-group">
                  <input type="text" id="cr_bill" name="cr_bill" class="payment-form-control" placeholder=" ">
                  <label for="cr_bill">Número de Tarjeta</label>
                  <small class="payment-help-text"><i class="fas fa-info-circle"></i>Opcional, pero recomendado para control y auditoría.</small>
                </div>

                <div class="form-row">
                  <div class="col-md-6">
                    <div class="payment-form-group">
                      <input type="text" name="exp" id="exp" class="payment-form-control" placeholder=" ">
                      <label for="exp">Expiración (MM/YY)</label>
                      <small class="payment-help-text"><i class="fas fa-info-circle"></i>Opcional, pero recomendado para control y auditoría.</small>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="payment-form-group">
                      <input type="text" name="cvcpwd" id="cvcpwd" class="payment-form-control" placeholder=" ">
                      <label for="cvcpwd">Número Aprobación</label>
                      <small class="form-text text-muted mt-1"><i class="fas fa-info-circle mr-1"></i>Opcional, pero recomendado para control y auditoría.</small>
                    </div>
                  </div>
                </div>

                <div class="payment-form-group">
                  <select id="usuario_tarjeta" name="usuario_tarjeta" class="form-control izzy-select2"
 title="Usuario que Recibe" data-width="100%" data-placeholder="Usuario que Recibe">
                    <option value=""></option>
                  </select>
                    <small class="payment-help-text"><i class="fas fa-info-circle"></i>Opcional, pero recomendado para control y auditoría.</small>
                </div>

                <button type="submit" id="pago_tarjeta" class="btn btn-info btn-block mt-2">
                  <i class="fas fa-check mr-1"></i> Efectuar Pago
                </button>
                <div class="RespuestaAjax"></div>
              </form>
            </section>

            <!-- TRANSFERENCIA -->
            <section class="payment-details payment-step" id="payment_transfer" data-method="transfer">
              <?php
              $izzyLinkPagoDisponible = 0;
              if (!empty($_SESSION['user_sd'])) {
                  try {
                      require_once dirname(__DIR__,3).'/core/services/IzzyMetodoLinkPago.php';
                      $izzyLinkPagoDisponible = IzzyMetodoLinkPago::activo((new mainModel())->connection());
                  } catch (Throwable $error) {
                      error_log('IZZY: no se pudo consultar el método Link de pago. Código '.$error->getCode());
                  }
              }
              ?>
              <div class="detail-header"><div class="method-display">
                <i class="fas fa-exchange-alt"></i><span><?= $izzyLinkPagoDisponible ? 'Transferencia o Link de pago' : 'Transferencia' ?></span></div>
              </div>

              <form class="FormularioAjax" id="formTransferenciaBill" method="POST" data-form="save"
                    action="<?php echo SERVERURL; ?>ajax/addPagoFacturasTransferenciaAjax.php"
                    autocomplete="off" enctype="multipart/form-data">

                <div class="payment-form-group">
                  <input type="date" name="fecha_transferencia" id="fecha_transferencia" class="payment-form-control"
                         value="<?php echo date('Y-m-d'); ?>" placeholder=" ">
                  <label for="fecha_transferencia">Fecha</label>
                </div>

                <input type="hidden" name="factura_id_transferencia" id="factura_id_transferencia">
                <input type="hidden" class="multiple_pago" name="multiple_pago" value="0">
                <input type="hidden" class="comprobante_print_value" name="comprobante_print" value="0">
                <input type="hidden" name="tipo_factura" id="tipo_factura_transferencia" value="1" step="0.01">
				<input type="hidden" name="origen_pago" id="origen_pago_transferencia" value="0">
				<input type="hidden" name="monto_efectivo" id="monto_efectivo_transferencia" placeholder="0.00">

                <?php if ($izzyLinkPagoDisponible): ?>
                <div class="payment-form-group">
                  <label class="d-block mb-1 required" for="medio_transferencia"><i class="fas fa-link text-info mr-1" aria-hidden="true"></i> Medio confirmado</label>
                  <select id="medio_transferencia" name="medio_transferencia" class="form-control izzy-select2" data-no-empty-option="1">
                    <option value="transferencia">Transferencia bancaria</option>
                    <option value="link">Link de pago</option>
                  </select>
                </div>
                <?php endif; ?>
                <div class="payment-form-group">
                  <label class="d-block mb-1">Banco</label>
                  <select id="bk_nm" name="bk_nm" class="form-control izzy-select2"
 title="Banco" data-width="100%" data-placeholder="Banco"></select>
                </div>

                <div class="payment-form-group">
                  <input type="text" name="importe_transferencia" id="importe_transferencia"
                         class="payment-form-control" placeholder=" " required>
                  <label for="importe_transferencia">Importe <span class="payment-required">*</span></label>
                  <span class="currency-symbol">L.</span>
                </div>

                <div class="payment-form-group">
                  <input type="text" name="ben_nm" id="ben_nm" class="payment-form-control" placeholder=" ">
                  <label for="ben_nm">Número de Autorización</label>
                  <small class="payment-help-text"><i class="fas fa-info-circle"></i>Opcional, pero recomendado para control y auditoría.</small>
                </div>

                <div class="payment-form-group">
                  <select id="usuario_transferencia" name="usuario_transferencia" class="form-control izzy-select2"
 title="Usuario que Recibe" data-width="100%" data-placeholder="Usuario que Recibe">
                    <option value=""></option>
                  </select>
                  <small class="payment-help-text"><i class="fas fa-info-circle"></i>Opcional, pero recomendado para control y auditoría.</small>
                </div>

                <button type="submit" id="pago_transferencia" class="btn btn-info btn-block mt-2">
                  <i class="fas fa-check mr-1"></i> Efectuar Pago
                </button>
                <div class="RespuestaAjax"></div>
              </form>
            </section>

            <!-- CHEQUE -->
            <section class="payment-details payment-step" id="payment_check" data-method="check">
              <div class="detail-header"><div class="method-display">
                <i class="fas fa-money-check"></i><span>Cheque</span></div>
              </div>

              <form class="FormularioAjax" id="formChequeBill" method="POST" data-form="save"
                    action="<?php echo SERVERURL; ?>ajax/addPagoFacturasChequeAjax.php"
                    autocomplete="off" enctype="multipart/form-data">

                <div class="payment-form-group">
                  <input type="date" name="fecha_cheque" id="fecha_cheque" class="payment-form-control"
                         value="<?php echo date('Y-m-d'); ?>" placeholder=" ">
                  <label for="fecha_cheque">Fecha</label>
                </div>

                <input type="hidden" class="multiple_pago" name="multiple_pago" value="0">
                <input type="hidden" class="comprobante_print_value" name="comprobante_print" value="0">
                <input type="hidden" name="factura_id_cheque" id="factura_id_cheque">
                <input type="hidden" name="tipo_factura" id="tipo_factura_cheque" value="1" step="0.01">
				<input type="hidden" name="origen_pago" id="origen_pago_cheque" value="0">
				<input type="hidden" name="monto_efectivo" id="monto_efectivo_cheque" placeholder="0.00">

                <div class="payment-form-group">
                  <label class="d-block mb-1">Banco</label>
                  <select id="bk_nm_chk" name="bk_nm_chk" class="form-control izzy-select2"
 title="Banco" data-width="100%" data-placeholder="Banco"></select>
                </div>

                <div class="payment-form-group">
                  <input type="text" name="importe_cheque" id="importe_cheque" class="payment-form-control" placeholder=" " required>
                  <label for="importe_cheque">Importe <span class="payment-required">*</span></label>
                  <span class="currency-symbol">L.</span>
                </div>

                <div class="payment-form-group">
                  <input type="text" name="check_num" id="check_num" class="payment-form-control" placeholder=" ">
                  <label for="check_num">Número de Cheque</label>
                  <small class="payment-help-text"><i class="fas fa-info-circle"></i>Opcional, pero recomendado para control y auditoría.</small>
                </div>

                <div class="payment-form-group">
                  <select id="usuario_cheque" name="usuario_cheque" class="form-control izzy-select2"
 title="Usuario que Recibe" data-width="100%" data-placeholder="Usuario que Recibe">
                    <option value=""></option>
                  </select>
                    <small class="payment-help-text"><i class="fas fa-info-circle"></i>Opcional, pero recomendado para control y auditoría.</small>
                </div>

                <button type="submit" id="pago_cheque" class="btn btn-info btn-block mt-2">
                  <i class="fas fa-check mr-1"></i> Efectuar Pago
                </button>
                <div class="RespuestaAjax"></div>
              </form>
            </section>

            <!-- PUNTOS -->
            <section class="payment-details payment-step" id="payment_points" data-method="points">
              <div class="detail-header"><div class="method-display">
                <i class="fas fa-coins"></i><span>Puntos</span></div>
              </div>

              <form class="FormularioAjax" id="formPuntosBill" method="POST" data-form="save"
                    action="<?php echo SERVERURL; ?>ajax/addPagoFacturasPuntosAjax.php"
                    autocomplete="off" enctype="multipart/form-data">

                <div class="payment-form-group">
                  <input type="date" name="fecha_puntos" id="fecha_puntos" class="payment-form-control"
                         value="<?php echo date('Y-m-d'); ?>" placeholder=" ">
                  <label for="fecha_puntos">Fecha</label>
                </div>

                <input type="hidden" class="comprobante_print_value" name="comprobante_print" value="0">
                <input type="hidden" class="multiple_pago" name="multiple_pago" value="0">
                <input type="hidden" name="factura_id_puntos" id="factura_id_puntos">
                <input type="hidden" name="tipo_factura" id="tipo_factura_puntos" value="1">
                <input type="hidden" name="origen_pago" id="origen_pago_puntos" value="0">

                <div class="payment-form-group">
                  <input type="text" name="puntos_disponibles" id="puntos_disponibles"
                         class="payment-form-control" placeholder=" " readonly required data-min-points="1" data-min-points="1">
                  <label for="puntos_disponibles">Puntos disponibles <span class="payment-required">*</span></label>
                  <small class="payment-help-text"><i class="fas fa-info-circle"></i>Debe ser mayor a cero para poder pagar con puntos.</small>
                </div>

                <div class="payment-form-group">
                  <input type="text" inputmode="decimal" name="puntos_usar" id="puntos_uso"
                         class="payment-form-control" placeholder=" " required required>
                  <label for="puntos_uso">Puntos a usar <span class="payment-required">*</span></label>
                  <small class="payment-help-text"><i class="fas fa-info-circle"></i>Obligatorio y mayor a cero cuando seleccione pago con puntos.</small>
                </div>

                <div class="payment-form-group">
                  <input type="text" name="equivalente_lempiras" id="equivalente_puntos"
                         class="payment-form-control" placeholder=" " readonly>
                  <label for="equivalente_puntos">Equivalente en Lempiras</label>
                  <span class="currency-symbol">L.</span>
                </div>

                <input type="hidden" name="importe_puntos" id="importe_puntos" value="0">

                <div class="payment-form-group">
                  <select id="usuario_puntos" name="usuario_puntos" class="form-control izzy-select2"
 title="Usuario que Recibe" data-width="100%" data-placeholder="Usuario que Recibe">
                    <option value=""></option>
                  </select>
                <small class="payment-help-text"><i class="fas fa-info-circle"></i>Opcional, pero recomendado para control y auditoría.</small>
                </div>

                <button type="submit" id="pago_puntos" class="btn btn-info btn-block mt-2" disabled>
                  <i class="fas fa-check mr-1"></i> Efectuar Pago
                </button>
                <div class="RespuestaAjax"></div>
              </form>
            </section>

          </div>
        </div>

        <!-- PASO 3: Confirmar (premium) -->
        <div id="section_confirm" style="display:none;">
          <div class="confirm-card premium">
            <div class="confirm-header">
              <i class="fas fa-check-circle"></i>
              <span>Confirmar pago</span>
            </div>

            <div class="confirm-options-grid">
              <div class="confirm-option">
                <span class="option-label">Imprimir comprobante</span>
                <span class="option-value pill" id="confirm-print-option">No</span>
              </div>
              <div class="confirm-option">
                <span class="option-label">Pagos múltiples</span>
                <span class="option-value pill" id="confirm-multi-option">Desactivado</span>
              </div>
            </div>

            <div class="confirm-separator"></div>

            <div class="payment-methods-summary">
              <h6>Métodos de pago aplicados:</h6>
              <div id="confirm-methods-list"></div>
            </div>

            <div class="confirm-separator"></div>

            <div class="confirm-totals-grid">
              <div class="total-line">
                <span>Total a aplicar</span>
                <span class="total-amount" id="confirm-total-apply">L. 0.00</span>
              </div>
              <div class="total-line difference" id="difference-line">
                <span>Diferencia</span>
                <span class="total-amount" id="confirm-difference">L. 0.00</span>
              </div>
            </div>

            <button type="button" class="btn btn-success btn-block confirm-submit-btn" id="btnConfirmPay">
              <i class="fas fa-check-circle mr-2"></i> Registrar pago
            </button>
          </div>
        </div>

      </div>

      <!-- Footer con botones mejorados -->
      <div class="payment-actions">
        <button type="button" class="payment-btn payment-btn-prev btn-warning" id="btnPrev">
          <i class="fas fa-arrow-left"></i> Atrás
        </button>
        <button type="button" class="payment-btn payment-btn-next" id="btnNext">
          <i class="fas fa-arrow-right"></i> Continuar
        </button>
        <button type="button" class="payment-btn payment-btn-close btn-secondary" data-dismiss="modal">
          <i class="fas fa-times"></i> Cerrar
        </button>
      </div>

    </div>
  </div>
</div>
<!-- /MODAL PAGOS UNIFICADO -->

<!-- MODAL DETALLE / HISTÓRICO DE CRÉDITO NC -->
<div class="modal fade payment-nc-history-modal"
     id="modal_detalle_credito_nc_pago"
     tabindex="-1"
     role="dialog"
     aria-hidden="true"
     data-backdrop="static"
     data-keyboard="false">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
    <div class="modal-content payment-nc-history-content">
      <div class="payment-nc-history-header">
        <div>
          <h5 class="mb-1">
            <i class="fas fa-receipt mr-2"></i>
            Detalle del crédito de Nota de Crédito
          </h5>
          <small>Origen, saldo disponible y valor utilizado en este cobro.</small>
        </div>
        <button type="button"
                class="payment-nc-history-close"
                data-dismiss="modal"
                aria-label="Cerrar">
          <i class="fas fa-times"></i>
        </button>
      </div>

      <div class="modal-body payment-nc-history-body">
        <div class="payment-nc-history-summary">
          <div class="payment-nc-history-kpi">
            <span>Total factura / saldo</span>
            <strong id="payment_nc_history_invoice">L. 0.00</strong>
          </div>
          <div class="payment-nc-history-kpi nc">
            <span>Crédito NC aplicado</span>
            <strong id="payment_nc_history_credit">L. 0.00</strong>
          </div>
          <div class="payment-nc-history-kpi total">
            <span>Total real a cobrar</span>
            <strong id="payment_nc_history_total">L. 0.00</strong>
          </div>
        </div>

        <div class="payment-nc-history-list" id="payment_nc_history_list"></div>
      </div>

      <div class="payment-nc-history-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">
          <i class="fas fa-times mr-1"></i>Cerrar
        </button>
      </div>
    </div>
  </div>
</div>
<!-- /MODAL DETALLE / HISTÓRICO DE CRÉDITO NC -->

<!--INICIO MODAL CLIENTES-->
<div class="modal fade" id="modal_registrar_clientes">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-user-tie mr-2"></i>Registro de Clientes</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formClientes" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="clientes_id" name="clientes_id" class="form-control">
                    
                    <!-- Sección de Información Básica -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-info-circle mr-2"></i>Información Básica</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-8 mb-3">
                                    <label for="nombre_clientes"><i class="fas fa-signature mr-1"></i> Nombre/Razón Social <span class="priority">*</span></label>
                                    <input type="text" class="form-control" id="nombre_clientes" name="nombre_clientes" placeholder="Nombre completo o razón social" maxlength="100" required>
                                    <small class="form-text text-muted">Ingrese el nombre completo o razón social (como aparece en documentos legales)</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="identidad_clientes">
                                        <i class="fas fa-id-card mr-1"></i> Identidad/RTN
                                    </label>

                                    <div class="input-group rtn-input-group">
                                        <input 
                                            type="number" 
                                            class="form-control" 
                                            id="identidad_clientes" 
                                            name="identidad_clientes" 
                                            placeholder="Número de identidad o RTN" 
                                            maxlength="14" 
                                            oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);"
                                        >

                                        <div class="input-group-append" id="grupo_editar_rtn_clientes">
                                            <button 
                                                type="button" 
                                                class="btn btn-success editar_rtn btn-editar-rtn" 
                                                data-toggle="tooltip" 
                                                title="Editar RTN"
                                            >
                                                <i class="fas fa-edit mr-1"></i>
                                                <span>Editar</span>
                                            </button>
                                        </div>
                                    </div>

                                    <small class="form-text text-muted">Número de identidad (13 dígitos) o RTN (14 dígitos)</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-3 mb-3">
                                    <label for="fecha_clientes"><i class="fas fa-calendar-alt mr-1"></i> Fecha de Registro <span class="priority">*</span></label>
                                    <input type="date" required id="fecha_clientes" name="fecha_clientes" value="<?php echo date('Y-m-d'); ?>" class="form-control">
                                    <small class="form-text text-muted">Fecha en que se registra al cliente</small>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label><i class="fas fa-map-marked-alt mr-1"></i> Departamento</label>
                                    <select class="form-control izzy-select2" id="departamento_cliente" name="departamento_cliente" title="Seleccione un departamento" data-placeholder="Seleccione un departamento">
                                    </select>
                                    <small class="form-text text-muted">Departamento donde reside el cliente</small>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label><i class="fas fa-map-marker-alt mr-1"></i> Municipio</label>
                                    <select class="form-control izzy-select2" id="municipio_cliente" name="municipio_cliente" title="Seleccione un municipio" data-placeholder="Seleccione un municipio">
                                    </select>
                                    <small class="form-text text-muted">Municipio donde reside el cliente</small>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="telefono_clientes"><i class="fas fa-phone mr-1"></i> Teléfono</label>
                                    <input type="number" class="form-control" id="telefono_clientes" name="telefono_clientes" placeholder="Número de teléfono" maxlength="8" oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);">
                                    <small class="form-text text-muted">Número de contacto principal</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Contacto y Ubicación -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-map-marker-alt mr-2"></i>Contacto y Ubicación</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="dirección_clientes"><i class="fas fa-home mr-1"></i> Dirección Completa</label>
                                    <input type="text" class="form-control" id="dirección_clientes" name="dirección_clientes" placeholder="Dirección exacta" maxlength="150">
                                    <small class="form-text text-muted">Dirección exacta incluyendo puntos de referencia</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="correo_clientes"><i class="fas fa-envelope mr-1"></i> Correo Electrónico</label>
                                    <div class="input-group">
                                        <input type="email" class="form-control" placeholder="Correo electrónico" id="correo_clientes" name="correo_clientes" maxlength="70">
                                        <div class="input-group-append">
                                            <span class="input-group-text">@ejemplo.com</span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Correo electrónico para contacto y notificaciones</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Estado -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-power-off mr-2"></i>Estado del Cliente</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="clientes_activo" name="clientes_activo" checked>
                                    <label class="custom-control-label" for="clientes_activo"><i class="fas fa-user-check mr-1"></i>Cliente Activo</label>
                                </div>
                                <small class="form-text text-muted">Active o desactive el estado del cliente en el sistema</small>
                            </div>
                        </div>
                    </div>

                    <!-- Sección de Programa de Puntos -->
                    <div class="card border-primary" id="card_puntos_cliente" style="display: none;">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-coins mr-2"></i>Programa de Puntos</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-6 mb-3">
                                    <label><i class="fas fa-star mr-1"></i> Puntos Acumulados</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control" id="puntos_acumulados" readonly>
                                        <div class="input-group-append">
                                            <span class="input-group-text">Puntos</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label><i class="fas fa-calendar-alt mr-1"></i> Última Actualización</label>
                                    <input type="text" class="form-control" id="puntos_ultima_actualizacion" readonly>
                                </div>
                            </div>
                            <button type="button" class="btn btn-info btn-block" id="btn_ver_historial_puntos">
                                <i class="fas fa-history mr-1"></i> Ver Historial Completo
                            </button>
                        </div>
                    </div>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="reg_cliente" form="formClientes">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="edi_cliente" form="formClientes">
                    <i class="fas fa-edit fa-lg mr-1"></i> Confirmar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL CLIENTES-->

<!-- Modal para Historial de Puntos -->
<div class="modal fade" id="modal_historial_puntos">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h4 class="modal-title"><i class="fas fa-history mr-2"></i>Historial de Puntos</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row mb-3">
                    <div class="col-md-6">
                        <h5><span id="nombre_cliente_puntos"></span></h5>
                    </div>
                    <div class="col-md-6 text-right">
                        <h5>Total: <span class="badge badge-primary" id="total_puntos_historial">0</span> puntos</h5>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-header-gradient table-striped table-condensed table-hover" id="tabla_historial_puntos" style="width:100%">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Tipo</th>
                                <th>Puntos</th>
                                <th>Descripción</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- Datos se cargarán por AJAX -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>

<!--INICIO MODAL PROVEEDORES-->
<div class="modal fade" id="modal_registrar_proveedores">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title">Registro de Proveedores</h4> <!-- Quitado el ícono aquí -->
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formProveedores" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="proveedores_id" name="proveedores_id" class="form-control">
   
                    <!-- Sección de Información Básica -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">Información Básica</h5> <!-- Quitado el ícono aquí -->
                        </div>
                        <div class="card-body">                           
                            <div class="form-row">
                                <div class="col-md-8 mb-3">
                                    <label for="nombre_proveedores"><i class="fas fa-truck mr-1"></i>Proveedor <span class="priority">*</span></label>
                                    <input type="text" class="form-control" id="nombre_proveedores" name="nombre_proveedores" placeholder="Nombre del proveedor" maxlength="150" required>
                                    <small class="form-text text-muted">Nombre completo o razón social del proveedor</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="rtn_proveedores">
                                        <i class="fas fa-id-card mr-1"></i>Identidad o RTN
                                    </label>

                                    <div class="input-group rtn-input-group">
                                        <input 
                                            type="number" 
                                            class="form-control" 
                                            id="rtn_proveedores" 
                                            name="rtn_proveedores" 
                                            placeholder="RTN" 
                                            maxlength="14" 
                                            oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);"
                                        >

                                        <div class="input-group-append" id="grupo_editar_rtn_proveedores">
                                            <button 
                                                type="button" 
                                                class="btn btn-success editar_rtn btn-editar-rtn" 
                                                data-toggle="tooltip" 
                                                title="Editar RTN"
                                            >
                                                <i class="fas fa-edit mr-1"></i>
                                                <span>Editar</span>
                                            </button>
                                        </div>
                                    </div>

                                    <small class="form-text text-muted">Número de identidad (13 dígitos) o RTN (14 dígitos)</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-3 mb-3">
                                    <label for="fecha_proveedores"><i class="fas fa-calendar-alt mr-1"></i>Fecha <span class="priority">*</span></label>
                                    <input type="date" required id="fecha_proveedores" name="fecha_proveedores" value="<?php echo date('Y-m-d'); ?>" class="form-control">
                                    <small class="form-text text-muted">Fecha de registro del proveedor</small>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="departamento_proveedores"><i class="fas fa-map-marker-alt mr-1"></i>Departamento</label>
                                    <select class="form-control izzy-select2" id="departamento_proveedores" name="departamento_proveedores" title="Seleccione departamento" data-placeholder="Seleccione departamento">
                                    </select>
                                    <small class="form-text text-muted">Departamento donde se ubica el proveedor</small>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="municipio_proveedores"><i class="fas fa-map-marked-alt mr-1"></i>Municipio</label>
                                    <select class="form-control izzy-select2" id="municipio_proveedores" name="municipio_proveedores" title="Seleccione municipio" data-placeholder="Seleccione municipio">
                                    </select>
                                    <small class="form-text text-muted">Municipio donde se ubica el proveedor</small>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="telefono_proveedores"><i class="fas fa-phone-alt mr-1"></i>Teléfono</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                        </div>
                                        <input type="text" class="form-control" id="telefono_proveedores" name="telefono_proveedores" placeholder="Número de teléfono">
                                    </div>
                                    <small class="form-text text-muted">Número de contacto principal</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Contacto y Ubicación -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">Contacto y Ubicación</h5> <!-- Quitado el ícono aquí -->
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="dirección_proveedores"><i class="fas fa-home mr-1"></i>Dirección</label>
                                    <input type="text" class="form-control" id="dirección_proveedores" name="dirección_proveedores" placeholder="Dirección completa" maxlength="150">
                                    <small class="form-text text-muted">Dirección exacta del proveedor</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="correo_proveedores"><i class="fas fa-envelope mr-1"></i>Correo</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-at"></i></span>
                                        </div>
                                        <input type="email" class="form-control" placeholder="Correo electrónico" id="correo_proveedores" name="correo_proveedores" maxlength="70">
                                        <div class="input-group-append">
                                            <span class="input-group-text">@ejemplo.com</span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Correo electrónico para contacto</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Estado -->
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">Estado del Proveedor</h5> <!-- Quitado el ícono aquí -->
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="proveedores_activo" name="proveedores_activo" checked>
                                    <label class="custom-control-label" for="proveedores_activo">Proveedor Activo</label>
                                </div>
                                <small class="form-text text-muted">Active o desactive el estado del proveedor en el sistema</small>
                            </div>
                        </div>
                    </div>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="reg_proveedor" form="formProveedores">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="edi_proveedor" form="formProveedores">
                    <i class="fas fa-edit fa-lg mr-1"></i> Confirmar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL PROVEEDORES-->

<!--INICIO MODAL BUSQUEDA DE PRODUCTOS EN FACTURACION-->
<div class="modal fade fm-modal" id="modal_buscar_productos_facturacion" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header fm-modal-header">
        <div>
          <h4 class="modal-title mb-0">Buscar Productos - Facturación</h4>
          <small>Seleccione un producto o servicio para agregarlo a la factura.</small>
        </div>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body fm-modal-body">
        <form class="FormularioAjax fm-form" id="formulario_busqueda_productos_facturacion">
          <input type="hidden" id="row" name="row" class="form-control">
          <input type="hidden" id="col" name="col" class="form-control">
          
<div class="fm-section-card fm-filter-card mb-3">
  <div class="fm-section-header">
    <div>
      <h6 class="mb-0"><i class="fas fa-filter mr-1"></i>Filtro de productos</h6>
      <small>Use los criterios necesarios y aplique la búsqueda.</small>
    </div>
    <button type="button" class="btn btn-outline-secondary btn-sm fm-toggle-filter" data-target="#productosFacturaFiltrosContenido" aria-expanded="true">
      <i class="fas fa-chevron-up mr-1"></i><span>Ocultar</span>
    </button>
  </div>
  <div id="productosFacturaFiltrosContenido" class="fm-section-body">
    
<div class="fm-filter-row">
  <div class="fm-filter-field fm-filter-field-wide">
    <label>Bodega</label>
    <select id="almacen_facturas" name="almacen_facturas" class="form-control izzy-select2" title="Bodega" data-width="100%" data-placeholder="Bodega"></select>
  </div>
</div>
  </div>
</div>
          <div class="fm-directory-card">
<div class="fm-list-toolbar">
  <div class="fm-toolbar-left"><button type="button" id="btnActualizarProductosFm" class="btn table_actualizar btn-secondary ocultar btn-sm mr-2 mb-2"><i class="fas fa-sync-alt mr-1"></i>Actualizar</button><button type="button" id="btnNuevoProductoFm" class="btn table_crear btn-primary ocultar btn-sm mr-2 mb-2"><i class="fas fa-plus mr-1"></i>Ingresar</button></div>
  <div class="fm-toolbar-right">
    <label class="fm-page-size">Mostrar
      <select id="productosFacturaPageSize" class="form-control form-control-sm fm-page-size-select izzy-select2">
        <option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option>
      </select>
      registros
    </label>
    <div class="btn-group btn-group-sm fm-view-switch" role="group" aria-label="Tipo de vista">
      <button type="button" class="btn btn-outline-secondary fm-view-btn active" data-list="productosFactura" data-view="detalle" title="Vista detalle"><i class="fas fa-list"></i></button>
      <button type="button" class="btn btn-outline-secondary fm-view-btn" data-list="productosFactura" data-view="miniatura" title="Vista miniatura"><i class="fas fa-th-large"></i></button>
    </div>
    <div class="fm-search-wrap">
      <i class="fas fa-search"></i>
      <input type="search" id="productosFacturaSearch" class="form-control form-control-sm" placeholder="Buscar..." autocomplete="off">
      <button type="button" class="fm-search-clear" data-list="productosFactura" title="Limpiar búsqueda"><i class="fas fa-times"></i></button>
    </div>
  </div>
</div>
<div id="productosFacturaListado" class="fm-listado" data-list="productosFactura"></div>
<div class="fm-list-footer">
  <span id="productosFacturaInfo" class="fm-list-info">0 registros</span>
  <div id="productosFacturaPaginacion" class="fm-pagination"></div>
</div></div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-1"></i>Cerrar</button>
      </div>
    </div>
  </div>
</div>
<!--FIN MODAL BUSQUEDA DE PRODUCTOS EN FACTURACION-->

<!--INICIO MODAL BUSQUEDA DE PRODUCTOS EN COTIZACIONES-->
<div class="modal fade" id="modal_buscar_productos_cotizacion">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Buscar Productos - Cotización</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="container"></div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formulario_busqueda_productos_cotizacion">
                    <input type="hidden" id="row" name="row" class="form-control" />
                    <input type="hidden" id="col" name="col" class="form-control" />

                    <div class="form-group">
                        <div class="form-group mx-sm-3 mb-1">
                            <div class="input-group">
                                <div class="input-group-append">
                                    <span class="input-group-text">
                                        <div class="sb-nav-link-icon"></div>Bodega
                                    </span>
                                    <select id="almacen" name="almacen" class="izzy-select2" title="Bodega"
 data-width="100%" data-placeholder="Bodega">
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-12">
                        <div class="overflow-auto">
                            <table id="DatatableProductosBusquedaCotizacion"
                                class="table table-header-gradient table-striped table-condensed table-hover" style="width:100%">
                                <thead>
                                    <tr>
                                        <th>Seleccione</th>
                                        <th>Imagen</th>
                                        <th>Bar Code</th>
                                        <th>Producto</th>
                                        <th>Cantidad</th>
                                        <th>Medida</th>
                                        <th>Categoria</th>
                                        <th>Venta</th>
                                        <th>Almacén</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL BUSQUEDA DE PRODUCTOS EN COTIZACIONES-->

<!--INICIO MODAL BUSQUEDA DE PRODUCTOS EN COMPRAS-->
<div class="modal fade" id="modal_buscar_productos_compras">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title"> Buscar Productos</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="container"></div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formulario_busqueda_productos_compras">
                    <input type="hidden" id="row" name="row" class="form-control" />
                    <input type="hidden" id="col" name="col" class="form-control" />

                    <div class="col-md-12">
                        <div class="overflow-auto">
                            <table id="DatatableProductosBusquedaCompra"
                                class="table table-header-gradient table-striped table-condensed table-hover" style="width:100%">
                                <thead>
                                    <tr>
                                        <th>Seleccione</th>
                                        <th>Imagen</th>
                                        <th>Bar Code</th>
                                        <th>Producto</th>
                                        <th>Medida</th>
                                        <th>Categoria</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL BUSQUEDA DE PRODUCTOS EN COMPRAS-->

<!--INICIO MODAL BUSQUEDA DE PRODUCTOS MOVIMIENTOS-->
<div class="modal fade" id="modal_buscar_productos_movimientos">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Buscar Productos</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="container"></div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formulario_busqueda_productos_movimientos">
                    <input type="hidden" id="row" name="row" class="form-control" />
                    <input type="hidden" id="col" name="col" class="form-control" />
                    <div class="form-group">
                        <div class="col-md-12">
                            <div class="overflow-auto">
                                <table id="DatatableProductosBusquedaMovimientos"
                                    class="table table-header-gradient table-striped table-condensed table-hover" style="width:100%">
                                    <thead>
                                        <tr>
                                            <th>Seleccione</th>
                                            <th>Producto</th>
                                            <th>Cantidad</th>
                                            <th>Medida</th>
                                            <th>Categoria</th>
                                            <th>Precio Venta</th>
                                            <th>Almacén</th>
                                        </tr>
                                    </thead>
                                </table>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL BUSQUEDA DE PRODUCTOS MOVIMIENTOS-->

<!--INICIO MODAL BUSQUEDA DE COLABORADORES EN FACTURACION-->
<div class="modal fade fm-modal" id="modal_buscar_colaboradores_facturacion" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header fm-modal-header">
        <div>
          <h4 class="modal-title mb-0">Buscar Colaboradores</h4>
          <small>Seleccione el vendedor responsable de la factura.</small>
        </div>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body fm-modal-body">
        <form class="FormularioAjax fm-form" id="formulario_busqueda_colaboradores_facturacion">
          <div class="fm-directory-card">
<div class="fm-list-toolbar">
  <div class="fm-toolbar-left"><button type="button" id="btnActualizarColaboradoresFm" class="btn table_actualizar btn-secondary ocultar btn-sm mr-2 mb-2"><i class="fas fa-sync-alt mr-1"></i>Actualizar</button><button type="button" id="btnNuevoColaboradorFm" class="btn table_crear btn-primary ocultar btn-sm mr-2 mb-2"><i class="fas fa-plus mr-1"></i>Ingresar</button></div>
  <div class="fm-toolbar-right">
    <label class="fm-page-size">Mostrar
      <select id="colaboradoresFacturaPageSize" class="form-control form-control-sm fm-page-size-select izzy-select2">
        <option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option>
      </select>
      registros
    </label>
    <div class="btn-group btn-group-sm fm-view-switch" role="group" aria-label="Tipo de vista">
      <button type="button" class="btn btn-outline-secondary fm-view-btn active" data-list="colaboradoresFactura" data-view="detalle" title="Vista detalle"><i class="fas fa-list"></i></button>
      <button type="button" class="btn btn-outline-secondary fm-view-btn" data-list="colaboradoresFactura" data-view="miniatura" title="Vista miniatura"><i class="fas fa-th-large"></i></button>
    </div>
    <div class="fm-search-wrap">
      <i class="fas fa-search"></i>
      <input type="search" id="colaboradoresFacturaSearch" class="form-control form-control-sm" placeholder="Buscar..." autocomplete="off">
      <button type="button" class="fm-search-clear" data-list="colaboradoresFactura" title="Limpiar búsqueda"><i class="fas fa-times"></i></button>
    </div>
  </div>
</div>
<div id="colaboradoresFacturaListado" class="fm-listado" data-list="colaboradoresFactura"></div>
<div class="fm-list-footer">
  <span id="colaboradoresFacturaInfo" class="fm-list-info">0 registros</span>
  <div id="colaboradoresFacturaPaginacion" class="fm-pagination"></div>
</div></div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-1"></i>Cerrar</button>
      </div>
    </div>
  </div>
</div>
<!--FIN MODAL BUSQUEDA DE COLABORADORES EN FACTURACION-->

<!-- MODAL COLABORADORES -->
<div class="modal fade izzy-standard-modal izzy-standard-modal-lg" id="modal_registrar_colaboradores" tabindex="-1" aria-labelledby="modal_registrar_colaboradores-title">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <div class="izzy-standard-heading"><span class="izzy-standard-heading-icon"><i class="fas fa-id-card" aria-hidden="true"></i></span><div><h4 class="modal-title" id="modal_registrar_colaboradores-title"><span id="izzy-colaborador-modal-title">Gestión de colaboradores</span></h4><p class="izzy-standard-subtitle">Administra tu información personal y laboral.</p></div></div>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            
            <div class="modal-body">
                <form class="FormularioAjax" id="formColaboradores" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="colaborador_id" name="colaborador_id">

                    <div class="izzy-profile-summary d-none" id="izzy-profile-summary">
                        <span class="account-avatar" aria-hidden="true" id="izzy-profile-initials"></span><strong id="izzy-profile-name">Mi perfil</strong><span data-profile-protection class="account-pill" hidden></span><small id="izzy-profile-affiliation"></small><small id="izzy-profile-customer" hidden></small>
                        <button type="button" class="btn btn-primary" id="izzy-profile-security"><i class="fas fa-shield-alt mr-1" aria-hidden="true"></i> Verificación en dos pasos</button>
                        <button type="button" class="btn btn-secondary" data-account-password><i class="fas fa-key"></i> Cambiar contraseña</button>
                        <button type="button" class="btn btn-secondary" data-toggle="modal" data-target="#izzyAccountSecurity"><i class="fas fa-user-shield"></i> Seguridad de la cuenta</button>
                    </div>
                    <div id="izzy-perfil-enlace-soporte" class="account-context" hidden>
                        <span><i class="fas fa-id-card text-primary"></i> Código de cliente <strong data-perfil-codigo></strong></span>
                        <button type="button" class="btn btn-primary" data-copiar-codigo><i class="fas fa-copy"></i> Copiar código</button>
                        <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#izzySupportPinModal"><i class="fas fa-key"></i> PIN de soporte</button>
                    </div>

                    <!-- Sección de Información Básica -->
                    <div class="account-section account-personal">
                        <div class="card-header bg-secondary text-white">
                            <h5 class="mb-0"><i class="far fa-user mr-2" aria-hidden="true"></i>Datos personales</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row account-personal-grid"><div class="col-md-6 form-group">
                                <label class="required" for="nombre_colaborador_perfil"><i class="fas fa-user mr-1"></i>Nombre Completo</label>
                                <input type="text" class="form-control" id="nombre_colaborador_perfil" name="nombre_colaborador" data-required="true">
                                <small class="form-text text-muted">Nombre y apellidos del colaborador</small>
                            </div>
                            
                            <div class="col-md-6 form-group">
                                    <label for="identidad_colaborador"><i class="fas fa-id-badge mr-1"></i>Número de Identidad </label>
                                    <input type="number" class="form-control" id="identidad_colaborador" name="identidad_colaborador" 
                                           maxlength="13" oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);">
                                    <small class="form-text text-muted">Documento de identificación oficial</small>
                                </div>
                                <div class="col-md-6 form-group">
                                    <label for="telefono_colaborador"><i class="fas fa-phone mr-1"></i>Teléfono de Contacto </label>
                                    <input type="number" class="form-control" id="telefono_colaborador" name="telefono_colaborador" 
                                           maxlength="8" oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);">
                                    <small class="form-text text-muted">Número celular o telefónico principal</small>
                                </div>
                                <div class="col-md-6 form-group account-profile-status"><label for="izzy-profile-email">Correo electrónico</label><input class="form-control" id="izzy-profile-email" data-account-profile-email type="email" readonly></div>
                            </div>
                        </div>
                    </div>

                    <!-- Sección de Datos Laborales -->
                    <div class="account-section account-employment">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-briefcase mr-2" aria-hidden="true"></i>Información laboral</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-6 form-group">
                                    <label class="required" for="fecha_ingreso_colaborador"><i class="fas fa-calendar-plus mr-1"></i>Fecha de Ingreso </label>
                                    <input type="date" class="form-control" id="fecha_ingreso_colaborador" name="fecha_ingreso_colaborador" 
                                           value="<?php echo date('Y-m-d'); ?>" required>
                                    <small class="form-text text-muted">Fecha en que inició labores en la empresa</small>
                                </div>
                                <div class="col-md-6 form-group">
                                    <label for="fecha_egreso_colaborador"><i class="fas fa-calendar-minus mr-1"></i>Fecha de Egreso</label>
                                    <input type="date" class="form-control" id="fecha_egreso_colaborador" name="fecha_egreso_colaborador">
                                    <small class="form-text text-muted">Fecha de retiro (dejar vacío si sigue activo)</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-6 form-group">
                                    <label class="required" for="puesto_colaborador"><i class="fas fa-briefcase mr-1"></i>Puesto o Cargo </label>
                                    <select id="puesto_colaborador" name="puesto_colaborador" class="form-control izzy-select2" 
 title="Seleccione el puesto" data-required="true" data-placeholder="Seleccione el puesto">
                                        <option value="">Seleccione un puesto</option>
                                    </select>
                                    <small class="form-text text-muted">Posición dentro de la organización</small>
                                </div>
                                <div class="col-md-6 form-group">
                                    <label class="required" for="colaborador_empresa_id"><i class="fas fa-building mr-1"></i>Empresa Asignada </label>
                                    <select id="colaborador_empresa_id" name="colaborador_empresa_id" class="form-control izzy-select2" 
 title="Seleccione la empresa" required data-placeholder="Seleccione la empresa">
                                        <option value="">Seleccione una empresa</option>
                                    </select>
                                    <small class="form-text text-muted">Empresa o sucursal principal</small>
                                </div>
                            </div>
                            
                            <div class="form-group" id="estado_colaborador">
                                <label><i class="fas fa-user-check mr-1"></i>Estado Laboral</label>
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="colaboradores_activo" name="colaboradores_activo" checked>
                                    <label class="custom-control-label" for="colaboradores_activo">Colaborador Activo</label>
                                </div>
                                <small class="form-text text-muted">Desactive si el colaborador ya no labora en la empresa</small>
                            </div>
                        </div>
                    </div>

                    <section class="account-profile-status account-card account-profile-company">
                        <h5 class="account-section-heading"><i class="fas fa-building" aria-hidden="true"></i> Empresa</h5>
                        <dl class="account-data-list">
                            <div><dt>Empresa</dt><dd data-profile-company></dd></div>
                            <div><dt>Rol</dt><dd><span data-account-profile-role>Sin consultar</span></dd></div>
                            <div><dt>Cargo</dt><dd data-profile-position></dd></div>
                        </dl>
                    </section>
                    <section class="account-profile-status account-card account-profile-state" aria-label="Estado de seguridad">
                        <h5 class="account-section-heading"><i class="fas fa-shield-alt" aria-hidden="true"></i> Estado de seguridad</h5>
                        <dl class="account-data-list account-profile-state-data">
                            <div><dt>Verificación en dos pasos</dt><dd aria-live="polite"><span data-account-profile-state>Sin consultar</span></dd></div>
                            <div hidden data-profile-activity><dt>Última actividad registrada</dt><dd data-account-profile-last></dd></div>
                            <div><dt>Sesión actual</dt><dd><span class="account-pill account-pill--info"><i class="fas fa-desktop" aria-hidden="true"></i> Sesión web</span></dd></div>
                        </dl>
                    </section>
                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg"></i> Cancelar
                </button>
                <button type="submit" class="btn btn-success" id="reg_colaborador" form="formColaboradores" style="display: none;">
                    <i class="far fa-save fa-lg"></i> Registrar
                </button>
                <button type="submit" class="btn btn-success" id="edi_colaborador" form="formColaboradores" style="display: none;">
                    <i class="fas fa-edit fa-lg"></i> Confirmar
                </button>
            </div>
        </div>
    </div>
</div>



<!--INICIO MODAL BUSQUEDA DE EMPRESAS-->
<div class="modal fade" id="modal_buscar_empresa">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Buscar Empresa</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="container"></div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formulario_busqueda_empreasa">
                    <div class="form-group">
                        <div class="col-md-12">
                            <div class="overflow-auto">
                                <table id="DatatableBusquedaEmpresas"
                                    class="table table-header-gradient table-striped table-condensed table-hover" style="width:100%">
                                    <thead>
                                        <tr>
                                            <th>Seleccione</th>
                                            <th>Razón Social</th>
                                            <th>Empresa</th>
                                            <th>Correo</th>
                                            <th>RTN</th>
                                        </tr>
                                    </thead>
                                </table>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL BUSQUEDA DE EMPRESAS-->

<!--INICIO MODAL BUSQUEDA DE EMPRESAS-->
<div class="modal fade" id="modal_buscar_empresa">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Buscar Empresa</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="container"></div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formulario_busqueda_empreasa">
                    <div class="form-group">
                        <div class="col-md-12">
                            <div class="overflow-auto">
                                <table id="DatatableBusquedaEmpresas"
                                    class="table table-header-gradient table-striped table-condensed table-hover" style="width:100%">
                                    <thead>
                                        <tr>
                                            <th>Seleccione</th>
                                            <th>Razón Social</th>
                                            <th>Empresa</th>
                                            <th>Correo</th>
                                            <th>RTN</th>
                                        </tr>
                                    </thead>
                                </table>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL BUSQUEDA DE EMPRESAS-->

<!--INICIO MODAL EMPRESA-->
<div class="modal fade" id="modal_registrar_empresa">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-building mr-2"></i>Registro de Empresa</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formEmpresa" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="empresa_id" name="empresa_id" class="form-control">
                    
                    <!-- Sección de Información General -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-info-circle mr-2"></i>Información General</h5>
                        </div>
                        <div class="card-body">                           
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="empresa_razon_social"><i class="fas fa-file-signature mr-1"></i>Razón Social <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <input type="text" name="empresa_razon_social" id="empresa_razon_social" class="form-control" placeholder="Razón Social" maxlength="254" required>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="far fa-building"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Nombre legal de la empresa</small>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="empresa_empresa"><i class="fas fa-signature mr-1"></i>Empresa <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <input type="text" name="empresa_empresa" id="empresa_empresa" class="form-control" placeholder="Nombre comercial" maxlength="254" required>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-store"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Nombre comercial de la empresa</small>
                                </div>
                            </div>                            
                            
                            <div class="form-row">
                                <div class="col-md-6 mb-3">
                                    <label for="rtn_empresa"><i class="fas fa-id-card-alt mr-1"></i>RTN <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <input type="text" name="rtn_empresa" id="rtn_empresa" class="form-control" placeholder="RTN" maxlength="14" required>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-id-card"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Registro Tributario Nacional (14 dígitos)</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="sitioweb_empresa"><i class="fas fa-globe-americas mr-1"></i>Sitio WEB</label>
                                    <div class="input-group">
                                        <input type="text" name="sitioweb_empresa" id="sitioweb_empresa" class="form-control" placeholder="Sitio WEB" maxlength="150">
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-link"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">URL del sitio web de la empresa</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Contacto -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-address-book mr-2"></i>Información de Contacto</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-6 mb-3">
                                    <label for="telefono_empresa"><i class="fas fa-phone-alt mr-1"></i>Teléfono</label>
                                    <div class="input-group">
                                        <input type="text" name="telefono_empresa" id="telefono_empresa" class="form-control" placeholder="Teléfono" maxlength="8">
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Teléfono principal de contacto</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="empresa_celular"><i class="fab fa-whatsapp mr-1"></i>WhatsApp</label>
                                    <div class="input-group">
                                        <input type="text" name="empresa_celular" id="empresa_celular" class="form-control" placeholder="Teléfono" maxlength="8">
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fab fa-whatsapp"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Número de WhatsApp para contacto</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="correo_empresa"><i class="fas fa-envelope mr-1"></i>Correo</label>
                                    <div class="input-group">
                                        <input type="email" class="form-control" placeholder="Correo" id="correo_empresa" name="correo_empresa" maxlength="70">
                                        <div class="input-group-append">
                                            <span class="input-group-text">@correo.com</span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Correo electrónico principal</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Imágenes -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-images mr-2"></i>Imágenes y Logos</h5>
                        </div>

                        <div class="card-body">
                            <div class="form-row">
                                <!-- Columna: Logotipo -->
                                <div class="col-md-6 mb-3">
                                    <label><i class="fas fa-image mr-1"></i>Logotipo</label>

                                    <div class="file-upload-container">
                                        <div class="file-upload-area image-upload-area" id="logoDropArea" tabindex="0" aria-label="Zona para arrastrar y soltar logotipo">
                                        <i class="fas fa-image fa-3x mb-2"></i>
                                        <p class="mb-2">
                                            Arrastra tu logotipo aquí,
                                            <button type="button" class="btn btn-primary btn-sm ml-1 btn-file-chooser" id="btnSelectLogo">
                                            <i class="fas fa-image mr-1"></i> Seleccionar logotipo
                                            </button>
                                            <span class="paste-text ml-1">o pega en cualquier área</span>
                                        </p>

                                        <!-- input file oculto (lo dispara el botón) -->
                                        <input type="file" id="logotipo" name="logotipo" accept="image/*" class="file-upload-input d-none">

                                        <div class="file-preview" id="logoPreview"></div>
                                        </div>

                                        <div class="file-info" id="logoInfo">Ningún archivo seleccionado</div>
                                    </div>

                                    <small class="form-text text-muted">
                                        Logo principal de la empresa (formatos: JPG, PNG, GIF • Máx. 2MB)
                                    </small>
                                </div>

                               <!-- Columna: Firma Documento -->
                                <div class="col-md-6 mb-3">
                                    <label><i class="fas fa-signature mr-1"></i>Firma Documento</label>

                                    <div class="file-upload-container">
                                        <div class="file-upload-area image-upload-area" id="firmaDropArea" tabindex="0" aria-label="Zona para arrastrar y soltar firma">
                                        <i class="fas fa-signature fa-3x mb-2"></i>
                                        <p class="mb-2">
                                            Arrastra tu firma aquí,
                                            <button type="button" class="btn btn-primary btn-sm ml-1 btn-file-chooser" id="btnSelectFirma">
                                            <i class="fas fa-signature mr-1"></i> Seleccionar firma
                                            </button>
                                            <span class="paste-text ml-1">o pega en cualquier área</span>
                                        </p>

                                        <!-- input file oculto (lo dispara el botón) -->
                                        <input type="file" id="firma_documento" name="firma_documento" accept="image/*" class="file-upload-input d-none">

                                        <div class="file-preview" id="firmaPreview"></div>
                                        </div>

                                        <div class="file-info" id="firmaInfo">Ningún archivo seleccionado</div>
                                    </div>

                                    <small class="form-text text-muted">
                                        Firma para documentos oficiales (formatos: JPG, PNG, GIF • Máx. 2MB)
                                    </small>
                                </div>

                            </div>
                        </div>
                    </div>

                    
                    <!-- Sección de Información Adicional -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-info-circle mr-2"></i>Información Adicional</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="facebook_empresa"><i class="fab fa-facebook mr-1"></i>Facebook</label>
                                    <div class="input-group">
                                        <textarea id="facebook_empresa" name="facebook_empresa" placeholder="Facebook" class="form-control" maxlength="100" rows="2"></textarea>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fab fa-facebook-f"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">URL o información de Facebook</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="horario_empresa"><i class="fas fa-clock mr-1"></i>Horario</label>
                                    <div class="input-group">
                                        <textarea id="horario_empresa" name="horario_empresa" placeholder="Horario de atención" class="form-control" maxlength="100" rows="2"></textarea>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="far fa-clock"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Horario de atención al público</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="empresa_eslogan"><i class="fas fa-quote-left mr-1"></i>Eslogan</label>
                                    <div class="input-group">
                                        <textarea id="empresa_eslogan" name="empresa_eslogan" placeholder="Eslogan o lema" class="form-control" maxlength="100" rows="2"></textarea>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-comment"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Eslogan o lema de la empresa</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="empresa_otra_informacion"><i class="fas fa-info-circle mr-1"></i>Otra Información</label>
                                    <div class="input-group">
                                        <textarea id="empresa_otra_informacion" name="empresa_otra_informacion" placeholder="Información adicional" class="form-control" maxlength="100" rows="4"></textarea>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-info"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Cualquier información adicional relevante</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="direccion_empresa"><i class="fas fa-map-marked-alt mr-1"></i>Dirección</label>
                                    <div class="input-group">
                                        <textarea id="direccion_empresa" name="direccion_empresa" placeholder="Dirección física" class="form-control" maxlength="100" rows="4"></textarea>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-map-marker-alt"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Dirección física completa de la empresa</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Estado -->
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-power-off mr-2"></i>Estado de la Empresa</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="empresa_activo" name="empresa_activo" value="1" checked>
                                    <label class="custom-control-label" for="empresa_activo">Empresa Activa</label>
                                </div>
                                <small class="form-text text-muted">Active o desactive el estado de la empresa en el sistema</small>
                            </div>
                        </div>
                    </div>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="reg_empresa" form="formEmpresa">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="edi_empresa" form="formEmpresa">
                    <i class="fas fa-edit fa-lg mr-1"></i> Confirmar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL EMPRESA-->

<!--INICIO MODAL CAJAS-->
<div class="modal fade" id="modal_registrar_cajas">
    <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-cash-register mr-2"></i>Registro de Cajas</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formCajas" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <!-- Sección de Información de la Caja -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-info-circle mr-2"></i>Información de la Caja</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <div class="input-group mb-3">
                                        <input type="hidden" id="cajas_id" name="cajas_id" class="form-control">
                                        <input type="text" id="proceso_cajas" class="form-control" readonly>
                                        <div class="input-group-append">
                                            <span class="input-group-text">
                                                <i class="fas fa-plus-square"></i>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="nombre_caja"><i class="fas fa-cash-register mr-1"></i>Caja <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <input type="text" class="form-control" placeholder="Nombre de la caja" id="nombre_caja" name="nombre_caja" readonly required>
                                        <div class="input-group-append" id="obtener_caja">
                                            <button type="button" class="btn btn-outline-success" data-toggle="tooltip" title="Actualizar caja">
                                                <i class="fas fa-sync-alt"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Nombre identificador de la caja</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="descripcion_caja"><i class="fas fa-align-left mr-1"></i>Descripción <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <input type="text" name="descripcion_caja" id="descripcion_caja" class="form-control" placeholder="Descripción de la caja" maxlength="50" required>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-info-circle"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Descripción detallada de la caja</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Estado -->
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-power-off mr-2"></i>Estado de la Caja</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="caja_estado" name="caja_estado" value="1" checked>
                                    <label class="custom-control-label" for="caja_estado">Caja Activa</label>
                                </div>
                                <small class="form-text text-muted">Active o desactive el estado de la caja en el sistema</small>
                            </div>
                        </div>
                    </div>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="reg_caja" form="formCajas">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="edi_caja" form="formCajas">
                    <i class="fas fa-edit fa-lg mr-1"></i> Confirmar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL CAJAS-->

<!--INICIO MODAL APERTURA CAJA-->
<div class="modal fade izzy-standard-modal izzy-pos-dialog" id="modal_apertura_caja" data-izzy-modal-portal data-backdrop="static" tabindex="-1" aria-labelledby="titulo-modal-caja">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <div class="rs-caja-heading">
                    <i class="fas fa-cash-register" aria-hidden="true"></i>
                    <div><h4 class="modal-title" id="titulo-modal-caja">Apertura de caja</h4>
                    <p id="subtitulo-modal-caja" class="rs-caja-subtitle">Inicia la operación de tu punto de venta.</p></div>
                </div>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar" title="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formAperturaCaja" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="apertura_id" name="apertura_id" class="form-control">
                    <input type="hidden" id="colaboradores_id_apertura" name="colaboradores_id_apertura" class="form-control">

                    <!-- Sección de Información de Apertura -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-info-circle mr-2" aria-hidden="true"></i><span id="datos-modal-caja">Datos de apertura</span></h5>
                        </div>
                        <div class="card-body">                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="usuario_apertura"><i class="fas fa-user mr-1"></i>Usuario</label>
                                    <input type="text" class="form-control" placeholder="Usuario responsable" id="usuario_apertura" name="usuario_apertura" readonly required>
                                    <small class="form-text text-muted">Usuario que realizará la apertura</small>
                                </div>
                            </div>
                            
                            <div class="form-row" id="monto_apertura_grupo">
                                <div class="col-md-12 mb-3">
                                    <label for="monto_apertura"><i class="fas fa-money-bill-wave mr-1"></i>Monto Apertura</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text">L</span>
                                        </div>
                                        <input type="number" class="form-control" placeholder="0.00" id="monto_apertura" name="monto_apertura" step="0.01" value="">
                                    </div>
                                    <small class="form-text text-muted">Monto inicial en la caja</small>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="fecha_apertura"><i class="fas fa-calendar-alt mr-1"></i>Fecha</label>
                                    <input type="date" name="fecha_apertura" id="fecha_apertura" class="form-control" value="<?php echo date('Y-m-d'); ?>" required readonly>
                                    <small class="form-text text-muted">Fecha de apertura de caja</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group rs-caja-observaciones" id="rs-caja-observaciones" hidden>
                        <label for="observacion_apertura"><i class="fas fa-comment-alt mr-1" aria-hidden="true"></i> Observación <small>(opcional)</small></label>
                        <textarea class="form-control" id="observacion_apertura" name="observacion_apertura" maxlength="220" rows="2" disabled></textarea>
                    </div>
                    <div class="form-row" id="rs-caja-arqueo" hidden>
                        <div class="form-group col-md-5">
                            <label for="rs-efectivo-contado" class="required"><i class="fas fa-money-bill-wave text-success mr-1" aria-hidden="true"></i> Efectivo contado</label>
                            <div class="input-group">
                                <div class="input-group-prepend"><span class="input-group-text">L</span></div>
                                <input type="number" class="form-control" id="rs-efectivo-contado" name="efectivo_contado" min="0" max="999999999999.99" step="0.01" disabled>
                            </div>
                        </div>
                        <div class="form-group col-md-7">
                            <label for="rs-observacion-cierre"><i class="fas fa-comment-alt text-info mr-1" aria-hidden="true"></i> Observación de cierre</label>
                            <textarea class="form-control" id="rs-observacion-cierre" name="observacion_cierre" rows="2" maxlength="220" disabled></textarea>
                        </div>
                        <output class="col-12 mb-2 text-muted" id="rs-resumen-arqueo" for="rs-efectivo-contado" aria-live="polite"></output>
                    </div>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" type="button" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-primary" type="submit" style="display: none;" id="open_caja" form="formAperturaCaja">
                    <i class="fas fa-lock-open fa-lg mr-1"></i> Aperturar Caja
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="close_caja" form="formAperturaCaja">
                    <i class="fas fa-lock fa-lg mr-1"></i> Cerrar Caja
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL APERTURA CAJA-->

<!--INICIO MODAL PRODUCTOS-->
<?php
$izzyProductoMuestraPreparacion = ($izzyProducto['producto'] ?? '') === 'pos'
    ? (bool)array_intersect(['cocina', 'barra'], $izzyProducto['capacidades'])
    : isset($modeloEntrada, $rolEntorno) && $rolEntorno > 0
        && $modeloEntrada->getMenuAccesoLoginConsulta($rolEntorno, 'facturasRestaurante')->num_rows > 0;
?>
<div class="modal izzy-producto-dialog" id="modal_registrar_productos" data-backdrop="static" data-izzy-modal-portal data-izzy-modal-form tabindex="-1" aria-labelledby="izzy-producto-titulo">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <div><h4 id="izzy-producto-titulo" class="modal-title"><i class="fas fa-boxes mr-2" aria-hidden="true"></i>Registro de productos</h4><p class="mb-0">Completa la información comercial, el inventario y los impuestos.</p></div>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar" title="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
<nav class="izzy-producto-pestanas nav" role="tablist" aria-label="Registro de productos"><button type="button" id="producto-tab-general" class="nav-link active" data-toggle="tab" data-target="#producto-panel-general" role="tab" aria-controls="producto-panel-general" aria-selected="true"><i class="fas fa-cube" aria-hidden="true"></i> General</button><button type="button" id="producto-tab-inventario" class="nav-link" data-toggle="tab" data-target="#producto-panel-inventario" role="tab" aria-controls="producto-panel-inventario" aria-selected="false"><i class="fas fa-warehouse" aria-hidden="true"></i> Inventario</button><button type="button" id="producto-tab-configuracion" class="nav-link" data-toggle="tab" data-target="#producto-panel-configuracion" role="tab" aria-controls="producto-panel-configuracion" aria-selected="false"><i class="fas fa-cog" aria-hidden="true"></i> Configuración</button></nav>
            <div class="modal-body">
                <form class="FormularioAjax" id="formProductos" data-izzy-track-tabs action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="productos_id" name="productos_id" class="form-control">
                    <input type="hidden" name="producto_contexto" value="">
                    <?php $_SESSION['izzy_producto_csrf'] ??= bin2hex(random_bytes(32)); ?>
                    <input type="hidden" name="producto_csrf" value="<?= htmlspecialchars($_SESSION['izzy_producto_csrf'],ENT_QUOTES,'UTF-8') ?>">


<div class="tab-content">
<div id="producto-panel-general" class="tab-pane active show" role="tabpanel" aria-labelledby="producto-tab-general">
<section class="izzy-producto-seccion"><h5><i class="fas fa-info-circle" aria-hidden="true"></i> Información básica</h5>
<div class="form-row">
<div class="col-md-6 mb-3">
                                    <label for="bar_code_product">
                                        <i class="fas fa-barcode mr-1"></i>Código de Barra
                                    </label>

                                    <div class="input-group barcode-input-group">
                                        <input 
                                            type="text" 
                                            class="form-control" 
                                            id="bar_code_product" 
                                            name="bar_code_product" 
                                            placeholder="Código de Barra" 
                                            data-toggle="tooltip" 
                                            data-placement="top" 
                                            title="Si este campo está vacío o tiene el número cero el sistema genera un código de barra automáticamente siendo un valor único"
                                        >

                                        <div class="input-group-append" id="grupo_editar_bacode">
                                            <button 
                                                type="button" 
                                                class="btn btn-success editar_barcode btn-editar-barcode" 
                                                data-toggle="tooltip" 
                                                title="Editar Código de Barra"
                                            >
                                                <i class="fas fa-edit mr-1"></i>
                                                <span>Editar</span>
                                            </button>
                                        </div>
                                    </div>

                                    <small class="form-text text-muted">Dejar en blanco para generación automática</small>
                                </div>
<div class="col-md-6 mb-3">
                                    <label for="producto"><i class="fas fa-tag mr-1"></i>Producto <span class="priority">*</span></label>
                                    <input type="text" class="form-control" id="producto" name="producto" maxlength="50" oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);" placeholder="Nombre del producto" required>
                                    <small class="form-text text-muted">Nombre completo del producto (máx. 50 caracteres)</small>
                                </div>
<div class="col-md-6 mb-3 izzy-producto-media">
                                    <label id="producto-descripcion-etiqueta" for="descripcion"><i class="fas fa-align-left mr-1"></i>Descripción</label>
                                    <textarea id="descripcion" name="descripcion" hidden></textarea>
                                    <input type="hidden" name="descripcion_html" data-izzy-track>
                                    <div class="izzy-producto-editor">
                                        <div class="izzy-producto-editor-barra" role="group" aria-label="Formato de descripción">
                                            <?php foreach (['bold'=>['Negrita','bold'],'italic'=>['Cursiva','italic'],'underline'=>['Subrayado','underline'],'strikeThrough'=>['Tachado','strikethrough']] as $formato => [$texto, $icono]): ?>
                                                <button type="button" class="btn" data-producto-formato="<?= $formato ?>" aria-label="<?= $texto ?>" title="<?= $texto ?>"><i class="fas fa-<?= $icono ?>" aria-hidden="true"></i></button>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="izzy-producto-editor-texto" data-producto-editor contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="producto-descripcion-etiqueta" aria-describedby="producto-descripcion-ayuda"></div>
                                    </div>
                                    <small id="producto-descripcion-ayuda" class="form-text text-muted">Hasta 100 caracteres con formato.</small>
                                </div>
<div class="col-md-6 mb-3 izzy-producto-media">
                                <label><i class="fas fa-image mr-1"></i>Imagen del Producto</label>

                                <div class="file-upload-container">
                                    <div class="file-upload-area image-upload-area" id="productoDropArea" tabindex="0" aria-label="Zona para arrastrar y soltar imagen">
                                    <i class="fas fa-image fa-3x mb-2"></i>
                                    <p class="mb-2">
                                        <span class="drag-text">Arrastra la imagen del producto aquí,</span>
                                        <button type="button" class="btn btn-primary btn-sm ml-1 btn-file-chooser" id="btnSelectProductImage">
                                        <i class="fas fa-image mr-1"></i> Seleccionar imagen
                                        </button>
                                        <span class="paste-text ml-1">o pega en cualquier área</span>
                                    </p>

                                    <!-- input file oculto, lo disparamos con el botón -->
                                    <input type="file" id="imagen_producto" name="imagen_producto" data-izzy-track accept="image/*" class="file-upload-input d-none">

                                    <input type="hidden" name="eliminar_imagen_producto" value="0" data-izzy-track>
                                    <div class="file-preview" id="productoPreview"></div>
                                    </div>

                                    <div class="file-info" id="productoInfo" aria-live="polite">Ningún archivo seleccionado</div>
                                </div>

                                <small class="form-text text-muted">
                                    Imagen representativa del producto (formatos: JPG, PNG, GIF • Máx. 2MB)
                                </small>
                            </div></div>
</section>
<section class="izzy-producto-seccion"><h5><i class="fas fa-tags" aria-hidden="true"></i> Clasificación</h5>
<div class="form-row">
<div class="col-md-3 mb-3" style="display: none;">
                                    <label for="producto_empresa_id"><i class="fas fa-building mr-1"></i>Empresa <span class="priority">*</span></label>
                                    <select id="producto_empresa_id" name="producto_empresa_id" class="form-control izzy-select2" title="Seleccione una empresa" data-placeholder="Seleccione una empresa">
                                    </select>
                                </div>
<div class="col-md-4 mb-3">
                                    <label for="tipo_producto"><i class="fas fa-cubes mr-1"></i>Tipo Producto <span class="priority">*</span></label>
                                    <select id="tipo_producto" name="tipo_producto" required class="form-control izzy-select2" title="Seleccione tipo de producto" data-placeholder="Seleccione tipo de producto">
                                    </select>
                                    <small class="form-text text-muted">Tipo o clasificación del producto</small>
                                </div>
<div class="col-md-4 mb-3 confCategoria">
                                    <label for="producto_categoria"><i class="fas fa-folder mr-1"></i>Categoria</label>
                                    <select class="form-control izzy-select2" id="producto_categoria" name="producto_categoria" required title="Seleccione categoría" data-placeholder="Seleccione categoría">
                                    </select>
                                    <small class="form-text text-muted">Categoría del producto</small>
                                </div>
<div class="col-md-4 mb-3">
                                    <label for="medida"><i class="fas fa-ruler-combined mr-1"></i>Medida <span class="priority">*</span></label>
                                    <select id="medida" name="medida" required class="form-control izzy-select2" title="Seleccione medida" data-placeholder="Seleccione medida">
                                    </select>
                                    <small class="form-text text-muted">Unidad de medida del producto</small>
                                </div></div>
</section>
<section class="izzy-producto-seccion">
    <h5><i class="fas fa-tags" aria-hidden="true"></i> Modalidad comercial</h5>
    <div class="izzy-producto-opciones" role="group" aria-label="Modalidad comercial">
        <?php foreach ([
            'individual'=>['Individual','cube'], 'kit'=>['Compuesto / Kit','cubes'],
            'receta'=>['Receta','utensils'], 'combo'=>['Combo','layer-group'],
        ] as $modoFicha => [$tituloFicha,$iconoFicha]): ?>
            <button type="button" class="btn izzy-producto-opcion" data-producto-modo="<?= $modoFicha ?>" aria-pressed="false">
                <i class="fas fa-<?= $iconoFicha ?>" aria-hidden="true"></i> <?= $tituloFicha ?>
            </button>
        <?php endforeach; ?>
    </div>
    <input type="hidden" name="producto_config_comercial" data-izzy-track>
</section>
<section class="izzy-producto-seccion"><h5><i class="fas fa-coins" aria-hidden="true"></i> Precios y rentabilidad</h5>
<div class="form-row">
<div class="col-md-4 mb-3">
                                    <label for="precio_compra"><i class="fas fa-shopping-cart mr-1"></i>Precio Compra</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text">L</span>
                                        </div>
                                        <input type="number" class="form-control" id="precio_compra" name="precio_compra" placeholder="0.00" step="0.00001">
                                    </div>
                                    <small class="form-text text-muted">Precio de compra del producto</small>
                                </div>
<div class="col-md-4 mb-3">
                                    <label for="precio_venta"><i class="fas fa-tag mr-1"></i>Precio Venta <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text">L</span>
                                        </div>
                                        <input type="number" class="form-control" id="precio_venta" name="precio_venta" placeholder="0.00" step="0.00001" required>
                                    </div>
                                    <small class="form-text text-muted">Precio de venta al público</small>
                                    <button type="button" class="btn btn-primary btn-sm mt-2" id="btnCalculadoraPrecios" aria-haspopup="dialog"><i class="fas fa-calculator mr-1"></i>Calcular precio</button>
                                </div>
<div class="col-md-4 mb-3">
                                    <label for="porcentaje_venta"><i class="fas fa-coins mr-1"></i>Ganancia monetaria</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text">L</span>
                                        </div>
                                        <input type="number" class="form-control" id="porcentaje_venta" name="porcentaje_venta" placeholder="0.00" step="0.00001" readonly>
                                    </div>
                                    <small class="form-text text-muted">Diferencia entre precio de venta y precio de compra</small>
                                </div></div>
</section></div>
<div id="producto-panel-inventario" class="tab-pane" role="tabpanel" aria-labelledby="producto-tab-inventario">
<section class="izzy-producto-seccion" data-producto-composicion hidden>
    <h5><i class="fas fa-cubes" aria-hidden="true"></i> Composición del producto</h5>
    <div class="form-row">
        <label class="col-md-6 mb-2">Modo de consumo
            <select class="form-control izzy-select2" data-ficha-consumo data-no-empty-option="1">
                <option value="directo">Consumir componentes al vender</option>
                <option value="previamente_armado">Vender producto previamente armado</option>
                <option value="armar_al_vender">Armar el producto al vender</option>
            </select>
        </label>
        <label class="col-md-4 mb-2" data-ficha-rendimiento-campo>Unidades por tanda
            <input type="number" class="form-control" data-ficha-rendimiento min="0.000001" max="999999999999" step="0.000001" value="1">
        </label>
    </div>
    <button type="button" class="btn btn-primary btn-sm mb-2" data-ficha-agregar>
        <i class="fas fa-plus" aria-hidden="true"></i> Agregar componente
    </button>
    <div data-ficha-items></div>
    <template id="producto-componente-fila">
        <fieldset class="form-row align-items-end border-bottom pb-2 mb-2" data-ficha-item>
            <label class="col-md-4 mb-1">Componente
                <select class="form-control izzy-select2" data-ficha-producto data-placeholder="Seleccione un componente" required></select>
            </label>
            <label class="col-4 col-md-2 mb-1">Cantidad
                <input class="form-control" type="number" data-ficha-cantidad min="0.000001" step="0.000001" required>
            </label>
            <label class="col-5 col-md-3 mb-1">Unidad
                <select class="form-control izzy-select2" data-ficha-medida data-placeholder="Seleccione una unidad" required></select>
            </label>
            <div class="col-3 col-md-2 mb-1">Costo estimado <output class="d-block text-success" data-ficha-costo></output></div>
            <div class="col-md-auto mb-1">
                <button type="button" class="btn btn-danger btn-sm" data-ficha-quitar title="Quitar componente" aria-label="Quitar componente">
                    <i class="fas fa-trash-alt" aria-hidden="true"></i>
                </button>
            </div>
        </fieldset>
    </template>
    <output class="d-block text-success font-weight-bold" data-ficha-costo-total aria-live="polite"></output>
</section>
<section class="izzy-producto-seccion"><h5><i class="fas fa-warehouse" aria-hidden="true"></i> Control de inventario</h5>
<div class="form-row">
<div class="col-md-4 mb-3">
                                    <label for="almacen"><i class="fas fa-warehouse mr-1"></i>Almacén</label>
                                    <select id="almacen" name="almacen" class="form-control izzy-select2" title="Seleccione almacén" data-placeholder="Seleccione almacén">
                                    </select>
                                </div>
<div class="col-md-4 mb-3">
                                    <label for="cantidad_minima"><i class="fas fa-arrow-down mr-1"></i>Cantidad Mínima</label>
                                    <input type="number" id="cantidad_minima" name="cantidad_minima" placeholder="0" class="form-control" step="0.00001">
                                    <small class="form-text text-muted">Stock mínimo permitido</small>
                                </div>
<div class="col-md-4 mb-3">
                                    <label for="cantidad_maxima"><i class="fas fa-arrow-up mr-1"></i>Cantidad Máxima</label>
                                    <input type="number" id="cantidad_maxima" name="cantidad_maxima" placeholder="0" class="form-control" step="0.00001">
                                    <small class="form-text text-muted">Stock máximo permitido</small>
                                </div>
<div class="col-6 mb-3" data-producto-existencias hidden>
                            <label for="producto_inventario_inicial">Inventario inicial</label>
                            <input id="producto_inventario_inicial" name="producto_inventario_inicial" class="form-control izzy-producto-control" type="number" min="0" step="0.000001" disabled>
                        </div>
<div class="col-6 mb-3" data-producto-existencias hidden>
                            <label for="producto_vencimiento">Vencimiento del lote (opcional)</label>
                            <input id="producto_vencimiento" name="producto_vencimiento" class="form-control izzy-producto-control" type="date" min="<?= date('Y-m-d') ?>" disabled>
                        </div></div>
</section>
<section class="izzy-producto-seccion">
    <h5><i class="fas fa-exchange-alt" aria-hidden="true"></i> Conversiones de unidades</h5>
    <p>Configura cómo convertir una unidad de compra a la unidad base en que se controla y vende este producto.</p>
    <button class="btn btn-primary btn-sm mb-2" type="button" data-agregar-unidad>
        <i class="fas fa-plus" aria-hidden="true"></i> Agregar equivalencia
    </button>
    <input type="hidden" name="producto_equivalencias" value="[]" data-izzy-track>
    <div data-producto-unidades></div>
    <template id="producto-unidad-fila">
        <fieldset class="izzy-producto-conversion mb-2" data-producto-unidad>
            <div class="form-row">
                <label class="col-md-4 mb-2">Unidad de compra
                    <select class="form-control izzy-select2" data-unidad-medida data-placeholder="Seleccione unidad de compra" required></select>
                </label>
                <label class="col-md-4 mb-2">Equivalencia
                    <input class="form-control" type="number" data-unidad-factor min="0.000001" step="0.000001" required>
                </label>
                <div class="col-md-4 mb-2">Unidad base <output class="form-control" data-unidad-base></output></div>
            </div>
            <p class="izzy-producto-equivalencia" data-unidad-ejemplo aria-live="polite"></p>
            <div class="form-row align-items-end">
                <label class="col-md-5 mb-2">Simular cantidad de compra
                    <input class="form-control" type="number" data-unidad-simular min="0" step="0.000001" value="1">
                </label>
                <div class="col-md mb-2">Existencias generadas <output class="d-block text-success font-weight-bold" data-unidad-resultado></output></div>
                <div class="col-md-auto mb-2">
                    <button class="btn btn-danger btn-sm" type="button" data-eliminar-unidad>
                        <i class="fas fa-trash-alt" aria-hidden="true"></i> Quitar
                    </button>
                </div>
            </div>
        </fieldset>
    </template>
</section>
</div>
<div id="producto-panel-configuracion" class="tab-pane" role="tabpanel" aria-labelledby="producto-tab-configuracion">
<section class="izzy-producto-seccion"><h5><i class="fas fa-receipt" aria-hidden="true"></i> Configuración fiscal</h5>
<div class="form-row">
<div class="col-12"><div class="izzy-producto-opciones" aria-label="Impuesto sobre ventas">
<button class="btn izzy-producto-opcion" type="button" data-producto-isv="0"><i class="fas fa-shield-alt" aria-hidden="true"></i> Exento</button>
<button class="btn izzy-producto-opcion" type="button" data-producto-isv="1"><i class="fas fa-percent" aria-hidden="true"></i> <span data-producto-tasa="1"></span></button>
<button class="btn izzy-producto-opcion" type="button" data-producto-isv="2"><i class="fas fa-percent" aria-hidden="true"></i> <span data-producto-tasa="2"></span></button>
</div></div><div hidden>
<div class="col-md-6 mb-3">
                            <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="producto_isv_factura" data-izzy-track name="producto_isv_factura" value="1" checked>
                            <label class="custom-control-label" for="producto_isv_factura">
                                <i class="fas fa-percent mr-1"></i>Calcular ISV en Factura
                            </label>
                            <small class="form-text text-muted">Aplicar impuesto en ventas</small>
                            </div>
                        </div>
<div class="col-md-6 mb-3" style="display: none;">
                            <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="producto_isv_compra" name="producto_isv_compra" value="1">
                            <label class="custom-control-label" for="producto_isv_compra">
                                <i class="fas fa-percent mr-1"></i>Calcular ISV en Compra
                            </label>
                            <small class="form-text text-muted">Aplicar impuesto en compras</small>
                            </div>
                        </div>
<div class="col-6 mb-3 izzy-producto-impuesto">
                            <div class="custom-control custom-switch">
                                <input type="checkbox" class="custom-control-input" id="producto_isv1" data-izzy-track name="producto_isv1" value="1" checked>

                                <label class="custom-control-label" for="producto_isv1">
                                    <i class="fas fa-percentage mr-1"></i>
                                    <span id="label_producto_isv1">Aplica ISV</span>
                                </label>

                                <small class="form-text text-muted">
                                    Se calculará el impuesto <span id="small_producto_isv1"></span>
                                </small>
                            </div>
                        </div>
<div class="col-6 mb-3 izzy-producto-impuesto">
                            <div class="custom-control custom-switch">
                                <input type="checkbox" class="custom-control-input" id="producto_isv2" data-izzy-track name="producto_isv2" value="1">

                                <label class="custom-control-label" for="producto_isv2">
                                    <i class="fas fa-percentage mr-1"></i>
                                    <span id="label_producto_isv2">Aplica ISV</span>
                                </label>

                                <small class="form-text text-muted">
                                    Se calculará el impuesto <span id="small_producto_isv2"></span>
                                </small>
                            </div>
                        </div></div></div>
</section>
<section class="izzy-producto-seccion"><h5><i class="fas fa-tags" aria-hidden="true"></i> Venta al mayoreo</h5>
<div class="form-row">
<div class="col-md-6 mb-3">
                                    <label for="precio_mayoreo"><i class="fas fa-tags mr-1"></i>Precio Mayoreo</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text">L</span>
                                        </div>
                                        <input type="number" class="form-control" id="precio_mayoreo" name="precio_mayoreo" placeholder="0.00" step="0.00001">
                                    </div>
                                    <small class="form-text text-muted">Precio para ventas al por mayor</small>
                                </div>
<div class="col-md-6 mb-3">
                                    <label for="cantidad_mayoreo"><i class="fas fa-boxes mr-1"></i>Cantidad Mayoreo</label>
                                    <input type="number" class="form-control" id="cantidad_mayoreo" name="cantidad_mayoreo" placeholder="0" step="0.00001" value="">
                                    <small class="form-text text-muted">Cantidad mínima para venta al por mayor</small>
                                </div></div>
</section>
<section class="izzy-producto-seccion"><h5><i class="fas fa-store" aria-hidden="true"></i> Disponibilidad comercial</h5>
    <?php foreach ([
        'empresarial'=>['Facturación Empresarial','desktop'],
        'pos'=>['Punto de venta','shopping-cart'],
        'qr'=>['Menú digital QR','qrcode'],
    ] as $canalFicha=>[$nombreCanal,$iconoCanal]): ?>
        <div class="custom-control custom-switch mb-2">
            <input type="checkbox" class="custom-control-input" id="producto-canal-<?= $canalFicha ?>" data-ficha-canal="<?= $canalFicha ?>">
            <label class="custom-control-label" for="producto-canal-<?= $canalFicha ?>">
                <i class="fas fa-<?= $iconoCanal ?> mr-1" aria-hidden="true"></i><?= $nombreCanal ?>
            </label>
        </div>
    <?php endforeach; ?>
    <p class="form-text text-muted" data-ficha-qr-restriccion hidden>El menú QR no admite la selección de componentes de un combo.</p>
<div class="form-row">
<div class="col-md-6 mb-3" id="estado_producto">
                            <div class="custom-control custom-switch">
                            <input type="hidden" name="producto_estado_presente" value="1">
                            <input type="checkbox" class="custom-control-input" id="producto_activo" name="producto_activo" checked>
                            <label class="custom-control-label" for="producto_activo">
                                <i class="fas fa-power-off mr-1"></i>Producto activo
                            </label>
                            <small class="form-text text-muted">Disponible para operaciones comerciales.</small>
                            </div>
                        </div></div>
</section>
<section class="izzy-producto-seccion" data-producto-preparacion <?= $izzyProductoMuestraPreparacion ? '' : 'hidden' ?>><h5><i class="fas fa-utensils" aria-hidden="true"></i> Configuración Restaurante</h5>
<div class="form-row">
<div class="col-md-6 mb-2 d-flex align-items-center">
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="producto_restaurante" name="producto_restaurante" value="1">
                                        <label class="custom-control-label" for="producto_restaurante">
                                            <i class="fas fa-utensils mr-1" aria-hidden="true"></i>Producto para Restaurante
                                        </label>
                                        <small class="form-text text-muted">Habilita las opciones de preparación de Cocina y Barra.</small>
                                    </div>
                                </div>                                <fieldset class="col-12 mb-2" data-producto-estacion aria-describedby="producto-estacion-ayuda" hidden disabled>
                                    <legend class="h6 mb-2">Estación de preparación</legend>
                                    <div class="izzy-selector-tarjetas">
                                        <?php foreach ([
                                            'cocina' => ['Cocina', 'fa-utensils', 'naranja'],
                                            'barra' => ['Barra', 'fa-glass-martini-alt', 'morado'],
                                            'ninguna' => ['Sin estación', 'fa-cube', 'azul'],
                                        ] as $estacionValor => [$estacionEtiqueta, $estacionIcono, $estacionColor]): ?>
                                            <label class="izzy-selector-tarjeta" data-color="<?= $estacionColor ?>">
                                                <input class="sr-only" type="radio" name="producto_estacion" value="<?= $estacionValor ?>" <?= $estacionValor === 'ninguna' ? 'checked' : '' ?>>
                                                <span class="izzy-selector-tarjeta-contenido">
                                                    <i class="fas <?= $estacionIcono ?>" aria-hidden="true"></i>
                                                    <span><?= $estacionEtiqueta ?></span>
                                                    <span class="izzy-selector-tarjeta-marca" aria-hidden="true"></span>
                                                </span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                    <small id="producto-estacion-ayuda" class="form-text text-muted">La estación organiza la preparación. La categoría organiza el catálogo.</small>
                                </fieldset></div>
</section></div></div>
                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <div class="izzy-producto-pie mr-auto" aria-live="polite">
                    <?php foreach ([
                        'general' => ['cube', 'Información general', 'Datos comerciales y precios.'],
                        'inventario' => ['warehouse', 'Inventario y composición', 'Existencias, componentes y conversiones.'],
                        'configuracion' => ['cog', 'Configuración comercial', 'Impuestos y disponibilidad.'],
                    ] as $pestanaProducto => [$iconoProducto, $tituloProducto, $detalleProducto]): ?>
                        <div class="izzy-producto-pie-contexto" data-producto-pie="producto-tab-<?= $pestanaProducto ?>" <?= $pestanaProducto === 'general' ? '' : 'hidden' ?>>
                            <i class="fas fa-<?= $iconoProducto ?>" aria-hidden="true"></i>
                            <div><strong><?= $tituloProducto ?></strong><small><?= $detalleProducto ?></small></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" id="reg_producto" form="formProductos">
                    <i class="far fa-save fa-lg mr-1" aria-hidden="true"></i> <span>Registrar</span>
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL PRODUCTOS-->

<dialog id="modalCalculadoraPrecios" class="izzy-dialog" aria-labelledby="tituloCalculadoraPrecios" aria-describedby="subtituloCalculadoraPrecios">
    <header class="izzy-dialog__header">
        <div class="izzy-dialog__heading">
            <h5 class="izzy-dialog__title" id="tituloCalculadoraPrecios"><i class="fas fa-calculator mr-2" aria-hidden="true"></i>Calculadora de precios</h5>
            <p class="izzy-dialog__subtitle" id="subtituloCalculadoraPrecios">Estime el precio de venta y su rentabilidad.</p>
        </div>
        <button type="button" class="izzy-dialog__close" data-izzy-dialog-close aria-label="Cerrar"><i class="fas fa-times" aria-hidden="true"></i></button>
    </header>
    <div class="izzy-dialog__body">
        <div class="izzy-price-calculator">
            <div>
                <div class="izzy-price-calculator__fields">
                    <div class="izzy-field">
                        <label class="izzy-label" for="calcCosto">Precio de compra</label>
                        <input type="number" id="calcCosto" class="form-control izzy-input" min="0" step="0.00001" inputmode="decimal" required autofocus>
                    </div>
                    <div class="izzy-field">
                        <label class="izzy-label" for="calcGastos">Gastos por unidad</label>
                        <input type="number" id="calcGastos" class="form-control izzy-input" min="0" step="0.00001" inputmode="decimal">
                    </div>
                    <div class="izzy-field izzy-price-calculator__wide">
                        <label class="izzy-label" for="calcCostoIncluyeISV">ISV en el precio de compra</label>
                        <select id="calcCostoIncluyeISV" class="custom-select izzy-select" data-no-empty-option="1">
                            <option value="sin">No incluido</option>
                            <option value="no-recuperable">Incluido y no recuperable</option>
                        </select>
                    </div>
                    <div class="izzy-field izzy-price-calculator__wide">
                        <label class="izzy-label" for="calcMetodo">Método de cálculo</label>
                        <select id="calcMetodo" class="custom-select izzy-select" data-no-empty-option="1">
                            <option value="recargo">Recargo sobre costo</option>
                            <option value="margen">Margen sobre precio de venta</option>
                        </select>
                    </div>
                    <div class="izzy-field izzy-price-calculator__wide">
                        <label class="izzy-label" for="calcRedondeo">Redondeo del precio sin ISV</label>
                        <select id="calcRedondeo" class="custom-select izzy-select" data-no-empty-option="1">
                            <option value="0">Al centavo más cercano</option>
                            <option value="0.05">Hacia arriba a múltiplos de 0.05</option>
                            <option value="0.5">Hacia arriba a múltiplos de 0.50</option>
                            <option value="1">Hacia arriba a múltiplos de 1.00</option>
                            <option value="5">Hacia arriba a múltiplos de 5.00</option>
                            <option value="10">Hacia arriba a múltiplos de 10.00</option>
                        </select>
                    </div>
                    <div class="izzy-field izzy-price-calculator__wide">
                        <label class="izzy-label" for="calcPorcentaje">Ganancia deseada (%)</label>
                        <div class="izzy-price-calculator__range">
                            <input type="range" id="calcSlider" class="custom-range" min="0" max="100" step="1" value="25" aria-label="Porcentaje de ganancia">
                            <input type="number" id="calcPorcentaje" class="form-control izzy-input" min="0" max="100" step="1" inputmode="numeric" value="25" required>
                        </div>
                        <div class="izzy-price-calculator__marks small text-muted" aria-hidden="true">
                            <span>0%</span><span>25%</span><span>50%</span><span>75%</span><span>100%</span>
                        </div>
                        <div class="izzy-price-calculator__presets" role="group" aria-label="Porcentajes sugeridos">
                            <button type="button" class="izzy-button izzy-button--compact" data-calc-porcentaje="10" aria-pressed="false">10%</button>
                            <button type="button" class="izzy-button izzy-button--compact" data-calc-porcentaje="15" aria-pressed="false">15%</button>
                            <button type="button" class="izzy-button izzy-button--compact" data-calc-porcentaje="20" aria-pressed="false">20%</button>
                            <button type="button" class="izzy-button izzy-button--compact" data-calc-porcentaje="25" aria-pressed="true">25%</button>
                            <button type="button" class="izzy-button izzy-button--compact" data-calc-porcentaje="30" aria-pressed="false">30%</button>
                            <button type="button" class="izzy-button izzy-button--compact" data-calc-porcentaje="40" aria-pressed="false">40%</button>
                            <button type="button" class="izzy-button izzy-button--compact" data-calc-porcentaje="50" aria-pressed="false">50%</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="izzy-price-calculator__results">
                <div class="izzy-price-calculator__highlights">
                    <div class="izzy-price-calculator__amount izzy-price-calculator__amount--primary">Venta sugerida sin ISV
                        <strong id="calcResultado">—</strong>
                    </div>
                    <div class="izzy-price-calculator__amount">Ganancia bruta
                        <strong id="calcGanancia">—</strong>
                    </div>
                </div>
                <div class="izzy-price-calculator__breakdown" id="calcComposicion" hidden>
                    <div class="izzy-price-calculator__bar" aria-hidden="true"><span id="calcBarraGanancia"></span></div>
                    <div class="izzy-price-calculator__legend small">
                        <span>Costo efectivo</span><span>Ganancia bruta</span>
                    </div>
                </div>
                <dl class="izzy-price-calculator__totals">
                    <dt>Precio de compra ingresado</dt><dd id="calcCompra">—</dd>
                    <dt>Gastos adicionales</dt><dd id="calcGastosTotal">—</dd>
                    <dt>Costo efectivo</dt><dd id="calcCostoTotal">—</dd>
                    <dt id="calcEtiquetaISV">ISV de venta</dt><dd id="calcImpuesto">—</dd>
                    <dt>Precio final al consumidor</dt><dd class="font-weight-bold" id="calcPrecioFinal">—</dd>
                    <dt>Ganancia sobre costo</dt><dd id="calcRecargoReal">—</dd>
                    <dt>Margen real sobre venta</dt><dd id="calcMargenReal">—</dd>
                </dl>
                <p class="izzy-price-calculator__hint text-muted">Se aplican el costo de adquisición y el precio de venta sin ISV. Los gastos se reflejan en la rentabilidad estimada.</p>
            </div>
        </div>
        <p class="izzy-price-calculator__warning text-danger" id="calcAdvertencia" aria-live="polite"></p>
    </div>
    <footer class="izzy-dialog__footer">
        <button type="button" class="izzy-button" data-izzy-dialog-close><i class="fas fa-times" aria-hidden="true"></i>Cancelar</button>
        <button type="button" class="izzy-button izzy-button--primary" id="calcAplicar"><i class="fas fa-check" aria-hidden="true"></i>Aplicar precio</button>
    </footer>
</dialog>

<!-- Visor de imágenes genérico (Bootstrap 4.6) -->
<div class="modal fade image-viewer-modal" data-izzy-modal-portal data-backdrop="static" tabindex="-1" role="dialog" aria-hidden="true" aria-labelledby="imageViewerTitle">
  <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg" role="document">
    <div class="modal-content">

      <div class="modal-header">
        <div><h5 class="modal-title mb-0" id="imageViewerTitle">
          <i class="fas fa-image mr-2"></i>
          <span class="iv-title">Vista de imagen</span>
        </h5><p class="iv-detail mb-0">Vista ampliada del producto</p></div>

        <!-- Botón cerrar (BS4) -->
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>

      <div class="modal-body">
        <img class="iv-img" alt="Imagen" hidden />
        <div class="izzy-listado-estado" data-iv-estado role="status" hidden></div>
      </div>

      <div class="modal-footer">
        <button class="btn iv-reducir" type="button" data-iv-zoom="-1" title="Reducir imagen" disabled><i class="fas fa-search-minus" aria-hidden="true"></i> Reducir</button>
        <button class="btn btn-primary" type="button" data-iv-zoom="1" title="Ampliar imagen" disabled><i class="fas fa-search-plus" aria-hidden="true"></i> Ampliar</button>
        <a class="btn btn-dark btn-action iv-open" target="_blank" rel="noopener">
            <i class="fas fa-external-link-alt"></i> Abrir en pestaña
        </a>
        <a class="btn btn-success btn-action iv-download" download>
            <i class="fas fa-download"></i> Descargar
        </a>
        <button type="button" class="btn btn-danger iv-close" data-dismiss="modal">
            <i class="fas fa-times" aria-hidden="true"></i> Cerrar
        </button>
        </div>

    </div>
  </div>
</div>

<!--INICIO MODAL TRANSFERENCIA DE PRODUCTO/BODEGA-->
<div class="modal fade" id="modal_transferencia_producto">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-exchange-alt mr-2"></i>Transferir Producto</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="" id="formTransferencia" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <!-- Sección de Información del Producto -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-box mr-2"></i>Información del Producto</h5>
                        </div>
                        <div class="card-body text-center">
                            <input type="hidden" id="productos_id" name="productos_id">
                            <input type="hidden" id="id_bodega_actual" name="id_bodega_actual">
                            <input type="hidden" id="lote_id_productos" name="lote_id_productos">
                            <input type="hidden" id="empresa_id_productos" name="empresa_id_productos">
                            <input type="hidden" required readonly id="pro_trasferencia" name="pro_trasferencia">
                            
                            <h5 class="text-primary" id="nameProduct"></h5>
                            <small class="form-text text-muted">Producto seleccionado para transferencia</small>
                        </div>
                    </div>
                    
                    <!-- Sección de Datos de Transferencia -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-truck-loading mr-2"></i>Datos de Transferencia</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-6 mb-3">
                                    <label for="id_bodega"><i class="fas fa-warehouse mr-1"></i>Bodega Destino <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <select id="id_bodega" name="id_bodega" class="form-control izzy-select2" title="Seleccione bodega destino" required data-placeholder="Seleccione bodega destino">
                                        </select>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Seleccione la bodega a la que transferirá el producto</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="cantidad_movimiento"><i class="fas fa-sort-amount-up mr-1"></i>Cantidad <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <input type="number" id="cantidad_movimiento" name="cantidad_movimiento" placeholder="Cantidad a transferir" class="form-control" step="0.01" required>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-cubes"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Ingrese la cantidad del producto a transferir</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Comentarios -->
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-comment mr-2"></i>Comentarios</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="movimiento_comentario"><i class="fas fa-align-left mr-1"></i>Observaciones</label>
                                    <textarea id="movimiento_comentario" name="movimiento_comentario" class="form-control" rows="3" maxlength="254" placeholder="Motivo de la transferencia u observaciones importantes"></textarea>
                                    <div class="char-count"><small class="text-muted">254 caracteres restantes</small></div>
                                    <small class="form-text text-muted">Describa el motivo de la transferencia o cualquier observación relevante</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" id="putEditarBodega" form="formTransferencia">
                    <i class="fas fa-exchange-alt fa-lg mr-1"></i> Transferir
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL TRANSFERENCIA DE PRODUCTO/BODEGA-->

<!--INICIO MODAL CAMBIAR FECHA DE CADUCIDAD-->
<div class="modal fade" id="modalCambiarFechaProducto">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-calendar-alt mr-2"></i>Cambiar Fecha de Caducidad</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formTransferenciaCambiarFecha" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <!-- Sección de Información del Producto -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-box mr-2"></i>Información del Producto</h5>
                        </div>
                        <div class="card-body text-center">
                            <input type="hidden" id="productos_id" name="productos_id">
                            <input type="hidden" value="" id="id_bodega_actual" name="id_bodega_actual">
                            <input type="hidden" id="cantidad_productos" name="cantidad_productos">
                            <input type="hidden" id="empresa_id_productos" name="empresa_id_productos">
                            <input type="hidden" id="lote_id_productos" name="lote_id_productos">
                            <input type="hidden" required readonly id="pro_cambiar_fecha" name="pro_cambiar_fecha">
                            
                            <h5 class="text-primary" id="nameProduct"></h5>
                            <small class="form-text text-muted">Producto seleccionado para modificar fecha de caducidad</small>
                        </div>
                    </div>
                    
                    <!-- Sección de Nueva Fecha -->
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-calendar-day mr-2"></i>Nueva Fecha de Caducidad</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="fecha_caducidad"><i class="fas fa-calendar-check mr-1"></i>Fecha <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <input type="date" id="fecha_caducidad" name="fecha_caducidad" class="form-control" required>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-calendar-alt"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Seleccione la nueva fecha de caducidad para el producto</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" id="EditarFechaVencimiento" form="formTransferenciaCambiarFecha">
                    <i class="fas fa-save fa-lg mr-1"></i> Registrar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL CAMBIAR FECHA DE CADUCIDAD-->

<!-- modal de abonos cxc -->
<div class="modal fade" id="ver_abono_cxc">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Abonos Clientes</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="container"></div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formulario_ver_abono_cxc">
                    <div class="form-group">
                        <input type="hidden" name="abono_facturas_id" id="abono_facturas_id" class="form-control">
                        <div class="col-md-12">
                            <div class="overflow-auto">
                                <table id="table-modal-abonos" class="table table-striped table-header-gradient table-condensed table-hover"
                                    style="width:100%">
                                    <h5 id="ver_abono_cxcTitle"></h5>
                                    <thead>
                                        <tr>
                                            <th>Fecha</th>
                                            <th>Tipo Pago</th>
                                            <th>Descripcion</th>
                                            <th>Abono</th>
                                            <th>Usuario que recibe</th>
                                        </tr>
                                    </thead>
                                    <tfoot class="bg-secondary">
                                        <tr>
                                            <td colspan='2' class="text-left">Total</td>
                                            <td colspan="1"></td>
                                            <td colspan='1' id='total-footer-modal-cxc' class="text-right"></td>
                                            <td colspan="1"></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>
<!-- FIN modal de abonos cxc -->

<!-- modal de abonos cxp -->
<div class="modal fade" id="ver_abono_cxp">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Abono Proveedores</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="container"></div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formulario_ver_abono_cxp">
                    <div class="form-group">
                        <input type="hidden" name="abono_compras_id" id="abono_compras_id" class="form-control">
                        <div class="col-md-12">
                            <div class="overflow-auto">
                                <table id="table-modal-abonosCXP"
                                    class="table table-header-gradient table-striped table-condensed table-hover" style="width:100%">
                                    <h5 id="ver_abono_cxPTitle"></h5>
                                    <thead>
                                        <tr>
                                            <th>Fecha</th>
                                            <th>Tipo Pago</th>
                                            <th>Descripcion</th>
                                            <th>Abono</th>
                                            <th>Usuario que Entrega</th>
                                        </tr>
                                    </thead>
                                    <tfoot class="bg-secondary">
                                        <tr>
                                            <td colspan='2' class="text-left">Total</td>
                                            <td colspan="1"></td>
                                            <td colspan='1' id='total-footer-modal-cxp' class="text-right"></td>
                                            <td colspan="1"></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>
<!-- FIN modal de abonos cxp -->

<!--INICIO MODAL EDITAR RTN CLIENTES-->
<div class="modal fade" id="modalEditarRTNClientes">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-id-card mr-2"></i>Editar RTN de Cliente</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="form-horizontal FormularioAjax" id="formEditarRTNClientes" action="" method="POST" data-form="" enctype="multipart/form-data">
                    <!-- Sección de Información del Cliente -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-user-tie mr-2"></i>Datos del Cliente</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <input type="hidden" required="required" readonly id="clientes_id" name="clientes_id" />
                                    <div class="input-group mb-3">
                                        <input type="text" required readonly id="pro_clientes" name="pro_clientes" class="form-control" />
                                        <div class="input-group-append">
                                            <span class="input-group-text">
                                                <i class="fas fa-plus-square"></i>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="cliente"><i class="fas fa-user mr-1"></i>Cliente <span class="priority">*</span></label>
                                    <input type="text" required id="cliente" name="cliente" placeholder="Cliente" readonly class="form-control" />
                                    <small class="form-text text-muted">Cliente seleccionado</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de RTN -->
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-id-card mr-2"></i>Registro Tributario (RTN)</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="rtn_cliente"><i class="fas fa-id-card mr-1"></i>RTN <span class="priority">*</span></label>
                                    <input type="number" required id="rtn_cliente" name="rtn_cliente" placeholder="RTN" class="form-control" maxlength="14" oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);" />
                                    <small class="form-text text-muted">Ingrese el RTN (14 dígitos)</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" id="editar_rtn_clientes" form="formEditarRTNClientes">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL EDITAR RTN CLIENTES-->

<!--INICIO MODAL EDITAR RTN PROVEEDORES-->
<div class="modal fade" id="modalEditarRTNProveedores">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-truck mr-2"></i>Editar RTN de Proveedor</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="form-horizontal FormularioAjax" id="formEditarRTNProveedores" action="" method="POST" data-form="" enctype="multipart/form-data">
                    <!-- Sección de Información del Proveedor -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-truck mr-2"></i>Datos del Proveedor</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <input type="hidden" required="required" readonly id="proveedores_id" name="proveedores_id" />
                                    <div class="input-group mb-3">
                                        <input type="text" required readonly id="pro_proveedores" name="pro_proveedores" class="form-control" />
                                        <div class="input-group-append">
                                            <span class="input-group-text">
                                                <i class="fas fa-plus-square"></i>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="proveedor"><i class="fas fa-truck mr-1"></i>Proveedor <span class="priority">*</span></label>
                                    <input type="text" required id="proveedor" name="proveedor" readonly placeholder="Proveedor" class="form-control" />
                                    <small class="form-text text-muted">Proveedor seleccionado</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de RTN -->
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-id-card mr-2"></i>Registro Tributario (RTN)</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="rtn_proveedor"><i class="fas fa-id-card mr-1"></i>RTN <span class="priority">*</span></label>
                                    <input type="number" required id="rtn_proveedor" name="rtn_proveedor" placeholder="RTN" class="form-control" maxlength="14" oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);" />
                                    <small class="form-text text-muted">Ingrese el RTN (14 dígitos)</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" id="editar_rtn_proveedores" form="formEditarRTNProveedores">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL EDITAR RTN PROVEEDORES-->

<!--INICIO MODAL EDITAR BARCODE-->
<div class="modal fade" id="modalEditarBarcode">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-barcode mr-2"></i>Editar Código de Barras</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="form-horizontal" id="formEditarBarcode" action="" method="POST" data-form="" enctype="multipart/form-data">
                    <!-- Sección de Información del Producto -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-info-circle mr-2"></i>Información del Producto</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <input type="hidden" required="required" readonly id="productos_id" name="productos_id" />
                                    <div class="input-group mb-3">
                                        <input type="text" required readonly id="pro_barcode" name="pro_barcode" class="form-control" />
                                        <div class="input-group-append">
                                            <span class="input-group-text">
                                                <i class="fas fa-plus-square"></i>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="producto"><i class="fas fa-tag mr-1"></i>Producto <span class="priority">*</span></label>
                                    <input type="text" required id="producto" name="producto" readonly placeholder="Producto" class="form-control" />
                                    <small class="form-text text-muted">Producto seleccionado</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Código de Barras -->
                    <div class="card border-primary">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-barcode mr-2"></i>Código de Barras</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="barcode">
                                        <i class="fas fa-barcode mr-1"></i>Código de Barra <span class="priority">*</span>
                                    </label>

                                    <div class="input-group">
                                        <input type="text" required id="barcode" name="barcode" placeholder="Código de Barra" class="form-control" maxlength="20" oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);" />

                                        <div class="input-group-append">
                                            <button type="button" class="btn btn-info" id="btnGenerarBarcode" title="Generar código automático">
                                                <i class="fas fa-magic mr-1"></i> Generar
                                            </button>
                                        </div>
                                    </div>

                                    <small class="form-text text-muted">
                                        Ingrese el nuevo código de barras o genere uno automáticamente con el formato yyyymmddhhmmss.
                                    </small>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-primary" type="submit" id="editar_barcode" form="formEditarBarcode">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL EDITAR BARCODE-->

<!--INICIO CONSULTAR FACTURADORES-->
<div class="modal fade" id="modal_consultar_facturadores">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">Buscar Facturadores</h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="container"></div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formulario_consultar_facturadores">
                    <div class="form-group">
                        <div class="col-md-12">
                            <div class="overflow-auto">
                                <table id="DatatableBusquedaConsultaFacturadores"
                                    class="table table-header-gradient table-striped table-condensed table-hover" style="width:100%">
                                    <thead>
                                        <tr>
                                            <th>Seleccione</th>
                                            <th>Nombre</th>
                                            <th>Identidad</th>
                                        </tr>
                                    </thead>
                                </table>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN CONSULTAR FACTURADORES-->

<!--INICIO MODAL ASISTENCIA-->
<div class="modal fade" id="modal_registrar_asistencia">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-user-clock mr-2"></i>Registro de Asistencia</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="" id="formAsistencia" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="asistencia_id" name="asistencia_id">
                    <input type="hidden" id="marcarAsistencia_id" name="marcarAsistencia_id">
                    
                    <!-- Sección de Datos del Empleado -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-user-tie mr-2"></i>Datos del Empleado</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-6 mb-3">
                                    <label for="asistencia_empleado"><i class="fas fa-users mr-1"></i>Empleado <span class="priority">*</span></label>
                                    <select id="asistencia_empleado" name="asistencia_empleado" class="form-control izzy-select2" title="Seleccione un empleado" required data-placeholder="Seleccione un empleado">
                                    </select>
                                    <small class="form-text text-muted">Seleccione el empleado que registrará asistencia</small>
                                </div>
                                <div class="col-md-6 mb-3" id="fechaAsistencia">
                                    <label for="fecha"><i class="fas fa-calendar-day mr-1"></i>Fecha <span class="priority">*</span></label>
                                    <input type="date" class="form-control" id="fecha" name="fecha" value="<?php echo date('Y-m-d'); ?>" required>
                                    <small class="form-text text-muted">Fecha del registro de asistencia</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Horarios -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-clock mr-2"></i>Control de Horarios</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-4 mb-3" id="grupoHora">
                                    <label for="hora" id="registro_hora"><i class="fas fa-sign-in-alt mr-1"></i>Hora Entrada <span class="priority">*</span></label>
                                    <input type="time" class="form-control" id="hora" name="hora" step="any" required>
                                    <small class="form-text text-muted">Hora de entrada del empleado</small>
                                </div>
                                <div class="col-md-4 mb-3" id="grupoHorai">
                                    <label for="horagi" id="registro_horai"><i class="fas fa-sign-in-alt mr-1"></i>Hora Entrada Registrada</label>
                                    <input type="time" class="form-control" id="horagi" name="horagi" value="<?php echo date('H:i'); ?>" step="any" readonly>
                                    <small class="form-text text-muted">Hora de entrada previamente registrada</small>
                                </div>
                                <div class="col-md-4 mb-3" id="grupoHoraf">
                                    <label for="horagf"><i class="fas fa-sign-out-alt mr-1"></i>Hora Salida Registrada</label>
                                    <input type="time" class="form-control" id="horagf" name="horagf" step="any" readonly>
                                    <small class="form-text text-muted">Hora de salida previamente registrada</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Comentarios -->
                    <div class="card border-primary" id="grupoHoraComentario">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-comment-dots mr-2"></i>Observaciones</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="comentario"><i class="fas fa-align-left mr-1"></i>Comentarios</label>
                                    <input type="text" class="form-control" id="comentario" name="comentario" placeholder="Ingrese cualquier observación relevante">
                                    <small class="form-text text-muted">Registre cualquier observación sobre la asistencia</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="reg_asistencia" form="formAsistencia">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="edi_asistencia" form="formAsistencia">
                    <i class="fas fa-edit fa-lg mr-1"></i> Confirmar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL ASISTENCIA-->

<!--INICIO MODAL GENERAR SISTEMA CLIENTE-->
<div class="modal fade izzy-standard-modal izzy-standard-modal-xl" id="modal_generar_sistema" tabindex="-1" aria-labelledby="modal_generar_sistema-title">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <div class="izzy-standard-heading"><span class="izzy-standard-heading-icon"><i class="fas fa-user-plus" aria-hidden="true"></i></span><div><h4 class="modal-title" id="modal_generar_sistema-title">Crear cuenta para el cliente</h4><p class="izzy-standard-subtitle">Configura el plan y consulta las cuentas asociadas.</p></div></div>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formGenerarSistema" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="clientes_id" name="clientes_id" class="form-control">
                    <input type="hidden" id="clientes_telefono" name="clientes_telefono" class="form-control">
                    <input type="hidden" id="clientes_correo" name="clientes_correo" class="form-control">
                    <input type="hidden" id="clientes_ubicacion" name="clientes_ubicacion" class="form-control">

                    <aside class="account-identity account-client-context">
                        <img class="account-brand" src="<?= SERVERURL ?>vistas/plantilla/img/logo.svg" alt="IZZY">
                        <span class="account-avatar"><i class="fas fa-user-plus" aria-hidden="true"></i></span><h5 data-client-name></h5><p data-client-rtn></p><p data-client-location></p>
                    </aside>
                    <!-- Sección Información Cliente -->
                    <div class="account-section">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-user-tie mr-2"></i>1. Información del cliente</h5>
                        </div>
                        <div class="card-body">                           
                            <div class="form-row">
                                <div class="col-md-5 mb-3">
                                    <label class="required" for="cliente"><i class="fas fa-user mr-1"></i>Cliente </label>
                                    <input type="text" class="form-control" id="cliente" name="cliente" placeholder="Cliente" required>
                                    <small class="form-text text-muted">Nombre completo del cliente</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="required" for="rtn"><i class="fas fa-id-card mr-1"></i>RTN </label>
                                    <input type="text" class="form-control" id="rtn" name="rtn" placeholder="RTN" required>
                                    <small class="form-text text-muted">Número de identificación tributaria</small>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label for="empresa"><i class="fas fa-building mr-1"></i>Empresa</label>
                                    <input type="text" class="form-control" id="empresa" name="empresa" placeholder="Usar nombre del cliente" maxlength="100">
                                    <small class="form-text text-muted">Si se deja vacío, se usa el nombre del cliente.</small>
                                </div>
                            </div>
                            
                            <details class="account-extra"><summary><i class="far fa-address-card mr-1" aria-hidden="true"></i> Información adicional</summary><div class="form-row">
                                <div class="col-md-4 mb-3">
                                    <label for="eslogan"><i class="fas fa-quote-left mr-1"></i>Eslogan</label>
                                    <input type="text" class="form-control" id="eslogan" name="eslogan" placeholder="Eslogan" maxlength="50">
                                    <small class="form-text text-muted">Frase representativa de la empresa</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="otra_informacion"><i class="fas fa-info-circle mr-1"></i>Otra Información</label>
                                    <input type="text" class="form-control" id="otra_informacion" name="otra_informacion" placeholder="Otra Información" maxlength="50">
                                    <small class="form-text text-muted">Información adicional relevante</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="whatsApp"><i class="fab fa-whatsapp mr-1"></i>WhatsApp</label>
                                    <input type="number" class="form-control" id="whatsApp" name="whatsApp" placeholder="WhatsApp" maxlength="8">
                                    <small class="form-text text-muted">Número de contacto WhatsApp</small>
                                </div>
                            </div></details>
                        </div>
                    </div>
                    
                    <!-- Sección Configuración Sistema -->
                    <div class="account-section">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-server mr-2"></i>2. Configuración del servicio</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-4 mb-3">
                                    <label for="sistema"><i class="fas fa-cube mr-1"></i>Sistema</label>
                                    <div class="form-control bg-light">IZZY</div><input type="hidden" id="sistema" name="sistema" value="1">
                                    <small class="form-text text-muted">Tipo de sistema a generar</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="required" for="plan"><i class="fas fa-layer-group mr-1"></i>Plan</label>
                                    <select class="form-control izzy-select2" id="plan" name="plan" data-izzy-rich-select="plan" required title="Seleccione Plan" data-placeholder="Seleccione Plan">
                                    </select>
                                    <small class="form-text text-muted">Plan de servicio</small>
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['token_sd'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                    <div id="alta-pos-configuracion" class="mt-2" hidden>
                                        <label for="alta-pos-modalidad"><i class="fas fa-sliders-h mr-2" aria-hidden="true"></i>Modalidad POS</label>
                                        <select class="form-control izzy-select2" id="alta-pos-modalidad" name="modalidad" data-izzy-rich-select="modalidad" disabled>
                                            <option value="">Seleccione una modalidad</option>
                                            <?php require_once __DIR__.'/../../../core/planes/IzzyProductoEmpresa.php';
                                            foreach (IzzyProductoEmpresa::MODALIDADES as $codigo=>$texto): ?>
                                                <option value="<?= $codigo ?>"><?= $texto ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <fieldset><legend class="col-form-label pt-0"><i class="fas fa-check-circle mr-1"></i>Validar facturación</legend>
                                    <div class="account-segments">
                                        <label><input type="radio" name="validar" value="1" checked><span><i class="fas fa-check"></i> Sí</span></label>
                                        <label><input type="radio" name="validar" value="2"><span><i class="fas fa-times"></i> No</span></label>
                                    </div></fieldset>
                                    <small class="form-text text-muted">Configuración de validación</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección Tabla Sistemas -->
                    <div class="account-section account-directory">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-address-book mr-2" aria-hidden="true"></i>3. Cuentas asociadas</h5>
                            <span id="clientes_sistemas_info" class="badge badge-info badge-pill" aria-live="polite"></span>
                        </div>
                        <div class="card-body">
                            <div class="account-view-tools mb-3">
                                <div class="account-search">
                                    <label class="sr-only" for="buscar_sistemas_cliente">Buscar cuenta</label>
                                    <i class="fas fa-search" aria-hidden="true"></i>
                                    <input id="buscar_sistemas_cliente" type="search" class="form-control" placeholder="Buscar cuenta, sistema o plan">
                                    <button id="limpiar_sistemas_cliente" type="button" aria-label="Limpiar búsqueda" title="Limpiar búsqueda" hidden><i class="fas fa-times" aria-hidden="true"></i></button>
                                </div>
                                <div class="account-segments" role="group" aria-label="Vista de cuentas">
                                    <button type="button" class="btn btn-secondary" data-account-view="detalle"><i class="fas fa-list" aria-hidden="true"></i> Detalle</button>
                                    <button type="button" class="btn btn-secondary" data-account-view="miniatura"><i class="fas fa-th-large" aria-hidden="true"></i> Miniatura</button>
                                </div>
                            </div>
                            <div id="clientes_sistemas_listado" aria-live="polite"></div>
                        </div>
                    </div>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" id="reg_generarSitema" form="formGenerarSistema">
                    <i class="fas fa-cogs fa-lg mr-1"></i> Generar Sistema
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL GENERAR SISTEMA CLIENTE-->


<!-- Modal de carga -->
<div class="modal fade" id="loadingModal" tabindex="-1" role="dialog" aria-labelledby="loadingModalLabel"
    aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-body">
                <div class="text-center">
                    <div class="spinner-border" role="status">
                        <span class="sr-only">Generando Sistema...</span>
                    </div>
                    <p id="loadingMessage">Cargando...</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================
     INICIO MODALES COMPARTIDOS DE CAJA - FACTURAS
     ========================================================= -->

<!-- =========================================================
     INICIO MODAL - CAJA DESDE FACTURACIÓN
     ========================================================= -->
<div class="modal fade izzy-modal-consulta-facturacion fm-modal" id="modalCajaFactura" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
    <div class="modal-content">
      <div class="modal-header fm-modal-header">
        <div>
          <h4 class="modal-title mb-0"><i class="fas fa-cash-register mr-1"></i>Caja desde Facturación</h4>
          <small>Consulta de caja, ventas, retiros, neto y operaciones disponibles.</small>
        </div>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body fm-modal-body">
        <form class="FormularioAjax fm-form" id="formCajaFactura">
          
<div class="fm-section-card fm-filter-card mb-3">
  <div class="fm-section-header">
    <div>
      <h6 class="mb-0"><i class="fas fa-filter mr-1"></i>Filtros de caja</h6>
      <small>Use los criterios necesarios y aplique la búsqueda.</small>
    </div>
    <button type="button" class="btn btn-outline-secondary btn-sm fm-toggle-filter" data-target="#cajaFacturaFiltrosContenido" aria-expanded="true">
      <i class="fas fa-chevron-up mr-1"></i><span>Ocultar</span>
    </button>
  </div>
  <div id="cajaFacturaFiltrosContenido" class="fm-section-body">
    
<div class="fm-filter-row">
  <div class="fm-filter-field"><label>Estado</label><select id="estado_caja_factura" name="estado_caja_factura" class="form-control izzy-select2"><option value="0">Todas</option><option value="1">Activas</option><option value="2">Cerradas</option></select></div>
  <div class="fm-filter-field"><label>Fecha Inicial</label><input type="date" class="form-control" id="fecha_caja_factura_i" name="fecha_caja_factura_i" value="<?php echo date('Y-m-d'); ?>"></div>
  <div class="fm-filter-field"><label>Fecha Final</label><input type="date" class="form-control" id="fecha_caja_factura_f" name="fecha_caja_factura_f" value="<?php echo date('Y-m-d'); ?>"></div>
  <div class="fm-filter-actions"><button type="submit" class="btn btn-primary"><i class="fas fa-filter mr-1"></i>Filtrar</button></div>
</div>
  </div>
</div>
          <div class="fm-directory-card">
            
<div class="fm-list-toolbar">
  <div class="fm-toolbar-left"><button type="button" id="btnActualizarCajaFactura" class="btn table_actualizar btn-secondary ocultar btn-sm mr-2 mb-2"><i class="fas fa-sync-alt mr-1"></i>Actualizar</button><button type="button" id="btnExcelCajaFacturaFm" class="btn table_reportes btn-success ocultar btn-sm mr-2 mb-2"><i class="fas fa-file-excel mr-1"></i>Excel</button><button type="button" id="btnPdfCajaFacturaFm" class="btn table_reportes btn-danger ocultar btn-sm mr-2 mb-2"><i class="fas fa-file-pdf mr-1"></i>PDF</button></div>
  <div class="fm-toolbar-right">
    <label class="fm-page-size">Mostrar
      <select id="cajaFacturaPageSize" class="form-control form-control-sm fm-page-size-select izzy-select2">
        <option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option>
      </select>
      registros
    </label>
    <div class="btn-group btn-group-sm fm-view-switch" role="group" aria-label="Tipo de vista">
      <button type="button" class="btn btn-outline-secondary fm-view-btn active" data-list="cajaFactura" data-view="detalle" title="Vista detalle"><i class="fas fa-list"></i></button>
      <button type="button" class="btn btn-outline-secondary fm-view-btn" data-list="cajaFactura" data-view="miniatura" title="Vista miniatura"><i class="fas fa-th-large"></i></button>
    </div>
    <div class="fm-search-wrap">
      <i class="fas fa-search"></i>
      <input type="search" id="cajaFacturaSearch" class="form-control form-control-sm" placeholder="Buscar..." autocomplete="off">
      <button type="button" class="fm-search-clear" data-list="cajaFactura" title="Limpiar búsqueda"><i class="fas fa-times"></i></button>
    </div>
  </div>
</div>
<div id="dataTableCajaFactura" class="fm-listado" data-list="cajaFactura"></div>
<div class="fm-list-footer">
  <span id="cajaFacturaInfo" class="fm-list-info">0 registros</span>
  <div id="cajaFacturaPaginacion" class="fm-pagination"></div>
</div>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-1"></i>Cerrar</button>
      </div>
    </div>
  </div>
</div>
<!-- =========================================================
     FIN MODAL - CAJA DESDE FACTURACIÓN
     ========================================================= -->


<!-- INICIO MODAL DETALLE RETIROS DE CAJA -->
<div class="modal fade" id="modalDetalleRetirosCaja" tabindex="-1" role="dialog" aria-labelledby="modalDetalleRetirosCajaLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">

            <div class="modal-header izzy-modal-header">
                <h5 class="modal-title" id="modalDetalleRetirosCajaLabel">
                    <i class="fas fa-money-bill-wave mr-1"></i>
                    Detalle de retiros de caja
                    <small id="dr_contexto_caja" class="d-block mt-1 text-light" style="opacity:.85;"></small>
                </h5>

                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">

                <input type="hidden" id="dr_apertura_id" value="0">

                <div class="row mb-3">
                    <div class="col-md-4 col-sm-6 mb-3">
                        <div class="izzy-kpi-card">
                            <div class="izzy-kpi-label">Total de retiros activos</div>
                            <p class="izzy-kpi-value izzy-kpi-danger" id="dr_total_retiros">L. 0.00</p>
                            <small>Solo suma retiros activos.</small>
                        </div>
                    </div>

                    <div class="col-md-4 col-sm-6 mb-3">
                        <div class="izzy-kpi-card">
                            <div class="izzy-kpi-label">Estado de caja</div>
                            <p class="izzy-kpi-value" id="dr_estado_caja">-</p>
                            <small>Solo cajas abiertas permiten reintegro.</small>
                        </div>
                    </div>

                    <div class="col-md-4 col-sm-6 mb-3">
                        <div class="izzy-kpi-card">
                            <div class="izzy-kpi-label">Acción permitida</div>
                            <p class="izzy-kpi-value" id="dr_accion_permitida">-</p>
                            <small>Depende del estado de la caja.</small>
                        </div>
                    </div>
                </div>

                <div class="izzy-note izzy-note-warning mb-3">
                    <strong>Importante:</strong>
                    el reintegro solo se puede realizar mientras la caja esté abierta. Puede reintegrar todo el retiro para anularlo, o reintegrar una parte para ajustar el monto retirado.
                </div>

                
<div class="fm-directory-card fm-embedded-directory">
  <div class="fm-list-toolbar">
    <div class="fm-toolbar-left">
      <button type="button" id="btnActualizarRetirosDetalleFm" class="btn btn-secondary btn-sm mr-2 mb-2"><i class="fas fa-sync-alt mr-1"></i>Actualizar</button>
      <button type="button" id="btnExcelRetirosDetalleFm" class="btn btn-success btn-sm mr-2 mb-2 table_reportes"><i class="fas fa-file-excel mr-1"></i>Excel</button>
      <button type="button" id="btnPdfRetirosDetalleFm" class="btn btn-danger btn-sm mr-2 mb-2 table_reportes"><i class="fas fa-file-pdf mr-1"></i>PDF</button>
    </div>
    <div class="fm-toolbar-right">
      <label class="fm-page-size">Mostrar
        <select id="retirosDetallePageSize" class="form-control form-control-sm fm-page-size-select izzy-select2"><option>10</option><option>25</option><option>50</option><option>100</option></select>
        registros
      </label>
      <div class="btn-group btn-group-sm fm-view-switch">
        <button type="button" class="btn btn-outline-secondary fm-view-btn active" data-list="retirosDetalle" data-view="detalle"><i class="fas fa-list"></i></button>
        <button type="button" class="btn btn-outline-secondary fm-view-btn" data-list="retirosDetalle" data-view="miniatura"><i class="fas fa-th-large"></i></button>
      </div>
      <div class="fm-search-wrap"><i class="fas fa-search"></i><input type="search" id="retirosDetalleSearch" class="form-control form-control-sm" placeholder="Buscar..."><button type="button" class="fm-search-clear" data-list="retirosDetalle"><i class="fas fa-times"></i></button></div>
    </div>
  </div>
  <div id="dataTableDetalleRetirosCaja" class="fm-listado" data-list="retirosDetalle"></div>
  <div class="fm-list-footer"><span id="retirosDetalleInfo" class="fm-list-info">0 registros</span><div id="retirosDetallePaginacion" class="fm-pagination"></div></div>
</div>

            </div>

            <div class="modal-footer">
<button type="button" class="btn btn-primary" data-dismiss="modal">
                    <i class="fas fa-times"></i> Cerrar
                </button>
            </div>

        </div>
    </div>
</div>
<!-- FIN MODAL DETALLE RETIROS DE CAJA -->


<!-- INICIO MODAL REINTEGRO RETIRO DE CAJA -->
<div class="modal fade" id="modalReintegroRetiroCaja" tabindex="-1" role="dialog" aria-labelledby="modalReintegroRetiroCajaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">

            <div class="modal-header izzy-modal-header">
                <h5 class="modal-title" id="modalReintegroRetiroCajaLabel">
                    <i class="fas fa-undo-alt mr-1"></i>
                    Reintegrar retiro de caja
                </h5>

                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <form id="formReintegroRetiroCaja" autocomplete="off">
                <div class="modal-body">

                    <input type="hidden" id="reintegro_caja_retiros_id" name="caja_retiros_id" value="0">
                    <input type="hidden" id="reintegro_apertura_id" name="apertura_id" value="0">
                    <input type="hidden" id="reintegro_monto_actual" name="monto_actual" value="0">

                    <div class="alert alert-info">
                        <strong>Retiro actual:</strong>
                        <span id="reintegro_monto_actual_text">L. 0.00</span>
                    </div>

                    <div class="form-group">
                        <label>¿Cuánto dinero desea devolver?</label>
                        <input type="number" step="0.01" min="0.01" class="form-control" id="reintegro_monto" name="monto_reintegro" placeholder="0.00">
                        <small class="form-text text-muted">
                            Si devuelve el monto completo, el retiro se anula. Si devuelve una parte, el retiro queda ajustado con el saldo restante.
                        </small>
                    </div>

                    <div class="form-group">
                        <label>Observación</label>
                        <textarea class="form-control" id="reintegro_observacion" name="observacion" rows="3" maxlength="255" placeholder="Ejemplo: Se devuelve dinero por retiro incorrecto"></textarea>
                    </div>

                    <div class="alert alert-warning mb-0">
                        Este reintegro ajusta el retiro de caja antes del cierre. No registra egresos ni movimientos contables mientras la caja siga abierta.
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="submit" class="btn btn-success" id="btnGuardarReintegroRetiroCaja">
                        <i class="fas fa-save"></i> Guardar reintegro
                    </button>

                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        <i class="fas fa-times"></i> Cancelar
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>
<!-- FIN MODAL REINTEGRO RETIRO DE CAJA -->

<!-- INICIO MODAL DESGLOSE GANANCIA CAJA -->
<div class="modal fade" id="modalDesgloseGananciaCaja" tabindex="-1" role="dialog" aria-labelledby="modalDesgloseGananciaCajaLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable izzy-modal-desglose-ganancia" role="document">
        <div class="modal-content">

            <div class="modal-header izzy-modal-header">
                <h5 class="modal-title" id="modalDesgloseGananciaCajaLabel">
                    <i class="fas fa-chart-line mr-1"></i>
                    <span id="titulo_modal_ganancia">Resumen de caja y ganancia</span>
                    <small id="dg_contexto_consulta" class="d-block mt-1 text-light izzy-modal-subtitle"></small>
                </h5>

                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body izzy-modal-body-compact">

                <input type="hidden" id="dg_apertura_id" value="0">
                <input type="hidden" id="dg_modo" value="caja">

                <div class="izzy-note mb-3">
                    <strong>Resumen:</strong>
                    el <strong>neto disponible</strong> muestra solo el dinero realmente cobrado/disponible.
                    El <strong>pendiente de cobrar</strong> muestra facturas emitidas sin pago completo.
                    El <strong>neto total facturado</strong> suma lo disponible más lo pendiente.
                </div>

                <div class="izzy-section-block">
                    <div class="izzy-section-title">
                        <i class="fas fa-check-circle"></i>
                        1. Resultado principal
                    </div>

                    <div class="row izzy-kpi-row-compact">
                        <div class="col-xl col-lg-4 col-md-6 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-highlight">
                                <div class="izzy-kpi-label">Total cobrado</div>
                                <p class="izzy-kpi-value izzy-kpi-success" id="dg_total_vendido">L. 0.00</p>
                                <small>Dinero realmente cobrado por ventas: efectivo + tarjeta + transferencia + cheque.</small>
                            </div>
                        </div>

                        <div class="col-xl col-lg-4 col-md-6 col-sm-6 mb-2">
                            <div class="izzy-kpi-card">
                                <div class="izzy-kpi-label">Pendiente de cobrar</div>
                                <p class="izzy-kpi-value izzy-kpi-warning" id="dg_pendiente_cobro">L. 0.00</p>
                                <small>Facturas emitidas que todavía no tienen pago completo.</small>
                            </div>
                        </div>

                        <div class="col-xl col-lg-4 col-md-6 col-sm-6 mb-2">
                            <div class="izzy-kpi-card">
                                <div class="izzy-kpi-label">Otros ingresos</div>
                                <p class="izzy-kpi-value izzy-kpi-primary" id="dg_otros_ingresos">L. 0.00</p>
                                <small>Solo ingresos manuales reales. No incluye cierre de caja ni inversión.</small>
                            </div>
                        </div>

                        <div class="col-xl col-lg-4 col-md-6 col-sm-6 mb-2">
                            <div class="izzy-kpi-card">
                                <div class="izzy-kpi-label">Gastos reales</div>
                                <p class="izzy-kpi-value izzy-kpi-danger" id="dg_total_gastos">L. 0.00</p>
                                <small>Solo retiros de caja confirmados como egreso. No incluye inversión/reposición.</small>
                            </div>
                        </div>

                        <div class="col-xl col-lg-4 col-md-6 col-sm-6 mb-2">
                            <div class="izzy-kpi-card">
                                <div class="izzy-kpi-label">Retirado pendiente</div>
                                <p class="izzy-kpi-value izzy-kpi-warning" id="dg_retiro_caja_pendiente">L. 0.00</p>
                                <small>Retiros de caja aún no convertidos en egreso/gasto.</small>
                            </div>
                        </div>

                        <div class="col-xl col-lg-4 col-md-6 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-neto">
                                <div class="izzy-kpi-label">Neto disponible</div>
                                <p class="izzy-kpi-value izzy-kpi-primary" id="dg_neto_disponible">L. 0.00</p>
                                <small>Cobrado + otros ingresos - gastos reales - retiros pendientes.</small>
                            </div>
                        </div>

                        <div class="col-xl col-lg-4 col-md-6 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-highlight">
                                <div class="izzy-kpi-label">Neto total facturado</div>
                                <p class="izzy-kpi-value izzy-kpi-success" id="dg_neto_total_facturado">L. 0.00</p>
                                <small>Neto disponible + facturas pendientes de cobrar.</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="izzy-section-block">
                    <div class="izzy-section-title">
                        <i class="fas fa-wallet"></i>
                        2. Cómo se cobró el dinero
                    </div>

                    <div class="row izzy-kpi-row-compact">
                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">Efectivo</div>
                                <p class="izzy-kpi-value" id="dg_efectivo">L. 0.00</p>
                                <small>Ventas cobradas en efectivo.</small>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">Transferencia</div>
                                <p class="izzy-kpi-value" id="dg_transferencia">L. 0.00</p>
                                <small>Ventas cobradas por banco/transferencia.</small>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">Tarjeta</div>
                                <p class="izzy-kpi-value" id="dg_tarjeta">L. 0.00</p>
                                <small>Ventas cobradas con tarjeta.</small>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">Cheque</div>
                                <p class="izzy-kpi-value" id="dg_cheque">L. 0.00</p>
                                <small>Ventas cobradas con cheque.</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="izzy-section-block">
                    <div class="izzy-section-title">
                        <i class="fas fa-cash-register"></i>
                        3. Control de caja
                    </div>

                    <div class="row izzy-kpi-row-compact">
                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">Monto apertura</div>
                                <p class="izzy-kpi-value" id="dg_monto_apertura">L. 0.00</p>
                                <small>Dinero inicial de caja.</small>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">Efectivo cobrado</div>
                                <p class="izzy-kpi-value" id="dg_efectivo_caja">L. 0.00</p>
                                <small>Solo ventas cobradas en efectivo.</small>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">Total retirado</div>
                                <p class="izzy-kpi-value izzy-kpi-warning" id="dg_retiro_caja_total">L. 0.00</p>
                                <small>Histórico de retiros hechos a esta caja.</small>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">Efectivo esperado</div>
                                <p class="izzy-kpi-value izzy-kpi-primary" id="dg_efectivo_esperado_caja">L. 0.00</p>
                                <small>Apertura + efectivo - retiro pendiente.</small>
                            </div>
                        </div>
                    </div>

                    <div class="row izzy-kpi-row-compact">
                        <div class="col-md-6 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">Total egresos registrados</div>
                                <p class="izzy-kpi-value izzy-kpi-danger" id="dg_total_egresos_registrados">L. 0.00</p>
                                <small>Solo retiros de caja confirmados como egreso.</small>
                            </div>
                        </div>

                        <div class="col-md-6 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini izzy-kpi-card-reinversion">
                                <div class="izzy-kpi-label">Inversión / reposición apartada</div>
                                <p class="izzy-kpi-value izzy-kpi-warning" id="dg_total_inversion_apartada">L. 0.00</p>
                                <small>Dinero movido a inversión. Sale de caja, pero no cuenta como gasto real.</small>
                            </div>
                        </div>
                    </div>

                    <div class="izzy-note izzy-note-warning">
                        <strong>Regla:</strong>
                        <span id="dg_regla_retiros">Los retiros solo se restan mientras no estén convertidos en gasto.</span>
                        <small class="d-block mt-1">Retiros ya convertidos en gasto: <strong id="dg_retiro_caja_convertido">L. 0.00</strong></small>
                    </div>
                </div>

                <div class="izzy-section-block">
                    <div class="izzy-section-title">
                        <i class="fas fa-percent"></i>
                        4. ISV / SAR
                    </div>

                    <div class="izzy-note mb-2">
                        <strong>Importante:</strong>
                        el ISV de <strong>facturas normales</strong> es el monto que el cliente debe apartar para SAR.
                        El ISV de proformas se muestra solo como referencia, porque la proforma no es factura fiscal.
                    </div>

                    <div class="row izzy-kpi-row-compact">
                        <div class="col-md-4 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini izzy-kpi-card-reinversion">
                                <div class="izzy-kpi-label">ISV facturas normales / SAR</div>
                                <p class="izzy-kpi-value izzy-kpi-warning" id="dg_isv_factura_normal_sar">L. 0.00</p>
                                <small>Monto de ISV en facturas electrónicas normales.</small>
                            </div>
                        </div>

                        <div class="col-md-4 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">ISV proformas</div>
                                <p class="izzy-kpi-value" id="dg_isv_proforma_informativo">L. 0.00</p>
                                <small>Informativo. No se toma como factura fiscal.</small>
                            </div>
                        </div>

                        <div class="col-md-4 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">ISV total detalle</div>
                                <p class="izzy-kpi-value" id="dg_isv_total_detalle">L. 0.00</p>
                                <small>Suma de ISV normal + proforma.</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="izzy-section-block">
                    <div class="izzy-section-title">
                        <i class="fas fa-boxes"></i>
                        5. Venta, costo y ganancia de productos
                    </div>

                    <div class="izzy-note mb-2">
                        <strong>Esta sección usa el detalle de productos.</strong>
                        Venta neta de productos = <strong>(cantidad x precio) - descuento</strong>.
                        Costo productos = <strong>cantidad x costo unitario</strong>.
                    </div>

                    <div class="row izzy-kpi-row-compact">
                        <div class="col-md-4 col-sm-6 mb-2">
                            <div class="izzy-kpi-card">
                                <div class="izzy-kpi-label">Venta neta productos</div>
                                <p class="izzy-kpi-value izzy-kpi-success" id="dg_total_vendido_detalle">L. 0.00</p>
                                <small>Precio de productos menos descuentos de producto.</small>
                            </div>
                        </div>

                        <div class="col-md-4 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-reinversion">
                                <div class="izzy-kpi-label">Costo / reinversión sugerida</div>
                                <p class="izzy-kpi-value izzy-kpi-danger" id="dg_dinero_recomendado_guardar">L. 0.00</p>
                                <small>Dinero recomendado para volver a comprar inventario vendido.</small>
                            </div>
                        </div>

                        <div class="col-md-4 col-sm-6 mb-2">
                            <div class="izzy-kpi-card">
                                <div class="izzy-kpi-label">Ganancia bruta productos</div>
                                <p class="izzy-kpi-value izzy-kpi-primary" id="dg_ganancia_bruta">L. 0.00</p>
                                <small>Venta neta productos - costo productos.</small>
                            </div>
                        </div>
                    </div>

                    <div class="row izzy-kpi-row-compact">
                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">Costo productos</div>
                                <p class="izzy-kpi-value izzy-kpi-danger" id="dg_costo_productos">L. 0.00</p>
                                <small>Mismo valor de reinversión sugerida.</small>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini izzy-kpi-card-diff">
                                <div class="izzy-kpi-label">Diferencia factura / detalle</div>
                                <p class="izzy-kpi-value izzy-kpi-warning" id="dg_diferencia_conciliacion">L. 0.00</p>
                                <small>Total facturado - (venta neta productos + ISV detalle).</small>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">% costo</div>
                                <p class="izzy-kpi-value" id="dg_porcentaje_costo">0.00%</p>
                                <small>Costo / venta neta productos.</small>
                            </div>
                        </div>

                        <div class="col-md-3 col-sm-6 mb-2">
                            <div class="izzy-kpi-card izzy-kpi-card-mini">
                                <div class="izzy-kpi-label">% ganancia</div>
                                <p class="izzy-kpi-value" id="dg_porcentaje_ganancia">0.00%</p>
                                <small>Ganancia bruta / venta neta productos.</small>
                            </div>
                        </div>
                    </div>

                    <div class="izzy-note mb-0">
                        <strong>Para explicar al cliente:</strong>
                        si aparece diferencia, significa que hay un valor cobrado que no cuadra contra el detalle de productos + ISV. 
                        Los descuentos e ISV ya no deben aparecer como diferencia. Por eso la ganancia bruta se calcula sobre productos netos.
                    </div>
                </div>

                <div class="izzy-section-block mb-0">
                    <div class="izzy-section-title">
                        <i class="fas fa-list"></i>
                        6. Detalle por producto vendido
                    </div>

                    
<div class="fm-directory-card fm-embedded-directory">
  <div class="fm-list-toolbar">
    <div class="fm-toolbar-left">
      <button type="button" id="btnActualizarGananciaDetalleFm" class="btn btn-secondary btn-sm mr-2 mb-2"><i class="fas fa-sync-alt mr-1"></i>Actualizar</button>
      <button type="button" id="btnExcelGananciaDetalleFm" class="btn btn-success btn-sm mr-2 mb-2 table_reportes"><i class="fas fa-file-excel mr-1"></i>Excel</button>
      <button type="button" id="btnPdfGananciaDetalleFm" class="btn btn-danger btn-sm mr-2 mb-2 table_reportes"><i class="fas fa-file-pdf mr-1"></i>PDF</button>
    </div>
    <div class="fm-toolbar-right">
      <label class="fm-page-size">Mostrar
        <select id="gananciaDetallePageSize" class="form-control form-control-sm fm-page-size-select izzy-select2"><option>10</option><option>25</option><option>50</option><option>100</option></select>
        registros
      </label>
      <div class="btn-group btn-group-sm fm-view-switch">
        <button type="button" class="btn btn-outline-secondary fm-view-btn active" data-list="gananciaDetalle" data-view="detalle"><i class="fas fa-list"></i></button>
        <button type="button" class="btn btn-outline-secondary fm-view-btn" data-list="gananciaDetalle" data-view="miniatura"><i class="fas fa-th-large"></i></button>
      </div>
      <div class="fm-search-wrap"><i class="fas fa-search"></i><input type="search" id="gananciaDetalleSearch" class="form-control form-control-sm" placeholder="Buscar..."><button type="button" class="fm-search-clear" data-list="gananciaDetalle"><i class="fas fa-times"></i></button></div>
    </div>
  </div>
  <div id="dataTableDetalleGananciaCaja" class="fm-listado" data-list="gananciaDetalle"></div>
  <div class="fm-list-footer"><span id="gananciaDetalleInfo" class="fm-list-info">0 registros</span><div id="gananciaDetallePaginacion" class="fm-pagination"></div></div>
</div>
                </div>

            </div>

            <div class="modal-footer izzy-modal-footer-compact">
<button type="button" class="btn btn-primary" data-dismiss="modal">
                    <i class="fas fa-times"></i> Cerrar
                </button>
            </div>

        </div>
    </div>
</div>
<!-- FIN MODAL DESGLOSE GANANCIA CAJA -->

<!-- =========================================================
     MODAL CUADRE DEL DÍA
     ========================================================= -->
<div class="modal fade" id="modalCuadreDiaCaja" tabindex="-1" role="dialog" aria-labelledby="modalCuadreDiaCajaLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <div>
                    <h5 class="modal-title mb-1" id="modalCuadreDiaCajaLabel">
                        <i class="fas fa-balance-scale mr-1"></i> Cuadre del Día
                    </h5>
                    <small id="cd_contexto_caja" class="text-white-50">Cargando...</small>
                </div>

                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <div id="cd_ticket_area">
                    <div class="alert alert-info mb-3">
                        <strong>Resumen claro:</strong> este cuadre separa ventas, inversión/reposición, gastos, ISV/SAR y el dinero que debe quedar por forma de pago.
                    </div>

                    <div class="row">
                        <div class="col-lg-3 col-md-6 mb-3">
                            <div class="card border-success h-100">
                                <div class="card-body">
                                    <div class="small text-muted">Total cobrado</div>
                                    <h4 class="font-weight-bold text-success mb-1" id="cd_total_cobrado">L. 0.00</h4>
                                    <small>Efectivo + transferencia + tarjeta + cheque.</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-3 col-md-6 mb-3">
                            <div class="card border-danger h-100">
                                <div class="card-body">
                                    <div class="small text-muted">Inversión / reposición</div>
                                    <h4 class="font-weight-bold text-danger mb-1" id="cd_inversion_reposicion">L. 0.00</h4>
                                    <small>Costo de productos vendidos o inversión registrada.</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-3 col-md-6 mb-3">
                            <div class="card border-warning h-100">
                                <div class="card-body">
                                    <div class="small text-muted">Gastos / retiros</div>
                                    <h4 class="font-weight-bold text-warning mb-1" id="cd_gastos_total">L. 0.00</h4>
                                    <small>Retiros de caja + egresos del día.</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-3 col-md-6 mb-3">
                            <div class="card border-primary h-100">
                                <div class="card-body">
                                    <div class="small text-muted">Total final esperado</div>
                                    <h4 class="font-weight-bold text-primary mb-1" id="cd_total_final_esperado">L. 0.00</h4>
                                    <small>Lo que debe quedar después de inversión y gastos.</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-lg-4 col-md-6 mb-3">
                            <div class="card border-warning h-100">
                                <div class="card-body">
                                    <div class="small text-muted">ISV facturas normales / SAR</div>
                                    <h4 class="font-weight-bold text-warning mb-1" id="cd_isv_factura_normal_sar">L. 0.00</h4>
                                    <small>ISV de facturas electrónicas normales. Este monto debe apartarse para SAR.</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-4 col-md-6 mb-3">
                            <div class="card h-100">
                                <div class="card-body">
                                    <div class="small text-muted">ISV proformas</div>
                                    <h4 class="font-weight-bold mb-1" id="cd_isv_proforma_informativo">L. 0.00</h4>
                                    <small>Informativo. No se toma como factura fiscal.</small>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-4 col-md-6 mb-3">
                            <div class="card h-100">
                                <div class="card-body">
                                    <div class="small text-muted">ISV total detalle</div>
                                    <h4 class="font-weight-bold mb-1" id="cd_isv_total_detalle">L. 0.00</h4>
                                    <small>Suma de ISV normal + proforma.</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-lg-6 mb-3">
                            <div class="card h-100">
                                <div class="card-header font-weight-bold">
                                    <i class="fas fa-wallet mr-1"></i> Dinero cobrado por forma de pago
                                </div>

                                <div class="card-body">
  <div class="fm-value-list">
    <div class="fm-value-row"><span>Efectivo cobrado</span><strong id="cd_efectivo">L. 0.00</strong></div>
    <div class="fm-value-row"><span>Transferencia cobrada</span><strong id="cd_transferencia">L. 0.00</strong></div>
    <div class="fm-value-row"><span>Tarjeta cobrada</span><strong id="cd_tarjeta">L. 0.00</strong></div>
    <div class="fm-value-row"><span>Cheque cobrado</span><strong id="cd_cheque">L. 0.00</strong></div>
    <div class="fm-value-row"><span>Monto apertura</span><strong id="cd_monto_apertura">L. 0.00</strong></div>
  </div>
</div>
                            </div>
                        </div>

                        <div class="col-lg-6 mb-3">
                            <div class="card h-100">
                                <div class="card-header font-weight-bold">
                                    <i class="fas fa-calculator mr-1"></i> Resultado que debe existir
                                </div>

                                <div class="card-body">
  <div class="fm-value-list">
    <div class="fm-value-row"><span>Debe quedar en efectivo</span><strong class="text-success" id="cd_efectivo_esperado">L. 0.00</strong></div>
    <div class="fm-value-row"><span>Debe quedar en transferencia</span><strong class="text-success" id="cd_transferencia_esperada">L. 0.00</strong></div>
    <div class="fm-value-row"><span>Debe quedar en tarjeta</span><strong class="text-success" id="cd_tarjeta_esperada">L. 0.00</strong></div>
    <div class="fm-value-row"><span>Debe quedar en cheque</span><strong class="text-success" id="cd_cheque_esperado">L. 0.00</strong></div>
    <div class="fm-value-row fm-value-row-total"><span>Total final esperado</span><strong class="text-primary" id="cd_total_final_esperado_tabla">L. 0.00</strong></div>
  </div>
</div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-lg-6 mb-3">
                            <div class="card h-100">
                                <div class="card-header font-weight-bold">
                                    <i class="fas fa-minus-circle mr-1"></i> Desglose de gastos
                                </div>

                                <div class="card-body"><div id="cd_tabla_gastos" class="fm-simple-list"><div class="fm-empty">Sin datos</div></div></div>
                            </div>
                        </div>

                        <div class="col-lg-6 mb-3">
                            <div class="card h-100">
                                <div class="card-header font-weight-bold">
                                    <i class="fas fa-seedling mr-1"></i> Desglose de inversión / reposición
                                </div>

                                <div class="card-body"><div id="cd_tabla_inversiones" class="fm-simple-list"><div class="fm-empty">Sin datos</div></div></div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-lg-12 mb-3">
                            <div class="card h-100">
                                <div class="card-header font-weight-bold">
                                    <i class="fas fa-list-alt mr-1"></i> Fórmula del efectivo
                                </div>

                                <div class="card-body">
                                    <div class="d-flex justify-content-between border-bottom py-1">
                                        <span>Efectivo cobrado</span>
                                        <strong id="cd_formula_efectivo">L. 0.00</strong>
                                    </div>

                                    <div class="d-flex justify-content-between border-bottom py-1">
                                        <span>+ Monto apertura</span>
                                        <strong id="cd_formula_apertura">L. 0.00</strong>
                                    </div>

                                    <div class="d-flex justify-content-between border-bottom py-1">
                                        <span>- Inversión / reposición</span>
                                        <strong id="cd_formula_inversion">L. 0.00</strong>
                                    </div>

                                    <div class="d-flex justify-content-between border-bottom py-1">
                                        <span>- Gastos/retiros en efectivo</span>
                                        <strong id="cd_formula_gastos_efectivo">L. 0.00</strong>
                                    </div>

                                    <div class="d-flex justify-content-between pt-2">
                                        <span class="font-weight-bold">= Efectivo esperado</span>
                                        <strong class="text-success" id="cd_formula_resultado">L. 0.00</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" id="btnImprimirCuadreDia">
                    <i class="fas fa-print"></i> Imprimir / Ticket
                </button>

                <button type="button" class="btn btn-info" id="btnActualizarCuadreDia">
                    <i class="fas fa-sync-alt"></i> Actualizar
                </button>

                <button type="button" class="btn btn-primary" data-dismiss="modal">
                    <i class="fas fa-times"></i> Cerrar
                </button>
            </div>
        </div>
    </div>
</div>
<!-- =========================================================
     FIN MODALES COMPARTIDOS DE CAJA - FACTURAS
========================================================= -->

<!-- INICIO MODAL RETIRO DE CAJA -->
<div class="modal fade" id="modalRetiroCaja" tabindex="-1" role="dialog" aria-labelledby="modalRetiroCajaLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content retiro-modal-content">

            <div class="modal-header retiro-modal-header">
                <h4 class="modal-title" id="modalRetiroCajaLabel">
                    <i class="fas fa-money-bill-wave"></i> Retiro de dinero de caja
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <form id="formRetiroCaja" method="POST" action="<?php echo SERVERURL; ?>ajax/addRetiroCajaAjax.php" data-form="save" autocomplete="off">
                <div class="modal-body retiro-modal-body">

                    <input type="hidden" id="retiro_apertura_id" name="retiro_apertura_id">
                    <input type="hidden" id="retiro_saldo_actual" name="retiro_saldo_actual" value="0.00">
                    <input type="hidden" id="retiro_saldo_final" name="retiro_saldo_final" value="0.00">
                    <input type="hidden" id="retiro_saldo_efectivo" name="retiro_saldo_efectivo" value="0.00">
                    <input type="hidden" id="retiro_saldo_transferencia" name="retiro_saldo_transferencia" value="0.00">
                    <input type="hidden" id="retiro_saldo_final_efectivo" name="retiro_saldo_final_efectivo" value="0.00">
                    <input type="hidden" id="retiro_saldo_final_transferencia" name="retiro_saldo_final_transferencia" value="0.00">
                    <input type="hidden" id="retiro_monto" name="retiro_monto" value="0.00">

                    <div class="retiro-alerta-pro">
                        <i class="fas fa-info-circle"></i>
                        <span>Puede retirar de efectivo, transferencia o de ambos. Mientras la caja esté abierta solo se guarda en caja_retiros; el egreso se genera al cerrar caja.</span>
                    </div>

                    <div class="retiro-resumen-grid">
                        <div class="retiro-resumen-card">
                            <div class="retiro-icon retiro-icon-disponible">
                                <i class="fas fa-cash-register"></i>
                            </div>
                            <div>
                                <span>Disponible efectivo</span>
                                <strong id="retiro_saldo_efectivo_text">L. 0.00</strong>
                                <small>Apertura + cobros en efectivo - retiros de efectivo.</small>
                            </div>
                        </div>

                        <div class="retiro-resumen-card">
                            <div class="retiro-icon retiro-icon-transferencia">
                                <i class="fas fa-university"></i>
                            </div>
                            <div>
                                <span>Disponible transferencia</span>
                                <strong id="retiro_saldo_transferencia_text">L. 0.00</strong>
                                <small>Cobros por transferencia - retiros de transferencia.</small>
                            </div>
                        </div>

                        <div class="retiro-resumen-card retiro-resumen-total">
                            <div class="retiro-icon retiro-icon-total">
                                <i class="fas fa-wallet"></i>
                            </div>
                            <div>
                                <span>Total disponible</span>
                                <strong id="retiro_saldo_actual_text">L. 0.00</strong>
                                <small>Efectivo disponible + transferencia disponible.</small>
                            </div>
                        </div>
                    </div>

                    <div class="retiro-medios-grid">
                        <div class="retiro-medio-card retiro-medio-efectivo">
                            <div class="retiro-medio-header">
                                <div class="retiro-icon retiro-icon-disponible">
                                    <i class="fas fa-cash-register"></i>
                                </div>
                                <div>
                                    <span>Retirar de efectivo</span>
                                    <small>Máximo disponible: <b id="retiro_max_efectivo_text">L. 0.00</b></small>
                                </div>
                            </div>

                            <div class="retiro-input-claro" id="retiro_box_efectivo">
                                <span>L.</span>
                                <input type="number" id="retiro_monto_efectivo" name="retiro_monto_efectivo" placeholder="0.00" min="0" step="0.01">
                            </div>

                            <small class="retiro-help">Use este campo si el dinero saldrá físicamente de caja.</small>
                        </div>

                        <div class="retiro-medio-card retiro-medio-transferencia">
                            <div class="retiro-medio-header">
                                <div class="retiro-icon retiro-icon-transferencia">
                                    <i class="fas fa-university"></i>
                                </div>
                                <div>
                                    <span>Retirar de transferencia</span>
                                    <small>Máximo disponible: <b id="retiro_max_transferencia_text">L. 0.00</b></small>
                                </div>
                            </div>

                            <div class="retiro-input-claro" id="retiro_box_transferencia">
                                <span>L.</span>
                                <input type="number" id="retiro_monto_transferencia" name="retiro_monto_transferencia" placeholder="0.00" min="0" step="0.01">
                            </div>

                            <small class="retiro-help">Use este campo si el retiro corresponde a dinero cobrado por transferencia.</small>
                        </div>
                    </div>

                    <div class="retiro-final-grid">
                        <div class="retiro-final-card retiro-final-total">
                            <span>Total a retirar</span>
                            <strong id="retiro_total_retirar_text">L. 0.00</strong>
                        </div>

                        <div class="retiro-final-card">
                            <span>Efectivo después</span>
                            <strong id="retiro_saldo_final_efectivo_text">L. 0.00</strong>
                        </div>

                        <div class="retiro-final-card">
                            <span>Transferencia después</span>
                            <strong id="retiro_saldo_final_transferencia_text">L. 0.00</strong>
                        </div>

                        <div class="retiro-final-card retiro-final-total">
                            <span>Total disponible después</span>
                            <strong id="retiro_saldo_final_text">L. 0.00</strong>
                        </div>
                    </div>

                    <div class="form-group mt-3">
                        <label>Categoría del retiro <span class="priority">*</span></label>
                        <select class="form-control izzy-select2" id="retiro_categoria_gastos_id" name="retiro_categoria_gastos_id" title="Seleccione" required data-placeholder="Seleccione"></select>
                    </div>

                    <div class="form-group mb-0">
                        <label>Observación</label>
                        <textarea class="form-control" id="retiro_observacion" name="retiro_observacion" rows="3" placeholder="Detalle del retiro..."></textarea>
                    </div>

                    <div class="RespuestaAjax mt-3"></div>
                </div>

                <div class="modal-footer retiro-modal-footer">
                    <button type="button" class="btn btn-danger" data-dismiss="modal">
                        <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                    </button>

                    <button type="submit" class="btn btn-primary" id="btn_guardar_retiro_caja" disabled>
                        <i class="far fa-save fa-lg mr-1"></i> Registrar retiro
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>
<!-- FIN MODAL RETIRO DE CAJA -->

 <!--INICIO MODAL PARA FORMULARIO PRECIOS EN FACTURACION / COTIZACION-->
<div class="modal fade" id="editarPrecioModal" tabindex="-1" role="dialog" aria-labelledby="editarPrecioModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered" role="document">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h4 class="modal-title" id="editarPrecioModalLabel">
          <i class="fas fa-dollar-sign"></i> Editar Precio
        </h4>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>

      <div class="modal-body">
        <form id="editar-precio-form">
          <input type="hidden" id="producto-precio-index" value="">

          <div class="form-group mb-3">
            <label for="nuevo-precio-producto" class="form-label">Nuevo precio de venta</label>
            <div class="input-group">
              <span class="input-group-text">L.</span>
              <input type="number" class="form-control" id="nuevo-precio-producto" min="0.01" step="0.01" placeholder="0.00">
            </div>
            <small class="text-muted">Este cambio aplica solo a la línea actual de la factura/proforma.</small>
          </div>

          <div class="form-group mb-0">
            <label class="form-label">Vista previa</label>

                <div id="precio-total-preview" class="precio-preview-box">
                    <div class="precio-preview-item">
                    <span>Subtotal</span>
                    <strong id="preview-subtotal">L. 0.00</strong>
                    </div>

                    <div class="precio-preview-item">
                    <span id="label-preview-isv15">ISV</span>
                    <strong id="preview-isv15">L. 0.00</strong>
                    </div>

                    <div class="precio-preview-item">
                    <span id="label-preview-isv18">ISV</span>
                    <strong id="preview-isv18">L. 0.00</strong>
                    </div>

                    <div class="precio-preview-item total">
                    <span>Total</span>
                    <strong id="preview-total">L. 0.00</strong>
                    </div>
                </div>
            </div>

        </form>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">
          <i class="fas fa-times fa-lg mr-1"></i> Cancelar
        </button>
        <button type="button" class="btn btn-primary" id="guardar-precio">
          <i class="far fa-save fa-lg mr-1"></i> Guardar
        </button>
      </div>
    </div>
  </div>
</div>
 <!--FIN MODAL PARA FORMULARIO PRECIOS EN FACTURACION / COTIZACION-->

<!--INICIO MODAL PARA FORMULARIO DESCUENTOS EN FACTURACION / COTIZACION-->
<div class="modal fade" id="modalDescuentoFacturacion" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h4 class="modal-title">
                    <i class="fas fa-percent"></i> Descuento Edwin
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <form class="form-horizontal" id="formDescuentoFacturacion" action="" method="POST" data-form=""
                    enctype="multipart/form-data">

                    <input type="hidden" id="descuento_productos_id" name="descuento_productos_id" />
                    <input type="hidden" id="row_index" name="row_index" />
                    <input type="hidden" id="col_index" name="col_index" />
                    <input type="hidden" id="pro_descuento_fact" name="pro_descuento_fact" />

                    <div class="form-row">
                        <div class="col-md-8 mb-3">
                            <label for="producto_descuento_fact">Producto <span class="priority">*</span></label>
                            <input type="text" readonly required id="producto_descuento_fact"
                                name="producto_descuento_fact" placeholder="Producto" class="form-control" />
                        </div>

                        <div class="col-md-4 mb-3">
                            <label for="precio_descuento_fact">Precio <span class="priority">*</span></label>
                            <input type="text" readonly required id="precio_descuento_fact" name="precio_descuento_fact"
                                placeholder="Precio" class="form-control" step="0.01" />
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="col-md-6 mb-3">
                            <label for="porcentaje_descuento_fact">% Descuento <span class="priority">*</span></label>
                            <input type="text" required id="porcentaje_descuento_fact" name="porcentaje_descuento_fact"
                                placeholder="Porcentaje de Descuento" class="form-control" />
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="descuento_fact">Valor Descuento <span class="priority">*</span></label>
                            <input type="text" required id="descuento_fact" name="descuento_fact"
                                placeholder="Descuento" class="form-control" step="0.01" />
                        </div>
                    </div>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button type="submit" class="btn btn-primary" id="reg_DescuentoFacturacion" form="formDescuentoFacturacion">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL PARA FORMULARIO DESCUENTOS EN FACTURACION / COTIZACION-->

<!-- =========================================================
     MODAL GLOBAL ÚNICO: VISTA PREVIA DE DOCUMENTOS
========================================================= -->
<div class="modal fade" id="modalPreviewDocumento" data-izzy-modal-portal tabindex="-1" role="dialog" aria-labelledby="modalPreviewDocumentoLabel" aria-hidden="true">
  <div class="modal-dialog modal-documento-preview-dialog" role="document">
    <div class="modal-content modal-documento-preview-content">

      <div class="modal-documento-preview-header">
        <div class="modal-documento-preview-title-wrap">
          <div class="modal-documento-preview-icon">
            <i class="fas fa-file-pdf"></i>
          </div>

          <h5 class="modal-documento-preview-title" id="modalPreviewDocumentoLabel">
            Vista previa del documento
          </h5>
        </div>

        <div class="modal-documento-preview-actions">
          <button type="button" class="modal-documento-preview-btn modal-documento-preview-btn-print" onclick="imprimirDocumentoPreview();">
            <i class="fas fa-print"></i>
            <span>Imprimir</span>
          </button>

          <a href="#" target="_blank" id="btnAbrirDocumentoNuevaVentana" class="modal-documento-preview-btn modal-documento-preview-btn-open">
            <i class="fas fa-external-link-alt"></i>
            <span>Abrir</span>
          </a>

          <button type="button" class="modal-documento-preview-btn modal-documento-preview-btn-close" data-dismiss="modal" aria-label="Cerrar">
            <i class="fas fa-times"></i>
          </button>
        </div>
      </div>

      <div class="modal-documento-preview-body">

        <!-- LOADING DEL DOCUMENTO -->
        <div id="loadingPreviewDocumento" class="modal-documento-preview-loading">
          <div class="modal-documento-preview-loading-card">
            <div class="modal-documento-preview-spinner"></div>
            <div class="modal-documento-preview-loading-title">Cargando documento...</div>
            <div class="modal-documento-preview-loading-text">Por favor espere un momento.</div>
          </div>
        </div>

        <iframe
          id="iframePreviewDocumento"
          src="about:blank"
          title="Vista previa del documento"
          class="modal-documento-preview-iframe">
        </iframe>
      </div>

    </div>
  </div>
</div>
<!-- FIN MODAL REUTILIZABLE VISUALIZACION DE DOCUMENTOS -->

<!-- MODAL PÚBLICO: AUTENTICACIÓN ADMINISTRATIVA -->
<div class="modal fade izzy-pos-dialog" id="modalAutenticacionAdminSistema" data-izzy-modal-portal tabindex="-1" role="dialog" aria-labelledby="modalAutenticacionAdminSistemaLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">

            <form id="formAutenticacionAdminSistema" autocomplete="off">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="modalAutenticacionAdminSistemaLabel">
                            <i class="fas fa-user-shield mr-1" aria-hidden="true"></i> Validación administrativa
                        </h5>
                        <p class="mb-0">Confirma tu autorización para continuar.</p>
                    </div>

                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div class="modal-body">
                    <div class="alert alert-info mb-3" id="auth_admin_mensaje">
                        Ingrese credenciales de un usuario administrador.
                    </div>

                    <div class="form-group">
                        <label for="auth_admin_usuario">Usuario</label>
                        <input
                            type="text"
                            class="form-control"
                            id="auth_admin_usuario"
                            name="auth_admin_usuario"
                            placeholder="Usuario o correo sin @"
                            autocomplete="off">
                        <small class="text-muted">
                            Puede escribir el username o la parte del correo antes del @.
                        </small>
                    </div>

                    <div class="form-group mb-0">
                        <label for="auth_admin_password">Contraseña</label>
                        <input
                            type="password"
                            class="form-control"
                            id="auth_admin_password"
                            name="auth_admin_password"
                            placeholder="Contraseña"
                            autocomplete="new-password">
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">
                        <i class="fas fa-times"></i> Cancelar
                    </button>

                    <button type="submit" class="btn btn-primary" id="btn_validar_auth_admin">
                        <i class="fas fa-unlock-alt"></i> Validar
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>
<!-- FIN MODAL PÚBLICO -->

<!-- =========================================================
     MODAL CENTRO DE CONFIGURACIÓN DE FACTURACIÓN
     Caja / Proformas / Seguridad
========================================================= -->
<div class="modal fade" id="modalConfigFactura" tabindex="-1" role="dialog" aria-labelledby="modalConfigFacturaLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable config-factura-dialog" role="document">
        <div class="modal-content modal-config-factura">

            <div class="modal-header config-factura-header">
                <div class="config-factura-header-title">
                    <div class="config-factura-header-icon">
                        <i class="fas fa-sliders-h"></i>
                    </div>
                    <div class="config-factura-header-copy">
                        <h4 class="modal-title" id="modalConfigFacturaLabel">Centro de configuración de facturación</h4>
                        <small>Administre Caja, Proformas y Seguridad desde un solo lugar.</small>
                    </div>
                </div>

                <button type="button" class="close config-factura-close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body config-factura-body">
                <div class="config-factura-topbar">
                    <div class="config-factura-search-wrap">
                        <i class="fas fa-search"></i>
                        <input
                            type="search"
                            id="config_factura_buscar"
                            class="form-control"
                            placeholder="Buscar configuración: caja, proforma, ISV, seguridad..."
                            autocomplete="off"
                            aria-label="Buscar configuración">
                        <button type="button" id="btn_limpiar_busqueda_config_factura" class="config-factura-search-clear" title="Limpiar búsqueda" aria-label="Limpiar búsqueda">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>

                    <div class="config-factura-context">
                        <span class="config-factura-context-icon"><i class="fas fa-file-invoice-dollar"></i></span>
                        <span>
                            <strong>Facturación / Escritorio</strong>
                            <small>Configure solo lo necesario sin recorrer una ventana extensa.</small>
                        </span>
                    </div>
                </div>

                <div class="config-factura-layout">
                    <aside class="config-factura-nav" aria-label="Categorías de configuración">
                        <button type="button" class="config-factura-nav-item is-active" data-config-categoria="todas">
                            <span class="config-factura-nav-icon"><i class="fas fa-th-large"></i></span>
                            <span class="config-factura-nav-copy">
                                <strong>Resumen</strong>
                                <small>Todas las opciones</small>
                            </span>
                            <span class="config-factura-nav-count" data-config-count="todas">0</span>
                        </button>

                        <button type="button" class="config-factura-nav-item" data-config-categoria="caja">
                            <span class="config-factura-nav-icon"><i class="fas fa-cash-register"></i></span>
                            <span class="config-factura-nav-copy">
                                <strong>Caja</strong>
                                <small>Apertura y detalle</small>
                            </span>
                            <span class="config-factura-nav-count" data-config-count="caja">0</span>
                        </button>

                        <button type="button" class="config-factura-nav-item" data-config-categoria="proformas">
                            <span class="config-factura-nav-icon"><i class="fas fa-file-invoice"></i></span>
                            <span class="config-factura-nav-copy">
                                <strong>Proformas</strong>
                                <small>Emisión, cobro e ISV</small>
                            </span>
                            <span class="config-factura-nav-count" data-config-count="proformas">0</span>
                        </button>

                        <button type="button" class="config-factura-nav-item" data-config-categoria="seguridad">
                            <span class="config-factura-nav-icon"><i class="fas fa-shield-alt"></i></span>
                            <span class="config-factura-nav-copy">
                                <strong>Seguridad</strong>
                                <small>Descuentos y precios</small>
                            </span>
                            <span class="config-factura-nav-count" data-config-count="seguridad">0</span>
                        </button>
                    </aside>

                    <main class="config-factura-content">
                        <div class="config-factura-section-head">
                            <div>
                                <span class="config-factura-section-kicker">Configuración</span>
                                <h5 id="config_factura_categoria_titulo">Resumen general</h5>
                                <p id="config_factura_categoria_descripcion">Consulte y ajuste todas las opciones disponibles.</p>
                            </div>

                            <div class="config-factura-section-actions">
                                <button type="button" class="btn btn-light btn-sm" id="btn_deshacer_categoria_config_factura" title="Deshacer cambios no guardados de esta categoría">
                                    <i class="fas fa-undo-alt"></i> Deshacer cambios
                                </button>
                            </div>
                        </div>

                        <div class="config-factura-summary" id="config_factura_resumen">
                            <div class="config-factura-summary-item">
                                <span class="config-factura-summary-icon is-total"><i class="fas fa-sliders-h"></i></span>
                                <span><small>Opciones</small><strong id="config_factura_total">0</strong></span>
                            </div>
                            <div class="config-factura-summary-item">
                                <span class="config-factura-summary-icon is-active"><i class="fas fa-check"></i></span>
                                <span><small>Activas</small><strong id="config_factura_activas">0</strong></span>
                            </div>
                            <div class="config-factura-summary-item">
                                <span class="config-factura-summary-icon is-inactive"><i class="fas fa-power-off"></i></span>
                                <span><small>Inactivas</small><strong id="config_factura_inactivas">0</strong></span>
                            </div>
                        </div>

                        <div id="config_factura_dependencia" class="config-factura-dependency" style="display:none;">
                            <i class="fas fa-info-circle"></i>
                            <span></span>
                        </div>

                        <div id="config_factura_contenido" class="config-factura-grid">
                            <div class="config-factura-loading">
                                <i class="fas fa-spinner fa-spin"></i>
                                <span>Cargando configuración...</span>
                            </div>
                        </div>

                        <div id="config_factura_sin_resultados" class="config-factura-empty" style="display:none;">
                            <span class="config-factura-empty-icon"><i class="fas fa-search"></i></span>
                            <strong>No encontramos configuraciones</strong>
                            <small>Pruebe con otra palabra o limpie la búsqueda.</small>
                        </div>
                    </main>
                </div>
            </div>

            <div class="modal-footer config-factura-footer">
                <div class="config-factura-footer-status mr-auto">
                    <i class="fas fa-check-circle"></i>
                    <span id="config_factura_cambios_estado">Sin cambios pendientes</span>
                </div>

                <button type="button" class="btn btn-secondary" id="btn_recargar_config_factura">
                    <i class="fas fa-sync-alt"></i> Recargar
                </button>

                <button type="button" class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times"></i> Cerrar
                </button>

                <button type="button" class="btn btn-success" id="btn_guardar_config_factura">
                    <i class="far fa-save"></i> Guardar cambios
                </button>
            </div>

        </div>
    </div>
</div>
<!-- =========================================================
     FIN MODAL CENTRO DE CONFIGURACIÓN DE FACTURACIÓN
========================================================= -->

<!-- =========================================================
     INICIO MODAL FACTURAS RECURRENTES
========================================================= -->
<!-- Modal: Programar Factura Recurrente -->
<style id="estilosFacturaRecurrente">

/* IZZY | Buscador de programaciones: icono y campo como una sola unidad */
.rec-buscador-programacion { min-width: 0; }
.rec-buscador-programacion .rec-buscador-label {
    display: block; margin: 0 0 7px; font-size: 13px; font-weight: 700;
    line-height: 1.45; color: #17324D;
}
.rec-buscador-programacion .rec-buscador-grupo { display: flex; width: 100%; flex-wrap: nowrap; }
.rec-buscador-programacion .input-group-prepend { display: flex; margin-right: -1px; flex-shrink: 0; }
.rec-buscador-programacion .input-group-text {
    min-width: 42px; justify-content: center; background: #F4F7FB;
    border: 1px solid #CED7E2; border-right: 0;
    border-radius: 8px 0 0 8px !important; color: #365677;
    font-size: 15px; padding: 8px 11px; height: 40px;
}
.rec-buscador-programacion #rec_buscar_programacion.form-control {
    flex: 1 1 auto; width: 1%; min-width: 0; height: 40px;
    margin: 0; padding: 8px 12px; border: 1px solid #CED7E2;
    border-left: 0; border-radius: 0 8px 8px 0 !important;
    background: #FFFFFF; box-shadow: none;
    font-size: 13px; line-height: 22px;
}
.rec-buscador-programacion .rec-buscador-grupo:focus-within .input-group-text {
    border-color: #328EDB;
}
.rec-buscador-programacion #rec_buscar_programacion.form-control:focus {
    border-color: #328EDB; box-shadow: none; outline: none;
}
.rec-buscador-programacion .rec-buscador-contador {
    display: block; margin-top: 6px; font-size: 12px; line-height: 1.35;
}

  #recurringBillModal .modal-dialog{max-width:1380px!important;width:calc(100% - 24px);}
  #recurringBillModal .modal-content{max-height:calc(100vh - 40px);}
  #recurringBillModal .modal-body{overflow-y:auto;padding:1rem 1.25rem;}
  #recurringBillModal .rec-panel{height:100%;padding:.25rem .75rem;}
  #recurringBillModal .rec-panel-listado{border-left:1px solid #e4e9ef;}
  #recurringBillModal .rec-listado-contenedor{max-height:510px;overflow:auto;padding:2px 5px 8px 2px;}
  #recurringBillModal .rec-dashboard{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:0 0 14px;}
  #recurringBillModal .rec-kpi{position:relative;min-height:78px;padding:11px 12px 10px 44px;border:1px solid #e1e8ef;border-radius:9px;background:#f8fafc;overflow:hidden;}
  #recurringBillModal .rec-kpi i{position:absolute;left:12px;top:13px;width:23px;height:23px;display:flex;align-items:center;justify-content:center;border-radius:7px;background:#e7f4fd;color:#248fd2;font-size:.82rem;}
  #recurringBillModal .rec-kpi small{display:block;color:#788694;font-size:.65rem;font-weight:700;line-height:1.15;text-transform:uppercase;letter-spacing:.02em;}
  #recurringBillModal .rec-kpi strong{display:block;margin-top:5px;color:#203345;font-size:1.05rem;line-height:1.15;overflow-wrap:anywhere;}
  #recurringBillModal .rec-kpi.rec-kpi-error i{background:#fdebec;color:#d6424b;}
  #recurringBillModal .rec-kpi.rec-kpi-total i{background:#e8f7ef;color:#238653;}
  #recurringBillModal .rec-kpi.rec-kpi-total strong{color:#187443;}
  #recurringBillModal .rec-kpi.rec-kpi-proxima strong{font-size:.76rem;line-height:1.3;}
  #recurringBillModal .rec-dashboard-estado{grid-column:1/-1;margin-top:-5px;color:#788694;font-size:.72rem;text-align:right;}
  #recurringBillModal .rec-filtros-estado{display:flex;align-items:center;gap:5px;margin:0 0 10px;padding:4px;border:1px solid #e0e7ee;border-radius:9px;background:#f6f8fa;overflow-x:auto;scrollbar-width:thin;}
  #recurringBillModal .rec-filtro-estado{display:inline-flex;align-items:center;justify-content:center;gap:5px;min-height:31px;padding:5px 9px;border:0;border-radius:7px;background:transparent;color:#637282;font-size:.73rem;font-weight:700;white-space:nowrap;cursor:pointer;transition:background .15s ease,color .15s ease,box-shadow .15s ease;}
  #recurringBillModal .rec-filtro-estado:hover{background:#eaf2f8;color:#267fb8;}
  #recurringBillModal .rec-filtro-estado.active{background:#3199df;color:#fff;box-shadow:0 2px 6px rgba(28,107,158,.22);}
  #recurringBillModal .rec-filtro-cantidad{display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:18px;padding:0 5px;border-radius:9px;background:rgba(255,255,255,.85);color:#496173;font-size:.65rem;}
  #recurringBillModal .rec-filtro-estado:not(.active) .rec-filtro-cantidad{background:#e5ebf0;}
  #recurringBillModal .rec-filtro-vacio{display:none;text-align:center;color:#788694;padding:26px 12px;}
  #recurringBillModal .rec-card{border:1px solid #dde5ed;border-radius:10px;background:#fff;margin-bottom:10px;box-shadow:0 2px 7px rgba(18,38,63,.06);overflow:hidden;}
  #recurringBillModal .rec-card-main{padding:12px 14px;}
  #recurringBillModal .rec-card-title{font-weight:700;color:#1f3142;font-size:.96rem;}
  #recurringBillModal .rec-card-meta{display:flex;flex-wrap:wrap;gap:6px;margin-top:7px;}
  #recurringBillModal .rec-chip{background:#f1f5f8;border:1px solid #e1e8ee;border-radius:20px;padding:3px 8px;font-size:.75rem;color:#526273;}
  #recurringBillModal .rec-card-datos{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:10px;}
  #recurringBillModal .rec-dato{background:#f8fafc;border-radius:7px;padding:7px 9px;}
  #recurringBillModal .rec-dato small{display:block;color:#788694;font-size:.68rem;text-transform:uppercase;font-weight:700;}
  #recurringBillModal .rec-dato strong{display:block;color:#273849;font-size:.82rem;margin-top:2px;overflow-wrap:anywhere;}
  #recurringBillModal .rec-card-actions{display:flex;justify-content:flex-end;gap:7px;margin-top:10px;}
  #recurringBillModal .rec-detalle{display:none;border-top:1px solid #e4eaf0;background:#f8fafc;padding:12px 14px;}
  #recurringBillModal .rec-producto{display:grid;grid-template-columns:minmax(150px,1fr) 80px 105px 105px;gap:8px;align-items:center;padding:8px 0;border-bottom:1px solid #e2e8ee;font-size:.8rem;}
  #recurringBillModal .rec-producto:last-child{border-bottom:0;}
  #recurringBillModal .rec-producto strong{color:#263849;}
  #recurringBillModal .rec-detalle-total{text-align:right;font-weight:700;color:#1d6f42;padding-top:9px;}
  #recurringBillModal .rec-frecuencias{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;}
  #recurringBillModal .rec-frecuencia{border:1px solid #dce3ea;background:#fff;border-radius:8px;padding:9px 5px;text-align:center;cursor:pointer;font-size:.82rem;font-weight:600;color:#536273;}
  #recurringBillModal .rec-frecuencia i{display:block;font-size:1rem;margin-bottom:4px;}
  #recurringBillModal .rec-frecuencia.active{background:#3199df;border-color:#3199df;color:#fff;box-shadow:0 3px 8px rgba(49,153,223,.25);}
  #recurringBillModal .rec-resumen{background:#f0f8ff;border:1px solid #b8ddf8;border-radius:9px;padding:11px 13px;color:#24445e;}
  #recurringBillModal .rec-inicio-opcion{margin:-2px 0 14px;padding:10px 12px;border:1px solid #dce7f0;border-radius:9px;background:#f8fbfd;}
  #recurringBillModal .rec-inicio-opcion .custom-control-label{font-weight:700;color:#263b4d;}
  #recurringBillModal .rec-inicio-opcion small{display:block;margin-top:4px;padding-left:2px;color:#6d7f8f;line-height:1.35;}
  #recurringBillModal .rec-proximas{margin:7px 0 0;padding-left:20px;font-size:.83rem;}
  @media (max-width:991.98px){
    #recurringBillModal .modal-dialog{max-width:760px!important;}
    #recurringBillModal .rec-panel-listado{border-left:0;border-top:1px solid #e4e9ef;margin-top:1rem;padding-top:1rem;}
    #recurringBillModal .rec-card-datos{grid-template-columns:1fr;}
    #recurringBillModal .rec-producto{grid-template-columns:1fr 1fr;}
    #recurringBillModal .rec-dashboard{grid-template-columns:repeat(2,minmax(0,1fr));}
  }
  @media (max-width:575.98px){#recurringBillModal .rec-dashboard{grid-template-columns:1fr;}}

/* IZZY | Facturas recurrentes: controles premium sin botones blancos.
   Exclusivamente presentación; conserva las clases/acciones de JS existentes. */
#recurringBillModal .modal-header{background:#163A70;color:#fff;border-bottom:0;}
#recurringBillModal .modal-header .modal-title{color:#fff;font-weight:750;}
#recurringBillModal .modal-header .close{color:#fff;opacity:.9;text-shadow:none;}
#recurringBillModal .modal-header .close:hover{opacity:1;}
#recurringBillModal .modal-content,#modalOmisionesRecurrentes .modal-content{border:0;border-radius:13px;overflow:hidden;box-shadow:0 16px 45px rgba(15,40,70,.2);}
#recurringBillModal .modal-footer,#modalOmisionesRecurrentes .modal-footer{background:#f5f8fc;border-top:1px solid #dce5ef;}
#recurringBillModal .btn,#modalOmisionesRecurrentes .btn{font-weight:650;}
#recurringBillModal .btn-primary,#modalOmisionesRecurrentes .btn-primary{background:#163A70;border-color:#163A70;color:#fff;}
#recurringBillModal .btn-primary:hover,#modalOmisionesRecurrentes .btn-primary:hover{background:#23558f;border-color:#23558f;color:#fff;}
#recurringBillModal .btn-secondary,#modalOmisionesRecurrentes .btn-secondary{background:#526781;border-color:#526781;color:#fff;}
#recurringBillModal .btn-secondary:hover,#modalOmisionesRecurrentes .btn-secondary:hover{background:#40536a;border-color:#40536a;color:#fff;}
#recurringBillModal .btn-danger,#modalOmisionesRecurrentes .btn-danger{background:#bf3948;border-color:#bf3948;color:#fff;}
#recurringBillModal .btn-danger:hover,#modalOmisionesRecurrentes .btn-danger:hover{background:#a52c3a;border-color:#a52c3a;color:#fff;}
/* Los JS actuales alternan clases outline: mantenerlas y darles un fondo sólido. */
#recurringBillModal .btn-outline-primary{background:#dae7f8;border:1px solid #9bb8db;color:#163A70;}
#recurringBillModal .btn-outline-primary:hover{background:#c5d9f1;color:#163A70;}
#recurringBillModal .btn-outline-danger,#modalOmisionesRecurrentes .btn-outline-danger{background:#f9dfe3;border:1px solid #e3a6af;color:#982938;}
#recurringBillModal .btn-outline-danger:hover,#modalOmisionesRecurrentes .btn-outline-danger:hover{background:#edc4cc;color:#82212e;}
#recurringBillModal #recargarRecurrentes{min-width:35px;}
#recurringBillModal .rec-frecuencia{background:#eaf0f7;border:1px solid #bdccde;color:#264664;transition:background .15s,border-color .15s,transform .15s;}
#recurringBillModal .rec-frecuencia:hover{background:#d8e6f6;border-color:#6e96c3;color:#163A70;}
#recurringBillModal .rec-frecuencia.active{background:#163A70;border-color:#163A70;color:#fff;box-shadow:0 3px 10px rgba(22,58,112,.19);}
#recurringBillModal .rec-filtro-estado{background:#e7eef6;color:#284768;border:1px solid transparent;}
#recurringBillModal .rec-filtro-estado:hover{background:#cddff1;color:#163A70;}
#recurringBillModal .rec-filtro-estado.active{background:#163A70;color:#fff;box-shadow:0 2px 7px rgba(22,58,112,.2);}
#recurringBillModal .rec-filtro-estado.active .rec-filtro-cantidad{background:#fff;color:#163A70;}
#recurringBillModal .rec-card-actions{flex-wrap:wrap;}
#modalOmisionesRecurrentes #omision_listado>div{gap:10px;background:#f8fafc;border-color:#dce5ef!important;min-width:0;}
#modalOmisionesRecurrentes #omision_listado>div>span{min-width:0;overflow-wrap:anywhere;}
#modalOmisionesRecurrentes #omision_fecha{min-width:0;flex:1 1 auto;}
#modalOmisionesRecurrentes #omision_agregar{flex:0 0 auto;}
@media(max-width:575.98px){
 #recurringBillModal .modal-dialog{width:calc(100% - 12px);margin:6px auto;}
 #recurringBillModal .modal-content{max-height:calc(100dvh - 12px);}
 #recurringBillModal .modal-body{padding:12px;}
 #recurringBillModal .rec-frecuencias{grid-template-columns:repeat(2,minmax(0,1fr));}
 #recurringBillModal .rec-card-actions .btn{flex:1 1 auto;white-space:normal;}
 #recurringBillModal .rec-filtros-estado{flex-wrap:wrap;overflow-x:visible;}
 #modalOmisionesRecurrentes .modal-dialog{margin:8px;}
 #modalOmisionesRecurrentes .modal-body{padding:13px;}
 #modalOmisionesRecurrentes #omision_siguiente{white-space:normal;text-align:center;}
}
</style>
<div class="modal fade" id="recurringBillModal" tabindex="-1" role="dialog" aria-labelledby="recurringBillModalLabel" aria-hidden="true" data-backdrop="static" data-keyboard="true">
  <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
    <div class="modal-content">
      <div class="modal-header py-2">
        <h6 class="modal-title" id="recurringBillModalLabel">Programar Factura Recurrente</h6>
        <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>

      <div class="modal-body">
        <div class="row">
        <div class="col-lg-5 rec-panel rec-panel-configuracion">
        <!-- Tipo de documento -->
        <div class="form-group">
          <label class="small mb-1 d-block">Tipo de documento</label>
          <div class="btn-group btn-group-sm" role="group" aria-label="Tipo de documento">
            <button type="button" class="btn btn-primary" id="btn-rec-tipo-normal" data-tipo="0"><i class="fas fa-file-invoice mr-1"></i> Normal</button>
            <button type="button" class="btn btn-secondary" id="btn-rec-tipo-proforma" data-tipo="1"><i class="fas fa-file-alt mr-1"></i> Proforma</button>
          </div>
          <input type="hidden" id="rec_tipo_documento" value="0">
        </div>

        <!-- Las facturas recurrentes siempre se generan al crédito. -->
        <div class="alert alert-light border py-2">
          <i class="fas fa-credit-card mr-1 text-primary"></i>
          <strong>Condición de pago:</strong> Crédito
        </div>
        <input type="hidden" id="rec_tipo_factura" value="2">

        <!-- Primera ejecución -->
        <div class="form-group">
          <label class="small mb-1 font-weight-bold">Primera generación</label>
          <div class="form-row">
            <div class="col-7"><input type="date" class="form-control" id="rec_fecha_inicio" required></div>
            <div class="col-5"><input type="time" class="form-control" id="rec_hora_inicio" required></div>
          </div>
          <input type="hidden" id="rec_start_at">
          <small class="text-muted">Selecciona la fecha y hora en que comenzará.</small>
        </div>

        <div class="rec-inicio-opcion">
          <div class="custom-control custom-switch">
            <input type="checkbox" class="custom-control-input" id="rec_omitir_primera" checked>
            <label class="custom-control-label" for="rec_omitir_primera">Ejecutar desde la próxima fecha</label>
          </div>
          <small id="rec_omitir_primera_ayuda">Activado: la factura actual no se genera por la recurrencia; la primera ejecución automática será en el siguiente período. Puedes emitir la factura actual normalmente si lo deseas.</small>
        </div>

        <div class="custom-control custom-switch mb-3">
          <input type="checkbox" class="custom-control-input" id="rec_enviar_correo" checked>
          <label class="custom-control-label" for="rec_enviar_correo">
            Enviar correo al cliente cuando se genere
          </label>
        </div>

        <!-- Periodicidad -->
        <div class="form-group">
          <label class="small mb-1 font-weight-bold">Se repetirá</label>
          <div class="rec-frecuencias" role="group" aria-label="Frecuencia de la factura">
            <button type="button" class="rec-frecuencia" data-frecuencia="once"><i class="fas fa-calendar-check"></i>Una vez</button>
            <button type="button" class="rec-frecuencia" data-frecuencia="daily"><i class="fas fa-calendar-day"></i>Diaria</button>
            <button type="button" class="rec-frecuencia" data-frecuencia="weekly"><i class="fas fa-calendar-week"></i>Semanal</button>
            <button type="button" class="rec-frecuencia active" data-frecuencia="monthly"><i class="fas fa-calendar-alt"></i>Mensual</button>
          </div>
          <input type="hidden" id="rec_periodicidad" value="monthly">
        </div>

        <!-- Vigencia (opcional) -->
        <div class="form-group mb-2">
          <div class="custom-control custom-switch mb-2">
            <input type="checkbox" class="custom-control-input" id="rec_sin_fin" checked>
            <label class="custom-control-label" for="rec_sin_fin">Repetir sin fecha final</label>
          </div>
          <div id="rec_fin_contenedor" style="display:none;">
            <label class="small mb-1">Finalizar después de esta fecha</label>
            <input type="date" class="form-control" id="rec_until">
          </div>
        </div>

        <div class="rec-resumen" id="rec_info">
          <div class="d-flex align-items-start">
            <i class="fas fa-info-circle mr-2 mt-1"></i>
            <div>
              <strong id="rec_resumen_texto">Configura la fecha y la frecuencia.</strong>
              <div class="small mt-1">Próximas generaciones:</div>
              <ul class="rec-proximas" id="rec_proximas_fechas"></ul>
            </div>
          </div>
        </div>

        <!-- Spinner -->
        <div id="rec_spinner" class="text-center" style="display:none;">
          <i class="fas fa-spinner fa-spin fa-2x"></i>
          <div>Guardando recurrencia...</div>
        </div>

        </div>
        <div class="col-lg-7 rec-panel rec-panel-listado">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <strong><i class="fas fa-history mr-1"></i> Programaciones existentes</strong>
          <button type="button" class="btn btn-secondary btn-sm" id="recargarRecurrentes" title="Actualizar">
            <i class="fas fa-sync-alt"></i>
          </button>
        </div>
        <div class="rec-dashboard" id="resumenFacturasRecurrentes" aria-live="polite">
          <div class="rec-kpi"><i class="fas fa-sync-alt"></i><small>Recurrencias activas</small><strong id="rec_kpi_activas">—</strong></div>
          <div class="rec-kpi"><i class="fas fa-file-invoice"></i><small>Facturas generadas</small><strong id="rec_kpi_generadas">—</strong></div>
          <div class="rec-kpi"><i class="fas fa-envelope"></i><small>Correos enviados</small><strong id="rec_kpi_correos">—</strong></div>
          <div class="rec-kpi rec-kpi-error"><i class="fas fa-exclamation-triangle"></i><small>Ejecuciones con error</small><strong id="rec_kpi_errores">—</strong></div>
          <div class="rec-kpi rec-kpi-total"><i class="fas fa-coins"></i><small>Total facturado</small><strong id="rec_kpi_total">—</strong></div>
          <div class="rec-kpi rec-kpi-proxima"><i class="fas fa-calendar-alt"></i><small>Próxima generación</small><strong id="rec_kpi_proxima">—</strong></div>
          <div class="rec-dashboard-estado" id="rec_kpi_actualizado"></div>
        </div>
        <div class="rec-filtros-estado" id="filtrosFacturasRecurrentes" role="group" aria-label="Filtrar programaciones por estado">
          <button type="button" class="rec-filtro-estado active" data-estado="1"><i class="far fa-clock"></i>Pendientes <span class="rec-filtro-cantidad" id="rec_cantidad_pendientes">0</span></button>
          <button type="button" class="rec-filtro-estado" data-estado="3"><i class="fas fa-check-circle"></i>Finalizadas <span class="rec-filtro-cantidad" id="rec_cantidad_finalizadas">0</span></button>
          <button type="button" class="rec-filtro-estado" data-estado="2"><i class="fas fa-ban"></i>Canceladas <span class="rec-filtro-cantidad" id="rec_cantidad_canceladas">0</span></button>
          <button type="button" class="rec-filtro-estado" data-estado="todas"><i class="fas fa-layer-group"></i>Todas <span class="rec-filtro-cantidad" id="rec_cantidad_todas">0</span></button>
        </div>
        <div class="rec-buscador-programacion mb-2">
          <label for="rec_buscar_programacion" class="rec-buscador-label">Buscar programación</label>
          <div class="input-group rec-buscador-grupo">
            <div class="input-group-prepend"><span class="input-group-text" aria-hidden="true"><i class="fas fa-search"></i></span></div>
            <input type="search" id="rec_buscar_programacion" class="form-control" placeholder="Cliente, producto, número o fecha..." autocomplete="off" aria-label="Buscar programación recurrente">
          </div>
          <small class="text-muted rec-buscador-contador" id="rec_buscar_resultados" aria-live="polite"></small>
        </div>
        <div class="rec-listado-contenedor" id="listaFacturasRecurrentes">
          <div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin mr-1"></i>Cargando...</div>
        </div>
        </div>
        </div>
      </div>

      <div class="modal-footer py-2">
        <button type="button" class="btn btn-danger btn-sm" data-dismiss="modal">
          <i class="fas fa-times-circle mr-1"></i> Cancelar
        </button>
        <button type="button" class="btn btn-primary btn-sm" id="confirmRecurring">
          <i class="fas fa-calendar-check mr-1"></i> Guardar recurrencia
        </button>
      </div>
    </div>
  </div>
</div>
<!-- Administrar omisiones para un ciclo completo: mensual por mes, o por día -->
<div class="modal fade" id="modalOmisionesRecurrentes" tabindex="-1" role="dialog" aria-labelledby="tituloOmisionesRecurrentes" aria-hidden="true" data-backdrop="static" data-keyboard="false">
  <div class="modal-dialog modal-md modal-dialog-centered" role="document">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title" id="tituloOmisionesRecurrentes"><i class="fas fa-calendar-times mr-2"></i>Excluir períodos de facturación</h5>
        <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">
        <input type="hidden" id="omision_rec_id">
        <input type="hidden" id="omision_periodicidad">
        <div class="mb-3 p-3" style="background:#f3f7fd;border:1px solid #dbe7f5;border-radius:10px;">
          <strong class="d-block mb-1" style="color:#163A70;"><i class="far fa-calendar-check mr-1"></i> Próxima ejecución</strong>
          <div id="omision_proxima_info" class="small mb-2" style="color:#4b6078;">Seleccione una programación.</div>
          <button type="button" class="btn btn-primary btn-sm" id="omision_siguiente"><i class="fas fa-forward mr-1"></i>Omitir la próxima factura</button>
        </div>
        <p class="text-muted small mb-2">Puede <strong>omitir la siguiente factura</strong> o elegir <strong>otro mes o día futuro</strong> según la recurrencia. La programación seguirá activa y no perderá los demás ciclos.</p>
        <label id="omision_fecha_label" for="omision_fecha" class="font-weight-bold">Fecha que no se facturará</label>
        <div class="d-flex align-items-center" style="gap:10px;">
          <input type="date" id="omision_fecha" class="form-control" aria-describedby="omision_ayuda">
          <button type="button" class="btn btn-primary" id="omision_agregar"><i class="fas fa-plus mr-1"></i>Excluir</button>
        </div>
        <small class="text-muted d-block mt-2" id="omision_ayuda">Seleccione un período futuro de la programación.</small>
        <hr>
        <strong class="d-block mb-2"><i class="fas fa-history mr-1"></i>Períodos excluidos (puede restaurarlos antes de ejecutarlos)</strong>
        <div id="omision_listado" aria-live="polite" class="d-flex flex-column" style="gap:8px;"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-check mr-1"></i>Cerrar</button>
      </div>
    </div>
  </div>
</div>
<!-- =========================================================
     FIN MODAL FACTURAS RECURRENTES
========================================================= -->

<!-- MODAL PUBLICO / REUTILIZABLE PARA PREVISUALIZAR PDF -->
<div class="modal fade"
     id="modal_pdf_publico"
     tabindex="-1"
     role="dialog"
     aria-hidden="true"
     data-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered"
         role="document"
         style="max-width: 96vw;">
        <div class="modal-content pdf-public-modal-content">

            <div class="modal-header pdf-public-modal-header">
                <h4 class="modal-title d-flex align-items-center">
                    <i class="fas fa-file-pdf mr-2"></i>
                    <span id="titulo_pdf_publico">Vista previa del PDF</span>
                </h4>

                <button type="button"
                        class="close"
                        data-dismiss="modal"
                        aria-label="Cerrar"
                        title="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body pdf-public-modal-body">
                <iframe id="visor_pdf_publico"
                        title="Vista previa PDF"></iframe>
            </div>

            <div class="modal-footer pdf-public-modal-footer">
                <div class="pdf-public-footer-info">
                    <span class="pdf-public-footer-info-icon">
                        <i class="fas fa-info-circle"></i>
                    </span>
                    <span>
                        Revise el documento antes de descargarlo.
                    </span>
                </div>

                <div class="pdf-public-footer-actions">
                    <button type="button"
                            class="btn btn-danger"
                            data-dismiss="modal">
                        <i class="fas fa-times mr-1"></i>
                        Cerrar
                    </button>

                    <a href="#"
                       class="btn pdf-public-download-btn"
                       id="btn_descargar_pdf_publico"
                       download="reporte.pdf">
                        <i class="fas fa-download mr-1"></i>
                        Descargar PDF
                    </a>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- MODAL PUBLICO / REUTILIZABLE PARA PREVISUALIZAR EXCEL -->
<div class="modal fade" id="modal_excel_publico" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h4 class="modal-title d-flex align-items-center">
                    <i class="fas fa-file-excel mr-2"></i>
                    <span id="titulo_excel_publico">Vista previa del Excel</span>
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div id="visor_excel_publico" class="table-responsive"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Cerrar
                </button>
                <a href="#" class="btn btn-success" id="btn_descargar_excel_publico" download="reporte.xlsx">
                    <i class="fas fa-download mr-1"></i> Descargar Excel
                </a>
            </div>
        </div>
    </div>
</div>

<!-- INICIO MODAL SECUENCIA DE FACTURACION -->
<div class="modal fade" id="modal_registrar_secuencias" tabindex="-1" role="dialog" aria-labelledby="modalSecuenciaTitulo" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content secuencia-modal-content">
            <div class="modal-header secuencia-modal-header">
                <h4 class="modal-title" id="modalSecuenciaTitulo">
                    <i class="fas fa-file-invoice mr-2"></i>Secuencia de Facturación
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <form class="FormularioAjax" id="formSecuencia" method="POST" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="secuencia_facturacion_id" name="secuencia_facturacion_id">

                    <!-- Información General -->
                    <section class="secuencia-form-section mb-4">
                        <div class="secuencia-section-header">
                            <h5><i class="fas fa-info-circle mr-2"></i>Información General</h5>
                        </div>
                        <div class="secuencia-section-body">
                            <div class="form-row">
                                <div class="col-12 col-md-6 col-xl-3 mb-3">
                                    <label for="empresa_secuencia"><i class="fas fa-building mr-1"></i>Empresa <span class="priority">*</span></label>
                                    <select id="empresa_secuencia" name="empresa_secuencia" class="izzy-select2" data-width="100%" title="Seleccione una empresa" required data-placeholder="Seleccione una empresa">
                                        <option value="">Seleccione</option>
                                    </select>
                                    <small class="form-text text-muted">Empresa asociada a esta secuencia</small>
                                </div>

                                <div class="col-12 col-md-6 col-xl-4 mb-3">
                                    <label for="documento_secuencia"><i class="fas fa-file-alt mr-1"></i>Documento <span class="priority">*</span></label>

                                    <div class="secuencia-documento-control" style="display:flex;align-items:stretch;gap:10px;flex-wrap:nowrap;width:100%;">
                                        <div class="secuencia-documento-select" style="flex:1 1 auto;min-width:0;">
                                            <select id="documento_secuencia" name="documento_secuencia" class="izzy-select2" data-width="100%" title="Seleccione un documento" required data-placeholder="Seleccione un documento">
                                                <option value="">Seleccione</option>
                                            </select>
                                        </div>

                                        <button type="button"
                                                class="btn btn-primary secuencia-btn-administrar-documentos"
                                                style="display:inline-flex;align-items:center;justify-content:center;gap:6px;flex:0 0 auto;min-width:132px;min-height:38px;padding:8px 14px;font-size:13px;font-weight:700;white-space:nowrap;align-self:flex-start;"
                                                id="btn_administrar_documentos_desde_modal"
                                                title="Administrar documentos"
                                                aria-label="Administrar documentos">
                                            <i class="fas fa-cog mr-1" aria-hidden="true"></i>
                                            <span>Administrar</span>
                                        </button>
                                    </div>

                                    <small class="form-text text-muted">Solo se muestran documentos activos</small>
                                </div>

                                <div class="col-12 col-xl-5 mb-3">
                                    <label for="cai_secuencia"><i class="fas fa-id-card mr-1"></i>CAI</label>
                                    <input type="text" name="cai_secuencia" id="cai_secuencia" class="form-control" placeholder="CAI" maxlength="37">
                                    <small class="form-text text-muted">Código de Autorización de Impresión (máximo 37 caracteres)</small>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Configuración de Secuencia -->
                    <section class="secuencia-form-section mb-4">
                        <div class="secuencia-section-header">
                            <h5><i class="fas fa-sliders-h mr-2"></i>Configuración de Secuencia</h5>
                        </div>
                        <div class="secuencia-section-body">
                            <div class="form-row">
                                <div class="col-12 col-sm-6 col-xl-3 mb-3">
                                    <label for="prefijo_secuencia"><i class="fas fa-font mr-1"></i>Prefijo</label>
                                    <input type="text" name="prefijo_secuencia" id="prefijo_secuencia" class="form-control" placeholder="Prefijo" maxlength="15">
                                    <small class="form-text text-muted">Texto inicial del número de documento</small>
                                </div>

                                <div class="col-12 col-sm-6 col-xl-3 mb-3">
                                    <label for="relleno_secuencia"><i class="fas fa-text-width mr-1"></i>Relleno <span class="priority">*</span></label>
                                    <input type="number" min="1" max="20" name="relleno_secuencia" id="relleno_secuencia" class="form-control" placeholder="Relleno" required>
                                    <small class="form-text text-muted">Cantidad de dígitos para el número</small>
                                </div>

                                <div class="col-12 col-sm-6 col-xl-3 mb-3">
                                    <label for="incremento_secuencia"><i class="fas fa-plus mr-1"></i>Incremento <span class="priority">*</span></label>
                                    <input type="number" min="1" name="incremento_secuencia" id="incremento_secuencia" class="form-control" placeholder="Incremento" required>
                                    <small class="form-text text-muted">Valor de incremento por documento</small>
                                </div>

                                <div class="col-12 col-sm-6 col-xl-3 mb-3">
                                    <label for="siguiente_secuencia"><i class="fas fa-arrow-right mr-1"></i>Siguiente <span class="priority">*</span></label>
                                    <input type="number" min="0" name="siguiente_secuencia" id="siguiente_secuencia" class="form-control" placeholder="Siguiente" required>
                                    <small class="form-text text-muted">Próximo número a utilizar</small>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="col-12 col-sm-6 col-xl-3 mb-3">
                                    <label for="rango_inicial_secuencia"><i class="fas fa-list-ol mr-1"></i>Rango Inicial <span class="priority">*</span></label>
                                    <input type="text" inputmode="numeric" name="rango_inicial_secuencia" id="rango_inicial_secuencia" class="form-control" placeholder="Rango Inicial" maxlength="11" required>
                                    <small class="form-text text-muted">Primer número autorizado</small>
                                </div>

                                <div class="col-12 col-sm-6 col-xl-3 mb-3">
                                    <label for="rango_final_secuencia"><i class="fas fa-list-ol mr-1"></i>Rango Final <span class="priority">*</span></label>
                                    <input type="text" inputmode="numeric" name="rango_final_secuencia" id="rango_final_secuencia" class="form-control" placeholder="Rango Final" maxlength="11" required>
                                    <small class="form-text text-muted">Último número autorizado</small>
                                </div>

                                <div class="col-12 col-sm-6 col-xl-3 mb-3">
                                    <label for="fecha_activacion_secuencia"><i class="fas fa-calendar-alt mr-1"></i>Fecha Activación <span class="priority">*</span></label>
                                    <input type="date" id="fecha_activacion_secuencia" name="fecha_activacion_secuencia" value="<?php echo date('Y-m-d');?>" class="form-control" required>
                                    <small class="form-text text-muted">Fecha de inicio de uso</small>
                                </div>

                                <div class="col-12 col-sm-6 col-xl-3 mb-3">
                                    <label for="fecha_limite_secuencia"><i class="fas fa-calendar-times mr-1"></i>Fecha Límite <span class="priority">*</span></label>
                                    <input type="date" id="fecha_limite_secuencia" name="fecha_limite_secuencia" value="<?php echo date('Y-m-d');?>" class="form-control" required>
                                    <small class="form-text text-muted">Fecha máxima de uso</small>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Estado -->
                    <section class="secuencia-form-section mb-2" id="estado_secuencia_container">
                        <div class="secuencia-section-header">
                            <h5><i class="fas fa-power-off mr-2"></i>Estado de la Secuencia</h5>
                        </div>
                        <div class="secuencia-section-body">
                            <div class="secuencia-switch-row">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="estado_secuencia" name="estado_secuencia" checked>
                                    <label class="custom-control-label" for="estado_secuencia">
                                        <i class="fas fa-check-circle mr-1"></i>
                                        <span id="label_estado_secuencia">Activo</span>
                                    </label>
                                </div>
                                <small class="form-text text-muted">Active o desactive esta secuencia en el sistema</small>
                            </div>
                        </div>
                    </section>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>

            <div class="modal-footer secuencia-modal-footer">
                <button class="btn btn-danger" type="button" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" style="display:none;" id="reg_secuencia" form="formSecuencia">
                    <i class="far fa-save mr-1"></i> Registrar
                </button>
                <button class="btn btn-success" type="submit" style="display:none;" id="edi_secuencia" form="formSecuencia">
                    <i class="fas fa-edit mr-1"></i> Confirmar
                </button>
            </div>
        </div>
    </div>
</div>
<!-- FIN MODAL SECUENCIA DE FACTURACION -->

<!-- INICIO MODAL CATALOGO DE DOCUMENTOS -->
<div class="modal fade" id="modal_documentos_secuencia" tabindex="-1" role="dialog" aria-labelledby="modalDocumentosSecuenciaTitulo" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content secuencia-modal-content">
            <div class="modal-header secuencia-modal-header">
                <h4 class="modal-title" id="modalDocumentosSecuenciaTitulo">
                    <i class="fas fa-folder-open mr-2"></i>Documentos de Facturación
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <div class="documentos-layout">
                    <section class="secuencia-form-section documentos-form-panel">
                        <div class="secuencia-section-header">
                            <h5><i class="fas fa-plus-circle mr-2"></i><span id="documento_form_titulo">Nuevo Documento</span></h5>
                        </div>
                        <div class="secuencia-section-body">
                            <form id="formDocumentoSecuencia" autocomplete="off">
                                <input type="hidden" id="documento_id_secuencia" name="documento_id" value="0">

                                <div class="form-group">
                                    <label for="documento_nombre_secuencia">
                                        <i class="fas fa-file-alt mr-1"></i>Nombre del documento <span class="priority">*</span>
                                    </label>
                                    <input type="text" class="form-control" id="documento_nombre_secuencia" name="nombre" maxlength="30" placeholder="Ej. Nota de Crédito" required>
                                    <small class="form-text text-muted">El nombre debe ser único y tendrá un máximo de 30 caracteres.</small>
                                </div>

                                <div class="documentos-form-actions">
                                    <button type="button" class="btn btn-secondary d-none" id="btn_cancelar_edicion_documento">
                                        <i class="fas fa-undo mr-1"></i> Cancelar edición
                                    </button>
                                    <button type="submit" class="btn btn-success" id="btn_guardar_documento_secuencia">
                                        <i class="fas fa-save mr-1"></i> Guardar documento
                                    </button>
                                </div>
                            </form>
                        </div>
                    </section>

                    <section class="secuencia-form-section documentos-list-panel">
                        <div class="secuencia-section-header documentos-header-flex">
                            <div>
                                <h5><i class="fas fa-copy mr-2"></i>Documentos Disponibles</h5>
                                <small>Los documentos activos estarán disponibles al crear una secuencia.</small>
                            </div>
                            <button type="button" class="btn btn-secondary btn-sm" id="btn_refrescar_documentos_secuencia">
                                <i class="fas fa-sync-alt mr-1"></i> Actualizar
                            </button>
                        </div>
                        <div class="secuencia-section-body">
                            <div id="documentos_secuencia_loading" class="secuencia-state-box d-none">
                                <i class="fas fa-spinner fa-spin"></i><span>Cargando documentos...</span>
                            </div>
                            <div id="documentos_secuencia_empty" class="secuencia-state-box d-none">
                                <i class="fas fa-folder-open"></i>
                                <div><strong>No hay documentos registrados</strong><small>Registra el primer documento para comenzar.</small></div>
                            </div>
                            <div id="documentos_secuencia_listado" class="documentos-secuencia-listado"></div>
                        </div>
                    </section>
                </div>
            </div>

            <div class="modal-footer secuencia-modal-footer">
                <button class="btn btn-primary" type="button" data-dismiss="modal">
                    <i class="fas fa-check mr-1"></i> Finalizar
                </button>
            </div>
        </div>
    </div>
</div>
<!-- FIN MODAL CATALOGO DE DOCUMENTOS -->

<!-- =========================================================
     INICIO MODAL TIPO USERS
========================================================= -->
<!--INICIO MODAL TIPO USUARIO-->
<div class="modal fade" id="modal_registrar_tipoUsuario">
    <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-user-tag mr-2"></i>Tipo de Usuario</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formTipoUsuario" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
					<input type="hidden" id="tipo_user_id" name="tipo_user_id" class="form-control">
					
                    <!-- Sección de Información Básica -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-info-circle mr-2"></i>Información Básica</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="tipo_usuario_nombre"><i class="fas fa-id-card-alt mr-1"></i>Nombre <span class="priority">*</span></label>
                                    <input type="text" name="tipo_usuario_nombre" id="tipo_usuario_nombre" class="form-control" placeholder="Nombre" maxlength="20" oninput="if(this.value.length > this.maxLength) this.value = this.value.slice(0, this.maxLength);" required>
                                    <small class="form-text text-muted">Nombre del tipo de usuario (máx. 20 caracteres)</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Estado -->
                    <div class="card border-primary mb-4" id="estado_tipo_usuario">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-power-off mr-2"></i><span class="question mb-2" id="label_tipo_usuario_activo"></span></h5>
                        </div>
                        <div class="card-body">
                            <div class="custom-control custom-switch">
                                <input type="checkbox" class="custom-control-input" id="tipo_usuario_activo" name="tipo_usuario_activo" value="1" checked>
                                <label class="custom-control-label" for="tipo_usuario_activo"><i class="fas fa-check-circle mr-1"></i><span class="question mb-2" id="label_tipo_usuario_activo"></span></label>
                            </div>
                            <small class="form-text text-muted">Activar/Desactivar este tipo de usuario</small>
                        </div>
                    </div>
                    
                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="reg_tipo_usuario" form="formTipoUsuario">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="edi_tipo_usuario" form="formTipoUsuario">
                    <i class="fas fa-edit fa-lg mr-1"></i> Editar
                </button>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL TIPO USAURIO-->

<!--INICIO MODAL PARA EL INGRESO DE PERMISOS-->
<div class="modal fade tipo-user-permissions-modal" id="modal_permisos" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header tipo-user-permissions-header">
                <div class="tipo-user-permissions-heading">
                    <span class="tipo-user-permissions-heading-icon" aria-hidden="true">
                        <i class="fas fa-user-shield"></i>
                    </span>
                    <div>
                        <h4 class="modal-title">Permisos de Usuario</h4>
                        <p>Defina de forma clara qué acciones puede realizar este tipo de usuario.</p>
                    </div>
                </div>
                <button type="button" class="close tipo-user-permissions-close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <form class="form-horizontal FormularioAjax" id="formPermisos" action="" method="POST" data-form="" enctype="multipart/form-data">
                    <input type="hidden" required readonly id="permisos_tipo_user_id" name="permisos_tipo_user_id">
                    <input type="hidden" required readonly id="permisos_nombre" name="permisos_nombre">

                    <div class="tipo-user-permissions-intro">
                        <span class="tipo-user-permissions-intro-icon" aria-hidden="true">
                            <i class="fas fa-info-circle"></i>
                        </span>
                        <div>
                            <strong>Configuración de acceso</strong>
                            <span>Active únicamente los permisos que correspondan. Los cambios se guardarán al presionar Registrar.</span>
                        </div>
                    </div>

                    <!-- Sección de Permisos Básicos -->
                    <section class="tipo-user-permission-section" aria-labelledby="tipoUserPermisosBasicosTitulo">
                        <div class="tipo-user-permission-section-header">
                            <div class="tipo-user-permission-section-title">
                                <span class="tipo-user-permission-section-icon tipo-user-permission-section-icon-blue" aria-hidden="true">
                                    <i class="fas fa-user-shield"></i>
                                </span>
                                <div>
                                    <h5 id="tipoUserPermisosBasicosTitulo">Permisos Básicos</h5>
                                    <p>Acciones esenciales para consultar y administrar registros.</p>
                                </div>
                            </div>
                            <span class="tipo-user-permission-count">4 permisos</span>
                        </div>

                        <div class="tipo-user-permission-grid">
                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-save"></i></span>
                                    <div>
                                        <strong>Guardar</strong>
                                        <small>Permite guardar registros.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_guardar" name="opcion_guardar" value="1">
                                    <label class="custom-control-label" for="opcion_guardar"><span class="sr-only">Activar permiso Guardar</span></label>
                                </div>
                            </div>

                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-edit"></i></span>
                                    <div>
                                        <strong>Modificar</strong>
                                        <small>Permite editar registros.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_editar" name="opcion_editar" value="1">
                                    <label class="custom-control-label" for="opcion_editar"><span class="sr-only">Activar permiso Modificar</span></label>
                                </div>
                            </div>

                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-trash-alt"></i></span>
                                    <div>
                                        <strong>Eliminar</strong>
                                        <small>Permite eliminar registros.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_eliminar" name="opcion_eliminar" value="1">
                                    <label class="custom-control-label" for="opcion_eliminar"><span class="sr-only">Activar permiso Eliminar</span></label>
                                </div>
                            </div>

                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-search"></i></span>
                                    <div>
                                        <strong>Consultar</strong>
                                        <small>Permite consultar registros.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_consultar" name="opcion_consultar" value="1">
                                    <label class="custom-control-label" for="opcion_consultar"><span class="sr-only">Activar permiso Consultar</span></label>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Sección de Permisos Avanzados -->
                    <section class="tipo-user-permission-section" aria-labelledby="tipoUserPermisosAvanzadosTitulo">
                        <div class="tipo-user-permission-section-header">
                            <div class="tipo-user-permission-section-title">
                                <span class="tipo-user-permission-section-icon tipo-user-permission-section-icon-teal" aria-hidden="true">
                                    <i class="fas fa-user-cog"></i>
                                </span>
                                <div>
                                    <h5 id="tipoUserPermisosAvanzadosTitulo">Permisos Avanzados</h5>
                                    <p>Funciones operativas para impresión, creación, reportes y actualización.</p>
                                </div>
                            </div>
                            <span class="tipo-user-permission-count">4 permisos</span>
                        </div>

                        <div class="tipo-user-permission-grid">
                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-print"></i></span>
                                    <div>
                                        <strong>Imprimir</strong>
                                        <small>Permite imprimir documentos.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_imprimir" name="opcion_imprimir" value="1">
                                    <label class="custom-control-label" for="opcion_imprimir"><span class="sr-only">Activar permiso Imprimir</span></label>
                                </div>
                            </div>

                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-plus-circle"></i></span>
                                    <div>
                                        <strong>Crear</strong>
                                        <small>Permite crear nuevos registros.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_crear" name="opcion_crear" value="1">
                                    <label class="custom-control-label" for="opcion_crear"><span class="sr-only">Activar permiso Crear</span></label>
                                </div>
                            </div>

                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-chart-bar"></i></span>
                                    <div>
                                        <strong>Reportes</strong>
                                        <small>Permite generar reportes.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_reportes" name="opcion_reportes" value="1">
                                    <label class="custom-control-label" for="opcion_reportes"><span class="sr-only">Activar permiso Reportes</span></label>
                                </div>
                            </div>

                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-sync-alt"></i></span>
                                    <div>
                                        <strong>Actualizar</strong>
                                        <small>Permite actualizar registros.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_actualizar" name="opcion_actualizar" value="1">
                                    <label class="custom-control-label" for="opcion_actualizar"><span class="sr-only">Activar permiso Actualizar</span></label>
                                </div>
                            </div>
                        </div>
                    </section>

                    <!-- Sección de Permisos Especiales -->
                    <section class="tipo-user-permission-section tipo-user-permission-section-special" aria-labelledby="tipoUserPermisosEspecialesTitulo">
                        <div class="tipo-user-permission-section-header">
                            <div class="tipo-user-permission-section-title">
                                <span class="tipo-user-permission-section-icon tipo-user-permission-section-icon-purple" aria-hidden="true">
                                    <i class="fas fa-user-lock"></i>
                                </span>
                                <div>
                                    <h5 id="tipoUserPermisosEspecialesTitulo">Permisos Especiales</h5>
                                    <p>Acciones sensibles o específicas que requieren mayor control.</p>
                                </div>
                            </div>
                            <span class="tipo-user-permission-count">6 permisos</span>
                        </div>

                        <div class="tipo-user-permission-grid">
                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-eye"></i></span>
                                    <div>
                                        <strong>Seleccionar</strong>
                                        <small>Permite seleccionar registros.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_view" name="opcion_view" value="1">
                                    <label class="custom-control-label" for="opcion_view"><span class="sr-only">Activar permiso Seleccionar</span></label>
                                </div>
                            </div>

                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-money-bill-wave"></i></span>
                                    <div>
                                        <strong>Cobrar</strong>
                                        <small>Permite realizar cobros y pagos.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_pay" name="opcion_pay" value="1">
                                    <label class="custom-control-label" for="opcion_pay"><span class="sr-only">Activar permiso Cobrar</span></label>
                                </div>
                            </div>

                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-key"></i></span>
                                    <div>
                                        <strong>Cambiar Contraseña</strong>
                                        <small>Permite cambiar la contraseña.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_cambiar" name="opcion_cambiar" value="1">
                                    <label class="custom-control-label" for="opcion_cambiar"><span class="sr-only">Activar permiso Cambiar Contraseña</span></label>
                                </div>
                            </div>

                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-ban"></i></span>
                                    <div>
                                        <strong>Cancelar</strong>
                                        <small>Permite cancelar transacciones.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_cancelar" name="opcion_cancelar" value="1">
                                    <label class="custom-control-label" for="opcion_cancelar"><span class="sr-only">Activar permiso Cancelar</span></label>
                                </div>
                            </div>

                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-desktop"></i></span>
                                    <div>
                                        <strong>Sistema</strong>
                                        <small>Permite ver sistemas del cliente.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_sistema" name="opcion_sistema" value="1">
                                    <label class="custom-control-label" for="opcion_sistema"><span class="sr-only">Activar permiso Sistema</span></label>
                                </div>
                            </div>

                            <div class="tipo-user-permission-item">
                                <div class="tipo-user-permission-copy">
                                    <span class="tipo-user-permission-item-icon" aria-hidden="true"><i class="fas fa-cogs"></i></span>
                                    <div>
                                        <strong>Generar Sistema</strong>
                                        <small>Permite generar sistemas para clientes.</small>
                                    </div>
                                </div>
                                <div class="custom-control custom-switch tipo-user-permission-switch">
                                    <input type="checkbox" class="custom-control-input" id="opcion_generar" name="opcion_generar" value="1">
                                    <label class="custom-control-label" for="opcion_generar"><span class="sr-only">Activar permiso Generar Sistema</span></label>
                                </div>
                            </div>
                        </div>
                    </section>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>

            <div class="modal-footer tipo-user-permissions-footer">
                <span class="tipo-user-permissions-footer-note">
                    <i class="fas fa-shield-alt"></i>
                    Los permisos se aplicarán al tipo de usuario seleccionado.
                </span>
                <div class="tipo-user-permissions-footer-actions">
                    <button class="btn btn-danger" type="button" data-dismiss="modal">
                        <i class="fas fa-times mr-1"></i> Cancelar
                    </button>
                    <button class="btn btn-success" type="submit" id="reg_permisos" form="formPermisos">
                        <i class="far fa-save mr-1"></i> Registrar
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL PARA EL INGRESO DE PERMISOS-->
<!-- =========================================================
     FIN MODAL TIPO USERS
========================================================= -->

<!-- =========================================================
     INICIO MODAL PRIVILEGIOS
========================================================= -->
<!--INICIO MODAL PRIVILEGIOS-->
<div class="modal fade" id="modal_registrar_privilegios">
    <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h4 class="modal-title"><i class="fas fa-user-shield mr-2"></i>Privilegios</h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form class="FormularioAjax" id="formPrivilegios" action="" method="POST" data-form="" autocomplete="off" enctype="multipart/form-data">
                    <input type="hidden" id="privilegio_id_" name="privilegio_id_" class="form-control">
                    
                    <!-- Sección de Datos del Privilegio -->
                    <div class="card border-primary mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-key mr-2"></i>Datos del Privilegio</h5>
                        </div>
                        <div class="card-body">
                            <div class="form-row">
                                <div class="col-md-12 mb-3">
                                    <label for="privilegios_nombre"><i class="fas fa-id-card-alt mr-1"></i>Nombre <span class="priority">*</span></label>
                                    <div class="input-group">
                                        <input type="text" name="privilegios_nombre" id="privilegios_nombre" class="form-control" placeholder="Nombre" maxlength="20" required>
                                        <div class="input-group-append">
                                            <span class="input-group-text"><i class="fas fa-key"></i></span>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted">Nombre del privilegio (máx. 20 caracteres)</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Sección de Estado -->
                    <div class="card border-primary" id="estado_privilegios">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-power-off mr-2"></i><span class="question mb-2" id="label_privilegio_activo"></span></h5>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="privilegio_activo" name="privilegio_activo" checked>
                                    <label class="custom-control-label" for="privilegio_activo"><i class="fas fa-check-circle mr-1"></i>Privilegio Activo</label>
                                </div>
                                <small class="form-text text-muted">Active o desactive el estado del privilegio</small>
                            </div>
                        </div>
                    </div>

                    <div class="RespuestaAjax"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times fa-lg mr-1"></i> Cancelar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="reg_privilegios" form="formPrivilegios">
                    <i class="far fa-save fa-lg mr-1"></i> Registrar
                </button>
                <button class="btn btn-success" type="submit" style="display: none;" id="edi_privilegios" form="formPrivilegios">
                    <i class="fas fa-edit fa-lg mr-1"></i> Confirmar
            </div>
        </div>
    </div>
</div>
<!--FIN MODAL PRIVILEGIOS-->

<!-- =========================================================
     ACCESOS DE PRIVILEGIOS | LISTADOS DIV/CARDS
     Menús / Submenús / Submenús Nivel 2
========================================================= -->

<!-- MENÚS -->
<div class="modal fade priv-access-modal" id="modal_registrar_menuaccesos" data-backdrop="static" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-bars mr-2"></i>
                    Privilegios - <span class="priv-access-title-text">Menús</span>
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <form class="FormularioAjax" id="formMenuAccesos" action="" method="POST" data-form="" autocomplete="off">
                    <input type="hidden" id="privilegio_id_accesos" name="privilegio_id_accesos">
                    <div class="RespuestaAjax"></div>
                </form>

                <div class="priv-access-context">
                    <div class="priv-access-context-copy">
                        <span class="priv-access-context-label">Privilegio seleccionado</span>
                        <strong class="priv-access-context-name">—</strong>
                    </div>
                    <span class="priv-access-context-count"><i class="fas fa-check-circle"></i>0 asignados</span>
                </div>

                <div class="priv-access-toolbar">
                    <div class="priv-access-toolbar-left">
                        <button type="button" class="btn btn-secondary table_actualizar ocultar" id="menuAccessRefresh">
                            <i class="fas fa-sync-alt mr-1"></i>Actualizar
                        </button>
                        <button type="button" class="btn btn-success table_reportes ocultar" id="menuAccessExcel">
                            <i class="fas fa-file-excel mr-1"></i>Excel
                        </button>
                        <button type="button" class="btn btn-danger table_reportes ocultar" id="menuAccessPdf">
                            <i class="fas fa-file-pdf mr-1"></i>PDF
                        </button>
                    </div>

                    <div class="priv-access-toolbar-right">
                        <label class="priv-access-page-size mb-0">
                            <span>Mostrar</span>
                            <select id="menuAccessPageSize" class="form-control form-control-sm"></select>
                            <span>registros</span>
                        </label>

                        <div class="priv-access-view-switch">
                            <button type="button" class="priv-access-view-btn active" data-view="detalle" aria-pressed="true">
                                <i class="fas fa-list"></i><span>Detalle</span>
                            </button>
                            <button type="button" class="priv-access-view-btn" data-view="miniatura" aria-pressed="false">
                                <i class="fas fa-th-large"></i><span>Miniatura</span>
                            </button>
                        </div>

                        <div class="priv-access-search">
                            <span class="privilegios-search-icon"><i class="fas fa-search"></i></span>
                            <input type="search" id="menuAccessSearch" class="form-control" placeholder="Buscar menú..." autocomplete="off">
                            <button type="button" id="menuAccessClear" class="priv-access-search-clear" aria-label="Limpiar búsqueda" title="Limpiar búsqueda">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div id="menuAccessListado" class="priv-access-list vista-detalle"></div>
                <div class="priv-access-footer">
                    <span id="menuAccessInfo">Mostrando 0 registros</span>
                    <div id="menuAccessPagination" class="priv-access-pagination"></div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i>Cerrar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- SUBMENÚS NIVEL 1 -->
<div class="modal fade priv-access-modal" id="modal_registrar_submenuaccesos" data-backdrop="static" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-stream mr-2"></i>
                    Privilegios - <span class="priv-access-title-text">Submenús</span>
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <form class="FormularioAjax" id="formSubMenuAccesos" action="" method="POST" data-form="" autocomplete="off">
                    <input type="hidden" id="privilegio_id_accesos" name="privilegio_id_accesos">
                    <input type="hidden" id="menu_id_accesos" name="menu_id_accesos">
                    <div class="RespuestaAjax"></div>
                </form>

                <div class="priv-access-context">
                    <div class="priv-access-context-copy">
                        <span class="priv-access-context-label">Privilegio seleccionado</span>
                        <strong class="priv-access-context-name">—</strong>
                    </div>
                    <span class="priv-access-context-count"><i class="fas fa-check-circle"></i>0 asignados</span>
                </div>

                <div class="priv-access-filters" aria-label="Filtros de submenús">
                    <label class="priv-access-filter">
                        <span><i class="fas fa-bars"></i>Filtrar por menú</span>
                        <select id="submenuAccessMenuFilter" class="form-control izzy-select2" data-width="100%" data-placeholder="Todos los menús"><option value="">Todos los menús</option></select>
                    </label>
                </div>

                <div class="priv-access-toolbar">
                    <div class="priv-access-toolbar-left">
                        <button type="button" class="btn btn-secondary table_actualizar ocultar" id="submenuAccessRefresh">
                            <i class="fas fa-sync-alt mr-1"></i>Actualizar
                        </button>
                        <button type="button" class="btn btn-success table_reportes ocultar" id="submenuAccessExcel">
                            <i class="fas fa-file-excel mr-1"></i>Excel
                        </button>
                        <button type="button" class="btn btn-danger table_reportes ocultar" id="submenuAccessPdf">
                            <i class="fas fa-file-pdf mr-1"></i>PDF
                        </button>
                    </div>

                    <div class="priv-access-toolbar-right">
                        <label class="priv-access-page-size mb-0">
                            <span>Mostrar</span>
                            <select id="submenuAccessPageSize" class="form-control form-control-sm"></select>
                            <span>registros</span>
                        </label>

                        <div class="priv-access-view-switch">
                            <button type="button" class="priv-access-view-btn active" data-view="detalle" aria-pressed="true">
                                <i class="fas fa-list"></i><span>Detalle</span>
                            </button>
                            <button type="button" class="priv-access-view-btn" data-view="miniatura" aria-pressed="false">
                                <i class="fas fa-th-large"></i><span>Miniatura</span>
                            </button>
                        </div>

                        <div class="priv-access-search">
                            <span class="privilegios-search-icon"><i class="fas fa-search"></i></span>
                            <input type="search" id="submenuAccessSearch" class="form-control" placeholder="Buscar submenú..." autocomplete="off">
                            <button type="button" id="submenuAccessClear" class="priv-access-search-clear" aria-label="Limpiar búsqueda" title="Limpiar búsqueda">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div id="submenuAccessListado" class="priv-access-list vista-detalle"></div>
                <div class="priv-access-footer">
                    <span id="submenuAccessInfo">Mostrando 0 registros</span>
                    <div id="submenuAccessPagination" class="priv-access-pagination"></div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i>Cerrar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- SUBMENÚS NIVEL 2 -->
<div class="modal fade priv-access-modal" id="modal_registrar_submenu1accesos" data-backdrop="static" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-sitemap mr-2"></i>
                    Privilegios - <span class="priv-access-title-text">Submenús Nivel 2</span>
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <form class="FormularioAjax" id="formSubMenu1Accesos" action="" method="POST" data-form="" autocomplete="off">
                    <input type="hidden" id="privilegio_id_accesos" name="privilegio_id_accesos">
                    <div class="RespuestaAjax"></div>
                </form>

                <div class="priv-access-context">
                    <div class="priv-access-context-copy">
                        <span class="priv-access-context-label">Privilegio seleccionado</span>
                        <strong class="priv-access-context-name">—</strong>
                    </div>
                    <span class="priv-access-context-count"><i class="fas fa-check-circle"></i>0 asignados</span>
                </div>

                <div class="priv-access-filters" aria-label="Filtros de submenús nivel 2">
                    <label class="priv-access-filter">
                        <span><i class="fas fa-bars"></i>Filtrar por menú</span>
                        <select id="submenu1AccessMenuFilter" class="form-control izzy-select2" data-width="100%" data-placeholder="Todos los menús"><option value="">Todos los menús</option></select>
                    </label>
                    <label class="priv-access-filter">
                        <span><i class="fas fa-stream"></i>Filtrar por submenú</span>
                        <select id="submenu1AccessSubmenuFilter" class="form-control izzy-select2" data-width="100%" data-placeholder="Todos los submenús" disabled><option value="">Todos los submenús</option></select>
                    </label>
                </div>

                <div class="priv-access-toolbar">
                    <div class="priv-access-toolbar-left">
                        <button type="button" class="btn btn-secondary table_actualizar ocultar" id="submenu1AccessRefresh">
                            <i class="fas fa-sync-alt mr-1"></i>Actualizar
                        </button>
                        <button type="button" class="btn btn-success table_reportes ocultar" id="submenu1AccessExcel">
                            <i class="fas fa-file-excel mr-1"></i>Excel
                        </button>
                        <button type="button" class="btn btn-danger table_reportes ocultar" id="submenu1AccessPdf">
                            <i class="fas fa-file-pdf mr-1"></i>PDF
                        </button>
                    </div>

                    <div class="priv-access-toolbar-right">
                        <label class="priv-access-page-size mb-0">
                            <span>Mostrar</span>
                            <select id="submenu1AccessPageSize" class="form-control form-control-sm"></select>
                            <span>registros</span>
                        </label>

                        <div class="priv-access-view-switch">
                            <button type="button" class="priv-access-view-btn active" data-view="detalle" aria-pressed="true">
                                <i class="fas fa-list"></i><span>Detalle</span>
                            </button>
                            <button type="button" class="priv-access-view-btn" data-view="miniatura" aria-pressed="false">
                                <i class="fas fa-th-large"></i><span>Miniatura</span>
                            </button>
                        </div>

                        <div class="priv-access-search">
                            <span class="privilegios-search-icon"><i class="fas fa-search"></i></span>
                            <input type="search" id="submenu1AccessSearch" class="form-control" placeholder="Buscar submenú nivel 2..." autocomplete="off">
                            <button type="button" id="submenu1AccessClear" class="priv-access-search-clear" aria-label="Limpiar búsqueda" title="Limpiar búsqueda">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div id="submenu1AccessListado" class="priv-access-list vista-detalle"></div>
                <div class="priv-access-footer">
                    <span id="submenu1AccessInfo">Mostrando 0 registros</span>
                    <div id="submenu1AccessPagination" class="priv-access-pagination"></div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-danger" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i>Cerrar
                </button>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================
     FIN MODAL PRIVILEGIOS
========================================================= -->

<link rel="stylesheet" href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>vistas/plantilla/css/categoriasGastosPublico.css">

<!-- =========================================================
     MODAL PÚBLICO | CATEGORÍAS DE GASTOS
     Sin DataTables: listado 100% DIVs
     ========================================================= -->

<div class="modal fade modal-categorias-premium" id="modalCategoriasEgresos"
     data-backdrop="static" data-keyboard="true" tabindex="-1" role="dialog"
     aria-labelledby="modalCategoriasEgresosTitulo" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="modalCategoriasEgresosTitulo">
                    <i class="fas fa-layer-group mr-2"></i>
                    Categorías de Gastos
                </h4>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body">
                <div class="categoria-hero">
                    <div class="categoria-hero-copy">
                        <h5 class="categoria-hero-title">
                            <i class="fas fa-tags mr-1"></i>
                            Administración de categorías
                        </h5>
                        <p class="categoria-hero-text">
                            Registre, edite, active, inactive o elimine categorías.
                            Solo una categoría puede quedar marcada como inversión/reposición.
                        </p>
                    </div>

                    <span class="badge-cat-inversion">
                        <i class="fas fa-seedling"></i>
                        Inversión única
                    </span>
                </div>

                <!-- FORMULARIO -->
                <section class="card categoria-premium-card mb-4">
                    <div class="card-header categoria-form-header">
                        <span>
                            <i class="fas fa-plus-circle mr-1"></i>
                            <span id="categoriaFormTitulo">Nueva Categoría</span>
                        </span>
                        <span class="categoria-form-mode d-none" id="categoriaEditandoBadge">
                            <i class="fas fa-edit"></i> Editando
                        </span>
                    </div>

                    <div class="card-body">
                        <form class="form-horizontal" id="formCategoriaEgresos"
                              action="<?php echo SERVERURL;?>ajax/addCategoriaEgresos.php"
                              method="POST" data-form="save">
                            <input type="hidden" readonly id="categoria_gastos_id" name="categoria_gastos_id">

                            <div class="row">
                                <div class="col-lg-6 col-md-12 mb-3">
                                    <label for="categoria">
                                        <i class="fas fa-tag mr-1"></i>
                                        Categoría
                                    </label>
                                    <input type="text" required id="categoria" name="categoria"
                                           placeholder="Ej: Combustible" class="form-control"
                                           maxlength="30" autocomplete="off">
                                    <small class="form-text text-muted">
                                        Máximo 30 caracteres.
                                    </small>
                                </div>

                                <div class="col-lg-6 col-md-12 mb-3">
                                    <label for="es_inversion">
                                        <i class="fas fa-seedling mr-1"></i>
                                        Clasificación especial
                                    </label>

                                    <div class="categoria-invest-box">
                                        <div>
                                            <div class="categoria-invest-title">
                                                Marcar como inversión/reposición
                                            </div>
                                            <p class="categoria-invest-help">
                                                Si activa esta opción, cualquier otra categoría marcada como inversión
                                                se desactivará automáticamente.
                                            </p>
                                        </div>

                                        <label class="categoria-switch mb-0">
                                            <input type="checkbox" id="es_inversion" name="es_inversion" value="1">
                                            <span class="categoria-slider"></span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <div class="RespuestaAjax"></div>
                        </form>
                    </div>

                    <div class="card-footer bg-white categoria-form-actions">
                        <button class="btn btn-secondary" type="button" id="btnLimpiarCategoriaEgresos">
                            <i class="fas fa-broom mr-1"></i> Limpiar
                        </button>

                        <button class="guardar btn btn-success" type="submit"
                                id="regCategoriaEgresos" form="formCategoriaEgresos">
                            <i class="fas fa-save mr-1"></i>
                            <span>Registrar</span>
                        </button>
                    </div>
                </section>

                <!-- LISTADO DIV -->
                <section class="card categoria-premium-card">
                    <div class="card-header categoria-list-header">
                        <div>
                            <i class="fas fa-list mr-1"></i>
                            Categorías registradas
                        </div>
                        <small>
                            Use Acciones para editar, activar/inactivar, cambiar inversión o eliminar.
                        </small>
                    </div>

                    <div class="card-body">
                        <div class="categoria-toolbar">
                            <div class="categoria-toolbar-left">
                                <button type="button" class="btn btn-secondary" id="btnActualizarCategoriasPublico">
                                    <i class="fas fa-sync-alt mr-1"></i> Actualizar
                                </button>
                                <button type="button" class="btn btn-success" id="btnExcelCategoriasPublico">
                                    <i class="fas fa-file-excel mr-1"></i> Excel
                                </button>
                                <button type="button" class="btn btn-danger" id="btnPdfCategoriasPublico">
                                    <i class="fas fa-file-pdf mr-1"></i> PDF
                                </button>
                            </div>

                            <div class="categoria-toolbar-right">
                                <label class="categoria-page-size mb-0">
                                    <span>Mostrar</span>
                                    <select id="categoriaPageSizePublico" class="form-control form-control-sm izzy-select2"></select>
                                    <span>registros</span>
                                </label>

                                <div class="categoria-view-switch" role="group" aria-label="Vista de categorías">
                                    <button type="button" class="categoria-view-btn active" data-view="detalle" aria-pressed="true">
                                        <i class="fas fa-list"></i><span>Detalle</span>
                                    </button>
                                    <button type="button" class="categoria-view-btn" data-view="miniatura" aria-pressed="false">
                                        <i class="fas fa-th-large"></i><span>Miniatura</span>
                                    </button>
                                </div>

                                <div class="categoria-search-wrap">
                                    <span class="categoria-search-icon"><i class="fas fa-search"></i></span>
                                    <input type="search" id="buscarCategoriasPublico" class="form-control"
                                           placeholder="Buscar categoría..." autocomplete="off">
                                    <button type="button" id="limpiarBuscarCategoriasPublico"
                                            class="categoria-search-clear" aria-label="Limpiar búsqueda">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="categoria-div-header" aria-hidden="true">
                            <div>Categoría</div>
                            <div>Tipo</div>
                            <div>Estado</div>
                            <div>Fecha</div>
                            <div>Acciones</div>
                        </div>

                        <div id="categoriasGastosListadoPublico" class="categoria-div-list"></div>

                        <div class="categoria-resumen-footer">
                            <span>
                                <i class="fas fa-layer-group"></i>
                                Total: <strong id="catFooterTotal">0</strong>
                            </span>
                            <span class="text-success">
                                <i class="fas fa-check-circle"></i>
                                Activas: <strong id="catFooterActivas">0</strong>
                            </span>
                            <span class="text-danger">
                                <i class="fas fa-times-circle"></i>
                                Inactivas: <strong id="catFooterInactivas">0</strong>
                            </span>
                            <span class="text-primary">
                                <i class="fas fa-seedling"></i>
                                Inversión: <strong id="catFooterInversion">Ninguna</strong>
                            </span>
                        </div>

                        <div class="categoria-list-footer">
                            <span id="categoriasPublicoInfo">0 registros</span>
                            <div id="categoriasPublicoPaginacion" class="categoria-pagination"></div>
                        </div>
                    </div>
                </section>
            </div>

            <div class="modal-footer bg-light">
                <button class="btn btn-danger" type="button" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Cerrar
                </button>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__, 3).'/core/IzzySupportAccess.php'; ?>
<?php $_SESSION['izzy_support_csrf'] ??= bin2hex(random_bytes(32)); ?>
<?php if (($operadorSoporte = IzzySupportAccess::operatorId()) !== null):
    $factorSoporte = IzzySupportAccess::factorOperador($operadorSoporte);
    $soporteDisponible = $factorSoporte !== null && (!$factorSoporte['requerido'] || $factorSoporte['activo']);
?>
<div class="modal izzy-standard-modal izzy-support-access" id="izzySupportAccessModal" data-backdrop="static" tabindex="-1" aria-labelledby="izzySupportAccessTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="izzy-standard-heading"><span class="izzy-standard-heading-icon"><i class="fas fa-headset izzy-support-icon" aria-hidden="true"></i></span>
                    <div><h4 class="modal-title" id="izzySupportAccessTitle">Conexión a Cliente</h4>
                    <p class="izzy-standard-subtitle">Acceso remoto seguro al entorno IZZY.</p></div>
                </div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body">
                <div class="account-context izzy-support-context">
                    <i class="fas fa-shield-alt" aria-hidden="true"></i>
                    <div><strong>Conexión segura y auditada</strong><small>Tu sesión principal permanecerá activa.</small></div>
                </div>
                <form id="izzySupportAccessForm" method="post" autocomplete="off" action="<?= htmlspecialchars(SERVERURL.'ajax/cambiarPerfilClienteAjax.php', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['izzy_support_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                    <fieldset class="izzy-support-fields">
                        <legend>Identificación del cliente</legend>
                        <div class="izzy-support-grid">
                            <div class="form-group"><label class="required" for="supportClientCode">Código del cliente</label><div class="input-group"><div class="input-group-prepend"><span class="input-group-text"><i class="fas fa-building" aria-hidden="true"></i></span></div><input id="supportClientCode" class="form-control" name="inputCliente" inputmode="numeric" maxlength="10" pattern="[1-9][0-9]{0,9}" placeholder="Código" required></div></div>
                            <div class="form-group izzy-support-pin-field"><label class="required" for="supportClientPin">PIN temporal</label><div class="input-group"><div class="input-group-prepend"><span class="input-group-text"><i class="fas fa-key" aria-hidden="true"></i></span></div><input id="supportClientPin" class="form-control" name="inputPin" type="password" maxlength="23" autocapitalize="none" autocomplete="off" placeholder="Ingresar PIN" required></div></div>
                        </div>
                    </fieldset>
                    <fieldset class="izzy-support-fields izzy-support-verification">
                        <legend>Verificación de tu identidad</legend>
                        <div class="izzy-support-grid<?= !empty($factorSoporte['activo']) ? '' : ' izzy-support-grid-single' ?>">
                            <div class="form-group izzy-support-password-field">
                                <label class="required" for="supportCurrentPassword">Tu contraseña actual</label>
                                <div class="input-group"><div class="input-group-prepend"><span class="input-group-text"><i class="fas fa-lock" aria-hidden="true"></i></span></div>
                                    <input id="supportCurrentPassword" class="form-control" name="inputPassword" type="password" autocomplete="current-password" placeholder="Confirma tu contraseña" required>
                                    <div class="input-group-append"><button type="button" class="btn btn-secondary btn-toggle-password" data-password-for="supportCurrentPassword" aria-pressed="false" aria-label="Mostrar contraseña" title="Mostrar contraseña"><i class="fas fa-eye" aria-hidden="true"></i></button></div>
                                </div>
                            </div>
                            <?php if (!empty($factorSoporte['activo'])): ?>
                            <div class="form-group"><label class="required" for="supportFactorCode">Código del autenticador</label><div class="input-group"><div class="input-group-prepend"><span class="input-group-text"><i class="fas fa-shield-alt" aria-hidden="true"></i></span></div><input id="supportFactorCode" class="form-control" name="izzy_otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" placeholder="Seis dígitos" required></div></div>
                            <?php endif; ?>
                        </div>
                        <?php if (!$soporteDisponible): ?>
                            <p class="small text-danger mb-0" role="alert"><?= $factorSoporte === null ? 'No se pudo verificar tu política de seguridad. Recarga la página para intentarlo nuevamente.' : 'Activa la verificación en dos pasos desde Seguridad de la cuenta antes de conectar.' ?></p>
                        <?php endif; ?>
                    </fieldset>
                    <p class="izzy-support-note"><i class="far fa-clock mr-1" aria-hidden="true"></i> PIN de un solo uso · Sesión de hasta 30 minutos.</p>
                    <p id="supportAccessMessage" class="mb-0 text-danger" role="status"></p>
                </form>
            </div>
            <div class="modal-footer">
                <small class="text-muted mr-auto"><i class="fas fa-shield-alt text-success mr-1" aria-hidden="true"></i> Acceso auditado</small>
                <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-1" aria-hidden="true"></i> Cancelar</button>
                <button type="submit" form="izzySupportAccessForm" class="btn btn-primary"<?= $soporteDisponible ? '' : ' disabled' ?>><i class="fas fa-external-link-alt mr-1" aria-hidden="true"></i> Conectar</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!IZZY_PUBLIC_DEMO && ($_SESSION['db_cliente'] ?? '') !== DB_MAIN): ?>
<div class="modal izzy-standard-modal" id="izzySupportPinModal" tabindex="-1" aria-labelledby="izzySupportPinTitle">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><div class="izzy-standard-heading"><span class="izzy-standard-heading-icon"><i class="fas fa-key"></i></span>
            <div><h4 class="modal-title" id="izzySupportPinTitle">PIN de soporte</h4>
            <p class="izzy-standard-subtitle">Autoriza una sesión para tu empresa y tu usuario.</p></div></div>
            <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button></div>
        <div class="modal-body">
            <p class="account-context">Código de cliente <strong data-perfil-codigo></strong>. El PIN vence en cinco minutos y se usa una sola vez.</p>
            <form id="izzySupportPinForm" action="<?= htmlspecialchars(SERVERURL.'ajax/cambiarPerfilClienteAjax.php',ENT_QUOTES,'UTF-8') ?>" data-destino="<?= htmlspecialchars(SERVERURL.'core/soporte/index.php',ENT_QUOTES,'UTF-8') ?>" autocomplete="off">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['izzy_support_csrf'],ENT_QUOTES,'UTF-8') ?>">
                <div class="form-group"><label class="required" for="izzyPinClave">Contraseña actual</label>
                    <input class="form-control" id="izzyPinClave" type="password" name="clave" autocomplete="current-password" required></div>
                <div class="form-group" data-pin-factor hidden><label class="required" for="izzyPinOtp">Código de autenticador</label>
                    <input class="form-control" id="izzyPinOtp" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}"></div>
                <div class="form-group"><label for="izzyPinAlcance">Permiso concedido</label><select class="form-control" id="izzyPinAlcance" name="alcance">
                    <option value="consulta">Consultar facturas</option><option value="comentario_factura" disabled>Consultar y editar comentarios de facturas</option>
                </select></div>
                <div class="form-group" data-pin-entrega hidden><label for="izzyPinEntrega">Enviar una copia</label><select class="form-control" id="izzyPinEntrega" name="canal">
                    <option value="">Solo mostrar en pantalla</option><option value="correo" disabled>Correo verificado</option><option value="whatsapp" disabled>WhatsApp autorizado</option>
                </select></div>
            </form>
            <div class="account-context" data-pin-resultado hidden><span>PIN <strong data-pin-valor></strong></span>
                <button type="button" class="btn btn-primary" data-pin-copiar><i class="fas fa-copy"></i> Copiar PIN</button></div>
            <p data-pin-estado role="status" class="mb-0"></p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-danger" data-pin-revocar><i class="fas fa-ban"></i> Revocar accesos</button>
            <button type="submit" class="btn btn-success" form="izzySupportPinForm"><i class="fas fa-key"></i> Generar PIN</button>
        </div>
    </div></div>
</div>
<?php endif; ?>

<?php $_SESSION['izzy_2fa_csrf'] ??= bin2hex(random_bytes(32)); ?>
<div class="modal fade izzy-standard-modal" id="izzyAccountSecurity" tabindex="-1" aria-labelledby="izzySecurityTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><div class="izzy-standard-heading"><span class="izzy-standard-heading-icon"><i class="fas fa-user-shield"></i></span><div><h4 class="modal-title" id="izzySecurityTitle">Seguridad de la cuenta</h4><p class="izzy-standard-subtitle">Administra la protección y los accesos de tu cuenta.</p></div></div><button class="close" type="button" data-dismiss="modal" aria-label="Cerrar">&times;</button></div>
        <div class="modal-body"><div class="account-center">
            <aside class="account-identity">
                <img class="account-brand account-security-brand" src="<?= SERVERURL ?>vistas/plantilla/img/logo.svg" alt="IZZY">
                <span class="account-avatar" data-security-avatar aria-hidden="true"><i class="fas fa-user"></i></span>
                <h5 data-security-name>Mi cuenta</h5><p data-security-affiliation hidden></p><p data-security-email hidden></p>
                <dl class="account-data-list">
                    <div hidden data-security-user-row><dt>ID de usuario</dt><dd data-security-user></dd></div>
                    <div hidden data-security-company-row><dt>Empresa</dt><dd data-security-company></dd></div>
                    <div hidden data-security-last-row><dt>Última actividad</dt><dd data-security-last></dd></div>
                </dl>
                <span class="account-pill" data-security-protection hidden></span>
            </aside>
            <section><h5 class="account-section-heading"><i class="fas fa-shield-alt"></i> Estado de seguridad</h5><div class="account-state-cards"><div class="account-context"><i class="fas fa-shield-alt" aria-hidden="true"></i><div><strong>Verificación en dos pasos</strong><div data-security-status role="status"></div></div></div><div class="account-context"><i class="fas fa-key" aria-hidden="true"></i><div><strong>Contraseña</strong><div>Administrar credenciales de acceso</div></div></div></div>
                <div class="account-context mt-2" data-security-policy hidden>
                    <i class="fas fa-user-shield" aria-hidden="true"></i>
                    <div><strong>Política de verificación en dos pasos</strong><p class="mb-0" data-security-policy-label></p>
                        <div class="mt-2" data-security-policy-tools hidden>
                            <label for="izzySecurityPolicyMode">Política de la empresa</label>
                            <select class="form-control" id="izzySecurityPolicyMode">
                                <option value="optional">Opcional</option><option value="admins">Obligatoria para administradores</option><option value="all">Obligatoria para todos</option>
                            </select>
                            <button class="btn btn-secondary btn-sm mt-2" type="button" data-security-policy-edit><i class="fas fa-shield-alt" aria-hidden="true"></i> Guardar política</button>
                        </div>
                    </div>
                </div>
                <div class="account-center-actions"><button type="button" class="btn btn-primary" data-toggle="modal" data-target="#izzyTwoFactorModal"><i class="fas fa-mobile-alt"></i> Configurar autenticador</button>
                <button type="button" class="btn btn-secondary" data-account-password><i class="fas fa-key"></i> Cambiar contraseña</button><button type="button" class="btn btn-secondary" id="izzyShowRecoveryCodes" hidden><i class="fas fa-key"></i> Códigos de recuperación</button><button type="button" class="btn btn-danger" id="izzyShowRevokeMobile" aria-controls="izzyRevokeMobile" aria-expanded="false" hidden><i class="fas fa-sign-out-alt"></i> Cerrar sesiones móviles</button></div>
                <div class="account-state-cards account-center-history"><section class="account-center-panel"><h5><i class="fas fa-desktop"></i> Sesiones activas</h5><p class="account-session-line"><span class="account-pill account-pill--info"><i class="fas fa-desktop" aria-hidden="true"></i> Sesión web actual</span></p><p class="account-session-line" data-mobile-count-row hidden><span data-mobile-count></span></p>
                    <div data-security-sessions aria-label="Sesiones activas"></div>
                    <form id="izzyRevokeMobile" method="post" autocomplete="off" hidden><strong data-security-operation-label></strong><br><label class="required" for="revokeMobilePassword">Tu contraseña actual</label><div class="input-group account-secret"><input type="password" class="form-control" id="revokeMobilePassword" autocomplete="current-password" required><div class="input-group-append"><button type="button" class="btn btn-secondary btn-toggle-password" data-password-for="revokeMobilePassword" aria-pressed="false" aria-label="Mostrar u ocultar contraseña" title="Mostrar u ocultar contraseña"><i class="fas fa-eye" id="revokeMobilePasswordEye" aria-hidden="true"></i></button></div></div>
                    <div hidden data-revoke-code><label for="revokeMobileCode" class="required">Código de tu autenticador</label><input class="form-control" id="revokeMobileCode" inputmode="numeric" maxlength="6" autocomplete="one-time-code"></div>
                    <button class="btn btn-primary mt-2"><i class="fas fa-shield-alt"></i> Confirmar</button></form>
                    <div data-recovery-result hidden><p>Guarda estos códigos. Cada uno se puede usar una sola vez.</p><pre data-recovery-values tabindex="0" aria-label="Códigos de recuperación"></pre>
                        <button class="btn btn-secondary btn-sm" type="button" data-copy-recovery><i class="fas fa-copy" aria-hidden="true"></i> Copiar</button>
                        <button class="btn btn-secondary btn-sm" type="button" data-download-recovery><i class="fas fa-download" aria-hidden="true"></i> Descargar</button></div>
                    <details data-security-alerts hidden><summary>Alertas de seguridad</summary><ul></ul></details>
                    <details data-security-events hidden><summary>Eventos de seguridad</summary><ul data-security-events-list></ul></details>
                </section>
                <section class="account-center-panel account-activity-panel" aria-labelledby="izzyRecentActivity">
                    <div class="account-activity-heading"><h5 id="izzyRecentActivity"><i class="fas fa-history" aria-hidden="true"></i> Actividad reciente</h5><span data-activity-count role="status" aria-live="polite"></span></div>
                    <div class="account-activity-scroll" tabindex="0" role="region" aria-labelledby="izzyRecentActivity"><ul class="account-activity-timeline" data-security-activity></ul></div>
                    <button type="button" class="btn btn-secondary btn-sm" id="izzyOlderAccess" hidden><i class="fas fa-history" aria-hidden="true"></i> Ver accesos anteriores</button>
                </section></div>
            </section></div><p class="account-context account-center-note"><i class="fas fa-info-circle" aria-hidden="true"></i> Revisa tus accesos y cierra las sesiones que no reconozcas.</p></div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times"></i> Cerrar</button></div>
    </div></div>
</div>
<div class="modal fade izzy-standard-modal izzy-standard-modal-lg" id="izzyTwoFactorModal" tabindex="-1" aria-labelledby="izzyTwoFactorTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><div class="izzy-standard-heading"><span class="izzy-standard-heading-icon"><i class="fas fa-shield-alt" aria-hidden="true"></i></span><div><h4 class="modal-title" id="izzyTwoFactorTitle">Verificación en dos pasos</h4><p class="izzy-standard-subtitle">Administra tu autenticador y la recuperación de acceso.</p></div></div><button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button></div>
        <div class="modal-body">
            <form id="izzyTwoFactorForm" method="post" autocomplete="off" data-endpoint="<?= htmlspecialchars(SERVERURL.'core/twoFactor.php', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['izzy_2fa_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="account-security-grid"><aside class="account-security-info"><div class="account-section-heading"><span><i class="fas fa-mobile-alt" aria-hidden="true"></i></span><h5>Aplicación autenticadora</h5></div>
                    <p><strong role="status" id="izzyTwoFactorStatus">Consultando estado…</strong></p>
                    <p>Protege el acceso web con Google Authenticator, Microsoft Authenticator u otra app compatible.</p>
                    </aside><section class="account-security-controls"><div id="izzyTwoFactorPersonalPassword"><div class="form-group" id="izzyTwoFactorPasswordGroup"><label for="izzyTwoFactorPassword">Tu contraseña actual</label><div class="input-group account-secret"><input id="izzyTwoFactorPassword" class="form-control" name="password" type="password" autocomplete="current-password"><div class="input-group-append"><button type="button" class="btn btn-secondary btn-toggle-password" data-password-for="izzyTwoFactorPassword" aria-pressed="false" aria-label="Mostrar u ocultar contraseña" title="Mostrar u ocultar contraseña"><i class="fas fa-eye" aria-hidden="true"></i></button></div></div><small class="form-text text-muted">F2 muestra u oculta la contraseña mientras escribes.</small></div></div>
                    <div class="form-group" id="izzyTwoFactorSetup" hidden>
                        <fieldset class="account-authenticator-options">
                            <legend>Selecciona tu aplicación autenticadora</legend>
                            <div class="account-authenticator-grid">
                                <label class="account-authenticator-option">
                                    <input type="radio" name="izzy_authenticator_app" value="google" checked>
                                    <img src="<?= SERVERURL ?>vistas/plantilla/img/google-authenticator.png" width="48" height="48" alt="">
                                    <span><strong>Google Authenticator</strong><small>Android y iOS</small></span>
                                </label>
                                <label class="account-authenticator-option">
                                    <input type="radio" name="izzy_authenticator_app" value="microsoft">
                                    <img src="<?= SERVERURL ?>vistas/plantilla/img/microsoft-authenticator.png" width="48" height="48" alt="">
                                    <span><strong>Microsoft Authenticator</strong><small>Android y iOS</small></span>
                                </label>
                            </div>
                        </fieldset>
                        <div class="account-enrollment-qr">
                            <div>
                                <h5>Configura tu autenticador</h5>
                                <ol>
                                    <li>Abre la aplicación en tu teléfono.</li>
                                    <li class="account-guide-google">Pulsa Agregar y elige «Escanear código QR».</li>
                                    <li class="account-guide-microsoft">Pulsa Agregar cuenta, elige «Otra cuenta» y escanea el QR.</li>
                                    <li>Ingresa el código de seis dígitos que muestra la aplicación.</li>
                                </ol>
                            </div>
                            <img id="izzyTwoFactorQr" width="180" height="180" alt="Código QR para vincular tu autenticador">
                        </div>
                        <div class="account-enrollment-key mt-3">
                            <strong>Clave de configuración manual</strong>
                            <div class="account-enrollment-value">
                                <i class="fas fa-key" aria-hidden="true"></i>
                                <code id="izzyTwoFactorKey" class="text-break"></code>
                                <button type="button" id="izzyTwoFactorCopyKey" class="btn btn-secondary btn-sm">
                                    <i class="fas fa-copy" aria-hidden="true"></i><span>Copiar</span>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="form-group" id="izzyTwoFactorCodeGroup" hidden><label for="izzyTwoFactorCode">Código de 6 dígitos</label><input id="izzyTwoFactorCode" class="form-control" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6"></div>
                    <button type="button" class="btn btn-primary" id="izzyTwoFactorAction" disabled><i class="fas fa-shield-alt mr-1" aria-hidden="true"></i><span>Configurar autenticador</span></button>
                    </section>
                    <div><aside class="account-context account-qr-note"><i class="fas fa-qrcode" aria-hidden="true"></i><div><strong id="accountQrHeading">Vinculación por QR</strong><p id="accountQrHint">Al confirmar tu contraseña podrás escanear el QR con tu aplicación.</p></div></aside><div id="izzyTwoFactorMobile" class="mt-3" hidden>
                        <label><input type="checkbox" name="mobile"> Solicitar código también en la app móvil</label>
                        <p class="small text-muted">Actívalo solo si tu versión de la app admite códigos de autenticador.</p>
                        <button type="button" class="btn btn-primary btn-sm" id="izzyTwoFactorScope" disabled><i class="fas fa-save mr-1" aria-hidden="true"></i> Guardar preferencia</button>
                    </div></div>
                </div>
            </form>
            <?php
                $izzy2faDb = ($_SESSION['db_cliente'] ?? '') ?: DB_MAIN;
                $izzy2faRole = (int)($_SESSION['privilegio_sd'] ?? 0);
                $izzy2faMainAdmin = $izzy2faDb === DB_MAIN && $izzy2faRole === 1 && (int)($_SESSION['empresa_id_sd'] ?? 0) === 1;
                $izzy2faRecovery = $izzy2faMainAdmin || ($izzy2faDb !== DB_MAIN && $izzy2faRole === 2);
            ?>
            <?php if ($izzy2faRecovery): ?>
            <form id="izzyRecoveryForm" method="post" autocomplete="off">
                    <details class="mt-3" id="izzyTwoFactorAdmin">
                        <summary><i class="fas fa-user-cog mr-2" aria-hidden="true"></i><span>Restablecer la verificación de un usuario<small>Recuperación de acceso para usuarios autorizados</small></span></summary>
                        <p class="account-context"><i class="fas fa-info-circle" aria-hidden="true"></i> Selecciona el usuario que necesita recuperar su acceso. Confirma la operación con tus credenciales.</p>
                        <div class="account-recovery-context"><div>
                        <?php if ($izzy2faMainAdmin): ?>
                        <fieldset class="izzy-factor-origin">
                            <legend>Origen de la cuenta</legend>
                            <label><input type="radio" name="origin" value="internal" checked><span><i class="fas fa-database" aria-hidden="true"></i><span><strong>Usuarios internos</strong><small>Base de datos principal</small></span></span></label>
                            <label><input type="radio" name="origin" value="customer"><span><i class="fas fa-building" aria-hidden="true"></i><span><strong>Empresas clientes</strong><small>Cuentas de clientes IZZY</small></span></span></label>
                        </fieldset>
                        <div id="izzyTwoFactorCompanyField" class="form-group" hidden>
                            <label for="izzyTwoFactorCustomer" class="required">Empresa cliente</label>
                            <select id="izzyTwoFactorCustomer" class="form-control" name="customer" data-izzy-native-select><option value=""></option></select>
                        </div>
                        <?php else: ?>
                        <p class="account-context" id="izzyTwoFactorCurrentCompany"><i class="fas fa-building" aria-hidden="true"></i><span>Mi empresa</span></p>
                        <?php endif; ?>
                            <div><label for="izzyTwoFactorTarget" class="mt-2 required">Usuario</label><select id="izzyTwoFactorTarget" class="form-control" name="target" data-izzy-native-select><option value=""></option></select></div>
                        </div><aside class="account-center-panel account-selected-user"><h5><i class="fas fa-user-shield"></i> Usuario seleccionado</h5>
                            <p id="izzyTwoFactorSelectionHint">Selecciona una cuenta para consultar su estado.</p>
                            <div id="izzyTwoFactorSelected" aria-live="polite" hidden></div><p class="account-reset-warning" data-reset-warning hidden><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> El usuario podrá vincular un nuevo autenticador después de esta operación.</p>
                            <div class="account-reset-credentials"><div><label for="izzyResetPassword" class="mt-2 required">Tu contraseña actual</label><div class="input-group account-secret"><input id="izzyResetPassword" name="recoveryPassword" class="form-control" type="password" autocomplete="current-password"><div class="input-group-append"><button type="button" class="btn btn-secondary btn-toggle-password" data-password-for="izzyResetPassword" aria-pressed="false" aria-label="Mostrar u ocultar contraseña" title="Mostrar u ocultar contraseña"><i class="fas fa-eye" id="izzyResetPasswordEye" aria-hidden="true"></i></button></div></div></div><div id="izzyResetCodeGroup" class="form-group" hidden><label for="izzyResetCode">Código de tu autenticador</label><input id="izzyResetCode" name="recoveryCode" class="form-control" inputmode="numeric" maxlength="6" autocomplete="one-time-code"></div></div>
                        </aside></div>
                    </details>
            </form>
                    <?php endif; ?>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-1" aria-hidden="true"></i> Cerrar</button><?php if ($izzy2faRecovery): ?><button type="submit" class="btn btn-danger" id="izzyTwoFactorReset" form="izzyRecoveryForm" disabled><i class="fas fa-redo-alt mr-1" aria-hidden="true"></i> Restablecer verificación</button><?php endif; ?></div>
    </div></div>
</div>

<div class="modal fade izzy-standard-modal izzy-factor-confirm" id="izzyTwoFactorResetConfirm" tabindex="-1" aria-labelledby="izzyTwoFactorResetTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header">
            <div class="izzy-standard-heading"><img class="account-brand" src="<?= SERVERURL ?>vistas/plantilla/img/logo.svg" alt="IZZY"><span class="izzy-standard-heading-icon"><i class="fas fa-shield-alt" aria-hidden="true"></i></span><div><h4 class="modal-title" id="izzyTwoFactorResetTitle">Confirmación de operación</h4><p class="izzy-standard-subtitle">Revisa los datos antes de restablecer el acceso.</p></div></div>
            <button class="close" type="button" data-dismiss="modal" aria-label="Cerrar">&times;</button>
        </div>
        <div class="modal-body">
            <div class="account-confirm-intro"><span><i class="fas fa-exclamation-triangle" aria-hidden="true"></i></span><h5>¿Restablecer la verificación en dos pasos?</h5><p>Se eliminará el autenticador del usuario seleccionado y se revocarán sus tokens móviles.</p></div><div class="account-confirm-context account-card"><aside class="account-confirm-operation"><i class="fas fa-redo-alt" aria-hidden="true"></i><div><small>Operación sensible</small><strong>Restablecer 2FA</strong></div></aside>
            <dl class="izzy-factor-confirm-details">
                <dt>Usuario</dt><dd id="izzyTwoFactorConfirmUser"></dd>
                <dt>Empresa</dt><dd id="izzyTwoFactorConfirmCompany"></dd>
                <dt>Rol o cargo</dt><dd id="izzyTwoFactorConfirmRole"></dd>
                <dt>Estado actual</dt><dd><span class="account-pill account-pill--success"><i class="fas fa-shield-alt" aria-hidden="true"></i> 2FA activo</span></dd>
            </dl></div>
            <aside class="alert alert-warning mb-0"><strong><i class="fas fa-exclamation-triangle"></i> Consecuencias de continuar</strong><ul class="mb-0"><li>El usuario podrá vincular un nuevo autenticador.</li><li>Se registrará la operación en la bitácora y se solicitará el envío del aviso por correo si tiene una dirección válida.</li></ul></aside>
        </div>
        <div class="modal-footer"><p class="account-context account-confirm-footer"><i class="fas fa-info-circle" aria-hidden="true"></i> Confirma que seleccionaste la cuenta correcta.</p>
            <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-1" aria-hidden="true"></i> Cancelar</button>
            <button type="button" class="btn btn-danger" id="izzyTwoFactorConfirmReset"><i class="fas fa-redo-alt mr-1" aria-hidden="true"></i> Restablecer verificación</button>
        </div>
    </div></div>
</div>
