<script>
<?php
if(session_status()===PHP_SESSION_ACTIVE && !empty($_SESSION['users_id_sd']) && empty($_SESSION['csrf_izzy_document_share']))
    $_SESSION['csrf_izzy_document_share']=bin2hex(random_bytes(32));
?>
(function(){
    const token=<?php echo json_encode($_SESSION['csrf_izzy_document_share']??''); ?>;
    const endpoint=<?php echo json_encode(SERVERURL.'core/api/shareDocument.php'); ?>;
    if(!token)return;
    function request(data){
        return $.ajax({url:endpoint,method:'POST',dataType:'json',headers:{'X-CSRF-Token':token},data});
    }
    const autoEmail=<?php echo json_encode(!defined('IZZY_DOCUMENT_AUTO_EMAIL') || IZZY_DOCUMENT_AUTO_EMAIL); ?>;
    const emailEndpoints={
        factura: <?php echo json_encode(SERVERURL.'core/correo/sendFactura.php'); ?>,
        cotizacion: <?php echo json_encode(SERVERURL.'core/correo/sendCotizacion.php'); ?>
    };
    const emailPending=new Set();
    const issuedEmail=new Set();
    const sharePending=new Set();
    const errorMessage=xhr=>xhr.responseJSON?.message || 'No se pudo confirmar el envío.';

    async function email(document){
        if(!emailEndpoints[document.type] || !Number.isSafeInteger(document.id) || document.id<1)
            return {ok:false,message:'Documento inválido.'};
        const key=document.type+':'+document.id;
        if(emailPending.has(key))return {ok:false,message:'El correo ya se está enviando.'};
        emailPending.add(key);
        try {
            return await $.ajax({
                url:emailEndpoints[document.type],method:'POST',dataType:'json',
                headers:{'X-CSRF-Token':token},
                data:{[document.type==='factura'?'facturas_id':'cotizacion_id']:document.id,automatic:document.automatic?'1':'0'}
            });
        } catch(xhr) {
            return {ok:false,message:errorMessage(xhr)};
        } finally {
            emailPending.delete(key);
        }
    }
    function notifyEmail(result){
        if(result.skip)return;
        showNotify(result.ok?'success':'warning','Correo',result.message);
    }
    window.izzyEmailDocument=(type,id)=>email({type,id}).then(notifyEmail);

    async function send(document,both=false){
        const key=document.type+':'+document.id;
        if(sharePending.has(key))return;
        sharePending.add(key);
        try {
            let check;
            try {
                check=await request({...document,action:'check'});
            } catch(xhr) {
                check={available:false,message:errorMessage(xhr)};
            }
            if(!check.available){
                if(!both){showNotify('warning','WhatsApp',check.message);return;}
                const emailOnly=await swal({title:'WhatsApp no disponible',text:check.message+' ¿Desea enviar el correo?',
                    icon:'warning',buttons:['Cancelar','Enviar correo']});
                if(emailOnly)notifyEmail(await email(document));
                return;
            }
            const confirmed=await swal({
                title:both?'Enviar por correo y WhatsApp':'Enviar por WhatsApp',
                text:'Confirme que el cliente '+check.recipient+' autorizó recibir el enlace por WhatsApp.',
                icon:'info',buttons:['Cancelar','Confirmar y enviar'],closeOnClickOutside:false
            });
            if(!confirmed)return;
            const whatsapp=request({...document,action:'send',consent:'1',confirmation:check.confirmation}).then(
                response=>({ok:response.ok && response.available!==false,message:response.message}),
                xhr=>({ok:false,message:errorMessage(xhr)})
            );
            if(!both){
                const result=await whatsapp;
                showNotify(result.ok?'success':'warning','WhatsApp',result.message);
                return;
            }
            const [emailResult,whatsappResult]=await Promise.all([email(document),whatsapp]);
            showNotify(emailResult.ok && whatsappResult.ok?'success':'warning','Envío de documento',
                'Correo: '+emailResult.message+' · WhatsApp: '+whatsappResult.message);
        } finally {
            sharePending.delete(key);
        }
    }

    window.izzySendDocument=(type,id,view,both=false)=>send({type,id,view},both);
    window.izzyDocumentShareItems=(type,id,view)=>{
        id=Number(id);
        if(!Number.isSafeInteger(id)||id<1)return '';
        const attrs=' data-izzy-share-id="'+id+'" data-izzy-share-type="'+type+'" data-izzy-share-view="'+view+'"';
        const button=(icon,style,label,extra='')=>'<button type="button" class="dropdown-item accion-item table_reportes"'+attrs+extra+'><span class="accion-icon '+style+'"><i class="'+icon+'" aria-hidden="true"></i></span><span class="accion-label">'+label+'</span></button>';
        return button('fab fa-whatsapp','accion-icon-success','Enviar por WhatsApp')+
            button('fas fa-share-alt','accion-icon-primary','Enviar por ambos',' data-izzy-share-both="1"');
    };

    let offerGeneration=0;
    window.izzyOfferDocumentShare=(type,id,view)=>{
        id=Number(id);
        if(!Number.isSafeInteger(id)||id<1)return;
        const document={type,id,view};
        const key=type+':'+id;
        if(autoEmail && !issuedEmail.has(key)){
            issuedEmail.add(key);
            email({...document,automatic:true}).then(notifyEmail);
        }
        const generation=++offerGeneration;
        jQuery('#izzy-document-share-offer').remove();
        request({...document,action:'check'}).done(result=>{
            if(!result.available||generation!==offerGeneration)return;
            const offer=$('<aside id="izzy-document-share-offer" class="izzy-document-share-offer" aria-label="Compartir documento">');
            const open=$('<button type="button" class="izzy-button izzy-button--primary">')
                .append($('<i class="fab fa-whatsapp" aria-hidden="true">')).append(' Enviar por WhatsApp')
                .on('click',()=>send(document));
            const close=$('<button type="button" class="izzy-button" aria-label="Cerrar opción de compartir">')
                .append($('<i class="fas fa-times" aria-hidden="true">')).on('click',()=>offer.remove());
            offer.append(open,close).appendTo('body');
        });
    };
    $(document).on('click.izzyDocumentShare','[data-izzy-share-id]',function(event){
        event.preventDefault();
        window.izzySendDocument(this.dataset.izzyShareType,Number(this.dataset.izzyShareId),
            this.dataset.izzyShareView,this.dataset.izzyShareBoth==='1');
    });
})();


<?php
/*
 * Fallback seguro para variables usadas en los reportes IIS.
 * Evita warnings cuando configGenerales.php no dejó cargado $GLOBALS['SISTEMA_PRUEBA']
 * o $GLOBALS['db'] antes de imprimir este main.php.
 */
$IZZY_DB_JS = '';
if (isset($GLOBALS['db']) && trim((string)$GLOBALS['db']) !== '') {
    $IZZY_DB_JS = trim((string)$GLOBALS['db']);
} elseif (isset($_SESSION['db_cliente']) && trim((string)$_SESSION['db_cliente']) !== '') {
    $IZZY_DB_JS = trim((string)$_SESSION['db_cliente']);
} elseif (defined('DB_MAIN')) {
    $IZZY_DB_JS = DB_MAIN;
}

$IZZY_DB_MAIN_JS = defined('DB_MAIN') ? DB_MAIN : $IZZY_DB_JS;

$IZZY_SISTEMA_PRUEBA_JS = 'NO';
if (isset($GLOBALS['SISTEMA_PRUEBA']) && trim((string)$GLOBALS['SISTEMA_PRUEBA']) !== '') {
    $IZZY_SISTEMA_PRUEBA_JS = trim((string)$GLOBALS['SISTEMA_PRUEBA']);
} elseif (defined('SISTEMA_PRUEBA')) {
    $IZZY_SISTEMA_PRUEBA_JS = SISTEMA_PRUEBA;
}

$IZZY_DB_JS = htmlspecialchars((string)$IZZY_DB_JS, ENT_QUOTES, 'UTF-8');
$IZZY_DB_MAIN_JS = htmlspecialchars((string)$IZZY_DB_MAIN_JS, ENT_QUOTES, 'UTF-8');
$IZZY_SISTEMA_PRUEBA_JS = htmlspecialchars((string)$IZZY_SISTEMA_PRUEBA_JS, ENT_QUOTES, 'UTF-8');

$IZZY_MODO_SOLO_LECTURA_PAGO_JS =
    isset($_SESSION['modo_solo_lectura_pago']) && $_SESSION['modo_solo_lectura_pago'] === 'SI';

$IZZY_RUTA_ACTUAL_PAGO_JS = '';
if (isset($_GET['views'])) {
    $IZZY_RUTA_ACTUAL_PAGO_JS = trim((string)$_GET['views'], '/');
    $IZZY_RUTA_ACTUAL_PAGO_JS = explode('/', $IZZY_RUTA_ACTUAL_PAGO_JS)[0] ?? '';
}

$IZZY_RUTA_ACTUAL_PAGO_JS = htmlspecialchars((string)$IZZY_RUTA_ACTUAL_PAGO_JS, ENT_QUOTES, 'UTF-8');
?>

//main.php
var DB_MAIN = "<?php echo $IZZY_DB_MAIN_JS; ?>";

/*
 * Contexto ya disponible al renderizar PHP.
 * Los DataTables lo reutilizan sin hacer peticiones síncronas por cada fila.
 * No altera el flujo de inicio, los menús ni el navbar lateral.
 */
var IZZY_DB_ACTUAL = "<?php echo $IZZY_DB_JS; ?>";
var IZZY_PRIVILEGIO_USUARIO = <?php echo (int)($_SESSION['privilegio_id'] ?? $_SESSION['privilegio_sd'] ?? 0); ?>;

/* =========================================================
   IZZY | MODO CONSULTA POR PAGO PENDIENTE
   ---------------------------------------------------------
   El cliente puede consultar el sistema. DetallesFacturacion
   queda habilitado para consultar la deuda y, cuando exista,
   realizar el pago. Fuera de esa vista solo se bloquean
   acciones que modifican información.
   ========================================================= */
window.IZZY_MODO_SOLO_LECTURA_PAGO = <?php echo $IZZY_MODO_SOLO_LECTURA_PAGO_JS ? 'true' : 'false'; ?>;
window.IZZY_RUTA_ACTUAL_PAGO = "<?php echo $IZZY_RUTA_ACTUAL_PAGO_JS; ?>";

(function () {
    'use strict';

    if (!window.IZZY_MODO_SOLO_LECTURA_PAGO) {
        return;
    }

    var rutaActual = String(window.IZZY_RUTA_ACTUAL_PAGO || '').toLowerCase();
    var rutaFacturacionHabilitada = rutaActual === 'detallesfacturacion';
    var ultimoAviso = 0;

    window.IZZY_PAGO_RUTA_HABILITADA = rutaFacturacionHabilitada;

    function descripcionControl(el) {
        if (!el) return '';

        return [
            el.id || '',
            el.name || '',
            el.className || '',
            el.getAttribute ? (el.getAttribute('title') || '') : '',
            el.getAttribute ? (el.getAttribute('data-action') || '') : '',
            el.getAttribute ? (el.getAttribute('data-accion') || '') : '',
            el.textContent || '',
            el.value || ''
        ].join(' ').toLowerCase().replace(/\s+/g, ' ').trim();
    }

    function formularioEsConsulta(form) {
        if (!form) return false;

        var texto = [
            form.id || '',
            form.name || '',
            form.className || '',
            form.getAttribute('action') || ''
        ].join(' ').toLowerCase();

        if (/(buscar|search|filtro|filter|consulta|consultar|listar|listado|historial|reporte|report|export)/i.test(texto)) {
            return true;
        }

        var submits = form.querySelectorAll('button:not([type]), button[type="submit"], input[type="submit"]');
        for (var i = 0; i < submits.length; i++) {
            if (controlEsSoloConsulta(submits[i])) {
                return true;
            }
        }

        return false;
    }

    function controlEsSoloConsulta(el) {
        var texto = descripcionControl(el);

        return /(excel|pdf|imprimir|print|descargar|download|export|buscar|search|filtrar|filtro|filter|actualizar|refrescar|reconsultar|ver detalle|detalle|miniatura|mostrar|ocultar|inicio|anterior|siguiente|final|pagin|cerrar modal)/i.test(texto);
    }

    function controlEsMutacion(el) {
        if (!el || rutaFacturacionHabilitada) return false;
        // Las opciones de la confirmación de cierre de sesión NO modifican
        // datos del negocio. No deshabilitar Aceptar ni Cancelar.
        if (window.IZZY_LOGOUT_CONFIRMACION_ACTIVA && el.closest && el.closest('.swal-modal')) return false;
        if (el.closest && el.closest('[data-izzy-payment-readonly-allowed="1"]')) return false;
        if (controlEsSoloConsulta(el)) return false;

        var texto = descripcionControl(el);
        var mutacion = /(crear|nuevo|nueva|ingresar|guardar|registrar|editar|eliminar|borrar|anular|pagar|abonar|retirar|reintegrar|reorganizar|asignar|desvincular|regenerar|procesar|confirmar|finalizar|despachar|devolver|aprobar|rechazar|enviar|subir|cargar archivo|importar|duplicar|activar|desactivar|agregar|quitar|emitir|facturar)/i;

        if (mutacion.test(texto)) {
            return true;
        }

        var tag = String(el.tagName || '').toLowerCase();
        var tipo = String(el.type || '').toLowerCase();

        if ((tag === 'button' || tag === 'input') && tipo === 'submit') {
            return !formularioEsConsulta(el.form || (el.closest ? el.closest('form') : null));
        }

        return false;
    }

    function marcarControl(el) {
        if (!controlEsMutacion(el)) return;
        if (el.getAttribute('data-izzy-payment-readonly-disabled') === '1') return;

        el.setAttribute('data-izzy-payment-readonly-disabled', '1');
        el.classList.add('izzy-payment-readonly-disabled');
        el.setAttribute('title', 'Disponible al regularizar el pago.');

        if ('disabled' in el) {
            el.disabled = true;
        } else {
            el.setAttribute('aria-disabled', 'true');
            el.setAttribute('tabindex', '-1');
        }
    }

    function aplicarModoConsulta(root) {
        if (rutaFacturacionHabilitada) return;

        var scope = root && root.querySelectorAll ? root : document;
        var selector = 'button, input[type="submit"], input[type="button"], a.btn, a.dropdown-item, [role="button"], .accion-item';

        if (scope.matches && scope.matches(selector)) {
            marcarControl(scope);
        }

        scope.querySelectorAll(selector).forEach(marcarControl);
    }

    function avisarModoConsulta() {
        var ahora = Date.now();
        if (ahora - ultimoAviso < 1200) return;
        ultimoAviso = ahora;

        if (typeof window.showNotify === 'function') {
            window.showNotify(
                'warning',
                'Modo consulta',
                'La cuenta tiene un pago pendiente. Puede consultar el sistema y gestionar la factura desde Detalles de Facturación.'
            );
        }
    }

    document.addEventListener('click', function (e) {
        if (rutaFacturacionHabilitada) return;

        var el = e.target && e.target.closest
            ? e.target.closest('button, input[type="submit"], input[type="button"], a.btn, a.dropdown-item, [role="button"], .accion-item')
            : null;

        if (!el || !controlEsMutacion(el)) return;

        e.preventDefault();
        e.stopImmediatePropagation();
        avisarModoConsulta();
    }, true);

    document.addEventListener('submit', function (e) {
        if (rutaFacturacionHabilitada) return;
        if (formularioEsConsulta(e.target)) return;

        e.preventDefault();
        e.stopImmediatePropagation();
        avisarModoConsulta();
    }, true);

    function iniciarProteccion() {
        if (!document.body) return;

        document.body.classList.add('izzy-payment-readonly');
        aplicarModoConsulta(document);

        if (!rutaFacturacionHabilitada && typeof MutationObserver !== 'undefined') {
            var observer = new MutationObserver(function (mutations) {
                mutations.forEach(function (mutation) {
                    Array.prototype.forEach.call(mutation.addedNodes || [], function (node) {
                        if (node && node.nodeType === 1) {
                            aplicarModoConsulta(node);
                        }
                    });
                });
            });

            observer.observe(document.body, { childList: true, subtree: true });
            window.IZZY_PAGO_READONLY_OBSERVER = observer;
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarProteccion, { once: true });
    } else {
        iniciarProteccion();
    }
})();

const izzyPermisosIniciales = izzyParseJsonSeguro(document.getElementById('izzy-permisos-vista')?.textContent, null);
let izzyPermisosVista = izzyPermisosIniciales;
window.izzyContextoPermisos = izzyPermisosVista?.context || '';
const izzyConsultasPermisos = new Map();
var izzyProgramaPuntosPromise = null;
var izzyPrivilegioUsuarioPromise = null;

var izzyPdfCargaTimer = null;
var izzyPdfCargaInterval = null;
var izzyPdfCargaInicio = 0;

/* =========================================================
   IZZY | CARGA GLOBAL DE PDF
   ---------------------------------------------------------
   El indicador de proceso es INDEPENDIENTE del modal del visor.
   El modal PDF se abre únicamente cuando el documento ya existe.
   Así no se toca el iframe ni se altera el flujo de pdfMake.
   ========================================================= */
function izzyPdfCargaObtenerUI() {
    var $loading = $('#izzy_pdf_generando_global');

    if (!$loading.length) {
        $loading = $(
            '<div id="izzy_pdf_generando_global" ' +
                'class="d-flex align-items-center justify-content-center">' +
                '<div class="izzy-pdf-loading-card text-center">' +
                    '<div class="spinner-border text-info mb-3" role="status" aria-hidden="true"></div>' +
                    '<strong class="izzy-pdf-loading-title d-block">Generando PDF...</strong>' +
                    '<span class="izzy-pdf-loading-text d-block mt-1">Preparando el documento.</span>' +
                '</div>' +
            '</div>'
        );

        $loading.css({
            position: 'fixed',
            top: 0,
            right: 0,
            bottom: 0,
            left: 0,
            zIndex: 20000,
            background: 'rgba(15, 23, 42, .42)',
            padding: '20px'
        });

        $loading.find('.izzy-pdf-loading-card').css({
            width: 'min(420px, calc(100vw - 32px))',
            padding: '26px 24px',
            borderRadius: '14px',
            background: '#FFFFFF',
            boxShadow: '0 22px 60px rgba(15, 23, 42, .24)',
            color: '#253858'
        });

        $loading.find('.izzy-pdf-loading-title').css({
            fontSize: '15px',
            color: '#17324D'
        });

        $loading.find('.izzy-pdf-loading-text').css({
            fontSize: '13px',
            color: '#6B778C',
            lineHeight: '1.45'
        });

        $('body').append($loading);
    }

    return $loading;
}

window.mostrarCargaPdfPublico = function(titulo, mensaje) {
    var $loading = izzyPdfCargaObtenerUI();

    if (!$loading.length) {
        return false;
    }

    if (izzyPdfCargaTimer) {
        clearTimeout(izzyPdfCargaTimer);
        izzyPdfCargaTimer = null;
    }

    if (izzyPdfCargaInterval) {
        clearInterval(izzyPdfCargaInterval);
        izzyPdfCargaInterval = null;
    }

    var mensajeBase = mensaje || 'Preparando el documento. Espere un momento...';

    $loading.find('.izzy-pdf-loading-title')
        .text(titulo ? 'Generando ' + titulo + '...' : 'Generando PDF...');

    $loading.find('.izzy-pdf-loading-text')
        .text(mensajeBase);

    izzyPdfCargaInicio = Date.now();

    izzyPdfCargaInterval = setInterval(function() {
        var segundos = Math.max(
            0,
            Math.floor((Date.now() - izzyPdfCargaInicio) / 1000)
        );

        var texto = mensajeBase + ' • ' + segundos + ' s';

        if (segundos >= 30) {
            texto += ' • El reporte es grande; continúo procesándolo.';
        }

        if (segundos >= 60) {
            texto += ' • Está tardando más de lo normal.';
        }

        $loading.find('.izzy-pdf-loading-text').text(texto);
    }, 1000);

    $loading.stop(true, true).fadeIn(120);

    return true;
};

window.actualizarCargaPdfPublico = function(titulo, mensaje) {
    var $loading = izzyPdfCargaObtenerUI();

    if (!$loading.length) {
        return false;
    }

    if (titulo) {
        $loading.find('.izzy-pdf-loading-title').text(titulo);
    }

    if (mensaje) {
        $loading.find('.izzy-pdf-loading-text').text(mensaje);
    }

    return true;
};

window.ocultarCargaPdfPublico = function() {
    if (izzyPdfCargaTimer) {
        clearTimeout(izzyPdfCargaTimer);
        izzyPdfCargaTimer = null;
    }

    if (izzyPdfCargaInterval) {
        clearInterval(izzyPdfCargaInterval);
        izzyPdfCargaInterval = null;
    }

    izzyPdfCargaInicio = 0;

    /*
     * Ocultado inmediato: abrir el visor PDF puede ocupar el hilo de
     * renderizado y dejar una animación fadeOut pendiente en pantalla.
     */
    $('#izzy_pdf_generando_global')
        .stop(true, true)
        .hide();

    return true;
};

window.finalizarCargaPdfPublico = function(delay) {
    var espera = parseInt(delay, 10);

    if (isNaN(espera) || espera < 0) {
        espera = 0;
    }

    if (izzyPdfCargaTimer) {
        clearTimeout(izzyPdfCargaTimer);
    }

    izzyPdfCargaTimer = setTimeout(function() {
        window.ocultarCargaPdfPublico();
    }, espera);
};


function izzyParseJsonSeguro(valor, respaldo) {
    if (valor !== null && typeof valor === 'object') {
        return valor;
    }

    try {
        return JSON.parse(valor || '');
    } catch (error) {
        return respaldo;
    }
}

function consultarPermisosTipo(tipo) {
    if (!tipo) return $.Deferred().resolve([]).promise();
    if (tipo === izzyPermisosVista?.type) return $.Deferred().resolve(izzyPermisosVista.actions).promise();
    if (izzyConsultasPermisos.has(tipo)) return izzyConsultasPermisos.get(tipo);
    const solicitud = $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/getTipoUsuarioAccesos.php',
        dataType: 'json',
        data: {permisos_tipo_user_id: tipo},
        timeout: 12000
    }).always(() => izzyConsultasPermisos.delete(tipo));
    izzyConsultasPermisos.set(tipo, solicitud);
    return solicitud;
}

function aplicarPermisosDataTablesAsync() {
    return consultarPermisosTipo(getPrivilegioTipoUsuario()).then(function(permisos) {
        permisos.forEach(function(permiso) {
            var clasePermiso = String(permiso.tipo_permiso || '');
            if (!clasePermiso) return;

            var habilitado = Number(permiso.estado) === 1;

            $('.' + clasePermiso)
                .toggle(habilitado)
                .prop('disabled', !habilitado);

            $('.table_' + clasePermiso)
                .toggle(habilitado)
                .prop('disabled', !habilitado);
        });
    }).catch(function(error) {
        console.error('No se pudieron aplicar los permisos de formularios/DataTables.', error);
    });
}

function obtenerProgramaPuntosAsync() {
    if (!izzyProgramaPuntosPromise) {
        izzyProgramaPuntosPromise = $.ajax({
            url: '<?php echo SERVERURL;?>core/programaPuntos/verificarProgramaPuntos.php',
            type: 'POST',
            dataType: 'json',
            timeout: 30000
        }).then(function(response) {
            return Boolean(response && response.mostrar_puntos);
        }).catch(function(error) {
            izzyProgramaPuntosPromise = null;
            console.error('No se pudo verificar el programa de puntos.', error);
            return false;
        });
    }

    return izzyProgramaPuntosPromise;
}

// LLAMAMOS EL MÉTODO QUE IDENTIFICA EL USUARIO QUE HA INICIADO SESIÓN
getUserSessionStart();
// LLAMAMOS LOS MÉTODOS CORRESPONDIENTES A LOS MENÚS
// getImagenHeader();
if (!document.body.classList.contains('izzy-experiencia-pos')) {
    getPlanes();
    getSistemas();
}

const izzyArranqueRestaurante = document.body.classList.contains("vista-facturacion-restaurante");
if (!izzyArranqueRestaurante) {
    getCollaboradoresModalPagoFacturas();
}

// LLAMAMOS LOS MÉTODOS QUE OBTIENEN LOS PERMISOS DE LOS USUARIOS PARA LOS ACCESOS
// Se resuelven de forma asíncrona y cacheada para NO bloquear el hilo principal.
aplicarPermisosDataTablesAsync();

let izzyCargaOpcionesProducto;
function izzyOpcionesInicialesProducto() {
    return izzyCargaOpcionesProducto ??= Promise.allSettled([
        getAlmacen(), getMedida(), getTipoProducto(), getEmpresaProductos(), getProductos(), getCategoriaProductos()
    ]);
}
if (!izzyArranqueRestaurante) {
    izzyOpcionesInicialesProducto();
    getEmpresaColaboradores();
    getPuestoColaboradores();
    getCollaboradoresModalPagoFacturasCompras();
    getClientesCXC();
    getProveedoresCXP();
}


/* =========================================================
   IZZY | SELECT2 GLOBAL
   TODOS los select se gestionan con Select2 desde main.php.
   ========================================================= */
function izzySelect2EsPageSize($select) {
    var id = String($select.attr('id') || '');
    return /(?:PageSize|page_size)$/i.test(id) || $select.is('.fm-page-size-select, [data-izzy-page-size], .dataTable_length select, .dt-length select');
}

function izzySelect2Placeholder($select) {
    return $select.attr('data-placeholder')
        || $select.find('option[value=""]').first().text().trim()
        || $select.attr('title')
        || $select.attr('placeholder')
        || 'Seleccione';
}


/* =========================================================
   IZZY | SELECT2 - NORMALIZACIÓN ÚNICA
   Limpia estructuras visuales antiguas si quedaron montadas
   y mantiene un solo control Select2 por <select>.
   ========================================================= */
function izzySelect2LimpiarEstructuraAnterior($select) {
    if (!$select || !$select.length || !$select.is('select')) {
        return;
    }

    var $parent = $select.parent();
    var parentClass = String($parent.attr('class') || '').toLowerCase();

    if (
        $parent.is('div') &&
        parentClass.indexOf('dropdown') !== -1 &&
        parentClass.indexOf('select') !== -1 &&
        $parent.children('select').length === 1 &&
        $parent.children('button.dropdown-toggle').length &&
        $parent.children('.dropdown-menu').length
    ) {
        $select.insertBefore($parent);
        $parent.remove();
    }

    var classes = String($select.attr('class') || '')
        .split(/\s+/)
        .filter(function (className) {
            if (!className) {
                return false;
            }

            var normalized = className.toLowerCase();

            return (
                normalized.indexOf('pick' + 'er') === -1 &&
                normalized !== 'bs-select-hidden'
            );
        });

    if (classes.indexOf('izzy-select2') === -1) {
        classes.push('izzy-select2');
    }

    $select.attr('class', classes.join(' '));

    if ($select.attr('tabindex') === '-98') {
        $select.removeAttr('tabindex');
    }
}

if (window.jQuery && typeof $.fn.izzySelect2Bridge !== 'function') {
    $.fn.izzySelect2Bridge = function (action, value) {
        var $collection = this;

        if (action === 'val') {
            if (arguments.length > 1) {
                izzyInitSelect2($collection);
                $collection.val(value);
                izzyRefreshSelect2($collection);
                return $collection;
            }

            return $collection.val();
        }

        if (action === 'destroy') {
            $collection.each(function () {
                var $select = $(this);

                if (
                    $select.is('select') &&
                    typeof $.fn.select2 === 'function' &&
                    $select.hasClass('select2-hidden-accessible')
                ) {
                    $select.select2('destroy');
                }
            });

            return $collection;
        }

        if (action === 'toggle') {
            $collection.each(function () {
                var $select = $(this);

                izzyInitSelect2($select);

                if (
                    typeof $.fn.select2 === 'function' &&
                    $select.hasClass('select2-hidden-accessible')
                ) {
                    $select.select2('open');
                } else {
                    $select.trigger('focus');
                }
            });

            return $collection;
        }

        $collection.each(function () {
            var $select = $(this);

            if (!$select.is('select')) {
                return;
            }

            izzyInitSelect2($select);
            $select.trigger('change.select2');
        });

        return $collection;
    };
}

function izzyInitSelect2(target) {
    if (!window.jQuery || !$.fn || typeof $.fn.select2 !== 'function') {
        return;
    }

    var $selects = target && target.jquery ? target : $(target || 'select');

    $selects.each(function () {
        var $select = $(this);

        if (!$select.is('select') || $select.is('[data-izzy-native-select]')) {
            return;
        }

        izzySelect2LimpiarEstructuraAnterior($select);

        var inicializado = $select.hasClass('select2-hidden-accessible');
        var esPageSize = izzySelect2EsPageSize($select);
        var select = this;
        var admiteVacio = !esPageSize && !select.multiple && $select.attr('data-no-empty-option') !== '1';
        if (admiteVacio) {
            var seleccion = select.options[select.selectedIndex];
            var vacio = Array.from(select.options).find(function (opcion) {
                return opcion.value === '';
            });
            if (vacio !== select.options[0] || !vacio) {
                // Si ya existe un Select2, conserva la selección al reponer opciones por AJAX.
                var predeterminado = seleccion && (inicializado || seleccion.defaultSelected || select.selectedIndex > 0);
                vacio = vacio || new Option('', '');
                select.prepend(vacio);
                (predeterminado ? seleccion : vacio).selected = true;
                if (inicializado) $select.trigger('change.select2');
            }
        }

        if (inicializado) {
            return;
        }

        var $modal = $select.closest('.modal, dialog');

        var config = {
            width: esPageSize ? '72px' : '100%',
            minimumResultsForSearch: 0,
            allowClear: false,
            language: {
                noResults: function () { return 'No se encontraron resultados'; },
                searching: function () { return 'Buscando...'; },
                inputTooShort: function () { return 'Escriba para buscar'; }
            }
        };

        if (admiteVacio) {
            // El adaptador base mantiene la opción vacía elegible en la lista.
            config.placeholder = izzySelect2Placeholder($select);
            config.resultsAdapter = $.fn.select2.amd.require('select2/results');
            config.templateResult = function (opcion) {
                return opcion.id === '' && !String(opcion.text || '').trim() ? 'Sin selección' : opcion.text;
            };
        } else if (select.multiple) {
            config.placeholder = izzySelect2Placeholder($select);
        }

        if ($modal.length) {
            config.dropdownParent = $modal;
        }

        const richType = $select.attr('data-izzy-rich-select');
        const commercialIcon = {empresa:'building', 'plan-comercial':'layer-group', modalidad:'sliders-h'}[richType];
        if (commercialIcon) {
            const render = (option, mark) => {
                const row = $('<span class="izzy-rich-option izzy-commercial-option">');
                if (option.id) $('<i class="fas" aria-hidden="true">').addClass('fa-' + commercialIcon).appendTo(row);
                $('<span>').text(option.text || '').appendTo(row);
                if (mark) $('<i class="fas fa-check izzy-rich-selected" aria-hidden="true">').appendTo(row);
                return row;
            };
            config.templateResult = option => render(option, true);
            config.templateSelection = option => render(option, false);
            $select.on('select2:open.izzyRich', function () {
                $(this).data('select2').$dropdown.addClass('izzy-rich-dropdown');
            });
        }
        if (richType === 'plan') {
            const icons = {emprendedor:'rocket', basico:'layer-group', regular:'chart-bar', estandar:'cubes', premium:'gem', gratis:'gift', izzy:'cloud'};
            config.templateResult = option => {
                const label = String(option.text || '').trim() || 'Sin selección';
                const key = label.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
                const row = $('<span class="izzy-rich-option">');
                $('<i class="fas" aria-hidden="true">').addClass('fa-' + (icons[key] || (option.id ? 'layer-group' : 'ban'))).appendTo(row);
                $('<strong>').text(label).appendTo(row);
                $('<i class="fas fa-check izzy-rich-selected" aria-hidden="true">').appendTo(row);
                return row;
            };
            $select.on('select2:open.izzyRich', function () {
                const instance = $(this).data('select2');
                instance.$dropdown.addClass('izzy-rich-dropdown');
                instance.$dropdown.find('.select2-search__field').attr({placeholder:'Buscar plan…','aria-label':'Buscar plan'});
            });
        }

        $select.select2(config);

        if (esPageSize) $select.next('.select2-container').addClass('izzy-page-size');
    });
}

function izzyRefreshSelect2(target) {
    if (!window.jQuery || !$.fn || typeof $.fn.select2 !== 'function') {
        return;
    }

    var $selects = target && target.jquery ? target : $(target);

    $selects.each(function () {
        var $select = $(this);

        if (!$select.is('select')) {
            return;
        }

        izzyInitSelect2($select);
        $select.trigger('change.select2');
    });
}

function izzySetSelect2Value(target, value) {
    if (!window.jQuery) {
        return;
    }

    var $selects = target && target.jquery ? target : $(target);

    $selects.each(function () {
        var $select = $(this);

        if (!$select.is('select')) {
            return;
        }

        izzyInitSelect2($select);
        $select.val(value);
        $select.trigger('change.select2');
    });
}

function izzyReponerOpcionesSelect2(selector, html) {
    var $select = $(selector);
    var valor = $select.val();
    $select.html(html);
    izzySetSelect2Value($select, valor || '');
}

// Una etiqueta envolvente puede reenviar el clic al select nativo oculto.
document.addEventListener('click', function (event) {
    var select = event.target.closest('select.select2-hidden-accessible');
    if (select) {
        event.preventDefault();
        if (!select.disabled) $(select).select2('open');
        return;
    }

    var selection = event.target.closest('.select2-selection');
    var label = selection && selection.closest('label');
    if (label && label.control && label.control.matches('select.select2-hidden-accessible')) {
        event.preventDefault();
    }
}, true);

$(document)
    .off('show.bs.modal.izzySelect2')
    .on('show.bs.modal.izzySelect2', '.modal', function () {
        izzyInitSelect2($(this).find('select'));
        izzyRefreshSelect2($(this).find('select'));
    });

(function () {
    if (typeof MutationObserver === 'undefined') {
        return;
    }

    var observer = new MutationObserver(function (mutations) {
        mutations.forEach(function (mutation) {
            var select = mutation.target.nodeType === 1 && mutation.target.closest('select');
            if (select) izzyInitSelect2($(select));

            $(mutation.addedNodes || []).each(function () {
                var $node = $(this);

                if ($node.is('select')) {
                    izzyInitSelect2($node);
                }

                if ($node.find) {
                    izzyInitSelect2($node.find('select'));
                }
            });
        });
    });

    $(function () {
        izzyInitSelect2($('select'));

        if (document.body) {
            observer.observe(document.body, {
                childList: true,
                subtree: true
            });
        }
    });
})();


/* =========================================================
   IZZY | XLSX - BORDES COMPLETOS
   Refuerza los estilos existentes y completa los rangos
   combinados sin alterar datos, columnas, filtros ni valores.
   ========================================================= */
if (typeof window.izzyExcelBordesEstilos !== 'function') {
    window.izzyExcelBordesEstilos = function (xmlTexto) {
        if (
            !xmlTexto ||
            typeof DOMParser === 'undefined' ||
            typeof XMLSerializer === 'undefined'
        ) {
            return xmlTexto;
        }

        try {
            var declaration = '';
            var declarationMatch = String(xmlTexto).match(
                /^\s*(<\?xml[^>]*\?>)/
            );

            if (declarationMatch) {
                declaration = declarationMatch[1];
            }

            var parser = new DOMParser();
            var documentXml = parser.parseFromString(
                String(xmlTexto),
                'application/xml'
            );

            if (documentXml.getElementsByTagName('parsererror').length) {
                return xmlTexto;
            }

            var borders = documentXml.getElementsByTagName('borders')[0];
            var cellXfs = documentXml.getElementsByTagName('cellXfs')[0];

            if (!borders || !cellXfs) {
                return xmlTexto;
            }

            var borderNodes = borders.getElementsByTagName('border');
            var fullBorderId = -1;

            function sideIsComplete(border, tagName) {
                var side = border.getElementsByTagName(tagName)[0];

                return !!(
                    side &&
                    side.getAttribute('style') &&
                    side.getElementsByTagName('color').length
                );
            }

            for (var i = 0; i < borderNodes.length; i++) {
                if (
                    sideIsComplete(borderNodes[i], 'left') &&
                    sideIsComplete(borderNodes[i], 'right') &&
                    sideIsComplete(borderNodes[i], 'top') &&
                    sideIsComplete(borderNodes[i], 'bottom')
                ) {
                    fullBorderId = i;
                    break;
                }
            }

            if (fullBorderId < 0) {
                return xmlTexto;
            }

            var xfs = cellXfs.getElementsByTagName('xf');

            for (var j = 0; j < xfs.length; j++) {
                xfs[j].setAttribute(
                    'borderId',
                    String(fullBorderId)
                );
                xfs[j].setAttribute('applyBorder', '1');
            }

            var serialized =
                new XMLSerializer().serializeToString(
                    documentXml.documentElement
                );

            return declaration
                ? declaration + serialized
                : serialized;
        } catch (error) {
            console.error(
                'No se pudieron reforzar los bordes del XLSX:',
                error
            );

            return xmlTexto;
        }
    };
}

if (typeof window.izzyExcelBordesHoja !== 'function') {
    window.izzyExcelBordesHoja = function (xmlTexto) {
        if (
            !xmlTexto ||
            typeof DOMParser === 'undefined' ||
            typeof XMLSerializer === 'undefined'
        ) {
            return xmlTexto;
        }

        try {
            var declaration = '';
            var declarationMatch = String(xmlTexto).match(
                /^\s*(<\?xml[^>]*\?>)/
            );

            if (declarationMatch) {
                declaration = declarationMatch[1];
            }

            var parser = new DOMParser();
            var documentXml = parser.parseFromString(
                String(xmlTexto),
                'application/xml'
            );

            if (documentXml.getElementsByTagName('parsererror').length) {
                return xmlTexto;
            }

            var namespaceUri =
                documentXml.documentElement.namespaceURI ||
                'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

            var sheetData =
                documentXml.getElementsByTagName('sheetData')[0];

            var mergeCells =
                documentXml.getElementsByTagName('mergeCells')[0];

            if (!sheetData || !mergeCells) {
                return xmlTexto;
            }

            function columnNumber(letters) {
                var total = 0;
                var text = String(letters || '').toUpperCase();

                for (var i = 0; i < text.length; i++) {
                    total =
                        (total * 26) +
                        (text.charCodeAt(i) - 64);
                }

                return total;
            }

            function columnLetters(number) {
                var result = '';
                var n = number;

                while (n > 0) {
                    var rest = (n - 1) % 26;
                    result =
                        String.fromCharCode(65 + rest) +
                        result;
                    n = Math.floor((n - 1) / 26);
                }

                return result;
            }

            function parseRef(ref) {
                var match = String(ref || '').match(
                    /^([A-Z]+)(\d+)$/
                );

                if (!match) {
                    return null;
                }

                return {
                    col: columnNumber(match[1]),
                    row: parseInt(match[2], 10)
                };
            }

            function getRow(rowNumber) {
                var rows = sheetData.getElementsByTagName('row');

                for (var i = 0; i < rows.length; i++) {
                    if (
                        parseInt(rows[i].getAttribute('r'), 10) ===
                        rowNumber
                    ) {
                        return rows[i];
                    }
                }

                var newRow = documentXml.createElementNS(
                    namespaceUri,
                    'row'
                );

                newRow.setAttribute('r', String(rowNumber));

                var inserted = false;

                for (var j = 0; j < rows.length; j++) {
                    var current = parseInt(
                        rows[j].getAttribute('r'),
                        10
                    );

                    if (current > rowNumber) {
                        sheetData.insertBefore(newRow, rows[j]);
                        inserted = true;
                        break;
                    }
                }

                if (!inserted) {
                    sheetData.appendChild(newRow);
                }

                return newRow;
            }

            function getCell(row, reference) {
                var cells = row.getElementsByTagName('c');

                for (var i = 0; i < cells.length; i++) {
                    if (cells[i].getAttribute('r') === reference) {
                        return cells[i];
                    }
                }

                return null;
            }

            function insertCell(row, cell, column) {
                var cells = row.getElementsByTagName('c');

                for (var i = 0; i < cells.length; i++) {
                    var currentRef = parseRef(
                        cells[i].getAttribute('r')
                    );

                    if (
                        currentRef &&
                        currentRef.col > column
                    ) {
                        row.insertBefore(cell, cells[i]);
                        return;
                    }
                }

                row.appendChild(cell);
            }

            var merges = Array.prototype.slice.call(
                mergeCells.getElementsByTagName('mergeCell')
            );

            merges.forEach(function (merge) {
                var reference = merge.getAttribute('ref') || '';
                var parts = reference.split(':');

                if (parts.length !== 2) {
                    return;
                }

                var start = parseRef(parts[0]);
                var end = parseRef(parts[1]);

                if (!start || !end) {
                    return;
                }

                if (
                    start.col === end.col &&
                    start.row === end.row
                ) {
                    mergeCells.removeChild(merge);
                    return;
                }

                var startRow = getRow(start.row);
                var startCell = getCell(
                    startRow,
                    columnLetters(start.col) + start.row
                );

                if (!startCell) {
                    return;
                }

                var style = startCell.getAttribute('s');

                for (
                    var rowNumber = start.row;
                    rowNumber <= end.row;
                    rowNumber++
                ) {
                    var row = getRow(rowNumber);

                    for (
                        var columnNumberValue = start.col;
                        columnNumberValue <= end.col;
                        columnNumberValue++
                    ) {
                        var cellRef =
                            columnLetters(columnNumberValue) +
                            rowNumber;

                        var cell = getCell(row, cellRef);

                        if (!cell) {
                            cell = documentXml.createElementNS(
                                namespaceUri,
                                'c'
                            );

                            cell.setAttribute('r', cellRef);

                            insertCell(
                                row,
                                cell,
                                columnNumberValue
                            );
                        }

                        if (
                            style !== null &&
                            style !== ''
                        ) {
                            cell.setAttribute('s', style);
                        }
                    }
                }
            });

            mergeCells.setAttribute(
                'count',
                String(
                    mergeCells
                        .getElementsByTagName('mergeCell')
                        .length
                )
            );

            var serialized =
                new XMLSerializer().serializeToString(
                    documentXml.documentElement
                );

            return declaration
                ? declaration + serialized
                : serialized;
        } catch (error) {
            console.error(
                'No se pudieron completar los bordes combinados del XLSX:',
                error
            );

            return xmlTexto;
        }
    };
}

function init() {
  // TODOS los select usan Select2.
  izzyInitSelect2($('select'));

  if (window.jQuery && $.fn && $.fn.tooltip) {
    $('[data-toggle="tooltip"]').tooltip();
  }

  // Pagar Proveedores > Pendientes por defecto.
  var $estadoPP = $('#form_main_pagar_proveedores #pagar_proveedores_estado');
  if ($estadoPP.length) {
    izzySetSelect2Value($estadoPP, '1');
  }

  // Cuentas por Cobrar Clientes > Pendientes por defecto.
  var $estadoCXC = $('#form_main_cobrar_clientes #main_cobrar_clientes_estado');
  if ($estadoCXC.length) {
    izzySetSelect2Value($estadoCXC, '1');
  }

  aplicar();
}

// Ejecutar al cargar
if (!izzyPermisosIniciales) actualizarPermisos();
document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible' && document.body.hasAttribute('data-pos-navegacion')) {
        actualizarPermisos();
    }
});

// Actualizar permisos cada 5 minutos
setInterval(actualizarPermisos, 300000); // 300000 ms = 5 minutos

let tiempoRestante = 0;

async function mostrarNotificacionRenovacion(tiempoRestante) {
    return new Promise((resolve) => {
        swal({
            title: "Renovar Sesión",
            text: `Tu sesión está a punto de vencer. Tiempo restante: ${tiempoRestante} minutos. ¿Deseas renovarla?`,
            icon: "info",
            buttons: {
                cancel: "Cancelar",
                confirm: {
                    text: "Renovar",
                    closeModal: false,
                },
            },
            closeOnEsc: false,
            closeOnClickOutside: false            
        }).then(async (value) => {
            if (value) {
                await renovarSesion();
            }
            resolve(value);
        });
    });
}

async function renovarSesion() {
    try {
        const response = await fetch('<?php echo SERVERURL;?>core/renovar_sesion.php', {
            method:'POST', credentials:'same-origin',
            headers:{'X-Izzy-Activity':document.body.dataset.sessionActivityToken || ''}
        });
        const data = await response.json();

        if (data.success) {
            // La renovación fue exitosa, actualizar el tiempo restante
            tiempoRestante = data.tiempoSesion;
            // Mostrar notificación de éxito
            await showNotify('success', 'Sesión renovada', 'Tu sesión ha sido renovada exitosamente');
            return true;
        } else {
            // Mostrar notificación de error
            await showNotify('error', 'Error', 'No se pudo renovar la sesión: ' + (data.message || 'Error desconocido'));
            return false;
        }
    } catch (error) {        
        await showNotify('error', 'Error', 'No se pudo conectar al servidor para renovar la sesión');
        return false;
    }
}

async function mostrarNotificacionExpiracion() {
    swal({
        title: "Sesión Expirada",
        text: "Su sesión ha expirado. Serás redirigido a la página de inicio de sesión.",
        icon: "warning",
        buttons: {
            confirm: {
                text: "Aceptar",
                closeModal: false,
            },
        },
        dangerMode: true,
        closeOnEsc: false,
        closeOnClickOutside: false        
    }).then(async () => {
        // Actualizar la bitácora antes de redirigir
        await actualizarBitacora();
        // Redirigir al usuario a la página de inicio de sesión
        window.location.href = '<?php echo SERVERURL;?>';
    });
}

async function actualizarBitacora() {
    try {
        const codigo_bitacora = localStorage.getItem('codigo_bitacora_sd');
        const hora_salida = new Date().toLocaleTimeString();
        
        const response = await $.ajax({
            url: '<?php echo SERVERURL; ?>core/actualizarBitacora.php',
            type: 'POST',
            data: {
                codigo_bitacora: codigo_bitacora,
                hora_salida: hora_salida
            },
            dataType: 'json'
        });

        if (!response.success) {            
            await showNotify('warning', 'Advertencia', 'No se pudo actualizar el registro de la bitácora');
        }
    } catch (error) {        
        await showNotify('error', 'Error', 'Error al intentar actualizar la bitácora');
    }
}

async function validarSesion() {
    const response = await fetch('<?php echo SERVERURL;?>core/verificar_sesion.php');
    const data = await response.json();

    if (data.estado === 'expired') {
        mostrarNotificacionExpiracion();
    } else if (data.estado === 'show_notification') {
        await mostrarNotificacionRenovacion(data.tiempoRestante);
    }
}

// Permisos de presentación para listados y formularios existentes.
function aplicarPermisosTipo(privilegio, prefijo = '', accion = null) {
    return consultarPermisosTipo(privilegio).done(function (filas) {
        for (const {tipo_permiso: clase, estado} of filas) {
            if (!clase) continue;
            const habilitado = Number(estado) === 1 && (accion === null || accion === clase);
            $('.' + $.escapeSelector(prefijo + clase))
                .attr('style', habilitado ? '' : 'display: none;')
                .prop('disabled', !habilitado);
        }
    });
}

function getPermisosTipoUsuarioAccesosTable(privilegio) {
    return aplicarPermisosTipo(privilegio, 'table_');
}

function getPermisosTipoUsuarioAccesosForms(privilegio) {
    return aplicarPermisosTipo(privilegio);
}

function getPermisosTipoUsuarioAccesosTableAccion(privilegio, tipo) {
    return aplicarPermisosTipo(privilegio, '', tipo);
}

function manejarSesionExpiradaPermisos() {
    swal({
        title: "⏳ Sesión Expirada",
        text: "😞 ¡Oh no! Tu sesión ha expirado. Por favor, inicia sesión nuevamente. 🔐",
        icon: "warning",
        buttons: {
            confirm: {
                text: "🔄 Iniciar Sesión",
                closeModal: true
            }
        },
        dangerMode: true,
        closeOnEsc: false,
        closeOnClickOutside: false
    }).then(function() {
        window.location.href = "<?php echo SERVERURL;?>login/";
    });
}

function obtenerPrivilegioUsuarioAsync() {
    if (izzyPrivilegioUsuarioPromise) {
        return izzyPrivilegioUsuarioPromise;
    }

    izzyPrivilegioUsuarioPromise = $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/getPrivilegioUsuario.php',
        timeout: 12000
    }).then(function(valores) {
        var datos = izzyParseJsonSeguro(valores, []);

        if (datos && datos.error === "session_expired") {
            manejarSesionExpiradaPermisos();
            return 0;
        }

        var privilegio = 0;

        if (Array.isArray(datos)) {
            privilegio = parseInt(datos[0] || 0, 10);
        } else if (datos && typeof datos === 'object') {
            privilegio = parseInt(
                datos.privilegio_id ||
                datos.privilegio ||
                datos.id ||
                0,
                10
            );
        }

        if (!privilegio && IZZY_PRIVILEGIO_USUARIO > 0) {
            privilegio = IZZY_PRIVILEGIO_USUARIO;
        }

        return privilegio || 0;
    }).catch(function(error) {
        console.error('No se pudo obtener el privilegio del usuario.', error);
        return IZZY_PRIVILEGIO_USUARIO > 0 ? IZZY_PRIVILEGIO_USUARIO : 0;
    });

    return izzyPrivilegioUsuarioPromise;
}

var izzyNavigationPending;
function actualizarPermisos() {
    if (izzyNavigationPending) return izzyNavigationPending;
    izzyNavigationPending = $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/getMenuPrivilegios.php',
        dataType: 'json',
        data: {all: 1},
        timeout: 12000
    }).done(function (navigation) {
        if (window.izzyContextoPermisos && navigation.context !== window.izzyContextoPermisos) {
            location.reload();
            return;
        }
        izzyPermisosVista = navigation;
        window.izzyContextoPermisos = navigation.context || '';
        window.izzyPintarPermisosNavegacion(navigation);
        aplicarPermisosDataTablesAsync();
    }).fail(function (error) {
        izzyPermisosVista = null;
        window.izzyContextoPermisos = '';
        window.izzyPintarPermisosNavegacion(null);
        if (error.status === 401) manejarSesionExpiradaPermisos();
    }).always(function () {
        izzyNavigationPending = null;
    });
    return izzyNavigationPending;
}

/*
 * Compatibilidad con código legado:
 * ya no hace una petición síncrona, devuelve el privilegio disponible en sesión.
 */
function getPrivilegioUsuario() {
    return IZZY_PRIVILEGIO_USUARIO > 0 ? IZZY_PRIVILEGIO_USUARIO : 0;
}

function getSessionUser() {
    var url = '<?php echo SERVERURL;?>core/getSessionUser.php';
    var db_cliente;
    $.ajax({
        type: 'POST',
        url: url,
        dataType: 'json', // jQuery automáticamente parsea el JSON
        async: false,
        success: function(datos) {
            // Ya no necesitas parsear, 'datos' ya es un array
            db_cliente = datos[0];
        },
        error: function(xhr, status, error) {
  
        }
    });
    return db_cliente;
}

function getPrivilegioTipoUsuario() {
    return izzyPermisosVista?.type || null;
}
//FIN MENUS

//INICIO OBTETNER EL NOMBRE DE USUARIO QUE INICIO SESIÓN
function getUserSessionStart() {
    var url = '<?php echo SERVERURL;?>core/getUserSession.php';

    $.ajax({
        type: "POST",
        url: url,
        dataType: 'json',
        data: {formato: 'navbar'},
        success: function (data) {
            if (data.nombre) $('#user_session, #izzy-user-menu-display-name').text(data.nombre);
            $('#izzy-user-role').text(data.rol || '').prop('hidden', !data.rol);
        }
    });
}
//FIN OBTETNER EL NOMBRE DE USUARIO QUE INICIO SESIÓN

//INICIO VALORES PARA DATATABLE
//INICIO IDIOMA
var idioma_español = {
    "processing": "Procesando...",
    "lengthMenu": "Mostrar _MENU_ registros",
    "zeroRecords": "No se encontraron resultados",
    "emptyTable": "Ningún dato disponible en esta tabla",
    "info": "Mostrando registros del _START_ al _END_ de un total de _TOTAL_ registros",
    "infoEmpty": "Mostrando registros del 0 al 0 de un total de 0 registros",
    "infoFiltered": "(filtrado de un total de _MAX_ registros)",
    "search": "Buscar:",
    "infoThousands": ",",
    "loadingRecords": "Cargando...",
    "paginate": {
        "first": "Primero",
        "last": "Último",
        "next": "Siguiente",
        "previous": "Anterior"
    },
    "aria": {
        "sortAscending": ": Activar para ordenar la columna de manera ascendente",
        "sortDescending": ": Activar para ordenar la columna de manera descendente"
    },
    "buttons": {
        "copy": "Copiar",
        "colvis": "Visibilidad",
        "collection": "Colección",
        "colvisRestore": "Restaurar visibilidad",
        "copyKeys": "Presione ctrl o u2318 + C para copiar los datos de la tabla al portapapeles del sistema. <br \/> <br \/> Para cancelar, haga clic en este mensaje o presione escape.",
        "copySuccess": {
            "1": "Copiada 1 fila al portapapeles",
            "_": "Copiadas %d fila al portapapeles"
        },
        "copyTitle": "Copiar al portapapeles",
        "csv": "CSV",
        "excel": "Excel",
        "pageLength": {
            "-1": "Mostrar todas las filas",
            "1": "Mostrar 1 fila",
            "_": "Mostrar %d filas"
        },
        "pdf": "PDF",
        "print": "Imprimir"
    },
    "autoFill": {
        "cancel": "Cancelar",
        "fill": "Rellene todas las celdas con <i>%d<\/i>",
        "fillHorizontal": "Rellenar celdas horizontalmente",
        "fillVertical": "Rellenar celdas verticalmentemente"
    },
    "decimal": ",",
    "searchBuilder": {
        "add": "Añadir condición",
        "button": {
            "0": "Constructor de búsqueda",
            "_": "Constructor de búsqueda (%d)"
        },
        "clearAll": "Borrar todo",
        "condition": "Condición",
        "conditions": {
            "date": {
                "after": "Despues",
                "before": "Antes",
                "between": "Entre",
                "empty": "Vacío",
                "equals": "Igual a",
                "not": "No",
                "notBetween": "No entre",
                "notEmpty": "No Vacio"
            },
            "moment": {
                "after": "Despues",
                "before": "Antes",
                "between": "Entre",
                "empty": "Vacío",
                "equals": "Igual a",
                "not": "No",
                "notBetween": "No entre",
                "notEmpty": "No vacio"
            },
            "number": {
                "between": "Entre",
                "empty": "Vacio",
                "equals": "Igual a",
                "gt": "Mayor a",
                "gte": "Mayor o igual a",
                "lt": "Menor que",
                "lte": "Menor o igual que",
                "not": "No",
                "notBetween": "No entre",
                "notEmpty": "No vacío"
            },
            "string": {
                "contains": "Contiene",
                "empty": "Vacío",
                "endsWith": "Termina en",
                "equals": "Igual a",
                "not": "No",
                "notEmpty": "No Vacio",
                "startsWith": "Empieza con"
            }
        },
        "data": "Data",
        "deleteTitle": "Eliminar regla de filtrado",
        "leftTitle": "Criterios anulados",
        "logicAnd": "Y",
        "logicOr": "O",
        "rightTitle": "Criterios de sangría",
        "title": {
            "0": "Constructor de búsqueda",
            "_": "Constructor de búsqueda (%d)"
        },
        "value": "Valor"
    },
    "searchPanes": {
        "clearMessage": "Borrar todo",
        "collapse": {
            "0": "Paneles de búsqueda",
            "_": "Paneles de búsqueda (%d)"
        },
        "count": "{total}",
        "countFiltered": "{shown} ({total})",
        "emptyPanes": "Sin paneles de búsqueda",
        "loadMessage": "Cargando paneles de búsqueda",
        "title": "Filtros Activos - %d"
    },
    "select": {
        "1": "%d fila seleccionada",
        "_": "%d filas seleccionadas",
        "cells": {
            "1": "1 celda seleccionada",
            "_": "$d celdas seleccionadas"
        },
        "columns": {
            "1": "1 columna seleccionada",
            "_": "%d columnas seleccionadas"
        }
    },
    "thousands": "."
}
//FIN IDIOMA

//INICIO CONVERTIR IMAGEN BASE 64 / MARCA GLOBAL
function izzyDecodificarHtml(valor) {
    var textarea = document.createElement('textarea');
    textarea.innerHTML = String(valor || '');
    return textarea.value;
}

function izzyExtraerFuenteImagen(respuesta) {
    var raw = String(respuesta || '').trim();
    if (!raw) return '';

    var dataMatch = raw.match(/data:image\/[a-zA-Z0-9.+-]+;base64,[a-zA-Z0-9+/=\r\n]+/i);
    if (dataMatch) return dataMatch[0].replace(/\s+/g, '');

    var decoded = izzyDecodificarHtml(raw);
    var imgMatch = decoded.match(/<img[^>]+src=["']([^"']+)["']/i);
    if (imgMatch && imgMatch[1]) return String(imgMatch[1]).trim();

    var urls = decoded.match(/https?:\/\/[^\s<>"')]+/ig) || [];
    if (urls.length) {
        var imagenUrl = urls.find(function(url) {
            return /\.(?:png|jpe?g|gif|webp|svg)(?:[?#].*)?$/i.test(url);
        });
        if (imagenUrl) return String(imagenUrl).trim();

        /*
         * Si la respuesta contiene warnings, NO usamos la primera URL a ciegas.
         * Es justamente lo que provocaba intentos contra /files/ sin imagen.
         */
        if (!/warning|notice|fatal|file_get_contents/i.test(decoded)) {
            return String(urls[0] || '').trim();
        }
        return '';
    }

    var plano = decoded.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
    if (/^(?:https?:\/\/|\/|\.\.?\/)/i.test(plano)) return plano;
    return '';
}

function izzyFuenteImagenValida(src) {
    src = String(src || '').trim();
    if (!src) return false;
    if (src.indexOf('data:image/') === 0) return true;
    if (/[<>]/.test(src) || /warning|notice|fatal|file_get_contents/i.test(src)) return false;

    try {
        var url = new URL(src, '<?php echo SERVERURL;?>');
        var path = String(url.pathname || '');

        /*
         * Una carpeta no es un logo. Evita exactamente casos como .../files/.
         * Si la fuente es externa y no termina en una extensión de imagen conocida,
         * tampoco intentamos cargarla en un canvas: evita CORS/403 cuando el cliente
         * todavía no tiene logo configurado y el backend devuelve una carpeta.
         */
        if (!path || /\/$/.test(path) || /\/files\/?$/i.test(path)) return false;

        var mismoOrigen = url.origin === window.location.origin;
        var pareceArchivoImagen = /\.(?:png|jpe?g|gif|webp|svg)$/i.test(path);

        if (!mismoOrigen && !pareceArchivoImagen) return false;
        return true;
    } catch (e) {
        return false;
    }
}

function toDataURL(src, callback, outputFormat, errorCallback) {
    src = izzyExtraerFuenteImagen(src) || String(src || '').trim();

    if (!izzyFuenteImagenValida(src)) {
        if (typeof errorCallback === 'function') errorCallback(new Error('Fuente de imagen no válida.'));
        return;
    }

    if (src.indexOf('data:image/') === 0) {
        if (typeof callback === 'function') callback(src);
        return;
    }

    var finalizado = false;
    var img = new Image();
    img.crossOrigin = 'Anonymous';

    function fallar(error) {
        if (finalizado) return;
        finalizado = true;
        if (typeof errorCallback === 'function') errorCallback(error || new Error('No se pudo cargar la imagen.'));
    }

    img.onload = function() {
        if (finalizado) return;
        try {
            var canvas = document.createElement('CANVAS');
            var ctx = canvas.getContext('2d');
            canvas.height = this.naturalHeight || this.height;
            canvas.width = this.naturalWidth || this.width;
            ctx.drawImage(this, 0, 0);
            var dataURL = canvas.toDataURL(outputFormat || 'image/png');

            if (!dataURL || dataURL.indexOf('data:image/') !== 0) {
                throw new Error('La imagen no pudo convertirse a Data URL.');
            }

            finalizado = true;
            if (typeof callback === 'function') callback(dataURL);
        } catch (error) {
            fallar(error);
        }
    };

    img.onerror = function() {
        fallar(new Error('No se pudo cargar la imagen.'));
    };

    img.src = src;
}
//FIN CONVERTIR IMAGEN BASE 64 / MARCA GLOBAL

var lengthMenu = [
    [5, 10, 20, 30, 50, 100, -1],
    [5, 10, 20, 30, 50, 100, "Todo"]
];
var lengthMenu10 = [
    [10, 20, 30, 50, 100, -1],
    [10, 20, 30, 50, 100, "Todo"]
];
var lengthMenu20 = [
    [20, 30, 50, 100, -1],
    [20, 30, 50, 100, "Todo"]
];

var dom = "<'row'<'col-sm-3'l><'col-sm-6 text-center'B><'col-sm-3'f>>" +
    "<'row'<'col-sm-12'tr>>" +
    "<'row'<'col-sm-5'i><'col-sm-7'p>>";
//FIN VALORES PARA DATATABLE

//INICIO CONSUMIDOR FINAL PARA COTIZACION Y FACTURACION
function getConsumidorFinal() {
    var url = '<?php echo SERVERURL;?>core/getConsumidorFinal.php';

    $.ajax({
        type: 'POST',
        url: url,
        success: function(valores) {
            var datos = eval(valores);
            $('#invoice-form #cliente_id').val(datos[0]);
            $('#invoice-form #cliente').val(datos[1]);
            $('#invoice-form #client-customers-bill').html("<b>Cliente:</b> " + datos[1]);
            $('#invoice-form #rtn-customers-bill').html("<b>RTN:</b> " + datos[2]);

            $('#quoteForm #cliente_id').val(datos[0]);
            $('#quoteForm #cliente').val(datos[1]);
            $('#quoteForm #client-customers-quote').html("<b>Cliente:</b> " + datos[1]);
            $('#quoteForm #rtn-customers-quote').html("<b>RTN:</b> " + datos[2]);
            return false;
        }
    });
}

function getCajero(setAlways = false) {
  var url = '<?php echo SERVERURL;?>core/getCajero.php';

  $.ajax({
    type: 'POST',
    url: url,
    dataType: 'json'
  })
  .done(function(datos){
    // Soporta array [id, nombre] o objeto {colaboradores_id, colaborador}
    var id  = Array.isArray(datos) ? datos[0] : (datos.colaboradores_id || '');
    var nom = Array.isArray(datos) ? datos[1] : (datos.colaborador || '');
    if (!id || !nom) return;

    /* ===== FACTURAS ===== */
    var emptyInvoiceSeller = !$('#invoice-form #colaborador_id').val() || !$('#invoice-form #colaborador').val();
    if (setAlways || emptyInvoiceSeller) {
      $('#invoice-form #colaborador_id').val(id);
      $('#invoice-form #colaborador').val(nom);
      // Encabezado visible (si existe)
      var $hdrBill = $('#invoice-form #vendedor-customers-bill');
      if ($hdrBill.length) $hdrBill.html('<b>Vendedor: </b>' + nom);
    }

    /* ===== COTIZACIONES ===== */
    var emptyQuoteSeller = !$('#quoteForm #colaborador_id').val() || !$('#quoteForm #colaborador').val();
    if (setAlways || emptyQuoteSeller) {
      $('#quoteForm #colaborador_id').val(id);
      $('#quoteForm #colaborador').val(nom);
      // Encabezado visible en cotización (usa cualquiera que tengas en el HTML)
      var $hdrQuote = $('#quoteForm #vendedor-customers-quote, #quoteForm #vendedor-customers-bill');
      if ($hdrQuote.length) $hdrQuote.html('<b>Vendedor: </b>' + nom);
    }

    // Apertura de caja (como ya lo tenías)
    $('#formAperturaCaja #colaboradores_id_apertura').val(id);
    $('#formAperturaCaja #usuario_apertura').val(nom);
  })
  .fail(function(xhr){
    return false;
  });
}

/* ============================================================
   ÚNICA función para resolver % ISV desde la BD según flags
   - isv2Flag=1  => consulta isv_id=2 (18%)
   - else isv1=1 => consulta isv_id=1 (15%)
   Devuelve: { id: 0|1|2, valor: number }  (valor en %)
============================================================ */
function getPorcentajeISV(isv1Flag, isv2Flag) {
    try {
        var isv1 = parseInt(isv1Flag, 10) === 1;
        var isv2 = parseInt(isv2Flag, 10) === 1;
        var id = 0;

        if (isv2)      id = 2;
        else if (isv1) id = 1;

        if (id === 0) return { id: 0, valor: 0 };

        var resp = { id: id, valor: 0 };
        $.ajax({
            type: 'POST',
            url: '<?php echo SERVERURL; ?>core/facturas/getISVValor.php',
            data: { isv_id: id },
            async: false,
            success: function(r){
                try{
                    var j = (typeof r === 'string') ? JSON.parse(r) : r;
                    resp.id    = parseInt(j.id || 0, 10);
                    resp.valor = parseFloat(j.valor || 0);
                }catch(_){}
            }
        });
        return resp;
    } catch(_) {
        return { id: 0, valor: 0 };
    }
}

/* ============================
   Cache y fetch de % ISV 1/2
   ============================ */
const ISV_EN_CURSO = new Map();
const ISV_CACHE = {
  1: { valor: 0, activar: 0, loaded: false }, // ejemplo 15
  2: { valor: 0, activar: 0, loaded: false }  // ejemplo 18
};

// Devuelve Promise<number> con el % (0..100)
function fetchISVPercent(isv_id) {
    const vigente = ISV_CACHE[isv_id];
    if (vigente?.loaded) return Promise.resolve(vigente.activar === 1 ? vigente.valor : 0);
    if (ISV_EN_CURSO.has(isv_id)) return ISV_EN_CURSO.get(isv_id);
    const solicitud = Promise.resolve($.ajax({
        url: "<?php echo SERVERURL; ?>core/facturas/getISVValor.php",
        type: 'POST', dataType: 'json', data: {isv_id}
    })).then(r => {
        const valor = Number(r?.valor) || 0;
        const activar = Number(r?.activar) === 1 ? 1 : 0;
        ISV_CACHE[isv_id] = {valor, activar, loaded:true};
        return activar ? valor : 0;
    }, () => 0).finally(() => ISV_EN_CURSO.delete(isv_id));
    ISV_EN_CURSO.set(isv_id, solicitud);
    return solicitud;
}

if (!izzyArranqueRestaurante) {
    Promise.all([fetchISVPercent(1), fetchISVPercent(2)]);
}

function getPorcentajeISV(documento) {
    var url = '<?php echo SERVERURL;?>core/getISV.php';

    var isv;
    $.ajax({
        type: 'POST',
        url: url,
        data: 'documento=' + documento,
        async: false,
        success: function(data) {
            var datos = eval(data);
            isv = datos[0];
        }
    });
    return isv;
}

function validarISV(documento) {
    var url = '<?php echo SERVERURL;?>core/getISV.php';

    var activo;
    $.ajax({
        type: 'POST',
        url: url,
        data: 'documento=' + documento,
        async: false,
        success: function(data) {
            var datos = eval(data);
            activo = datos[1];
        }
    });
    return activo;
}

$(document).ready(function() {
    showDate();
    showTimeForm();
});

function showDate() {
    var fecha = new Date();
    $('#invoice-form #fecha-customers-bill').html("<b>Fecha:</b> " + fecha.getDate() + "/" + (fecha.getMonth() + 1) +
        "/" + fecha.getFullYear());
    $('#quoteForm #fecha-customers-quote').html("<b>Fecha:</b> " + fecha.getDate() + "/" + (fecha.getMonth() + 1) +
        "/" + fecha.getFullYear());
}

function showTimeForm() {
    myDate = new Date();
    hours = myDate.getHours();
    minutes = myDate.getMinutes();
    seconds = myDate.getSeconds();
    if (hours < 10) hours = 0 + hours;
    if (minutes < 10) minutes = "0" + minutes;
    if (seconds < 10) seconds = "0" + seconds;
    $('#invoice-form #hora-customers-bill').html("<b>Hora:</b> " + hours + ":" + minutes + ":" + seconds);
    $('#quoteForm #hora-customers-quote').html("<b>Hora:</b> " + hours + ":" + minutes + ":" + seconds);
}

document.addEventListener("DOMContentLoaded", function() {
    // Invocamos cada 1 segundos ;)
    const milisegundos = 1 * 1000;
    setInterval(function() {
        // No esperamos la respuesta de la petición porque no nos importa
        showDate();
        showTimeForm();
    }, milisegundos);
});

//FIN CONSUMIDOR FINAL PARA COTIZACION Y FACTURACION

//INICIO PRODUCTOS
/*INICIO FORMULARIO PRODUCTOS*/
function modal_registrar_productos() {
    return modal_productos();
}

/*FIN FORMULARIO PRODUCTOS*/
function getEmpresaProductos() {
    var url = '<?php echo SERVERURL;?>core/getEmpresa.php';

    return $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            izzyReponerOpcionesSelect2('#formProductos #producto_empresa_id', data);

            // Refrescar Select2 después de establecer los valores
            $('select').trigger('change.select2');
        }
    });
}

function getMedida(count) {
    var url = '<?php echo SERVERURL;?>core/getMedida.php';

    return $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            izzyReponerOpcionesSelect2('#formProductos #medida', data);


            $('#medidaPurchase_' + count).html(data);
            $('#medidaPurchase_' + count).trigger('change.select2');
            $('#medida_' + count).html(data);
            $('#medida_' + count).trigger('change.select2');

            // Refrescar Select2 después de establecer los valores
            $('select').trigger('change.select2');
        }
    });
}

function getAlmacen() {
    var url = '<?php echo SERVERURL;?>core/getAlmacen.php';

    return $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            izzyReponerOpcionesSelect2('#formProductos #almacen', data);

            $('#form_main_movimientos #almacen').html("");
            $('#form_main_movimientos #almacen').html(data);
            $('#form_main_movimientos #almacen').trigger('change.select2');

            $('#form_main_movimientos #almacen').val(1);
            $('#form_main_movimientos #almacen').trigger('change.select2');

            $('#formulario_busqueda_productos_facturacion #almacen_facturas').html("");
            $('#formulario_busqueda_productos_facturacion #almacen_facturas').html(data);
            $('#formulario_busqueda_productos_facturacion #almacen_facturas').trigger('change.select2');

            $('#formulario_busqueda_productos_facturacion #almacen_facturas').val(1);
            $('#formulario_busqueda_productos_facturacion #almacen_facturas').trigger('change.select2');+

            $('#formulario_busqueda_productos_cotizacion #almacen').html("");
            $('#formulario_busqueda_productos_cotizacion #almacen').html(data);
            $('#formulario_busqueda_productos_cotizacion #almacen').trigger('change.select2');

            $('#formulario_busqueda_productos_cotizacion #almacen').val(1);
            $('#formulario_busqueda_productos_cotizacion #almacen').trigger('change.select2');            

            $('#formTransferencia #id_bodega').html("");
            $('#formTransferencia #id_bodega').html(data);
            $('#formTransferencia #id_bodega').trigger('change.select2');

            $('#formTransferencia #id_bodega').val(1);
            $('#formTransferencia #id_bodega').trigger('change.select2');

            $('#almacen_modal').html("");
            $('#almacen_modal').html(data);
            $('#almacen_modal').trigger('change.select2');

            $('#almacen_modal').val(1);
            $('#almacen_modal').trigger('change.select2');

            // Refrescar Select2 después de establecer los valores
            $('select').trigger('change.select2');
        }
    });
}

function getTipoProducto() {
    var url = '<?php echo SERVERURL;?>core/getTipoProducto.php';

    return $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            izzyReponerOpcionesSelect2('#formProductos #tipo_producto', data);

            // Refrescar Select2 después de establecer los valores
            $('select').trigger('change.select2');
        }
    });
}

function getCategoriaProductos() {
    var url = '<?php echo SERVERURL;?>core/getCategoriaProductos.php';

    return $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            izzyReponerOpcionesSelect2('#formProductos #producto_categoria', data);

        }
    });
}

function getProductos() {
    var url = '<?php echo SERVERURL;?>core/getProductos.php';

    return $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#formMovimientos #movimiento_producto').html(data);
            $('#formMovimientos #movimiento_producto').trigger('change.select2');


            $('#producto_movimiento_filtro').html(data);
            $('#producto_movimiento_filtro').trigger('change.select2');
        }
    });
}
//FIN PRODUCTOS

/*INICIO FORMULARIO PUESTO DE COLABORADORES*/
function modal_puestos(){
	  $('#formPuestos').attr({ 'data-form': 'save' });
	  $('#formPuestos').attr({ 'action': '<?php echo SERVERURL;?>ajax/agregarPuestosAjax.php' });
	  $('#formPuestos')[0].reset();
	  $('#reg_puestos').show();
	  $('#edi_puestos').hide();
	  $('#delete_puestos').hide();

	  //HABILITAR OBJETOS
	  $('#formPuestos #puesto').attr('readonly', false);
	  $('#formPuestos #puestos_activo').attr('disabled', false);
	  $('#formPuestos #estado_puestos').hide();

	  $('#formPuestos #proceso_puestos').val("Registro");
	  $('#modal_registrar_puestos').modal({
		show:true,
		keyboard: false,
		backdrop:'static'
	  });

      $('#modal_registrar_puestos').off('shown.bs.modal').on('shown.bs.modal', function(){
            $(this).find('#formPuestos #puesto').focus();
      });

      // Escuchar cuando se cierra el modal (después de un registro exitoso)
    $('#modal_registrar_puestos').off('hidden.bs.modal').on('hidden.bs.modal', function () {
            // Listener para después del cierre
            $('#modal_registrar_puestos').on('hidden.bs.modal', function () {
                if($('#formPuestos').data('success')) {
                    showNotify('success', 'Éxito', 'La operación se completó correctamente.');
                }
            });
    });
}
/*FIN FORMULARIO PUESTO DE COLABORADORES*/

//INICIO CLIENTES
/*INICIO FORMULARIO CLIENTES*/
// El cambio de RTN se permite únicamente para clientes registrados.
// Al cerrar el modal se restablece la visibilidad para el próximo registro.
$(function () {
    var $modalClientes = $('#modal_registrar_clientes');
    var $editarRtnClientes = $('#formClientes #grupo_editar_rtn_clientes');

    $editarRtnClientes.hide();

    $modalClientes
        .off('hidden.bs.modal.izzyEditarRtnClientes')
        .on('hidden.bs.modal.izzyEditarRtnClientes', function () {
            $editarRtnClientes.hide();
        });
});

function modal_clientes() {
    getDepartamentoClientes();
    $('#formClientes').attr({
        'data-form': 'save'
    });
    $('#formClientes').attr({
        'action': '<?php echo SERVERURL;?>ajax/agregarClientesAjax.php'
    });
    $('#formClientes')[0].reset();
    $('#reg_cliente').show();
    $('#edi_cliente').hide();
    $('#delete_cliente').hide();
    $('#formClientes #fecha_clientes').attr('disabled', false);

    //HABILITAR OBJETOS
    $('#formClientes #nombre_clientes').attr("readonly", false);
    $('#formClientes #identidad_clientes').attr("readonly", false);
    $('#formClientes #fecha_clientes').attr("readonly", false);
    $('#formClientes #departamento_cliente').attr("disabled", false);
    $('#formClientes #municipio_cliente').attr("disabled", false);
    $('#formClientes #dirección_clientes').attr("disabled", false);
    $('#formClientes #telefono_clientes').attr("readonly", false);
    $('#formClientes #correo_clientes').attr("readonly", false);
    $('#formClientes #clientes_activo').attr("disabled", false);
    $('#formClientes #estado_clientes').hide();
    $('#formClientes #grupo_editar_rtn_clientes').hide();

    $('#formClientes #proceso_clientes').val("Registro");
    getMunicipiosClientes(0);
    $('#modal_registrar_clientes').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
}

function getDepartamentoClientes() {
    var url = '<?php echo SERVERURL;?>core/getDepartamentos.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#formClientes #departamento_cliente').html("");
            $('#formClientes #departamento_cliente').html(data);
            $('#formClientes #departamento_cliente').trigger('change.select2');
        }
    });
}
/*FIN FORMULARIO CLIENTES*/
//FIN CLIENTES

// Configuración ISV para productos.
// La configuración general indica qué tasas están DISPONIBLES; no significa
// que un producto nuevo deba marcar todas las tasas activas.
async function izzyConsultarImpuestosProducto(desdePos) {
    const form = document.getElementById('formProductos');
    try {
        const respuesta = await $.post('<?php echo SERVERURL;?>core/productos/getIsvConfig.php', {
            producto_contexto: desdePos ? 'pos' : '',
            producto_csrf: form.elements.producto_csrf.value
        });
        if (!respuesta.success) throw new Error();
        return new Map(respuesta.tasas.map(tasa => [Number(tasa.isv_id), tasa]));
    } catch {
        showNotify('error', 'Configuración fiscal', 'No se pudo consultar el impuesto vigente del producto.');
        return null;
    }
}

/*INICIO FORMULARIO PRODUCTOS*/
function izzyEstadoAccion(control, visible, disponible = visible) {
    if (!control) return;
    if (control.hidden === visible) control.hidden = !visible;
    if ('disabled' in control && control.disabled === disponible) control.disabled = !disponible;
}

function izzyActualizarCamposRestauranteProducto() {
    const form = document.getElementById('formProductos');
    if (!form) return;
    const habilitado = form.elements.producto_restaurante.checked;
    const estacion = form.querySelector('[data-producto-estacion]');
    estacion.hidden = !habilitado;
    estacion.disabled = !habilitado;
    const entrada = habilitado && form.dataset.form === 'save';
    form.querySelectorAll('[data-producto-existencias]').forEach(campo => {
        campo.hidden = !entrada;
        campo.querySelector('input').disabled = !entrada;
    });
}
$(document).on('change.izzyProductoRestaurante','#producto_restaurante',izzyActualizarCamposRestauranteProducto);

function izzyCrearEquivalenciaProducto(form, datos = {}) {
    const fila = document.getElementById('producto-unidad-fila').content.firstElementChild.cloneNode(true);
    const unidad = fila.querySelector('[data-unidad-medida]');
    Array.from(form.elements.medida.options).forEach(opcion => unidad.add(new Option(opcion.text, opcion.value)));
    unidad.value = datos.medida_id || '';
    fila.querySelector('[data-unidad-factor]').value = datos.factor || '';
    form.querySelector('[data-producto-unidades]').append(fila);
    izzyInitSelect2(unidad);
    return unidad;
}

function izzyActualizarEquivalenciasProducto(form) {
    const base = form.elements.medida;
    const nombreBase = base.value ? base.selectedOptions[0]?.text : '';
    const filas = Array.from(form.querySelectorAll('[data-producto-unidad]'));
    const unidades = filas.map(fila => fila.querySelector('[data-unidad-medida]').value);
    const equivalente = valor => {
        if (!/^\d{1,12}(?:\.\d{1,6})?$/.test(valor)) return null;
        const [entero, fraccion = ''] = valor.split('.');
        return BigInt(entero) * 1000000n + BigInt(fraccion.padEnd(6, '0'));
    };
    form.elements.producto_equivalencias.value = JSON.stringify(filas.map((fila, indice) => {
        const unidad = fila.querySelector('[data-unidad-medida]');
        const id = unidades[indice];
        const repetida = id && unidades.indexOf(id) !== indice;
        unidad.setCustomValidity(id && (id === base.value || repetida)
            ? 'Selecciona una unidad diferente de la unidad base y de las otras equivalencias.' : '');
        const factorCampo = fila.querySelector('[data-unidad-factor]');
        const factor = equivalente(factorCampo.value);
        factorCampo.setCustomValidity(factorCampo.value && factor === null ? 'Usa hasta seis decimales.' : '');
        const nombre = id ? unidad.selectedOptions[0]?.text : '';
        fila.querySelector('[data-unidad-base]').textContent = nombreBase || 'Seleccione una medida en General';
        fila.querySelector('[data-unidad-ejemplo]').textContent = nombre && nombreBase && factor
            ? '1 ' + nombre + ' equivale a ' + factorCampo.value + ' ' + nombreBase + '.' : '';
        const simulada = equivalente(fila.querySelector('[data-unidad-simular]').value);
        const resultado = factor !== null && simulada !== null
            ? (factor * simulada + 500000n) / 1000000n : null;
        fila.querySelector('[data-unidad-resultado]').textContent = nombreBase && resultado !== null && resultado <= 999999999999999999n
            ? (resultado / 1000000n).toString() + '.' + (resultado % 1000000n).toString().padStart(6, '0').replace(/0+$/, '').padEnd(1, '0') + ' ' + nombreBase
            : '—';
        return {medida_id: Number(id), factor: factorCampo.value};
    }));
    form.querySelector('[data-agregar-unidad]').disabled = filas.length >= 20;
}

$(document).on('click.izzyEquivalencias', '[data-agregar-unidad]', function () {
    const form = this.closest('form');
    izzyCrearEquivalenciaProducto(form);
    izzyActualizarEquivalenciasProducto(form);
}).on('click.izzyEquivalencias', '[data-eliminar-unidad]', function () {
    const form = this.closest('form');
    const fila = this.closest('[data-producto-unidad]');
    const unidad = $(fila.querySelector('select'));
    if (unidad.data('select2')) unidad.select2('destroy');
    fila.remove();
    izzyActualizarEquivalenciasProducto(form);
    form.querySelector('[data-agregar-unidad]').focus();
}).on('input.izzyEquivalencias change.izzyEquivalencias', '#formProductos #medida, #formProductos [data-unidad-factor], #formProductos [data-unidad-medida], #formProductos [data-unidad-simular]', function () {
    izzyActualizarEquivalenciasProducto(this.form);
});

const fichasComercialesProducto = new WeakMap();

function izzyLeerFichaComercial(form, modificada = false) {
    const estado = fichasComercialesProducto.get(form);
    if (!estado) return;
    const panel = form.querySelector('[data-producto-composicion]');
    const compuesto = estado.modo !== 'individual';
    panel.hidden = !compuesto;
    const consumo = panel.querySelector('[data-ficha-consumo]');
    if (estado.modo === 'combo') consumo.value = 'directo';
    consumo.disabled = !compuesto || estado.modo === 'combo';
    $(consumo).trigger('change.select2');
    const rendimiento = panel.querySelector('[data-ficha-rendimiento]');
    rendimiento.disabled = !compuesto || estado.modo === 'combo';
    rendimiento.parentElement.hidden = rendimiento.disabled;
    form.querySelectorAll('[data-producto-modo]').forEach(boton =>
        boton.setAttribute('aria-pressed', String(estado.modo === boton.dataset.productoModo))
    );

    const items = [];
    let estimado = 0;
    let faltaCosto = false;
    for (const fila of panel.querySelectorAll('[data-ficha-item]')) {
        fila.disabled = !compuesto;
        const control = fila.querySelector('[data-ficha-producto]');
        const unidades = fila.querySelector('[data-ficha-medida]');
        const cantidad = fila.querySelector('[data-ficha-cantidad]').value;
        const producto = estado.catalogo?.get(Number(control.value));
        const medida = Number(unidades.value);
        const factor = producto && (estado.equivalencias?.[producto.productos_id]?.find(unidad =>
            Number(unidad.medida_id) === medida)?.factor ?? estado.factores?.[producto.medida_id]?.[medida]);
        if (!factor || !cantidad) {
            faltaCosto = true;
            fila.querySelector('[data-ficha-costo]').textContent = '—';
        } else {
            const costo = Number(cantidad) * Number(factor) * Number(producto.precio_compra);
            estimado += costo;
            fila.querySelector('[data-ficha-costo]').textContent = 'L ' + costo.toFixed(2);
        }
        items.push({productos_id: Number(control.value), medida_id: medida, cantidad});
    }
    panel.querySelector('[data-ficha-costo-total]').textContent = compuesto && items.length && !faltaCosto
        ? 'Costo estimado de componentes  L ' + estimado.toFixed(2) : '';
    const canalQr = form.querySelector('[data-ficha-canal=qr]');
    canalQr.disabled = estado.modo === 'combo';
    form.querySelector('[data-ficha-qr-restriccion]').hidden = !canalQr.disabled;
    const canales = Object.fromEntries(Array.from(form.querySelectorAll('[data-ficha-canal]'), control =>
        [control.dataset.fichaCanal, control.checked && !control.disabled]
    ));
    estado.composicion_editada ||= modificada;
    form.elements.producto_config_comercial.value = JSON.stringify({
        modo: estado.modo, revision: estado.revision, receta_version: estado.receta_version,
        combo_version: estado.combo_version, consumo: consumo.value, rendimiento: rendimiento.value,
        items: compuesto ? items : [], canales, composicion_editada: estado.composicion_editada
    });
}

function izzyAgregarFilaFicha(form, item = {}) {
    const estado = fichasComercialesProducto.get(form);
    const fila = document.getElementById('producto-componente-fila').content.firstElementChild.cloneNode(true);
    const productos = fila.querySelector('[data-ficha-producto]');
    productos.add(new Option('', ''));
    estado.catalogo?.forEach(producto => {
        if (Number(form.elements.productos_id.value) !== Number(producto.productos_id)) {
            productos.add(new Option(producto.nombre, producto.productos_id));
        }
    });
    if (item.productos_id && !Array.from(productos.options).some(opt => Number(opt.value) === Number(item.productos_id))) {
        productos.add(new Option(item.nombre, item.productos_id));
    }
    productos.value = item.productos_id || '';
    const unidades = fila.querySelector('[data-ficha-medida]');
    Array.from(form.elements.medida.options, opcion => unidades.add(new Option(opcion.text, opcion.value)));
    if (item.medida_id && !Array.from(unidades.options).some(opt => Number(opt.value) === Number(item.medida_id))) {
        unidades.add(new Option(item.unidad, item.medida_id));
    }
    unidades.value = item.medida_id || '';
    fila.querySelector('[data-ficha-cantidad]').value = item.cantidad || '';
    form.querySelector('[data-ficha-items]').append(fila);
    izzyInitSelect2($(fila).find('select'));
    return fila;
}

async function izzyCatalogoFicha(form) {
    const estado = fichasComercialesProducto.get(form);
    if (estado.catalogo) return true;
    if (!estado.lectura) {
        estado.lectura = Promise.resolve($.post('<?php echo SERVERURL;?>core/productos/componentes.php', {
            producto_contexto: form.elements.producto_contexto.value,
            producto_csrf: form.elements.producto_csrf.value
        })).then(datos => {
            if (fichasComercialesProducto.get(form) !== estado) return false;
            estado.catalogo = new Map(datos.productos.map(producto => [Number(producto.productos_id),producto]));
            estado.equivalencias = datos.equivalencias;
            estado.factores = datos.factores;
            for (const campo of form.querySelectorAll('[data-ficha-producto]')) {
                const valor = campo.value;
                estado.catalogo.forEach(producto => {
                    if (Number(producto.productos_id) !== Number(form.elements.productos_id.value)
                        && !Array.from(campo.options).some(opt => Number(opt.value) === Number(producto.productos_id))) {
                        campo.add(new Option(producto.nombre, producto.productos_id));
                    }
                });
                campo.value = valor;
                $(campo).trigger('change.select2');
            }
            izzyLeerFichaComercial(form);
            return true;
        }).catch(() => {
            estado.lectura = null;
            showNotify('error', 'Componentes', 'No se pudo cargar el catálogo de componentes.');
            return false;
        });
    }
    return estado.lectura;
}

$(document).on('click.izzyFicha', '[data-producto-modo]', function () {
    const form = this.closest('form');
    const estado = fichasComercialesProducto.get(form);
    if (this.dataset.productoModo === estado.modo) return;
    estado.modo = this.dataset.productoModo;
    izzyLeerFichaComercial(form, true);
    if (estado.modo !== 'individual') $('#producto-tab-inventario').tab('show');
}).on('click.izzyFicha', '[data-ficha-agregar]', async function () {
    const form = this.closest('form');
    const estado = fichasComercialesProducto.get(form);
    const leido = await izzyCatalogoFicha(form);
    if (!leido || estado !== fichasComercialesProducto.get(form) || !form.closest('.modal').classList.contains('show')
        || estado.modo === 'individual') return;
    izzyAgregarFilaFicha(form);
    izzyLeerFichaComercial(form, true);
}).on('click.izzyFicha', '[data-ficha-quitar]', function () {
    const form = this.closest('form');
    const fila = this.closest('[data-ficha-item]');
    $(fila).find('.select2-hidden-accessible').select2('destroy');
    fila.remove();
    izzyLeerFichaComercial(form, true);
    form.querySelector('[data-ficha-agregar]').focus();
}).on('change.izzyFicha input.izzyFicha',
    '#formProductos [data-ficha-producto], #formProductos [data-ficha-medida], #formProductos [data-ficha-cantidad], #formProductos [data-ficha-consumo], #formProductos [data-ficha-rendimiento]', function () {
        if (this.matches('[data-ficha-producto]')) {
            const producto = fichasComercialesProducto.get(this.form).catalogo?.get(Number(this.value));
            if (producto) {
                const medida = this.closest('[data-ficha-item]').querySelector('[data-ficha-medida]');
                medida.value = producto.medida_id;
                $(medida).trigger('change.select2');
            }
        }
        izzyLeerFichaComercial(this.form, true);
    }).on('change.izzyFicha','#formProductos [data-ficha-canal]',function () {
        izzyLeerFichaComercial(this.form);
    });

function izzyPrepararProductoModal(html = null, texto = '', composicion = null, unidades = []) {
    const form = document.getElementById('formProductos');
    const modal = form.closest('.modal');
    const contenedorUnidades = form.querySelector('[data-producto-unidades]');
    $(contenedorUnidades).find('select').each(function () {
        if ($(this).data('select2')) $(this).select2('destroy');
    });
    contenedorUnidades.replaceChildren();
    unidades.forEach(unidad => izzyCrearEquivalenciaProducto(form, unidad));
    izzyActualizarEquivalenciasProducto(form);
    $(form).removeData('izzyTasaElegida');
    $(modal.querySelector('#producto-tab-general')).tab('show');
    const editor = form.querySelector('[data-producto-editor]');
    if (html === null) editor.textContent = texto;
    else editor.innerHTML = html;
    form.elements.descripcion_html.value = editor.innerHTML;
    const estado = composicion || {modo:'individual',consumo:'directo',revision:0,receta_version:0,combo_version:0,items:[]};
    fichasComercialesProducto.set(form, {...estado, composicion_editada:false});
    const ficha = form.querySelector('[data-producto-composicion]');
    $(ficha).find('[data-ficha-items] .select2-hidden-accessible').select2('destroy');
    ficha.querySelector('[data-ficha-items]').replaceChildren();
    estado.items.forEach(item => izzyAgregarFilaFicha(form, item));
    ficha.querySelector('[data-ficha-consumo]').value = estado.consumo || 'directo';
    ficha.querySelector('[data-ficha-rendimiento]').value = estado.rendimiento || '1';
    const legadoPos = form.elements.producto_restaurante.checked;
    const canales = estado.canales || {};
    form.querySelectorAll('[data-ficha-canal]').forEach(control => {
        const canal = control.dataset.fichaCanal;
        control.checked = Number(canales[canal] ?? (canal === 'empresarial' || legadoPos)) === 1;
    });
    izzyLeerFichaComercial(form);
    $(modal).find('#reg_producto span').text(form.dataset.form === 'update' ? 'Guardar' : 'Registrar');
    modal.querySelector('#izzy-producto-titulo').lastChild.nodeValue =
        form.dataset.form === 'update' ? 'Editar producto' : 'Registro de productos';
    izzyPresentarImpuestoProducto();
}

function izzyEtiquetaISV(porcentaje) {
    const tasa = Number(porcentaje);
    return Number.isFinite(tasa) && tasa > 0
        ? 'ISV ' + new Intl.NumberFormat('es-HN', {maximumFractionDigits: 6}).format(tasa) + '%'
        : 'ISV';
}

function izzyPresentarImpuestoProducto() {
    const form = document.getElementById('formProductos');
    const tasas = $(form).data('izzyTasasProducto');
    const exento = !form.elements.producto_isv_factura.checked;
    form.querySelectorAll('[data-producto-isv]').forEach(boton => {
        const id = Number(boton.dataset.productoIsv);
        const tasa = tasas?.get(id);
        const activo = id ? !exento && form.elements['producto_isv' + id].checked : exento;
        boton.hidden = id > 0 && !activo && Number(tasa?.activar) !== 1;
        boton.disabled = id > 0 && Number(tasa?.activar) !== 1;
        boton.setAttribute('aria-pressed', String(activo));
        if (id) {
            boton.querySelector('[data-producto-tasa]').textContent = tasa
                ? izzyEtiquetaISV(tasa.valor) : 'Tasa sin configuración';
            boton.title = tasa?.nombre || '';
        }
    });
}

$(document).on('click.izzyProducto', '[data-producto-isv]', function () {
    const form = this.closest('form');
    const tasa = Number(this.dataset.productoIsv);
    $(form).data('izzyTasaElegida', true);
    form.elements.producto_isv_factura.checked = tasa > 0;
    form.elements.producto_isv1.disabled = false;
    form.elements.producto_isv2.disabled = false;
    form.elements.producto_isv1.checked = tasa === 1;
    form.elements.producto_isv2.checked = tasa === 2;
    izzyPresentarImpuestoProducto();
}).on('shown.bs.tab.izzyProducto', '#modal_registrar_productos [role=tab]', function () {
    const modal = this.closest('.modal');
    modal.querySelectorAll('[data-producto-pie]').forEach(contexto => {
        contexto.hidden = contexto.dataset.productoPie !== this.id;
    });
    modal.querySelector('.modal-body').scrollTop = 0;
    const form = modal.querySelector('form');
    const ficha = fichasComercialesProducto.get(form);
    if (this.id === 'producto-tab-inventario' && ficha?.items.length) izzyCatalogoFicha(form);
}).on('input.izzyProducto', '[data-producto-editor]', function () {
    const form = this.closest('form');
    form.elements.descripcion_html.value = this.innerHTML;
    form.elements.descripcion.value = this.innerText;
}).on('paste.izzyProducto drop.izzyProducto', '[data-producto-editor]', function (event) {
    const transferencia = event.originalEvent.clipboardData || event.originalEvent.dataTransfer;
    // El pegado de imágenes lo procesa el cargador compartido del modal.
    if (event.type === 'paste' && Array.from(transferencia?.items || []).some(item => item.type.startsWith('image/'))) return;
    event.preventDefault();
    document.execCommand('insertText', false, transferencia?.getData('text/plain') || '');
    $(this).trigger('input');
}).on('mousedown.izzyProducto', '[data-producto-formato]', event => event.preventDefault())
  .on('click.izzyProducto', '[data-producto-formato]', function () {
    const editor = this.closest('.izzy-producto-editor').querySelector('[data-producto-editor]');
    editor.focus();
    document.execCommand(this.dataset.productoFormato, false, null);
    $(editor).trigger('input');
});

document.addEventListener('invalid', event => {
    const control = event.target;
    if (control.form?.id !== 'formProductos') return;
    const form = control.form;
    const primero = Array.from(form.elements).find(campo => campo.willValidate && !campo.validity.valid);
    if (control !== primero) return;
    const panel = control.closest('[role=tabpanel]');
    if (panel) $('#' + panel.getAttribute('aria-labelledby')).tab('show');
    if (control.classList.contains('select2-hidden-accessible')) {
        event.preventDefault();
        $(control).next('.select2-container').find('.select2-selection')[0]?.focus();
        showNotify('warning', 'Producto', control.validationMessage);
    }
}, true);

function izzyProductoGuardado() {
    $('#formProductos').trigger('izzy:form-baseline');
    $('#modal_registrar_productos').modal('hide');
    document.dispatchEvent(new Event('izzy:producto-guardado'));
    if (typeof listar_productos === 'function') listar_productos();
    getProductos();
}

async function modal_productos(desdePos = false) {
    const disparador = document.activeElement;
    const [, tasas] = await Promise.all([izzyOpcionesInicialesProducto(), izzyConsultarImpuestosProducto(desdePos)]);
    if (!tasas || !document.querySelector('#modal_registrar_productos:not(.show)')) return;
    $('#formProductos').attr({
        'data-form': 'save'
    });
    $('#formProductos').attr({
        'action': '<?php echo SERVERURL;?>ajax/agregarProductosAjax.php'
    });
    $('#formProductos')[0].reset();
    const formulario = document.getElementById('formProductos');
    formulario.elements.producto_contexto.value = desdePos ? 'pos' : '';
    formulario.elements.productos_id.value = '';
    formulario.elements.producto_restaurante.checked = desdePos;
    const permitePreparacion = !formulario.querySelector('[data-producto-preparacion]').hidden;
    formulario.elements.producto_estacion.value = desdePos && permitePreparacion ? 'cocina' : 'ninguna';
    izzyActualizarCamposRestauranteProducto();

    izzyPrepararProductoModal();
    $('#delete_producto').hide();

    //MOSTRAR OBJETOS
    $('#formProductos #cantidad').show();
    $('#div_cantidad_editar_producto').show();

    //HABILITAR OBJETOS
    $('#formProductos #producto').attr("readonly", false);
    $('#formProductos #categoria').attr("disabled", false);
    $('#formProductos #medida').attr("disabled", false);
    $('#formProductos #almacen').attr("disabled", false);
    $('#formProductos #cantidad').attr("readonly", false);
    $('#formProductos #precio_compra').attr("readonly", false);
    $('#formProductos #precio_venta').attr("readonly", false);
    $('#formProductos #descripcion').attr("readonly", false);
    $('#formProductos #cantidad_minima').attr("readonly", false);
    $('#formProductos #cantidad_maxima').attr("readonly", false);
    $('#formProductos #producto_isv_factura').attr("disabled", false);
    $('#formProductos #producto_isv_compra').attr("disabled", false);
    $('#formProductos #bar_code_product').attr("readonly", false);
    $('#formProductos #producto_empresa_id').attr("disabled", false);
    $('#formProductos #producto_categoria').attr("disabled", false);
    $('#formProductos #tipo_producto').attr("disabled", false);
    $('#formProductos #precio_mayoreo').attr("readonly", false);
    $('#formProductos #porcentaje_venta').attr("readonly", false);
    $('#formProductos #cantidad_mayoreo').attr("readonly", false);
    $('#formProductos #producto_isv_compra').attr('checked', false);
    $('#formProductos #cantidad').attr("disabled", false);

    $('#formProductos #producto_empresa_id').val(1);
    $('#formProductos #producto_empresa_id').trigger('change.select2');

    izzySetSelect2Value('#formProductos #producto_categoria', '');

    $('#formProductos #almacen').val(1);
    $('#formProductos #almacen').trigger('change.select2');

    izzySetSelect2Value('#formProductos #tipo_producto', '');

    $('#formProductos #buscar_producto_empresa').show();
    $('#formProductos #buscar_producto_categorias').show();

    izzySetSelect2Value('#formProductos #medida', '');
    izzyActualizarEquivalenciasProducto(formulario);

    $('#formProductos #producto_activo').attr('checked', true);
    $('#formProductos #estado_producto').show();
    $('#formProductos #grupo_editar_bacode').hide();

    const primeraTasa = [1, 2].find(id => Number(tasas.get(id)?.activar) === 1);
    formulario.elements.producto_isv_factura.checked = primeraTasa !== undefined;
    formulario.elements.producto_isv1.checked = primeraTasa === 1;
    formulario.elements.producto_isv2.checked = primeraTasa === 2;
    formulario.elements.producto_isv_compra.checked = [3, 4].some(id => Number(tasas.get(id)?.activar) === 1);
    $(formulario).data('izzyTasasProducto', tasas);
    izzyPresentarImpuestoProducto();
    ClenProductImage();

    $('#formProductos #proceso_productos').val("Registro de Productos");
    $('#modal_registrar_productos').modal('show', disparador);
}

function ClenProductImage(){
    // Limpiar vistas previas de imágenes - Mismo enfoque simple que en empresas
    $('#productoPreview').html('').hide();
    $('#productoInfo').text('Ningún archivo seleccionado');
    $("#formProductos #preview").attr("src", "").hide();
}
/*FIN FORMULARIO PRODUCTOS*/

function CleanEnterpriseImage(){
    // Limpiar vistas previas de imágenes
    $('#logoPreview').html('').hide();
    $('#firmaPreview').html('').hide();
    $('#logoInfo').text('Ningún archivo seleccionado');
    $('#firmaInfo').text('Ningún archivo seleccionado');
}

//INICIO PROVEEDORES
/*INICIO FORMULARIO PROVEEDORES*/
function modal_proveedores() {
    getDepartamentoProveedores();
    $('#formProveedores').attr({
        'data-form': 'save'
    });
    $('#formProveedores').attr({
        'action': '<?php echo SERVERURL;?>ajax/agregarProveedoresAjax.php'
    });
    $('#formProveedores')[0].reset();
    $('#reg_proveedor').show();
    $('#edi_proveedor').hide();
    $('#delete_proveedor').hide();
    $('#formProveedores #fecha_proveedores').attr('disabled', false);

    //HABILITAR OBJETOS
    $('#formProveedores #nombre_proveedores').attr("readonly", false);
    $('#formProveedores #apellido_proveedores').attr("readonly", false);
    $('#formProveedores #rtn_proveedores').attr("readonly", false);
    $('#formProveedores #fecha_proveedores').attr("readonly", false);
    $('#formProveedores #departamento_proveedores').attr("disabled", false);
    $('#formProveedores #municipio_proveedores').attr("disabled", false);
    $('#formProveedores #dirección_proveedores').attr("disabled", false);
    $('#formProveedores #telefono_proveedores').attr("readonly", false);
    $('#formProveedores #correo_proveedores').attr("readonly", false);
    $('#formProveedores #proveedores_activo').attr("disabled", false);
    $('#formProveedores #estado_proveedores').hide();
    $('#formProveedores #grupo_editar_rtn').hide();

    $('#formProveedores #proceso_proveedores').val("Registro");
    $('#modal_registrar_proveedores').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
}

function getDepartamentoProveedores() {
    var url = '<?php echo SERVERURL;?>core/getDepartamentos.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#formProveedores #departamento_proveedores').html("");
            $('#formProveedores #departamento_proveedores').html(data);
            $('#formProveedores #departamento_proveedores').trigger('change.select2');
        }
    });
}

function getMunicipiosProveedores(municipios_id) {
    var url = '<?php echo SERVERURL;?>core/getMunicipios.php';

    var departamentos_id = $('#formProveedores #departamento_proveedores').val();

    $.ajax({
        type: 'POST',
        url: url,
        data: 'departamentos_id=' + departamentos_id,
        success: function(data) {
            $('#formProveedores #municipio_proveedores').html("");
            $('#formProveedores #municipio_proveedores').html(data);
            $('#formProveedores #municipio_proveedores').trigger('change.select2');
            $('#formProveedores #municipio_proveedores').val(municipios_id);
            $('#formProveedores #municipio_proveedores').trigger('change.select2');
        }
    });
    return false;
}

$('#formProveedores #departamento_proveedores').on('change', function() {
    var url = '<?php echo SERVERURL;?>core/getMunicipios.php';

    var departamentos_id = $('#formProveedores #departamento_proveedores').val();

    $.ajax({
        type: 'POST',
        url: url,
        data: 'departamentos_id=' + departamentos_id,
        success: function(data) {
            $('#formProveedores #municipio_proveedores').html("");
            $('#formProveedores #municipio_proveedores').html(data);
            $('#formProveedores #municipio_proveedores').trigger('change.select2');
        }
    });
    return false;
});
//FIN PROVEEDORES

//INICIO FORMULARIO CAMBIAR CONTRAEÑA
let changingPassword = false;
let passwordModalVersion = 0;
const $passwordForm = $('#form-cambiarcontra');
const $passwordModal = $('#ModalContraseña');
const $passwordFactor = $('#izzy-password-code');

$passwordForm.on('submit', async function (event) {
    event.preventDefault();
    if (changingPassword || $('#Modalcambiarcontra_Edit').prop('disabled') || !this.reportValidity()) return;
    changingPassword = true;
    mostrarRequisitos();
    const version = passwordModalVersion;
    try {
        const response = await $.ajax({url: this.action, method: 'POST', data: $(this).serialize(), dataType: 'json'});
        showNotify('success', 'Cambiar contraseña', response.message);
        if (version === passwordModalVersion) {
            $passwordModal.trigger('izzy:form-baseline').modal('hide');
        }
    } catch (error) {
        if (version !== passwordModalVersion) return;
        const response = error.responseJSON;
        if (response?.code === 'factor_required') {
            $('#izzy-password-factor').prop('hidden', false);
            $passwordFactor.prop({disabled: false, required: true}).trigger('focus');
        } else if (response?.code === 'factor_invalid') {
            $passwordFactor.val('').trigger('focus');
        } else if (response?.code === 'incorrect_password' || response?.code === 'credential_changed') {
            $('#contranaterior').addClass('is-invalid').trigger('focus');
        }
        const fallback = error.status === 401 ? 'Tu sesión terminó. Vuelve a iniciar sesión.'
            : error.status === 403 ? 'La solicitud no está autorizada.'
            : error.status === 503 ? 'El servidor está temporalmente fuera de servicio.'
            : 'No se pudo comunicar con el servidor. Inténtalo de nuevo.';
        showNotify(error.status >= 500 || !error.status ? 'error' : 'warning', 'Cambiar contraseña', response?.message || fallback);
    } finally {
        changingPassword = false;
        mostrarRequisitos();
    }
});

// Mantener los requisitos visibles y validar las tres entradas conjuntamente.
const reglasNuevaClave = [
    ['mayus', /[A-Z]/],
    ['special', /[!@#$%&*¡?¿|°/\+\-.:,;()~<>]/],
    ['numbers', /[0-9]/],
    ['lower', /[a-z]/],
    ['len', /^.{8,}$/u]
];

function mostrarRequisitos() {
    const form = $('#form-cambiarcontra');
    const password = form.find('#nuevacontra').val() || '';
    const confirmation = form.find('#repcontra').val() || '';
    const checked = reglasNuevaClave.map(([id, rule]) => {
        const valid = rule.test(password);
        form.find('#' + id).toggleClass('izzy-rule-complete', valid)
            .find('i').toggleClass('fa-check-circle', valid).toggleClass('fa-circle', !valid);
        return valid;
    });
    const match = password !== '' && password === confirmation;
    form.find('#repcontra').toggleClass('is-invalid', confirmation !== '' && !match).toggleClass('is-valid', match);
    form.find('#nuevacontra').toggleClass('is-valid', checked.every(Boolean));
    $('#izzy-password-match').toggleClass('is-match', match).text(confirmation ? (match ? 'Las contraseñas coinciden.' : 'Las contraseñas son diferentes.') : '');
    const count = checked.filter(Boolean).length;
    form.find('.account-progress span').each(function (index) {
        this.classList.toggle('is-complete', index < count);
    });
    form.find('#mensaje_cambiar_contra').text(count + ' de 5 requisitos cumplidos');
    const previous = form.find('#contranaterior').val();
    const missingFactor = !$passwordFactor.prop('disabled') && !/^[0-9]{6}$/.test($passwordFactor.val());
    $('#Modalcambiarcontra_Edit').prop('disabled', changingPassword || !previous || password === previous || !match || missingFactor || !checked.every(Boolean));
}

$passwordForm.on('input', 'input[type="password"], input[type="text"]', function () {
    if (this.id === 'contranaterior') $(this).removeClass('is-invalid');
    mostrarRequisitos();
});
$('#ModalContraseña').on('hidden.bs.modal', function () {
    passwordModalVersion++;
    $('#izzy-password-factor').prop('hidden', true);
    $passwordFactor.prop({disabled: true, required: false}).val('');
    $('#contranaterior, #nuevacontra, #repcontra').removeClass('is-valid is-invalid').val('').attr('type', 'password');
    mostrarRequisitos();
});

$('#ModalContraseña').on('hidden.bs.modal', function () {
    window.IzzyPasswordVisibility?.conceal(this);
});
//FIN FORMULARIO CAMBIAR CONTRASEÑA

//INICIO FUNCIONES ADICIONALES
function convertDateFormat(string) {
    if (string == null || string == "") {
        var hoy = new Date();
        string = convertDate(hoy);
    }

    var info = string.split('-');
    return info[2] + '/' + info[1] + '/' + info[0];
}

function convertDate(inputFormat) {
    function pad(s) {
        return (s < 10) ? '0' + s : s;
    }
    var d = new Date(inputFormat);
    return [d.getFullYear(), pad(d.getMonth() + 1), pad(d.getDate())].join('-');
}

function today() {
    var hoy = new Date();
    return convertDate(hoy);
}

function getMonth() {
    const hoy = new Date()
    return hoy.toLocaleString('default', {
        month: 'long'
    });
}

function getDay() {
    const hoy = new Date().getDate();
    return hoy;
}
//FIN FUNCIONES ADICIONALES

function abrirReporte(document_id, type, db) {
    // Construir la URL directamente con los parámetros
    var url = "https://wi.fastsolutionhn.com/Rpt/esmultiservicios.aspx?id=" + document_id + "&type=" + type + "&db=" + db;

    // Abrir la URL en una nueva ventana
    window.open(url, "_blank");
}

//INICIO FUNCION PARA OBTENER REPORTES DESDE IIS
/**
 * 
 * @example
 * // Ejemplo 2: Generar un reporte para usuarios específicos
 * var params = {
 *     "user_id": 456,         // ID del usuario
 *     "type": "Usuario",      // Tipo de reporte
 *     "year": 2024            // Año del reporte
 * };
 * viewReport(params);
 * 
 * @throws {Error} Si la URL del servidor no está definida o es inválida.
 * @throws {Error} Si los parámetros enviados no son un objeto válido.
 */
function viewReport_old(params) {
    var url = "<?php echo defined('SERVERURLWINDOWS') ? SERVERURLWINDOWS : ''; ?>";

    if (!url || url.trim() === "") {
        swal({
            title: "Error de conexión",
            content: {
                element: "p",
                attributes: {
                    innerHTML: "No se pudo acceder al servidor de reportes. Esto puede deberse a un problema de conexión o a que el servicio no está disponible.<br><br>📌 <b>Pasos recomendados:</b><br>1️⃣ Verifique su conexión a internet.<br>2️⃣ Intente nuevamente en unos minutos.<br>3️⃣ Si el problema persiste, comuníquese con soporte e informe el siguiente código de error: <b>SERVIDOR_NO_RESPONDE</b>."
                }
            },
            icon: "error",
            button: "Entendido",
            dangerMode: true,
            closeOnEsc: false,
            closeOnClickOutside: false
        });
        return;
    }

    // 📌 Intentar abrir la ventana emergente antes de la redirección para evitar bloqueos
    var reporteWindow = window.open("", "_blank");

    if (!reporteWindow || reporteWindow.closed || typeof reporteWindow.closed === "undefined") {
        swal({
            title: "⚠️ Ventana emergente bloqueada",
            content: {
                element: "p",
                attributes: {
                    innerHTML: "Tu navegador ha bloqueado la ventana emergente del reporte.<br><br>📌 <b>Cómo permitir ventanas emergentes:</b><br>🔹 <b>Google Chrome (Windows/Mac):</b> Haz clic en el ícono de la barra de direcciones (🔕 con una X), selecciona <b>Permitir siempre</b> y recarga la página.<br>🔹 <b>Microsoft Edge:</b> Ve a <b>Configuración > Cookies y permisos del sitio > Ventanas emergentes y redirecciones</b> y permite este sitio.<br>🔹 <b>Mozilla Firefox:</b> Ve a <b>Configuración > Privacidad y seguridad</b>, busca <b>Permitir ventanas emergentes</b> y agrégalo.<br>🔹 <b>Safari en iPhone:</b> Ve a <b>Ajustes > Safari</b> y desactiva <b>Bloquear emergentes, o bloquear ventanas emergentes</b>. Luego, selecciona <b>Permitir</b> cuando Safari pregunte <b>El sitio Web esta intentando abrir una vewntana emergente o algo parecido</b>.<br>🔹 <b>Safari en Mac:</b> Ve a <b>Safari > Configuración > Sitios web > Ventanas emergentes</b> y permite las ventanas para este sitio.<br>🔹 <b>Android (Chrome/Edge):</b> Ve a <b>Configuración > Configuración del sitio > Ventanas emergentes y redirecciones</b> y permite este sitio."
                }
            },
            icon: "warning",
            button: "OK",
            closeOnEsc: false,
            closeOnClickOutside: false
        });
        return;
    }

    // 📌 Redirigir a la URL del reporte
    reporteWindow.location.href = url + "?" + new URLSearchParams(params).toString();
}

function enviarFormulario(url, params, ventana) {
    let form = document.createElement("form");
    form.method = "POST";
    form.action = url;
    form.target = ventana ? ventana.name : "_blank";

    for (let key in params) {
        let input = document.createElement("input");
        input.type = "hidden";
        input.name = key;
        input.value = params[key];
        form.appendChild(input);
    }

    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
}

//FIN FUNCION PARA OBTENER REPORTES DESDE IIS

//INICIO IMPRIMIR FACTURACION
function printQuote(cotizacion_id) {
    params = {
        "id": cotizacion_id,
        "type": "Cotizacion_carta_izzy",
        "db": "<?php echo $IZZY_DB_JS; ?>",
        "demo_sistema": "<?php echo $IZZY_SISTEMA_PRUEBA_JS; ?>"
    };   

    // Llamar a la función para mostrar el reporte
    viewReport(params, "Cotización");
}

function printBill(facturas_id, $print_comprobante) {
    var url = "<?php echo SERVERURL;?>core/getImpresoraComprobante.php";

    $.ajax({
        type: 'POST',
        url: url,
        data: {
            formato: "Factura",
        },
        success: function(data) {
            // Parsear el JSON
            const impresora = JSON.parse(data)[0]; // Acceder a la primera impresora

            // Comprobar si la impresora está activa
            if (impresora && impresora.estado === "1") {
                // Generar la URL con los parámetros de facturas_id y formato
                var params;

                // Eliminar espacios adicionales del formato
                var formato = impresora.formato.trim();                

                if (formato === "Carta") {
                    params = {
                        "id": facturas_id,
                        "type": "Factura_carta_izzy",
                        "db": "<?php echo $IZZY_DB_JS; ?>",
                        "demo_sistema": "<?php echo $IZZY_SISTEMA_PRUEBA_JS; ?>"
                    };
                } else if (formato === "Media Carta") {
                    params = {
                        "id": facturas_id,
                        "type": "Factura_media_izzy",
                        "db": "<?php echo $IZZY_DB_JS; ?>",
                        "demo_sistema": "<?php echo $IZZY_SISTEMA_PRUEBA_JS; ?>"
                    };
                } else if (formato === "Ticket") {
                    params = {
                        "id": facturas_id,
                        "type": "Factura_ticket_izzy",
                        "db": "<?php echo $IZZY_DB_JS; ?>",
                        "demo_sistema": "<?php echo $IZZY_SISTEMA_PRUEBA_JS; ?>"
                    };                
                } else {
                    // Manejar caso donde el formato no sea válido
                    showNotify('error', 'Error', 'El formato de impresión no es válido. Verifica la configuración de la impresora.');
                    return; // Salir si el formato no es válido
                }

                // Llamar a la función para mostrar el reporte
                viewReport(params, "Factura");
            } else {
                // Usando SweetAlert en lugar de alert
                 showNotify('error', 'Error', 'La impresora no está activa. Diríjase al menú de "Configuración" > "Impresoras" para activar la impresora. Después de activarla, podrás reimprimir la factura desde el reporte de facturación.');
            }
        },
        error: function(xhr, status, error) {            
            showNotify('error', 'Error', 'Hubo un problema al procesar la solicitud.');
        }
    });

    return false;
}

document.addEventListener('izzy:nivo-open-invoice', async event => {
    const {id, context, trigger, feedback} = event.detail ?? {};
    if (!Number.isSafeInteger(id) || id < 1 || typeof context !== 'string' ||
        !(trigger instanceof HTMLButtonElement) || !(feedback instanceof HTMLElement)) return;
    event.preventDefault();
    if (trigger.disabled) return;

    trigger.disabled = true;
    feedback.textContent = '';
    try {
        const endpoint = new URL('ajax/nivo-billing-help.php', <?php echo json_encode(SERVERURL, JSON_HEX_TAG); ?>);
        endpoint.searchParams.set('invoice', String(id));
        const response = await fetch(endpoint, {
            credentials: 'same-origin',
            redirect: 'error',
            headers: {'X-Nivo-Context': context}
        });
        const result = await response.json();
        if (!response.ok) {
            feedback.textContent = result.message || 'La factura no está disponible.';
            return;
        }
        if (result.data?.invoice_id !== id) throw new Error();
        printBill(id);
    } catch {
        feedback.textContent = 'No se pudo verificar el acceso a la factura.';
    } finally {
        trigger.disabled = false;
    }
});

function printBillMovil(facturas_id, $print_comprobante) {
    var url = "<?php echo SERVERURL;?>core/getImpresoraComprobante.php";

    $.ajax({
        type: 'POST',
        url: url,
        data: {
            formato: "Factura",
        },
        success: function(data) {
            // Parsear el JSON
            const impresora = JSON.parse(data)[0]; // Acceder a la primera impresora

            // Comprobar si la impresora está activa
            if (impresora && impresora.estado === "1") {
                // Generar la URL con los parámetros de facturas_id y formato
                var params;

                // Eliminar espacios adicionales del formato
                var formato = impresora.formato.trim();                

                if (formato === "Carta") {
                    params = {
                        "id": facturas_id,
                        "type": "Factura_carta_izzy",
                        "db": "<?php echo $IZZY_DB_JS; ?>",
                        "demo_sistema": "<?php echo $IZZY_SISTEMA_PRUEBA_JS; ?>"
                    };
                } else if (formato === "Media Carta") {
                    params = {
                        "id": facturas_id,
                        "type": "Factura_media_izzy",
                        "db": "<?php echo $IZZY_DB_JS; ?>",
                        "demo_sistema": "<?php echo $IZZY_SISTEMA_PRUEBA_JS; ?>"
                    };
                } else if (formato === "Ticket") {
                    params = {
                        "id": facturas_id,
                        "type": "Factura_ticket_izzy",
                        "db": "<?php echo $IZZY_DB_JS; ?>",
                        "demo_sistema": "<?php echo $IZZY_SISTEMA_PRUEBA_JS; ?>"
                    };                
                } else {
                    // Manejar caso donde el formato no sea válido
                    showNotify('error', 'Error', 'El formato de impresión no es válido. Verifica la configuración de la impresora.');
                    return; // Salir si el formato no es válido
                }

                // Llamar a la función para mostrar el reporte
                viewReport_old(params);
            } else {
                // Usando SweetAlert en lugar de alert
                 showNotify('error', 'Error', 'La impresora no está activa. Diríjase al menú de "Configuración" > "Impresoras" para activar la impresora. Después de activarla, podrás reimprimir la factura desde el reporte de facturación.');
            }
        },
        error: function(xhr, status, error) {            
            showNotify('error', 'Error', 'Hubo un problema al procesar la solicitud.');
        }
    });

    return false;
}

function printBillReporteVentas(facturas_id, print_comprobante) {
    var url = "<?php echo SERVERURL;?>core/getImpresoraComprobante.php";

    $.ajax({
        type: 'POST',
        url: url,
        data: {
            formato: "Factura",
        },
        success: function(data) {
            // Parsear el JSON
            const impresora = JSON.parse(data)[0]; // Acceder a la primera impresora

            // Comprobar si la impresora está activa
            if (impresora && impresora.estado === "1") {
                // Generar la URL con los parámetros de facturas_id y formato
                var params;

                // Eliminar espacios adicionales del formato
                var formato = impresora.formato.trim();                

                if (formato === "Carta") {
                    params = {
                        "id": facturas_id,
                        "type": "Factura_carta_izzy",
                        "db": "<?php echo $IZZY_DB_JS; ?>",
                        "demo_sistema": "<?php echo $IZZY_SISTEMA_PRUEBA_JS; ?>"
                    };
                } else if (formato === "Media Carta") {
                    params = {
                        "id": facturas_id,
                        "type": "Factura_media_izzy",
                        "db": "<?php echo $IZZY_DB_JS; ?>",
                        "demo_sistema": "<?php echo $IZZY_SISTEMA_PRUEBA_JS; ?>"
                    };
                } else if (formato === "Ticket") {
                    params = {
                        "id": facturas_id,
                        "type": "Factura_ticket_izzy",
                        "db": "<?php echo $IZZY_DB_JS; ?>",
                        "demo_sistema": "<?php echo $IZZY_SISTEMA_PRUEBA_JS; ?>"
                    };                
                } else {
                    // Manejar caso donde el formato no sea válido
                    showNotify('error', 'Error', 'El formato de impresión no es válido. Verifica la configuración de la impresora.');
                    return; // Salir si el formato no es válido
                }

                // Llamar a la función para mostrar el reporte
                viewReport(params, "Factura");
            } else {
                // Usando SweetAlert en lugar de alert
                swal({
                    title: "Error",
                    text: "La impresora no está activa. Diríjase al menú de 'Configuración' > 'Impresoras' para activar la impresora. Después de activarla, podrás reimprimir la factura desde el reporte de facturación.",
                    icon: "error",
                    buttons: {
                        confirm: {
                            text: "Cerrar",
                            closeModal: true,
                        },
                    },
                    dangerMode: true,
                    closeOnEsc: false,
                    closeOnClickOutside: false // Desactiva el cierre al hacer clic fuera
                });
            }
        },
        error: function(xhr, status, error) {            
            showNotify('error', 'Error', 'Hubo un problema al procesar la solicitud.');
        }
    });
}

function printBillComprobanteReporteVentas(facturas_id, print_comprobante) {
    var url = "<?php echo SERVERURL;?>core/getImpresoraComprobante.php";

    $.ajax({
        type: 'POST',
        url: url,
        data: {
            formato: "Comprobante",
        },
        success: function(data) {
            // Parsear el JSON
            const impresora = JSON.parse(data)[0]; // Acceder a la primera impresora

            // Comprobar si la impresora está activa
            if (impresora && impresora.estado == 1) {
                var baseUrl = '<?php echo SERVERURL;?>core/';
                var endpoint = 'generaComprobanteEntrega.php';

                // Generar la URL con los parámetros de facturas_id y formato
                var params = `?facturas_id=${facturas_id}&formato=${impresora.formato}`;

                // Abrir la URL generada
                window.open(baseUrl + endpoint + params);
            } else {
                // Usando SweetAlert en lugar de alert
                showNotify('error', 'Error', 'No hay impresoras activas o configuradas.');
            }
        },
        error: function(xhr, status, error) {
            showNotify('error', 'Error', 'Hubo un problema al procesar la solicitud.');
        }
    });
}

function printComprobanteCajas(apertura_id) {
    var url = "<?php echo SERVERURL;?>core/llenarDataTableImpresora.php";

    $.ajax({
        type: 'POST',
        url: url,
        data: {
            id: 1,
        },
        success: function(data) {
            params = {
                "id": apertura_id,
                "type": "Comprobante_caja_izzy",
                "db": "<?php echo $IZZY_DB_JS; ?>",
                "demo_sistema": "<?php echo $IZZY_SISTEMA_PRUEBA_JS; ?>"
            };   

            // Llamar a la función para mostrar el reporte
            viewReport(params, "Comprobante de Caja");
        }
    });
}

function printPurchase(compras_id) {
  var url = '<?php echo SERVERURL; ?>core/generaCompra.php?compras_id=' + compras_id;

  abrirDocumentoEnModal(url, "Documento de compra");
}

//INICIO ENVIAR COTIZACION POR CORREO ELECTRONICO
//INICIO ENVIAR COTIZACION POR CORREO ELECTRONICO
function mailQuote(cotizacion_id) {
    return window.izzyEmailDocument?.('cotizacion',Number(cotizacion_id));
}

function getNumeroCotizacion(cotizacion_id) {
    var url = '<?php echo SERVERURL; ?>core/getNoCotizacion.php';
    var noFactura = '';

    $.ajax({
        type: 'POST',
        url: url,
        async: false,
        data: 'cotizacion_id=' + cotizacion_id,
        success: function(data) {
            var datos = eval(data);
            noFactura = datos[0];
        }
    });
    return noFactura;
}
//FIN ENVIAR COTIZACION POR CORREO ELECTRONICO

//INICIO ENVIAR FACTURA POR CORREO ELECTRONICO
function mailBill(facturas_id) {
    return window.izzyEmailDocument?.('factura',Number(facturas_id));
}

function getNumeroFactura(facturas_id) {
    var url = '<?php echo SERVERURL; ?>core/getNoFactura.php';
    var noFactura = '';

    $.ajax({
        type: 'POST',
        url: url,
        async: false,
        data: 'facturas_id=' + facturas_id,
        success: function(data) {
            var datos = eval(data);
            noFactura = datos[0];
        }
    });
    return noFactura;
}

function getNumeroCompra(compras_id) {
    var url = '<?php echo SERVERURL; ?>core/getNoCompra.php';
    var noCompra = '';

    $.ajax({
        type: 'POST',
        url: url,
        async: false,
        data: 'compras_id=' + compras_id,
        success: function(data) {
            var datos = eval(data);
            noCompra = datos[0];
        }
    });
    return noCompra;
}
//FIN ENVIAR FACTURA POR CORREO ELECTRONICO

/*INICIO FORMULARIO COLABORADORES*/
function modal_colaboradores() {
    getPuestoColaboradores();
    $('#formColaboradores').attr({
        'data-form': 'save'
    });
    $('#formColaboradores').attr({
        'action': '<?php echo SERVERURL;?>ajax/agregarColaboradorAjax.php'
    });
    $('#formColaboradores')[0].reset();
    $('#reg_colaborador').show();
    $('#edi_colaborador').hide();
    $('#delete_colaborador').hide();

    //HABILITAR OBJETOS
    $('#formColaboradores #nombre_colaborador_perfil').attr('readonly', false);
    $('#formColaboradores #identidad_colaborador').attr('readonly', false);
    $('#formColaboradores #telefono_colaborador').attr('readonly', false);
    $('#formColaboradores #puesto_colaborador').attr('disabled', false);
    $('#formColaboradores #estado_colaborador').attr('disabled', false);
    $('#formColaboradores #colaboradores_activo').attr('disabled', false);
    $('#formColaboradores #colaborador_empresa_id').attr('disabled', false);
    $('#formColaboradores #fecha_ingreso_colaborador').attr('disabled', false);
    $('#formColaboradores #fecha_egreso_colaborador').attr('disabled', false);
    $('#formColaboradores #buscar_colaborador_empresa').show();
    $('#formColaboradores #estado_colaboradores').hide();

    $('#formColaboradores #datosClientes').hide();
    $('#formColaboradores #estado_colaborador').hide();

    $('#formColaboradores #proceso_colaboradores').val("Registro");
    $('#modal_registrar_colaboradores').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
}

function getPuestoColaboradores() {
    return $.ajax({
        url: "<?php echo SERVERURL; ?>core/getPuestoColaboradores.php",
        type: "POST",
        dataType: "json",
        success: function(response) {
            const select = $('#formColaboradores #puesto_colaborador');
            select.empty();
            
            if(response.success) {
                response.data.forEach(puesto => {
                    select.append(new Option(puesto.nombre, puesto.puestos_id));
                });
            } else {
                select.append('<option value="">No hay colaboradores disponibles</option>');
            }
            
            select.trigger('change.select2');
        },
        error: function(xhr) {
            showNotify("error", "Error", "Error de conexión al cargar colaboradores");
            $('#formColaboradores #puesto_colaborador').html('<option value="">Error al cargar</option>');
            $('#formColaboradores #puesto_colaborador').trigger('change.select2');
        }
    });
}

function getEmpresaColaboradores() {
    return $.ajax({
        url: "<?php echo SERVERURL; ?>core/getEmpresa.php",
        type: "POST",
        dataType: "json",
        success: function(response) {
            const select = $('#formColaboradores #colaborador_empresa_id');
            select.empty();
            
            if(response.success) {
                response.data.forEach(empresa => {
                    select.append(new Option(empresa.nombre, empresa.empresa_id));
                });
                
                // Establecer valor por defecto si existe
                if(response.data.length > 0) {
                    select.val(1); // O el valor que necesites por defecto
                    select.trigger('change.select2');
                }
            } else {
                select.append('<option value="">No hay empresas disponibles</option>');
                showNotify("warning", "Advertencia", response.message || "No se encontraron empresas");
            }
            
            select.trigger('change.select2');
        },
        error: function(xhr) {
            showNotify("error", "Error", "Error de conexión al cargar empresas");
            $('#formColaboradores #colaborador_empresa_id').html('<option value="">Error al cargar</option>');
            $('#formColaboradores #colaborador_empresa_id').trigger('change.select2');
        }
    });
}
/*FIN FORMULARIO COLABORADORES*/

//INICIO CAMBIAR CONTRASEÑA
$('#cambiar_contraseña_usuarios_sistema, [data-account-password]').on('click', function(e) {
    e.preventDefault();

    // Resto del código para abrir el modal
    $('#ModalContraseña').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    }, this);

    // Mostrar condiciones de seguridad después de abrir el modal
    mostrarRequisitos();
});
//FIN CAMBIAR CONTRASEÑA


//FIN MARCAR ASISTENCIA
$('#marcarAsistencia').on('click', function(e) {
    e.preventDefault();

    $('#formAsistencia')[0].reset();
    $('#reg_asistencia').show();
    $('#edi_asistencia').hide();
    $('#formAsistencia #proceso_asistencia').val("Registro");
    $('#formAsistencia #asistencia_empleado').val(<?php echo (int)($_SESSION['colaborador_id_sd'] ?? 0); ?>);
    $('#formAsistencia #fechaAsistencia').hide();
    $('#formAsistencia #marcarAsistencia_id').val(1);

    $('#formAsistencia #asistencia_empleado').trigger('change.select2');
    $('#formAsistencia #grupoHora').show();
    $('#formAsistencia #grupoHorai').hide();
    $('#formAsistencia #grupoHoraf').hide();
    $('#formAsistencia #grupoHoraComentario').hide();
    actualizarHoraInicioAsistencia();

    $('#modal_registrar_asistencia').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
});


$('#formAsistencia').on('submit', function(e) {
    e.preventDefault();

    // 1. Refrescar Select2 si existen
    if ($('select').length) {
        $('select').trigger('change.select2');
    }

    // 2. Construir objeto de datos manualmente
    const getValue = (selector) => $(selector).val();
    const formData = {
        asistencia_id: getValue('#asistencia_id'),
        asistencia_empleado: getValue('#asistencia_empleado'),
        fecha: getValue('#fecha'),
        hora: getValue('#hora'),
        horaf: getValue('#horagf') || null,
        comentario: getValue('#comentario') || '',
        marcarAsistencia_id: getValue('#marcarAsistencia_id') || 0
    };

    // 3. Validación básica en cliente
    const requiredFields = ['asistencia_empleado', 'fecha'];
    const missingFields = requiredFields.filter(field => !formData[field]);
    
    if (missingFields.length > 0) {
        showNotify('error', 'Error', `Faltan campos requeridos: ${missingFields.join(', ')}`);
        return;
    }

    // 4. Determinar si es creación o edición
    const isEdit = !!(formData.asistencia_id && String(formData.asistencia_id).trim() !== '' && formData.asistencia_id !== '0');

    const url = isEdit ? '<?php echo SERVERURL;?>core/asistencia/modificarAsistenciaAjax.php' 
                      : '<?php echo SERVERURL;?>core/asistencia/addAsistenciaMarcajeAjax.php';

    // 5. Configuración de SweetAlert dinámica
    swal({
        title: isEdit ? "¿Actualizar asistencia?" : "¿Registrar asistencia?",
        text: isEdit ? "Confirma los cambios en el registro" : "Confirma que deseas registrar esta asistencia",
        icon: "info",
        buttons: {
            cancel: { 
                text: "Cancelar", 
                visible: true, 
                className: "btn-light" 
            },
            confirm: { 
                text: isEdit ? "Sí, actualizar" : "Sí, registrar",
                className: "btn-primary"
            }
        },
        dangerMode: false,
        closeOnEsc: false,
        closeOnClickOutside: false
    }).then((willConfirm) => {
        if (willConfirm) {
            // 6. Deshabilitar botón durante el envío
            const submitBtn = isEdit ? $('#edi_asistencia') : $('#reg_asistencia');
            const originalBtnHtml = submitBtn.html();
            submitBtn.prop('disabled', true)
                    .html('<i class="fas fa-spinner fa-spin"></i> Procesando...');

            // 7. Enviar datos
            $.ajax({
                type: "POST",
                url: url,
                data: formData,
                dataType: "json",
                success: function(response) {
                    // Restaurar botón
                    submitBtn.prop('disabled', false).html(originalBtnHtml);
                    
                    // Mostrar notificación
                    if (response.Alerta) {
                        showNotify(response.Tipo, response.Titulo, response.Texto);
                    } else if (response.status) {
                        showNotify(response.status, response.title || "Respuesta", response.message);
                    }
                    
                    // Manejar respuesta exitosa
                    if ((response.Alerta && response.Alerta === "recargar") || response.status === "success") {
                        // Actualizar la tabla si la función existe
                        if (typeof listar_asistencia === 'function') {
                            listar_asistencia();
                        }
                        
                        // Cerrar modal después de 1.5 segundos
                        setTimeout(() => {
                            $('#modal_registrar_asistencia').modal('hide');
                            
                            // Resetear formulario y estado
                            $('#formAsistencia')[0].reset();
                            $('#reg_asistencia').hide();
                            $('#edi_asistencia').hide();
                            $('#formAsistencia').attr('data-form', '');
                            
                            // Mostrar campos apropiados
                            $('#grupoHora').show();
                            $('#grupoHorai').hide();
                            $('#grupoHoraf').hide();
                        }, 1500);
                    }
                    
                    // Resaltar campos con error si existen
                    if (response.missing_fields) {
                        $('.is-invalid').removeClass('is-invalid');
                        response.missing_fields.forEach(field => {
                            $(`[name="${field}"], #${field}`).addClass('is-invalid');
                        });
                    }
                },
                error: function(xhr) {
                    // Restaurar botón
                    submitBtn.prop('disabled', false).html(originalBtnHtml);
                    
                    // Manejo de errores mejorado
                    let errorMsg = "Error al procesar la solicitud";
                    try {
                        const errorResponse = JSON.parse(xhr.responseText);
                        errorMsg = errorResponse.message || errorResponse.Texto || errorMsg;
                    } catch (e) {
              
                    }
                    
                    showNotify("error", "Error de conexión", errorMsg);
                   
                }
            });
        }
    });
});

$('#formAsistencia #asistencia_empleado').on('change', function() {
    if ($('#formAsistencia #marcarAsistencia_id').val() == 1) {
        actualizarHoraInicioAsistencia();
    }
});

//FIN MARCAR ASISTENCIA

// Función para cargar código de cliente y PIN - Versión Final
async function cargarDatosCliente() {
    if (<?= json_encode(IZZY_PUBLIC_DEMO) ?>) return;
    try {
        const response = await $.ajax({
            url: '<?php echo SERVERURL; ?>core/getCodigoCliente.php',
            type: 'POST',
            dataType: 'json'
        });

        // Ocultar/mostrar elementos según si es DB_MAIN
        if (response.is_main_db) {
            // Si es la base de datos principal, ocultamos todo relacionado con PIN
            $('#badge-codigo-cliente').addClass('d-none');
            $('#ver-pin-usuario').addClass('d-none');
            return null;
        }

        // Validación del código de cliente para bases de datos no principales
        if (response.success && response.codigo_cliente && !isNaN(response.codigo_cliente)) {
            const codigo = String(response.codigo_cliente).trim();
            
            // Actualizar UI del código de cliente
            $('#badge-codigo-cliente')
                .text('CLIENTE: ' + codigo)
                .removeClass('d-none bg-secondary bg-danger')
                .addClass('bg-primary');
            
            // Mostrar opción de PIN y cargarlo
            $('#ver-pin-usuario').removeClass('d-none');
            await cargarPinCliente(codigo, false);
            
            return codigo;
        } else {
            // Manejar caso cuando no hay código de cliente válido
            $('#badge-codigo-cliente')
                .text('Sin código')
                .removeClass('bg-primary d-none')
                .addClass('bg-warning');
                
            $('#ver-pin-usuario').addClass('d-none');
            
            throw new Error(response.error || 'Código de cliente no disponible para esta base de datos');
        }
    } catch (error) {        
        $('#ver-pin-usuario').addClass('d-none');
        $('#badge-codigo-cliente')
            .text('Error')
            .removeClass('d-none bg-primary')
            .addClass('bg-danger');
            
        mostrarErrorCliente(error.message || 'Error al cargar datos del cliente');
        return null;
    }
}

// Función para cargar/actualizar el PIN - Versión Final
async function cargarPinCliente(codigoCliente, generateNew = false) {
    // Validación robusta del código de cliente
    if (!codigoCliente || isNaN(codigoCliente)) {
        mostrarErrorBadgePin('Código inválido');
        return null;
    }

    try {
        const response = await $.ajax({
            url: '<?php echo SERVERURL;?>core/generarPinCliente.php',
            type: 'POST',
            data: {
                codigoCliente: codigoCliente,
                generateNew: generateNew ? 1 : 0
            },
            dataType: 'json'
        });

        if (response.success && response.pin) {
            const pin = String(response.pin);
            actualizarUIPin(pin);
            return pin;
        } else {
            throw new Error(response.error || 'PIN no generado');
        }
    } catch (error) {        
        mostrarErrorBadgePin(error.message);
        return null;
    }
}

// Helper para actualizar la UI del PIN
function actualizarUIPin(pin) {
    $('#badge-pin-cliente')
        .text(pin.slice(-4) + '...')
        .removeClass('bg-danger d-none')
        .addClass('bg-info');
        
    $('#ver-pin-usuario').attr('data-content', `
        <div class="pin-popover-content">
            <div class="pin-header">
                <i class="fas fa-lock mr-2"></i>
                <span>Tu PIN de acceso</span>
            </div>
            <div class="pin-value">${pin}</div>
            <div class="pin-footer">
                <small class="text-muted">Válido por 5 minutos</small>
                <button class="btn btn-sm btn-outline-primary btn-regenerate-pin mt-2">
                    <i class="fas fa-sync-alt mr-1"></i> Regenerar
                </button>
            </div>
        </div>
    `);
}

// Helper para mostrar errores en el badge del PIN
function mostrarErrorBadgePin(mensaje) {
    $('#badge-pin-cliente')
        .text('Error')
        .removeClass('bg-info')
        .addClass('bg-danger');
        
    if (mensaje) {        
        mostrarErrorCliente(mensaje);
    }
}

// Mostrar error con notificación
function mostrarErrorCliente(mensaje) {
    showNotify("error", "Error", mensaje);
}

// Inicializar popover
function inicializarPopoverPIN() {
    $('#ver-pin-usuario').popover({
        html: true,
        placement: 'right',
        trigger: 'click',
        container: 'body',
        template: `
            <div class="popover pin-popover" role="tooltip">
                <div class="popover-arrow"></div>
                <div class="popover-body"></div>
            </div>
        `
    });
    
    // Cerrar popover al hacer clic fuera
    $(document).on('click', function(e) {
        if ($(e.target).data('toggle') !== 'popover'
            && $(e.target).parents('[data-toggle="popover"]').length === 0
            && $(e.target).parents('.popover.in').length === 0) { 
            $('#ver-pin-usuario').popover('hide');
        }
    });
    
    // Manejar regeneración de PIN desde el popover
    $(document).on('click', '.btn-regenerate-pin', async function() {
        const codigoCliente = $('#badge-codigo-cliente').text().replace('CLIENTE: ', '');
        if (codigoCliente) {
            await cargarPinCliente(codigoCliente, true);
            $('#ver-pin-usuario').popover('hide');
            showNotify("success", "PIN actualizado", "Se ha generado un nuevo PIN");
        }
    });
}

// GENERAR PIN - Versión Final
async function generatePin(generateNew) {
    const codigoCliente = $('#formColaboradores #cliente_codigo_colaborador').val();
    const main_db = $('#formColaboradores #main_db').val();

    // No generar PIN si es la base de datos principal
    if (main_db === "true") {
        return;
    }

    // Validación estricta para bases de datos no principales
    if (!codigoCliente || isNaN(codigoCliente)) {
        showNotify("error", "Error", "Código de cliente no válido");
        return;
    }

    try {
        const response = await $.ajax({
            url: '<?php echo SERVERURL; ?>core/generarPinCliente.php',
            type: 'POST',
            data: {
                codigoCliente: codigoCliente,
                generateNew: generateNew
            },
            dataType: 'json'
        });

        // Verificación robusta de la respuesta
        if (response && response.pin !== undefined && response.pin !== null) {
            const pinDisplay = String(response.pin);
            
            // Actualizar UI
            $('#formColaboradores #pin_colaborador').val(pinDisplay);
            actualizarUIPin(pinDisplay);
            
            showNotify("success", "PIN generado", "Se ha creado un nuevo PIN");
        } else {
            throw new Error(response.error || 'No se recibió un PIN válido del servidor');
        }
    } catch (error) {        
        mostrarErrorBadgePin(error.message);
        showNotify("error", "Error de conexión", "No se pudo generar el PIN");
    }
}

// CONSULTAR CÓDIGO DE CLIENTE - Versión Final
async function getCodigoCliente() {
    if (<?= json_encode(IZZY_PUBLIC_DEMO) ?>) return;
    try {
        const response = await $.ajax({
            url: '<?php echo SERVERURL; ?>core/getCodigoCliente.php',
            type: 'POST',
            dataType: 'json'
        });

        // Asignar valores con validación
        const codigoCliente = response.codigo_cliente || '';
        $('#formColaboradores #cliente_codigo_colaborador').val(codigoCliente); 
        $('#formColaboradores #main_db').val(response.is_main_db);

        // Mostrar/ocultar sección de PIN según el tipo de DB
        if (response.is_main_db) {
            $('#formColaboradores #datosClientes').hide();
            $('#badge-codigo-cliente').addClass('d-none');
        } else {
            $('#formColaboradores #datosClientes').show();
            
            // Generar PIN solo si hay código de cliente válido
            if (response.success && codigoCliente && !isNaN(codigoCliente)) {
                await generatePin(0);
            }
        }
    } catch (error) {
        
    }
}

// MODIFICAR PERFIL USUARIO SISTEMA - Versión Final
$('#modal_registrar_colaboradores').on('hidden.bs.modal', function() {
    $(this).removeClass('izzy-profile-modal');
    $('#izzy-profile-summary').addClass('d-none');
    $('#izzy-colaborador-modal-title').text('Gestión de colaboradores');
});
$('#modificar_perfil_usuario_sistema').on('click', async function(e) {
    e.preventDefault();
    const trigger = this;
    const $trigger = $(trigger);
    if ($trigger.attr('aria-busy') === 'true' || $('#modal_registrar_colaboradores').hasClass('show')) return;
    $trigger.attr('aria-busy', 'true');
    const $profile = $('#modal_registrar_colaboradores');
    try {
        const [valores] = await Promise.all([
            $.ajax({url: '<?php echo SERVERURL;?>core/editarColaboradoresUsuario.php', type: 'POST', dataType: 'json'}),
            getCodigoCliente(), getPuestoColaboradores(), getEmpresaColaboradores()
        ]);
        $('#izzy-colaborador-modal-title').text('Mi perfil');
        $('#estado_colaboradores').hide();
        $('#modal_registrar_colaboradores').addClass('izzy-profile-modal');
        $('#izzy-profile-summary').removeClass('d-none');
        const nombre = String(valores[0] || 'Mi perfil').trim();
        $('#izzy-profile-name').text(nombre);
        const customerCode = $('#badge-codigo-cliente').text().trim().match(/\d+$/)?.[0];
        $('#izzy-profile-customer').prop('hidden', !customerCode).text(customerCode ? 'Código del cliente ' + customerCode : '');
        $('#izzy-profile-initials').text(nombre.split(/\s+/).slice(0, 2).map(word => word.charAt(0)).join('').toUpperCase());

        // Configurar formulario
        $('#formColaboradores').attr({
            'data-form': 'update',
            'action': '<?php echo SERVERURL;?>ajax/modificarColaboradorAjaxMain.php'
        });
        
        // Mostrar/ocultar elementos
        $('#reg_colaborador').hide();
        $('#edi_colaborador').show();
        $('#delete_colaborador').hide();
        
        izzyRefreshSelect2($('#formColaboradores').find('select'));

        // Llenar valores del formulario
        $('#formColaboradores #nombre_colaborador_perfil').val(valores[0]).attr('readonly', false);
        $('#formColaboradores #identidad_colaborador').val(valores[1]).attr('readonly', false);
        $('#formColaboradores #telefono_colaborador').val(valores[2]).attr('readonly', false);
        $('#formColaboradores #puesto_colaborador').val(valores[3]).prop('disabled', true).trigger('change.select2');
        $('#formColaboradores #colaborador_empresa_id').val(valores[4]).prop('disabled', true).trigger('change.select2');
        $('#formColaboradores #colaborador_id').val(valores[9]);
        $('#formColaboradores #fecha_ingreso_colaborador').val(valores[7]).attr('disabled', true);
        $('#formColaboradores #fecha_egreso_colaborador').val(valores[8]).attr('disabled', true);
        
        const profileText = id => $('#formColaboradores #' + id + ' option:selected')
            .filter(function () { return this.value !== ''; }).text().trim();
        const position = profileText('puesto_colaborador');
        const company = profileText('colaborador_empresa_id');
        $('#izzy-profile-affiliation').text([position, company].filter(Boolean).join(' · '));
        $('[data-profile-position]').text(position || 'Sin cargo registrado');
        $('[data-profile-company]').text(company || 'Sin empresa registrada');
        $('[data-account-profile-role]').removeClass('account-pill account-pill--info').text('Sin consultar');

        // Configurar checkbox
        $('#formColaboradores #colaboradores_activo').prop('checked', valores[5] == 1);

        $('#formColaboradores #estado_colaborador').hide();
        
        await $profile.triggerHandler('izzy:profile-prepare');
        $profile.modal({show: true, keyboard: false, backdrop: 'static'}, trigger);
    } catch {
        showNotify('error', 'Mi perfil', 'No se pudo cargar el perfil. Inténtalo de nuevo.');
    } finally {
        $trigger.removeAttr('aria-busy');
    }
});

// Evento para regenerar PIN desde botón
$(document).on('click', '#regenerar-pin', async function() {
    const codigoCliente = $('#badge-codigo-cliente').text().replace('CLIENTE: ', '');
    if (codigoCliente) {
        await cargarPinCliente(codigoCliente, true);
        showNotify("success", "PIN actualizado", "Se ha generado un nuevo PIN");
    }
});

// Evento para mostrar modal del PIN
$(document).on('click', '#ver-pin-usuario', function(e) {
    e.preventDefault();
    $('#pinModal').modal('show');
});

// Inicialización al cargar la página
$(document).ready(function() {
    inicializarPopoverPIN();
    cargarDatosCliente();
    
    // Actualizar PIN periódicamente (cada minuto) solo si no es DB_MAIN
    setInterval(async function() {
        const main_db = $('#formColaboradores #main_db').val();
        if (main_db === "true") return;
        
        const codigoCliente = $('#badge-codigo-cliente').text().replace('CLIENTE: ', '');
        if (codigoCliente) {
            await cargarPinCliente(codigoCliente, false);
        }
    }, 60000);
    
    // Evento para botón Generar PIN
    $('#generarPin').on('click', function(event) {
        event.preventDefault();
        generatePin(1);
    });
});

function getImagenHeaderConsulta(callback) {
    var url = '<?php echo SERVERURL;?>core/get_image.php';

    $.ajax({
        type: 'GET',
        url: url,
        dataType: 'text',
        cache: false,
        timeout: 15000
    }).done(function(respuesta) {
        var source = izzyExtraerFuenteImagen(respuesta);
        callback(izzyFuenteImagenValida(source) ? source : '');
    }).fail(function() {
        callback('');
    });
}

window.IZZY_MARCA_PDF = window.IZZY_MARCA_PDF || {
    logoDataUrl: null,
    logoSource: null,
    logoDisponible: false,
    logoCargando: false,
    empresaNombre: ''
};

var imagen = (
    typeof window.IZZY_MARCA_PDF.logoDataUrl === 'string' &&
    window.IZZY_MARCA_PDF.logoDataUrl.indexOf('data:image/') === 0
) ? window.IZZY_MARCA_PDF.logoDataUrl : null;

function izzyNombreEmpresaDesdeDb() {
    var db = String(window.IZZY_DB_ACTUAL || (typeof DB_MAIN !== 'undefined' ? DB_MAIN : '') || '').trim();
    if (!db) return 'EMPRESA';

    db = db.replace(/_izzy$/i, '').replace(/[_-]+/g, ' ').replace(/\s+/g, ' ').trim();
    return db ? db.toUpperCase() : 'EMPRESA';
}

function izzyNombreEmpresaDesdeDom() {
    var selectores = [
        '[data-empresa-nombre]',
        '#nombreEmpresa',
        '#empresa_nombre',
        '#nombre_empresa',
        '.empresa-nombre',
        '.nombre-empresa'
    ];

    for (var i = 0; i < selectores.length; i++) {
        var $el = $(selectores[i]).first();
        if (!$el.length) continue;

        var valor = String($el.attr('data-empresa-nombre') || $el.val() || $el.text() || '').trim();
        if (valor && !/^(?:seleccione(?: una)? empresa|empresa|todas? las empresas|todos)$/i.test(valor)) return valor;
    }

    var $option = $('select[id*="empresa"], select[name*="empresa"]').find('option:selected').filter(function() {
        var texto = String($(this).text() || '').trim();
        return texto && !/^(?:seleccione(?: una)? empresa|empresa|todas? las empresas|todos)$/i.test(texto);
    }).first();

    return $option.length ? String($option.text() || '').trim() : '';
}

window.izzyObtenerNombreEmpresaPdf = function(callback) {
    var cache = String(window.IZZY_MARCA_PDF.empresaNombre || '').trim();
    if (cache) {
        callback(cache);
        return;
    }

    var desdeDom = izzyNombreEmpresaDesdeDom();
    if (desdeDom) {
        window.IZZY_MARCA_PDF.empresaNombre = desdeDom;
        callback(desdeDom);
        return;
    }

    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/getEmpresa.php',
        dataType: 'text',
        timeout: 12000
    }).done(function(raw) {
        var nombre = '';
        var texto = String(raw || '').trim();

        try {
            var json = JSON.parse(texto);
            if (json && json.success && Array.isArray(json.data) && json.data.length) {
                nombre = String(json.data[0].nombre || json.data[0].empresa || '').trim();
            }
        } catch (e) {}

        if (!nombre && texto) {
            try {
                var $select = $('<select></select>').html(texto);
                $select.find('option').each(function() {
                    var candidato = String($(this).text() || '').trim();
                    if (!nombre && candidato && !/^(?:seleccione(?: una)? empresa|empresa|todas? las empresas|todos)$/i.test(candidato)) {
                        nombre = candidato;
                    }
                });
            } catch (e2) {}
        }

        nombre = nombre || izzyNombreEmpresaDesdeDb();
        window.IZZY_MARCA_PDF.empresaNombre = nombre;
        callback(nombre);
    }).fail(function() {
        var nombre = izzyNombreEmpresaDesdeDb();
        window.IZZY_MARCA_PDF.empresaNombre = nombre;
        callback(nombre);
    });
};

window.izzyObtenerLogoPdf = function(callback) {
    if (typeof imagen === 'string' && imagen.indexOf('data:image/') === 0) {
        callback(imagen);
        return;
    }

    var state = window.IZZY_MARCA_PDF;
    if (typeof state.logoDataUrl === 'string' && state.logoDataUrl.indexOf('data:image/') === 0) {
        imagen = state.logoDataUrl;
        callback(state.logoDataUrl);
        return;
    }

    var intentos = 0;
    (function esperar() {
        if (typeof imagen === 'string' && imagen.indexOf('data:image/') === 0) {
            callback(imagen);
            return;
        }

        if (state.logoCargando && intentos < 20) {
            intentos++;
            setTimeout(esperar, 100);
            return;
        }

        callback(null);
    })();
};

window.izzyObtenerMarcaPdf = function(callback) {
    var marca = { logoDataUrl: null, empresaNombre: '' };
    var pendientes = 2;

    function completar() {
        pendientes--;
        if (pendientes <= 0) callback(marca);
    }

    window.izzyObtenerLogoPdf(function(logoDataUrl) {
        marca.logoDataUrl = (typeof logoDataUrl === 'string' && logoDataUrl.indexOf('data:image/') === 0)
            ? logoDataUrl
            : null;
        completar();
    });

    window.izzyObtenerNombreEmpresaPdf(function(nombreEmpresa) {
        marca.empresaNombre = String(nombreEmpresa || izzyNombreEmpresaDesdeDb() || 'EMPRESA').trim();
        completar();
    });
};

(function izzyInicializarLogoGlobal() {
    var state = window.IZZY_MARCA_PDF;
    state.logoCargando = true;

    getImagenHeaderConsulta(function(imageUrl) {
        state.logoSource = imageUrl || null;

        if (!imageUrl) {
            state.logoDisponible = false;
            state.logoCargando = false;
            imagen = null;
            return;
        }

        toDataURL(
            imageUrl,
            function(dataUrl) {
                imagen = dataUrl;
                state.logoDataUrl = dataUrl;
                state.logoDisponible = true;
                state.logoCargando = false;
            },
            'image/png',
            function() {
                /* Sin logo o sin CORS: no es un error funcional. El PDF usará el nombre de la empresa. */
                imagen = null;
                state.logoDataUrl = null;
                state.logoDisponible = false;
                state.logoCargando = false;
            }
        );
    });
})();




/* =========================================================
   CUENTAS POR COBRAR CLIENTES - LISTADO DIV / KPI / EXPORT
   ========================================================= */

var CXC_STORAGE_VISTA = 'izzy.cxc.tipo_vista';

var CXC_UI = {
    rows: [],
    filtered: [],
    page: 1,
    pageSize: 10,
    view: 'detalle',
    preferredView: 'detalle',
    search: ''
};

function cxcEsMovil() {
    return window.matchMedia
        ? window.matchMedia('(max-width: 767.98px)').matches
        : $(window).width() <= 767;
}

function cxcActualizarDisponibilidadVista() {
    var movil = cxcEsMovil();

    $('[data-cxc-view="detalle"]')
        .prop('disabled', movil)
        .toggleClass('d-none', movil)
        .attr('aria-hidden', movil ? 'true' : 'false');
}

function cxcSincronizarBotonesVista() {
    cxcActualizarDisponibilidadVista();

    $('[data-cxc-view]')
        .removeClass('active')
        .attr('aria-pressed', 'false');

    $('[data-cxc-view="' + CXC_UI.view + '"]')
        .addClass('active')
        .attr('aria-pressed', 'true');
}

function cxcAplicarVistaResponsiveInicial() {
    var saved = 'detalle';

    try {
        saved = localStorage.getItem(CXC_STORAGE_VISTA) || 'detalle';
    } catch (e) {}

    CXC_UI.preferredView = saved === 'miniatura' ? 'miniatura' : 'detalle';
    CXC_UI.view = cxcEsMovil() ? 'miniatura' : CXC_UI.preferredView;
    cxcSincronizarBotonesVista();
}

cxcAplicarVistaResponsiveInicial();

var cxcResponsiveTimer = null;
$(window)
    .off('resize.cxcResponsive orientationchange.cxcResponsive')
    .on('resize.cxcResponsive orientationchange.cxcResponsive', function() {
        clearTimeout(cxcResponsiveTimer);

        cxcResponsiveTimer = setTimeout(function() {
            var objetivo = cxcEsMovil() ? 'miniatura' : CXC_UI.preferredView;
            var cambio = CXC_UI.view !== objetivo;

            if (cambio) {
                CXC_UI.view = objetivo;
                CXC_UI.page = 1;
            }

            cxcSincronizarBotonesVista();

            if (cambio && CXC_UI.rows.length) {
                renderCuentasPorCobrarClientes();
            }
        }, 120);
    });


function cxcNum(value) {
    if (value === null || value === undefined || value === '') return 0;

    value = String(value)
        .replace(/<[^>]*>/g, '')
        .replace(/HNL/g, '')
        .replace(/L\./g, '')
        .replace(/L/g, '')
        .replace(/,/g, '')
        .trim();

    var number = parseFloat(value);
    return isNaN(number) ? 0 : number;
}

function cxcMoney(value) {
    return 'L. ' + cxcNum(value).toLocaleString('es-HN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function cxcDate(value) {
    var text = String(value === null || value === undefined ? '' : value).trim();
    if (!text) return '';

    var match = text.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T].*)?$/);
    if (match) {
        return match[3] + '/' + match[2] + '/' + match[1];
    }

    return text;
}

function cxcEsc(value) {
    return $('<div>').text(
        value === null || value === undefined ? '' : String(value)
    ).html();
}

function cxcRows(response) {
    if (typeof response === 'string') {
        try {
            response = JSON.parse(response);
        } catch (e) {
            return [];
        }
    }

    if (Array.isArray(response)) return response;
    if (response && Array.isArray(response.data)) return response.data;
    if (response && Array.isArray(response.aaData)) return response.aaData;

    return [];
}

function cxcTotals(rows) {
    return rows.reduce(function(acc, row) {
        acc.credito += cxcNum(row.credito);
        acc.abono += cxcNum(row.abono);
        acc.saldo += cxcNum(row.saldo);
        return acc;
    }, {
        credito: 0,
        abono: 0,
        saldo: 0
    });
}

function cxcSearchText(row) {
    try {
        return JSON.stringify(row || {}).toLowerCase();
    } catch (e) {
        return '';
    }
}

function cxcFilterRows() {
    var q = String(CXC_UI.search || '').trim().toLowerCase();

    CXC_UI.filtered = !q
        ? CXC_UI.rows.slice()
        : CXC_UI.rows.filter(function(row) {
            return cxcSearchText(row).indexOf(q) !== -1;
        });

    var pages = Math.max(1, Math.ceil(CXC_UI.filtered.length / CXC_UI.pageSize));

    if (CXC_UI.page > pages) CXC_UI.page = pages;
    if (CXC_UI.page < 1) CXC_UI.page = 1;
}

function cxcTypeBadge(row) {
    var isContado = parseInt(row.tipo_factura, 10) === 1;
    var text = isContado ? 'Contado' : 'Crédito';

    return '<span class="badge badge-pill ' + (isContado ? 'badge-success' : 'badge-warning') + '">' +
        '<i class="fas ' + (isContado ? 'fa-check-circle' : 'fa-clock') + ' mr-1"></i>' +
        text +
    '</span>';
}

function cxcStatusBadge(row) {
    var saldo = cxcNum(row.saldo);
    var pagada = parseInt(row.estado, 10) === 2 || saldo <= 0;

    return '<span class="badge badge-pill ' + (pagada ? 'badge-success' : 'badge-warning') + '">' +
        '<i class="fas ' + (pagada ? 'fa-check-circle' : 'fa-hourglass-half') + ' mr-1"></i>' +
        (pagada ? 'Pagada' : 'Pendiente') +
    '</span>';
}

function cxcMiniField(label, value) {
    return '' +
        '<div class="rv-mini-field">' +
            '<span>' + cxcEsc(label) + '</span>' +
            '<strong>' + value + '</strong>' +
        '</div>';
}

function cxcEmpty() {
    return '' +
        '<div class="rv-empty">' +
            '<i class="fas fa-inbox"></i>' +
            '<strong>Sin registros</strong>' +
            '<span>No hay cuentas por cobrar que coincidan con los criterios actuales.</span>' +
        '</div>';
}

function cxcDropdown(row, index) {
    var pagada = parseInt(row.estado, 10) === 2 || cxcNum(row.saldo) <= 0;

    return '' +
        '<div class="dropdown acciones-dropdown">' +
            '<button type="button" class="btn btn-sm btn-acciones js-acciones-toggle" aria-haspopup="true" aria-expanded="false">' +
                '<i class="fas fa-cog"></i>' +
                '<span>Acciones</span>' +
            '</button>' +

            '<div class="dropdown-menu dropdown-menu-right acciones-menu">' +
                '<button type="button" class="dropdown-item accion-item table_abono cxc-action" data-action="abonar" data-index="' + index + '" ' + (pagada ? 'disabled' : '') + '>' +
                    '<span class="accion-icon accion-icon-success"><i class="fas fa-cash-register"></i></span>' +
                    '<span class="accion-label">Registrar abono</span>' +
                '</button>' +

                '<button type="button" class="dropdown-item accion-item table_reportes cxc-action" data-action="abonos" data-index="' + index + '">' +
                    '<span class="accion-icon accion-icon-warning"><i class="fas fa-money-bill-wave"></i></span>' +
                    '<span class="accion-label">Ver abonos</span>' +
                '</button>' +

                '<button type="button" class="dropdown-item accion-item table_reportes cxc-action" data-action="factura" data-index="' + index + '">' +
                    '<span class="accion-icon accion-icon-danger"><i class="fas fa-file-download"></i></span>' +
                    '<span class="accion-label">Ver factura</span>' +
                '</button>' +
            '</div>' +
        '</div>';
}

function ejecutarAccionCXC(action, data) {
    if (!data || !data.facturas_id) {
        showNotify('error', 'Error', 'No se pudo obtener la factura seleccionada.');
        return;
    }

    if (action === 'factura') {
        printBillReporteVentas(data.facturas_id);
        return;
    }

    if (action === 'abonos') {
        $('#ver_abono_cxc').modal({
            backdrop: 'static',
            keyboard: false
        }).modal('show');

        $("#formulario_ver_abono_cxc #abono_facturas_id").val(data.facturas_id);
        listar_AbonosCXC();
        return;
    }

    if (action === 'abonar') {
        if (parseInt(data.estado, 10) === 2 || cxcNum(data.saldo) <= 0) {
            showNotify(
                'error',
                'Cuenta cancelada',
                'No puede registrar abonos en una factura que ya se encuentra cancelada.'
            );
            return;
        }

        $("#GrupoPagosMultiplesFacturas").hide();
        REFRESCAR_CXC_AL_CERRAR_PAGO = true;
        window.REFRESCAR_CXC_AL_CERRAR_PAGO = true;

        // La fila de CxC ya contiene el cliente y su saldo pendiente.
        // Se envían como respaldo para mantener los datos del encabezado
        // aunque el endpoint responda con un arreglo indexado en JSON.
        pago(data.facturas_id, 2, 'cxc', data.saldo, data.cliente);
    }
}

function renderCuentasPorCobrarClientes() {
    cxcFilterRows();

    var start = (CXC_UI.page - 1) * CXC_UI.pageSize;
    var pageRows = CXC_UI.filtered.slice(start, start + CXC_UI.pageSize);

    var grid =
        '125px 112px minmax(190px,1.55fr) 105px minmax(175px,1.15fr) ' +
        '110px 110px 120px minmax(145px,1fr)';

    var html = '';

    if (!pageRows.length) {
        html = cxcEmpty();
    } else if (CXC_UI.view === 'miniatura') {
        html = pageRows.map(function(row, idx) {
            var index = start + idx;

            return '' +
                '<div class="rv-mini-card">' +
                    '<div class="rv-mini-head">' +
                        '<div>' +
                            '<div class="rv-mini-title">' + cxcEsc(row.cliente || 'Sin cliente') + '</div>' +
                            '<span class="rv-mini-sub">' +
                                cxcEsc(row.numero || '') + ' • ' + cxcEsc(cxcDate(row.fecha)) +
                            '</span>' +
                        '</div>' +
                        cxcDropdown(row, index) +
                    '</div>' +

                    '<div class="rv-mini-body">' +
                        cxcMiniField('Tipo', cxcTypeBadge(row)) +
                        cxcMiniField('Estado', cxcStatusBadge(row)) +
                        cxcMiniField('Crédito', cxcMoney(row.credito)) +
                        cxcMiniField('Abonos', cxcMoney(row.abono)) +
                        cxcMiniField('Saldo', '<span class="cxc-saldo-value">' + cxcMoney(row.saldo) + '</span>') +
                        cxcMiniField('Vendedor', cxcEsc(row.vendedor || '')) +
                    '</div>' +
                '</div>';
        }).join('');
    } else {
        var headers = [
            'Acciones',
            'Fecha',
            'Cliente',
            'Tipo',
            'Número',
            'Crédito',
            'Abonos',
            'Saldo',
            'Vendedor'
        ];

        html =
            '<div class="rv-detail-header" style="grid-template-columns:' + grid + '">' +
                headers.map(function(header) {
                    return '<div class="rv-cell">' + header + '</div>';
                }).join('') +
            '</div>';

        html += pageRows.map(function(row, idx) {
            var index = start + idx;

            return '' +
                '<div class="rv-detail-row" style="grid-template-columns:' + grid + '">' +
                    '<div class="rv-cell rv-actions-cell" data-label="Acciones">' +
                        cxcDropdown(row, index) +
                    '</div>' +

                    '<div class="rv-cell cxc-fecha-cell" data-label="Fecha">' +
                        cxcEsc(cxcDate(row.fecha)) +
                    '</div>' +

                    '<div class="rv-cell" data-label="Cliente">' +
                        '<strong>' + cxcEsc(row.cliente || '') + '</strong>' +
                    '</div>' +

                    '<div class="rv-cell cxc-tipo-cell" data-label="Tipo">' +
                        cxcTypeBadge(row) +
                    '</div>' +

                    '<div class="rv-cell cxc-numero-cell" data-label="Número">' +
                        cxcEsc(row.numero || '') +
                    '</div>' +

                    '<div class="rv-cell rv-money" data-label="Crédito">' +
                        cxcMoney(row.credito) +
                    '</div>' +

                    '<div class="rv-cell rv-money" data-label="Abonos">' +
                        cxcMoney(row.abono) +
                    '</div>' +

                    '<div class="rv-cell rv-money cxc-saldo-cell" data-label="Saldo">' +
                        '<strong>' + cxcMoney(row.saldo) + '</strong>' +
                        cxcStatusBadge(row) +
                    '</div>' +

                    '<div class="rv-cell" data-label="Vendedor">' +
                        cxcEsc(row.vendedor || '') +
                    '</div>' +
                '</div>';
        }).join('');
    }

    $('#cxcListado')
        .toggleClass('rv-mini', CXC_UI.view === 'miniatura')
        .html(html);

    var totals = cxcTotals(CXC_UI.filtered);
    var recovery = totals.credito > 0
        ? (totals.abono / totals.credito) * 100
        : 0;

    var average = CXC_UI.filtered.length
        ? totals.saldo / CXC_UI.filtered.length
        : 0;

    $('#cxcKpiRegistros').text(CXC_UI.filtered.length);
    $('#cxcKpiCredito').text(cxcMoney(totals.credito));
    $('#cxcKpiAbonos').text(cxcMoney(totals.abono));
    $('#cxcKpiSaldo').text(cxcMoney(totals.saldo));
    $('#cxcKpiRecuperacion').text(recovery.toLocaleString('es-HN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    }) + '%');
    $('#cxcKpiPromedio').text(cxcMoney(average));

    renderTotalesCXC(totals);
    renderPaginacionCXC();

    $('#cxcInfo').text(
        CXC_UI.filtered.length
            ? 'Mostrando ' +
              (start + 1) +
              ' a ' +
              Math.min(start + pageRows.length, CXC_UI.filtered.length) +
              ' de ' +
              CXC_UI.filtered.length +
              ' registros'
            : '0 registros'
    );

    if (typeof aplicarPermisosDataTablesAsync === 'function') {
        aplicarPermisosDataTablesAsync();
    }

    if (typeof cerrarDropdownAcciones === 'function') {
        cerrarDropdownAcciones();
    }
}

function renderTotalesCXC(totals) {
    if (CXC_UI.view === 'miniatura') {
        $('#cxcTotales').html(
            '<div class="rv-total-mini">' +
                '<div class="rv-total-chip"><span>Crédito</span><strong>' + cxcMoney(totals.credito) + '</strong></div>' +
                '<div class="rv-total-chip"><span>Abonos</span><strong>' + cxcMoney(totals.abono) + '</strong></div>' +
                '<div class="rv-total-chip"><span>Saldo</span><strong>' + cxcMoney(totals.saldo) + '</strong></div>' +
            '</div>'
        );
        return;
    }

    var grid =
        '125px 112px minmax(190px,1.55fr) 105px minmax(175px,1.15fr) ' +
        '110px 110px 120px minmax(145px,1fr)';

    $('#cxcTotales').html(
        '<div class="rv-total-detail cxc-total-grid" style="grid-template-columns:' + grid + '">' +
            '<div class="cxc-total-label">TOTALES GENERALES</div>' +
            '<div class="rv-cell rv-money cxc-total-value">' + cxcMoney(totals.credito) + '</div>' +
            '<div class="rv-cell rv-money cxc-total-value">' + cxcMoney(totals.abono) + '</div>' +
            '<div class="rv-cell rv-money cxc-total-value cxc-total-highlight">' + cxcMoney(totals.saldo) + '</div>' +
            '<div class="rv-cell"></div>' +
        '</div>'
    );
}

function renderPaginacionCXC() {
    var pages = Math.max(1, Math.ceil(CXC_UI.filtered.length / CXC_UI.pageSize));
    var html = '';

    function addButton(label, page, disabled, active) {
        html +=
            '<button type="button" data-page="' + page + '" ' +
            (disabled ? 'disabled ' : '') +
            'class="' + (active ? 'active' : '') + '">' +
                label +
            '</button>';
    }

    addButton('<i class="fas fa-angle-double-left"></i> Inicio', 1, CXC_UI.page === 1, false);
    addButton('<i class="fas fa-angle-left"></i> Anterior', CXC_UI.page - 1, CXC_UI.page === 1, false);

    var from = Math.max(1, CXC_UI.page - 2);
    var to = Math.min(pages, from + 4);
    from = Math.max(1, to - 4);

    for (var page = from; page <= to; page++) {
        addButton(String(page), page, false, page === CXC_UI.page);
    }

    addButton('Siguiente <i class="fas fa-angle-right"></i>', CXC_UI.page + 1, CXC_UI.page === pages, false);
    addButton('Final <i class="fas fa-angle-double-right"></i>', pages, CXC_UI.page === pages, false);

    $('#cxcPagination')
        .html(html)
        .off('click.cxc', 'button[data-page]')
        .on('click.cxc', 'button[data-page]', function() {
            if (this.disabled || $(this).hasClass('active')) return;

            CXC_UI.page = parseInt($(this).attr('data-page'), 10) || 1;
            renderCuentasPorCobrarClientes();
        });
}

var listar_cuentas_por_cobrar_clientes = function() {
    var cobrar_estado = $("#form_main_cobrar_clientes #main_cobrar_clientes_estado").val();

    if (cobrar_estado === null || cobrar_estado === '') {
        cobrar_estado = 1;
    }

    var cobrar_clientes_id = $("#form_main_cobrar_clientes #main_cobrar_clientes").val();
    var cobrar_fechai = $("#form_main_cobrar_clientes #main_cobrarclientes_fechai").val();
    var cobrar_fechaf = $("#form_main_cobrar_clientes #main_cobrarclientes_fechaf").val();

    $('#cxcListado')
        .removeClass('rv-mini')
        .html(
            '<div class="rv-loading">' +
                '<i class="fas fa-spinner fa-spin mr-1"></i>' +
                'Cargando cuentas por cobrar...' +
            '</div>'
        );

    $.ajax({
        method: 'POST',
        url: '<?php echo SERVERURL;?>core/llenarDataTableCobrarClientes.php',
        data: {
            estado: cobrar_estado,
            clientes_id: cobrar_clientes_id,
            fechai: cobrar_fechai,
            fechaf: cobrar_fechaf
        },
        dataType: 'json',
        timeout: 30000
    })
    .done(function(response) {
        CXC_UI.rows = cxcRows(response);
        CXC_UI.page = 1;
        renderCuentasPorCobrarClientes();
    })
    .fail(function(xhr) {
        CXC_UI.rows = [];
        CXC_UI.filtered = [];
        renderCuentasPorCobrarClientes();

        showNotify(
            'error',
            'Error',
            xhr.responseText || 'No fue posible cargar las cuentas por cobrar.'
        );
    });
};

/*
 * Compatibilidad: se conservan los nombres públicos de estas funciones
 * porque otros módulos podrían invocarlas. El listado principal ya no usa DataTable.
 */
var view_reporte_facturas_dataTable = function() {};
var registrar_abono_cxc_clientes_dataTable = function() {};
var ver_abono_cxc_clientes_dataTable = function() {};

var REFRESCAR_CXC_AL_CERRAR_PAGO = false;

$(document)
    .off('click.cxcAction', '.cxc-action')
    .on('click.cxcAction', '.cxc-action', function(e) {
        e.preventDefault();

        if ($(this).prop('disabled')) return false;

        var index = parseInt($(this).attr('data-index'), 10);
        var action = $(this).attr('data-action');
        var row = CXC_UI.filtered[index];

        if (!row) {
            showNotify('error', 'Error', 'No se pudo obtener la cuenta seleccionada.');
            return false;
        }

        ejecutarAccionCXC(action, row);
        return false;
    });

$(document)
    .off('change.cxcPageSize', '#cxcPageSize')
    .on('change.cxcPageSize', '#cxcPageSize', function() {
        CXC_UI.pageSize = parseInt(this.value, 10) || 10;
        CXC_UI.page = 1;
        renderCuentasPorCobrarClientes();
    });

$(document)
    .off('input.cxcSearch', '#cxcSearch')
    .on('input.cxcSearch', '#cxcSearch', function() {
        CXC_UI.search = this.value || '';
        CXC_UI.page = 1;
        renderCuentasPorCobrarClientes();
    });

$(document)
    .off('click.cxcSearchClear', '#cxcSearchClear')
    .on('click.cxcSearchClear', '#cxcSearchClear', function() {
        $('#cxcSearch').val('').focus();
        CXC_UI.search = '';
        CXC_UI.page = 1;
        renderCuentasPorCobrarClientes();
    });

$(document)
    .off('click.cxcView', '[data-cxc-view]')
    .on('click.cxcView', '[data-cxc-view]', function() {
        $('[data-cxc-view]').removeClass('active');
        $(this).addClass('active');

        var vistaSolicitada = $(this).attr('data-cxc-view') === 'miniatura'
            ? 'miniatura'
            : 'detalle';

        CXC_UI.view = cxcEsMovil()
            ? 'miniatura'
            : vistaSolicitada;

        if (!cxcEsMovil()) {
            CXC_UI.preferredView = CXC_UI.view;
            try {
                localStorage.setItem(CXC_STORAGE_VISTA, CXC_UI.preferredView);
            } catch (e) {}
        }

        cxcSincronizarBotonesVista();
        CXC_UI.page = 1;
        renderCuentasPorCobrarClientes();
    });

$(document)
    .off('click.cxcRefresh', '#cxcBtnActualizar')
    .on('click.cxcRefresh', '#cxcBtnActualizar', function() {
        listar_cuentas_por_cobrar_clientes();
    });

$(document)
    .off('click.cxcToggle', '.rv-toggle-section')
    .on('click.cxcToggle', '.rv-toggle-section', function() {
        var $button = $(this);
        var $target = $($button.attr('data-target'));

        if (!$target.length) return;

        var hide = $target.is(':visible');

        $target.stop(true, true).slideToggle(160);

        $button.find('span').text(hide ? 'Mostrar' : 'Ocultar');
        $button.find('i')
            .toggleClass('fa-chevron-up', !hide)
            .toggleClass('fa-chevron-down', hide);
    });

/* =========================================================
   EXPORTAR EXCEL - CXC
   ========================================================= */

function cxcXml(value) {
    return String(value === null || value === undefined ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&apos;');
}

function cxcCol(index) {
    var n = index + 1;
    var result = '';

    while (n > 0) {
        var mod = (n - 1) % 26;
        result = String.fromCharCode(65 + mod) + result;
        n = Math.floor((n - 1) / 26);
    }

    return result;
}

function cxcCell(ref, value, style, numeric) {
    if (numeric) {
        var number = Number(value);

        if (!isNaN(number)) {
            return '<c r="' + ref + '" s="' + style + '"><v>' + number + '</v></c>';
        }
    }

    return '<c r="' + ref + '" s="' + style + '" t="inlineStr"><is><t>' +
        cxcXml(value) +
    '</t></is></c>';
}

function cxcDownload(blob, filename) {
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');

    a.href = url;
    a.download = filename;

    document.body.appendChild(a);
    a.click();
    a.remove();

    setTimeout(function() {
        URL.revokeObjectURL(url);
    }, 1000);
}

function exportarCXCExcel() {
    if (!CXC_UI.filtered.length) {
        showNotify('warning', 'Sin datos', 'No hay registros para exportar.');
        return;
    }

    if (typeof JSZip === 'undefined') {
        showNotify('error', 'Excel no disponible', 'No se encontró JSZip.');
        return;
    }

    var rows = CXC_UI.filtered.map(function(row) {
        return [
            cxcDate(row.fecha),
            row.cliente || '',
            parseInt(row.tipo_factura, 10) === 1 ? 'Contado' : 'Crédito',
            row.numero || '',
            cxcNum(row.credito),
            cxcNum(row.abono),
            cxcNum(row.saldo),
            row.vendedor || ''
        ];
    });

    var headers = [
        'Fecha',
        'Cliente',
        'Tipo',
        'Número',
        'Crédito',
        'Abonos',
        'Saldo',
        'Vendedor'
    ];

    var totals = cxcTotals(CXC_UI.filtered);
    var totalRow = 8 + rows.length;
    var lastCol = cxcCol(headers.length - 1);
    var sheetRows = [];

    sheetRows.push('<row r="1" ht="30" customHeight="1">' + cxcCell('A1', 'IZZY • CUENTAS POR COBRAR CLIENTES', 1, false) + '</row>');
    sheetRows.push('<row r="2" ht="20" customHeight="1">' + cxcCell('A2', 'Cartera, abonos y saldo pendiente • Generado: ' + new Date().toLocaleDateString('es-HN'), 2, false) + '</row>');
    sheetRows.push('<row r="3" ht="18" customHeight="1">' + cxcCell('A3', 'REGISTROS', 6, false) + cxcCell('E3', 'SALDO GENERAL', 6, false) + '</row>');
    sheetRows.push('<row r="4" ht="26" customHeight="1">' + cxcCell('A4', rows.length, 7, true) + cxcCell('E4', totals.saldo, 10, true) + '</row>');
    sheetRows.push('<row r="5"></row>');
    sheetRows.push('<row r="6">' + cxcCell('A6', 'Detalle de cuentas filtradas', 8, false) + '</row>');
    sheetRows.push(
        '<row r="7" ht="26" customHeight="1">' +
            headers.map(function(header, index) {
                return cxcCell(cxcCol(index) + '7', header, 3, false);
            }).join('') +
        '</row>'
    );

    rows.forEach(function(row, rowIndex) {
        var r = 8 + rowIndex;

        sheetRows.push(
            '<row r="' + r + '" ht="22" customHeight="1">' +
                row.map(function(value, colIndex) {
                    var numeric = [4, 5, 6].indexOf(colIndex) !== -1;
                    return cxcCell(cxcCol(colIndex) + r, value, numeric ? 5 : 4, numeric);
                }).join('') +
            '</row>'
        );
    });

    sheetRows.push(
        '<row r="' + totalRow + '" ht="30" customHeight="1">' +
            cxcCell('A' + totalRow, 'TOTALES GENERALES', 9, false) +
            cxcCell('E' + totalRow, totals.credito, 10, true) +
            cxcCell('F' + totalRow, totals.abono, 10, true) +
            cxcCell('G' + totalRow, totals.saldo, 10, true) +
        '</row>'
    );

    var widths = [13, 31, 13, 22, 17, 17, 17, 24];
    var cols = widths.map(function(width, index) {
        return '<col min="' + (index + 1) + '" max="' + (index + 1) + '" width="' + width + '" customWidth="1"/>';
    }).join('');

    var sheet =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
            '<dimension ref="A1:' + lastCol + totalRow + '"/>' +
            '<sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane ySplit="7" topLeftCell="A8" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' +
            '<sheetFormatPr defaultRowHeight="15"/>' +
            '<cols>' + cols + '</cols>' +
            '<sheetData>' + sheetRows.join('') + '</sheetData>' +
            '<autoFilter ref="A7:' + lastCol + (7 + rows.length) + '"/>' +
            '<mergeCells count="3">' +
                '<mergeCell ref="A1:' + lastCol + '1"/>' +
                '<mergeCell ref="A2:' + lastCol + '2"/>' +
                '<mergeCell ref="A' + totalRow + ':D' + totalRow + '"/>' +
            '</mergeCells>' +
            '<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>' +
            '<pageSetup orientation="landscape" paperSize="1" fitToWidth="1" fitToHeight="0"/>' +
        '</worksheet>';

    var styles =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
            '<numFmts count="1"><numFmt numFmtId="164" formatCode="L. #,##0.00"/></numFmts>' +
            '<fonts count="8">' +
                '<font><sz val="10"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>' +
                '<font><sz val="9"/><color rgb="FF5E6C84"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>' +
                '<font><sz val="10"/><color rgb="FF172B4D"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="8"/><color rgb="FF6B778C"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="15"/><color rgb="FF172B4D"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="10"/><color rgb="FF172B4D"/><name val="Calibri"/></font>' +
            '</fonts>' +
            '<fills count="5">' +
                '<fill><patternFill patternType="none"/></fill>' +
                '<fill><patternFill patternType="gray125"/></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FF17324D"/></patternFill></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FF0EA5A8"/></patternFill></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FFF7F9FC"/></patternFill></fill>' +
            '</fills>' +
            '<borders count="2">' +
                '<border><left/><right/><top/><bottom/><diagonal/></border>' +
                '<border><left style="thin"><color rgb="FFDDE3EA"/></left><right style="thin"><color rgb="FFDDE3EA"/></right><top style="thin"><color rgb="FFDDE3EA"/></top><bottom style="thin"><color rgb="FFDDE3EA"/></bottom><diagonal/></border>' +
            '</borders>' +
            '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' +
            '<cellXfs count="11">' +
                '<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>' +
                '<xf numFmtId="0" fontId="1" fillId="2" borderId="0"/>' +
                '<xf numFmtId="0" fontId="2" fillId="4" borderId="0"/>' +
                '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' +
                '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>' +
                '<xf numFmtId="164" fontId="4" fillId="0" borderId="1" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right"/></xf>' +
                '<xf numFmtId="0" fontId="5" fillId="4" borderId="0"/>' +
                '<xf numFmtId="0" fontId="6" fillId="4" borderId="0"/>' +
                '<xf numFmtId="0" fontId="7" fillId="0" borderId="0"/>' +
                '<xf numFmtId="0" fontId="7" fillId="4" borderId="1"/>' +
                '<xf numFmtId="164" fontId="7" fillId="4" borderId="1" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right"/></xf>' +
            '</cellXfs>' +
            '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>' +
        '</styleSheet>';

    var workbook =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' +
            '<sheets><sheet name="Cuentas por Cobrar" sheetId="1" r:id="rId1"/></sheets>' +
        '</workbook>';

    var rels =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' +
            '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' +
        '</Relationships>';

    var rootRels =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' +
        '</Relationships>';

    var types =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' +
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' +
            '<Default Extension="xml" ContentType="application/xml"/>' +
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' +
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' +
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' +
        '</Types>';

    var zip = new JSZip();

    zip.file('[Content_Types].xml', types);
    zip.folder('_rels').file('.rels', rootRels);
    zip.folder('xl').file('workbook.xml', workbook);
    zip.folder('xl').file('styles.xml', window.izzyExcelBordesEstilos(styles));
    zip.folder('xl').folder('_rels').file('workbook.xml.rels', rels);
    zip.folder('xl').folder('worksheets').file('sheet1.xml', window.izzyExcelBordesHoja(sheet));

    var options = {
        type: 'blob',
        mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        compression: 'DEFLATE'
    };

    var promise = typeof zip.generateAsync === 'function'
        ? zip.generateAsync(options)
        : Promise.resolve(zip.generate(options));

    promise
        .then(function(blob) {
            cxcDownload(
                blob,
                'Cuentas_Por_Cobrar_Clientes_' + new Date().toISOString().slice(0, 10) + '.xlsx'
            );
        })
        .catch(function(error) {
            console.error(error);
            showNotify('error', 'Excel', 'No se pudo generar el archivo Excel.');
        });
}

/* =========================================================
   EXPORTAR PDF - CXC
   ========================================================= */

function cxcGetLogo(callback) {
    if (
        typeof imagen !== 'undefined' &&
        imagen &&
        String(imagen).indexOf('data:image/') === 0
    ) {
        callback(imagen);
        return;
    }

    $.ajax({
        type: 'GET',
        url: '<?php echo SERVERURL;?>core/get_image.php',
        dataType: 'text',
        timeout: 10000
    })
    .done(function(src) {
        src = String(src || '').trim();

        if (!src) {
            callback(null);
            return;
        }

        if (src.indexOf('data:image/') === 0) {
            callback(src);
            return;
        }

        var image = new Image();
        image.crossOrigin = 'Anonymous';

        image.onload = function() {
            try {
                var canvas = document.createElement('canvas');
                canvas.width = image.naturalWidth;
                canvas.height = image.naturalHeight;
                canvas.getContext('2d').drawImage(image, 0, 0);
                callback(canvas.toDataURL('image/png'));
            } catch (e) {
                callback(null);
            }
        };

        image.onerror = function() {
            callback(null);
        };

        image.src = src;
    })
    .fail(function() {
        callback(null);
    });
}

function cxcPdfLogoPlate(logoDataUrl) {
    if (!logoDataUrl) {
        return {
            table: {
                widths: ['*'],
                body: [[{
                    text: 'IZZY',
                    fontSize: 16,
                    bold: true,
                    color: '#17324D',
                    alignment: 'center',
                    margin: [7, 8, 7, 8],
                    fillColor: '#FFFFFF'
                }]]
            },
            layout: {
                hLineColor: function() { return '#DDE3EA'; },
                vLineColor: function() { return '#DDE3EA'; },
                hLineWidth: function() { return .5; },
                vLineWidth: function() { return .5; }
            }
        };
    }

    return {
        table: {
            widths: ['*'],
            body: [[{
                image: logoDataUrl,
                fit: [62, 36],
                alignment: 'center',
                margin: [7, 5, 7, 5],
                fillColor: '#FFFFFF'
            }]]
        },
        layout: {
            hLineColor: function() { return '#DDE3EA'; },
            vLineColor: function() { return '#DDE3EA'; },
            hLineWidth: function() { return .5; },
            vLineWidth: function() { return .5; }
        }
    };
}

function exportarCXCPdf() {
    if (!CXC_UI.filtered.length) {
        showNotify('warning', 'Sin datos', 'No hay registros para exportar.');
        return;
    }

    if (typeof pdfMake === 'undefined') {
        showNotify('error', 'PDF no disponible', 'No se encontró pdfMake.');
        return;
    }

    var totals = cxcTotals(CXC_UI.filtered);
    var rows = CXC_UI.filtered.map(function(row) {
        return [
            cxcDate(row.fecha),
            row.cliente || '',
            parseInt(row.tipo_factura, 10) === 1 ? 'Contado' : 'Crédito',
            row.numero || '',
            cxcNum(row.credito),
            cxcNum(row.abono),
            cxcNum(row.saldo),
            row.vendedor || ''
        ];
    });

    var headers = [
        'Fecha',
        'Cliente',
        'Tipo',
        'Número',
        'Crédito',
        'Abonos',
        'Saldo',
        'Vendedor'
    ];

    cxcGetLogo(function(logo) {
        var body = [
            headers.map(function(header) {
                return {
                    text: header,
                    fillColor: '#17324D',
                    color: '#FFFFFF',
                    bold: true,
                    fontSize: 7,
                    alignment: 'center',
                    margin: [2, 3, 2, 3]
                };
            })
        ];

        rows.forEach(function(row, rowIndex) {
            body.push(
                row.map(function(value, colIndex) {
                    var money = [4, 5, 6].indexOf(colIndex) !== -1;

                    return {
                        text: money ? cxcMoney(value) : String(value || ''),
                        fillColor: rowIndex % 2 ? '#F7F9FC' : '#FFFFFF',
                        alignment: money ? 'right' : 'left',
                        fontSize: 7,
                        margin: [2, 3, 2, 3]
                    };
                })
            );
        });

        body.push([
            {
                text: 'TOTALES GENERALES',
                colSpan: 4,
                bold: true,
                fillColor: '#EAF4FC',
                color: '#17324D',
                fontSize: 7,
                margin: [6, 5, 6, 5],
                alignment: 'left'
            },
            {},
            {},
            {},
            {
                text: cxcMoney(totals.credito),
                bold: true,
                fillColor: '#EAF4FC',
                alignment: 'right',
                margin: [3, 5, 3, 5]
            },
            {
                text: cxcMoney(totals.abono),
                bold: true,
                fillColor: '#EAF4FC',
                alignment: 'right',
                margin: [3, 5, 3, 5]
            },
            {
                text: cxcMoney(totals.saldo),
                bold: true,
                fillColor: '#FFF5DC',
                color: '#9B6500',
                alignment: 'right',
                margin: [3, 5, 3, 5]
            },
            {
                text: '',
                fillColor: '#EAF4FC'
            }
        ]);

        var estado = $('#form_main_cobrar_clientes #main_cobrar_clientes_estado option:selected').text() || 'Todos';
        var cliente = $('#form_main_cobrar_clientes #main_cobrar_clientes option:selected').text() || 'Todos';
        var fechai = $('#form_main_cobrar_clientes #main_cobrarclientes_fechai').val() || '';
        var fechaf = $('#form_main_cobrar_clientes #main_cobrarclientes_fechaf').val() || '';

        var filters =
            'Estado: ' + estado +
            ' | Cliente: ' + cliente +
            ' | Fechas: ' + fechai + ' a ' + fechaf;

        var recovery = totals.credito > 0
            ? (totals.abono / totals.credito) * 100
            : 0;

        var doc = {
            pageSize: 'LETTER',
            pageOrientation: 'landscape',
            pageMargins: [28, 28, 28, 34],

            content: [
                {
                    table: {
                        widths: [100, '*', 135],
                        body: [[
                            {
                                fillColor: '#17324D',
                                border: [false, false, false, false],
                                margin: [10, 7, 4, 7],
                                stack: [cxcPdfLogoPlate(logo)]
                            },
                            {
                                fillColor: '#17324D',
                                border: [false, false, false, false],
                                stack: [
                                    {
                                        text: 'CUENTAS POR COBRAR CLIENTES',
                                        color: '#FFFFFF',
                                        bold: true,
                                        fontSize: 15
                                    },
                                    {
                                        text: 'Crédito, abonos y cartera pendiente',
                                        color: '#D8E5F0',
                                        fontSize: 7.5,
                                        margin: [0, 2, 0, 0]
                                    }
                                ],
                                margin: [0, 10, 0, 10]
                            },
                            {
                                fillColor: '#17324D',
                                border: [false, false, false, false],
                                stack: [
                                    {
                                        text: 'REPORTE EJECUTIVO',
                                        color: '#72E2E5',
                                        bold: true,
                                        fontSize: 6.5,
                                        alignment: 'right'
                                    },
                                    {
                                        text: new Date().toLocaleDateString('es-HN'),
                                        color: '#FFFFFF',
                                        bold: true,
                                        fontSize: 9,
                                        alignment: 'right',
                                        margin: [0, 3, 0, 0]
                                    },
                                    {
                                        text: CXC_UI.filtered.length + ' registro(s) filtrado(s)',
                                        color: '#D8E5F0',
                                        fontSize: 6.5,
                                        alignment: 'right',
                                        margin: [0, 2, 0, 0]
                                    }
                                ],
                                margin: [0, 9, 10, 9]
                            }
                        ]]
                    },
                    layout: 'noBorders',
                    margin: [0, 0, 0, 10]
                },

                {
                    table: {
                        widths: ['*', '*', '*', '*'],
                        body: [[
                            {
                                fillColor: '#F7F9FC',
                                stack: [
                                    {text: 'REGISTROS', fontSize: 6.5, bold: true, color: '#6B778C'},
                                    {text: String(CXC_UI.filtered.length), fontSize: 12, bold: true, color: '#172B4D', margin: [0, 2, 0, 0]}
                                ],
                                margin: [8, 7, 8, 7]
                            },
                            {
                                fillColor: '#F7F9FC',
                                stack: [
                                    {text: 'CRÉDITO', fontSize: 6.5, bold: true, color: '#6B778C'},
                                    {text: cxcMoney(totals.credito), fontSize: 12, bold: true, color: '#172B4D', margin: [0, 2, 0, 0]}
                                ],
                                margin: [8, 7, 8, 7]
                            },
                            {
                                fillColor: '#F7F9FC',
                                stack: [
                                    {text: 'SALDO PENDIENTE', fontSize: 6.5, bold: true, color: '#6B778C'},
                                    {text: cxcMoney(totals.saldo), fontSize: 12, bold: true, color: '#9B6500', margin: [0, 2, 0, 0]}
                                ],
                                margin: [8, 7, 8, 7]
                            },
                            {
                                fillColor: '#F7F9FC',
                                stack: [
                                    {text: 'RECUPERACIÓN', fontSize: 6.5, bold: true, color: '#6B778C'},
                                    {text: recovery.toFixed(2) + '%', fontSize: 12, bold: true, color: '#087F5B', margin: [0, 2, 0, 0]}
                                ],
                                margin: [8, 7, 8, 7]
                            }
                        ]]
                    },
                    layout: {
                        hLineColor: function() { return '#DDE3EA'; },
                        vLineColor: function() { return '#DDE3EA'; }
                    },
                    margin: [0, 0, 0, 8]
                },

                {
                    table: {
                        widths: ['*'],
                        body: [[{
                            text: 'Filtros aplicados: ' + filters,
                            fillColor: '#F7F9FC',
                            color: '#53627A',
                            fontSize: 7,
                            margin: [8, 6, 8, 6]
                        }]]
                    },
                    layout: {
                        hLineColor: function() { return '#DDE3EA'; },
                        vLineColor: function() { return '#DDE3EA'; }
                    },
                    margin: [0, 0, 0, 10]
                },

                {
                    table: {
                        headerRows: 1,
                        widths: [55, '*', 55, 90, 68, 68, 68, 85],
                        body: body
                    },
                    layout: {
                        hLineColor: function() { return '#DDE3EA'; },
                        vLineColor: function() { return '#DDE3EA'; },
                        hLineWidth: function() { return .55; },
                        vLineWidth: function() { return .55; },
                        paddingLeft: function() { return 4; },
                        paddingRight: function() { return 4; },
                        paddingTop: function() { return 5; },
                        paddingBottom: function() { return 5; }
                    }
                }
            ],

            footer: function(currentPage, pageCount) {
                return {
                    margin: [28, 8, 28, 0],
                    columns: [
                        {text: 'IZZY • Cuentas por Cobrar', fontSize: 7, color: '#7A869A'},
                        {text: 'Página ' + currentPage + ' de ' + pageCount, fontSize: 7, color: '#7A869A', alignment: 'right'}
                    ]
                };
            },

            defaultStyle: {
                fontSize: 7,
                color: '#253858'
            }
        };

        var pdf = pdfMake.createPdf(doc);
        var filename = 'Cuentas_Por_Cobrar_Clientes_' + new Date().toISOString().slice(0, 10) + '.pdf';

        if (
            typeof abrirModalPdfPublico === 'function' &&
            typeof pdf.getDataUrl === 'function'
        ) {
            pdf.getDataUrl(function(url) {
                abrirModalPdfPublico(
                    url,
                    'Cuentas por Cobrar Clientes',
                    filename
                );
            });
        } else {
            pdf.download(filename);
        }
    });
}

$(document)
    .off('click.cxcExcel', '#cxcBtnExcel')
    .on('click.cxcExcel', '#cxcBtnExcel', exportarCXCExcel);

$(document)
    .off('click.cxcPdf', '#cxcBtnPdf')
    .on('click.cxcPdf', '#cxcBtnPdf', exportarCXCPdf);

var ver_abono_cxp_proveedor_dataTable = function(tbody, table) {
    $(tbody).off("click", "button.abono_proveedor");
    $(tbody).on("click", "button.abono_proveedor", function(e) {
        e.preventDefault();
        var data = table.row($(this).parents("tr")).data();
        $('#ver_abono_cxp').modal('show');
        $("#formulario_ver_abono_cxp #abono_compras_id").val(data.compras_id);
        listar_AbonosCXP();
    });
}

$(document).off('hidden.bs.modal.refrescarCXC', '#modal_pagos_unificado')
.on('hidden.bs.modal.refrescarCXC', '#modal_pagos_unificado', function() {

    if (window.REFRESCAR_CXC_AL_CERRAR_PAGO === true) {
        window.REFRESCAR_CXC_AL_CERRAR_PAGO = false;

        if (typeof listar_busqueda_cuentas_por_cobrar_clientes === "function") {
            listar_busqueda_cuentas_por_cobrar_clientes();
        }

        if (typeof listar_cuentas_por_cobrar_clientes === "function") {
            listar_cuentas_por_cobrar_clientes();
        }
    }

});

function getClientesCXC() {
  var url = '<?php echo SERVERURL;?>core/getClientesCXC.php';
  
  return $.ajax({
    type: "POST",
    url: url,
    dataType: "html",
    cache: false
  }).then(function (html) {
    const $sel = $('#form_main_cobrar_clientes #main_cobrar_clientes');

    // placeholder fijo
    $sel.empty().append('<option value="">Clientes</option>');

    // elimina cualquier selected que venga del backend
    const $opts = $(html);
    $opts.filter('option').prop('selected', false).removeAttr('selected');
    $sel.append($opts);

    // **FORZAR vacío real** antes de refrescar el UI
    $sel.val('');
    izzyRefreshSelect2($sel);
  });
}

function getProveedoresCXP() {
    var url = '<?php echo SERVERURL;?>core/getProveedoresCXP.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#form_main_pagar_proveedores #pagar_proveedores').html("");
            $('#form_main_pagar_proveedores #pagar_proveedores').html(data);
            $('#form_main_pagar_proveedores #pagar_proveedores').trigger('change.select2');
        }
    });
}

$(() => {
    // Cuentas por Cobrar Clientes - eventos del formulario
    $('#form_main_cobrar_clientes')
        .off('submit.cxc')
        .on('submit.cxc', function(e) {
            e.preventDefault();
            listar_cuentas_por_cobrar_clientes();
        });

    $('#form_main_cobrar_clientes')
        .off('reset.cxc')
        .on('reset.cxc', function() {
            var $form = $(this);

            setTimeout(function() {
                $form.find('#main_cobrar_clientes').val('');
                $form.find('#main_cobrar_clientes_estado').val('1');

                try {
                    $form.find('select').trigger('change.select2');
                } catch (e) {}

                listar_cuentas_por_cobrar_clientes();
            }, 100);
        });	    
});

/* =========================================================
   HEADER Y FOOTER DINÁMICO - CUENTAS POR PAGAR PROVEEDORES
   ========================================================= */
   /* =========================================================
   CUENTAS POR PAGAR PROVEEDORES - LISTADO DIV / KPI / EXPORT
   ========================================================= */

var CXP_STORAGE_VISTA = 'izzy.cxp.tipo_vista';

var CXP_UI = {
    rows: [],
    filtered: [],
    page: 1,
    pageSize: 10,
    view: 'detalle',
    preferredView: 'detalle',
    search: ''
};

function cxpEsMovil() {
    return window.matchMedia
        ? window.matchMedia('(max-width: 767.98px)').matches
        : $(window).width() <= 767;
}

function cxpActualizarDisponibilidadVista() {
    var movil = cxpEsMovil();

    $('[data-cxp-view="detalle"]')
        .prop('disabled', movil)
        .toggleClass('d-none', movil)
        .attr('aria-hidden', movil ? 'true' : 'false');
}

function cxpSincronizarBotonesVista() {
    cxpActualizarDisponibilidadVista();

    $('[data-cxp-view]')
        .removeClass('active')
        .attr('aria-pressed', 'false');

    $('[data-cxp-view="' + CXP_UI.view + '"]')
        .addClass('active')
        .attr('aria-pressed', 'true');
}

function cxpAplicarVistaResponsiveInicial() {
    var saved = 'detalle';

    try {
        saved = localStorage.getItem(CXP_STORAGE_VISTA) || 'detalle';
    } catch (e) {}

    CXP_UI.preferredView = saved === 'miniatura' ? 'miniatura' : 'detalle';
    CXP_UI.view = cxpEsMovil() ? 'miniatura' : CXP_UI.preferredView;
    cxpSincronizarBotonesVista();
}

cxpAplicarVistaResponsiveInicial();

var cxpResponsiveTimer = null;
$(window)
    .off('resize.cxpResponsive orientationchange.cxpResponsive')
    .on('resize.cxpResponsive orientationchange.cxpResponsive', function() {
        clearTimeout(cxpResponsiveTimer);

        cxpResponsiveTimer = setTimeout(function() {
            var objetivo = cxpEsMovil() ? 'miniatura' : CXP_UI.preferredView;
            var cambio = CXP_UI.view !== objetivo;

            if (cambio) {
                CXP_UI.view = objetivo;
                CXP_UI.page = 1;
            }

            cxpSincronizarBotonesVista();

            if (cambio && CXP_UI.rows.length) {
                renderCuentasPorPagarProveedores();
            }
        }, 120);
    });


var REFRESCAR_CXP_AL_CERRAR_PAGO = false;

function cxpNum(value) {
    if (value === null || value === undefined || value === '') return 0;

    value = String(value)
        .replace(/<[^>]*>/g, '')
        .replace(/HNL/g, '')
        .replace(/L\./g, '')
        .replace(/L/g, '')
        .replace(/,/g, '')
        .trim();

    var number = parseFloat(value);
    return isNaN(number) ? 0 : number;
}

function cxpMoney(value) {
    return 'L. ' + cxpNum(value).toLocaleString('es-HN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function cxpDate(value) {
    var text = String(value === null || value === undefined ? '' : value).trim();
    if (!text) return '';

    var match = text.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T].*)?$/);
    if (match) {
        return match[3] + '/' + match[2] + '/' + match[1];
    }

    return text;
}

function cxpEsc(value) {
    return $('<div>').text(
        value === null || value === undefined ? '' : String(value)
    ).html();
}

function cxpRows(response) {
    if (typeof response === 'string') {
        try {
            response = JSON.parse(response);
        } catch (e) {
            return [];
        }
    }

    if (Array.isArray(response)) return response;
    if (response && Array.isArray(response.data)) return response.data;
    if (response && Array.isArray(response.aaData)) return response.aaData;

    return [];
}

function cxpTotals(rows) {
    return rows.reduce(function(acc, row) {
        acc.credito += cxpNum(row.credito);
        acc.abono += cxpNum(row.abono);
        acc.saldo += cxpNum(row.saldo);
        return acc;
    }, {
        credito: 0,
        abono: 0,
        saldo: 0
    });
}

function cxpFilterRows() {
    var q = String(CXP_UI.search || '').trim().toLowerCase();

    CXP_UI.filtered = !q
        ? CXP_UI.rows.slice()
        : CXP_UI.rows.filter(function(row) {
            try {
                return JSON.stringify(row || {}).toLowerCase().indexOf(q) !== -1;
            } catch (e) {
                return false;
            }
        });

    var pages = Math.max(1, Math.ceil(CXP_UI.filtered.length / CXP_UI.pageSize));
    if (CXP_UI.page > pages) CXP_UI.page = pages;
    if (CXP_UI.page < 1) CXP_UI.page = 1;
}

function cxpTypeBadge(row) {
    var credito = parseInt(row.estado, 10) === 1;

    return '<span class="badge badge-pill ' + (credito ? 'badge-warning' : 'badge-success') + '">' +
        '<i class="fas ' + (credito ? 'fa-clock' : 'fa-check-circle') + ' mr-1"></i>' +
        (credito ? 'Crédito' : 'Contado') +
    '</span>';
}

function cxpStatusBadge(row) {
    var pendiente = cxpNum(row.saldo) > 0;

    return '<span class="badge badge-pill ' + (pendiente ? 'badge-warning' : 'badge-success') + '">' +
        '<i class="fas ' + (pendiente ? 'fa-hourglass-half' : 'fa-check-circle') + ' mr-1"></i>' +
        (pendiente ? 'Pendiente' : 'Pagada') +
    '</span>';
}

function cxpMiniField(label, value) {
    return '' +
        '<div class="rv-mini-field">' +
            '<span>' + cxpEsc(label) + '</span>' +
            '<strong>' + value + '</strong>' +
        '</div>';
}

function cxpEmpty() {
    return '' +
        '<div class="rv-empty">' +
            '<i class="fas fa-inbox"></i>' +
            '<strong>Sin registros</strong>' +
            '<span>No hay cuentas por pagar que coincidan con los criterios actuales.</span>' +
        '</div>';
}

function cxpDropdown(row, index) {
    var pagada = cxpNum(row.saldo) <= 0;

    return '' +
        '<div class="dropdown acciones-dropdown">' +
            '<button type="button" class="btn btn-sm btn-acciones js-acciones-toggle" aria-haspopup="true" aria-expanded="false">' +
                '<i class="fas fa-cog"></i>' +
                '<span>Acciones</span>' +
            '</button>' +

            '<div class="dropdown-menu dropdown-menu-right acciones-menu">' +
                '<button type="button" class="dropdown-item accion-item table_pay cxp-action" data-action="abonar" data-index="' + index + '" ' + (pagada ? 'disabled' : '') + '>' +
                    '<span class="accion-icon accion-icon-primary"><i class="fas fa-hand-holding-usd"></i></span>' +
                    '<span class="accion-label">Abonar</span>' +
                '</button>' +

                '<button type="button" class="dropdown-item accion-item cxp-action" data-action="abonos" data-index="' + index + '">' +
                    '<span class="accion-icon accion-icon-secondary"><i class="fas fa-money-bill-wave"></i></span>' +
                    '<span class="accion-label">Abonos</span>' +
                '</button>' +

                '<button type="button" class="dropdown-item accion-item table_reportes cxp-action" data-action="factura" data-index="' + index + '">' +
                    '<span class="accion-icon accion-icon-success"><i class="fas fa-file-download"></i></span>' +
                    '<span class="accion-label">Factura</span>' +
                '</button>' +
            '</div>' +
        '</div>';
}

function ejecutarAccionCXP(action, data) {
    if (!data || !data.compras_id) {
        showNotify('error', 'Error', 'No se pudo obtener la compra seleccionada.');
        return;
    }

    if (action === 'factura') {
        printPurchase(data.compras_id);
        return;
    }

    if (action === 'abonos') {
        $('#ver_abono_cxp').modal({
            backdrop: 'static',
            keyboard: false
        }).modal('show');

        $("#formulario_ver_abono_cxp #abono_compras_id").val(data.compras_id);
        listar_AbonosCXP();
        return;
    }

    if (action === 'abonar') {
        if (cxpNum(data.saldo) <= 0) {
            showNotify('info', 'Cuenta cancelada', 'Esta factura ya fue cancelada.');
            return;
        }

        $("#GrupoPagosMultiples").hide();
        REFRESCAR_CXP_AL_CERRAR_PAGO = true;
        window.REFRESCAR_CXP_AL_CERRAR_PAGO = true;

        pagoCompras(data.compras_id, data.saldo, 2);
    }
}

function renderCuentasPorPagarProveedores() {
    cxpFilterRows();

    var start = (CXP_UI.page - 1) * CXP_UI.pageSize;
    var pageRows = CXP_UI.filtered.slice(start, start + CXP_UI.pageSize);

    var grid =
        '125px 112px minmax(220px,1.55fr) 105px minmax(185px,1.15fr) ' +
        '115px 115px 125px';

    var html = '';

    if (!pageRows.length) {
        html = cxpEmpty();
    } else if (CXP_UI.view === 'miniatura') {
        html = pageRows.map(function(row, idx) {
            var index = start + idx;

            return '' +
                '<div class="rv-mini-card">' +
                    '<div class="rv-mini-head">' +
                        '<div>' +
                            '<div class="rv-mini-title">' + cxpEsc(row.proveedores || 'Sin proveedor') + '</div>' +
                            '<span class="rv-mini-sub">' +
                                cxpEsc(row.factura || '') + ' • ' + cxpEsc(cxpDate(row.fecha)) +
                            '</span>' +
                        '</div>' +
                        cxpDropdown(row, index) +
                    '</div>' +

                    '<div class="rv-mini-body">' +
                        cxpMiniField('Tipo', cxpTypeBadge(row)) +
                        cxpMiniField('Estado', cxpStatusBadge(row)) +
                        cxpMiniField('Crédito', cxpMoney(row.credito)) +
                        cxpMiniField('Abonos', cxpMoney(row.abono)) +
                        cxpMiniField('Saldo', '<span class="cxp-saldo-value">' + cxpMoney(row.saldo) + '</span>') +
                    '</div>' +
                '</div>';
        }).join('');
    } else {
        var headers = [
            'Acciones',
            'Fecha',
            'Proveedor',
            'Tipo',
            'Factura',
            'Crédito',
            'Abonos',
            'Saldo'
        ];

        html =
            '<div class="rv-detail-header" style="grid-template-columns:' + grid + '">' +
                headers.map(function(header) {
                    return '<div class="rv-cell">' + header + '</div>';
                }).join('') +
            '</div>';

        html += pageRows.map(function(row, idx) {
            var index = start + idx;

            return '' +
                '<div class="rv-detail-row" style="grid-template-columns:' + grid + '">' +
                    '<div class="rv-cell rv-actions-cell" data-label="Acciones">' +
                        cxpDropdown(row, index) +
                    '</div>' +

                    '<div class="rv-cell cxp-fecha-cell" data-label="Fecha">' +
                        cxpEsc(cxpDate(row.fecha)) +
                    '</div>' +

                    '<div class="rv-cell" data-label="Proveedor">' +
                        '<strong>' + cxpEsc(row.proveedores || '') + '</strong>' +
                    '</div>' +

                    '<div class="rv-cell cxp-tipo-cell" data-label="Tipo">' +
                        cxpTypeBadge(row) +
                    '</div>' +

                    '<div class="rv-cell cxp-factura-cell" data-label="Factura">' +
                        cxpEsc(row.factura || '') +
                    '</div>' +

                    '<div class="rv-cell rv-money" data-label="Crédito">' +
                        cxpMoney(row.credito) +
                    '</div>' +

                    '<div class="rv-cell rv-money" data-label="Abonos">' +
                        cxpMoney(row.abono) +
                    '</div>' +

                    '<div class="rv-cell rv-money cxp-saldo-cell" data-label="Saldo">' +
                        '<strong>' + cxpMoney(row.saldo) + '</strong>' +
                        cxpStatusBadge(row) +
                    '</div>' +
                '</div>';
        }).join('');
    }

    $('#cxpListado')
        .toggleClass('rv-mini', CXP_UI.view === 'miniatura')
        .html(html);

    var totals = cxpTotals(CXP_UI.filtered);
    var paidPercent = totals.credito > 0 ? (totals.abono / totals.credito) * 100 : 0;
    var average = CXP_UI.filtered.length ? totals.saldo / CXP_UI.filtered.length : 0;

    $('#cxpKpiRegistros').text(CXP_UI.filtered.length);
    $('#cxpKpiCredito').text(cxpMoney(totals.credito));
    $('#cxpKpiAbonos').text(cxpMoney(totals.abono));
    $('#cxpKpiSaldo').text(cxpMoney(totals.saldo));
    $('#cxpKpiPagado').text(paidPercent.toLocaleString('es-HN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    }) + '%');
    $('#cxpKpiPromedio').text(cxpMoney(average));

    renderTotalesCXP(totals);
    renderPaginacionCXP();

    $('#cxpInfo').text(
        CXP_UI.filtered.length
            ? 'Mostrando ' +
              (start + 1) +
              ' a ' +
              Math.min(start + pageRows.length, CXP_UI.filtered.length) +
              ' de ' +
              CXP_UI.filtered.length +
              ' registros'
            : '0 registros'
    );

    if (typeof aplicarPermisosDataTablesAsync === 'function') {
        aplicarPermisosDataTablesAsync();
    }

    if (typeof cerrarDropdownAcciones === 'function') {
        cerrarDropdownAcciones();
    }
}

function renderTotalesCXP(totals) {
    if (CXP_UI.view === 'miniatura') {
        $('#cxpTotales').html(
            '<div class="rv-total-mini">' +
                '<div class="rv-total-chip"><span>Crédito</span><strong>' + cxpMoney(totals.credito) + '</strong></div>' +
                '<div class="rv-total-chip"><span>Abonos</span><strong>' + cxpMoney(totals.abono) + '</strong></div>' +
                '<div class="rv-total-chip"><span>Saldo</span><strong>' + cxpMoney(totals.saldo) + '</strong></div>' +
            '</div>'
        );
        return;
    }

    var grid =
        '125px 112px minmax(220px,1.55fr) 105px minmax(185px,1.15fr) ' +
        '115px 115px 125px';

    $('#cxpTotales').html(
        '<div class="rv-total-detail cxp-total-grid" style="grid-template-columns:' + grid + '">' +
            '<div class="cxp-total-label">TOTALES GENERALES</div>' +
            '<div class="rv-cell rv-money cxp-total-value">' + cxpMoney(totals.credito) + '</div>' +
            '<div class="rv-cell rv-money cxp-total-value">' + cxpMoney(totals.abono) + '</div>' +
            '<div class="rv-cell rv-money cxp-total-value cxp-total-highlight">' + cxpMoney(totals.saldo) + '</div>' +
        '</div>'
    );
}

function renderPaginacionCXP() {
    var pages = Math.max(1, Math.ceil(CXP_UI.filtered.length / CXP_UI.pageSize));
    var html = '';

    function addButton(label, page, disabled, active) {
        html +=
            '<button type="button" data-page="' + page + '" ' +
            (disabled ? 'disabled ' : '') +
            'class="' + (active ? 'active' : '') + '">' +
                label +
            '</button>';
    }

    addButton('<i class="fas fa-angle-double-left"></i> Inicio', 1, CXP_UI.page === 1, false);
    addButton('<i class="fas fa-angle-left"></i> Anterior', CXP_UI.page - 1, CXP_UI.page === 1, false);

    var from = Math.max(1, CXP_UI.page - 2);
    var to = Math.min(pages, from + 4);
    from = Math.max(1, to - 4);

    for (var page = from; page <= to; page++) {
        addButton(String(page), page, false, page === CXP_UI.page);
    }

    addButton('Siguiente <i class="fas fa-angle-right"></i>', CXP_UI.page + 1, CXP_UI.page === pages, false);
    addButton('Final <i class="fas fa-angle-double-right"></i>', pages, CXP_UI.page === pages, false);

    $('#cxpPagination')
        .html(html)
        .off('click.cxp', 'button[data-page]')
        .on('click.cxp', 'button[data-page]', function() {
            if (this.disabled || $(this).hasClass('active')) return;

            CXP_UI.page = parseInt($(this).attr('data-page'), 10) || 1;
            renderCuentasPorPagarProveedores();
        });
}

var listar_cuentas_por_pagar_proveedores = function() {
    var estado = $('#form_main_pagar_proveedores #pagar_proveedores_estado').val();
    if (estado === null || estado === '') estado = 1;

    var proveedores_id = $("#form_main_pagar_proveedores #pagar_proveedores").val();
    var fechai = $("#form_main_pagar_proveedores #fechai").val();
    var fechaf = $("#form_main_pagar_proveedores #fechaf").val();

    $('#cxpListado')
        .removeClass('rv-mini')
        .html(
            '<div class="rv-loading">' +
                '<i class="fas fa-spinner fa-spin mr-1"></i>' +
                'Cargando cuentas por pagar...' +
            '</div>'
        );

    $.ajax({
        method: 'POST',
        url: '<?php echo SERVERURL;?>core/llenarDataTablePagarProveedores.php',
        data: {
            estado: estado,
            proveedores_id: proveedores_id,
            fechai: fechai,
            fechaf: fechaf
        },
        dataType: 'json',
        timeout: 30000
    })
    .done(function(response) {
        CXP_UI.rows = cxpRows(response);
        CXP_UI.page = 1;
        renderCuentasPorPagarProveedores();
    })
    .fail(function(xhr) {
        CXP_UI.rows = [];
        CXP_UI.filtered = [];
        renderCuentasPorPagarProveedores();

        showNotify(
            'error',
            'Error',
            xhr.responseText || 'No fue posible cargar las cuentas por pagar.'
        );
    });
};

$(document)
    .off('click.cxpAction', '.cxp-action')
    .on('click.cxpAction', '.cxp-action', function(e) {
        e.preventDefault();

        if ($(this).prop('disabled')) return false;

        var index = parseInt($(this).attr('data-index'), 10);
        var action = $(this).attr('data-action');
        var row = CXP_UI.filtered[index];

        if (!row) {
            showNotify('error', 'Error', 'No se pudo obtener la cuenta seleccionada.');
            return false;
        }

        ejecutarAccionCXP(action, row);
        return false;
    });

$(document)
    .off('change.cxpPageSize', '#cxpPageSize')
    .on('change.cxpPageSize', '#cxpPageSize', function() {
        CXP_UI.pageSize = parseInt(this.value, 10) || 10;
        CXP_UI.page = 1;
        renderCuentasPorPagarProveedores();
    });

$(document)
    .off('input.cxpSearch', '#cxpSearch')
    .on('input.cxpSearch', '#cxpSearch', function() {
        CXP_UI.search = this.value || '';
        CXP_UI.page = 1;
        renderCuentasPorPagarProveedores();
    });

$(document)
    .off('click.cxpSearchClear', '#cxpSearchClear')
    .on('click.cxpSearchClear', '#cxpSearchClear', function() {
        $('#cxpSearch').val('').focus();
        CXP_UI.search = '';
        CXP_UI.page = 1;
        renderCuentasPorPagarProveedores();
    });

$(document)
    .off('click.cxpView', '[data-cxp-view]')
    .on('click.cxpView', '[data-cxp-view]', function() {
        $('[data-cxp-view]').removeClass('active');
        $(this).addClass('active');

        var vistaSolicitada = $(this).attr('data-cxp-view') === 'miniatura'
            ? 'miniatura'
            : 'detalle';

        CXP_UI.view = cxpEsMovil()
            ? 'miniatura'
            : vistaSolicitada;

        if (!cxpEsMovil()) {
            CXP_UI.preferredView = CXP_UI.view;
            try {
                localStorage.setItem(CXP_STORAGE_VISTA, CXP_UI.preferredView);
            } catch (e) {}
        }

        cxpSincronizarBotonesVista();
        CXP_UI.page = 1;
        renderCuentasPorPagarProveedores();
    });

$(document)
    .off('click.cxpRefresh', '#cxpBtnActualizar')
    .on('click.cxpRefresh', '#cxpBtnActualizar', function() {
        listar_cuentas_por_pagar_proveedores();
    });

$(document)
    .off('click.cxpToggle', '.cxp-toggle-section')
    .on('click.cxpToggle', '.cxp-toggle-section', function() {
        var $button = $(this);
        var $target = $($button.attr('data-target'));

        if (!$target.length) return;

        var hide = $target.is(':visible');
        $target.stop(true, true).slideToggle(160);

        $button.find('span').text(hide ? 'Mostrar' : 'Ocultar');
        $button.find('i')
            .toggleClass('fa-chevron-up', !hide)
            .toggleClass('fa-chevron-down', hide);
    });

$(document)
    .off('submit.cxp', '#form_main_pagar_proveedores')
    .on('submit.cxp', '#form_main_pagar_proveedores', function(e) {
        e.preventDefault();
        listar_cuentas_por_pagar_proveedores();
    });

$(document)
    .off('reset.cxp', '#form_main_pagar_proveedores')
    .on('reset.cxp', '#form_main_pagar_proveedores', function() {
        var $form = $(this);

        setTimeout(function() {
            $form.find('#pagar_proveedores').val('');
            $form.find('#pagar_proveedores_estado').val('1');

            try {
                $form.find('select').trigger('change.select2');
            } catch (e) {}

            listar_cuentas_por_pagar_proveedores();
        }, 100);
    });

$(document)
    .off('hidden.bs.modal.refrescarCXP', '#modal_pagosPurchase')
    .on('hidden.bs.modal.refrescarCXP', '#modal_pagosPurchase', function() {
        if (window.REFRESCAR_CXP_AL_CERRAR_PAGO === true) {
            window.REFRESCAR_CXP_AL_CERRAR_PAGO = false;
            REFRESCAR_CXP_AL_CERRAR_PAGO = false;

            if (typeof listar_cuentas_por_pagar_proveedores === 'function') {
                listar_cuentas_por_pagar_proveedores();
            }
        }
    });

/* =========================================================
   EXPORT EXCEL CXP
   ========================================================= */

function cxpXml(value) {
    return String(value === null || value === undefined ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&apos;');
}

function cxpCol(index) {
    var n = index + 1;
    var result = '';

    while (n > 0) {
        var mod = (n - 1) % 26;
        result = String.fromCharCode(65 + mod) + result;
        n = Math.floor((n - 1) / 26);
    }

    return result;
}

function cxpCell(ref, value, style, numeric) {
    if (numeric) {
        var number = Number(value);
        if (!isNaN(number)) {
            return '<c r="' + ref + '" s="' + style + '"><v>' + number + '</v></c>';
        }
    }

    return '<c r="' + ref + '" s="' + style + '" t="inlineStr"><is><t>' +
        cxpXml(value) +
    '</t></is></c>';
}

function cxpDownload(blob, filename) {
    var url = URL.createObjectURL(blob);
    var a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();

    setTimeout(function() {
        URL.revokeObjectURL(url);
    }, 1000);
}

function exportarCXPExcel() {
    if (!CXP_UI.filtered.length) {
        showNotify('warning', 'Sin datos', 'No hay registros para exportar.');
        return;
    }

    if (typeof JSZip === 'undefined') {
        showNotify('error', 'Excel no disponible', 'No se encontró JSZip.');
        return;
    }

    var rows = CXP_UI.filtered.map(function(row) {
        return [
            cxpDate(row.fecha),
            row.proveedores || '',
            parseInt(row.estado, 10) === 1 ? 'Crédito' : 'Contado',
            row.factura || '',
            cxpNum(row.credito),
            cxpNum(row.abono),
            cxpNum(row.saldo)
        ];
    });

    var headers = ['Fecha','Proveedor','Tipo','Factura','Crédito','Abonos','Saldo'];
    var totals = cxpTotals(CXP_UI.filtered);
    var totalRow = 8 + rows.length;
    var lastCol = cxpCol(headers.length - 1);
    var sheetRows = [];

    sheetRows.push('<row r="1" ht="30" customHeight="1">' + cxpCell('A1', 'IZZY • CUENTAS POR PAGAR PROVEEDORES', 1, false) + '</row>');
    sheetRows.push('<row r="2" ht="20" customHeight="1">' + cxpCell('A2', 'Obligaciones, abonos y saldo pendiente • Generado: ' + new Date().toLocaleDateString('es-HN'), 2, false) + '</row>');
    sheetRows.push('<row r="3" ht="18" customHeight="1">' + cxpCell('A3', 'REGISTROS', 6, false) + cxpCell('E3', 'SALDO GENERAL', 6, false) + '</row>');
    sheetRows.push('<row r="4" ht="26" customHeight="1">' + cxpCell('A4', rows.length, 7, true) + cxpCell('E4', totals.saldo, 10, true) + '</row>');
    sheetRows.push('<row r="5"></row>');
    sheetRows.push('<row r="6">' + cxpCell('A6', 'Detalle de cuentas filtradas', 8, false) + '</row>');
    sheetRows.push('<row r="7" ht="26" customHeight="1">' + headers.map(function(h, i){ return cxpCell(cxpCol(i)+'7', h, 3, false); }).join('') + '</row>');

    rows.forEach(function(row, rowIndex) {
        var r = 8 + rowIndex;
        sheetRows.push(
            '<row r="' + r + '" ht="22" customHeight="1">' +
            row.map(function(value, colIndex) {
                var numeric = [4,5,6].indexOf(colIndex) !== -1;
                return cxpCell(cxpCol(colIndex)+r, value, numeric ? 5 : 4, numeric);
            }).join('') +
            '</row>'
        );
    });

    sheetRows.push(
        '<row r="' + totalRow + '" ht="30" customHeight="1">' +
            cxpCell('A' + totalRow, 'TOTALES GENERALES', 9, false) +
            cxpCell('E' + totalRow, totals.credito, 10, true) +
            cxpCell('F' + totalRow, totals.abono, 10, true) +
            cxpCell('G' + totalRow, totals.saldo, 10, true) +
        '</row>'
    );

    var widths = [14,34,14,24,18,18,18];
    var cols = widths.map(function(width, index) {
        return '<col min="' + (index+1) + '" max="' + (index+1) + '" width="' + width + '" customWidth="1"/>';
    }).join('');

    var sheet =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
            '<dimension ref="A1:' + lastCol + totalRow + '"/>' +
            '<sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane ySplit="7" topLeftCell="A8" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' +
            '<sheetFormatPr defaultRowHeight="15"/>' +
            '<cols>' + cols + '</cols>' +
            '<sheetData>' + sheetRows.join('') + '</sheetData>' +
            '<autoFilter ref="A7:' + lastCol + (7 + rows.length) + '"/>' +
            '<mergeCells count="3">' +
                '<mergeCell ref="A1:' + lastCol + '1"/>' +
                '<mergeCell ref="A2:' + lastCol + '2"/>' +
                '<mergeCell ref="A' + totalRow + ':D' + totalRow + '"/>' +
            '</mergeCells>' +
            '<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>' +
            '<pageSetup orientation="landscape" paperSize="1" fitToWidth="1" fitToHeight="0"/>' +
        '</worksheet>';

    var styles =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
            '<numFmts count="1"><numFmt numFmtId="164" formatCode="L. #,##0.00"/></numFmts>' +
            '<fonts count="8">' +
                '<font><sz val="10"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>' +
                '<font><sz val="9"/><color rgb="FF5E6C84"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>' +
                '<font><sz val="10"/><color rgb="FF172B4D"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="8"/><color rgb="FF6B778C"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="15"/><color rgb="FF172B4D"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="10"/><color rgb="FF172B4D"/><name val="Calibri"/></font>' +
            '</fonts>' +
            '<fills count="5">' +
                '<fill><patternFill patternType="none"/></fill>' +
                '<fill><patternFill patternType="gray125"/></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FF17324D"/></patternFill></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FF0EA5A8"/></patternFill></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FFF7F9FC"/></patternFill></fill>' +
            '</fills>' +
            '<borders count="2">' +
                '<border><left/><right/><top/><bottom/><diagonal/></border>' +
                '<border><left style="thin"><color rgb="FFDDE3EA"/></left><right style="thin"><color rgb="FFDDE3EA"/></right><top style="thin"><color rgb="FFDDE3EA"/></top><bottom style="thin"><color rgb="FFDDE3EA"/></bottom><diagonal/></border>' +
            '</borders>' +
            '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' +
            '<cellXfs count="11">' +
                '<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>' +
                '<xf numFmtId="0" fontId="1" fillId="2" borderId="0"/>' +
                '<xf numFmtId="0" fontId="2" fillId="4" borderId="0"/>' +
                '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' +
                '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>' +
                '<xf numFmtId="164" fontId="4" fillId="0" borderId="1" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right"/></xf>' +
                '<xf numFmtId="0" fontId="5" fillId="4" borderId="0"/>' +
                '<xf numFmtId="0" fontId="6" fillId="4" borderId="0"/>' +
                '<xf numFmtId="0" fontId="7" fillId="0" borderId="0"/>' +
                '<xf numFmtId="0" fontId="7" fillId="4" borderId="1"/>' +
                '<xf numFmtId="164" fontId="7" fillId="4" borderId="1" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right"/></xf>' +
            '</cellXfs>' +
            '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>' +
        '</styleSheet>';

    var workbook =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' +
            '<sheets><sheet name="Cuentas por Pagar" sheetId="1" r:id="rId1"/></sheets>' +
        '</workbook>';

    var rels =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' +
            '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' +
        '</Relationships>';

    var rootRels =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' +
        '</Relationships>';

    var types =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' +
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' +
            '<Default Extension="xml" ContentType="application/xml"/>' +
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' +
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' +
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' +
        '</Types>';

    var zip = new JSZip();
    zip.file('[Content_Types].xml', types);
    zip.folder('_rels').file('.rels', rootRels);
    zip.folder('xl').file('workbook.xml', workbook);
    zip.folder('xl').file('styles.xml', window.izzyExcelBordesEstilos(styles));
    zip.folder('xl').folder('_rels').file('workbook.xml.rels', rels);
    zip.folder('xl').folder('worksheets').file('sheet1.xml', window.izzyExcelBordesHoja(sheet));

    var options = {
        type: 'blob',
        mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        compression: 'DEFLATE'
    };

    var promise = typeof zip.generateAsync === 'function'
        ? zip.generateAsync(options)
        : Promise.resolve(zip.generate(options));

    promise
        .then(function(blob) {
            cxpDownload(blob, 'Cuentas_Por_Pagar_Proveedores_' + new Date().toISOString().slice(0,10) + '.xlsx');
        })
        .catch(function(error) {
            console.error(error);
            showNotify('error', 'Excel', 'No se pudo generar el archivo Excel.');
        });
}

/* =========================================================
   EXPORT PDF CXP
   ========================================================= */

function cxpGetLogo(callback) {
    if (
        typeof imagen !== 'undefined' &&
        imagen &&
        String(imagen).indexOf('data:image/') === 0
    ) {
        callback(imagen);
        return;
    }

    $.ajax({
        type: 'GET',
        url: '<?php echo SERVERURL;?>core/get_image.php',
        dataType: 'text',
        timeout: 10000
    })
    .done(function(src) {
        src = String(src || '').trim();

        if (!src) {
            callback(null);
            return;
        }

        if (src.indexOf('data:image/') === 0) {
            callback(src);
            return;
        }

        var image = new Image();
        image.crossOrigin = 'Anonymous';

        image.onload = function() {
            try {
                var canvas = document.createElement('canvas');
                canvas.width = image.naturalWidth;
                canvas.height = image.naturalHeight;
                canvas.getContext('2d').drawImage(image, 0, 0);
                callback(canvas.toDataURL('image/png'));
            } catch (e) {
                callback(null);
            }
        };

        image.onerror = function() { callback(null); };
        image.src = src;
    })
    .fail(function() { callback(null); });
}

function cxpPdfLogoPlate(logoDataUrl) {
    if (!logoDataUrl) {
        return {
            table: {
                widths: ['*'],
                body: [[{
                    text: 'IZZY',
                    fontSize: 16,
                    bold: true,
                    color: '#17324D',
                    alignment: 'center',
                    margin: [7,8,7,8],
                    fillColor: '#FFFFFF'
                }]]
            },
            layout: {
                hLineColor: function(){ return '#DDE3EA'; },
                vLineColor: function(){ return '#DDE3EA'; }
            }
        };
    }

    return {
        table: {
            widths: ['*'],
            body: [[{
                image: logoDataUrl,
                fit: [62,36],
                alignment: 'center',
                margin: [7,5,7,5],
                fillColor: '#FFFFFF'
            }]]
        },
        layout: {
            hLineColor: function(){ return '#DDE3EA'; },
            vLineColor: function(){ return '#DDE3EA'; }
        }
    };
}

function exportarCXPPdf() {
    if (!CXP_UI.filtered.length) {
        showNotify('warning', 'Sin datos', 'No hay registros para exportar.');
        return;
    }

    if (typeof pdfMake === 'undefined') {
        showNotify('error', 'PDF no disponible', 'No se encontró pdfMake.');
        return;
    }

    var totals = cxpTotals(CXP_UI.filtered);
    var rows = CXP_UI.filtered.map(function(row) {
        return [
            cxpDate(row.fecha),
            row.proveedores || '',
            parseInt(row.estado, 10) === 1 ? 'Crédito' : 'Contado',
            row.factura || '',
            cxpNum(row.credito),
            cxpNum(row.abono),
            cxpNum(row.saldo)
        ];
    });

    var headers = ['Fecha','Proveedor','Tipo','Factura','Crédito','Abonos','Saldo'];

    cxpGetLogo(function(logo) {
        var body = [
            headers.map(function(header) {
                return {
                    text: header,
                    fillColor: '#17324D',
                    color: '#FFFFFF',
                    bold: true,
                    fontSize: 7,
                    alignment: 'center',
                    margin: [2,3,2,3]
                };
            })
        ];

        rows.forEach(function(row, rowIndex) {
            body.push(
                row.map(function(value, colIndex) {
                    var money = [4,5,6].indexOf(colIndex) !== -1;

                    return {
                        text: money ? cxpMoney(value) : String(value || ''),
                        fillColor: rowIndex % 2 ? '#F7F9FC' : '#FFFFFF',
                        alignment: money ? 'right' : 'left',
                        fontSize: 7,
                        margin: [2,3,2,3]
                    };
                })
            );
        });

        body.push([
            {
                text: 'TOTALES GENERALES',
                colSpan: 4,
                bold: true,
                fillColor: '#EAF4FC',
                color: '#17324D',
                fontSize: 7,
                margin: [6,5,6,5]
            },
            {}, {}, {},
            {text: cxpMoney(totals.credito), bold: true, fillColor: '#EAF4FC', alignment: 'right', margin: [3,5,3,5]},
            {text: cxpMoney(totals.abono), bold: true, fillColor: '#EAF4FC', alignment: 'right', margin: [3,5,3,5]},
            {text: cxpMoney(totals.saldo), bold: true, fillColor: '#FFF5DC', color: '#9B6500', alignment: 'right', margin: [3,5,3,5]}
        ]);

        var estado = $('#form_main_pagar_proveedores #pagar_proveedores_estado option:selected').text() || 'Todos';
        var proveedor = $('#form_main_pagar_proveedores #pagar_proveedores option:selected').text() || 'Todos';
        var fechai = $('#form_main_pagar_proveedores #fechai').val() || '';
        var fechaf = $('#form_main_pagar_proveedores #fechaf').val() || '';

        var filters =
            'Estado: ' + estado +
            ' | Proveedor: ' + proveedor +
            ' | Fechas: ' + fechai + ' a ' + fechaf;

        var paidPercent = totals.credito > 0 ? (totals.abono / totals.credito) * 100 : 0;

        var doc = {
            pageSize: 'LETTER',
            pageOrientation: 'landscape',
            pageMargins: [28,28,28,34],

            content: [
                {
                    table: {
                        widths: [100,'*',135],
                        body: [[
                            {
                                fillColor: '#17324D',
                                border: [false,false,false,false],
                                margin: [10,7,4,7],
                                stack: [cxpPdfLogoPlate(logo)]
                            },
                            {
                                fillColor: '#17324D',
                                border: [false,false,false,false],
                                stack: [
                                    {text: 'CUENTAS POR PAGAR PROVEEDORES', color: '#FFFFFF', bold: true, fontSize: 15},
                                    {text: 'Obligaciones, abonos y saldo pendiente', color: '#D8E5F0', fontSize: 7.5, margin: [0,2,0,0]}
                                ],
                                margin: [0,10,0,10]
                            },
                            {
                                fillColor: '#17324D',
                                border: [false,false,false,false],
                                stack: [
                                    {text: 'REPORTE EJECUTIVO', color: '#72E2E5', bold: true, fontSize: 6.5, alignment: 'right'},
                                    {text: new Date().toLocaleDateString('es-HN'), color: '#FFFFFF', bold: true, fontSize: 9, alignment: 'right', margin: [0,3,0,0]},
                                    {text: CXP_UI.filtered.length + ' registro(s) filtrado(s)', color: '#D8E5F0', fontSize: 6.5, alignment: 'right', margin: [0,2,0,0]}
                                ],
                                margin: [0,9,10,9]
                            }
                        ]]
                    },
                    layout: 'noBorders',
                    margin: [0,0,0,10]
                },

                {
                    table: {
                        widths: ['*','*','*','*'],
                        body: [[
                            {fillColor:'#F7F9FC', stack:[{text:'REGISTROS',fontSize:6.5,bold:true,color:'#6B778C'},{text:String(CXP_UI.filtered.length),fontSize:12,bold:true,color:'#172B4D',margin:[0,2,0,0]}], margin:[8,7,8,7]},
                            {fillColor:'#F7F9FC', stack:[{text:'CRÉDITO',fontSize:6.5,bold:true,color:'#6B778C'},{text:cxpMoney(totals.credito),fontSize:12,bold:true,color:'#172B4D',margin:[0,2,0,0]}], margin:[8,7,8,7]},
                            {fillColor:'#F7F9FC', stack:[{text:'SALDO PENDIENTE',fontSize:6.5,bold:true,color:'#6B778C'},{text:cxpMoney(totals.saldo),fontSize:12,bold:true,color:'#9B6500',margin:[0,2,0,0]}], margin:[8,7,8,7]},
                            {fillColor:'#F7F9FC', stack:[{text:'PAGADO',fontSize:6.5,bold:true,color:'#6B778C'},{text:paidPercent.toFixed(2)+'%',fontSize:12,bold:true,color:'#087F5B',margin:[0,2,0,0]}], margin:[8,7,8,7]}
                        ]]
                    },
                    layout: {
                        hLineColor: function(){ return '#DDE3EA'; },
                        vLineColor: function(){ return '#DDE3EA'; }
                    },
                    margin: [0,0,0,8]
                },

                {
                    table: {
                        widths: ['*'],
                        body: [[{
                            text: 'Filtros aplicados: ' + filters,
                            fillColor: '#F7F9FC',
                            color: '#53627A',
                            fontSize: 7,
                            margin: [8,6,8,6]
                        }]]
                    },
                    layout: {
                        hLineColor: function(){ return '#DDE3EA'; },
                        vLineColor: function(){ return '#DDE3EA'; }
                    },
                    margin: [0,0,0,10]
                },

                {
                    table: {
                        headerRows: 1,
                        widths: [60,'*',65,105,78,78,78],
                        body: body
                    },
                    layout: {
                        hLineColor: function(){ return '#DDE3EA'; },
                        vLineColor: function(){ return '#DDE3EA'; },
                        hLineWidth: function(){ return .55; },
                        vLineWidth: function(){ return .55; },
                        paddingLeft: function(){ return 4; },
                        paddingRight: function(){ return 4; },
                        paddingTop: function(){ return 5; },
                        paddingBottom: function(){ return 5; }
                    }
                }
            ],

            footer: function(currentPage, pageCount) {
                return {
                    margin: [28,8,28,0],
                    columns: [
                        {text:'IZZY • Cuentas por Pagar',fontSize:7,color:'#7A869A'},
                        {text:'Página '+currentPage+' de '+pageCount,fontSize:7,color:'#7A869A',alignment:'right'}
                    ]
                };
            },

            defaultStyle: {
                fontSize: 7,
                color: '#253858'
            }
        };

        var pdf = pdfMake.createPdf(doc);
        var filename = 'Cuentas_Por_Pagar_Proveedores_' + new Date().toISOString().slice(0,10) + '.pdf';

        if (
            typeof abrirModalPdfPublico === 'function' &&
            typeof pdf.getDataUrl === 'function'
        ) {
            pdf.getDataUrl(function(url) {
                abrirModalPdfPublico(
                    url,
                    'Cuentas por Pagar Proveedores',
                    filename
                );
            });
        } else {
            pdf.download(filename);
        }
    });
}

$(document)
    .off('click.cxpExcel', '#cxpBtnExcel')
    .on('click.cxpExcel', '#cxpBtnExcel', exportarCXPExcel);

$(document)
    .off('click.cxpPdf', '#cxpBtnPdf')
    .on('click.cxpPdf', '#cxpBtnPdf', exportarCXPPdf);

/*
 * Compatibilidad con nombres públicos anteriores.
 * No se usan en el nuevo listado DIV, pero se mantienen para no romper llamadas externas.
 */
var ver_reporte_facturas_cxp_proveedor_dataTable = function() {};
var registrar_pago_proveedores_dataTable = function() {};


/*INICIO FUNCION OBTENER MUNICIPIOS*/
function getMunicipiosClientes(municipios_id) {
    var url = '<?php echo SERVERURL;?>core/getMunicipios.php';

    var departamentos_id = $('#formClientes #departamento_cliente').val();

    $.ajax({
        type: 'POST',
        url: url,
        data: 'departamentos_id=' + departamentos_id,
        success: function(data) {
            $('#formClientes #municipio_cliente').html("");
            $('#formClientes #municipio_cliente').html(data);
            $('#formClientes #municipio_cliente').trigger('change.select2');

            $('#formClientes #municipio_cliente').val(municipios_id);
            $('#formClientes #municipio_cliente').trigger('change.select2');
        }
    });
    return false;
}

$('#formClientes #departamento_cliente').on('change', function() {
    var url = '<?php echo SERVERURL;?>core/getMunicipios.php';

    var departamentos_id = $('#formClientes #departamento_cliente').val();

    $.ajax({
        type: 'POST',
        url: url,
        data: 'departamentos_id=' + departamentos_id,
        success: function(data) {
            $('#formClientes #municipio_cliente').html("");
            $('#formClientes #municipio_cliente').html(data);
            $('#formClientes #municipio_cliente').trigger('change.select2');
        }
    });
    return false;
});

$(() => {
    $("#modal_registrar_clientes").on('shown.bs.modal', function() {
        $(this).find('#formClientes #nombre_clientes').focus();
    });
});

// Evento para el botón de Buscar (submit)
$('#form_main_clientes').off('submit.clientesLegacy').on('submit.clientesLegacy', function(e) {
    if ($('#clientes_listado').length) return;
    e.preventDefault();
    listar_clientes();
});

// Evento para el botón de Limpiar (reset)
$('#form_main_clientes').off('reset.clientesLegacy').on('reset.clientesLegacy', function() {
    if ($('#clientes_listado').length) return;
    $('#form_main_clientes select').val('').trigger('change.select2');
    listar_clientes();
});


/* =========================================================
   CLIENTES | LISTADO MODERNO Y UI NO BLOQUEANTE
   Solo aplica cuando existe #clientes_listado.
   ========================================================= */
var CLIENTES_STORAGE_FILTROS = 'izzy.clientes.filtros.visible';
var CLIENTES_STORAGE_KPIS = 'izzy.clientes.kpis.visible';
var CLIENTES_STORAGE_VISTA = 'izzy.clientes.tipo_vista';
var CLIENTES_MOBILE_QUERY = '(max-width: 767.98px)';

var clientesUIState = {
    rows: [], filtered: [], page: 1, pageSize: 10,
    pageSizeDetalle: 10, pageSizeMiniatura: 6,
    view: 'detalle', preferredView: 'detalle',
    search: '', loading: false, request: null, mostrarPuntos: false
};

function clientesUIEscape(v) {
    return String(v === null || typeof v === 'undefined' ? '' : v)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
        .replace(/"/g,'&quot;').replace(/'/g,'&#039;');
}

function clientesUIDebounce(fn, wait) {
    var t;
    return function() {
        var c = this, a = arguments;
        clearTimeout(t);
        t = setTimeout(function(){ fn.apply(c,a); }, wait);
    };
}

function clientesUIEsPantallaPequena() {
    return window.matchMedia ? window.matchMedia(CLIENTES_MOBILE_QUERY).matches : $(window).width() <= 767;
}

function clientesUIConfigurarPanel(btn, body, key, def) {
    var $b=$(btn), $body=$(body), visible=def;
    if (!$b.length || !$body.length) return;
    try { var s=localStorage.getItem(key); if (s!==null) visible=s==='1'; } catch(e){}
    function paint(){
        $body.toggle(visible);
        $b.attr('aria-expanded',visible?'true':'false').html(
            visible ? '<i class="fas fa-chevron-up mr-1"></i> Ocultar'
                    : '<i class="fas fa-chevron-down mr-1"></i> Mostrar'
        );
    }
    paint();
    $b.off('click.clientesPanel').on('click.clientesPanel',function(){
        visible=!visible;
        $body.stop(true,true)[visible?'slideDown':'slideUp'](180);
        paint();
        try { localStorage.setItem(key,visible?'1':'0'); } catch(e){}
    });
}

function clientesUIInicializarVista() {
    var v='detalle';
    try { v=localStorage.getItem(CLIENTES_STORAGE_VISTA)||'detalle'; } catch(e){}
    if (v!=='miniatura') v='detalle';
    clientesUIState.preferredView=v;
    clientesUIState.view=clientesUIEsPantallaPequena()?'miniatura':v;
    clientesUIActualizarDisponibilidadVista();
    clientesUIActualizarBotonesVista();
    clientesUISincronizarPageSize();
}

function clientesUIActualizarDisponibilidadVista() {
    var small=clientesUIEsPantallaPequena();
    $('.clientes-view-btn[data-view="detalle"]')
        .prop('disabled',small).toggleClass('d-none',small)
        .attr('aria-hidden',small?'true':'false');
}

function clientesUIActualizarBotonesVista() {
    $('.clientes-view-btn').removeClass('active').attr('aria-pressed','false');
    $('.clientes-view-btn[data-view="'+clientesUIState.view+'"]')
        .addClass('active').attr('aria-pressed','true');
}

function clientesUISincronizarPageSize() {
    var mini=clientesUIState.view==='miniatura';
    var opts=mini?[6,12,18,30]:[10,25,50,100];
    var val=mini?clientesUIState.pageSizeMiniatura:clientesUIState.pageSizeDetalle;
    if (opts.indexOf(val)===-1) val=opts[0];
    clientesUIState.pageSize=val;
    var $s=$('#clientes_page_size').empty();
    opts.forEach(function(x){$s.append('<option value="'+x+'">'+x+'</option>');});
    $s.val(String(val));
}

function clientesUICambiarVista(view) {
    var next=view==='miniatura'?'miniatura':'detalle';
    if (clientesUIEsPantallaPequena()) next='miniatura';
    else {
        clientesUIState.preferredView=next;
        try { localStorage.setItem(CLIENTES_STORAGE_VISTA,next); } catch(e){}
    }
    clientesUIState.view=next; clientesUIState.page=1;
    clientesUIActualizarDisponibilidadVista(); clientesUIActualizarBotonesVista();
    clientesUISincronizarPageSize(); clientesUIRender();
}

function clientesUIAplicarResponsive() {
    var target=clientesUIEsPantallaPequena()?'miniatura':clientesUIState.preferredView;
    clientesUIActualizarDisponibilidadVista();
    if (clientesUIState.view===target) return;
    clientesUIState.view=target; clientesUIState.page=1;
    clientesUIActualizarBotonesVista(); clientesUISincronizarPageSize(); clientesUIRender();
}

function clientesUIEstadoBadge(row) {
    return Number(row.estado)===1
      ? '<span class="clientes-status-badge is-active"><i class="fas fa-check-circle"></i> Activo</span>'
      : '<span class="clientes-status-badge is-inactive"><i class="fas fa-times-circle"></i> Inactivo</span>';
}

function clientesUISistemaBadge(row) {
    var s=String(row.sistema||'').trim(), cls='is-none', icon=s?'fa-cogs':'fa-ban';
    if(s==='IZZY') cls='is-izzy'; else if(s==='CAMI') cls='is-cami';
    else if(s==='MONISYS') cls='is-monisys'; else if(s) cls='is-other';
    return '<span class="clientes-system-badge '+cls+'"><i class="fas '+icon+'"></i> '+clientesUIEscape(s||'Sin sistema')+'</span>';
}

function clientesUIPuedeGenerar() {
    var p=Number(IZZY_PRIVILEGIO_USUARIO||0), db=IZZY_DB_ACTUAL===''?DB_MAIN:IZZY_DB_ACTUAL;
    return [1,2,3].indexOf(p)!==-1 && db===DB_MAIN;
}

function clientesUIAcciones(row) {
    const consumidorFinal = Number(row.clientes_id) === 1;
    var generar=!(<?= json_encode(IZZY_PUBLIC_DEMO) ?>) && !consumidorFinal && clientesUIPuedeGenerar()
      ? '<button type="button" class="dropdown-item accion-item table_crear generar clientes-generar-action"><span class="accion-icon accion-icon-primary"><i class="fab fa-centos"></i></span><span class="accion-label">Generar</span></button>'
      : '';
    return '<div class="dropdown clientes-actions-dropdown">'+
      '<button type="button" class="btn btn-sm btn-acciones clientes-acciones-toggle" aria-haspopup="true" aria-expanded="false"><i class="fas fa-cog"></i><span>Acciones</span></button>'+
      '<div class="dropdown-menu acciones-menu">'+generar+
      '<button type="button" class="dropdown-item accion-item accion-editar table_editar ocultar clientes-editar-action"><span class="accion-icon accion-icon-editar"><i class="fas fa-edit"></i></span><span class="accion-label">Editar</span></button>'+
      (consumidorFinal ? '<div class="clientes-protected-note"><span class="clientes-protected-icon"><i class="fas fa-shield-alt" aria-hidden="true"></i></span><div><strong>Cliente predeterminado</strong><span>Registro protegido del sistema</span></div></div>' : '<button type="button" class="dropdown-item accion-item accion-eliminar table_eliminar ocultar clientes-eliminar-action"><span class="accion-icon accion-icon-eliminar"><i class="fas fa-trash-alt"></i></span><span class="accion-label">Eliminar</span></button>')+
      '</div></div>';
}

function clientesUIRowIndex(row) {
    var id=String(row.clientes_id||row.id||'');
    for(var i=0;i<clientesUIState.rows.length;i++){
        if(String(clientesUIState.rows[i].clientes_id||clientesUIState.rows[i].id||'')===id) return i;
    }
    return -1;
}

function clientesUIDataIndex(row){ return ' data-client-index="'+clientesUIRowIndex(row)+'"'; }

function clientesUIRenderDetalle(row) {
    var sistema=(IZZY_DB_ACTUAL===''?DB_MAIN:IZZY_DB_ACTUAL)===DB_MAIN;
    return '<article class="clientes-detail-row"'+clientesUIDataIndex(row)+'>'+
      '<div class="clientes-detail-cell clientes-actions-cell">'+clientesUIAcciones(row)+'</div>'+
      '<div class="clientes-detail-cell clientes-name-cell"><div class="clientes-avatar"><i class="fas fa-user"></i></div><div><strong>'+clientesUIEscape(row.cliente||'Sin nombre')+'</strong><small>RTN: '+clientesUIEscape(row.rtn||'No registrado')+'</small></div></div>'+
      '<div class="clientes-detail-cell">'+clientesUIEscape(row.telefono||'No registrado')+'</div>'+
      '<div class="clientes-detail-cell">'+clientesUIEscape(row.correo||'No registrado')+'</div>'+
      '<div class="clientes-detail-cell">'+clientesUIEscape(row.departamento||'No registrado')+'</div>'+
      '<div class="clientes-detail-cell">'+clientesUIEscape(row.municipio||'No registrado')+'</div>'+
      (sistema?'<div class="clientes-detail-cell clientes-center-cell">'+clientesUISistemaBadge(row)+'</div>':'')+
      '<div class="clientes-detail-cell clientes-center-cell">'+clientesUIEstadoBadge(row)+'</div></article>';
}

function clientesUIRenderMiniatura(row) {
    var sistema=(IZZY_DB_ACTUAL===''?DB_MAIN:IZZY_DB_ACTUAL)===DB_MAIN;
    return '<article class="clientes-mini-card"'+clientesUIDataIndex(row)+'><div class="clientes-mini-topline"></div>'+
      '<div class="clientes-mini-header"><div class="clientes-mini-title-wrap"><div class="clientes-avatar"><i class="fas fa-user"></i></div><div><h4>'+clientesUIEscape(row.cliente||'Sin nombre')+'</h4><span>'+clientesUIEscape(row.rtn||'RTN no registrado')+'</span></div></div>'+clientesUIEstadoBadge(row)+'</div>'+
      '<div class="clientes-mini-body">'+
      '<div class="clientes-mini-field"><span>Teléfono</span><strong>'+clientesUIEscape(row.telefono||'No registrado')+'</strong></div>'+
      '<div class="clientes-mini-field"><span>Correo</span><strong>'+clientesUIEscape(row.correo||'No registrado')+'</strong></div>'+
      '<div class="clientes-mini-field"><span>Departamento</span><strong>'+clientesUIEscape(row.departamento||'No registrado')+'</strong></div>'+
      '<div class="clientes-mini-field"><span>Municipio</span><strong>'+clientesUIEscape(row.municipio||'No registrado')+'</strong></div>'+
      (sistema?'<div class="clientes-mini-field"><span>Sistema</span><strong>'+clientesUISistemaBadge(row)+'</strong></div>':'')+
      (clientesUIState.mostrarPuntos?'<div class="clientes-mini-field"><span>Puntos</span><strong class="clientes-points-value">'+Number(row.puntos||0).toFixed(2)+' <button type="button" class="btn btn-sm btn-info clientes-ver-historial"><i class="fas fa-history"></i></button></strong></div>':'')+
      '</div><div class="clientes-mini-footer">'+clientesUIAcciones(row)+'</div></article>';
}

function clientesUIActualizarKPIs() {
    var a=0,i=0,s=0;
    clientesUIState.filtered.forEach(function(r){
        if(Number(r.estado)===1)a++;else i++;
        if(String(r.sistema||'').trim()!=='')s++;
    });
    $('#clientes_kpi_total').text(clientesUIState.filtered.length);
    $('#clientes_kpi_activos').text(a); $('#clientes_kpi_inactivos').text(i); $('#clientes_kpi_sistema').text(s);
}

function clientesUIAplicarFiltros() {
    var q=String(clientesUIState.search||'').trim().toLowerCase();
    clientesUIState.filtered=clientesUIState.rows.filter(function(r){
        if(!q)return true;
        return [r.cliente,r.rtn,r.telefono,r.correo,r.departamento,r.municipio,r.sistema,Number(r.estado)===1?'activo':'inactivo',r.puntos].join(' ').toLowerCase().indexOf(q)!==-1;
    });
    clientesUIActualizarKPIs(); clientesUIRender();
}

function clientesUIRender() {
    if(!$('#clientes_listado').length)return;
    if(clientesUIEsPantallaPequena()&&clientesUIState.view!=='miniatura'){
        clientesUIState.view='miniatura'; clientesUIActualizarDisponibilidadVista();
        clientesUIActualizarBotonesVista(); clientesUISincronizarPageSize();
    }
    var total=clientesUIState.filtered.length,pages=Math.max(1,Math.ceil(total/clientesUIState.pageSize));
    if(clientesUIState.page>pages)clientesUIState.page=pages;
    var start=(clientesUIState.page-1)*clientesUIState.pageSize,end=Math.min(start+clientesUIState.pageSize,total);
    var rows=clientesUIState.filtered.slice(start,end),$list=$('#clientes_listado');
    var sistema=(IZZY_DB_ACTUAL===''?DB_MAIN:IZZY_DB_ACTUAL)===DB_MAIN;
    $list.toggleClass('vista-detalle',clientesUIState.view==='detalle').toggleClass('vista-miniatura',clientesUIState.view==='miniatura').toggleClass('sin-sistema',!sistema);
    var html='';
    if(clientesUIState.view==='detalle'&&total){
      html='<div class="clientes-detail-header"><div>Acciones</div><div>Cliente / RTN</div><div>Teléfono</div><div>Correo</div><div>Departamento</div><div>Municipio</div>'+(sistema?'<div>Sistema</div>':'')+'<div>Estado</div></div>';
    }
    rows.forEach(function(r){html+=clientesUIState.view==='miniatura'?clientesUIRenderMiniatura(r):clientesUIRenderDetalle(r);});
    $list.html(html);
    if ($('#perfil-cliente-pos').length) mostrarPerfilClientePos(rows);
    $('#clientes_empty').toggleClass('d-none',total!==0||clientesUIState.loading);
    $('#clientes_resultado_info').text(total?'Mostrando '+(start+1)+' a '+end+' de '+total+' registros':'Mostrando 0 registros');
    clientesUIRenderPaginacion(pages);
    if(typeof aplicarPermisosDataTablesAsync==='function')aplicarPermisosDataTablesAsync();
}

function clientesUIRenderPaginacion(totalPages) {
    var c=clientesUIState.page,html='';
    function b(t,ic,p,d){return '<button type="button" class="clientes-page-btn" data-page="'+p+'" '+(d?'disabled':'')+'><i class="fas '+ic+'"></i><span>'+t+'</span></button>';}
    html+=b('Inicio','fa-angle-double-left',1,c<=1)+b('Anterior','fa-angle-left',Math.max(1,c-1),c<=1);
    var from=Math.max(1,c-2),to=Math.min(totalPages,from+4);if(to-from<4)from=Math.max(1,to-4);
    for(var i=from;i<=to;i++)html+='<button type="button" class="clientes-page-btn clientes-page-number '+(i===c?'active':'')+'" data-page="'+i+'">'+i+'</button>';
    html+=b('Siguiente','fa-angle-right',Math.min(totalPages,c+1),c>=totalPages)+b('Final','fa-angle-double-right',totalPages,c>=totalPages);
    $('#clientes_paginacion').html(html);
}

function clientesUICargar(mantenerPagina) {
    if(!$('#clientes_listado').length)return;
    if(clientesUIState.request&&clientesUIState.request.readyState!==4)clientesUIState.request.abort();
    var prev=clientesUIState.page,estado=$('#form_main_clientes #estado_clientes').val()||'';
    clientesUIState.loading=true;$('#clientes_loading').removeClass('d-none');$('#clientes_empty').addClass('d-none');
    clientesUIState.request=$.ajax({
      method:'POST',url:'<?php echo SERVERURL;?>core/llenarDataTableClientes.php',
      dataType:'json',data:$('#perfil-cliente-pos').length?{estado:estado,perfil_pos:1}:{estado:estado},timeout:30000
    }).done(function(resp){
      clientesUIState.rows=resp&&Array.isArray(resp.data)?resp.data:[];
      clientesUIState.page=mantenerPagina?prev:1;clientesUIAplicarFiltros();
      if(typeof obtenerProgramaPuntosAsync==='function'){
        obtenerProgramaPuntosAsync().then(function(x){clientesUIState.mostrarPuntos=Boolean(x);clientesUIRender();});
      }
    }).fail(function(xhr,status){
      if(status==='abort')return;
      clientesUIState.rows=[];clientesUIState.filtered=[];clientesUIActualizarKPIs();clientesUIRender();
      showNotify('error','Error','No se pudieron cargar los clientes.');
    }).always(function(){clientesUIState.loading=false;$('#clientes_loading').addClass('d-none');});
}

function clientesUIObtenerRow(el) {
    var idx=parseInt($(el).closest('[data-client-index]').attr('data-client-index'),10);
    return !isNaN(idx)&&clientesUIState.rows[idx]?clientesUIState.rows[idx]:null;
}

function clientesUIGenerar(row) {
    if (!row || Number(row.clientes_id) === 1) return;
    $('#formGenerarSistema [data-client-name]').text(row.cliente);
    $('#formGenerarSistema [data-client-rtn]').text(row.rtn ? 'RTN ' + row.rtn : '');
    $('#formGenerarSistema [data-client-location]').text(row.ubicacion || '');
    $('#formGenerarSistema')[0].reset();$('#formGenerarSistema #clientes_id').val(row.clientes_id);listar_generar_clientes();
    $('#formGenerarSistema #cliente').val(row.cliente);$('#formGenerarSistema #rtn').val(row.rtn);
    $('#formGenerarSistema #clientes_telefono').val(row.telefono);$('#formGenerarSistema #clientes_correo').val(row.correo);
    $('#formGenerarSistema #clientes_ubicacion').val(row.ubicacion);$('#formGenerarSistema #empresa').val(row.empresa);
    $('#formGenerarSistema #eslogan').val(row.eslogan);$('#formGenerarSistema #otra_informacion').val(row.otra_informacion);
    $('#formGenerarSistema #whatsApp').val(row.whatsapp);$('#formGenerarSistema #sistema').val(1);
    $('#formGenerarSistema #plan').val(row.planes_id).trigger('change.select2');
    izzyConfigurarAltaPos();
    $('#formGenerarSistema #cliente, #formGenerarSistema #rtn').attr('disabled',true);
    $('#formGenerarSistema #proceso_GenerarSistema').val('Generar Sistema');
    if(row.correo===''){showNotify('error','Correo requerido','El cliente no tiene correo registrado. Agregue uno en su perfil antes de continuar');$('#reg_generarSitema').attr('disabled',true);}
    else $('#reg_generarSitema').attr('disabled',false);
    $('#modal_generar_sistema').modal({show:true,keyboard:false,backdrop:'static'});
}

function clientesUIEditar(row) {
    if(!row)return;
    $('#formClientes #clientes_id').val(row.clientes_id);
    $.ajax({
      type:'POST',url:'<?php echo SERVERURL;?>core/editarClientes.php',data:$('#formClientes').serialize(),dataType:'json'
    }).done(function(r){
      $('#formClientes').attr({'data-form':'update','action':'<?php echo SERVERURL;?>ajax/modificarClientesAjax.php'}).trigger('reset');
      $('#reg_cliente').hide();$('#edi_cliente').show();$('#delete_cliente').hide();
      $('#formClientes #nombre_clientes').val(r.nombre||'');$('#formClientes #identidad_clientes').val(r.rtn||'');
      $('#formClientes #fecha_clientes').attr('disabled',true).val(r.fecha||'');
      $('#formClientes #departamento_cliente').val(r.departamentos_id||'').trigger('change.select2');getMunicipiosClientes(r.municipios_id);
      $('#formClientes #municipio_cliente').val(r.municipios_id||'').trigger('change.select2');
      $('#formClientes #dirección_clientes').val(r.localidad||'');$('#formClientes #telefono_clientes').val(r.telefono||'');
      $('#formClientes #correo_clientes').val(r.correo||'');$('#formClientes #clientes_activo').prop('checked',r.estado==1);
      $('#card_puntos_cliente').show();var puntos=r.puntos||0;$('#puntos_acumulados').val(puntos);
      var fa='No existe';if(r.ultima_actualizacion&&r.ultima_actualizacion!=='No existe'){var f=new Date(r.ultima_actualizacion);if(!isNaN(f.getTime()))fa=f.toLocaleDateString('es-ES',{day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit'});}
      $('#puntos_ultima_actualizacion').val(fa);$('#puntos_acumulados').toggleClass('text-muted',puntos==0).toggleClass('text-success',puntos!=0);
      $('#puntos_ultima_actualizacion').toggleClass('text-muted',fa==='No existe');
      $('#btn_ver_historial_puntos').off('click.clientesUI').on('click.clientesUI',function(){$('#modal_historial_puntos').modal('show');cargarHistorialPuntos(row.clientes_id);});
      $('#formClientes #nombre_clientes').attr('readonly',false);
      $('#formClientes #departamento_cliente, #formClientes #municipio_cliente, #formClientes #dirección_clientes').attr('disabled',false);
      $('#formClientes #telefono_clientes, #formClientes #correo_clientes').attr('readonly',false);$('#formClientes #clientes_activo').attr('disabled',false);
      $('#formClientes #grupo_editar_rtn_clientes').show();$('#formClientes #identidad_clientes').attr('readonly',true);$('#formClientes #fecha_clientes').attr('readonly',true);
      $('#formClientes #proceso_clientes').val('Editar');$('#modal_registrar_clientes').modal({show:true,keyboard:false,backdrop:'static'});
    }).fail(function(){showNotify('error','Error','No se pudieron cargar los datos del cliente');$('#modal_registrar_clientes').modal('hide');});
}

function clientesUIEliminar(row) {
    if(!row)return;
    var id=row.clientes_id,msg='¿Desea eliminar permanentemente al cliente?<br><br><strong>Nombre:</strong> '+clientesUIEscape(row.cliente)+'<br><strong>RTN:</strong> '+clientesUIEscape(row.rtn||'No registrado');
    swal({title:'Confirmar eliminación',content:{element:'span',attributes:{innerHTML:msg}},icon:'warning',
      buttons:{cancel:{text:'Cancelar',value:null,visible:true,className:'btn-light'},confirm:{text:'Sí, eliminar',value:true,className:'btn-danger',closeModal:false}},
      dangerMode:true,closeOnEsc:false,closeOnClickOutside:false
    }).then(function(ok){
      if(!ok)return;if(typeof showLoading==='function')showLoading('Eliminando registro...');
      $.ajax({type:'POST',url:'<?php echo SERVERURL;?>ajax/eliminarClientesAjax.php',data:{clientes_id:id},dataType:'json'})
      .done(function(r){swal.close();if(r.status==='success'){showNotify('success',r.title,r.message);clientesUICargar(true);}else showNotify('error',r.title,r.message);})
      .fail(function(){swal.close();showNotify('error','Error','Ocurrió un error al procesar la solicitud');});
    });
}

function clientesExcelXmlEscape(value) {
    return String(value === null || typeof value === 'undefined' ? '' : value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function clientesExcelColName(index) {
    var name = '';

    while (index >= 0) {
        name = String.fromCharCode((index % 26) + 65) + name;
        index = Math.floor(index / 26) - 1;
    }

    return name;
}

function clientesExcelCell(ref, value, styleId, numeric) {
    if (numeric) {
        var numberValue = Number(value);

        if (!isFinite(numberValue)) {
            numberValue = 0;
        }

        return '<c r="' + ref + '" s="' + styleId + '" t="n"><v>' +
            numberValue +
        '</v></c>';
    }

    var texto = clientesExcelXmlEscape(value);
    var raw = String(value === null || typeof value === 'undefined' ? '' : value);
    var preserve = /^\s|\s$/.test(raw) ? ' xml:space="preserve"' : '';

    return '<c r="' + ref + '" s="' + styleId + '" t="inlineStr">' +
        '<is><t' + preserve + '>' + texto + '</t></is>' +
    '</c>';
}

function clientesGenerarXlsx(rows) {
    if (typeof JSZip === 'undefined') {
        return null;
    }

    var headers = [
        'Cliente',
        'RTN',
        'Teléfono',
        'Correo',
        'Departamento',
        'Municipio',
        'Sistema',
        'Estado'
    ];

    var totalActivos = rows.filter(function(row) {
        return Number(row.estado) === 1;
    }).length;

    var totalInactivos = rows.length - totalActivos;

    var totalConSistema = rows.filter(function(row) {
        return String(row.sistema || '').trim() !== '';
    }).length;

    var lastCol = 'H';
    var headerRow = 7;
    var firstDataRow = 8;
    var lastRow = Math.max(headerRow, headerRow + rows.length);
    var sheetRows = [];

    sheetRows.push(
        '<row r="1" ht="30" customHeight="1">' +
            clientesExcelCell('A1', 'IZZY • REPORTE DE CLIENTES', 1, false) +
        '</row>'
    );

    sheetRows.push(
        '<row r="2" ht="20" customHeight="1">' +
            clientesExcelCell(
                'A2',
                'Directorio y estado general de clientes • Generado: ' +
                new Date().toLocaleDateString('es-HN'),
                2,
                false
            ) +
        '</row>'
    );

    sheetRows.push(
        '<row r="3" ht="18" customHeight="1">' +
            clientesExcelCell('A3', 'REGISTROS', 6, false) +
            clientesExcelCell('C3', 'ACTIVOS', 6, false) +
            clientesExcelCell('E3', 'INACTIVOS', 6, false) +
            clientesExcelCell('G3', 'CON SISTEMA', 6, false) +
        '</row>'
    );

    sheetRows.push(
        '<row r="4" ht="26" customHeight="1">' +
            clientesExcelCell('A4', rows.length, 7, true) +
            clientesExcelCell('C4', totalActivos, 7, true) +
            clientesExcelCell('E4', totalInactivos, 7, true) +
            clientesExcelCell('G4', totalConSistema, 7, true) +
        '</row>'
    );

    sheetRows.push(
        '<row r="5" ht="18" customHeight="1">' +
            clientesExcelCell(
                'A5',
                'Filtros: Estado ' +
                ($('#estado_clientes option:selected').text() || 'Todos') +
                ' | Búsqueda: ' +
                ($.trim($('#clientes_buscar').val()) || 'Sin búsqueda'),
                8,
                false
            ) +
        '</row>'
    );

    sheetRows.push(
        '<row r="6" ht="18" customHeight="1">' +
            clientesExcelCell('A6', 'Detalle de clientes filtrados', 8, false) +
        '</row>'
    );

    var headerCells = headers.map(function(header, index) {
        return clientesExcelCell(
            clientesExcelColName(index) + headerRow,
            header,
            3,
            false
        );
    }).join('');

    sheetRows.push(
        '<row r="' + headerRow + '" ht="26" customHeight="1">' +
            headerCells +
        '</row>'
    );

    rows.forEach(function(row, rowIndex) {
        var excelRow = firstDataRow + rowIndex;
        var values = [
            row.cliente || '',
            row.rtn || '',
            row.telefono || '',
            row.correo || '',
            row.departamento || '',
            row.municipio || '',
            row.sistema || 'Sin sistema',
            Number(row.estado) === 1 ? 'Activo' : 'Inactivo'
        ];

        var cells = values.map(function(value, colIndex) {
            var style = 4;

            if (colIndex === 7) {
                style = String(value).toLowerCase() === 'activo' ? 9 : 10;
            }

            return clientesExcelCell(
                clientesExcelColName(colIndex) + excelRow,
                value,
                style,
                false
            );
        }).join('');

        sheetRows.push(
            '<row r="' + excelRow + '" ht="22" customHeight="1">' +
                cells +
            '</row>'
        );
    });

    var sheetXml =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
            '<dimension ref="A1:' + lastCol + lastRow + '"/>' +
            '<sheetViews>' +
                '<sheetView workbookViewId="0" showGridLines="0">' +
                    '<pane ySplit="7" topLeftCell="A8" activePane="bottomLeft" state="frozen"/>' +
                    '<selection pane="bottomLeft" activeCell="A8" sqref="A8"/>' +
                '</sheetView>' +
            '</sheetViews>' +
            '<sheetFormatPr defaultRowHeight="15"/>' +
            '<cols>' +
                '<col min="1" max="1" width="30" customWidth="1"/>' +
                '<col min="2" max="2" width="18" customWidth="1"/>' +
                '<col min="3" max="3" width="16" customWidth="1"/>' +
                '<col min="4" max="4" width="32" customWidth="1"/>' +
                '<col min="5" max="6" width="20" customWidth="1"/>' +
                '<col min="7" max="7" width="16" customWidth="1"/>' +
                '<col min="8" max="8" width="14" customWidth="1"/>' +
            '</cols>' +
            '<sheetData>' + sheetRows.join('') + '</sheetData>' +
            '<autoFilter ref="A' + headerRow + ':' + lastCol + lastRow + '"/>' +
            '<mergeCells count="10">' +
                '<mergeCell ref="A1:H1"/>' +
                '<mergeCell ref="A2:H2"/>' +
                '<mergeCell ref="A3:B3"/>' +
                '<mergeCell ref="A4:B4"/>' +
                '<mergeCell ref="C3:D3"/>' +
                '<mergeCell ref="C4:D4"/>' +
                '<mergeCell ref="E3:F3"/>' +
                '<mergeCell ref="E4:F4"/>' +
                '<mergeCell ref="G3:H3"/>' +
                '<mergeCell ref="G4:H4"/>' +
            '</mergeCells>' +
            '<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>' +
            '<pageSetup orientation="landscape" paperSize="1" fitToWidth="1" fitToHeight="0"/>' +
        '</worksheet>';

    /*
     * OOXML completo y válido:
     * incluye cellStyleXfs + cellStyles, que Excel requiere para
     * interpretar correctamente los estilos del workbook.
     */
    var stylesXml =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
            '<fonts count="7">' +
                '<font><sz val="10"/><name val="Calibri"/><family val="2"/></font>' +
                '<font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>' +
                '<font><sz val="9"/><color rgb="FF5E6C84"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>' +
                '<font><sz val="10"/><color rgb="FF172B4D"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="8"/><color rgb="FF6B778C"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="15"/><color rgb="FF172B4D"/><name val="Calibri"/></font>' +
            '</fonts>' +
            '<fills count="7">' +
                '<fill><patternFill patternType="none"/></fill>' +
                '<fill><patternFill patternType="gray125"/></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FF17324D"/><bgColor indexed="64"/></patternFill></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FF0EA5A8"/><bgColor indexed="64"/></patternFill></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FFF7F9FC"/><bgColor indexed="64"/></patternFill></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FFE3FCEF"/><bgColor indexed="64"/></patternFill></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FFFFEBE6"/><bgColor indexed="64"/></patternFill></fill>' +
            '</fills>' +
            '<borders count="2">' +
                '<border><left/><right/><top/><bottom/><diagonal/></border>' +
                '<border>' +
                    '<left style="thin"><color rgb="FFDDE3EA"/></left>' +
                    '<right style="thin"><color rgb="FFDDE3EA"/></right>' +
                    '<top style="thin"><color rgb="FFDDE3EA"/></top>' +
                    '<bottom style="thin"><color rgb="FFDDE3EA"/></bottom>' +
                    '<diagonal/>' +
                '</border>' +
            '</borders>' +
            '<cellStyleXfs count="1">' +
                '<xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>' +
            '</cellStyleXfs>' +
            '<cellXfs count="11">' +
                '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' +
                '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf>' +
                '<xf numFmtId="0" fontId="2" fillId="4" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf>' +
                '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' +
                '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>' +
                '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' +
                '<xf numFmtId="0" fontId="5" fillId="4" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' +
                '<xf numFmtId="0" fontId="6" fillId="4" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' +
                '<xf numFmtId="0" fontId="5" fillId="4" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>' +
                '<xf numFmtId="0" fontId="4" fillId="5" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' +
                '<xf numFmtId="0" fontId="4" fillId="6" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' +
            '</cellXfs>' +
            '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>' +
        '</styleSheet>';

    var workbookXml =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" ' +
            'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' +
            '<bookViews><workbookView activeTab="0"/></bookViews>' +
            '<sheets><sheet name="Clientes" sheetId="1" r:id="rId1"/></sheets>' +
        '</workbook>';

    var workbookRels =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
            '<Relationship Id="rId1" ' +
                'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" ' +
                'Target="worksheets/sheet1.xml"/>' +
            '<Relationship Id="rId2" ' +
                'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" ' +
                'Target="styles.xml"/>' +
        '</Relationships>';

    var rootRels =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
            '<Relationship Id="rId1" ' +
                'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" ' +
                'Target="xl/workbook.xml"/>' +
        '</Relationships>';

    var contentTypes =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' +
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' +
            '<Default Extension="xml" ContentType="application/xml"/>' +
            '<Override PartName="/xl/workbook.xml" ' +
                'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' +
            '<Override PartName="/xl/worksheets/sheet1.xml" ' +
                'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' +
            '<Override PartName="/xl/styles.xml" ' +
                'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' +
        '</Types>';

    var zip = new JSZip();

    zip.file('[Content_Types].xml', contentTypes);
    zip.folder('_rels').file('.rels', rootRels);
    zip.folder('xl').file('workbook.xml', workbookXml);
    zip.folder('xl').file('styles.xml', window.izzyExcelBordesEstilos(stylesXml));
    zip.folder('xl').folder('_rels').file('workbook.xml.rels', workbookRels);
    zip.folder('xl').folder('worksheets').file('sheet1.xml', window.izzyExcelBordesHoja(sheetXml));

    var opcionesZip = {
        type: 'blob',
        mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        compression: 'DEFLATE'
    };

    if (typeof zip.generateAsync === 'function') {
        return zip.generateAsync(opcionesZip);
    }

    if (typeof zip.generate === 'function') {
        try {
            return Promise.resolve(zip.generate(opcionesZip));
        } catch (errorGenerate) {
            console.error('Error al generar XLSX de Clientes con JSZip legado:', errorGenerate);
            return Promise.reject(errorGenerate);
        }
    }

    return Promise.reject(
        new Error('La versión de JSZip cargada no soporta generateAsync() ni generate().')
    );
}

function clientesUIExportarExcel() {
    var rows = clientesUIState.filtered;

    if (!rows.length) {
        showNotify('warning', 'Sin información', 'No hay clientes para exportar.');
        return;
    }

    var promesaXlsx = clientesGenerarXlsx(rows);

    if (!promesaXlsx) {
        showNotify(
            'error',
            'Excel no disponible',
            'JSZip no está disponible en esta pantalla.'
        );
        return;
    }

    promesaXlsx
        .then(function(blob) {
            var url = URL.createObjectURL(blob);
            var anchor = document.createElement('a');

            anchor.href = url;
            anchor.download = 'Reporte_Clientes.xlsx';
            document.body.appendChild(anchor);
            anchor.click();
            document.body.removeChild(anchor);

            setTimeout(function() {
                URL.revokeObjectURL(url);
            }, 1000);
        })
        .catch(function(error) {
            console.error('Error al generar XLSX de Clientes:', error);
            showNotify(
                'error',
                'Error al generar Excel',
                'No se pudo generar el archivo Excel.'
            );
        });
}

function clientesUIObtenerLogoPdf(callback) {
    /*
     * Si main.php ya cargó el logo global "imagen", reutilizarlo.
     */
    if (typeof imagen === 'string' && imagen.indexOf('data:image/') === 0) {
        callback(imagen);
        return;
    }

    /*
     * Si todavía no terminó la carga global del logo, obtenerlo aquí
     * de forma asíncrona. No se bloquea la UI.
     */
    $.ajax({
        type: 'GET',
        url: '<?php echo SERVERURL;?>core/get_image.php',
        dataType: 'text',
        timeout: 15000
    }).done(function(imageUrl) {
        imageUrl = $.trim(imageUrl || '');

        if (!imageUrl) {
            showNotify('error', 'Logo no disponible', 'No se pudo obtener el logo para el reporte PDF.');
            return;
        }

        var img = new Image();
        img.crossOrigin = 'Anonymous';

        img.onload = function() {
            try {
                var canvas = document.createElement('canvas');
                var ctx = canvas.getContext('2d');

                canvas.width = img.naturalWidth || img.width;
                canvas.height = img.naturalHeight || img.height;
                ctx.drawImage(img, 0, 0);

                var dataUrl = canvas.toDataURL('image/png');

                if (!dataUrl || dataUrl.indexOf('data:image/') !== 0) {
                    throw new Error('El logo no pudo convertirse a Data URL.');
                }

                imagen = dataUrl;
                callback(dataUrl);
            } catch (error) {
                console.error('Error preparando logo PDF Clientes:', error);
                showNotify('error', 'Logo no disponible', 'No se pudo preparar el logo para el reporte PDF.');
            }
        };

        img.onerror = function() {
            showNotify('error', 'Logo no disponible', 'No se pudo cargar el logo para el reporte PDF.');
        };

        img.src = imageUrl;
    }).fail(function(xhr) {
        console.error('Error obteniendo logo PDF Clientes:', xhr.responseText);
        showNotify('error', 'Logo no disponible', 'No se pudo obtener el logo para el reporte PDF.');
    });
}

function clientesUIExportarPDF() {
    var rows = clientesUIState.filtered;

    if (!rows.length) {
        showNotify('warning', 'Sin información', 'No hay clientes para mostrar en PDF.');
        return;
    }

    if (typeof pdfMake === 'undefined' || typeof abrirModalPdfPublico !== 'function') {
        showNotify(
            'error',
            'PDF no disponible',
            'No se encontraron los componentes necesarios para previsualizar el PDF.'
        );
        return;
    }

    /*
     * El PDF oficial de IZZY SIEMPRE debe llevar logo.
     * La construcción del documento empieza únicamente cuando
     * el logo ya está disponible como Data URL.
     */
    clientesUIObtenerLogoPdf(function(logoDataUrl) {
        var activos = rows.filter(function(r) {
            return Number(r.estado) === 1;
        }).length;

        var conSistema = rows.filter(function(r) {
            return String(r.sistema || '').trim() !== '';
        }).length;

        var content = [
            {
                table: {
                    widths: [100, '*', 160],
                    body: [[
                        {
                            table: {
                                widths: ['*'],
                                body: [[{
                                    image: logoDataUrl,
                                    fit: [62, 36],
                                    alignment: 'center',
                                    margin: [7, 5, 7, 5],
                                    fillColor: '#FFFFFF'
                                }]]
                            },
                            layout: {
                                hLineColor: function() { return '#DDE3EA'; },
                                vLineColor: function() { return '#DDE3EA'; },
                                hLineWidth: function() { return .5; },
                                vLineWidth: function() { return .5; },
                                paddingLeft: function() { return 0; },
                                paddingRight: function() { return 0; },
                                paddingTop: function() { return 0; },
                                paddingBottom: function() { return 0; }
                            },
                            fillColor: '#17324D',
                            margin: [8, 7, 8, 7]
                        },
                        {
                            stack: [
                                {
                                    text: 'REPORTE DE CLIENTES',
                                    bold: true,
                                    fontSize: 16,
                                    color: '#FFFFFF'
                                },
                                {
                                    text: 'Directorio y estado general de clientes',
                                    fontSize: 7.5,
                                    color: '#D8E5F0',
                                    margin: [0, 2, 0, 0]
                                }
                            ],
                            fillColor: '#17324D',
                            margin: [0, 10, 0, 10]
                        },
                        {
                            stack: [
                                {
                                    text: 'REPORTE EJECUTIVO',
                                    bold: true,
                                    fontSize: 6.5,
                                    color: '#72E2E5',
                                    alignment: 'right'
                                },
                                {
                                    text: new Date().toLocaleDateString('es-HN'),
                                    bold: true,
                                    fontSize: 9,
                                    color: '#FFFFFF',
                                    alignment: 'right'
                                },
                                {
                                    text: rows.length + ' registro(s) filtrado(s)',
                                    fontSize: 6.5,
                                    color: '#D8E5F0',
                                    alignment: 'right'
                                }
                            ],
                            fillColor: '#17324D',
                            margin: [0, 10, 12, 10]
                        }
                    ]]
                },
                layout: 'noBorders',
                margin: [0, 0, 0, 10]
            },
            {
                table: {
                    widths: ['*'],
                    body: [[{
                        text:
                            'Filtros aplicados: Estado ' +
                            ($('#estado_clientes option:selected').text() || 'Todos') +
                            ' | Búsqueda: ' +
                            ($.trim($('#clientes_buscar').val()) || 'Sin búsqueda'),
                        fontSize: 7,
                        color: '#52627A',
                        fillColor: '#F7F9FC',
                        margin: [8, 7, 8, 7]
                    }]]
                },
                layout: {
                    hLineColor: function() { return '#DDE3EA'; },
                    vLineColor: function() { return '#DDE3EA'; },
                    hLineWidth: function() { return .6; },
                    vLineWidth: function() { return .6; }
                },
                margin: [0, 0, 0, 10]
            },
            {
                table: {
                    widths: ['*', '*', '*'],
                    body: [[
                        {
                            stack: [
                                {text: 'REGISTROS', fontSize: 6.3, bold: true, color: '#6B778C'},
                                {text: String(rows.length), fontSize: 13, bold: true, color: '#172B4D'}
                            ],
                            fillColor: '#F7F9FC',
                            margin: [8, 7, 8, 7]
                        },
                        {
                            stack: [
                                {text: 'ACTIVOS', fontSize: 6.3, bold: true, color: '#6B778C'},
                                {text: String(activos), fontSize: 13, bold: true, color: '#14804A'}
                            ],
                            fillColor: '#F7F9FC',
                            margin: [8, 7, 8, 7]
                        },
                        {
                            stack: [
                                {text: 'CON SISTEMA', fontSize: 6.3, bold: true, color: '#6B778C'},
                                {text: String(conSistema), fontSize: 13, bold: true, color: '#2F9DDD'}
                            ],
                            fillColor: '#F7F9FC',
                            margin: [8, 7, 8, 7]
                        }
                    ]]
                },
                layout: {
                    hLineColor: function() { return '#DDE3EA'; },
                    vLineColor: function() { return '#DDE3EA'; },
                    hLineWidth: function() { return .6; },
                    vLineWidth: function() { return .6; }
                },
                margin: [0, 0, 0, 12]
            }
        ];

        if (clientesUIState.view === 'miniatura') {
            content.push({
                text: 'VISTA MINIATURA',
                bold: true,
                fontSize: 7,
                color: '#17324D',
                margin: [0, 0, 0, 7]
            });

            for (var i = 0; i < rows.length; i += 2) {
                var makeCard = function(r) {
                    return {
                        table: {
                            widths: ['*'],
                            body: [[{
                                stack: [
                                    {
                                        text: r.cliente || 'Sin nombre',
                                        bold: true,
                                        fontSize: 10,
                                        color: '#172B4D'
                                    },
                                    {
                                        text: 'RTN: ' + (r.rtn || 'No registrado'),
                                        fontSize: 7,
                                        color: '#6B778C',
                                        margin: [0, 2, 0, 5]
                                    },
                                    {
                                        text: 'Teléfono: ' + (r.telefono || 'No registrado'),
                                        fontSize: 7,
                                        color: '#253858'
                                    },
                                    {
                                        text: 'Correo: ' + (r.correo || 'No registrado'),
                                        fontSize: 7,
                                        color: '#253858',
                                        margin: [0, 2, 0, 0]
                                    },
                                    {
                                        text:
                                            'Ubicación: ' +
                                            (r.departamento || '') +
                                            ' / ' +
                                            (r.municipio || ''),
                                        fontSize: 7,
                                        color: '#253858',
                                        margin: [0, 2, 0, 0]
                                    },
                                    {
                                        text: Number(r.estado) === 1 ? 'Activo' : 'Inactivo',
                                        fontSize: 7,
                                        bold: true,
                                        color: Number(r.estado) === 1 ? '#14804A' : '#C9372C',
                                        margin: [0, 4, 0, 0]
                                    }
                                ],
                                margin: [9, 8, 9, 8]
                            }]]
                        },
                        layout: {
                            hLineColor: function() { return '#DDE3EA'; },
                            vLineColor: function() { return '#DDE3EA'; },
                            hLineWidth: function() { return .6; },
                            vLineWidth: function() { return .6; }
                        }
                    };
                };

                content.push({
                    columns: [
                        {width: '*', stack: [makeCard(rows[i])]},
                        {width: 10, text: ''},
                        rows[i + 1]
                            ? {width: '*', stack: [makeCard(rows[i + 1])]}
                            : {width: '*', text: ''}
                    ],
                    margin: [0, 0, 0, 8]
                });
            }
        } else {
            content.push({
                text: 'VISTA DETALLE',
                bold: true,
                fontSize: 7,
                color: '#17324D',
                margin: [0, 0, 0, 7]
            });

            var body = [[
                {text: 'CLIENTE', style: 'th', fillColor: '#17324D'},
                {text: 'RTN', style: 'th', fillColor: '#17324D'},
                {text: 'TELÉFONO', style: 'th', fillColor: '#17324D'},
                {text: 'CORREO', style: 'th', fillColor: '#17324D'},
                {text: 'DEPARTAMENTO', style: 'th', fillColor: '#17324D'},
                {text: 'MUNICIPIO', style: 'th', fillColor: '#17324D'},
                {text: 'ESTADO', style: 'th', fillColor: '#17324D'}
            ]];

            rows.forEach(function(r, index) {
                var fill = index % 2 === 0 ? '#FFFFFF' : '#F7F9FC';

                body.push([
                    {text: r.cliente || '', style: 'td', fillColor: fill},
                    {text: r.rtn || 'No registrado', style: 'td', fillColor: fill},
                    {text: r.telefono || 'No registrado', style: 'td', fillColor: fill},
                    {text: r.correo || 'No registrado', style: 'td', fillColor: fill},
                    {text: r.departamento || '', style: 'td', fillColor: fill},
                    {text: r.municipio || '', style: 'td', fillColor: fill},
                    {
                        text: Number(r.estado) === 1 ? 'Activo' : 'Inactivo',
                        style: 'tdCenter',
                        bold: true,
                        color: Number(r.estado) === 1 ? '#14804A' : '#C9372C',
                        fillColor: fill
                    }
                ]);
            });

            content.push({
                table: {
                    headerRows: 1,
                    widths: [120, 80, 75, '*', 90, 90, 55],
                    body: body
                },
                layout: {
                    hLineColor: function() { return '#DDE3EA'; },
                    vLineColor: function() { return '#DDE3EA'; },
                    hLineWidth: function() { return .55; },
                    vLineWidth: function() { return .55; },
                    paddingLeft: function() { return 5; },
                    paddingRight: function() { return 5; },
                    paddingTop: function() { return 6; },
                    paddingBottom: function() { return 6; }
                }
            });
        }

        var doc = {
            pageSize: 'LETTER',
            pageOrientation: 'landscape',
            pageMargins: [28, 28, 28, 34],
            header: function() {
                return {
                    margin: [28, 12, 28, 0],
                    canvas: [{
                        type: 'line',
                        x1: 0,
                        y1: 0,
                        x2: 736,
                        y2: 0,
                        lineWidth: 2,
                        lineColor: '#0EA5A8'
                    }]
                };
            },
            footer: function(currentPage, pageCount) {
                return {
                    margin: [28, 8, 28, 0],
                    columns: [
                        {
                            text: 'IZZY • Clientes',
                            fontSize: 7,
                            color: '#7A869A'
                        },
                        {
                            text: 'Página ' + currentPage + ' de ' + pageCount,
                            fontSize: 7,
                            color: '#7A869A',
                            alignment: 'right'
                        }
                    ]
                };
            },
            content: content,
            styles: {
                th: {
                    fontSize: 6.2,
                    bold: true,
                    color: '#FFFFFF',
                    alignment: 'center'
                },
                td: {
                    fontSize: 6.3,
                    color: '#253858'
                },
                tdCenter: {
                    fontSize: 6.3,
                    color: '#253858',
                    alignment: 'center'
                }
            }
        };

        pdfMake.createPdf(doc).getDataUrl(function(url) {
            abrirModalPdfPublico(
                url,
                'Reporte de Clientes',
                'Reporte_Clientes.pdf'
            );
        });
    });
}

function clientesUIEventos() {
    clientesUIConfigurarPanel('#btn_toggle_clientes_filtros','#clientes_filtros_body',CLIENTES_STORAGE_FILTROS,true);
    clientesUIConfigurarPanel('#btn_toggle_clientes_kpis','#clientes_kpis_body',CLIENTES_STORAGE_KPIS,true);

    $('#form_main_clientes').off('submit.clientesUI').on('submit.clientesUI',function(e){e.preventDefault();clientesUIState.page=1;clientesUICargar(false);});
    $('#form_main_clientes').off('reset.clientesUI').on('reset.clientesUI',function(){setTimeout(function(){$('#form_main_clientes select').val('').trigger('change.select2');clientesUIState.search='';$('#clientes_buscar').val('');clientesUIState.page=1;clientesUICargar(false);},30);});
    $('#clientes_buscar').off('input.clientesUI').on('input.clientesUI',clientesUIDebounce(function(){clientesUIState.search=$(this).val()||'';clientesUIState.page=1;clientesUIAplicarFiltros();},180));
    $('#clientes_buscar_limpiar').off('click.clientesUI').on('click.clientesUI',function(){
        $('#clientes_buscar').val('').focus();
        clientesUIState.search='';
        clientesUIState.page=1;
        clientesUIAplicarFiltros();
    });
    $('#clientes_page_size').off('change.clientesUI').on('change.clientesUI',function(){var v=parseInt($(this).val(),10);clientesUIState.pageSize=isNaN(v)?(clientesUIState.view==='miniatura'?6:10):v;if(clientesUIState.view==='miniatura')clientesUIState.pageSizeMiniatura=v;else clientesUIState.pageSizeDetalle=v;clientesUIState.page=1;clientesUIRender();});
    $('.clientes-view-btn').off('click.clientesUI').on('click.clientesUI',function(){clientesUICambiarVista($(this).data('view'));});
    $('#clientes_paginacion').off('click.clientesUI','button[data-page]').on('click.clientesUI','button[data-page]',function(){if($(this).prop('disabled'))return;clientesUIState.page=parseInt($(this).data('page'),10)||1;clientesUIRender();});
    $('#btn_actualizar_clientes').off('click.clientesUI').on('click.clientesUI',function(){clientesUICargar(true);});
    $('#btn_nuevo_cliente').off('click.clientesUI').on('click.clientesUI',modal_clientes);
    $('#btn_exportar_clientes_excel').off('click.clientesUI').on('click.clientesUI',clientesUIExportarExcel);
    $('#btn_exportar_clientes_pdf').off('click.clientesUI').on('click.clientesUI',clientesUIExportarPDF);

    $('#clientes_listado').off('click.clientesUI')
      .on('click.clientesUI','.clientes-generar-action',function(){clientesUIGenerar(clientesUIObtenerRow(this));})
      .on('click.clientesUI','.clientes-editar-action',function(){clientesUIEditar(clientesUIObtenerRow(this));})
      .on('click.clientesUI','.clientes-eliminar-action',function(){clientesUIEliminar(clientesUIObtenerRow(this));})
      .on('click.clientesUI','.clientes-ver-historial',function(){var r=clientesUIObtenerRow(this);if(r){$('#modal_historial_puntos').modal('show');cargarHistorialPuntos(r.clientes_id||r.id);}});

    $(document).off('click.clientesDropdown','#clientes_listado .clientes-acciones-toggle')
      .on('click.clientesDropdown','#clientes_listado .clientes-acciones-toggle',function(e){
        e.preventDefault();e.stopPropagation();e.stopImmediatePropagation();var $b=$(this);
        if(typeof $.fn.dropdown!=='function'){showNotify('error','Acciones no disponibles','No se encontró el componente Dropdown de Bootstrap.');return;}
        $('#clientes_listado .clientes-acciones-toggle').not($b).each(function(){try{$(this).dropdown('hide');}catch(er){}});
        try{$b.dropdown({boundary:'viewport',flip:true,offset:'0,6'});$b.dropdown('toggle');}catch(er){console.error('Dropdown Clientes:',er);}
      });

    $(window).off('resize.clientesResponsive orientationchange.clientesResponsive').on('resize.clientesResponsive orientationchange.clientesResponsive',clientesUIDebounce(clientesUIAplicarResponsive,120));
}

/* =========================================================
   CLIENTES | HISTORIAL DE PUNTOS + SISTEMAS REGISTRADOS
   100% DIVs / SIN DATATABLE
   ========================================================= */
var listar_clientes = function() {
    clientesUICargar(false);
};

var CLIENTES_HISTORIAL_STORAGE_VISTA = 'izzy.clientes.historial_puntos.tipo_vista';

var clientesHistorialState = {
    clienteId: null,
    rows: [],
    filtered: [],
    page: 1,
    pageSize: 5,
    view: 'detalle',
    preferredView: 'detalle',
    search: '',
    loading: false
};

function clientesHistorialEsMovil() {
    return window.matchMedia ? window.matchMedia('(max-width: 767.98px)').matches : $(window).width() <= 767;
}

function clientesHistorialInicializarVista() {
    var saved = 'detalle';

    try {
        saved = localStorage.getItem(CLIENTES_HISTORIAL_STORAGE_VISTA) || 'detalle';
    } catch (e) {}

    clientesHistorialState.preferredView = saved === 'miniatura' ? 'miniatura' : 'detalle';
    clientesHistorialState.view = clientesHistorialEsMovil()
        ? 'miniatura'
        : clientesHistorialState.preferredView;

    clientesHistorialSincronizarVista();
}

function clientesHistorialSincronizarVista() {
    var movil = clientesHistorialEsMovil();

    $('.clientes-puntos-view-btn[data-view="detalle"]')
        .toggleClass('d-none', movil)
        .prop('disabled', movil)
        .attr('aria-hidden', movil ? 'true' : 'false');

    $('.clientes-puntos-view-btn')
        .removeClass('active')
        .attr('aria-pressed','false');

    $('.clientes-puntos-view-btn[data-view="' + clientesHistorialState.view + '"]')
        .addClass('active')
        .attr('aria-pressed','true');
}

function clientesHistorialAplicarResponsive() {
    var target = clientesHistorialEsMovil()
        ? 'miniatura'
        : clientesHistorialState.preferredView;
    var cambio = clientesHistorialState.view !== target;

    clientesHistorialState.view = target;
    clientesHistorialSincronizarVista();

    if (cambio) {
        clientesHistorialState.page = 1;
        clientesHistorialRender();
    }
}

function clientesHistorialTipoClase(tipo) {
    var t = String(tipo || '').toLowerCase();
    if (t.indexOf('acumul') !== -1 || t.indexOf('sum') !== -1 || t.indexOf('credito') !== -1 || t.indexOf('crédito') !== -1) return 'is-positive';
    if (t.indexOf('canje') !== -1 || t.indexOf('rest') !== -1 || t.indexOf('debito') !== -1 || t.indexOf('débito') !== -1) return 'is-negative';
    return 'is-neutral';
}

function clientesHistorialPuntosTexto(item) {
    var puntos = parseFloat(item && item.puntos) || 0;
    var clase = clientesHistorialTipoClase(item && item.tipo);
    var signo = clase === 'is-positive' ? '+' : (clase === 'is-negative' ? '-' : '');
    return signo + Math.abs(puntos).toFixed(2);
}

function clientesHistorialAplicarFiltro() {
    var q = $.trim(clientesHistorialState.search || '').toLowerCase();
    clientesHistorialState.filtered = !q ? clientesHistorialState.rows.slice() : clientesHistorialState.rows.filter(function(item) {
        return [item.fecha, item.tipo, item.puntos, item.descripcion].join(' ').toLowerCase().indexOf(q) !== -1;
    });
    clientesHistorialState.page = 1;
    clientesHistorialRender();
}

function clientesHistorialHeader() {
    return '<div class="clientes-puntos-detail-header">' +
        '<div>Fecha</div><div>Tipo</div><div>Puntos</div><div>Descripción</div>' +
    '</div>';
}

function clientesHistorialDetalle(item) {
    var clase = clientesHistorialTipoClase(item.tipo);
    return '<article class="clientes-puntos-detail-row">' +
        '<div class="clientes-puntos-cell"><i class="far fa-calendar-alt mr-2 text-primary"></i>' + clientesUIEscape(item.fecha || '--') + '</div>' +
        '<div class="clientes-puntos-cell"><span class="clientes-puntos-tipo ' + clase + '">' + clientesUIEscape(item.tipo || 'Sin tipo') + '</span></div>' +
        '<div class="clientes-puntos-cell"><span class="clientes-puntos-cantidad ' + clase + '">' + clientesUIEscape(clientesHistorialPuntosTexto(item)) + '</span></div>' +
        '<div class="clientes-puntos-cell">' + clientesUIEscape(item.descripcion || 'Sin descripción') + '</div>' +
    '</article>';
}

function clientesHistorialMiniatura(item) {
    var clase = clientesHistorialTipoClase(item.tipo);
    return '<article class="clientes-puntos-mini-card">' +
        '<div class="clientes-puntos-mini-head">' +
            '<strong><i class="far fa-calendar-alt mr-1"></i>' + clientesUIEscape(item.fecha || '--') + '</strong>' +
            '<span class="clientes-puntos-cantidad ' + clase + '">' + clientesUIEscape(clientesHistorialPuntosTexto(item)) + '</span>' +
        '</div>' +
        '<div class="clientes-puntos-mini-body">' +
            '<span>Tipo</span><p><span class="clientes-puntos-tipo ' + clase + '">' + clientesUIEscape(item.tipo || 'Sin tipo') + '</span></p>' +
            '<span class="mt-3">Descripción</span><p>' + clientesUIEscape(item.descripcion || 'Sin descripción') + '</p>' +
        '</div>' +
    '</article>';
}

function clientesHistorialRenderPaginacion(totalPages) {
    var c = clientesHistorialState.page;
    var html = '';
    function b(texto, icono, pagina, disabled) {
        return '<button type="button" class="clientes-puntos-page-btn" data-page="' + pagina + '" ' + (disabled ? 'disabled' : '') + '>' +
            '<i class="fas ' + icono + ' mr-1"></i><span>' + texto + '</span></button>';
    }
    html += b('Inicio','fa-angle-double-left',1,c<=1);
    html += b('Anterior','fa-angle-left',Math.max(1,c-1),c<=1);
    var from=Math.max(1,c-2),to=Math.min(totalPages,from+4); if(to-from<4)from=Math.max(1,to-4);
    for(var i=from;i<=to;i++) html += '<button type="button" class="clientes-puntos-page-btn ' + (i===c?'active':'') + '" data-page="' + i + '">' + i + '</button>';
    html += b('Siguiente','fa-angle-right',Math.min(totalPages,c+1),c>=totalPages);
    html += b('Final','fa-angle-double-right',totalPages,c>=totalPages);
    $('#historial_puntos_paginacion').html(html);
}

function clientesHistorialRender() {
    var $list = $('#historial_puntos_listado');
    if (!$list.length) return;

    // La vista se mantiene sincronizada con el tamaño de pantalla y
    // conserva por separado la preferencia elegida en escritorio.
    clientesHistorialSincronizarVista();
    var view = clientesHistorialState.view;
    $list.removeClass('vista-detalle vista-miniatura').addClass('vista-' + view);

    if (clientesHistorialState.loading) {
        $list.html('<div class="clientes-puntos-loading"><i class="fas fa-spinner fa-spin"></i><span>Cargando historial...</span></div>');
        $('#historial_puntos_info').text('Mostrando 0 registros');
        $('#historial_puntos_paginacion').empty();
        return;
    }
    var rows = clientesHistorialState.filtered || [];
    if (!rows.length) {
        $list.html('<div class="clientes-puntos-empty"><i class="fas fa-history"></i><span>No hay registros de puntos</span></div>');
        $('#historial_puntos_info').text('Mostrando 0 registros');
        $('#historial_puntos_paginacion').empty();
        return;
    }
    var pages = Math.max(1, Math.ceil(rows.length / clientesHistorialState.pageSize));
    if (clientesHistorialState.page > pages) clientesHistorialState.page = pages;
    var start = (clientesHistorialState.page - 1) * clientesHistorialState.pageSize;
    var end = Math.min(start + clientesHistorialState.pageSize, rows.length);
    var pageRows = rows.slice(start, end);
    var html = view === 'detalle' ? clientesHistorialHeader() : '';
    pageRows.forEach(function(item){ html += view === 'detalle' ? clientesHistorialDetalle(item) : clientesHistorialMiniatura(item); });
    $list.html(html);
    $('#historial_puntos_info').text('Mostrando ' + (start+1) + ' a ' + end + ' de ' + rows.length + ' registros');
    clientesHistorialRenderPaginacion(pages);
}

function cargarHistorialPuntos(cliente_id) {
    clientesHistorialState.clienteId = cliente_id;
    clientesHistorialState.loading = true;
    clientesHistorialState.rows = [];
    clientesHistorialState.filtered = [];
    clientesHistorialState.page = 1;
    clientesHistorialState.search = '';
    $('#historial_puntos_buscar').val('');
    clientesHistorialRender();

    $.ajax({
        url: '<?php echo SERVERURL;?>core/programaPuntos/llenarDataTableHistoricoPuntos.php',
        method: 'POST',
        data: { cliente_id: cliente_id, programa_puntos_id: 1 },
        dataType: 'json',
        timeout: 30000
    }).done(function(response) {
        if (response && response.success) {
            $('#nombre_cliente_puntos').text(response.nombre_cliente || 'Cliente no identificado');
            $('#total_puntos_historial').text((parseFloat(response.total_puntos || 0) || 0).toFixed(2));
            clientesHistorialState.rows = Array.isArray(response.historial) ? response.historial : [];
            clientesHistorialState.filtered = clientesHistorialState.rows.slice();
        } else {
            $('#nombre_cliente_puntos').text('Cliente no identificado');
            $('#total_puntos_historial').text('0.00');
            clientesHistorialState.rows = [];
            clientesHistorialState.filtered = [];
            showNotify('error','Error',response && response.message ? response.message : 'No se pudo cargar el historial de puntos.');
        }
    }).fail(function(xhr,status) {
        if (status !== 'abort') {
            $('#total_puntos_historial').text('0.00');
            clientesHistorialState.rows = [];
            clientesHistorialState.filtered = [];
            showNotify('error','Error','No se pudo conectar con el servidor para cargar el historial de puntos.');
        }
    }).always(function() {
        clientesHistorialState.loading = false;
        clientesHistorialRender();
    });
}

function clientesHistorialEventos() {
    $('#btn_actualizar_historial_puntos').off('click.clientesHistorial').on('click.clientesHistorial',function(){
        if (clientesHistorialState.clienteId) cargarHistorialPuntos(clientesHistorialState.clienteId);
    });
    $('#historial_puntos_buscar').off('input.clientesHistorial').on('input.clientesHistorial',clientesUIDebounce(function(){
        clientesHistorialState.search=$(this).val()||''; clientesHistorialAplicarFiltro();
    },160));
    $('#historial_puntos_limpiar').off('click.clientesHistorial').on('click.clientesHistorial',function(){
        $('#historial_puntos_buscar').val('').focus(); clientesHistorialState.search=''; clientesHistorialAplicarFiltro();
    });
    $('#historial_puntos_page_size').off('change.clientesHistorial').on('change.clientesHistorial',function(){
        clientesHistorialState.pageSize=parseInt($(this).val(),10)||5; clientesHistorialState.page=1; clientesHistorialRender();
    });
    $('.clientes-puntos-view-btn').off('click.clientesHistorial').on('click.clientesHistorial',function(){
        var v=$(this).data('view')==='miniatura'?'miniatura':'detalle';

        if(clientesHistorialEsMovil()){
            clientesHistorialState.view='miniatura';
        }else{
            clientesHistorialState.view=v;
            clientesHistorialState.preferredView=v;
            try {
                localStorage.setItem(CLIENTES_HISTORIAL_STORAGE_VISTA, clientesHistorialState.preferredView);
            } catch(e) {}
        }

        clientesHistorialState.page=1;
        clientesHistorialRender();
    });
    $('#historial_puntos_paginacion').off('click.clientesHistorial','button[data-page]').on('click.clientesHistorial','button[data-page]',function(){
        if($(this).prop('disabled'))return; clientesHistorialState.page=parseInt($(this).data('page'),10)||1; clientesHistorialRender();
    });
    $(window)
        .off('resize.clientesHistorial orientationchange.clientesHistorial')
        .on(
            'resize.clientesHistorial orientationchange.clientesHistorial',
            clientesUIDebounce(clientesHistorialAplicarResponsive,120)
        );
}

const cuentaVistaKey = 'izzy.cuentas.' + <?= json_encode(hash('sha256', ($_SESSION['db_cliente'] ?? '').'|'.($_SESSION['empresa_id_sd'] ?? '').'|'.($_SESSION['colaborador_id_sd'] ?? ''))) ?>;
var clientesSistemasState = {rows: [], filtered: [], search: '', loading: false, view: 'detalle'};
try {
    if (localStorage.getItem(cuentaVistaKey) === 'miniatura') clientesSistemasState.view = 'miniatura';
} catch (_) { /* El listado funciona sin almacenamiento local. */ }

$(document).on('click', '[data-account-view]', function () {
    clientesSistemasState.view = this.dataset.accountView;
    try { localStorage.setItem(cuentaVistaKey, clientesSistemasState.view); } catch (_) {}
    clientesSistemasRender();
});

function clientesSistemasRender() {
    const {filtered: rows, view, loading, search} = clientesSistemasState;
    const list = $('#clientes_sistemas_listado');
    $('[data-account-view]').each(function () { this.setAttribute('aria-pressed', this.dataset.accountView === view); });
    $('#clientes_sistemas_info').text(loading ? '' : rows.length + (rows.length === 1 ? ' cuenta' : ' cuentas'));
    if (loading || !rows.length) {
        list.text(loading ? 'Cargando cuentas…' : search ? 'Sin coincidencias para esta búsqueda.' : 'Este cliente aún no tiene cuentas asociadas.');
        return;
    }
    list.attr('class', 'account-directory-items view-' + view);
    list.html(rows.map(row => {
        const value = key => clientesUIEscape(String(row[key] ?? '')) || 'Sin registrar';
        return '<article class="izzy-client-account"><header><i class="fas fa-cloud" aria-hidden="true"></i><div><strong>' +
            value('sistema') + '</strong><small>' + value('nombre') + '</small></div></header><dl><dt>Plan</dt><dd>' +
            value('plan') + '</dd><dt>Validar facturación</dt><dd>' + value('validar') + '</dd></dl>' +
            '<details><summary><i class="far fa-eye" aria-hidden="true"></i> Ver detalles</summary><small>Base de datos</small><div>' +
            value('db') + '</div></details></article>';
    }).join(''));
}

function clientesSistemasFiltrar(){
    $('#limpiar_sistemas_cliente').prop('hidden', !$('#buscar_sistemas_cliente').val());
    var q=$.trim(clientesSistemasState.search||'').toLowerCase();
    clientesSistemasState.filtered=!q?clientesSistemasState.rows.slice():clientesSistemasState.rows.filter(function(r){return [r.nombre,r.db,r.sistema,r.plan,r.validar].join(' ').toLowerCase().indexOf(q)!==-1;});
    clientesSistemasRender();
}

var listar_generar_clientes = function() {
    var clientes_id = $('#formGenerarSistema #clientes_id').val();
    clientesSistemasState.loading=true; clientesSistemasRender();
    $.ajax({
        method:'POST',
        url:'<?php echo SERVERURL;?>core/llenarDataTableGenerarSistema.php',
        data:{clientes_id:clientes_id},
        dataType:'json',
        timeout:30000
    }).done(function(response){
        clientesSistemasState.rows=response&&Array.isArray(response.data)?response.data:[];
        clientesSistemasState.search=$('#buscar_sistemas_cliente').val()||'';
        clientesSistemasState.filtered=clientesSistemasState.rows.slice();
        clientesSistemasFiltrar();
    }).fail(function(xhr,status){
        if(status!=='abort')showNotify('error','Error','No se pudieron cargar los sistemas registrados del cliente.');
        clientesSistemasState.rows=[];clientesSistemasState.filtered=[];
    }).always(function(){clientesSistemasState.loading=false;clientesSistemasFiltrar();});
};

$(document)
.off('hidden.bs.modal.refrescarGenerarClientes', '#modal_registrar_clientes')
.on('hidden.bs.modal.refrescarGenerarClientes', '#modal_registrar_clientes', function(){
    if($('#modal_generar_sistema').hasClass('show')) listar_generar_clientes();
});

$(document)
.off('click.clientesSistemas','#btn_actualizar_sistemas_cliente')
.on('click.clientesSistemas','#btn_actualizar_sistemas_cliente',listar_generar_clientes)
.off('input.clientesSistemas','#buscar_sistemas_cliente')
.on('input.clientesSistemas','#buscar_sistemas_cliente',function() { $('#limpiar_sistemas_cliente').prop('hidden', !this.value); })
.on('input.clientesSistemas','#buscar_sistemas_cliente',clientesUIDebounce(function(){clientesSistemasState.search=$(this).val()||'';clientesSistemasFiltrar();},160))
.off('click.clientesSistemas','#limpiar_sistemas_cliente')
.on('click.clientesSistemas','#limpiar_sistemas_cliente',function(){$('#buscar_sistemas_cliente').val('').focus();clientesSistemasState.search='';clientesSistemasFiltrar();});

$(function(){
    clientesHistorialInicializarVista();
    clientesHistorialEventos();
});


// Validar input texto
$('#formGenerarSistema #empresa, #formGenerarSistema #clientes_correo').on('input', function () {
    if ($(this).val().trim() !== '') {
        $(this).removeClass('is-invalid');
    }
});

function izzyConfigurarAltaPos() {
    const plan = document.querySelector('#formGenerarSistema #plan');
    if (!plan) return;
    const opcion = plan.selectedOptions[0];
    const pos = opcion?.dataset.producto === 'pos';
    const modalidad = $('#alta-pos-modalidad');
    $('#alta-pos-configuracion').prop('hidden', !pos);
    modalidad.prop({disabled:!pos, required:pos});
    modalidad.find('[value="restaurante_mesas"]').prop('disabled', opcion?.dataset.mesas !== '1');
    if (!pos || modalidad.find('option:selected').prop('disabled')) modalidad.val('');
    modalidad.trigger('change.select2');
}

$('#formGenerarSistema #plan').on('change.altaPos', izzyConfigurarAltaPos);

// Validar selects (con select2 o normales)
$('#formGenerarSistema #sistema, #formGenerarSistema #plan').on('change', function () {
    if ($(this).val()) {
        $(this).removeClass('is-invalid');
    }
});

$("#reg_generarSitema").click(function(e) {
    e.preventDefault();

    var clientes_id = $("#formGenerarSistema #clientes_id").val();
    var validar = $("#formGenerarSistema input[name=validar]:checked").val();
    var sistema_id = $("#formGenerarSistema #sistema").val();
    var planes_id = $("#formGenerarSistema #plan").val();

    var cliente = $("#formGenerarSistema #cliente").val();
    var rtn = $("#formGenerarSistema #rtn").val();
    var empresa = $("#formGenerarSistema #empresa").val().trim() || cliente.trim();
    var correo = $("#formGenerarSistema #clientes_correo").val();
    var telefono = $("#formGenerarSistema #clientes_telefono").val();
    var eslogan = $("#formGenerarSistema #eslogan").val();
    var otra_informacion = $("#formGenerarSistema #otra_informacion").val();
    var celular = $("#formGenerarSistema #whatsApp").val();
    var ubicacion = $("#formGenerarSistema #clientes_ubicacion").val();
    var pass = "";

    // Resetear clases de error
    $('.form-control, select').removeClass('is-invalid');

    if (!empresa) {
        $('#formGenerarSistema #empresa').addClass('is-invalid').focus();
        showNotify('error', 'Error', 'La empresa es obligatoria, por favor ingrese el nombre de la empresa');
        return;
    }

    if (!sistema_id) {
        $('#formGenerarSistema #sistema').addClass('is-invalid').focus();
        showNotify('error', 'Error', 'El sistema es obligatorio, por favor seleccione un sistema');
        return;
    }

    if (!planes_id) {
        $('#formGenerarSistema #plan').addClass('is-invalid').focus();
        showNotify('error', 'Error', 'El plan es obligatorio, por favor seleccione un plan');
        return;
    }

    const modalidad = $('#alta-pos-modalidad');
    if (!modalidad.prop('disabled') && !modalidad.val()) {
        showNotify('warning','IZZY POS','Selecciona una modalidad de operación.');
        return;
    }

    if (!correo) {
        $('#formGenerarSistema #clientes_correo').addClass('is-invalid').focus();
        showNotify('error', 'Error', 'El correo es obligatorio');
        return;
    }

    $.ajax({
        url: '<?php echo SERVERURL; ?>ajax/registrarClienteAutonomoAjax.php',
        type: "POST",
        data: {
            clientes_id: clientes_id,
            user_empresa: empresa,
            user_name: cliente,
            user_telefono: telefono,
            email: correo,
            user_pass:pass,
            sistema_id: sistema_id,
            planes_id: planes_id,
            eslogan: eslogan,
            otra_informacion: otra_informacion,
            celular: celular,
            ubicacion: ubicacion,
            validar: validar,
            rtn: rtn,
            modalidad: modalidad.prop('disabled') ? '' : modalidad.val(),
            csrf: $('#formGenerarSistema [name="csrf"]').val()
        },
        beforeSend: function() {
            showLoading("Registrando usuario...");
        },
        success: function(resp) {
            if (resp.estado) {
                showNotify(resp.type, resp.title, resp.mensaje);
                $('#formGenerarSistema').trigger('izzy:form-baseline');
                listar_generar_clientes();
                listar_clientes();
            } else {
                showNotify(resp.type, resp.title, resp.mensaje);
            }
        },
        error: function(xhr, status, error) {
            try {
                const errResponse = JSON.parse(xhr.responseText);
                showNotify('error', 'Error', errResponse.mensaje || 'Error en el servidor');
            } catch (e) {
                showNotify('error', 'Error', 'Error de conexión: ' + error);
            }
        },
        complete: function() {
            
        }
    });
});

function getPlanes() {
    const plan = $('#formGenerarSistema #plan');
    if (!plan.length) return;
    var url = '<?php echo SERVERURL;?>core/getPlanes.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            plan.html(data).trigger('change.select2');
            izzyConfigurarAltaPos();
        }
    });
}

function getValidarFacturacion() {
    var url = '<?php echo SERVERURL;?>core/getValidarFacturacion.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#formGenerarSistema #validar').html("");
            $('#formGenerarSistema #validar').html(data);
            $('#formGenerarSistema #validar').trigger('change.select2');

            $('#formGenerarSistema #validar').val(1);
            $('#formGenerarSistema #validar').trigger('change.select2');
        }
    });
}


function getSistemas() {
    var url = '<?php echo SERVERURL;?>core/getSistemas.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#formGenerarSistema #sistema').html("");
            $('#formGenerarSistema #sistema').html(data);
            $('#formGenerarSistema #sistema').trigger('change.select2');
        }
    });
}

$('#formClientes #label_clientes_activo').html("Activo");

$('#formClientes .switch').change(function() {
    if ($('input[name=clientes_activo]').is(':checked')) {
        $('#formClientes #label_clientes_activo').html("Activo");
        return true;
    } else {
        $('#formClientes #label_clientes_activo').html("Inactivo");
        return false;
    }
});

//INICIO EDITAR RTN CLIENTE
//SE LLAMA AL MODAL CUANDO PRESIONAMOS EN EDITAR RTN EN CLIENTES
$(document).on('click', '#formClientes #grupo_editar_rtn_clientes .editar_rtn', function(e) {
    e.preventDefault();

    var clientes_id = $('#formClientes #clientes_id').val();
    var cliente = $('#formClientes #nombre_clientes').val();
    var rtn = $('#formClientes #identidad_clientes').val();

    if ($('#formEditarRTNClientes').length === 0) {
        showNotify('error', 'Error', 'No se encontró el formulario para editar RTN.');
        return;
    }

    if ($('#modalEditarRTNClientes').length === 0) {
        showNotify('error', 'Error', 'No se encontró el modal para editar RTN.');
        return;
    }

    $('#formEditarRTNClientes')[0].reset();

    $('#formEditarRTNClientes #pro_clientes').val('Editar');
    $('#formEditarRTNClientes #clientes_id').val(clientes_id);
    $('#formEditarRTNClientes #cliente').val(cliente);
    $('#formEditarRTNClientes #rtn_cliente').val(rtn);

    $('#modalEditarRTNClientes').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
});

$(document).ready(function() {
    $("#modalEditarRTNClientes").on('shown.bs.modal', function() {
        $(this).find('#formEditarRTNClientes #rtn_cliente').focus();
    });
});

$('#editar_rtn_clientes').on('click', function(e) {
    e.preventDefault();

    editRTNClient($('#formEditarRTNClientes #clientes_id').val(), $('#formEditarRTNClientes #rtn_cliente')
        .val());
});

function editRTNClient(clientes_id, rtn) {
    swal({
        title: "¿Estás seguro?",
        text: "¿Desea editar el RTN para el cliente: " + getNombreCliente(clientes_id) + "?",
        icon: "info",
        buttons: {
            cancel: {
                text: "Cancelar",
                visible: true,
                closeModal: true
            },
            confirm: {
                text: "¡Sí, deseo editarlo!",
                className: "btn-primary"
            }
        },
        closeOnClickOutside: false,
        closeOnEsc: false
    }).then((willEdit) => {
        if (willEdit) {
            return editRTNCliente(clientes_id, rtn); // Retorna la promesa del AJAX
        }
    });
}

function editRTNCliente(clientes_id, rtn) {
    var url = '<?php echo SERVERURL; ?>core/editRTNCliente.php';
    
    // Convertir a AJAX asíncrono (recomendado)
    return $.ajax({
        type: 'POST',
        url: url,
        async: true, // Cambiado a true (elimina el bloqueo)
        data: { 
            clientes_id: clientes_id, 
            rtn: rtn 
        }
    }).then(function(data) {
        if (data == 1) {
            swal.close(); // Cierra manualmente el SweetAlert
            showNotify('success', 'Success', 'El RTN ha sido actualizado satisfactoriamente');
            listar_clientes();
            $('#formClientes #identidad_clientes').val(rtn);
        } else if (data == 2) {
            swal.close();
            showNotify('error', 'Error', 'Error el RTN no se puede actualizar');
        } else if (data == 3) {
            swal.close();
            showNotify('error', 'Error', 'El RTN ya existe');
        }
    }).fail(function() {
        swal.close();
        showNotify('error', 'Error', 'Error en la solicitud');
    });
}

function getNombreCliente(clientes_id) {
    var url = '<?php echo SERVERURL; ?>core/getNombreCliente.php';
    var nombreCliente = '';

    $.ajax({
        type: 'POST',
        url: url,
        async: false,
        data: 'clientes_id=' + clientes_id,
        success: function(data) {
            var datos = eval(data);
            nombreCliente = datos[0];
        }
    });

    return nombreCliente;
}
//FIN EDITAR RTN CLIENTE

//funcion aplicar nuevo saldo
function saldoFactura(facturas_id) {
    //IMPORTE NUEVO EFECTIVO
    var url = '<?php echo SERVERURL;?>core/getSaldoFactura.php';

    $.ajax({
        type: 'POST',
        url: url,
        data: 'facturas_id=' + facturas_id,
        success: function(saldoFactura) {
            $('#formEfectivoBill #monto_efectivo, #monto_efectivo_efectivo').val(saldoFactura);
            $('#bill-pay').html(saldoFactura);
        }
    });
}

//funcion aplicar nuevo saldo compras CXP
function saldoCompras(compras_id) {
    //IMPORTE NUEVO EFECTIVO
    var url = '<?php echo SERVERURL;?>core/getSaldoCompras.php';

    $.ajax({
        type: 'POST',
        url: url,
        data: 'compras_id=' + compras_id,
        success: function(saldoFactura) {
            //$('#formEfectivoBill #monto_efectivo, #monto_efectivo_efectivo').val(saldoFactura);
            $('#Purchase-pay').html(saldoFactura);
        }
    });
}
//FIN ACCIONES FROMULARIO CLIENTES

// INICIO PAGO UNIFICADO
/* ============================================================
   MODAL PAGOS UNIFICADO – JS COMPLETO
   Facturación + CxC
   - pago() queda global como window.pago
   - Step 1 -> 2 NO valida importes
   - Step 2 -> 3 valida según reglas
   - Tarjeta permite importe visible SOLO en CxC
   - Transferencia y Cheque: banco opcional
   - Empaqueta todos los campos antes de enviar
   ============================================================ */

/* ===============================
   ESTADO GLOBAL DEL MODAL
   =============================== */
   var VALOR_POR_PUNTO = 1;
  var CURRENT_FACTURA_ID = null;
  var CURRENT_TIPO_PAGO = 1;     // 1: factura, 2: CxC
  var CURRENT_ORIGEN = '';       // 'cxc' para CxC

  var CURRENT_STEP = 1;
  var SELECTED_METHODS = new Set(['cash']);
  var LAST_SELECTED = 'cash';

  var CASH_TYPED = 0;
  var CASH_CAMBIO = 0;

  var LAST_APPLIED_AMOUNTS = {
    cash: 0,
    card: 0,
    transfer: 0,
    check: 0,
    points: 0
  };

  var PAYMENT_MODAL_CACHE = window.PAYMENT_MODAL_CACHE || {
    cliente_pago: '',
    cliente_nombre: '',
    total_pago: '',
    efectivo: {},
    tarjeta: {},
    transferencia: {},
    cheque: {},
    puntos: {}
  };

  window.PAYMENT_MODAL_CACHE = PAYMENT_MODAL_CACHE;

  /* ===============================
    MAPAS DEL MODAL
    =============================== */
  var methodIdMap = {
    cash: '#payment_cash',
    card: '#payment_card',
    transfer: '#payment_transfer',
    check: '#payment_check',
    points: '#payment_points'
};

function buscarEnPagoUnificado(selector) {
  return $('#modal_pagos_unificado').find(selector);
}

var formMap = {
  cash: function () { return buscarEnPagoUnificado('#formEfectivoBill'); },
  card: function () { return buscarEnPagoUnificado('#formTarjetaBill'); },
  transfer: function () { return buscarEnPagoUnificado('#formTransferenciaBill'); },
  check: function () { return buscarEnPagoUnificado('#formChequeBill'); },
  points: function () { return buscarEnPagoUnificado('#formPuntosBill'); }
};

var firstFieldByMethod = {
  cash: '#efectivo_bill',
  card: '#importe_tarjeta',  // Cambiado para que apunte al campo importe
  transfer: '#importe_transferencia',
  check: '#importe_cheque',
  points: '#puntos_uso'
};

var amountFieldByMethod = {
  cash: '#efectivo_bill',
  card: '#importe_tarjeta',
  transfer: '#importe_transferencia',
  check: '#importe_cheque',
  points: '#importe_puntos'
};

var facturaIdFieldByMethod = {
  cash: 'factura_id_efectivo',
  card: 'factura_id_tarjeta',
  transfer: 'factura_id_transferencia',
  check: 'factura_id_cheque',
  points: 'factura_id_puntos'
};

/* ===============================
   HELPERS NUMÉRICOS
   =============================== */
function normalizarMontoEntrada(str) {
  var v = (str || '').toString().replace(/[^0-9.]/g, '');
  var p = v.split('.');

  if (p.length > 2) {
    v = p[0] + '.' + p.slice(1).join('');
  }

  p = v.split('.');

  if (p.length > 1) {
    v = p[0] + '.' + p[1].slice(0, 2);
  }

  return v;
}

function parseMonto(str) {
  if (str === null || typeof str === 'undefined') return 0;

  var limpio = String(str)
    .replace(/L\./gi, '')
    .replace(/,/g, '')
    .replace(/[^\d.]/g, '')
    .trim();

  var n = parseFloat(normalizarMontoEntrada(limpio));
  return isNaN(n) ? 0 : n;
}

function parseMontoSeguro(valor) {
  return parseMonto(valor);
}

function fixed2(v) {
  return (parseFloat(v || 0) || 0).toFixed(2);
}

function fixed2Seguro(v) {
  return fixed2(v);
}

function fmtMiles(v) {
  var n = parseMonto(v);

  return n.toLocaleString('es-HN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });
}

function fmtMilesSeguro(v) {
  return fmtMiles(v);
}

function todaySafe() {
  try {
    return new Date().toISOString().split('T')[0];
  } catch (_) {
    return '';
  }
}

function isMultiOn() {
  return $('#modal_pagos_unificado').find('#pagos_multiples_switch').is(':checked');
}

function isCxC() {
  return String(CURRENT_TIPO_PAGO) === '2' || String(CURRENT_ORIGEN).toLowerCase() === 'cxc';
}

function isFactura() {
  return !isCxC();
}

function notifyPago(type, title, message) {
  showNotify(type, title, message);
}

/* ===============================
   FOCUS ROBUSTO
   =============================== */
function waitForVisible($root, selector, maxTries, delay) {
  maxTries = maxTries || 20;
  delay = delay || 40;

  return new Promise(function (resolve) {
    var tries = 0;

    function tick() {
      var $el = $root.find(selector).first();

      if ($el.length && $el.is(':visible') && !$el.is(':disabled') && $el[0].offsetParent !== null) {
        resolve($el);
        return;
      }

      tries++;

      if (tries >= maxTries) {
        resolve($());
        return;
      }

      requestAnimationFrame(function () {
        setTimeout(tick, delay);
      });
    }

    tick();
  });
}

async function forceFocus(selector) {
  var $m = $('#modal_pagos_unificado');
  var $candidate = await waitForVisible($m, selector, 25, 30);
  var $el = $candidate;

  if (!$el.length) {
    var $activeForms = $m.find('.payment-details.payment-step.active:visible');
    var $fallback = $activeForms.find('input:visible:enabled, select:visible:enabled, textarea:visible:enabled').first();

    if ($fallback.length) {
      $el = $fallback;
    }
  }

  if (!$el.length) return false;

  try {
    if (document.activeElement !== $el[0]) {
      $el[0].focus({ preventScroll: true });
    }

    $el.trigger('focus');

    setTimeout(function () {
      try {
        var v = ($el.val() || '').toString();

        if ($el[0].setSelectionRange && $el[0].type !== 'date') {
          $el[0].setSelectionRange(v.length, v.length);
        }
      } catch (_) {}
    }, 20);

    $el.addClass('focus-field');

    setTimeout(function () {
      $el.removeClass('focus-field');
    }, 800);

    return true;
  } catch (e) {
    showNotify('warning', 'Aviso', 'No se pudo enfocar el campo automáticamente.');
    return false;
  }
}

function resetDetailsScroll() {
  var $m = $('#modal_pagos_unificado');

  $m.find('.payment-details-container').scrollTop(0);
  $m.find('.modal-body').scrollTop(0);
  $m.find('.payment-body').scrollTop(0);
}

async function focusFirstFieldFor(method) {
  var $m = $('#modal_pagos_unificado');
  var selField = firstFieldByMethod[method] || null;
  var formSelector = methodIdMap[method];

  $m.find('#section_details').show().css('display', 'block');

  if (formSelector) {
    var $formSection = $m.find(formSelector);

    if ($formSection.length) {
      if (!isMultiOn()) {
        $m.find('.payment-details.payment-step').removeClass('active').hide();
      }

      $formSection.addClass('active').show().css('display', 'block');
    }
  }

  resetDetailsScroll();

  if (selField) {
    await forceFocus(selField);
  }
}

// ============================================================
// FUNCIONES CORREGIDAS PARA TARJETA (SOLO JS)
// ============================================================

function ensureCardAmountCxCInput() {
  var $f = buscarEnPagoUnificado('#formTarjetaBill');
  if (!$f.length) return;
  
  var $campoImporte = $f.find('#importe_tarjeta');
  var $grupo = $campoImporte.closest('.payment-form-group');
  
  // Asegurar que el campo tenga los atributos correctos
  if ($campoImporte.length) {
    $campoImporte.attr('inputmode', 'decimal');
    $campoImporte.attr('placeholder', ' ');
    $campoImporte.addClass('payment-form-control');
    
    // Asegurar que el label esté correcto
    var $label = $grupo.find('label');
    if ($label.length && $label.attr('for') !== 'importe_tarjeta') {
      $label.attr('for', 'importe_tarjeta');
      $label.html('Importe <span class="payment-required">*</span>');
    }
  }
}

function updateCardAmountVisibility() {
  var $f = buscarEnPagoUnificado('#formTarjetaBill');
  if (!$f.length) return;

  ensureCardAmountCxCInput();

  var $campoImporte = $f.find('#importe_tarjeta');
  var $grupo = $campoImporte.closest('.payment-form-group');
  var total = parseMonto($('#modal_pagos_unificado #customer_bill_pay').val());

  if (isCxC() || isMultiOn()) {
    // El importe es editable al abonar o combinar métodos.
    if ($grupo.length) $grupo.show();
    $campoImporte.show();
    $campoImporte.prop('required', true);
    // No limpiar aquí: si se limpia durante la validación, CxC siempre valida 0 aunque el usuario haya digitado importe.
    firstFieldByMethod.card = '#importe_tarjeta';
  } else {
    // Factura: campo OCULTO, no requerido, valor automático
    if ($grupo.length) $grupo.hide();
    $campoImporte.hide();
    $campoImporte.prop('required', false);
    $campoImporte.val(fixed2(total)); // Asignar el total automáticamente
    
    firstFieldByMethod.card = '#cr_bill';
  }
}



/* ===============================
   UI DE PASOS
   =============================== */
function setStepActive(stepIdx) {
  var $m = $('#modal_pagos_unificado');

  $m.find('.payment-header .step').removeClass('active');
  $m.find('.payment-header .step[data-step="' + stepIdx + '"]').addClass('active');

  $m.find('#paymentSteps').css(
    '--progress-width',
    stepIdx === 1 ? '33%' : (stepIdx === 2 ? '66%' : '100%')
  );
}

function goToStep(step) {
  var $m = $('#modal_pagos_unificado');

  cacheAllPaymentForms();

  CURRENT_STEP = step;

  if (step === 1) {
    $('#pills_info').show();
    $('#payment_nc_credit_box').show();
    $('#global_options_bar').show();
    $('#opt_multi_wrap').show();

    $m.find('#section_methods').show();
    $m.find('#section_details').hide();
    $m.find('#section_confirm').hide();

    setStepActive(1);

    $m.find('#btnPrev').prop('disabled', true);
    $m.find('#btnNext').show().prop('disabled', SELECTED_METHODS.size === 0);

  } else if (step === 2) {
    $('#pills_info').show();
    $('#payment_nc_credit_box').show();
    $('#global_options_bar').show();
    $('#opt_multi_wrap').hide();

    $m.find('#section_methods').hide();
    $m.find('#section_details').show();
    $m.find('#section_confirm').hide();

    setStepActive(2);

    $m.find('#btnPrev').prop('disabled', false);
    $m.find('#btnNext').show().prop('disabled', false);

    showDetailsForSelected();
    updateCardAmountVisibility();

    setTimeout(async function () {
      var method = SELECTED_METHODS.size > 1
        ? (LAST_SELECTED && SELECTED_METHODS.has(LAST_SELECTED) ? LAST_SELECTED : Array.from(SELECTED_METHODS)[0])
        : Array.from(SELECTED_METHODS)[0];

      await focusFirstFieldFor(method);
    }, 180);

  } else {
    cacheAllPaymentForms();
    hydrateSelectedPaymentForms();

    $('#pills_info').show();
    $('#payment_nc_credit_box').show();
    $('#global_options_bar').hide();

    $m.find('#section_methods').hide();
    $m.find('#section_details').hide();
    $m.find('#section_confirm').show();

    setStepActive(3);

    $m.find('#btnPrev').prop('disabled', false);
    $m.find('#btnNext').hide();

    buildConfirmSummary();
  }

  cacheAllPaymentForms();
}

/* ===============================
   SELECCIÓN DE MÉTODOS
   =============================== */
function isValidCombo(newSet) {
  if (newSet.size > 2) {
    return {
      ok: false,
      msg: 'Máximo 2 métodos en pagos múltiples.'
    };
  }

  var hasCash = newSet.has('cash');
  var hasPoints = newSet.has('points');
  var nonCash = Array.from(newSet).filter(function (m) {
    return m !== 'cash';
  });

  if (newSet.size === 2 && !hasCash) {
    return {
      ok: false,
      msg: 'La combinación múltiple debe incluir Efectivo.'
    };
  }

  if (hasPoints && nonCash.some(function (m) {
    return m !== 'points' && m !== 'cash';
  })) {
    return {
      ok: false,
      msg: 'Puntos solo puede combinarse con Efectivo.'
    };
  }

  return { ok: true };
}

function updateMethodsUI() {
  var $m = $('#modal_pagos_unificado');
  var $cards = $m.find('#paymentMethodsGrid .method-card');

  $cards.removeClass('selected').attr('aria-pressed', 'false');

  $cards.each(function () {
    var k = $(this).data('method');

    if (SELECTED_METHODS.has(k)) {
      $(this).addClass('selected').attr('aria-pressed', 'true');
    }
  });

  $m.find('#paymentMethodsGrid .method-card').removeClass('default-focus');

  if (SELECTED_METHODS.size === 0) {
    $m.find('#paymentMethodsGrid .method-card[data-method="cash"]').addClass('default-focus');
  }

  if (CURRENT_STEP === 1) {
    $m.find('#btnNext').prop('disabled', SELECTED_METHODS.size === 0);
  }

  if (CURRENT_STEP === 2) {
    showDetailsForSelected();

    setTimeout(async function () {
      var method = LAST_SELECTED && SELECTED_METHODS.has(LAST_SELECTED)
        ? LAST_SELECTED
        : Array.from(SELECTED_METHODS)[0];

      if (method) {
        await focusFirstFieldFor(method);
      }
    }, 150);
  }

  syncPaymentConfirm();
}

function toggleMethod(method) {
  cacheAllPaymentForms();

  LAST_SELECTED = method;

  if (!isMultiOn()) {
    SELECTED_METHODS = new Set([method]);

    if (method === 'points' && CURRENT_FACTURA_ID) {
      cargarPuntosClienteAjax(CURRENT_FACTURA_ID);
    }

    updateMethodsUI();
    return;
  }

  var candidate = new Set(SELECTED_METHODS);

  if (candidate.has(method)) {
    candidate.delete(method);
  } else {
    candidate.add(method);
  }

  var v = isValidCombo(candidate);

  if (!v.ok) {
    notifyPago('warning', 'Atención', v.msg);
    return;
  }

  SELECTED_METHODS = candidate;

  if (method === 'points' && SELECTED_METHODS.has('points') && CURRENT_FACTURA_ID) {
    cargarPuntosClienteAjax(CURRENT_FACTURA_ID);
  }

  updateMethodsUI();
}

function showDetailsForSelected() {
  var $m = $('#modal_pagos_unificado');

  $m.find('.payment-details.payment-step').removeClass('active').hide();

  if (SELECTED_METHODS.size === 0) return;

  $m.find('#section_details').show().css('display', 'block');

  SELECTED_METHODS.forEach(function (m) {
    var sel = methodIdMap[m];

    if (sel) {
      $m.find(sel).addClass('active').show().css('display', 'block');
    }
  });

  var $f = buscarEnPagoUnificado('#formEfectivoBill');

  if ($f.length) {
    if (isCxC()) {
      $f.find('#grupo_cambio_efectivo').hide();
    } else {
      $f.find('#grupo_cambio_efectivo').show();
    }
  }

  updateCardAmountVisibility();

  $m.find('#pago_efectivo, #pago_tarjeta, #pago_transferencia, #pago_cheque, #pago_puntos')
    .hide()
    .prop('disabled', true)
    .attr('type', 'button');

  resetDetailsScroll();
}


function getEfectivoRecibidoActual() {
  var $m = $('#modal_pagos_unificado');
  var $field = $m.find('#formEfectivoBill #efectivo_bill:visible:enabled').first();

  if (!$field.length) {
    $field = $m.find('#formEfectivoBill input[name="efectivo_bill"]:visible:enabled').first();
  }

  if (!$field.length) {
    $field = $m.find('#formEfectivoBill #efectivo_bill').first();
  }

  if (!$field.length) {
    $field = $m.find('#formEfectivoBill input[name="efectivo_bill"]').first();
  }

  return parseMontoSeguro($field.val());
}

/* ===============================
   LECTURA Y CÁLCULO DE IMPORTES
   =============================== */
function getImporteMetodoActual(method) {
  var $m = $('#modal_pagos_unificado');
  var selectors = {
    cash: [
      '#payment_cash.active #efectivo_bill',
      '#formEfectivoBill #efectivo_bill',
      '#formEfectivoBill [name="efectivo_bill"]'
    ],
    card: [
      '#payment_card.active #importe_tarjeta',
      '#formTarjetaBill #importe_tarjeta',
      '#formTarjetaBill [name="importe_tarjeta"]',
      '#formTarjetaBill #importe_tarjeta, #formTarjetaBill #importe_tarjeta_cxc_visible'
    ],
    transfer: [
      '#payment_transfer.active #importe_transferencia',
      '#formTransferenciaBill #importe_transferencia',
      '#formTransferenciaBill [name="importe_transferencia"]'
    ],
    check: [
      '#payment_check.active #importe_cheque',
      '#formChequeBill #importe_cheque',
      '#formChequeBill [name="importe_cheque"]'
    ],
    points: [
      '#payment_points.active #importe_puntos',
      '#formPuntosBill #importe_puntos',
      '#formPuntosBill [name="importe_puntos"]'
    ]
  };

  var list = selectors[method] || [];

  for (var i = 0; i < list.length; i++) {
    var $field = $m.find(list[i]).filter(':enabled').first();

    if (!$field.length) {
      $field = $m.find(list[i]).first();
    }

    if ($field.length) {
      var raw = getRealFieldValue($field);
      var val = parseMontoSeguro(raw);

      if (val > 0) {
        return val;
      }
    }
  }

  return 0;
}

function getCardAmountValue() {
  return getImporteMetodoActual('card');
}

function readAmounts() {
  var $m = $('#modal_pagos_unificado');
  var totalFactura = parseMonto($m.find('#customer_bill_pay').val());

  var amounts = {
    cash: getImporteMetodoActual('cash'),
    card: getImporteMetodoActual('card'),
    transfer: getImporteMetodoActual('transfer'),
    check: getImporteMetodoActual('check'),
    points: getImporteMetodoActual('points')
  };

  var sumSel = Array.from(SELECTED_METHODS).reduce(function (acc, m) {
    return acc + (amounts[m] || 0);
  }, 0);

  return {
    totalFactura: totalFactura,
    amounts: amounts,
    sumSel: sumSel
  };
}

function computeAppliedAmounts() {
  var data = readAmounts();
  var totalFactura = data.totalFactura;
  var amounts = data.amounts;

  var apply = {
    cash: 0,
    card: 0,
    transfer: 0,
    check: 0,
    points: 0
  };

  if (isFactura()) {
    if (isMultiOn() && SELECTED_METHODS.size === 2) {
      apply.card = SELECTED_METHODS.has('card') ? amounts.card : 0;
      apply.transfer = SELECTED_METHODS.has('transfer') ? amounts.transfer : 0;
      apply.check = SELECTED_METHODS.has('check') ? amounts.check : 0;
      apply.points = SELECTED_METHODS.has('points') ? amounts.points : 0;

      var noCash = apply.card + apply.transfer + apply.check + apply.points;
      apply.cash = SELECTED_METHODS.has('cash') ? Math.max(totalFactura - noCash, 0) : 0;
    } else {
      var only = Array.from(SELECTED_METHODS)[0];

      if (only === 'cash') {
        apply.cash = Math.min(amounts.cash, totalFactura);
      } else if (only) {
        apply[only] = totalFactura;
      }
    }
  } else {
    apply.cash = SELECTED_METHODS.has('cash') ? amounts.cash : 0;
    apply.card = SELECTED_METHODS.has('card') ? amounts.card : 0;
    apply.transfer = SELECTED_METHODS.has('transfer') ? amounts.transfer : 0;
    apply.check = SELECTED_METHODS.has('check') ? amounts.check : 0;
    apply.points = SELECTED_METHODS.has('points') ? amounts.points : 0;
  }

  var sumApplied = Array.from(SELECTED_METHODS).reduce(function (acc, m) {
    return acc + (apply[m] || 0);
  }, 0);

  return {
    totalFactura: totalFactura,
    amounts: amounts,
    apply: apply,
    sumApplied: sumApplied
  };
}

/* ===============================
   VALIDACIONES STEP 2 -> STEP 3
   =============================== */
function validateBeforeConfirm() {
  cacheAllPaymentForms();
  updateCardAmountVisibility();

  var $m = $('#modal_pagos_unificado');
  var totalFactura = parseMonto($m.find('#customer_bill_pay').val());
  var multi = isMultiOn();

  if (totalFactura <= 0) {
    warnPago('El total a pagar debe ser mayor que 0.', '#customer_bill_pay');
    return false;
  }

  if (!multi && isFactura()) {
    if (SELECTED_METHODS.has('card')) {
      buscarEnPagoUnificado('#formTarjetaBill #importe_tarjeta').val(fixed2(totalFactura));
      buscarEnPagoUnificado('#formTarjetaBill #monto_efectivo, #monto_efectivo_efectivo_tarjeta').val(fixed2(totalFactura));
    }

    if (SELECTED_METHODS.has('transfer') && parseMonto(buscarEnPagoUnificado('#formTransferenciaBill #importe_transferencia').val()) <= 0) {
      buscarEnPagoUnificado('#formTransferenciaBill #importe_transferencia').val(fixed2(totalFactura));
    }

    if (SELECTED_METHODS.has('check') && parseMonto(buscarEnPagoUnificado('#formChequeBill #importe_cheque').val()) <= 0) {
      buscarEnPagoUnificado('#formChequeBill #importe_cheque').val(fixed2(totalFactura));
    }
  }

  if (SELECTED_METHODS.has('cash')) {
    var efectivo = getImporteMetodoActual('cash');

    if (efectivo <= 0) {
      warnPago('El efectivo recibido debe ser mayor que 0.', '#efectivo_bill');
      return false;
    }

    if (isFactura() && !multi && efectivo + 0.0001 < totalFactura) {
      warnPago('En facturación, el efectivo debe ser igual o mayor al valor a cobrar.', '#efectivo_bill');
      return false;
    }

    if (isCxC() && efectivo > totalFactura + 0.0001) {
      warnPago('En CxC, el efectivo recibido no puede ser mayor al saldo.', '#efectivo_bill');
      return false;
    }
  }

  if (SELECTED_METHODS.has('card')) {
    var tarjeta = getImporteMetodoActual('card');
    var totalFactura = parseMonto($('#modal_pagos_unificado #customer_bill_pay').val());
    var multi = isMultiOn();

    if (tarjeta <= 0 || tarjeta > totalFactura + 0.005) {
      warnPago('El importe de tarjeta debe estar entre cero y el saldo disponible.', '#importe_tarjeta');
      return false;
    }

    if (isFactura() && !multi && Math.abs(tarjeta - totalFactura) > 0.005) {
      warnPago('En facturación, el importe de tarjeta debe ser igual al total a pagar.', '#importe_tarjeta');
      return false;
    }
  }

  if (SELECTED_METHODS.has('transfer')) {
    var transferencia = getImporteMetodoActual('transfer');

    if (transferencia <= 0) {
      warnPago('El importe de transferencia debe ser mayor que 0.', '#importe_transferencia');
      return false;
    }

    if (isFactura()) {
      if (Math.abs(transferencia - totalFactura) > 0.005 && !multi) {
        warnPago('En facturación, la transferencia debe ser igual al valor a cobrar.', '#importe_transferencia');
        return false;
      }
    }

    if (isCxC() && transferencia > totalFactura + 0.0001) {
      warnPago('En CxC, la transferencia no puede ser mayor al saldo.', '#importe_transferencia');
      return false;
    }
  }

  if (SELECTED_METHODS.has('check')) {
    var cheque = getImporteMetodoActual('check');

    if (cheque <= 0) {
      warnPago('El importe de cheque debe ser mayor que 0.', '#importe_cheque');
      return false;
    }

    if (isFactura()) {
      if (Math.abs(cheque - totalFactura) > 0.005 && !multi) {
        warnPago('En facturación, el cheque debe ser igual al valor a cobrar.', '#importe_cheque');
        return false;
      }
    }

    if (isCxC() && cheque > totalFactura + 0.0001) {
      warnPago('En CxC, el cheque no puede ser mayor al saldo.', '#importe_cheque');
      return false;
    }
  }

  if (SELECTED_METHODS.has('points')) {
    var puntosDisponibles = parseMonto(buscarEnPagoUnificado('#formPuntosBill #puntos_disponibles').val());
    var puntosUsar = parseMonto(buscarEnPagoUnificado('#formPuntosBill #puntos_uso').val());
    var importePuntos = parseMonto(buscarEnPagoUnificado('#formPuntosBill #importe_puntos').val());

    if (puntosDisponibles <= 0) {
      warnPago('Los puntos disponibles deben ser mayores que 0.', '#puntos_disponibles');
      return false;
    }

    if (puntosUsar <= 0) {
      warnPago('Los puntos a usar deben ser mayores que 0.', '#puntos_uso');
      return false;
    }

    if (importePuntos <= 0) {
      warnPago('El equivalente en lempiras de los puntos debe ser mayor que 0.', '#puntos_uso');
      return false;
    }

    if (importePuntos > totalFactura + 0.0001) {
      warnPago('El importe de puntos no puede ser mayor al valor a cobrar.', '#puntos_uso');
      return false;
    }
  }

  var data = readAmounts();
  var amounts = data.amounts;
  var sumSel = data.sumSel;

  if (multi) {
    if (isFactura()) {
      const mezcla = computeAppliedAmounts();
      if (Math.abs(mezcla.sumApplied - totalFactura) > 0.005
        || Array.from(SELECTED_METHODS).some(metodo => !(mezcla.apply[metodo] > 0))) {
        warnPago('Los importes de los medios seleccionados deben cubrir el saldo.', null);
        return false;
      }
      if (SELECTED_METHODS.has('cash') && amounts.cash + 0.005 < mezcla.apply.cash) {
        warnPago('El efectivo recibido no cubre el importe que falta.', '#efectivo_bill');
        return false;
      }
    } else {
      if (sumSel > totalFactura + 0.0001) {
        var focusM = LAST_SELECTED && SELECTED_METHODS.has(LAST_SELECTED)
          ? LAST_SELECTED
          : Array.from(SELECTED_METHODS)[0];

        warnPago('En CxC, la suma de métodos no puede exceder el saldo.', firstFieldByMethod[focusM]);
        return false;
      }
    }
  }

  hydrateSelectedPaymentForms();
  syncPaymentConfirm();

  return true;
}

function warnPago(msg, selectorToFocus) {
  notifyPago('warning', 'Atención', msg);

  if (selectorToFocus) {
    setTimeout(async function () {
      await forceFocus(selectorToFocus);
    }, 180);
  }
}

/* ===============================
   CACHE Y EMPAQUETADO
   =============================== */
function escapeSelectorName(name) {
  return String(name || '').replace(/([ #;?%&,.+*~\':"!^$[\]()=>|/@])/g, '\\$1');
}

function cleanSelectText(text) {
  text = (text || '').toString().replace(/\s+/g, ' ').trim();

  var invalid = [
    '',
    'Banco',
    'Usuario que Recibe',
    'Seleccione',
    'Seleccionar',
    'Nothing selected',
    'No hay selección'
  ];

  return invalid.indexOf(text) >= 0 ? '' : text;
}

function getSelect2Text($select) {
  if (!$select || !$select.length) return '';

  return cleanSelectText(
    $select.find('option:selected').text()
  );
}

function getRealFieldValue($field) {
  if (!$field || !$field.length) return '';

  var tag = ($field.prop('tagName') || '').toLowerCase();
  var type = ($field.attr('type') || '').toLowerCase();

  if (type === 'checkbox') {
    return $field.is(':checked') ? '1' : '0';
  }

  var value = ($field.val() || '').toString().trim();

  /*
   * En un <select>, el valor enviado debe ser únicamente el value real.
   * Si está vacío, NO usar el texto visual de Select2/placeholder como valor.
   */
  if (tag === 'select') {
    return value;
  }

  return value;
}

function setRealFieldValue($field, value) {
  if (!$field || !$field.length) return;

  value = value === null || typeof value === 'undefined' ? '' : String(value);

  var tag = ($field.prop('tagName') || '').toLowerCase();
  var type = ($field.attr('type') || '').toLowerCase();

  if (type === 'checkbox') {
    $field.prop('checked', value === '1' || value === 'true');
    $field.val(value === '1' || value === 'true' ? 1 : 0);
    return;
  }

  if (tag === 'select') {
    if (value !== '') {
      var exists = false;

      $field.find('option').each(function () {
        if (String($(this).val()) === value) {
          exists = true;
          return false;
        }
      });

      if (!exists) {
        $field.append($('<option>', {
          value: value,
          text: value,
          selected: true
        }));
      }
    }

    $field.val(value);

    if ($.fn.select2 && $field.is('select')) {
      try {
        izzySetSelect2Value($field, value);
        $field.trigger('change.select2');
      } catch (_) {}
    }

    return;
  }

  $field.val(value);
}

function ensureNamedHidden($form, name, value) {
  if (!$form || !$form.length || !name) return;

  value = value === null || typeof value === 'undefined' ? '' : String(value);

  var selector = '[name="' + escapeSelectorName(name) + '"]';
  var $field = $form.find(selector).first();

  if ($field.length) {
    setRealFieldValue($field, value);
    $field.prop('disabled', false);
  } else {
    $('<input>', {
      type: 'hidden',
      name: name,
      value: value
    }).appendTo($form);
  }
}

function formKeyFromId(formId) {
  switch (formId) {
    case 'formEfectivoBill': return 'efectivo';
    case 'formTarjetaBill': return 'tarjeta';
    case 'formTransferenciaBill': return 'transferencia';
    case 'formChequeBill': return 'cheque';
    case 'formPuntosBill': return 'puntos';
    default: return '';
  }
}

function formByKey(key) {
  switch (key) {
    case 'efectivo': return buscarEnPagoUnificado('#formEfectivoBill');
    case 'tarjeta': return buscarEnPagoUnificado('#formTarjetaBill');
    case 'transferencia': return buscarEnPagoUnificado('#formTransferenciaBill');
    case 'cheque': return buscarEnPagoUnificado('#formChequeBill');
    case 'puntos': return buscarEnPagoUnificado('#formPuntosBill');
    default: return $();
  }
}

function cachePaymentForm($form) {
  if (!$form || !$form.length) return;

  var key = formKeyFromId($form.attr('id'));

  if (!key) return;

  if (!PAYMENT_MODAL_CACHE[key]) {
    PAYMENT_MODAL_CACHE[key] = {};
  }

  $form.find('input, select, textarea').each(function () {
    var $field = $(this);
    var name = $field.attr('name');
    var id = $field.attr('id');
    var value = getRealFieldValue($field);

    if (name) {
      if (value !== '' || typeof PAYMENT_MODAL_CACHE[key][name] === 'undefined') {
        PAYMENT_MODAL_CACHE[key][name] = value;
      }
    }

    if (id) {
      if (value !== '' || typeof PAYMENT_MODAL_CACHE[key][id] === 'undefined') {
        PAYMENT_MODAL_CACHE[key][id] = value;
      }
    }
  });

  var cliente = $('#modal_pagos_unificado #customer-name-bill').text().trim();
  var total = $('#modal_pagos_unificado #customer_bill_pay').val();

  if (cliente && cliente !== '—') {
    PAYMENT_MODAL_CACHE.cliente_pago = cliente;
    PAYMENT_MODAL_CACHE.cliente_nombre = cliente;
  }

  if (total !== '') {
    PAYMENT_MODAL_CACHE.total_pago = total;
  }
}

function cacheAllPaymentForms() {
  cachePaymentForm(buscarEnPagoUnificado('#formEfectivoBill'));
  cachePaymentForm(buscarEnPagoUnificado('#formTarjetaBill'));
  cachePaymentForm(buscarEnPagoUnificado('#formTransferenciaBill'));
  cachePaymentForm(buscarEnPagoUnificado('#formChequeBill'));
  cachePaymentForm(buscarEnPagoUnificado('#formPuntosBill'));
}

function getCacheValue(key, name, fallback) {
  fallback = fallback === null || typeof fallback === 'undefined' ? '' : fallback;

  if (
    PAYMENT_MODAL_CACHE[key] &&
    typeof PAYMENT_MODAL_CACHE[key][name] !== 'undefined' &&
    PAYMENT_MODAL_CACHE[key][name] !== ''
  ) {
    return PAYMENT_MODAL_CACHE[key][name];
  }

  return fallback;
}

function hydrateCommonFields($form, key) {
  if (!$form || !$form.length) return;

  var total = $('#modal_pagos_unificado #customer_bill_pay').val() || PAYMENT_MODAL_CACHE.total_pago || '0.00';
  var cliente = $('#modal_pagos_unificado #customer-name-bill').text().trim() || PAYMENT_MODAL_CACHE.cliente_pago || '';
  var tipoFinal = isCxC() ? 2 : (isMultiOn() ? 2 : 1);
  var printVal = $('#modal_pagos_unificado #comprobante_print_switch').is(':checked') ? 1 : 0;
  var multipleVal = $('#modal_pagos_unificado #pagos_multiples_switch').is(':checked') ? 1 : 0;

  ensureNamedHidden($form, 'cliente_pago', cliente);
  ensureNamedHidden($form, 'cliente_nombre', cliente);
  ensureNamedHidden($form, 'total_pago', fixed2(total));
  ensureNamedHidden($form, 'customer_bill_pay', fixed2(total));
  ensureNamedHidden($form, 'origen_pago', CURRENT_ORIGEN || '');
  ensureNamedHidden($form, 'comprobante_print', printVal);
  ensureNamedHidden($form, 'multiple_pago', multipleVal);

  if (key === 'efectivo' || key === 'tarjeta') {
    ensureNamedHidden($form, 'tipo_factura', tipoFinal);
  }

  if (key === 'transferencia') {
    ensureNamedHidden($form, 'tipo_factura_transferencia', tipoFinal);
  }

  if (key === 'cheque') {
    ensureNamedHidden($form, 'tipo_factura_cheque', tipoFinal);
  }

  if (key === 'puntos') {
    ensureNamedHidden($form, 'tipo_factura_puntos', tipoFinal);
  }
}

function hydrateCashForm() {
  var $form = buscarEnPagoUnificado('#formEfectivoBill');

  if (!$form.length) return;

  var calc = computeAppliedAmounts();
  var entregado = getEfectivoRecibidoActual();

  if (entregado <= 0) {
    entregado = parseMonto(getCacheValue('efectivo', 'efectivo_bill', 0));
  }

  var aplicado = calc.apply.cash || parseMonto($form.find('#monto_efectivo, #monto_efectivo_efectivo').val()) || entregado;
  var cambio = parseMonto($form.find('#cambio_efectivo').val());

  if (isFactura() && !isMultiOn()) {
    var total = parseMonto($('#modal_pagos_unificado #customer_bill_pay').val());
    cambio = Math.max(entregado - total, 0);
    aplicado = Math.min(total, entregado);
  }

  cambio = isFactura() ? Math.max(entregado - aplicado, 0) : 0;

  hydrateCommonFields($form, 'efectivo');

  ensureNamedHidden($form, 'fecha_efectivo', getCacheValue('efectivo', 'fecha_efectivo', $form.find('#fecha_efectivo').val() || todaySafe()));
  ensureNamedHidden($form, 'factura_id_efectivo', CURRENT_FACTURA_ID || getCacheValue('efectivo', 'factura_id_efectivo', ''));
  ensureNamedHidden($form, 'monto_efectivo', fixed2(aplicado));
  ensureNamedHidden($form, 'efectivo_bill', fixed2(entregado));
  ensureNamedHidden($form, 'efectivo_bill_bk', fixed2(entregado));
  ensureNamedHidden($form, 'cambio_efectivo', fixed2(cambio));
  ensureNamedHidden($form, 'cambio_efectivo_bk', fixed2(cambio));
  ensureNamedHidden($form, 'usuario_efectivo', getCacheValue('efectivo', 'usuario_efectivo', $form.find('#usuario_efectivo').val() || ''));
}

function hydrateCardForm() {
  var $form = buscarEnPagoUnificado('#formTarjetaBill');

  if (!$form.length) return;

  updateCardAmountVisibility();

  var $m = $('#modal_pagos_unificado');
  var totalFactura = parseMonto($m.find('#customer_bill_pay').val());
  var importe = 0;

  if (isCxC() || isMultiOn()) {
    importe = getCardAmountValue();

    if (importe <= 0) {
      importe = 0;
    }
  } else {
    // Facturación: tarjeta siempre debe aplicar el total exacto
    importe = totalFactura;
  }

  var numero = $form.find('#cr_bill').val() || getCacheValue('tarjeta', 'cr_bill', '') || '';
  var exp = $form.find('#exp').val() || getCacheValue('tarjeta', 'exp', '') || '';
  var aprob = $form.find('#cvcpwd').val() || getCacheValue('tarjeta', 'cvcpwd', '') || '';
  var usuario = getRealFieldValue($form.find('#usuario_tarjeta')) || getCacheValue('tarjeta', 'usuario_tarjeta', '');
  var banco = getRealFieldValue($form.find('#bk_nm_tarjeta')) || getCacheValue('tarjeta', 'banco_id_tarjeta', '');

  hydrateCommonFields($form, 'tarjeta');

  ensureNamedHidden($form, 'fecha_tarjeta', getCacheValue('tarjeta', 'fecha_tarjeta', $form.find('#fecha_tarjeta').val() || todaySafe()));
  ensureNamedHidden($form, 'factura_id_tarjeta', CURRENT_FACTURA_ID || getCacheValue('tarjeta', 'factura_id_tarjeta', ''));
  ensureNamedHidden($form, 'monto_efectivo', fixed2(importe));
  ensureNamedHidden($form, 'importe_tarjeta', fixed2(importe));
  ensureNamedHidden($form, 'cr_bill', numero);
  ensureNamedHidden($form, 'exp', exp);
  ensureNamedHidden($form, 'cvcpwd', aprob);
  ensureNamedHidden($form, 'usuario_tarjeta', usuario);
  ensureNamedHidden($form, 'numero_tarjeta_bk', numero);
  ensureNamedHidden($form, 'expiracion_bk', String(exp).replace('/', ''));
  ensureNamedHidden($form, 'numero_aprobacion_bk', aprob);
  ensureNamedHidden($form, 'banco_id_tarjeta', banco || '0');

  $form.find('#monto_efectivo, #monto_efectivo_efectivo_tarjeta').val(fixed2(importe));
  $form.find('#importe_tarjeta').val(fixed2(importe));

  if (isCxC() || isMultiOn()) {
    $form.find('#importe_tarjeta_cxc_visible').val(fixed2(importe));
  }
}

function hydrateTransferForm() {
  var $form = buscarEnPagoUnificado('#formTransferenciaBill');

  if (!$form.length) return;

  var calc = computeAppliedAmounts();
  var importe = calc.apply.transfer || parseMonto($form.find('#importe_transferencia').val()) || parseMonto(getCacheValue('transferencia', 'importe_transferencia', 0));

  var banco = getRealFieldValue($form.find('#bk_nm')) || getCacheValue('transferencia', 'bk_nm', '');
  var autorizacion = $form.find('#ben_nm').val() || getCacheValue('transferencia', 'ben_nm', '') || getCacheValue('transferencia', 'ref_transferencia', '');
  var usuario = getRealFieldValue($form.find('#usuario_transferencia')) || getCacheValue('transferencia', 'usuario_transferencia', '');
  var medio = $form.find('#medio_transferencia');
  var esLink = medio.val() === 'link';

  hydrateCommonFields($form, 'transferencia');

  ensureNamedHidden($form, 'fecha_transferencia', getCacheValue('transferencia', 'fecha_transferencia', $form.find('#fecha_transferencia').val() || todaySafe()));
  ensureNamedHidden($form, 'factura_id_transferencia', CURRENT_FACTURA_ID || getCacheValue('transferencia', 'factura_id_transferencia', ''));
  ensureNamedHidden($form, 'monto_efectivo', fixed2(importe));
  ensureNamedHidden($form, 'importe_transferencia', fixed2(importe));
  ensureNamedHidden($form, 'bk_nm', esLink ? '0' : banco);
  ensureNamedHidden($form, 'ben_nm', autorizacion);
  ensureNamedHidden($form, 'ref_transferencia', autorizacion);
  ensureNamedHidden($form, 'banco_id_transferencia', esLink ? '0' : banco || '0');
  ensureNamedHidden($form, 'cta_transferencia', getCacheValue('transferencia', 'cta_transferencia', ''));
  ensureNamedHidden($form, 'usuario_transferencia', usuario);
}

function hydrateChequeForm() {
  var $form = buscarEnPagoUnificado('#formChequeBill');

  if (!$form.length) return;

  var calc = computeAppliedAmounts();
  var importe = calc.apply.check || parseMonto($form.find('#importe_cheque').val()) || parseMonto(getCacheValue('cheque', 'importe_cheque', 0));

  var banco = getRealFieldValue($form.find('#bk_nm_chk')) || getCacheValue('cheque', 'bk_nm_chk', '');
  var cheque = $form.find('#check_num').val() || getCacheValue('cheque', 'check_num', '') || '';
  var bancoTexto = getSelect2Text($form.find('#bk_nm_chk')) || getCacheValue('cheque', 'banco_cheque', '');
  var usuario = getRealFieldValue($form.find('#usuario_cheque')) || getCacheValue('cheque', 'usuario_cheque', '');

  hydrateCommonFields($form, 'cheque');

  ensureNamedHidden($form, 'fecha_cheque', getCacheValue('cheque', 'fecha_cheque', $form.find('#fecha_cheque').val() || todaySafe()));
  ensureNamedHidden($form, 'factura_id_cheque', CURRENT_FACTURA_ID || getCacheValue('cheque', 'factura_id_cheque', ''));
  ensureNamedHidden($form, 'monto_efectivo', fixed2(importe));
  ensureNamedHidden($form, 'importe_cheque', fixed2(importe));
  ensureNamedHidden($form, 'bk_nm_chk', banco);
  ensureNamedHidden($form, 'check_num', cheque);
  ensureNamedHidden($form, 'numero_cheque', cheque);
  ensureNamedHidden($form, 'banco_id_cheque', banco || '0');
  ensureNamedHidden($form, 'banco_cheque', bancoTexto);
  ensureNamedHidden($form, 'usuario_cheque', usuario);
}

function hydratePuntosForm() {
  var $form = buscarEnPagoUnificado('#formPuntosBill');

  if (!$form.length) return;

  var calc = computeAppliedAmounts();
  var importe = calc.apply.points || parseMonto($form.find('#importe_puntos').val()) || parseMonto(getCacheValue('puntos', 'importe_puntos', 0));
  var puntos = $form.find('#puntos_uso').val() || getCacheValue('puntos', 'puntos_uso', '') || getCacheValue('puntos', 'puntos_usar', '');
  var equivalente = $form.find('#equivalente_puntos').val() || getCacheValue('puntos', 'equivalente_puntos', '') || getCacheValue('puntos', 'equivalente_lempiras', '');
  var usuario = getRealFieldValue($form.find('#usuario_puntos')) || getCacheValue('puntos', 'usuario_puntos', '');

  hydrateCommonFields($form, 'puntos');

  ensureNamedHidden($form, 'fecha_puntos', getCacheValue('puntos', 'fecha_puntos', $form.find('#fecha_puntos').val() || todaySafe()));
  ensureNamedHidden($form, 'factura_id_puntos', CURRENT_FACTURA_ID || getCacheValue('puntos', 'factura_id_puntos', ''));
  ensureNamedHidden($form, 'puntos_disponibles', getCacheValue('puntos', 'puntos_disponibles', $form.find('#puntos_disponibles').val() || ''));
  ensureNamedHidden($form, 'puntos_uso', puntos);
  ensureNamedHidden($form, 'puntos_usar', puntos);
  ensureNamedHidden($form, 'equivalente_lempiras', equivalente);
  ensureNamedHidden($form, 'equivalente_puntos', equivalente);
  ensureNamedHidden($form, 'importe_puntos', fixed2(importe));
  ensureNamedHidden($form, 'usuario_puntos', usuario);
}

function hydratePaymentFormByKey(key) {
  cacheAllPaymentForms();

  switch (key) {
    case 'efectivo':
      hydrateCashForm();
      break;
    case 'tarjeta':
      hydrateCardForm();
      break;
    case 'transferencia':
      hydrateTransferForm();
      break;
    case 'cheque':
      hydrateChequeForm();
      break;
    case 'puntos':
      hydratePuntosForm();
      break;
  }

  var $form = formByKey(key);
  $form.find(':input').prop('disabled', false);

  cachePaymentForm($form);
}

function hydrateSelectedPaymentForms() {
  ensureAllFacturaIds();
  cacheAllPaymentForms();

  if (SELECTED_METHODS.has('cash')) hydratePaymentFormByKey('efectivo');
  if (SELECTED_METHODS.has('card')) hydratePaymentFormByKey('tarjeta');
  if (SELECTED_METHODS.has('transfer')) hydratePaymentFormByKey('transferencia');
  if (SELECTED_METHODS.has('check')) hydratePaymentFormByKey('cheque');
  if (SELECTED_METHODS.has('points')) hydratePaymentFormByKey('puntos');
}

/* ===============================
   PACKERS
   =============================== */
function packCashForSubmit() {
  hydrateCashForm();
}

function packCardForSubmit() {
  hydrateCardForm();
}

function packTransferForSubmit() {
  hydrateTransferForm();
}

function packChequeForSubmit() {
  hydrateChequeForm();
}

function packPuntosForSubmit() {
  hydratePuntosForm();
}

function ensureFacturaId(method) {
  var $f = formMap[method] && formMap[method]();
  var field = facturaIdFieldByMethod[method];

  if ($f && field) {
    var $inp = $f.find('[name="' + field + '"]');

    if ($inp.length) {
      $inp.val(CURRENT_FACTURA_ID || '');
    }
  }
}

function ensureAllFacturaIds() {
  var fid = CURRENT_FACTURA_ID || '';

  buscarEnPagoUnificado('#formEfectivoBill [name="factura_id_efectivo"]').val(fid);
  buscarEnPagoUnificado('#formTarjetaBill [name="factura_id_tarjeta"]').val(fid);
  buscarEnPagoUnificado('#formTransferenciaBill [name="factura_id_transferencia"]').val(fid);
  buscarEnPagoUnificado('#formChequeBill [name="factura_id_cheque"]').val(fid);
  buscarEnPagoUnificado('#formPuntosBill [name="factura_id_puntos"]').val(fid);
}

function syncAmountToForm(method, override) {
  var $f = formMap[method] && formMap[method]();

  if (!$f || !$f.length) return 0;

  var srcVal = typeof override === 'number' ? override : 0;

  if (typeof override !== 'number') {
    srcVal = getImporteMetodoActual(method);
  }

  var uiVal = fixed2(srcVal);

  if (method === 'cash') {
    ensureNamedHidden($f, 'monto_efectivo', uiVal);
    return parseMonto(uiVal);
  }

  if (method === 'card') {
    ensureNamedHidden($f, 'importe_tarjeta', uiVal);
    ensureNamedHidden($f, 'monto_efectivo', uiVal);
    $f.find('#importe_tarjeta').val(uiVal);
    $f.find('#monto_efectivo, #monto_efectivo_efectivo_tarjeta').val(uiVal);
    return parseMonto(uiVal);
  }

  if (method === 'transfer') {
    ensureNamedHidden($f, 'importe_transferencia', uiVal);
    ensureNamedHidden($f, 'monto_efectivo', uiVal);
    return parseMonto(uiVal);
  }

  if (method === 'check') {
    ensureNamedHidden($f, 'importe_cheque', uiVal);
    ensureNamedHidden($f, 'monto_efectivo', uiVal);
    return parseMonto(uiVal);
  }

  if (method === 'points') {
    ensureNamedHidden($f, 'importe_puntos', uiVal);
    return parseMonto(uiVal);
  }

  return parseMonto(uiVal);
}

/* ===============================
   AJAX
   =============================== */
function handleServerResponse(resp) {
  var funcionRespuesta = (
    resp &&
    typeof resp.funcion === 'string' &&
    resp.funcion.trim()
  ) ? resp.funcion.trim() : '';

  var funcionIncluyePreview = /(?:^|[;\s])printBill\s*\(/.test(funcionRespuesta);

  /*
   * Restaurar el flujo original de IZZY:
   * la acción post-pago (printBill, listados, correo, etc.) se ejecuta
   * INMEDIATAMENTE al recibir la respuesta exitosa.
   *
   * No se espera a hidden.bs.modal. Ese cambio fue el que alteró el
   * comportamiento histórico del preview después de registrar el pago.
   */
  if (resp && resp.status && funcionRespuesta) {
    try {
      eval(funcionRespuesta);
    } catch (e) {
      console.error('Error ejecutando acción post-pago:', e);

      showNotify(
        'warning',
        'Aviso',
        'El pago se registró, pero una acción posterior no pudo completarse.'
      );
    }
  }

  /*
   * Respaldo exclusivo para pagos iniciados desde Facturación.
   * Si por alguna respuesta especial del backend no vino printBill(),
   * se abre la factura actual una sola vez.
   */
  if (
    resp &&
    resp.status &&
    resp.closeAllModals &&
    String(CURRENT_ORIGEN || '').toLowerCase() === 'facturacion' &&
    !funcionIncluyePreview &&
    CURRENT_FACTURA_ID &&
    typeof printBill === 'function'
  ) {
    try {
      printBill(CURRENT_FACTURA_ID, 0);
    } catch (e) {
      console.error('No se pudo abrir el preview de la factura:', e);
    }
  }

  showNotify(
    resp && resp.status ? 'success' : 'error',
    resp && resp.title ? resp.title : (resp && resp.status ? 'Éxito' : 'Error'),
    resp && resp.message ? resp.message : ''
  );

  if (resp && resp.status) {
    $('#modal_detalle_credito_nc_pago').modal('hide');
  }

  if (resp && resp.closeAllModals) {
    $('#modal_detalle_credito_nc_pago').modal('hide');
    $('#modal_pagos_unificado').modal('hide');
  }
}

function serializarMedioFactura($f) {
  cacheAllPaymentForms();

  var key = formKeyFromId($f.attr('id'));

  if (key) {
    hydratePaymentFormByKey(key);
  }

  $f.find(':input').prop('disabled', false);

  return $f.serialize();
}

function submitFormAjax($f) {
  if (!$f || !$f.length) {
    return $.Deferred().reject({
      status: false,
      title: 'Error',
      message: 'Formulario de pago no encontrado.'
    }).promise();
  }

  return $.ajax({
    type: $f.attr('method') || 'POST',
    url: $f.attr('action'),
    data: serializarMedioFactura($f),
    dataType: 'json'
  }).then(function (resp) {
    return resp;
  }, function (xhr) {
    try {
      return $.Deferred().reject(JSON.parse(xhr.responseText)).promise();
    } catch (_) {
      return $.Deferred().reject({
        status: false,
        title: 'Error',
        message: xhr.statusText || 'Ajax error'
      }).promise();
    }
  });
}

async function doMultiplePayment() {
  const order = ['points', 'card', 'transfer', 'check', 'cash'];
  const methods = order.filter(method => SELECTED_METHODS.has(method));
  if (isFactura() && methods.length > 1 && !methods.includes('points')
    && !(parseMonto(PAYMENT_NC_RESUMEN?.credito_aplicable) > 0.005)) {
    const medios = {};
    for (const method of methods) {
      const form = formMap[method]();
      if (!form?.length) throw { status: false, title: 'Pago mixto', message: 'No se encontró el formulario del medio.' };
      medios[method] = serializarMedioFactura(form);
    }
    return $.ajax({
      method: 'POST',
      url: '<?php echo SERVERURL; ?>ajax/addPagoFacturasMixtoAjax.php',
      data: { medios, csrf: $('#modal_pagos_unificado').attr('data-pago-mixto-csrf') },
      dataType: 'json'
    });
  }

  let applied = 0;
  let lastResponse = null;
  for (const method of methods) {
    try {
      const response = await submitFormAjax(formMap[method]());
      if (response?.status !== true) throw response;
      lastResponse = response;
      applied++;
    } catch (error) {
      if (!applied) throw error;
      throw {
        status: false,
        title: 'Cobro registrado parcialmente',
        message: 'Un método ya quedó aplicado. Cierra el cobro y vuelve a abrirlo para consultar el saldo pendiente.',
        partialPayment: true
      };
    }
  }
  return lastResponse;
}

/* ===============================
   RESUMEN Y CONFIRMACIÓN
   =============================== */
function calcularCambioEfectivo() {
  var $f = $('#modal_pagos_unificado #formEfectivoBill');

  if (!$f.length) return;

  var efectivo = getImporteMetodoActual('cash');
  var monto = computeAppliedAmounts().apply.cash;

  CASH_TYPED = efectivo;

  if (isCxC()) {
    CASH_CAMBIO = 0;
    $f.find('#cambio_efectivo').val('0.00');
    return;
  }

  var cambio = Math.max(efectivo - monto, 0);

  CASH_CAMBIO = cambio;

  $f.find('#cambio_efectivo').val(cambio > 0 ? fixed2(cambio) : '');
}

function calcularResumenPagosUnificado() {
  var $m = $('#modal_pagos_unificado');
  var calc = computeAppliedAmounts();
  var totalFactura = calc.totalFactura;
  var amounts = calc.amounts;
  var apply = calc.apply;

  var efectivoRecibido = amounts.cash || 0;
  var cambio = 0;

  if (isFactura() && SELECTED_METHODS.has('cash')) {
    cambio = Math.max(efectivoRecibido - (apply.cash || 0), 0);
  }

  var totalAplicado = 0;

  Array.from(SELECTED_METHODS).forEach(function (m) {
    totalAplicado += apply[m] || 0;
  });

  var diferencia = totalFactura - totalAplicado;

  if (SELECTED_METHODS.has('cash')) {
    $m.find('#formEfectivoBill #cambio_efectivo').val(cambio > 0 ? fixed2(cambio) : '');
  }

  return {
    totalFactura: totalFactura,
    efectivoRecibido: efectivoRecibido,
    efectivoAplicado: apply.cash || 0,
    cambio: cambio,
    transferencia: apply.transfer || 0,
    cheque: apply.check || 0,
    tarjeta: apply.card || 0,
    puntos: apply.points || 0,
    totalAplicado: totalAplicado,
    diferencia: diferencia
  };
}

function syncPaymentConfirm() {
  var $m = $('#modal_pagos_unificado');

  if (!$m.length) return;

  var cliente = $m.find('#customer-name-bill').text().trim() || '—';
  var resumen = calcularResumenPagosUnificado();

  $m.find('#confirm-customer-name').text(cliente);
  $m.find('#confirm-total-amount').text('L. ' + fmtMiles(resumen.totalFactura));
  $m.find('#confirm-print-option').text($m.find('#comprobante_print_switch').is(':checked') ? 'Sí' : 'No');
  $m.find('#confirm-multi-option').text($m.find('#pagos_multiples_switch').is(':checked') ? 'Activado' : 'Desactivado');

  var html = '';

  if (SELECTED_METHODS.has('cash')) {
    html += ''
      + '<div class="confirm-method-row">'
      + '  <span><i class="fas fa-circle text-primary mr-1"></i> Efectivo recibido</span>'
      + '  <strong>L. ' + fmtMiles(resumen.efectivoRecibido) + '</strong>'
      + '</div>';

    if (resumen.cambio > 0) {
      html += ''
        + '<div class="confirm-method-row text-success">'
        + '  <span><i class="fas fa-circle text-success mr-1"></i> Cambio</span>'
        + '  <strong>L. ' + fmtMiles(resumen.cambio) + '</strong>'
        + '</div>';
    }

    html += ''
      + '<div class="confirm-method-row">'
      + '  <span><i class="fas fa-circle text-info mr-1"></i> Efectivo aplicado</span>'
      + '  <strong>L. ' + fmtMiles(resumen.efectivoAplicado) + '</strong>'
      + '</div>';
  }

  if (SELECTED_METHODS.has('card')) {
    html += ''
      + '<div class="confirm-method-row">'
      + '  <span><i class="fas fa-circle text-primary mr-1"></i> Tarjeta</span>'
      + '  <strong>L. ' + fmtMiles(resumen.tarjeta) + '</strong>'
      + '</div>';
  }

  if (SELECTED_METHODS.has('transfer')) {
    html += ''
      + '<div class="confirm-method-row">'
      + (buscarEnPagoUnificado('#medio_transferencia').val() === 'link'
        ? '  <span><i class="fas fa-link text-info mr-1" aria-hidden="true"></i> Link de pago</span>'
        : '  <span><i class="fas fa-exchange-alt text-primary mr-1" aria-hidden="true"></i> Transferencia</span>')
      + '  <strong>L. ' + fmtMiles(resumen.transferencia) + '</strong>'
      + '</div>';
  }

  if (SELECTED_METHODS.has('check')) {
    html += ''
      + '<div class="confirm-method-row">'
      + '  <span><i class="fas fa-circle text-primary mr-1"></i> Cheque</span>'
      + '  <strong>L. ' + fmtMiles(resumen.cheque) + '</strong>'
      + '</div>';
  }

  if (SELECTED_METHODS.has('points')) {
    html += ''
      + '<div class="confirm-method-row">'
      + '  <span><i class="fas fa-circle text-warning mr-1"></i> Puntos</span>'
      + '  <strong>L. ' + fmtMiles(resumen.puntos) + '</strong>'
      + '</div>';
  }

  if (html.trim() === '') {
    html = ''
      + '<div class="confirm-method-row">'
      + '  <span><i class="fas fa-circle text-muted mr-1"></i> Sin método aplicado</span>'
      + '  <strong>L. 0.00</strong>'
      + '</div>';
  }

  $m.find('#confirm-methods-list').html(html);
  $m.find('#confirm-total-apply').text('L. ' + fmtMiles(resumen.totalAplicado));

  var diferenciaAbs = Math.abs(resumen.diferencia);

  $m.find('#confirm-difference').text('L. ' + fmtMiles(diferenciaAbs));

  if (diferenciaAbs <= 0.01) {
    $m.find('#difference-line').removeClass('text-danger').addClass('text-success ok');
  } else {
    $m.find('#difference-line').removeClass('text-success ok').addClass('text-danger');
  }
}

function buildConfirmSummary() {
  cacheAllPaymentForms();
  hydrateSelectedPaymentForms();

  var $m = $('#modal_pagos_unificado');
  var calc = computeAppliedAmounts();

  LAST_APPLIED_AMOUNTS = calc.apply;

  syncPaymentConfirm();

  var canConfirm = false;

  if (isCxC()) {
    canConfirm = calc.sumApplied > 0 && calc.sumApplied <= calc.totalFactura + 0.0001;
  } else {
    canConfirm = Math.abs(calc.sumApplied - calc.totalFactura) <= 0.005
      && Array.from(SELECTED_METHODS).every(metodo => calc.apply[metodo] > 0)
      && (!SELECTED_METHODS.has('cash') || calc.amounts.cash + 0.005 >= calc.apply.cash);
  }

  $m.find('#btnConfirmPay')
    .prop('disabled', !canConfirm || $m.attr('aria-busy') === 'true')
    .off('click.pagoConfirm')
    .on('click.pagoConfirm', function () {
      var $btn = $(this);
      if ($m.attr('aria-busy') === 'true' || $btn.prop('disabled')) return;
      $m.attr('aria-busy','true');
      const liberarCobro = () => $m.removeAttr('aria-busy');
      $btn.prop('disabled', true);

      hydrateSelectedPaymentForms();

      var tipoFinal = isCxC() ? 2 : (isMultiOn() ? 2 : 1);

      buscarEnPagoUnificado('#formEfectivoBill #tipo_factura, #tipo_factura_efectivo').val(tipoFinal);
      buscarEnPagoUnificado('#formTarjetaBill #tipo_factura, #tipo_factura_efectivo').val(tipoFinal);
      buscarEnPagoUnificado('#formTransferenciaBill #tipo_factura, #tipo_factura_efectivo_transferencia').val(tipoFinal);
      buscarEnPagoUnificado('#formChequeBill #tipo_factura, #tipo_factura_efectivo_cheque').val(tipoFinal);
      buscarEnPagoUnificado('#formPuntosBill #tipo_factura, #tipo_factura_efectivo_puntos').val(tipoFinal);

      var printVal = $('#comprobante_print_switch').is(':checked') ? 1 : 0;

      $('.comprobante_print_value').val(printVal);

      ensureAllFacturaIds();

      var applyVal = function (m) {
        return parseFloat(fixed2(LAST_APPLIED_AMOUNTS[m] || 0));
      };

      if (SELECTED_METHODS.has('cash')) {
        syncAmountToForm('cash', applyVal('cash'));
        packCashForSubmit();
      }

      if (SELECTED_METHODS.has('card')) {
        syncAmountToForm('card', applyVal('card'));
        packCardForSubmit();
      }

      if (SELECTED_METHODS.has('transfer')) {
        syncAmountToForm('transfer', applyVal('transfer'));
        packTransferForSubmit();
      }

      if (SELECTED_METHODS.has('check')) {
        syncAmountToForm('check', applyVal('check'));
        packChequeForSubmit();
      }

      if (SELECTED_METHODS.has('points')) {
        syncAmountToForm('points', applyVal('points'));
        packPuntosForSubmit();
      }

      var finishOk = function (resp) {
        if (resp?.status !== true) {
          finishErr(resp);
          return;
        }
        const shareId = CURRENT_FACTURA_ID;
        const offerShare = /\/facturas\/?$/i.test(location.pathname);
        handleServerResponse(resp);
        document.dispatchEvent(new CustomEvent('izzy:pago-confirmado', {detail: {facturaId: shareId}}));
        if(offerShare)window.izzyOfferDocumentShare?.('factura',shareId,'facturas');
      };

      var finishErr = function (resp) {
        const error = resp?.responseJSON ?? resp;
        $btn.prop('disabled', error?.partialPayment === true);

        handleServerResponse(error?.status === false ? error : {
          status: false,
          title: 'Error',
          message: 'No se pudo registrar el pago.'
        });
      };

      if (isMultiOn() && SELECTED_METHODS.size === 2) {
        $('.multiple_pago').val(1);
        hydrateSelectedPaymentForms();

        doMultiplePayment().then(finishOk).catch(finishErr).finally(liberarCobro);
      } else {
        $('.multiple_pago').val(0);

        var only = Array.from(SELECTED_METHODS)[0];
        var $f = formMap[only]();

        $f.find('.comprobante_print_value').val(printVal);
        $f.find('.multiple_pago').val(0);

        Promise.resolve(submitFormAjax($f)).then(finishOk).catch(finishErr).finally(liberarCobro);
      }
    });
}

/* ===============================
   CONFIGURAR FORMULARIOS
   =============================== */
function configurarFormularioEfectivo(facturas_id, tipoPago, monto, origen) {
  var $f = $('#modal_pagos_unificado #formEfectivoBill');

  if ($f[0]) $f[0].reset();

  var m = parseMonto(monto);

  $f.find('#monto_efectivo, #monto_efectivo_efectivo').val(fixed2(m));
  $f.find('#factura_id_efectivo').val(facturas_id);
  $f.find('#tipo_factura, #tipo_factura_efectivo').val(tipoPago);
  $f.find('#origen_pago, #origen_pago_efectivo').val(origen);
  $f.find('#pago_efectivo').prop('disabled', true);
  $f.find('#efectivo_bill').prop('required', true);

  if (isMultiOn() || isCxC()) {
    $f.find('#grupo_cambio_efectivo').hide();
    $f.find('#cambio_efectivo').val('0.00');
  } else {
    $f.find('#grupo_cambio_efectivo').show();
  }

  CASH_TYPED = 0;
  CASH_CAMBIO = 0;

  calcularCambioEfectivo();
}

function configurarFormularioTarjeta(facturas_id, tipoPago, monto, origen) {
  var $f = $('#modal_pagos_unificado #formTarjetaBill');

  if ($f[0]) $f[0].reset();

  ensureCardAmountCxCInput();

  var m = parseMonto(monto);

  $f.find('#monto_efectivo, #monto_efectivo_efectivo_tarjeta').val(fixed2(m));
  $f.find('#importe_tarjeta').val(fixed2(m));
  $f.find('#factura_id_tarjeta').val(facturas_id);
  $f.find('#tipo_factura, #tipo_factura_efectivo').val(tipoPago);
  $f.find('#origen_pago, #origen_pago_efectivo').val(origen);
  $f.find('#pago_tarjeta').prop('disabled', false);
  $f.find('#cr_bill, #exp, #cvcpwd').prop('required', false);

  updateCardAmountVisibility();
}

function configurarFormularioTransferencia(facturas_id, tipoPago, monto, origen) {
  var $f = $('#modal_pagos_unificado #formTransferenciaBill');

  if ($f[0]) $f[0].reset();

  var m = parseMonto(monto);

  $f.find('#monto_efectivo, #monto_efectivo_efectivo').val(fixed2(m));
  $f.find('#factura_id_transferencia').val(facturas_id);
  $f.find('#tipo_factura, #tipo_factura_efectivo_transferencia').val(tipoPago);
  $f.find('#origen_pago, #origen_pago_efectivo').val(origen);
  $f.find('#pago_transferencia').prop('disabled', false);
  $f.find('#importe_transferencia').prop('required', true);

  // Banco opcional
  $f.find('#bk_nm').prop('required', false).removeAttr('required');
  $f.find('#medio_transferencia').trigger('change');
}

$(document).on('change.izzyLinkPago','#medio_transferencia',function () {
  const link = this.value === 'link';
  const form = $(this.form);
  form.find('#bk_nm').closest('.payment-form-group').prop('hidden',link);
  form.find('#bk_nm').prop('disabled',link);
  form.find('#ben_nm').prop('required',link);
  form.find('label[for=ben_nm]').text(link ? 'Referencia del proveedor' : 'Número de Autorización');
  form.find('#ben_nm').siblings('.payment-help-text').text(link
    ? 'Ingresa la referencia después de confirmar el pago en el proveedor.'
    : 'Opcional, pero recomendado para control y auditoría.');
});

function configurarFormularioCheque(facturas_id, tipoPago, monto, origen) {
  var $f = $('#modal_pagos_unificado #formChequeBill');

  if ($f[0]) $f[0].reset();

  var m = parseMonto(monto);

  $f.find('#monto_efectivo, #monto_efectivo_efectivo').val(fixed2(m));
  $f.find('#factura_id_cheque').val(facturas_id);
  $f.find('#tipo_factura, #tipo_factura_efectivo_cheque').val(tipoPago);
  $f.find('#origen_pago, #origen_pago_efectivo').val(origen);
  $f.find('#pago_cheque').prop('disabled', false);
  $f.find('#importe_cheque').prop('required', true);

  // Banco opcional
  $f.find('#bk_nm_chk').prop('required', false).removeAttr('required');
}

function configurarFormularioPuntos(facturas_id, tipoPago, monto, origen) {
  var $f = $('#modal_pagos_unificado #formPuntosBill');

  if ($f[0]) $f[0].reset();

  $f.find('#factura_id_puntos').val(facturas_id);
  $f.find('#tipo_factura, #tipo_factura_efectivo_puntos').val(tipoPago);
  $f.find('#origen_pago, #origen_pago_efectivo').val(origen);
  $f.find('#importe_puntos').val('0');
  $f.find('#puntos_disponibles').val('');
  $f.find('#puntos_uso, #puntos_usar').val('');
  $f.find('#equivalente_puntos').val('');
  $f.find('#pago_puntos').prop('disabled', true);
  $f.find('#puntos_uso').prop('required', true);
}

/* ===============================
   DATOS DEL PAGO
   =============================== */
function extractPagoData(datos) {
  return extractPagoDataRobusto(datos);
}

function extractPagoDataRobusto(datos, totalManual, clienteManual) {
  var cliente = '';
  var total = 0;

  if (typeof clienteManual !== 'undefined' && clienteManual !== null && String(clienteManual).trim() !== '') {
    cliente = String(clienteManual).trim();
  }

  if (typeof totalManual !== 'undefined' && totalManual !== null && parseMonto(totalManual) > 0) {
    total = parseMonto(totalManual);
  }

  if (Array.isArray(datos) && datos.length > 0 && (typeof datos[0] !== 'object' || datos[0] === null)) {
    if (!cliente && typeof datos[0] !== 'undefined') {
      cliente = String(datos[0] || '').trim();
    }

    if (total <= 0) {
      var posicionesPreferidas = [6, 7, 5, 4, 3, 2, 1];

      for (var i = 0; i < posicionesPreferidas.length; i++) {
        var idx = posicionesPreferidas[i];

        if (typeof datos[idx] !== 'undefined' && parseMonto(datos[idx]) > 0) {
          total = parseMonto(datos[idx]);
          break;
        }
      }

      if (total <= 0) {
        var nums = datos
          .map(function (x) {
            return parseMonto(x);
          })
          .filter(function (x) {
            return x > 0;
          });

        if (nums.length) {
          total = nums[nums.length - 1];
        }
      }
    }

    return {
      cliente: cliente || '—',
      total: parseMonto(total)
    };
  }

  var row = datos;

  if (Array.isArray(datos)) {
    row = datos.length > 0 ? datos[0] : {};
  } else if (datos && Array.isArray(datos.data)) {
    row = datos.data.length > 0 ? datos.data[0] : {};
  } else if (datos && Array.isArray(datos.datos)) {
    row = datos.datos.length > 0 ? datos.datos[0] : {};
  } else if (datos && datos.data && typeof datos.data === 'object') {
    row = datos.data;
  } else if (datos && datos.datos && typeof datos.datos === 'object') {
    row = datos.datos;
  } else if (datos && datos.factura && typeof datos.factura === 'object') {
    row = datos.factura;
  } else if (datos && datos.result && typeof datos.result === 'object') {
    row = datos.result;
  }

  row = row || {};

  // editarPagoFacturas.php devuelve [0..6] y, además, credito_nc.
  // PHP serializa esa mezcla como objeto JSON con claves "0", "1", ...,
  // no como arreglo. Rescatamos el nombre y el saldo antes de consultar
  // las propiedades con nombre, sin alterar el contrato existente.
  if (row && typeof row === 'object' && !Array.isArray(row)) {
    if (!cliente && row[0] !== undefined && row[0] !== null) {
      cliente = String(row[0]).trim();
    }

    if (total <= 0 && row[6] !== undefined && row[6] !== null) {
      total = parseMonto(row[6]);
    }
  }

  if (!cliente) {
    cliente =
      row.cliente ||
      row.nombre_cliente ||
      row.clientes_nombre ||
      row.nombre ||
      row.customer ||
      row.customer_name ||
      row.razon_social ||
      row.cliente_nombre ||
      '';
  }

  if (total <= 0) {
    total =
      row.saldo ||
      row.total_pagar ||
      row.total ||
      row.importe ||
      row.total_factura ||
      row.pagar ||
      row.monto ||
      row.valor ||
      0;
  }

  return {
    cliente: cliente || '—',
    total: parseMonto(total)
  };
}

function cargarPuntosClienteAjax(facturas_id) {
  var $m = $('#modal_pagos_unificado');

  $.ajax({
    type: 'POST',
    url: '<?php echo SERVERURL;?>core/programaPuntos/getPuntosCliente.php',
    data: { facturas_id: facturas_id },
    dataType: 'json'
  }).done(function (resp) {
    var $f = $m.find('#formPuntosBill');

    if (!resp || resp.error || resp.success === false) {
      VALOR_POR_PUNTO = 1;
      $f.find('#puntos_disponibles').val('0');
      $f.find('#puntos_uso, #puntos_usar').val('');
      $f.find('#equivalente_puntos').val('');
      $f.find('#importe_puntos').val('0');
      $m.find('#pago_puntos').prop('disabled', true);
      return;
    }

    VALOR_POR_PUNTO = parseFloat(resp.valor_por_punto || 1) || 1;

    var disponibles = parseFloat(resp.puntos_disponibles || 0);
    var montoFactura = parseMonto($m.find('#customer_bill_pay').val());
    var maxPorMonto = Math.floor(montoFactura / VALOR_POR_PUNTO);
    var sugeridos = Math.min(maxPorMonto, Math.floor(disponibles));

    $f.find('#puntos_disponibles').val(fixed2(disponibles));
    $f.find('#puntos_uso, #puntos_usar').attr('placeholder', sugeridos > 0 ? ('Hasta ' + sugeridos + ' pts') : '0');
    $f.find('#equivalente_puntos').val('');
    $f.find('#importe_puntos').val('0');
    $m.find('#pago_puntos').prop('disabled', true);
  }).fail(function () {
    var $f = $m.find('#formPuntosBill');

    VALOR_POR_PUNTO = 1;

    $f.find('#puntos_disponibles').val('0');
    $f.find('#puntos_uso, #puntos_usar').val('');
    $f.find('#equivalente_puntos').val('');
    $f.find('#importe_puntos').val('0');
    $m.find('#pago_puntos').prop('disabled', true);
  });
}

/* ===============================
   RESET
   =============================== */
function limpiarMontosPagoUnificado() {
  var $m = $('#modal_pagos_unificado');

  $m.find('#formEfectivoBill #efectivo_bill').val('');
  $m.find('#formEfectivoBill #cambio_efectivo').val('');

  $m.find('#formTarjetaBill #importe_tarjeta, #formTarjetaBill #importe_tarjeta_cxc_visible').val('');

  if (isCxC()) {
    $m.find('#formTarjetaBill #importe_tarjeta').val('');
    $m.find('#formTarjetaBill #monto_efectivo, #monto_efectivo_efectivo_tarjeta').val('');
  }

  $m.find('#formTransferenciaBill #importe_transferencia').val('');
  $m.find('#formChequeBill #importe_cheque').val('');

  $m.find('#formPuntosBill #puntos_uso').val('');
  $m.find('#formPuntosBill #puntos_usar').val('');
  $m.find('#formPuntosBill #equivalente_puntos').val('');
  $m.find('#formPuntosBill #importe_puntos').val('0');

  syncPaymentConfirm();
}

function resetPaymentCache() {
  PAYMENT_MODAL_CACHE = {
    cliente_pago: '',
    cliente_nombre: '',
    total_pago: '',
    efectivo: {},
    tarjeta: {},
    transferencia: {},
    cheque: {},
    puntos: {}
  };

  window.PAYMENT_MODAL_CACHE = PAYMENT_MODAL_CACHE;
}

function hardResetModalState() {
  var $m = $('#modal_pagos_unificado');

  CURRENT_STEP = 1;
  SELECTED_METHODS = new Set(['cash']);
  LAST_SELECTED = 'cash';

  LAST_APPLIED_AMOUNTS = {
    cash: 0,
    card: 0,
    transfer: 0,
    check: 0,
    points: 0
  };

  CASH_TYPED = 0;
  CASH_CAMBIO = 0;

  CURRENT_FACTURA_ID = null;
  CURRENT_TIPO_PAGO = 1;
  CURRENT_ORIGEN = '';

  PAYMENT_NC_RESUMEN = null;
  PAYMENT_NC_REQUEST_TOKEN++;
  $('#payment_nc_detail_btn').attr('aria-expanded', 'false');

  resetPaymentCache();

  $m.find('#comprobante_print_switch').prop('checked', false).val(0);
  $m.find('#label_print_comprobant').text('No');

  $m.find('#pagos_multiples_switch').prop('checked', false).val(0);
  $m.find('#label_pagos_multiples').text('Desactivado');

  $m.find('.comprobante_print_value').val(0);
  $m.find('.multiple_pago').val(0);

  $m.find('form').each(function () {
    this.reset();
  });

  const $usuariosPago = $m.find(
    '#usuario_efectivo, #usuario_tarjeta, #usuario_transferencia, #usuario_cheque, #usuario_puntos'
  );

  $usuariosPago.val('');

  if ($.fn.select2) {
    $usuariosPago.trigger('change.select2');
  }

  $m.find('input[type="text"], input[type="number"], input[type="tel"]').val('');
  $m.find('#cambio_efectivo').val('0.00');
  $m.find('.RespuestaAjax').empty();

  $m.find('#section_methods').show();
  $m.find('#section_details').hide();
  $m.find('#section_confirm').hide();

  $m.find('.payment-details.payment-step').removeClass('active').hide();

  updateMethodsUI();
  setStepActive(1);
}

/* ==========================================================
   CRÉDITO A FAVOR NC EN MODAL DE PAGO
   ========================================================== */
var PAYMENT_NC_REQUEST_TOKEN = 0;
var PAYMENT_NC_RESUMEN = null;

function paymentNcSetHiddenFields(credito) {
  var $m = $('#modal_pagos_unificado');

  $m.find('#formEfectivoBill, #formTarjetaBill, #formTransferenciaBill, #formChequeBill, #formPuntosBill')
    .each(function () {
      var $f = $(this);

      $f.find('input[name="usar_credito_favor"], input[name="credito_favor_estimado"]').remove();

      $('<input>', {
        type: 'hidden',
        name: 'usar_credito_favor',
        value: credito > 0.005 ? '1' : '0'
      }).appendTo($f);

      $('<input>', {
        type: 'hidden',
        name: 'credito_favor_estimado',
        value: fixed2(credito)
      }).appendTo($f);
    });
}

function paymentNcRender(resumen) {
  var $m = $('#modal_pagos_unificado');
  var $box = $m.find('#payment_nc_credit_box');

  if (!$box.length) return;

  resumen = resumen || {};
  PAYMENT_NC_RESUMEN = resumen;

  var totalOriginal = parseMonto(resumen.saldo_base);
  if (totalOriginal <= 0) {
    totalOriginal = parseMonto(resumen.total_factura);
  }

  var credito = parseMonto(resumen.credito_aplicable);
  var totalCobrar = parseMonto(resumen.total_cobrar);
  var cantidad = parseInt(resumen.cantidad_notas || 0, 10) || 0;
  var notas = Array.isArray(resumen.notas) ? resumen.notas : [];

  $box.find('#payment_nc_factura_valor').text('L. ' + fmtMiles(totalOriginal));
  $box.find('#payment_nc_credito_valor').text(
    credito > 0.005 ? '- L. ' + fmtMiles(credito) : 'L. 0.00'
  );
  $box.find('#payment_nc_total_valor').text('L. ' + fmtMiles(totalCobrar));
  $box.find('#payment_nc_count').text(cantidad);

  var $btn = $box.find('#payment_nc_detail_btn');
  $btn
    .prop('disabled', cantidad === 0)
    .attr('aria-expanded', 'false')
    .toggleClass('is-empty', cantidad === 0)
    .toggleClass('has-credit', cantidad > 0);

  // El detalle de NC se presenta en un modal independiente.

  paymentNcSetHiddenFields(credito);

  // El resto del flujo global debe trabajar con el neto después de NC.
  $m.find('#customer_bill_pay').val(fixed2(totalCobrar));
  $m.find('#bill-pay').text('L. ' + fmtMiles(totalCobrar));
  $m.find('#payment_pay_label').text(credito > 0.005 ? 'Pagar después de NC:' : 'Pagar:');
  $m.data('totalPago', totalCobrar);

  configurarFormularioEfectivo(
    CURRENT_FACTURA_ID,
    CURRENT_TIPO_PAGO,
    totalCobrar,
    CURRENT_ORIGEN
  );
  configurarFormularioTarjeta(
    CURRENT_FACTURA_ID,
    CURRENT_TIPO_PAGO,
    totalCobrar,
    CURRENT_ORIGEN
  );
  configurarFormularioTransferencia(
    CURRENT_FACTURA_ID,
    CURRENT_TIPO_PAGO,
    totalCobrar,
    CURRENT_ORIGEN
  );
  configurarFormularioCheque(
    CURRENT_FACTURA_ID,
    CURRENT_TIPO_PAGO,
    totalCobrar,
    CURRENT_ORIGEN
  );
  configurarFormularioPuntos(
    CURRENT_FACTURA_ID,
    CURRENT_TIPO_PAGO,
    totalCobrar,
    CURRENT_ORIGEN
  );

  paymentNcSetHiddenFields(credito);
  limpiarMontosPagoUnificado();
  updateCardAmountVisibility();
  cacheAllPaymentForms();
  syncPaymentConfirm();

  $box.removeClass('is-loading');
}

function paymentNcReset(total) {
  var $m = $('#modal_pagos_unificado');
  var $box = $m.find('#payment_nc_credit_box');

  PAYMENT_NC_RESUMEN = null;

  if (!$box.length) return;

  var monto = parseMonto(total);

  $box.addClass('is-loading');
  $m.find('#payment_pay_label').text('Pagar:');
  $box.find('#payment_nc_factura_valor').text('L. ' + fmtMiles(monto));
  $box.find('#payment_nc_credito_valor').text('Consultando...');
  $box.find('#payment_nc_total_valor').text('L. ' + fmtMiles(monto));
  $box.find('#payment_nc_count').text('0');
  $box.find('#payment_nc_detail_btn').prop('disabled', true).attr('aria-expanded', 'false');

  paymentNcSetHiddenFields(0);
}

function cargarCreditoFavorPago(facturas_id, totalOriginal) {
  paymentNcReset(totalOriginal);
  var token = ++PAYMENT_NC_REQUEST_TOKEN;

  $.ajax({
    type: 'POST',
    url: '<?php echo SERVERURL;?>core/notaCredito/listarNotasCreditoFactura.php',
    dataType: 'json',
    data: {
      modo: 'credito_favor_pago',
      facturas_id: facturas_id
    }
  }).done(function (resp) {
    if (token !== PAYMENT_NC_REQUEST_TOKEN || CURRENT_FACTURA_ID != facturas_id) {
      return;
    }

    if (!resp || resp.success !== true || !resp.data) {
      paymentNcRender({
        total_factura: totalOriginal,
        saldo_base: totalOriginal,
        credito_aplicable: 0,
        total_cobrar: totalOriginal,
        cantidad_notas: 0,
        notas: []
      });

      showNotify(
        'warning',
        'Crédito a favor',
        (resp && resp.message)
          ? resp.message
          : 'No se pudo obtener el saldo de Nota de Crédito del cliente.'
      );
      return;
    }

    paymentNcRender(resp.data);
  }).fail(function () {
    if (token !== PAYMENT_NC_REQUEST_TOKEN || CURRENT_FACTURA_ID != facturas_id) {
      return;
    }

    paymentNcRender({
      total_factura: totalOriginal,
      saldo_base: totalOriginal,
      credito_aplicable: 0,
      total_cobrar: totalOriginal,
      cantidad_notas: 0,
      notas: []
    });

    showNotify(
      'warning',
      'Crédito a favor',
      'No se pudo consultar el saldo a favor de Notas de Crédito. El pago continuará sin aplicar crédito.'
    );
  });
}

function paymentNcHistoryHtml(resumen) {
  resumen = resumen || {};

  var notas = Array.isArray(resumen.notas) ? resumen.notas : [];
  var html = '';

  notas.forEach(function (nota) {
    var aplicar = parseMonto(nota.aplicar);
    if (aplicar <= 0.005) return;

    var numeroNc = $('<div>').text(
      nota.numero || ('NC #' + nota.nota_credito_id)
    ).html();

    var facturaOrigen = $('<div>').text(
      nota.factura_origen_numero || ('#' + (nota.factura_origen_id || ''))
    ).html();

    var fechaOrigen = $('<div>').text(
      nota.factura_origen_fecha || nota.fecha || ''
    ).html();

    var motivo = $('<div>').text(nota.motivo || '').html();
    var facturaId = parseInt(nota.factura_origen_id || 0, 10) || 0;

    html += ''
      + '<article class="payment-nc-history-item">'
      +   '<div class="payment-nc-history-item-main">'
      +     '<div class="payment-nc-history-item-title">'
      +       '<i class="fas fa-receipt"></i>'
      +       '<strong>' + numeroNc + '</strong>'
      +     '</div>'
      +     '<div class="payment-nc-history-origin">'
      +       '<span><i class="fas fa-file-invoice"></i>Factura origen: <strong>' + facturaOrigen + '</strong></span>'
      +       (fechaOrigen ? '<span><i class="far fa-calendar-alt"></i>' + fechaOrigen + '</span>' : '')
      +     '</div>'
      +     (motivo ? '<div class="payment-nc-history-motive">' + motivo + '</div>' : '')
      +     (facturaId > 0
              ? '<button type="button" class="btn btn-sm payment-nc-origin-btn js-payment-nc-view-origin" data-factura-id="' + facturaId + '"><i class="fas fa-eye mr-1"></i>Ver factura origen</button>'
              : '')
      +   '</div>'
      +   '<div class="payment-nc-history-values">'
      +     '<div><span>Crédito generado</span><strong>L. ' + fmtMiles(parseMonto(nota.credito_favor)) + '</strong></div>'
      +     '<div><span>Saldo disponible</span><strong>L. ' + fmtMiles(parseMonto(nota.disponible)) + '</strong></div>'
      +     '<div class="apply"><span>Aplicar ahora</span><strong>- L. ' + fmtMiles(aplicar) + '</strong></div>'
      +   '</div>'
      + '</article>';
  });

  if (!html) {
    html = '<div class="payment-nc-history-empty"><i class="fas fa-info-circle mr-1"></i>No hay Nota de Crédito disponible para aplicar.</div>';
  }

  return html;
}

function openPaymentNcHistoryModal() {
  var resumen = PAYMENT_NC_RESUMEN || {};
  var cantidad = parseInt(resumen.cantidad_notas || 0, 10) || 0;

  if (cantidad <= 0) return;

  var $modal = $('#modal_detalle_credito_nc_pago');

  // Mantener el modal de detalle fuera de cualquier stacking context
  // del modal principal y siempre por encima de éste.
  if (!$modal.parent().is('body')) {
    $modal.appendTo(document.body);
  }

  $modal.find('#payment_nc_history_invoice').text(
    'L. ' + fmtMiles(parseMonto(resumen.saldo_base || resumen.total_factura))
  );
  $modal.find('#payment_nc_history_credit').text(
    '- L. ' + fmtMiles(parseMonto(resumen.credito_aplicable))
  );
  $modal.find('#payment_nc_history_total').text(
    'L. ' + fmtMiles(parseMonto(resumen.total_cobrar))
  );
  $modal.find('#payment_nc_history_list').html(
    paymentNcHistoryHtml(resumen)
  );

  $modal
    .off('shown.bs.modal.paymentNcLayer')
    .on('shown.bs.modal.paymentNcLayer', function () {
      $(this).css('z-index', '12050');

      var $backdrop = $('.modal-backdrop').last();
      $backdrop
        .addClass('payment-nc-history-backdrop')
        .css('z-index', '12040');
    })
    .modal({
      show: true,
      keyboard: false,
      backdrop: 'static'
    });
}

$(document)
  .off('click.paymentNcDetail', '#payment_nc_detail_btn')
  .on('click.paymentNcDetail', '#payment_nc_detail_btn', function () {
    if ($(this).prop('disabled')) return;
    openPaymentNcHistoryModal();
  })
  .off('click.paymentNcOrigin', '.js-payment-nc-view-origin')
  .on('click.paymentNcOrigin', '.js-payment-nc-view-origin', function () {
    var facturaId = parseInt($(this).data('factura-id') || 0, 10) || 0;

    if (facturaId > 0 && typeof printBill === 'function') {
      printBill(facturaId, 0);
    }
  });

$('#modal_detalle_credito_nc_pago')
  .off('hidden.bs.modal.paymentNcHistory')
  .on('hidden.bs.modal.paymentNcHistory', function () {
    if ($('#modal_pagos_unificado').hasClass('show')) {
      $('body').addClass('modal-open');
    }
  });


$('#modal_pagos_unificado')
  .off('hide.bs.modal.paymentNcCleanup')
  .on('hide.bs.modal.paymentNcCleanup', function () {
    var $detalleNc = $('#modal_detalle_credito_nc_pago');

    if ($detalleNc.hasClass('show')) {
      $detalleNc.modal('hide');
    }
  });


/* ===============================
   FUNCIÓN GLOBAL PARA ABRIR MODAL
   =============================== */
function pago(facturas_id, tipoPago, origen, totalManual, clienteManual) {
  var $m = $('#modal_pagos_unificado');
  var url = '<?php echo SERVERURL;?>core/editarPagoFacturas.php';

  hardResetModalState();

  CURRENT_FACTURA_ID = facturas_id;
  CURRENT_TIPO_PAGO = typeof tipoPago === 'undefined' || tipoPago === null ? 1 : tipoPago;
  CURRENT_ORIGEN = origen || '';

  if (typeof getCollaboradoresModalPagoFacturas === 'function') {
    getCollaboradoresModalPagoFacturas();
  }

  if (typeof getBanco === 'function') {
    getBanco();
  }

  $.ajax({
    type: 'POST',
    url: url,
    data: { facturas_id: facturas_id },
    dataType: 'json'
  }).done(function (datos) {
    var info = extractPagoDataRobusto(datos, totalManual, clienteManual);
    var cliente = info.cliente || '—';
    var total = parseMonto(info.total);

    $m.find('#customer-name-bill').text(cliente);
    $m.find('#customer_bill_pay').val(fixed2(total));
    $m.find('#bill-pay').text('L. ' + fmtMiles(total));

    $m.data('clientePago', cliente);
    $m.data('totalPago', total);

    configurarFormularioEfectivo(facturas_id, CURRENT_TIPO_PAGO, total, CURRENT_ORIGEN);
    configurarFormularioTarjeta(facturas_id, CURRENT_TIPO_PAGO, total, CURRENT_ORIGEN);
    configurarFormularioTransferencia(facturas_id, CURRENT_TIPO_PAGO, total, CURRENT_ORIGEN);
    configurarFormularioCheque(facturas_id, CURRENT_TIPO_PAGO, total, CURRENT_ORIGEN);
    configurarFormularioPuntos(facturas_id, CURRENT_TIPO_PAGO, total, CURRENT_ORIGEN);

    limpiarMontosPagoUnificado();

    if (datos && datos.credito_nc && typeof datos.credito_nc === 'object') {
      paymentNcRender(datos.credito_nc);
    } else {
      cargarCreditoFavorPago(facturas_id, total);
    }

    goToStep(1);

    $m.modal({
      show: true,
      keyboard: false,
      backdrop: 'static'
    });

    $m.off('keydown.blockEsc').on('keydown.blockEsc', function (e) {
      if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
      }
    });

    $m.off('click.stopBackdrop').on('click.stopBackdrop', function (e) {
      if ($(e.target).is('.modal')) {
        e.preventDefault();
        e.stopPropagation();
      }
    });

    try {
      var modalData = $m.data('bs.modal');

      if (modalData && modalData._config) {
        modalData._config.backdrop = 'static';
        modalData._config.keyboard = false;
      }
    } catch (_) {}

    if ($.fn.select2) {
      setTimeout(function () {
        $m.find('select').trigger('change.select2');
      }, 250);
    }

    setTimeout(function () {
      updateCardAmountVisibility();
      cacheAllPaymentForms();
      syncPaymentConfirm();
    }, 300);

  }).fail(function (xhr) {
    showNotify('error', 'Error', 'No se pudo cargar la información del pago.');

    handleServerResponse({
      status: false,
      title: 'Error',
      message: 'No se pudieron cargar los datos del pago.'
    });
  });
}

window.pago = pago;

/* ===============================
   EVENTOS
   =============================== */
function initPagoUnificado() {
  var $m = $('#modal_pagos_unificado');

  if (!$m.length) return;

  if ($m.data('pago-unificado-init') === 1) return;

  $m.data('pago-unificado-init', 1);

  ensureCardAmountCxCInput();

  $m.find('[data-toggle="tooltip"]').tooltip();

  if (!$('#payment-button-styles').length) {
    var buttonStyles = ''
      + '<style id="payment-button-styles">'
      + '.payment-btn{position:relative;overflow:hidden;transition:all .3s ease;transform:translateY(0px);}'
      + '.payment-btn:hover{transform:translateY(-2px);box-shadow:0 4px 15px rgba(0,0,0,.2);}'
      + '.payment-btn:active{transform:translateY(0px);transition:all .1s ease;}'
      + '.payment-btn::before{content:"";position:absolute;top:50%;left:50%;width:0;height:0;background:rgba(255,255,255,.3);border-radius:50%;transform:translate(-50%,-50%);transition:width .6s,height .6s;}'
      + '.payment-btn:active::before{width:300px;height:300px;}'
      + '.payment-btn-prev{background:#76501d;border:none;color:white;}'
      + '.payment-btn-next{background:#0069c7;border:none;color:white;}'
      + '.payment-btn-close{background:#435970;border:none;color:white;}'
      + '.confirm-submit-btn{background:#087d45;border:none;}'
      + '.focus-field{border-color:#007bff!important;box-shadow:0 0 0 .2rem rgba(0,123,255,.25)!important;}'
      + '.error-field{border-color:#dc3545!important;box-shadow:0 0 0 .2rem rgba(220,53,69,.25)!important;}'
      + '.confirm-method-row{display:flex;justify-content:space-between;align-items:center;padding:10px 14px;border-bottom:1px dashed #dbe5ef;gap:12px;}'
      + '.confirm-method-row:last-child{border-bottom:0;}'
      + '.confirm-method-row strong{white-space:nowrap;}'
      + '</style>';

    $('head').append(buttonStyles);
  }

  // Focus automático en el campo importe_tarjeta cuando es CxC y se entra al step 2
  $('#modal_pagos_unificado').off('focus.tarjetaCxC').on('focus.tarjetaCxC', function() {
    if (CURRENT_STEP === 2 && SELECTED_METHODS.has('card') && isCxC()) {
      setTimeout(function() {
        var $campo = $('#importe_tarjeta');
        if ($campo.length && $campo.is(':visible')) {
          $campo.focus();
        }
      }, 200);
    }
  });

  $m.off('click.pagoMethods keypress.pagoMethods', '#paymentMethodsGrid .method-card')
    .on('click.pagoMethods keypress.pagoMethods', '#paymentMethodsGrid .method-card', function (e) {
      if (e.type === 'click' || (e.type === 'keypress' && (e.which === 13 || e.which === 32))) {
        var method = $(this).data('method');

        toggleMethod(method);

        if (CURRENT_STEP === 2) {
          setTimeout(async function () {
            await focusFirstFieldFor(method);
          }, 120);
        }
      }
    });

  $m.find('#btnPrev').off('click.pagoPrev').on('click.pagoPrev', function () {
    cacheAllPaymentForms();

    if (CURRENT_STEP === 2) {
      goToStep(1);
    } else if (CURRENT_STEP === 3) {
      goToStep(2);
    }
  });

  $m.find('#btnNext').off('click.pagoNext').on('click.pagoNext', function () {
    cacheAllPaymentForms();

    if (CURRENT_STEP === 1) {
      if (SELECTED_METHODS.size === 0) {
        notifyPago('warning', 'Atención', 'Selecciona al menos un método.');
        return;
      }

      // IMPORTANTE: del step 1 al 2 NO se validan importes.
      goToStep(2);
      return;
    }

    if (CURRENT_STEP === 2) {
      if (!validateBeforeConfirm()) {
        return;
      }

      goToStep(3);
      setTimeout(syncPaymentConfirm, 100);
    }
  });

  if ($.fn.inputmask) {
    $m.find('#formTarjetaBill #cr_bill').inputmask('9999', {
      placeholder: '',
      clearIncomplete: false,
      greedy: false,
      showMaskOnHover: false,
      showMaskOnFocus: false
    });

    $m.find('#formTarjetaBill #exp').inputmask('99/99', {
      placeholder: '',
      clearIncomplete: false,
      greedy: false,
      showMaskOnHover: false,
      showMaskOnFocus: false
    });

    $m.find('#formTarjetaBill #cvcpwd').inputmask('999999', {
      placeholder: '',
      clearIncomplete: false,
      greedy: false,
      showMaskOnHover: false,
      showMaskOnFocus: false
    });
  }

  $m.off('change.pagoPrint', '#comprobante_print_switch')
    .on('change.pagoPrint', '#comprobante_print_switch', function () {
      var on = $(this).is(':checked');

      $(this).val(on ? 1 : 0);

      $m.find('.comprobante_print_value').val(on ? 1 : 0);
      $m.find('#label_print_comprobant').text(on ? 'Sí' : 'No');

      cacheAllPaymentForms();
      syncPaymentConfirm();
    });

  $m.off('change.pagoMulti', '#pagos_multiples_switch')
    .on('change.pagoMulti', '#pagos_multiples_switch', function () {
      var on = $(this).is(':checked');

      $(this).val(on ? 1 : 0);

      $m.find('.multiple_pago').val(on ? 1 : 0);
      $m.find('#label_pagos_multiples').text(on ? 'Activado' : 'Desactivado');

      var tipo = isCxC() ? 2 : (on ? 2 : 1);

      buscarEnPagoUnificado('#formEfectivoBill #tipo_factura, #tipo_factura_efectivo').val(tipo);
      buscarEnPagoUnificado('#formTarjetaBill #tipo_factura, #tipo_factura_efectivo').val(tipo);
      buscarEnPagoUnificado('#formTransferenciaBill #tipo_factura, #tipo_factura_efectivo_transferencia').val(tipo);
      buscarEnPagoUnificado('#formChequeBill #tipo_factura, #tipo_factura_efectivo_cheque').val(tipo);
      buscarEnPagoUnificado('#formPuntosBill #tipo_factura, #tipo_factura_efectivo_puntos').val(tipo);

      if (!on && SELECTED_METHODS.size > 1) {
        var keep = LAST_SELECTED && SELECTED_METHODS.has(LAST_SELECTED)
          ? LAST_SELECTED
          : Array.from(SELECTED_METHODS)[0];

        SELECTED_METHODS = new Set([keep]);
      }

      updateMethodsUI();

      if (CURRENT_STEP === 2) {
        showDetailsForSelected();
      }

      cacheAllPaymentForms();
      syncPaymentConfirm();
    });

  $m.off('input.pagoMoney', '#formEfectivoBill #efectivo_bill, #formTransferenciaBill #importe_transferencia, #formChequeBill #importe_cheque, #formTarjetaBill #importe_tarjeta, #formTarjetaBill #importe_tarjeta_cxc_visible')
    .on('input.pagoMoney', '#formEfectivoBill #efectivo_bill, #formTransferenciaBill #importe_transferencia, #formChequeBill #importe_cheque, #formTarjetaBill #importe_tarjeta, #formTarjetaBill #importe_tarjeta_cxc_visible', function (e) {
      var cur = e.target.selectionStart;
      var orig = $(this).val();
      var clean = normalizarMontoEntrada(orig);

      $(this).val(clean);

      try {
        e.target.setSelectionRange(cur + (clean.length - orig.length), cur + (clean.length - orig.length));
      } catch (_) {}

      if ($(this).attr('id') === 'efectivo_bill') {
        calcularCambioEfectivo();
      }

      if ($(this).attr('id') === 'importe_tarjeta_cxc_visible') {
        buscarEnPagoUnificado('#formTarjetaBill #importe_tarjeta').val(clean);
        buscarEnPagoUnificado('#formTarjetaBill #monto_efectivo, #monto_efectivo_efectivo_tarjeta').val(clean);
      }

      cachePaymentForm($(this).closest('form'));
      syncPaymentConfirm();
    });

  // Eventos para formatear el campo importe_tarjeta
  $('#modal_pagos_unificado').off('input.pagoTarjetaFormat blur.pagoTarjetaFormat', '#importe_tarjeta')
    .on('input.pagoTarjetaFormat', '#importe_tarjeta', function(e) {
      var cur = e.target.selectionStart;
      var orig = $(this).val();
      var clean = normalizarMontoEntrada(orig);
      $(this).val(clean);
      try {
        e.target.setSelectionRange(cur + (clean.length - orig.length), cur + (clean.length - orig.length));
      } catch(_) {}
      calcularCambioEfectivo();
      syncPaymentConfirm();
    })
    .on('blur.pagoTarjetaFormat', '#importe_tarjeta', function() {
      var v = $(this).val();
      if (v) {
        $(this).val(fixed2Seguro(v));
      }
      calcularCambioEfectivo();
      syncPaymentConfirm();
    });

  $m.off('blur.pagoMoney', '#formEfectivoBill #efectivo_bill, #formTransferenciaBill #importe_transferencia, #formChequeBill #importe_cheque, #formTarjetaBill #importe_tarjeta, #formTarjetaBill #importe_tarjeta_cxc_visible')
    .on('blur.pagoMoney', '#formEfectivoBill #efectivo_bill, #formTransferenciaBill #importe_transferencia, #formChequeBill #importe_cheque, #formTarjetaBill #importe_tarjeta, #formTarjetaBill #importe_tarjeta_cxc_visible', function () {
      var v = $(this).val();

      if (v) {
        $(this).val(fixed2(v));
      }

      if ($(this).attr('id') === 'efectivo_bill') {
        calcularCambioEfectivo();
      }

      if ($(this).attr('id') === 'importe_tarjeta_cxc_visible') {
        buscarEnPagoUnificado('#formTarjetaBill #importe_tarjeta').val($(this).val());
        buscarEnPagoUnificado('#formTarjetaBill #monto_efectivo, #monto_efectivo_efectivo_tarjeta').val($(this).val());
      }

      cachePaymentForm($(this).closest('form'));
      syncPaymentConfirm();
    });

  $m.off('input.pagoPuntos', '#formPuntosBill #puntos_uso, #formPuntosBill #puntos_usar')
    .on('input.pagoPuntos', '#formPuntosBill #puntos_uso, #formPuntosBill #puntos_usar', function () {
      var val = (this.value || '').replace(/[^\d]/g, '');

      this.value = val;

      var pts = parseInt(val || '0', 10);
      var disp = parseFloat(($m.find('#formPuntosBill #puntos_disponibles').val() || '0').replace(',', '.')) || 0;
      var monto = parseMonto($m.find('#customer_bill_pay').val());

      var ptsCap = Math.max(0, Math.min(pts, Math.floor(disp)));

      if (ptsCap !== pts) {
        this.value = String(ptsCap);
      }

      var eq = Math.min(ptsCap * VALOR_POR_PUNTO, monto);

      $m.find('#formPuntosBill #puntos_uso').val(ptsCap ? String(ptsCap) : '');
      $m.find('#formPuntosBill #puntos_usar').val(ptsCap ? String(ptsCap) : '');
      $m.find('#formPuntosBill #equivalente_puntos').val(eq > 0 ? fixed2(eq) : '');
      $m.find('#formPuntosBill #importe_puntos').val(fixed2(eq));
      $m.find('#pago_puntos').prop('disabled', !(eq > 0));

      cachePaymentForm($(this).closest('form'));
      syncPaymentConfirm();
    });

  $m.off('submit.pagoAjax', '.FormularioAjax')
    .on('submit.pagoAjax', '.FormularioAjax', function (e) {
      e.preventDefault();
      return false;
    });

  $m.off('shown.bs.modal.pago').on('shown.bs.modal.pago', function () {
    setTimeout(function () {
      $('#paymentMethodsGrid .method-card.default-focus').focus();
      updateCardAmountVisibility();
      syncPaymentConfirm();
    }, 220);
  });

  $m.off('hidden.bs.modal.pago').on('hidden.bs.modal.pago', function () {
    hardResetModalState();
  });

  $m.off('focus.pagoInputs', 'input[type="text"], input[type="number"], input[type="tel"], input[type="password"]')
    .on('focus.pagoInputs', 'input[type="text"], input[type="number"], input[type="tel"], input[type="password"]', function () {
      if (CURRENT_STEP === 2) {
        $(this).addClass('focus-field');
      }
    });

  $m.off('blur.pagoInputs', 'input[type="text"], input[type="number"], input[type="tel"], input[type="password"]')
    .on('blur.pagoInputs', 'input[type="text"], input[type="number"], input[type="tel"], input[type="password"]', function () {
      $(this).removeClass('focus-field');
    });

  $(document)
    .off('input.paymentCache change.paymentCache', '#modal_pagos_unificado input, #modal_pagos_unificado select, #modal_pagos_unificado textarea')
    .on('input.paymentCache change.paymentCache', '#modal_pagos_unificado input, #modal_pagos_unificado select, #modal_pagos_unificado textarea', function () {
      cachePaymentForm($(this).closest('form'));
    });

  $(document)
    .off('click.paymentCache', '#modal_pagos_unificado .dropdown-menu .dropdown-item, #modal_pagos_unificado .dropdown-menu li')
    .on('click.paymentCache', '#modal_pagos_unificado .dropdown-menu .dropdown-item, #modal_pagos_unificado .dropdown-menu li', function () {
      var $form = $(this).closest('form');

      setTimeout(function () {
        cachePaymentForm($form);
      }, 80);
    });

  updateMethodsUI();
}

/* Inicializar sin usar $(document).ready directo */
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', initPagoUnificado);
} else {
  initPagoUnificado();
}

/* FIN NUEVO PAGO */

// Función para obtener los colaboradores
function getCollaboradoresModalPagoFacturas() {
    /*
     * Los usuarios de los métodos de pago son OPCIONALES.
     * Deben iniciar en blanco: si el usuario no selecciona a nadie,
     * el backend conserva el flujo existente y usa el usuario de la sesión.
     */
    const $selects = $(
        '#modal_pagos #usuario_efectivo, ' +
        '#modal_pagos #usuario_tarjeta, ' +
        '#modal_pagos #usuario_pago_mixto, ' +
        '#modal_pagos #usuario_transferencia, ' +
        '#modal_pagos #usuario_cheque, ' +
        '#modal_pagos_unificado #usuario_efectivo, ' +
        '#modal_pagos_unificado #usuario_tarjeta, ' +
        '#modal_pagos_unificado #usuario_transferencia, ' +
        '#modal_pagos_unificado #usuario_cheque, ' +
        '#modal_pagos_unificado #usuario_puntos'
    );

    function prepararSelectUsuarioVacio($select) {
        $select.empty();
        $select.append($('<option>', { value: '', text: '' }));
        $select.val('');
    }

    function refrescarSelectUsuario($select) {
        if (typeof izzyInitSelect2 === 'function') {
            izzyInitSelect2($select);
        }

        if ($.fn.select2) {
            $select.trigger('change.select2');
        }
    }

    /* Limpieza inmediata para que nunca quede un usuario anterior visible. */
    $selects.each(function() {
        const $select = $(this);
        prepararSelectUsuarioVacio($select);
        refrescarSelectUsuario($select);
    });

    $.ajax({
        url: '<?php echo SERVERURL; ?>core/getColaboradores.php',
        type: 'POST',
        dataType: 'json',
        success: function(response) {
            const usuarios = response && response.success && Array.isArray(response.data)
                ? response.data
                : [];

            $selects.each(function() {
                const $select = $(this);
                prepararSelectUsuarioVacio($select);

                usuarios.forEach(function(user) {
                    const userId = user.colaboradores_id || user.users_id || user.usuario_id || user.id || '';
                    const userNombre = user.nombre || user.colaborador || user.usuario || user.name || '';

                    if (userId === '' || userNombre === '') {
                        return;
                    }

                    const $option = $('<option>', {
                        value: String(userId),
                        text: String(userNombre)
                    });

                    if (user.identidad) {
                        $option.attr('data-subtext', String(user.identidad));
                    }

                    $select.append($option);
                });

                if (!usuarios.length) {
                    $select.append(
                        $('<option>', {
                            value: '',
                            text: 'No hay usuarios disponibles',
                            disabled: true
                        })
                    );
                }

                /* Nunca seleccionar automáticamente el primer usuario. */
                $select.val('');
                refrescarSelectUsuario($select);
            });
        },
        error: function() {
            showNotify('error', 'Error', 'No se pudieron cargar los usuarios');

            $selects.each(function() {
                const $select = $(this);
                prepararSelectUsuarioVacio($select);
                $select.append(
                    $('<option>', {
                        value: '',
                        text: 'Error al cargar usuarios',
                        disabled: true
                    })
                );
                $select.val('');
                refrescarSelectUsuario($select);
            });
        }
    });
}

// Función para obtener los bancos
function getBanco() {
    $.ajax({
        url: '<?php echo SERVERURL; ?>core/getBanco.php',
        type: 'POST',
        dataType: 'json',
        success: function(response) {
            const $selects = $('#formTransferenciaBill #bk_nm, #formChequeBill #bk_nm_chk');
            $selects.empty();

            if (response.success && response.data && response.data.length) {
                response.data.forEach(function(banco) {
                    const bancoId = banco.bancos_id || banco.banco_id || banco.id || banco.cuentas_id || '';
                    const bancoNombre = banco.nombre || banco.banco || banco.descripcion || '';

                    if (bancoId !== '' && bancoNombre !== '') {
                        $selects.append(
                            '<option value="' + bancoId + '">' + bancoNombre + '</option>'
                        );
                    }
                });
            }

            if ($selects.find('option').length === 0) {
                $selects.append('<option value="">No hay bancos disponibles</option>');
            }

            $selects.trigger('change.select2');
        },
        error: function() {
            showNotify("error", "Error", "No se pudieron cargar los bancos");
        }
    });
}
// FIN MODAL REGISTRAR PAGO FACTURACIÓN CLIENTES
  
//INICIO ABONO CXC
$(document).ready(function() {
    $("#ver_abono_cxc").on('shown.bs.modal', function() {
        $(this).find('#formulario_ver_abono_cxc #buscar').focus();
    });
});

var listar_AbonosCXC = function() {
    var factura_id = $("#formulario_ver_abono_cxc #abono_facturas_id").val();

    var table_cuentas_por_cobrar_clientes = $("#table-modal-abonos").DataTable({
        "destroy": true,
        "processing": true,
        "deferRender": true,
        "searchDelay": 350,
        "ajax": {
            "method": "POST",
            "url": "<?php echo SERVERURL;?>core/getAbonosCXC.php",
            "data": {
                "factura_id": factura_id
            },
            "timeout": 30000
        },
        "columns": [{
                "data": "fecha"
            },
            {
                "data": "tipo_pago"
            },
            {
                "data": "descripcion"
            },
            {
                "data": "abono"
            },
            {
                "data": "usuario"
            },
        ],
        "pageLength": 10,
        "lengthMenu": lengthMenu10,
        "stateSave": true,
        "bDestroy": true,
        "language": idioma_español,
        "dom": dom,
        "columnDefs": [{
                width: "20%",
                targets: 0
            },
            {
                width: "15%",
                targets: 1
            },
            {
                width: "25%",
                targets: 2
            },
            {
                width: "15%",
                targets: 3
            },
            {
                width: "25%",
                targets: 4
            }
        ],
        "fnRowCallback": function(nRow, res, iDisplayIndex, iDisplayIndexFull) {
            $('#ver_abono_cxcTitle').html('Factura: ' + res['no_factura'] + ' Cliente: ' + res[
                'cliente'] + ' Total Factura: L. ' + res['importe'])
            $('#total-footer-modal-cxc').html('L. ' + res['total'])
        },
        "buttons": [{
                text: '<i class="fas fa-sync-alt fa-lg"></i> Actualizar',
                titleAttr: 'Actualizar Abonos',
                className: 'table_actualizar btn btn-secondary ocultar',
                action: function() {
                    listar_AbonosCXC();
                }
            },
            {
                extend: 'excelHtml5',
                text: '<i class="fas fa-file-excel fa-lg"></i> Excel',
                titleAttr: 'Excel',
                title: 'Reporte de Abonos Cuentas por Cobrar Clientes',
                messageTop: 'Factura: ' + getNumeroFactura(factura_id) + ' ' + getNombreClienteFactura(
                    factura_id) + ' Total Factura: L. ' + getImporteFacturas(factura_id),
                messageBottom: 'Fecha de Reporte: ' + convertDateFormat(today()),
                className: 'table_reportes btn btn-success ocultar'
            },
            {
                extend: 'pdf',
                text: '<i class="fas fa-file-pdf fa-lg"></i> PDF',
                titleAttr: 'PDF',
                title: 'Reporte de Abonos Cuentas por Cobrar Clientes',
                messageTop: 'Factura: ' + getNumeroFactura(factura_id) + ' ' + getNombreClienteFactura(
                    factura_id) + ' Total Factura: L. ' + getImporteFacturas(factura_id),
                messageBottom: 'Fecha de Reporte: ' + convertDateFormat(today()),
                className: 'table_reportes btn btn-danger ocultar',
                customize: function(doc) {
                    if (imagen) { // Solo agrega la imagen si 'imagen' tiene contenido válido
                        doc.content.splice(0, 0, {
                            image: imagen,  
                            width: 100,
                            height: 45,
                            margin: [0, 0, 0, 12]
                        });
                    }
                }
            }
        ],
        "drawCallback": function(settings) {
            aplicarPermisosDataTablesAsync();
        }
    });
    table_cuentas_por_cobrar_clientes.search('').draw();
    $('#buscar').focus();
}

function getNombreClienteFactura(factura_id) {
    var url = '<?php echo SERVERURL; ?>core/getNombreClienteFactura.php';
    var cliente = '';

    $.ajax({
        type: 'POST',
        url: url,
        async: false,
        data: 'factura_id=' + factura_id,
        success: function(data) {
            var datos = eval(data);
            cliente = datos[0];
        }
    });

    return cliente;
}

function getImporteFacturas(factura_id) {
    var url = '<?php echo SERVERURL; ?>core/getImporteFacturas.php';
    var importe = '';

    $.ajax({
        type: 'POST',
        url: url,
        async: false,
        data: 'factura_id=' + factura_id,
        success: function(data) {
            var datos = eval(data);
            importe = datos[0];
        }
    });

    return importe;
}
//FIN ABONO CXC

//INICIO CXP PROVEEDOR
$(document).ready(function() {
    $("#ver_abono_cxc").on('shown.bs.modal', function() {
        $(this).find('#formulario_ver_abono_cxc #buscar').focus();
    });
});

var listar_AbonosCXP = function() {
    var compras_id = $("#formulario_ver_abono_cxp #abono_compras_id").val();

    var table_cuentas_por_cobrar_clientes = $("#table-modal-abonosCXP").DataTable({
        "destroy": true,
        "processing": true,
        "deferRender": true,
        "searchDelay": 350,
        "ajax": {
            "method": "POST",
            "url": "<?php echo SERVERURL;?>core/getAbonosCXP.php",
            "data": {
                "compras_id": compras_id
            },
            "timeout": 30000,
        },
        "columns": [{
                "data": "fecha"
            },
            {
                "data": "tipo_pago"
            },
            {
                "data": "descripcion"
            },
            {
                "data": "abono"
            },
            {
                "data": "usuario"
            },
        ],
        "pageLength": 10,
        "lengthMenu": lengthMenu10,
        "stateSave": true,
        "bDestroy": true,
        "language": idioma_español,
        "dom": dom,
        "columnDefs": [{
                width: "10%",
                targets: 0
            },
            {
                width: "15%",
                targets: 1
            },
            {
                width: "35%",
                targets: 2
            },
            {
                width: "15%",
                targets: 3
            },
            {
                width: "50%",
                targets: 4
            }
        ],
        "fnRowCallback": function(nRow, res, iDisplayIndex, iDisplayIndexFull) {
            $('#ver_abono_cxPTitle').html('Factura: ' + res['factura'] + ' Proveedor: ' + res[
                'nombre'] + ' Total Factura: L. ' + res['importe'])
            $('#total-footer-modal-cxp').html('L. ' + res['total'])
        },
        "buttons": [{
                text: '<i class="fas fa-sync-alt fa-lg"></i> Actualizar',
                titleAttr: 'Actualizar Abonos',
                className: 'table_actualizar btn btn-secondary ocultar',
                action: function() {
                    listar_AbonosCXP();
                }
            },
            {
                extend: 'excelHtml5',
                text: '<i class="fas fa-file-excel fa-lg"></i> Excel',
                titleAttr: 'Excel',
                title: 'Reporte de Abonos Cuentas por Pagar Proveedores',
                messageTop: 'Factura: ' + getNumeroCompra(compras_id) + ' ' +
                    getNombreClienteFacturaCompras(compras_id) + ' Total Factura: L. ' +
                    getImporteCompras(compras_id),
                messageBottom: 'Fecha de Reporte: ' + convertDateFormat(today()),
                className: 'table_reportes btn btn-success ocultar'
            },
            {
                extend: 'pdf',
                text: '<i class="fas fa-file-pdf fa-lg"></i> PDF',
                titleAttr: 'PDF',
                title: 'Reporte de Abonos Cuentas por por Pagar Proveedores',
                messageTop: 'Factura: ' + getNumeroCompra(compras_id) + ' ' +
                    getNombreClienteFacturaCompras(compras_id) + ' Total Factura: L. ' +
                    getImporteCompras(compras_id),
                messageBottom: 'Fecha de Reporte: ' + convertDateFormat(today()),
                className: 'table_reportes btn btn-danger ocultar',
                customize: function(doc) {
                    if (imagen) { // Solo agrega la imagen si 'imagen' tiene contenido válido
                        doc.content.splice(0, 0, {
                            image: imagen,  
                            width: 100,
                            height: 45,
                            margin: [0, 0, 0, 12]
                        });
                    }
                }
            }
        ],
        "drawCallback": function(settings) {
            aplicarPermisosDataTablesAsync();
        }
    });
    table_cuentas_por_cobrar_clientes.search('').draw();
    $('#buscar').focus();
}

function getNombreClienteFacturaCompras(compras_id) {
    var url = '<?php echo SERVERURL; ?>core/getNombreClienteFacturaCompras.php';
    var cliente = '';

    $.ajax({
        type: 'POST',
        url: url,
        async: false,
        data: 'compras_id=' + compras_id,
        success: function(data) {
            var datos = eval(data);
            cliente = datos[0];
        }
    });

    return cliente;
}

function getImporteCompras(compras_id) {
    var url = '<?php echo SERVERURL; ?>core/getImporteCompras.php';
    var importe = '';

    $.ajax({
        type: 'POST',
        url: url,
        async: false,
        data: 'compras_id=' + compras_id,
        success: function(data) {
            var datos = eval(data);
            importe = datos[0];
        }
    });

    return importe;
}
//FIN ABONO CXP PROVEEDOR

//INICIO MODAL REGSITRAR PAGO COMPRAS PROVEEDORES
$(document).ready(function() {
    //INICIO PAGOS MULTIPLES COMPRAS
    $('#modal_pagosPurchase .label_pagos_multiples').html("No");

    $('#modal_pagosPurchase .switch').change(function() {
        if ($('input[name=pagos_multiples_switch]').is(':checked')) {
            $('#modal_pagosPurchase .label_pagos_multiples').html("Si");
            $('#pagos_multiples_switch').val(1);
            $('#modal_pagosPurchase .multiple_pago').val(1);
            //HABILITAR TEXTFIELD COMPRAS
            $('#formEfectivoPurchase #pago_efectivo').prop('disabled', false);
            ///TARJETA
            $('#formTarjetaPurchase #pago_tarjeta').prop('disabled', false);
            $('#formTarjetaPurchase #monto_efectivo, #monto_efectivo_efectivo_tarjeta').prop("type", "text")
            ///TRANSFERENCIA
            $('#formTransferenciaPurchase #importe_transferencia').prop("type", "text")
            //INPUTS CAMBIO
            $('#grupo_cambio_compras').hide()

            return true;
        } else {
            $('#modal_pagosPurchase .label_pagos_multiples').html("No");
            $('#pagos_multiples_switch').val(0);
            $('#modal_pagosPurchase .multiple_pago').val(0);
            //HABILITAR TEXTFIELD COMPRAS
            $('#formEfectivoPurchase #pago_efectivo').prop('disabled', true)
            ///TARJETA
            //--$('#formTarjetaPurchase #pago_tarjeta').prop('disabled', true);
            $('#formTarjetaPurchase #monto_efectivo, #monto_efectivo_efectivo_tarjeta').prop("type", "hidden")
            ///TRANSFERENCIA
            $('#formTransferenciaPurchase #importe_transferencia').prop("type", "hidden")
            //INPUTS CAMBIO
            $('#grupo_cambio_compras').show()
            return false;
        }
    });
    //FIN PAGOS MULTIPLES COMPRAS

    //INCIO PAGOS MULTIPLES FACTURAS
    $('#modal_pagos .label_pagos_multiples').html("No");

    $('#modal_pagos .switch').change(function() {
        if ($('input[name=pagos_multiples_switch]').is(':checked')) {
            $('#modal_pagos .label_pagos_multiples').html("Si");
            $('#pagos_multiples_switch').val(1);
            $('#modal_pagos .multiple_pago').val(1);
            //HABILITAR TEXTFIELD COMPRAS
            $('#formTarjetaBill #pago_efectivo').prop('disabled', false);
            ///TARJETA
            $('#formTarjetaPurchase #pago_tarjeta').prop('disabled', false);
            $('#formTarjetaPurchase #monto_efectivo, #monto_efectivo_efectivo_tarjeta').prop("type", "text")
            ///TRANSFERENCIA
            $('#formTransferenciaBill #importe_transferencia').prop("type", "text")
            //INPUTS CAMBIO
            $('#grupo_cambio_efectivo').hide()

            return true;
        } else {
            $('#modal_pagos .label_pagos_multiples').html("No");
            $('#pagos_multiples_switch').val(0);
            $('#modal_pagos .multiple_pago').val(0);
            //HABILITAR TEXTFIELD COMPRAS
            $('#formTarjetaBill #pago_efectivo').prop('disabled', true)
            ///TARJETA
            //--$('#formTarjetaPurchase #pago_tarjeta').prop('disabled', true);
            $('#formTarjetaPurchase #monto_efectivo, #monto_efectivo_efectivo_tarjeta').prop("type", "hidden")
            ///TRANSFERENCIA
            $('#formTransferenciaBill #importe_transferencia').prop("type", "hidden")
            //INPUTS CAMBIO
            $('#grupo_cambio_efectivo').show()
            return false;
        }
    });
    //FIN PAGOS MULTIPLES FACTURAS
});

//INICIO MODAL REGSITRAR PAGO COMPRAS PROVEEDORES
function pagoCompras(compras_id, saldo, tipo) {
    var url = '<?php echo SERVERURL;?>core/editarPagoCompras.php';

    $('#pagos_multiples_switch').attr('checked', false);
    getCollaboradoresModalPagoFacturasCompras();

    $.ajax({
        type: 'POST',
        url: url,
        data: 'compras_id=' + compras_id,
        success: function(valores) {
            var datos = eval(valores);
            $('#formEfectivoPurchase .border-right a:eq(0) a').tab('show');
            $("#customer-name-Purchase").html("<b>Proveedor:</b> " + datos[0]);
            $("#customer_Purchase_pay").val(datos[3]);
            $('#Purchase-pay').html("L. " + parseFloat(datos[6]).toFixed(2));

            //EFECTIVO
            $('#formEfectivoPurchase')[0].reset();
            $('#formEfectivoPurchase #monto_efectivo, #monto_efectivo_efectivoPurchase').val(datos[3]);
            $('#formEfectivoPurchase #compras_id_efectivo').val(compras_id);
            $('#formEfectivoPurchase #pago_efectivo').attr('disabled', true);
            $('#formEfectivoPurchase #tipo_purchase_efectivo').val(tipo);

            if (tipo == '2') {
                $('#monto_efectivo, #monto_efectivo_efectivo_tarjeta').attr('type', 'number');
                $('#tab5Purchase').hide();
                $('#importe_transferencia').attr('type', 'number');
                $('#importe_cheque').attr('type', 'number');
                //
                $("#formEfectivoBill #cambio_efectivo").val(0)
                $("#grupo_cambio_compras").hide();
            }

            //TARJETA
            $('#formTarjetaPurchase')[0].reset();
            $('#formTarjetaPurchase #monto_efectivo, #monto_efectivo_efectivoPurchase').val(datos[3]);
            $('#formTarjetaPurchase #compras_id_tarjeta').val(compras_id);
            $('#formTarjetaPurchase #pago_efectivo').attr('disabled', true);
            $('#formTarjetaPurchase #tipo_purchase_efectivo').val(tipo);

            //TRANSFERENCIA
            $('#formTransferenciaPurchase')[0].reset();
            $('#formTransferenciaPurchase #monto_efectivo, #monto_efectivo_efectivoPurchase').val(datos[3]);
            $('#formTransferenciaPurchase #compras_id_transferencia').val(compras_id);
            $('#formTransferenciaPurchase #pago_efectivo').attr('disabled', true);
            $('#formTransferenciaPurchase #tipo_purchase_efectivo').val(tipo);

            //CHEQUE
            $('#formChequePurchase #compras_id_cheque').val(compras_id);
            $('#formChequePurchase #tipo_purchase_efectivo').val(tipo);
            $('#formChequePurchase #monto_efectivo, #monto_efectivo_efectivoPurchase').val(datos[3]);

            $('#modal_pagosPurchase').modal({
                show: true,
                keyboard: false,
                backdrop: 'static'
            });

            return false;
        }
    });
}

$(document).ready(function() {
    $("#tab1Purchase").on("click", function() {
        $("#modal_pagos").on('shown.bs.modal', function() {
            $(this).find('#formEfectivoPurchase #efectivo_Purchase').focus();
        });
    });

    $("#tab2Purchase").on("click", function() {
        $("#modal_pagos").on('shown.bs.modal', function() {
            $(this).find('#formEfectivoPurchase #cr_Purchase').focus();
        });
    });

    $("#tab2Purchase").on("click", function() {
        $("#modal_pagos").on('shown.bs.modal', function() {
            $(this).find('#formEfectivoPurchase #bk_nm').focus();
        });
    });
});

$(document).ready(function() {
    $('#formTarjetaPurchase #cr_Purchase').inputmask("9999");
});

$(document).ready(function() {
    $('#formTarjetaPurchase #exp').inputmask("99/99");
});

$(document).ready(function() {
    $('#formTarjetaPurchase #cvcpwd').inputmask("999999");
});

$(document).ready(function() {
    $("#formEfectivoPurchase #efectivo_Purchase").on("keyup", function() {
        var efectivo = parseFloat($("#formEfectivoPurchase #efectivo_Purchase").val()).toFixed(2);
        var monto = parseFloat($("#formEfectivoPurchase #monto_efectivo, #monto_efectivo_efectivoPurchase").val()).toFixed(2);
        var credito = $("#formEfectivoPurchase #tipo_purchase_efectivo").val();
        var pagos_multiples = $('#pagos_multiples_switch').val();

        if (credito == 2) {
            $("#formEfectivoPurchase #cambio_efectivoPurchase").val(0)
            $("#formEfectivoPurchase #cambio_efectivoPurchase").hide();
        }

        var total = efectivo - monto;

        //Math.floor NOS PERMITE COMPARAR UN FLOAT CONVIRTIENDOLO A ENTERO CUANDO SE MULTIPLICA POR 100

        if (Math.floor(efectivo * 100) >= Math.floor(monto * 100) || credito == 2 || pagos_multiples ==
            1) {
            $('#formEfectivoPurchase #cambio_efectivoPurchase').val(parseFloat(total).toFixed(2));
            $('#formEfectivoPurchase #pago_efectivo').attr('disabled', false);
        } else {
            $('#formEfectivoPurchase #cambio_efectivoPurchase').val(parseFloat(0).toFixed(2));
            $('#formEfectivoPurchase #pago_efectivo').attr('disabled', true);
        }
    });
});

function getBancoPurchase() {
    $.ajax({
        url: "<?php echo SERVERURL; ?>core/getBanco.php",
        type: "POST",
        dataType: "json",
        success: function(response) {
            const selectTransferencia = $('#formTransferenciaPurchase #bk_nm');
            const selectCheque = $('#formChequePurchase #bk_nm_chk');
            
            selectTransferencia.empty();
            selectCheque.empty();
            
            if(response.success) {
                response.data.forEach(banco => {
                    const option = `
                        <option value="${banco.bancos_id}" 
                                data-subtext="${banco.cuenta || 'Sin cuenta'}">
                            ${banco.nombre}
                        </option>
                    `;
                    selectTransferencia.append(option);
                    selectCheque.append(option);
                });
            } else {
                const errorOption = '<option value="">No hay bancos disponibles</option>';
                selectTransferencia.append(errorOption);
                selectCheque.append(errorOption);
            }
            
            selectTransferencia.trigger('change.select2');
            selectCheque.trigger('change.select2');
        },
        error: function(xhr) {
            showNotify("error", "Error", "Error de conexión al cargar bancos");
            const errorOption = '<option value="">Error al cargar</option>';
            
            $('#formTransferenciaPurchase #bk_nm').html(errorOption);
            $('#formChequePurchase #bk_nm_chk').html(errorOption);
            
            $('#formTransferenciaPurchase #bk_nm').trigger('change.select2');
            $('#formChequePurchase #bk_nm_chk').trigger('change.select2');
        }
    });
}

// Versión adaptada para colaboradores en facturas
/*
 * La carga de colaboradores para facturas está centralizada arriba en
 * getCollaboradoresModalPagoFacturas(). Se evita mantener una segunda
 * definición que podía sobrescribir el comportamiento del modal unificado.
 */

// Versión adaptada para colaboradores en compras
function getCollaboradoresModalPagoFacturasCompras() {
    $.ajax({
        url: "<?php echo SERVERURL; ?>core/getColaboradores.php",
        type: "POST",
        dataType: "json",
        success: function(response) {
            const selects = [
                '#formEfectivoPurchase #usuario_efectivo_compras',
                '#formTarjetaPurchase #usuario_tarjeta_compras',
                '#formTransferenciaPurchase #usuario_transferencia_compras',
                '#formChequePurchase #usuario_cheque_compras'
            ];
            
            // Limpiar todos los selects
            selects.forEach(selector => {
                $(selector).empty();
            });
            
            if(response.success) {
                response.data.forEach(colaborador => {
                    const option = `
                        <option value="${colaborador.colaboradores_id}" 
                                data-subtext="${colaborador.identidad || 'Sin identidad'}">
                            ${colaborador.nombre}
                        </option>
                    `;
                    
                    // Agregar a todos los selects
                    selects.forEach(selector => {
                        $(selector).append(option);
                    });
                });
            } else {
                const errorOption = '<option value="">No hay colaboradores disponibles</option>';
                selects.forEach(selector => {
                    $(selector).append(errorOption);
                });
            }
            
            // Refrescar todos los selects
            selects.forEach(selector => {
                $(selector).trigger('change.select2');
            });
        },
        error: function(xhr) {
            showNotify("error", "Error", "Error de conexión al cargar colaboradores");
            const errorOption = '<option value="">Error al cargar</option>';
            
            const selects = [
                '#formEfectivoPurchase #usuario_efectivo_compras',
                '#formTarjetaPurchase #usuario_tarjeta_compras',
                '#formTransferenciaPurchase #usuario_transferencia_compras',
                '#formChequePurchase #usuario_cheque_compras'
            ];
            
            selects.forEach(selector => {
                $(selector).html(errorOption).trigger('change.select2');
            });
        }
    });
}

//INICIO ASISTENCIA
var ASISTENCIA_STORAGE_VISTA = 'izzy.asistencia.vista';

var asistenciaState = {
    rows: [],
    filtered: [],
    page: 1,
    pageSize: 10,
    pageSizeDetalle: 10,
    pageSizeMiniatura: 6,
    search: '',
    view: 'detalle',
    preferredView: 'detalle'
};

let listaAsistenciaPendiente;
let formularioAsistencia;
const escriturasAsistencia = new Set();
(window.IzzyCiclosVista ??= new Map()).set('asistencia', {pendiente: () => escriturasAsistencia.size > 0});
$(document).on('ajaxSend.izzyAsistencia ajaxComplete.izzyAsistencia', (evento, xhr, configuracion) => {
    const ruta = new URL(configuracion.url, location.href).pathname;
    if (!/\/core\/asistencia\/(?:eliminar|guardar|actualizar|registrar|editar|delete|update|add)/i.test(ruta)) return;
    if (evento.type === 'ajaxSend') escriturasAsistencia.add(xhr);
    else escriturasAsistencia.delete(xhr);
});
function montarAsistencia() {
    const formulario = document.getElementById('form_main_asistencia');
    if (!formulario || formularioAsistencia === formulario) return;
    formularioAsistencia = formulario;
    asistenciaState.search = '';
    asistenciaInicializarVista();
    getColaboradores();
    $(formulario).find('#estado').val('0').trigger('change.select2');
    listar_asistencia();
}
$(function () {
    asistenciaBindEventos();
    montarAsistencia();
});
document.addEventListener('izzy:entrar-vista', montarAsistencia);
document.addEventListener('izzy:salir-vista', () => {
    formularioAsistencia = null;
    listaAsistenciaPendiente?.abort();
});

function asistenciaEsc(value) {
    return $('<div>').text(value == null ? '' : String(value)).html();
}

function asistenciaEsMovil() {
    return window.matchMedia
        ? window.matchMedia('(max-width: 767.98px)').matches
        : $(window).width() <= 767;
}

function asistenciaInicializarVista() {
    var saved = 'detalle';

    try {
        saved = localStorage.getItem(ASISTENCIA_STORAGE_VISTA) || 'detalle';
    } catch (e) {}

    asistenciaState.preferredView = saved === 'miniatura' ? 'miniatura' : 'detalle';
    asistenciaState.view = asistenciaEsMovil() ? 'miniatura' : asistenciaState.preferredView;

    asistenciaSincronizarPageSize();
    asistenciaActualizarBotonesVista();
}

function asistenciaSincronizarPageSize() {
    var mini = asistenciaState.view === 'miniatura';
    var opciones = mini ? [6, 12, 18, 30] : [10, 25, 50, 100];
    var preferido = mini ? asistenciaState.pageSizeMiniatura : asistenciaState.pageSizeDetalle;
    var $select = $('#asistenciaPageSize');

    if (opciones.indexOf(preferido) === -1) {
        preferido = opciones[0];
    }

    asistenciaState.pageSize = preferido;
    $select.empty();

    opciones.forEach(function(n) {
        $select.append($('<option>').val(n).text(n));
    });

    $select.val(String(preferido)).trigger('change.select2');
}

function asistenciaActualizarBotonesVista() {
    var movil = asistenciaEsMovil();

    if (movil) {
        asistenciaState.view = 'miniatura';
    }

    $('.asistencia-view-btn[data-view="detalle"]')
        .toggleClass('d-none', movil)
        .prop('disabled', movil)
        .attr('aria-hidden', movil ? 'true' : 'false');

    $('.asistencia-view-btn')
        .removeClass('active')
        .attr('aria-pressed', 'false');

    $('.asistencia-view-btn[data-view="' + asistenciaState.view + '"]')
        .addClass('active')
        .attr('aria-pressed', 'true');

    $('#asistenciaListado')
        .removeClass('vista-detalle vista-miniatura')
        .addClass('vista-' + asistenciaState.view);

    $('.asistencia-detail-header').toggle(asistenciaState.view === 'detalle' && !movil);
}

function asistenciaCambiarVista(vista) {
    if (asistenciaEsMovil()) {
        asistenciaState.view = 'miniatura';
    } else {
        asistenciaState.view = vista === 'miniatura' ? 'miniatura' : 'detalle';
        asistenciaState.preferredView = asistenciaState.view;

        try {
            localStorage.setItem(ASISTENCIA_STORAGE_VISTA, asistenciaState.preferredView);
        } catch (e) {}
    }

    asistenciaState.page = 1;
    asistenciaSincronizarPageSize();
    asistenciaActualizarBotonesVista();
    asistenciaRender();
}

function asistenciaNormalizarRespuesta(resp) {
    if (Array.isArray(resp)) {
        return resp;
    }

    if (resp && Array.isArray(resp.data)) {
        return resp.data;
    }

    return [];
}

var listar_asistencia = function() {
    const formulario = document.getElementById('form_main_asistencia');
    if (!formulario) return;
    listaAsistenciaPendiente?.abort();
    var estado = $('#form_main_asistencia #estado').val();
    var colaboradores_id = $('#form_main_asistencia #colaborador').val();
    var fechai = $('#form_main_asistencia #fechai').val();
    var fechaf = $('#form_main_asistencia #fechaf').val();

    $('#asistenciaListado').html(
        '<div class="asistencia-empty">' +
            '<i class="fas fa-spinner fa-spin"></i>' +
            '<strong>Cargando asistencia</strong>' +
            '<span>Consultando registros...</span>' +
        '</div>'
    );

    const solicitud = $.ajax({
        method: 'POST',
        url: '<?php echo SERVERURL;?>core/asistencia/llenarDataTableAsistencia.php',
        data: {
            fechai: fechai,
            fechaf: fechaf,
            colaborador: colaboradores_id,
            estado: estado
        },
        dataType: 'json',
        timeout: 30000
    }).done(function(resp) {
        if (!formulario.isConnected) return;
        asistenciaState.rows = asistenciaNormalizarRespuesta(resp);
        asistenciaFiltrar();
    }).fail(function(xhr, estado) {
        if (estado === 'abort' || !formulario.isConnected) return;
        asistenciaState.rows = [];
        asistenciaState.filtered = [];
        asistenciaActualizarKpis();
        asistenciaRender();

        showNotify('error', 'Error al cargar asistencia', 'No se pudieron obtener los registros de asistencia.');
        console.error(xhr.responseText);
    }).always(() => {
        if (listaAsistenciaPendiente === solicitud) listaAsistenciaPendiente = null;
    });
    listaAsistenciaPendiente = solicitud;
};

window.listar_asistencia = listar_asistencia;

function asistenciaFiltrar() {
    var q = $.trim(asistenciaState.search || '').toLowerCase();

    asistenciaState.filtered = !q
        ? asistenciaState.rows.slice()
        : asistenciaState.rows.filter(function(row) {
            var texto = [
                row.colaborador,
                row.fecha,
                row.horai,
                row.horaf,
                row.horas_trabajadas,
                row.comentario,
                row.asistencia_id
            ].map(function(v) {
                return String(v == null ? '' : v).toLowerCase();
            }).join(' ');

            return texto.indexOf(q) !== -1;
        });

    asistenciaState.page = 1;
    asistenciaActualizarKpis();
    asistenciaRender();
}

function asistenciaTieneHora(value) {
    var v = $.trim(String(value == null ? '' : value));
    return v !== '' && v !== '--:--' && v.toUpperCase() !== 'N/A' && v !== '00:00:00';
}

function asistenciaMinutos(value) {
    var v = $.trim(String(value == null ? '' : value));

    if (!v) {
        return 0;
    }

    var hhmm = v.match(/^(\d{1,3}):(\d{2})(?::\d{2})?$/);

    if (hhmm) {
        return (parseInt(hhmm[1], 10) * 60) + parseInt(hhmm[2], 10);
    }

    var numero = parseFloat(v.replace(',', '.'));

    if (!isNaN(numero)) {
        return Math.round(numero * 60);
    }

    return 0;
}

function asistenciaFormatoMinutos(total) {
    total = Math.max(0, parseInt(total || 0, 10));
    var horas = Math.floor(total / 60);
    var minutos = total % 60;
    return horas + ':' + String(minutos).padStart(2, '0');
}

function asistenciaActualizarKpis() {
    var entrada = 0;
    var salida = 0;
    var minutos = 0;

    asistenciaState.filtered.forEach(function(row) {
        if (asistenciaTieneHora(row.horai)) {
            entrada++;
        }

        if (asistenciaTieneHora(row.horaf)) {
            salida++;
        }

        minutos += asistenciaMinutos(row.horas_trabajadas);
    });

    $('#asistenciaKpiRegistros').text(asistenciaState.filtered.length);
    $('#asistenciaKpiEntrada').text(entrada);
    $('#asistenciaKpiSalida').text(salida);
    $('#asistenciaKpiHoras').text(asistenciaFormatoMinutos(minutos));
}

function asistenciaAcciones(row, index) {
    return '' +
        '<div class="dropdown acciones-dropdown">' +
            '<button type="button" class="btn btn-sm btn-acciones js-acciones-toggle" aria-haspopup="true" aria-expanded="false">' +
                '<i class="fas fa-cog"></i>' +
                '<span>Acciones</span>' +
            '</button>' +

            '<div class="dropdown-menu dropdown-menu-right acciones-menu">' +
                '<button type="button" class="dropdown-item accion-item accion-editar table_editar js-asistencia-editar ocultar" data-index="' + index + '">' +
                    '<span class="accion-icon accion-icon-editar"><i class="fas fa-edit"></i></span>' +
                    '<span class="accion-label">Editar</span>' +
                '</button>' +

                '<button type="button" class="dropdown-item accion-item accion-eliminar table_eliminar js-asistencia-eliminar-salida ocultar" data-index="' + index + '">' +
                    '<span class="accion-icon accion-icon-eliminar"><i class="fas fa-trash-alt"></i></span>' +
                    '<span class="accion-label">Eliminar Marcaje</span>' +
                '</button>' +

                '<button type="button" class="dropdown-item accion-item accion-eliminar table_eliminar js-asistencia-eliminar ocultar" data-index="' + index + '">' +
                    '<span class="accion-icon accion-icon-eliminar"><i class="fas fa-trash-alt"></i></span>' +
                    '<span class="accion-label">Eliminar Asistencia</span>' +
                '</button>' +
            '</div>' +
        '</div>';
}

function asistenciaHoraHtml(value) {
    var texto = asistenciaTieneHora(value) ? asistenciaEsc(value) : 'Sin registro';

    return '<span class="asistencia-time' + (asistenciaTieneHora(value) ? '' : ' is-empty') + '">' +
        '<i class="far fa-clock"></i>' +
        '<span>' + texto + '</span>' +
    '</span>';
}

function asistenciaRenderDetalle(pageRows, offset) {
    var html = '';

    pageRows.forEach(function(row, i) {
        var idx = offset + i;

        html +=
            '<article class="asistencia-detail-row">' +
                '<div class="asistencia-cell asistencia-actions-cell">' +
                    '<span class="asistencia-cell-label">Acciones</span>' +
                    asistenciaAcciones(row, idx) +
                '</div>' +

                '<div class="asistencia-cell">' +
                    '<span class="asistencia-cell-label">Colaborador</span>' +
                    '<div class="asistencia-name">' +
                        '<span class="asistencia-name-icon"><i class="fas fa-user"></i></span>' +
                        '<span>' + asistenciaEsc(row.colaborador || 'Sin colaborador') + '</span>' +
                    '</div>' +
                '</div>' +

                '<div class="asistencia-cell asistencia-center">' +
                    '<span class="asistencia-cell-label">Fecha</span>' +
                    '<strong>' + asistenciaEsc(row.fecha || 'Sin fecha') + '</strong>' +
                '</div>' +

                '<div class="asistencia-cell asistencia-center">' +
                    '<span class="asistencia-cell-label">Entrada</span>' +
                    asistenciaHoraHtml(row.horai) +
                '</div>' +

                '<div class="asistencia-cell asistencia-center">' +
                    '<span class="asistencia-cell-label">Salida</span>' +
                    asistenciaHoraHtml(row.horaf) +
                '</div>' +

                '<div class="asistencia-cell asistencia-center">' +
                    '<span class="asistencia-cell-label">Horas</span>' +
                    '<strong class="asistencia-hours">' + asistenciaEsc(row.horas_trabajadas || '0:00') + '</strong>' +
                '</div>' +

                '<div class="asistencia-cell">' +
                    '<span class="asistencia-cell-label">Comentario</span>' +
                    '<span class="asistencia-comment">' + asistenciaEsc(row.comentario || 'Sin comentario') + '</span>' +
                '</div>' +
            '</article>';
    });

    return html;
}

function asistenciaRenderMiniatura(pageRows, offset) {
    var html = '<div class="asistencia-mini-grid">';

    pageRows.forEach(function(row, i) {
        var idx = offset + i;

        html +=
            '<article class="asistencia-mini-card">' +
                '<div class="asistencia-mini-line"></div>' +
                '<div class="asistencia-mini-header">' +
                    '<span class="asistencia-name-icon"><i class="fas fa-user-clock"></i></span>' +
                    '<div class="asistencia-mini-title">' +
                        '<span>Colaborador</span>' +
                        '<h4>' + asistenciaEsc(row.colaborador || 'Sin colaborador') + '</h4>' +
                        '<small>' + asistenciaEsc(row.fecha || 'Sin fecha') + '</small>' +
                    '</div>' +
                '</div>' +

                '<div class="asistencia-mini-body">' +
                    '<div class="asistencia-mini-field">' +
                        '<span>Entrada</span>' +
                        '<strong>' + asistenciaEsc(row.horai || 'Sin registro') + '</strong>' +
                    '</div>' +
                    '<div class="asistencia-mini-field">' +
                        '<span>Salida</span>' +
                        '<strong>' + asistenciaEsc(row.horaf || 'Sin registro') + '</strong>' +
                    '</div>' +
                    '<div class="asistencia-mini-field">' +
                        '<span>Horas trabajadas</span>' +
                        '<strong>' + asistenciaEsc(row.horas_trabajadas || '0:00') + '</strong>' +
                    '</div>' +
                    '<div class="asistencia-mini-field is-full">' +
                        '<span>Comentario</span>' +
                        '<p>' + asistenciaEsc(row.comentario || 'Sin comentario') + '</p>' +
                    '</div>' +
                '</div>' +

                '<div class="asistencia-mini-footer">' +
                    asistenciaAcciones(row, idx) +
                '</div>' +
            '</article>';
    });

    return html + '</div>';
}

function asistenciaRender() {
    asistenciaActualizarBotonesVista();

    var rows = asistenciaState.filtered || [];

    if (!rows.length) {
        $('#asistenciaListado').html(
            '<div class="asistencia-empty">' +
                '<i class="fas fa-user-clock"></i>' +
                '<strong>Sin registros</strong>' +
                '<span>No se encontró asistencia con los filtros actuales.</span>' +
            '</div>'
        );

        $('#asistenciaInfo').text('0 registros');
        $('#asistenciaPaginacion').empty();
        return;
    }

    var totalPages = Math.max(1, Math.ceil(rows.length / asistenciaState.pageSize));

    if (asistenciaState.page > totalPages) {
        asistenciaState.page = totalPages;
    }

    var offset = (asistenciaState.page - 1) * asistenciaState.pageSize;
    var pageRows = rows.slice(offset, offset + asistenciaState.pageSize);

    $('#asistenciaListado').html(
        asistenciaState.view === 'miniatura'
            ? asistenciaRenderMiniatura(pageRows, offset)
            : asistenciaRenderDetalle(pageRows, offset)
    );

    $('#asistenciaInfo').text(
        'Mostrando ' + (offset + 1) + ' a ' +
        Math.min(offset + pageRows.length, rows.length) +
        ' de ' + rows.length + ' registros'
    );

    asistenciaRenderPaginacion(totalPages);

    if (typeof aplicarPermisosDataTablesAsync === 'function') {
        aplicarPermisosDataTablesAsync();
    }

    if (typeof cerrarDropdownAcciones === 'function') {
        cerrarDropdownAcciones();
    }
}

function asistenciaRenderPaginacion(totalPages) {
    var current = asistenciaState.page;
    var html = '';

    function btn(label, page, disabled, active, icon) {
        return '<button type="button" class="asistencia-page-btn' + (active ? ' active' : '') + '" data-page="' + page + '" ' + (disabled ? 'disabled' : '') + '>' +
            (icon ? '<i class="' + icon + '"></i>' : '') +
            '<span>' + label + '</span>' +
        '</button>';
    }

    html += btn('Inicio', 1, current === 1, false, 'fas fa-angle-double-left');
    html += btn('Anterior', current - 1, current === 1, false, 'fas fa-angle-left');

    var from = Math.max(1, current - 2);
    var to = Math.min(totalPages, from + 4);
    from = Math.max(1, to - 4);

    for (var p = from; p <= to; p++) {
        html += btn(String(p), p, false, p === current, '');
    }

    html += btn('Siguiente', current + 1, current === totalPages, false, 'fas fa-angle-right');
    html += btn('Final', totalPages, current === totalPages, false, 'fas fa-angle-double-right');

    $('#asistenciaPaginacion').html(html);
}

function asistenciaConfirmarEliminar(row) {
    var mensajeHTML =
        '¿Desea eliminar permanentemente la asistencia?<br><br>' +
        '<strong>Nombre:</strong> ' + asistenciaEsc(row.colaborador || '') + '<br>' +
        '<strong>Fecha:</strong> ' + asistenciaEsc(row.fecha || '');

    swal({
        title: 'Confirmar eliminación',
        content: {
            element: 'span',
            attributes: { innerHTML: mensajeHTML }
        },
        icon: 'warning',
        buttons: {
            cancel: {
                text: 'Cancelar',
                value: null,
                visible: true,
                className: 'btn-light'
            },
            confirm: {
                text: 'Sí, eliminar',
                value: true,
                className: 'btn-danger',
                closeModal: false
            }
        },
        dangerMode: true,
        closeOnEsc: false,
        closeOnClickOutside: false
    }).then(function(confirmar) {
        if (confirmar) {
            deleteAsistenciaMarcajeSalidaColaborador(row.asistencia_id);
        }
    });
}

function deleteAsistenciaMarcajeSalidaColaborador(asistencia_id) {
    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/asistencia/deleteAsistenciaAjax.php',
        data: { asistencia_id: asistencia_id },
        dataType: 'json'
    }).done(function(response) {
        showNotify(
            response.Tipo || 'success',
            response.Titulo || 'Asistencia',
            response.Texto || 'Operación realizada correctamente'
        );

        if (response.Alerta === 'recargar') {
            listar_asistencia();
        }

        swal.close();
    }).fail(function(xhr) {
        if (xhr.responseText == 1) {
            showNotify('success', 'Éxito', 'La asistencia ha sido eliminada correctamente');
            listar_asistencia();
        } else {
            showNotify('error', 'Error', 'No se pudo eliminar la asistencia');
        }

        swal.close();
    });
}

function asistenciaConfirmarEliminarSalida(row) {
    var horaSalida = row.horaf;

    if (!asistenciaTieneHora(horaSalida)) {
        showNotify('warning', 'Advertencia', 'No hay marcaje de salida para eliminar');
        return;
    }

    var mensajeHTML =
        '¿Desea eliminar permanentemente el marcaje?<br><br>' +
        '<strong>Nombre:</strong> ' + asistenciaEsc(row.colaborador || '') + '<br>' +
        '<strong>Fecha:</strong> ' + asistenciaEsc(row.fecha || '') + '<br>' +
        '<strong>Hora Salida:</strong> ' + asistenciaEsc(horaSalida);

    swal({
        title: 'Confirmar eliminación',
        content: {
            element: 'span',
            attributes: { innerHTML: mensajeHTML }
        },
        icon: 'warning',
        buttons: {
            cancel: {
                text: 'Cancelar',
                value: null,
                visible: true,
                className: 'btn-light'
            },
            confirm: {
                text: 'Sí, eliminar',
                value: true,
                className: 'btn-danger',
                closeModal: false
            }
        },
        dangerMode: true,
        closeOnEsc: false,
        closeOnClickOutside: false
    }).then(function(confirmar) {
        if (confirmar) {
            deleteMarcajeSalida(row.asistencia_id);
        }
    });
}

function deleteMarcajeSalida(asistencia_id) {
    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/asistencia/deleteMarcajeSalidaColaborador.php',
        data: { asistencia_id: asistencia_id },
        dataType: 'json'
    }).done(function(response) {
        showNotify(response.Tipo, response.Titulo, response.Texto);

        if (response.Alerta === 'recargar') {
            listar_asistencia();
        }

        swal.close();
    }).fail(function(xhr) {
        showNotify('error', 'Error', 'Ocurrió un problema al conectar con el servidor');
        swal.close();
    });
}

function asistenciaEditar(row) {
    if (!row || !row.asistencia_id) {
        showNotify('warning', 'Registro inválido', 'No se pudo identificar la asistencia seleccionada.');
        return;
    }

    var $form = $('#formAsistencia');
    $form[0].reset();
    $form.find('#asistencia_id').val(row.asistencia_id);

    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/asistencia/editarAsistencia.php',
        data: $form.serialize(),
        dataType: 'json'
    }).done(function(response) {
        if (!response || !response.length) {
            showNotify('error', 'Error', 'No se pudieron cargar los datos para editar');
            return;
        }

        $form.attr({
            'data-form': 'update',
            'action': '<?php echo SERVERURL;?>core/asistencia/updateAsistenciaAjax.php'
        });

        $('#reg_asistencia').hide();
        $('#edi_asistencia').show();

        $form.find('#asistencia_empleado').val(response[0]).trigger('change.select2');
        $form.find('#fecha').val(response[1]);
        $form.find('#horagi').val(response[2]);
        $form.find('#horagf').val(response[3]);
        $form.find('#comentario').val(response[4]);

        $form.find('#grupoHora').hide();
        $form.find('#grupoHorai').show();
        $form.find('#grupoHoraf').show();
        $form.find('#grupoHoraComentario').show();
        $form.find('#proceso_asistencia').val('Editar');

        $('#modal_registrar_asistencia').modal({
            show: true,
            keyboard: false,
            backdrop: 'static'
        });
    }).fail(function(xhr) {
        showNotify('error', 'Error', 'Ocurrió un problema al cargar los datos');
        console.error(xhr.responseText);
    });
}

function getColaboradores() {
    $.ajax({
        url: '<?php echo SERVERURL; ?>core/asistencia/getColaboradoresAsistencia.php',
        type: 'POST',
        dataType: 'json'
    }).done(function(response) {
        var selects = [
            '#form_main_asistencia #colaborador',
            '#formAsistencia #asistencia_empleado'
        ];

        selects.forEach(function(selector) {
            $(selector).empty();
        });

        $('#form_main_asistencia #colaborador').append(
            '<option value="">Todos los colaboradores</option>'
        );

        $('#formAsistencia #asistencia_empleado').append(
            '<option value="">Seleccione</option>'
        );

        if (response && response.success && Array.isArray(response.data)) {
            response.data.forEach(function(colaborador) {
                var option =
                    '<option value="' + asistenciaEsc(colaborador.colaboradores_id) + '">' +
                        asistenciaEsc(colaborador.nombre) +
                        (colaborador.identidad ? ' · ' + asistenciaEsc(colaborador.identidad) : '') +
                    '</option>';

                selects.forEach(function(selector) {
                    $(selector).append(option);
                });
            });
        } else {
            $('#formAsistencia #asistencia_empleado').append(
                '<option value="">No hay colaboradores disponibles</option>'
            );
        }

        selects.forEach(function(selector) {
            izzyRefreshSelect2($(selector));
        });
    }).fail(function(xhr) {
        showNotify('error', 'Error', 'Error de conexión al cargar colaboradores');

        $('#form_main_asistencia #colaborador')
            .html('<option value="">Error al cargar</option>')
            .trigger('change.select2');

        $('#formAsistencia #asistencia_empleado')
            .html('<option value="">Error al cargar</option>')
            .trigger('change.select2');
    });
}

function modal_asistencia() {
    var $form = $('#formAsistencia');

    $form[0].reset();
    $form.attr({
        'data-form': 'save'
    });

    $('#reg_asistencia').show();
    $('#edi_asistencia').hide();

    $form.find('#proceso_asistencia').val('Registro');
    $form.find('#fechaAsistencia').show();

    getColaboradores();

    $form.find('#grupoHora').hide();
    $form.find('#grupoHorai').show();
    $form.find('#grupoHoraf').hide();
    $form.find('#grupoHoraComentario').show();
    $form.find('#marcarAsistencia_id').val(0);

    $('#modal_registrar_asistencia').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
}

function asistenciaLogoPdf(callback) {
    if (typeof imagen === 'string' && imagen.indexOf('data:image/') === 0) {
        callback(imagen);
        return;
    }

    $.ajax({
        type: 'GET',
        url: '<?php echo SERVERURL;?>core/get_image.php',
        dataType: 'text',
        timeout: 15000
    }).done(function(src) {
        src = $.trim(src || '');

        if (!src) {
            callback(null);
            return;
        }

        var img = new Image();
        img.crossOrigin = 'Anonymous';

        img.onload = function() {
            try {
                var canvas = document.createElement('canvas');
                canvas.width = img.naturalWidth || img.width;
                canvas.height = img.naturalHeight || img.height;
                canvas.getContext('2d').drawImage(img, 0, 0);
                callback(canvas.toDataURL('image/png'));
            } catch (e) {
                callback(null);
            }
        };

        img.onerror = function() {
            callback(null);
        };

        img.src = src;
    }).fail(function() {
        callback(null);
    });
}

function asistenciaExportPdf() {
    var rows = asistenciaState.filtered || [];

    if (!rows.length) {
        showNotify('warning', 'Sin datos', 'No hay registros de asistencia para exportar.');
        return;
    }

    if (typeof pdfMake === 'undefined' || typeof abrirModalPdfPublico !== 'function') {
        showNotify('error', 'PDF no disponible', 'No están disponibles los componentes necesarios para generar el PDF.');
        return;
    }

    asistenciaLogoPdf(function(logoData) {
        var body = [[
            { text: 'COLABORADOR', style: 'th' },
            { text: 'FECHA', style: 'th' },
            { text: 'ENTRADA', style: 'th' },
            { text: 'SALIDA', style: 'th' },
            { text: 'HORAS', style: 'th' },
            { text: 'COMENTARIO', style: 'th' }
        ]];

        rows.forEach(function(row, i) {
            var fill = i % 2 === 0 ? '#FFFFFF' : '#F7F9FC';

            body.push([
                { text: String(row.colaborador || ''), style: 'td', fillColor: fill },
                { text: String(row.fecha || ''), style: 'td', fillColor: fill },
                { text: String(row.horai || ''), style: 'td', fillColor: fill },
                { text: String(row.horaf || ''), style: 'td', fillColor: fill },
                { text: String(row.horas_trabajadas || ''), style: 'td', fillColor: fill },
                { text: String(row.comentario || ''), style: 'td', fillColor: fill }
            ]);
        });

        body.push([
            { text: 'TOTAL DE REGISTROS', style: 'totalLabel', fillColor: '#EAF1F7', colSpan: 5 },
            {}, {}, {}, {},
            { text: String(rows.length), style: 'totalValue', fillColor: '#EAF1F7' }
        ]);

        var logoPlate = logoData
            ? {
                table: {
                    widths: ['*'],
                    body: [[{
                        image: logoData,
                        fit: [78, 44],
                        alignment: 'center',
                        margin: [6, 5, 6, 5],
                        fillColor: '#FFFFFF'
                    }]]
                },
                layout: 'noBorders',
                fillColor: '#17324D',
                margin: [8, 7, 8, 7]
            }
            : {
                text: 'IZZY',
                bold: true,
                fontSize: 18,
                color: '#17324D',
                alignment: 'center',
                fillColor: '#FFFFFF',
                margin: [8, 14, 8, 14]
            };

        var doc = {
            pageSize: 'LETTER',
            pageOrientation: 'landscape',
            pageMargins: [28, 28, 28, 34],

            header: function() {
                return {
                    margin: [28, 12, 28, 0],
                    canvas: [{
                        type: 'line',
                        x1: 0,
                        y1: 0,
                        x2: 736,
                        y2: 0,
                        lineWidth: 2,
                        lineColor: '#0EA5A8'
                    }]
                };
            },

            footer: function(currentPage, pageCount) {
                return {
                    margin: [28, 8, 28, 0],
                    columns: [
                        { text: 'IZZY • Asistencia', fontSize: 7, color: '#7A869A' },
                        { text: 'Página ' + currentPage + ' de ' + pageCount, fontSize: 7, color: '#7A869A', alignment: 'right' }
                    ]
                };
            },

            content: [
                {
                    table: {
                        widths: [100, '*', 150],
                        body: [[
                            logoPlate,
                            {
                                stack: [
                                    { text: 'REPORTE DE ASISTENCIA', bold: true, fontSize: 16, color: '#FFFFFF' },
                                    { text: 'Marcajes y horas trabajadas', fontSize: 8, color: '#D8E5F0', margin: [0, 2, 0, 0] }
                                ],
                                fillColor: '#17324D',
                                margin: [0, 10, 0, 10]
                            },
                            {
                                stack: [
                                    { text: 'REPORTE EJECUTIVO', bold: true, fontSize: 6.5, color: '#72E2E5', alignment: 'right' },
                                    { text: new Date().toLocaleDateString('es-HN'), bold: true, fontSize: 9, color: '#FFFFFF', alignment: 'right' },
                                    { text: rows.length + ' registro(s)', fontSize: 6.5, color: '#D8E5F0', alignment: 'right' }
                                ],
                                fillColor: '#17324D',
                                margin: [0, 10, 12, 10]
                            }
                        ]]
                    },
                    layout: 'noBorders',
                    margin: [0, 0, 0, 10]
                },
                {
                    text:
                        'Período: ' + ($('#fechai').val() || '') + ' al ' + ($('#fechaf').val() || '') +
                        '   |   Colaborador: ' + ($('#colaborador option:selected').text() || 'Todos') +
                        '   |   Búsqueda: ' + (asistenciaState.search || 'Sin búsqueda'),
                    fontSize: 7,
                    color: '#5E6C84',
                    fillColor: '#F7F9FC',
                    margin: [8, 7, 8, 7]
                },
                {
                    table: {
                        widths: ['*', 70, 62, 62, 62, '*'],
                        headerRows: 1,
                        body: body
                    },
                    layout: {
                        hLineColor: function() { return '#DDE3EA'; },
                        vLineColor: function() { return '#DDE3EA'; },
                        hLineWidth: function() { return .55; },
                        vLineWidth: function() { return .55; },
                        paddingLeft: function() { return 4; },
                        paddingRight: function() { return 4; },
                        paddingTop: function() { return 5; },
                        paddingBottom: function() { return 5; }
                    }
                }
            ],

            styles: {
                th: { fontSize: 6.3, bold: true, color: '#FFFFFF', fillColor: '#17324D', alignment: 'center' },
                td: { fontSize: 6.8, color: '#253858', noWrap: false },
                totalLabel: { fontSize: 7.5, bold: true, color: '#17324D' },
                totalValue: { fontSize: 7.5, bold: true, color: '#17324D', alignment: 'right' }
            },

            defaultStyle: { font: 'Roboto' }
        };

        pdfMake.createPdf(doc).getDataUrl(function(url) {
            abrirModalPdfPublico(url, 'Reporte de Asistencia', 'Reporte_Asistencia.pdf');
        });
    });
}

function asistenciaExcelEscape(v) {
    return String(v == null ? '' : v)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function asistenciaExcelCell(ref, value, style) {
    return '<c r="' + ref + '" s="' + style + '" t="inlineStr"><is><t>' + asistenciaExcelEscape(value) + '</t></is></c>';
}

function asistenciaExportExcel() {
    var rows = asistenciaState.filtered || [];

    if (!rows.length) {
        showNotify('warning', 'Sin datos', 'No hay registros de asistencia para exportar.');
        return;
    }

    if (typeof JSZip === 'undefined') {
        showNotify('error', 'Excel no disponible', 'JSZip no está disponible.');
        return;
    }

    var sheetRows = [];

    sheetRows.push(
        '<row r="1" ht="30" customHeight="1">' +
            asistenciaExcelCell('A1', 'IZZY • ASISTENCIA', 1) +
        '</row>'
    );

    sheetRows.push(
        '<row r="2">' +
            asistenciaExcelCell(
                'A2',
                'Período: ' + ($('#fechai').val() || '') + ' al ' + ($('#fechaf').val() || '') +
                ' • Colaborador: ' + ($('#colaborador option:selected').text() || 'Todos') +
                ' • Registros: ' + rows.length,
                2
            ) +
        '</row>'
    );

    sheetRows.push(
        '<row r="4" ht="26" customHeight="1">' +
            asistenciaExcelCell('A4', 'COLABORADOR', 3) +
            asistenciaExcelCell('B4', 'FECHA', 3) +
            asistenciaExcelCell('C4', 'ENTRADA', 3) +
            asistenciaExcelCell('D4', 'SALIDA', 3) +
            asistenciaExcelCell('E4', 'HORAS', 3) +
            asistenciaExcelCell('F4', 'COMENTARIO', 3) +
        '</row>'
    );

    rows.forEach(function(row, i) {
        var r = 5 + i;

        sheetRows.push(
            '<row r="' + r + '">' +
                asistenciaExcelCell('A' + r, row.colaborador || '', 4) +
                asistenciaExcelCell('B' + r, row.fecha || '', 4) +
                asistenciaExcelCell('C' + r, row.horai || '', 4) +
                asistenciaExcelCell('D' + r, row.horaf || '', 4) +
                asistenciaExcelCell('E' + r, row.horas_trabajadas || '', 4) +
                asistenciaExcelCell('F' + r, row.comentario || '', 4) +
            '</row>'
        );
    });

    var totalRow = 5 + rows.length;

    sheetRows.push(
        '<row r="' + totalRow + '">' +
            asistenciaExcelCell('A' + totalRow, 'TOTAL DE REGISTROS', 5) +
            asistenciaExcelCell('B' + totalRow, '', 5) +
            asistenciaExcelCell('C' + totalRow, '', 5) +
            asistenciaExcelCell('D' + totalRow, '', 5) +
            asistenciaExcelCell('E' + totalRow, '', 5) +
            asistenciaExcelCell('F' + totalRow, String(rows.length), 5) +
        '</row>'
    );

    var worksheetXml =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
            '<dimension ref="A1:F' + totalRow + '"/>' +
            '<sheetViews><sheetView workbookViewId="0" showGridLines="0">' +
                '<pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/>' +
            '</sheetView></sheetViews>' +
            '<cols>' +
                '<col min="1" max="1" width="31" customWidth="1"/>' +
                '<col min="2" max="2" width="16" customWidth="1"/>' +
                '<col min="3" max="5" width="14" customWidth="1"/>' +
                '<col min="6" max="6" width="45" customWidth="1"/>' +
            '</cols>' +
            '<sheetData>' + sheetRows.join('') + '</sheetData>' +
            '<autoFilter ref="A4:F' + (totalRow - 1) + '"/>' +
            '<mergeCells count="2">' +
                '<mergeCell ref="A1:F1"/>' +
                '<mergeCell ref="A2:F2"/>' +
            '</mergeCells>' +
        '</worksheet>';

    var stylesXml =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' +
            '<fonts count="6">' +
                '<font><sz val="10"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>' +
                '<font><sz val="9"/><color rgb="FF5E6C84"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>' +
                '<font><sz val="10"/><color rgb="FF172B4D"/><name val="Calibri"/></font>' +
                '<font><b/><sz val="10"/><color rgb="FF17324D"/><name val="Calibri"/></font>' +
            '</fonts>' +
            '<fills count="5">' +
                '<fill><patternFill patternType="none"/></fill>' +
                '<fill><patternFill patternType="gray125"/></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FF17324D"/></patternFill></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FF0EA5A8"/></patternFill></fill>' +
                '<fill><patternFill patternType="solid"><fgColor rgb="FFEAF1F7"/></patternFill></fill>' +
            '</fills>' +
            '<borders count="2">' +
                '<border><left/><right/><top/><bottom/><diagonal/></border>' +
                '<border>' +
                    '<left style="thin"><color rgb="FFDDE3EA"/></left>' +
                    '<right style="thin"><color rgb="FFDDE3EA"/></right>' +
                    '<top style="thin"><color rgb="FFDDE3EA"/></top>' +
                    '<bottom style="thin"><color rgb="FFDDE3EA"/></bottom>' +
                    '<diagonal/>' +
                '</border>' +
            '</borders>' +
            '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' +
            '<cellXfs count="6">' +
                '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' +
                '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0"/>' +
                '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0"/>' +
                '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' +
                '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>' +
                '<xf numFmtId="0" fontId="5" fillId="4" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>' +
            '</cellXfs>' +
            '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>' +
        '</styleSheet>';

    var workbookXml =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' +
            '<sheets><sheet name="Asistencia" sheetId="1" r:id="rId1"/></sheets>' +
        '</workbook>';

    var workbookRels =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' +
            '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>' +
        '</Relationships>';

    var rootRels =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
            '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' +
        '</Relationships>';

    var contentTypes =
        '<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>' +
        '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' +
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' +
            '<Default Extension="xml" ContentType="application/xml"/>' +
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' +
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' +
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' +
        '</Types>';

    var zip = new JSZip();

    zip.file('[Content_Types].xml', contentTypes);
    zip.folder('_rels').file('.rels', rootRels);
    zip.folder('xl').file('workbook.xml', workbookXml);
    zip.folder('xl').file('styles.xml', window.izzyExcelBordesEstilos(stylesXml));
    zip.folder('xl').folder('_rels').file('workbook.xml.rels', workbookRels);
    zip.folder('xl').folder('worksheets').file('sheet1.xml', window.izzyExcelBordesHoja(worksheetXml));

    var options = {
        type: 'blob',
        mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        compression: 'DEFLATE'
    };

    var promise = typeof zip.generateAsync === 'function'
        ? zip.generateAsync(options)
        : Promise.resolve(zip.generate(options));

    promise.then(function(blob) {
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');

        a.href = url;
        a.download = 'Reporte_Asistencia.xlsx';
        document.body.appendChild(a);
        a.click();
        a.remove();

        setTimeout(function() {
            URL.revokeObjectURL(url);
        }, 1000);
    }).catch(function(error) {
        console.error(error);
        showNotify('error', 'Excel', 'No se pudo generar el archivo Excel.');
    });
}

function asistenciaToggleSection($btn) {
    var target = $btn.data('target');
    var $body = $(target);
    var visible = $body.is(':visible');

    $body.stop(true, true).slideToggle(160);
    $btn.attr('aria-expanded', visible ? 'false' : 'true');
    $btn.find('span').text(visible ? 'Mostrar' : 'Ocultar');
    $btn.find('i')
        .toggleClass('fa-chevron-up', !visible)
        .toggleClass('fa-chevron-down', visible);
}

function asistenciaBindEventos() {
    $(document)
        .off('submit.asistencia', '#form_main_asistencia')
        .on('submit.asistencia', '#form_main_asistencia', function(e) {
            e.preventDefault();
            asistenciaState.page = 1;
            listar_asistencia();
        })

        .off('reset.asistencia', '#form_main_asistencia')
        .on('reset.asistencia', '#form_main_asistencia', function() {
            window.setTimeout(function() {
                $('#form_main_asistencia #estado').val('0').trigger('change.select2');
                $('#form_main_asistencia #colaborador').val('').trigger('change.select2');
                asistenciaState.search = '';
                $('#asistenciaBuscar').val('');
                listar_asistencia();
            }, 0);
        })

        .off('click.asistencia', '#btnAsistenciaActualizar')
        .on('click.asistencia', '#btnAsistenciaActualizar', listar_asistencia)

        .off('click.asistencia', '#btnAsistenciaIngresar')
        .on('click.asistencia', '#btnAsistenciaIngresar', modal_asistencia)

        .off('click.asistencia', '#btnAsistenciaExcel')
        .on('click.asistencia', '#btnAsistenciaExcel', asistenciaExportExcel)

        .off('click.asistencia', '#btnAsistenciaPdf')
        .on('click.asistencia', '#btnAsistenciaPdf', asistenciaExportPdf)

        .off('input.asistencia', '#asistenciaBuscar')
        .on('input.asistencia', '#asistenciaBuscar', function() {
            asistenciaState.search = this.value || '';
            asistenciaFiltrar();
        })

        .off('click.asistencia', '#asistenciaBuscarLimpiar')
        .on('click.asistencia', '#asistenciaBuscarLimpiar', function() {
            $('#asistenciaBuscar').val('').focus();
            asistenciaState.search = '';
            asistenciaFiltrar();
        })

        .off('change.asistencia', '#asistenciaPageSize')
        .on('change.asistencia', '#asistenciaPageSize', function() {
            var n = parseInt(this.value, 10);

            if (!n) {
                return;
            }

            asistenciaState.pageSize = n;

            if (asistenciaState.view === 'miniatura') {
                asistenciaState.pageSizeMiniatura = n;
            } else {
                asistenciaState.pageSizeDetalle = n;
            }

            asistenciaState.page = 1;
            asistenciaRender();
        })

        .off('click.asistencia', '.asistencia-view-btn')
        .on('click.asistencia', '.asistencia-view-btn', function() {
            asistenciaCambiarVista($(this).data('view'));
        })

        .off('click.asistencia', '#asistenciaPaginacion .asistencia-page-btn')
        .on('click.asistencia', '#asistenciaPaginacion .asistencia-page-btn', function() {
            if (this.disabled) {
                return;
            }

            var page = parseInt($(this).data('page'), 10);

            if (page) {
                asistenciaState.page = page;
                asistenciaRender();
            }
        })

        .off('click.asistencia', '#asistenciaListado .js-asistencia-editar')
        .on('click.asistencia', '#asistenciaListado .js-asistencia-editar', function() {
            var idx = parseInt($(this).data('index'), 10);
            asistenciaEditar(asistenciaState.filtered[idx]);
        })

        .off('click.asistencia', '#asistenciaListado .js-asistencia-eliminar-salida')
        .on('click.asistencia', '#asistenciaListado .js-asistencia-eliminar-salida', function() {
            var idx = parseInt($(this).data('index'), 10);
            asistenciaConfirmarEliminarSalida(asistenciaState.filtered[idx]);
        })

        .off('click.asistencia', '#asistenciaListado .js-asistencia-eliminar')
        .on('click.asistencia', '#asistenciaListado .js-asistencia-eliminar', function() {
            var idx = parseInt($(this).data('index'), 10);
            asistenciaConfirmarEliminar(asistenciaState.filtered[idx]);
        })

        .off('click.asistencia', '.asistencia-toggle-section')
        .on('click.asistencia', '.asistencia-toggle-section', function() {
            asistenciaToggleSection($(this));
        });

    $(window)
        .off('resize.asistencia orientationchange.asistencia')
        .on('resize.asistencia orientationchange.asistencia', function() {
            var target = asistenciaEsMovil() ? 'miniatura' : asistenciaState.preferredView;

            if (asistenciaState.view !== target) {
                asistenciaState.view = target;
                asistenciaState.page = 1;
                asistenciaSincronizarPageSize();
                asistenciaRender();
            }

            asistenciaActualizarBotonesVista();
        });
}

let relojAsistencia;
$(document).on('shown.bs.modal.izzyRelojAsistencia', '#modal_registrar_asistencia', () => {
    showTime();
    clearInterval(relojAsistencia);
    relojAsistencia = setInterval(showTime, 1000);
}).on('hidden.bs.modal.izzyRelojAsistencia', '#modal_registrar_asistencia', () => {
    clearInterval(relojAsistencia);
    horaAsistenciaPendiente?.abort();
});

function showTime() {
    var current = new Date();

    var time = current.toLocaleTimeString('en-US', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false
    });

    $('#formAsistencia #hora').val(time);
}

let horaAsistenciaPendiente;
function actualizarHoraInicioAsistencia() {
    const campo = document.querySelector('#formAsistencia #asistencia_empleado');
    const colaborador = Number(campo?.value);
    horaAsistenciaPendiente?.abort();
    if (!colaborador) return;
    $('#formAsistencia #registro_hora').text('');
    horaAsistenciaPendiente = $.ajax({
        type:'POST',
        url:'<?php echo SERVERURL;?>core/getHoraInicio.php',
        dataType:'json',
        data:{colaborador_id:colaborador}
    }).done(datos => {
        if (campo.isConnected && Number(campo.value) === colaborador) {
            $('#formAsistencia #registro_hora').text(datos?.[0] ?? '');
        }
    });
}
//FIN ASISTENCIA

function getImagenHeader() {
    var url = '<?php echo SERVERURL;?>core/get_image.php';

    // Obtener la URL de la imagen usando Ajax
    $.ajax({
        type: "GET",
        url: url, // Ruta al archivo PHP
        success: function(imageUrl) {
            // Actualizar la imagen en la barra de navegación
            var logoElement = $(".logo"); // Cambiar por el selector correcto
            logoElement.attr("src", imageUrl);
        },
        error: function() {

        }
    });
}

function getEstadoClientes() {
    var url = '<?php echo SERVERURL;?>core/getEstado.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#form_main_clientes #estado_clientes').html("");
            $('#form_main_clientes #estado_clientes').html(data);
            $('#form_main_clientes #estado_clientes').trigger('change.select2');
        }
    });
}

function getCuentasProveedores() {
    var url = '<?php echo SERVERURL;?>core/getCuenta.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#modal_pagosPurchase #metodopago_efectivo_compras').html("");
            $('#modal_pagosPurchase #metodopago_efectivo_compras').html(data);
            $('#modal_pagosPurchase #metodopago_efectivo_compras').trigger('change.select2');
        }
    });
}

$(function() {
    // Función general para contar caracteres
    const countChars = () => {
        $('textarea[charmax]').each(function() {
            const maxLength = $(this).attr('charmax');  // Obtener el valor del atributo 'charmax'
            const currentLength = $(this).val().length;  // Contar los caracteres actuales
            const remainingChars = maxLength - currentLength;  // Calcular los caracteres restantes

            // Mostrar el contador de caracteres dentro del mismo contenedor
            const countDisplay = $(this).siblings('div.char-count');  // Buscar el div .char-count dentro del mismo contenedor
            countDisplay.text(`${remainingChars} caracteres restantes`);  // Actualizar el texto
        });
    }

    // Llamar la función al cargar la página para cada textarea
    countChars();

    // Llamar la función cada vez que se escriba en el textarea
    $('textarea[charmax]').on('input', () => countChars());
});

function formatNumber(number) {
    return $.fn.dataTable.render.number(',', '.', 2, '').display(number);
}

/* =========================================================
   IZZY | Recordatorios de facturación de la propia cuenta
   Solo lectura: no modifica deudas, pagos ni vencimientos.
   Una notificación emergente por etapa y mes en cada navegador.
   ========================================================= */
/* Los avisos son calculados desde facturación, no inventados ni persistidos. */
var izzyAvisoFacturacionActual = null;
var izzyAvisoFacturacionLeido = null;
let izzySecurityAlerts = [];
let izzyBillingBadgeCount = 0;
let izzyAlertRequest = 0;

function izzyRenderNotificationCount() {
    const total = izzyBillingBadgeCount + izzySecurityAlerts.filter(alert => !Number(alert.is_read)).length;
    $('#notification-count').text(total).toggle(total > 0);
    $('#notification-dropdown-count').text(total + ' pendientes').prop('hidden', !total);
    $('#notification-bell').attr('aria-label', total ? 'Notificaciones, ' + total + ' pendientes' : 'Notificaciones');
}

function izzyLoadSecurityAlerts(action = 'alerts') {
    const $security = $('#izzyTwoFactorForm');
    if (!$security.length || <?= json_encode(IZZY_PUBLIC_DEMO) ?>) return;
    const request = ++izzyAlertRequest;
    $.post($security.data('endpoint'), {action, csrf:$security.find('[name="csrf"]').val()}, null, 'json').done(response => {
        if (request !== izzyAlertRequest) return;
        izzySecurityAlerts = Array.isArray(response.alerts) ? response.alerts : [];
        izzyPintarNotificacionesFacturacion();
        izzyRenderNotificationCount();
    });
}

function izzyPintarNotificacionesFacturacion() {
    var aviso = izzyAvisoFacturacionActual;
    var $lista = $('#izzy-notification-items');
    if (!$lista.length) return;

    $lista.empty();
    for (const alert of izzySecurityAlerts) {
        $('<div class="izzy-notification-card is-warning">').toggleClass('izzy-read', Boolean(Number(alert.is_read)))
            .append('<span class="izzy-icon"><i class="fas fa-shield-alt" aria-hidden="true"></i></span>',
                $('<div class="izzy-copy">').append($('<strong>').text(alert.label), $('<time>').text(alert.recorded_at)))
            .appendTo($lista);
    }

    if (!aviso) {
        if (izzySecurityAlerts.length) return;
        $lista.append(
            $('<div class="izzy-notification-card"></div>')
                .append('<span class="izzy-icon"><i class="fas fa-check-circle"></i></span>')
                .append($('<div class="izzy-copy"></div>').append(
                    $('<strong></strong>').text('Sin avisos pendientes'),
                    $('<p></p>').text('Su facturación no tiene recordatorios activos.')
                ))
        );
        return;
    }

    var categoria = aviso.tipo === 'vencido' ? 'error' :
        aviso.tipo === 'recordatorio' ? 'warning' : 'info';
    var icono = categoria === 'error' ? 'fa-exclamation-triangle' :
        categoria === 'warning' ? 'fa-bell' : 'fa-file-invoice';
    var $tarjeta = $('<div class="izzy-notification-card is-' + categoria + '"></div>');
    $tarjeta.toggleClass('izzy-read', aviso === izzyAvisoFacturacionLeido);
    var $contenido = $('<div class="izzy-copy"></div>');
    $contenido.append($('<strong></strong>').text(aviso.titulo || 'Aviso de facturación'));
    $contenido.append($('<p></p>').text(aviso.mensaje || 'Revise su facturación.'));
    if (/^\d{4}-\d{2}$/.test(aviso.periodo || '')) {
        const mes = new Date(aviso.periodo + '-01T00:00:00Z');
        $contenido.append($('<time>').attr('datetime', aviso.periodo).text(
            new Intl.DateTimeFormat('es-HN', {month:'long', year:'numeric', timeZone:'UTC'}).format(mes)));
    }
    $contenido.append($('<a></a>')
        .attr('href', '<?php echo SERVERURL; ?>DetallesFacturacion/')
        .attr('data-izzy-payment-readonly-allowed', '1')
        .text(aviso.tipo === 'factura' ? 'Ver factura' : 'Ver detalles'));
    $tarjeta.append('<span class="izzy-icon"><i class="fas ' + icono + '"></i></span>');
    $tarjeta.append($contenido);
    $lista.prepend($tarjeta);
}

function izzyActualizarAvisosFacturacion(response) {
    var aviso = response.aviso_facturacion || null;
    var $texto = $('#izzy-aviso-facturacion-texto');
    var $contenedor = $('#izzy-aviso-facturacion');
    var $estado = $('#izzy-estado-cuenta-facturacion');

    if (aviso && aviso.tipo) {
        const previous = izzyAvisoFacturacionActual;
        if (previous && ['tipo','etapa','periodo'].every(field => previous[field] === aviso[field]) &&
            previous === izzyAvisoFacturacionLeido) izzyAvisoFacturacionLeido = aviso;
        izzyAvisoFacturacionActual = aviso;
    } else izzyAvisoFacturacionActual = null;
    izzyPintarNotificacionesFacturacion();

    if (!izzyAvisoFacturacionActual) {
        $contenedor.hide();
        $estado.hide();
        return;
    }

    $texto.text(aviso.mensaje || 'Consulte sus documentos de facturación.');
    $contenedor.show();
    $estado.text(aviso.titulo || 'Aviso de facturación').show();

    var clave = 'izzy.aviso.facturacion.' + String(response.cuenta_codigo || '') +
        '.' + String(aviso.periodo || '') + '.' + String(aviso.etapa || '');
    var mostrarEmergente = false;
    try {
        mostrarEmergente = sessionStorage.getItem(clave) !== '1';
    } catch (error) {
        mostrarEmergente = true;
    }

    if (mostrarEmergente && typeof window.showNotify === 'function') {
        var tipo = aviso.tipo === 'vencido' ? 'error' :
            aviso.tipo === 'recordatorio' ? 'warning' : 'info';
        var notificacion = window.showNotify(tipo, aviso.titulo, aviso.mensaje, {
            buttonText: aviso.tipo === 'factura' ? 'Ver factura' : 'Ver detalles',
            buttonUrl: '<?php echo SERVERURL; ?>DetallesFacturacion/',
            onAction: function () {
                window.location.assign('<?php echo SERVERURL; ?>DetallesFacturacion/');
            }
        });
        if (notificacion) {
            try { sessionStorage.setItem(clave, '1'); } catch (error) {}
        }
    }
}

$(document).on('click', '#izzy-mark-notifications-read', function(event) {
    event.preventDefault();
    // "Leída" es solo preferencia visual; la deuda sigue estando pendiente.
    izzyAvisoFacturacionLeido = izzyAvisoFacturacionActual;
    izzyPintarNotificacionesFacturacion();
    izzyLoadSecurityAlerts('read_alerts');
});

$(document).on('click', '#izzy-view-all-notifications', function(event) {
    event.preventDefault();
    const items = (izzyAvisoFacturacionActual || izzySecurityAlerts.length) ? $('#izzy-notification-items').children().clone() : $();
    $('#izzy-all-notification-items').empty().append(items);
    $('#izzy-all-notifications-empty').prop('hidden', items.length > 0);
    $('#izzy-notifications-modal').modal('show', document.getElementById('notification-bell'));
});

$(document).on('click', '#izzy-open-help-center', function(event) {
    event.preventDefault();
    $('#izzy-help-center-modal').modal('show');
});

$(document).on('input', '#izzy-help-search', function() {
    var texto = String($(this).val() || '').toLowerCase().trim();
    $('#izzy-help-articles .izzy-help-topic').each(function() {
        $(this).toggle($(this).text().toLowerCase().indexOf(texto) >= 0);
    });
});

function cargarContadorFacturasPendientes() {
    $.ajax({
        url: '<?php echo SERVERURL; ?>core/facturas/contarFacturasPendientesClientes.php',
        type: 'POST',
        dataType: 'json',
        success: function(response) {
            if (response.type === 'success') {
                const $badgeUsuario = $('#badge-facturas-pendientes-dropdown');

                izzyActualizarAvisosFacturacion(response);

                const pendientes = Math.max(0, Number(response.total_pendientes) || 0);
                izzyBillingBadgeCount = pendientes;
                izzyRenderNotificationCount();
                $badgeUsuario.text(pendientes).toggle(pendientes > 0);

            }
        },
        error: function() {
            // Manejo de errores opcional
        }
    });
}

$(() => {
    cargarContadorFacturasPendientes();
    izzyLoadSecurityAlerts();
    $('#notification-bell').on('click', () => izzyLoadSecurityAlerts());
    setInterval(cargarContadorFacturasPendientes, 300000); // cada 5 minutos
});

// Función para obtener clientes
function getClientesIngresos() {
    $.ajax({
        url: "<?php echo SERVERURL; ?>core/getClientes.php",
        type: "POST",
        dataType: "json",
        success: function(response) {
            const select = $('#formIngresosContables #recibide_ingresos');
            select.empty();
            
            if(response.success) {
                response.data.forEach(cliente => {
                    select.append(`
                        <option value="${cliente.clientes_id}" 
                                data-subtext="${cliente.rtn || 'Sin RTN o Identidad'}">
                            ${cliente.nombre}
                        </option>
                    `);
                });
            } else {
                select.append('<option value="">No hay colaboradores disponibles</option>');
            }
            
            select.trigger('change.select2');
        },
        error: function(xhr) {
            showNotify("error", "Error", "Error de conexión al cargar colaboradores");
            $('#formIngresosContables #recibide_ingresos').html('<option value="">Error al cargar</option>');
            $('#formIngresosContables #recibide_ingresos').trigger('change.select2');
        }
    });
}


let lastState = null;
let lastFacturasCount = null;
let facturaMostrada;
let cajaFacturacionPendiente;
let cajaFacturacionEstado = 2;
let disponibilidadPendiente;

function consultarCajaFacturacion() {
    if (cajaFacturacionPendiente) return cajaFacturacionPendiente;
    cajaFacturacionPendiente = $.ajax({
        type: 'POST', url: '<?php echo SERVERURL; ?>core/getAperturaCajaUsuario.php', dataType: 'json'
    }).done(function (registro) {
        cajaFacturacionEstado = Number(registro?.[0] ?? 2);
        document.dispatchEvent(new CustomEvent('izzy:caja-fiscal', {detail:registro}));
    }).fail(function () {
        cajaFacturacionEstado = 2;
        document.dispatchEvent(new CustomEvent('izzy:caja-fiscal', {detail:[2,0]}));
    }).always(function () {
        cajaFacturacionPendiente = null;
    });
    return cajaFacturacionPendiente;
}

function getConsultarAperturaCaja() {
    return cajaFacturacionEstado;
}

function getTotalFacturasDisponibles() {
    const formulario = document.getElementById('invoice-form');
    if (!formulario) return;
    if (disponibilidadPendiente?.formulario === formulario) return disponibilidadPendiente.solicitud;
    const solicitud = $.ajax({
        type: 'POST', url: '<?php echo SERVERURL; ?>core/getTotalFacturasDisponibles.php', dataType: 'json'
    }).done(function (datos) {
        if (!formulario.isConnected) return;
        if (facturaMostrada !== formulario) {
            facturaMostrada = formulario;
            lastState = lastFacturasCount = null;
        }
        updateCounterUI(datos);
    }).fail(function (_, estado) {
        if (formulario.isConnected && estado !== 'abort') showErrorState();
    }).always(function () {
        if (disponibilidadPendiente?.solicitud === solicitud) disponibilidadPendiente = null;
    });
    disponibilidadPendiente = {formulario, solicitud};
    return solicitud;
}

$(function () {
    if (izzyArranqueRestaurante) return;
    setInterval(() => {
        if (!document.hidden && document.getElementById('invoice-form')) validarAperturaCajaUsuario();
    }, 15000);
});
document.addEventListener('izzy:salir-vista', () => {
    disponibilidadPendiente?.solicitud.abort();
});

function updateCounterUI(datos) {
    const { facturasPendientes, contador, fechaLimite } = datos;
    const counter = $("#mensajeFacturas");
    const daysLeft = parseInt(contador);
    
    // Determinar el estado actual
    const currentState = getCurrentState(facturasPendientes, daysLeft, fechaLimite, datos.estado);
    
    // Solo actualizar si cambió el estado O el número de facturas
    if (currentState !== lastState || facturasPendientes !== lastFacturasCount) {
        lastState = currentState;
        lastFacturasCount = facturasPendientes; // Guardar el nuevo count        
        
        // Aplicar efecto de cambio
        counter.addClass('state-change');
        setTimeout(() => counter.removeClass('state-change'), 300);
        
        // Configurar según estado
        const config = getStateConfig(currentState, facturasPendientes, daysLeft, fechaLimite);
        
        // Actualizar DOM
        counter.html(`<i class="${config.icon}"></i> <div class="counter-content">${config.text}</div>`)
                .removeClass('alert-normal alert-warning alert-danger')
                .addClass(config.class);
    }
    
    // Controlar botones
    updateButtonsState(facturasPendientes, fechaLimite, daysLeft);
}

function getCurrentState(facturasPendientes, daysLeft, fechaLimite, estadoFiscal) {
    if (!fechaLimite || String(fechaLimite).trim() === 'Sin definir') return 'no-config';
    if (estadoFiscal === 'no_iniciada') return 'upcoming';
    if (daysLeft < 0) return 'expired';
    if (facturasPendientes <= 0) return 'blocked';
    if (daysLeft <= 5) return 'danger';
    if (facturasPendientes <= 9) return 'danger';
    if (facturasPendientes <= 30) return 'warning';
    
    return 'normal';
}

function getStateConfig(state, facturasPendientes, daysLeft, fechaLimite) {
    // Formatear número con separadores de mil
    const facturasFormateadas = facturasPendientes.toLocaleString('es-HN');

    // Mensaje de vencimiento solo cuando daysLeft <= 5 o ya venció
    const vencimientoMsg = (daysLeft <= 5) ? 
        `<div class="counter-line days-left">
            ${daysLeft < 0 
                ? 'Las autorizaciones del SAR han vencido.' 
                : (daysLeft === 0 
                    ? '<strong>Las autorizaciones del SAR vencen hoy.</strong>' 
                    : `Las autorizaciones del SAR vencen en <strong>${daysLeft}</strong> día(s).`)}
        </div>` 
        : '';

    const facturasMsg = `<div class="counter-line facturas-count">
                            Quedan <strong>${facturasFormateadas}</strong> factura(s) autorizada(s) por el SAR.
                         </div>`;

    const configs = {
        'normal': {
            icon: 'fas fa-file-invoice',
            class: 'alert-normal',
            text: facturasMsg
        },
        'warning': {
            icon: 'fas fa-hourglass-half',
            class: 'alert-warning',
            text: facturasMsg + vencimientoMsg
        },
        'danger': {
            icon: 'fas fa-exclamation-triangle',
            class: 'alert-danger',
            text: facturasMsg + vencimientoMsg
        },
        upcoming: {
            icon: 'fas fa-calendar-alt',
            class: 'alert-warning',
            text: '<div class="counter-line">La autorización del SAR aún no está vigente.</div>'
        },
        'expired': {
            icon: 'fas fa-calendar-times',
            class: 'alert-danger',
            text: `<div class="counter-line">Las autorizaciones del SAR han vencido.</div>
                   <div class="counter-line">
                       <a href="<?php echo SERVERURL; ?>secuencia/" target="_blank" class="counter-link">Actualizar ahora</a>
                   </div>`
        },
        'blocked': {
            icon: 'fas fa-ban',
            class: 'alert-danger',
            text: `<div class="counter-line">Ha alcanzado el límite de facturas autorizado por el SAR.</div>
                   <div class="counter-line">
                       <a href="<?php echo SERVERURL; ?>secuencia/" target="_blank" class="counter-link">Configurar secuencia</a>
                   </div>`
        },
        'no-config': {
            icon: 'fas fa-calendar-times',
            class: 'alert-warning',
            text: `<div class="counter-line">No se ha definido una fecha límite para las autorizaciones del SAR.</div>
                   <div class="counter-line">
                       <a href="<?php echo SERVERURL; ?>secuencia/" target="_blank" class="counter-link">Establecer fecha</a>
                   </div>`
        }
    };

    return configs[state] || configs['normal'];
}

function updateButtonsState(facturasPendientes, fechaLimite, daysLeft) {
    const facturarBtn = $("#invoice-form #reg_factura");
    // Los botones de caja NO se deben deshabilitar aquí
    
    // Validación de facturas SAR
    const vencimientoPasado = daysLeft < 0;
    const sarDisabled = facturasPendientes <= 0 || !fechaLimite || fechaLimite.trim() === "Sin definir" || vencimientoPasado;
    
    // Validación de caja (2 = cerrada)
    const cajaCerrada = Number(getConsultarAperturaCaja()) !== 1;
    
    // Solo deshabilitar botones de facturación
    izzyEstadoAccion(facturarBtn[0], true, !sarDisabled && !cajaCerrada);

    // Estilos solo para SAR (la caja tiene sus propios estilos)
    if (sarDisabled && !cajaCerrada) {
        facturarBtn.addClass("btn-outline-danger").removeClass("btn-secondary");
    } else {
        facturarBtn.removeClass("btn-outline-danger").addClass("btn-secondary");
    }
}

function showErrorState() {
    $("#mensajeFacturas").html(
        `<i class="fas fa-exclamation-circle"></i> <div class="counter-content">Error al cargar disponibilidad (SAR)</div>`
    ).addClass('alert-danger');
}


function validarAperturaCajaUsuario() {
    const formulario = document.getElementById('invoice-form');
    if (!formulario) return;
    return consultarCajaFacturacion().always(() => {
        if (!formulario.isConnected) return;
        const estado = Number(getConsultarAperturaCaja());
        const abierta = estado === 1;
        const elementos = [
            '#guardar_factura','#add_cliente','#add_vendedor','#addCambio','#addQuotetoBill',
            '#addPayCustomers','#addRows','#removeRows','#notasFactura','#addDraft',
            '#btn_retiro_caja','#btn_ver_caja_factura','#btn_exoneracion'
        ];
        elementos.forEach(selector => izzyEstadoAccion(formulario.querySelector(selector),true,abierta));
        if (!abierta) izzyEstadoAccion(formulario.querySelector('#reg_factura'),true,false);
        for (const [id,visible] of [['#btn_apertura',estado===2],['#btn_cierre',abierta]]) {
            const boton=formulario.querySelector(id);
            if (!boton) continue;
            boton.style.display = '';
            izzyEstadoAccion(boton,visible);
        }
        getTotalFacturasDisponibles();
    });
}
/*FIN CONTEO FACTURAS*/

/*INICIO RETIRO DE CAJA*/
function formatoMonedaRetiro(valor) {
    valor = parseFloat(valor || 0);
    return 'L. ' + valor.toLocaleString('es-HN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function notificarRetiroCaja(tipo, titulo, mensaje) {
    showNotify(tipo, titulo, mensaje);
}

function cargarCategoriasRetiroCaja() {
    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL; ?>core/caja/getCategoriasGastosRetiroCaja.php',
        dataType: 'json',
        success: function (response) {
            var html = '';

            if (response.success && response.data) {
                response.data.forEach(function (item) {
                    html += '<option value="' + item.categoria_gastos_id + '">' + item.nombre + '</option>';
                });
            }

            $('#retiro_categoria_gastos_id').html(html);

            if ($.fn.select2) {
                $('#retiro_categoria_gastos_id').trigger('change.select2');
            }
        }
    });
}

function calcularRetiroCaja() {
    var saldoActual = parseFloat($('#retiro_saldo_actual').val()) || 0;
    var montoRetiro = parseFloat($('#retiro_monto').val()) || 0;
    var saldoFinal = saldoActual - montoRetiro;

    $('#retiro_saldo_final').val(saldoFinal.toFixed(2));
    $('#retiro_saldo_final_text').text(formatoMonedaRetiro(saldoFinal));

    if (saldoActual <= 0) {
        $('#retiro_mensaje_validacion').show().html('No hay dinero disponible en caja para retirar.');
        $('#btn_guardar_retiro_caja').prop('disabled', true);
        return;
    }

    if (montoRetiro <= 0) {
        $('#retiro_mensaje_validacion').hide().html('');
        $('#btn_guardar_retiro_caja').prop('disabled', true);
        return;
    }

    if (montoRetiro > saldoActual) {
        $('#retiro_mensaje_validacion').show().html('No puede retirar más dinero del disponible en caja.');
        $('#btn_guardar_retiro_caja').prop('disabled', true);
        return;
    }

    $('#retiro_mensaje_validacion').hide().html('');
    $('#btn_guardar_retiro_caja').prop('disabled', false);
}

$(document).on('shown.bs.modal', '#modalRetiroCaja', function () {
    $('#formRetiroCaja')[0].reset();
    $('#retiro_mensaje_validacion').hide().html('');
    $('#btn_guardar_retiro_caja').prop('disabled', true);

    cargarCategoriasRetiroCaja();

    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL; ?>core/caja/getSaldoRetiroCaja.php',
        dataType: 'json',
        success: function (response) {
            if (!response.success) {
                $('#retiro_saldo_actual').val('0.00');
                $('#retiro_saldo_actual_text').text('L. 0.00');
                $('#retiro_saldo_final').val('0.00');
                $('#retiro_saldo_final_text').text('L. 0.00');
                $('#retiro_mensaje_validacion').show().html(response.message);
                return;
            }

            $('#retiro_apertura_id').val(response.apertura_id);
            $('#retiro_saldo_actual').val(response.saldo_disponible);
            $('#retiro_saldo_actual_text').text(formatoMonedaRetiro(response.saldo_disponible));
            $('#retiro_saldo_final').val(response.saldo_disponible);
            $('#retiro_saldo_final_text').text(formatoMonedaRetiro(response.saldo_disponible));

            setTimeout(function () {
                $('#retiro_monto').focus();
            }, 400);
        }
    });
});

$(document).on('input', '#retiro_monto', function () {
    calcularRetiroCaja();
});

$(document).on('submit', '#formRetiroCaja', function (e) {
    e.preventDefault();

    calcularRetiroCaja();

    if ($('#btn_guardar_retiro_caja').prop('disabled')) {
        return;
    }

    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL; ?>core/caja/addRetiroCaja.php',
        data: $('#formRetiroCaja').serialize(),
        dataType: 'json',
        beforeSend: function () {
            $('#formRetiroCaja').attr('aria-busy','true');
            $('#btn_guardar_retiro_caja').prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Guardando...');
        },
        success: function (response) {
            $('#btn_guardar_retiro_caja').html('<i class="far fa-save fa-lg mr-1"></i> Registrar retiro');

            if (!response.success) {
                $('#retiro_mensaje_validacion').show().html(response.message);
                calcularRetiroCaja();
                return;
            }

            $('#modalRetiroCaja').modal('hide');

            if (typeof listar_registro_cajas === 'function') {
                listar_registro_cajas();
            }

            notificarRetiroCaja('success', 'Retiro registrado', response.message);
        },
        complete: function () {
            $('#formRetiroCaja').removeAttr('aria-busy');
        },
        error: function () {
            $('#btn_guardar_retiro_caja').html('<i class="far fa-save fa-lg mr-1"></i> Registrar retiro');
            $('#btn_guardar_retiro_caja').prop('disabled', false);
            $('#retiro_mensaje_validacion').show().html('Error al procesar el retiro de caja.');
        }
    });
});
/*FIN RETIRO DE CAJA*/

/* =========================================================
   IZZY | DROPDOWN GLOBAL DE ACCIONES V3
   Portal real al <body>: nunca queda detrás de filas/cards ni es recortado
   por overflow/transform. Se posiciona abajo/arriba/derecha/izquierda según
   el espacio disponible y respeta la capa de los modales.
   ========================================================= */
(function inicializarDropdownAccionesGlobalIZZY() {
    'use strict';

    if (window.IZZYActionDropdown && typeof window.IZZYActionDropdown.destroy === 'function') {
        try { window.IZZYActionDropdown.destroy(); } catch (e) {}
    }

    if (window.jQuery) {
        /* Quitar el manejador global anterior. Los manejadores específicos de
           módulos quedan anulados por el listener capture de este administrador. */
        $(document).off('click', '.js-acciones-toggle');
        $(document).off('click', '.acciones-menu');
        $(document).off('click', '.acciones-menu .accion-item');
        $(document).off('click.accionesGlobal');
        $(document).off('show.bs.modal.accionesGlobal hidden.bs.modal.accionesGlobal');
        $(window).off('scroll.accionesGlobal resize.accionesGlobal');
    }

    var TOGGLE_SELECTOR = [
        '.acciones-dropdown > .js-acciones-toggle',
        '.acciones-dropdown > [data-izzy-actions-icon-only]',
        '.clientes-actions-dropdown > .clientes-acciones-toggle',
        '.menus-actions-dropdown > .menus-acciones-toggle',
        '.planes-actions-dropdown > .planes-acciones-toggle',
        '.secuencia-actions > .dropdown-toggle',
        '.ap-sequence-main-actions > .dropdown-toggle',
        '.ap-sequence-row-actions > .dropdown-toggle',
        '.ap-document-actions > .dropdown-toggle',
        '.ap-company-actions > .dropdown-toggle',
        '.ap-access-actions > .dropdown-toggle'
    ].join(',');

    var ROOT_CLASSES = [
        'clientes-page', 'usuarios-page', 'empresa-page', 'menus-page',
        'planes-page', 'secuencia-page', 'cajas-page', 'asignacion-planes-page'
    ];

    var state = {
        trigger: null,
        dropdown: null,
        originalMenu: null,
        host: null,
        cloneMenu: null,
        raf: 0
    };

    function firstDirectMenu(dropdown) {
        if (!dropdown) return null;
        for (var i = 0; i < dropdown.children.length; i++) {
            if (dropdown.children[i].classList.contains('dropdown-menu')) return dropdown.children[i];
        }
        return dropdown.querySelector('.dropdown-menu');
    }

    function resolveDropdown(trigger) {
        if (!trigger) return null;
        return trigger.closest(
            '.acciones-dropdown,.clientes-actions-dropdown,.menus-actions-dropdown,' +
            '.planes-actions-dropdown,.secuencia-actions,.ap-sequence-main-actions,' +
            '.ap-sequence-row-actions,.ap-document-actions,.ap-company-actions,' +
            '.ap-access-actions,.dropdown'
        );
    }

    function interactiveItems(menu) {
        if (!menu) return [];
        return Array.prototype.slice.call(menu.querySelectorAll('.dropdown-item,.accion-item,a,button'));
    }

    function computedNumber(value, fallback) {
        var n = parseInt(value, 10);
        return isFinite(n) ? n : fallback;
    }

    function hostZIndex(trigger) {
        var modal = trigger ? trigger.closest('.modal.show') : null;
        if (!modal) return 20000; // Por encima de cualquier fila/card del contenido normal.
        var z = computedNumber(window.getComputedStyle(modal).zIndex, 1050);
        return Math.max(20020, z + 20);
    }

    function copyVisibility(originalMenu, cloneMenu) {
        var originals = interactiveItems(originalMenu);
        var clones = interactiveItems(cloneMenu);
        for (var i = 0; i < Math.min(originals.length, clones.length); i++) {
            var cs = window.getComputedStyle(originals[i]);
            if (cs.display === 'none' || cs.visibility === 'hidden') {
                clones[i].style.setProperty('display', 'none', 'important');
            }
        }
    }

    function buildHost(trigger, originalMenu) {
        var host = document.createElement('div');
        host.className = 'izzy-actions-floating-host';
        host.setAttribute('data-izzy-actions-portal', '1');
        host.style.cssText = [
            'position:fixed', 'inset:0', 'width:100vw', 'height:100vh',
            'pointer-events:none', 'overflow:visible', 'z-index:' + hostZIndex(trigger)
        ].join(';');

        for (var i = 0; i < ROOT_CLASSES.length; i++) {
            if (trigger.closest('.' + ROOT_CLASSES[i])) host.classList.add(ROOT_CLASSES[i]);
        }

        var menu = originalMenu.cloneNode(true);
        menu.removeAttribute('id');
        menu.classList.add('show', 'izzy-actions-floating-menu');
        menu.classList.remove('dropdown-menu-right');
        menu.removeAttribute('x-placement');
        menu.removeAttribute('data-popper-placement');
        menu.style.cssText += ';display:block!important;position:fixed!important;right:auto!important;bottom:auto!important;transform:none!important;visibility:hidden;pointer-events:auto;margin:0!important;';

        host.appendChild(menu);
        document.body.appendChild(host);
        copyVisibility(originalMenu, menu);
        return { host: host, menu: menu };
    }

    function clamp(value, min, max) {
        if (max < min) return min;
        return Math.max(min, Math.min(value, max));
    }

    function positionCurrent() {
        if (!state.trigger || !state.cloneMenu || !document.documentElement.contains(state.trigger)) {
            closeCurrent();
            return;
        }

        var rect = state.trigger.getBoundingClientRect();
        var menu = state.cloneMenu;
        var vw = window.innerWidth || document.documentElement.clientWidth || 0;
        var vh = window.innerHeight || document.documentElement.clientHeight || 0;
        var margin = 10;
        var gap = 7;

        menu.style.maxWidth = Math.max(120, vw - (margin * 2)) + 'px';
        menu.style.maxHeight = Math.max(80, vh - (margin * 2)) + 'px';
        menu.style.overflowY = 'auto';
        menu.style.overflowX = 'hidden';
        menu.style.visibility = 'hidden';
        menu.style.left = '0px';
        menu.style.top = '0px';

        var mr = menu.getBoundingClientRect();
        var mw = Math.min(mr.width || 210, Math.max(120, vw - margin * 2));
        var mh = Math.min(mr.height || 1, Math.max(80, vh - margin * 2));

        var spaces = {
            bottom: Math.max(0, vh - rect.bottom - margin),
            top: Math.max(0, rect.top - margin),
            right: Math.max(0, vw - rect.right - margin),
            left: Math.max(0, rect.left - margin)
        };

        var placement = '';
        if (spaces.bottom >= mh + gap) placement = 'bottom';
        else if (spaces.top >= mh + gap) placement = 'top';
        else if (spaces.right >= mw + gap) placement = 'right';
        else if (spaces.left >= mw + gap) placement = 'left';
        else {
            var scores = {
                bottom: spaces.bottom * mw,
                top: spaces.top * mw,
                right: spaces.right * mh,
                left: spaces.left * mh
            };
            placement = 'bottom';
            Object.keys(scores).forEach(function(k) {
                if (scores[k] > scores[placement]) placement = k;
            });
        }

        var top;
        var left;
        if (placement === 'top') {
            top = rect.top - mh - gap;
            left = rect.left;
        } else if (placement === 'right') {
            top = rect.top;
            left = rect.right + gap;
        } else if (placement === 'left') {
            top = rect.top;
            left = rect.left - mw - gap;
        } else {
            top = rect.bottom + gap;
            left = rect.left;
        }

        top = clamp(top, margin, Math.max(margin, vh - mh - margin));
        left = clamp(left, margin, Math.max(margin, vw - mw - margin));

        menu.style.width = mw + 'px';
        menu.style.top = Math.round(top) + 'px';
        menu.style.left = Math.round(left) + 'px';
        menu.style.visibility = 'visible';
        menu.setAttribute('data-placement', placement);
        state.host.style.zIndex = String(hostZIndex(state.trigger));
    }

    function closeCurrent() {
        if (state.raf) {
            window.cancelAnimationFrame(state.raf);
            state.raf = 0;
        }
        if (state.trigger) state.trigger.setAttribute('aria-expanded', 'false');
        if (state.host && state.host.parentNode) state.host.parentNode.removeChild(state.host);
        state.trigger = null;
        state.dropdown = null;
        state.originalMenu = null;
        state.host = null;
        state.cloneMenu = null;
    }

    function openFor(trigger) {
        var dropdown = resolveDropdown(trigger);
        var originalMenu = firstDirectMenu(dropdown);
        if (!dropdown || !originalMenu) return;

        if (state.trigger === trigger) {
            closeCurrent();
            return;
        }

        closeCurrent();

        /* Bootstrap/Popper no debe abrir simultáneamente el menú original. */
        originalMenu.classList.remove('show');
        dropdown.classList.remove('show', 'dropup', 'dropright', 'dropleft');
        originalMenu.removeAttribute('style');

        var portal = buildHost(trigger, originalMenu);
        state.trigger = trigger;
        state.dropdown = dropdown;
        state.originalMenu = originalMenu;
        state.host = portal.host;
        state.cloneMenu = portal.menu;
        trigger.setAttribute('aria-expanded', 'true');
        positionCurrent();
    }

    function proxyPortalAction(target, event) {
        if (!state.cloneMenu || !state.originalMenu) return false;
        var item = target.closest('.dropdown-item,.accion-item,a,button');
        if (!item || !state.cloneMenu.contains(item)) return false;

        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();

        if (item.disabled || item.getAttribute('aria-disabled') === 'true' || item.classList.contains('disabled')) {
            return true;
        }

        var cloneItems = interactiveItems(state.cloneMenu);
        var originals = interactiveItems(state.originalMenu);
        var index = cloneItems.indexOf(item);
        var original = index >= 0 ? originals[index] : null;

        closeCurrent();
        if (original) {
            window.setTimeout(function() {
                try { original.click(); } catch (e) {
                    if (window.jQuery) window.jQuery(original).trigger('click');
                }
            }, 0);
        }
        return true;
    }

    function onDocumentClickCapture(event) {
        if (state.cloneMenu && state.cloneMenu.contains(event.target)) {
            proxyPortalAction(event.target, event);
            return;
        }

        var toggle = event.target.closest ? event.target.closest(TOGGLE_SELECTOR) : null;
        if (toggle) {
            event.preventDefault();
            event.stopPropagation();
            event.stopImmediatePropagation();
            openFor(toggle);
            return;
        }

        if (state.trigger) closeCurrent();
    }

    function onKeydownCapture(event) {
        if (event.key === 'Escape' && state.trigger) {
            event.preventDefault();
            closeCurrent();
        }
    }

    function scheduleReposition() {
        if (!state.trigger || state.raf) return;
        state.raf = window.requestAnimationFrame(function() {
            state.raf = 0;
            positionCurrent();
        });
    }

    function onModalShow() {
        /* Si una acción abre modal, el menú desaparece antes de que aparezca el backdrop. */
        if (state.trigger) closeCurrent();
    }

    document.addEventListener('click', onDocumentClickCapture, true);
    document.addEventListener('keydown', onKeydownCapture, true);
    window.addEventListener('resize', scheduleReposition, { passive: true });
    window.addEventListener('scroll', scheduleReposition, { passive: true, capture: true });

    if (window.jQuery) {
        $(document).off('show.bs.modal.izzyActionsPortal').on('show.bs.modal.izzyActionsPortal', '.modal', onModalShow);
    }

    window.IZZYActionDropdown = {
        open: openFor,
        close: closeCurrent,
        reposition: scheduleReposition,
        isGlobalManager: true,
        destroy: function() {
            closeCurrent();
            document.removeEventListener('click', onDocumentClickCapture, true);
            document.removeEventListener('keydown', onKeydownCapture, true);
            window.removeEventListener('resize', scheduleReposition, { passive: true });
            window.removeEventListener('scroll', scheduleReposition, { passive: true, capture: true });
            if (window.jQuery) $(document).off('show.bs.modal.izzyActionsPortal');
        }
    };

    /* Compatibilidad con código antiguo que llama esta función. */
    window.cerrarDropdownAcciones = closeCurrent;
})();


/* =========================================================
   INICIO MODAL GLOBAL: VISTA PREVIA DE DOCUMENTOS Y REPORTES
========================================================= */

var timeoutLoadingDocumentoPreview = null;
var tipoPreviewDocumentoActual = "documento";

/* =========================================================
   Loading del modal de documentos / reportes
========================================================= */

function mostrarLoadingDocumentoPreview() {
  $("#loadingPreviewDocumento").addClass("is-active");
}

function ocultarLoadingDocumentoPreview() {
  $("#loadingPreviewDocumento").removeClass("is-active");

  if (timeoutLoadingDocumentoPreview) {
    clearTimeout(timeoutLoadingDocumentoPreview);
    timeoutLoadingDocumentoPreview = null;
  }
}

/* =========================================================
   Botón imprimir del modal
========================================================= */

function mostrarBotonImprimirDocumentoPreview() {
  $("#modalPreviewDocumento .modal-documento-preview-btn-print").show();
}

function ocultarBotonImprimirDocumentoPreview() {
  $("#modalPreviewDocumento .modal-documento-preview-btn-print").hide();
}

/* =========================================================
   Preparar URL para documentos PDF normales del sistema
========================================================= */

function prepararUrlDocumentoPreview(urlDocumento) {
  if (!urlDocumento) return "";
  var url = String(urlDocumento).split('#')[0];
  url += (url.indexOf('?') === -1 ? '?' : '&') + '_preview=' + Date.now();
  return url + '#toolbar=1&navpanes=0&scrollbar=1&view=Fit';
}

/* =========================================================
   Abrir documentos PDF normales del sistema en el modal
   Esta función la usan printGastos, printIngresos, facturas, etc.
========================================================= */

function abrirDocumentoEnModal(urlDocumento, tituloDocumento = "Vista previa del documento") {
  if (!urlDocumento) {
    if (typeof showNotify === "function") {
      showNotify("error", "Error", "No se recibió la URL del documento.");
    }

    return;
  }

  var urlPreview = prepararUrlDocumentoPreview(urlDocumento);
  var iframe = $("#iframePreviewDocumento");

  tipoPreviewDocumentoActual = "documento";

  $("#modalPreviewDocumentoLabel").text(tituloDocumento);
  $("#btnAbrirDocumentoNuevaVentana").attr("href", urlDocumento);

  /*
    En documentos internos sí mostramos nuestro botón imprimir.
  */
  mostrarBotonImprimirDocumentoPreview();

  mostrarLoadingDocumentoPreview();

  if (timeoutLoadingDocumentoPreview) {
    clearTimeout(timeoutLoadingDocumentoPreview);
    timeoutLoadingDocumentoPreview = null;
  }

  iframe
    .off("load.previewDocumento")
    .off("load.previewReporteIIS")
    .attr("name", "iframePreviewDocumento")
    .attr("src", "about:blank");

  $("#modalPreviewDocumento").modal({
    backdrop: "static",
    keyboard: true
  });

  $("#modalPreviewDocumento").modal("show");

  iframe.on("load.previewDocumento", function () {
    var srcIframe = $(this).attr("src");

    if (srcIframe && srcIframe !== "about:blank") {
      ocultarLoadingDocumentoPreview();
    }
  });

  iframe.attr("src", urlPreview);

  /*
    Respaldo:
    Algunos navegadores no disparan bien el evento load con visor PDF.
    Esto evita que el loading quede pegado encima del documento.
  */
  timeoutLoadingDocumentoPreview = setTimeout(function () {
    ocultarLoadingDocumentoPreview();
  }, 2500);
}

/* =========================================================
   Abrir reportes Windows / IIS dentro del modal global
========================================================= */

function abrirReporteIISDentroDelModal(urlReporte, tituloReporte = "Vista previa del reporte") {
  if (!urlReporte) {
    if (typeof showNotify === "function") {
      showNotify("error", "Error", "No se recibió la URL del reporte.");
    }

    return;
  }

  var iframe = $("#iframePreviewDocumento");

  tipoPreviewDocumentoActual = "iis";

  $("#modalPreviewDocumentoLabel").text(tituloReporte);
  $("#btnAbrirDocumentoNuevaVentana").attr("href", urlReporte);

  /*
    En reportes Windows/IIS ocultamos nuestro botón imprimir.
    El usuario debe usar el botón imprimir del visor PDF interno.
  */
  ocultarBotonImprimirDocumentoPreview();

  mostrarLoadingDocumentoPreview();

  if (timeoutLoadingDocumentoPreview) {
    clearTimeout(timeoutLoadingDocumentoPreview);
    timeoutLoadingDocumentoPreview = null;
  }

  iframe
    .off("load.previewDocumento")
    .off("load.previewReporteIIS")
    .attr("name", "iframePreviewDocumento")
    .attr("src", "about:blank");

  $("#modalPreviewDocumento").modal({
    backdrop: "static",
    keyboard: false
  });

  $("#modalPreviewDocumento").modal("show");

  iframe.on("load.previewReporteIIS", function () {
    var srcIframe = $(this).attr("src");

    if (srcIframe && srcIframe !== "about:blank") {
      ocultarLoadingDocumentoPreview();
    }
  });

  setTimeout(function () {
    iframe.attr("src", urlReporte);
  }, 150);

  /*
    Respaldo:
    Algunos reportes dentro del iframe no siempre disparan bien el evento load.
    Esto evita que el loading se quede pegado.
  */
  timeoutLoadingDocumentoPreview = setTimeout(function () {
    ocultarLoadingDocumentoPreview();
  }, 2500);
}

/* =========================================================
   viewReport
   Reportes Windows / IIS por GET dentro del modal global
   tituloReporte es opcional.
========================================================= */

function viewReport(params, tituloReporte = "Vista previa del reporte") {
  var url = "<?php echo defined('SERVERURLWINDOWS') ? SERVERURLWINDOWS : ''; ?>";

  if (!url || url.trim() === "") {
    swal({
      title: "Error de conexión",
      content: {
        element: "p",
        attributes: {
          innerHTML: "No se pudo acceder al servidor de reportes. Esto puede deberse a un problema de conexión o a que el servicio no está disponible.<br><br>📌 <b>Pasos recomendados:</b><br>1️⃣ Verifique su conexión a internet.<br>2️⃣ Intente nuevamente en unos minutos.<br>3️⃣ Si el problema persiste, comuníquese con soporte e informe el siguiente código de error: <b>SERVIDOR_NO_RESPONDE</b>."
        }
      },
      icon: "error",
      button: "Entendido",
      dangerMode: true,
      closeOnEsc: false,
      closeOnClickOutside: false
    });

    return;
  }

  if (!params || typeof params !== "object") {
    swal({
      title: "Error",
      text: "No se recibieron los parámetros necesarios para generar el reporte.",
      icon: "error",
      button: "Entendido",
      dangerMode: true,
      closeOnEsc: false,
      closeOnClickOutside: false
    });

    return;
  }

  var separador = url.indexOf("?") === -1 ? "?" : "&";
  var urlReporte = url + separador + new URLSearchParams(params).toString();

  abrirReporteIISDentroDelModal(urlReporte, tituloReporte);
}

/* =========================================================
   enviarFormulario
   Reportes Windows / IIS por POST dentro del iframe del modal
   tituloReporte es opcional.
========================================================= */

function enviarFormulario(url, params, ventana, tituloReporte = "Vista previa del reporte") {
  if (!url || url.trim() === "") {
    swal({
      title: "Error de conexión",
      content: {
        element: "p",
        attributes: {
          innerHTML: "No se pudo acceder al servidor de reportes. Esto puede deberse a un problema de conexión o a que el servicio no está disponible.<br><br>📌 <b>Pasos recomendados:</b><br>1️⃣ Verifique su conexión a internet.<br>2️⃣ Intente nuevamente en unos minutos.<br>3️⃣ Si el problema persiste, comuníquese con soporte."
        }
      },
      icon: "error",
      button: "Entendido",
      dangerMode: true,
      closeOnEsc: false,
      closeOnClickOutside: false
    });

    return;
  }

  if (!params || typeof params !== "object") {
    swal({
      title: "Error",
      text: "No se recibieron los parámetros necesarios para generar el reporte.",
      icon: "error",
      button: "Entendido",
      dangerMode: true,
      closeOnEsc: false,
      closeOnClickOutside: false
    });

    return;
  }

  var iframe = $("#iframePreviewDocumento");

  tipoPreviewDocumentoActual = "iis";

  $("#modalPreviewDocumentoLabel").text(tituloReporte);
  $("#btnAbrirDocumentoNuevaVentana").attr("href", url);

  /*
    En reportes Windows/IIS por POST también ocultamos nuestro botón imprimir.
  */
  ocultarBotonImprimirDocumentoPreview();

  mostrarLoadingDocumentoPreview();

  if (timeoutLoadingDocumentoPreview) {
    clearTimeout(timeoutLoadingDocumentoPreview);
    timeoutLoadingDocumentoPreview = null;
  }

  iframe
    .off("load.previewDocumento")
    .off("load.previewReporteIIS")
    .attr("name", "iframePreviewDocumento")
    .attr("src", "about:blank");

  $("#modalPreviewDocumento").modal({
    backdrop: "static",
    keyboard: false
  });

  $("#modalPreviewDocumento").modal("show");

  iframe.on("load.previewReporteIIS", function () {
    ocultarLoadingDocumentoPreview();
  });

  setTimeout(function () {
    var form = document.createElement("form");

    form.method = "POST";
    form.action = url;
    form.target = "iframePreviewDocumento";
    form.style.display = "none";

    for (var key in params) {
      if (params.hasOwnProperty(key)) {
        var input = document.createElement("input");

        input.type = "hidden";
        input.name = key;
        input.value = params[key];

        form.appendChild(input);
      }
    }

    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
  }, 150);

  /*
    Respaldo:
    Algunos reportes dentro del iframe no siempre disparan bien el evento load.
    Esto evita que el loading se quede pegado.
  */
  timeoutLoadingDocumentoPreview = setTimeout(function () {
    ocultarLoadingDocumentoPreview();
  }, 2500);
}

/* =========================================================
   Imprimir documento cargado en el modal
   Solo aplica para documentos internos del sistema
========================================================= */

function imprimirDocumentoPreview() {
  var iframe = document.getElementById("iframePreviewDocumento");

  if (!iframe) {
    return;
  }

  /*
    Si es reporte Windows/IIS no hacemos nada.
    El botón estará oculto, pero esto evita errores si alguien lo llama manualmente.
  */
  if (tipoPreviewDocumentoActual === "iis") {
    return;
  }

  try {
    if (iframe.contentWindow) {
      iframe.contentWindow.focus();
      iframe.contentWindow.print();
    }
  } catch (error) {
    showNotify('error', 'Error', 'No se pudo imprimir el documento desde el modal.');
  }
}

/* =========================================================
   Limpiar modal al cerrar
========================================================= */

$(document).on("hidden.bs.modal", "#modalPreviewDocumento", function () {
  $("#iframePreviewDocumento")
    .off("load.previewDocumento")
    .off("load.previewReporteIIS")
    .attr("src", "about:blank");

  $("#btnAbrirDocumentoNuevaVentana").attr("href", "#");

  tipoPreviewDocumentoActual = "documento";

  /*
    Dejamos el botón imprimir visible por defecto para los documentos normales.
  */
  mostrarBotonImprimirDocumentoPreview();

  ocultarLoadingDocumentoPreview();
});

/* =========================================================
   FIN MODAL GLOBAL: VISTA PREVIA DE DOCUMENTOS Y REPORTES
========================================================= */

/* =========================================================
   AUTENTICACIÓN ADMINISTRATIVA GLOBAL
   ---------------------------------------------------------
   validarAdminSistema(callback, opciones)

   Sirve para proteger acciones críticas del sistema.
   El PHP valida usuario administrador y guarda auditoría.

   Variables:
   AUTH_ADMIN_SISTEMA_TOKEN
   - Token temporal devuelto por el PHP.

   AUTH_ADMIN_SISTEMA_AUDITORIA_ID
   - ID del registro creado en auditoría.

   AUTH_ADMIN_SISTEMA_CALLBACK
   - Función que se ejecuta después de validar.

   AUTH_ADMIN_SISTEMA_OPCIONES
   - Datos de auditoría enviados al PHP.

   AUTH_ADMIN_SISTEMA_ESPERANDO
   - Controla si el usuario cerró el modal sin validar.
========================================================= */

var AUTH_ADMIN_SISTEMA_TOKEN = '';
var AUTH_ADMIN_SISTEMA_AUDITORIA_ID = 0;
var AUTH_ADMIN_SISTEMA_CALLBACK = null;
var AUTH_ADMIN_SISTEMA_OPCIONES = {};
var AUTH_ADMIN_SISTEMA_ESPERANDO = false;

function enfocarUsuarioAuthAdminSistema() {
    var $usuario = $('#auth_admin_usuario');

    if ($usuario.length > 0) {
        $usuario.trigger('focus');
        $usuario.select();
    }
}

function validarAdminSistema(callback, opciones) {
    opciones = opciones || {};

    AUTH_ADMIN_SISTEMA_CALLBACK = callback;
    AUTH_ADMIN_SISTEMA_OPCIONES = opciones;
    AUTH_ADMIN_SISTEMA_ESPERANDO = true;

    if ($('#modalAutenticacionAdminSistema').length === 0) {
        showNotify('error', 'Modal no encontrado', 'No existe el modal de validación administrativa.');

        if (typeof AUTH_ADMIN_SISTEMA_CALLBACK === 'function') {
            AUTH_ADMIN_SISTEMA_CALLBACK(false, {});
        }

        return;
    }

    if ($('#formAutenticacionAdminSistema').length > 0) {
        $('#formAutenticacionAdminSistema')[0].reset();
    }

    $('#auth_admin_mensaje').html(
        opciones.mensaje || 'Ingrese credenciales de un usuario administrador.'
    );

    $('#btn_validar_auth_admin')
        .prop('disabled', false)
        .html('<i class="fas fa-unlock-alt"></i> Validar');

    $('#modalAutenticacionAdminSistema')
        .off('shown.bs.modal.authAdminSistemaFocus')
        .on('shown.bs.modal.authAdminSistemaFocus', function () {
            enfocarUsuarioAuthAdminSistema();

            setTimeout(function () {
                enfocarUsuarioAuthAdminSistema();
            }, 120);

            setTimeout(function () {
                enfocarUsuarioAuthAdminSistema();
            }, 300);
        });

    $('#modalAutenticacionAdminSistema').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
}

function ejecutarValidacionAdminSistema() {
    var usuario = $.trim($('#auth_admin_usuario').val() || '');
    var password = $('#auth_admin_password').val() || '';

    if (usuario === '' || password === '') {
        showNotify('error', 'Datos requeridos', 'Ingrese usuario y contraseña.');
        enfocarUsuarioAuthAdminSistema();
        return;
    }

    $('#btn_validar_auth_admin')
        .prop('disabled', true)
        .html('<i class="fas fa-spinner fa-spin"></i> Validando...');

    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/auth/validarAdministradorConfig.php',
        dataType: 'json',
        data: {
            usuario: usuario,
            password: password,
            modulo: AUTH_ADMIN_SISTEMA_OPCIONES.modulo || 'Sistema',
            accion: AUTH_ADMIN_SISTEMA_OPCIONES.accion || 'Validación administrativa',
            referencia_id: AUTH_ADMIN_SISTEMA_OPCIONES.referencia_id || '',
            referencia_texto: AUTH_ADMIN_SISTEMA_OPCIONES.referencia_texto || '',
            motivo: AUTH_ADMIN_SISTEMA_OPCIONES.motivo || ''
        },
        success: function (response) {
            $('#btn_validar_auth_admin')
                .prop('disabled', false)
                .html('<i class="fas fa-unlock-alt"></i> Validar');

            if (!response || response.success !== true || response.permitido !== true) {
                showNotify(
                    'error',
                    'Validación rechazada',
                    response && response.message ? response.message : 'Usuario, contraseña o permisos no válidos.'
                );

                $('#auth_admin_password').val('');
                enfocarUsuarioAuthAdminSistema();

                return;
            }

            AUTH_ADMIN_SISTEMA_TOKEN = response.token || '';
            AUTH_ADMIN_SISTEMA_AUDITORIA_ID = parseInt(response.auditoria_admin_id || 0, 10);
            AUTH_ADMIN_SISTEMA_ESPERANDO = false;

            $('#modalAutenticacionAdminSistema').modal('hide');

            if (typeof AUTH_ADMIN_SISTEMA_CALLBACK === 'function') {
                AUTH_ADMIN_SISTEMA_CALLBACK(true, response);
            }
        },
        error: function (xhr) {
            showNotify('warning', 'Aviso', 'No se pudo completar la acción solicitada.');

            $('#btn_validar_auth_admin')
                .prop('disabled', false)
                .html('<i class="fas fa-unlock-alt"></i> Validar');

            showNotify('error', 'Error', 'Error de comunicación al validar administrador.');
            enfocarUsuarioAuthAdminSistema();
        }
    });
}

$(document)
    .off('submit.authAdminSistema', '#formAutenticacionAdminSistema')
    .on('submit.authAdminSistema', '#formAutenticacionAdminSistema', function (e) {
        e.preventDefault();
        ejecutarValidacionAdminSistema();
    });

$(document)
    .off('hidden.bs.modal.authAdminSistema', '#modalAutenticacionAdminSistema')
    .on('hidden.bs.modal.authAdminSistema', '#modalAutenticacionAdminSistema', function () {
        if (AUTH_ADMIN_SISTEMA_ESPERANDO === true) {
            AUTH_ADMIN_SISTEMA_ESPERANDO = false;

            if (typeof AUTH_ADMIN_SISTEMA_CALLBACK === 'function') {
                AUTH_ADMIN_SISTEMA_CALLBACK(false, {});
            }
        }
    });


  //INICIO METODO ANULAR FACTURAS
  function anularFacturas(facturas_id, opciones) {
    opciones = opciones || {};

    swal({
        title: "¿Está seguro?",
        text: "¿Desea anular la factura: # " + getNumeroFactura(facturas_id) + "?",
        content: {
        element: "input",
        attributes: {
            placeholder: "Comentario",
            type: "text"
        }
        },
        icon: "warning",
        buttons: {
        cancel: "Cancelar",
        confirm: {
            text: "¡Sí, anular la factura!",
            closeModal: false
        }
        },
        dangerMode: true,
        closeOnEsc: false,
        closeOnClickOutside: false
    }).then((value) => {
        if (value === null) {
        swal.close();
        return false;
        }

        if ($.trim(value) === "") {
        showNotify('error', 'Error', '¡Necesita escribir algo!');
        swal.close();
        return false;
        }

        anular(facturas_id, value, opciones);
    });
}

function preguntarRegenerarFacturaAnulada(facturas_id, response, opciones) {
  opciones = opciones || {};

  // La regeneración solo se ofrece desde la pantalla de Facturación.
  // Reportes u otros módulos continúan anulando sin intentar cargar el formulario.
  if (opciones.permitir_regenerar !== true) {
    return;
  }

  if ($('#modalRegenerarFactura').length === 0) {
    showNotify(
      'warning',
      'Factura anulada',
      'La factura fue anulada correctamente, pero no se encontró el modal para cargar una copia editable.'
    );
    return;
  }

  var numero = (response && response.factura) ? response.factura : getNumeroFactura(facturas_id);
  var cliente = '';

  // Mostrar el cliente de la factura anulada para que el usuario confirme
  // visualmente que está trabajando sobre el documento correcto.
  try {
    if (response && response.cliente) {
      cliente = $.trim(response.cliente);
    } else if (typeof getNombreClienteFactura === 'function') {
      cliente = $.trim(getNombreClienteFactura(facturas_id) || '');
    }
  } catch (e) {
    cliente = '';
  }

  $('#modalRegenerarFacturaNumero').text(numero || ('ID ' + facturas_id));
  $('#modalRegenerarFacturaCliente').text(cliente || 'Cliente no disponible');
  $('#modalRegenerarFactura')
    .data('facturas-id', parseInt(facturas_id || 0, 10))
    .modal({
      show: true,
      keyboard: false,
      backdrop: 'static'
    });
}

$(document)
  .off('click.regenerarFactura', '#btnRegenerarFacturaConfirmar')
  .on('click.regenerarFactura', '#btnRegenerarFacturaConfirmar', function (e) {
    e.preventDefault();

    var $modal = $('#modalRegenerarFactura');
    var facturas_id = parseInt($modal.data('facturas-id') || 0, 10);

    if (facturas_id <= 0) {
      showNotify('error', 'Error', 'No se pudo identificar la factura anulada.');
      return;
    }

    if (typeof window.cargarFacturaEnFormulario !== 'function') {
      showNotify(
        'error',
        'No se pudo cargar la factura',
        'La función para cargar la factura en la vista de facturación no está disponible en esta pantalla.'
      );
      return;
    }

    $(this).prop('disabled', true)
      .html('<i class="fas fa-spinner fa-spin mr-1"></i> Cargando...');

    var carga = window.cargarFacturaEnFormulario(facturas_id, {
      modo: 'regenerar',
      cerrarModal: true,
      notificar: true
    });

    $.when(carga).done(function () {
      $modal.modal('hide');
    }).always(function () {
      $('#btnRegenerarFacturaConfirmar')
        .prop('disabled', false)
        .html('<i class="fas fa-file-import mr-1"></i> Cargar para corregir');
    });
  });

$(document)
  .off('hidden.bs.modal.regenerarFactura', '#modalRegenerarFactura')
  .on('hidden.bs.modal.regenerarFactura', '#modalRegenerarFactura', function () {
    $(this).removeData('facturas-id');
    $('#modalRegenerarFacturaNumero').text('');
    $('#modalRegenerarFacturaCliente').text('');
    $('#btnRegenerarFacturaConfirmar')
      .prop('disabled', false)
      .html('<i class="fas fa-file-import mr-1"></i> Cargar para corregir');
  });

function anular(facturas_id, comentario, opciones) {
  opciones = opciones || {};

  $.ajax({
    type: 'POST',
    url: '<?php echo SERVERURL; ?>core/anularFactura.php',
    async: true,
    timeout: 45000,
    dataType: 'json',
    data: {
      facturas_id: facturas_id,
      comentario: comentario
    },
    success: function (response) {
      swal.close();

      if (response && response.success === true) {
        showNotify(
          'success',
          'Factura anulada',
          response.message || 'La factura ha sido anulada con éxito'
        );

        // Se conservan los refrescos existentes y solo se ejecutan si están disponibles.
        if (typeof listar_reporte_ventas === 'function') {
          listar_reporte_ventas();
        }

        if (typeof listar_busqueda_bill === 'function') {
          listar_busqueda_bill();
        }

        if (typeof listar_busqueda_cuentas_por_cobrar_clientes === 'function') {
          listar_busqueda_cuentas_por_cobrar_clientes();
        }

        // La pregunta aparece después de que la anulación terminó y el backend hizo COMMIT.
        preguntarRegenerarFacturaAnulada(facturas_id, response, opciones);
      } else {
        showNotify(
          'error',
          'Error',
          response && response.message ? response.message : 'La factura no se puede anular'
        );
      }
    },
    error: function (xhr, status, error) {
      swal.close();

      if (xhr && xhr.status === 401) {
          showNotify('error', 'Sesión expirada', 'Debe iniciar sesión nuevamente.');
          return;
      }

      if (xhr && xhr.status === 403) {
          showNotify('error', 'Acceso denegado', 'No tiene permisos para anular esta factura.');
          return;
      }

      if (status === 'timeout') {
          showNotify(
              'error',
              'Tiempo agotado',
              'La anulación tardó demasiado. Revise si la factura fue anulada antes de intentarlo otra vez.'
          );
          return;
      }

      showNotify(
          'error',
          'Error',
          'No se pudo anular la factura. Intente nuevamente.'
      );
    }
  });
}
  //FIN METODO ANULAR FACTURAS

// =========================================================
// CATEGORÍAS DE GASTOS | PÚBLICO GLOBAL
// Integrado en main.php para Cheques, Egresos y futuros módulos.
// El HTML del modal vive en vistasModals.php.
// =========================================================
(function($){
    'use strict';

    if (window.CategoriasGastosPublico && window.CategoriasGastosPublico.inicializado) {
        return;
    }

    var CAT = {
        rows: [],
        filtered: [],
        page: 1,
        pageSize: 5,
        pageSizeDetalle: 5,
        pageSizeMiniatura: 6,
        search: '',
        view: 'detalle',
        preferredView: 'detalle',
        editing: false,
        inicializado: true
    };

    window.CategoriasGastosPublico = CAT;
    var CAT_SERVERURL = '<?php echo SERVERURL;?>';

    function catUrl(path) {
        return CAT_SERVERURL + String(path || '').replace(/^\/+/, '');
    }

function esc(v) {
        return $('<div>').text(v == null ? '' : String(v)).html();
    }

    function notifyFromResponse(r, fallbackTitle, fallbackText) {
        if (r && r.success) {
            showNotify('success', r.title || fallbackTitle || 'Éxito', r.text || r.message || fallbackText || 'Operación realizada correctamente.');
            return true;
        }
        showNotify('error', r && r.title ? r.title : (fallbackTitle || 'Error'), r && (r.text || r.message) ? (r.text || r.message) : (fallbackText || 'No se pudo completar la operación.'));
        return false;
    }

    function resetForm() {
        var form = document.getElementById('formCategoriaEgresos');
        if (form) form.reset();

        $('#formCategoriaEgresos')
            .attr('action', catUrl('ajax/addCategoriaEgresos.php'))
            .attr('data-form', 'save');

        $('#categoria_gastos_id').val('');
        $('#es_inversion').prop('checked', false);
        $('#categoriaFormTitulo').text('Nueva Categoría');
        $('#categoriaEditandoBadge').addClass('d-none');
        $('#regCategoriaEgresos').removeClass('btn-primary').addClass('btn-success')
            .html('<i class="fas fa-save mr-1"></i><span>Registrar</span>');

        CAT.editing = false;
    }

    function abrirEdicion(row) {
        if (!row) return;

        CAT.editing = true;

        $('#formCategoriaEgresos')
            .attr('action', catUrl('ajax/modificarCategoriaEgresos.php'))
            .attr('data-form', 'update');

        $('#categoria_gastos_id').val(row.categoria_gastos_id);
        $('#categoria').val(row.nombre || '');
        $('#es_inversion').prop('checked', parseInt(row.es_inversion || 0, 10) === 1);

        $('#categoriaFormTitulo').text('Editar Categoría');
        $('#categoriaEditandoBadge').removeClass('d-none');
        $('#regCategoriaEgresos').removeClass('btn-success').addClass('btn-primary')
            .html('<i class="fas fa-sync-alt mr-1"></i><span>Actualizar</span>');

        $('#modalCategoriasEgresos .modal-body').animate({scrollTop:0},160);
        setTimeout(function(){$('#categoria').focus().select();},180);
    }

    function acciones(row, idx) {
        var inversion = parseInt(row.es_inversion || 0,10) === 1;
        var activa = parseInt(row.estado || 0,10) === 1;

        var html =
            '<button type="button" class="dropdown-item accion-item js-cat-editar" data-index="'+idx+'">'+
                '<span class="accion-icon accion-icon-primary"><i class="fas fa-edit"></i></span>'+
                '<span class="accion-label">Editar</span>'+
            '</button>';

        html +=
            '<button type="button" class="dropdown-item accion-item js-cat-inversion" data-index="'+idx+'">'+
                '<span class="accion-icon '+(inversion?'accion-icon-eliminar':'accion-icon-success')+'">'+
                    '<i class="fas '+(inversion?'fa-times-circle':'fa-seedling')+'"></i>'+
                '</span>'+
                '<span class="accion-label">'+(inversion?'Quitar inversión':'Marcar inversión')+'</span>'+
            '</button>';

        html +=
            '<button type="button" class="dropdown-item accion-item js-cat-estado" data-index="'+idx+'">'+
                '<span class="accion-icon '+(activa?'accion-icon-warning':'accion-icon-success')+'">'+
                    '<i class="fas '+(activa?'fa-toggle-off':'fa-toggle-on')+'"></i>'+
                '</span>'+
                '<span class="accion-label">'+(activa?'Inactivar':'Activar')+'</span>'+
            '</button>';

        html +=
            '<button type="button" class="dropdown-item accion-item js-cat-eliminar" data-index="'+idx+'">'+
                '<span class="accion-icon accion-icon-danger"><i class="fas fa-trash-alt"></i></span>'+
                '<span class="accion-label">Eliminar</span>'+
            '</button>';

        return '<div class="dropdown acciones-dropdown">'+
            '<button type="button" class="btn btn-sm btn-acciones js-acciones-toggle" aria-haspopup="true" aria-expanded="false">'+
                '<i class="fas fa-cog"></i><span>Acciones</span>'+
            '</button>'+
            '<div class="dropdown-menu dropdown-menu-right acciones-menu">'+html+'</div>'+
        '</div>';
    }

    function badgeTipo(row) {
        return parseInt(row.es_inversion || 0,10) === 1
            ? '<span class="badge-cat-inversion"><i class="fas fa-seedling"></i> Inversión</span>'
            : '<span class="badge-cat-normal"><i class="fas fa-receipt"></i> Gasto normal</span>';
    }

    function badgeEstado(row) {
        return parseInt(row.estado || 0,10) === 1
            ? '<span class="badge-cat-activa"><i class="fas fa-check-circle"></i> Activo</span>'
            : '<span class="badge-cat-inactiva"><i class="fas fa-times-circle"></i> Inactivo</span>';
    }

    function actualizarResumen() {
        var total = CAT.filtered.length;
        var activas = 0, inactivas = 0, inversion = 'Ninguna';

        CAT.filtered.forEach(function(r){
            if (parseInt(r.estado || 0,10) === 1) activas++; else inactivas++;
            if (parseInt(r.es_inversion || 0,10) === 1) inversion = r.nombre || 'Asignada';
        });

        $('#catFooterTotal').text(total);
        $('#catFooterActivas').text(activas);
        $('#catFooterInactivas').text(inactivas);
        $('#catFooterInversion').text(inversion);
    }


    var CAT_STORAGE_VISTA = 'izzy.categorias.gastos.vista';

    function categoriaEsMovil() {
        return window.matchMedia
            ? window.matchMedia('(max-width: 767.98px)').matches
            : $(window).width() <= 767;
    }

    function categoriaSincronizarVista() {
        if (categoriaEsMovil()) CAT.view = 'miniatura';

        $('.categoria-view-btn[data-view="detalle"]')
            .toggleClass('d-none', categoriaEsMovil())
            .prop('disabled', categoriaEsMovil())
            .attr('aria-hidden', categoriaEsMovil() ? 'true' : 'false');

        $('.categoria-view-btn').removeClass('active').attr('aria-pressed','false');
        $('.categoria-view-btn[data-view="'+CAT.view+'"]').addClass('active').attr('aria-pressed','true');

        $('#categoriasGastosListadoPublico')
            .removeClass('vista-detalle vista-miniatura')
            .addClass('vista-'+CAT.view);
    }

    function categoriaSincronizarPageSize() {
        var mini = CAT.view === 'miniatura';
        var opciones = mini ? [6,12,18,30] : [5,10,25,50];
        var preferido = mini ? CAT.pageSizeMiniatura : CAT.pageSizeDetalle;

        if (opciones.indexOf(preferido) === -1) preferido = opciones[0];
        CAT.pageSize = preferido;

        var $size = $('#categoriaPageSizePublico').empty();
        opciones.forEach(function(n){ $size.append($('<option>').val(n).text(n)); });
        $size.val(String(preferido));
    }

    function filtrar() {
        var q = $.trim(CAT.search || '').toLowerCase();

        CAT.filtered = !q ? CAT.rows.slice() : CAT.rows.filter(function(r){
            var text = [
                r.nombre,
                parseInt(r.es_inversion || 0,10) === 1 ? 'inversion inversión reposicion reposición' : 'gasto normal',
                parseInt(r.estado || 0,10) === 1 ? 'activo activa' : 'inactivo inactiva',
                r.date_write
            ].map(function(v){return String(v == null ? '' : v).toLowerCase();}).join(' ');

            return text.indexOf(q) !== -1;
        });

        CAT.page = 1;
        actualizarResumen();
        render();
    }

    function renderPaginacion(totalPages) {
        var c = CAT.page, html = '';

        function b(label, page, disabled, active, icon) {
            return '<button type="button" class="categoria-page-btn'+(active?' active':'')+'" data-page="'+page+'" '+(disabled?'disabled':'')+'>'+
                (icon?'<i class="'+icon+' mr-1"></i>':'')+label+
            '</button>';
        }

        html += b('Inicio',1,c===1,false,'fas fa-angle-double-left');
        html += b('Anterior',c-1,c===1,false,'fas fa-angle-left');

        var from = Math.max(1,c-2);
        var to = Math.min(totalPages,from+4);
        from = Math.max(1,to-4);

        for (var p=from;p<=to;p++) html += b(String(p),p,false,p===c,'');

        html += b('Siguiente',c+1,c===totalPages,false,'fas fa-angle-right');
        html += b('Final',totalPages,c===totalPages,false,'fas fa-angle-double-right');

        $('#categoriasPublicoPaginacion').html(html);
    }

    function renderDetalleCategorias(pageRows, offset) {
        var html = '';

        pageRows.forEach(function(row,i){
            var idx = offset+i;
            html +=
                '<article class="categoria-div-row">'+
                    '<div class="categoria-cell categoria-name-cell">'+
                        '<span class="categoria-cell-label">Categoría</span>'+
                        '<span class="categoria-name-icon"><i class="fas fa-tag"></i></span>'+
                        '<strong>'+esc(row.nombre)+'</strong>'+
                    '</div>'+
                    '<div class="categoria-cell"><span class="categoria-cell-label">Tipo</span>'+badgeTipo(row)+'</div>'+
                    '<div class="categoria-cell"><span class="categoria-cell-label">Estado</span>'+badgeEstado(row)+'</div>'+
                    '<div class="categoria-cell"><span class="categoria-cell-label">Fecha</span><span>'+esc(row.date_write || 'Sin fecha')+'</span></div>'+
                    '<div class="categoria-cell categoria-actions-cell"><span class="categoria-cell-label">Acciones</span>'+acciones(row,idx)+'</div>'+
                '</article>';
        });

        return html;
    }

    function renderMiniaturaCategorias(pageRows, offset) {
        var html = '<div class="categoria-mini-grid">';

        pageRows.forEach(function(row,i){
            var idx = offset+i;

            html +=
                '<article class="categoria-mini-card">'+
                    '<div class="categoria-mini-line"></div>'+
                    '<div class="categoria-mini-head">'+
                        '<span class="categoria-name-icon"><i class="fas fa-tag"></i></span>'+
                        '<div class="categoria-mini-title">'+
                            '<h4>'+esc(row.nombre)+'</h4>'+
                            '<span>'+esc(row.date_write || 'Sin fecha')+'</span>'+
                        '</div>'+
                        badgeEstado(row)+
                    '</div>'+
                    '<div class="categoria-mini-body">'+
                        '<div class="categoria-mini-field">'+
                            '<span>Clasificación</span>'+
                            badgeTipo(row)+
                        '</div>'+
                        '<div class="categoria-mini-field">'+
                            '<span>Estado</span>'+
                            badgeEstado(row)+
                        '</div>'+
                    '</div>'+
                    '<div class="categoria-mini-footer">'+acciones(row,idx)+'</div>'+
                '</article>';
        });

        return html + '</div>';
    }

    function render() {
        var rows = CAT.filtered || [];

        categoriaSincronizarVista();
        $('.categoria-div-header').toggle(CAT.view === 'detalle' && !categoriaEsMovil());

        if (!rows.length) {
            $('#categoriasGastosListadoPublico').html(
                '<div class="categoria-empty">'+
                    '<i class="fas fa-tags"></i>'+
                    '<strong>Sin categorías</strong>'+
                    '<span>No se encontraron categorías con la búsqueda actual.</span>'+
                '</div>'
            );
            $('#categoriasPublicoInfo').text('0 registros');
            $('#categoriasPublicoPaginacion').empty();
            return;
        }

        var pages = Math.max(1,Math.ceil(rows.length/CAT.pageSize));
        if (CAT.page > pages) CAT.page = pages;

        var offset = (CAT.page-1)*CAT.pageSize;
        var pageRows = rows.slice(offset,offset+CAT.pageSize);

        $('#categoriasGastosListadoPublico').html(
            CAT.view === 'miniatura'
                ? renderMiniaturaCategorias(pageRows,offset)
                : renderDetalleCategorias(pageRows,offset)
        );

        $('#categoriasPublicoInfo').text(
            'Mostrando '+(offset+1)+' a '+Math.min(offset+pageRows.length,rows.length)+' de '+rows.length+' registros'
        );

        renderPaginacion(pages);

        if (typeof getPermisosTipoUsuarioAccesosTable === 'function' &&
            typeof getPrivilegioTipoUsuario === 'function') {
            try { getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario()); } catch(e){}
        }
    }

    function listar_categoria_egresos() {
        $('#categoriasGastosListadoPublico').html(
            '<div class="categoria-empty"><i class="fas fa-spinner fa-spin"></i><strong>Cargando categorías</strong><span>Consultando información...</span></div>'
        );

        $.ajax({
            type:'POST',
            url:catUrl('core/llenarDataTableCategoriaEgresos.php'),
            dataType:'json'
        }).done(function(resp){
            CAT.rows = resp && Array.isArray(resp.data) ? resp.data : [];
            CAT.search = $('#buscarCategoriasPublico').val() || '';
            filtrar();
        }).fail(function(xhr){
            CAT.rows = [];
            CAT.filtered = [];
            actualizarResumen();
            render();
            showNotify('error','Error de comunicación','No se pudieron cargar las categorías de gastos.');
            console.error(xhr.responseText);
        });
    }

    window.listar_categoria_egresos = listar_categoria_egresos;

    window.modal_categorias_contabilidad = function() {
        resetForm();
        CAT.search = '';
        $('#buscarCategoriasPublico').val('');

        var saved = 'detalle';
        try { saved = localStorage.getItem(CAT_STORAGE_VISTA) || 'detalle'; } catch(e){}
        CAT.preferredView = saved === 'miniatura' ? 'miniatura' : 'detalle';
        CAT.view = categoriaEsMovil() ? 'miniatura' : CAT.preferredView;
        categoriaSincronizarPageSize();
        categoriaSincronizarVista();

        listar_categoria_egresos();

        $('#modalCategoriasEgresos').modal({
            show:true,
            keyboard:true,
            backdrop:'static'
        });

        $('#modalCategoriasEgresos').one('shown.bs.modal',function(){
            $('#categoria').focus();
        });
    };

    function refrescarDependencias() {
        $(document).trigger('categoriasGastos:actualizadas');

        if (typeof window.getCategoriaGastos === 'function') {
            try { window.getCategoriaGastos(); } catch(e){}
        }
    }

    function postJson(url, data, successTitle, successText, after) {
        $.ajax({
            type:'POST',
            url:url,
            data:data,
            dataType:'json'
        }).done(function(r){
            if (notifyFromResponse(r,successTitle,successText)) {
                listar_categoria_egresos();
                refrescarDependencias();
                if (typeof after === 'function') after(r);
            }
        }).fail(function(xhr){
            showNotify('error','Error de comunicación','No se pudo completar la operación.');
            console.error(xhr.responseText);
        });
    }

    function guardarCategoria() {
        var categoria = $.trim($('#categoria').val() || '');
        if (!categoria) {
            showNotify('warning','Campo requerido','Debe ingresar el nombre de la categoría.');
            $('#categoria').focus();
            return;
        }

        var form = $('#formCategoriaEgresos');
        var editar = !!$('#categoria_gastos_id').val();
        var url = editar
            ? catUrl('ajax/modificarCategoriaEgresos.php')
            : catUrl('ajax/addCategoriaEgresos.php');

        swal({
            title: editar ? '¿Actualizar categoría?' : '¿Registrar categoría?',
            text: editar
                ? 'Se actualizará la categoría '+categoria+'.'
                : 'Se registrará la categoría '+categoria+'.',
            icon:'warning',
            buttons:{
                cancel:{text:'Cancelar',visible:true},
                confirm:{text:editar?'Sí, actualizar':'Sí, registrar'}
            },
            closeOnEsc:false,
            closeOnClickOutside:false
        }).then(function(ok){
            if (!ok) return;

            var $btn = $('#regCategoriaEgresos')
                .prop('disabled',true)
                .html('<i class="fas fa-spinner fa-spin mr-1"></i><span>Guardando...</span>');

            $.ajax({
                type:'POST',
                url:url,
                data:form.serialize(),
                dataType:'json'
            }).done(function(r){
                if (notifyFromResponse(
                    r,
                    editar ? 'Categoría actualizada' : 'Categoría registrada',
                    editar ? 'La categoría fue actualizada correctamente.' : 'La categoría fue registrada correctamente.'
                )) {
                    resetForm();
                    listar_categoria_egresos();
                    refrescarDependencias();
                    $('#categoria').focus();
                }
            }).fail(function(xhr){
                showNotify('error','Error de comunicación','No se pudo guardar la categoría.');
                console.error(xhr.responseText);
            }).always(function(){
                $btn.prop('disabled',false);
                if (CAT.editing) {
                    $btn.removeClass('btn-success').addClass('btn-primary').html('<i class="fas fa-sync-alt mr-1"></i><span>Actualizar</span>');
                } else {
                    $btn.removeClass('btn-primary').addClass('btn-success').html('<i class="fas fa-save mr-1"></i><span>Registrar</span>');
                }
            });
        });
    }

    function cambiarInversion(row) {
        var actual = parseInt(row.es_inversion || 0,10) === 1;
        var nuevo = actual ? 0 : 1;

        swal({
            title:'Confirmar cambio',
            text:nuevo === 1
                ? '¿Marcar '+row.nombre+' como inversión/reposición? Si otra categoría está marcada, se quitará automáticamente.'
                : '¿Quitar la marca de inversión/reposición a '+row.nombre+'?',
            icon:'warning',
            buttons:{cancel:{text:'Cancelar',visible:true},confirm:{text:'Sí, confirmar'}},
            closeOnEsc:false,closeOnClickOutside:false
        }).then(function(ok){
            if (!ok) return;
            postJson(
                catUrl('core/setInversionCategoriaGastos.php'),
                {categoria_gastos_id:row.categoria_gastos_id,es_inversion:nuevo},
                'Clasificación actualizada',
                'La clasificación especial fue actualizada.'
            );
        });
    }

    function cambiarEstado(row) {
        var actual = parseInt(row.estado || 0,10);
        var nuevo = actual === 1 ? 0 : 1;

        swal({
            title:'Confirmar cambio',
            text:'¿Desea '+(nuevo === 1 ? 'activar' : 'inactivar')+' la categoría '+row.nombre+'?',
            icon:'warning',
            buttons:{cancel:{text:'Cancelar',visible:true},confirm:{text:'Sí, confirmar'}},
            closeOnEsc:false,closeOnClickOutside:false
        }).then(function(ok){
            if (!ok) return;
            postJson(
                catUrl('core/cambiarEstadoCategoriaGastos.php'),
                {categoria_gastos_id:row.categoria_gastos_id,estado:nuevo},
                'Estado actualizado',
                'El estado de la categoría fue actualizado.'
            );
        });
    }

    function eliminar(row) {
        swal({
            title:'¿Eliminar categoría?',
            text:'Se intentará eliminar la categoría '+row.nombre+'.',
            icon:'warning',
            buttons:{cancel:{text:'Cancelar',visible:true},confirm:{text:'Sí, eliminar'}},
            dangerMode:true,
            closeOnEsc:false,
            closeOnClickOutside:false
        }).then(function(ok){
            if (!ok) return;
            postJson(
                catUrl('core/deleteCategoriaGastos.php'),
                {categoria_gastos_id:row.categoria_gastos_id,categoria:row.nombre},
                'Categoría eliminada',
                'La categoría fue eliminada correctamente.',
                function(){ if (String($('#categoria_gastos_id').val()) === String(row.categoria_gastos_id)) resetForm(); }
            );
        });
    }

    function excel() {
        var rows = CAT.filtered || [];

        if (!rows.length) {
            showNotify('warning','Sin datos','No hay categorías para exportar.');
            return;
        }

        if (typeof JSZip === 'undefined') {
            showNotify('error','Excel no disponible','JSZip no está disponible.');
            return;
        }

        function xe(v){return String(v==null?'':v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
        function xc(i){var n='';while(i>=0){n=String.fromCharCode((i%26)+65)+n;i=Math.floor(i/26)-1;}return n;}
        function cell(ref,v,s){return '<c r="'+ref+'" s="'+s+'" t="inlineStr"><is><t>'+xe(v)+'</t></is></c>';}

        var rs=[];
        rs.push('<row r="1" ht="30" customHeight="1">'+cell('A1','IZZY • CATEGORÍAS DE GASTOS',1)+'</row>');
        rs.push('<row r="2">'+cell('A2','Registros: '+rows.length+' • Generado: '+new Date().toLocaleDateString('es-HN'),2)+'</row>');
        var headers=['Categoría','Tipo','Estado','Fecha'];
        rs.push('<row r="4" ht="26" customHeight="1">'+headers.map(function(h,i){return cell(xc(i)+'4',h,3);}).join('')+'</row>');

        rows.forEach(function(r,i){
            var rr=5+i;
            var vals=[
                r.nombre,
                parseInt(r.es_inversion||0,10)===1?'Inversión/reposición':'Gasto normal',
                parseInt(r.estado||0,10)===1?'Activo':'Inactivo',
                r.date_write||''
            ];
            rs.push('<row r="'+rr+'">'+vals.map(function(v,c){return cell(xc(c)+rr,v,4);}).join('')+'</row>');
        });

        var last=4+rows.length;
        var sheet='<'+'?xml version="1.0" encoding="UTF-8" standalone="yes"?>'+
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'+
            '<dimension ref="A1:D'+last+'"/><sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'+
            '<cols><col min="1" max="1" width="34" customWidth="1"/><col min="2" max="4" width="22" customWidth="1"/></cols>'+
            '<sheetData>'+rs.join('')+'</sheetData><autoFilter ref="A4:D'+last+'"/><mergeCells count="2"><mergeCell ref="A1:D1"/><mergeCell ref="A2:D2"/></mergeCells></worksheet>';

        var styles='<'+'?xml version="1.0" encoding="UTF-8" standalone="yes"?>'+
            '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="5"><font><sz val="10"/><name val="Calibri"/></font><font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><sz val="9"/><color rgb="FF5E6C84"/><name val="Calibri"/></font><font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><sz val="10"/><color rgb="FF172B4D"/><name val="Calibri"/></font></fonts><fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF17324D"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF0EA5A8"/></patternFill></fill></fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFDDE3EA"/></left><right style="thin"><color rgb="FFDDE3EA"/></right><top style="thin"><color rgb="FFDDE3EA"/></top><bottom style="thin"><color rgb="FFDDE3EA"/></bottom><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0"/><xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" wrapText="1"/></xf><xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

        var wb='<'+'?xml version="1.0" encoding="UTF-8" standalone="yes"?>'+'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Categorías" sheetId="1" r:id="rId1"/></sheets></workbook>';
        var wr='<'+'?xml version="1.0" encoding="UTF-8" standalone="yes"?>'+'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        var rr='<'+'?xml version="1.0" encoding="UTF-8" standalone="yes"?>'+'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        var ct='<'+'?xml version="1.0" encoding="UTF-8" standalone="yes"?>'+'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';

        var zip=new JSZip();
        zip.file('[Content_Types].xml',ct);
        zip.folder('_rels').file('.rels',rr);
        zip.folder('xl').file('workbook.xml',wb);
        zip.folder('xl').file('styles.xml',window.izzyExcelBordesEstilos(styles));
        zip.folder('xl').folder('_rels').file('workbook.xml.rels',wr);
        zip.folder('xl').folder('worksheets').file('sheet1.xml',window.izzyExcelBordesHoja(sheet));

        var opts={type:'blob',mimeType:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',compression:'DEFLATE'};
        var promise=typeof zip.generateAsync==='function'?zip.generateAsync(opts):Promise.resolve(zip.generate(opts));

        promise.then(function(blob){
            var url=URL.createObjectURL(blob), a=document.createElement('a');
            a.href=url;a.download='Categorias_Gastos.xlsx';document.body.appendChild(a);a.click();a.remove();
            setTimeout(function(){URL.revokeObjectURL(url);},1000);
        }).catch(function(e){
            console.error(e);
            showNotify('error','Excel','No se pudo generar el Excel.');
        });
    }

    function logo(callback) {
        if (typeof imagen === 'string' && imagen.indexOf('data:image/') === 0) {
            callback(imagen);
            return;
        }

        $.ajax({
            type:'GET',
            url:catUrl('core/get_image.php'),
            dataType:'text',
            timeout:15000
        }).done(function(src){
            src=$.trim(src||'');
            if(!src){callback(null);return;}
            var img=new Image();img.crossOrigin='Anonymous';
            img.onload=function(){
                try{
                    var c=document.createElement('canvas');
                    c.width=img.naturalWidth||img.width;c.height=img.naturalHeight||img.height;
                    c.getContext('2d').drawImage(img,0,0);
                    callback(c.toDataURL('image/png'));
                }catch(e){callback(null);}
            };
            img.onerror=function(){callback(null);};
            img.src=src;
        }).fail(function(){callback(null);});
    }

    function pdf() {
        var rows=CAT.filtered||[];

        if(!rows.length){
            showNotify('warning','Sin datos','No hay categorías para exportar.');
            return;
        }

        if(typeof pdfMake==='undefined'||typeof abrirModalPdfPublico!=='function'){
            showNotify('error','PDF no disponible','No están disponibles los componentes del PDF.');
            return;
        }

        logo(function(logoData){
            var body=[[{text:'CATEGORÍA',style:'th'},{text:'TIPO',style:'th'},{text:'ESTADO',style:'th'},{text:'FECHA',style:'th'}]];

            rows.forEach(function(r,i){
                var fill=i%2===0?'#FFFFFF':'#F7F9FC';
                body.push([
                    {text:String(r.nombre||''),style:'td',fillColor:fill},
                    {text:parseInt(r.es_inversion||0,10)===1?'Inversión/reposición':'Gasto normal',style:'td',fillColor:fill},
                    {text:parseInt(r.estado||0,10)===1?'Activo':'Inactivo',style:'td',fillColor:fill,color:parseInt(r.estado||0,10)===1?'#14804A':'#C9372C'},
                    {text:String(r.date_write||''),style:'td',fillColor:fill}
                ]);
            });

            var plate=logoData
                ? {table:{widths:['*'],body:[[{image:logoData,fit:[74,44],alignment:'center',margin:[7,5,7,5],fillColor:'#FFFFFF'}]]},layout:'noBorders',fillColor:'#17324D',margin:[8,7,8,7]}
                : {text:'IZZY',bold:true,fontSize:18,color:'#17324D',alignment:'center',fillColor:'#FFFFFF',margin:[8,14,8,14]};

            var doc={
                pageSize:'LETTER',
                pageOrientation:'landscape',
                pageMargins:[28,28,28,34],
                header:function(){return{margin:[28,12,28,0],canvas:[{type:'line',x1:0,y1:0,x2:736,y2:0,lineWidth:2,lineColor:'#0EA5A8'}]};},
                footer:function(page,pages){return{margin:[28,8,28,0],columns:[{text:'IZZY • Categorías de Gastos',fontSize:7,color:'#7A869A'},{text:'Página '+page+' de '+pages,fontSize:7,color:'#7A869A',alignment:'right'}]};},
                content:[
                    {table:{widths:[100,'*',145],body:[[plate,{stack:[{text:'CATEGORÍAS DE GASTOS',bold:true,fontSize:16,color:'#FFFFFF'},{text:'Catálogo administrativo de egresos',fontSize:8,color:'#D8E5F0',margin:[0,2,0,0]}],fillColor:'#17324D',margin:[0,10,0,10]},{stack:[{text:'REPORTE EJECUTIVO',bold:true,fontSize:6.5,color:'#72E2E5',alignment:'right'},{text:new Date().toLocaleDateString('es-HN'),bold:true,fontSize:9,color:'#FFFFFF',alignment:'right'},{text:rows.length+' registro(s)',fontSize:6.5,color:'#D8E5F0',alignment:'right'}],fillColor:'#17324D',margin:[0,10,12,10]}]]},layout:'noBorders',margin:[0,0,0,10]},
                    {table:{headerRows:1,widths:[240,170,140,146],body:body},layout:{hLineColor:function(){return'#DDE3EA';},vLineColor:function(){return'#DDE3EA';},hLineWidth:function(){return.55;},vLineWidth:function(){return.55;},paddingLeft:function(){return 4;},paddingRight:function(){return 4;},paddingTop:function(){return 5;},paddingBottom:function(){return 5;}}}
                ],
                styles:{th:{fontSize:6.5,bold:true,color:'#FFFFFF',fillColor:'#17324D',alignment:'center'},td:{fontSize:7,color:'#253858',noWrap:false}}
            };

            pdfMake.createPdf(doc).getDataUrl(function(url){
                abrirModalPdfPublico(url,'Categorías de Gastos','Categorias_Gastos.pdf');
            });
        });
    }

    $(document)
        .off('click.catPublico','#btnLimpiarCategoriaEgresos')
        .on('click.catPublico','#btnLimpiarCategoriaEgresos',function(){resetForm();$('#categoria').focus();})
        .off('submit.catPublico','#formCategoriaEgresos')
        .on('submit.catPublico','#formCategoriaEgresos',function(e){e.preventDefault();guardarCategoria();})
        .off('click.catPublico','#btnActualizarCategoriasPublico')
        .on('click.catPublico','#btnActualizarCategoriasPublico',listar_categoria_egresos)
        .off('click.catPublico','#btnExcelCategoriasPublico')
        .on('click.catPublico','#btnExcelCategoriasPublico',excel)
        .off('click.catPublico','#btnPdfCategoriasPublico')
        .on('click.catPublico','#btnPdfCategoriasPublico',pdf)
        .off('input.catPublico','#buscarCategoriasPublico')
        .on('input.catPublico','#buscarCategoriasPublico',function(){CAT.search=this.value||'';filtrar();})
        .off('click.catPublico','#limpiarBuscarCategoriasPublico')
        .on('click.catPublico','#limpiarBuscarCategoriasPublico',function(){$('#buscarCategoriasPublico').val('').focus();CAT.search='';filtrar();})
        .off('change.catPublico','#categoriaPageSizePublico')
        .on('change.catPublico','#categoriaPageSizePublico',function(){
            var n=parseInt(this.value,10);
            if(!n)return;
            CAT.pageSize=n;
            if(CAT.view==='miniatura') CAT.pageSizeMiniatura=n;
            else CAT.pageSizeDetalle=n;
            CAT.page=1;
            render();
        })
        .off('click.catPublico','.categoria-view-btn')
        .on('click.catPublico','.categoria-view-btn',function(){
            var v=$(this).data('view');
            CAT.view=categoriaEsMovil()?'miniatura':(v==='miniatura'?'miniatura':'detalle');
            if(!categoriaEsMovil()){
                CAT.preferredView=CAT.view;
                try{localStorage.setItem(CAT_STORAGE_VISTA,CAT.preferredView);}catch(e){}
            }
            CAT.page=1;
            categoriaSincronizarPageSize();
            categoriaSincronizarVista();
            render();
        })
        .off('click.catPublico','#categoriasPublicoPaginacion .categoria-page-btn')
        .on('click.catPublico','#categoriasPublicoPaginacion .categoria-page-btn',function(){if(this.disabled)return;var p=parseInt($(this).data('page'),10);if(p){CAT.page=p;render();}})
        .off('click.catPublico','#categoriasGastosListadoPublico .js-cat-editar')
        .on('click.catPublico','#categoriasGastosListadoPublico .js-cat-editar',function(){var r=CAT.filtered[parseInt($(this).data('index'),10)];abrirEdicion(r);})
        .off('click.catPublico','#categoriasGastosListadoPublico .js-cat-inversion')
        .on('click.catPublico','#categoriasGastosListadoPublico .js-cat-inversion',function(){var r=CAT.filtered[parseInt($(this).data('index'),10)];if(r)cambiarInversion(r);})
        .off('click.catPublico','#categoriasGastosListadoPublico .js-cat-estado')
        .on('click.catPublico','#categoriasGastosListadoPublico .js-cat-estado',function(){var r=CAT.filtered[parseInt($(this).data('index'),10)];if(r)cambiarEstado(r);})
        .off('click.catPublico','#categoriasGastosListadoPublico .js-cat-eliminar')
        .on('click.catPublico','#categoriasGastosListadoPublico .js-cat-eliminar',function(){var r=CAT.filtered[parseInt($(this).data('index'),10)];if(r)eliminar(r);});

    $(function(){
        var saved='detalle';
        try{saved=localStorage.getItem(CAT_STORAGE_VISTA)||'detalle';}catch(e){}
        CAT.preferredView=saved==='miniatura'?'miniatura':'detalle';
        CAT.view=categoriaEsMovil()?'miniatura':CAT.preferredView;
        categoriaSincronizarPageSize();
        categoriaSincronizarVista();

        $('#modalCategoriasEgresos').on('hidden.bs.modal',function(){resetForm();});

        $(window)
            .off('resize.catPublico orientationchange.catPublico')
            .on('resize.catPublico orientationchange.catPublico',function(){
                var target=categoriaEsMovil()?'miniatura':CAT.preferredView;
                if(CAT.view!==target){
                    CAT.view=target;
                    CAT.page=1;
                    categoriaSincronizarPageSize();
                    render();
                }
                categoriaSincronizarVista();
            });
    });

})(jQuery);


/* =========================================================
   MODALES DE BÚSQUEDA - RESTABLECER AL CERRAR
   ---------------------------------------------------------
   Todos los modales que usan .fm-search-wrap deben abrirse
   nuevamente sin conservar búsquedas anteriores.
   ========================================================= */
(function () {
    function izzyResetModalSearch($modal) {
        if (!$modal || !$modal.length) return;

        $modal.find('.fm-search-wrap').each(function () {
            var $wrap = $(this);
            var $input = $wrap.find('input[type="search"]').first();
            if (!$input.length) return;

            var hadValue = String($input.val() || '') !== '';
            var $clear = $wrap.find('.fm-search-clear').first();

            /*
             * Si el módulo tiene su propio botón limpiar, lo ejecutamos
             * para que también reinicie su estado interno/paginación.
             */
            if (hadValue && $clear.length) {
                $clear.trigger('click');
            }

            /*
             * Fallback global: garantiza que el valor quede vacío y
             * notifica tanto implementaciones modernas como antiguas.
             */
            $input.val('');
            $input.trigger('input');
            $input.trigger('change');
            if (hadValue) {
                $input.trigger('keyup');
            }
            $input.blur();
        });
    }

    $(document)
        .off('hidden.bs.modal.izzyModalSearchReset', '.modal')
        .on('hidden.bs.modal.izzyModalSearchReset', '.modal', function () {
            izzyResetModalSearch($(this));
        });
})();

/* IZZY: omisiones recurrentes - manejo global reutilizable */

/* ============================================================
   IZZY | OMISIONES DE CICLOS (independiente de cancelar recurrencia)
   Las fechas se validan nuevamente en servidor contra la periodicidad.
   ============================================================ */
(function () {
    'use strict';
    var urlOmisiones = '<?php echo SERVERURL; ?>core/facturas/administrarOmisionesRecurrentes.php';
    var tokenOmisiones = <?php echo json_encode(hash_hmac('sha256', 'izzy-omisiones', (string)($_SESSION['token_sd'] ?? '')), JSON_UNESCAPED_SLASHES); ?>;

    function cargarOmisiones() {
        var id = parseInt($('#omision_rec_id').val(), 10);
        if (!id) return;
        $('#omision_listado').text('Consultando exclusiones...');
        $.ajax({url: urlOmisiones, type:'POST', dataType:'json', data:{rec_id:id,accion:'listar',csrf_token:tokenOmisiones}})
            .done(function (res) {
                if (!res || !res.ok) {
                    $('#omision_listado').text(res && res.msg ? res.msg : 'No se pudo consultar.');
                    return;
                }
                var $lista = $('#omision_listado').empty();
                if (!res.data.length) {
                    $lista.append($('<span class="text-muted small"></span>').text('No hay períodos excluidos.'));
                    return;
                }
                res.data.forEach(function (registro) {
                    var $row = $('<div class="d-flex align-items-center justify-content-between border rounded p-2"></div>');
                    $row.append($('<span class="small"></span>').text(registro.scheduled_at));
                    var $btn = $('<button type="button" class="btn btn-outline-danger btn-sm"><i class="fas fa-undo mr-1"></i>Restaurar</button>');
                    $btn.on('click', function () {
                        guardarOmision('quitar', {scheduled_at: registro.scheduled_at});
                    });
                    $row.append($btn);
                    $lista.append($row);
                });
            })
            .fail(function () { $('#omision_listado').text('No se pudo consultar el servidor.'); });
    }
    function guardarOmision(accion, datos) {
        var payload = $.extend({rec_id:$('#omision_rec_id').val(), accion:accion, csrf_token:tokenOmisiones}, datos);
        $.ajax({url:urlOmisiones,type:'POST',dataType:'json',data:payload})
            .done(function (res) {
                if (!res || !res.ok) {
                    showNotify('error','Exclusiones',res && res.msg ? res.msg : 'No se pudo actualizar.');
                    return;
                }
                showNotify('success','Exclusiones',accion === 'agregar' ? 'Período excluido correctamente.' : 'Período restaurado correctamente.');
                cargarOmisiones();
                if (typeof listarFacturasRecurrentes === 'function') listarFacturasRecurrentes({silencioso:true});
            })
            .fail(function (xhr) {
                var resp = xhr.responseJSON;
                showNotify('error','Exclusiones', resp && resp.msg ? resp.msg : 'Error al guardar la exclusión.');
            });
    }
    $(document).on('click', '.administrar-omisiones-recurrente', function () {
        var id = parseInt($(this).attr('data-id'), 10);
        var frecuencia = $(this).attr('data-periodicidad') || 'monthly';
        $('#omision_rec_id').val(id);
        $('#omision_periodicidad').val(frecuencia);
        var siguiente = String($(this).attr('data-proxima') || '');
        $('#omision_proxima_info').text(siguiente ? 'Programada: ' + siguiente : 'Sin fecha de próxima ejecución.');
        $('#omision_siguiente').data('fecha', siguiente).prop('disabled', !siguiente);
        var mensual = frecuencia === 'monthly';
        $('#omision_fecha').attr('type', mensual ? 'month' : 'date').val('');
        $('#omision_fecha_label').text(mensual ? 'Mes que NO se facturará' : 'Día programado que NO se facturará');
        $('#omision_ayuda').text(mensual ? 'El sistema excluirá la ejecución programada de ese mes.' : 'Seleccione exactamente una fecha programada según la frecuencia.');
        // Mantener el modal de programaciones abierto y montar exclusiones encima.
        var $hijo = $('#modalOmisionesRecurrentes');
        $hijo.modal({show:true,backdrop:'static',keyboard:false});
        cargarOmisiones();
    });
    // Bootstrap 4 administra un solo modal por defecto. Conservar el padre y
    // devolverle el foco al cerrar solamente el modal superior.
    $(document).on('show.bs.modal.izzyOmisiones', '#modalOmisionesRecurrentes', function () {
        var $padre = $('#recurringBillModal');
        if ($padre.hasClass('show')) {
            $(this).data('izzy-padre-apilado', true);
            $padre.css('z-index', 1050);
        }
    }).on('shown.bs.modal.izzyOmisiones', '#modalOmisionesRecurrentes', function () {
        if ($(this).data('izzy-padre-apilado')) {
            $(this).css('z-index', 1070);
            $('.modal-backdrop').last().css('z-index', 1060);
            $('body').addClass('modal-open');
        }
    }).on('hidden.bs.modal.izzyOmisiones', '#modalOmisionesRecurrentes', function () {
        $(this).css('z-index', '').removeData('izzy-padre-apilado');
        if ($('#recurringBillModal').hasClass('show')) {
            $('body').addClass('modal-open');
            $('#recurringBillModal').css('z-index', '').trigger('focus');
        }
    });
    $(document).on('click', '#omision_siguiente', function () {
        var fecha = String($(this).data('fecha') || '');
        var mensual = $('#omision_periodicidad').val() === 'monthly';
        var periodo = mensual ? fecha.slice(0, 7) : fecha.slice(0, 10);
        if (!periodo) { showNotify('warning','Fecha no disponible','Seleccione una fecha programada.'); return; }
        guardarOmision('agregar', {periodo: periodo});
    });
    $(document).on('click', '#omision_agregar', function () {
        var periodo = String($('#omision_fecha').val() || '');
        if (!periodo) {
            showNotify('warning','Fecha requerida','Seleccione el período que no se debe facturar.');
            return;
        }
        guardarOmision('agregar',{periodo:periodo});
    });
})();



/* IZZY | Enlace de caja: conserva intactos los estilos y estructura de showNotify. */
(function () {
    'use strict';
    var cajaUrl = <?php echo json_encode(rtrim(SERVERURL, '/') . '/cajas/', JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    var patron = /<a\s+[^>]*href\s*=\s*['"][^'"]*\/cajas\/['"][^>]*>\s*Ir\s+a\s+Ventas\s*&gt;\s*Caja\s*<\/a>|<a\s+[^>]*href\s*=\s*['"][^'"]*\/cajas\/['"][^>]*>\s*Ir\s+a\s+Ventas\s*>\s*Caja\s*<\/a>/i;

    function convertirEnlace(mensaje) {
        if (!mensaje || mensaje.nodeType !== 1) return;
        // Modificamos únicamente el nodo de texto con la etiqueta HTML literal.
        // Nunca sustituimos el contenido completo, título, iconos ni clases del aviso.
        var recorrer = document.createTreeWalker(mensaje, NodeFilter.SHOW_TEXT);
        var nodos = [];
        while (recorrer.nextNode()) nodos.push(recorrer.currentNode);
        nodos.forEach(function (nodo) {
            if (!nodo.parentNode || nodo.parentNode.closest('a')) return;
            var texto = nodo.nodeValue || '';
            var coincidencia = patron.exec(texto);
            if (!coincidencia) return;
            var enlace = document.createElement('a');
            enlace.href = cajaUrl;
            enlace.className = 'alert-link';
            enlace.textContent = 'Ir a Ventas > Caja';
            enlace.target = '_blank';
            enlace.rel = 'noopener noreferrer';
            enlace.style.setProperty('color', '#163A70', 'important');
            enlace.style.setProperty('font-weight', '700', 'important');
            enlace.style.setProperty('text-decoration', 'underline', 'important');
            enlace.style.setProperty('text-underline-offset', '2px');
            enlace.addEventListener('click', function (evento) { evento.stopPropagation(); });
            var fragmento = document.createDocumentFragment();
            if (coincidencia.index) fragmento.appendChild(document.createTextNode(texto.slice(0, coincidencia.index)));
            fragmento.appendChild(enlace);
            var restante = texto.slice(coincidencia.index + coincidencia[0].length);
            if (restante) fragmento.appendChild(document.createTextNode(restante));
            nodo.parentNode.replaceChild(fragmento, nodo);
        });
    }

    function revisar(raiz) {
        if (!raiz || raiz.nodeType !== 1) return;
        if (raiz.matches && raiz.matches('.notyf__message')) convertirEnlace(raiz);
        if (raiz.querySelectorAll) raiz.querySelectorAll('.notyf__message').forEach(convertirEnlace);
    }

    function iniciar() {
        if (!document.body) return;
        revisar(document.body);
        if (typeof MutationObserver !== 'function') return;
        new MutationObserver(function (cambios) {
            cambios.forEach(function (cambio) {
                if (cambio.type === 'characterData') {
                    var padre = cambio.target.parentElement;
                    if (padre) revisar(padre.closest('.notyf__message') || padre);
                }
                cambio.addedNodes.forEach(function (nodo) {
                    if (nodo.nodeType === 1) revisar(nodo);
                    else if (nodo.nodeType === 3 && nodo.parentElement) revisar(nodo.parentElement.closest('.notyf__message') || nodo.parentElement);
                });
            });
        }).observe(document.body, { childList: true, subtree: true, characterData: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar, { once: true });
    else iniciar();
})();

</script>

<script>
(() => {
    const $dialog = $('#izzyTwoFactorModal');
    const $form = $('#izzyTwoFactorForm');
    const $recovery = $('#izzyRecoveryForm');
    const $target = $('#izzyTwoFactorTarget');
    const $customer = $('#izzyTwoFactorCustomer');
    const $confirm = $('#izzyTwoFactorResetConfirm');
    const password = () => $('#izzyTwoFactorPassword').val();
    const origin = () => $recovery.find('[name="origin"]:checked').val() || 'internal';
    const customer = () => origin() === 'customer' ? $customer.val() : '';
    const selected = () => $target.select2('data')[0];
    let available = false;

    function clearSelect(select) {
        if (!select.length) return;
        select.select2('close').find('option').filter(function () { return this.value !== ''; }).remove();
        select.val('').trigger('change.select2');
    }
    const pillTones = 'account-pill--info account-pill--success account-pill--warning account-pill--neutral account-pill--danger';
    function renderPill(element, label, tone, icon) {
        element.removeClass('account-pill ' + pillTones).empty();
        if (tone) element.addClass('account-pill account-pill--' + tone);
        if (icon) $('<i>', {class: 'fas ' + icon, 'aria-hidden': 'true'}).appendTo(element);
        element.append(document.createTextNode(label));
    }
    function renderFactorPill(element, enabled, active = 'Activada', inactive = 'Desactivada') {
        renderPill(element, enabled ? active : inactive, enabled ? 'success' : 'warning',
            enabled ? 'fa-shield-alt' : 'fa-exclamation-circle');
    }
    function renderProfileAuthenticator(enabled) {
        renderFactorPill($('[data-account-profile-state]'), enabled);
        renderFactorPill($('[data-profile-protection]').prop('hidden', false), enabled, 'Cuenta protegida por 2FA', 'Sin 2FA');
    }
    const profileDateFormat = new Intl.DateTimeFormat('es-HN', {
        dateStyle: 'medium', timeStyle: 'medium', timeZone: 'UTC'
    });
    function formatStoredActivity(value) {
        if (!value) return '';
        // Print the database's wall time without shifting it to the browser's time zone.
        const date = new Date(value.replace(' ', 'T') + 'Z');
        return Number.isNaN(date.getTime()) ? value : profileDateFormat.format(date);
    }
    function resultCard(item, company = false) {
        if (!item.id) return item.text;
        const initials = String(item.text).trim().split(/\s+/).slice(0, 2).map(word => word.charAt(0)).join('').toUpperCase();
        const card = $('<span class="izzy-factor-result">');
        const avatar = $('<span class="izzy-factor-avatar" aria-hidden="true">').appendTo(card);
        if (company) avatar.append($('<i class="fas fa-building">'));
        else avatar.text(initials);
        const identity = $('<span class="izzy-factor-identity">').appendTo(card);
        $('<strong>').text(item.text).appendTo(identity);
        const detail = company ? ['Código ' + item.code, item.rtn && 'RTN ' + item.rtn]
            : [item.email, item.role, 'ID ' + item.id];
        $('<small>').text(detail.filter(Boolean).join(' · ')).appendTo(identity);
        if (!company && typeof item.enabled === 'boolean') {
            renderFactorPill($('<span>').appendTo(card), item.enabled, '2FA activo', 'Sin 2FA');
        }
        return card;
    }
    function updateRecovery() {
        $customer.prop('disabled', !available || busy);
        $target.prop('disabled', !available || busy || (origin() === 'customer' && !customer()));
        const user = $target.length ? selected() : null;
        $('#izzyTwoFactorSelectionHint').prop('hidden', !!user?.id);
        $('[data-reset-warning]').prop('hidden', !user?.enabled);
        $('#izzyTwoFactorSelected').empty().prop('hidden', !user?.id);
        if (user?.id) {
            $('#izzyTwoFactorSelected').append(resultCard(user),
                $('<small class="izzy-factor-company">').text([user.company,user.code && 'Código ' + user.code].filter(Boolean).join(' · ')));
        }
        $reset.prop('disabled', !available || busy || mode === 'confirm' || !user?.enabled);
    }
    function clearTarget() {
        clearSelect($target);
        updateRecovery();
    }
    function renderCompany(context) {
        if (context) $('#izzyTwoFactorCurrentCompany span').text([context.name,
            context.code && 'Código ' + context.code].filter(Boolean).join(' · '));
    }
    function initDirectory(select, action, placeholder, render) {
        if (!select.length) return;
        select.select2({
            dropdownParent: $dialog, width: '100%', placeholder, templateResult: render,
            language: {searching: () => 'Buscando…', noResults: () => 'Sin resultados autorizados', errorLoading: () => 'No se pudo cargar el directorio'},
            ajax: {
                url: $form.data('endpoint'), type: 'POST', dataType: 'json', delay: 250,
                data: params => ({
                    action, q: params.term || '', page: params.page || 1, origin: origin(), customer: customer(),
                    csrf: $form.find('[name="csrf"]').val()
                }),
                transport: (options, success, error) => {
                    const data = options.data;
                    if (!available || (action === 'users' && data.origin === 'customer' && !data.customer)) {
                        success({results: []});
                        return;
                    }
                    return $.ajax(options).done(response => {
                        if (data.origin !== origin() || (action === 'users' && data.customer !== customer())) return;
                        if (action === 'users' && !$customer.length) renderCompany(response.context);
                        success(response);
                    }).fail((xhr, status) => {
                        if (status === 'abort') return;
                        showNotify('error', 'Seguridad de la cuenta', xhr.responseJSON?.message || 'No se pudo cargar el directorio.');
                        error(xhr);
                    });
                }
            }
        });
    }
    const $action = $('#izzyTwoFactorAction');
    const $reset = $('#izzyTwoFactorReset');
    const $scope = $('#izzyTwoFactorScope');
    let mode = 'start';
    let busy = false;
    let generation = 0;

    initDirectory($customer, 'companies', 'Buscar por nombre, RTN o código…', item => resultCard(item, true));
    initDirectory($target, 'users', 'Buscar usuario…', item => resultCard(item));
    $recovery.on('change', '[name="origin"]', () => {
        clearSelect($customer);
        clearTarget();
        $('#izzyTwoFactorCompanyField').prop('hidden', origin() !== 'customer');
    });
    $customer.on('change', clearTarget);
    $target.on('change', updateRecovery);
    const recovery = $('#izzyTwoFactorAdmin')[0];
    function render(enabled, mobile) {
        $('#accountQrHeading').text(enabled ? 'Protección habilitada' : 'Vinculación por QR');
        $('#accountQrHint').text(enabled ? 'Tu aplicación genera los códigos para iniciar sesión.' : 'Al confirmar tu contraseña podrás escanear el QR con tu aplicación.');
        $('#izzyTwoFactorMobile, #izzyResetCodeGroup').prop('hidden', !enabled);
        $form.find('[name="mobile"]').prop('checked', mobile === true);
        mode = enabled ? 'disable' : 'start';
        $form.find('label[for="izzyTwoFactorPassword"]').addClass('required');
        $form.find('label[for="izzyTwoFactorCode"]').toggleClass('required', enabled);
        renderFactorPill($('#izzyTwoFactorStatus'), enabled, 'Activa para tu acceso web');
        $('#izzyTwoFactorCodeGroup').prop('hidden', !enabled);
        $action.find('span').text(enabled ? 'Desactivar verificación' : 'Configurar autenticador');
        $('#izzyTwoFactorSetup').prop('hidden', true);
    }

    async function request(action) {
        if (busy) return;
        busy = true;
        const requestGeneration = generation;
        $action.add($scope).prop('disabled', true);
        updateRecovery();
        let allow = action !== 'status';
        try {
            const data = action === 'status'
                ? {csrf: $form.find('[name="csrf"]').val(), action}
                : action === 'reset'
                    ? {csrf: $form.find('[name="csrf"]').val(), action, origin: origin(), customer: customer(), target: $target.val(),
                        password: $('#izzyResetPassword').val(), code: $('#izzyResetCode').val()}
                    : {csrf: $form.find('[name="csrf"]').val(), action, password: password(), code: $('#izzyTwoFactorCode').val(),
                        ...($form.find('[name="mobile"]').is(':checked') ? {mobile: 1} : {})};
            const response = await $.ajax({url: $form.data('endpoint'), method:'POST', dataType:'json', data});
            if (requestGeneration !== generation) return;
            if (action === 'reset') {
                clearTarget();
            } else if (action === 'start') {
                mode = 'confirm';
                $form.find('label[for="izzyTwoFactorPassword"]').removeClass('required');
                $form.find('label[for="izzyTwoFactorCode"]').addClass('required');
                $('#izzyTwoFactorSetup, #izzyTwoFactorCodeGroup').prop('hidden', false);
                $('#izzyTwoFactorQr').attr('src', response.qr);
                $('#izzyTwoFactorKey').text(response.key);
                $action.find('span').text('Activar verificación');
                if (matchMedia('(pointer:fine)').matches) {
                    $form.find('[name="izzy_authenticator_app"]:checked').trigger('focus');
                }
            } else {
                render(response.enabled === true, response.mobile);
                if (action === 'confirm' || action === 'disable') reflectAuthenticator(response.enabled === true);
                renderCompany(response.context);
                $('#izzyTwoFactorQr').removeAttr('src');
                $('#izzyTwoFactorKey').empty();
            }
            allow = true;
            if (action === 'reset') $('#izzyResetPassword, #izzyResetCode').val('');
            else if (action !== 'status') $('#izzyTwoFactorPassword, #izzyTwoFactorCode').val('');
            if (response.message) showNotify('success', 'Seguridad de la cuenta', response.message);
            if (action !== 'start') $form.trigger('izzy:form-baseline');
        } catch (error) {
            if (requestGeneration !== generation) return;
            if (action === 'confirm' && error.status === 409) {
                render(false);
                $('#izzyTwoFactorQr').removeAttr('src');
                $('#izzyTwoFactorKey').empty();
            }
            const detail = error.responseJSON?.message || 'No se pudo consultar la seguridad de la cuenta.';
            if (action === 'status') renderPill($('#izzyTwoFactorStatus'), 'Configuración no disponible');
            showNotify(error.status === 403 ? 'warning' : 'error', 'Seguridad de la cuenta', detail);
        } finally {
            if (requestGeneration === generation) {
                busy = false;
                available = allow;
                $action.add($scope).prop('disabled', !allow);
                updateRecovery();
            }
        }
    }
    const $center = $('#izzyAccountSecurity');
    $center.add($dialog).on('hidden.bs.modal', function () {
        $(this).find('.account-secret').each(function () {
            $(this).find('input').attr('type','password');
            window.IzzyPasswordVisibility?.conceal(this);
        });
    });
    const $revoke = $('#izzyRevokeMobile');
    const $showRevoke = $('#izzyShowRevokeMobile');
    let securityOperation = {action:'revoke_mobile', label:'Cerrar sesiones móviles'};
    let securityOperationTrigger;
    const $codes = $center.find('[data-recovery-result]');
    function pickSecurityOperation(action, label, fields = {}) {
        securityOperation = {action, label, fields};
        securityOperationTrigger = document.activeElement;
        $revoke.find('[data-security-operation-label]').text(label);
        $revoke[0].reset();
        window.IzzyPasswordVisibility?.conceal($revoke.find('.account-secret')[0]);
        $codes.prop('hidden', true).find('pre').empty();
        showRevocation(true);
    }
    $('#izzyShowRecoveryCodes').on('click', () => pickSecurityOperation('recovery_codes', 'Generar códigos de recuperación'));
    $codes.find('[data-copy-recovery]').on('click', async () => {
        try {
            await navigator.clipboard.writeText($codes.find('pre').text());
            showNotify('success', 'Seguridad', 'Códigos copiados.');
        } catch { showNotify('warning', 'Seguridad', 'Selecciona los códigos y cópialos manualmente.'); }
    });
    $codes.find('[data-download-recovery]').on('click', () => {
        const url = URL.createObjectURL(new Blob([$codes.find('pre').text()], {type:'text/plain'}));
        const link = Object.assign(document.createElement('a'), {href:url, download:'IZZY-codigos-de-recuperacion.txt'});
        link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    const policyLabels = {optional:'Opcional', admins:'Obligatoria para administradores', all:'Obligatoria para todos'};
    const $policy = $center.find('[data-security-policy]');
    const $policyMode = $('#izzySecurityPolicyMode');
    $policy.find('[data-security-policy-edit]').on('click', () => pickSecurityOperation('policy', 'Guardar política', {policy:$policyMode.val()}));
    function renderSecuritySessions(result) {
        $policy.prop('hidden', !Object.hasOwn(policyLabels, result.policy));
        $policy.find('[data-security-policy-label]').text(policyLabels[result.policy] || '');
        $policy.find('[data-security-policy-tools]').prop('hidden', !result.canSetPolicy || !result.enabled);
        $policyMode.val(result.policy || 'optional');

        const list = $center.find('[data-security-sessions]').empty();
        const stamp = when => new Date(Number(when)*1000).toLocaleString('es-HN');
        const button = (label, kind, mode, session = '') => $('<button type="button" class="btn btn-secondary btn-sm">')
            .text(label).on('click', () => pickSecurityOperation('revoke_session', label, {kind,mode,session}));
        const deviceInfo = raw => {
            const agent = String(raw || '');
            const browser = /Edg(?:A|iOS)?\//.test(agent) ? 'Edge' : /Firefox\//.test(agent) ? 'Firefox'
                : /CriOS\/|Chrome\//.test(agent) ? 'Chrome' : /Version\/.*Safari\//.test(agent) ? 'Safari' : '';
            const system = /Android/.test(agent) ? 'Android' : /iPad|iPhone|iPod/.test(agent) ? 'iOS'
                : /Windows/.test(agent) ? 'Windows' : /Macintosh/.test(agent) ? 'macOS' : /Linux/.test(agent) ? 'Linux' : '';
            const device = /iPad|Tablet/.test(agent) ? 'Tablet' : /Mobile|iPhone|Android/.test(agent) ? 'Móvil' : '';
            return [device, browser, system].filter(Boolean).join(' / ') || agent;
        };
        const summary = (row, name, kind) => {
            const line = $('<div class="account-session-line">');
            $('<strong>').text(name).appendTo(line);
            $('<p class="small mb-1">').text([row.ip, deviceInfo(row.user_agent), 'Inicio '+stamp(row.started_at),
                (kind === 'web' ? 'Actividad ' : 'Última renovación ') + stamp(row.activity_at)].filter(Boolean).join(' · ')).appendTo(line);
            return line.append(button('Cerrar esta sesión',kind,'one',row.id));
        };
        (result.web || []).forEach(row => list.append(summary(row, Number(row.is_current) ? 'Web · actual' : 'Web', 'web')));
        (result.mobileFamilies || []).forEach(row => list.append(summary(row, 'Móvil', 'mobile')));
        if (result.webRegistry) list.append(button('Cerrar otras sesiones web','web','others'), button('Cerrar todas las sesiones web','web','all'));
        const names = {web_login:'Inicio de sesión web',web_logout:'Cierre de sesión web',support_login:'Acceso de soporte',
            web_2fa_failed:'Código de acceso rechazado',totp_enabled:'Verificación activada',totp_disabled:'Verificación desactivada',
            totp_reset:'Verificación restablecida',recovery_codes_generated:'Códigos de recuperación generados',
            recovery_code_used:'Código de recuperación utilizado',web_session_revoked:'Sesión web cerrada',
            mobile_session_revoked:'Sesión móvil cerrada',mobile_sessions_revoked:'Sesiones móviles cerradas',
            mobile_login:'Inicio de sesión móvil',mobile_logout:'Cierre de sesión móvil',mobile_token_reuse:'Reutilización de credencial móvil detectada',
            mobile_2fa_failed:'Código móvil rechazado',mobile_factor_changed:'Preferencia de verificación móvil modificada',password_changed:'Contraseña modificada',password_recovered:'Contraseña establecida mediante enlace',
            password_admin_reset:'Contraseña restablecida por un administrador',policy_changed:'Política de verificación modificada',
            totp_admin_reset:'Restablecimiento administrativo de verificación',password_migrated:'Protección de contraseña actualizada',
            totp_migrated:'Cifrado del autenticador actualizado',password_login_failed:'Contraseña rechazada',role_changed:'Privilegios de la cuenta modificados',menu_permission_changed:'Asignación de menú modificada'};
        const events = $center.find('[data-security-events]').prop('hidden', !(result.events || []).length);
        const items = events.find('ul').empty();
        const alerts = $center.find('[data-security-alerts]');
        const alertItems = alerts.find('ul').empty();
        (result.events || []).forEach(entry => {
            const label = names[entry.event_type];
            if (!label) return;
            const event = $('<li>').text(label+' · '+entry.recorded_at).appendTo(items);
            if (entry.alert) event.clone().appendTo(alertItems);
        });
        alerts.prop('hidden', !alertItems.children().length);
    }

    function showRevocation(open) {
        $revoke.prop('hidden', !open);
        $showRevoke.attr('aria-expanded', String(open));
        if (open && !matchMedia('(pointer: coarse)').matches) $revoke.find('#revokeMobilePassword').trigger('focus');
        if (!open && $center.is(':visible') && securityOperationTrigger?.isConnected) securityOperationTrigger.focus();
    }
    $showRevoke.on('click', () => pickSecurityOperation('revoke_mobile', 'Cerrar sesiones móviles'));
    let centerGeneration = 0;
    function securityPost(action, fields = {}) {
        return $.ajax({url: $form.data('endpoint'), type: 'POST', dataType: 'json',
            data: {action, csrf: $form.find('[name="csrf"]').val(), ...fields}});
    }
    const $older = $('#izzyOlderAccess');
    const activityDate = new Intl.DateTimeFormat('es-HN', {day:'numeric', month:'short', year:'numeric', timeZone:'UTC'});
    function renderActivity(result) {
        const list = $center.find('[data-security-activity]');
        result.activity.forEach(row => {
            const title = String(row.acceso || '');
            const text = title.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            let icon = 'history', tone = 'info';
            if (/cierre de sesion|salida de sesion/.test(text)) { icon = 'sign-out-alt'; tone = 'neutral'; }
            else if (/fallid|error|bloquead|rechazad/.test(text)) { icon = 'exclamation-circle'; tone = 'critical'; }
            else if (/contrasena|desactiv|restablec/.test(text)) { icon = 'key'; tone = 'warning'; }
            else if (/inicio de sesion|proteccion confirmada|verificacion activada/.test(text)) { icon = 'shield-alt'; tone = 'success'; }
            else if (/clientes/.test(text)) icon = 'users';
            else if (/productos|inventario/.test(text)) icon = 'box';
            else if (/facturas|cotizaciones|compras/.test(text)) icon = 'file-invoice';
            else if (/cajas/.test(text)) icon = 'cash-register';
            else if (/modulo/.test(text)) icon = 'th-large';
            const parts = String(row.fecha || '').match(/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})/);
            const date = parts ? new Date(parts[1] + 'T00:00:00Z') : null;
            const when = $('<time>').text(parts ? parts[2] : row.fecha);
            const label = $('<div class="account-activity-label">').append($('<strong>').text(title));
            if (date && !Number.isNaN(date.getTime())) {
                label.append($('<span>').text(activityDate.format(date)));
                when.attr('datetime', parts[1] + 'T' + parts[2]);
            }
            $('<li>').addClass('is-' + tone)
                .append($('<i class="fas account-event-icon" aria-hidden="true">').addClass('fa-' + icon), label, when).appendTo(list);
        });
        const count = list.children(':not(.account-activity-empty)').length;
        $center.find('[data-activity-count]').text(count + (count === 1 ? ' registro' : ' registros'));
        if (!count && !list.children().length) $('<li class="account-activity-empty">').append($('<i class="fas fa-inbox" aria-hidden="true">'), document.createTextNode('Sin accesos registrados.')).appendTo(list);
        $older.data('before', result.next).prop('hidden', !result.next);
    }
    $older.on('click', async function () {
        const version = centerGeneration;
        $older.prop('disabled', true);
        try {
            const result = await securityPost('overview', {before: $older.data('before')});
            if (version === centerGeneration) {
                renderActivity(result);
                if ($older.prop('hidden')) $center.find('.account-activity-scroll').trigger('focus');
            }
        } catch {
            if (version === centerGeneration) showNotify('error', 'Seguridad', 'No se pudo cargar el historial.');
        } finally { $older.prop('disabled', false); }
    });
    function reflectAuthenticator(enabled) {
        renderFactorPill($center.find('[data-security-status]').removeAttr('title'), enabled);
        renderFactorPill($center.find('[data-security-protection]').prop('hidden', false), enabled, 'Cuenta protegida por 2FA', 'Sin 2FA');
        $revoke.find('[data-revoke-code]').prop('hidden', !enabled);
        $revoke.find('#revokeMobileCode').prop('required', enabled);
        if ($('.izzy-profile-modal.show').length) renderProfileAuthenticator(enabled);
    }
    async function loadCenter(preserveHistory = false) {
        const version = ++centerGeneration;
        const $list = $center.find('[data-security-activity]');
        const hasHistory = preserveHistory && $list.children().length > 0;
        if (!hasHistory) {
            $older.prop('hidden', true);
            $center.find('[data-activity-count]').text('');
            $list.empty();
        }
        if (!preserveHistory) renderPill($center.find('[data-security-status]'), 'Consultando seguridad…');
        try {
            const result = await securityPost('overview');
            if (version !== centerGeneration) return;
            $center.find('[data-security-name]').text(result.identity.name);
            const name = result.identity.name || '';
            const affiliation = [result.identity.position, result.identity.role].filter(Boolean).join(' · ');
            $center.find('[data-security-avatar]').text(name.trim().split(/\s+/).slice(0, 2).map(part => part[0] || '').join('').toUpperCase());
            $center.find('[data-security-affiliation]').text(affiliation).prop('hidden', !affiliation);
            $center.find('[data-security-email]').text(result.identity.email).prop('hidden', !result.identity.email);
            [['user', result.identity.id], ['company', result.identity.company], ['last', result.activity[0]?.fecha]].forEach(([field, value]) => {
                $center.find('[data-security-' + field + ']').text(value || '');
                $center.find('[data-security-' + field + '-row]').prop('hidden', !value);
            });
            reflectAuthenticator(result.enabled);
            $center.find('[data-mobile-count-row]').prop('hidden', false);
            renderPill($center.find('[data-mobile-count]'), 'Sesiones móviles activas: ' + result.mobileSessions, 'info', 'fa-mobile-alt');
            $showRevoke.prop('hidden', !result.mobileSessions);
            $('#izzyShowRecoveryCodes').prop('hidden', !result.enabled);
            renderSecuritySessions(result);
            if (!hasHistory) renderActivity(result);
        } catch (error) {
            if (version !== centerGeneration) return;
            const message = error.responseJSON?.message || 'No se pudo consultar la cuenta.';
            if (!preserveHistory) $center.find('[data-security-status]').text(message);
            else {
                $center.find('[data-security-status]').attr('title', 'Último estado registrado');
                showNotify('warning', 'Seguridad de la cuenta', message);
            }
        }
    }
    $center.on('show.bs.modal', () => { if (!<?= json_encode(IZZY_PUBLIC_DEMO) ?>) loadCenter(); }).on('hidden.bs.modal', () => {
        centerGeneration++;
        showRevocation(false);
        $revoke[0].reset();
        $codes.prop('hidden', true).find('pre').empty();
    });
    $revoke.on('submit', async function (event) {
        event.preventDefault();
        const button = $(this).find('button').prop('disabled', true);
        try {
            const {action, label, fields = {}} = securityOperation;
            const details = {
                recovery_codes:'Los códigos de recuperación anteriores perderán su validez.',
                policy:'Política de la empresa: ' + (policyLabels[fields.policy] || '') + '.'
            };
            const detail = details[action] || 'Los dispositivos afectados deberán iniciar sesión nuevamente.';
            if (!await confirmarAccionCuenta(label, detail, 'Confirmar')) return;
            const response = await securityPost(action, {...fields, password: $('#revokeMobilePassword').val(), code: $('#revokeMobileCode').val()});
            this.reset();
            showRevocation(false);
            if ($center.is(':hidden')) return;
            if (response.codes) {
                $codes.prop('hidden', false).find('pre').text(response.codes.join('\n')).trigger('focus');
                await loadCenter(true);
            } else if (response.signedOut) {
                location.assign(<?= json_encode(SERVERURL.'login/') ?>);
            } else {
                showNotify('success', 'Seguridad', response.message);
                await loadCenter(true);
            }
        } catch (error) {
            showNotify('error', 'Seguridad', error.responseJSON?.message || 'No se pudo completar la operación de seguridad.');
        } finally { button.prop('disabled', false); }
    });
    async function profileState() {
        const field = $('[data-account-profile-state]');
        if (<?= json_encode(IZZY_PUBLIC_DEMO) ?>) {
            renderPill(field, 'Estado no disponible en Demo público');
            return;
        }
        try {
            const response = await securityPost('overview');
            renderProfileAuthenticator(response.enabled);
            $('[data-account-profile-email]').val(response.identity.email || '');
            const last = formatStoredActivity(response.activity[0]?.fecha);
            $('[data-profile-activity]').prop('hidden', !last);
            $('[data-account-profile-last]').text(last);
            const role = response.identity.role || '';
            const icon = /^super\s*administrador$/i.test(role) ? 'fa-user-shield' : null;
            renderPill($('[data-account-profile-role]'), role, role ? 'info' : null, icon);
        } catch {
            renderPill(field, 'Estado no disponible');
            $('[data-profile-protection]').prop('hidden', true);
        }
    }
    $('#modal_registrar_colaboradores').on('izzy:profile-prepare', profileState);
    $dialog.on('hidden.bs.modal', () => {
        if ($center.hasClass('show')) loadCenter(true);
        if ($('.izzy-profile-modal.show').length) profileState();
    });
    $('#izzy-profile-security').on('click', function () {
        $dialog.modal('show', this);
    });
    $dialog.on('show.bs.modal', () => {
        if (<?= json_encode(IZZY_PUBLIC_DEMO) ?>) return;
        renderPill($('#izzyTwoFactorStatus'), 'Consultando estado…');
        available = false;
        request('status');
    }).on('hidden.bs.modal', () => {
        generation++;
        busy = false;
        $form[0]?.reset();
        $recovery[0]?.reset();
        if (recovery) recovery.open = false;
        $('#izzyTwoFactorCompanyField').prop('hidden', true);
        clearSelect($customer);
        clearTarget();
        $('#izzyTwoFactorSetup, #izzyTwoFactorCodeGroup, #izzyTwoFactorMobile').prop('hidden', true);
        $('#izzyTwoFactorQr').removeAttr('src');
        $('#izzyTwoFactorKey').empty();
    });
    $('#izzyTwoFactorCopyKey').on('click', async () => {
        const setup = document.getElementById('izzyTwoFactorSetup');
        const key = document.getElementById('izzyTwoFactorKey').textContent.trim();
        if (setup.hidden || !key) return;
        try {
            await navigator.clipboard.writeText(key);
            showNotify('success', 'Verificación en dos pasos', 'Clave copiada.');
        } catch {
            showNotify('warning', 'Verificación en dos pasos', 'Selecciona la clave para copiarla manualmente.');
        }
    });
    $form.on('submit', event => { event.preventDefault(); if (!$action.prop('disabled')) request(mode); });
    $action.on('click', () => request(mode));
    $scope.on('click', () => { if (mode === 'disable') request('scope'); });
    $recovery.on('submit', function (event) {
        event.preventDefault();
        const user = selected();
        if (!available || busy || mode === 'confirm' || !user?.enabled) return;
        if (!$('#izzyResetPassword').val()) {
            showNotify('warning', 'Seguridad de la cuenta', 'Confirma tu contraseña para continuar.');
            $('#izzyResetPassword').trigger('focus');
            return;
        }
        if (!$('#izzyResetCodeGroup').prop('hidden') && !/^[0-9]{6}$/.test($('#izzyResetCode').val())) {
            showNotify('warning', 'Seguridad de la cuenta', 'Ingresa un código vigente de seis dígitos.');
            $('#izzyResetCode').trigger('focus');
            return;
        }
        $('#izzyTwoFactorConfirmUser').text([user.text, user.email].filter(Boolean).join(' · '));
        $('#izzyTwoFactorConfirmRole').text(user.role || 'Sin rol registrado');
        $('#izzyTwoFactorConfirmCompany').text([user.company, user.code].filter(Boolean).join(' · '));
        $confirm.modal('show', $reset[0]);
    });
    $('#izzyTwoFactorConfirmReset').on('click', () => {
        if (busy || !selected()?.enabled) return;
        $confirm.one('hidden.bs.modal', () => request('reset')).modal('hide');
    });

})();
</script>

<script>
(() => {
    const $form = $('#izzySupportAccessForm');
    if (!$form.length) return;
    const $modal = $('#izzySupportAccessModal');
    const $code = $('#supportFactorCode');
    const $message = $('#supportAccessMessage');
    const $submit = $('[form="izzySupportAccessForm"]');
    let busy = false;
    let challenged = false;
    const messages = {
        SupportDenied: 'Verifica tu contraseña y que tu cuenta tenga permisos de soporte.',
        SupportEnrollmentRequired: 'Configura la verificación en dos pasos para el operador y para la cuenta autorizada del cliente antes de cambiar de perfil.',
        ErrorPinInvalido: 'El código o el PIN del cliente no coincide o ya venció.',
        ErrorVacio: 'Completa el código del cliente, el PIN y tu contraseña.',
        ErrorS: 'La cuenta de soporte del cliente no está disponible.',
        TwoFactorUnavailable: 'No se pudo comprobar el autenticador.'
    };

    $modal.on('hide.bs.modal', event => { if (busy) event.preventDefault(); })
        .on('hidden.bs.modal', () => {
            if (challenged) $.post($form.attr('action'), {action:'cancel', csrf:$form.find('[name=csrf]').val()});
            challenged = false;
            $form[0].reset();
            $code.prop({disabled:true, required:false}).removeAttr('name');
            $('#supportFactorGroup').prop('hidden', true);
            $message.empty();
        });
    $form.on('submit', async event => {
        event.preventDefault();
        if (busy || !$form[0].reportValidity()) return;
        busy = true;
        $submit.prop('disabled', true);
        $message.empty();
        try {
            const [url, status] = await $.ajax({url:$form.attr('action'), method:'POST', dataType:'json', data:$form.serialize()});
            if (url) return window.location.assign(url);
            if (/^(TwoFactor|SupportFactor)(Required|Invalid)$/.test(status)) {
                challenged = true;
                const target = status.startsWith('SupportFactor');
                $('#supportFactorLabel').text(target ? 'Código del autenticador de la cuenta de soporte' : 'Código de tu autenticador');
                $('#supportFactorGroup').prop('hidden', false);
                $code.val('').attr('name', target ? 'izzy_support_otp' : 'izzy_otp').prop({disabled:false, required:true}).trigger('focus');
                if (status.endsWith('Invalid')) $message.text('El código no es válido. Usa un código vigente.');
            } else {
                $message.text(messages[status] || 'No se pudo abrir el perfil del cliente.');
            }
        } catch (error) {
            $message.text(error.status === 403 ? messages.SupportDenied : 'No se pudo verificar el acceso. Inténtalo de nuevo.');
        } finally {
            busy = false;
            $submit.prop('disabled', false);
        }
    });
})();
</script>

<script>
function confirmarAccionCuenta(title, text, action = 'Descartar') {
    return swal({title, text, icon: 'warning', dangerMode: true, closeOnClickOutside: false,
        buttons: {cancel: {text: 'Volver', visible: true}, confirm: {text: action}}});
}

(() => {
    const managed = '.izzy-standard-modal, [data-izzy-modal-form]';
    const publicDemo = <?= json_encode(IZZY_PUBLIC_DEMO) ?>;
    const demoRestrictedDialogs = '#ModalContraseña, #izzyAccountSecurity, #izzyTwoFactorModal, #izzyTwoFactorResetConfirm, #modal_generar_sistema';
    const notifyDemoRestriction = () => showNotify('warning', 'Demo', 'Esta operación no está disponible en Demo público.');
    const stable = '#izzyAccountSecurity, #izzyTwoFactorModal, #modal_generar_sistema, .izzy-profile-modal, .izzy-factor-confirm, #ModalContraseña';
    const plugin = $.fn.modal && $.fn.modal.Constructor;
    if (!plugin) return;
    plugin.Default.backdrop = 'static';
    const mostrarBootstrap = plugin.prototype.show;
    plugin.prototype.show = function (disparador) {
        this._element.classList.remove('fade');
        return mostrarBootstrap.call(this, disparador);
    };
    const stack = [];
    const top = () => stack[stack.length - 1];
    const values = modal => JSON.stringify($(modal).find('form').map(function () {
        const soloVisibles = modal.hasAttribute('data-izzy-modal-form');
        const recuperacion = this.id === 'izzyRecoveryForm';
        // Filtra cada elemento antes de serializar. Un nombre puede representar varios controles.
        const controles = Array.from(this.elements).filter(control => {
            if (!control.matches('input, select, textarea, keygen') || control.readOnly) return false;
            if (recuperacion && ['origin', 'customer', 'target'].includes(control.name)) return false;
            if (control.hasAttribute('data-izzy-track')) return true;
            if (['hidden', 'search', 'file'].includes(control.type) || control.closest('[hidden]')) return false;
            const enPestana = this.hasAttribute('data-izzy-track-tabs') && control.closest('[role=tabpanel]');
            return !soloVisibles || enPestana || control.getClientRects().length > 0;
        });
        const archivos = controles.filter(control => control.type === 'file').flatMap(control =>
            Array.from(control.files, file => ({name: control.name, value: [file.name, file.size, file.lastModified]}))
        );
        return [$(controles).serializeArray().concat(archivos)];
    }).get());
    function baseline(modal) { $(modal).data('izzyBaseline', values(modal)); }

    $(document).on('show.bs.modal.izzyStandard', '.modal', function (event) {
        if (publicDemo && this.matches(demoRestrictedDialogs)) {
            event.preventDefault();
            notifyDemoRestriction();
            return;
        }
        const instance = $(this).data('bs.modal');
        if (!instance || event.isDefaultPrevented()) return;
        this.querySelectorAll('.modal-header :is(button.close, button.btn-close)[data-dismiss="modal"]').forEach(button => {
            button.setAttribute('aria-label', 'Cerrar');
            button.title = 'Cerrar';
        });
        const parent = top();
        const entry = {modal: this, trigger: event.relatedTarget, focus: event.relatedTarget || document.activeElement, z: this.style.zIndex, zPriority: this.style.getPropertyPriority('z-index'), instance};
        instance._config.backdrop = 'static';
        if (this.hasAttribute('data-izzy-modal-portal') && this.parentElement !== document.body) {
            entry.anchor = document.createComment('izzy-modal');
            this.before(entry.anchor);
            document.body.append(this);
        }
        if (parent) {
            const z = (parseInt(getComputedStyle(parent.modal).zIndex, 10) || 2000) + 20;
            entry.parent = parent.modal;
            entry.parentInert = parent.modal.inert;
            entry.backdrop = instance._config.backdrop;
            entry.setScrollbar = instance._setScrollbar;
            entry.resetScrollbar = instance._resetScrollbar;
            if (parent.modal.contains(this)) {
                entry.anchor = document.createComment('izzy-modal');
                this.before(entry.anchor);
                document.body.append(this);
            }
            this.style.setProperty('z-index', String(z), 'important');
            this.classList.add('izzy-stacked-modal');
            parent.modal.inert = true;
            $(document).off('focusin.bs.modal');
            // The child paints its overlay in its own transition at the correct level.
            instance._config.backdrop = false;
            instance._setScrollbar = () => {};
            instance._resetScrollbar = () => document.body.classList.add('modal-open');
        }
        stack.push(entry);
        if (this.matches(managed)) {
            instance._config.keyboard = true;
            baseline(this);
        }
    }).on('shown.bs.modal.izzyStandard', '.modal', function () {
        const entry = top();
        if (entry?.modal !== this) return;
        this.querySelector(':scope > .modal-dialog > .modal-content > .modal-body, :scope > .modal-dialog > .modal-content > form > .modal-body')
            ?.scrollTo(0,0);
        if (this.hasAttribute('data-izzy-modal-form')) baseline(this);
        if (this.matches(stable)) {
            const content = this.querySelector('.modal-content');
            if (content) content.style.setProperty('--account-open-height', Math.ceil(content.getBoundingClientRect().height) + 'px');
        }
        if (!matchMedia('(pointer: coarse)').matches) {
            const candidates = $(this).find('input, textarea, select').filter(':visible:enabled')
                .not('[readonly], [type=hidden], [type=radio], [type=checkbox], [type=button], [type=submit], [aria-hidden=true]:not(select)');
            const field = candidates.toArray().find(control => !control.closest('[hidden], [inert], [aria-hidden=true]:not(select)'));
            const target = field?.classList.contains('select2-hidden-accessible')
                ? $(field).next('.select2-container').find('.select2-selection')[0] : field;
            if (!this.contains(document.activeElement) || document.activeElement === this) {
                (target || this.querySelector('.modal-header [data-dismiss="modal"]:not(:disabled)') || this)
                    .focus({preventScroll:true});
            }
        }
    }).on('hide.bs.modal.izzyStandard', '.modal', function (event) {
        if (top() && top().modal !== this && stack.some(entry => entry.modal === this)) event.preventDefault();
    }).on('hidden.bs.modal.izzyStandard', '.modal', function () {
        const entry = top();
        if (entry?.modal !== this) return;
        stack.pop();
        this.style.setProperty('z-index', entry.z, entry.zPriority);
        if (entry.anchor?.isConnected) entry.anchor.replaceWith(this);
        if (entry.parent) {
            entry.instance._setScrollbar = entry.setScrollbar;
            entry.instance._resetScrollbar = entry.resetScrollbar;
            entry.instance._config.backdrop = entry.backdrop;
            this.classList.remove('izzy-stacked-modal');
            entry.parent.inert = entry.parentInert;
            const previous = top().instance;
            previous._setResizeEvent();
            if (previous._config.focus) previous._enforceFocus();
            const focus = entry.focus;
            if (entry.parent.contains(focus) && focus.isConnected) focus.focus();
            else entry.parent.focus();
        }
        if (!entry.parent && entry.focus instanceof HTMLElement &&
            entry.focus.getClientRects().length && (document.activeElement === document.body || this.contains(document.activeElement))) {
            entry.focus.focus({preventScroll:true});
        }
        this.querySelector('.modal-content')?.style.removeProperty('--account-open-height');
        $(this).removeData('izzyBaseline');
    }).on('izzy:form-baseline', '.modal', function () { baseline(this); });

    $(document).on('focusin.izzyStandard', '.swal-modal', function (event) {
        if (top()) event.stopPropagation();
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Tab' || event.defaultPrevented) return;
        const modal = top()?.modal;
        if (!modal?.classList.contains('show') || !modal.matches(managed) ||
            document.querySelector('.swal-overlay--show-modal, dialog[open]') ||
            modal.querySelector('.select2-container--open')) return;

        const controls = $(modal).find('button, a[href], input, select, textarea, summary, [tabindex]')
            .filter(function () {
                return this.tabIndex >= 0 && !this.matches(':disabled') &&
                    !this.closest('[hidden], [inert]') && this.getClientRects().length &&
                    getComputedStyle(this).visibility === 'visible';
            }).get();
        const first = controls[0];
        const last = controls[controls.length - 1];
        if (!first || !last) return;
        const active = document.activeElement;
        if (active === modal || active === (event.shiftKey ? first : last)) {
            event.preventDefault();
            (event.shiftKey ? last : first).focus();
        }
    });
    async function confirmClose(event, modal) {
        if (!modal.matches(managed) || $(modal).data('izzyBaseline') === values(modal)) return false;
        event.preventDefault();
        event.stopImmediatePropagation();
        if ($(modal).data('izzyConfirming')) return;
        $(modal).data('izzyConfirming', true);
        try {
            if (await confirmarAccionCuenta('¿Descartar los cambios?', 'Puedes seguir editando para conservar los datos ingresados.')) {
                $(modal).modal('hide');
            }
        } finally { $(modal).removeData('izzyConfirming'); }
    }
    document.addEventListener('click', event => {
        const target = event.target instanceof Element ? event.target : null;
        if (publicDemo && target?.closest('[href="#izzyAccountSecurity"], [data-target="#izzyAccountSecurity"], [data-target="#izzyTwoFactorModal"], [data-account-password], [id="cambiar_contraseña_usuarios_sistema"], #izzy-profile-security, [data-target="#ModalContraseña"], [data-target="#modal_generar_sistema"]')) {
            event.preventDefault();
            event.stopImmediatePropagation();
            notifyDemoRestriction();
            return;
        }
        const button = event.target instanceof Element && event.target.closest('[data-dismiss="modal"]');
        const modal = button && button.closest('.modal');
        if (modal && modal === top()?.modal) confirmClose(event, modal);
    }, true);
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const modal = top()?.modal;
        if ($('.swal-overlay--show-modal').length) return;
        const select = modal && $(modal).find('select.select2-hidden-accessible').filter(function () {
            return $(this).data('select2')?.isOpen();
        }).first();
        if (select?.length) {
            event.preventDefault();
            event.stopImmediatePropagation();
            select.select2('close');
            return;
        }
        if (!modal || !top().instance._config.keyboard) return;
        if (modal.matches(managed) && $(modal).data('izzyBaseline') !== values(modal)) {
            confirmClose(event, modal);
            return;
        }
        event.preventDefault();
        event.stopImmediatePropagation();
        $(modal).modal('hide');
    }, true);
})();
</script>
