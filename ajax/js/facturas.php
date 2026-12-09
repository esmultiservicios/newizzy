(() => {
const lecturas = new Set(["getAperturaCajaUsuario.php", "getSaldoRetiroCaja.php", "getCuadreDiaCaja.php", "editarCajas.php", "getRetirosCaja.php", "getDesgloseGananciaCaja.php", "getClientesCXC.php", "getFacturador.php", "getColaboradores.php", "editarClientes.php", "getISV.php", "getIsvConfig.php", "getProductoBarCode.php", "getFacturarCeroAlmacen.php", "getCotizacionParaFactura.php", "getTipoFacturaReporte.php", "getDraftBills.php", "getTipoDocumento.php", "getEstadoFacturaCredito.php", "getConfigFacturaExtras.php", "listarFacturasRecurrentes.php", "getConfigFactura.php", "llenarDataTableClientes.php", "obtenerFacturaNotaCredito.php", "get_image.php"]);
window.IzzyRegistrarVista('facturas', (ambito, ciclo) => {
const $ = ambito.$;
let __IZZY_FACTURAS_MODAL_DIV_PREMIUM__, __controlModalesCajaFacturaRegistrado, __eventosCajaFacturaRegistrados, __eventosCuadreCajaFacturaRegistrados, __facturaAjaxEnCurso, __facturaProcesando, __facturaWatchdogCancel, __izzyCajaFacturasLive, __refrescandoCajaFacturaRetiro, __sincronizacionEstadoCajaFacturaRegistrada, __ultimoRefreshCajaFacturaRetiro;
ciclo.operacion = () => __facturaProcesando || __facturaAjaxEnCurso;
ciclo.editado = () => [...ambito.raiz.querySelectorAll('#invoice-form input[name="productos_id[]"], #invoice-form #facturas_id')]
    .some(campo => campo.value !== '' && Number(campo.value) > 0);
for (const [nombre, fn] of Object.entries({limpiarTablaFactura, cleanFooterValueBill, resetRow, setTipoFactura})) {
    const anterior = window[nombre];
    window[nombre] = fn;
    ambito.limpiar(() => {
        if (anterior === undefined) delete window[nombre];
        else window[nombre] = anterior;
    });
}
ambito.limpiar(() => {
    for (const clave of ['cargarFacturaEnFormulario','IZZYFacturasModalUI','IZZYNotaCredito','IzzyVistaClientePendiente']) {
        delete window[clave];
    }
});
//FAactura.php - js de las facturas escritorio
$(() => {
     // Evento para el botón de Generar Reporte
    $('#formulario_busqueda_cotizaciones').on('submit', function(e) {
        e.preventDefault();
        listar_busqueda_cotizaciones();
    });

    // Evento para el botón de Limpiar Filtros
    $('#btn-limpiar-filtros').on('click', function() {
        $('#formulario_busqueda_cotizaciones')[0].reset();
        $('#formulario_busqueda_cotizaciones .izzy-select2').izzySelect2Bridge('refresh');
        listar_busqueda_cotizaciones();
    });  

    // Evento para el botón de Generar Reporte
    $('#formulario_busqueda_cuentas_cobrar_clientes').on('submit', function(e) {
        e.preventDefault();
        listar_busqueda_cuentas_por_cobrar_clientes();
    });

    // Evento para el botón de Limpiar Filtros
    $('#btn-limpiar-filtros').on('click', function() {
        $('#formulario_busqueda_cuentas_cobrar_clientes')[0].reset();
        $('#formulario_busqueda_cuentas_cobrar_clientes .izzy-select2').izzySelect2Bridge('refresh');
        listar_busqueda_cuentas_por_cobrar_clientes();
    });   

    // Evento para el botón de Generar Reporte
    $('#formulario_bill_draft').on('submit', function(e) {
        e.preventDefault();
        listar_busqueda_bill_draf();
    });

    // Evento para el botón de Limpiar Filtros
    $('#btn-limpiar-filtros').on('click', function() {
        $('#formulario_bill_draft')[0].reset();
        $('#formulario_bill_draft .izzy-select2').izzySelect2Bridge('refresh');
        listar_busqueda_bill_draf();
    });

    // Evento para el botón de Generar Reporte
    $('#formulario_bill').on('submit', function(e) {
        e.preventDefault();
        listar_busqueda_bill();
    });

    // Evento para el botón de Limpiar Filtros
    $('#btn-limpiar-filtros').on('click', function() {
        $('#formulario_bill')[0].reset();
        $('#formulario_bill .izzy-select2').izzySelect2Bridge('refresh');
        listar_busqueda_bill();
    });

});

var row = 0;

$(() => {
    getCajero();
    getConsumidorFinal();
    validarAperturaCajaUsuario();
    getBanco();
    getReporteCotizacion();
    getReporteFactura();
    getEstadoFacturaCredito();
    getFacturador();
    getVendedores();
    getClientesFacturasCXC();
});


/* =========================================================
   CONSULTAR APERTURA DE CAJA
   ---------------------------------------------------------
   IMPORTANTE:
   Esta función se deja igual para no afectar nada existente.
   Devuelve solo el estado de la caja.
========================================================= */

var izzyCajaUsuarioCache = { cargado: false, estado: 2, apertura_id: 0, solicitud: null };

function actualizarDisponibilidadRecurrenteFactura() {
    var $btn = $('#addRecurringBill');
    if (!$btn.length) return;

    var disponible = izzyCajaUsuarioCache.cargado === true &&
        parseInt(izzyCajaUsuarioCache.estado || 2, 10) === 1 &&
        parseInt(izzyCajaUsuarioCache.apertura_id || 0, 10) > 0;

    $btn.prop('disabled', !disponible)
        .toggleClass('disabled', !disponible)
        .attr('aria-disabled', disponible ? 'false' : 'true');

    if (disponible) {
        $btn.attr('title', '<strong>Factura recurrente</strong><br>Programa esta venta para generarse automáticamente según la fecha y frecuencia seleccionadas.');
    } else {
        $btn.attr('title', '<strong>Factura recurrente</strong><br>Debes <u>aperturar la caja</u> antes de crear una programación recurrente.');
    }
}

function cargarEstadoCajaUsuario(forzar) {
    var url = '<?php echo SERVERURL;?>core/getAperturaCajaUsuario.php';

    if (izzyCajaUsuarioCache.solicitud && forzar !== true) {
        return izzyCajaUsuarioCache.solicitud;
    }

    izzyCajaUsuarioCache.solicitud = consultarCajaFacturacion().always(function () {
        izzyCajaUsuarioCache.solicitud = null;
    });
    return izzyCajaUsuarioCache.solicitud;
}

ambito.escuchar(document, 'izzy:caja-fiscal', evento => {
    const registro = evento.detail;
    izzyCajaUsuarioCache.estado = Number(registro?.[0] ?? 2);
    izzyCajaUsuarioCache.apertura_id = Number(registro?.[1] ?? 0);
    izzyCajaUsuarioCache.cargado = true;
    actualizarDisponibilidadRecurrenteFactura();
});

// La caja puede cerrarse desde otra pestaña. Al volver a Facturas,
// y periódicamente en primer plano, renovar el estado sin recargar la vista.
(function() {
    if (__izzyCajaFacturasLive) return;
    __izzyCajaFacturasLive = true;
    function verificarCaja() {
        if (document.hidden || !document.getElementById('invoice-form')) return;
        if (izzyCajaUsuarioCache.solicitud) return;
        validarAperturaCajaUsuario();
    }
    ambito.escuchar(window, 'focus', verificarCaja);
    ambito.escuchar(document, 'visibilitychange', function() {
        if (!document.hidden) verificarCaja();
    });

})();

function getConsultarAperturaCaja() {
    if (!izzyCajaUsuarioCache.cargado) {
        cargarEstadoCajaUsuario(false);
    }

    return izzyCajaUsuarioCache.estado;
}

/* =========================================================
   CONSULTAR APERTURA_ID DE CAJA DEL USUARIO
   ---------------------------------------------------------
   Esta función usa el mismo PHP:
   core/getAperturaCajaUsuario.php

   Pero devuelve SOLO el apertura_id.
   No afecta getConsultarAperturaCaja().
========================================================= */

function getAperturaIdCajaUsuario() {
    if (!izzyCajaUsuarioCache.cargado) {
        cargarEstadoCajaUsuario(false);
    }

    return isNaN(izzyCajaUsuarioCache.apertura_id) ? 0 : izzyCajaUsuarioCache.apertura_id;
}

/* =========================================================
   SINCRONIZAR UI DESPUÉS DE ABRIR/CERRAR CAJA
   ---------------------------------------------------------
   El estado de caja se mantiene en caché para no bloquear la UI.
   Después de una apertura o cierre exitoso se debe invalidar ese
   caché y consultar nuevamente antes de habilitar los botones.
========================================================= */
function sincronizarEstadoCajaFacturacion() {
    izzyCajaUsuarioCache.cargado = false;

    return cargarEstadoCajaUsuario(true).always(function () {
        if (typeof validarAperturaCajaUsuario === 'function') {
            validarAperturaCajaUsuario();
        }

        if (typeof getCajero === 'function') {
            getCajero();
        }

        if (typeof getTotalFacturasDisponibles === 'function') {
            getTotalFacturasDisponibles();
        }
    });
}

if (!__sincronizacionEstadoCajaFacturaRegistrada) {
    __sincronizacionEstadoCajaFacturaRegistrada = true;

    $(document)
        .off('ajaxComplete.sincronizarCajaFactura')
        .on('ajaxComplete.sincronizarCajaFactura', function (event, xhr, settings) {
            var url = String((settings && settings.url) || '').toLowerCase();
            var cambioEstadoCaja =
                url.indexOf('addaperturacajaajax.php') !== -1 ||
                url.indexOf('addcierrecajafacturasajax.php') !== -1;

            if (!cambioEstadoCaja) {
                return;
            }

            // El formulario general ya mostró la notificación. Aquí solamente
            // sincronizamos el estado confirmado por el servidor y la interfaz.
            ambito.timeout(function () {
                sincronizarEstadoCajaFacturacion();
            }, 150);
        });
}

/* =========================================================
   INICIO - RETIRO DE CAJA DIRECTO DESDE FACTURACIÓN
   Botón: #btn_retiro_caja

   Este botón NO debe abrir el modal directamente desde HTML.
   Primero valida si hay caja abierta, obtiene apertura_id,
   carga saldos y luego abre el mismo modal #modalRetiroCaja.
========================================================= */

$(document)
    .off('click.cajaFacturaRetiroDirecto', '#btn_retiro_caja')
    .on('click.cajaFacturaRetiroDirecto', '#btn_retiro_caja', function (e) {
        e.preventDefault();
        e.stopImmediatePropagation();

        abrirRetiroCajaDirectoDesdeFactura();
    });

function abrirRetiroCajaDirectoDesdeFactura() {
    if (!izzyCajaUsuarioCache.cargado) {
        cargarEstadoCajaUsuario(false).done(function () {
            abrirRetiroCajaDirectoDesdeFactura();
        });
        return;
    }

    /*
      Validamos con tu función original.
      Si retorna 2, significa que no hay caja abierta.
    */
    if (typeof getConsultarAperturaCaja === 'function') {
        if (getConsultarAperturaCaja() == 2) {
            showNotify(
                'error',
                'Caja cerrada',
                'Debe aperturar caja antes de realizar un retiro.'
            );

            return;
        }
    }

    /*
      Obtenemos el apertura_id usando la nueva función.
      Esta consulta el mismo PHP, pero toma la posición [1].
    */
    var apertura_id = 0;

    if (typeof getAperturaIdCajaUsuario === 'function') {
        apertura_id = getAperturaIdCajaUsuario();
    }

    if (apertura_id <= 0) {
        showNotify(
            'error',
            'Caja no encontrada',
            'No se pudo obtener la apertura activa para realizar el retiro.'
        );

        return;
    }

    /*
      Abrimos el mismo modal que ya funciona desde la tabla.
      Esta función ya carga los saldos con cargarSaldoRetiroCajaFactura().
    */
    abrirRetiroCajaDesdeFactura({
        apertura_id: apertura_id,
        estado: 1
    });
}

/* =========================================================
   FIN - RETIRO DE CAJA DIRECTO DESDE FACTURACIÓN
========================================================= */

/* =========================================================
   INICIO - CAJA DESDE FACTURACIÓN
   Este bloque pertenece a FACTURAS.
   Permite ver y operar la caja desde la vista de facturación.

   Incluye:
   - Modal principal de caja desde facturación
   - DataTable de cajas
   - Retiro de caja
   - Detalle de retiros
   - Reintegro total/parcial
   - Desglose de ganancia
   - Cierre de caja usando el mismo formulario/modal de Caja
   - Comprobante de caja

   IMPORTANTE:
   - Mensajes con showNotify.
   - El cierre de caja no usa swal; abre el modal #modal_apertura_caja.
   - Los eventos del dropdown usan captura nativa para evitar
     que otro JS bloquee el click antes de llegar al tbody.
   ========================================================= */


/* =========================================================
   INICIO - EVENTOS PRINCIPALES DEL MODAL CAJA FACTURA
   ========================================================= */

   $('#btn_ver_caja_factura').off('click.cajaFacturaAbrir').on('click.cajaFacturaAbrir', function () {
    asegurarModalesCajaFacturaEstaticos();

    $('#modalCajaFactura').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });

    cargarCajaFactura();
});

$('#formCajaFactura').off('submit.cajaFacturaFiltro').on('submit.cajaFacturaFiltro', function (e) {
    e.preventDefault();
    cargarCajaFactura();
});

$('#btnActualizarCajaFactura').off('click.cajaFacturaActualizar').on('click.cajaFacturaActualizar', function () {
    cargarCajaFactura();
});

$('#estado_caja_factura').off('change.cajaFacturaEstado').on('change.cajaFacturaEstado', function () {
    cargarCajaFactura();
});

$('#fecha_caja_factura_i').off('change.cajaFacturaFechaI').on('change.cajaFacturaFechaI', function () {
    cargarCajaFactura();
});

$('#fecha_caja_factura_f').off('change.cajaFacturaFechaF').on('change.cajaFacturaFechaF', function () {
    cargarCajaFactura();
});

/* =========================================================
   FIN - EVENTOS PRINCIPALES DEL MODAL CAJA FACTURA
   ========================================================= */


/* =========================================================
   INICIO - HELPERS GENERALES DE CAJA FACTURACIÓN
   ========================================================= */

function parseMonto(valor) {
    if (typeof valor === 'string') {
        valor = valor.replace(/L\./g, '').replace(/,/g, '').trim();
    }

    valor = parseFloat(valor || 0);
    return isNaN(valor) ? 0 : valor;
}

function formatoMoneda(valor) {
    valor = parseMonto(valor);

    return 'L. ' + valor.toLocaleString('es-HN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function renderMonedaColor(data, type) {
    var valor = parseMonto(data);
    var number = formatoMoneda(valor);

    if (type === 'display') {
        var color = valor < 0 ? '#dc2626' : '#008000';
        return '<span style="color:' + color + '; font-weight:700; white-space:nowrap;">' + number + '</span>';
    }

    return valor;
}

function parseMontoCajaFactura(valor) {
    return parseMonto(valor);
}

function formatoMonedaCajaFactura(valor) {
    return formatoMoneda(valor);
}

function renderMonedaColorCajaFactura(data, type) {
    return renderMonedaColor(data, type);
}

function esCajaActivaFactura(row) {
    return row && parseInt(row.estado || 0) === 1;
}

function obtenerFilaCajaFacturaPorBoton(boton) {
    var $tr = $(boton).closest('tr');

    if ($tr.hasClass('child')) {
        $tr = $tr.prev();
    }

    if (!$.fn.DataTable.isDataTable('#dataTableCajaFactura')) {
        return null;
    }

    return $('#dataTableCajaFactura').DataTable().row($tr).data();
}

function obtenerFechasCajaFacturacion() {
    var fechai = $('#fecha_caja_factura_i').val();
    var fechaf = $('#fecha_caja_factura_f').val();

    if (!fechai) {
        fechai = new Date().toISOString().split('T')[0];
    }

    if (!fechaf) {
        fechaf = fechai;
    }

    return {
        fechai: fechai,
        fechaf: fechaf
    };
}

function ocultarMenuAccionesCajaFactura(boton) {
    var $dropdown = $(boton).closest('.dropdown');
    $dropdown.find('.dropdown-menu').removeClass('show');
    $dropdown.find('.js-acciones-toggle').attr('aria-expanded', 'false');
}

function aplicarModalEstaticoCajaFactura(selector) {
    var $modal = $(selector);

    if ($modal.length === 0) {
        return;
    }

    $modal.attr('data-backdrop', 'static');
    $modal.attr('data-keyboard', 'false');

    var instancia = $modal.data('bs.modal');

    if (instancia && instancia._config) {
        instancia._config.backdrop = 'static';
        instancia._config.keyboard = false;
    }
}

function asegurarModalesCajaFacturaEstaticos() {
    aplicarModalEstaticoCajaFactura('#modalCajaFactura');
    aplicarModalEstaticoCajaFactura('#modalRetiroCaja');
    aplicarModalEstaticoCajaFactura('#modal_apertura_caja');
    aplicarModalEstaticoCajaFactura('#modalDetalleRetirosCaja');
    aplicarModalEstaticoCajaFactura('#modalReintegroRetiroCaja');
    aplicarModalEstaticoCajaFactura('#modalDesgloseGananciaCaja');
    aplicarModalEstaticoCajaFactura('#modalCuadreDiaCaja');
}

function refrescarCajaFacturaDespuesDeRetiro(origen) {
    var ahora = new Date().getTime();

    if (__refrescandoCajaFacturaRetiro) {
        return;
    }

    if (__ultimoRefreshCajaFacturaRetiro && (ahora - __ultimoRefreshCajaFacturaRetiro) < 1200) {
        return;
    }

    __refrescandoCajaFacturaRetiro = true;
    __ultimoRefreshCajaFacturaRetiro = ahora;

    ambito.timeout(function () {
        if (typeof cargarCajaFactura === 'function') {
            cargarCajaFactura();
        }

        if (typeof validarAperturaCajaUsuario === 'function') {
            validarAperturaCajaUsuario();
        }

        if (typeof getCajero === 'function') {
            getCajero();
        }

        if (typeof listar_registro_cajas === 'function') {
            listar_registro_cajas();
        }

        if ($('#modalDetalleRetirosCaja').hasClass('show')) {
            refrescarDetalleRetirosCaja();
        }

        if ($('#modalDesgloseGananciaCaja').hasClass('show')) {
            refrescarDesgloseGananciaCaja();
        }

        ambito.timeout(function () {
            __refrescandoCajaFacturaRetiro = false;
        }, 1200);
    }, 250);
}

if (!__controlModalesCajaFacturaRegistrado) {
    __controlModalesCajaFacturaRegistrado = true;

    $(document).ready(function () {
        asegurarModalesCajaFacturaEstaticos();
    });

    $(document).on('show.bs.modal.cajaFacturaEstatico', '#modalCajaFactura, #modalRetiroCaja, #modal_apertura_caja, #modalDetalleRetirosCaja, #modalReintegroRetiroCaja, #modalDesgloseGananciaCaja, #modalCuadreDiaCaja', function () {
        aplicarModalEstaticoCajaFactura(this);
    });

    // IMPORTANTE:
    // No refrescamos al cerrar #modalRetiroCaja, porque el retiro ya dispara
    // el refresco desde ajaxComplete. Si se refresca también en hidden.bs.modal,
    // la tabla dataTableCajaFactura se recarga dos veces.
    $(document).off('hidden.bs.modal.cajaFacturaRetiroRefresh', '#modalRetiroCaja');

    $(document).ajaxComplete(function (event, xhr, settings) {
        var url = '';

        if (settings && settings.url) {
            url = String(settings.url).toLowerCase();
        }

        if (
            url.indexOf('addretirocaja') !== -1 ||
            url.indexOf('registrarretirocaja') !== -1 ||
            url.indexOf('guardarretir') !== -1 ||
            url.indexOf('guardar_retiro') !== -1
        ) {
            refrescarCajaFacturaDespuesDeRetiro('ajaxRetiroCaja');
        }
    });
}

/* =========================================================
   FIN - HELPERS GENERALES DE CAJA FACTURACIÓN
   ========================================================= */


/* =========================================================
   INICIO - EVENTOS NATIVOS DE ACCIONES CAJA FACTURA
   Estos eventos usan captura para que no los bloquee otro JS.
   ========================================================= */

if (!__eventosCajaFacturaRegistrados) {
    __eventosCajaFacturaRegistrados = true;

    ambito.escuchar(document, 'click', function (e) {
        var boton = e.target.closest('#dataTableCajaFactura .btn-cf-retirar');

        if (!boton) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();

        ocultarMenuAccionesCajaFactura(boton);

        var data = obtenerFilaCajaFacturaPorBoton(boton);

        if (!data || !esCajaActivaFactura(data)) {
            showNotify('error', 'Caja no disponible', 'Solo puede retirar dinero de una caja activa.');
            return;
        }

        abrirRetiroCajaDesdeFactura(data);
    }, true);

    ambito.escuchar(document, 'click', function (e) {
        var boton = e.target.closest('#dataTableCajaFactura .btn-cf-cerrar');

        if (!boton) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();

        ocultarMenuAccionesCajaFactura(boton);

        var data = obtenerFilaCajaFacturaPorBoton(boton);

        if (!data || !esCajaActivaFactura(data)) {
            showNotify('error', 'Caja cerrada', 'La caja seleccionada ya está cerrada.');
            return;
        }

        cerrarCajaDesdeFactura(data);
    }, true);

    ambito.escuchar(document, 'click', function (e) {
        var boton = e.target.closest('#dataTableCajaFactura .btn-cf-comprobante');

        if (!boton) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();

        ocultarMenuAccionesCajaFactura(boton);

        var data = obtenerFilaCajaFacturaPorBoton(boton);

        if (!data || !data.apertura_id) {
            showNotify('error', 'Apertura no encontrada', 'No se encontró la apertura de caja.');
            return;
        }

        if (typeof printComprobanteCajas === 'function') {
            printComprobanteCajas(data.apertura_id);
        } else {
            showNotify('error', 'Función no disponible', 'No está disponible la función para imprimir comprobante.');
        }
    }, true);

    ambito.escuchar(document, 'click', function (e) {
        var boton = e.target.closest('#dataTableCajaFactura .btn-cf-retiros-detalle');

        if (!boton) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();

        ocultarMenuAccionesCajaFactura(boton);

        var data = obtenerFilaCajaFacturaPorBoton(boton);

        if (!data || !data.apertura_id) {
            showNotify('error', 'Apertura no encontrada', 'No se encontró la apertura de caja.');
            return;
        }

        cargarDetalleRetirosCaja(data.apertura_id, 'caja');
    }, true);

    ambito.escuchar(document, 'click', function (e) {
        var boton = e.target.closest('#dataTableCajaFactura .btn-cf-ganancia');

        if (!boton) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();

        ocultarMenuAccionesCajaFactura(boton);

        var data = obtenerFilaCajaFacturaPorBoton(boton);

        if (!data || !data.apertura_id) {
            showNotify('error', 'Apertura no encontrada', 'No se encontró la apertura de caja.');
            return;
        }

        cargarDesgloseGananciaCaja(data.apertura_id, 'caja');
    }, true);
}

/* =========================================================
   FIN - EVENTOS NATIVOS DE ACCIONES CAJA FACTURA
   ========================================================= */


/* =========================================================
   INICIO - ESTILOS DATATABLE CAJA FACTURA
   ========================================================= */

   function aplicarEstilosCajaFactura() {
    if ($('#styleCajaFacturaDataTable').length > 0) {
        return;
    }

    $('head').append(
        '<style id="styleCajaFacturaDataTable">' +
            '#dataTableCajaFactura {' +
                'width: 100% !important;' +
            '}' +

            '#dataTableCajaFactura thead th {' +
                'font-size: 13px !important;' +
                'font-weight: 700 !important;' +
                'vertical-align: middle !important;' +
                'white-space: nowrap !important;' +
            '}' +

            '#dataTableCajaFactura tbody td {' +
                'font-size: 13px !important;' +
                'vertical-align: middle !important;' +
            '}' +

            '#dataTableCajaFactura tbody td.cf-col-monto {' +
                'font-size: 13px !important;' +
                'font-weight: 600 !important;' +
                'text-align: right !important;' +
                'white-space: nowrap !important;' +
            '}' +

            '#dataTableCajaFactura .cf-monto-tabla {' +
                'display: inline-block !important;' +
                'font-size: 13px !important;' +
                'font-weight: 600 !important;' +
                'line-height: 1.2 !important;' +
                'min-width: 85px !important;' +
                'text-align: right !important;' +
            '}' +

            '#dataTableCajaFactura .cf-monto-positivo {' +
                'color: #008000 !important;' +
            '}' +

            '#dataTableCajaFactura .cf-monto-negativo {' +
                'color: #dc3545 !important;' +
            '}' +

            '#dataTableCajaFactura .cf-monto-cero {' +
                'color: #2d2d2d !important;' +
            '}' +

            '#dataTableCajaFactura tfoot th {' +
                'font-size: 13px !important;' +
                'font-weight: 700 !important;' +
                'vertical-align: middle !important;' +
                'white-space: nowrap !important;' +
                'background: #ffffff !important;' +
            '}' +

            '#dataTableCajaFactura tfoot th.cf-total-monto {' +
                'font-size: 13px !important;' +
                'font-weight: 700 !important;' +
                'text-align: right !important;' +
            '}' +

            '#dataTableCajaFactura .cf-total-tabla {' +
                'display: inline-block !important;' +
                'font-size: 13px !important;' +
                'font-weight: 700 !important;' +
                'line-height: 1.2 !important;' +
                'min-width: 85px !important;' +
                'text-align: right !important;' +
                'color: #2d2d2d !important;' +
            '}' +

            '#dataTableCajaFactura .acciones-caja-wrap {' +
                'display: flex !important;' +
                'align-items: center !important;' +
                'justify-content: center !important;' +
                'gap: 6px !important;' +
            '}' +
        '</style>'
    );
}

/* =========================================================
   FIN - ESTILOS DATATABLE CAJA FACTURA
   ========================================================= */


/* =========================================================
   INICIO - FUNCIONES DE MONEDA CAJA FACTURA
   ========================================================= */

function parseMontoCajaFactura(valor) {
    if (valor === null || valor === undefined || valor === '') {
        return 0;
    }

    if (typeof valor === 'number') {
        return valor;
    }

    valor = valor.toString();

    valor = valor
        .replace(/L\./g, '')
        .replace(/,/g, '')
        .replace(/<[^>]*>/g, '')
        .trim();

    var numero = parseFloat(valor);

    if (isNaN(numero)) {
        return 0;
    }

    return numero;
}

function formatoMonedaCajaFactura(valor) {
    var numero = parseMontoCajaFactura(valor);

    return 'L. ' + numero.toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function renderMonedaColorCajaFactura(data, type) {
    var valor = parseMontoCajaFactura(data);

    if (type !== 'display') {
        return valor;
    }

    var claseColor = 'cf-monto-cero';

    if (valor > 0) {
        claseColor = 'cf-monto-positivo';
    } else if (valor < 0) {
        claseColor = 'cf-monto-negativo';
    }

    return '<span class="cf-monto-tabla ' + claseColor + '">' + formatoMonedaCajaFactura(valor) + '</span>';
}

/* =========================================================
   FIN - FUNCIONES DE MONEDA CAJA FACTURA
   ========================================================= */


/* =========================================================
   INICIO - HEADER Y FOOTER DATATABLE CAJA FACTURA
   ========================================================= */

function construirHeaderFooterCajaFactura() {
    var $tabla = $('#dataTableCajaFactura');

    $tabla.empty();

    $tabla.append(
        '<thead>' +
            '<tr>' +
                '<th>Acciones</th>' +
                '<th>Fecha</th>' +
                '<th>Usuario</th>' +
                '<th>Factura Inicial</th>' +
                '<th>Factura Final</th>' +
                '<th>Monto Apertura</th>' +
                '<th>Venta del Día</th>' +
                '<th>Retiro Caja</th>' +
                '<th>Neto Caja</th>' +
            '</tr>' +
        '</thead>' +
        '<tfoot>' +
            '<tr>' +
                '<th colspan="5" class="text-right">Totales:</th>' +
                '<th id="cf_total_apertura" class="cf-total-monto"><span class="cf-total-tabla">L. 0.00</span></th>' +
                '<th id="cf_total_venta" class="cf-total-monto"><span class="cf-total-tabla">L. 0.00</span></th>' +
                '<th id="cf_total_retiro" class="cf-total-monto"><span class="cf-total-tabla">L. 0.00</span></th>' +
                '<th id="cf_total_neto" class="cf-total-monto"><span class="cf-total-tabla">L. 0.00</span></th>' +
            '</tr>' +
        '</tfoot>'
    );
}

/* =========================================================
   FIN - HEADER Y FOOTER DATATABLE CAJA FACTURA
   ========================================================= */


/* =========================================================
   INICIO - CARGAR DATATABLE CAJA DESDE FACTURACIÓN
   ========================================================= */

function cargarCajaFactura() {
    aplicarEstilosCajaFactura();

    var fechai = $('#fecha_caja_factura_i').val();
    var fechaf = $('#fecha_caja_factura_f').val();
    var estado = $('#estado_caja_factura').val();

    if (!fechai) {
        fechai = new Date().toISOString().split('T')[0];
        $('#fecha_caja_factura_i').val(fechai);
    }

    if (!fechaf) {
        fechaf = fechai;
        $('#fecha_caja_factura_f').val(fechaf);
    }

    if (!estado) {
        estado = 0;
        $('#estado_caja_factura').val(estado);
    }

    if ($.fn.DataTable.isDataTable('#dataTableCajaFactura')) {
        $('#dataTableCajaFactura').DataTable().clear().destroy();
    }

    construirHeaderFooterCajaFactura();

    $('#dataTableCajaFactura').DataTable({
        destroy: true,
        autoWidth: false,
        responsive: false,
        stateSave: false,
        bDestroy: true,
        language: idioma_español,
        lengthMenu: lengthMenu,
        dom: dom,

        ajax: {
            method: 'POST',
            url: '<?php echo SERVERURL;?>core/llenarDataTableCajaDisponibles.php',
            dataType: 'json',
            data: {
                fechai: fechai,
                fechaf: fechaf,
                estado: estado,
                solo_mi_caja: 1,
                origen: 'facturacion'
            },
            error: function (xhr) {
                                showNotify('error', 'Error de comunicación', 'No se pudo cargar la información de caja.');
            }
        },

        columns: [
            {
                data: null,
                orderable: false,
                searchable: false,
                className: 'text-center align-middle',
                render: function (data, type, row) {
                    if (type !== 'display') {
                        return '';
                    }

                    var activa = esCajaActivaFactura(row);

                    var badgeEstado = activa
                        ? '<span class="badge-estado-caja badge-caja-abierta"><i class="fas fa-circle"></i> Abierta</span>'
                        : '<span class="badge-estado-caja badge-caja-cerrada"><i class="fas fa-lock"></i> Cerrada</span>';

                    var accionesCaja = '';

                    if (activa) {
                        accionesCaja +=
                            '<button type="button" class="dropdown-item accion-item accion-cerrar btn-cf-cerrar">' +
                                '<span class="accion-icon accion-icon-success">' +
                                    '<i class="fas fa-lock"></i>' +
                                '</span>' +
                                '<span class="accion-label">Cerrar caja</span>' +
                            '</button>';

                        accionesCaja +=
                            '<button type="button" class="dropdown-item accion-item accion-retiro btn-cf-retirar">' +
                                '<span class="accion-icon accion-icon-warning">' +
                                    '<i class="fas fa-money-bill-wave"></i>' +
                                '</span>' +
                                '<span class="accion-label">Retirar dinero</span>' +
                            '</button>';

                    } else {
                        accionesCaja +=
                            '<button type="button" class="dropdown-item accion-item accion-cerrada" disabled>' +
                                '<span class="accion-icon accion-icon-eliminar">' +
                                    '<i class="fas fa-lock"></i>' +
                                '</span>' +
                                '<span class="accion-label">Caja cerrada</span>' +
                            '</button>';

                        accionesCaja +=
                            '<button type="button" class="dropdown-item accion-item accion-no-retiro" disabled>' +
                                '<span class="accion-icon accion-icon-eliminar">' +
                                    '<i class="fas fa-ban"></i>' +
                                '</span>' +
                                '<span class="accion-label">Retiro no disponible</span>' +
                            '</button>';
                    }

                    accionesCaja +=
                        '<button type="button" class="dropdown-item accion-item accion-comprobante btn-cf-comprobante">' +
                            '<span class="accion-icon accion-icon-danger">' +
                                '<i class="far fa-file-pdf"></i>' +
                            '</span>' +
                            '<span class="accion-label">Comprobante</span>' +
                        '</button>';

                    accionesCaja +=
                        '<button type="button" class="dropdown-item accion-item accion-retiros-detalle btn-cf-retiros-detalle">' +
                            '<span class="accion-icon accion-icon-warning">' +
                                '<i class="fas fa-list-ul"></i>' +
                            '</span>' +
                            '<span class="accion-label">Ver retiros</span>' +
                        '</button>';

                    accionesCaja +=
                        '<button type="button" class="dropdown-item accion-item accion-ganancia btn-cf-ganancia">' +
                            '<span class="accion-icon accion-icon-primary">' +
                                '<i class="fas fa-chart-line"></i>' +
                            '</span>' +
                            '<span class="accion-label">Ver ganancia</span>' +
                        '</button>';

                    return '' +
                        '<div class="acciones-caja-wrap">' +
                            '<div class="dropdown acciones-dropdown">' +
                                '<button type="button" class="btn btn-sm btn-acciones js-acciones-toggle" aria-haspopup="true" aria-expanded="false">' +
                                    '<i class="fas fa-cog"></i>' +
                                    '<span>Acciones</span>' +
                                '</button>' +
                                '<div class="dropdown-menu dropdown-menu-right acciones-menu">' +
                                    accionesCaja +
                                '</div>' +
                            '</div>' +
                            badgeEstado +
                        '</div>';
                }
            },
            { data: 'fecha' },
            { data: 'usuario' },
            { data: 'factura_inicial' },
            { data: 'factura_final' },
            {
                data: 'monto_apertura',
                render: function (data, type) {
                    return renderMonedaColorCajaFactura(data, type);
                }
            },
            {
                data: 'importe_venta',
                render: function (data, type) {
                    return renderMonedaColorCajaFactura(data, type);
                }
            },
            {
                data: 'retiro_caja',
                render: function (data, type) {
                    return renderMonedaColorCajaFactura(data, type);
                }
            },
            {
                data: 'neto',
                render: function (data, type) {
                    return renderMonedaColorCajaFactura(data, type);
                }
            }
        ],

        columnDefs: [
            {
                targets: [5, 6, 7, 8],
                className: 'text-right text-nowrap cf-col-monto'
            },
            {
                targets: [0, 1, 3, 4],
                className: 'text-center text-nowrap'
            },
            {
                targets: [2],
                className: 'text-nowrap'
            }
        ],

        createdRow: function (row, data) {
            if (esCajaActivaFactura(data)) {
                $(row).addClass('fila-caja-abierta');
            } else {
                $(row).addClass('fila-caja-cerrada');
            }
        },

        buttons: [
            {
                text: '<i class="fas fa-sync-alt fa-lg"></i> Actualizar',
                titleAttr: 'Actualizar Caja desde Facturación',
                className: 'table_actualizar btn btn-secondary ocultar',
                action: function () {
                    cargarCajaFactura();
                }
            },
            {
                extend: 'excelHtml5',
                text: '<i class="fas fa-file-excel fa-lg"></i> Excel',
                titleAttr: 'Excel',
                title: 'Caja desde Facturación',
                className: 'table_reportes btn btn-success ocultar',
                exportOptions: {
                    columns: [1, 2, 3, 4, 5, 6, 7, 8]
                }
            },
            {
                extend: 'pdf',
                text: '<i class="fas fa-file-pdf fa-lg"></i> PDF',
                titleAttr: 'PDF',
                orientation: 'landscape',
                title: 'Caja desde Facturación',
                className: 'table_reportes btn btn-danger ocultar',
                exportOptions: {
                    columns: [1, 2, 3, 4, 5, 6, 7, 8]
                },
                customize: function (doc) {
                    if (typeof imagen !== 'undefined' && imagen) {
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

        footerCallback: function () {
            var api = this.api();

            var totalApertura = api.column(5, { page: 'current' }).data().reduce(function (a, b) {
                return parseMontoCajaFactura(a) + parseMontoCajaFactura(b);
            }, 0);

            var totalVenta = api.column(6, { page: 'current' }).data().reduce(function (a, b) {
                return parseMontoCajaFactura(a) + parseMontoCajaFactura(b);
            }, 0);

            var totalRetiro = api.column(7, { page: 'current' }).data().reduce(function (a, b) {
                return parseMontoCajaFactura(a) + parseMontoCajaFactura(b);
            }, 0);

            var totalNeto = api.column(8, { page: 'current' }).data().reduce(function (a, b) {
                return parseMontoCajaFactura(a) + parseMontoCajaFactura(b);
            }, 0);

            $('#cf_total_apertura').html('<span class="cf-total-tabla">' + formatoMonedaCajaFactura(totalApertura) + '</span>');
            $('#cf_total_venta').html('<span class="cf-total-tabla">' + formatoMonedaCajaFactura(totalVenta) + '</span>');
            $('#cf_total_retiro').html('<span class="cf-total-tabla">' + formatoMonedaCajaFactura(totalRetiro) + '</span>');
            $('#cf_total_neto').html('<span class="cf-total-tabla">' + formatoMonedaCajaFactura(totalNeto) + '</span>');
        },

        drawCallback: function () {
            if (typeof getPermisosTipoUsuarioAccesosTable === 'function' && typeof getPrivilegioTipoUsuario === 'function') {
                getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());
            }

            if (typeof cerrarDropdownAcciones === 'function') {
                cerrarDropdownAcciones();
            }

            $('[title]').tooltip({
                container: 'body',
                placement: 'top'
            });
        }
    });

    $('#dataTableCajaFactura').DataTable().search('').draw();
}

/* =========================================================
   FIN - CARGAR DATATABLE CAJA DESDE FACTURACIÓN
   ========================================================= */


/* =========================================================
   INICIO - ABRIR RETIRO DE CAJA DESDE FACTURACIÓN
   ========================================================= */

   function abrirRetiroCajaDesdeFactura(data) {
    if ($('#modalRetiroCaja').length === 0 || $('#formRetiroCaja').length === 0) {
        showNotify('error', 'Modal no encontrado', 'No se encontró el modal de retiro de caja en esta vista.');
        return;
    }

    if (!data || !data.apertura_id) {
        showNotify('error', 'Apertura no encontrada', 'No se encontró la apertura de caja.');
        return;
    }

    $('#formRetiroCaja')[0].reset();

    $('#retiro_apertura_id').val(data.apertura_id);

    $('#retiro_saldo_actual').val('0.00');
    $('#retiro_saldo_final').val('0.00');

    $('#retiro_saldo_efectivo').val('0.00');
    $('#retiro_saldo_transferencia').val('0.00');
    $('#retiro_saldo_final_efectivo').val('0.00');
    $('#retiro_saldo_final_transferencia').val('0.00');

    $('#retiro_monto').val('0.00');

    $('#retiro_saldo_efectivo_text').html('Cargando...');
    $('#retiro_saldo_transferencia_text').html('Cargando...');
    $('#retiro_saldo_actual_text').html('Cargando...');

    $('#retiro_max_efectivo_text').html('Cargando...');
    $('#retiro_max_transferencia_text').html('Cargando...');

    $('#retiro_total_retirar_text').html(formatoMonedaCajaFactura(0));
    $('#retiro_saldo_final_efectivo_text').html(formatoMonedaCajaFactura(0));
    $('#retiro_saldo_final_transferencia_text').html(formatoMonedaCajaFactura(0));
    $('#retiro_saldo_final_text').html(formatoMonedaCajaFactura(0));

    $('#retiro_mensaje_validacion').hide().html('');

    $('#retiro_box_efectivo').removeClass('retiro-input-error');
    $('#retiro_box_transferencia').removeClass('retiro-input-error');

    $('#retiro_monto_efectivo').val('').prop('disabled', true);
    $('#retiro_monto_transferencia').val('').prop('disabled', true);

    $('#btn_guardar_retiro_caja').prop('disabled', true);

    if ($.fn.izzySelect2Bridge) {
        $('#retiro_categoria_gastos_id').izzySelect2Bridge('val', '');
        $('#retiro_categoria_gastos_id').izzySelect2Bridge('refresh');
    }

    cargarSaldoRetiroCajaFactura(data.apertura_id, function () {
        $('#retiro_monto_efectivo').prop('disabled', false);
        $('#retiro_monto_transferencia').prop('disabled', false);

        validarRetiroCajaFactura(false);
    });

    $('#modalRetiroCaja')
        .off('shown.bs.modal.cajaFactura')
        .on('shown.bs.modal.cajaFactura', function () {
            ambito.timeout(function () {
                $('#retiro_monto_efectivo').trigger('focus').select();
            }, 150);
        });

    aplicarModalEstaticoCajaFactura('#modalRetiroCaja');

    $('#modalRetiroCaja').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
}

function cargarSaldoRetiroCajaFactura(apertura_id, callback) {
    apertura_id = parseInt(apertura_id || $('#retiro_apertura_id').val() || 0);

    if (apertura_id <= 0) {
        showNotify('error', 'Apertura no encontrada', 'No se encontró la apertura de caja para consultar el saldo.');
        $('#modalRetiroCaja').modal('hide');
        return;
    }

    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/caja/getSaldoRetiroCaja.php',
        dataType: 'json',
        data: {
            apertura_id: apertura_id,
            solo_mi_caja: 1,
            origen: 'facturacion'
        },
        success: function (response) {
            if (!response || !response.success) {
                                showNotify(
                    'error',
                    'Error',
                    response && response.message ? response.message : 'No se pudo obtener el saldo disponible para retiro.'
                );

                $('#modalRetiroCaja').modal('hide');
                return;
            }

            var saldoEfectivo = parseMontoCajaFactura(response.saldo_efectivo);
            var saldoTransferencia = parseMontoCajaFactura(response.saldo_transferencia);
            var saldoTotal = parseMontoCajaFactura(response.saldo_disponible);

            $('#retiro_apertura_id').val(response.apertura_id || apertura_id);

            $('#retiro_saldo_efectivo').val(saldoEfectivo.toFixed(2));
            $('#retiro_saldo_transferencia').val(saldoTransferencia.toFixed(2));
            $('#retiro_saldo_actual').val(saldoTotal.toFixed(2));

            $('#retiro_saldo_efectivo_text').html(formatoMonedaCajaFactura(saldoEfectivo));
            $('#retiro_saldo_transferencia_text').html(formatoMonedaCajaFactura(saldoTransferencia));
            $('#retiro_saldo_actual_text').html(formatoMonedaCajaFactura(saldoTotal));

            $('#retiro_max_efectivo_text').html(formatoMonedaCajaFactura(saldoEfectivo));
            $('#retiro_max_transferencia_text').html(formatoMonedaCajaFactura(saldoTransferencia));

            $('#retiro_monto_efectivo').attr('max', saldoEfectivo.toFixed(2));
            $('#retiro_monto_transferencia').attr('max', saldoTransferencia.toFixed(2));

            actualizarResumenRetiroCajaFactura();

            if (typeof callback === 'function') {
                callback(response);
            }
        },
        error: function (xhr) {
                        showNotify('error', 'Error', 'Error de comunicación al obtener el saldo disponible.');
            $('#modalRetiroCaja').modal('hide');
        }
    });
}

function actualizarResumenRetiroCajaFactura() {
    var saldoEfectivo = parseMontoCajaFactura($('#retiro_saldo_efectivo').val());
    var saldoTransferencia = parseMontoCajaFactura($('#retiro_saldo_transferencia').val());

    var montoEfectivo = parseMontoCajaFactura($('#retiro_monto_efectivo').val());
    var montoTransferencia = parseMontoCajaFactura($('#retiro_monto_transferencia').val());

    var totalRetirar = montoEfectivo + montoTransferencia;

    var saldoFinalEfectivo = saldoEfectivo - montoEfectivo;
    var saldoFinalTransferencia = saldoTransferencia - montoTransferencia;

    if (saldoFinalEfectivo < 0) {
        saldoFinalEfectivo = 0;
    }

    if (saldoFinalTransferencia < 0) {
        saldoFinalTransferencia = 0;
    }

    var saldoFinalTotal = saldoFinalEfectivo + saldoFinalTransferencia;

    $('#retiro_monto').val(totalRetirar.toFixed(2));

    $('#retiro_saldo_final_efectivo').val(saldoFinalEfectivo.toFixed(2));
    $('#retiro_saldo_final_transferencia').val(saldoFinalTransferencia.toFixed(2));
    $('#retiro_saldo_final').val(saldoFinalTotal.toFixed(2));

    $('#retiro_total_retirar_text').html(formatoMonedaCajaFactura(totalRetirar));
    $('#retiro_saldo_final_efectivo_text').html(formatoMonedaCajaFactura(saldoFinalEfectivo));
    $('#retiro_saldo_final_transferencia_text').html(formatoMonedaCajaFactura(saldoFinalTransferencia));
    $('#retiro_saldo_final_text').html(formatoMonedaCajaFactura(saldoFinalTotal));
}

function validarRetiroCajaFactura(mostrarMensaje) {
    var saldoEfectivo = parseMontoCajaFactura($('#retiro_saldo_efectivo').val());
    var saldoTransferencia = parseMontoCajaFactura($('#retiro_saldo_transferencia').val());

    var montoEfectivo = parseMontoCajaFactura($('#retiro_monto_efectivo').val());
    var montoTransferencia = parseMontoCajaFactura($('#retiro_monto_transferencia').val());

    var categoria = parseInt($('#retiro_categoria_gastos_id').val() || 0);
    var errores = [];

    $('#retiro_box_efectivo').removeClass('retiro-input-error');
    $('#retiro_box_transferencia').removeClass('retiro-input-error');

    if (montoEfectivo < 0 || montoTransferencia < 0) {
        errores.push('Los montos no pueden ser negativos.');
    }

    if (montoEfectivo <= 0 && montoTransferencia <= 0) {
        errores.push('Ingrese un monto en efectivo, transferencia o ambos.');
    }

    if (montoEfectivo > saldoEfectivo) {
        errores.push('El retiro de efectivo no puede ser mayor al efectivo disponible.');
        $('#retiro_box_efectivo').addClass('retiro-input-error');
    }

    if (montoTransferencia > saldoTransferencia) {
        errores.push('El retiro de transferencia no puede ser mayor al saldo disponible por transferencia.');
        $('#retiro_box_transferencia').addClass('retiro-input-error');
    }

    if (categoria <= 0) {
        errores.push('Seleccione la categoría del retiro.');
    }

    actualizarResumenRetiroCajaFactura();

    if (errores.length > 0) {
        $('#btn_guardar_retiro_caja').prop('disabled', false);

        if (mostrarMensaje === true) {
            showNotify('error', 'Error', errores[0]);
        }

        return false;
    }

    $('#btn_guardar_retiro_caja').prop('disabled', false);
    return true;
}

$(document)
    .off('input.cajaFacturaRetiro change.cajaFacturaRetiro keyup.cajaFacturaRetiro', '#retiro_monto_efectivo, #retiro_monto_transferencia')
    .on('input.cajaFacturaRetiro change.cajaFacturaRetiro keyup.cajaFacturaRetiro', '#retiro_monto_efectivo, #retiro_monto_transferencia', function () {
        validarRetiroCajaFactura(false);
    });

$(document)
    .off('change.cajaFacturaRetiroCategoria', '#retiro_categoria_gastos_id')
    .on('change.cajaFacturaRetiroCategoria', '#retiro_categoria_gastos_id', function () {
        validarRetiroCajaFactura(false);
    });

$(document)
    .off('click.validacionRetiroCajaFactura', '#btn_guardar_retiro_caja')
    .on('click.validacionRetiroCajaFactura', '#btn_guardar_retiro_caja', function (e) {
        if (!validarRetiroCajaFactura(true)) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return false;
        }

        return true;
    });

$(document)
    .off('submit.validacionRetiroCajaFactura', '#formRetiroCaja')
    .on('submit.validacionRetiroCajaFactura', '#formRetiroCaja', function (e) {
        if (!validarRetiroCajaFactura(true)) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return false;
        }

        return true;
    });

/* =========================================================
   FIN - ABRIR RETIRO DE CAJA DESDE FACTURACIÓN
   ========================================================= */

/* =========================================================
   INICIO - CUADRE DEL DÍA DESDE FACTURACIÓN
   ---------------------------------------------------------
   ESTE BLOQUE VA EN EL JS DE FACTURACIÓN.

   ¿Qué hace?
   1. Agrega el botón "Cuadre del día" al dropdown de acciones
      de la tabla #dataTableCajaFactura.
   2. Abre el modal público #modalCuadreDiaCaja.
   3. Consulta core/caja/getCuadreDiaCaja.php.
   4. Envía solo_mi_caja=1 y origen=facturacion para que respete
      la caja del usuario desde facturación.
   5. Usa directamente showNotify(), no crea otro método de notificación.
   6. No modifica HTML ni CSS.

   REQUISITOS:
   - El modal #modalCuadreDiaCaja ya debe estar cargado en la vista.
   - Deben existir los IDs del modal:
     cd_total_cobrado, cd_inversion_reposicion, cd_gastos_total,
     cd_total_final_esperado, cd_tabla_gastos, cd_tabla_inversiones, etc.
   ========================================================= */


/* =========================================================
   HELPERS DEL CUADRE DESDE FACTURACIÓN
   ========================================================= */

   function parseMontoCuadreCajaFactura(valor) {
    if (typeof parseMontoCajaFactura === 'function') {
        return parseMontoCajaFactura(valor);
    }

    if (typeof parseMonto === 'function') {
        return parseMonto(valor);
    }

    if (typeof valor === 'string') {
        valor = valor.replace(/L\./g, '').replace(/,/g, '').trim();
    }

    valor = parseFloat(valor || 0);
    return isNaN(valor) ? 0 : valor;
}

function formatoMonedaCuadreCajaFactura(valor) {
    if (typeof formatoMonedaCajaFactura === 'function') {
        return formatoMonedaCajaFactura(valor);
    }

    if (typeof formatoMoneda === 'function') {
        return formatoMoneda(valor);
    }

    valor = parseMontoCuadreCajaFactura(valor);

    return 'L. ' + valor.toLocaleString('es-HN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function setTextoCuadreDiaFactura(selector, valor) {
    if ($(selector).length === 0) {
        return;
    }

    $(selector).html(formatoMonedaCuadreCajaFactura(valor));
}

function escaparTextoCuadreDiaFactura(texto) {
    return $('<div>').text(texto || '').html();
}

function obtenerFechasCuadreCajaFactura() {
    var fechai = $('#fecha_caja_factura_i').val();
    var fechaf = $('#fecha_caja_factura_f').val();

    if (!fechai) {
        fechai = new Date().toISOString().split('T')[0];
        $('#fecha_caja_factura_i').val(fechai);
    }

    if (!fechaf) {
        fechaf = fechai;
        $('#fecha_caja_factura_f').val(fechaf);
    }

    return {
        fechai: fechai,
        fechaf: fechaf
    };
}

/* =========================================================
   AGREGA EL BOTÓN "CUADRE DEL DÍA" EN EL DROPDOWN
   ---------------------------------------------------------
   No se toca la función cargarCajaFactura().
   Como no querés modificar el render original, este método
   inserta el botón después de "Ver ganancia".
   ========================================================= */

function agregarBotonCuadreDiaCajaFactura() {
    $('#dataTableCajaFactura .acciones-menu').each(function () {
        var $menu = $(this);

        if ($menu.find('.btn-cf-cuadre-dia').length > 0) {
            return;
        }

        var botonCuadre = ''
            + '<button type="button" class="dropdown-item accion-item accion-cuadre-dia btn-cf-cuadre-dia">'
            + '    <span class="accion-icon accion-icon-success">'
            + '        <i class="fas fa-balance-scale"></i>'
            + '    </span>'
            + '    <span class="accion-label">Cuadre del día</span>'
            + '</button>';

        var $botonGanancia = $menu.find('.btn-cf-ganancia').last();

        if ($botonGanancia.length > 0) {
            $botonGanancia.after(botonCuadre);
        } else {
            $menu.append(botonCuadre);
        }
    });
}

/* =========================================================
   CARGAR CUADRE DEL DÍA DESDE FACTURACIÓN
   ---------------------------------------------------------
   modo = 'caja'     => consulta una apertura específica.
   modo = 'periodo'  => consulta por rango de fechas.
   ========================================================= */

function cargarCuadreDiaCajaFactura(apertura_id, modo) {
    apertura_id = parseInt(apertura_id || 0);

    var fechas = obtenerFechasCuadreCajaFactura();
    var fechai = fechas.fechai;
    var fechaf = fechas.fechaf;

    if (!modo) {
        modo = $('#modalCuadreDiaCaja').data('modo') || 'periodo';
    }

    if (modo === 'caja' && apertura_id <= 0) {
        showNotify('error', 'Error', 'No se recibió una apertura válida.');
        return;
    }

    if (modo === 'periodo') {
        if (fechai === '' || fechaf === '') {
            showNotify('error', 'Error', 'Debe seleccionar fecha inicial y fecha final.');
            return;
        }
    }

    if ($('#modalCuadreDiaCaja').length === 0) {
        showNotify('error', 'Error', 'No existe el modal #modalCuadreDiaCaja en esta vista.');
        return;
    }

    $('#modalCuadreDiaCaja').data('modo', modo);
    $('#modalCuadreDiaCaja').data('apertura_id', apertura_id);

    if (modo === 'periodo') {
        $('#cd_contexto_caja').html('Desde ' + fechai + ' hasta ' + fechaf);
    } else {
        $('#cd_contexto_caja').html('Apertura de caja #' + apertura_id);
    }

    setTextoCuadreDiaFactura('#cd_total_cobrado', 0);
    setTextoCuadreDiaFactura('#cd_inversion_reposicion', 0);
    setTextoCuadreDiaFactura('#cd_gastos_total', 0);
    setTextoCuadreDiaFactura('#cd_total_final_esperado', 0);
    setTextoCuadreDiaFactura('#cd_total_final_esperado_tabla', 0);
    setTextoCuadreDiaFactura('#cd_isv_factura_normal_sar', 0);
    setTextoCuadreDiaFactura('#cd_isv_proforma_informativo', 0);
    setTextoCuadreDiaFactura('#cd_isv_total_detalle', 0);

    $('#cd_tabla_gastos tbody').html(
        '<tr><td colspan="3" class="text-center text-muted">Cargando.</td></tr>'
    );

    $('#cd_tabla_inversiones tbody').html(
        '<tr><td colspan="3" class="text-center text-muted">Cargando.</td></tr>'
    );

    if (typeof aplicarModalEstaticoCajaFactura === 'function') {
        aplicarModalEstaticoCajaFactura('#modalCuadreDiaCaja');
    }

    $('#modalCuadreDiaCaja').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });

    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/caja/getCuadreDiaCaja.php',
        dataType: 'json',
        data: {
            apertura_id: apertura_id,
            modo: modo,
            fechai: fechai,
            fechaf: fechaf,
            solo_mi_caja: 1,
            origen: 'facturacion'
        },
        success: function (response) {
            if (!response || !response.success) {
                                showNotify(
                    'error',
                    'Error',
                    response && response.message ? response.message : 'No se pudo cargar el cuadre del día.'
                );
                return;
            }

            var resumen = response.resumen || {};
            var gastos = response.gastos || [];
            var inversiones = response.inversiones || [];

            renderCuadreDiaCajaFactura(resumen, gastos, inversiones);

            $('#modalCuadreDiaCaja').modal('handleUpdate');
        },
        error: function (xhr) {
                        showNotify('error', 'Error', 'Error de comunicación al cargar el cuadre del día.');
        }
    });
}

function refrescarCuadreDiaCajaFactura() {
    var apertura_id = parseInt($('#modalCuadreDiaCaja').data('apertura_id') || 0);
    var modo = $('#modalCuadreDiaCaja').data('modo') || 'periodo';

    cargarCuadreDiaCajaFactura(apertura_id, modo);
}

/* =========================================================
   RENDER DEL RESUMEN DEL CUADRE
   ---------------------------------------------------------
   OJO:
   - La tarjeta principal "Inversión / reposición" muestra el costo
     de productos vendidos o inversión sugerida.
   - En la fórmula del efectivo solo se resta inversión manual en efectivo
     si realmente se retiró de caja.
   ========================================================= */

   function renderCuadreDiaCajaFactura(resumen, gastos, inversiones) {
    resumen = resumen || {};
    gastos = gastos || [];
    inversiones = inversiones || [];

    var efectivo = parseMontoCuadreCajaFactura(resumen.efectivo || 0);
    var transferencia = parseMontoCuadreCajaFactura(resumen.transferencia || 0);
    var tarjeta = parseMontoCuadreCajaFactura(resumen.tarjeta || 0);
    var cheque = parseMontoCuadreCajaFactura(resumen.cheque || 0);
    var montoApertura = parseMontoCuadreCajaFactura(resumen.monto_apertura || 0);

    var inversionReposicion = parseMontoCuadreCajaFactura(resumen.inversion_reposicion || 0);
    var inversionManualRegistrada = parseMontoCuadreCajaFactura(resumen.inversion_manual_registrada || 0);
    var inversionMostrar = inversionReposicion > 0 ? inversionReposicion : inversionManualRegistrada;

    var gastosTotal = parseMontoCuadreCajaFactura(resumen.gastos_total || 0);

    var efectivoEsperado = parseMontoCuadreCajaFactura(resumen.efectivo_esperado || 0);
    var transferenciaEsperada = parseMontoCuadreCajaFactura(resumen.transferencia_esperada || 0);
    var tarjetaEsperada = parseMontoCuadreCajaFactura(resumen.tarjeta_esperada || 0);
    var chequeEsperado = parseMontoCuadreCajaFactura(resumen.cheque_esperado || 0);
    var totalFinalEsperado = parseMontoCuadreCajaFactura(resumen.total_final_esperado || 0);

    var isvFacturaNormalSar = parseMontoCuadreCajaFactura(
        resumen.isv_factura_normal_sar !== undefined
            ? resumen.isv_factura_normal_sar
            : resumen.isv_sar_factura_normal || 0
    );

    var isvProformaInformativo = parseMontoCuadreCajaFactura(
        resumen.isv_proforma_informativo !== undefined
            ? resumen.isv_proforma_informativo
            : resumen.isv_proforma || 0
    );

    var isvTotalDetalle = parseMontoCuadreCajaFactura(resumen.isv_total_detalle || 0);

    var inversionManualEfectivo = parseMontoCuadreCajaFactura(resumen.inversion_manual_efectivo || 0);
    var gastosEfectivo = parseMontoCuadreCajaFactura(resumen.gastos_efectivo || 0);

    setTextoCuadreDiaFactura('#cd_total_cobrado', resumen.total_cobrado || 0);
    setTextoCuadreDiaFactura('#cd_inversion_reposicion', inversionMostrar);
    setTextoCuadreDiaFactura('#cd_gastos_total', gastosTotal);
    setTextoCuadreDiaFactura('#cd_total_final_esperado', totalFinalEsperado);
    setTextoCuadreDiaFactura('#cd_total_final_esperado_tabla', totalFinalEsperado);

    setTextoCuadreDiaFactura('#cd_isv_factura_normal_sar', isvFacturaNormalSar);
    setTextoCuadreDiaFactura('#cd_isv_proforma_informativo', isvProformaInformativo);
    setTextoCuadreDiaFactura('#cd_isv_total_detalle', isvTotalDetalle);

    setTextoCuadreDiaFactura('#cd_efectivo', efectivo);
    setTextoCuadreDiaFactura('#cd_transferencia', transferencia);
    setTextoCuadreDiaFactura('#cd_tarjeta', tarjeta);
    setTextoCuadreDiaFactura('#cd_cheque', cheque);
    setTextoCuadreDiaFactura('#cd_monto_apertura', montoApertura);

    setTextoCuadreDiaFactura('#cd_efectivo_esperado', efectivoEsperado);
    setTextoCuadreDiaFactura('#cd_transferencia_esperada', transferenciaEsperada);
    setTextoCuadreDiaFactura('#cd_tarjeta_esperada', tarjetaEsperada);
    setTextoCuadreDiaFactura('#cd_cheque_esperado', chequeEsperado);

    setTextoCuadreDiaFactura('#cd_formula_efectivo', efectivo);
    setTextoCuadreDiaFactura('#cd_formula_apertura', montoApertura);
    setTextoCuadreDiaFactura('#cd_formula_inversion', inversionManualEfectivo);
    setTextoCuadreDiaFactura('#cd_formula_gastos_efectivo', gastosEfectivo);
    setTextoCuadreDiaFactura('#cd_formula_resultado', efectivoEsperado);

    renderTablaGastosCuadreDiaCajaFactura(gastos);
    renderTablaInversionesCuadreDiaCajaFactura(inversiones, inversionReposicion);
}

/* =========================================================
   TABLA DE GASTOS / RETIROS
   ========================================================= */

function renderTablaGastosCuadreDiaCajaFactura(gastos) {
    var html = '';

    if (!gastos || gastos.length === 0) {
        html = '<tr><td colspan="3" class="text-center text-muted">No hay gastos/retiros registrados.</td></tr>';
        $('#cd_tabla_gastos tbody').html(html);
        return;
    }

    gastos.forEach(function (item) {
        html += ''
            + '<tr>'
            + '    <td>' + escaparTextoCuadreDiaFactura(item.tipo || '') + '</td>'
            + '    <td>' + escaparTextoCuadreDiaFactura(item.cuenta || '') + '</td>'
            + '    <td class="text-right font-weight-bold">' + formatoMonedaCuadreCajaFactura(item.monto || 0) + '</td>'
            + '</tr>';
    });

    $('#cd_tabla_gastos tbody').html(html);
}

/* =========================================================
   TABLA DE INVERSIÓN / REPOSICIÓN
   ========================================================= */

function renderTablaInversionesCuadreDiaCajaFactura(inversiones, inversionReposicion) {
    var html = '';

    if (!inversiones || inversiones.length === 0) {
        if (parseMontoCuadreCajaFactura(inversionReposicion) > 0) {
            html = ''
                + '<tr>'
                + '    <td colspan="3" class="text-center text-muted">'
                + '        No hay inversión manual registrada. Se muestra el costo de productos vendidos como inversión/reposición sugerida.'
                + '    </td>'
                + '</tr>';
        } else {
            html = '<tr><td colspan="3" class="text-center text-muted">No hay inversión/reposición registrada.</td></tr>';
        }

        $('#cd_tabla_inversiones tbody').html(html);
        return;
    }

    inversiones.forEach(function (item) {
        html += ''
            + '<tr>'
            + '    <td>' + escaparTextoCuadreDiaFactura(item.tipo || '') + '</td>'
            + '    <td>' + escaparTextoCuadreDiaFactura(item.cuenta || '') + '</td>'
            + '    <td class="text-right font-weight-bold">' + formatoMonedaCuadreCajaFactura(item.monto || 0) + '</td>'
            + '</tr>';
    });

    $('#cd_tabla_inversiones tbody').html(html);
}

/* =========================================================
   IMPRIMIR / TICKET DEL CUADRE
   ========================================================= */

function imprimirCuadreDiaCajaFactura() {
    var contenido = document.getElementById('cd_ticket_area');

    if (!contenido) {
        showNotify('error', 'Error', 'No se encontró el área del ticket del cuadre.');
        return;
    }

    var ventana = window.open('', '_blank', 'width=900,height=700');

    if (!ventana) {
        showNotify('error', 'Error', 'El navegador bloqueó la ventana de impresión.');
        return;
    }

    ventana.document.open();
    ventana.document.write(
        '<html>' +
            '<head>' +
                '<title>Cuadre del día</title>' +
                '<style>' +
                    'body{font-family:Arial,sans-serif;font-size:13px;color:#111827;padding:20px;}' +
                    '.card{border:1px solid #ddd;margin-bottom:12px;}' +
                    '.card-body{padding:12px;}' +
                    '.card-header{padding:10px 12px;border-bottom:1px solid #ddd;font-weight:bold;}' +
                    '.row{display:flex;flex-wrap:wrap;margin:0 -6px;}' +
                    '[class*="col-"]{box-sizing:border-box;padding:0 6px;}' +
                    '.col-lg-3,.col-md-6{width:25%;}' +
                    '.col-lg-6{width:50%;}' +
                    '.col-lg-12{width:100%;}' +
                    '.mb-3{margin-bottom:12px;}' +
                    '.table{width:100%;border-collapse:collapse;}' +
                    '.table th,.table td{border-bottom:1px solid #ddd;padding:6px;}' +
                    '.text-right{text-align:right;}' +
                    '.text-center{text-align:center;}' +
                    '.font-weight-bold{font-weight:bold;}' +
                    '.text-success{color:#16a34a;}' +
                    '.text-danger{color:#dc2626;}' +
                    '.text-warning{color:#d97706;}' +
                    '.text-primary{color:#2563eb;}' +
                    '.text-muted{color:#6b7280;}' +
                    '.alert{border:1px solid #bfdbfe;background:#eff6ff;padding:10px;margin-bottom:12px;}' +
                    'button,.modal-footer{display:none!important;}' +
                    '@media print{body{padding:0;} .card{break-inside:avoid;}}' +
                '</style>' +
            '</head>' +
            '<body>' +
                contenido.innerHTML +
            '</body>' +
        '</html>'
    );
    ventana.document.close();

    ambito.timeout(function () {
        ventana.focus();
        ventana.print();
    }, 400);
}

/* =========================================================
   EVENTOS DEL CUADRE DESDE FACTURACIÓN
   ========================================================= */

if (!__eventosCuadreCajaFacturaRegistrados) {
    __eventosCuadreCajaFacturaRegistrados = true;

    ambito.escuchar(document, 'click', function (e) {
        var boton = e.target.closest('#dataTableCajaFactura .btn-cf-cuadre-dia');

        if (!boton) {
            return;
        }

        e.preventDefault();
        e.stopPropagation();

        if (typeof ocultarMenuAccionesCajaFactura === 'function') {
            ocultarMenuAccionesCajaFactura(boton);
        }

        var data = null;

        if (typeof obtenerFilaCajaFacturaPorBoton === 'function') {
            data = obtenerFilaCajaFacturaPorBoton(boton);
        } else if ($.fn.DataTable.isDataTable('#dataTableCajaFactura')) {
            var $tr = $(boton).closest('tr');

            if ($tr.hasClass('child')) {
                $tr = $tr.prev();
            }

            data = $('#dataTableCajaFactura').DataTable().row($tr).data();
        }

        if (!data || !data.apertura_id) {
            showNotify('error', 'Error', 'No se encontró la apertura de caja.');
            return;
        }

        cargarCuadreDiaCajaFactura(data.apertura_id, 'caja');
    }, true);

    $(document)
        .off('click.cuadreCajaFacturaActualizar', '#btnActualizarCuadreDia')
        .on('click.cuadreCajaFacturaActualizar', '#btnActualizarCuadreDia', function () {
            refrescarCuadreDiaCajaFactura();
        });

    $(document)
        .off('click.cuadreCajaFacturaImprimir', '#btnImprimirCuadreDia')
        .on('click.cuadreCajaFacturaImprimir', '#btnImprimirCuadreDia', function () {
            imprimirCuadreDiaCajaFactura();
        });

    $(document)
        .off('click.cuadreCajaFacturaPeriodo', '#btnCuadreDia')
        .on('click.cuadreCajaFacturaPeriodo', '#btnCuadreDia', function () {
            cargarCuadreDiaCajaFactura(0, 'periodo');
        });

    $(document)
        .off('draw.dt.cuadreCajaFactura', '#dataTableCajaFactura')
        .on('draw.dt.cuadreCajaFactura', '#dataTableCajaFactura', function () {
            agregarBotonCuadreDiaCajaFactura();
        });

    $(document)
        .off('shown.bs.modal.cuadreCajaFactura', '#modalCajaFactura')
        .on('shown.bs.modal.cuadreCajaFactura', '#modalCajaFactura', function () {
            ambito.timeout(function () {
                agregarBotonCuadreDiaCajaFactura();
            }, 250);
        });

    $(document)
        .off('show.bs.modal.cuadreCajaFacturaEstatico', '#modalCuadreDiaCaja')
        .on('show.bs.modal.cuadreCajaFacturaEstatico', '#modalCuadreDiaCaja', function () {
            if (typeof aplicarModalEstaticoCajaFactura === 'function') {
                aplicarModalEstaticoCajaFactura('#modalCuadreDiaCaja');
            }
        });

    $(document).ajaxComplete(function (event, xhr, settings) {
        var url = '';

        if (settings && settings.url) {
            url = String(settings.url).toLowerCase();
        }

        if (
            $('#modalCuadreDiaCaja').hasClass('show') &&
            (
                url.indexOf('addretirocaja') !== -1 ||
                url.indexOf('registrarretirocaja') !== -1 ||
                url.indexOf('guardarretir') !== -1 ||
                url.indexOf('guardar_retiro') !== -1 ||
                url.indexOf('reintegrarretirocaja') !== -1
            )
        ) {
            ambito.timeout(function () {
                refrescarCuadreDiaCajaFactura();
            }, 400);
        }
    });
}

/* =========================================================
   INTENTO INICIAL
   ---------------------------------------------------------
   Por si la tabla ya está dibujada cuando este bloque carga.
   ========================================================= */

ambito.timeout(function () {
    agregarBotonCuadreDiaCajaFactura();
}, 600);

/* =========================================================
   FIN - CUADRE DEL DÍA DESDE FACTURACIÓN
   ========================================================= */

/* =========================================================
   INICIO - CERRAR CAJA DESDE FACTURACIÓN
   Este bloque pertenece a FACTURAS.

   Funciona igual que el módulo Caja:
   1. Llama core/editarCajas.php.
   2. Llena #formAperturaCaja.
   3. Cambia el formulario a modo Cerrar Caja.
   4. Abre #modal_apertura_caja.
   5. El cierre real lo hace el submit normal del formulario.
   ========================================================= */

function cerrarCajaDesdeFactura(data) {
    if (!data || !data.apertura_id) {
        showNotify('error', 'Apertura no encontrada', 'No se encontró la apertura de caja.');
        return;
    }

    if (!esCajaActivaFactura(data)) {
        showNotify('error', 'Caja cerrada', 'La caja seleccionada ya está cerrada.');
        return;
    }

    if ($('#formAperturaCaja').length === 0) {
        showNotify('error', 'Formulario no encontrado', 'No se encontró el formulario de apertura/cierre de caja en esta vista.');
        return;
    }

    if ($('#modal_apertura_caja').length === 0) {
        showNotify('error', 'Modal no encontrado', 'No se encontró el modal de apertura/cierre de caja en esta vista.');
        return;
    }

    prepararFormularioCierreCajaDesdeFactura(data);
}

function prepararFormularioCierreCajaDesdeFactura(data) {
    var url = '<?php echo SERVERURL;?>core/editarCajas.php';

    $('#formAperturaCaja #apertura_id').val(data.apertura_id);

    $.ajax({
        type: 'POST',
        url: url,
        data: $('#formAperturaCaja').serialize(),
        dataType: 'text',
        success: function (registro) {
            var valores = null;

            try {
                valores = eval(registro);
            } catch (e) {
                                showNotify('error', 'Respuesta inválida', 'No se pudo leer la información de la caja.');
                return;
            }

            if (!valores || valores.length < 4) {
                                showNotify('error', 'Datos incompletos', 'No se recibieron los datos necesarios para cerrar la caja.');
                return;
            }

            $('#formAperturaCaja').attr({
                'data-form': 'update',
                'action': '<?php echo SERVERURL;?>ajax/addCierreCajaAjax.php'
            });

            $('#formAperturaCaja')[0].reset();

            if ($('#open_caja').length > 0) {
                $('#open_caja').hide();
            }

            if ($('#close_caja').length > 0) {
                $('#close_caja').show();
            }

            $('#formAperturaCaja #apertura_id').val(data.apertura_id);
            $('#formAperturaCaja #usuario_apertura').val(valores[0]);
            $('#formAperturaCaja #monto_apertura').val(valores[1]);
            $('#formAperturaCaja #fecha_apertura').val(valores[2]);
            $('#formAperturaCaja #colaboradores_id_apertura').val(valores[3]);

            $('#formAperturaCaja #usuario_apertura').attr('readonly', true);
            $('#formAperturaCaja #monto_apertura').attr('readonly', true);
            $('#formAperturaCaja #fecha_apertura').attr('readonly', true);

            $('#formAperturaCaja #proceso_aperturaCaja').val('Cerrar Caja');

            $('#modal_apertura_caja')
                .off('hidden.bs.modal.cajaFacturaCierre')
                .on('hidden.bs.modal.cajaFacturaCierre', function () {
                    if (typeof cargarCajaFactura === 'function') {
                        cargarCajaFactura();
                    }

                    if (typeof validarAperturaCajaUsuario === 'function') {
                        validarAperturaCajaUsuario();
                    }

                    if (typeof getCajero === 'function') {
                        getCajero();
                    }

                    if (typeof listar_registro_cajas === 'function') {
                        listar_registro_cajas();
                    }
                });

            aplicarModalEstaticoCajaFactura('#modal_apertura_caja');

            $('#modal_apertura_caja').modal({
                show: true,
                keyboard: false,
                backdrop: 'static'
            });
        },
        error: function (xhr) {
                        showNotify('error', 'Error de comunicación', 'No se pudo obtener la información de la caja para cerrar.');
        }
    });
}

/* =========================================================
   FIN - CERRAR CAJA DESDE FACTURACIÓN
   ========================================================= */


/* =========================================================
   INICIO - CARGAR DETALLE RETIROS CAJA
   ========================================================= */

function cargarDetalleRetirosCaja(apertura_id, modo) {
    apertura_id = parseInt(apertura_id || 0);

    var fechas = obtenerFechasCajaFacturacion();
    var fechai = fechas.fechai;
    var fechaf = fechas.fechaf;

    if (!modo) {
        modo = $('#modalDetalleRetirosCaja').data('modo') || 'caja';
    }

    if (modo === 'caja' && apertura_id <= 0) {
        showNotify('error', 'Apertura inválida', 'No se recibió una apertura válida.');
        return;
    }

    if (modo === 'periodo') {
        if (fechai === '' || fechaf === '') {
            showNotify('error', 'Fechas requeridas', 'Debe seleccionar fecha inicial y fecha final.');
            return;
        }
    }

    if ($('#modalDetalleRetirosCaja').length === 0) {
        showNotify('error', 'Modal no encontrado', 'No existe el modal modalDetalleRetirosCaja en esta vista.');
        return;
    }

    $('#dr_apertura_id').val(apertura_id);
    $('#modalDetalleRetirosCaja').data('modo', modo);
    $('#modalDetalleRetirosCaja').data('apertura_id', apertura_id);

    if (modo === 'periodo') {
        $('#dr_contexto_caja').html('Desde ' + fechai + ' hasta ' + fechaf);
    } else {
        $('#dr_contexto_caja').html('Apertura de caja #' + apertura_id);
    }

    $('#dr_total_retiros').html('Cargando...');
    $('#dr_estado_caja').html('Cargando...');
    $('#dr_accion_permitida').html('Cargando...');

    if ($.fn.DataTable.isDataTable('#dataTableDetalleRetirosCaja')) {
        $('#dataTableDetalleRetirosCaja').DataTable().clear().destroy();
    }

    construirHeaderFooterDetalleRetirosCaja();

    aplicarModalEstaticoCajaFactura('#modalDetalleRetirosCaja');

    $('#modalDetalleRetirosCaja').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });

    ambito.timeout(function () {
        $.ajax({
            type: 'POST',
            url: '<?php echo SERVERURL;?>core/caja/getRetirosCaja.php',
            dataType: 'json',
            data: {
                apertura_id: apertura_id,
                modo: modo,
                fechai: fechai,
                fechaf: fechaf,
                solo_mi_caja: 1,
                origen: 'facturacion'
            },
            success: function (response) {
                if (!response || !response.success) {
                                        showNotify('error', 'No se pudo cargar', response && response.message ? response.message : 'No se pudo cargar el detalle de retiros.');
                    return;
                }

                var resumen = response.resumen || {};
                var detalles = response.data || [];

                $('#dr_total_retiros').html(formatoMoneda(resumen.total_retiros || 0));

                if (modo === 'periodo') {
                    $('#dr_estado_caja').html('<span class="badge badge-info">Período</span>');
                    $('#dr_accion_permitida').html('<span class="badge badge-warning">Depende de cada caja</span>');
                } else {
                    if (parseInt(resumen.estado_caja || 0) === 1) {
                        $('#dr_estado_caja').html('<span class="badge badge-success">Abierta</span>');
                        $('#dr_accion_permitida').html('<span class="badge badge-success">Puede reintegrar</span>');
                    } else {
                        $('#dr_estado_caja').html('<span class="badge badge-secondary">Cerrada</span>');
                        $('#dr_accion_permitida').html('<span class="badge badge-danger">No puede reintegrar</span>');
                    }
                }

                cargarTablaDetalleRetirosCaja(detalles);
                $('#modalDetalleRetirosCaja').modal('handleUpdate');
            },
            error: function (xhr) {
                                showNotify('error', 'Error de comunicación', 'Error de comunicación al cargar los retiros de caja.');
            }
        });
    }, 150);
}

function refrescarDetalleRetirosCaja() {
    var apertura_id = parseInt($('#modalDetalleRetirosCaja').data('apertura_id') || $('#dr_apertura_id').val() || 0);
    var modo = $('#modalDetalleRetirosCaja').data('modo') || 'caja';

    cargarDetalleRetirosCaja(apertura_id, modo);
}

/* =========================================================
   FIN - CARGAR DETALLE RETIROS CAJA
   ========================================================= */


/* =========================================================
   INICIO - DATATABLE DETALLE RETIROS CAJA
   ========================================================= */

function construirHeaderFooterDetalleRetirosCaja() {
    var $tabla = $('#dataTableDetalleRetirosCaja');

    $tabla.empty();

    $tabla.append(
        '<thead>' +
            '<tr>' +
                '<th>Acciones</th>' +
                '<th>Caja</th>' +
                '<th>Fecha</th>' +
                '<th>Motivo</th>' +
                '<th>Observación</th>' +
                '<th>Cuenta</th>' +
                '<th>Egreso</th>' +
                '<th>Monto</th>' +
                '<th>Estado</th>' +
                '<th>Registrado</th>' +
            '</tr>' +
        '</thead>' +
        '<tfoot>' +
            '<tr>' +
                '<th colspan="7" class="text-right">Total activo:</th>' +
                '<th id="dr_footer_total">L. 0.00</th>' +
                '<th colspan="2"></th>' +
            '</tr>' +
        '</tfoot>'
    );
}

function cargarTablaDetalleRetirosCaja(detalles) {
    if ($.fn.DataTable.isDataTable('#dataTableDetalleRetirosCaja')) {
        $('#dataTableDetalleRetirosCaja').DataTable().clear().destroy();
    }

    construirHeaderFooterDetalleRetirosCaja();

    $('#dataTableDetalleRetirosCaja').DataTable({
        destroy: true,
        autoWidth: false,
        data: detalles,
        columns: [
            {
                data: null,
                orderable: false,
                searchable: false,
                className: 'text-center text-nowrap',
                render: function (data, type, row) {
                    if (type !== 'display') {
                        return '';
                    }

                    if (parseInt(row.puede_reintegrar || 0) === 1) {
                        return '' +
                            '<button type="button" class="btn btn-sm btn-success btn-reintegrar-retiro" ' +
                                'data-caja-retiros-id="' + row.caja_retiros_id + '" ' +
                                'data-apertura-id="' + row.apertura_id + '" ' +
                                'data-monto="' + row.monto + '">' +
                                '<i class="fas fa-undo-alt"></i> Reintegrar' +
                            '</button>';
                    }

                    return '<span class="badge badge-secondary">No disponible</span>';
                }
            },
            {
                data: 'apertura_id',
                className: 'text-center text-nowrap',
                render: function (data, type, row) {
                    if (type !== 'display') {
                        return data;
                    }

                    var estadoCaja = parseInt(row.estado_caja || 0) === 1
                        ? '<span class="badge badge-success ml-1">Abierta</span>'
                        : '<span class="badge badge-secondary ml-1">Cerrada</span>';

                    return '#' + data + ' ' + estadoCaja;
                }
            },
            { data: 'fecha' },
            { data: 'motivo' },
            { data: 'observacion' },
            { data: 'cuenta' },
            { data: 'factura_egreso' },
            {
                data: 'monto',
                render: function (data, type) {
                    return type === 'display' ? formatoMoneda(data) : parseMonto(data);
                }
            },
            {
                data: 'estado_label',
                className: 'text-center',
                render: function (data, type, row) {
                    if (type !== 'display') {
                        return data;
                    }

                    if (parseInt(row.estado || 0) === 1) {
                        return '<span class="badge badge-success">Activo</span>';
                    }

                    return '<span class="badge badge-danger">Anulado</span>';
                }
            },
            { data: 'fecha_registro' }
        ],
        columnDefs: [
            {
                targets: [7],
                className: 'text-right text-nowrap'
            },
            {
                targets: [0, 1, 2, 6, 8, 9],
                className: 'text-center text-nowrap'
            }
        ],
        lengthMenu: lengthMenu,
        language: idioma_español,
        dom: dom,
        buttons: [
            {
                extend: 'excelHtml5',
                text: '<i class="fas fa-file-excel fa-lg"></i> Excel',
                titleAttr: 'Excel',
                title: 'Detalle de Retiros de Caja',
                className: 'btn btn-success'
            },
            {
                extend: 'pdf',
                text: '<i class="fas fa-file-pdf fa-lg"></i> PDF',
                titleAttr: 'PDF',
                orientation: 'landscape',
                title: 'Detalle de Retiros de Caja',
                className: 'btn btn-danger'
            }
        ],
        footerCallback: function () {
            var api = this.api();

            var total = api.rows({ page: 'current' }).data().reduce(function (acum, row) {
                if (parseInt(row.estado || 0) === 1) {
                    return acum + parseMonto(row.monto);
                }

                return acum;
            }, 0);

            $('#dr_footer_total').html('<span>' + formatoMoneda(total) + '</span>');
        },
        drawCallback: function () {
            $('.btn-reintegrar-retiro').off('click.cajaFacturaReintegro').on('click.cajaFacturaReintegro', function () {
                abrirModalReintegroRetiroCaja(
                    $(this).data('caja-retiros-id'),
                    $(this).data('apertura-id'),
                    $(this).data('monto')
                );
            });
        }
    });
}

/* =========================================================
   FIN - DATATABLE DETALLE RETIROS CAJA
   ========================================================= */


/* =========================================================
   INICIO - REINTEGRO DE RETIROS
   ========================================================= */

function abrirModalReintegroRetiroCaja(caja_retiros_id, apertura_id, monto) {
    caja_retiros_id = parseInt(caja_retiros_id || 0);
    apertura_id = parseInt(apertura_id || 0);
    monto = parseMonto(monto);

    if (caja_retiros_id <= 0 || apertura_id <= 0 || monto <= 0) {
        showNotify('error', 'Datos inválidos', 'No se pudo cargar la información del retiro.');
        return;
    }

    if ($('#modalReintegroRetiroCaja').length === 0 || $('#formReintegroRetiroCaja').length === 0) {
        showNotify('error', 'Modal no encontrado', 'No existe el modal de reintegro de retiro en esta vista.');
        return;
    }

    $('#formReintegroRetiroCaja')[0].reset();

    $('#reintegro_caja_retiros_id').val(caja_retiros_id);
    $('#reintegro_apertura_id').val(apertura_id);
    $('#reintegro_monto_actual').val(monto.toFixed(2));
    $('#reintegro_monto_actual_text').html(formatoMoneda(monto));

    $('#reintegro_monto')
        .attr('max', monto.toFixed(2))
        .val('')
        .prop('readonly', false)
        .prop('disabled', false);

    $('#modalReintegroRetiroCaja')
        .off('shown.bs.modal.cajaFactura')
        .on('shown.bs.modal.cajaFactura', function () {
            ambito.timeout(function () {
                $('#reintegro_monto').trigger('focus').select();
            }, 150);
        });

    aplicarModalEstaticoCajaFactura('#modalReintegroRetiroCaja');

    $('#modalReintegroRetiroCaja').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
}

$('#formReintegroRetiroCaja').off('submit.cajaFacturaReintegro').on('submit.cajaFacturaReintegro', function (e) {
    e.preventDefault();

    var montoActual = parseMonto($('#reintegro_monto_actual').val());
    var montoReintegro = parseMonto($('#reintegro_monto').val());

    if (montoReintegro <= 0) {
        showNotify('error', 'Monto inválido', 'Ingrese un monto válido para reintegrar.');
        return;
    }

    if (montoReintegro > montoActual) {
        showNotify('error', 'Monto inválido', 'El monto a reintegrar no puede ser mayor al retiro actual.');
        return;
    }

    $('#btnGuardarReintegroRetiroCaja').prop('disabled', true);

    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/caja/reintegrarRetiroCaja.php',
        dataType: 'json',
        data: $('#formReintegroRetiroCaja').serialize() + '&solo_mi_caja=1&origen=facturacion',
        success: function (response) {
            $('#btnGuardarReintegroRetiroCaja').prop('disabled', false);

            if (!response.success) {
                showNotify('error', 'No se pudo reintegrar', response.message || 'No se pudo realizar el reintegro.');
                return;
            }

            $('#modalReintegroRetiroCaja').modal('hide');

            showNotify('success', 'Reintegro registrado', response.message || 'Reintegro registrado correctamente.');

            refrescarDetalleRetirosCaja();

            if (typeof cargarCajaFactura === 'function') {
                cargarCajaFactura();
            }

            if (typeof validarAperturaCajaUsuario === 'function') {
                validarAperturaCajaUsuario();
            }

            if ($('#modalDesgloseGananciaCaja').hasClass('show')) {
                refrescarDesgloseGananciaCaja();
            }
        },
        error: function (xhr) {
            $('#btnGuardarReintegroRetiroCaja').prop('disabled', false);
                        showNotify('error', 'Error de comunicación', 'Error de comunicación al registrar el reintegro.');
        }
    });
});

/* =========================================================
   FIN - REINTEGRO DE RETIROS
   ========================================================= */


/* =========================================================
   INICIO - DESGLOSE GANANCIA CAJA
   ========================================================= */

 /* =========================================================
   INICIO - DESGLOSE GANANCIA CAJA
   ========================================================= */
function cargarDesgloseGananciaCaja(apertura_id, modo) {
    apertura_id = parseInt(apertura_id || 0);

    var fechas = obtenerFechasCajaFacturacion();
    var fechai = fechas.fechai;
    var fechaf = fechas.fechaf;

    if (!modo) {
        modo = 'caja';
    }

    if ($('#modalDesgloseGananciaCaja').length === 0) {
        showNotify('error', 'Modal no encontrado', 'No existe el modal de desglose de ganancia en esta vista.');
        return;
    }

    $('#dg_apertura_id').val(apertura_id);
    $('#dg_modo').val(modo);
    $('#modalDesgloseGananciaCaja').data('modo', modo);
    $('#modalDesgloseGananciaCaja').data('apertura_id', apertura_id);

    if (modo === 'periodo') {
        if (fechai === '' || fechaf === '') {
            showNotify('error', 'Fechas requeridas', 'Debe seleccionar fecha inicial y fecha final.');
            return;
        }
    }

    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/caja/getDesgloseGananciaCaja.php',
        dataType: 'json',
        data: {
            apertura_id: apertura_id,
            modo: modo,
            fechai: fechai,
            fechaf: fechaf,
            solo_mi_caja: 1,
            origen: 'facturacion'
        },
        beforeSend: function () {
            if (modo === 'periodo') {
                $('#titulo_modal_ganancia').html('Resumen de caja y ganancia del período');
                $('#dg_contexto_consulta').html('Desde ' + fechai + ' hasta ' + fechaf);
            } else {
                $('#titulo_modal_ganancia').html('Resumen de caja y ganancia');
                $('#dg_contexto_consulta').html('Apertura de caja #' + apertura_id);
            }

            $('#dg_total_vendido').html('Cargando...');
            $('#dg_pendiente_cobro').html('Cargando...');
            $('#dg_otros_ingresos').html('Cargando...');
            $('#dg_total_gastos').html('Cargando...');
            $('#dg_total_egresos_registrados').html('Cargando...');
            $('#dg_total_inversion_apartada').html('Cargando...');
            $('#dg_retiro_caja_pendiente').html('Cargando...');
            $('#dg_neto_disponible').html('Cargando...');
            $('#dg_neto_total_facturado').html('Cargando...');

            $('#dg_efectivo').html('Cargando...');
            $('#dg_transferencia').html('Cargando...');
            $('#dg_tarjeta').html('Cargando...');
            $('#dg_cheque').html('Cargando...');

            $('#dg_monto_apertura').html('Cargando...');
            $('#dg_efectivo_caja').html('Cargando...');
            $('#dg_retiro_caja_total').html('Cargando...');
            $('#dg_retiro_caja_convertido').html('Cargando...');
            $('#dg_efectivo_esperado_caja').html('Cargando...');

            $('#dg_total_vendido_detalle').html('Cargando...');
            $('#dg_costo_productos').html('Cargando...');
            $('#dg_costo_productos_2').html('Cargando...');
            $('#dg_ganancia_bruta').html('Cargando...');
            $('#dg_dinero_recomendado_guardar').html('Cargando...');
            $('#dg_dinero_despues_reponer').html('Cargando...');
            $('#dg_porcentaje_costo').html('0.00%');
            $('#dg_porcentaje_ganancia').html('0.00%');
            $('#dg_diferencia_conciliacion').html('Cargando...');

            $('#dg_isv_factura_normal_sar').html('Cargando...');
            $('#dg_isv_proforma_informativo').html('Cargando...');
            $('#dg_isv_total_detalle').html('Cargando...');
        },
        success: function (response) {
            if (!response || !response.success) {
                showNotify(
                    'error',
                    'Error',
                    response && response.message ? response.message : 'No se pudo cargar el desglose de ganancia.'
                );
                return;
            }

            var resumen = response.resumen || {};
            var detalles = response.detalles || [];

            var totalVendido = parseMonto(resumen.total_vendido || resumen.total_cobrado || 0);
            var totalCobrado = parseMonto(resumen.total_cobrado || totalVendido || 0);
            var pendienteCobro = parseMonto(resumen.pendiente_cobro || 0);

            if (pendienteCobro < 0.01 && pendienteCobro > -0.01) {
                pendienteCobro = 0;
            }

            var otrosIngresos = parseMonto(resumen.otros_ingresos || resumen.total_ingresos_registrados || 0);
            var totalGastos = parseMonto(resumen.total_gastos_reales || resumen.total_gastos || 0);
            var totalEgresosRegistrados = parseMonto(resumen.total_egresos_registrados || 0);
            var totalInversionApartada = parseMonto(resumen.total_inversion_apartada || resumen.egreso_inversion_apartada || 0);

            var retiroCajaPendiente = parseMonto(resumen.retiro_caja_pendiente || 0);
            var retiroCajaTotal = parseMonto(resumen.retiro_caja_total || resumen.retiro_caja || 0);
            var retiroCajaConvertido = parseMonto(resumen.retiro_caja_convertido_gasto || 0);

            var netoDisponible = parseMonto(resumen.neto_disponible || 0);
            var netoTotalFacturado = parseMonto(resumen.neto_total_facturado || 0);

            if (netoTotalFacturado === 0 && (netoDisponible > 0 || pendienteCobro > 0)) {
                netoTotalFacturado = netoDisponible + pendienteCobro;
            }

            var efectivo = parseMonto(resumen.efectivo || 0);
            var transferencia = parseMonto(resumen.transferencia || 0);
            var tarjeta = parseMonto(resumen.tarjeta || 0);
            var cheque = parseMonto(resumen.cheque || 0);

            var montoApertura = parseMonto(resumen.monto_apertura || 0);
            var efectivoEsperadoCaja = parseMonto(resumen.efectivo_esperado_caja || resumen.efectivo_esperado || 0);

            var costoProductos = parseMonto(resumen.costo_productos_vendidos || 0);
            var totalVendidoDetalle = parseMonto(resumen.total_vendido_detalle || resumen.venta_base_productos || 0);
            var gananciaBruta = parseMonto(resumen.ganancia_bruta || resumen.ganancia_productos || 0);

            var dineroRecomendadoGuardar = parseMonto(resumen.dinero_recomendado_guardar || costoProductos || 0);
            var dineroDespuesReponer = parseMonto(resumen.dinero_despues_reponer || 0);

            var porcentajeCosto = parseMonto(resumen.porcentaje_costo || 0);
            var porcentajeGanancia = parseMonto(resumen.porcentaje_ganancia || 0);
            var diferenciaConciliacion = parseMonto(resumen.diferencia_conciliacion || 0);

            var isvFacturaNormalSar = parseMonto(
                resumen.isv_factura_normal_sar !== undefined
                    ? resumen.isv_factura_normal_sar
                    : (
                        resumen.isv_sar_factura_normal !== undefined
                            ? resumen.isv_sar_factura_normal
                            : 0
                    )
            );

            var isvProformaInformativo = parseMonto(
                resumen.isv_proforma_informativo !== undefined
                    ? resumen.isv_proforma_informativo
                    : (
                        resumen.isv_proforma !== undefined
                            ? resumen.isv_proforma
                            : 0
                    )
            );

            var isvTotalDetalle = parseMonto(resumen.isv_total_detalle || 0);

            isvFacturaNormalSar = Math.round(isvFacturaNormalSar * 100) / 100;
            isvProformaInformativo = Math.round(isvProformaInformativo * 100) / 100;
            isvTotalDetalle = Math.round(isvTotalDetalle * 100) / 100;

            $('#dg_total_vendido').html(formatoMoneda(totalCobrado));
            $('#dg_pendiente_cobro').html(formatoMoneda(pendienteCobro));
            $('#dg_otros_ingresos').html(formatoMoneda(otrosIngresos));
            $('#dg_total_gastos').html(formatoMoneda(totalGastos));
            $('#dg_total_egresos_registrados').html(formatoMoneda(totalEgresosRegistrados));
            $('#dg_total_inversion_apartada').html(formatoMoneda(totalInversionApartada));
            $('#dg_retiro_caja_pendiente').html(formatoMoneda(retiroCajaPendiente));
            $('#dg_neto_disponible').html(formatoMoneda(netoDisponible));
            $('#dg_neto_total_facturado').html(formatoMoneda(netoTotalFacturado));

            $('#dg_efectivo').html(formatoMoneda(efectivo));
            $('#dg_transferencia').html(formatoMoneda(transferencia));
            $('#dg_tarjeta').html(formatoMoneda(tarjeta));
            $('#dg_cheque').html(formatoMoneda(cheque));

            $('#dg_monto_apertura').html(formatoMoneda(montoApertura));
            $('#dg_efectivo_caja').html(formatoMoneda(efectivo));
            $('#dg_retiro_caja_total').html(formatoMoneda(retiroCajaTotal));
            $('#dg_retiro_caja_convertido').html(formatoMoneda(retiroCajaConvertido));
            $('#dg_efectivo_esperado_caja').html(formatoMoneda(efectivoEsperadoCaja));

            $('#dg_total_vendido_detalle').html(formatoMoneda(totalVendidoDetalle));
            $('#dg_costo_productos').html(formatoMoneda(costoProductos));

            if ($('#dg_costo_productos_2').length > 0) {
                $('#dg_costo_productos_2').html(formatoMoneda(costoProductos));
            }

            $('#dg_ganancia_bruta').html(formatoMoneda(gananciaBruta));
            $('#dg_dinero_recomendado_guardar').html(formatoMoneda(dineroRecomendadoGuardar));

            if ($('#dg_dinero_despues_reponer').length > 0) {
                $('#dg_dinero_despues_reponer').html(formatoMoneda(dineroDespuesReponer));
            }

            $('#dg_porcentaje_costo').html(porcentajeCosto.toFixed(2) + '%');
            $('#dg_porcentaje_ganancia').html(porcentajeGanancia.toFixed(2) + '%');
            $('#dg_diferencia_conciliacion').html(formatoMoneda(diferenciaConciliacion));

            $('#dg_isv_factura_normal_sar').html(formatoMoneda(isvFacturaNormalSar));
            $('#dg_isv_proforma_informativo').html(formatoMoneda(isvProformaInformativo));
            $('#dg_isv_total_detalle').html(formatoMoneda(isvTotalDetalle));

            var textoRegla = '';

            if (pendienteCobro > 0) {
                textoRegla = 'Hay facturas pendientes de cobrar. Por eso el neto disponible puede ser menor que el total facturado.';
            } else if (totalInversionApartada > 0) {
                textoRegla = 'Hay egresos marcados como inversión/reposición. Salen de caja, pero no se cuentan como gasto real.';
            } else if (retiroCajaConvertido > 0) {
                textoRegla = 'Esta caja ya tiene retiros convertidos en gasto. Por eso no se restan doble en el neto.';
            } else {
                textoRegla = 'Los retiros pendientes todavía no son egreso. Por eso sí se restan del neto disponible.';
            }

            $('#dg_regla_retiros').html(textoRegla);

            cargarTablaDetalleGananciaCaja(detalles);

            if (typeof aplicarModalEstaticoCajaFactura === 'function') {
                aplicarModalEstaticoCajaFactura('#modalDesgloseGananciaCaja');
                aplicarModalEstaticoCajaFactura('#modalCuadreDiaCaja');
            }

            $('#modalDesgloseGananciaCaja').modal({
                show: true,
                keyboard: false,
                backdrop: 'static'
            });
        },
        error: function (xhr) {
                        showNotify('error', 'Error de comunicación', 'Error de comunicación al cargar el desglose de ganancia.');
        }
    });
}

function refrescarDesgloseGananciaCaja() {
    var apertura_id = parseInt($('#dg_apertura_id').val() || $('#modalDesgloseGananciaCaja').data('apertura_id') || 0);
    var modo = $('#dg_modo').val() || $('#modalDesgloseGananciaCaja').data('modo') || 'caja';

    cargarDesgloseGananciaCaja(apertura_id, modo);
}

/* =========================================================
   FIN - DESGLOSE GANANCIA CAJA
   ========================================================= */

function refrescarDesgloseGananciaCaja() {
    var apertura_id = parseInt($('#dg_apertura_id').val() || $('#modalDesgloseGananciaCaja').data('apertura_id') || 0);
    var modo = $('#dg_modo').val() || $('#modalDesgloseGananciaCaja').data('modo') || 'caja';

    cargarDesgloseGananciaCaja(apertura_id, modo);
}

/* =========================================================
   FIN - DESGLOSE GANANCIA CAJA
   ========================================================= */


/* =========================================================
   INICIO - DATATABLE DETALLE GANANCIA CAJA
   ========================================================= */

function construirHeaderFooterDetalleGananciaCaja() {
    var $tabla = $('#dataTableDetalleGananciaCaja');

    $tabla.empty();

    $tabla.append(
        '<thead>' +
            '<tr>' +
                '<th>Factura</th>' +
                '<th>Producto</th>' +
                '<th>Cantidad</th>' +
                '<th>Costo Unit.</th>' +
                '<th>Precio Venta</th>' +
                '<th>Total Costo</th>' +
                '<th>Total Venta</th>' +
                '<th>Ganancia</th>' +
            '</tr>' +
        '</thead>' +
        '<tfoot>' +
            '<tr>' +
                '<th colspan="5" class="text-right">Totales:</th>' +
                '<th id="dg_footer_total_costo">L. 0.00</th>' +
                '<th id="dg_footer_total_venta">L. 0.00</th>' +
                '<th id="dg_footer_total_ganancia">L. 0.00</th>' +
            '</tr>' +
        '</tfoot>'
    );
}

function cargarTablaDetalleGananciaCaja(detalles) {
    if ($.fn.DataTable.isDataTable('#dataTableDetalleGananciaCaja')) {
        $('#dataTableDetalleGananciaCaja').DataTable().clear().destroy();
    }

    construirHeaderFooterDetalleGananciaCaja();

    $('#dataTableDetalleGananciaCaja').DataTable({
        destroy: true,
        autoWidth: false,
        data: detalles,
        columns: [
            { data: 'factura' },
            { data: 'producto' },
            { data: 'cantidad' },
            {
                data: 'costo_unitario',
                render: function (data, type) {
                    return type === 'display' ? formatoMoneda(data) : parseMonto(data);
                }
            },
            {
                data: 'precio_venta',
                render: function (data, type) {
                    return type === 'display' ? formatoMoneda(data) : parseMonto(data);
                }
            },
            {
                data: 'total_costo',
                render: function (data, type) {
                    return type === 'display' ? formatoMoneda(data) : parseMonto(data);
                }
            },
            {
                data: 'total_venta',
                render: function (data, type) {
                    return type === 'display' ? formatoMoneda(data) : parseMonto(data);
                }
            },
            {
                data: 'ganancia',
                render: function (data, type) {
                    return renderMonedaColor(data, type);
                }
            }
        ],
        columnDefs: [
            {
                targets: [3, 4, 5, 6, 7],
                className: 'text-right text-nowrap'
            },
            {
                targets: [0, 2],
                className: 'text-center text-nowrap'
            }
        ],
        lengthMenu: lengthMenu,
        language: idioma_español,
        dom: dom,
        buttons: [
            {
                extend: 'excelHtml5',
                text: '<i class="fas fa-file-excel fa-lg"></i> Excel',
                titleAttr: 'Excel',
                title: 'Detalle de Ganancia',
                className: 'btn btn-success'
            },
            {
                extend: 'pdf',
                text: '<i class="fas fa-file-pdf fa-lg"></i> PDF',
                titleAttr: 'PDF',
                orientation: 'landscape',
                title: 'Detalle de Ganancia',
                className: 'btn btn-danger'
            }
        ],
        footerCallback: function () {
            var api = this.api();

            var totalCosto = api.column(5, { page: 'current' }).data().reduce(function (a, b) {
                return parseMonto(a) + parseMonto(b);
            }, 0);

            var totalVenta = api.column(6, { page: 'current' }).data().reduce(function (a, b) {
                return parseMonto(a) + parseMonto(b);
            }, 0);

            var totalGanancia = api.column(7, { page: 'current' }).data().reduce(function (a, b) {
                return parseMonto(a) + parseMonto(b);
            }, 0);

            $('#dg_footer_total_costo').html('<span>' + formatoMoneda(totalCosto) + '</span>');
            $('#dg_footer_total_venta').html('<span>' + formatoMoneda(totalVenta) + '</span>');
            $('#dg_footer_total_ganancia').html('<span>' + formatoMoneda(totalGanancia) + '</span>');
        }
    });
}

/* =========================================================
   FIN - DATATABLE DETALLE GANANCIA CAJA
   ========================================================= */


/* =========================================================
   FIN - CAJA DESDE FACTURACIÓN
   ========================================================= */


function getClientesFacturasCXC() {
    var url = '<?php echo SERVERURL; ?>core/getClientesCXC.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#formulario_busqueda_cuentas_cobrar_clientes #cobrar_clientes').html("");
            $('#formulario_busqueda_cuentas_cobrar_clientes #cobrar_clientes').html(data);
            $('#formulario_busqueda_cuentas_cobrar_clientes #cobrar_clientes').izzySelect2Bridge('refresh');
        }
    });
}

function getFacturador() {
    var url = '<?php echo SERVERURL; ?>core/getFacturador.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#formulario_bill #facturador').html("");
            $('#formulario_bill #facturador').html(data);
            $('#formulario_bill #facturador').izzySelect2Bridge('refresh');
        }
    });
}

function getVendedores() {
    var url = '<?php echo SERVERURL; ?>core/getColaboradores.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {

            $('#formulario_bill #vendedor').html("");
            $('#formulario_bill #vendedor').html(data);
            $('#formulario_bill #vendedor').izzySelect2Bridge('refresh');
        }
    });
}

//INICIO CONSULTA FACTURAS BORRADOR
$(() => {
    $("#modal_buscar_bill_draft").on('shown.bs.modal', function() {
        $(this).find('#formulario_bill_draft #buscar').focus();
    });
});
//FIN CONSULTA FACTURAS BORRADOR

//INIICO CONSULTA DE FACTURAS
$(() => {
    $("#modal_buscar_bill").on('shown.bs.modal', function() {
        $(this).find('#formulario_bill #buscar').focus();
    });
});

$('#formulario_bill #tipo_factura, #tipo_factura_efectivo_reporte').on("change", function(e) {
    listar_busqueda_bill();
});

$('#formulario_bill #facturador').on("change", function(e) {
    listar_busqueda_bill();
});

$('#formulario_bill #vendedor').on("change", function(e) {
    listar_busqueda_bill();
});

$('#formulario_bill #fechai').on("change", function(e) {
    listar_busqueda_bill();
});

$('#formulario_bill #fechaf').on("change", function(e) {
    listar_busqueda_bill();
});
//FIN CONSULTA DE FACTURAS

//INICIO CUENTAS POR COBRAR CLIENTES
$('#formulario_busqueda_cuentas_cobrar_clientes #cobrar_clientes_estado').on("change", function(e) {
    listar_busqueda_cuentas_por_cobrar_clientes();
});


$('#formulario_busqueda_cuentas_cobrar_clientes #cobrar_clientes').on("change", function(e) {
    listar_busqueda_cuentas_por_cobrar_clientes();
});

$('#formulario_busqueda_cuentas_cobrar_clientes #fechai').on("change", function(e) {
    listar_busqueda_cuentas_por_cobrar_clientes();
});

$('#formulario_busqueda_cuentas_cobrar_clientes #fechaf').on("change", function(e) {
    listar_busqueda_cuentas_por_cobrar_clientes();
});

//FIN CUENTAS POR COBRAR CLIENTES

function resetRow() {
    $("#invoice-form #bill_row, #bill_row").val(0);
}

$('#formulario_busqueda_productos_facturacion #almacen_facturas').on('change', function() {
    listar_productos_factura_buscar();
});

//INICIO BUSQUEDA FROMULARIO CLIENTES FACTURACION
$("#invoice-form #add_cliente").on("click", function(e) {
    e.preventDefault();
    searchCustomersBill();
});

function searchCustomersBill() {
    listar_clientes_factura_buscar();
    $('#modal_buscar_clientes_facturacion').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
}

$("#invoice-form #btn_apertura").on("click", function(e) {
    e.preventDefault();
    formAperturaBill();
});

function formAperturaBill() {
    // Consultar estado actual: otra pestaña o usuario pudo abrir/cerrar la caja.
    cargarEstadoCajaUsuario(true).done(function () {
        var abierta = izzyCajaUsuarioCache.cargado &&
            parseInt(izzyCajaUsuarioCache.estado, 10) === 1 &&
            parseInt(izzyCajaUsuarioCache.apertura_id, 10) > 0;

        if (abierta) {
            if (typeof Swal !== 'undefined' && typeof Swal.fire === 'function') {
                Swal.fire({
                    icon: 'info',
                    title: 'Caja abierta',
                    text: 'Ya tiene una caja abierta. Puede consultarla desde aquí.',
                    showCancelButton: true,
                    confirmButtonText: 'Ver caja',
                    cancelButtonText: 'Cerrar aviso',
                    confirmButtonColor: '#163A70'
                }).then(function (resultado) {
                    if (resultado.isConfirmed) {
                        $('#btn_ver_caja_factura').trigger('click');
                    }
                });
            } else if (typeof showNotify === 'function') {
                showNotify('info', 'Caja abierta', 'Ya tiene una caja abierta. Utilice el botón Ver Caja.');
            }
            return;
        }

        $('#formAperturaCaja #proceso_aperturaCaja').val('Aperturar Caja');
        $('#open_caja').show();
        $('#close_caja').hide();
        $('#formAperturaCaja #monto_apertura_grupo').show();
        $('#formAperturaCaja').attr({
            'data-form': 'save',
            'action': '<?php echo SERVERURL; ?>ajax/addAperturaCajaAjax.php'
        });
        $('#modal_apertura_caja').modal({
            show: true,
            keyboard: false,
            backdrop: 'static'
        });
    }).fail(function () {
        if (typeof showNotify === 'function') {
            showNotify('error', 'Caja no disponible', 'No fue posible comprobar el estado de la caja. Intente nuevamente.');
        }
    });
}

$('#reg_factura').off('click').on('click', function(e) {
    e.preventDefault();
    ProcesarFactura();
});

function obtenerTotalFacturaSeguro() {
    calculateTotalFacturas();

    var total = normalizarNumeroFactura($('#invoice-form #totalAftertax').val());

    if (total <= 0) {
        total = normalizarNumeroFactura($('#invoice-form #totalAftertaxFooter').val());
    }

    if (total <= 0) {
        total = normalizarNumeroFactura($('#totalAftertax').val());
    }

    if (total <= 0) {
        total = normalizarNumeroFactura($('#totalAftertaxFooter').val());
    }

    if (total <= 0) {
        var subtotal = normalizarNumeroFactura($('#invoice-form #subTotal').val());
        var isv15 = normalizarNumeroFactura($('#invoice-form #taxAmount').val());
        var isv18 = normalizarNumeroFactura($('#invoice-form #taxAmount18').val());
        var descuento = normalizarNumeroFactura($('#invoice-form #taxDescuento').val());

        total = (subtotal + isv15 + isv18) - descuento;
    }

    return total;
}

function validarFacturaAntesDeEnviar() {
    calculateTotalFacturas();

    if (getConsultarAperturaCaja() == 2) {
        showNotify('error', 'Error', 'Lo sentimos debe aperturar la caja antes de continuar');
        return false;
    }

    if ($("#invoice-form #cliente_id").val() === "" || $("#invoice-form #cliente").val() === "") {
        showNotify('error', 'Error', 'Debe seleccionar un cliente antes de continuar');
        return false;
    }

    if ($("#invoice-form #colaborador_id").val() === "" || $("#invoice-form #colaborador").val() === "") {
        showNotify('error', 'Error', 'Debe seleccionar un vendedor antes de continuar');
        return false;
    }

    if (!hayDetalleFactura()) {
        showNotify('error', 'Error', 'Debe agregar al menos un producto antes de continuar');
        return false;
    }

    var total = obtenerTotalFacturaSeguro();

    if (total <= 0) {
        showNotify('error', 'Error', 'El total de la factura debe ser mayor a cero');
        return false;
    }

    return true;
}

/* =========================================================
   CONTROL DE BLOQUEO DE BOTONES FACTURA
   ---------------------------------------------------------
   Problema corregido:
   - Guardar/Registrar deshabilitaban los botones antes de abrir
     el modal de confirmación del formulario Ajax.
   - Si el usuario presionaba Cancelar en ese modal, no había AJAX,
     por eso nunca se ejecutaba ajaxComplete y los botones quedaban
     bloqueados.

   Solución:
   - Se mantiene el bloqueo mientras está el modal/confirmación.
   - Si el usuario cancela y no arrancó AJAX, se desbloquea.
   - Si el usuario confirma y sí arranca AJAX, se desbloquea hasta
     ajaxComplete/ajaxError de addFacturaAjax.php/addFacturaOpenAjax.php.
========================================================= */

__facturaProcesando = false;
__facturaAjaxEnCurso = false;
__facturaWatchdogCancel = null;

function setEstadoProcesandoFactura(activo) {
    __facturaProcesando = activo === true;

    var $botonesFactura = $('#reg_factura, #guardar_factura');

    $botonesFactura.prop('disabled', __facturaProcesando);

    if (__facturaProcesando) {
        $botonesFactura.addClass('disabled');
    } else {
        $botonesFactura.removeClass('disabled');
    }
}

function esAjaxFacturaUrl(url) {
    url = String(url || '').toLowerCase();

    return (
        url.indexOf('addfacturaajax.php') !== -1 ||
        url.indexOf('addfacturaopenajax.php') !== -1
    );
}

function hayModalConfirmacionFacturaVisible() {
    return (
        $('.swal-overlay--show-modal:visible').length > 0 ||
        $('.swal-modal:visible').length > 0 ||
        $('.swal2-container:visible').length > 0 ||
        $('.bootbox.modal.show:visible').length > 0 ||
        $('.modal.show:visible').filter(function () {
            var id = String($(this).attr('id') || '').toLowerCase();
            return id.indexOf('confirm') !== -1 || id.indexOf('alert') !== -1 || id.indexOf('swal') !== -1;
        }).length > 0
    );
}

function desbloquearFacturaSiNoHayAjax(origen) {
    ambito.timeout(function () {
        if (__facturaAjaxEnCurso === true) {
            return;
        }

        setEstadoProcesandoFactura(false);
    }, 180);
}

function iniciarVigilanciaCancelacionFactura() {
    if (__facturaWatchdogCancel) {
        ambito.cancelarIntervalo(__facturaWatchdogCancel);
        __facturaWatchdogCancel = null;
    }

    var intentos = 0;

    __facturaWatchdogCancel = ambito.intervalo(function () {
        intentos++;

        if (__facturaAjaxEnCurso === true) {
            ambito.cancelarIntervalo(__facturaWatchdogCancel);
            __facturaWatchdogCancel = null;
            return;
        }

        if (__facturaProcesando === true && !hayModalConfirmacionFacturaVisible() && intentos >= 2) {
            ambito.cancelarIntervalo(__facturaWatchdogCancel);
            __facturaWatchdogCancel = null;
            setEstadoProcesandoFactura(false);
            return;
        }

        if (intentos >= 60) {
            ambito.cancelarIntervalo(__facturaWatchdogCancel);
            __facturaWatchdogCancel = null;

            if (__facturaAjaxEnCurso !== true) {
                setEstadoProcesandoFactura(false);
            }
        }
    }, 250);
}

$(document)
    .off('ajaxSend.facturaProcesando ajaxComplete.facturaProcesando ajaxError.facturaProcesando')
    .on('ajaxSend.facturaProcesando', function (event, xhr, settings) {
        var url = settings && settings.url ? settings.url : '';

        if (esAjaxFacturaUrl(url)) {
            __facturaAjaxEnCurso = true;
            setEstadoProcesandoFactura(true);
        }
    })
    .on('ajaxComplete.facturaProcesando ajaxError.facturaProcesando', function (event, xhr, settings) {
        var url = settings && settings.url ? settings.url : '';

        if (esAjaxFacturaUrl(url)) {
            __facturaAjaxEnCurso = false;
            setEstadoProcesandoFactura(false);

            if (__facturaWatchdogCancel) {
                ambito.cancelarIntervalo(__facturaWatchdogCancel);
                __facturaWatchdogCancel = null;
            }
        }
    });

$(document)
    .off('click.facturaCancelarConfirmacion')
    .on('click.facturaCancelarConfirmacion', '.swal-button--cancel, .swal2-cancel, .bootbox .btn-secondary, .bootbox .btn-default, [data-dismiss="modal"]', function () {
        if (__facturaProcesando === true && __facturaAjaxEnCurso !== true) {
            desbloquearFacturaSiNoHayAjax('cancel-click');
        }
    });

$(document)
    .off('keyup.facturaCancelarConfirmacion')
    .on('keyup.facturaCancelarConfirmacion', function (e) {
        if (e.key === 'Escape' || e.keyCode === 27) {
            if (__facturaProcesando === true && __facturaAjaxEnCurso !== true) {
                desbloquearFacturaSiNoHayAjax('escape');
            }
        }
    });

function prepararEnvioFacturaAjax(actionUrl) {
    setEstadoProcesandoFactura(true);

    $('#invoice-form').attr({
        'data-form': 'save'
    });

    $('#invoice-form').attr({
        'action': actionUrl
    });

    iniciarVigilanciaCancelacionFactura();
    $('#invoice-form').trigger('submit');
}

function ProcesarFactura(){
    if (__facturaProcesando === true) {
        showNotify('warning', 'Proceso en curso', 'La factura ya se está procesando. Espere un momento.');
        return;
    }

    if (!validarFacturaAntesDeEnviar()) {
        setEstadoProcesandoFactura(false);
        return;
    }

    const formulario = document.getElementById('invoice-form');
    if (formulario && !formulario.elements.operacion_emision) {
        const operacion = document.createElement('input');
        operacion.type = 'hidden';
        operacion.name = 'operacion_emision';
        operacion.value = crypto.randomUUID();
        formulario.appendChild(operacion);
    }
    prepararEnvioFacturaAjax('<?php echo SERVERURL; ?>ajax/addFacturaAjax.php');
}

$('#reg_factura').off('click').on('click', function(e) {
    e.preventDefault();
    ProcesarFactura();
});

$('#guardar_factura').off('click').on('click', function(e) {
    e.preventDefault();
    GuardarFactura();
});

function GuardarFactura(){
    if (__facturaProcesando === true) {
        showNotify('warning', 'Proceso en curso', 'La factura ya se está procesando. Espere un momento.');
        return;
    }

    if (!validarFacturaAntesDeEnviar()) {
        setEstadoProcesandoFactura(false);
        return;
    }

    prepararEnvioFacturaAjax('<?php echo SERVERURL; ?>ajax/addFacturaOpenAjax.php');
}

$("#invoice-form #btn_cierre").on("click", function(e) {
    e.preventDefault();
    formCierreBill();
});

function formCierreBill() {
    $('#formAperturaCaja #proceso_aperturaCaja').val("Cerrar Caja");
    $('#open_caja').hide();
    $('#close_caja').show();
    $('#formAperturaCaja #monto_apertura_grupo').hide();

    $('#formAperturaCaja').attr({
        'data-form': 'save'
    });
    $('#formAperturaCaja').attr({
        'action': '<?php echo SERVERURL; ?>ajax/addCierreCajaFacturasAjax.php'
    });

    $('#modal_apertura_caja').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
}
//FIN BUSQUEDA FROMULARIO CLIENTES FACTURACION	

//INICIO INVOICES
//INICIO BUSQUEDA CLIENTES EN FACTURACION
$('#invoice-form #buscar_clientes').on('click', function(e) {
    e.preventDefault();
    listar_clientes_factura_buscar();
    $('#modal_buscar_clientes_facturacion').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
});

var listar_clientes_factura_buscar = function() {
    var table_clientes_factura_buscar = $("#DatatableClientesBusquedaFactura").DataTable({
        "destroy": true,
        "processing": true,
        "deferRender": true,
        "pageLength": 10,
        "searchDelay": 350,
        "ajax": {
            "method": "POST",
            "url": "<?php echo SERVERURL; ?>core/llenarDataTableClientes.php"
        },
        "columns": [
            {
                "defaultContent": "<button type='button' class='table_view btn btn-primary ocultar' title='Seleccionar cliente'><span class='fas fa-copy'></span></button>"
            },
            {
                "defaultContent": "<button type='button' class='table_edit btn btn-warning ocultar' title='Editar cliente'><span class='fas fa-edit'></span></button>"
            },
            {
                "data": "cliente"
            },
            {
                "data": "rtn"
            },
            {
                "data": "correo"
            },
            {
                "data": "telefono"
            }
        ],
        "columnDefs": [
            {
                "targets": [0, 1],
                "orderable": false,
                "searchable": false,
                "className": "text-center text-nowrap"
            },
            {
                "targets": [2, 3, 4, 5],
                "className": "align-middle"
            }
        ],
        "lengthMenu": lengthMenu,
        "stateSave": true,
        "bDestroy": true,
        "language": idioma_español,
        "dom": dom,
        "buttons": [
            {
                text: '<i class="fas fa-sync-alt fa-lg"></i> Actualizar',
                titleAttr: 'Actualizar Clientes',
                className: 'table_actualizar btn btn-secondary ocultar',
                action: function() {
                    listar_clientes_factura_buscar();
                }
            },
            {
                text: '<i class="fas fa-plus fa-lg crear"></i> Ingresar',
                titleAttr: 'Agregar Clientes',
                className: 'table_crear btn btn-primary ocultar',
                action: function() {
                    modal_clientes();
                }
            }
        ],
        "drawCallback": function(settings) {
            getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());

            $('[title]').tooltip({
                container: "body",
                placement: "top"
            });
        }
    });

    table_clientes_factura_buscar.search('').draw();

    ambito.timeout(function() {
        $('#modal_buscar_clientes_facturacion .dataTables_filter input').trigger('focus');
    }, 200);

    view_clientes_busqueda_factura_dataTable(
        "#DatatableClientesBusquedaFactura tbody",
        table_clientes_factura_buscar
    );
};

var view_clientes_busqueda_factura_dataTable = function(tbody, table) {
    $(tbody).off("click", "button.table_view");
    $(tbody).on("click", "button.table_view", function(e) {
        e.preventDefault();

        var data = table.row($(this).parents("tr")).data();

        if (!data) {
            showNotify('error', 'Error', 'No se pudo obtener la información del cliente.');
            return;
        }

        $('#invoice-form #cliente_id').val(data.clientes_id);
        $('#invoice-form #cliente').val(data.cliente);
        $('#invoice-form #client-customers-bill').html("<b>Cliente: </b> " + data.cliente);
        $('#invoice-form #rtn-customers-bill').html("<b>RTN: </b>" + data.rtn);

        $('#modal_buscar_clientes_facturacion').modal('hide');
    });

    $(tbody).off("click", "button.table_edit");
    $(tbody).on("click", "button.table_edit", function(e) {
        e.preventDefault();

        var data = table.row($(this).parents("tr")).data();

        if (!data) {
            showNotify('error', 'Error', 'No se pudo obtener la información del cliente.');
            return;
        }

        abrirEditarClienteDesdeFacturacion(data);
    });
};

function abrirEditarClienteDesdeFacturacion(data) {
    if (!data || !data.clientes_id) {
        showNotify('error', 'Error', 'No se pudo obtener el código del cliente.');
        return;
    }

    if ($('#modal_registrar_clientes').length === 0 || $('#formClientes').length === 0) {
        showNotify('error', 'Error', 'No se encontró el modal de clientes en esta vista.');
        return;
    }

    var url = '<?php echo SERVERURL;?>core/editarClientes.php';

    $('#formClientes #clientes_id').val(data.clientes_id);

    $.ajax({
        type: 'POST',
        url: url,
        data: $('#formClientes').serialize(),
        dataType: 'json',
        success: function(respuesta) {
            $('#formClientes').attr({
                'data-form': 'update',
                'action': '<?php echo SERVERURL;?>ajax/modificarClientesAjax.php'
            }).trigger('reset');

            $('#formClientes #clientes_id').val(data.clientes_id);

            $('#reg_cliente').hide();
            $('#edi_cliente').show();

            if ($('#delete_cliente').length > 0) {
                $('#delete_cliente').hide();
            }

            $('#formClientes #nombre_clientes').val(respuesta.nombre || '');
            $('#formClientes #identidad_clientes').val(respuesta.rtn || '');
            $('#formClientes #fecha_clientes').attr('disabled', true).val(respuesta.fecha || '');

            $('#formClientes #departamento_cliente').val(respuesta.departamentos_id || '');

            if ($.fn.izzySelect2Bridge) {
                $('#formClientes #departamento_cliente').izzySelect2Bridge('refresh');
            }

            if (typeof getMunicipiosClientes === 'function') {
                getMunicipiosClientes(respuesta.municipios_id);
            }

            ambito.timeout(function() {
                $('#formClientes #municipio_cliente').val(respuesta.municipios_id || '');

                if ($.fn.izzySelect2Bridge) {
                    $('#formClientes #municipio_cliente').izzySelect2Bridge('refresh');
                }
            }, 250);

            $('#formClientes #dirección_clientes').val(respuesta.localidad || '');
            $('#formClientes #telefono_clientes').val(respuesta.telefono || '');
            $('#formClientes #correo_clientes').val(respuesta.correo || '');
            $('#formClientes #clientes_activo').prop('checked', respuesta.estado == 1);

            $('#card_puntos_cliente').show();

            var puntos = respuesta.puntos || 0;
            $('#puntos_acumulados').val(puntos);

            var fechaActualizacion = 'No existe';

            if (respuesta.ultima_actualizacion && respuesta.ultima_actualizacion !== 'No existe') {
                var fecha = new Date(respuesta.ultima_actualizacion);

                if (!isNaN(fecha.getTime())) {
                    fechaActualizacion = fecha.toLocaleDateString('es-ES', {
                        day: '2-digit',
                        month: '2-digit',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit'
                    });
                }
            }

            $('#puntos_ultima_actualizacion').val(fechaActualizacion);

            if (puntos == 0) {
                $('#puntos_acumulados').removeClass('text-success').addClass('text-muted');
            } else {
                $('#puntos_acumulados').removeClass('text-muted').addClass('text-success');
            }

            if (fechaActualizacion === 'No existe') {
                $('#puntos_ultima_actualizacion').addClass('text-muted');
            } else {
                $('#puntos_ultima_actualizacion').removeClass('text-muted');
            }

            $('#btn_ver_historial_puntos').off('click').on('click', function() {
                $('#modal_historial_puntos').modal('show');

                if (typeof cargarHistorialPuntos === 'function') {
                    cargarHistorialPuntos(data.clientes_id);
                }
            });

            $('#formClientes #nombre_clientes').attr('readonly', false);

            $('#formClientes #departamento_cliente').attr('disabled', false);
            $('#formClientes #municipio_cliente').attr('disabled', false);
            $('#formClientes #dirección_clientes').attr('disabled', false);

            $('#formClientes #telefono_clientes').attr('readonly', false);
            $('#formClientes #correo_clientes').attr('readonly', false);
            $('#formClientes #clientes_activo').attr('disabled', false);

            $('#formClientes #identidad_clientes').attr('readonly', true);
            $('#formClientes #fecha_clientes').attr('readonly', true);

            $('#formClientes #grupo_editar_rtn_clientes').show();
            $('#formClientes #grupo_editar_rtn').show();

            $('#formClientes #proceso_clientes').val('Editar');

            $('#modal_registrar_clientes .modal-title').html(
                '<i class="fas fa-user-edit mr-2"></i>Editar Cliente'
            );

            $('#modal_registrar_clientes')
                .off('shown.bs.modal.editarClienteFactura')
                .on('shown.bs.modal.editarClienteFactura', function() {
                    ambito.timeout(function() {
                        $('#formClientes #nombre_clientes').trigger('focus').select();
                    }, 150);
                });

            $('#modal_registrar_clientes')
                .off('hidden.bs.modal.editarClienteFactura')
                .on('hidden.bs.modal.editarClienteFactura', function() {
                    $('#formClientes #fecha_clientes').attr('disabled', false);
                    $('#formClientes #fecha_clientes').attr('readonly', false);

                    if ($('#modal_buscar_clientes_facturacion').hasClass('show')) {
                        listar_clientes_factura_buscar();

                        ambito.timeout(function() {
                            $('#modal_buscar_clientes_facturacion .dataTables_filter input').trigger('focus');
                        }, 300);
                    }
                });

            $('#modal_registrar_clientes').modal({
                show: true,
                keyboard: false,
                backdrop: 'static'
            });
        },
        error: function(xhr, status, error) {
                        showNotify('error', 'Error', 'No se pudieron cargar los datos del cliente.');
            $('#modal_registrar_clientes').modal('hide');
        }
    });
}
//FIN BUSQUEDA CLIENTES EN FACTURACION

//INICIO BUSQUEDA COLABORADORES EN FACTURACION
function serchColaboradoresBill() {
    listar_colaboradores_buscar_factura();
    $('#modal_buscar_colaboradores_facturacion').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
}

$('#invoice-form #add_vendedor').on('click', function(e) {
    e.preventDefault();
    serchColaboradoresBill();
});

var listar_colaboradores_buscar_factura = function() {
    var table_colaboradores_buscar_factura = $("#DatatableColaboradoresBusquedaFactura").DataTable({
        "destroy": true,
        "processing": true,
        "deferRender": true,
        "pageLength": 10,
        "searchDelay": 350,
        "ajax": {
            "method": "POST",
            "url": "<?php echo SERVERURL; ?>core/llenarDataTableColaboradoresFacturas.php"
        },
        "columns": [{
                "defaultContent": "<button class='table_view btn btn-primary ocultar'><span class='fas fa-copy'></span></button>"
            },
            {
                "data": "colaborador"
            },
            {
                "data": "identidad"
            },
            {
                "data": "telefono"
            }
        ],
        "lengthMenu": lengthMenu,
        "stateSave": true,
        "bDestroy": true,
        "language": idioma_español,
        "dom": dom,
        "columnDefs": [{
                width: "25%",
                targets: 0
            },
            {
                width: "25%",
                targets: 1
            },
            {
                width: "25%",
                targets: 2
            },
            {
                width: "25%",
                targets: 3
            }
        ],
        "buttons": [{
                text: '<i class="fas fa-sync-alt fa-lg"></i> Actualizar',
                titleAttr: 'Actualizar Productos',
                className: 'table_actualizar btn btn-secondary ocultar',
                action: function() {
                    listar_colaboradores_buscar_factura();
                }
            },
            {
                text: '<i class="fas fas fa-plus fa-lg crear"></i> Ingresar',
                titleAttr: 'Agregar Productos',
                className: 'table_crear btn btn-primary ocultar',
                action: function() {
                    modal_colaboradores();
                }
            }
        ],
        "drawCallback": function(settings) {
            getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());
        }
    });
    table_colaboradores_buscar_factura.search('').draw();
    $('#buscar').focus();

    view_colaboradores_busqueda_factura_dataTable("#DatatableColaboradoresBusquedaFactura tbody",
        table_colaboradores_buscar_factura);
}

var view_colaboradores_busqueda_factura_dataTable = function(tbody, table) {
    $(tbody).off("click", "button.table_view");
    $(tbody).on("click", "button.table_view", function(e) {
        e.preventDefault();
        var data = table.row($(this).parents("tr")).data();
        $('#invoice-form #colaborador_id').val(data.colaborador_id);
        $('#invoice-form #colaborador').val(data.colaborador);
        $('#invoice-form #colaborador').val(data.colaborador);
        $('#invoice-form #vendedor-customers-bill').html("<b>Vendedor: </b> " + data.colaborador);
        $('#modal_buscar_colaboradores_facturacion').modal('hide');
    });
}
//FIN BUSQUEDA COLABORADORES EN FACTURACION

//INICIO BUSQUEDA PRODUCTOS FACTURA
$(() => {
    $("#invoice-form #invoiceItem").on('click', '.buscar_productos', function(e) {
        e.preventDefault();
        listar_productos_factura_buscar();
        var row_index = obtenerRowIndexFacturaDesdeElemento(this);
        var col_index = $(this).closest("td").index();

        $('#formulario_busqueda_productos_facturacion #row').val(row_index);
        $('#formulario_busqueda_productos_facturacion #col').val(col_index);
        $('#modal_buscar_productos_facturacion').modal({
            show: true,
            keyboard: false,
            backdrop: 'static'
        });
    });
});

function renderSaldoProductoBusquedaFactura(data, type) {
    var cantidad = parseFloat(data || 0);

    if (isNaN(cantidad)) {
        cantidad = 0;
    }

    if (type !== 'display') {
        return cantidad;
    }

    var number = $.fn.dataTable.render.number(',', '.', 2, '').display(cantidad);
    var color = '#15803d';
    var fondo = '#dcfce7';
    var borde = '#86efac';
    var icono = 'fa-check-circle';
    var texto = 'Disponible';

    if (cantidad <= 0) {
        color = '#b91c1c';
        fondo = '#fee2e2';
        borde = '#fecaca';
        icono = 'fa-exclamation-triangle';
        texto = 'Sin saldo';
    } else if (cantidad <= 5) {
        color = '#b45309';
        fondo = '#fef3c7';
        borde = '#fde68a';
        icono = 'fa-exclamation-circle';
        texto = 'Saldo bajo';
    }

    return ''
        + '<span style="display:inline-flex;align-items:center;gap:6px;border:1px solid ' + borde + ';background:' + fondo + ';color:' + color + ';border-radius:999px;padding:6px 10px;font-weight:800;white-space:nowrap;">'
        + '  <i class="fas ' + icono + '"></i>'
        + '  <span>' + number + '</span>'
        + '</span>'
        + '<small style="display:block;color:' + color + ';font-weight:700;margin-top:3px;white-space:nowrap;">' + texto + '</small>';
}

var listar_productos_factura_buscar = function() {
    // Bodega seleccionada (si viene vacío, usa 1)
    var bodega = $("#formulario_busqueda_productos_facturacion #almacen_facturas").val();
    bodega = (bodega === "" || bodega == null) ? 1 : bodega;

    var table_productos_factura_buscar = $("#DatatableProductosBusquedaFactura").DataTable({
        destroy: true,
        processing: true,
        deferRender: true,
        pageLength: 10,
        searchDelay: 350,
        "ajax": {
            "method": "POST",
            "url": "<?php echo SERVERURL; ?>core/llenarDataTableProductosFacturas.php",
            "data": { "bodega": bodega }
        },
        "columns": [
            { "defaultContent": "<button class='table_view btn btn-secondary ocultar'><span class='fas fa-cart-plus fa-lg'></span></button>" },
            {
                "data": "image",
                "orderable": false,
                "render": function (data, type, row, meta) {
                    var defaultImageUrl = '<?php echo SERVERURL; ?>vistas/plantilla/img/products/image_preview.png';
                    var imageUrl = data ? '<?php echo SERVERURL; ?>vistas/plantilla/img/products/' + data : defaultImageUrl;
                    var safeTitle = (row && row.nombre) ? String(row.nombre).replace(/"/g, '&quot;') : 'Imagen';
                    return ''
                    + '<div class="d-flex align-items-center">'
                    +   '<img class="table-image mr-2" src="' + imageUrl + '" alt="' + safeTitle + '" style="cursor:pointer;">'
                    +   '<button type="button" class="btn btn-light btn-icon btn-xs btn-zoom iv-trigger"'
                    +     ' data-iv-src="' + imageUrl + '"'
                    +     ' data-iv-fallback="' + defaultImageUrl + '"'
                    +     ' data-iv-title="' + safeTitle + '"'
                    +     ' title="Ver imagen grande">'
                    +     '<i class="fas fa-search-plus"></i>'
                    +   '</button>'
                    + '</div>';
                }
            },
            { "data": "barCode" },
            { "data": "nombre" },
            {
                "data": "cantidad",
                render: function(data, type) {
                    return renderSaldoProductoBusquedaFactura(data, type);
                },
            },
            { "data": "medida" },
            { "data": "tipo_producto_nombre" },
            {
                "data": "precio_venta",
                render: function(data, type) {
                    var number = $.fn.dataTable.render.number(',', '.', 2, 'L ').display(data || 0);

                    if (type === 'display') {
                        var color = (parseFloat(data || 0) < 0) ? 'red' : 'green';
                        return '<span style="color:' + color + ';">' + number + '</span>';
                    }

                    return parseFloat(data || 0);
                },
            },
            {
                // *** BODEGA ***
                // Tu PHP manda: almacen_facturas (nombre) y almacen_id (id).
                // Además, los servicios (tipo_producto_id = 2) no tienen bodega.
                "data": null,
                "render": function(data, type, row) {
                    var esServicio = String(row.tipo_producto_id || '') === '2';
                    if (esServicio) return "Sin bodega";

                    var nombreBodega = (row.almacen_facturas || '').toString().trim();
                    var idBodega = (row.almacen_id == null || row.almacen_id === '') ? 0 : parseInt(row.almacen_id, 10);

                    if (idBodega > 0 && nombreBodega !== "") {
                        return nombreBodega;
                    }
                    return "Sin bodega";
                }
            }
        ],
        "lengthMenu": lengthMenu,
        "stateSave": true,
        "bDestroy": true,
        "responsive": true,
        "language": idioma_español,
        "dom": dom,
        "columnDefs": [
            { width: "2%",  targets: 0 },
            { width: "17%", targets: 1 },
            { width: "17%", targets: 2 },
            { width: "10%", targets: 3 },
            { width: "10%", targets: 4 },
            { width: "10%", targets: 5 },
            { width: "12%", targets: 6 },
            { width: "12%", targets: 7 },
            { width: "12%", targets: 8 }
        ],
        "buttons": [
            {
                text: '<i class="fas fa-sync-alt fa-lg"></i> Actualizar',
                titleAttr: 'Actualizar Productos',
                className: 'table_actualizar btn btn-secondary ocultar',
                action: function() {
                    listar_productos_factura_buscar();
                }
            },
            {
                text: '<i class="fas fas fa-plus fa-lg crear"></i> Ingresar',
                titleAttr: 'Agregar Productos',
                className: 'table_crear btn btn-primary ocultar',
                action: function() {
                    modal_productos();
                }
            }
        ],
        "drawCallback": function(settings) {
            getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());
        }
    });

    table_productos_factura_buscar.search('').draw();
    $('#buscar').focus();

    view_productos_busqueda_factura_dataTable("#DatatableProductosBusquedaFactura tbody", table_productos_factura_buscar);
};

var view_productos_busqueda_factura_dataTable = function(tbody, table) {
  $(tbody).off("click", "button.table_view, td img");
  $(tbody).on("click", "button.table_view, td img", async function(e) {
    e.preventDefault();

    var row = parseInt($("#formulario_busqueda_productos_facturacion #row").val() || $("#invoice-form #bill_row").val() || '0', 10);
    row = asegurarFilaFacturaDisponible(row);

    // Caja abierta
    if (getConsultarAperturaCaja() == 2) {
      showNotify('error', 'Error', 'Lo sentimos debe aperturar la caja antes de continuar');
      return;
    }

    getTotalFacturasDisponibles();

    // Validar cliente y vendedor
    if (
      $("#invoice-form #cliente_id").val()     !== "" &&
      $("#invoice-form #cliente").val()        !== "" &&
      $("#invoice-form #colaborador_id").val() !== "" &&
      $("#invoice-form #colaborador").val()    !== ""
    ) {
      var data = table.row($(this).parents("tr")).data() || {};

      // Normalizaciones
      var tipoProductoId = Number(data.tipo_producto_id || 0);           // 1=producto, 2=servicio
      var esServicio     = (tipoProductoId === 2);
      var almacenId      = (data.almacen_id == null || data.almacen_id === '') ? 0 : parseInt(data.almacen_id, 10);
      var existencia     = parseFloat(data.cantidad || 0);

      // ===== Validación de inventario (solo productos con bodega válida) =====
      if (!esServicio && almacenId > 0) {
        var facturar_cero = !!(await facturarEnCeroAlmacen(almacenId));
        if (existencia <= 0 && !facturar_cero) {
          showNotify('error', 'Error', 'No se puede facturar este producto con inventario en cero');
          return false;
        }
      }

      // ===== Set de campos básicos de la fila =====
      $('#invoice-form #invoiceItem #productos_id_'        + row).val(data.productos_id);
      $('#invoice-form #invoiceItem #bar-code-id_'         + row).val(data.barCode || '');
      $('#invoice-form #invoiceItem #productName_'         + row).val(data.nombre || '');
      $('#invoice-form #invoiceItem #quantity_'            + row).val(1).focus();
      $('#invoice-form #invoiceItem #price_'               + row).val(data.precio_venta || 0);
      $('#invoice-form #invoiceItem #discount_'            + row).val(0);
      $('#invoice-form #invoiceItem #isv_'                 + row).val(parseInt(data.impuesto_venta || 0, 10)); // 1=grava, 0=no
      $('#invoice-form #invoiceItem #precio_mayoreo_'      + row).val(data.precio_mayoreo || 0);
      $('#invoice-form #invoiceItem #cantidad_mayoreo_'    + row).val(data.cantidad_mayoreo || 0);
      $('#invoice-form #invoiceItem #medida_'              + row).val(data.medida || '');
      $('#invoice-form #invoiceItem #bodega_'              + row).val(almacenId || '');
      $('#invoice-form #invoiceItem #precio_real_'         + row).val(data.precio_venta || 0);

      // FLAGS por línea (desde PHP): 1 si aplica ese ISV
      var dataGravaISV = parseInt(data.impuesto_venta || data.isv_venta || 0, 10) === 1;
      var dataFlagISV1 = parseInt(data.isv1 || 0, 10) === 1 ? 1 : 0;
      var dataFlagISV2 = parseInt(data.isv2 || 0, 10) === 1 ? 1 : 0;

      // Si grava, pero no trae isv1/isv2, usar ISV id=1 por defecto.
      if (dataGravaISV && dataFlagISV1 === 0 && dataFlagISV2 === 0) {
        dataFlagISV1 = 1;
      }

      if ($('#isv1_flag_' + row).length) $('#isv1_flag_' + row).val(dataFlagISV1);
      if ($('#isv2_flag_' + row).length) $('#isv2_flag_' + row).val(dataFlagISV2);

      // Inicializa montos ISV de la línea
      if ($('#valor_isv_'  + row).length)  $('#valor_isv_'  + row).val('0.00'); // ISV id=1 (p.e. 15%)
      if ($('#valor_isv1_' + row).length)  $('#valor_isv1_' + row).val('0.00'); // ISV id=2 (p.e. 18%)

      // Texto visible de la línea (si lo usas)
      if (typeof actualizarTextoProducto === 'function') {
        actualizarTextoProducto(row, data.nombre || '', data.medida || '');
      }

      // ===== Calcular ISV de la línea (usa flags + % actuales de tabla isv) =====
      await recalcISVForRow(row); // escribe valor_isv_# y valor_isv1_#

      // Totales y nueva fila vacía final
      calculateTotalFacturas();
      asegurarFilaVaciaFinalFactura();

      // UI: ocultar iconos de búsqueda en la fila actual y la anterior
      if (row > 0) {
        var icon_search = row - 1;
        $("#invoice-form #invoiceItem #icon-search-bar_" + icon_search).hide();
      }
      $("#invoice-form #invoiceItem #icon-search-bar_" + row).hide();

      // Cerrar modal
      $('#modal_buscar_productos_facturacion').modal('hide');

      // (El incremento real de bill_row lo maneja addRowFacturas en tu flujo)
      row++;

    } else {
      showNotify('error', 'Error', 'Lo sentimos no se puede seleccionar un producto, por favor verifica cliente y vendedor.');
    }
  });
};
//FIN BUSQUEDA PRODUCTOS FACTURA

/* ===== helper: actualiza price_# por regla de mayoreo ===== */
function actualizarPrecioPorMayoreo(row_index){
  var cm = parseFloat($('#invoice-form #invoiceItem #cantidad_mayoreo_' + row_index).val()) || 0;
  var pm = parseFloat($('#invoice-form #invoiceItem #precio_mayoreo_' + row_index).val()) || 0;
  var q  = parseFloat($('#invoice-form #invoiceItem #quantity_' + row_index).val()) || 0;
  var pr = parseFloat($('#invoice-form #invoiceItem #precio_real_' + row_index).val()) || 0;

  var nuevo = (cm > 0 && pm > 0 && q >= cm) ? pm : pr;
  $('#invoice-form #invoiceItem #price_' + row_index).val(nuevo);
}

/* ===== listener único: blur + keyup en cantidad ===== */
$(() => {
  $("#invoice-form #invoiceItem").on('blur keyup', '.buscar_cantidad', function() {
    var row_index = obtenerRowIndexFacturaDesdeElemento(this);

    // 1) Precio mayoreo vs real
    actualizarPrecioPorMayoreo(row_index);

    // 2) Recalcula ISV por línea y totales
    (async () => {
      await recalcularISVLinea(row_index);
      calculateTotalFacturas();
    })();
  });
});

function generarFilaFactura(count) {
  count = parseInt(count || 0, 10);
  if (isNaN(count) || count < 0) {
    count = 0;
  }

  let htmlRow = '<tr data-row-id="' + count + '">';

  htmlRow += '<td><input class="itemRow" id="itemRow_' + count + '" type="checkbox"></td>';

  // --- HIDDENS de control/valores ---
  htmlRow += '<td>';
  htmlRow += '<input type="hidden" name="referenciaProducto[]" id="referenciaProducto_' + count + '" class="form-control" placeholder="Referencia Producto Precio" autocomplete="off">';
  htmlRow += '<input type="hidden" name="isv[]" id="isv_' + count + '" class="form-control" placeholder="Producto ISV (1=grava,0=no)" autocomplete="off">';
  // ISV1 (id=1) porcentaje (ej. 15.00)
  htmlRow += '<input type="hidden" name="valor_isv[]" id="valor_isv_' + count + '" class="form-control" placeholder="Valor ISV (id=1)" autocomplete="off">';
  // ISV2 (id=2) porcentaje (ej. 18.00)  <<--- NUEVO
  htmlRow += '<input type="hidden" name="valor_isv1[]" id="valor_isv1_' + count + '" class="form-control" placeholder="Valor ISV2 (id=2)" autocomplete="off">';
  htmlRow += '<input type="hidden" name="facturas_detalle_id[]" id="facturas_detalle_id_' + count + '" class="form-control" placeholder="Código Producto" autocomplete="off">';
  htmlRow += '<input type="hidden" name="productos_id[]" id="productos_id_' + count + '" class="form-control inputfield-details1" placeholder="Código del Producto" autocomplete="off">';

  htmlRow += '<input type="hidden" name="isv1_flag[]" id="isv1_flag_' + count + '" value="0">';
  htmlRow += '<input type="hidden" name="isv2_flag[]" id="isv2_flag_' + count + '" value="0">';

  // Código / búsqueda
  htmlRow += '<div class="input-group mb-3"><div class="input-group-prepend">';
  htmlRow += '<button type="button" class="btn btn-link buscar_productos p-0" data-toggle="tooltip" title="Búsqueda de Productos" id="icon-search-bar_' + count + '">';
  htmlRow += '<i class="fas fa-search icon-color" style="font-size: 0.875rem;"></i></button></div>';
  htmlRow += '<input type="text" name="bar-code-id[]" id="bar-code-id_' + count + '" class="form-control product-bar-code inputfield-details1" placeholder="Código del Producto" autocomplete="off"></div>';
  htmlRow += '</td>';

  // Descripción (texto visible + hidden)
  htmlRow += '<td>';
  htmlRow += '<input type="hidden" name="productName[]" id="productName_' + count + '" autocomplete="off">';
  htmlRow += '<span id="productName_text_' + count + '" class="product-description">Descripción del Producto</span>';
  htmlRow += '</td>';

  // Cantidad
  htmlRow += '<td>';
  htmlRow += '<input type="number" name="quantity[]" id="quantity_' + count + '" step="0.01" placeholder="Cantidad" class="buscar_cantidad form-control inputfield-details" autocomplete="off">';
  htmlRow += '<input type="hidden" name="cantidad_mayoreo[]" id="cantidad_mayoreo_' + count + '" step="0.01" class="form-control inputfield-details" autocomplete="off">';
  htmlRow += '</td>';

  // Medida (texto visible + hidden)
  htmlRow += '<td>';
  htmlRow += '<input type="hidden" name="medida[]" id="medida_' + count + '" autocomplete="off">';
  htmlRow += '<span id="medida_text_' + count + '" class="medida-description">Medida</span>';
  htmlRow += '<input type="hidden" name="bodega[]" id="bodega_' + count + '" class="form-control buscar_bodega" autocomplete="off">';
  htmlRow += '</td>';

  // Precio
  htmlRow += '<td>';
  htmlRow += '<div class="input-group mb-3">';
  htmlRow += '<input type="number" name="price[]" id="price_' + count + '" class="form-control" step="0.01" placeholder="Precio" readonly autocomplete="off">';
  htmlRow += '<div id="suggestions_producto_' + count + '" class="suggestions"></div>';
  htmlRow += '<div class="input-group-append"><a data-toggle="modal" href="#" class="btn btn-outline-success"><i class="aplicar_precio fas fa-plus fa-lg"></i></a></div>';
  htmlRow += '</div>';
  htmlRow += '<input type="hidden" name="pprecio_mayoreo[]" id="precio_mayoreo_' + count + '" class="form-control inputfield-details" readonly autocomplete="off">';
  htmlRow += '<input type="hidden" name="precio_real[]" id="precio_real_' + count + '" class="form-control inputfield-details" readonly autocomplete="off">';
  htmlRow += '</td>';

  // Descuento
  htmlRow += '<td>';
  htmlRow += '<div class="input-group mb-3">';
  htmlRow += '<input type="number" name="discount[]" id="discount_' + count + '" class="form-control" step="0.01" placeholder="Descuento" readonly autocomplete="off">';
  htmlRow += '<div class="input-group-append"><a data-toggle="modal" href="#" class="btn btn-outline-success"><i class="aplicar_descuento fas fa-plus fa-lg"></i></a></div>';
  htmlRow += '</div>';
  htmlRow += '</td>';

  // Total línea (incluye impuestos)
  htmlRow += '<td><input type="number" name="total[]" id="total_' + count + '" placeholder="Total" class="form-control total inputfield-details" readonly autocomplete="off" step="0.01"></td>';

  htmlRow += '</tr>';
  return htmlRow;
}

function limpiarTablaFactura() {
    document.querySelector('#invoice-form [name=operacion_emision]')?.remove();
    document.getElementById('invoice-form')?.dispatchEvent(new Event('izzy:form-baseline',{bubbles:true}));
    $("#invoice-form #invoiceItem > tbody").empty();
    let count = 0;
    $('#invoiceItem').append(generarFilaFactura(count));
    $('#invoice-form #bill_row, #bill_row').val(count);
    $("#invoice-form .tableFixHead").scrollTop(function () { return this.scrollHeight; });
    enfocarFilaFactura(count);
}

function limpiarTablaFacturaDetalles(count) {
    count = parseInt(count || 0, 10);
    if (isNaN(count) || count < 0) {
        count = 0;
    }

    $("#invoice-form #invoiceItem > tbody").empty();
    $('#invoiceItem').append(generarFilaFactura(count));
    $('#invoice-form #bill_row, #bill_row').val(count);
    $("#invoice-form .tableFixHead").scrollTop(function () { return this.scrollHeight; });
    enfocarFilaFactura(count);
}

function addRowFacturas() {
    let count = obtenerSiguienteIndiceFilaFactura();
    $('#invoiceItem').append(generarFilaFactura(count));
    $('#invoice-form #bill_row, #bill_row').val(count);
    $("#invoice-form .tableFixHead").scrollTop(function () { return this.scrollHeight; });
    enfocarFilaFactura(count);
    return count;
}

// Función para actualizar la descripción y medida cuando se carga un producto
// (Esta función debe ser llamada desde donde se carga la información del producto)
function actualizarTextoProducto(index, nombreProducto, medidaProducto) {
    // Actualizar inputs ocultos
    $("#productName_" + index).val(nombreProducto);
    $("#medida_" + index).val(medidaProducto);
    
    // Actualizar textos visibles
    $("#productName_text_" + index).text(nombreProducto || "Descripción del Producto");
    $("#medida_text_" + index).text(medidaProducto || "Medida");
}

/* =========================================================
   CONTROL SEGURO DE FILAS DE FACTURA
   ---------------------------------------------------------
   No usamos .closest("tr").index() para identificar la fila,
   porque al borrar filas el índice visual cambia, pero los IDs
   reales siguen siendo productos_id_#, quantity_#, price_#, etc.
   Estas funciones mantienen el correlativo estable y evitan que
   al quitar una línea se escriba en la fila equivocada o se congele
   el flujo de agregar/quitar productos.
========================================================= */
function obtenerRowIndexFacturaDesdeElemento(elemento) {
    var $tr = $(elemento).closest('tr');
    var rowIndex = parseInt($tr.attr('data-row-id') || $tr.data('row-id'), 10);

    if (!isNaN(rowIndex) && rowIndex >= 0) {
        return rowIndex;
    }

    var $campo = $tr.find('[id^="productos_id_"], [id^="bar-code-id_"], [id^="quantity_"], [id^="price_"], [id^="discount_"], [id^="total_"]').first();

    if ($campo.length > 0) {
        var id = String($campo.attr('id') || '');
        var match = id.match(/_(\d+)$/);

        if (match && match[1] !== undefined) {
            rowIndex = parseInt(match[1], 10);

            if (!isNaN(rowIndex) && rowIndex >= 0) {
                $tr.attr('data-row-id', rowIndex);
                return rowIndex;
            }
        }
    }

    rowIndex = $tr.index();
    return (!isNaN(rowIndex) && rowIndex >= 0) ? rowIndex : 0;
}

function obtenerMayorIndiceFilaFactura() {
    var mayor = -1;

    $('#invoice-form #invoiceItem [id^="productos_id_"]').each(function () {
        var id = String($(this).attr('id') || '');
        var match = id.match(/_(\d+)$/);

        if (match && match[1] !== undefined) {
            var numero = parseInt(match[1], 10);

            if (!isNaN(numero) && numero > mayor) {
                mayor = numero;
            }
        }
    });

    return mayor;
}

function sincronizarBillRowFactura() {
    var mayor = obtenerMayorIndiceFilaFactura();

    if (mayor < 0) {
        mayor = 0;
    }

    $('#invoice-form #bill_row, #bill_row').val(mayor);
    return mayor;
}

function obtenerSiguienteIndiceFilaFactura() {
    var mayor = obtenerMayorIndiceFilaFactura();
    return mayor < 0 ? 0 : mayor + 1;
}

function filaFacturaTieneProducto(rowIndex) {
    var pid = $('#invoice-form #invoiceItem #productos_id_' + rowIndex).val();
    var barcode = $('#invoice-form #invoiceItem #bar-code-id_' + rowIndex).val();
    var nombre = $('#invoice-form #invoiceItem #productName_' + rowIndex).val();
    var precio = normalizarNumeroFactura($('#invoice-form #invoiceItem #price_' + rowIndex).val());

    return !!(
        (pid && pid !== '' && pid !== '0') ||
        (barcode && barcode !== '') ||
        (nombre && nombre !== '' && nombre !== 'Descripción del Producto') ||
        precio > 0
    );
}

function asegurarFilaFacturaDisponible(rowIndex) {
    rowIndex = parseInt(rowIndex, 10);

    if (!isNaN(rowIndex) && rowIndex >= 0 && $('#invoice-form #invoiceItem #productos_id_' + rowIndex).length > 0) {
        return rowIndex;
    }

    var primeraLibre = null;

    $('#invoice-form #invoiceItem [id^="productos_id_"]').each(function () {
        if (primeraLibre !== null) {
            return;
        }

        var id = String($(this).attr('id') || '');
        var match = id.match(/_(\d+)$/);

        if (match && match[1] !== undefined) {
            var numero = parseInt(match[1], 10);

            if (!filaFacturaTieneProducto(numero)) {
                primeraLibre = numero;
            }
        }
    });

    if (primeraLibre !== null) {
        return primeraLibre;
    }

    return addRowFacturas();
}

function asegurarFilaVaciaFinalFactura() {
    var tieneFilaVacia = false;

    $('#invoice-form #invoiceItem [id^="productos_id_"]').each(function () {
        var id = String($(this).attr('id') || '');
        var match = id.match(/_(\d+)$/);

        if (match && match[1] !== undefined) {
            var numero = parseInt(match[1], 10);

            if (!filaFacturaTieneProducto(numero)) {
                tieneFilaVacia = true;
                return false;
            }
        }
    });

    if (!tieneFilaVacia) {
        addRowFacturas();
    }
}

function enfocarFilaFactura(rowIndex) {
    ambito.timeout(function () {
        $('#invoice-form #invoiceItem #bar-code-id_' + rowIndex).trigger('focus').select();
    }, 50);
}


$(() => {
    $("#invoice-form #invoiceItem #bar-code-id_0").focus();

    $(document).on('click', '#checkAll', function() {
        $(".itemRow").prop("checked", this.checked);
    });
    $(document).on('click', '.itemRow', function() {
        if ($('.itemRow:checked').length == $('.itemRow').length) {
            $('#checkAll').prop('checked', true);
        } else {
            $('#checkAll').prop('checked', false);
        }
    });
    var count = $(".itemRow").length;
    $(document).on('click', '#addRows', function() {
        if ($("#invoice-form #cliente").val() != "") {
            addRowFacturas();
        } else {
            showNotify('error', 'Error', 'Lo sentimos no puede agregar más filas, debe seleccionar un usuario antes de poder continuar');
        }
    });
    $(document).on('click', '#removeRows', function() {
        if ($('.itemRow').is(':checked')) {
            $(".itemRow:checked").each(function() {
                $(this).closest('tr').remove();
                count--;
            });

            $('#checkAll').prop('checked', false);

            if ($('#invoice-form #invoiceItem tbody tr').length === 0) {
                $('#invoiceItem').append(generarFilaFactura(0));
                $('#invoice-form #bill_row, #bill_row').val(0);
                enfocarFilaFactura(0);
            } else {
                sincronizarBillRowFactura();
                asegurarFilaVaciaFinalFactura();
            }

            calculateTotalFacturas();
        } else {
            showNotify('error', 'Error', 'Lo sentimos debe seleccionar una fila antes de intentar eliminarla');
        }
    });
    $(document).on('blur', "[id^=quantity_]", function() {
        calculateTotalFacturas();
    });
    $(document).on('keyup', "[id^=quantity_]", function() {
        calculateTotalFacturas();
    });
    $(document).on('blur', "[id^=price_]", function() {
        calculateTotalFacturas();
    });
    $(document).on('keyup', "[id^=price_]", function() {
        calculateTotalFacturas();
    });
    $(document).on('blur', "[id^=discount_]", function() {
        calculateTotalFacturas();
    });
    $(document).on('keyup', "[id^=discount_]", function() {
        calculateTotalFacturas();
    });
    $(document).on('blur', "#taxRate", function() {
        calculateTotalFacturas();
    });
    $(document).on('blur', "#amountPaid", function() {
        var amountPaid = $(this).val();
        var totalAftertax = $('#totalAftertax').val();
        if (amountPaid && totalAftertax) {
            totalAftertax = totalAftertax - amountPaid;
            $('#amountDue').val(totalAftertax);
        } else {
            $('#amountDue').val(totalAftertax);
        }
    });
    $(document).on('click', '.deleteInvoice', function(e) {
        e.preventDefault();

        var id = $(this).attr("id");

        if (!id) {
            if (typeof showNotify === 'function') {
                showNotify('error', 'Registro no válido', 'No se pudo identificar la factura que desea eliminar.');
            }
            return false;
        }

        swal({
            title: 'Eliminar factura',
            text: '¿Está seguro de eliminar esta factura?',
            icon: 'warning',
            buttons: {
                cancel: {
                    text: 'No, conservar',
                    visible: true,
                    closeModal: true
                },
                confirm: {
                    text: 'Sí, eliminar',
                    closeModal: false
                }
            },
            dangerMode: true,
            closeOnEsc: false,
            closeOnClickOutside: false
        }).then(function(confirmarEliminacion) {
            if (confirmarEliminacion !== true) {
                return false;
            }

            $.ajax({
                url: 'action.php',
                method: 'POST',
                dataType: 'json',
                data: {
                    id: id,
                    action: 'delete_invoice'
                },
                success: function(response) {
                    if (response && response.status == 1) {
                        $('#' + id).closest('tr').remove();
                        swal.close();

                        if (typeof showNotify === 'function') {
                            showNotify('success', 'Factura eliminada', 'La factura fue eliminada correctamente.');
                        }
                        return;
                    }

                    swal.close();

                    if (typeof showNotify === 'function') {
                        showNotify(
                            'error',
                            'No se pudo eliminar',
                            response && response.message
                                ? response.message
                                : 'No se pudo eliminar la factura.'
                        );
                    }
                },
                error: function() {
                    swal.close();

                    if (typeof showNotify === 'function') {
                        showNotify('error', 'Error de comunicación', 'No se pudo eliminar la factura.');
                    }
                }
            });
        });

        return false;
    });
});

// =====================
// Utilidades
// =====================

var cacheISVFacturaEscritorio = {};

function normalizarNumeroFactura(valor) {
    valor = String(valor || '0')
        .replace(/L/g, '')
        .replace(/\s/g, '')
        .replace(/[^\d.,-]/g, '');

    if (valor === '') return 0;

    // Caso: 7,355.40 formato USA
    if (valor.includes(',') && valor.includes('.')) {
        valor = valor.replace(/,/g, '');
    }
    // Caso: 7355,40 formato latino
    else if (valor.includes(',') && !valor.includes('.')) {
        valor = valor.replace(/,/g, '.');
    }
    // Caso: 15.00 queda igual, NO quitar el punto
    else {
        valor = valor;
    }

    var numero = parseFloat(valor);
    return isNaN(numero) ? 0 : numero;
}

function fetchISVPercentSync(isv_id) {
    isv_id = parseInt(isv_id, 10);

    if (!isv_id || isv_id <= 0) {
        return 0;
    }

    if (cacheISVFacturaEscritorio[isv_id] !== undefined) {
        return cacheISVFacturaEscritorio[isv_id];
    }

    // Valor seguro inmediato mientras la consulta se resuelve en segundo plano.
    var porcentaje = (isv_id === 1 ? 15 : (isv_id === 2 ? 18 : 0));
    cacheISVFacturaEscritorio[isv_id] = porcentaje;

    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL; ?>core/getISV.php',
        data: {
            isv_id: isv_id
        },
        dataType: 'json',
        success: function(response) {
            if (response && response.success === true && response.valor !== undefined) {
                porcentaje = normalizarNumeroFactura(response.valor);
            } else if (response && response.valor !== undefined) {
                porcentaje = normalizarNumeroFactura(response.valor);
            } else if ($.isArray(response) && response.length > 0) {
                porcentaje = normalizarNumeroFactura(response[0]);
            } else if (typeof response === 'number' || typeof response === 'string') {
                porcentaje = normalizarNumeroFactura(response);
            }

            cacheISVFacturaEscritorio[isv_id] = porcentaje;
            actualizarLabelsISVFactura();
        },
        error: function(xhr) {
            // Conserva el valor seguro almacenado sin bloquear la UI.
        }
    });

    return porcentaje;
}

function fetchISVPercent(isv_id) {
    return new Promise(function (resolve) {
        var porcentaje = fetchISVPercentSync(isv_id);
        resolve(porcentaje);
    });
}

/* =========================================================
   INICIO - LABELS DINÁMICOS ISV FACTURACIÓN
   ---------------------------------------------------------
   Actualiza los textos del footer:
   - ISV id=1 según tabla isv.valor
   - ISV id=2 según tabla isv.valor

   Ejemplo:
   isv_id 1 = 15.00 => ISV 15%:
   isv_id 2 = 20.00 => ISV 20%:
   ========================================================= */

   function formatearPorcentajeLabelISVFactura(valor) {
    valor = normalizarNumeroFactura(valor);

    if (valor <= 0) {
        return '';
    }

    if (Number.isInteger(valor)) {
        return valor.toString();
    }

    return valor.toFixed(2).replace(/\.?0+$/, '');
}

function actualizarLabelsISVFactura() {
    var porcentajeISV1 = 0;
    var porcentajeISV2 = 0;

    if (typeof fetchISVPercentSync === 'function') {
        porcentajeISV1 = fetchISVPercentSync(1);
        porcentajeISV2 = fetchISVPercentSync(2);
    }

    var textoISV1 = 'ISV';
    var textoISV2 = 'ISV';

    if (porcentajeISV1 > 0) {
        textoISV1 = 'ISV ' + formatearPorcentajeLabelISVFactura(porcentajeISV1) + '%';
    }

    if (porcentajeISV2 > 0) {
        textoISV2 = 'ISV ' + formatearPorcentajeLabelISVFactura(porcentajeISV2) + '%';
    }

    /*
      No necesitamos cambiar el HTML.
      Buscamos el label según el textarea del footer.
    */
    if ($('#taxAmountFooter').length) {
        $('#taxAmountFooter').closest('.metric').find('label').text(textoISV1 + ':');
    }

    if ($('#taxAmountFooter18').length) {
        $('#taxAmountFooter18').closest('.metric').find('label').text(textoISV2 + ':');
    }

    /*
      Por si existen labels o contenedores similares fuera del footer.
      No afecta si no existen.
    */
    if ($('#taxAmount').length) {
        $('#taxAmount').closest('.metric').find('label').text(textoISV1 + ':');
    }

    if ($('#taxAmount18').length) {
        $('#taxAmount18').closest('.metric').find('label').text(textoISV2 + ':');
    }
}

/* Ejecutar al cargar la vista */
$(() => {
    ambito.timeout(function () {
        actualizarLabelsISVFactura();
    }, 300);
});

/* =========================================================
   FIN - LABELS DINÁMICOS ISV FACTURACIÓN
   ========================================================= */


/* ===================================================
   CONFIG ISV PROFORMA
   ---------------------------------------------------
   Regla final:
   - Factura normal: calcula ISV según producto.
   - Proforma: calcula ISV según producto SOLO si
     config_id = 6 / "Activar ISV Proforma" tiene activar = 1.
   =================================================== */
window.IZZY_PROFORMA_APLICA_ISV = 0;
window.IZZY_PROFORMA_APLICA_ISV_CARGADO = false;

function facturaActualEsProformaISV() {
    var $proforma = $('#invoice-form #facturas_proforma');

    if (!$proforma.length) {
        return false;
    }

    var tipoInput = String($proforma.attr('type') || '').toLowerCase();

    /*
      Para checkbox/radio se usa SOLO checked.
      No se valida por val(), porque un checkbox puede tener value="1"
      aunque esté apagado.
    */
    if (tipoInput === 'checkbox' || tipoInput === 'radio') {
        return $proforma.is(':checked') === true;
    }

    return String($proforma.val() || '0') === '1';
}

function consultarConfigISVProformaFactura(forzarRecarga) {
    if (window.IZZY_PROFORMA_APLICA_ISV_CARGADO === true && forzarRecarga !== true) {
        return $.Deferred().resolve().promise();
    }

    return $.ajax({
        type: 'GET',
        url: '<?php echo SERVERURL; ?>core/facturas/getIsvConfig.php',
        dataType: 'json',
        cache: false,
        success: function (response) {
            var aplica = 0;

            if (response) {
                if (response.proforma_aplica_isv !== undefined) {
                    aplica = parseInt(response.proforma_aplica_isv || 0, 10);
                } else if (response.activar_isv_proforma !== undefined) {
                    aplica = parseInt(response.activar_isv_proforma || 2, 10) === 1 ? 1 : 0;
                } else if (response.activar !== undefined) {
                    aplica = parseInt(response.activar || 2, 10) === 1 ? 1 : 0;
                }
            }

            window.IZZY_PROFORMA_APLICA_ISV = aplica === 1 ? 1 : 0;
            window.IZZY_PROFORMA_APLICA_ISV_CARGADO = true;

                    },
        error: function (xhr) {
            
            window.IZZY_PROFORMA_APLICA_ISV = 0;
            window.IZZY_PROFORMA_APLICA_ISV_CARGADO = true;
        }
    });
}

function proformaPermiteCalcularISV(forzarRecarga) {
    consultarConfigISVProformaFactura(forzarRecarga === true);

    return parseInt(window.IZZY_PROFORMA_APLICA_ISV || 0, 10) === 1;
}

function documentoActualPermiteCalcularISV(forzarRecarga) {
    if (!facturaActualEsProformaISV()) {
        return true;
    }

    return proformaPermiteCalcularISV(forzarRecarga === true);
}

async function recalcularTodasLineasISVFactura(forzarRecargaConfig) {
    if (forzarRecargaConfig === true) {
        window.IZZY_PROFORMA_APLICA_ISV_CARGADO = false;
        await consultarConfigISVProformaFactura(true);
    } else {
        await consultarConfigISVProformaFactura(false);
    }

    var totalFilas = parseInt($('#bill_row').val() || 0, 10);

    if (isNaN(totalFilas)) {
        totalFilas = 0;
    }

    for (var i = 0; i <= totalFilas; i++) {
        if ($('#price_' + i).length && $('#productos_id_' + i).length && $('#productos_id_' + i).val() !== '') {
            await recalcISVForRow(i);
        }
    }

    calculateTotalFacturas();
}

$(function () {
    consultarConfigISVProformaFactura(true);

    $(document)
        .off('change.isvProformaDocumento', '#invoice-form #facturas_proforma')
        .on('change.isvProformaDocumento', '#invoice-form #facturas_proforma', function () {
            recalcularTodasLineasISVFactura(true);
        });
});


/* ===================================================
   Recalcular ISV por línea
   - Lee: quantity_{row}, price_{row}, discount_{row}
   - Lee flags: isv1_flag_{row}, isv2_flag_{row}
   - Respeta: isv_{row} (1 = grava, 0 = exento)
   - Escribe: valor_isv_{row} (id=1), valor_isv1_{row} (id=2)
   =================================================== */
  async function recalcISVForRow(row){
    const grava   = parseInt($('#invoice-form #invoiceItem #isv_' + row).val() || '0', 10);
    const qty     = parseFloat($('#invoice-form #invoiceItem #quantity_' + row).val()  || '1') || 1;
    const price   = parseFloat($('#invoice-form #invoiceItem #price_'    + row).val()  || '0') || 0;
    const disc    = parseFloat($('#invoice-form #invoiceItem #discount_' + row).val()  || '0') || 0;

    /*
     * Si es proforma y la configuración 'Activar ISV Proforma' está apagada,
     * la línea queda sin ISV aunque el producto tenga ISV activo.
     */
    if (typeof documentoActualPermiteCalcularISV === 'function' && documentoActualPermiteCalcularISV(false) === false) {
        if ($('#valor_isv_'  + row).length)  $('#valor_isv_'  + row).val('0.00');
        if ($('#valor_isv1_' + row).length)  $('#valor_isv1_' + row).val('0.00');
        return;
    }

    // Base neta (no negativa)
    let base = (price * qty) - disc;
    if (base < 0) base = 0;

    // Flags de ISV (1/0)
    var flag1 = parseInt($('#isv1_flag_' + row).val() || '0', 10) === 1;
    var flag2 = parseInt($('#isv2_flag_' + row).val() || '0', 10) === 1;

    /*
     * Si el producto grava ISV pero no trae marcado isv1/isv2,
     * se aplica ISV id=1 por defecto. Esto evita que proforma quite el ISV
     * cuando Activar ISV Proforma = 1 y el producto solo trae isv_venta/impuesto_venta.
     */
    if (grava === 1 && flag1 === false && flag2 === false) {
        flag1 = true;
    }

    let val1 = 0, val2 = 0;

    if (grava === 1 && flag1){
        const p1 = await fetchISVPercent(1);           // ej 15
        val1 = base * ( (parseFloat(p1)||0) / 100.0 );  // a decimal
    }
    if (grava === 1 && flag2){
        const p2 = await fetchISVPercent(2);           // ej 18
        val2 = base * ( (parseFloat(p2)||0) / 100.0 );
    }

    if ($('#valor_isv_'  + row).length)  $('#valor_isv_'  + row).val(val1.toFixed(2));
    if ($('#valor_isv1_' + row).length)  $('#valor_isv1_' + row).val(val2.toFixed(2));
}

// =====================
// Recalculador general
// =====================
function calculateTotalFacturas() {
    var productosPantalla = [];
    if (typeof actualizarLabelsISVFactura === 'function') {
        actualizarLabelsISVFactura();
    }

    var totalAmount   = 0; // suma de (precio * cantidad) SIN ISV y SIN descuento
    var totalGeneral  = 0; // alias del anterior en tu código
    var totalDiscount = 0;
    var totalISV1     = 0; // suma de valor_isv_*  => ISV id=1
    var totalISV2     = 0; // suma de valor_isv1_* => ISV id=2

    $("[id^='price_']").each(function() {
        var id = $(this).attr('id').replace("price_", '');

        var price     = parseFloat($('#price_' + id).val()) || 0;
        var discount  = parseFloat($('#discount_' + id).val()) || 0;
        var quantity  = parseFloat($('#quantity_' + id).val()) || 1;

        var isv1_line = parseFloat($('#valor_isv_' + id).val()) || 0;
        var isv2_line = parseFloat($('#valor_isv1_' + id).val()) || 0;

        var lineBase = price * quantity; // sin ISV, sin descuento

        $('#total_' + id).val(customRound(lineBase - discount).toFixed(4));

        var nombre = $('#productName_' + id).val();
        if (nombre) productosPantalla.push({nombre, cantidad:quantity, descuento:discount, importe:Math.max(0, lineBase - discount)});

        totalAmount   += lineBase;
        totalGeneral  += lineBase;
        totalDiscount += discount;
        totalISV1     += isv1_line;
        totalISV2     += isv2_line;
    });

    // Subtotales internos sin formato
    $('#subTotal').val(parseFloat(totalAmount).toFixed(2));
    $('#taxDescuento').val(parseFloat(totalDiscount).toFixed(2));
    $('#taxAmount').val(parseFloat(totalISV1).toFixed(2));

    if ($('#taxAmount18').length) {
        $('#taxAmount18').val(parseFloat(totalISV2).toFixed(2));
    }

    // Formato visual para footer
    var fmt = function(n) {
        return parseFloat(n || 0)
            .toFixed(2)
            .replace(/\B(?=(\d{3})+(?!\d))/g, ",");
    };

    $('#subTotalFooter').val(fmt(totalAmount));
    $('#taxDescuentoFooter').val(fmt(totalDiscount));
    $('#taxAmountFooter').val(fmt(totalISV1));

    if ($('#taxAmountFooter18').length) {
        $('#taxAmountFooter18').val(fmt(totalISV2));
    }

    // Total general = Subtotal + ISV id=1 + ISV id=2 - descuentos
    var total = (totalAmount + totalISV1 + totalISV2) - totalDiscount;

    $('#subTotalImporte').val(fmt(totalGeneral));
    $('#totalAftertax').val(fmt(total));
    $('#totalAftertaxFooter').val(fmt(total));

    // Conversión si aplica
    var totalAftertax = parseFloat(total) || 0;
    var cambioDolar = parseFloat($('#cambioBill').val()) || 1;

    $('#totalHNLBill').val(customRound(parseFloat(totalAftertax * cambioDolar).toFixed(2)));
    var pantalla = {productos:productosPantalla, subtotal:totalAmount, descuento:totalDiscount, isv15:totalISV1, isv18:totalISV2, total};
    if (window.IzzyPantallaCliente) window.IzzyPantallaCliente.actualizar(pantalla);
    else window.IzzyVistaClientePendiente = pantalla;
}

function customRound(number) {
    var truncated = Math.floor(number * 100) / 100;
    var secondDecimal = Math.floor((number * 100) % 10);
    if (secondDecimal >= 5) {
        return parseFloat((truncated + 0.01).toFixed(2));
    } else {
        return parseFloat(truncated.toFixed(2));
    }
}

function cleanFooterValueBill() {
    $('#subTotalFooter').val("");
    $('#taxDescuentoFooter').val("");
    $('#taxAmountFooter').val("");
    if ($('#taxAmountFooter18').length) $('#taxAmountFooter18').val("");
    $('#totalAftertaxFooter').val("");
}
//FIN INVOICE BILL

/*INICIO BARCODE*/
//INICIO FACTURAS
function redondearEnteroCercano(numero) {
    var entero = Math.floor(numero); // Obtenemos la parte entera del número
    var decimal = numero - entero; // Obtenemos la parte decimal

    if (decimal < 0.5) {
        return entero; // Redondeamos hacia abajo si la parte decimal es menor que 0.5
    } else {
        return entero + 1; // Redondeamos hacia arriba si la parte decimal es mayor o igual a 0.5
    }
}

$(() => {
  $("#invoice-form #invoiceItem").on('keypress', '.product-bar-code', function (event) {
    const row_index = obtenerRowIndexFacturaDesdeElemento(this);
    const code = event.which || event.keyCode;

    if (code === 10 || code === 13) { // Enter
      event.preventDefault();
      manejarPresionEnter(row_index); // ya NO pasamos event dentro
      return;
    }
    if (code === 43 || code === 45) { // + / -
      event.preventDefault();
      manejarPresionTeclaMasMenos(code, row_index);
    }
  });
});

async function manejarPresionEnter(row_index) {
  const barCodeInput = $("#invoice-form #invoiceItem #bar-code-id_" + row_index);
  let barcode = barCodeInput.val().trim();
  if (barcode === "") return;

  const url = '<?php echo SERVERURL; ?>core/getProductoBarCode.php';

  // Permitir "cantidad*barcode"
  let cantidad = 1;
  let barcodeValue = barcode;
  if (barcode.includes('*')) {
    const parts = barcode.split('*');
    cantidad = parseFloat(parts[0]) || 1;
    barcodeValue = parts[1] || '';
  }

  $.ajax({
    type: 'POST',
    url: url,
    data: 'barcode=' + encodeURIComponent(barcodeValue),
    async: true,
    success: async function (registro) {
      getTotalFacturasDisponibles();

      let producto = {};
      try { producto = JSON.parse(registro); } catch (e) { producto = {}; }

      // Producto válido
      if (!producto || !producto.nombre) {
        showNotify('error', 'Error', 'Producto no encontrado, por favor corregir');
        barCodeInput.val("");
        return;
      }

      // Si no es servicio: validar bodega/saldo
      if (String(producto.tipo_producto_id) !== "2") {
        if (producto.almacen_id === null || producto.almacen_id === "") {
          swal({
            title: "Error",
            content: {
              element: "span",
              attributes: {
                innerHTML:
                  "Lo sentimos, el producto no está asignado a una bodega. Por favor, " +
                  "<a href='<?php echo SERVERURL; ?>inventario/' " +
                  "style='color: blue; text-decoration: none;' " +
                  "onmouseover='this.style.color=`purple`' onmouseout='this.style.color=`blue`' " +
                  "onmousedown='this.style.color=`purple`' target='_blank'>ingrese el movimiento</a> " +
                  "de este registro antes de continuar."
              }
            },
            icon: "error",
            buttons: { confirm: { text: "Aceptar" } },
            dangerMode: true,
            closeOnEsc: false,
            closeOnClickOutside: false
          });
          return;
        }

        const facturar_cero = await facturarEnCeroAlmacen(producto.almacen_id);
        if ((parseFloat(producto.saldo || 0) <= 0) && (facturar_cero == 'false' || facturar_cero === false)) {
          showNotify('error', 'Error', 'No se puede facturar este producto inventario en cero');
          return;
        }
      }

      // Cantidad si venía en "cantidad*barcode"
      $("#invoice-form #invoiceItem #quantity_" + row_index).val(cantidad);
      $("#invoice-form #invoiceItem #bar-code-id_" + row_index).val(barcodeValue);

      // Setear datos base
      $("#invoice-form #invoiceItem #productName_" + row_index).val(producto.nombre);
      $("#invoice-form #invoiceItem #productName_text_" + row_index).html(producto.nombre);

      $("#invoice-form #invoiceItem #price_" + row_index).val(producto.precio_venta);
      $("#invoice-form #invoiceItem #precio_real_" + row_index).val(producto.precio_venta);
      $("#invoice-form #invoiceItem #productos_id_" + row_index).val(producto.productos_id);

      // ISV: grava 1/0
      $("#invoice-form #invoiceItem #isv_" + row_index).val(producto.impuesto_venta);

      // FLAGS por línea (cuál ISV aplica)
      var productoGravaISV = parseInt(producto.impuesto_venta || producto.isv_venta || 0, 10) === 1;
      var productoFlagISV1 = parseInt(producto.isv1 || 0, 10) === 1 ? 1 : 0;
      var productoFlagISV2 = parseInt(producto.isv2 || 0, 10) === 1 ? 1 : 0;

      // Si grava, pero no trae isv1/isv2, usar ISV id=1 por defecto.
      if (productoGravaISV && productoFlagISV1 === 0 && productoFlagISV2 === 0) {
        productoFlagISV1 = 1;
      }

      if ($('#isv1_flag_' + row_index).length) $('#isv1_flag_' + row_index).val(productoFlagISV1);
      if ($('#isv2_flag_' + row_index).length) $('#isv2_flag_' + row_index).val(productoFlagISV2);

      // % por línea (estos son PORCENTAJES que trae el PHP; ej 15.00 / 18.00)
      // Debes tener inputs hidden por fila: porc_isv_# y porc_isv1_#
      if ($('#porc_isv_' + row_index).length)  $('#porc_isv_' + row_index).val(Number(producto.valor_isv  || 0).toFixed(2));
      if ($('#porc_isv1_' + row_index).length) $('#porc_isv1_' + row_index).val(Number(producto.valor_isv1 || 0).toFixed(2));

      // Montos de ISV (monto $). Los reiniciamos; recalc los calculará.
      if ($('#valor_isv_' + row_index).length)  $('#valor_isv_' + row_index).val('0.00');
      if ($('#valor_isv1_' + row_index).length) $('#valor_isv1_' + row_index).val('0.00');

      // Mayoreo (si la cantidad del código supera el umbral)
      (function actualizarPrecioPorMayoreo() {
        const cm = parseFloat(producto.cantidad_mayoreo || 0);
        const pm = parseFloat(producto.precio_mayoreo || 0);
        const q  = parseFloat($('#invoice-form #invoiceItem #quantity_' + row_index).val()) || 0;
        const pr = parseFloat($('#invoice-form #invoiceItem #precio_real_' + row_index).val()) || 0;
        const nuevo = (cm > 0 && pm > 0 && q >= cm) ? pm : pr;
        $('#invoice-form #invoiceItem #price_' + row_index).val(nuevo);
      })();

      // Otros campos
      $("#invoice-form #invoiceItem #cantidad_mayoreo_" + row_index).val(producto.cantidad_mayoreo);
      $("#invoice-form #invoiceItem #precio_mayoreo_"   + row_index).val(producto.precio_mayoreo);
      $('#invoice-form #invoiceItem #bodega_'           + row_index).val(producto.almacen_id);
      $('#invoice-form #invoiceItem #medida_'           + row_index).val(producto.medida || 'Und');

      // Calcula montos ISV por línea con lo que acabamos de setear
      await recalcISVForRow(row_index);

      // UI
      asegurarFilaVaciaFinalFactura();
      const icon_search = (row_index > 0) ? (row_index - 1) : 0;
      $("#invoice-form #invoiceItem #icon-search-bar_" + row_index).hide();
      $("#invoice-form #invoiceItem #icon-search-bar_" + icon_search).hide();

      calculateTotalFacturas();
    }
  });
}

function manejarPresionTeclaMasMenos(codigoTecla, row_index) {
  // 1) Actualizar cantidad
  var $cant = $("#invoice-form #invoiceItem #quantity_" + row_index);
  var cant  = parseFloat($cant.val()) || 1;
  cant = (codigoTecla === 43) ? (cant + 1) : Math.max(cant - 1, 1);
  $cant.val(cant);

  // 2) Actualizar precio por regla de mayoreo (usa tu función existente)
  actualizarPrecioPorMayoreo(row_index);

  // 3) Recalcular ISV de la línea y totales
  (async () => {
    await recalcularISVLinea(row_index); // alias que llama a recalcISVForRow(row_index)
    calculateTotalFacturas();
  })();
}

$(() => {
    $('#view_bill').on("keydown", function(e) {
        if (e.which === 118) { //TECLA F7 (COBRAR)
            ProcesarFactura();
            e.preventDefault();
        }

        if (e.which === 119) { //TECLA F8 (CLIENTES)
            searchCustomersBill();
            e.preventDefault();
        }

        if (e.which === 120) { //TECLA F9 (Colaboradores)
            serchColaboradoresBill();
            e.preventDefault();
        }

        if (e.which === 121) { //TECLA F10 (APERTURAR CAJA)
            e.preventDefault();
            formAperturaBill();
        }

        if (e.which === 122) { //TECLA F11 (CERRAR CAJA)			
            e.preventDefault();
            if (getConsultarAperturaCaja() != 2) {
                formCierreBill()
            } else {
                showNotify('warning', 'Caja cerrada', 'La caja se encuentra cerrada');
            }
        }
    });
});

//INICIO ADD TASA DE CAMBIO
$(() => {
    $("#modalTasaCambio").on('shown.bs.modal', function() {
        $(this).find('#formTasaCambio #tasa_compra').focus();
    });
});

$("#invoice-form #addCambio").on("click", function(e) {
    e.preventDefault();
    $('#modalTasaCambio #pro_tasaCambio').val("Registro");


    $('#formTasaCambio').attr({
        'data-form': 'save'
    });
    $('#formTasaCambio').attr({
        'action': '<?php echo SERVERURL; ?>ajax/addTasaCambioAjax.php'
    });

    $('#modalTasaCambio').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
});

$("#formTasaCambio").on("submit", function(e) {
    var compra = $('#formTasaCambio #tasa_compra').val();
    var totalUSD = $('#invoice-form #totalAftertax').val();
    var totalHND = 0;

    if (compra > 0) {
        totalHND = totalUSD * compra;
    }

    $('#invoice-form #totalHNLBill').val(parseFloat(totalHND).toFixed(2));

    e.preventDefault();
});
//FIN ADD TASA DE CAMBIO

function modalAyuda() {
    $('#modalAyuda').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
}

// Abrir modal con F1 en cualquier momento
$(document).on('keydown', function (e) {
    if (e.key === 'F1') {
    e.preventDefault(); // Evita la ayuda del navegador
    $('#modalAyuda').modal('show');
    }
});

//INICIO AYUDA
$("#invoice-form #help_factura").on("click", function(e) {
    modalAyuda();
    e.preventDefault();
});

// ===== DESCUENTO PRODUCTO EN FACTURACION: bloque unificado más abajo =====


// ===== INICIO CAMBIAR PRECIO A PRODUCTO EN FACTURACION =====
$(() => {
  $('#invoice-form #invoiceItem').on("keydown", '.product-bar-code', function(e) {
    if (e.which === 112) { // F1
      modalAyuda();
      e.preventDefault();
    }

    if (e.which === 113) { // F2
      e.preventDefault();
    }

    if (e.which === 114) { // F3 -> buscar producto
      listar_productos_factura_buscar();
      var row_index = obtenerRowIndexFacturaDesdeElemento(this);
      var col_index = $(this).closest("td").index();

      $('#formulario_busqueda_productos_facturacion #row').val(row_index);
      $('#formulario_busqueda_productos_facturacion #col').val(col_index);
      $('#modal_buscar_productos_facturacion').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
      });
      e.preventDefault();
    }

    if (e.which === 115) { // F4 -> descuento por producto
      e.preventDefault();
      var elementoF4 = this;

      autorizarAccionEspecialFactura(
        'Aplicar descuento',
        'Descuento de producto en factura',
        function () {
                var row_index = obtenerRowIndexFacturaDesdeElemento(this);
                var col_index = $(this).closest("td").index();

                $('#formDescuentoFacturacion #row_index').val(row_index);
                $('#formDescuentoFacturacion #col_index').val(col_index);

                if ($("#invoice-form #invoiceItem #productos_id_" + row_index).val() != "") {
                  $('#formDescuentoFacturacion')[0].reset();
                  var productos_id = $("#invoice-form #invoiceItem #productos_id_" + row_index).val();
                  var producto     = $("#invoice-form #invoiceItem #productName_" + row_index).val();
                  var precio       = $("#invoice-form #invoiceItem #price_" + row_index).val();

                  $('#formDescuentoFacturacion #descuento_productos_id').val(productos_id);
                  $('#formDescuentoFacturacion #producto_descuento_fact').val(producto);
                  $('#formDescuentoFacturacion #precio_descuento_fact').val(precio);

                  $('#formDescuentoFacturacion #pro_descuento_fact').val("Registrar");

                  getPermisosTipoUsuarioAccesosForms(getPrivilegioTipoUsuario());

                  $('#modalDescuentoFacturacion').modal({
                    show: true,
                    keyboard: false,
                    backdrop: 'static'
                  });
                }
        }
      );
    }

    if (e.which === 117) { // F6 -> modificar precio
      var row_index = obtenerRowIndexFacturaDesdeElemento(this);
      e.preventDefault();

      autorizarAccionEspecialFactura(
        'Modificar precio',
        'Modificación de precio en factura',
        function () {
          abrirEditarPrecioFacturaEscritorio(row_index);
        }
      );
    }
  });
});

// ======================================================
// EDITAR PRECIO - MODAL NUEVO COMPARTIDO CON FACTURA MÓVIL
// Modal requerido: #editarPrecioModal
// Campos requeridos:
//   #producto-precio-index
//   #nuevo-precio-producto
//   #precio-total-preview o los spans:
//   #preview-subtotal, #preview-isv15, #preview-isv18, #preview-total
//   #guardar-precio
// ======================================================
function asegurarPreviewPrecioFacturaEscritorio() {
  var $preview = $('#precio-total-preview');

  if ($preview.length && $preview.is('input')) {
    $preview.replaceWith(
      '<div id="precio-total-preview" class="alert alert-light border mb-0" style="line-height:1.6;">' +
        '<div class="d-flex justify-content-between"><span>Subtotal</span><strong id="preview-subtotal">L. 0.00</strong></div>' +
        '<div class="d-flex justify-content-between"><span>ISV 15%</span><strong id="preview-isv15">L. 0.00</strong></div>' +
        '<div class="d-flex justify-content-between"><span>ISV 18%</span><strong id="preview-isv18">L. 0.00</strong></div>' +
        '<hr class="my-2">' +
        '<div class="d-flex justify-content-between font-weight-bold"><span>Total</span><strong id="preview-total">L. 0.00</strong></div>' +
      '</div>'
    );
  } else if (!$preview.length) {
    return;
  } else if (!$('#preview-subtotal').length) {
    $preview.html(
      '<div class="d-flex justify-content-between"><span>Subtotal</span><strong id="preview-subtotal">L. 0.00</strong></div>' +
      '<div class="d-flex justify-content-between"><span>ISV 15%</span><strong id="preview-isv15">L. 0.00</strong></div>' +
      '<div class="d-flex justify-content-between"><span>ISV 18%</span><strong id="preview-isv18">L. 0.00</strong></div>' +
      '<hr class="my-2">' +
      '<div class="d-flex justify-content-between font-weight-bold"><span>Total</span><strong id="preview-total">L. 0.00</strong></div>'
    );
  }
}

function formatMoneyPreviewFacturaEscritorio(value) {
  value = parseFloat(value || 0);
  return value.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

function setPrecioPreviewFacturaEscritorio(subtotal, isv15, isv18, total) {
  asegurarPreviewPrecioFacturaEscritorio();

  subtotal = parseFloat(subtotal || 0);
  isv15 = parseFloat(isv15 || 0);
  isv18 = parseFloat(isv18 || 0);
  total = parseFloat(total || 0);

  if ($('#preview-subtotal').length) $('#preview-subtotal').text('L. ' + formatMoneyPreviewFacturaEscritorio(subtotal));
  if ($('#preview-isv15').length) $('#preview-isv15').text('L. ' + formatMoneyPreviewFacturaEscritorio(isv15));
  if ($('#preview-isv18').length) $('#preview-isv18').text('L. ' + formatMoneyPreviewFacturaEscritorio(isv18));
  if ($('#preview-total').length) $('#preview-total').text('L. ' + formatMoneyPreviewFacturaEscritorio(total));

  // Compatibilidad con el modal viejo donde la vista previa era un input.
  if ($('#precio-total-preview').length && $('#precio-total-preview').is('input')) {
    $('#precio-total-preview').val(
      'Subtotal: L. ' + formatMoneyPreviewFacturaEscritorio(subtotal) +
      ' | ISV 15%: L. ' + formatMoneyPreviewFacturaEscritorio(isv15) +
      ' | ISV 18%: L. ' + formatMoneyPreviewFacturaEscritorio(isv18) +
      ' | Total: L. ' + formatMoneyPreviewFacturaEscritorio(total)
    );
  }
}

function limpiarPrecioPreviewFacturaEscritorio() {
  asegurarPreviewPrecioFacturaEscritorio();

  if ($('#preview-subtotal').length) $('#preview-subtotal').text('L. 0.00');
  if ($('#preview-isv15').length) $('#preview-isv15').text('L. 0.00');
  if ($('#preview-isv18').length) $('#preview-isv18').text('L. 0.00');
  if ($('#preview-total').length) $('#preview-total').text('L. 0.00');

  if ($('#precio-total-preview').length && $('#precio-total-preview').is('input')) {
    $('#precio-total-preview').val('');
  }
}

function obtenerPorcentajeISVFacturaEscritorio(isvId) {
  var porcentaje = 0;

  if (typeof fetchISVPercentSync === 'function') {
    porcentaje = parseFloat(fetchISVPercentSync(isvId)) || 0;
  }

  if (porcentaje <= 0 && isvId === 1) {
    porcentaje = ISV_CACHE[1]?.valor || 0;
  }

  // Fallback seguro para no romper vista previa si la consulta global no existe.
  if (porcentaje <= 0) {
    if (parseInt(isvId, 10) === 1) porcentaje = 15;
    if (parseInt(isvId, 10) === 2) porcentaje = 18;
  }

  return porcentaje;
}

function abrirEditarPrecioFacturaEscritorio(row_index) {
  // Si no se pasó row_index, intentar obtener la fila activa
  if (row_index === undefined || row_index === null) {
    // Buscar la fila que tiene el foco o la última fila con producto
    var $focusedRow = $('#invoice-form #invoiceItem tbody tr:has(input:focus)');
    if ($focusedRow.length) {
      row_index = $focusedRow.index();
    } else {
      // Buscar la última fila que tiene un producto cargado
      var totalFilas = parseInt($('#bill_row').val(), 10) || 0;
      for (var i = totalFilas; i >= 0; i--) {
        var pid = $('#productos_id_' + i).val();
        if (pid && pid !== '' && pid !== '0') {
          row_index = i;
          break;
        }
      }
    }
  }
  
  row_index = parseInt(row_index, 10);
  
  if (isNaN(row_index) || row_index < 0) {
    showNotify('error', 'Error', 'No se pudo identificar la línea del producto');
    return;
  }

  var productos_id = $('#invoice-form #invoiceItem #productos_id_' + row_index).val();
  var producto = $('#invoice-form #invoiceItem #productName_' + row_index).val();
  var precioActual = parseFloat($('#invoice-form #invoiceItem #price_' + row_index).val()) || 0;

  if (!productos_id || productos_id === '' || productos_id === '0') {
    var barcode = $('#bar-code-id_' + row_index).val();
    if (barcode && barcode !== '') {
      showNotify('warning', 'Atención', 'El producto se agregó por código, pero falta el ID. Por favor, selecciónelo nuevamente de la lista.');
    } else {
      showNotify('error', 'Error', 'Debe seleccionar un producto antes de modificar el precio');
    }
    return;
  }

  $('#producto-precio-index').val(row_index);
  $('#nuevo-precio-producto').val(precioActual > 0 ? precioActual.toFixed(2) : '');

  if ($('#editarPrecioModalLabel').length) {
    $('#editarPrecioModalLabel').html('<i class="fas fa-dollar-sign"></i> Editar Precio');
  }

  actualizarVistaNuevoPrecioFacturaEscritorio();

  $('#editarPrecioModal').modal({
    show: true,
    keyboard: false,
    backdrop: 'static'
  });
}

function actualizarVistaNuevoPrecioFacturaEscritorio() {
  var row_index = parseInt($('#producto-precio-index').val(), 10);
  var nuevoPrecio = parseFloat($('#nuevo-precio-producto').val()) || 0;

  if (Number.isNaN(row_index) || row_index < 0 || nuevoPrecio <= 0) {
    limpiarPrecioPreviewFacturaEscritorio();
    return;
  }

  var cantidad = parseFloat($('#invoice-form #invoiceItem #quantity_' + row_index).val()) || 1;
  var descuento = parseFloat($('#invoice-form #invoiceItem #discount_' + row_index).val()) || 0;
  var grava = parseInt($('#invoice-form #invoiceItem #isv_' + row_index).val() || '0', 10);
  var flag1 = parseInt($('#isv1_flag_' + row_index).val() || '0', 10) === 1;
  var flag2 = parseInt($('#isv2_flag_' + row_index).val() || '0', 10) === 1;

  var subtotal = (nuevoPrecio * cantidad) - descuento;
  if (subtotal < 0) subtotal = 0;

  var isv15 = 0;
  var isv18 = 0;

  if (grava === 1 && flag1) {
    var p1 = obtenerPorcentajeISVFacturaEscritorio(1);
    isv15 = subtotal * (p1 / 100);
  }

  if (grava === 1 && flag2) {
    var p2 = obtenerPorcentajeISVFacturaEscritorio(2);
    isv18 = subtotal * (p2 / 100);
  }

  var total = subtotal + isv15 + isv18;

  setPrecioPreviewFacturaEscritorio(subtotal, isv15, isv18, total);
}

function guardarPrecioFacturaEscritorio() {
  var row_index = parseInt($('#producto-precio-index').val(), 10);
  var nuevoPrecio = parseFloat($('#nuevo-precio-producto').val()) || 0;

  if (Number.isNaN(row_index) || row_index < 0) {
    showNotify('error', 'Error', 'No se pudo identificar la línea del producto');
    return;
  }

  if (nuevoPrecio <= 0) {
    showNotify('warning', 'Advertencia', 'El precio debe ser mayor a cero');
    $('#nuevo-precio-producto').focus();
    return;
  }

  var cantidad = parseFloat($('#invoice-form #invoiceItem #quantity_' + row_index).val()) || 1;
  var descuentoActual = parseFloat($('#invoice-form #invoiceItem #discount_' + row_index).val()) || 0;
  var totalLinea = nuevoPrecio * cantidad;

  if (descuentoActual > totalLinea) {
    showNotify('warning', 'Advertencia', 'El descuento actual es mayor al nuevo precio total. Ajuste primero el descuento.');
    return;
  }

  $('#invoice-form #invoiceItem #price_' + row_index).val(nuevoPrecio.toFixed(2));
  $('#invoice-form #invoiceItem #precio_real_' + row_index).val(nuevoPrecio.toFixed(2));

  (async () => {
    await recalcularISVLinea(row_index);
    calculateTotalFacturas();
    $('#editarPrecioModal').modal('hide');
    showNotify('success', 'Éxito', 'Precio actualizado correctamente');
  })();
}

$(document).off('input.editarPrecioFacturaEscritorio keyup.editarPrecioFacturaEscritorio change.editarPrecioFacturaEscritorio', '#nuevo-precio-producto');
$(document).on('input.editarPrecioFacturaEscritorio keyup.editarPrecioFacturaEscritorio change.editarPrecioFacturaEscritorio', '#nuevo-precio-producto', function () {
  actualizarVistaNuevoPrecioFacturaEscritorio();
});

$(document).off('click.guardarPrecioFacturaEscritorio', '#guardar-precio');
$(document).on('click.guardarPrecioFacturaEscritorio', '#guardar-precio', function (e) {
  e.preventDefault();
  guardarPrecioFacturaEscritorio();
});

$(document).off('keydown.guardarPrecioFacturaEscritorio', '#editarPrecioModal #nuevo-precio-producto');
$(document).on('keydown.guardarPrecioFacturaEscritorio', '#editarPrecioModal #nuevo-precio-producto', function (e) {
  if (e.which === 13) {
    e.preventDefault();
    guardarPrecioFacturaEscritorio();
  }
});

$('#editarPrecioModal').off('shown.bs.modal.editarPrecioFacturaEscritorio');
$('#editarPrecioModal').on('shown.bs.modal.editarPrecioFacturaEscritorio', function () {
  $('#nuevo-precio-producto').trigger('focus').select();
});

$('#editarPrecioModal').off('hidden.bs.modal.editarPrecioFacturaEscritorio');
$('#editarPrecioModal').on('hidden.bs.modal.editarPrecioFacturaEscritorio', function () {
  if ($('#editar-precio-form').length && $('#editar-precio-form')[0]) {
    $('#editar-precio-form')[0].reset();
  }

  limpiarPrecioPreviewFacturaEscritorio();
  $('#producto-precio-index').val('');
});
// ===== FIN CAMBIAR PRECIO A PRODUCTO EN FACTURACION =====
//FIN FACTURAS

function facturarEnCeroAlmacen(almacen_id) {
    var url = '<?php echo SERVERURL; ?>core/getFacturarCeroAlmacen.php';
    return $.ajax({
        type: 'POST',
        url: url,
        data: {almacen_id: almacen_id},
        dataType: 'json'
    }).then(function(response) {
        return !!(response && response.success && response.facturar_cero);
    }, function() {
        return false;
    });
}

// ======================================================
// INICIO ESTADOS PROFORMA + REBAJAR INVENTARIO PROFORMA
// ======================================================
//
// IMPORTANTE:
// En tu HTML el checkbox de inventario es:
// id="proforma_bajar_inventario"
// name="proforma_bajar_inventario"
//
// Este bloque consulta:
// core/facturas/facturaMovil.php?getConfigFacturaMovil=1
//
// Respuesta esperada:
// {
//   success: true,
//   proforma_activa: 1,
//   proforma_rebajar_inventario: 1
// }
// ======================================================

function normalizarActivoFactura(valor) {
    return valor === true || valor === 1 || valor === '1';
}

function getCheckBajarInventarioProforma() {
    // Principal: este es el ID que tienes en tu HTML actual.
    var $check = $('#invoice-form #proforma_bajar_inventario');

    // Compatibilidad por si en otra pantalla lo tienes con el nombre anterior.
    if (!$check.length) {
        $check = $('#invoice-form #bajar_inventario_proforma');
    }

    return $check;
}

function actualizarUIProformaFacturaNormal(activo, rebajarInventarioDefault) {
    activo = normalizarActivoFactura(activo);
    rebajarInventarioDefault = normalizarActivoFactura(rebajarInventarioDefault);

    var $proforma = $('#invoice-form #facturas_proforma');
    var $labelProforma = $('#invoice-form #label_facturas_proforma');

    if (!$proforma.length) {
                return;
    }

    // Forzado real del checkbox Proforma
    $proforma.prop('checked', activo);

    if ($proforma[0]) {
        $proforma[0].checked = activo;
    }

    $proforma.val(activo ? 1 : 0);

    if (activo) {
        $proforma.attr('checked', 'checked');
    } else {
        $proforma.removeAttr('checked');
    }

    // Label visual Proforma
    $labelProforma
        .removeClass('badge-light badge-secondary badge-info text-white')
        .addClass(activo ? 'badge-info text-white' : 'badge-light')
        .html(activo ? 'Sí' : 'No');

    // Mostrar/Ocultar y aplicar default de rebajar inventario
    mostrarOpcionesInventarioProforma(activo, rebajarInventarioDefault);

    }

function mostrarOpcionesInventarioProforma(mostrar, rebajarInventarioDefault) {
    mostrar = normalizarActivoFactura(mostrar);
    rebajarInventarioDefault = normalizarActivoFactura(rebajarInventarioDefault);

    var $container = $('#invoice-form #proforma_rebajar_inventario_container');
    var $check = getCheckBajarInventarioProforma();
    var $label = $('#invoice-form #label_bajar_inventario_proforma');

    if (!$container.length) {
                return;
    }

    if (mostrar) {
        $container.attr('style', 'display:flex !important;');

        if ($check.length) {
            $check.prop('checked', rebajarInventarioDefault);

            if ($check[0]) {
                $check[0].checked = rebajarInventarioDefault;
            }

            $check.val(rebajarInventarioDefault ? 1 : 0);

            if (rebajarInventarioDefault) {
                $check.attr('checked', 'checked');
            } else {
                $check.removeAttr('checked');
            }
        }

        $label
            .removeClass('badge-success badge-light text-white')
            .addClass(rebajarInventarioDefault ? 'badge-success text-white' : 'badge-light')
            .html(rebajarInventarioDefault ? 'Sí' : 'No');

    } else {
        $container.attr('style', 'display:none !important;');

        if ($check.length) {
            $check.prop('checked', false);

            if ($check[0]) {
                $check[0].checked = false;
            }

            $check.removeAttr('checked');
            $check.val(0);
        }

        $label
            .removeClass('badge-success text-white')
            .addClass('badge-light')
            .html('No');
    }
}

function actualizarLabelBajarInventarioProforma() {
    var $check = getCheckBajarInventarioProforma();
    var activo = $check.is(':checked');

    $check.val(activo ? 1 : 0);

    $('#invoice-form #label_bajar_inventario_proforma')
        .removeClass('badge-success badge-light text-white')
        .addClass(activo ? 'badge-success text-white' : 'badge-light')
        .html(activo ? 'Sí' : 'No');
}

function consultarConfigProformaFacturaNormal() {
    var url = '<?php echo SERVERURL; ?>core/facturas/facturaMovil.php?getConfigFacturaMovil=1';

    $.ajax({
        type: 'GET',
        url: url,
        dataType: 'json',
        cache: false
    }).done(function (res) {
        
        var proformaActiva = 0;
        var rebajarInventarioProforma = 0;

        if (res && res.success === true) {
            proformaActiva = parseInt(res.proforma_activa || 0, 10);
            rebajarInventarioProforma = parseInt(res.proforma_rebajar_inventario || 0, 10);
        }

        actualizarUIProformaFacturaNormal(
            proformaActiva === 1,
            rebajarInventarioProforma === 1
        );

        if (typeof recalcularTodasLineasISVFactura === 'function') {
            recalcularTodasLineasISVFactura(true);
        }

    }).fail(function (xhr) {
        
        // Si falla la consulta, por seguridad queda apagado visualmente.
        actualizarUIProformaFacturaNormal(false, false);
    });
}

$(function () {
    // Estado inicial visual
    actualizarUIProformaFacturaNormal(false, false);

    // Consultar configuración real
    consultarConfigProformaFacturaNormal();

    // Cambio manual de Proforma
    $(document).off('change.facturaProforma', '#invoice-form #facturas_proforma');
    $(document).on('change.facturaProforma', '#invoice-form #facturas_proforma', function () {
        var activo = $(this).is(':checked');

        // Cuando el usuario lo activa manualmente, respetamos cómo esté el check de inventario.
        var rebajarActual = getCheckBajarInventarioProforma().is(':checked');

        actualizarUIProformaFacturaNormal(activo, rebajarActual);

        if (typeof recalcularTodasLineasISVFactura === 'function') {
            recalcularTodasLineasISVFactura(true);
        }
    });

    // Cambio manual de rebajar inventario
    $(document).off('change.bajarInventarioProforma', '#invoice-form #proforma_bajar_inventario, #invoice-form #bajar_inventario_proforma');
    $(document).on('change.bajarInventarioProforma', '#invoice-form #proforma_bajar_inventario, #invoice-form #bajar_inventario_proforma', function () {
        actualizarLabelBajarInventarioProforma();
    });
});

// ======================================================
// FIN ESTADOS PROFORMA + REBAJAR INVENTARIO PROFORMA
// ======================================================

$(() => {
    $("#modalDescuentoFacturacion").on('shown.bs.modal', function() {
        $(this).find('#formDescuentoFacturacion #porcentaje_descuento_fact').focus();
    });

    $("#modal_buscar_productos_facturacion").on('shown.bs.modal', function() {
        $(this).find('#formulario_busqueda_productos_facturacion #buscar').focus();
    });

    $("#modal_buscar_colaboradores_facturacion").on('shown.bs.modal', function() {
        $(this).find('#formulario_busqueda_colaboradores_facturacion #buscar').focus();
    });

    $("#modal_buscar_clientes_facturacion").on('shown.bs.modal', function() {
        $(this).find('#formulario_busqueda_clientes_facturacion #buscar').focus();
    });
});

$('#invoice-form #notesBill').keyup(function() {
    var max_chars = 2000;
    var chars = $(this).val().length;
    var diff = max_chars - chars;

    $('#invoice-form #charNum_notasBills').html(diff + ' Caracteres');

    if (diff == 0) {
        return false;
    }
});

function caracteresNotasBills() {
    var max_chars = 2000;
    var chars = $('#invoice-form #notesBill').val().length;
    var diff = max_chars - chars;

    $('#invoice-form #charNum_notasBills').html(diff + ' Caracteres');

    if (diff == 0) {
        return false;
    }
}

$("#invoice-form #cambiar_valor").on("click", function(e) {
    e.preventDefault();
    $('#invoice-form #cambioBillValor').val(1);
    $('#invoice-form #cambioBill').attr("readonly", false);
    $('#invoice-form #cambioBill').focus();
});

$("#invoice-form #cambioBill").on('keypress', function(event) {
    calculateTotalFacturas();
});

$("#invoice-form #cambioBill").on('keyup', function(event) {
    calculateTotalFacturas();
});

$("#invoice-form #cambioBill").on('blur', function(event) {
    calculateTotalFacturas();
});

//INICIO CONVERTIR COTIZACION EN FACTURAS
$(() => {
    $("#modal_buscar_cotizaciones").on('shown.bs.modal', function() {
        $(this).find('#formulario_busqueda_cotizaciones #buscar').focus();
    });
});

$("#invoice-form #addQuotetoBill").on("click", function(e) {
    e.preventDefault();
    listar_busqueda_cotizaciones();

    $('#modal_buscar_cotizaciones').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
});

// Lista de cotizaciones
var listar_busqueda_cotizaciones = function () {
  var $form = $("#formulario_busqueda_cotizaciones");
  var tipo_cotizacion_reporte = $form.find("#tipo_cotizacion_reporte").val() || 1;
  var fechai = $form.find("#fechai").val();
  var fechaf = $form.find("#fechaf").val();

  var table_busqueda_Cotizaciones = $("#DatatableBusquedaCotizaciones").DataTable({
    destroy: true,
    processing: true,        // <-- muestra indicador y no bloquea la UI
    deferRender: true,       // <-- renderiza bajo demanda (rápido)
    ajax: {
      method: "POST",
      url: "<?php echo SERVERURL; ?>core/llenarDataTableReporteCotizaciones.php",
      data: { tipo_cotizacion_reporte: tipo_cotizacion_reporte, fechai: fechai, fechaf: fechaf },
      cache: false
    },
    columns: [
      {
        defaultContent:
          "<button type='button' class='table_view load_quote btn btn-primary ocultar' title='Cargar en factura'>" +
          "<span class='fas fa-play fa-lg'></span></button>"
      },
      {
        defaultContent:
          "<button type='button' class='table_reportes print_cotizaciones btn btn-success ocultar' title='Imprimir'>" +
          "<span class='fas fa-file-download fa-lg'></span></button>"
      },
      { data: "fecha" },
      { data: "tipo_documento" },
      { data: "cliente" },
      { data: "numero" },
      {
        data: "subtotal",
        render: function (d, t) {
          var n = $.fn.dataTable.render.number(',', '.', 2, 'L ').display(d);
          return t === 'display' ? '<span>'+n+'</span>' : n;
        }
      },
      {
        data: "isv",
        render: function (d, t) {
          var n = $.fn.dataTable.render.number(',', '.', 2, 'L ').display(d);
          return t === 'display' ? '<span>'+n+'</span>' : n;
        }
      },
      {
        data: "descuento",
        render: function (d, t) {
          var n = $.fn.dataTable.render.number(',', '.', 2, 'L ').display(d);
          return t === 'display' ? '<span>'+n+'</span>' : n;
        }
      },
      {
        data: "total",
        render: function (d, t) {
          var n = $.fn.dataTable.render.number(',', '.', 2, 'L ').display(d);
          return t === 'display' ? '<span>'+n+'</span>' : n;
        }
      }
    ],
    // si te interesa “lo más reciente primero”
    order: [[5,'desc']], // 5 = columna "numero"
    lengthMenu: lengthMenu,
    stateSave: true,
    language: idioma_español,
    dom: dom,
    buttons: [{
      text: '<i class="fas fa-sync-alt fa-lg"></i> Actualizar',
      titleAttr: 'Actualizar Cotizaciones',
      className: 'table_actualizar btn btn-secondary ocultar',
      action: function () { listar_busqueda_cotizaciones(); }
    }],
    drawCallback: function () {
      if (typeof getPermisosTipoUsuarioAccesosTable === 'function' &&
          typeof getPrivilegioTipoUsuario === 'function') {
        getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());
      }
    }
  });

  table_busqueda_Cotizaciones.search('').draw();
  $('#buscar').focus();
};

// Cargar cotización en la factura (delegado)
$(document)
  .off('click', '#DatatableBusquedaCotizaciones button.load_quote')
  .on('click', '#DatatableBusquedaCotizaciones button.load_quote', function (e) {
    e.preventDefault();

    const $btn = $(this);
    const originalHtml = $btn.html();
    $btn.prop('disabled', true).html("<span class='spinner-border spinner-border-sm'></span>");

    const table = $('#DatatableBusquedaCotizaciones').DataTable();
    const row = table.row($(this).closest('tr')).data();
    if (!row) { 
      $btn.prop('disabled', false).html(originalHtml); 
      return; 
    }

    $.ajax({
      type: 'POST',
      url: "<?php echo SERVERURL; ?>core/cotizacion/getCotizacionParaFactura.php",
      data: { cotizacion_id: row.cotizacion_id },
      dataType: 'json'
    })
    .done(function (res) {
      if (!res || res.ok !== true) {
        showNotify('error', 'Error', (res && res.msg) ? res.msg : 'No se pudo cargar la cotización');
        return;
      }

      const h = res.header || {};
      const d = Array.isArray(res.detalle) ? res.detalle : [];
      const today = new Date().toISOString().slice(0,10);

      // Oculta el cuerpo de la tabla de factura para evitar reflow continuo
      const $tbody = $("#invoiceItem tbody");
      $tbody.hide();

      // Limpia la tabla y deja 1 fila base
      if (typeof limpiarTablaFacturaDetalles === 'function') limpiarTablaFacturaDetalles(0);

      /* ===== Header (campos ocultos y visibles del formulario) ===== */
      // Es nueva factura, no conservar el id anterior
      $("#invoice-form #facturas_id").val('');

      // Campos ocultos de ids/nombres
      $("#cliente_id").val(h.clientes_id || '');
      $("#cliente").val(h.cliente_nombre || '');
      $("#colaborador_id").val(h.colaboradores_id || '');
      $("#colaborador").val(h.colaborador_nombre || '');
      $("#notesBill").val(h.notas || '');

      // Fechas
      $("#fecha").val(h.fecha || today);
      $("#fecha_dolar").val(h.fecha_dolar || today);

      // Tipo de factura (1=Contado, 2=Crédito)
      if (typeof setTipoFactura === 'function') {
        setTipoFactura(h.tipo_factura == 1 ? 'contado' : 'credito');
      } else {
        $("#facturas_activo").val(h.tipo_factura == 1 ? 1 : 0); // compatibilidad backend
        // (Opcional) si usas botones toggle manuales, pon/quita .active aquí
        try {
          const isContado = (h.tipo_factura == 1);
          $("#btn-tipo-contado").toggleClass('active', isContado)
                                .toggleClass('btn-primary', isContado)
                                .toggleClass('btn-outline-primary', !isContado);
          $("#btn-tipo-credito").toggleClass('active', !isContado)
                                .toggleClass('btn-primary', !isContado)
                                .toggleClass('btn-outline-primary', isContado);
        } catch(_) {}
      }

      // Cabecera “bonita” arriba del formulario
      $("#rtn-customers-bill").text(h.cliente_rtn ? ("RTN: " + h.cliente_rtn) : "");
      $("#client-customers-bill").text(h.cliente_nombre ? ("Cliente: " + h.cliente_nombre) : "");
      $("#vendedor-customers-bill").text(h.colaborador_nombre ? ("Vendedor: " + h.colaborador_nombre) : "");

      /* ===== Detalle ===== */
      // Pre-crear filas necesarias de una sola vez
      if (typeof addRowFacturas === 'function' && d.length > 1) {
        for (let k = 1; k < d.length; k++) addRowFacturas();
      }

      // Rellenar filas
      for (let i = 0; i < d.length; i++) {
        $("#facturas_detalle_id_"+i).val(''); // viene de cotización, no reusar id de detalle
        $("#bar-code-id_"+i).val(d[i].barCode || "");
        $("#productos_id_"+i).val(d[i].productos_id || "");
        $("#productName_"+i).val(d[i].producto || "");
        $("#productName_text_"+i).text(d[i].producto || "Descripción del Producto");

        $("#quantity_"+i).val(d[i].cantidad || 0);
        $("#price_"+i).val(d[i].precio || 0);
        $("#precio_real_"+i).val(d[i].precio || 0);

        $("#isv_"+i).val(d[i].isv_venta || 0);
        $("#valor_isv_"+i).val(d[i].isv_valor || 0);

        $("#cantidad_mayoreo_"+i).val(d[i].cantidad_mayoreo || 0);
        $("#precio_mayoreo_"+i).val(d[i].precio_mayoreo || 0);

        $("#bodega_"+i).val(d[i].almacen_id || "");
        $("#medida_"+i).val(d[i].medida || "");
        $("#medida_text_"+i).text(d[i].medida || "Medida");

        $("#discount_"+i).val(d[i].descuento || 0);
      }

      // Totales (si prefieres usar los calculados en backend al instante)
      if (res.totales) {
        $("#subTotalImporte").val(res.totales.subtotal || 0);
        $("#taxDescuento").val(res.totales.descuento || 0);
        $("#taxAmount").val(res.totales.isv || 0);
        $("#totalAftertax").val(res.totales.total || 0);
      }

      // Recalcular por si tu lógica local maneja ISV/desc. automáticos
      if (typeof calculateTotalFacturas === 'function') calculateTotalFacturas();

      // Agregar una fila vacía extra y enfocar el código
      if (typeof addRowFacturas === 'function') {
        addRowFacturas();
        const next = parseInt($("#bill_row").val(), 10);
        if (!Number.isNaN(next)) $("#bar-code-id_"+next).focus();
      }

      // Mostrar todo de golpe (un solo reflow)
      $tbody.show();

      // Cerrar modal y avisar
      $('#modal_buscar_cotizaciones').modal('hide');
      showNotify('success', 'Cotización cargada', 'Se cargó la cotización en la factura');
    })
    .fail(function (xhr) {
            showNotify('error', 'Error', 'Falló la petición al servidor');
    })
    .always(function(){
      $btn.prop('disabled', false).html(originalHtml);
    });
  });

// Imprimir
$(document)
  .off('click', '#DatatableBusquedaCotizaciones button.print_cotizaciones')
  .on('click', '#DatatableBusquedaCotizaciones button.print_cotizaciones', function (e) {
    e.preventDefault();
    const table = $('#DatatableBusquedaCotizaciones').DataTable();
    const data = table.row($(this).closest('tr')).data();
    if (data && typeof printQuote === 'function') {
      printQuote(data.cotizacion_id);
    }
  });
//FIN CONVERTIR COTIZACION EN FACTURAS

//INICIO CUENTAS POR COBRAR CLIENTES
$(() => {
    $("#modal_buscar_cuentas_cobrar_clientes").on('shown.bs.modal', function() {
        $(this).find('#formulario_busqueda_cuentas_cobrar_clientes #buscar').focus();
    });
});

$("#invoice-form #addPayCustomers").on("click", function(e) {
    e.preventDefault();
    listar_busqueda_cuentas_por_cobrar_clientes();

    $('#modal_buscar_cuentas_cobrar_clientes').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
});

/* =========================================================
   CUENTAS POR COBRAR CLIENTES
   Header/Footer dinámico + Acciones en dropdown
   Números normales, sin tamaño exagerado
   ========================================================= */

   function parseMontoCXC(valor) {
    if (typeof valor === 'string') {
        valor = valor.replace(/L\./g, '').replace(/L/g, '').replace(/,/g, '').trim();
    }

    valor = parseFloat(valor || 0);
    return isNaN(valor) ? 0 : valor;
}

function formatoMonedaCXC(valor) {
    valor = parseMontoCXC(valor);

    return 'L. ' + valor.toLocaleString('es-HN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function renderMonedaColorCXC(data, type) {
    var valor = parseMontoCXC(data);
    var number = formatoMonedaCXC(valor);

    if (type === 'display') {
        var color = valor < 0 ? '#dc2626' : '#008000';

        return '<span style="color:' + color + '; font-size:0.95rem; font-weight:500; white-space:nowrap;">' +
            number +
        '</span>';
    }

    return valor;
}

/* =========================================================
   HEADER Y FOOTER DINÁMICO - CXC CLIENTES
   ========================================================= */
function construirHeaderFooterDataTableCXCClientes() {
    var $tabla = $("#DatatableBusquedaCuentasCobrarClientes");

    $tabla.empty();

    $tabla.append(
        '<thead>' +
            '<tr>' +
                '<th>Acciones</th>' +
                '<th>Fecha</th>' +
                '<th>Cliente</th>' +
                '<th>Estado</th>' +
                '<th>Factura</th>' +
                '<th>Crédito</th>' +
                '<th>Abonos</th>' +
                '<th>Saldo</th>' +
            '</tr>' +
        '</thead>' +
        '<tfoot>' +
            '<tr>' +
                '<th colspan="5" class="text-right" style="font-size:0.95rem; font-weight:600;">Totales:</th>' +
                '<th id="credito-cxc" class="text-right" style="font-size:0.95rem; font-weight:500;">L. 0.00</th>' +
                '<th id="abono-cxc" class="text-right" style="font-size:0.95rem; font-weight:500;">L. 0.00</th>' +
                '<th id="total-footer-cxc" class="text-right" style="font-size:0.95rem; font-weight:500;">L. 0.00</th>' +
            '</tr>' +
        '</tfoot>'
    );
}

/* =========================================================
   LISTAR CUENTAS POR COBRAR CLIENTES
   ========================================================= */
var listar_busqueda_cuentas_por_cobrar_clientes = function() {
    var estado = $("#formulario_busqueda_cuentas_cobrar_clientes #cobrar_clientes_estado").val() === "" 
        ? 1 
        : $("#formulario_busqueda_cuentas_cobrar_clientes #cobrar_clientes_estado").val();

    var clientes_id = $("#formulario_busqueda_cuentas_cobrar_clientes #cobrar_clientes").val();
    var fechai = $("#formulario_busqueda_cuentas_cobrar_clientes #fechai").val();
    var fechaf = $("#formulario_busqueda_cuentas_cobrar_clientes #fechaf").val();

    if ($.fn.DataTable.isDataTable("#DatatableBusquedaCuentasCobrarClientes")) {
        $("#DatatableBusquedaCuentasCobrarClientes").DataTable().clear().destroy();
    }

    construirHeaderFooterDataTableCXCClientes();

    var table_busqueda_cuentas_por_cobrar_clientes = $("#DatatableBusquedaCuentasCobrarClientes").DataTable({
        destroy: true,
        autoWidth: false,
        responsive: false,
        stateSave: true,
        bDestroy: true,
        pageLength: 10,
        processing: true,
        deferRender: true,
        searchDelay: 350,
        lengthMenu: lengthMenu,
        language: idioma_español,
        dom: dom,

        ajax: {
            method: "POST",
            url: "<?php echo SERVERURL; ?>core/llenarDataTableCobrarClientes.php",
            dataType: "json",
            data: {
                estado: estado,
                clientes_id: clientes_id,
                fechai: fechai,
                fechaf: fechaf
            }
        },

        columns: [
            {
                data: null,
                orderable: false,
                searchable: false,
                className: "text-center align-middle",
                render: function(data, type, row) {
                    if (type !== "display") {
                        return "";
                    }

                    var accionesCXC = "";

                    accionesCXC +=
                        '<button type="button" class="dropdown-item accion-item accion-abonar table_abono">' +
                            '<span class="accion-icon accion-icon-success">' +
                                '<i class="fas fa-cash-register"></i>' +
                            '</span>' +
                            '<span class="accion-label">Registrar abono</span>' +
                        '</button>';

                    accionesCXC +=
                        '<button type="button" class="dropdown-item accion-item accion-abonos table_reportes abono_factura">' +
                            '<span class="accion-icon accion-icon-warning">' +
                                '<i class="fas fa-money-bill-wave"></i>' +
                            '</span>' +
                            '<span class="accion-label">Ver abonos</span>' +
                        '</button>';

                    accionesCXC +=
                        '<button type="button" class="dropdown-item accion-item accion-factura table_reportes print_factura">' +
                            '<span class="accion-icon accion-icon-danger">' +
                                '<i class="fas fa-file-download"></i>' +
                            '</span>' +
                            '<span class="accion-label">Ver factura</span>' +
                        '</button>';

                    return '' +
                        '<div class="acciones-caja-wrap">' +
                            '<div class="dropdown acciones-dropdown">' +
                                '<button type="button" class="btn btn-sm btn-acciones js-acciones-toggle" aria-haspopup="true" aria-expanded="false">' +
                                    '<i class="fas fa-cog"></i>' +
                                    '<span>Acciones</span>' +
                                '</button>' +
                                '<div class="dropdown-menu dropdown-menu-right acciones-menu">' +
                                    accionesCXC +
                                '</div>' +
                            '</div>' +
                        '</div>';
                }
            },
            {
                data: "fecha",
                className: "text-nowrap"
            },
            {
                data: "cliente"
            },
            {
                data: "estado",
                className: "text-center",
                render: function(data, type, row) {
                    if (type === 'display') {
                        var text = data == 1 ? 'Crédito' : 'Contado';

                        var icon = data == 1
                            ? '<i class="fas fa-clock mr-1"></i>'
                            : '<i class="fas fa-check-circle mr-1"></i>';

                        var badgeClass = data == 1
                            ? 'badge badge-pill badge-warning'
                            : 'badge badge-pill badge-success';

                        return '<span class="' + badgeClass + '" style="font-size:0.85rem; padding:0.45em 0.7em; font-weight:500;">' +
                            icon + text +
                        '</span>';
                    }

                    return data;
                }
            },
            {
                data: "numero",
                className: "text-center text-nowrap"
            },
            {
                data: "credito",
                className: "text-right text-nowrap",
                render: function(data, type) {
                    return renderMonedaColorCXC(data, type);
                }
            },
            {
                data: "abono",
                className: "text-right text-nowrap",
                render: function(data, type) {
                    return renderMonedaColorCXC(data, type);
                }
            },
            {
                data: "saldo",
                className: "text-right text-nowrap",
                render: function(data, type) {
                    return renderMonedaColorCXC(data, type);
                }
            }
        ],

        columnDefs: [
            {
                width: "10%",
                targets: 0
            },
            {
                width: "12%",
                targets: 1
            },
            {
                width: "24%",
                targets: 2
            },
            {
                width: "12%",
                targets: 3
            },
            {
                width: "12%",
                targets: 4
            },
            {
                width: "10%",
                targets: 5
            },
            {
                width: "10%",
                targets: 6
            },
            {
                width: "10%",
                targets: 7
            }
        ],

        buttons: [
            {
                text: '<i class="fas fa-sync-alt fa-lg"></i> Actualizar',
                titleAttr: 'Actualizar Cuentas por Cobrar Clientes',
                className: 'table_actualizar btn btn-secondary ocultar',
                action: function() {
                    listar_busqueda_cuentas_por_cobrar_clientes();
                }
            },
            {
                extend: "excelHtml5",
                text: '<i class="fas fa-file-excel fa-lg"></i> Excel',
                titleAttr: "Excel",
                title: "Reporte Cuentas por Cobrar Clientes",
                messageBottom: "Fecha de Reporte: " + convertDateFormat(today()),
                className: "table_reportes btn btn-success ocultar",
                exportOptions: {
                    columns: [1, 2, 3, 4, 5, 6, 7]
                }
            },
            {
                extend: "pdf",
                text: '<i class="fas fa-file-pdf fa-lg"></i> PDF',
                titleAttr: "PDF",
                orientation: "landscape",
                title: "Reporte Cuentas por Cobrar Clientes",
                messageBottom: "Fecha de Reporte: " + convertDateFormat(today()),
                className: "table_reportes btn btn-danger ocultar",
                exportOptions: {
                    columns: [1, 2, 3, 4, 5, 6, 7]
                },
                customize: function(doc) {
                    if (typeof imagen !== "undefined" && imagen) {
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

        footerCallback: function() {
            var api = this.api();

            var totalCredito = api.column(5, { page: "current" }).data().reduce(function(a, b) {
                return parseMontoCXC(a) + parseMontoCXC(b);
            }, 0);

            var totalAbono = api.column(6, { page: "current" }).data().reduce(function(a, b) {
                return parseMontoCXC(a) + parseMontoCXC(b);
            }, 0);

            var totalSaldo = api.column(7, { page: "current" }).data().reduce(function(a, b) {
                return parseMontoCXC(a) + parseMontoCXC(b);
            }, 0);

            $('#credito-cxc').html(
                '<span style="font-size:0.95rem; font-weight:500; white-space:nowrap;">' +
                    formatoMonedaCXC(totalCredito) +
                '</span>'
            );

            $('#abono-cxc').html(
                '<span style="font-size:0.95rem; font-weight:500; white-space:nowrap;">' +
                    formatoMonedaCXC(totalAbono) +
                '</span>'
            );

            $('#total-footer-cxc').html(
                '<span style="font-size:0.95rem; font-weight:500; white-space:nowrap;">' +
                    formatoMonedaCXC(totalSaldo) +
                '</span>'
            );
        },

        drawCallback: function(settings) {
            getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());

            if (typeof cerrarDropdownAcciones === "function") {
                cerrarDropdownAcciones();
            }

            $('[title]').tooltip({
                container: "body",
                placement: "top"
            });
        }
    });

    table_busqueda_cuentas_por_cobrar_clientes.search('').draw();

    $('#buscar').focus();

    registrar_abono_cxc_clientes_dataTable(
        "#DatatableBusquedaCuentasCobrarClientes tbody",
        table_busqueda_cuentas_por_cobrar_clientes
    );

    ver_abono_cxc_clientes_dataTable(
        "#DatatableBusquedaCuentasCobrarClientes tbody",
        table_busqueda_cuentas_por_cobrar_clientes
    );

    view_reporte_facturas_dataTable(
        "#DatatableBusquedaCuentasCobrarClientes tbody",
        table_busqueda_cuentas_por_cobrar_clientes
    );
};

var view_reporte_facturas_dataTable = function(tbody, table) {
    $(tbody).off("click", "button.print_factura");
    $(tbody).on("click", "button.print_factura", function(e) {
        e.preventDefault();
        var data = table.row($(this).parents("tr")).data();
        printBillReporteVentas(data.facturas_id);
    });
}

var registrar_abono_cxc_clientes_dataTable = function(tbody, table) {
    $(tbody).off("click", "button.table_abono");

    $(tbody).on("click", "button.table_abono", function(e) {
        e.preventDefault();

        var data = table.row($(this).parents("tr")).data();

        if (data.estado == 2 || data.saldo <= 0) {
            showNotify('error', 'Error', 'No puede realizar esta accion a las facturas canceladas!');
        } else {
            
            REFRESCAR_CXC_AL_CERRAR_PAGO = true;

            pago(data.facturas_id, 2, 'cxc');
        }
    });
};

var ver_abono_cxc_clientes_dataTable = function(tbody, table) {
    $(tbody).off("click", "button.abono_factura");
    $(tbody).on("click", "button.abono_factura", function(e) {
        e.preventDefault();
        var data = table.row($(this).parents("tr")).data();
        $('#ver_abono_cxc').modal('show');
        $("#formulario_ver_abono_cxc #abono_facturas_id").val(data.facturas_id);
        listar_AbonosCXC();
    });
}

var ver_abono_cxp_proveedor_dataTable = function(tbody, table) {
    $(tbody).off("click", "button.abono_proveedor");
    $(tbody).on("click", "button.abono_proveedor", function(e) {
        e.preventDefault();
        var data = table.row($(this).parents("tr")).data();
        $('#ver_abono_cxc').modal('show');
        getAbonosCXP(data.compras_id);
    });
}
//FIN CUENTAS POR COBRAR CLIENTES

function getReporteCotizacion() {
    var url = '<?php echo SERVERURL; ?>core/getTipoFacturaReporte.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#formulario_busqueda_cotizaciones #tipo_cotizacion_reporte').html("");
            $('#formulario_busqueda_cotizaciones #tipo_cotizacion_reporte').html(data);
            $('#formulario_busqueda_cotizaciones #tipo_cotizacion_reporte').izzySelect2Bridge('refresh');
        }
    });
}

$("#formulario_busqueda_cotizaciones #search").on("click", function(e) {
    e.preventDefault();
    listar_busqueda_cotizaciones();
});

$("#formulario_busqueda_cuentas_cobrar_clientes #search").on("click", function(e) {
    e.preventDefault();
    listar_busqueda_cuentas_por_cobrar_clientes();
});

function convertirCotizacion(cotizacion_id) {
    var url = '<?php echo SERVERURL; ?>core/convertirCotizacion.php';

    $.ajax({
        type: 'POST',
        url: url,
        data: 'cotizacion_id=' + cotizacion_id,
        success: function(data) {
            var valores = eval(data);

            if (valores[0] == 1) {
                pago(valores[1]);
                listar_busqueda_cotizaciones();
            }
        }
    });
}

//BUSQUEDA DE FACTURAS EN BORRADOR
$("#addDraft").on("click", function(e) {
    e.preventDefault();

    listar_busqueda_bill_draf();

    $('#modal_buscar_bill_draft').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
});

var listar_busqueda_bill_draf = function () {
  var fechai = $("#formulario_bill_draft #fechai").val();
  var fechaf = $("#formulario_bill_draft #fechaf").val();

  var table = $("#DatatableBusquedaBillDraft").DataTable({
    destroy: true,
    processing: true,        // <-- muestra indicador y no bloquea la UI
    deferRender: true,       // <-- renderiza bajo demanda (rápido)
    ajax: {
      method: "POST",
      url: "<?php echo SERVERURL;?>core/llenarDataTableFacturasBorrador.php",
      data: { fechai: fechai, fechaf: fechaf }
    },
    columns: [
      { defaultContent: "<button class='table_pay pay btn btn-primary'><span class='fas fa-play fa-lg'></span></button>" },
      { defaultContent: "<button class='table_eliminar eliminar btn btn-danger'><span class='fa fa-trash fa-lg'></span></button>" },
      { data: "fecha" },
      { data: "tipo_documento" },
      { data: "cliente" },
      { data: "numero" },
      {
        data: "subtotal",
        render: function (data, type) {
          var number = $.fn.dataTable.render.number(',', '.', 2, 'L ').display(data);
          if (type === 'display') return '<span>' + number + '</span>';
          return data;
        }
      },
      {
        data: "isv",
        render: function (data, type) {
          var number = $.fn.dataTable.render.number(',', '.', 2, 'L ').display(data);
          if (type === 'display') return '<span>' + number + '</span>';
          return data;
        }
      },
      {
        data: "descuento",
        render: function (data, type) {
          var number = $.fn.dataTable.render.number(',', '.', 2, 'L ').display(data);
          if (type === 'display') return '<span>' + number + '</span>';
          return data;
        }
      },
      {
        data: "total",
        render: function (data, type) {
          var number = $.fn.dataTable.render.number(',', '.', 2, 'L ').display(data);
          if (type === 'display') return '<span>' + number + '</span>';
          return data;
        }
      }
    ],
    pageLength: 5,
    lengthMenu: lengthMenu,
    stateSave: true,
    language: idioma_español,
    dom: dom,
    buttons: [{
      text: '<i class="fas fa-sync-alt fa-lg"></i> Actualizar',
      titleAttr: 'Actualizar Facturas Borrador',
      className: 'table_actualizar btn btn-secondary',
      action: function () { listar_busqueda_bill_draf(); }
    }],
    drawCallback: function () {
      if (typeof getPermisosTipoUsuarioAccesosTable === 'function') {
        getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());
      }
    }
  });

  table.search('').draw();
  continue_bill_draft_dataTable("#DatatableBusquedaBillDraft tbody", table);
  delete_bill_draft_dataTable("#DatatableBusquedaBillDraft tbody", table);
};

/* =========================================================
   CARGA REUTILIZABLE DE FACTURA EN EL FORMULARIO
   ---------------------------------------------------------
   modo = "borrador"
     - Continúa editando el mismo borrador.
     - Conserva facturas_id y facturas_detalle_id.

   modo = "regenerar"
     - Usa una factura existente únicamente como plantilla.
     - NO conserva facturas_id ni facturas_detalle_id.
     - Al registrar, el flujo normal genera un nuevo ID y
       consume un nuevo número fiscal desde la secuencia.
   ========================================================= */
window.cargarFacturaEnFormulario = function (facturas_id, opciones) {
  opciones = opciones || {};

  var modo = opciones.modo === 'regenerar' ? 'regenerar' : 'borrador';
  var cerrarModal = opciones.cerrarModal !== false;
  var notificar = opciones.notificar !== false;

  facturas_id = parseInt(facturas_id || 0, 10);

  if (!facturas_id || facturas_id <= 0) {
    showNotify('error', 'Error', 'No se pudo identificar la factura que desea cargar.');
    return $.Deferred().reject().promise();
  }

  return $.ajax({
    type: 'POST',
    url: "<?php echo SERVERURL;?>core/facturas/getDraftBills.php",
    data: { facturas_id: facturas_id },
    dataType: 'json'
  }).done(function (r) {
    if (!r || r.type !== 'success') {
      showNotify('error', 'Error', (r && r.message) ? r.message : 'No se pudo cargar la factura.');
      return;
    }

    var h = r.header || {};
    var datos = Array.isArray(r.detalle) ? r.detalle : [];
    var esRegeneracion = (modo === 'regenerar');

    /* ===== IDENTIDAD DEL DOCUMENTO ===== */
    // Borrador: se sigue trabajando sobre el mismo registro.
    // Regeneración: la factura anulada solo sirve como plantilla.
    $("#invoice-form #facturas_id").val(esRegeneracion ? '' : facturas_id);

    // Trazabilidad de regeneración. Se crea dinámicamente para no alterar
    // el formulario original ni reutilizar el ID fiscal de la factura anulada.
    var $origenRegeneracion = $("#invoice-form #factura_origen_regeneracion");
    if (!$origenRegeneracion.length) {
      $origenRegeneracion = $('<input>', {
        type: 'hidden',
        id: 'factura_origen_regeneracion',
        name: 'factura_origen_regeneracion'
      }).appendTo('#invoice-form');
    }
    $origenRegeneracion.val(esRegeneracion ? facturas_id : '');

    /* ===== ENCABEZADO ===== */
    $("#cliente_id").val(h.clientes_id || "");
    $("#cliente").val(h.cliente_nombre || "");
    $("#rtn-customers-bill").text(h.cliente_rtn ? ("RTN: " + h.cliente_rtn) : "");
    $("#client-customers-bill").text(h.cliente_nombre ? ("Cliente: " + h.cliente_nombre) : "");

    $("#colaborador_id").val(h.colaboradores_id || "");
    $("#colaborador").val(h.vendedor_nombre || "");
    $("#vendedor-customers-bill").text(h.vendedor_nombre ? ("Vendedor: " + h.vendedor_nombre) : "");

    // Una factura regenerada es un documento NUEVO: no debe heredar la fecha
    // fiscal de la factura anulada. Esto también permite relacionarla con la
    // apertura de caja vigente del día actual.
    if (esRegeneracion) {
      var fechaActual = '';
      if (typeof today === 'function') {
        fechaActual = today();
      } else {
        var ahora = new Date();
        var mes = String(ahora.getMonth() + 1).padStart(2, '0');
        var dia = String(ahora.getDate()).padStart(2, '0');
        fechaActual = ahora.getFullYear() + '-' + mes + '-' + dia;
      }
      $("#fecha").val(fechaActual);
    } else if (h.fecha) {
      $("#fecha").val(h.fecha);
    }

    if (h.fecha_dolar) $("#fecha_dolar").val(h.fecha_dolar);
    $("#notesBill").val(h.notas || "");

    // Exoneración
    $("#exoneracion_orden").val(h.no_orden || "");
    $("#exoneracion_constancia").val(h.constancia || "");
    $("#exoneracion_sag").val(h.identificativo_sag || "");
    $("#exoneracion_orden_interno").val(h.numero_interno || "");

    // Tipo de factura: UI 1=Contado / 0=Crédito; BD 1/2.
    var tf = parseInt(h.tipo_factura, 10);
    if (tf === 2) {
      $("#facturas_activo").val(0);
      $("#btn-tipo-credito").addClass("active btn-primary").removeClass("btn-outline-primary");
      $("#btn-tipo-contado").removeClass("active btn-primary").addClass("btn-outline-primary");
    } else {
      $("#facturas_activo").val(1);
      $("#btn-tipo-contado").addClass("active btn-primary").removeClass("btn-outline-primary");
      $("#btn-tipo-credito").removeClass("active btn-primary").addClass("btn-outline-primary");
    }

    /* ===== DETALLE ===== */
    limpiarTablaFacturaDetalles(0);

    for (var i = 0; i < datos.length; i++) {
      if (i > 0) addRowFacturas();

      // En regeneración NUNCA reutilizar el ID de detalle de la factura anulada.
      $("#facturas_detalle_id_" + i).val(esRegeneracion ? '' : (datos[i]["facturas_detalle_id"] || ""));
      $("#bar-code-id_" + i).val(datos[i]["barCode"] || "");
      $("#productos_id_" + i).val(datos[i]["productos_id"] || "");
      $("#productName_" + i).val(datos[i]["producto"] || "");
      $("#productName_text_" + i).text(datos[i]["producto"] || "Descripción del Producto");
      $("#quantity_" + i).val(datos[i]["cantidad"] || 0);
      $("#price_" + i).val(datos[i]["precio"] || 0);
      $("#precio_real_" + i).val(datos[i]["precio"] || 0);
      $("#isv_" + i).val(datos[i]["isv_venta"] || 0);
      $("#valor_isv_" + i).val(datos[i]["isv_valor"] || 0);
      $("#cantidad_mayoreo_" + i).val(datos[i]["cantidad_mayoreo"] || 0);
      $("#precio_mayoreo_" + i).val(datos[i]["precio_venta"] || 0);
      $("#bodega_" + i).val(datos[i]["almacen_id"] || "");
      $("#medida_" + i).val(datos[i]["medida"] || "");
      $("#medida_text_" + i).text(datos[i]["medida"] || "Medida");
      $("#discount_" + i).val(datos[i]["descuento"] || 0);
    }

    calculateTotalFacturas();

    // Fila vacía adicional para continuar capturando normalmente.
    addRowFacturas();

    if (cerrarModal) {
      $('#modal_buscar_bill_draft').modal('hide');
      $('#modal_buscar_bill').modal('hide');
    }

    if (notificar) {
      if (esRegeneracion) {
        showNotify(
          'success',
          'Factura cargada para corregir',
          'Se cargó una copia editable de la factura anulada. Realice los cambios y regístrela normalmente para generar un nuevo número.'
        );
      } else {
        showNotify('success', 'Borrador', 'Factura cargada correctamente.');
      }
    }

    // Registrar que la factura anulada fue cargada como plantilla editable.
    // La auditoría no modifica la factura ni bloquea la edición del usuario.
    if (esRegeneracion) {
      $.ajax({
        type: 'POST',
        url: "<?php echo SERVERURL;?>core/facturas/auditarRegeneracionFactura.php",
        dataType: 'json',
        data: {
          facturas_id: facturas_id,
          accion: 'cargar_plantilla'
        }
      }).done(function (auditoria) {
        if (!auditoria || auditoria.success !== true) {
          showNotify(
            'warning',
            'Auditoría',
            (auditoria && auditoria.message) ? auditoria.message : 'La factura fue cargada, pero no se pudo registrar la auditoría de regeneración.'
          );
        }
      }).fail(function () {
        showNotify(
          'warning',
          'Auditoría',
          'La factura fue cargada, pero no se pudo registrar la auditoría de regeneración.'
        );
      });
    }

    // Dejar al usuario en la vista de factura listo para corregir.
    try {
      $('html, body').animate({ scrollTop: $('#invoice-form').offset().top - 80 }, 250);
    } catch (e) {}

    var $primerCodigo = $("#bar-code-id_0");
    if ($primerCodigo.length) {
      ambito.timeout(function () { $primerCodigo.trigger('focus'); }, 150);
    }
  }).fail(function (xhr) {
    showNotify('error', 'Error', 'Error de comunicación (' + xhr.status + ').');
  });
};

var continue_bill_draft_dataTable = function (tbody, table) {
  $(tbody).off("click", "button.pay").on("click", "button.pay", function (e) {
    e.preventDefault();

    var row = table.row($(this).parents("tr")).data();
    if (!row || !row.facturas_id) return;

    window.cargarFacturaEnFormulario(row.facturas_id, {
      modo: 'borrador',
      cerrarModal: true,
      notificar: true
    });
  });
};

var delete_bill_draft_dataTable = function (tbody, table) {
  $(tbody).off("click", "button.eliminar").on("click", "button.eliminar", function (e) {
    e.preventDefault();
    var row = table.row($(this).parents("tr")).data();
    if (!row) return;
    deleteBillDraft(row.facturas_id);
  });
};

function deleteBillDraft(facturas_id) {
  var numeroFactura = '';

  try {
    numeroFactura = getNumeroFactura(facturas_id);
  } catch (e) {
    numeroFactura = facturas_id;
  }

  /*
    IMPORTANTE:
    Cuando SweetAlert se abre encima de un modal Bootstrap,
    Bootstrap puede bloquear el foco y no deja escribir en textarea/input.
    Por eso desactivamos temporalmente enforceFocus y lo restauramos al final.
  */
  var bootstrapEnforceFocusOriginal = null;

  try {
    if ($.fn.modal && $.fn.modal.Constructor && $.fn.modal.Constructor.prototype.enforceFocus) {
      bootstrapEnforceFocusOriginal = $.fn.modal.Constructor.prototype.enforceFocus;
      $.fn.modal.Constructor.prototype.enforceFocus = function () {};
    }

    if ($.fn.modal && $.fn.modal.Constructor && $.fn.modal.Constructor.prototype._enforceFocus) {
      bootstrapEnforceFocusOriginal = $.fn.modal.Constructor.prototype._enforceFocus;
      $.fn.modal.Constructor.prototype._enforceFocus = function () {};
    }
  } catch (e) {}

  function restaurarFocusBootstrap() {
    try {
      if (bootstrapEnforceFocusOriginal) {
        if ($.fn.modal && $.fn.modal.Constructor && $.fn.modal.Constructor.prototype.enforceFocus) {
          $.fn.modal.Constructor.prototype.enforceFocus = bootstrapEnforceFocusOriginal;
        }

        if ($.fn.modal && $.fn.modal.Constructor && $.fn.modal.Constructor.prototype._enforceFocus) {
          $.fn.modal.Constructor.prototype._enforceFocus = bootstrapEnforceFocusOriginal;
        }
      }
    } catch (e) {}
  }

  var textarea = document.createElement('textarea');
  textarea.id = 'motivo_eliminar_borrador';
  textarea.className = 'swal-content__textarea';
  textarea.rows = 4;
  textarea.placeholder = 'Ejemplo: Borrador creado por error, cliente cambió la compra, datos incorrectos...';
  textarea.style.width = '100%';
  textarea.style.minHeight = '105px';
  textarea.style.resize = 'vertical';
  textarea.style.padding = '12px';
  textarea.style.border = '1px solid #d9d9d9';
  textarea.style.borderRadius = '4px';
  textarea.style.outline = 'none';
  textarea.style.fontSize = '14px';

  swal({
    title: "Eliminar factura borrador",
    text: "Escriba la razón por la que desea eliminar la factura borrador # " + numeroFactura + ".",
    icon: "warning",
    content: textarea,
    buttons: {
      cancel: {
        text: "Cancelar",
        visible: true,
        closeModal: true
      },
      confirm: {
        text: "Eliminar borrador",
        closeModal: false
      }
    },
    dangerMode: true,
    closeOnEsc: false,
    closeOnClickOutside: false
  }).then(function (willConfirm) {
    if (willConfirm !== true) {
      restaurarFocusBootstrap();
      swal.close();
      return false;
    }

    var motivo = $.trim($('#motivo_eliminar_borrador').val() || '');

    if (motivo.length < 5) {
      swal.stopLoading();

      showNotify(
        'error',
        'Motivo requerido',
        'Debe escribir una razón válida para eliminar la factura borrador.'
      );

      ambito.timeout(function () {
        $('#motivo_eliminar_borrador').trigger('focus');
      }, 150);

      return false;
    }

    deleteBill(facturas_id, motivo, restaurarFocusBootstrap);
  });

  ambito.timeout(function () {
    $('#motivo_eliminar_borrador').trigger('focus');
  }, 250);
}

function deleteBill(facturas_id, motivo, callbackFinal) {
  var url = '';

  if (typeof BASE_URL !== 'undefined' && BASE_URL !== '') {
    url = BASE_URL + 'core/deleteBillDraft.php';
  } else {
    url = '<?php echo SERVERURL;?>core/deleteBillDraft.php';
  }

  $.ajax({
    type: 'POST',
    url: url,
    dataType: 'json',
    data: {
      facturas_id: facturas_id,
      motivo: motivo
    },
    beforeSend: function () {
      swal.stopLoading();
    },
    success: function (response) {
      if (typeof callbackFinal === 'function') {
        callbackFinal();
      }

      swal.close();

      if (response && response.success === true) {
        showNotify(
          'success',
          response.title || 'Borrador eliminado',
          response.message || 'La factura borrador ha sido eliminada correctamente.'
        );

        if (typeof listar_busqueda_bill_draf === 'function') {
          listar_busqueda_bill_draf();
        }

        if (typeof listar_busqueda_bill === 'function') {
          listar_busqueda_bill();
        }

        return;
      }

      showNotify(
        'error',
        response && response.title ? response.title : 'Error',
        response && response.message ? response.message : 'La factura borrador no se pudo eliminar.'
      );
    },
    error: function (xhr) {
      if (typeof callbackFinal === 'function') {
        callbackFinal();
      }

      swal.close();

      var mensaje = 'Error de comunicación al eliminar la factura borrador.';

      try {
        var response = JSON.parse(xhr.responseText || '{}');

        if (response && response.message) {
          mensaje = response.message;
        }
      } catch (e) {}

      showNotify('error', 'Error', mensaje);
    }
  });
}

//BUSQUEDA FACTURAS AL CREDITO Y CONTADO
$("#BillReports").on("click", function(e) {
    e.preventDefault();

    listar_busqueda_bill();

    $('#modal_buscar_bill').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });
});

var izzyTipoDocumentoCache = null;
var izzyTipoDocumentoSolicitud = null;

function getTipoDocumento(callback) {
    var url = '<?php echo SERVERURL; ?>core/getTipoDocumento.php';

    if (izzyTipoDocumentoCache !== null) {
        return izzyTipoDocumentoCache;
    }

    if (!izzyTipoDocumentoSolicitud) {
    izzyTipoDocumentoSolicitud = $.ajax({
        type: 'POST',
        url: url,
        success: function(response) {
			var datos;
            try {
                datos = (typeof response === 'string') ? JSON.parse(response) : response;
            } catch (e) {
                datos = eval(response);
            }
			izzyTipoDocumentoCache = datos[0];
        },
        error: function(xhr, status, error) {
            izzyTipoDocumentoCache = 'Error en la solicitud';
        },
        complete: function() {
            izzyTipoDocumentoSolicitud = null;
            if (typeof callback === 'function') {
                callback(izzyTipoDocumentoCache);
            }
        }
    });
    } else if (typeof callback === 'function') {
        izzyTipoDocumentoSolicitud.always(function () {
            callback(izzyTipoDocumentoCache);
        });
    }

	return null;
}

/* =========================================================
   BUSCAR FACTURAS CRÉDITO / CONTADO
   Header/Footer dinámico + Acciones en dropdown
   Tabla: #DatatableBusquedaBill
   Form:  #formulario_bill
   Botón acciones igual que CxC
   ========================================================= */

   function parseMontoBill(valor) {
    if (typeof valor === 'string') {
        valor = valor.replace(/L\./g, '').replace(/L/g, '').replace(/,/g, '').trim();
    }

    valor = parseFloat(valor || 0);
    return isNaN(valor) ? 0 : valor;
}

function formatoMonedaBill(valor) {
    valor = parseMontoBill(valor);

    return 'L. ' + valor.toLocaleString('es-HN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function renderMonedaBill(data, type) {
    var valor = parseMontoBill(data);
    var number = formatoMonedaBill(valor);

    if (type === 'display') {
        var color = valor < 0 ? '#dc2626' : '#111827';

        return '<span style="color:' + color + '; font-size:0.95rem; font-weight:400; white-space:nowrap;">' +
            number +
        '</span>';
    }

    return valor;
}

/* =========================================================
   HEADER Y FOOTER DINÁMICO - BUSCAR FACTURAS
   ========================================================= */
function construirHeaderFooterDataTableBill() {
    var $tabla = $("#DatatableBusquedaBill");

    $tabla.empty();

    $tabla.append(
        '<thead>' +
            '<tr>' +
                '<th>Acciones</th>' +
                '<th>Fecha</th>' +
                '<th>Tipo</th>' +
                '<th>Cliente</th>' +
                '<th>Factura</th>' +
                '<th>SubTotal</th>' +
                '<th>ISV</th>' +
                '<th>Descuento</th>' +
                '<th>NC</th>' +
                '<th>Total</th>' +
            '</tr>' +
        '</thead>' +
        '<tfoot>' +
            '<tr>' +
                '<th colspan="5" class="text-right" style="font-size:0.95rem; font-weight:600;">Totales:</th>' +
                '<th id="bill_footer_subtotal" class="text-right" style="font-size:0.95rem; font-weight:400;">L. 0.00</th>' +
                '<th id="bill_footer_isv" class="text-right" style="font-size:0.95rem; font-weight:400;">L. 0.00</th>' +
                '<th id="bill_footer_descuento" class="text-right" style="font-size:0.95rem; font-weight:400;">L. 0.00</th>' +
                '<th id="bill_footer_nc" class="text-right">L. 0.00</th>' +
                '<th id="bill_footer_total" class="text-right" style="font-size:0.95rem; font-weight:400;">L. 0.00</th>' +
            '</tr>' +
        '</tfoot>'
    );
}

/* =========================================================
   LISTAR BÚSQUEDA FACTURAS
   ========================================================= */
var listar_busqueda_bill = function() {
    var tipo_factura_reporte = 1;

    if (
        $("#formulario_bill #tipo_factura, #tipo_factura_efectivo_reporte").val() == null ||
        $("#formulario_bill #tipo_factura, #tipo_factura_efectivo_reporte").val() == ""
    ) {
        tipo_factura_reporte = 1;
    } else {
        tipo_factura_reporte = $("#formulario_bill #tipo_factura, #tipo_factura_efectivo_reporte").val();
    }

    var fechai = $("#formulario_bill #fechai").val();
    var fechaf = $("#formulario_bill #fechaf").val();
    var facturador = $("#formulario_bill #facturador").val();
    var vendedor = $("#formulario_bill #vendedor").val();
    var factura = getTipoDocumento(function () {
        listar_busqueda_bill();
    });

    if (factura === null) {
        return;
    }

    if (factura === "No hay datos que mostrar" || factura === "Error en la solicitud") {
        showNotify('error', 'Error', 'Lo sentimos, hubo un error al obtener la información de la factura.');
        return;
    }

    if ($.fn.DataTable.isDataTable("#DatatableBusquedaBill")) {
        $("#DatatableBusquedaBill").DataTable().clear().destroy();
    }

    construirHeaderFooterDataTableBill();

    var table_busqueda_bill = $("#DatatableBusquedaBill").DataTable({
        destroy: true,
        bDestroy: true,
        processing: true,
        deferRender: true,
        autoWidth: false,
        responsive: false,
        stateSave: true,
        lengthMenu: lengthMenu,
        language: idioma_español,
        dom: dom,

        ajax: {
            method: "POST",
            url: "<?php echo SERVERURL; ?>core/llenarDataTableReporteVentas.php",
            dataType: "json",
            data: {
                tipo_factura_reporte: tipo_factura_reporte,
                facturador: facturador,
                vendedor: vendedor,
                factura: factura,
                fechai: fechai,
                fechaf: fechaf
            }
        },

        columns: [
            {
                data: null,
                orderable: false,
                searchable: false,
                className: "text-center align-middle",
                render: function(data, type, row) {
                    if (type !== "display") {
                        return "";
                    }

                    var accionesBill = "";

                    accionesBill +=
                        '<button type="button" class="dropdown-item accion-item accion-factura table_reportes print_factura">' +
                            '<span class="accion-icon accion-icon-danger">' +
                                '<i class="fas fa-file-download"></i>' +
                            '</span>' +
                            '<span class="accion-label">Factura</span>' +
                        '</button>';

                    accionesBill +=
                        '<button type="button" class="dropdown-item accion-item accion-comprobante table_reportes print_comprobante">' +
                            '<span class="accion-icon accion-icon-danger">' +
                                '<i class="far fa-file-pdf"></i>' +
                            '</span>' +
                            '<span class="accion-label">Comprobante</span>' +
                        '</button>';

                    accionesBill +=
                        '<button type="button" class="dropdown-item accion-item accion-enviar table_reportes email_factura">' +
                            '<span class="accion-icon accion-icon-primary">' +
                                '<i class="fas fa-paper-plane"></i>' +
                            '</span>' +
                            '<span class="accion-label">Enviar por correo</span>' +
                        '</button>';

                    if(Number(row.documento_id)!==4) accionesBill += window.izzyDocumentShareItems?.('factura',row.facturas_id,'facturas') || '';

                    accionesBill +=
                        '<button type="button" class="dropdown-item accion-item accion-nota-credito nota_credito_factura">' +
                            '<span class="accion-icon accion-icon-credito">' +
                                '<i class="fas fa-file-invoice-dollar"></i>' +
                            '</span>' +
                            '<span class="accion-label">Nota de Crédito</span>' +
                        '</button>';

                    accionesBill +=
                        '<button type="button" class="dropdown-item accion-item accion-comentario editar_comentario_factura">' +
                            '<span class="accion-icon accion-icon-primary"><i class="fas fa-comment-dots"></i></span>' +
                            '<span class="accion-label">Editar comentario</span>' +
                        '</button>';

                    accionesBill +=
                        '<button type="button" class="dropdown-item accion-item accion-anular table_cancelar cancelar_factura">' +
                            '<span class="accion-icon accion-icon-danger">' +
                                '<i class="fas fa-ban"></i>' +
                            '</span>' +
                            '<span class="accion-label">Anular</span>' +
                        '</button>';

                    return '' +
                        '<div class="acciones-caja-wrap">' +
                            '<div class="dropdown acciones-dropdown">' +
                                '<button type="button" class="btn btn-sm btn-acciones js-acciones-toggle" aria-haspopup="true" aria-expanded="false">' +
                                    '<i class="fas fa-cog"></i>' +
                                    '<span>Acciones</span>' +
                                '</button>' +
                                '<div class="dropdown-menu dropdown-menu-right acciones-menu">' +
                                    accionesBill +
                                '</div>' +
                            '</div>' +
                        '</div>';
                }
            },
            {
                data: "fecha",
                className: "text-nowrap"
            },
            {
                data: "tipo_documento",
                className: "text-center text-nowrap",
                render: function(data, type, row) {
                    if (type === 'display') {
                        var tipo = data || "";
                        var tipoNormalizado = String(tipo).toLowerCase();

                        var icon = tipoNormalizado === 'crédito' || tipoNormalizado === 'credito'
                            ? '<i class="fas fa-clock mr-1"></i>'
                            : '<i class="fas fa-check-circle mr-1"></i>';

                        var badgeClass = tipoNormalizado === 'crédito' || tipoNormalizado === 'credito'
                            ? 'badge badge-pill badge-warning'
                            : 'badge badge-pill badge-success';

                        return '<span class="' + badgeClass + '" style="font-size:0.85rem; padding:0.45em 0.7em; font-weight:500;">' +
                            icon + tipo +
                        '</span>';
                    }

                    return data;
                }
            },
            {
                data: "cliente"
            },
            {
                data: "numero",
                className: "text-center text-nowrap"
            },
            {
                data: "subtotal",
                className: "text-right text-nowrap",
                render: function(data, type) {
                    return renderMonedaBill(data, type);
                }
            },
            {
                data: "isv",
                className: "text-right text-nowrap",
                render: function(data, type) {
                    return renderMonedaBill(data, type);
                }
            },
            {
                data: "descuento",
                className: "text-right text-nowrap",
                render: function(data, type) {
                    return renderMonedaBill(data, type);
                }
            },
            {
                data: "nc",
                defaultContent: 0,
                className: "text-right text-nowrap",
                render: function(data, type) {
                    return renderMonedaBill(data, type);
                }
            },
            {
                data: "total",
                className: "text-right text-nowrap",
                render: function(data, type) {
                    return renderMonedaBill(data, type);
                }
            }
        ],

        columnDefs: [
            {
                width: "10%",
                targets: 0
            },
            {
                width: "11%",
                targets: 1
            },
            {
                width: "11%",
                targets: 2
            },
            {
                width: "24%",
                targets: 3
            },
            {
                width: "16%",
                targets: 4
            },
            {
                width: "9%",
                targets: 5
            },
            {
                width: "8%",
                targets: 6
            },
            {
                width: "10%",
                targets: 7
            },
            {
                width: "9%",
                targets: 8
            },
            {
                width: "11%",
                targets: 9
            }
        ],

        buttons: [
            {
                text: '<i class="fas fa-sync-alt fa-lg"></i> Actualizar',
                titleAttr: 'Actualizar Facturas',
                className: 'table_actualizar btn btn-secondary ocultar',
                action: function() {
                    listar_busqueda_bill();
                }
            },
            {
                extend: "excelHtml5",
                text: '<i class="fas fa-file-excel fa-lg"></i> Excel',
                titleAttr: "Excel",
                title: "Reporte Facturas",
                messageBottom: "Fecha de Reporte: " + convertDateFormat(today()),
                className: "table_reportes btn btn-success ocultar",
                exportOptions: {
                    columns: [1, 2, 3, 4, 5, 6, 7, 8, 9]
                }
            },
            {
                extend: "pdf",
                text: '<i class="fas fa-file-pdf fa-lg"></i> PDF',
                titleAttr: "PDF",
                orientation: "landscape",
                title: "Reporte Facturas",
                messageBottom: "Fecha de Reporte: " + convertDateFormat(today()),
                className: "table_reportes btn btn-danger ocultar",
                exportOptions: {
                    columns: [1, 2, 3, 4, 5, 6, 7, 8, 9]
                },
                customize: function(doc) {
                    if (typeof imagen !== "undefined" && imagen) {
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

        footerCallback: function() {
            var api = this.api();

            var totalSubtotal = api.column(5, { page: "current" }).data().reduce(function(a, b) {
                return parseMontoBill(a) + parseMontoBill(b);
            }, 0);

            var totalISV = api.column(6, { page: "current" }).data().reduce(function(a, b) {
                return parseMontoBill(a) + parseMontoBill(b);
            }, 0);

            var totalDescuento = api.column(7, { page: "current" }).data().reduce(function(a, b) {
                return parseMontoBill(a) + parseMontoBill(b);
            }, 0);

            var totalNC = api.column(8, { page: "current" }).data().reduce(function(a, b) {
                return parseMontoBill(a) + parseMontoBill(b);
            }, 0);

            var totalGeneral = api.column(9, { page: "current" }).data().reduce(function(a, b) {
                return parseMontoBill(a) + parseMontoBill(b);
            }, 0);

            $("#bill_footer_subtotal").html(
                '<span style="font-size:0.95rem; font-weight:400; white-space:nowrap;">' +
                    formatoMonedaBill(totalSubtotal) +
                '</span>'
            );

            $("#bill_footer_isv").html(
                '<span style="font-size:0.95rem; font-weight:400; white-space:nowrap;">' +
                    formatoMonedaBill(totalISV) +
                '</span>'
            );

            $("#bill_footer_descuento").html(
                '<span style="font-size:0.95rem; font-weight:400; white-space:nowrap;">' +
                    formatoMonedaBill(totalDescuento) +
                '</span>'
            );

            $("#bill_footer_nc").text(formatoMonedaBill(totalNC));

            $("#bill_footer_total").html(
                '<span style="font-size:0.95rem; font-weight:400; white-space:nowrap;">' +
                    formatoMonedaBill(totalGeneral) +
                '</span>'
            );

            $("#contador-registros").html(api.rows({ filter: "applied" }).data().length);
        },

        drawCallback: function(settings) {
            getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());

            if (typeof cerrarDropdownAcciones === "function") {
                cerrarDropdownAcciones();
            }

            $('[title]').tooltip({
                container: "body",
                placement: "top"
            });
        }
    });

    table_busqueda_bill.search('').draw();

    $('#buscar').focus();

    view_correo_bills_dataTable("#DatatableBusquedaBill tbody", table_busqueda_bill);
    view_reporte_bill_dataTable("#DatatableBusquedaBill tbody", table_busqueda_bill);
    view_comoprobante_bill_dataTable("#DatatableBusquedaBill tbody", table_busqueda_bill);
    view_anular_bill_dataTable("#DatatableBusquedaBill tbody", table_busqueda_bill);
};

var view_anular_bill_dataTable = function (tbody, table) {
    $(tbody).off("click", "button.cancelar_factura");
    $(tbody).on("click", "button.cancelar_factura", function (e) {
        e.preventDefault();

        var data = table.row($(this).parents("tr")).data();

        if (!data || !data.facturas_id) {
            showNotify('error', 'Error', 'No se pudo obtener la factura seleccionada');
            return false;
        }

        if (typeof validarAdminSistema !== 'function') {
            showNotify('error', 'Validación no disponible', 'No está cargado el JS de autenticación administrativa.');
            return false;
        }

        var facturaId = data.facturas_id;
        var numeroFactura = data.number || data.numero || data.factura || data.numero_factura || data.facturas_id;

        validarAdminSistema(function (permitido) {
            if (permitido !== true) {
                return;
            }

            anularFacturas(facturaId, {
                permitir_regenerar: true,
                origen: 'facturacion'
            });
        }, {
            mensaje: 'Para anular esta factura debe validar un administrador.',
            modulo: 'Facturación',
            accion: 'Anular factura',
            referencia_id: facturaId,
            referencia_texto: numeroFactura,
            motivo: 'Validación requerida para anular factura desde facturación'
        });

        return false;
    });
};

var view_correo_bills_dataTable = function(tbody, table) {
    $(tbody).off("click", "button.email_factura");
    $(tbody).on("click", "button.email_factura", function(e) {
        e.preventDefault();
        var data = table.row($(this).parents("tr")).data();
        mailBill(data.facturas_id);
    });
}

var view_reporte_bill_dataTable = function(tbody, table) {
    $(tbody).off("click", "button.print_factura");
    $(tbody).on("click", "button.print_factura", function(e) {
        e.preventDefault();
        var data = table.row($(this).parents("tr")).data();
        printBill(data.facturas_id);
    });
}

var view_comoprobante_bill_dataTable = function(tbody, table) {
    $(tbody).off("click", "button.print_comprobante");
    $(tbody).on("click", "button.print_comprobante", function(e) {
        e.preventDefault();
        var data = table.row($(this).parents("tr")).data();
        var url_comprobante = '<?php echo SERVERURL; ?>core/generaComprobante.php?facturas_id=' + data
            .facturas_id;
        window.open(url_comprobante);
    });
}

function getReporteFactura() {
    var url = '<?php echo SERVERURL; ?>core/getTipoFacturaReporte.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#formulario_bill #tipo_factura, #tipo_factura_efectivo_reporte').html("");
            $('#formulario_bill #tipo_factura, #tipo_factura_efectivo_reporte').html(data);
            $('#formulario_bill #tipo_factura, #tipo_factura_efectivo_reporte').izzySelect2Bridge('refresh');
        }
    });
}

function getEstadoFacturaCredito() {
    var url = '<?php echo SERVERURL; ?>core/getEstadoFacturaCredito.php';

    $.ajax({
        type: "POST",
        url: url,
        async: true,
        success: function(data) {
            $('#formulario_busqueda_cuentas_cobrar_clientes #cobrar_clientes_estado').html("");
            $('#formulario_busqueda_cuentas_cobrar_clientes #cobrar_clientes_estado').html(data);
            $('#formulario_busqueda_cuentas_cobrar_clientes #cobrar_clientes_estado').izzySelect2Bridge(
                'refresh');
        }
    });
}

$('#formulario_bill_draft #search').on("click", function(e) {
    e.preventDefault();
    listar_busqueda_bill_draf();
});

$('#formulario_bill #search').on("click", function(e) {
    e.preventDefault();
    listar_busqueda_bill();
});


/* =========================================================
   SEGURIDAD CONFIGURABLE - DESCUENTOS / MODIFICACIÓN DE PRECIO
   ---------------------------------------------------------
   config_id = 8
   activar = 1 -> solicita clave administrativa.
   activar = 2 -> NO solicita clave (valor por defecto).

   IMPORTANTE:
   - Configuración de facturación SIEMPRE solicita clave.
   - Esta opción SOLO controla Descuento y Modificar precio.
   - Los permisos existentes no se eliminan ni se reemplazan.
========================================================= */
window.IZZY_SEGURIDAD_DESCUENTO_PRECIO = {
    cargado: false,
    activar: 2,
    solicitud: null
};

function cargarSeguridadDescuentoPrecioFactura(forzar) {
    if (
        window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.cargado === true &&
        forzar !== true
    ) {
        return $.Deferred().resolve({
            success: true,
            activar: window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.activar
        }).promise();
    }

    if (
        window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.solicitud &&
        forzar !== true
    ) {
        return window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.solicitud;
    }

    window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.solicitud = $.ajax({
        type: 'GET',
        url: '<?php echo SERVERURL;?>core/facturas/getConfigFacturaExtras.php',
        dataType: 'json',
        cache: false,
        timeout: 10000
    }).done(function (response) {
        var activar = 2;

        if (response && response.success === true) {
            if (response.seguridad_descuento_precio !== undefined) {
                activar = parseInt(response.seguridad_descuento_precio || 2, 10);
            } else if (response.config && response.config['8'] !== undefined) {
                activar = parseInt(response.config['8'] || 2, 10);
            }
        }

        window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.activar = activar === 1 ? 1 : 2;
        window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.cargado = true;
    }).fail(function () {
        // Falla segura para operación: la opción es desactivada por defecto.
        // No bloqueamos facturación si la consulta auxiliar falla.
        window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.activar = 2;
        window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.cargado = true;
    }).always(function () {
        window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.solicitud = null;
    });

    return window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.solicitud;
}

function requiereClaveDescuentoPrecioFactura() {
    return parseInt(
        (window.IZZY_SEGURIDAD_DESCUENTO_PRECIO || {}).activar || 2,
        10
    ) === 1;
}

function autorizarAccionEspecialFactura(accion, referenciaTexto, callback) {
    if (typeof callback !== 'function') {
        return;
    }

    function ejecutarSegunConfiguracion() {
        if (!requiereClaveDescuentoPrecioFactura()) {
            callback();
            return;
        }

        if (typeof validarAdminSistema !== 'function') {
            showNotify(
                'error',
                'Validación no disponible',
                'No está cargado el componente de autenticación administrativa.'
            );
            return;
        }

        validarAdminSistema(function (permitido) {
            if (permitido === true) {
                callback();
            }
        }, {
            mensaje: 'Esta acción requiere validación administrativa porque la seguridad de descuentos y precios está activa.',
            modulo: 'Facturación',
            accion: accion || 'Acción especial de facturación',
            referencia_id: '',
            referencia_texto: referenciaTexto || '',
            motivo: 'Seguridad configurable para descuentos y modificación de precio'
        });
    }

    if (window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.cargado === true) {
        ejecutarSegunConfiguracion();
        return;
    }

    cargarSeguridadDescuentoPrecioFactura(false).always(function () {
        ejecutarSegunConfiguracion();
    });
}

// Precarga sin bloquear la interfaz.
$(() => {
    cargarSeguridadDescuentoPrecioFactura(false);
});


//INICIO DESCUENTO PRODUCTO EN FACTURACION
$(() => {
    $(() => {
        $("#invoice-form #invoiceItem").off('click.descuentoFacturaEscritorio', '.aplicar_descuento');
        $("#invoice-form #invoiceItem").on('click.descuentoFacturaEscritorio', '.aplicar_descuento', function(e) {
            e.preventDefault();

            var elementoDescuento = this;

            autorizarAccionEspecialFactura(
                'Aplicar descuento',
                'Descuento de producto en factura',
                function () {
                    abrirDescuentoFacturaEscritorio(elementoDescuento);
                }
            );
        });
    });

    function abrirDescuentoFacturaEscritorio(elementoDescuento) {
            // Obtener la fila actual
            var row_index = obtenerRowIndexFacturaDesdeElemento(elementoDescuento);
            
            // Validar si es una fila válida
            if (row_index === undefined || row_index === null || row_index < 0) {
                // Buscar la última fila con producto
                var totalFilas = parseInt($('#bill_row').val(), 10) || 0;
                for (var i = totalFilas; i >= 0; i--) {
                    var pid = $('#productos_id_' + i).val();
                    if (pid && pid !== '' && pid !== '0') {
                        row_index = i;
                        break;
                    }
                }
            }
            
            var productos_id = $("#invoice-form #invoiceItem #productos_id_" + row_index).val();
            var cliente_id = $('#invoice-form #cliente_id').val();

            if (cliente_id === "" || !productos_id || productos_id === "" || productos_id === "0") {
                showNotify('error', 'Error', 'Debe seleccionar un cliente y un producto antes de continuar');
                return;
            }

            var producto = $("#invoice-form #invoiceItem #productName_" + row_index).val();
            var precio = normalizarNumeroFactura($("#invoice-form #invoiceItem #price_" + row_index).val());
            var cantidad = normalizarNumeroFactura($("#invoice-form #invoiceItem #quantity_" + row_index).val());
            var descuentoActual = normalizarNumeroFactura($("#invoice-form #invoiceItem #discount_" + row_index).val());
            var total = precio * cantidad;

            $('#formDescuentoFacturacion')[0].reset();

            $('#formDescuentoFacturacion #row_index').val(row_index);
            $('#formDescuentoFacturacion #col_index').val($(elementoDescuento).closest("td").index());
            $('#formDescuentoFacturacion #descuento_productos_id').val(productos_id);
            $('#formDescuentoFacturacion #producto_descuento_fact').val(producto);
            $('#formDescuentoFacturacion #precio_descuento_fact').val(total.toFixed(2));
            $('#formDescuentoFacturacion #cantidad_descuento_fact').val(cantidad);
            $('#formDescuentoFacturacion #descuento_fact').val(descuentoActual.toFixed(2));

            if (total > 0) {
                $('#formDescuentoFacturacion #porcentaje_descuento_fact').val(((descuentoActual / total) * 100).toFixed(2));
            } else {
                $('#formDescuentoFacturacion #porcentaje_descuento_fact').val('0.00');
            }

            $('#formDescuentoFacturacion #pro_descuento_fact').val("Aplicar Descuento");

            getPermisosTipoUsuarioAccesosForms(getPrivilegioTipoUsuario());

            $('#modalDescuentoFacturacion').modal({
                show: true,
                keyboard: false,
                backdrop: 'static'
            });
    }

    $("#formDescuentoFacturacion #porcentaje_descuento_fact").off("keyup.descuentoFacturaEscritorio change.descuentoFacturaEscritorio");
    $("#formDescuentoFacturacion #porcentaje_descuento_fact").on("keyup.descuentoFacturaEscritorio change.descuentoFacturaEscritorio", function() {
        var total = normalizarNumeroFactura($('#formDescuentoFacturacion #precio_descuento_fact').val());
        var porcentaje = normalizarNumeroFactura($(this).val());

        if (total <= 0 || porcentaje <= 0) {
            $('#formDescuentoFacturacion #descuento_fact').val('0.00');
            return;
        }

        var descuento = total * (porcentaje / 100);
        $('#formDescuentoFacturacion #descuento_fact').val(descuento.toFixed(2));
    });

    $("#formDescuentoFacturacion #descuento_fact").off("keyup.descuentoFacturaEscritorio change.descuentoFacturaEscritorio");
    $("#formDescuentoFacturacion #descuento_fact").on("keyup.descuentoFacturaEscritorio change.descuentoFacturaEscritorio", function() {
        var total = normalizarNumeroFactura($('#formDescuentoFacturacion #precio_descuento_fact').val());
        var descuento = normalizarNumeroFactura($(this).val());

        if (total <= 0 || descuento <= 0) {
            $('#formDescuentoFacturacion #porcentaje_descuento_fact').val('0.00');
            return;
        }

        var porcentaje = (descuento / total) * 100;
        $('#formDescuentoFacturacion #porcentaje_descuento_fact').val(porcentaje.toFixed(2));
    });
});

$("#reg_DescuentoFacturacion").off("click.descuentoFacturaEscritorio");
$("#reg_DescuentoFacturacion").on("click.descuentoFacturaEscritorio", function(e) {
    e.preventDefault();

    var row_index = $('#formDescuentoFacturacion #row_index').val();
    var descuento = normalizarNumeroFactura($('#formDescuentoFacturacion #descuento_fact').val());
    var precio = normalizarNumeroFactura($("#invoice-form #invoiceItem #price_" + row_index).val());
    var cantidad = normalizarNumeroFactura($("#invoice-form #invoiceItem #quantity_" + row_index).val());

    if (row_index === "" || $("#invoice-form #invoiceItem #productos_id_" + row_index).val() === "") {
        showNotify('error', 'Error', 'No se encontró el producto de la línea seleccionada');
        return;
    }

    var total_sin_descuento = precio * cantidad;

    if (descuento < 0) {
        showNotify('warning', 'Advertencia', 'El descuento no puede ser menor a cero');
        return;
    }

    if (descuento > total_sin_descuento) {
        showNotify('warning', 'Advertencia', 'El valor del descuento es mayor al precio total del artículo, por favor corregir');
        return;
    }

    $("#invoice-form #invoiceItem #discount_" + row_index).val(descuento.toFixed(2));

    (async () => {
        await recalcularISVLinea(row_index);
        calculateTotalFacturas();
        $('#modalDescuentoFacturacion').modal('hide');
    })();
});
//FIN DESCUENTO PRODUCTO EN FACTURACION

//INICIO MODIFICAR PRECIO EN PRODUCTO FACTURACION
$(() => {
    $("#invoice-form #invoiceItem").off('click.editarPrecioFacturaEscritorio', '.aplicar_precio');
    $("#invoice-form #invoiceItem").on('click.editarPrecioFacturaEscritorio', '.aplicar_precio', function(e) {
        e.preventDefault();
        var row_index = obtenerRowIndexFacturaDesdeElemento(this);

        autorizarAccionEspecialFactura(
            'Modificar precio',
            'Modificación de precio en factura',
            function () {
                abrirEditarPrecioFacturaEscritorio(row_index);
            }
        );
    });
});
//FIN MODIFICAR PRECIO EN PRODUCTO FACTURACION

$(() => {
    // Guardar datos de exoneración en campos ocultos al hacer clic en el botón "Guardar datos"
    $("#guardar_exoneracion").click(function() {
        $("#exoneracion_orden").val($("#modal_exoneracion_orden").val());
        $("#exoneracion_constancia").val($("#modal_exoneracion_constancia").val());
        $("#exoneracion_sag").val($("#modal_exoneracion_sag").val());
        $("#exoneracion_orden_interno").val($("#modal_exoneracion_orden_interno").val());
        
        // Cerrar modal
        $("#exoneracionModal").modal("hide");
        
        // Opcional: Mostrar un indicador visual de que hay datos de exoneración
        if ($("#modal_exoneracion_orden").val() || $("#modal_exoneracion_constancia").val() || 
            $("#modal_exoneracion_sag").val() || $("#modal_exoneracion_orden_interno").val()) {
            $("#btn_exoneracion").removeClass("btn-outline-info").addClass("btn-info");
        } else {
            $("#btn_exoneracion").removeClass("btn-info").addClass("btn-outline-info");
        }
    });
    
    // Cargar datos en el modal cuando se abre
    $("#exoneracionModal").on("show.bs.modal", function() {
        $("#modal_exoneracion_orden").val($("#exoneracion_orden").val());
        $("#modal_exoneracion_constancia").val($("#exoneracion_constancia").val());
        $("#modal_exoneracion_sag").val($("#exoneracion_sag").val());
        $("#modal_exoneracion_orden_interno").val($("#exoneracion_orden_interno").val());
    });

    $('#exoneracionModal').on('shown.bs.modal', function() {
        $('#modal_exoneracion_orden').focus();
    });
});


// === Control de Tipo de Factura con botones ===
// Proforma NO bloquea contado/crédito.
// Puede existir:
// Contado + Proforma
// Crédito + Proforma

let tipoActual = 'contado';

function setTipoFactura(tipo) {
    const isContado = (tipo === 'contado');

    tipoActual = tipo;

    $('#tipo-factura-control').removeClass('proforma-activa');

    $('#btn-tipo-contado')
        .prop('disabled', false)
        .toggleClass('active btn-primary', isContado)
        .toggleClass('btn-outline-primary', !isContado);

    $('#btn-tipo-credito')
        .prop('disabled', false)
        .toggleClass('active btn-primary', !isContado)
        .toggleClass('btn-outline-primary', isContado);

    // Backend actual:
    // 1 = Contado
    // 0 = Crédito
    $('#facturas_activo').val(isContado ? 1 : 0);

    if ($('#label_facturas_activo').length) {
        $('#label_facturas_activo').text(isContado ? 'Contado' : 'Crédito');
    }

    }

// Inicial: siempre Contado seleccionado
$(function () {
    setTipoFactura('contado');
});

// Click en Contado
$(document).off('click.tipoContado', '#btn-tipo-contado');
$(document).on('click.tipoContado', '#btn-tipo-contado', function () {
    setTipoFactura('contado');
});

// Click en Crédito
$(document).off('click.tipoCredito', '#btn-tipo-credito');
$(document).on('click.tipoCredito', '#btn-tipo-credito', function () {
    if (tipoActual === 'contado') {
        $('#confirmTipoFactura')
            .data('next', 'credito')
            .modal({
                show: true,
                keyboard: false,
                backdrop: 'static'
            });
    } else {
        setTipoFactura('credito');
    }
});

// Confirmar Crédito
$(document).off('click.confirmarTipoFactura', '#confirmarCambioTipo');
$(document).on('click.confirmarTipoFactura', '#confirmarCambioTipo', function () {
    const next = $('#confirmTipoFactura').data('next') || 'credito';
    setTipoFactura(next);
    $('#confirmTipoFactura').modal('hide');
});


/*RECURRENCIA EN FACTURAS*/
/* =========== RECURRENCIA EN FACTURAS =========== */

/* Utilidades */
// Utilidad para recalcular ISV de una línea (usada por blur/keyup y +/-)
async function recalcularISVLinea(row_index){
  // llama al nuevo cálculo con caché de ISV 1/2
  await recalcISVForRow(row_index);
}

function _localISOString(dt){
  // datetime-local: "YYYY-MM-DDTHH:mm" (sin zona)
  const pad = n => String(n).padStart(2,'0');
  return dt.getFullYear() + '-' +
         pad(dt.getMonth()+1) + '-' +
         pad(dt.getDate()) + 'T' +
         pad(dt.getHours()) + ':' +
         pad(dt.getMinutes());
}

function fechaLocalRecurrente() {
  var fecha = $('#rec_fecha_inicio').val();
  var hora = $('#rec_hora_inicio').val();
  if (!fecha || !hora) return null;
  var f = fecha.split('-').map(Number);
  var h = hora.split(':').map(Number);
  return new Date(f[0], f[1] - 1, f[2], h[0], h[1] || 0, 0, 0);
}

function sincronizarInicioRecurrente() {
  var fecha = $('#rec_fecha_inicio').val();
  var hora = $('#rec_hora_inicio').val();
  $('#rec_start_at').val(fecha && hora ? fecha + 'T' + hora : '');
}

function formatearFechaRecurrente(fecha) {
  return new Intl.DateTimeFormat('es-HN', {
    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
    hour: 'numeric', minute: '2-digit'
  }).format(fecha);
}

function siguienteFechaVistaRecurrente(actual, frecuencia, diaOriginal) {
  var siguiente = new Date(actual.getTime());
  if (frecuencia === 'daily') siguiente.setDate(siguiente.getDate() + 1);
  if (frecuencia === 'weekly') siguiente.setDate(siguiente.getDate() + 7);
  if (frecuencia === 'monthly') {
    var hora = siguiente.getHours(), minuto = siguiente.getMinutes();
    siguiente = new Date(siguiente.getFullYear(), siguiente.getMonth() + 1, 1, hora, minuto, 0, 0);
    var ultimoDia = new Date(siguiente.getFullYear(), siguiente.getMonth() + 1, 0).getDate();
    siguiente.setDate(Math.min(diaOriginal, ultimoDia));
  }
  return siguiente;
}

function fechaPrimeraEjecucionRecurrente(inicio, frecuencia) {
  if (!inicio) return null;
  var omitirPrimera = $('#rec_omitir_primera').is(':checked') && frecuencia !== 'once';
  return omitirPrimera
    ? siguienteFechaVistaRecurrente(inicio, frecuencia, inicio.getDate())
    : new Date(inicio.getTime());
}

function actualizarOpcionPrimeraRecurrente() {
  var frecuencia = $('#rec_periodicidad').val() || 'monthly';
  var $toggle = $('#rec_omitir_primera');
  var $ayuda = $('#rec_omitir_primera_ayuda');

  if (frecuencia === 'once') {
    if (!$toggle.prop('disabled')) $toggle.data('estado-anterior', $toggle.is(':checked'));
    $toggle.prop('checked', false).prop('disabled', true);
    $ayuda.text('Para “Una vez” se ejecutará exactamente en la fecha y hora seleccionadas.');
    return;
  }

  if ($toggle.prop('disabled')) {
    var previo = $toggle.data('estado-anterior');
    $toggle.prop('checked', previo === undefined ? true : !!previo).removeData('estado-anterior');
  }
  $toggle.prop('disabled', false);
  $ayuda.text($toggle.is(':checked')
    ? 'Activado: la factura actual no se genera por la recurrencia; la primera ejecución automática será en el siguiente período. Puedes emitir la factura actual normalmente si lo deseas.'
    : 'Desactivado: la recurrencia incluye la primera fecha configurada. No emitas la misma factura manualmente para evitar duplicarla.');
}

function actualizarResumenRecurrente() {
  sincronizarInicioRecurrente();
  var inicio = fechaLocalRecurrente();
  var frecuencia = $('#rec_periodicidad').val() || 'monthly';
  var $lista = $('#rec_proximas_fechas').empty();
  actualizarOpcionPrimeraRecurrente();
  if (!inicio || isNaN(inicio.getTime())) {
    $('#rec_resumen_texto').text('Selecciona una fecha y una hora válidas.');
    return;
  }

  var primeraEjecucion = fechaPrimeraEjecucionRecurrente(inicio, frecuencia);
  var omitirPrimera = $('#rec_omitir_primera').is(':checked') && frecuencia !== 'once';
  var dias = ['domingo','lunes','martes','miércoles','jueves','viernes','sábado'];
  var horaTexto = new Intl.DateTimeFormat('es-HN', {hour:'numeric', minute:'2-digit'}).format(inicio);
  var texto = '';
  if (frecuencia === 'once') texto = 'Se generará una sola vez: ' + formatearFechaRecurrente(inicio) + '.';
  if (frecuencia === 'daily') texto = 'Se generará todos los días a las ' + horaTexto + ', comenzando el ' + formatearFechaRecurrente(primeraEjecucion) + '.';
  if (frecuencia === 'weekly') texto = 'Se generará cada ' + dias[inicio.getDay()] + ' a las ' + horaTexto + ', comenzando el ' + formatearFechaRecurrente(primeraEjecucion) + '.';
  if (frecuencia === 'monthly') texto = 'Se generará el día ' + inicio.getDate() + ' de cada mes a las ' + horaTexto + ', comenzando el ' + formatearFechaRecurrente(primeraEjecucion) + '.';
  if (omitirPrimera) texto += ' La fecha actual se omite y la primera generación será en el siguiente período.';
  if ($('#rec_sin_fin').is(':checked') && frecuencia !== 'once') texto += ' Continuará hasta que la canceles.';
  if (!$('#rec_sin_fin').is(':checked') && $('#rec_until').val() && frecuencia !== 'once') texto += ' Finalizará el ' + $('#rec_until').val() + '.';
  $('#rec_resumen_texto').text(texto);

  var cantidad = frecuencia === 'once' ? 1 : 4;
  var cursor = new Date(primeraEjecucion.getTime());
  var hasta = (!$('#rec_sin_fin').is(':checked') && $('#rec_until').val()) ? $('#rec_until').val() : null;
  for (var i = 0; i < cantidad; i++) {
    var fechaIso = cursor.getFullYear() + '-' + String(cursor.getMonth()+1).padStart(2,'0') + '-' + String(cursor.getDate()).padStart(2,'0');
    if (hasta && fechaIso > hasta) break;
    $lista.append('<li>'+escaparTextoRecurrente(formatearFechaRecurrente(cursor))+'</li>');
    cursor = siguienteFechaVistaRecurrente(cursor, frecuencia, inicio.getDate());
  }
  if (!$lista.children().length) $lista.append('<li>La fecha final no permite ninguna generación.</li>');
}

function hayDetalleFactura(){
  const totalFilas = parseInt($('#bill_row').val(), 10) || 0;
  for (let i = 0; i <= totalFilas; i++){
    // Buscar por cualquiera de estos campos
    const pid   = $('#productos_id_'+i).val();
    const pname = $('#productName_'+i).val();
    const qty   = $('#quantity_'+i).val();
    const price = $('#price_'+i).val();
    const barcode = $('#bar-code-id_'+i).val();
    
    // Si tiene código de barras o ID de producto, está cargado
    if((barcode && barcode !== '') || (pid && pid !== '' && pid !== '0')){
      return true;
    }
    if(pname && pname !== '' && pname !== 'Descripción del Producto'){
      return true;
    }
    if(qty && parseFloat(qty) > 0 && price && parseFloat(price) > 0){
      return true;
    }
  }
  return false;
}

function hayEncabezado(){
  return !!($('#cliente_id').val() && $('#colaborador_id').val());
}

/* Abrir modal de recurrencia */
$(document).on('click', '#addRecurringBill', function(){
  if (!izzyCajaUsuarioCache.cargado || parseInt(izzyCajaUsuarioCache.estado || 2, 10) !== 1 || parseInt(izzyCajaUsuarioCache.apertura_id || 0, 10) <= 0) {
    showNotify('warning','Caja cerrada','Debes aperturar la caja antes de programar una factura recurrente.');
    return;
  }

  // Cada vez que se abre el modal se muestran únicamente las programaciones
  // pendientes/activas. Finalizadas y canceladas quedan disponibles mediante
  // los filtros, pero no saturan el listado principal.
  filtroEstadoRecurrente = '1';

  // Al abrir una nueva programación se habilita nuevamente el guardado.
  $('#confirmRecurring')
    .prop('disabled', false)
    .html('<i class="fas fa-calendar-check mr-1"></i> Guardar recurrencia');

  // Las recurrencias siempre generan cuentas por cobrar al crédito.
  $('#rec_tipo_factura').val('2');

  // Documento por defecto: normal (0)
  $('#rec_tipo_documento').val('0');
  $('#btn-rec-tipo-normal').addClass('btn-primary').removeClass('btn-outline-primary');
  $('#btn-rec-tipo-proforma').addClass('btn-outline-primary').removeClass('btn-primary');

  // Fecha inicio default: ahora + 10min
  var now = new Date();
  now.setMinutes(now.getMinutes()+10);
  var inicioLocal = _localISOString(now).split('T');
  $('#rec_fecha_inicio').val(inicioLocal[0]);
  $('#rec_hora_inicio').val(inicioLocal[1]);
  sincronizarInicioRecurrente();

  // Periodicidad default
  $('#rec_periodicidad').val('monthly');
  $('.rec-frecuencia').removeClass('active').filter('[data-frecuencia="monthly"]').addClass('active');
  $('#rec_until').val('');
  $('#rec_sin_fin').prop('checked', true);
  $('#rec_omitir_primera').prop('disabled', false).prop('checked', true).removeData('estado-anterior');
  $('#rec_fin_contenedor').hide();
  $('#rec_enviar_correo').prop('checked', true);

  // Reset spinner/info
  $('#rec_info').show();
  $('#rec_spinner').hide();
  actualizarResumenRecurrente();

  $('#recurringBillModal').modal('show');
  listarFacturasRecurrentes();
});

$(document).on('click', '.rec-frecuencia', function() {
  var frecuencia = String($(this).data('frecuencia'));
  $('#rec_periodicidad').val(frecuencia);
  $('.rec-frecuencia').removeClass('active');
  $(this).addClass('active');
  var esUnaVez = frecuencia === 'once';
  $('#rec_sin_fin').closest('.custom-control').toggle(!esUnaVez);
  $('#rec_fin_contenedor').toggle(!esUnaVez && !$('#rec_sin_fin').is(':checked'));
  actualizarOpcionPrimeraRecurrente();
  actualizarResumenRecurrente();
});

$(document).on('change input', '#rec_fecha_inicio, #rec_hora_inicio, #rec_until', actualizarResumenRecurrente);
$(document).on('change', '#rec_omitir_primera', function(){ actualizarOpcionPrimeraRecurrente(); actualizarResumenRecurrente(); });
$(document).on('change', '#rec_sin_fin', function() {
  $('#rec_fin_contenedor').toggle(!this.checked && $('#rec_periodicidad').val() !== 'once');
  if (this.checked) $('#rec_until').val('');
  actualizarResumenRecurrente();
});

/* Toggle tipo documento (0 normal, 1 proforma) */
$(document).on('click', '#btn-rec-tipo-normal, #btn-rec-tipo-proforma', function(){
  var tipo = String($(this).data('tipo')); // "0" o "1"
  $('#rec_tipo_documento').val(tipo);
  $('#btn-rec-tipo-normal')
    .toggleClass('btn-primary', tipo === "0")
    .toggleClass('btn-outline-primary', tipo !== "0");
  $('#btn-rec-tipo-proforma')
    .toggleClass('btn-primary', tipo === "1")
    .toggleClass('btn-outline-primary', tipo !== "1");
});

/* Guardar recurrencia */
$(document).on('click', '#confirmRecurring', function(){
  // El modal puede abrirse solo para consultar recurrencias, pero para guardar
  // debe existir una factura preparada en la pantalla principal.
  if(!hayEncabezado() && !hayDetalleFactura()){
    showNotify('error','Factura sin preparar','No ha seleccionado los datos de la factura. Seleccione cliente, vendedor y agregue al menos un producto antes de guardar la recurrencia.');
    return;
  }
  if(!hayEncabezado()){
    showNotify('error','Faltan datos','Seleccione el cliente y el vendedor de la factura antes de guardar la recurrencia.');
    return;
  }
  if(!hayDetalleFactura()){
    showNotify('error','Factura sin productos','Agregue al menos un producto a la factura antes de guardar la recurrencia.');
    return;
  }

  sincronizarInicioRecurrente();
  var startAt = $('#rec_start_at').val();
  if(!startAt){
    showNotify('error','Error','Debes indicar la fecha de generación');
    return;
  }

  if ($('#rec_periodicidad').val() !== 'once' && !$('#rec_sin_fin').is(':checked') && !$('#rec_until').val()) {
    showNotify('error','Fecha final requerida','Selecciona hasta cuándo se repetirá o activa "Repetir sin fecha final".');
    return;
  }

  // Construir payload (encabezado)
  var payload = {
    clientes_id: $('#cliente_id').val(),
    colaboradores_id: $('#colaborador_id').val(),
    notas: $('#notesBill').val(),
    fecha_dolar: $('#fecha_dolar').val(),
    tipo_documento: $('#rec_tipo_documento').val(), // "0" normal, "1" proforma
    tipo_factura: 2,                                // Recurrente: siempre al crédito
    start_at: startAt,                              // fecha base de la programación
    saltar_primera: ($('#rec_omitir_primera').is(':checked') && $('#rec_periodicidad').val() !== 'once') ? 1 : 0,
    periodicidad: $('#rec_periodicidad').val(),     // once/daily/weekly/monthly (según tu modal)
    until: ($('#rec_periodicidad').val() === 'once' || $('#rec_sin_fin').is(':checked')) ? null : ($('#rec_until').val() || null),
    enviar_correo: $('#rec_enviar_correo').is(':checked') ? 1 : 2,
    exoneracion_orden: $('#exoneracion_orden').val() || null,
    exoneracion_constancia: $('#exoneracion_constancia').val() || null,
    exoneracion_sag: $('#exoneracion_sag').val() || null,
    exoneracion_orden_interno: $('#exoneracion_orden_interno').val() || null,
    detalle: []
  };

  // Detalle
  var totalFilas = parseInt($('#bill_row').val(), 10) || 0;
  for (var i = 0; i <= totalFilas; i++) {
    var pid   = $('#productos_id_'+i).val();
    var pname = $('#productName_'+i).val();
    var qty   = $('#quantity_'+i).val();
    var price = $('#price_'+i).val();
    if(!pid || !pname || !qty || !price) continue;

    payload.detalle.push({
      productos_id : pid,
      producto     : pname,
      cantidad     : parseFloat(qty),
      precio       : parseFloat(price),
      descuento    : parseFloat($('#discount_'+i).val() || 0),
      isv_valor    : parseFloat($('#valor_isv_'+i).val() || 0),
      isv_valor1    : parseFloat($('#valor_isv1_'+i).val() || 0),
      medida       : $('#medida_'+i).val() || '',
      almacen_id   : $('#bodega_'+i).val() || ''
      ,precio_real : parseFloat($('#precio_real_'+i).val() || price)
      ,referencia_producto: $('#referenciaProducto_'+i).val() || ''
    });
  }

  if(payload.detalle.length === 0){
    showNotify('error','Sin productos','Debes tener al menos un producto en la factura');
    return;
  }

  // Spinner ON
  $('#rec_info').hide();
  $('#rec_spinner').show();
  $('#confirmRecurring').prop('disabled', true);

  $.ajax({
    type: 'POST',
    url: "<?php echo SERVERURL;?>core/facturas/agregarFacturaRecurrente.php",
    data: { data: JSON.stringify(payload) },
    dataType: 'json'
  })
  .done(function(res){
    if(res && (res.ok === true || res.success === true)){
      // Mantener el modal abierto para que el usuario vea inmediatamente
      // la recurrencia creada y evitar un segundo guardado accidental.
      $('#rec_info').show();
      $('#rec_spinner').hide();
      $('#confirmRecurring')
        .prop('disabled', true)
        .html('<i class="fas fa-check-circle mr-1"></i> Recurrencia guardada');
      showNotify('success','Recurrencia creada', payload.saltar_primera === 1 ? 'La recurrencia quedó guardada para iniciar en el siguiente período. Puedes emitir la factura actual normalmente.' : 'La recurrencia quedó guardada incluyendo la primera fecha configurada. No emitas esta misma factura manualmente para evitar duplicarla.');
      listarFacturasRecurrentes();
    }else{
      $('#rec_info').show();
      $('#rec_spinner').hide();
      $('#confirmRecurring').prop('disabled', false);
      var msg = (res && (res.msg || res.message)) ? (res.msg || res.message) : 'No se pudo guardar la recurrencia';
      showNotify('error','Error', msg);
    }
  })
  .fail(function(xhr){
    $('#rec_info').show();
    $('#rec_spinner').hide();
    $('#confirmRecurring').prop('disabled', false);
        showNotify('error','Error','Falló la petición al servidor');
  });
});

function escaparTextoRecurrente(valor) {
  return $('<div>').text(valor == null ? '' : String(valor)).html();
}

function etiquetaPeriodicidadRecurrente(valor) {
  return ({ once:'Una vez', daily:'Diaria', weekly:'Semanal', monthly:'Mensual' })[valor] || valor;
}

function formatearMontoRecurrente(valor) {
  var numero = parseFloat(valor || 0);
  return 'L. ' + numero.toLocaleString('es-HN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function formatearFechaRecurrente(valor) {
  if (!valor) return 'Sin próxima fecha';
  var partes = String(valor).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
  if (!partes) return String(valor);
  var fecha = new Date(parseInt(partes[1],10), parseInt(partes[2],10)-1, parseInt(partes[3],10), parseInt(partes[4] || 0,10), parseInt(partes[5] || 0,10));
  return fecha.toLocaleString('es-HN', { day:'2-digit', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit' });
}

var detallesFacturasRecurrentes = {};
var solicitudListadoRecurrentes = null;
var temporizadorListadoRecurrentes = null;
var firmaListadoRecurrentes = '';
var filtroEstadoRecurrente = '1';

function pintarResumenFacturasRecurrentes(resumen) {
  resumen = resumen || {};
  $('#rec_kpi_activas').text(parseInt(resumen.activas || 0, 10).toLocaleString('es-HN'));
  $('#rec_kpi_generadas').text(parseInt(resumen.generadas || 0, 10).toLocaleString('es-HN'));
  $('#rec_kpi_correos').text(parseInt(resumen.correos_enviados || 0, 10).toLocaleString('es-HN'));
  $('#rec_kpi_errores').text(parseInt(resumen.errores || 0, 10).toLocaleString('es-HN'));
  $('#rec_kpi_total').text(formatearMontoRecurrente(resumen.total_facturado || 0));
  $('#rec_kpi_proxima').text(resumen.proxima_generacion ? formatearFechaRecurrente(resumen.proxima_generacion) : 'Sin programación');
  $('#rec_kpi_actualizado').text('Resumen actualizado automáticamente');
}

function aplicarFiltroEstadoRecurrente() {
  var $listado = $('#listaFacturasRecurrentes');
  var $tarjetas = $listado.find('.rec-card');
  var visibles = 0;
  var busqueda = String($('#rec_buscar_programacion').val() || '').toLocaleLowerCase('es').trim();
  var palabras = busqueda.split(/\s+/).filter(Boolean);

  $tarjetas.each(function() {
    var texto = String($(this).text() || '').toLocaleLowerCase('es');
    var coincideBusqueda = palabras.every(function(palabra) { return texto.indexOf(palabra) !== -1; });
    var coincide = coincideBusqueda && (filtroEstadoRecurrente === 'todas' || String($(this).data('estado')) === filtroEstadoRecurrente);
    $(this).toggle(coincide);
    if (coincide) visibles++;
  });

  $('#rec_buscar_resultados').text(visibles + ' de ' + $tarjetas.length + ' programación(es) visibles');
  $listado.find('.rec-filtro-vacio').remove();
  if ($tarjetas.length && visibles === 0) {
    var nombres = { '1':'pendientes', '2':'canceladas', '3':'finalizadas' };
    var texto = nombres[filtroEstadoRecurrente] || 'con este filtro';
    $listado.append('<div class="rec-filtro-vacio" style="display:block"><i class="far fa-calendar-times fa-2x d-block mb-2"></i>No hay programaciones '+texto+'.</div>');
  }

  $('.rec-filtro-estado').removeClass('active')
    .filter('[data-estado="'+filtroEstadoRecurrente+'"]').addClass('active');
}

function actualizarCantidadesFiltroRecurrente(datos) {
  var cantidades = { '1':0, '2':0, '3':0 };
  (datos || []).forEach(function(item) {
    var estado = String(parseInt(item.estado, 10));
    if (Object.prototype.hasOwnProperty.call(cantidades, estado)) cantidades[estado]++;
  });
  $('#rec_cantidad_pendientes').text(cantidades['1']);
  $('#rec_cantidad_canceladas').text(cantidades['2']);
  $('#rec_cantidad_finalizadas').text(cantidades['3']);
  $('#rec_cantidad_todas').text((datos || []).length);
}

function listarFacturasRecurrentes(opciones) {
  opciones = opciones || {};
  var silencioso = opciones.silencioso === true;
  var $listado = $('#listaFacturasRecurrentes');
  if (!$listado.length) return;
  if (solicitudListadoRecurrentes) return solicitudListadoRecurrentes;

  if (!silencioso) {
    $listado.html('<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin mr-1"></i>Cargando programaciones...</div>');
  }

  solicitudListadoRecurrentes = $.ajax({
    type: 'GET',
    url: '<?php echo SERVERURL;?>core/facturas/listarFacturasRecurrentes.php',
    dataType: 'json',
    cache: false,
    timeout: 15000
  }).done(function(res) {
    if (!res || res.ok !== true) {
      if (silencioso) return;
      var mensajeError = (res && res.msg) ? res.msg : 'El servidor no devolvió una respuesta válida.';
      $listado.html('<div class="alert alert-danger mb-0"><i class="fas fa-exclamation-triangle mr-1"></i>'+escaparTextoRecurrente(mensajeError)+'</div>');
      return;
    }

    pintarResumenFacturasRecurrentes(res.resumen);

    if (!Array.isArray(res.data) || res.data.length === 0) {
      if (silencioso && firmaListadoRecurrentes === '[]') return;
      firmaListadoRecurrentes = '[]';
      actualizarCantidadesFiltroRecurrente([]);
      $listado.html('<div class="text-center text-muted py-4"><i class="far fa-calendar-times fa-2x d-block mb-2"></i>No hay programaciones registradas.</div>');
      return;
    }

    var nuevaFirma = JSON.stringify(res.data);
    if (silencioso && nuevaFirma === firmaListadoRecurrentes) {
      return;
    }
    firmaListadoRecurrentes = nuevaFirma;

    var html = '';
    detallesFacturasRecurrentes = {};
    actualizarCantidadesFiltroRecurrente(res.data);
    res.data.forEach(function(item) {
      var estado = parseInt(item.estado, 10);
      var estadoTexto = estado === 1 ? 'Activa' : (estado === 2 ? 'Cancelada' : 'Finalizada');
      var estadoClase = estado === 1 ? 'success' : (estado === 2 ? 'danger' : 'secondary');
      var recId = parseInt(item.rec_id, 10);
      detallesFacturasRecurrentes[recId] = Array.isArray(item.detalle) ? item.detalle : [];
      html += '<div class="rec-card" data-estado="'+estado+'">'
        + '<div class="rec-card-main">'
        + '<div class="d-flex justify-content-between align-items-start">'
        + '<div class="rec-card-title"><i class="fas fa-user mr-1 text-primary"></i>'+escaparTextoRecurrente(item.cliente)+'</div>'
        + '<span class="badge badge-'+estadoClase+'">'+estadoTexto+'</span></div>'
        + '<div class="rec-card-meta">'
        + '<span class="rec-chip"><i class="far fa-file-alt mr-1"></i>'+escaparTextoRecurrente(item.documento)+'</span>'
        + '<span class="rec-chip"><i class="far fa-calendar-alt mr-1"></i>'+escaparTextoRecurrente(etiquetaPeriodicidadRecurrente(item.periodicidad))+'</span>'
        + '<span class="rec-chip"><i class="fas fa-credit-card mr-1"></i>Crédito</span>'
        + '<span class="rec-chip"><i class="fas fa-envelope mr-1"></i>Correo '+(parseInt(item.enviar_correo,10) === 1 ? 'activado' : 'desactivado')+'</span></div>'
        + '<div class="rec-card-datos">'
        + '<div class="rec-dato"><small>Próxima generación</small><strong>'+escaparTextoRecurrente(formatearFechaRecurrente(item.next_run_at))+'</strong></div>'
        + '<div class="rec-dato"><small>Productos</small><strong>'+parseInt(item.cantidad_productos || 0,10)+' producto(s)</strong></div>'
        + '<div class="rec-dato"><small>Total estimado</small><strong>'+escaparTextoRecurrente(formatearMontoRecurrente(item.total_estimado))+'</strong></div></div>'
        + '<div class="rec-card-actions">'
        + '<button type="button" class="btn btn-outline-primary btn-sm ver-detalle-recurrente" data-id="'+recId+'"><i class="fas fa-eye mr-1"></i>Ver detalle</button>'
        + (estado === 1 ? '<button type="button" class="btn btn-outline-primary btn-sm administrar-omisiones-recurrente" data-id="'+recId+'" data-periodicidad="'+escaparTextoRecurrente(item.periodicidad)+'" data-proxima="'+escaparTextoRecurrente(item.next_run_at)+'"><i class="far fa-calendar-times mr-1"></i>Excluir períodos</button>' : '')
        + (estado === 1 ? '<button type="button" class="btn btn-outline-danger btn-sm cancelar-recurrente" data-id="'+recId+'"><i class="fas fa-ban mr-1"></i>Cancelar</button>' : '')
        + '</div></div><div class="rec-detalle" id="rec-detalle-'+recId+'"></div></div>';
    });
    $listado.html(html);
    aplicarFiltroEstadoRecurrente();
  }).fail(function(xhr, estado) {
    // Una actualización automática fallida no reemplaza un listado que ya
    // estaba visible. El siguiente ciclo volverá a intentarlo.
    if (silencioso) return;
    var detalle = estado === 'timeout'
      ? 'La consulta tardó demasiado. Verifique el PHP y la base de datos.'
      : 'No se pudieron cargar las programaciones (HTTP '+(xhr.status || 0)+').';
    $listado.html('<div class="alert alert-danger mb-0"><i class="fas fa-exclamation-triangle mr-1"></i>'+detalle+'</div>');
  }).always(function() {
    solicitudListadoRecurrentes = null;
  });

  return solicitudListadoRecurrentes;
}

$(document).on('input', '#rec_buscar_programacion', function() {
  aplicarFiltroEstadoRecurrente();
});

$(document).on('click', '.rec-filtro-estado', function() {
  filtroEstadoRecurrente = String($(this).data('estado') || '1');
  aplicarFiltroEstadoRecurrente();
});

function detenerActualizacionRecurrentes() {
  if (temporizadorListadoRecurrentes) {
    ambito.cancelarIntervalo(temporizadorListadoRecurrentes);
    temporizadorListadoRecurrentes = null;
  }
}

function iniciarActualizacionRecurrentes() {
  detenerActualizacionRecurrentes();
  temporizadorListadoRecurrentes = ambito.intervalo(function() {
    if ($('#recurringBillModal').hasClass('show')) {
      listarFacturasRecurrentes({ silencioso: true });
    }
  }, 20000);
}

$('#recurringBillModal')
  .off('shown.bs.modal.recurrentesAuto hidden.bs.modal.recurrentesAuto')
  .on('shown.bs.modal.recurrentesAuto', function() {
    iniciarActualizacionRecurrentes();
  })
  .on('hidden.bs.modal.recurrentesAuto', function() {
    detenerActualizacionRecurrentes();
  });

$(document).on('click', '#recargarRecurrentes', function() {
  listarFacturasRecurrentes();
});

$(document).on('click', '.ver-detalle-recurrente', function() {
  var $boton = $(this);
  var recId = parseInt($boton.data('id'), 10);
  var $detalle = $('#rec-detalle-' + recId);
  if (!recId || !$detalle.length) return;

  if ($detalle.is(':visible')) {
    $detalle.slideUp(150);
    $boton.html('<i class="fas fa-eye mr-1"></i>Ver detalle');
    return;
  }
  $detalle.slideDown(150);
  $boton.html('<i class="fas fa-eye-slash mr-1"></i>Ocultar detalle');
  if ($detalle.data('cargado')) return;

  var productos = detallesFacturasRecurrentes[recId] || [];
  var totalDetalle = 0;
  var html = '';
    if (productos.length === 0) {
      html += '<div class="text-muted">Esta programación no tiene productos guardados.</div>';
    } else {
      html += '<div class="rec-producto font-weight-bold text-muted"><span>Producto</span><span>Cantidad</span><span>Precio</span><span>Total</span></div>';
      productos.forEach(function(producto) {
        totalDetalle += parseFloat(producto.total_linea || 0);
        html += '<div class="rec-producto"><strong>'+escaparTextoRecurrente(producto.producto)+'</strong>'
          + '<span>'+escaparTextoRecurrente(producto.cantidad)+' '+escaparTextoRecurrente(producto.medida || '')+'</span>'
          + '<span>'+escaparTextoRecurrente(formatearMontoRecurrente(producto.precio))+'</span>'
          + '<span>'+escaparTextoRecurrente(formatearMontoRecurrente(producto.total_linea))+'</span></div>';
      });
      html += '<div class="rec-detalle-total">Total programado: '+escaparTextoRecurrente(formatearMontoRecurrente(totalDetalle))+'</div>';
    }
    $detalle.data('cargado', true).html(html);
});

$(document).on('click', '.cancelar-recurrente', function() {
  var recId = parseInt($(this).data('id'), 10);
  if (!recId) {
    showNotify('error', 'Recurrencia inválida', 'No se pudo identificar la recurrencia que desea cancelar.');
    return;
  }

  swal({
    title: 'Cancelar factura recurrente',
    text: '¿Está seguro de cancelar esta programación? Ya no se generarán nuevas facturas de esta recurrencia.',
    icon: 'warning',
    buttons: {
      cancel: {
        text: 'No, mantener activa',
        visible: true,
        closeModal: true
      },
      confirm: {
        text: 'Sí, cancelar',
        closeModal: false
      }
    },
    dangerMode: true,
    closeOnEsc: false,
    closeOnClickOutside: false
  }).then(function(confirmarCancelacion) {
    if (confirmarCancelacion !== true) return;

    $.ajax({
      type: 'POST',
      url: '<?php echo SERVERURL;?>core/facturas/cancelarFacturaRecurrente.php',
      dataType: 'json',
      data: { rec_id: recId }
    }).done(function(res) {
      swal.close();
      if (res && res.ok === true) {
        showNotify('success', 'Recurrencia cancelada', res.msg || 'La programación fue cancelada correctamente.');
        listarFacturasRecurrentes();
      } else {
        showNotify('error', 'No se pudo cancelar', (res && res.msg) || 'No se pudo cancelar la recurrencia.');
      }
    }).fail(function() {
      swal.close();
      showNotify('error', 'Error de comunicación', 'No fue posible comunicarse con el servidor para cancelar la recurrencia.');
    });
  });
});

/* ===== CENTRO DE AYUDA DINÁMICO ===== */
(function(){
  var helpCategory = 'all';

  function normalizarAyuda(valor){
    return String(valor || '')
      .toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .trim();
  }

  function obtenerItemsAyuda(){
    return $('#tableShortcuts .help-shortcut-item');
  }

  function aplicarFiltrosAyuda(){
    var term = normalizarAyuda($('#helpSearch').val());
    var visibles = 0;
    var total = 0;

    obtenerItemsAyuda().each(function(){
      total++;
      var $item = $(this);
      var categoria = String($item.data('help-cat') || 'general');
      var texto = normalizarAyuda($item.text() + ' ' + ($item.data('help-key') || ''));
      var coincideCategoria = helpCategory === 'all' || categoria === helpCategory;
      var coincideTexto = !term || texto.indexOf(term) !== -1;
      var mostrar = coincideCategoria && coincideTexto;

      $item.toggle(mostrar);
      if (mostrar) visibles++;
    });

    $('#helpResultCount').text(visibles + (visibles === 1 ? ' resultado' : ' resultados'));
    $('#helpEmptyState').prop('hidden', visibles !== 0);

    var $active = $('#helpCategoryNav .help-category-btn.active');
    var catLabel = $.trim($active.find('span').text()) || 'Todo';
    var descripcion = helpCategory === 'all' ? 'Mostrando todas las opciones.' : 'Categoría: ' + catLabel + '.';
    if (term) descripcion += ' Búsqueda: “' + $.trim($('#helpSearch').val()) + '”.';
    $('#helpCurrentFilter').text(descripcion);

    $('#helpClearSearch').toggleClass('is-visible', !!term);
  }

  function resetearAyuda(enfocar){
    helpCategory = 'all';
    $('#helpSearch').val('');
    $('#helpCategoryNav .help-category-btn').removeClass('active').attr('aria-pressed','false');
    $('#helpCategoryNav .help-category-btn[data-help-category="all"]').addClass('active').attr('aria-pressed','true');
    aplicarFiltrosAyuda();
    if (enfocar) $('#helpSearch').trigger('focus');
  }

  function textoAyudaVisible(){
    var lineas = ['CENTRO DE AYUDA DE FACTURACIÓN', ''];
    obtenerItemsAyuda().filter(':visible').each(function(){
      var $item = $(this);
      var tecla = $.trim($item.find('.help-key').text().replace(/\s+/g,' '));
      var titulo = $.trim($item.find('.help-item-copy strong').first().text());
      var detalle = $.trim($item.find('.help-item-copy p').first().text().replace(/\s+/g,' '));
      lineas.push(tecla + ' — ' + titulo + ' — ' + detalle);
    });
    return lineas.join('\n');
  }

  function copiarTextoAyuda(texto){
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(texto);
    }

    return new Promise(function(resolve, reject){
      try{
        var area = document.createElement('textarea');
        area.value = texto;
        area.setAttribute('readonly','readonly');
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        var ok = document.execCommand('copy');
        document.body.removeChild(area);
        ok ? resolve() : reject(new Error('No se pudo copiar'));
      }catch(e){ reject(e); }
    });
  }

  $(document)
    .off('shown.bs.modal.helpCenter', '#modalAyuda')
    .on('shown.bs.modal.helpCenter', '#modalAyuda', function(){
      resetearAyuda(false);
      ambito.timeout(function(){ $('#helpSearch').trigger('focus'); }, 80);
    })
    .off('input.helpCenter', '#helpSearch')
    .on('input.helpCenter', '#helpSearch', aplicarFiltrosAyuda)
    .off('click.helpCenterCategory', '#helpCategoryNav .help-category-btn')
    .on('click.helpCenterCategory', '#helpCategoryNav .help-category-btn', function(){
      helpCategory = String($(this).data('help-category') || 'all');
      $('#helpCategoryNav .help-category-btn').removeClass('active').attr('aria-pressed','false');
      $(this).addClass('active').attr('aria-pressed','true');
      aplicarFiltrosAyuda();
    })
    .off('click.helpCenterClear', '#helpClearSearch')
    .on('click.helpCenterClear', '#helpClearSearch', function(){
      $('#helpSearch').val('').trigger('focus');
      aplicarFiltrosAyuda();
    })
    .off('click.helpCenterReset', '#helpResetFilters')
    .on('click.helpCenterReset', '#helpResetFilters', function(){ resetearAyuda(true); })
    .off('click.helpCenterQuick', '#helpQuickGrid .help-quick-btn')
    .on('click.helpCenterQuick', '#helpQuickGrid .help-quick-btn', function(){
      var key = String($(this).data('help-jump') || '');
      helpCategory = 'all';
      $('#helpCategoryNav .help-category-btn').removeClass('active').attr('aria-pressed','false');
      $('#helpCategoryNav .help-category-btn[data-help-category="all"]').addClass('active').attr('aria-pressed','true');
      $('#helpSearch').val(key);
      aplicarFiltrosAyuda();
      var $first = obtenerItemsAyuda().filter(':visible').first();
      if ($first.length) {
        $first.addClass('help-item-highlight');
        var container = document.querySelector('.help-shortcuts-panel');
        if (container && $first[0]) {
          var top = $first[0].offsetTop - 12;
          if (typeof container.scrollTo === 'function') container.scrollTo({top: top, behavior: 'smooth'});
          else container.scrollTop = top;
        }
        ambito.timeout(function(){ $first.removeClass('help-item-highlight'); }, 1200);
      }
    });

  $('#helpCopy').off('click.helpCenter').on('click.helpCenter', function(){
    var texto = textoAyudaVisible();
    if (!texto || obtenerItemsAyuda().filter(':visible').length === 0) {
      if (typeof showNotify === 'function') showNotify('warning','Sin resultados','No hay elementos visibles para copiar.');
      return;
    }
    copiarTextoAyuda(texto).then(function(){
      if (typeof showNotify === 'function') showNotify('success','Copiado','La ayuda visible fue copiada al portapapeles.');
    }).catch(function(){
      if (typeof showNotify === 'function') showNotify('error','No se pudo copiar','Seleccione y copie la información manualmente.');
    });
  });

  $('#helpPrint').off('click.helpCenter').on('click.helpCenter', function(){
    var items = [];
    obtenerItemsAyuda().filter(':visible').each(function(){
      var $item = $(this);
      items.push({
        key: $.trim($item.find('.help-key').text().replace(/\s+/g,' ')),
        title: $.trim($item.find('.help-item-copy strong').first().text()),
        desc: $.trim($item.find('.help-item-copy p').first().text().replace(/\s+/g,' '))
      });
    });

    if (!items.length) {
      if (typeof showNotify === 'function') showNotify('warning','Sin resultados','No hay elementos visibles para imprimir.');
      return;
    }

    var rows = items.map(function(it){
      return '<tr><td><kbd>' + $('<div>').text(it.key).html() + '</kbd></td><td><strong>' + $('<div>').text(it.title).html() + '</strong></td><td>' + $('<div>').text(it.desc).html() + '</td></tr>';
    }).join('');

    var w = window.open('', '_blank');
    if (!w) {
      if (typeof showNotify === 'function') showNotify('error','Impresión bloqueada','Permita ventanas emergentes para imprimir la ayuda.');
      return;
    }
    w.document.write('<html><head><title>Centro de Ayuda - Facturación</title><style>'+
      'body{font:14px/1.45 -apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;padding:28px;color:#23384c}'+
      'h1{font-size:22px;margin:0 0 6px}p{color:#68798a;margin:0 0 20px}'+
      'table{width:100%;border-collapse:collapse}th,td{padding:10px 12px;border-bottom:1px solid #dfe7ee;text-align:left;vertical-align:top}'+
      'th{background:#f5f8fa}kbd{display:inline-block;background:#243b53;color:#fff;padding:3px 7px;border-radius:5px;white-space:nowrap}'+
      '</style></head><body><h1>Centro de Ayuda de Facturación</h1><p>Atajos y operaciones visibles según los filtros seleccionados.</p><table><thead><tr><th>Tecla</th><th>Acción</th><th>Descripción</th></tr></thead><tbody>'+rows+'</tbody></table></body></html>');
    w.document.close();
    w.focus();
    window.setTimeout(function(){ w.print(); }, 120);
  });
})();

/* =========================================================
   CONFIGURACIÓN DE FACTURA
   ---------------------------------------------------------
   Funciones principales:
   abrirConfigFacturaConValidacionAdmin()
   - Pide validación administrativa.
   - Si permite, abre el modal de configuración.

   abrirModalConfigFactura()
   - Abre #modalConfigFactura.
   - Luego carga configuración.

   cargarConfigFactura()
   - Consulta core/facturas/getConfigFactura.php.

   renderConfigFactura(items)
   - Pinta las opciones dentro del modal.

   guardarConfigFactura()
   - Envía cambios a core/facturas/updateConfigFactura.php.
========================================================= */

function abrirConfigFacturaConValidacionAdmin() {
    if (typeof validarAdminSistema !== 'function') {
        showNotify('error', 'Validación no disponible', 'No está cargado el JS de autenticación administrativa.');
        return;
    }

    validarAdminSistema(function (permitido) {
        if (permitido !== true) {
            return;
        }

        abrirModalConfigFactura();
    }, {
        mensaje: 'Para modificar la configuración de facturación debe validar un administrador.',
        modulo: 'Facturación',
        accion: 'Abrir configuración de facturación',
        referencia_id: '',
        referencia_texto: 'Configuración de factura / caja / proformas / ISV',
        motivo: 'Validación requerida para modificar configuración'
    });
}

function abrirModalConfigFactura() {
    if ($('#modalConfigFactura').length === 0) {
        showNotify('error', 'Modal no encontrado', 'No existe el modal de configuración de factura.');
        return;
    }

    if (!AUTH_ADMIN_SISTEMA_TOKEN || AUTH_ADMIN_SISTEMA_TOKEN === '') {
        showNotify('error', 'Validación requerida', 'Debe validar un administrador antes de abrir la configuración.');
        return;
    }

    $('#modalConfigFactura').modal({
        show: true,
        keyboard: false,
        backdrop: 'static'
    });

    cargarConfigFactura();
}


var IZZY_CONFIG_FACTURA_META = {
    1: {
        titulo: 'Mostrar detalle de facturas en caja',
        categoria: 'Caja',
        descripcion: 'Controla si el módulo de caja puede mostrar el detalle de facturas relacionado con ventas y movimientos.',
        activo_texto: 'Activo: el usuario puede ver el detalle de facturas dentro de caja.',
        inactivo_texto: 'Inactivo: el detalle de facturas no se muestra dentro de caja.',
        activar_default: 1
    },
    2: {
        titulo: 'Validar apertura de caja',
        categoria: 'Caja',
        descripcion: 'Controla si el sistema exige una caja abierta antes de facturar o cobrar.',
        activo_texto: 'Activo: el usuario debe tener caja abierta para operar ventas y cobros.',
        inactivo_texto: 'Inactivo: la facturación no exige una apertura de caja previa.',
        activar_default: 1
    },
    3: {
        titulo: 'Activar proformas',
        categoria: 'Proformas',
        descripcion: 'Controla si la vista de facturación permite generar documentos tipo proforma.',
        activo_texto: 'Activo: se permite generar facturas proforma.',
        inactivo_texto: 'Inactivo: se oculta o bloquea la generación de proformas.',
        activar_default: 2
    },
    4: {
        titulo: 'Rebajar inventario en proforma',
        categoria: 'Proformas',
        descripcion: 'Controla si una proforma puede descontar inventario cuando el usuario lo indique.',
        activo_texto: 'Activo: la proforma puede rebajar inventario según la opción seleccionada.',
        inactivo_texto: 'Inactivo: la proforma no rebaja inventario aunque el usuario lo intente.',
        activar_default: 2
    },
    5: {
        titulo: 'Cobrar proformas',
        categoria: 'Proformas',
        descripcion: 'Controla si una proforma de contado puede abrir el modal de pago.',
        activo_texto: 'Activo: las proformas habilitadas pueden pasar por el flujo de cobro.',
        inactivo_texto: 'Inactivo: la proforma solo se imprime o registra sin cobro directo.',
        activar_default: 2
    },
    6: {
        titulo: 'Calcular ISV en proformas',
        categoria: 'Proformas',
        descripcion: 'Controla si las proformas calculan ISV cuando el producto tiene ISV activo.',
        activo_texto: 'Activo: la proforma calcula ISV según isv_venta, isv1 e isv2 del producto.',
        inactivo_texto: 'Inactivo: la proforma se genera sin cálculo de ISV.',
        activar_default: 1
    },
    7: {
        titulo: 'Convertir proforma pagada a factura',
        categoria: 'Proformas',
        descripcion: 'Controla si al completar el pago de una proforma el sistema continúa con la conversión a factura normal.',
        activo_texto: 'Activo: una proforma que completa su pago puede convertirse a factura normal según el flujo existente.',
        inactivo_texto: 'Inactivo: completar el pago no ejecuta la conversión automática a factura normal.',
        activar_default: 1
    },
    8: {
        titulo: 'Solicitar clave para descuentos y precios',
        categoria: 'Seguridad',
        descripcion: 'Agrega una validación administrativa antes de aplicar descuentos o modificar el precio de un producto en Facturación.',
        activo_texto: 'Activo: F4/Descuento y F6/Modificar precio solicitan credenciales administrativas antes de abrir.',
        inactivo_texto: 'Inactivo: descuentos y modificaciones de precio funcionan sin clave adicional. Esta es la opción predeterminada.',
        activar_default: 2
    }
};

function normalizarConfigFacturaCompleta(items, extras) {
    var porId = {};
    var entrada = Array.isArray(items) ? items : [];

    entrada.forEach(function (item) {
        var id = parseInt(item.config_id || 0, 10);
        if (id > 0) {
            porId[id] = $.extend({}, item);
        }
    });

    extras = extras || {};
    Object.keys(extras).forEach(function (key) {
        var id = parseInt(key || 0, 10);
        if (id > 0) {
            porId[id] = porId[id] || { config_id: id };
            porId[id].activar = parseInt(extras[key] || 2, 10);
        }
    });

    Object.keys(IZZY_CONFIG_FACTURA_META).forEach(function (key) {
        var id = parseInt(key, 10);
        var meta = IZZY_CONFIG_FACTURA_META[id];
        var item = porId[id] || { config_id: id };

        item.config_id = id;
        item.accion = item.accion || meta.titulo;
        item.titulo = item.titulo || meta.titulo;
        item.categoria = item.categoria || meta.categoria;
        item.descripcion = item.descripcion || meta.descripcion;
        item.activo_texto = item.activo_texto || meta.activo_texto;
        item.inactivo_texto = item.inactivo_texto || meta.inactivo_texto;

        var valor = parseInt(item.activar || meta.activar_default || 2, 10);
        item.activar = valor === 1 ? 1 : 2;

        porId[id] = item;
    });

    return Object.keys(porId)
        .map(function (key) { return porId[key]; })
        .filter(function (item) {
            var id = parseInt(item.config_id || 0, 10);
            return id >= 1 && id <= 8;
        })
        .sort(function (a, b) {
            return parseInt(a.config_id, 10) - parseInt(b.config_id, 10);
        });
}

function obtenerConfigFacturaExtras() {
    return $.ajax({
        type: 'GET',
        url: '<?php echo SERVERURL;?>core/facturas/getConfigFacturaExtras.php',
        dataType: 'json',
        cache: false,
        timeout: 10000,
        data: {
            _t: Date.now()
        }
    }).then(function (response) {
        if (!response || response.success !== true || !response.config) {
            return $.Deferred().reject().promise();
        }

        return {
            7: parseInt(response.config['7'] || 1, 10) === 1 ? 1 : 2,
            8: parseInt(response.config['8'] || 2, 10) === 1 ? 1 : 2
        };
    });
}


function cargarConfigFactura() {
    if (!AUTH_ADMIN_SISTEMA_TOKEN || AUTH_ADMIN_SISTEMA_TOKEN === '') {
        showNotify('error', 'Validación requerida', 'Debe validar un administrador antes de cargar la configuración.');
        return;
    }

    $('#config_factura_contenido').html(
        '<div class="config-factura-loading">' +
            '<i class="fas fa-spinner fa-spin"></i> Cargando configuración...' +
        '</div>'
    );

    $.ajax({
        type: 'POST',
        url: '<?php echo SERVERURL;?>core/facturas/getConfigFactura.php',
        dataType: 'json',
        data: {
            token: AUTH_ADMIN_SISTEMA_TOKEN
        },
        success: function (response) {
            if (!response || response.success !== true) {
                showNotify(
                    'error',
                    'Error',
                    response && response.message ? response.message : 'No se pudo cargar la configuración.'
                );
                return;
            }

            obtenerConfigFacturaExtras().then(function (extras) {
                extras = extras && typeof extras === 'object' ? extras : {};

                renderConfigFactura(
                    normalizarConfigFacturaCompleta(response.config || [], extras)
                );
            }, function () {
                // Si el auxiliar falla, no inventamos un valor para ID 8.
                // Conservamos lo devuelto por el endpoint principal y avisamos.
                renderConfigFactura(
                    normalizarConfigFacturaCompleta(response.config || [], {})
                );

                showNotify(
                    'warning',
                    'Seguridad no verificada',
                    'No fue posible consultar el estado de seguridad adicional. Recargue la configuración antes de modificarla.'
                );
            });
        },
        error: function (xhr) {
                        showNotify('error', 'Error', 'Error de comunicación al cargar configuración.');
        }
    });
}

function renderConfigFactura(items) {
    if (!items || items.length === 0) {
        $('#config_factura_contenido').html(
            '<div class="config-factura-loading">No hay configuraciones disponibles.</div>'
        );
        return;
    }

    var html = '';

    items.forEach(function (item) {
        var activo = parseInt(item.activar || 2, 10) === 1;
        var checked = activo ? 'checked' : '';
        var estadoTexto = activo ? 'Activo' : 'Inactivo';
        var badgeClass = activo ? 'is-active' : 'is-inactive';
        var textoEstado = activo ? item.activo_texto : item.inactivo_texto;

        var categoria = String(item.categoria || '').toLowerCase();
        var icono = 'fa-cog';

        if (categoria === 'caja') {
            icono = 'fa-cash-register';
        } else if (categoria === 'proformas') {
            icono = 'fa-file-invoice';
        } else if (categoria === 'seguridad') {
            icono = 'fa-shield-alt';
        }

        html += ''
            + '<div class="config-factura-item" data-config-id="' + item.config_id + '">'

            + '    <div class="config-factura-item-header">'
            + '        <div class="config-factura-item-title">'
            + '            <div class="config-factura-icon">'
            + '                <i class="fas ' + icono + '"></i>'
            + '            </div>'
            + '            <div>'
            + '                <h6>' + escaparHtmlConfigFactura(item.titulo) + '</h6>'
            + '                <span class="config-factura-meta">' + escaparHtmlConfigFactura(item.categoria) + ' / ID ' + item.config_id + '</span>'
            + '            </div>'
            + '        </div>'
            + '        <span class="config-factura-badge ' + badgeClass + ' config-factura-estado">' + estadoTexto + '</span>'
            + '    </div>'

            + '    <div class="config-factura-descripcion">'
            +          escaparHtmlConfigFactura(item.descripcion)
            + '    </div>'

            + '    <div class="config-factura-explicacion">'
            +          escaparHtmlConfigFactura(textoEstado)
            + '    </div>'

            + '    <div class="config-factura-switch-row">'
            + '        <div class="config-factura-switch-text">'
            + '            <label class="config-factura-switch-label" for="config_factura_' + item.config_id + '">Activar / Desactivar</label>'
            + '            <span class="config-factura-switch-ayuda">Cambie el estado y luego presione Guardar cambios.</span>'
            + '        </div>'

            + '        <label class="config-factura-switch-control" for="config_factura_' + item.config_id + '">'
            + '            <input '
            + '                type="checkbox" '
            + '                class="config-factura-switch" '
            + '                id="config_factura_' + item.config_id + '" '
            + '                data-config-id="' + item.config_id + '" '
            + '                data-activo-texto="' + escaparAtributoConfigFactura(item.activo_texto) + '" '
            + '                data-inactivo-texto="' + escaparAtributoConfigFactura(item.inactivo_texto) + '" '
            +                  checked
            + '            >'
            + '            <span class="config-factura-slider"></span>'
            + '        </label>'
            + '    </div>'

            + '</div>';
    });

    $('#config_factura_contenido').html(html);
}

function escaparHtmlConfigFactura(texto) {
    return $('<div>').text(texto || '').html();
}

function escaparAtributoConfigFactura(texto) {
    return escaparHtmlConfigFactura(texto).replace(/"/g, '&quot;');
}

function obtenerCambiosConfigFactura() {
    var cambios = [];

    $('.config-factura-switch').each(function () {
        var config_id = parseInt($(this).data('config-id') || 0, 10);
        var activar = $(this).is(':checked') ? 1 : 2;

        if (config_id > 0) {
            cambios.push({
                config_id: config_id,
                activar: activar
            });
        }
    });

    return cambios;
}


/* =========================================================
   APLICAR CONFIGURACIÓN EN PANTALLA SIN RECARGAR
   ---------------------------------------------------------
   IDs de config usados:
   3 = Activar proformas
   4 = Rebajar inventario en proforma
   6 = Calcular ISV en proformas

   Esto evita tener que recargar la página después de guardar.
========================================================= */
function obtenerValorCambioConfigFactura(cambios, config_id, valorDefault) {
    config_id = parseInt(config_id || 0, 10);

    for (var i = 0; i < cambios.length; i++) {
        if (parseInt(cambios[i].config_id || 0, 10) === config_id) {
            return parseInt(cambios[i].activar || 2, 10);
        }
    }

    return valorDefault;
}

function forzarEstadoCheckboxFactura(selector, activo) {
    var $check = $(selector);

    if (!$check.length) {
        return;
    }

    activo = activo === true;

    $check.prop('checked', activo);

    if ($check[0]) {
        $check[0].checked = activo;
    }

    $check.val(activo ? 1 : 0);

    if (activo) {
        $check.attr('checked', 'checked');
    } else {
        $check.removeAttr('checked');
    }
}

function aplicarConfigFacturaEnVistaActual(cambios) {
    cambios = cambios || [];

    var valorProforma = obtenerValorCambioConfigFactura(cambios, 3, null);
    var valorRebajarInventario = obtenerValorCambioConfigFactura(cambios, 4, null);
    var valorISVProforma = obtenerValorCambioConfigFactura(cambios, 6, null);
    var valorSeguridadDescuentoPrecio = obtenerValorCambioConfigFactura(cambios, 8, null);

    var proformaActiva = valorProforma === 1;
    var rebajarInventarioActivo = valorRebajarInventario === 1;
    var isvProformaActivo = valorISVProforma === 1;

    window.IZZY_CONFIG_FACTURA_ACTUAL = window.IZZY_CONFIG_FACTURA_ACTUAL || {};

    if (valorProforma !== null) {
        window.IZZY_CONFIG_FACTURA_ACTUAL.proforma_activa = proformaActiva ? 1 : 0;
    }

    if (valorRebajarInventario !== null) {
        window.IZZY_CONFIG_FACTURA_ACTUAL.proforma_rebajar_inventario = rebajarInventarioActivo ? 1 : 0;
    }

    if (valorISVProforma !== null) {
        window.IZZY_CONFIG_FACTURA_ACTUAL.proforma_aplica_isv = isvProformaActivo ? 1 : 0;
        window.IZZY_PROFORMA_APLICA_ISV = isvProformaActivo ? 1 : 0;
        window.IZZY_PROFORMA_APLICA_ISV_CARGADO = true;
    }

    if (valorProforma !== null || valorRebajarInventario !== null) {
        if (typeof actualizarUIProformaFacturaNormal === 'function') {
            actualizarUIProformaFacturaNormal(proformaActiva, rebajarInventarioActivo);
        } else {
            forzarEstadoCheckboxFactura('#invoice-form #facturas_proforma', proformaActiva);

            $('#invoice-form #label_facturas_proforma')
                .removeClass('badge-light badge-secondary badge-info text-white')
                .addClass(proformaActiva ? 'badge-info text-white' : 'badge-light')
                .html(proformaActiva ? 'Sí' : 'No');

            if (proformaActiva) {
                $('#invoice-form #proforma_rebajar_inventario_container').attr('style', 'display:flex !important;');
                forzarEstadoCheckboxFactura('#invoice-form #proforma_bajar_inventario', rebajarInventarioActivo);
                forzarEstadoCheckboxFactura('#invoice-form #bajar_inventario_proforma', rebajarInventarioActivo);
            } else {
                $('#invoice-form #proforma_rebajar_inventario_container').attr('style', 'display:none !important;');
                forzarEstadoCheckboxFactura('#invoice-form #proforma_bajar_inventario', false);
                forzarEstadoCheckboxFactura('#invoice-form #bajar_inventario_proforma', false);
            }

            $('#invoice-form #label_bajar_inventario_proforma')
                .removeClass('badge-success badge-light text-white')
                .addClass((proformaActiva && rebajarInventarioActivo) ? 'badge-success text-white' : 'badge-light')
                .html((proformaActiva && rebajarInventarioActivo) ? 'Sí' : 'No');
        }
    }

    if (valorISVProforma !== null) {
        if (typeof recalcularTodasLineasISVFactura === 'function') {
            recalcularTodasLineasISVFactura(true);
        }

        if (typeof calculateTotal === 'function') {
            calculateTotal();
        }
    }

    if (valorSeguridadDescuentoPrecio !== null) {
        window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.activar =
            parseInt(valorSeguridadDescuentoPrecio || 2, 10) === 1 ? 1 : 2;
        window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.cargado = true;
    }

    $(document).trigger('configFacturaAplicadaEnVista', [{
        proforma_activa: proformaActiva ? 1 : 0,
        proforma_rebajar_inventario: rebajarInventarioActivo ? 1 : 0,
        proforma_aplica_isv: isvProformaActivo ? 1 : 0,
        solicitar_clave_descuento_precio:
            valorSeguridadDescuentoPrecio === null
                ? (requiereClaveDescuentoPrecioFactura() ? 1 : 0)
                : (parseInt(valorSeguridadDescuentoPrecio || 2, 10) === 1 ? 1 : 0),
        cambios: cambios
    }]);
}

function guardarConfigFactura() {
    var cambios = obtenerCambiosConfigFactura();

    if (cambios.length === 0) {
        showNotify('error', 'Sin datos', 'No hay configuraciones para guardar.');
        return;
    }

    if (!AUTH_ADMIN_SISTEMA_TOKEN || AUTH_ADMIN_SISTEMA_TOKEN === '') {
        showNotify('error', 'Validación requerida', 'Debe validar un administrador antes de guardar.');
        return;
    }

    var cambiosBase = cambios.filter(function (item) {
        var id = parseInt(item.config_id || 0, 10);
        return id >= 1 && id <= 7;
    });

    var cambioSeguridad = cambios.find(function (item) {
        return parseInt(item.config_id || 0, 10) === 8;
    }) || null;

    var $btnGuardar = $('#btn_guardar_config_factura');

    $btnGuardar
        .prop('disabled', true)
        .html('<i class="fas fa-spinner fa-spin"></i> Guardando...');

    function restaurarBotonGuardar() {
        $btnGuardar
            .prop('disabled', false)
            .html('<i class="far fa-save"></i> Guardar cambios');
    }

    function guardarConfiguracionBase() {
        if (cambiosBase.length === 0) {
            return $.Deferred().resolve({
                success: true,
                message: 'Configuración base sin cambios.'
            }).promise();
        }

        return $.ajax({
            type: 'POST',
            url: '<?php echo SERVERURL;?>core/facturas/updateConfigFactura.php',
            dataType: 'json',
            timeout: 15000,
            data: {
                token: AUTH_ADMIN_SISTEMA_TOKEN,
                configs: JSON.stringify(cambiosBase)
            }
        }).then(function (response) {
            if (!response || response.success !== true) {
                return $.Deferred().reject({
                    tipo: 'base',
                    message: response && response.message
                        ? response.message
                        : 'No se pudo guardar la configuración de facturación.'
                }).promise();
            }

            return response;
        });
    }

    function guardarConfiguracionSeguridad() {
        if (!cambioSeguridad) {
            return $.Deferred().resolve({
                success: true,
                activar: requiereClaveDescuentoPrecioFactura() ? 1 : 2
            }).promise();
        }

        return $.ajax({
            type: 'POST',
            url: '<?php echo SERVERURL;?>core/facturas/updateConfigFacturaExtras.php',
            dataType: 'json',
            timeout: 15000,
            data: {
                token: AUTH_ADMIN_SISTEMA_TOKEN,
                config_id: 8,
                activar: parseInt(cambioSeguridad.activar || 2, 10) === 1 ? 1 : 2
            }
        }).then(function (response) {
            if (!response || response.success !== true) {
                return $.Deferred().reject({
                    tipo: 'seguridad',
                    message: response && response.message
                        ? response.message
                        : 'No se pudo guardar la seguridad de descuentos y precios.'
                }).promise();
            }

            return response;
        });
    }

    function verificarConfiguracionSeguridad() {
        if (!cambioSeguridad) {
            return $.Deferred().resolve(true).promise();
        }

        var esperado = parseInt(cambioSeguridad.activar || 2, 10) === 1 ? 1 : 2;

        return $.ajax({
            type: 'GET',
            url: '<?php echo SERVERURL;?>core/facturas/getConfigFacturaExtras.php',
            dataType: 'json',
            cache: false,
            timeout: 10000,
            data: {
                _t: Date.now()
            }
        }).then(function (response) {
            var actual = 2;

            if (response && response.success === true) {
                if (response.seguridad_descuento_precio !== undefined) {
                    actual = parseInt(response.seguridad_descuento_precio || 2, 10);
                } else if (response.config && response.config['8'] !== undefined) {
                    actual = parseInt(response.config['8'] || 2, 10);
                }
            } else {
                return $.Deferred().reject({
                    tipo: 'verificacion',
                    message: 'La configuración se envió, pero no fue posible comprobar su valor en la base de datos.'
                }).promise();
            }

            actual = actual === 1 ? 1 : 2;

            if (actual !== esperado) {
                return $.Deferred().reject({
                    tipo: 'verificacion',
                    message: 'La seguridad no quedó persistida con el valor seleccionado. No se aplicará un estado falso en pantalla.'
                }).promise();
            }

            window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.activar = actual;
            window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.cargado = true;

            return true;
        });
    }

    guardarConfiguracionBase()
        .then(function () {
            return guardarConfiguracionSeguridad();
        })
        .then(function () {
            return verificarConfiguracionSeguridad();
        })
        .then(function () {
            restaurarBotonGuardar();

            // Aplicar solo después de confirmar que BD realmente guardó.
            aplicarConfigFacturaEnVistaActual(cambios);

            showNotify(
                'success',
                'Configuración actualizada',
                'Los cambios fueron guardados y verificados correctamente.'
            );

            // Volver a leer todo desde servidor; no dejar el switch basado
            // únicamente en el estado local del navegador.
            cargarConfigFactura();

            if (typeof consultarConfigISVProformaFactura === 'function') {
                window.IZZY_PROFORMA_APLICA_ISV_CARGADO = false;
                consultarConfigISVProformaFactura(true);
            }

            if (typeof aplicarConfiguracionProformaDesdeServidor === 'function') {
                aplicarConfiguracionProformaDesdeServidor();
            }
        })
        .fail(function (error) {
            restaurarBotonGuardar();

            var mensaje = error && error.message
                ? error.message
                : 'No se pudo guardar la configuración. Revise la conexión e intente nuevamente.';

            showNotify('error', 'Configuración no guardada', mensaje);

            // Ante fallo, recargamos desde BD para que el modal muestre
            // únicamente el estado realmente persistido.
            window.IZZY_SEGURIDAD_DESCUENTO_PRECIO.cargado = false;
            cargarConfigFactura();
            cargarSeguridadDescuentoPrecioFactura(true);
        });
}

$(document)
    .off('click.configFacturaAbrir', '#btn_config_factura')
    .on('click.configFacturaAbrir', '#btn_config_factura', function () {
        abrirConfigFacturaConValidacionAdmin();
    });

$(document)
    .off('click.configFacturaRecargar', '#btn_recargar_config_factura')
    .on('click.configFacturaRecargar', '#btn_recargar_config_factura', function () {
        cargarConfigFactura();
    });

$(document)
    .off('click.configFacturaGuardar', '#btn_guardar_config_factura')
    .on('click.configFacturaGuardar', '#btn_guardar_config_factura', function () {
        guardarConfigFactura();
    });

$(document)
    .off('change.configFacturaSwitch', '.config-factura-switch')
    .on('change.configFacturaSwitch', '.config-factura-switch', function () {
        var $switch = $(this);
        var $item = $switch.closest('.config-factura-item');
        var activo = $switch.is(':checked');
        var texto = activo ? $switch.data('activo-texto') : $switch.data('inactivo-texto');

        $item.find('.config-factura-estado')
            .removeClass('is-active is-inactive')
            .addClass(activo ? 'is-active' : 'is-inactive')
            .text(activo ? 'Activo' : 'Inactivo');

        $item.find('.config-factura-explicacion').text(texto || '');
    });

/* =========================================================
   CENTRO DE CONFIGURACIÓN DE FACTURACIÓN - UI INTELIGENTE
   ---------------------------------------------------------
   Esta capa reorganiza únicamente la presentación del modal.
   Conserva los endpoints, IDs, switches y guardado existentes.
========================================================= */
var IZZY_CONFIG_FACTURA_ESTADO_ORIGINAL = {};
var IZZY_CONFIG_FACTURA_CATEGORIA = 'todas';

var IZZY_CONFIG_FACTURA_CATEGORIAS = {
    todas: {
        titulo: 'Resumen general',
        descripcion: 'Consulte y ajuste todas las opciones disponibles.'
    },
    caja: {
        titulo: 'Caja',
        descripcion: 'Opciones relacionadas con apertura, operación y detalle de caja.'
    },
    proformas: {
        titulo: 'Proformas',
        descripcion: 'Controle emisión, inventario, cobro, ISV y conversión de proformas.'
    },
    seguridad: {
        titulo: 'Seguridad',
        descripcion: 'Proteja descuentos y modificaciones de precio con validación administrativa.'
    }
};

function normalizarCategoriaConfigFactura(categoria) {
    var valor = String(categoria || '').toLowerCase().trim();
    if (valor === 'caja') return 'caja';
    if (valor === 'proformas' || valor === 'proforma') return 'proformas';
    if (valor === 'seguridad') return 'seguridad';
    return 'todas';
}

function textoBusquedaConfigFactura(item) {
    return [
        item.titulo || '',
        item.categoria || '',
        item.descripcion || '',
        item.activo_texto || '',
        item.inactivo_texto || '',
        'ID ' + (item.config_id || '')
    ].join(' ').toLowerCase();
}

/* Sobrescribe solo el render visual. La carga y persistencia permanecen iguales. */
function renderConfigFactura(items) {
    if (!items || items.length === 0) {
        IZZY_CONFIG_FACTURA_ESTADO_ORIGINAL = {};
        $('#config_factura_contenido').html(
            '<div class="config-factura-loading">No hay configuraciones disponibles.</div>'
        );
        actualizarCentroConfigFactura();
        return;
    }

    IZZY_CONFIG_FACTURA_ESTADO_ORIGINAL = {};
    var html = '';

    items.forEach(function (item) {
        var activo = parseInt(item.activar || 2, 10) === 1;
        var checked = activo ? 'checked' : '';
        var estadoTexto = activo ? 'Activo' : 'Inactivo';
        var badgeClass = activo ? 'is-active' : 'is-inactive';
        var textoEstado = activo ? item.activo_texto : item.inactivo_texto;
        var categoriaKey = normalizarCategoriaConfigFactura(item.categoria);

        IZZY_CONFIG_FACTURA_ESTADO_ORIGINAL[parseInt(item.config_id, 10)] = activo ? 1 : 2;

        var icono = 'fa-cog';
        if (categoriaKey === 'caja') icono = 'fa-cash-register';
        else if (categoriaKey === 'proformas') icono = 'fa-file-invoice';
        else if (categoriaKey === 'seguridad') icono = 'fa-shield-alt';

        html += ''
            + '<div class="config-factura-item"'
            + ' data-config-id="' + item.config_id + '"'
            + ' data-config-categoria="' + categoriaKey + '"'
            + ' data-config-search="' + escaparAtributoConfigFactura(textoBusquedaConfigFactura(item)) + '">'

            + '  <div class="config-factura-item-header">'
            + '    <div class="config-factura-item-title">'
            + '      <div class="config-factura-icon"><i class="fas ' + icono + '"></i></div>'
            + '      <div>'
            + '        <h6>' + escaparHtmlConfigFactura(item.titulo) + '</h6>'
            + '        <span class="config-factura-meta">' + escaparHtmlConfigFactura(item.categoria) + '</span>'
            + '      </div>'
            + '    </div>'
            + '    <span class="config-factura-badge ' + badgeClass + ' config-factura-estado">' + estadoTexto + '</span>'
            + '  </div>'

            + '  <div class="config-factura-descripcion">' + escaparHtmlConfigFactura(item.descripcion) + '</div>'
            + '  <div class="config-factura-explicacion">' + escaparHtmlConfigFactura(textoEstado) + '</div>'

            + '  <div class="config-factura-switch-row">'
            + '    <div class="config-factura-switch-text">'
            + '      <label class="config-factura-switch-label" for="config_factura_' + item.config_id + '">Activar / Desactivar</label>'
            + '      <span class="config-factura-switch-ayuda">El cambio se aplica al guardar la configuración.</span>'
            + '    </div>'
            + '    <label class="config-factura-switch-control" for="config_factura_' + item.config_id + '">'
            + '      <input type="checkbox" class="config-factura-switch"'
            + '        id="config_factura_' + item.config_id + '"'
            + '        data-config-id="' + item.config_id + '"'
            + '        data-activo-texto="' + escaparAtributoConfigFactura(item.activo_texto) + '"'
            + '        data-inactivo-texto="' + escaparAtributoConfigFactura(item.inactivo_texto) + '" '
            + checked + '>'
            + '      <span class="config-factura-slider"></span>'
            + '    </label>'
            + '  </div>'
            + '</div>';
    });

    $('#config_factura_contenido').html(html);

    var categoriaGuardada = '';
    try {
        categoriaGuardada = sessionStorage.getItem('izzy_config_factura_categoria') || '';
    } catch (e) {}

    if (categoriaGuardada && IZZY_CONFIG_FACTURA_CATEGORIAS[categoriaGuardada]) {
        IZZY_CONFIG_FACTURA_CATEGORIA = categoriaGuardada;
    } else {
        IZZY_CONFIG_FACTURA_CATEGORIA = 'todas';
    }

    $('#config_factura_buscar').val('');
    $('#btn_limpiar_busqueda_config_factura').hide();

    actualizarContadoresCategoriasConfigFactura();
    activarCategoriaConfigFactura(IZZY_CONFIG_FACTURA_CATEGORIA, false);
    actualizarEstadoCambiosConfigFactura();
    actualizarDependenciasConfigFactura();
}

function obtenerCambiosConfigFactura() {
    var cambios = [];
    $('.config-factura-switch').each(function () {
        var config_id = parseInt($(this).data('config-id') || 0, 10);
        if (config_id > 0) {
            cambios.push({
                config_id: config_id,
                activar: $(this).is(':checked') ? 1 : 2
            });
        }
    });
    return cambios;
}

function actualizarContadoresCategoriasConfigFactura() {
    var total = $('.config-factura-item').length;
    var caja = $('.config-factura-item[data-config-categoria="caja"]').length;
    var proformas = $('.config-factura-item[data-config-categoria="proformas"]').length;
    var seguridad = $('.config-factura-item[data-config-categoria="seguridad"]').length;

    $('[data-config-count="todas"]').text(total);
    $('[data-config-count="caja"]').text(caja);
    $('[data-config-count="proformas"]').text(proformas);
    $('[data-config-count="seguridad"]').text(seguridad);
}

function activarCategoriaConfigFactura(categoria, guardarPreferencia) {
    categoria = IZZY_CONFIG_FACTURA_CATEGORIAS[categoria] ? categoria : 'todas';
    IZZY_CONFIG_FACTURA_CATEGORIA = categoria;

    $('.config-factura-nav-item')
        .removeClass('is-active')
        .filter('[data-config-categoria="' + categoria + '"]')
        .addClass('is-active');

    var meta = IZZY_CONFIG_FACTURA_CATEGORIAS[categoria];
    $('#config_factura_categoria_titulo').text(meta.titulo);
    $('#config_factura_categoria_descripcion').text(meta.descripcion);

    if (guardarPreferencia !== false) {
        try {
            sessionStorage.setItem('izzy_config_factura_categoria', categoria);
        } catch (e) {}
    }

    filtrarCentroConfigFactura();
}

function filtrarCentroConfigFactura() {
    var categoria = IZZY_CONFIG_FACTURA_CATEGORIA || 'todas';
    var termino = String($('#config_factura_buscar').val() || '').toLowerCase().trim();
    var visibles = 0;

    $('.config-factura-item').each(function () {
        var $item = $(this);
        var itemCategoria = String($item.data('config-categoria') || 'todas');
        var texto = String($item.attr('data-config-search') || '').toLowerCase();
        var cumpleCategoria = categoria === 'todas' || itemCategoria === categoria;
        var cumpleBusqueda = !termino || texto.indexOf(termino) !== -1;
        var mostrar = cumpleCategoria && cumpleBusqueda;

        $item.toggle(mostrar);
        if (mostrar) visibles++;
    });

    $('#config_factura_sin_resultados').toggle(visibles === 0 && $('.config-factura-item').length > 0);
    $('#btn_limpiar_busqueda_config_factura').css('display', termino ? 'flex' : 'none');

    actualizarResumenConfigFactura();
    actualizarDependenciasConfigFactura();
}

function actualizarResumenConfigFactura() {
    var $visibles = $('.config-factura-item:visible');
    var total = $visibles.length;
    var activas = $visibles.find('.config-factura-switch:checked').length;

    $('#config_factura_total').text(total);
    $('#config_factura_activas').text(activas);
    $('#config_factura_inactivas').text(Math.max(0, total - activas));
}

function contarCambiosConfigFactura() {
    var cantidad = 0;

    $('.config-factura-switch').each(function () {
        var id = parseInt($(this).data('config-id') || 0, 10);
        var actual = $(this).is(':checked') ? 1 : 2;
        var original = parseInt(IZZY_CONFIG_FACTURA_ESTADO_ORIGINAL[id] || 2, 10);
        var cambio = actual !== original;

        $(this).closest('.config-factura-item').toggleClass('is-changed', cambio);
        if (cambio) cantidad++;
    });

    return cantidad;
}

function actualizarEstadoCambiosConfigFactura() {
    var cantidad = contarCambiosConfigFactura();
    var $estado = $('.config-factura-footer-status');

    if (cantidad > 0) {
        $estado.addClass('has-changes');
        $estado.find('i').attr('class', 'fas fa-exclamation-circle');
        $('#config_factura_cambios_estado').text(
            cantidad === 1 ? '1 cambio pendiente' : cantidad + ' cambios pendientes'
        );
    } else {
        $estado.removeClass('has-changes');
        $estado.find('i').attr('class', 'fas fa-check-circle');
        $('#config_factura_cambios_estado').text('Sin cambios pendientes');
    }

    $('#btn_guardar_config_factura').prop('disabled', cantidad === 0);
    actualizarResumenConfigFactura();
}

function actualizarDependenciasConfigFactura() {
    var $aviso = $('#config_factura_dependencia');
    var mostrarCategoria = IZZY_CONFIG_FACTURA_CATEGORIA === 'todas' || IZZY_CONFIG_FACTURA_CATEGORIA === 'proformas';
    var proformasActivas = $('#config_factura_3').is(':checked');

    if (mostrarCategoria && $('#config_factura_3').length && !proformasActivas) {
        $aviso.find('span').text(
            'Proformas está desactivado. Las opciones de inventario, cobro, ISV y conversión se conservan, pero no tendrán efecto mientras Proformas continúe inactivo.'
        );
        $aviso.show();
    } else {
        $aviso.hide();
    }
}

function deshacerCambiosCategoriaConfigFactura() {
    var categoria = IZZY_CONFIG_FACTURA_CATEGORIA || 'todas';

    $('.config-factura-item').each(function () {
        var $item = $(this);
        var itemCategoria = String($item.data('config-categoria') || '');
        if (categoria !== 'todas' && itemCategoria !== categoria) return;

        var $switch = $item.find('.config-factura-switch');
        var id = parseInt($switch.data('config-id') || 0, 10);
        var original = parseInt(IZZY_CONFIG_FACTURA_ESTADO_ORIGINAL[id] || 2, 10) === 1;

        if ($switch.is(':checked') !== original) {
            $switch.prop('checked', original).trigger('change');
        }
    });

    actualizarEstadoCambiosConfigFactura();
    actualizarDependenciasConfigFactura();
}

function actualizarCentroConfigFactura() {
    actualizarContadoresCategoriasConfigFactura();
    filtrarCentroConfigFactura();
    actualizarEstadoCambiosConfigFactura();
    actualizarDependenciasConfigFactura();
}

/* Eventos del nuevo Centro de configuración. */
$(document)
    .off('click.configFacturaCentroCategoria', '#modalConfigFactura .config-factura-nav-item')
    .on('click.configFacturaCentroCategoria', '#modalConfigFactura .config-factura-nav-item', function () {
        activarCategoriaConfigFactura(String($(this).data('config-categoria') || 'todas'), true);
    });

$(document)
    .off('input.configFacturaCentroBuscar', '#config_factura_buscar')
    .on('input.configFacturaCentroBuscar', '#config_factura_buscar', function () {
        filtrarCentroConfigFactura();
    });

$(document)
    .off('click.configFacturaCentroLimpiar', '#btn_limpiar_busqueda_config_factura')
    .on('click.configFacturaCentroLimpiar', '#btn_limpiar_busqueda_config_factura', function () {
        $('#config_factura_buscar').val('').focus();
        filtrarCentroConfigFactura();
    });

$(document)
    .off('click.configFacturaCentroDeshacer', '#btn_deshacer_categoria_config_factura')
    .on('click.configFacturaCentroDeshacer', '#btn_deshacer_categoria_config_factura', function () {
        deshacerCambiosCategoriaConfigFactura();
    });

/* Reemplaza el listener visual anterior sin cambiar la lógica del switch. */
$(document)
    .off('change.configFacturaSwitch', '.config-factura-switch')
    .on('change.configFacturaSwitch', '.config-factura-switch', function () {
        var $switch = $(this);
        var $item = $switch.closest('.config-factura-item');
        var activo = $switch.is(':checked');
        var texto = activo ? $switch.data('activo-texto') : $switch.data('inactivo-texto');

        $item.find('.config-factura-estado')
            .removeClass('is-active is-inactive')
            .addClass(activo ? 'is-active' : 'is-inactive')
            .text(activo ? 'Activo' : 'Inactivo');

        $item.find('.config-factura-explicacion').text(texto || '');

        actualizarEstadoCambiosConfigFactura();
        actualizarDependenciasConfigFactura();
    });

$('#modalConfigFactura')
    .off('shown.bs.modal.configFacturaCentro')
    .on('shown.bs.modal.configFacturaCentro', function () {
        $('#config_factura_buscar').trigger('focus');
        actualizarCentroConfigFactura();
    });




/* =========================================================
   IZZY | FACTURACIÓN - LISTADOS DIV PREMIUM
   ---------------------------------------------------------
   Override seguro de los DataTables usados por los modales
   de Facturación. La lógica de negocio y endpoints permanecen.
   La vista principal #invoice-form NO se modifica.
   ========================================================= */
(function iniciarFacturasModalDivPremium() {
    'use strict';

    if (!window.jQuery) {
        ambito.timeout(iniciarFacturasModalDivPremium, 50);
        return;
    }

    if (__IZZY_FACTURAS_MODAL_DIV_PREMIUM__) {
        return;
    }
    __IZZY_FACTURAS_MODAL_DIV_PREMIUM__ = true;

    var $ = ambito.$;

    var FM = window.IZZYFacturasModalUI = {
        lists: {},
        logoDataUrl: null
    };

    function fmEscape(value) {
        return $('<div>').text(value === null || value === undefined ? '' : String(value)).html();
    }

    function fmNormalize(value) {
        var text = String(value === null || value === undefined ? '' : value).toLowerCase();
        try {
            text = text.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        } catch (e) {}
        return text;
    }

    function fmMoney(value) {
        var n = parseFloat(String(value === null || value === undefined ? 0 : value)
            .replace(/L\./gi, '')
            .replace(/L/gi, '')
            .replace(/,/g, '')
            .replace(/<[^>]*>/g, '')
            .trim());
        if (isNaN(n)) n = 0;
        return 'L. ' + n.toLocaleString('es-HN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function fmNumber(value) {
        var n = parseFloat(String(value === null || value === undefined ? 0 : value)
            .replace(/L\./gi, '')
            .replace(/L/gi, '')
            .replace(/,/g, '')
            .replace(/<[^>]*>/g, '')
            .trim());
        return isNaN(n) ? 0 : n;
    }

    function fmRowsResponse(response) {
        if (typeof response === 'string') {
            try {
                response = JSON.parse(response);
            } catch (e) {
                console.error('Respuesta inválida de listado de facturación:', response);
                return [];
            }
        }

        if (Array.isArray(response)) return response;
        if (response && Array.isArray(response.data)) return response.data;
        if (response && Array.isArray(response.aaData)) return response.aaData;
        if (response && Array.isArray(response.rows)) return response.rows;
        return [];
    }

    function fmFetch(url, data) {
        return $.ajax({
            type: 'POST',
            url: url,
            data: data || {},
            dataType: 'json',
            cache: false,
            timeout: 30000
        });
    }

    function fmRegister(key, config) {
        var savedView = 'detalle';
        try {
            savedView = localStorage.getItem('izzy.facturas.modal.' + key + '.vista') || 'detalle';
        } catch (e) {}

        FM.lists[key] = $.extend(true, {
            key: key,
            rows: [],
            filtered: [],
            page: 1,
            perPage: 10,
            perPageDetail: 10,
            perPageMini: 10,
            view: savedView === 'miniatura' ? 'miniatura' : 'detalle',
            search: '',
            selector: '',
            searchSelector: '#' + key + 'Search',
            sizeSelector: '#' + key + 'PageSize',
            infoSelector: '#' + key + 'Info',
            paginationSelector: '#' + key + 'Paginacion',
            searchFields: null,
            detailHeader: [],
            renderDetail: null,
            renderMini: null,
            exportConfig: null,
            screenTotals: null
        }, config || {});

        fmSyncSizeOptions(FM.lists[key]);
        fmSyncViewButtons(FM.lists[key]);
        return FM.lists[key];
    }

    function fmState(key) {
        return FM.lists[key] || null;
    }

    function fmSyncSizeOptions(state) {
        if (!state) return;
        var $select = $(state.sizeSelector);
        if (!$select.length) return;

        var options = state.view === 'miniatura'
            ? [10, 15, 20, 30]
            : [10, 25, 50, 100];

        var selected = state.view === 'miniatura'
            ? state.perPageMini
            : state.perPageDetail;

        if (options.indexOf(selected) === -1) selected = options[0];

        $select.empty();
        options.forEach(function (n) {
            $select.append($('<option>').val(n).text(n));
        });

        state.perPage = selected;
        $select.val(String(selected));
    }

    function fmSyncViewButtons(state) {
        if (!state) return;
        $('.fm-view-btn[data-list="' + state.key + '"]')
            .removeClass('active')
            .attr('aria-pressed', 'false');

        $('.fm-view-btn[data-list="' + state.key + '"][data-view="' + state.view + '"]')
            .addClass('active')
            .attr('aria-pressed', 'true');
    }

    function fmSearchText(row, state) {
        if (!state.searchFields || !state.searchFields.length) {
            try { return fmNormalize(JSON.stringify(row)); } catch (e) { return fmNormalize(row); }
        }

        return fmNormalize(state.searchFields.map(function (field) {
            return row && row[field] !== undefined ? row[field] : '';
        }).join(' '));
    }

    function fmApplyFilter(key) {
        var state = fmState(key);
        if (!state) return;

        var search = fmNormalize($(state.searchSelector).val() || state.search || '').trim();
        state.search = search;

        state.filtered = !search
            ? state.rows.slice()
            : state.rows.filter(function (row) {
                return fmSearchText(row, state).indexOf(search) !== -1;
            });

        var totalPages = Math.max(1, Math.ceil(state.filtered.length / state.perPage));
        if (state.page > totalPages) state.page = totalPages;
        if (state.page < 1) state.page = 1;

        fmRender(key);
    }

    function fmSetRows(key, rows) {
        var state = fmState(key);
        if (!state) return;
        state.rows = Array.isArray(rows) ? rows : [];
        state.page = 1;
        fmApplyFilter(key);
    }

    function fmHeader(state) {
        if (!state.detailHeader || !state.detailHeader.length) return '';
        var cells = state.detailHeader.map(function (item) {
            return '<div class="fm-cell ' + (item.className || '') + '">' + fmEscape(item.label || '') + '</div>';
        }).join('');
        return '<div class="fm-row fm-row-header" aria-hidden="true">' + cells + '</div>';
    }

    function fmRenderScreenTotals(state) {
        if (!state || !Array.isArray(state.screenTotals) || !state.screenTotals.length) {
            if (state && state.key) {
                $('#'+state.key+'TotalesGenerales').remove();
            }
            return;
        }

        var rows = Array.isArray(state.filtered) ? state.filtered : [];
        var totalId = state.key + 'TotalesGenerales';
        var $total = $('#' + totalId);

        if (!$total.length) {
            $total = $('<div>', {
                id: totalId,
                class: 'fm-screen-totals'
            });
            $(state.selector).after($total);
        }

        if (!rows.length) {
            $total.empty().hide();
            return;
        }

        var totals = {};
        state.screenTotals.forEach(function (item) {
            totals[item.field] = rows.reduce(function (sum, row) {
                return sum + fmNumber(row && row[item.field]);
            }, 0);
        });

        if (state.view === 'miniatura') {
            var miniHtml =
                '<div class="d-flex flex-wrap justify-content-end align-items-stretch" style="gap:10px;margin-top:12px;">' +
                    '<div style="display:flex;align-items:center;padding:10px 14px;border:1px solid #cfe2f3;border-radius:8px;background:#eaf4fc;color:#172b4d;font-weight:800;">TOTAL GENERAL</div>';

            state.screenTotals.forEach(function (item) {
                miniHtml +=
                    '<div style="min-width:150px;padding:9px 12px;border:1px solid #dfe6ee;border-radius:8px;background:#f7f9fc;text-align:right;">' +
                        '<span style="display:block;font-size:.68rem;font-weight:700;color:#6b778c;text-transform:uppercase;">' + fmEscape(item.label) + '</span>' +
                        '<strong style="display:block;margin-top:3px;color:#172b4d;white-space:nowrap;">' + fmMoney(totals[item.field]) + '</strong>' +
                    '</div>';
            });

            miniHtml += '</div>';
            $total.html(miniHtml).show();
            return;
        }

        var header = Array.isArray(state.detailHeader) ? state.detailHeader : [];
        var labelIndex = typeof state.screenTotalsLabelIndex === 'number'
            ? state.screenTotalsLabelIndex
            : Math.max(0, header.length - state.screenTotals.length - 1);

        var byIndex = {};
        state.screenTotals.forEach(function (item) {
            byIndex[item.index] = item;
        });

        var cells = header.map(function (h, index) {
            var content = '';

            if (index === labelIndex) {
                content = '<strong style="color:#172b4d;">TOTAL GENERAL</strong>';
            }

            if (byIndex[index]) {
                content =
                    '<strong style="display:block;text-align:right;color:#172b4d;white-space:nowrap;">' +
                        fmMoney(totals[byIndex[index].field]) +
                    '</strong>';
            }

            return '<div class="fm-cell ' + (h.className || '') + '">' + content + '</div>';
        }).join('');

        $total.html(
            '<div class="fm-row" style="margin-top:10px;border-top:3px solid #2f9ddd;background:#eaf4fc;box-shadow:none;">' +
                cells +
            '</div>'
        ).show();
    }

    function fmRender(key) {
        var state = fmState(key);
        if (!state) return;

        var $container = $(state.selector);
        if (!$container.length) return;

        var total = state.filtered.length;
        var totalPages = Math.max(1, Math.ceil(total / state.perPage));
        state.page = Math.max(1, Math.min(state.page, totalPages));

        var start = (state.page - 1) * state.perPage;
        var end = Math.min(start + state.perPage, total);
        var visible = state.filtered.slice(start, end);

        $container
            .toggleClass('fm-view-miniatura', state.view === 'miniatura')
            .toggleClass('fm-view-detalle', state.view !== 'miniatura');

        if (!visible.length) {
            $container.html(
                '<div class="fm-empty">' +
                    '<i class="fas fa-inbox"></i>' +
                    '<strong>Sin registros</strong>' +
                    '<span>No hay información que coincida con los criterios actuales.</span>' +
                '</div>'
            );
        } else {
            var html = '';
            if (state.view === 'detalle') html += fmHeader(state);

            visible.forEach(function (row, localIndex) {
                var globalIndex = start + localIndex;
                html += state.view === 'miniatura'
                    ? state.renderMini(row, globalIndex, state)
                    : state.renderDetail(row, globalIndex, state);
            });

            $container.html(html);
        }

        fmRenderScreenTotals(state);

        $(state.infoSelector).text(
            total === 0
                ? '0 registros'
                : 'Mostrando ' + (start + 1) + ' a ' + end + ' de ' + total + ' registros'
        );

        fmRenderPagination(state, totalPages);
        fmSyncViewButtons(state);

        if (typeof getPermisosTipoUsuarioAccesosTable === 'function' &&
            typeof getPrivilegioTipoUsuario === 'function') {
            try {
                getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());
            } catch (e) {
                console.warn('No se pudieron aplicar permisos al listado DIV:', e);
            }
        }

        if (typeof cerrarDropdownAcciones === 'function') {
            try { cerrarDropdownAcciones(); } catch (e) {}
        }

        $('[title]').tooltip({
            container: 'body',
            placement: 'top'
        });
    }

    function fmRenderPagination(state, totalPages) {
        var $p = $(state.paginationSelector);
        if (!$p.length) return;

        var current = state.page;
        var buttons = [];

        function btn(label, page, disabled, active, title) {
            buttons.push(
                '<button type="button" class="' + (active ? 'active' : '') + '" ' +
                    'data-list="' + fmEscape(state.key) + '" data-page="' + page + '" ' +
                    (disabled ? 'disabled ' : '') +
                    (title ? 'title="' + fmEscape(title) + '"' : '') +
                '>' + label + '</button>'
            );
        }

        btn('<i class="fas fa-angle-double-left"></i><span class="d-none d-md-inline ml-1">Inicio</span>', 1, current <= 1, false, 'Inicio');
        btn('<i class="fas fa-angle-left"></i><span class="d-none d-md-inline ml-1">Anterior</span>', current - 1, current <= 1, false, 'Anterior');

        var from = Math.max(1, current - 2);
        var to = Math.min(totalPages, from + 4);
        from = Math.max(1, to - 4);

        for (var p = from; p <= to; p++) {
            btn(String(p), p, false, p === current, 'Página ' + p);
        }

        btn('<span class="d-none d-md-inline mr-1">Siguiente</span><i class="fas fa-angle-right"></i>', current + 1, current >= totalPages, false, 'Siguiente');
        btn('<span class="d-none d-md-inline mr-1">Final</span><i class="fas fa-angle-double-right"></i>', totalPages, current >= totalPages, false, 'Final');

        $p.html(buttons.join(''));
    }

    function fmRowIndexAttr(index) {
        return ' data-fm-index="' + index + '"';
    }

    function fmGetRecord(element, key) {
        var state = fmState(key);
        if (!state) return null;
        var idx = parseInt($(element).closest('[data-fm-index]').attr('data-fm-index'), 10);
        if (isNaN(idx) || idx < 0 || idx >= state.filtered.length) return null;
        return state.filtered[idx];
    }

    function fmCell(label, value, className) {
        return '<div class="fm-cell ' + (className || '') + '">' +
            '<span class="fm-cell-label">' + fmEscape(label) + '</span>' +
            '<div class="fm-cell-value">' + (value === null || value === undefined ? '—' : value) + '</div>' +
        '</div>';
    }

    function fmMiniField(label, value) {
        return '<div class="fm-mini-field">' +
            '<span>' + fmEscape(label) + '</span>' +
            '<strong>' + (value === null || value === undefined || value === '' ? '—' : value) + '</strong>' +
        '</div>';
    }

    function fmActionsMenu(items) {
        return '<div class="acciones-caja-wrap">' +
            '<div class="dropdown acciones-dropdown">' +
                '<button type="button" class="btn btn-sm btn-acciones js-acciones-toggle" aria-haspopup="true" aria-expanded="false">' +
                    '<i class="fas fa-cog"></i><span>Acciones</span>' +
                '</button>' +
                '<div class="dropdown-menu dropdown-menu-right acciones-menu">' + items.join('') + '</div>' +
            '</div>' +
        '</div>';
    }

    function fmActionItem(css, iconClass, iconStyle, label, disabled) {
        return '<button type="button" class="dropdown-item accion-item ' + css + '" ' + (disabled ? 'disabled aria-disabled="true"' : '') + '>' +
            '<span class="accion-icon ' + (iconStyle || 'accion-icon-primary') + '"><i class="' + iconClass + '"></i></span>' +
            '<span class="accion-label">' + fmEscape(label) + '</span>' +
        '</button>';
    }

    function fmMiniCard(index, title, subtitle, fields, actionsHtml, extraClass, topExtra) {
        return '<article class="fm-mini-card ' + (extraClass || '') + '"' + fmRowIndexAttr(index) + '>' +
            '<div class="fm-mini-header">' +
                '<div class="fm-mini-title">' +
                    (topExtra || '') +
                    '<strong>' + (title || '—') + '</strong>' +
                    (subtitle ? '<small>' + subtitle + '</small>' : '') +
                '</div>' +
                (actionsHtml ? '<div class="fm-mini-actions">' + actionsHtml + '</div>' : '') +
            '</div>' +
            '<div class="fm-mini-body">' + fields.join('') + '</div>' +
        '</article>';
    }

    function fmBadge(text, type) {
        return '<span class="fm-status-badge fm-status-' + (type || 'neutral') + '">' + fmEscape(text) + '</span>';
    }

    function fmActionButtonsDirect(buttons) {
        return '<div class="d-flex flex-wrap align-items-center" style="gap:6px;">' + buttons.join('') + '</div>';
    }

    /* =====================================================
       Configuración visual por listado
       ===================================================== */

    fmRegister('clientesFactura', {
        selector: '#clientesFacturaListado',
        searchFields: ['cliente', 'rtn', 'correo', 'telefono'],
        detailHeader: [
            {label:'Acciones',className:'fm-cell-actions-wide'},
            {label:'Cliente',className:'fm-cell-large'},
            {label:'RTN',className:'fm-cell-medium'},
            {label:'Correo',className:'fm-cell-large'},
            {label:'Teléfono',className:'fm-cell-medium'}
        ],
        renderDetail: function (r, i) {
            var actions = fmActionButtonsDirect([
                '<button type="button" class="btn btn-primary btn-sm table_view ocultar" title="Seleccionar cliente"><i class="fas fa-copy mr-1"></i>Seleccionar</button>',
                '<button type="button" class="btn btn-warning btn-sm table_edit ocultar" title="Editar cliente"><i class="fas fa-edit"></i></button>'
            ]);
            return '<article class="fm-row"' + fmRowIndexAttr(i) + '>' +
                fmCell('Acciones', actions, 'fm-cell-actions-wide') +
                fmCell('Cliente', '<strong>' + fmEscape(r.cliente || '') + '</strong>', 'fm-cell-large') +
                fmCell('RTN', fmEscape(r.rtn || '—'), 'fm-cell-medium') +
                fmCell('Correo', fmEscape(r.correo || '—'), 'fm-cell-large') +
                fmCell('Teléfono', fmEscape(r.telefono || '—'), 'fm-cell-medium') +
            '</article>';
        },
        renderMini: function (r, i) {
            var actions = fmActionButtonsDirect([
                '<button type="button" class="btn btn-primary btn-sm table_view ocultar" title="Seleccionar"><i class="fas fa-copy"></i></button>',
                '<button type="button" class="btn btn-warning btn-sm table_edit ocultar" title="Editar"><i class="fas fa-edit"></i></button>'
            ]);
            return fmMiniCard(i, fmEscape(r.cliente || 'Sin cliente'), 'RTN: ' + fmEscape(r.rtn || '—'), [
                fmMiniField('Correo', fmEscape(r.correo || '—')),
                fmMiniField('Teléfono', fmEscape(r.telefono || '—'))
            ], actions);
        }
    });

    fmRegister('colaboradoresFactura', {
        selector: '#colaboradoresFacturaListado',
        searchFields: ['colaborador', 'identidad', 'telefono'],
        detailHeader: [
            {label:'Seleccione',className:'fm-cell-actions'},
            {label:'Colaborador',className:'fm-cell-large'},
            {label:'Identidad',className:'fm-cell-medium'},
            {label:'Teléfono',className:'fm-cell-medium'}
        ],
        renderDetail: function (r, i) {
            return '<article class="fm-row"' + fmRowIndexAttr(i) + '>' +
                fmCell('Seleccione', '<button type="button" class="btn btn-primary btn-sm table_view ocultar"><i class="fas fa-copy mr-1"></i>Seleccionar</button>', 'fm-cell-actions') +
                fmCell('Colaborador', '<strong>' + fmEscape(r.colaborador || '') + '</strong>', 'fm-cell-large') +
                fmCell('Identidad', fmEscape(r.identidad || '—'), 'fm-cell-medium') +
                fmCell('Teléfono', fmEscape(r.telefono || '—'), 'fm-cell-medium') +
            '</article>';
        },
        renderMini: function (r, i) {
            return fmMiniCard(i, fmEscape(r.colaborador || 'Sin colaborador'), fmEscape(r.identidad || 'Sin identidad'), [
                fmMiniField('Teléfono', fmEscape(r.telefono || '—'))
            ], '<button type="button" class="btn btn-primary btn-sm table_view ocultar"><i class="fas fa-copy mr-1"></i>Seleccionar</button>');
        }
    });

    fmRegister('productosFactura', {
        selector: '#productosFacturaListado',
        searchFields: ['barCode', 'nombre', 'cantidad', 'medida', 'tipo_producto_nombre', 'precio_venta', 'almacen_facturas'],
        detailHeader: [
            {label:'Agregar',className:'fm-cell-actions'},
            {label:'Producto',className:'fm-cell-large'},
            {label:'Código',className:'fm-cell-medium'},
            {label:'Existencia',className:'fm-cell-small'},
            {label:'Medida',className:'fm-cell-small'},
            {label:'Categoría',className:'fm-cell-medium'},
            {label:'Venta',className:'fm-cell-money'},
            {label:'Bodega',className:'fm-cell-medium'}
        ],
        renderDetail: function (r, i) {
            var defaultImage = '<?php echo SERVERURL; ?>vistas/plantilla/img/products/image_preview.png';
            var image = r.image ? '<?php echo SERVERURL; ?>vistas/plantilla/img/products/' + r.image : defaultImage;
            var bodega = String(r.tipo_producto_id || '') === '2' ? 'Sin bodega' : (r.almacen_facturas || 'Sin bodega');
            var product = '<div class="fm-product-card-main">' +
                '<div class="fm-product-image-wrap">' +
                    '<img class="fm-product-image" src="' + fmEscape(image) + '" alt="' + fmEscape(r.nombre || 'Producto') + '">' +
                    '<button type="button" class="btn btn-light btn-sm fm-product-zoom iv-trigger" data-iv-src="' + fmEscape(image) + '" data-iv-fallback="' + fmEscape(defaultImage) + '" data-iv-title="' + fmEscape(r.nombre || 'Producto') + '" title="Ver imagen"><i class="fas fa-search-plus"></i></button>' +
                '</div>' +
                '<div class="fm-product-copy"><strong>' + fmEscape(r.nombre || '') + '</strong><small>' + fmEscape(r.tipo_producto_nombre || '') + '</small></div>' +
            '</div>';
            return '<article class="fm-row"' + fmRowIndexAttr(i) + '>' +
                fmCell('Agregar', '<button type="button" class="btn btn-primary btn-sm table_view fm-product-select ocultar"><i class="fas fa-cart-plus mr-1"></i>Agregar</button>', 'fm-cell-actions') +
                fmCell('Producto', product, 'fm-cell-large') +
                fmCell('Código', fmEscape(r.barCode || '—'), 'fm-cell-medium') +
                fmCell('Existencia', fmEscape(r.cantidad == null ? '0' : r.cantidad), 'fm-cell-small') +
                fmCell('Medida', fmEscape(r.medida || '—'), 'fm-cell-small') +
                fmCell('Categoría', fmEscape(r.tipo_producto_nombre || '—'), 'fm-cell-medium') +
                fmCell('Venta', '<span class="' + (fmNumber(r.precio_venta) < 0 ? 'fm-money-negative' : 'fm-money-positive') + '">' + fmMoney(r.precio_venta) + '</span>', 'fm-cell-money') +
                fmCell('Bodega', fmEscape(bodega), 'fm-cell-medium') +
            '</article>';
        },
        renderMini: function (r, i) {
            var defaultImage = '<?php echo SERVERURL; ?>vistas/plantilla/img/products/image_preview.png';
            var image = r.image ? '<?php echo SERVERURL; ?>vistas/plantilla/img/products/' + r.image : defaultImage;
            var bodega = String(r.tipo_producto_id || '') === '2' ? 'Sin bodega' : (r.almacen_facturas || 'Sin bodega');
            var top = '<div class="fm-product-card-main">' +
                '<div class="fm-product-image-wrap">' +
                    '<img class="fm-product-image" src="' + fmEscape(image) + '" alt="' + fmEscape(r.nombre || 'Producto') + '">' +
                    '<button type="button" class="btn btn-light btn-sm fm-product-zoom iv-trigger" data-iv-src="' + fmEscape(image) + '" data-iv-fallback="' + fmEscape(defaultImage) + '" data-iv-title="' + fmEscape(r.nombre || 'Producto') + '" title="Ver imagen"><i class="fas fa-search-plus"></i></button>' +
                '</div></div>';
            return fmMiniCard(i, fmEscape(r.nombre || 'Sin producto'), 'Código: ' + fmEscape(r.barCode || '—'), [
                fmMiniField('Existencia', fmEscape(r.cantidad == null ? '0' : r.cantidad)),
                fmMiniField('Medida', fmEscape(r.medida || '—')),
                fmMiniField('Venta', fmMoney(r.precio_venta)),
                fmMiniField('Bodega', fmEscape(bodega))
            ], '<button type="button" class="btn btn-primary btn-sm table_view fm-product-select ocultar"><i class="fas fa-cart-plus mr-1"></i>Agregar</button>', '', top);
        }
    });

    fmRegister('cotizaciones', {
        selector: '#cotizacionesListado',
        searchFields: ['fecha','tipo_documento','cliente','numero','subtotal','isv','descuento','total'],
        detailHeader: [
            {label:'Acciones',className:'fm-cell-actions-wide'},
            {label:'Fecha',className:'fm-cell-small'},
            {label:'Tipo',className:'fm-cell-small'},
            {label:'Cliente',className:'fm-cell-large'},
            {label:'Cotización',className:'fm-cell-medium'},
            {label:'Subtotal',className:'fm-cell-money'},
            {label:'ISV',className:'fm-cell-money'},
            {label:'Descuento',className:'fm-cell-money'},
            {label:'Total',className:'fm-cell-money'}
        ],
        renderDetail: function (r, i) {
            var actions = fmActionButtonsDirect([
                '<button type="button" class="btn btn-primary btn-sm table_view load_quote ocultar" title="Cargar en factura"><i class="fas fa-play mr-1"></i>Continuar</button>',
                '<button type="button" class="btn btn-success btn-sm table_reportes print_cotizaciones ocultar" title="Imprimir"><i class="fas fa-file-download"></i></button>'
            ]);
            return '<article class="fm-row"' + fmRowIndexAttr(i) + '>' +
                fmCell('Acciones', actions, 'fm-cell-actions-wide') +
                fmCell('Fecha', fmEscape(r.fecha || '—'), 'fm-cell-small') +
                fmCell('Tipo', fmEscape(r.tipo_documento || '—'), 'fm-cell-small') +
                fmCell('Cliente', '<strong>' + fmEscape(r.cliente || '—') + '</strong>', 'fm-cell-large') +
                fmCell('Cotización', fmEscape(r.numero || '—'), 'fm-cell-medium') +
                fmCell('Subtotal', fmMoney(r.subtotal), 'fm-cell-money') +
                fmCell('ISV', fmMoney(r.isv), 'fm-cell-money') +
                fmCell('Descuento', fmMoney(r.descuento), 'fm-cell-money') +
                fmCell('Total', '<strong>' + fmMoney(r.total) + '</strong>', 'fm-cell-money') +
            '</article>';
        },
        renderMini: function (r, i) {
            return fmMiniCard(i, fmEscape(r.cliente || 'Sin cliente'), 'Cotización: ' + fmEscape(r.numero || '—'), [
                fmMiniField('Fecha', fmEscape(r.fecha || '—')),
                fmMiniField('Tipo', fmEscape(r.tipo_documento || '—')),
                fmMiniField('Subtotal', fmMoney(r.subtotal)),
                fmMiniField('ISV', fmMoney(r.isv)),
                fmMiniField('Descuento', fmMoney(r.descuento)),
                fmMiniField('Total', fmMoney(r.total))
            ], fmActionButtonsDirect([
                '<button type="button" class="btn btn-primary btn-sm table_view load_quote ocultar"><i class="fas fa-play"></i></button>',
                '<button type="button" class="btn btn-success btn-sm table_reportes print_cotizaciones ocultar"><i class="fas fa-file-download"></i></button>'
            ]));
        },
        screenTotalsLabelIndex: 4,
        screenTotals: [
            {field:'subtotal',label:'Subtotal',index:5},
            {field:'isv',label:'ISV',index:6},
            {field:'descuento',label:'Descuento',index:7},
            {field:'total',label:'Total',index:8}
        ],
        exportConfig:{
            title:'REPORTE DE COTIZACIONES',
            subtitle:'Cotizaciones disponibles, impuestos, descuentos y total',
            file:'Reporte_Cotizaciones_Facturacion',
            headers:['Fecha','Tipo','Cliente','Cotización','Subtotal','ISV','Descuento','Total'],
            row:function(r){return [r.fecha||'',r.tipo_documento||'',r.cliente||'',r.numero||'',fmNumber(r.subtotal),fmNumber(r.isv),fmNumber(r.descuento),fmNumber(r.total)];},
            numeric:[4,5,6,7],
            columnTotals:[4,5,6,7],
            summary:function(rows){
                return [
                    {label:'COTIZACIONES',value:rows.length},
                    {label:'ISV',value:rows.reduce(function(a,r){return a+fmNumber(r.isv);},0),money:true},
                    {label:'TOTAL',value:rows.reduce(function(a,r){return a+fmNumber(r.total);},0),money:true}
                ];
            },
            filters:function(){
                return 'Tipo: '+($('#formulario_busqueda_cotizaciones #tipo_cotizacion_reporte option:selected').text()||'Todos')+
                    ' | Fechas: '+($('#formulario_busqueda_cotizaciones #fechai').val()||'')+' a '+($('#formulario_busqueda_cotizaciones #fechaf').val()||'');
            }
        }
    });

    fmRegister('cxcFactura', {
        selector: '#cxcFacturaListado',
        searchFields: ['fecha','cliente','estado','numero','credito','abono','saldo'],
        detailHeader: [
            {label:'Acciones',className:'fm-cell-actions'},
            {label:'Fecha',className:'fm-cell-small'},
            {label:'Cliente',className:'fm-cell-large'},
            {label:'Tipo',className:'fm-cell-small'},
            {label:'Factura',className:'fm-cell-medium'},
            {label:'Crédito',className:'fm-cell-money'},
            {label:'Abono',className:'fm-cell-money'},
            {label:'Saldo',className:'fm-cell-money'}
        ],
        renderDetail: function (r, i) {
            var items = [
                fmActionItem('accion-abonar table_abono','fas fa-cash-register','accion-icon-success','Registrar abono'),
                fmActionItem('accion-abonos table_reportes abono_factura','fas fa-money-bill-wave','accion-icon-warning','Ver abonos'),
                fmActionItem('accion-factura table_reportes print_factura','fas fa-file-download','accion-icon-danger','Ver factura')
            ];
            var typeText = parseInt(r.estado || 0,10) === 1 ? 'Crédito' : 'Contado';
            var typeBadge = parseInt(r.estado || 0,10) === 1 ? fmBadge(typeText,'warning') : fmBadge(typeText,'success');
            return '<article class="fm-row"' + fmRowIndexAttr(i) + '>' +
                fmCell('Acciones', fmActionsMenu(items), 'fm-cell-actions') +
                fmCell('Fecha', fmEscape(r.fecha || '—'), 'fm-cell-small') +
                fmCell('Cliente', '<strong>' + fmEscape(r.cliente || '—') + '</strong>', 'fm-cell-large') +
                fmCell('Tipo', typeBadge, 'fm-cell-small') +
                fmCell('Factura', fmEscape(r.numero || '—'), 'fm-cell-medium') +
                fmCell('Crédito', fmMoney(r.credito), 'fm-cell-money') +
                fmCell('Abono', fmMoney(r.abono), 'fm-cell-money') +
                fmCell('Saldo', '<strong>' + fmMoney(r.saldo) + '</strong>', 'fm-cell-money') +
            '</article>';
        },
        renderMini: function (r, i) {
            var items = [
                fmActionItem('accion-abonar table_abono','fas fa-cash-register','accion-icon-success','Registrar abono'),
                fmActionItem('accion-abonos table_reportes abono_factura','fas fa-money-bill-wave','accion-icon-warning','Ver abonos'),
                fmActionItem('accion-factura table_reportes print_factura','fas fa-file-download','accion-icon-danger','Ver factura')
            ];
            return fmMiniCard(i, fmEscape(r.cliente || 'Sin cliente'), 'Factura: ' + fmEscape(r.numero || '—'), [
                fmMiniField('Fecha', fmEscape(r.fecha || '—')),
                fmMiniField('Crédito', fmMoney(r.credito)),
                fmMiniField('Abono', fmMoney(r.abono)),
                fmMiniField('Saldo', fmMoney(r.saldo))
            ], fmActionsMenu(items));
        },
        exportConfig: {
            title: 'REPORTE CUENTAS POR COBRAR CLIENTES',
            subtitle: 'Control de crédito, abonos y saldos pendientes',
            file: 'Reporte_Cuentas_Por_Cobrar_Clientes',
            headers: ['Fecha','Cliente','Tipo','Factura','Crédito','Abono','Saldo'],
            row: function(r){return [r.fecha||'',r.cliente||'',parseInt(r.estado||0,10)===1?'Crédito':'Contado',r.numero||'',fmNumber(r.credito),fmNumber(r.abono),fmNumber(r.saldo)];},
            numeric: [4,5,6],
            summary: function(rows){
                return [
                    {label:'REGISTROS',value:rows.length},
                    {label:'CRÉDITO TOTAL',value:rows.reduce(function(a,r){return a+fmNumber(r.credito);},0),money:true},
                    {label:'SALDO PENDIENTE',value:rows.reduce(function(a,r){return a+fmNumber(r.saldo);},0),money:true}
                ];
            },
            filters: function(){
                return 'Estado: '+($('#cobrar_clientes_estado option:selected').text()||'Todos')+
                    ' | Cliente: '+($('#cobrar_clientes option:selected').text()||'Todos')+
                    ' | Fechas: '+($('#formulario_busqueda_cuentas_cobrar_clientes #fechai').val()||'')+' a '+($('#formulario_busqueda_cuentas_cobrar_clientes #fechaf').val()||'');
            }
        }
    });

    fmRegister('borradoresFactura', {
        selector: '#borradoresFacturaListado',
        searchFields: ['fecha','tipo_documento','cliente','numero','subtotal','isv','descuento','total'],
        detailHeader: [
            {label:'Acciones',className:'fm-cell-actions-wide'},
            {label:'Fecha',className:'fm-cell-small'},
            {label:'Tipo',className:'fm-cell-small'},
            {label:'Cliente',className:'fm-cell-large'},
            {label:'Factura',className:'fm-cell-medium'},
            {label:'Subtotal',className:'fm-cell-money'},
            {label:'ISV',className:'fm-cell-money'},
            {label:'Descuento',className:'fm-cell-money'},
            {label:'Total',className:'fm-cell-money'}
        ],
        renderDetail: function (r, i) {
            var actions=fmActionButtonsDirect([
                '<button type="button" class="btn btn-primary btn-sm table_pay pay"><i class="fas fa-play mr-1"></i>Continuar</button>',
                '<button type="button" class="btn btn-danger btn-sm table_eliminar eliminar"><i class="fas fa-trash"></i></button>'
            ]);
            return '<article class="fm-row"' + fmRowIndexAttr(i) + '>' +
                fmCell('Acciones',actions,'fm-cell-actions-wide')+
                fmCell('Fecha',fmEscape(r.fecha||'—'),'fm-cell-small')+
                fmCell('Tipo',fmEscape(r.tipo_documento||'—'),'fm-cell-small')+
                fmCell('Cliente','<strong>'+fmEscape(r.cliente||'—')+'</strong>','fm-cell-large')+
                fmCell('Factura',fmEscape(r.numero||'—'),'fm-cell-medium')+
                fmCell('Subtotal',fmMoney(r.subtotal),'fm-cell-money')+
                fmCell('ISV',fmMoney(r.isv),'fm-cell-money')+
                fmCell('Descuento',fmMoney(r.descuento),'fm-cell-money')+
                fmCell('Total','<strong>'+fmMoney(r.total)+'</strong>','fm-cell-money')+
            '</article>';
        },
        renderMini: function(r,i){
            return fmMiniCard(i,fmEscape(r.cliente||'Sin cliente'),'Borrador: '+fmEscape(r.numero||'—'),[
                fmMiniField('Fecha',fmEscape(r.fecha||'—')),
                fmMiniField('Tipo',fmEscape(r.tipo_documento||'—')),
                fmMiniField('Subtotal',fmMoney(r.subtotal)),
                fmMiniField('ISV',fmMoney(r.isv)),
                fmMiniField('Descuento',fmMoney(r.descuento)),
                fmMiniField('Total',fmMoney(r.total))
            ],fmActionButtonsDirect([
                '<button type="button" class="btn btn-primary btn-sm table_pay pay"><i class="fas fa-play"></i></button>',
                '<button type="button" class="btn btn-danger btn-sm table_eliminar eliminar"><i class="fas fa-trash"></i></button>'
            ]));
        },
        screenTotalsLabelIndex: 4,
        screenTotals: [
            {field:'subtotal',label:'Subtotal',index:5},
            {field:'isv',label:'ISV',index:6},
            {field:'descuento',label:'Descuento',index:7},
            {field:'total',label:'Total',index:8}
        ],
        exportConfig:{
            title:'REPORTE DE FACTURAS PENDIENTES',
            subtitle:'Borradores pendientes sin afectar la secuencia fiscal',
            file:'Reporte_Facturas_Pendientes',
            headers:['Fecha','Tipo','Cliente','Factura','Subtotal','ISV','Descuento','Total'],
            row:function(r){return [r.fecha||'',r.tipo_documento||'',r.cliente||'',r.numero||'',fmNumber(r.subtotal),fmNumber(r.isv),fmNumber(r.descuento),fmNumber(r.total)];},
            numeric:[4,5,6,7],
            columnTotals:[4,5,6,7],
            summary:function(rows){
                return [
                    {label:'PENDIENTES',value:rows.length},
                    {label:'ISV',value:rows.reduce(function(a,r){return a+fmNumber(r.isv);},0),money:true},
                    {label:'TOTAL',value:rows.reduce(function(a,r){return a+fmNumber(r.total);},0),money:true}
                ];
            },
            filters:function(){
                return 'Fechas: '+($('#formulario_bill_draft #fechai').val()||'')+' a '+($('#formulario_bill_draft #fechaf').val()||'');
            }
        }
    });

    fmRegister('facturasEmitidas', {
        selector: '#facturasEmitidasListado',
        searchFields: ['fecha','tipo_documento','cliente','numero','subtotal','isv','descuento','nc','total'],
        detailHeader: [
            {label:'Acciones',className:'fm-cell-actions'},
            {label:'Fecha',className:'fm-cell-small'},
            {label:'Tipo',className:'fm-cell-small'},
            {label:'Cliente',className:'fm-cell-large'},
            {label:'Factura',className:'fm-cell-medium'},
            {label:'Subtotal',className:'fm-cell-money'},
            {label:'ISV',className:'fm-cell-money'},
            {label:'Descuento',className:'fm-cell-money'},
            {label:'NC',className:'fm-cell-money'},
            {label:'Total',className:'fm-cell-money'}
        ],
        renderDetail: function(r,i){
            var items=[
                fmActionItem('accion-factura table_reportes print_factura','fas fa-file-download','accion-icon-danger','Factura'),
                fmActionItem('accion-comprobante table_reportes print_comprobante','far fa-file-pdf','accion-icon-danger','Comprobante'),
                fmActionItem('accion-enviar table_reportes email_factura','fas fa-paper-plane','accion-icon-primary','Enviar por correo'),
                Number(r.documento_id)!==4 ? (window.izzyDocumentShareItems?.('factura',r.facturas_id,'facturas') || '') : '',
                fmActionItem('accion-nota-credito nota_credito_factura','fas fa-file-invoice-dollar','accion-icon-credito','Nota de Crédito'),
                fmActionItem('accion-comentario editar_comentario_factura','fas fa-comment-dots','accion-icon-primary','Editar comentario'),
                fmActionItem('accion-cliente cambiar_cliente_factura','fas fa-user-edit','accion-icon-primary','Cambiar cliente'),
                fmActionItem('accion-anular table_cancelar cancelar_factura','fas fa-ban','accion-icon-danger','Anular')
            ];
            var type=String(r.tipo_documento||'');
            var credit=fmNormalize(type).indexOf('credito')!==-1;
            return '<article class="fm-row"' + fmRowIndexAttr(i) + '>' +
                fmCell('Acciones',fmActionsMenu(items),'fm-cell-actions')+
                fmCell('Fecha',fmEscape(r.fecha||'—'),'fm-cell-small')+
                fmCell('Tipo',fmBadge(type||'—',credit?'warning':'success'),'fm-cell-small')+
                fmCell('Cliente','<strong>'+fmEscape(r.cliente||'—')+'</strong>','fm-cell-large')+
                fmCell('Factura',fmEscape(r.numero||'—'),'fm-cell-medium')+
                fmCell('Subtotal',fmMoney(r.subtotal),'fm-cell-money')+
                fmCell('ISV',fmMoney(r.isv),'fm-cell-money')+
                fmCell('Descuento',fmMoney(r.descuento),'fm-cell-money')+
                fmCell('NC',fmMoney(r.nc),'fm-cell-money')+
                fmCell('Total','<strong>'+fmMoney(r.total)+'</strong>','fm-cell-money')+
            '</article>';
        },
        renderMini:function(r,i){
            var items=[
                fmActionItem('accion-factura table_reportes print_factura','fas fa-file-download','accion-icon-danger','Factura'),
                fmActionItem('accion-comprobante table_reportes print_comprobante','far fa-file-pdf','accion-icon-danger','Comprobante'),
                fmActionItem('accion-enviar table_reportes email_factura','fas fa-paper-plane','accion-icon-primary','Enviar por correo'),
                Number(r.documento_id)!==4 ? (window.izzyDocumentShareItems?.('factura',r.facturas_id,'facturas') || '') : '',
                fmActionItem('accion-nota-credito nota_credito_factura','fas fa-file-invoice-dollar','accion-icon-credito','Nota de Crédito'),
                fmActionItem('accion-comentario editar_comentario_factura','fas fa-comment-dots','accion-icon-primary','Editar comentario'),
                fmActionItem('accion-cliente cambiar_cliente_factura','fas fa-user-edit','accion-icon-primary','Cambiar cliente'),
                fmActionItem('accion-anular table_cancelar cancelar_factura','fas fa-ban','accion-icon-danger','Anular')
            ];
            return fmMiniCard(i,fmEscape(r.cliente||'Sin cliente'),'Factura: '+fmEscape(r.numero||'—'),[
                fmMiniField('Fecha',fmEscape(r.fecha||'—')),
                fmMiniField('Tipo',fmEscape(r.tipo_documento||'—')),
                fmMiniField('Subtotal',fmMoney(r.subtotal)),
                fmMiniField('ISV',fmMoney(r.isv)),
                fmMiniField('Descuento',fmMoney(r.descuento)),
                fmMiniField('NC',fmMoney(r.nc)),
                fmMiniField('Total',fmMoney(r.total))
            ],fmActionsMenu(items));
        },
        screenTotalsLabelIndex: 4,
        screenTotals: [
            {field:'subtotal',label:'Subtotal',index:5},
            {field:'isv',label:'ISV',index:6},
            {field:'descuento',label:'Descuento',index:7},
            {field:'nc',label:'NC',index:8},
            {field:'total',label:'Total',index:9}
        ],
        exportConfig:{
            title:'REPORTE DE FACTURAS',
            subtitle:'Facturación emitida, impuestos, descuentos y total',
            file:'Reporte_Facturas',
            headers:['Fecha','Tipo','Cliente','Factura','Subtotal','ISV','Descuento','NC','Total'],
            row:function(r){return [r.fecha||'',r.tipo_documento||'',r.cliente||'',r.numero||'',fmNumber(r.subtotal),fmNumber(r.isv),fmNumber(r.descuento),fmNumber(r.nc),fmNumber(r.total)];},
            numeric:[4,5,6,7,8],
            columnTotals:[4,5,6,7,8],
            summary:function(rows){
                return [
                    {label:'FACTURAS',value:rows.length},
                    {label:'ISV',value:rows.reduce(function(a,r){return a+fmNumber(r.isv);},0),money:true},
                    {label:'NC',value:rows.reduce(function(a,r){return a+fmNumber(r.nc);},0),money:true},
                    {label:'TOTAL',value:rows.reduce(function(a,r){return a+fmNumber(r.total);},0),money:true}
                ];
            },
            filters:function(){
                return 'Tipo: '+($('#tipo_factura_reporte option:selected').text()||'Todos')+
                    ' | Facturador: '+($('#facturador option:selected').text()||'Todos')+
                    ' | Vendedor: '+($('#vendedor option:selected').text()||'Todos')+
                    ' | Fechas: '+($('#formulario_bill #fechai').val()||'')+' a '+($('#formulario_bill #fechaf').val()||'');
            }
        }
    });

    fmRegister('cajaFactura', {
        selector:'#dataTableCajaFactura',
        searchFields:['fecha','usuario','factura_inicial','factura_final','monto_apertura','importe_venta','retiro_caja','neto','estado'],
        detailHeader:[
            {label:'Acciones',className:'fm-cell-actions-wide'},
            {label:'Fecha',className:'fm-cell-small'},
            {label:'Usuario',className:'fm-cell-medium'},
            {label:'Factura Inicial',className:'fm-cell-medium'},
            {label:'Factura Final',className:'fm-cell-medium'},
            {label:'Apertura',className:'fm-cell-money'},
            {label:'Ventas',className:'fm-cell-money'},
            {label:'Retiros',className:'fm-cell-money'},
            {label:'Neto',className:'fm-cell-money'}
        ],
        renderDetail:function(r,i){
            var active=parseInt(r.estado||0,10)===1;
            var items=[];
            if(active){
                items.push(fmActionItem('accion-cerrar btn-cf-cerrar','fas fa-lock','accion-icon-success','Cerrar caja'));
                items.push(fmActionItem('accion-retiro btn-cf-retirar','fas fa-money-bill-wave','accion-icon-warning','Retirar dinero'));
            }else{
                items.push(fmActionItem('accion-cerrada','fas fa-lock','accion-icon-eliminar','Caja cerrada',true));
                items.push(fmActionItem('accion-no-retiro','fas fa-ban','accion-icon-eliminar','Retiro no disponible',true));
            }
            items.push(fmActionItem('accion-comprobante btn-cf-comprobante','far fa-file-pdf','accion-icon-danger','Comprobante'));
            items.push(fmActionItem('accion-retiros-detalle btn-cf-retiros-detalle','fas fa-list-ul','accion-icon-warning','Ver retiros'));
            items.push(fmActionItem('accion-ganancia btn-cf-ganancia','fas fa-chart-line','accion-icon-primary','Ver ganancia'));
            var actions='<div class="d-flex flex-wrap align-items-center" style="gap:6px;">'+fmActionsMenu(items)+(active?fmBadge('Abierta','success'):fmBadge('Cerrada','neutral'))+'</div>';
            return '<article class="fm-row '+(active?'fila-caja-abierta':'fila-caja-cerrada')+'"' + fmRowIndexAttr(i) + '>' +
                fmCell('Acciones',actions,'fm-cell-actions-wide')+
                fmCell('Fecha',fmEscape(r.fecha||'—'),'fm-cell-small')+
                fmCell('Usuario',fmEscape(r.usuario||'—'),'fm-cell-medium')+
                fmCell('Factura Inicial',fmEscape(r.factura_inicial||'—'),'fm-cell-medium')+
                fmCell('Factura Final',fmEscape(r.factura_final||'—'),'fm-cell-medium')+
                fmCell('Apertura',fmMoney(r.monto_apertura),'fm-cell-money')+
                fmCell('Ventas',fmMoney(r.importe_venta),'fm-cell-money')+
                fmCell('Retiros',fmMoney(r.retiro_caja),'fm-cell-money')+
                fmCell('Neto','<strong>'+fmMoney(r.neto)+'</strong>','fm-cell-money')+
            '</article>';
        },
        renderMini:function(r,i){
            var active=parseInt(r.estado||0,10)===1;
            var items=[];
            if(active){
                items.push(fmActionItem('accion-cerrar btn-cf-cerrar','fas fa-lock','accion-icon-success','Cerrar caja'));
                items.push(fmActionItem('accion-retiro btn-cf-retirar','fas fa-money-bill-wave','accion-icon-warning','Retirar dinero'));
            }
            items.push(fmActionItem('accion-comprobante btn-cf-comprobante','far fa-file-pdf','accion-icon-danger','Comprobante'));
            items.push(fmActionItem('accion-retiros-detalle btn-cf-retiros-detalle','fas fa-list-ul','accion-icon-warning','Ver retiros'));
            items.push(fmActionItem('accion-ganancia btn-cf-ganancia','fas fa-chart-line','accion-icon-primary','Ver ganancia'));
            return fmMiniCard(i,'Caja #'+fmEscape(r.apertura_id||'—'),fmEscape(r.usuario||'—'),[
                fmMiniField('Fecha',fmEscape(r.fecha||'—')),
                fmMiniField('Factura inicial',fmEscape(r.factura_inicial||'—')),
                fmMiniField('Factura final',fmEscape(r.factura_final||'—')),
                fmMiniField('Ventas',fmMoney(r.importe_venta)),
                fmMiniField('Retiros',fmMoney(r.retiro_caja)),
                fmMiniField('Neto',fmMoney(r.neto))
            ],fmActionsMenu(items),'',active?fmBadge('Abierta','success'):fmBadge('Cerrada','neutral'));
        },
        exportConfig:{
            title:'CAJA DESDE FACTURACIÓN',
            subtitle:'Aperturas, ventas, retiros y neto disponible',
            file:'Caja_Desde_Facturacion',
            headers:['Fecha','Usuario','Factura Inicial','Factura Final','Apertura','Ventas','Retiros','Neto'],
            row:function(r){return [r.fecha||'',r.usuario||'',r.factura_inicial||'',r.factura_final||'',fmNumber(r.monto_apertura),fmNumber(r.importe_venta),fmNumber(r.retiro_caja),fmNumber(r.neto)];},
            numeric:[4,5,6,7],
            summary:function(rows){
                return [
                    {label:'CAJAS',value:rows.length},
                    {label:'VENTAS',value:rows.reduce(function(a,r){return a+fmNumber(r.importe_venta);},0),money:true},
                    {label:'NETO',value:rows.reduce(function(a,r){return a+fmNumber(r.neto);},0),money:true}
                ];
            },
            filters:function(){
                return 'Estado: '+($('#estado_caja_factura option:selected').text()||'Todas')+
                    ' | Fechas: '+($('#fecha_caja_factura_i').val()||'')+' a '+($('#fecha_caja_factura_f').val()||'');
            }
        }
    });

    fmRegister('retirosDetalle', {
        selector:'#dataTableDetalleRetirosCaja',
        searchFields:['apertura_id','fecha','motivo','observacion','cuenta','factura_egreso','monto','estado_label','fecha_registro'],
        detailHeader:[
            {label:'Acción',className:'fm-cell-actions'},
            {label:'Caja',className:'fm-cell-small'},
            {label:'Fecha',className:'fm-cell-small'},
            {label:'Motivo',className:'fm-cell-medium'},
            {label:'Observación',className:'fm-cell-large'},
            {label:'Cuenta',className:'fm-cell-medium'},
            {label:'Egreso',className:'fm-cell-medium'},
            {label:'Monto',className:'fm-cell-money'},
            {label:'Estado',className:'fm-cell-small'},
            {label:'Registrado',className:'fm-cell-medium'}
        ],
        renderDetail:function(r,i){
            var action=parseInt(r.puede_reintegrar||0,10)===1
                ? '<button type="button" class="btn btn-success btn-sm btn-reintegrar-retiro" data-caja-retiros-id="'+fmEscape(r.caja_retiros_id)+'" data-apertura-id="'+fmEscape(r.apertura_id)+'" data-monto="'+fmEscape(r.monto)+'"><i class="fas fa-undo-alt mr-1"></i>Reintegrar</button>'
                : fmBadge('No disponible','neutral');
            var active=parseInt(r.estado||0,10)===1;
            return '<article class="fm-row"' + fmRowIndexAttr(i) + '>'+
                fmCell('Acción',action,'fm-cell-actions')+
                fmCell('Caja','#'+fmEscape(r.apertura_id||'—')+' '+(parseInt(r.estado_caja||0,10)===1?fmBadge('Abierta','success'):fmBadge('Cerrada','neutral')),'fm-cell-small')+
                fmCell('Fecha',fmEscape(r.fecha||'—'),'fm-cell-small')+
                fmCell('Motivo',fmEscape(r.motivo||'—'),'fm-cell-medium')+
                fmCell('Observación',fmEscape(r.observacion||'—'),'fm-cell-large')+
                fmCell('Cuenta',fmEscape(r.cuenta||'—'),'fm-cell-medium')+
                fmCell('Egreso',fmEscape(r.factura_egreso||'—'),'fm-cell-medium')+
                fmCell('Monto',fmMoney(r.monto),'fm-cell-money')+
                fmCell('Estado',fmBadge(r.estado_label||(active?'Activo':'Anulado'),active?'success':'danger'),'fm-cell-small')+
                fmCell('Registrado',fmEscape(r.fecha_registro||'—'),'fm-cell-medium')+
            '</article>';
        },
        renderMini:function(r,i){
            var action=parseInt(r.puede_reintegrar||0,10)===1
                ? '<button type="button" class="btn btn-success btn-sm btn-reintegrar-retiro" data-caja-retiros-id="'+fmEscape(r.caja_retiros_id)+'" data-apertura-id="'+fmEscape(r.apertura_id)+'" data-monto="'+fmEscape(r.monto)+'"><i class="fas fa-undo-alt"></i></button>'
                : '';
            return fmMiniCard(i,'Retiro '+fmMoney(r.monto),'Caja #'+fmEscape(r.apertura_id||'—'),[
                fmMiniField('Fecha',fmEscape(r.fecha||'—')),
                fmMiniField('Motivo',fmEscape(r.motivo||'—')),
                fmMiniField('Cuenta',fmEscape(r.cuenta||'—')),
                fmMiniField('Estado',fmEscape(r.estado_label||'—'))
            ],action);
        },
        exportConfig:{
            title:'DETALLE DE RETIROS DE CAJA',
            subtitle:'Retiros, estado, cuenta y trazabilidad',
            file:'Detalle_Retiros_Caja',
            headers:['Caja','Fecha','Motivo','Observación','Cuenta','Egreso','Monto','Estado','Registrado'],
            row:function(r){return [r.apertura_id||'',r.fecha||'',r.motivo||'',r.observacion||'',r.cuenta||'',r.factura_egreso||'',fmNumber(r.monto),r.estado_label||'',r.fecha_registro||''];},
            numeric:[6],
            summary:function(rows){
                return [
                    {label:'RETIROS',value:rows.length},
                    {label:'TOTAL ACTIVO',value:rows.reduce(function(a,r){return a+(parseInt(r.estado||0,10)===1?fmNumber(r.monto):0);},0),money:true},
                    {label:'CAJAS',value:(new Set(rows.map(function(r){return String(r.apertura_id||'');}))).size}
                ];
            },
            filters:function(){return $('#dr_contexto_caja').text()||'Detalle de retiros';}
        }
    });

    fmRegister('gananciaDetalle', {
        selector:'#dataTableDetalleGananciaCaja',
        searchFields:['factura','producto','cantidad','costo_unitario','precio_venta','total_costo','total_venta','ganancia'],
        detailHeader:[
            {label:'Factura',className:'fm-cell-medium'},
            {label:'Producto',className:'fm-cell-large'},
            {label:'Cantidad',className:'fm-cell-small'},
            {label:'Costo Unit.',className:'fm-cell-money'},
            {label:'Precio Venta',className:'fm-cell-money'},
            {label:'Total Costo',className:'fm-cell-money'},
            {label:'Total Venta',className:'fm-cell-money'},
            {label:'Ganancia',className:'fm-cell-money'}
        ],
        renderDetail:function(r,i){
            var gain=fmNumber(r.ganancia);
            return '<article class="fm-row"' + fmRowIndexAttr(i) + '>'+
                fmCell('Factura',fmEscape(r.factura||'—'),'fm-cell-medium')+
                fmCell('Producto','<strong>'+fmEscape(r.producto||'—')+'</strong>','fm-cell-large')+
                fmCell('Cantidad',fmEscape(r.cantidad||0),'fm-cell-small')+
                fmCell('Costo Unit.',fmMoney(r.costo_unitario),'fm-cell-money')+
                fmCell('Precio Venta',fmMoney(r.precio_venta),'fm-cell-money')+
                fmCell('Total Costo',fmMoney(r.total_costo),'fm-cell-money')+
                fmCell('Total Venta',fmMoney(r.total_venta),'fm-cell-money')+
                fmCell('Ganancia','<span class="'+(gain<0?'fm-money-negative':'fm-money-positive')+'">'+fmMoney(gain)+'</span>','fm-cell-money')+
            '</article>';
        },
        renderMini:function(r,i){
            return fmMiniCard(i,fmEscape(r.producto||'Sin producto'),'Factura: '+fmEscape(r.factura||'—'),[
                fmMiniField('Cantidad',fmEscape(r.cantidad||0)),
                fmMiniField('Costo unit.',fmMoney(r.costo_unitario)),
                fmMiniField('Venta',fmMoney(r.total_venta)),
                fmMiniField('Ganancia',fmMoney(r.ganancia))
            ],'');
        },
        exportConfig:{
            title:'DETALLE DE GANANCIA',
            subtitle:'Venta, costo y ganancia por producto',
            file:'Detalle_Ganancia',
            headers:['Factura','Producto','Cantidad','Costo Unit.','Precio Venta','Total Costo','Total Venta','Ganancia'],
            row:function(r){return [r.factura||'',r.producto||'',fmNumber(r.cantidad),fmNumber(r.costo_unitario),fmNumber(r.precio_venta),fmNumber(r.total_costo),fmNumber(r.total_venta),fmNumber(r.ganancia)];},
            numeric:[2,3,4,5,6,7],
            summary:function(rows){
                return [
                    {label:'LÍNEAS',value:rows.length},
                    {label:'VENTA',value:rows.reduce(function(a,r){return a+fmNumber(r.total_venta);},0),money:true},
                    {label:'GANANCIA',value:rows.reduce(function(a,r){return a+fmNumber(r.ganancia);},0),money:true}
                ];
            },
            filters:function(){return $('#dg_contexto_consulta').text()||'Detalle de ganancia';}
        }
    });

    /* =====================================================
       Listeners genéricos de vista / búsqueda / paginación
       ===================================================== */

    $(document)
        .off('input.fmListSearch', '.fm-search-wrap input[type="search"]')
        .on('input.fmListSearch', '.fm-search-wrap input[type="search"]', function () {
            var key = String($(this).closest('.fm-directory-card').find('.fm-listado').data('list') || '');
            var state = fmState(key);
            if (!state) return;
            state.page = 1;
            fmApplyFilter(key);
        });

    $(document)
        .off('click.fmSearchClear', '.fm-search-clear')
        .on('click.fmSearchClear', '.fm-search-clear', function () {
            var key = String($(this).data('list') || '');
            var state = fmState(key);
            if (!state) return;
            $(state.searchSelector).val('');
            state.search = '';
            state.page = 1;
            fmApplyFilter(key);
            $(state.searchSelector).trigger('focus');
        });

    $(document)
        .off('change.fmPageSize', '.fm-page-size-select')
        .on('change.fmPageSize', '.fm-page-size-select', function () {
            var key = String($(this).closest('.fm-directory-card').find('.fm-listado').data('list') || '');
            var state = fmState(key);
            if (!state) return;
            var n = parseInt($(this).val(), 10);
            if (isNaN(n) || n <= 0) return;
            state.perPage = n;
            if (state.view === 'miniatura') state.perPageMini = n;
            else state.perPageDetail = n;
            state.page = 1;
            fmRender(key);
        });

    $(document)
        .off('click.fmView', '.fm-view-btn')
        .on('click.fmView', '.fm-view-btn', function () {
            var key = String($(this).data('list') || '');
            var state = fmState(key);
            if (!state) return;
            state.view = $(this).data('view') === 'miniatura' ? 'miniatura' : 'detalle';
            try { localStorage.setItem('izzy.facturas.modal.'+key+'.vista', state.view); } catch(e){}
            state.page = 1;
            fmSyncSizeOptions(state);
            fmSyncViewButtons(state);
            fmRender(key);
        });

    $(document)
        .off('click.fmPage', '.fm-pagination button')
        .on('click.fmPage', '.fm-pagination button', function () {
            if ($(this).prop('disabled')) return;
            var key = String($(this).data('list') || '');
            var state = fmState(key);
            if (!state) return;
            var page = parseInt($(this).data('page'), 10);
            if (isNaN(page)) return;
            state.page = page;
            fmRender(key);
        });

    $(document)
        .off('click.fmFilterToggle', '.fm-toggle-filter')
        .on('click.fmFilterToggle', '.fm-toggle-filter', function () {
            var $btn = $(this);
            var $content = $($btn.data('target'));
            if (!$content.length) return;
            var show = !$content.is(':visible');
            $content.stop(true,true)[show?'slideDown':'slideUp'](160);
            $btn.attr('aria-expanded', show ? 'true' : 'false');
            $btn.find('span').text(show ? 'Ocultar' : 'Mostrar');
            $btn.find('i').toggleClass('fa-chevron-up', show).toggleClass('fa-chevron-down', !show);
        });

    $(document)
        .off('shown.bs.modal.fmSearchFocus', '.fm-modal')
        .on('shown.bs.modal.fmSearchFocus', '.fm-modal', function () {
            var $search = $(this).find('.fm-search-wrap input[type="search"]').first();
            if ($search.length) ambito.timeout(function(){ $search.trigger('focus'); }, 80);
        });

    $(document)
        .off('click.fmReset', '.fm-form button[type="reset"]')
        .on('click.fmReset', '.fm-form button[type="reset"]', function () {
            var form = this.form;
            if (!form) return;
            ambito.timeout(function () {
                $(form).find('.izzy-select2').izzySelect2Bridge('refresh');
                var id = form.id;
                if (id === 'formulario_busqueda_cotizaciones') listar_busqueda_cotizaciones();
                else if (id === 'formulario_busqueda_cuentas_cobrar_clientes') listar_busqueda_cuentas_por_cobrar_clientes();
                else if (id === 'formulario_bill_draft') listar_busqueda_bill_draf();
                else if (id === 'formulario_bill') listar_busqueda_bill();
            }, 0);
        });

    /* =====================================================
       Consultas AJAX - reemplazo de DataTables
       ===================================================== */

    function fmLoad(key, url, data, failMessage, after) {
        var state = fmState(key);
        if (!state) return $.Deferred().reject().promise();

        $(state.selector).html('<div class="fm-loading"><i class="fas fa-spinner fa-spin"></i><strong>Cargando...</strong></div>');

        return fmFetch(url, data).done(function (response) {
            var rows = fmRowsResponse(response);
            fmSetRows(key, rows);
            if (typeof after === 'function') after(rows, response);
        }).fail(function (xhr) {
            $(state.selector).html('<div class="fm-empty"><i class="fas fa-exclamation-circle"></i><strong>No se pudo cargar</strong><span>' + fmEscape(failMessage || 'Error de comunicación.') + '</span></div>');
            showNotify('error', 'Error de comunicación', failMessage || 'No se pudo cargar la información.');
        });
    }

    listar_clientes_factura_buscar = function () {
        return fmLoad(
            'clientesFactura',
            '<?php echo SERVERURL; ?>core/llenarDataTableClientes.php',
            {},
            'No se pudo cargar el listado de clientes.'
        );
    };

    listar_colaboradores_buscar_factura = function () {
        return fmLoad(
            'colaboradoresFactura',
            '<?php echo SERVERURL; ?>core/llenarDataTableColaboradoresFacturas.php',
            {},
            'No se pudo cargar el listado de colaboradores.'
        );
    };

    listar_productos_factura_buscar = function () {
        var bodega = $('#formulario_busqueda_productos_facturacion #almacen_facturas').val();
        bodega = (bodega === '' || bodega == null) ? 1 : bodega;

        return fmLoad(
            'productosFactura',
            '<?php echo SERVERURL; ?>core/llenarDataTableProductosFacturas.php',
            {bodega: bodega},
            'No se pudo cargar el listado de productos.'
        );
    };

    listar_busqueda_cotizaciones = function () {
        var $form = $('#formulario_busqueda_cotizaciones');
        return fmLoad(
            'cotizaciones',
            '<?php echo SERVERURL; ?>core/llenarDataTableReporteCotizaciones.php',
            {
                tipo_cotizacion_reporte: $form.find('#tipo_cotizacion_reporte').val() || 1,
                fechai: $form.find('#fechai').val(),
                fechaf: $form.find('#fechaf').val()
            },
            'No se pudieron cargar las cotizaciones.'
        );
    };

    listar_busqueda_cuentas_por_cobrar_clientes = function () {
        var $form = $('#formulario_busqueda_cuentas_cobrar_clientes');
        var estado = $form.find('#cobrar_clientes_estado').val();
        if (estado === '') estado = 1;

        return fmLoad(
            'cxcFactura',
            '<?php echo SERVERURL; ?>core/llenarDataTableCobrarClientes.php',
            {
                estado: estado,
                clientes_id: $form.find('#cobrar_clientes').val(),
                fechai: $form.find('#fechai').val(),
                fechaf: $form.find('#fechaf').val()
            },
            'No se pudieron cargar las cuentas por cobrar.'
        );
    };

    listar_busqueda_bill_draf = function () {
        var $form = $('#formulario_bill_draft');
        return fmLoad(
            'borradoresFactura',
            '<?php echo SERVERURL;?>core/llenarDataTableFacturasBorrador.php',
            {
                fechai: $form.find('#fechai').val(),
                fechaf: $form.find('#fechaf').val()
            },
            'No se pudieron cargar las facturas pendientes.'
        );
    };

    listar_busqueda_bill = function () {
        var tipoFactura = $('#formulario_bill #tipo_factura, #tipo_factura_efectivo_reporte').val();
        tipoFactura = (tipoFactura === null || tipoFactura === '') ? 1 : tipoFactura;

        var factura = getTipoDocumento(function () {
            listar_busqueda_bill();
        });

        if (factura === null) return $.Deferred().reject().promise();

        if (factura === 'No hay datos que mostrar' || factura === 'Error en la solicitud') {
            showNotify('error', 'Error', 'Lo sentimos, hubo un error al obtener la información de la factura.');
            return $.Deferred().reject().promise();
        }

        return fmLoad(
            'facturasEmitidas',
            '<?php echo SERVERURL; ?>core/llenarDataTableReporteVentas.php',
            {
                tipo_factura_reporte: tipoFactura,
                facturador: $('#formulario_bill #facturador').val(),
                vendedor: $('#formulario_bill #vendedor').val(),
                factura: factura,
                fechai: $('#formulario_bill #fechai').val(),
                fechaf: $('#formulario_bill #fechaf').val()
            },
            'No se pudieron cargar las facturas.'
        );
    };

    cargarCajaFactura = function () {
        var fechai = $('#fecha_caja_factura_i').val();
        var fechaf = $('#fecha_caja_factura_f').val();
        var estado = $('#estado_caja_factura').val();

        if (!fechai) {
            fechai = new Date().toISOString().split('T')[0];
            $('#fecha_caja_factura_i').val(fechai);
        }
        if (!fechaf) {
            fechaf = fechai;
            $('#fecha_caja_factura_f').val(fechaf);
        }
        if (!estado) {
            estado = 0;
            $('#estado_caja_factura').val(estado);
        }

        return fmLoad(
            'cajaFactura',
            '<?php echo SERVERURL;?>core/llenarDataTableCajaDisponibles.php',
            {
                fechai: fechai,
                fechaf: fechaf,
                estado: estado,
                solo_mi_caja: 1,
                origen: 'facturacion'
            },
            'No se pudo cargar la información de caja.',
            function () {
                if (typeof agregarBotonCuadreDiaCajaFactura === 'function') {
                    agregarBotonCuadreDiaCajaFactura();
                }
            }
        );
    };

    cargarTablaDetalleRetirosCaja = function (detalles) {
        fmSetRows('retirosDetalle', Array.isArray(detalles) ? detalles : []);
    };

    cargarTablaDetalleGananciaCaja = function (detalles) {
        fmSetRows('gananciaDetalle', Array.isArray(detalles) ? detalles : []);
    };

    /* El código de Caja existente usa este helper desde eventos capture.
       Se conserva la misma firma, pero obtiene la fila desde el DIV. */
    obtenerFilaCajaFacturaPorBoton = function (boton) {
        return fmGetRecord(boton, 'cajaFactura');
    };

    /* =====================================================
       Acciones: clientes / vendedor / productos
       ===================================================== */

    $(document)
        .off('click.fmClienteSelect', '#clientesFacturaListado .table_view')
        .on('click.fmClienteSelect', '#clientesFacturaListado .table_view', function (e) {
            e.preventDefault();
            var data = fmGetRecord(this, 'clientesFactura');
            if (!data) {
                showNotify('error','Error','No se pudo obtener la información del cliente.');
                return;
            }

            $('#invoice-form #cliente_id').val(data.clientes_id);
            $('#invoice-form #cliente').val(data.cliente);
            $('#invoice-form #client-customers-bill').html('<b>Cliente: </b> ' + fmEscape(data.cliente || ''));
            $('#invoice-form #rtn-customers-bill').html('<b>RTN: </b>' + fmEscape(data.rtn || ''));
            $('#modal_buscar_clientes_facturacion').modal('hide');
        });

    $(document)
        .off('click.fmClienteEdit', '#clientesFacturaListado .table_edit')
        .on('click.fmClienteEdit', '#clientesFacturaListado .table_edit', function (e) {
            e.preventDefault();
            var data = fmGetRecord(this, 'clientesFactura');
            if (!data) {
                showNotify('error','Error','No se pudo obtener la información del cliente.');
                return;
            }
            abrirEditarClienteDesdeFacturacion(data);
        });

    $(document)
        .off('click.fmColaboradorSelect', '#colaboradoresFacturaListado .table_view')
        .on('click.fmColaboradorSelect', '#colaboradoresFacturaListado .table_view', function (e) {
            e.preventDefault();
            var data = fmGetRecord(this, 'colaboradoresFactura');
            if (!data) return;
            $('#invoice-form #colaborador_id').val(data.colaborador_id);
            $('#invoice-form #colaborador').val(data.colaborador);
            $('#invoice-form #vendedor-customers-bill').html('<b>Vendedor: </b> ' + fmEscape(data.colaborador || ''));
            $('#modal_buscar_colaboradores_facturacion').modal('hide');
        });

    async function fmSeleccionarProductoFactura(data) {
        var row = parseInt($('#formulario_busqueda_productos_facturacion #row').val() || $('#invoice-form #bill_row').val() || '0', 10);
        row = asegurarFilaFacturaDisponible(row);

        if (getConsultarAperturaCaja() == 2) {
            showNotify('error','Error','Lo sentimos debe aperturar la caja antes de continuar');
            return;
        }

        getTotalFacturasDisponibles();

        if (
            $('#invoice-form #cliente_id').val() === '' ||
            $('#invoice-form #cliente').val() === '' ||
            $('#invoice-form #colaborador_id').val() === '' ||
            $('#invoice-form #colaborador').val() === ''
        ) {
            showNotify('error','Error','Lo sentimos no se puede seleccionar un producto, por favor verifica cliente y vendedor.');
            return;
        }

        data = data || {};

        var tipoProductoId = Number(data.tipo_producto_id || 0);
        var esServicio = tipoProductoId === 2;
        var almacenId = (data.almacen_id == null || data.almacen_id === '') ? 0 : parseInt(data.almacen_id, 10);
        var existencia = parseFloat(data.cantidad || 0);

        if (!esServicio && almacenId > 0) {
            var facturar_cero = !!(await facturarEnCeroAlmacen(almacenId));
            if (existencia <= 0 && !facturar_cero) {
                showNotify('error','Error','No se puede facturar este producto con inventario en cero');
                return false;
            }
        }

        $('#invoice-form #invoiceItem #productos_id_' + row).val(data.productos_id);
        $('#invoice-form #invoiceItem #bar-code-id_' + row).val(data.barCode || '');
        $('#invoice-form #invoiceItem #productName_' + row).val(data.nombre || '');
        $('#invoice-form #invoiceItem #quantity_' + row).val(1).focus();
        $('#invoice-form #invoiceItem #price_' + row).val(data.precio_venta || 0);
        $('#invoice-form #invoiceItem #discount_' + row).val(0);
        $('#invoice-form #invoiceItem #isv_' + row).val(parseInt(data.impuesto_venta || 0, 10));
        $('#invoice-form #invoiceItem #precio_mayoreo_' + row).val(data.precio_mayoreo || 0);
        $('#invoice-form #invoiceItem #cantidad_mayoreo_' + row).val(data.cantidad_mayoreo || 0);
        $('#invoice-form #invoiceItem #medida_' + row).val(data.medida || '');
        $('#invoice-form #invoiceItem #bodega_' + row).val(almacenId || '');
        $('#invoice-form #invoiceItem #precio_real_' + row).val(data.precio_venta || 0);

        var dataGravaISV = parseInt(data.impuesto_venta || data.isv_venta || 0, 10) === 1;
        var dataFlagISV1 = parseInt(data.isv1 || 0, 10) === 1 ? 1 : 0;
        var dataFlagISV2 = parseInt(data.isv2 || 0, 10) === 1 ? 1 : 0;

        if (dataGravaISV && dataFlagISV1 === 0 && dataFlagISV2 === 0) dataFlagISV1 = 1;

        if ($('#isv1_flag_' + row).length) $('#isv1_flag_' + row).val(dataFlagISV1);
        if ($('#isv2_flag_' + row).length) $('#isv2_flag_' + row).val(dataFlagISV2);
        if ($('#valor_isv_' + row).length) $('#valor_isv_' + row).val('0.00');
        if ($('#valor_isv1_' + row).length) $('#valor_isv1_' + row).val('0.00');

        if (typeof actualizarTextoProducto === 'function') {
            actualizarTextoProducto(row, data.nombre || '', data.medida || '');
        }

        await recalcISVForRow(row);
        calculateTotalFacturas();
        asegurarFilaVaciaFinalFactura();

        if (row > 0) $('#invoice-form #invoiceItem #icon-search-bar_' + (row - 1)).hide();
        $('#invoice-form #invoiceItem #icon-search-bar_' + row).hide();
        $('#modal_buscar_productos_facturacion').modal('hide');
    }

    $(document)
        .off('click.fmProductoSelect', '#productosFacturaListado .fm-product-select')
        .on('click.fmProductoSelect', '#productosFacturaListado .fm-product-select', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var data = fmGetRecord(this, 'productosFactura');
            if (data) fmSeleccionarProductoFactura(data);
        });

    /* =====================================================
       Cotizaciones: quitar handler DataTable y conservar flujo
       ===================================================== */

    $(document).off('click', '#DatatableBusquedaCotizaciones button.load_quote');
    $(document).off('click', '#DatatableBusquedaCotizaciones button.print_cotizaciones');

    function fmCargarCotizacion(row, $btn) {
        if (!row || !row.cotizacion_id) return;

        var originalHtml = $btn.html();
        $btn.prop('disabled', true).html("<span class='spinner-border spinner-border-sm'></span>");

        $.ajax({
            type:'POST',
            url:'<?php echo SERVERURL; ?>core/cotizacion/getCotizacionParaFactura.php',
            data:{cotizacion_id:row.cotizacion_id},
            dataType:'json'
        }).done(function(res){
            if(!res || res.ok!==true){
                showNotify('error','Error',(res&&res.msg)?res.msg:'No se pudo cargar la cotización');
                return;
            }

            var h=res.header||{};
            var d=Array.isArray(res.detalle)?res.detalle:[];
            var today=new Date().toISOString().slice(0,10);
            var $tbody=$('#invoiceItem tbody');
            $tbody.hide();

            if(typeof limpiarTablaFacturaDetalles==='function') limpiarTablaFacturaDetalles(0);

            $('#invoice-form #facturas_id').val('');
            $('#cliente_id').val(h.clientes_id||'');
            $('#cliente').val(h.cliente_nombre||'');
            $('#colaborador_id').val(h.colaboradores_id||'');
            $('#colaborador').val(h.colaborador_nombre||'');
            $('#notesBill').val(h.notas||'');
            $('#fecha').val(h.fecha||today);
            $('#fecha_dolar').val(h.fecha_dolar||today);

            if(typeof setTipoFactura==='function'){
                setTipoFactura(h.tipo_factura==1?'contado':'credito');
            }else{
                $('#facturas_activo').val(h.tipo_factura==1?1:0);
                try{
                    var contado=(h.tipo_factura==1);
                    $('#btn-tipo-contado').toggleClass('active',contado).toggleClass('btn-primary',contado).toggleClass('btn-outline-primary',!contado);
                    $('#btn-tipo-credito').toggleClass('active',!contado).toggleClass('btn-primary',!contado).toggleClass('btn-outline-primary',contado);
                }catch(_){}
            }

            $('#rtn-customers-bill').text(h.cliente_rtn?('RTN: '+h.cliente_rtn):'');
            $('#client-customers-bill').text(h.cliente_nombre?('Cliente: '+h.cliente_nombre):'');
            $('#vendedor-customers-bill').text(h.colaborador_nombre?('Vendedor: '+h.colaborador_nombre):'');

            if(typeof addRowFacturas==='function' && d.length>1){
                for(var k=1;k<d.length;k++) addRowFacturas();
            }

            for(var i=0;i<d.length;i++){
                $('#facturas_detalle_id_'+i).val('');
                $('#bar-code-id_'+i).val(d[i].barCode||'');
                $('#productos_id_'+i).val(d[i].productos_id||'');
                $('#productName_'+i).val(d[i].producto||'');
                $('#productName_text_'+i).text(d[i].producto||'Descripción del Producto');
                $('#quantity_'+i).val(d[i].cantidad||0);
                $('#price_'+i).val(d[i].precio||0);
                $('#precio_real_'+i).val(d[i].precio||0);
                $('#isv_'+i).val(d[i].isv_venta||0);
                $('#valor_isv_'+i).val(d[i].isv_valor||0);
                $('#cantidad_mayoreo_'+i).val(d[i].cantidad_mayoreo||0);
                $('#precio_mayoreo_'+i).val(d[i].precio_mayoreo||0);
                $('#bodega_'+i).val(d[i].almacen_id||'');
                $('#medida_'+i).val(d[i].medida||'');
                $('#medida_text_'+i).text(d[i].medida||'Medida');
                $('#discount_'+i).val(d[i].descuento||0);
            }

            if(res.totales){
                $('#subTotalImporte').val(res.totales.subtotal||0);
                $('#taxDescuento').val(res.totales.descuento||0);
                $('#taxAmount').val(res.totales.isv||0);
                $('#totalAftertax').val(res.totales.total||0);
            }

            if(typeof calculateTotalFacturas==='function') calculateTotalFacturas();

            if(typeof addRowFacturas==='function'){
                addRowFacturas();
                var next=parseInt($('#bill_row').val(),10);
                if(!Number.isNaN(next)) $('#bar-code-id_'+next).focus();
            }

            $tbody.show();
            $('#modal_buscar_cotizaciones').modal('hide');
            showNotify('success','Cotización cargada','Se cargó la cotización en la factura');
        }).fail(function(){
            showNotify('error','Error','Falló la petición al servidor');
        }).always(function(){
            $btn.prop('disabled',false).html(originalHtml);
        });
    }

    $(document)
        .off('click.fmQuoteLoad', '#cotizacionesListado .load_quote')
        .on('click.fmQuoteLoad', '#cotizacionesListado .load_quote', function(e){
            e.preventDefault();
            var row=fmGetRecord(this,'cotizaciones');
            if(row) fmCargarCotizacion(row,$(this));
        });

    $(document)
        .off('click.fmQuotePrint', '#cotizacionesListado .print_cotizaciones')
        .on('click.fmQuotePrint', '#cotizacionesListado .print_cotizaciones', function(e){
            e.preventDefault();
            var row=fmGetRecord(this,'cotizaciones');
            if(row && typeof printQuote==='function') printQuote(row.cotizacion_id);
        });

    /* =====================================================
       Borradores
       ===================================================== */

    $(document)
        .off('click.fmDraftContinue', '#borradoresFacturaListado .pay')
        .on('click.fmDraftContinue', '#borradoresFacturaListado .pay', function(e){
            e.preventDefault();
            var row=fmGetRecord(this,'borradoresFactura');
            if(row&&row.facturas_id){
                window.cargarFacturaEnFormulario(row.facturas_id,{modo:'borrador',cerrarModal:true,notificar:true});
            }
        });

    $(document)
        .off('click.fmDraftDelete', '#borradoresFacturaListado .eliminar')
        .on('click.fmDraftDelete', '#borradoresFacturaListado .eliminar', function(e){
            e.preventDefault();
            var row=fmGetRecord(this,'borradoresFactura');
            if(row&&row.facturas_id) deleteBillDraft(row.facturas_id);
        });

    /* =====================================================
       Cuentas por cobrar
       ===================================================== */

    $(document)
        .off('click.fmCxcAbono', '#cxcFacturaListado .table_abono')
        .on('click.fmCxcAbono', '#cxcFacturaListado .table_abono', function(e){
            e.preventDefault();
            var data=fmGetRecord(this,'cxcFactura');
            if(!data)return;
            if(parseInt(data.estado||0,10)===2 || fmNumber(data.saldo)<=0){
                showNotify('error','Error','No puede realizar esta acción a las facturas canceladas.');
                return;
            }
            REFRESCAR_CXC_AL_CERRAR_PAGO=true;
            pago(data.facturas_id,2,'cxc');
        });

    $(document)
        .off('click.fmCxcVerAbonos', '#cxcFacturaListado .abono_factura')
        .on('click.fmCxcVerAbonos', '#cxcFacturaListado .abono_factura', function(e){
            e.preventDefault();
            var data=fmGetRecord(this,'cxcFactura');
            if(!data)return;
            $('#ver_abono_cxc').modal('show');
            $('#formulario_ver_abono_cxc #abono_facturas_id').val(data.facturas_id);
            listar_AbonosCXC();
        });

    $(document)
        .off('click.fmCxcFactura', '#cxcFacturaListado .print_factura')
        .on('click.fmCxcFactura', '#cxcFacturaListado .print_factura', function(e){
            e.preventDefault();
            var data=fmGetRecord(this,'cxcFactura');
            if(data) printBill(data.facturas_id);
        });

    /* =====================================================
       Facturas emitidas
       ===================================================== */

    $(document)
        .off('click.fmBillMail', '#facturasEmitidasListado .email_factura')
        .on('click.fmBillMail', '#facturasEmitidasListado .email_factura', function(e){
            e.preventDefault();
            var data=fmGetRecord(this,'facturasEmitidas');
            if(data) mailBill(data.facturas_id);
        });

    $(document)
        .off('click.fmBillPrint', '#facturasEmitidasListado .print_factura')
        .on('click.fmBillPrint', '#facturasEmitidasListado .print_factura', function(e){
            e.preventDefault();
            var data=fmGetRecord(this,'facturasEmitidas');
            if(data) printBill(data.facturas_id);
        });

    $(document)
        .off('click.fmBillReceipt', '#facturasEmitidasListado .print_comprobante')
        .on('click.fmBillReceipt', '#facturasEmitidasListado .print_comprobante', function(e){
            e.preventDefault();
            var data=fmGetRecord(this,'facturasEmitidas');
            if(!data)return;
            window.open('<?php echo SERVERURL; ?>core/generaComprobante.php?facturas_id='+encodeURIComponent(data.facturas_id));
        });

    $(document)
        .off('click.fmBillNC', '#facturasEmitidasListado .nota_credito_factura')
        .on('click.fmBillNC', '#facturasEmitidasListado .nota_credito_factura', function(e){
            e.preventDefault();
            var data=fmGetRecord(this,'facturasEmitidas');
            if(!data||!data.facturas_id)return;
            if(window.IZZYNotaCredito && typeof window.IZZYNotaCredito.abrir==='function'){
                window.IZZYNotaCredito.abrir(data.facturas_id);
            }else{
                showNotify('error','Nota de Crédito','No está cargado el módulo de Nota de Crédito.');
            }
        });


    /* =====================================================
       Facturas emitidas: cambios autorizados y auditados
       ===================================================== */
    function asegurarEstilosCambiosFactura(){
        if($('#izzyCambiosFacturaStyles').length) return;
        $('head').append('<style id="izzyCambiosFacturaStyles">'+
            '.izzy-change-modal .modal-content{border:0;border-radius:16px;overflow:hidden;box-shadow:0 18px 55px rgba(0,0,0,.22)}'+
            '.izzy-change-modal .modal-header{background:#16354f;color:#fff;border-bottom:3px solid #20c997;padding:16px 20px}'+
            '.izzy-change-modal .modal-title{font-weight:700}.izzy-change-modal .close{color:#fff;opacity:.9;text-shadow:none}'+
            '.izzy-invoice-summary{display:grid;grid-template-columns:1fr 1.35fr;gap:10px;margin-bottom:18px}'+
            '.izzy-summary-item{border:1px solid #dce4ea;border-radius:10px;padding:10px 12px;background:#f8fafc}'+
            '.izzy-summary-item span{display:block;color:#6c7a86;font-size:12px;font-weight:700;text-transform:uppercase;margin-bottom:3px}'+
            '.izzy-summary-item strong{display:block;color:#16354f;font-size:14px;word-break:break-word}'+
            '.izzy-empty-comment{background:#fff8e1!important;color:#856404!important;font-style:italic}'+
            '.izzy-client-result{border:1px solid #dde5eb;border-radius:10px;padding:10px 12px;margin-bottom:8px;cursor:pointer;transition:.15s;background:#fff}'+
            '.izzy-client-result:hover{border-color:#209ebb;box-shadow:0 4px 12px rgba(32,158,187,.12);transform:translateY(-1px)}'+
            '.izzy-client-result strong{display:block;color:#16354f}.izzy-client-result small{color:#6c757d}'+
            '.izzy-client-selected{border:2px solid #20c997;background:#f1fffb}'+
            '.izzy-warning-box{border-left:4px solid #f0ad4e;background:#fff8e8;padding:11px 13px;border-radius:8px;font-size:13px}'+
            '@media(max-width:767px){.izzy-invoice-summary{grid-template-columns:1fr}.izzy-change-modal .modal-dialog{margin:.5rem}.izzy-change-modal .modal-body{padding:15px}}'+
        '</style>');
    }

    function facturaNumeroCompleto(data, resp){
        return (data && (data.numero||data.numero_factura||data.factura)) || (resp && resp.numero) || (data && data.facturas_id) || '—';
    }

    function asegurarModalComentarioFactura(){
        if($('#modalEditarComentarioFactura').length) return;
        asegurarEstilosCambiosFactura();
        $(ambito.raiz).append(
          '<div class="modal fade izzy-change-modal" id="modalEditarComentarioFactura" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static" data-keyboard="false">'+
           '<div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">'+
            '<div class="modal-header"><h5 class="modal-title"><i class="fas fa-comment-dots mr-2"></i>Editar comentario de factura</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>'+
            '<div class="modal-body"><input type="hidden" id="comentarioFacturaId">'+
             '<div class="izzy-invoice-summary"><div class="izzy-summary-item"><span>Factura</span><strong id="comentarioFacturaNumero">—</strong></div><div class="izzy-summary-item"><span>Cliente</span><strong id="comentarioFacturaCliente">—</strong><small id="comentarioFacturaRtn"></small></div><div class="izzy-summary-item"><span>Fecha</span><strong id="comentarioFacturaFecha">—</strong></div><div class="izzy-summary-item"><span>Tipo</span><strong id="comentarioFacturaTipo">—</strong></div></div>'+
             '<div class="form-group"><label class="font-weight-bold">Comentario actual</label><textarea class="form-control" id="comentarioFacturaActual" rows="3" readonly></textarea><small class="form-text text-muted">El comentario anterior se conservará en la auditoría.</small></div>'+
             '<div class="form-group"><label class="font-weight-bold">Nuevo comentario <span class="text-danger">*</span></label><textarea class="form-control" id="comentarioFacturaNuevo" rows="4" maxlength="2000" placeholder="Escriba el nuevo comentario"></textarea></div>'+
             '<div class="form-group mb-0"><label class="font-weight-bold">Motivo del cambio <span class="text-danger">*</span></label><textarea class="form-control" id="comentarioFacturaMotivo" rows="2" maxlength="500" placeholder="Indique por qué se realiza el cambio"></textarea></div>'+
            '</div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-1"></i>Cancelar</button><button type="button" class="btn btn-primary" id="btnAutorizarComentarioFactura"><i class="fas fa-save mr-1"></i>Guardar cambio</button></div>'+
           '</div></div></div>');
    }

    function cargarComentarioFacturaParaEditar(data){
        asegurarModalComentarioFactura();
        $.ajax({type:'POST',url:'<?php echo SERVERURL; ?>ajax/editarComentarioFacturaAjax.php',dataType:'json',data:{accion:'consultar',facturas_id:data.facturas_id}})
        .done(function(resp){
            if(!resp||resp.ok!==true){showNotify('error','Comentario',(resp&&resp.mensaje)?resp.mensaje:'No se pudo cargar la factura.');return;}
            var actual=$.trim(resp.comentario_actual||'');
            $('#comentarioFacturaId').val(resp.facturas_id);
            $('#comentarioFacturaNumero').text(facturaNumeroCompleto(data,resp));
            $('#comentarioFacturaCliente').text(resp.cliente||data.cliente||'—');
            $('#comentarioFacturaRtn').text(resp.rtn ? ('RTN: '+resp.rtn) : 'RTN: No registrado');
            $('#comentarioFacturaFecha').text(data.fecha||'—');
            $('#comentarioFacturaTipo').text(data.tipo_documento||'—');
            $('#comentarioFacturaActual').val(actual||'Sin comentario registrado').toggleClass('izzy-empty-comment',!actual);
            $('#comentarioFacturaNuevo').val(''); $('#comentarioFacturaMotivo').val('');
            $('#modalEditarComentarioFactura').modal({show:true,backdrop:'static',keyboard:false});
            $('#modalEditarComentarioFactura').one('shown.bs.modal',function(){$('#comentarioFacturaNuevo').trigger('focus');});
        }).fail(function(xhr){showNotify('error','Comentario','No se pudo cargar la información de la factura.');});
    }

    $(document).off('click.fmBillComment','#facturasEmitidasListado .editar_comentario_factura').on('click.fmBillComment','#facturasEmitidasListado .editar_comentario_factura',function(e){
        e.preventDefault(); var data=fmGetRecord(this,'facturasEmitidas');
        if(!data||!data.facturas_id){showNotify('error','Error','No se pudo obtener la factura seleccionada.');return;}
        if(typeof validarAdminSistema!=='function'){showNotify('error','Validación no disponible','No está cargada la autorización administrativa.');return;}
        var numero=facturaNumeroCompleto(data);
        validarAdminSistema(function(ok){if(ok===true)cargarComentarioFacturaParaEditar(data);},{mensaje:'Para modificar el comentario debe validar un administrador.',modulo:'Facturación',accion:'Editar comentario de factura',referencia_id:data.facturas_id,referencia_texto:numero,motivo:'Autorización para modificar comentario de factura emitida'});
    });

    $(document).off('click.fmBillCommentSave','#btnAutorizarComentarioFactura').on('click.fmBillCommentSave','#btnAutorizarComentarioFactura',function(){
        var id=parseInt($('#comentarioFacturaId').val()||0,10), actual=$.trim($('#comentarioFacturaActual').val()||''), nuevo=$.trim($('#comentarioFacturaNuevo').val()||''), motivo=$.trim($('#comentarioFacturaMotivo').val()||'');
        if(actual==='Sin comentario registrado')actual='';
        if(!nuevo){showNotify('warning','Comentario requerido','Debe escribir el nuevo comentario.');$('#comentarioFacturaNuevo').focus();return;}
        if(actual===nuevo){showNotify('warning','Sin cambios','El nuevo comentario es igual al comentario actual.');return;}
        if(!motivo){showNotify('warning','Motivo requerido','Debe indicar el motivo del cambio.');$('#comentarioFacturaMotivo').focus();return;}
        var $b=$(this).prop('disabled',true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Guardando...');
        $.ajax({type:'POST',url:'<?php echo SERVERURL; ?>ajax/editarComentarioFacturaAjax.php',dataType:'json',data:{accion:'actualizar',facturas_id:id,comentario_nuevo:nuevo,motivo:motivo}}).done(function(r){if(r&&r.ok){$('#modalEditarComentarioFactura').modal('hide');showNotify('success','Comentario actualizado',r.mensaje||'Cambio guardado y auditado.');if(typeof listar_busqueda_bill==='function')listar_busqueda_bill();}else showNotify('error','No se pudo guardar',(r&&r.mensaje)||'No se pudo actualizar.');}).fail(function(){showNotify('error','Error','No se pudo procesar el cambio.');}).always(function(){$b.prop('disabled',false).html('<i class="fas fa-save mr-1"></i>Guardar cambio');});
    });

    /* Cambio autorizado de cliente */
    var izzyClientesCambio=[];
    function asegurarModalClienteFactura(){
        if($('#modalCambiarClienteFactura').length)return; asegurarEstilosCambiosFactura();
        $(ambito.raiz).append('<div class="modal fade izzy-change-modal" id="modalCambiarClienteFactura" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">'+
        '<div class="modal-header"><h5 class="modal-title"><i class="fas fa-user-edit mr-2"></i>Cambiar cliente de factura</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div><div class="modal-body"><input type="hidden" id="cambioClienteFacturaId"><input type="hidden" id="cambioClienteNuevoId">'+
        '<div class="izzy-invoice-summary"><div class="izzy-summary-item"><span>Factura</span><strong id="cambioClienteFacturaNumero">—</strong></div><div class="izzy-summary-item"><span>Cliente actual</span><strong id="cambioClienteActual">—</strong><small id="cambioClienteActualRtn"></small></div></div>'+
        '<div class="izzy-warning-box mb-3"><strong>Importante:</strong> esta opción únicamente corrige el cliente asociado. No modifica productos, cantidades, precios, impuestos, descuentos ni totales. Para corregir esos datos debe anular la factura o realizar la Nota de Crédito correspondiente.</div>'+
        '<div class="form-group"><label class="font-weight-bold">Buscar nuevo cliente <span class="text-danger">*</span></label><input type="text" class="form-control" id="buscarClienteCambioFactura" placeholder="Buscar por nombre o RTN" autocomplete="off"></div><div id="resultadosClienteCambioFactura" style="max-height:230px;overflow:auto"></div>'+
        '<div class="form-group mt-3 mb-0"><label class="font-weight-bold">Motivo del cambio <span class="text-danger">*</span></label><textarea class="form-control" id="motivoClienteCambioFactura" rows="2" maxlength="500" placeholder="Indique por qué se corrige el cliente"></textarea></div></div>'+ 
        '<div class="modal-footer"><button class="btn btn-secondary" data-dismiss="modal"><i class="fas fa-times mr-1"></i>Cancelar</button><button class="btn btn-primary" id="btnGuardarClienteFactura"><i class="fas fa-save mr-1"></i>Guardar cambio</button></div></div></div></div>');
    }
    function renderClientesCambio(q){
        q=fmNormalize(q||''); var arr=izzyClientesCambio.filter(function(c){return !q||fmNormalize((c.cliente||'')+' '+(c.rtn||'')).indexOf(q)!==-1;}).slice(0,30);
        $('#resultadosClienteCambioFactura').html(arr.length?arr.map(function(c){return '<div class="izzy-client-result" data-id="'+fmEscape(c.clientes_id)+'" data-name="'+fmEscape(c.cliente||'')+'" data-rtn="'+fmEscape(c.rtn||'')+'"><strong>'+fmEscape(c.cliente||'Sin nombre')+'</strong><small>RTN: '+fmEscape(c.rtn||'No registrado')+'</small></div>';}).join(''):'<div class="text-muted text-center py-3">No se encontraron clientes.</div>');
    }
    function abrirCambioCliente(data){
        asegurarModalClienteFactura();
        $('#cambioClienteFacturaId').val(data.facturas_id); $('#cambioClienteNuevoId').val(''); $('#cambioClienteFacturaNumero').text(facturaNumeroCompleto(data)); $('#buscarClienteCambioFactura,#motivoClienteCambioFactura').val('');
        $.when(
            $.ajax({type:'POST',url:'<?php echo SERVERURL; ?>ajax/editarComentarioFacturaAjax.php',dataType:'json',data:{accion:'consultar',facturas_id:data.facturas_id}}),
            $.ajax({type:'POST',url:'<?php echo SERVERURL; ?>core/llenarDataTableClientes.php',dataType:'json'})
        ).done(function(facturaResp,clientesResp){
            var f=facturaResp[0]||{}, r=clientesResp[0]||{};
            if(!f.ok){showNotify('error','Factura',f.mensaje||'No se pudo cargar la factura.');return;}
            $('#cambioClienteActual').text(f.cliente||data.cliente||'—'); $('#cambioClienteActualRtn').text(f.rtn?('RTN: '+f.rtn):'RTN: No registrado');
            izzyClientesCambio=Array.isArray(r.data)?r.data:[]; renderClientesCambio('');
            $('#modalCambiarClienteFactura').modal({show:true,backdrop:'static',keyboard:false}); $('#modalCambiarClienteFactura').one('shown.bs.modal',function(){$('#buscarClienteCambioFactura').focus();});
        }).fail(function(){showNotify('error','Clientes','No se pudo cargar la información necesaria para el cambio.');});
    }
    $(document).off('input.fmClientChange','#buscarClienteCambioFactura').on('input.fmClientChange','#buscarClienteCambioFactura',function(){renderClientesCambio($(this).val());});
    $(document).off('click.fmClientPick','.izzy-client-result').on('click.fmClientPick','.izzy-client-result',function(){$('.izzy-client-result').removeClass('izzy-client-selected');$(this).addClass('izzy-client-selected');$('#cambioClienteNuevoId').val($(this).data('id'));});
    $(document).off('click.fmBillClient','#facturasEmitidasListado .cambiar_cliente_factura').on('click.fmBillClient','#facturasEmitidasListado .cambiar_cliente_factura',function(e){e.preventDefault();var data=fmGetRecord(this,'facturasEmitidas');if(!data||!data.facturas_id)return;if(typeof validarAdminSistema!=='function'){showNotify('error','Validación no disponible','No está cargada la autorización administrativa.');return;}var n=facturaNumeroCompleto(data);validarAdminSistema(function(ok){if(ok===true)abrirCambioCliente(data);},{mensaje:'Para cambiar el cliente de una factura emitida debe validar un administrador.',modulo:'Facturación',accion:'Cambiar cliente de factura',referencia_id:data.facturas_id,referencia_texto:n,motivo:'Autorización para corregir cliente asociado a factura emitida'});});
    $(document).off('click.fmBillClientSave','#btnGuardarClienteFactura').on('click.fmBillClientSave','#btnGuardarClienteFactura',function(){var id=parseInt($('#cambioClienteFacturaId').val()||0,10),cid=parseInt($('#cambioClienteNuevoId').val()||0,10),motivo=$.trim($('#motivoClienteCambioFactura').val()||'');if(!cid){showNotify('warning','Cliente requerido','Seleccione el nuevo cliente.');$('#buscarClienteCambioFactura').focus();return;}if(!motivo){showNotify('warning','Motivo requerido','Debe indicar el motivo del cambio.');$('#motivoClienteCambioFactura').focus();return;}var $b=$(this).prop('disabled',true).html('<i class="fas fa-spinner fa-spin mr-1"></i>Guardando...');$.ajax({type:'POST',url:'<?php echo SERVERURL; ?>ajax/editarComentarioFacturaAjax.php',dataType:'json',data:{accion:'actualizar_cliente',facturas_id:id,clientes_id_nuevo:cid,motivo:motivo}}).done(function(r){if(r&&r.ok){$('#modalCambiarClienteFactura').modal('hide');showNotify('success','Cliente actualizado',r.mensaje||'Cliente corregido y auditado.');if(typeof listar_busqueda_bill==='function')listar_busqueda_bill();}else showNotify('error','No se pudo guardar',(r&&r.mensaje)||'No se pudo cambiar el cliente.');}).fail(function(){showNotify('error','Error','No se pudo procesar el cambio de cliente.');}).always(function(){$b.prop('disabled',false).html('<i class="fas fa-save mr-1"></i>Guardar cambio');});});

    $(document)
        .off('click.fmBillCancel', '#facturasEmitidasListado .cancelar_factura')
        .on('click.fmBillCancel', '#facturasEmitidasListado .cancelar_factura', function(e){
            e.preventDefault();
            var data=fmGetRecord(this,'facturasEmitidas');
            if(!data||!data.facturas_id){
                showNotify('error','Error','No se pudo obtener la factura seleccionada');
                return;
            }
            if(typeof validarAdminSistema!=='function'){
                showNotify('error','Validación no disponible','No está cargado el JS de autenticación administrativa.');
                return;
            }
            var facturaId=data.facturas_id;
            var numero=data.number||data.numero||data.factura||data.numero_factura||facturaId;
            validarAdminSistema(function(permitido){
                if(permitido===true){
                    anularFacturas(facturaId,{permitir_regenerar:true,origen:'facturacion'});
                }
            },{
                mensaje:'Para anular esta factura debe validar un administrador.',
                modulo:'Facturación',
                accion:'Anular factura',
                referencia_id:facturaId,
                referencia_texto:numero,
                motivo:'Validación requerida para anular factura desde facturación'
            });
        });

    /* =====================================================
       Retiros: reintegro
       ===================================================== */

    $(document)
        .off('click.fmRetiroReintegrar', '#dataTableDetalleRetirosCaja .btn-reintegrar-retiro')
        .on('click.fmRetiroReintegrar', '#dataTableDetalleRetirosCaja .btn-reintegrar-retiro', function(e){
            e.preventDefault();
            abrirModalReintegroRetiroCaja(
                $(this).data('caja-retiros-id'),
                $(this).data('apertura-id'),
                $(this).data('monto')
            );
        });

    /* =====================================================
       Botones de toolbar
       ===================================================== */

    $('#btnActualizarClientesFm').off('click.fm').on('click.fm', listar_clientes_factura_buscar);
    $('#btnNuevoClienteFm').off('click.fm').on('click.fm', function(){ modal_clientes(); });
    $('#btnActualizarColaboradoresFm').off('click.fm').on('click.fm', listar_colaboradores_buscar_factura);
    $('#btnNuevoColaboradorFm').off('click.fm').on('click.fm', function(){ modal_colaboradores(); });
    $('#btnActualizarProductosFm').off('click.fm').on('click.fm', listar_productos_factura_buscar);
    $('#btnNuevoProductoFm').off('click.fm').on('click.fm', function(){ modal_productos(); });
    $('#btnActualizarCotizacionesFm').off('click.fm').on('click.fm', listar_busqueda_cotizaciones);
    $('#btnActualizarCxcFm').off('click.fm').on('click.fm', listar_busqueda_cuentas_por_cobrar_clientes);
    $('#btnActualizarBorradoresFm').off('click.fm').on('click.fm', listar_busqueda_bill_draf);

    function fmAsegurarBotonesExportacionFacturacion() {
        var $cotizacionesToolbar = $('#btnActualizarCotizacionesFm').parent();
        if ($cotizacionesToolbar.length) {
            if (!$('#btnExcelCotizacionesFm').length) {
                $cotizacionesToolbar.append(
                    '<button type="button" class="btn btn-success ocultar" id="btnExcelCotizacionesFm">' +
                        '<i class="fas fa-file-excel mr-1"></i> Excel' +
                    '</button>'
                );
            }
            if (!$('#btnPdfCotizacionesFm').length) {
                $cotizacionesToolbar.append(
                    '<button type="button" class="btn btn-danger ocultar" id="btnPdfCotizacionesFm">' +
                        '<i class="fas fa-file-pdf mr-1"></i> PDF' +
                    '</button>'
                );
            }
        }

        var $borradoresToolbar = $('#btnActualizarBorradoresFm').parent();
        if ($borradoresToolbar.length) {
            if (!$('#btnExcelBorradoresFm').length) {
                $borradoresToolbar.append(
                    '<button type="button" class="btn btn-success ocultar" id="btnExcelBorradoresFm">' +
                        '<i class="fas fa-file-excel mr-1"></i> Excel' +
                    '</button>'
                );
            }
            if (!$('#btnPdfBorradoresFm').length) {
                $borradoresToolbar.append(
                    '<button type="button" class="btn btn-danger ocultar" id="btnPdfBorradoresFm">' +
                        '<i class="fas fa-file-pdf mr-1"></i> PDF' +
                    '</button>'
                );
            }
        }

        if (typeof getPermisosTipoUsuarioAccesosTable === 'function' &&
            typeof getPrivilegioTipoUsuario === 'function') {
            try {
                getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());
            } catch (e) {}
        }
    }

    fmAsegurarBotonesExportacionFacturacion();
    $('#btnActualizarFacturasFm').off('click.fm').on('click.fm', listar_busqueda_bill);
    $('#btnActualizarCajaFactura').off('click.fm').on('click.fm', cargarCajaFactura);
    $('#btnActualizarRetirosDetalleFm').off('click.fm').on('click.fm', refrescarDetalleRetirosCaja);
    $('#btnActualizarGananciaDetalleFm').off('click.fm').on('click.fm', refrescarDesgloseGananciaCaja);

    /* =====================================================
       Exportación Premium: mismo lenguaje visual de Usuarios
       ===================================================== */

    function fmDateFile() {
        return new Date().toISOString().slice(0,10);
    }

    function fmDownloadBlob(blob, fileName) {
        var a=document.createElement('a');
        var url=URL.createObjectURL(blob);
        a.href=url;
        a.download=fileName;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.setTimeout(function(){URL.revokeObjectURL(url);},1000);
    }

    function fmXmlEscape(value) {
        return String(value===null||value===undefined?'':value)
            .replace(/&/g,'&amp;')
            .replace(/</g,'&lt;')
            .replace(/>/g,'&gt;')
            .replace(/"/g,'&quot;')
            .replace(/'/g,'&apos;');
    }

    function fmExcelCol(index) {
        var name='';
        var n=index+1;
        while(n>0){
            var mod=(n-1)%26;
            name=String.fromCharCode(65+mod)+name;
            n=Math.floor((n-1)/26);
        }
        return name;
    }

    function fmExcelCell(ref,value,styleId,numeric) {
        if(numeric){
            var n=Number(value);
            if(!isNaN(n)){
                return '<c r="'+ref+'" s="'+styleId+'"><v>'+n+'</v></c>';
            }
        }
        var raw=String(value===null||value===undefined?'':value);
        var preserve=/^\s|\s$/.test(raw)?' xml:space="preserve"':'';
        return '<c r="'+ref+'" s="'+styleId+'" t="inlineStr"><is><t'+preserve+'>'+fmXmlEscape(raw)+'</t></is></c>';
    }

    function fmExcelGenerate(state) {
        if(typeof JSZip==='undefined') return null;
        var cfg=state.exportConfig;
        if(!cfg)return null;
        var source=state.filtered.slice();
        var rows=source.map(cfg.row);
        var headers=cfg.headers.slice();
        var numeric=cfg.numeric||[];
        var summary=typeof cfg.summary==='function'?cfg.summary(source):[{label:'REGISTROS',value:source.length}];
        while(summary.length<3) summary.push({label:'',value:''});
        summary=summary.slice(0,3);

        var lastCol=fmExcelCol(headers.length-1);
        var headerRow=7;
        var firstData=8;
        var dataLastRow=headerRow+rows.length;
        var totalColumns=Array.isArray(cfg.columnTotals)?cfg.columnTotals.slice():[];
        var totalRow=totalColumns.length?firstData+rows.length:null;
        var lastRow=totalRow||Math.max(headerRow,dataLastRow);
        var sheetRows=[];

        sheetRows.push('<row r="1" ht="30" customHeight="1">'+fmExcelCell('A1','IZZY • '+cfg.title,1,false)+'</row>');
        sheetRows.push('<row r="2" ht="20" customHeight="1">'+fmExcelCell('A2',cfg.subtitle+' • Generado: '+new Date().toLocaleDateString('es-HN'),2,false)+'</row>');

        var summaryCols=[0,Math.floor(headers.length/3),Math.floor((headers.length*2)/3)];
        sheetRows.push('<row r="3" ht="18" customHeight="1">'+summary.map(function(s,i){
            return fmExcelCell(fmExcelCol(summaryCols[i])+'3',s.label||'',6,false);
        }).join('')+'</row>');
        sheetRows.push('<row r="4" ht="26" customHeight="1">'+summary.map(function(s,i){
            var esMoneda=!!s.money;
            var esNumero=!esMoneda && typeof s.value==='number';
            var valor=esMoneda?fmNumber(s.value):s.value;
            var estilo=esMoneda?7:11;
            return fmExcelCell(fmExcelCol(summaryCols[i])+'4',valor,estilo,esMoneda||esNumero);
        }).join('')+'</row>');
        sheetRows.push('<row r="5"></row>');
        sheetRows.push('<row r="6" ht="18" customHeight="1">'+fmExcelCell('A6','Detalle de registros filtrados',8,false)+'</row>');

        sheetRows.push('<row r="'+headerRow+'" ht="26" customHeight="1">'+headers.map(function(h,i){
            return fmExcelCell(fmExcelCol(i)+headerRow,h,3,false);
        }).join('')+'</row>');

        rows.forEach(function(row,rowIndex){
            var rr=firstData+rowIndex;
            var cells=row.map(function(v,colIndex){
                var isNum=numeric.indexOf(colIndex)!==-1;
                return fmExcelCell(fmExcelCol(colIndex)+rr,v,isNum?5:4,isNum);
            }).join('');
            sheetRows.push('<row r="'+rr+'" ht="22" customHeight="1">'+cells+'</row>');
        });

        if(totalRow){
            var totalsByColumn={};
            totalColumns.forEach(function(colIndex){
                totalsByColumn[colIndex]=rows.reduce(function(total,row){
                    return total+fmNumber(row[colIndex]);
                },0);
            });

            var totalCells=[];
            totalCells.push(fmExcelCell('A'+totalRow,'TOTALES GENERALES',9,false));
            totalColumns.forEach(function(colIndex){
                totalCells.push(fmExcelCell(fmExcelCol(colIndex)+totalRow,totalsByColumn[colIndex],10,true));
            });
            sheetRows.push('<row r="'+totalRow+'" ht="24" customHeight="1">'+totalCells.join('')+'</row>');
        }

        var cols='';
        for(var c=0;c<headers.length;c++){
            var width=Math.min(34,Math.max(14,String(headers[c]||'').length+7));
            if(c===1||c===2) width=Math.max(width,24);
            if(numeric.indexOf(c)!==-1) width=Math.max(width,20);
            cols+='<col min="'+(c+1)+'" max="'+(c+1)+'" width="'+width+'" customWidth="1"/>';
        }

        var merges=[
            '<mergeCell ref="A1:'+lastCol+'1"/>',
            '<mergeCell ref="A2:'+lastCol+'2"/>'
        ];
        var sheetXml='<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>'+
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'+
            '<dimension ref="A1:'+lastCol+lastRow+'"/>'+
            '<sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane ySplit="7" topLeftCell="A8" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A8" sqref="A8"/></sheetView></sheetViews>'+
            '<sheetFormatPr defaultRowHeight="15"/><cols>'+cols+'</cols><sheetData>'+sheetRows.join('')+'</sheetData>'+
            '<autoFilter ref="A'+headerRow+':'+lastCol+dataLastRow+'"/>'+
            '<mergeCells count="'+merges.length+'">'+merges.join('')+'</mergeCells>'+
            '<pageMargins left="0.25" right="0.25" top="0.5" bottom="0.5" header="0.2" footer="0.2"/>'+
            '<pageSetup orientation="landscape" paperSize="1" fitToWidth="1" fitToHeight="0"/>'+
            '</worksheet>';

        var stylesXml='<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>'+
            '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'+
            '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;L. &quot;#,##0.00"/></numFmts>'+
            '<fonts count="8">'+
                '<font><sz val="10"/><name val="Calibri"/><family val="2"/></font>'+
                '<font><b/><sz val="16"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'+
                '<font><sz val="9"/><color rgb="FF5E6C84"/><name val="Calibri"/></font>'+
                '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'+
                '<font><sz val="10"/><color rgb="FF172B4D"/><name val="Calibri"/></font>'+
                '<font><b/><sz val="8"/><color rgb="FF6B778C"/><name val="Calibri"/></font>'+
                '<font><b/><sz val="15"/><color rgb="FF172B4D"/><name val="Calibri"/></font>'+
                '<font><b/><sz val="10"/><color rgb="FF172B4D"/><name val="Calibri"/></font>'+
            '</fonts>'+
            '<fills count="5">'+
                '<fill><patternFill patternType="none"/></fill>'+
                '<fill><patternFill patternType="gray125"/></fill>'+
                '<fill><patternFill patternType="solid"><fgColor rgb="FF17324D"/><bgColor indexed="64"/></patternFill></fill>'+
                '<fill><patternFill patternType="solid"><fgColor rgb="FF0EA5A8"/><bgColor indexed="64"/></patternFill></fill>'+
                '<fill><patternFill patternType="solid"><fgColor rgb="FFF7F9FC"/><bgColor indexed="64"/></patternFill></fill>'+
            '</fills>'+
            '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFDDE3EA"/></left><right style="thin"><color rgb="FFDDE3EA"/></right><top style="thin"><color rgb="FFDDE3EA"/></top><bottom style="thin"><color rgb="FFDDE3EA"/></bottom><diagonal/></border></borders>'+
            '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'+
            '<cellXfs count="12">'+
                '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'+
                '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf>'+
                '<xf numFmtId="0" fontId="2" fillId="4" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf>'+
                '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'+
                '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'+
                '<xf numFmtId="164" fontId="4" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'+
                '<xf numFmtId="0" fontId="5" fillId="4" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'+
                '<xf numFmtId="164" fontId="6" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'+
                '<xf numFmtId="0" fontId="5" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf>'+
                '<xf numFmtId="0" fontId="7" fillId="4" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'+
                '<xf numFmtId="164" fontId="7" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'+
                '<xf numFmtId="0" fontId="6" fillId="4" borderId="1" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'+
            '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';

        var sheetName=(cfg.title||'Reporte').replace(/[\\\/\?\*\[\]:]/g,' ').substring(0,31)||'Reporte';
        var workbookXml='<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?>'+
            '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'+
            '<bookViews><workbookView activeTab="0"/></bookViews><sheets><sheet name="'+fmXmlEscape(sheetName)+'" sheetId="1" r:id="rId1"/></sheets></workbook>';

        var workbookRels='<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
        var rootRels='<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>';
        var contentTypes='<' + '?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';

        var zip=new JSZip();
        zip.file('[Content_Types].xml',contentTypes);
        zip.folder('_rels').file('.rels',rootRels);
        zip.folder('xl').file('workbook.xml',workbookXml);
        zip.folder('xl').file('styles.xml',(window.izzyExcelBordesEstilos ? window.izzyExcelBordesEstilos(stylesXml) : stylesXml));
        zip.folder('xl').folder('_rels').file('workbook.xml.rels',workbookRels);
        zip.folder('xl').folder('worksheets').file('sheet1.xml',(window.izzyExcelBordesHoja ? window.izzyExcelBordesHoja(sheetXml) : sheetXml));

        var opts={type:'blob',mimeType:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',compression:'DEFLATE'};
        if(typeof zip.generateAsync==='function') return zip.generateAsync(opts);
        if(typeof zip.generate==='function') return Promise.resolve(zip.generate(opts));
        return Promise.reject(new Error('JSZip no permite generar archivos XLSX.'));
    }

    function fmExportCsv(state) {
        var cfg=state.exportConfig;
        var rows=state.filtered.map(cfg.row);
        var csvRows=[cfg.headers].concat(rows);
        if(Array.isArray(cfg.columnTotals)&&cfg.columnTotals.length){
            var totalLine=new Array(cfg.headers.length).fill('');
            totalLine[0]='TOTALES GENERALES';
            cfg.columnTotals.forEach(function(colIndex){
                totalLine[colIndex]=rows.reduce(function(total,row){return total+fmNumber(row[colIndex]);},0).toFixed(2);
            });
            csvRows.push(totalLine);
        }
        var csv=csvRows.map(function(line){
            return line.map(function(v){return '"'+String(v===null||v===undefined?'':v).replace(/"/g,'""')+'"';}).join(',');
        }).join('\r\n');
        fmDownloadBlob(new Blob(['\ufeff'+csv],{type:'text/csv;charset=utf-8;'}),cfg.file+'_'+fmDateFile()+'.csv');
        showNotify('warning','Excel compatible','JSZip no está disponible; se generó CSV compatible con Excel.');
    }

    function fmExportExcel(key) {
        var state=fmState(key);
        if(!state||!state.exportConfig)return;
        if(!state.filtered.length){
            showNotify('warning','Sin datos','No hay registros para exportar.');
            return;
        }
        var promise=fmExcelGenerate(state);
        if(!promise){
            fmExportCsv(state);
            return;
        }
        promise.then(function(blob){
            fmDownloadBlob(blob,state.exportConfig.file+'_'+fmDateFile()+'.xlsx');
        }).catch(function(error){
            console.error('Error XLSX Facturación:',error);
            showNotify('error','Error al generar Excel','No se pudo generar el archivo Excel.');
        });
    }

    function fmGetLogo(callback) {
        if(FM.logoDataUrl){
            callback(FM.logoDataUrl);
            return;
        }

        function convert(source){
            source=String(source||'').trim();
            if(!source){callback(null);return;}
            if(source.indexOf('data:image/')===0){FM.logoDataUrl=source;callback(source);return;}
            var img=new Image();
            img.crossOrigin='Anonymous';
            img.onload=function(){
                try{
                    var canvas=document.createElement('canvas');
                    canvas.width=img.naturalWidth||img.width;
                    canvas.height=img.naturalHeight||img.height;
                    canvas.getContext('2d').drawImage(img,0,0);
                    FM.logoDataUrl=canvas.toDataURL('image/png');
                    callback(FM.logoDataUrl);
                }catch(e){callback(null);}
            };
            img.onerror=function(){callback(null);};
            img.src=source;
        }

        if(typeof imagen!=='undefined'&&imagen){
            convert(imagen);
            return;
        }

        $.ajax({type:'GET',url:'<?php echo SERVERURL;?>core/get_image.php',dataType:'text',timeout:15000})
            .done(convert)
            .fail(function(){callback(null);});
    }

    function fmPdfLogoPlate(logo) {
        if(!logo)return {text:'IZZY',fontSize:16,bold:true,color:'#FFFFFF',margin:[10,8,0,8]};
        return {
            table:{widths:['*'],body:[[{image:logo,fit:[62,36],alignment:'center',margin:[7,5,7,5],fillColor:'#FFFFFF'}]]},
            layout:{hLineColor:function(){return '#DDE3EA';},vLineColor:function(){return '#DDE3EA';},hLineWidth:function(){return .5;},vLineWidth:function(){return .5;},paddingLeft:function(){return 0;},paddingRight:function(){return 0;},paddingTop:function(){return 0;},paddingBottom:function(){return 0;}}
        };
    }

    function fmExportPdf(key) {
        var state=fmState(key);
        if(!state||!state.exportConfig)return;
        if(!state.filtered.length){
            showNotify('warning','Sin datos','No hay registros para exportar.');
            return;
        }
        if(typeof pdfMake==='undefined'){
            showNotify('error','PDF no disponible','No se encontró pdfMake.');
            return;
        }
        if(typeof abrirModalPdfPublico!=='function'){
            showNotify('error','Visor PDF no disponible','No se encontró el modal PDF público.');
            return;
        }

        fmGetLogo(function(logoData){
            var cfg=state.exportConfig;
            var source=state.filtered.slice();
            var rows=source.map(cfg.row);
            var summary=typeof cfg.summary==='function'?cfg.summary(source):[{label:'REGISTROS',value:source.length}];
            while(summary.length<3)summary.push({label:'',value:''});
            summary=summary.slice(0,3);
            var totalColumns=Array.isArray(cfg.columnTotals)?cfg.columnTotals.slice():[];
            var totalsByColumn={};
            totalColumns.forEach(function(colIndex){
                totalsByColumn[colIndex]=rows.reduce(function(total,row){
                    return total+fmNumber(row[colIndex]);
                },0);
            });

            var header={
                table:{widths:[100,'*',150],body:[[
                    {border:[false,false,false,false],fillColor:'#17324D',margin:[12,10,0,10],stack:[fmPdfLogoPlate(logoData)]},
                    {border:[false,false,false,false],fillColor:'#17324D',margin:[0,10,0,10],stack:[
                        {text:cfg.title,fontSize:15,bold:true,color:'#FFFFFF'},
                        {text:cfg.subtitle,fontSize:7.5,color:'#D8E5F0',margin:[0,2,0,0]}
                    ]},
                    {border:[false,false,false,false],fillColor:'#17324D',margin:[0,10,12,10],stack:[
                        {text:'REPORTE EJECUTIVO',fontSize:6.5,bold:true,color:'#72E2E5',alignment:'right'},
                        {text:new Date().toLocaleDateString('es-HN'),fontSize:9,bold:true,color:'#FFFFFF',alignment:'right',margin:[0,3,0,0]},
                        {text:source.length+' registro(s) filtrado(s)',fontSize:6.5,color:'#D8E5F0',alignment:'right',margin:[0,2,0,0]}
                    ]}
                ]]},
                layout:{hLineWidth:function(){return 0;},vLineWidth:function(){return 0;}},
                margin:[0,0,0,10]
            };

            var filters={
                table:{widths:['*'],body:[[{text:'Filtros aplicados: '+(typeof cfg.filters==='function'?cfg.filters():'Sin filtros adicionales')+' | Búsqueda: '+($(state.searchSelector).val()||'Sin búsqueda'),fontSize:6.8,color:'#52627A',margin:[10,7,10,7],fillColor:'#F7F9FC'}]]},
                layout:{hLineColor:function(){return '#DDE3EA';},vLineColor:function(){return '#DDE3EA';},hLineWidth:function(){return .6;},vLineWidth:function(){return .6;}},
                margin:[0,0,0,10]
            };

            var summaryBlock={
                table:{widths:['*','*','*'],body:[summary.map(function(s){
                    return {fillColor:'#F7F9FC',margin:[8,7,8,7],stack:[
                        {text:s.label||'',fontSize:6.3,bold:true,color:'#6B778C'},
                        {text:s.money?fmMoney(s.value):String(s.value===undefined?'':s.value),fontSize:12,bold:true,color:'#172B4D',margin:[0,2,0,0]}
                    ]};
                })]},
                layout:{hLineColor:function(){return '#DDE3EA';},vLineColor:function(){return '#DDE3EA';},hLineWidth:function(){return .6;},vLineWidth:function(){return .6;}},
                margin:[0,0,0,12]
            };

            var content=[];
            if(state.view==='miniatura'){
                function reportCard(row){
                    var fields=cfg.headers.map(function(h,idx){
                        var value=row[idx];
                        if((cfg.numeric||[]).indexOf(idx)!==-1)value=fmMoney(value);
                        return {text:h+': '+String(value===undefined?'':value),fontSize:7.2,color:'#42526E',margin:[0,2,0,0]};
                    });
                    return {table:{widths:['*'],body:[[{margin:[10,8,10,8],stack:fields}]]},layout:{hLineColor:function(){return '#DDE3EA';},vLineColor:function(){return '#DDE3EA';},hLineWidth:function(){return .7;},vLineWidth:function(){return .7;}}};
                }
                for(var i=0;i<rows.length;i+=2){
                    content.push({columns:[
                        {width:'*',stack:[reportCard(rows[i])]},
                        {width:10,text:''},
                        rows[i+1]?{width:'*',stack:[reportCard(rows[i+1])]}:{width:'*',text:''}
                    ],margin:[0,0,0,9]});
                }
                if(totalColumns.length){
                    content.push({
                        table:{widths:totalColumns.map(function(){return '*';}),body:[
                            totalColumns.map(function(colIndex){return {text:cfg.headers[colIndex],fontSize:6.3,bold:true,color:'#6B778C',fillColor:'#F7F9FC',margin:[7,5,7,2]};}),
                            totalColumns.map(function(colIndex){return {text:fmMoney(totalsByColumn[colIndex]),fontSize:9,bold:true,color:'#172B4D',fillColor:'#F7F9FC',alignment:'right',margin:[7,2,7,6]};})
                        ]},
                        layout:{hLineColor:function(){return '#DDE3EA';},vLineColor:function(){return '#DDE3EA';},hLineWidth:function(){return .6;},vLineWidth:function(){return .6;}},
                        margin:[0,3,0,0]
                    });
                }
            }else{
                var body=[cfg.headers.map(function(h){return {text:h,style:'th',fillColor:'#17324D'};})];
                rows.forEach(function(row,index){
                    var fill=index%2===0?'#FFFFFF':'#F7F9FC';
                    body.push(row.map(function(v,colIndex){
                        var isNum=(cfg.numeric||[]).indexOf(colIndex)!==-1;
                        return {text:isNum?fmMoney(v):String(v===undefined?'':v),fillColor:fill,alignment:isNum?'right':'left'};
                    }));
                });
                if(totalColumns.length){
                    var totalCells=[];
                    var firstTotalCol=Math.min.apply(null,totalColumns);
                    for(var tc=0;tc<cfg.headers.length;tc++){
                        if(tc===0){
                            totalCells.push({text:'TOTALES GENERALES',colSpan:firstTotalCol,bold:true,color:'#172B4D',fillColor:'#EAF4FC',alignment:'left'});
                        }else if(tc<firstTotalCol){
                            totalCells.push({});
                        }else if(totalColumns.indexOf(tc)!==-1){
                            totalCells.push({text:fmMoney(totalsByColumn[tc]),bold:true,color:'#172B4D',fillColor:'#EAF4FC',alignment:'right'});
                        }else{
                            totalCells.push({text:'',fillColor:'#EAF4FC'});
                        }
                    }
                    body.push(totalCells);
                }
                var widths=cfg.headers.map(function(h,idx){
                    if((cfg.numeric||[]).indexOf(idx)!==-1)return 65;
                    return idx===1||idx===2?'*':80;
                });
                content=[{table:{headerRows:1,widths:widths,body:body},layout:{
                    hLineColor:function(){return '#DDE3EA';},vLineColor:function(){return '#DDE3EA';},hLineWidth:function(){return .55;},vLineWidth:function(){return .55;},
                    paddingLeft:function(){return 4;},paddingRight:function(){return 4;},paddingTop:function(){return 5;},paddingBottom:function(){return 5;}
                }}];
            }

            var doc={
                pageSize:'LETTER',
                pageOrientation:'landscape',
                pageMargins:[28,28,28,34],
                header:function(){return {margin:[28,12,28,0],canvas:[{type:'line',x1:0,y1:0,x2:736,y2:0,lineWidth:2,lineColor:'#0EA5A8'}]};},
                footer:function(currentPage,pageCount){return {margin:[28,8,28,0],columns:[{text:'IZZY • Facturación',fontSize:7,color:'#7A869A'},{text:'Página '+currentPage+' de '+pageCount,fontSize:7,color:'#7A869A',alignment:'right'}]};},
                content:[header,filters,summaryBlock,{text:state.view==='miniatura'?'VISTA MINIATURA':'VISTA DETALLE',fontSize:7,bold:true,color:'#17324D',margin:[0,1,0,7]}].concat(content),
                styles:{th:{fontSize:6.2,bold:true,color:'#FFFFFF',alignment:'center'}},
                defaultStyle:{fontSize:7.7,color:'#253858'}
            };

            var pdf=pdfMake.createPdf(doc);
            var fileName=cfg.file+'_'+fmDateFile()+'.pdf';

            if(typeof pdf.getDataUrl==='function'){
                pdf.getDataUrl(function(url){abrirModalPdfPublico(url,cfg.title,fileName);});
            }else if(typeof pdf.getBase64==='function'){
                pdf.getBase64(function(base64){abrirModalPdfPublico('data:application/pdf;base64,'+base64,cfg.title,fileName);});
            }else{
                showNotify('error','PDF no disponible','La versión actual de pdfMake no permite previsualización compatible.');
            }
        });
    }

    $('#btnExcelCotizacionesFm').off('click.fm').on('click.fm',function(){fmExportExcel('cotizaciones');});
    $('#btnPdfCotizacionesFm').off('click.fm').on('click.fm',function(){fmExportPdf('cotizaciones');});
    $('#btnExcelBorradoresFm').off('click.fm').on('click.fm',function(){fmExportExcel('borradoresFactura');});
    $('#btnPdfBorradoresFm').off('click.fm').on('click.fm',function(){fmExportPdf('borradoresFactura');});
    $('#btnExcelCxcFm').off('click.fm').on('click.fm',function(){fmExportExcel('cxcFactura');});
    $('#btnPdfCxcFm').off('click.fm').on('click.fm',function(){fmExportPdf('cxcFactura');});
    $('#btnExcelFacturasFm').off('click.fm').on('click.fm',function(){fmExportExcel('facturasEmitidas');});
    $('#btnPdfFacturasFm').off('click.fm').on('click.fm',function(){fmExportPdf('facturasEmitidas');});
    $('#btnExcelCajaFacturaFm').off('click.fm').on('click.fm',function(){fmExportExcel('cajaFactura');});
    $('#btnPdfCajaFacturaFm').off('click.fm').on('click.fm',function(){fmExportPdf('cajaFactura');});
    $('#btnExcelRetirosDetalleFm').off('click.fm').on('click.fm',function(){fmExportExcel('retirosDetalle');});
    $('#btnPdfRetirosDetalleFm').off('click.fm').on('click.fm',function(){fmExportPdf('retirosDetalle');});
    $('#btnExcelGananciaDetalleFm').off('click.fm').on('click.fm',function(){fmExportExcel('gananciaDetalle');});
    $('#btnPdfGananciaDetalleFm').off('click.fm').on('click.fm',function(){fmExportPdf('gananciaDetalle');});

    /* =====================================================
       Cuadre del día: los antiguos <table> ahora son DIVs
       ===================================================== */

    renderTablaGastosCuadreDiaCajaFactura = function(gastos) {
        var $root=$('#cd_tabla_gastos');
        if(!$root.length)return;
        if(!gastos||!gastos.length){
            $root.html('<div class="fm-empty" style="min-height:90px;"><i class="fas fa-receipt"></i><span>No hay gastos/retiros registrados.</span></div>');
            return;
        }
        $root.html(gastos.map(function(item){
            return '<div class="fm-simple-row"><div class="fm-simple-row-copy"><strong>'+fmEscape(item.tipo||'—')+'</strong><small>'+fmEscape(item.cuenta||'—')+'</small></div><strong>'+fmMoney(item.monto)+'</strong></div>';
        }).join(''));
    };

    renderTablaInversionesCuadreDiaCajaFactura = function(inversiones,inversionReposicion) {
        var $root=$('#cd_tabla_inversiones');
        if(!$root.length)return;
        if(!inversiones||!inversiones.length){
            var msg=fmNumber(inversionReposicion)>0
                ? 'No hay inversión manual registrada. Se usa el costo de productos vendidos como inversión/reposición sugerida.'
                : 'No hay inversión/reposición registrada.';
            $root.html('<div class="fm-empty" style="min-height:90px;"><i class="fas fa-seedling"></i><span>'+fmEscape(msg)+'</span></div>');
            return;
        }
        $root.html(inversiones.map(function(item){
            return '<div class="fm-simple-row"><div class="fm-simple-row-copy"><strong>'+fmEscape(item.tipo||'—')+'</strong><small>'+fmEscape(item.cuenta||'—')+'</small></div><strong>'+fmMoney(item.monto)+'</strong></div>';
        }).join(''));
    };

    /* Exponer utilidades para diagnóstico / futuras reutilizaciones. */
    FM.render=fmRender;
    FM.setRows=fmSetRows;
    FM.getRecord=fmGetRecord;
    FM.exportExcel=fmExportExcel;
    FM.exportPdf=fmExportPdf;
})();

<?php require __DIR__.'/notaCredito.php'; ?>
<?php require __DIR__.'/facturas_ui_premium.js'; ?>
}, opciones => {
    const url = new URL(opciones.url, location.href);
    const ruta = url.pathname.split('/').pop();
    return lecturas.has(ruta)
        || (ruta === 'facturaMovil.php' && url.searchParams.get('getConfigFacturaMovil') === '1')
        || (ruta === 'editarComentarioFacturaAjax.php' && opciones.data?.accion === 'consultar');
});
})();
<?php require __DIR__.'/../../vistas/plantilla/js/pantalla-cliente-emisor.js'; ?>
