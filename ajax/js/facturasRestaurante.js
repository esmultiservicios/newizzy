// ==============================
// facturasRestaurante.js (FULL + edición + uploader imagen + editar MESAS/CLIENTES + selección/edición cliente + GESTIÓN DE COMBOS MEJORADA)
// ==============================
(function(){
  // Evitar error si algún plugin de bootstrap intenta usar selectpicker
  if (typeof window.jQuery !== "undefined" && !jQuery.fn.selectpicker) {
    jQuery.fn.selectpicker = function(){ return this; };
  }

  const cb = document.getElementById('promo-usa-horario');
  const hi = document.getElementById('promo-hora-inicio');
  const hf = document.getElementById('promo-hora-fin');
  function toggle(){
    const on = cb.checked;
    [hi, hf].forEach(el => { el.disabled = !on; });
  }
  if (cb) { cb.addEventListener('change', toggle); toggle(); }  
})();

if (typeof SERVERURL === 'undefined') { 
  var SERVERURL = ''; 
}

const subtitulosRestaurante = {
  'modal-reserva-mesa': 'Selecciona el cliente, la fecha y la hora de la reserva.',
  'modal-mesa': 'Define la capacidad, la ubicación y la disponibilidad.',
  'modal-cliente': 'Busca un cliente para la comanda actual.',
  'modal-nuevo-cliente': 'Registra o actualiza los datos del cliente.',
  'modal-categoria': 'Organiza los productos del catálogo por categoría.',
  'modal-combos': 'Consulta y administra los combos del catálogo.',
  'modal-combo-editor': 'Selecciona productos y define el precio del combo.',
  'modal-cuentas-abiertas': 'Consulta o continúa una cuenta pendiente.',
  'modal-ticket-comanda': 'Revisa e imprime el detalle de preparación.',
  'modal-configuracion-restaurante': 'Ajusta la operación de Restaurante.',
  'modal-help': 'Consulta cómo realizar las operaciones del Punto de venta.',
  'modal-promociones-list': 'Consulta las promociones registradas.',
  'modal-promocion': 'Define las condiciones y la vigencia de la promoción.',
  'modal-promo-productos': 'Selecciona los productos incluidos.',
  'modal-promo-categorias': 'Selecciona las categorías incluidas.',
  'modal-facturas-emitidas-restaurante': 'Consulta los comprobantes de Restaurante.'
};

function prepararDialogoRestaurante(objetivo) {
  const modal = typeof objetivo === 'string' ? document.querySelector(objetivo) : objetivo;
  if (!modal) return;
  if (modal.classList.contains('rs-modal') && !modal.hasAttribute('data-izzy-modal-portal')) {
    const contenido = modal.querySelector(':scope > .modal-content');
    const encabezado = contenido?.querySelector(':scope > .modal-header');
    if (!encabezado) return;
    const titulo = encabezado.querySelector('h2,h3,h4,h5');
    if (!titulo) return;
    titulo.id ||= modal.id + '-titulo';
    let grupo = titulo.parentElement;
    if (grupo === encabezado) {
      grupo = document.createElement('div');
      titulo.before(grupo);
      grupo.append(titulo);
    }
    if (!grupo.querySelector('p,small')) {
      const subtitulo = document.createElement('p');
      subtitulo.className = 'mb-0';
      subtitulo.textContent = subtitulosRestaurante[modal.id] || '';
      grupo.append(subtitulo);
    }
    const cierre = encabezado.querySelector('.close');
    if (cierre && cierre.tagName !== 'BUTTON') {
      const boton = document.createElement('button');
      boton.type = 'button';
      boton.className = 'close';
      boton.innerHTML = '<span aria-hidden="true">&times;</span>';
      boton.setAttribute('data-dismiss', 'modal');
      cierre.replaceWith(boton);
    }
    modal.querySelectorAll('[data-close]').forEach(control => {
      if (control.getAttribute('data-close') !== '#' + modal.id) return;
      control.removeAttribute('data-close');
      control.setAttribute('data-dismiss', 'modal');
    });
    const dialogo = document.createElement('div');
    dialogo.className = 'modal-dialog modal-dialog-centered modal-dialog-scrollable';
    contenido.before(dialogo);
    dialogo.append(contenido);
    modal.setAttribute('data-izzy-modal-portal', '');
    modal.setAttribute('data-izzy-modal-focus', '');
    modal.setAttribute('tabindex', '-1');
    modal.setAttribute('aria-labelledby', titulo.id);
    modal.classList.add('izzy-pos-dialog');
  }
  return modal;
}

function abrirDialogoRestaurante(objetivo) {
  const modal = prepararDialogoRestaurante(objetivo);
  if (modal) jQuery(modal).modal('show', document.activeElement);
}

var BASE = (typeof SERVERURL !== 'undefined' && SERVERURL) ? SERVERURL : (window.SERVERURL || '/');

document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.rs-modal').forEach(prepararDialogoRestaurante);
  // ===== Estado =====
  let mesaSeleccionada = null;
  let facturaActual = null;
  let productos = [];
  let categorias = [];
  let comandaItems = [];
  let clientes = [];
  let mesas = [];
  let isvRates = { 1: 0, 2: 0 };
  let combos = [];
  let clienteSeleccionado = { id: 0, nombre: 'CONSUMIDOR FINAL', identificacion: '' };
  let promocionesVigentes = {};
  var cajaAbierta = false;
  let contextoVentaListo = false;
  let fiscalDisponible = false;
  let ultimoEstadoCajaConfirmado = null;
  var lastState = null;
  let servicioActual = 'mesa'; // 'mesa' | 'llevar'
  let PROMOS_VIGENTES = {};    // Mapa de promociones por producto
  let PROMOS_TICKER = null;    // Interval ID para el contador

  // Cada selección de mesa invalida cualquier respuesta asíncrona anterior.
  // Evita que una carga lenta de otra mesa vuelva a pintar productos/factura
  // sobre la mesa que el cajero acaba de seleccionar.
  let cargaFacturaMesaSecuencia = 0;

  // Control de solicitudes para evitar bloqueos, solapamientos y dobles envíos
  let cajaCheckEnCurso = false;
  let contadorSarEnCurso = false;
  let guardandoFactura = false;
  const REQUEST_TIMEOUT_MS = 15000;

  function setButtonBusy(button, busy, busyText) {
    if (!button) return;
    if (busy) {
      if (!button.dataset.originalHtml) button.dataset.originalHtml = button.innerHTML;
      button.disabled = true;
      button.setAttribute('aria-busy', 'true');
      if (busyText) button.innerHTML = `<i class="fas fa-spinner fa-spin"></i> ${busyText}`;
    } else {
      button.disabled = false;
      button.removeAttribute('aria-busy');
      if (button.dataset.originalHtml) {
        button.innerHTML = button.dataset.originalHtml;
        delete button.dataset.originalHtml;
      }
    }
  }

  async function fetchWithTimeout(url, options, timeoutMs, aceptarErrorHttp = false) {
    const opts = Object.assign({}, options || {});
    const timeout = Number(timeoutMs || REQUEST_TIMEOUT_MS);
    const controller = (typeof AbortController !== 'undefined' && !opts.signal) ? new AbortController() : null;
    if (controller) opts.signal = controller.signal;
    const timer = controller ? setTimeout(() => controller.abort(), timeout) : null;
    try {
      const response = await window.fetch(url, opts);
      if (response.status === 401) {
        try {
          const authData = await response.clone().json();
          if (authData && authData.redirect) window.location.href = authData.redirect;
        } catch (_) {}
      }
      if (!response.ok && !aceptarErrorHttp) {
        throw new Error(`HTTP ${response.status}`);
      }
      return response;
    } catch (error) {
      if (error && error.name === 'AbortError') {
        const timeoutError = new Error('La solicitud tardó demasiado tiempo. Intente nuevamente.');
        timeoutError.name = 'TimeoutError';
        throw timeoutError;
      }
      throw error;
    } finally {
      if (timer) clearTimeout(timer);
    }
  }

  // Timeout por defecto para llamadas jQuery/$.post sin alterar las que ya definan uno propio.
  if (window.jQuery && typeof $.ajaxPrefilter === 'function') {
    $.ajaxPrefilter(function(options) {
      if (!options.timeout) options.timeout = REQUEST_TIMEOUT_MS;
    });
  }

  // Edición
  let editContext = {
    productoId: null,
    categoriaId: null,
    clienteId: null
  };

  // selección en el modal de clientes
  let selectedClienteForModal = null;

  // ====== Referencias DOM ======
  const servicioSwitch = document.getElementById('servicio-switch');
  const srvLlevar = document.getElementById('srv-llevar');
  const srvMesa   = document.getElementById('srv-mesa');
  const mesasContainer = document.getElementById('mesas-container');
  const buscarMesaRapido = document.getElementById('buscar-mesa-rapido');
  const mesasCount = document.getElementById('mesas-count');
  let filtroMesaRapido = '';
  const productosContainer = document.getElementById('productos-container');
  const categoriaCatalogo = document.getElementById('rs-categoria');
  const editarCategoriaCatalogo = document.getElementById('rs-editar-categoria');
  const comandaItemsContainer = document.getElementById('comanda-items');
  const subtotalElement = document.getElementById('subtotal');
  const impuesto1Element = document.getElementById('impuesto1');
  const impuesto2Element = document.getElementById('impuesto2');
  const impuesto1Label = document.getElementById('impuesto1-label');
  const impuesto2Label = document.getElementById('impuesto2-label');
  const totalElement = document.getElementById('total');

  const btnNuevaMesa = document.getElementById('btn-nueva-mesa');
  const btnGuardar   = document.getElementById('btn-guardar');
  const btnCobrarMesa = document.getElementById('btn-cobrar-mesa');
  const btnImprimir  = document.getElementById('btn-imprimir');
  const btnCerrar    = document.getElementById('btn-cerrar');
  const btnLimpiar   = document.getElementById('btn-limpiar');
  const btnBuscar    = document.getElementById('btn-buscar');

  const buscarProductoInput = document.getElementById('buscar-producto');
  const facturaTitle = document.getElementById('factura-title');
  const mesaSeleccionadaElement = document.getElementById('mesa-seleccionada');
  const clienteInfoElement = document.getElementById('cliente-info');
  const observacionesTextarea = document.getElementById('observaciones');

  const btnMostrarProductos = document.getElementById('btn-mostrar-productos');
  const btnMostrarComanda   = document.getElementById('btn-mostrar-comanda');
  const panelProductos = document.getElementById('panel-productos');
  const panelComanda   = document.getElementById('panel-comanda');

  // Gestión de combos - botones y modales
  const btnGestionarCombos  = document.getElementById('btn-gestionar-combos');
  const modalCombos         = document.getElementById('modal-combos');
  const modalComboEditor    = document.getElementById('modal-combo-editor');
  const combosGrid          = document.getElementById('combos-grid');
  const btnNuevoCombo       = document.getElementById('btn-nuevo-combo');
  const btnAddComboItem     = document.getElementById('btn-add-combo-item');
  const btnGuardarCombo     = document.getElementById('btn-guardar-combo');
  const btnAddRegla         = document.getElementById('btn-add-regla');

  // Modales
  const modalMesa = document.getElementById('modal-mesa');
  const modalCliente = document.getElementById('modal-cliente');
  const modalCategoria = document.getElementById('modal-categoria');
  const modalNuevoCliente = document.getElementById('modal-nuevo-cliente');

  // POLÍTICA DE MODALES RESTAURANTE:
  // Guardar o editar nunca debe cerrar un modal automáticamente.
  // El cierre solo ocurre por X, botones con data-close (Cerrar/Cancelar) o ESC.
  // Close genérico por X (span.close) y por data-close

  const formMesa = document.getElementById('form-mesa');
  const formNuevoCliente = document.getElementById('form-nuevo-cliente');

  const PRODUCT_TILE_SELECTOR = '[data-producto-id]';
  const MESA_TILE_SELECTOR = '[data-mesa-id]';  


  // ===========================================================
  //  ASISTENTE MÓVIL RESTAURANTE / POS
  //  SOLO TELÉFONOS. Reutiliza la lógica y botones existentes.
  // ===========================================================
  const RS_MOBILE_QUERY = '(max-width: 599px)';
  let rsMobileMedia = null;
  let rsMobileStep = 'servicio';
  let rsMobileObserver = null;

  function isMobileAssistantActive(){
    return !!(rsMobileMedia && rsMobileMedia.matches);
  }

  function rsMobileMesasEnabled(){
    return window.REST_MESAS_CONTRATADAS !== false
      && !(window.REST_CONFIG && Number(window.REST_CONFIG.usar_mesas) === 0);
  }

  function rsMobileServicio(){
    return getServicioTipo() === 'mesa' ? 'mesa' : 'llevar';
  }

  function rsMobileItemCount(){
    return (Array.isArray(comandaItems) ? comandaItems : [])
      .reduce((sum,item)=>sum + Number(item && item.cantidad ? item.cantidad : 0), 0);
  }

  function rsMobileTotal(){
    const el = totalElement || document.getElementById('total');
    if(!el) return 0;
    const raw = String(el.textContent || '')
      .replace(/[^\d.,-]/g,'')
      .replace(/,/g,'');
    return Number.parseFloat(raw) || 0;
  }

  function rsMobileCliente(){
    const nombre = document.querySelector('#cliente-info .cli-nombre');
    return String(
      (nombre && nombre.textContent) ||
      (clienteSeleccionado && clienteSeleccionado.nombre) ||
      'Consumidor final'
    ).trim();
  }

  function rsMobileRtn(){
    const rtn = document.querySelector('#cliente-info .cli-rtn');
    if(rtn && String(rtn.textContent || '').trim()) return String(rtn.textContent).trim();
    return String((clienteSeleccionado && clienteSeleccionado.identificacion) || '').trim();
  }

  function rsMobileMesa(){
    if(rsMobileServicio() !== 'mesa') return 'Para llevar';
    if(mesaSeleccionada){
      const numero = mesaSeleccionada.numero || mesaSeleccionada.Numero || mesaSeleccionada.mesa_numero || '';
      return numero ? ('Mesa ' + String(numero).replace(/^Mesa\s*/i,'')) : 'Mesa seleccionada';
    }
    return 'Mesa no seleccionada';
  }

  function rsMobileOriginalAllowed(el){
    if(!el) return false;
    if(el.hidden) return false;
    if(String(el.style && el.style.display || '').toLowerCase() === 'none') return false;
    return true;
  }

  function rsMobileProxyClick(selector){
    const target = document.querySelector(selector);
    if(target && !target.disabled) target.click();
  }

  function rsMobileCreate(){
    if(document.getElementById('rs-mobile-assistant')) return;

    const main = document.querySelector('.main-content');
    if(!main) return;

    const assistant = document.createElement('section');
    assistant.id = 'rs-mobile-assistant';
    assistant.className = 'rs-mobile-assistant';
    assistant.setAttribute('aria-label','Asistente de venta');
    assistant.innerHTML = `
      <div class="rs-mobile-progress">
        <button type="button" class="rs-mobile-progress-step" data-rs-step="servicio">
          <span class="rs-mobile-step-number">1</span><span>Servicio</span>
        </button>
        <button type="button" class="rs-mobile-progress-step" data-rs-step="productos">
          <span class="rs-mobile-step-number">2</span><span>Productos</span>
        </button>
        <button type="button" class="rs-mobile-progress-step" data-rs-step="pedido">
          <span class="rs-mobile-step-number">3</span><span>Pedido</span>
        </button>
        <button type="button" class="rs-mobile-progress-step" data-rs-step="caja">
          <span class="rs-mobile-step-number">4</span><span>Cliente / Caja</span>
        </button>
      </div>

      <div class="rs-mobile-context">
        <span><i class="fas fa-concierge-bell"></i><b id="rs-mobile-context-service">Para llevar</b></span>
        <span><i class="fas fa-user"></i><b id="rs-mobile-context-client">Consumidor final</b></span>
      </div>

      <div class="rs-mobile-quick-actions">
        <button type="button" data-rs-proxy="#btn-cuentas-abiertas"><i class="fas fa-folder-open"></i><span>Cuentas</span></button>
        <button type="button" data-rs-proxy="#btn-factura-recurrente"><i class="fas fa-calendar-alt"></i><span>Recurrente</span></button>
      </div>
    `;
    main.insertBefore(assistant, main.firstChild);

    const cajaCard = document.createElement('section');
    cajaCard.id = 'rs-mobile-caja-card';
    cajaCard.className = 'rs-mobile-caja-card';
    cajaCard.innerHTML = `
      <div class="rs-mobile-caja-title"><i class="fas fa-user-check"></i><span>Cliente de la venta</span></div>
      <div class="rs-mobile-caja-client">
        <strong id="rs-mobile-caja-client-name">Consumidor final</strong>
        <span id="rs-mobile-caja-client-rtn" style="display:none"></span>
      </div>
      <button type="button" id="rs-mobile-change-client"><i class="fas fa-exchange-alt"></i> Cambiar cliente</button>
      <div id="rs-mobile-invoice-type" class="rs-mobile-invoice-type" style="display:none;">
        <span><i class="fas fa-file-invoice-dollar"></i> Condición de factura</span>
        <div class="rs-mobile-invoice-type-options">
          <button type="button" id="rs-mobile-tipo-contado" data-rs-tipo-factura="contado" class="is-active" aria-pressed="true"><i class="fas fa-money-bill-wave"></i> Contado</button>
          <button type="button" id="rs-mobile-tipo-credito" data-rs-tipo-factura="credito" aria-pressed="false"><i class="fas fa-calendar-check"></i> Crédito</button>
        </div>
      </div>
      <div class="rs-mobile-caja-note">Puedes cambiar el cliente y, si está habilitado, la condición de factura antes de finalizar.</div>
    `;

    const panelComandaLocal = document.getElementById('panel-comanda');
    if(panelComandaLocal && panelComandaLocal.parentNode){
      panelComandaLocal.parentNode.insertBefore(cajaCard, panelComandaLocal);
    }

    const bottom = document.createElement('nav');
    bottom.id = 'rs-mobile-bottom';
    bottom.className = 'rs-mobile-bottom';
    bottom.setAttribute('aria-label','Acciones del asistente');
    bottom.innerHTML = `
      <button type="button" id="rs-mobile-back" class="rs-mobile-action rs-mobile-action-back">
        <i class="fas fa-arrow-left"></i><span>Atrás</span>
      </button>
      <div class="rs-mobile-sale-summary">
        <small id="rs-mobile-count">0 productos</small>
        <strong id="rs-mobile-total">L 0.00</strong>
      </div>
      <button type="button" id="rs-mobile-secondary" class="rs-mobile-action rs-mobile-action-secondary" hidden></button>
      <button type="button" id="rs-mobile-next" class="rs-mobile-action rs-mobile-action-next">
        <span>Continuar</span><i class="fas fa-arrow-right"></i>
      </button>
    `;
    const navegacion = main.closest('.rs-workspace').querySelector('.rs-pos-mobile-nav');
    navegacion.before(bottom);

    assistant.addEventListener('click',function(e){
      const proxy = e.target.closest('[data-rs-proxy]');
      if(proxy){
        e.preventDefault();
        rsMobileProxyClick(proxy.getAttribute('data-rs-proxy'));
        return;
      }
      const step = e.target.closest('[data-rs-step]');
      if(step){
        e.preventDefault();
        rsMobileSetStep(step.getAttribute('data-rs-step'));
      }
    });

    document.getElementById('rs-mobile-back')?.addEventListener('click',rsMobileBack);
    document.getElementById('rs-mobile-next')?.addEventListener('click',rsMobileNext);
    document.getElementById('rs-mobile-secondary')?.addEventListener('click',rsMobileSecondary);
    document.getElementById('rs-mobile-change-client')?.addEventListener('click',function(){
      rsMobileProxyClick('#btn-cambiar-cliente');
    });

    rsMobileObserver = new MutationObserver(function(){
      if(isMobileAssistantActive()) rsMobileUpdate();
    });

    [
      comandaItemsContainer,
      totalElement,
      clienteInfoElement,
      mesaSeleccionadaElement,
      document.querySelector('.factura-actions'),
      document.querySelector('.rs-checkout-actions')
    ].filter(Boolean).forEach(function(el){
      rsMobileObserver.observe(el,{childList:true,subtree:true,attributes:true,characterData:true});
    });
  }

  function rsMobileSetStep(step){
    if(!isMobileAssistantActive()) return;

    const valid = ['servicio','productos','pedido','caja'];
    if(!valid.includes(step)) step = rsMobileMesasEnabled() ? 'servicio' : 'productos';
    if(!rsMobileMesasEnabled() && step === 'servicio') step = 'productos';

    rsMobileStep = step;
    document.body.setAttribute('data-rs-mobile-step',step);

    document.querySelectorAll('.rs-pos-mobile-nav [data-rs-vista]').forEach(btn => {
      btn.setAttribute('aria-pressed', String(btn.dataset.rsVista === step));
    });
    document.querySelectorAll('#rs-mobile-assistant [data-rs-step]').forEach(function(btn){
      const active = btn.getAttribute('data-rs-step') === step;
      btn.classList.toggle('is-active',active);
      btn.setAttribute('aria-current',active ? 'step' : 'false');
    });

    rsMobileUpdate();
  }

  function rsMobileBack(){
    if(rsMobileStep === 'caja') return rsMobileSetStep('pedido');
    if(rsMobileStep === 'pedido') return rsMobileSetStep('productos');
    if(rsMobileStep === 'productos' && rsMobileMesasEnabled()) return rsMobileSetStep('servicio');
  }

  function rsMobileNext(){
    const count = rsMobileItemCount();

    if(rsMobileStep === 'servicio'){
      if(rsMobileServicio() === 'mesa' && !mesaIdActual()){
        showAlert('warning','Mesa requerida','Seleccione una mesa disponible antes de continuar.');
        return;
      }
      rsMobileSetStep('productos');
      return;
    }

    if(rsMobileStep === 'productos'){
      if(count <= 0){
        showAlert('warning','Sin productos','Agregue al menos un producto para continuar.');
        return;
      }
      rsMobileSetStep('pedido');
      return;
    }

    if(rsMobileStep === 'pedido'){
      if(count <= 0){
        showAlert('warning','Pedido vacío','Agregue productos antes de continuar.');
        rsMobileSetStep('productos');
        return;
      }

      // En mesa con comandas se conserva exactamente la acción actual:
      // Enviar a cocina / Actualizar cocina.
      if(rsMobileServicio() === 'mesa' && usaComandasOperacion()){
        const principal = document.getElementById('btn-guardar');
        if(principal && !principal.disabled){
          principal.click();
          return;
        }
      }

      rsMobileSetStep('caja');
      return;
    }

    if(rsMobileStep === 'caja'){
      if(count <= 0){
        showAlert('warning','Pedido vacío','Agregue productos antes de cobrar.');
        return;
      }

      if(rsMobileServicio() === 'mesa'){
        const cobrarMesa = document.getElementById('btn-cobrar-mesa');
        if(cobrarMesa && !cobrarMesa.disabled && rsMobileOriginalAllowed(cobrarMesa)){
          cobrarMesa.click();
          return;
        }
      }

      const principal = document.getElementById('btn-guardar');
      if(principal && !principal.disabled) principal.click();
    }
  }

  function rsMobileSecondary(){
    if(rsMobileStep === 'pedido'){
      const guardarCuenta = document.getElementById('btn-guardar-cuenta');
      if(guardarCuenta && !guardarCuenta.disabled && rsMobileOriginalAllowed(guardarCuenta)){
        guardarCuenta.click();
      }
      return;
    }

    if(rsMobileStep === 'caja'){
      rsMobileProxyClick('#btn-cambiar-cliente');
    }
  }

  function rsMobileUpdate(){
    const assistant = document.getElementById('rs-mobile-assistant');
    if(!assistant) return;

    const active = isMobileAssistantActive();
    document.body.classList.toggle('rs-mobile-assistant-enabled',active);

    if(!active){
      document.body.removeAttribute('data-rs-mobile-step');
      if(panelProductos) panelProductos.style.display = '';
      if(panelComanda) panelComanda.style.display = '';
      return;
    }

    if(!rsMobileMesasEnabled() && rsMobileStep === 'servicio') rsMobileStep = 'productos';
    document.body.setAttribute('data-rs-mobile-step',rsMobileStep);

    const serviceStep = assistant.querySelector('[data-rs-step="servicio"]');
    if(serviceStep) serviceStep.style.display = rsMobileMesasEnabled() ? '' : 'none';

    assistant.querySelectorAll('[data-rs-step]').forEach(function(btn){
      btn.classList.toggle('is-active',btn.getAttribute('data-rs-step') === rsMobileStep);
    });

    const count = rsMobileItemCount();
    const total = rsMobileTotal();
    const nombre = rsMobileCliente();
    const rtn = rsMobileRtn();

    const ctxService = document.getElementById('rs-mobile-context-service');
    const ctxClient = document.getElementById('rs-mobile-context-client');
    const countEl = document.getElementById('rs-mobile-count');
    const totalEl = document.getElementById('rs-mobile-total');
    const cajaName = document.getElementById('rs-mobile-caja-client-name');
    const cajaRtn = document.getElementById('rs-mobile-caja-client-rtn');

    if(ctxService) ctxService.textContent = rsMobileMesa();
    if(ctxClient) ctxClient.textContent = nombre;
    if(countEl) countEl.textContent = count + (count === 1 ? ' producto' : ' productos');
    if(totalEl) totalEl.textContent = 'L ' + total.toLocaleString('es-HN',{minimumFractionDigits:2,maximumFractionDigits:2});

    if(cajaName) cajaName.textContent = nombre;
    if(cajaRtn){
      cajaRtn.textContent = rtn ? ('RTN ' + rtn.replace(/^RTN\s*/i,'')) : '';
      cajaRtn.style.display = rtn ? '' : 'none';
    }

    const cuentas = assistant.querySelector('[data-rs-proxy="#btn-cuentas-abiertas"]');
    if (cuentas) cuentas.hidden = !document.getElementById('btn-cuentas-abiertas');
    const recurrentProxy = assistant.querySelector('[data-rs-proxy="#btn-factura-recurrente"]');
    const recurrentReal = document.getElementById('btn-factura-recurrente');
    if(recurrentProxy) recurrentProxy.style.display = rsMobileOriginalAllowed(recurrentReal) ? '' : 'none';

    const back = document.getElementById('rs-mobile-back');
    const next = document.getElementById('rs-mobile-next');
    const secondary = document.getElementById('rs-mobile-secondary');
    if(!back || !next || !secondary) return;

    next.disabled = rsMobileStep === 'caja' && (!cajaAbierta || (!fiscalDisponible && !facturaActual?.emitida));
    next.setAttribute('aria-disabled', next.disabled ? 'true' : 'false');

    back.hidden = rsMobileStep === 'servicio' || (rsMobileStep === 'productos' && !rsMobileMesasEnabled());
    secondary.hidden = true;
    secondary.innerHTML = '';

    if(rsMobileStep === 'servicio'){
      next.innerHTML = '<span>Elegir productos</span><i class="fas fa-arrow-right"></i>';
    }else if(rsMobileStep === 'productos'){
      next.innerHTML = '<span>Ver pedido' + (count ? ' ('+count+')' : '') + '</span><i class="fas fa-arrow-right"></i>';
    }else if(rsMobileStep === 'pedido'){
      const guardarCuenta = document.getElementById('btn-guardar-cuenta');
      if(guardarCuenta && count > 0 && rsMobileOriginalAllowed(guardarCuenta)){
        secondary.hidden = false;
        secondary.innerHTML = '<i class="fas fa-bookmark"></i><span>Guardar</span>';
      }

      if(rsMobileServicio() === 'mesa' && usaComandasOperacion()){
        const tieneFactura = !!facturaIdActual();
        next.innerHTML = tieneFactura
          ? '<i class="fas fa-sync-alt"></i><span>Actualizar cocina</span>'
          : '<i class="fas fa-fire"></i><span>Enviar a cocina</span>';
      }else{
        next.innerHTML = '<span>Cliente / Caja</span><i class="fas fa-arrow-right"></i>';
      }
    }else{
      secondary.hidden = false;
      secondary.innerHTML = '<i class="fas fa-user-edit"></i><span>Cliente</span>';
      next.innerHTML = '<i class="fas fa-cash-register"></i><span>Cobrar</span>';
    }
  }

  function initMobileAssistant(){
    if(rsMobileMedia) {
      rsMobileUpdate();
      return;
    }

    rsMobileMedia = window.matchMedia(RS_MOBILE_QUERY);

    const apply = function(){
      if(rsMobileMedia.matches){
        rsMobileCreate();
        document.body.classList.add('rs-mobile-assistant-enabled');
        rsMobileSetStep(rsMobileStep);
        window.requestAnimationFrame(function(){
          document.body.classList.add('rs-mobile-ready');
        });
      }else{
        document.body.classList.remove('rs-mobile-ready');
        document.body.classList.remove('rs-mobile-assistant-enabled');
        document.body.removeAttribute('data-rs-mobile-step');
        if(panelProductos) panelProductos.style.display = '';
        if(panelComanda) panelComanda.style.display = '';
      }
      rsMobileUpdate();
    };

    if(typeof rsMobileMedia.addEventListener === 'function'){
      rsMobileMedia.addEventListener('change',apply);
    }else if(typeof rsMobileMedia.addListener === 'function'){
      rsMobileMedia.addListener(apply);
    }

    apply();
  }



  // ===========================================================
  Promise.resolve().then(init).catch(function(error){
    console.error('[Restaurante] Error al iniciar el POS:', error);
    showNotify('error', 'Punto de venta', 'No se pudo iniciar el punto de venta. Recarga la página para reintentar.');
  });

  function limpiarPedidoLocalNoPersistido({limpiarCliente=false, limpiarObservaciones=false}={}){
    // Este helper SOLO limpia memoria/UI del navegador.
    // No guarda, no cancela y no modifica una cuenta persistida en servidor.
    comandaItems = [];

    if(limpiarCliente){
      clienteSeleccionado = { id: 1, nombre: 'CONSUMIDOR FINAL', identificacion: '' };
      try { pintarClienteInfoHeader(); } catch(_){}
      try { setClienteInfoUI({ nombre:'Consumidor final', rtn:'' }); } catch(_){}
    }

    if(limpiarObservaciones && observacionesTextarea){
      observacionesTextarea.value = '';
    }

    try { actualizarComandaUI(); } catch(_){}
    try { updateProductBadges(); } catch(_){}
    try { updateAccionPrincipalUI(); } catch(_){}
    try { if(isMobileAssistantActive()) rsMobileUpdate(); } catch(_){}
  }

  function resetVentaNuevaLocal(){
    facturaActual = null;
    mesaSeleccionada = null;
    comandaItems = [];
    clienteSeleccionado = { id: 1, nombre: 'CONSUMIDOR FINAL', identificacion: '' };
    servicioActual = 'llevar';
    REST_TIPO_FACTURA = 'contado';

    try { setServicioTipo('llevar'); } catch(_){}
    try { setTipoFacturaRestaurante('contado',{silencioso:true}); } catch(_){}
    try { setMesaSeleccionadaUI(null); } catch(_){}
    try { setClienteInfoUI({ nombre:'Consumidor final', rtn:'' }); } catch(_){}
    try { pintarClienteInfoHeader(); } catch(_){}
    try {
      if (observacionesTextarea) observacionesTextarea.value = '';
    } catch(_){}
    try { actualizarComandaUI(); } catch(_){}
    try { updateProductBadges(); } catch(_){}
    try {
      if (facturaTitle) {
        facturaTitle.innerHTML = usaComandasOperacion()
          ? '<i class="fas fa-receipt"></i> Nueva Comanda'
          : '<i class="fas fa-cash-register"></i> Nueva venta';
      }
    } catch(_){}
    rsMobileStep = rsMobileMesasEnabled() ? 'servicio' : 'productos';
    if (isMobileAssistantActive()) rsMobileSetStep(rsMobileStep);
  }

  function orientarPuntoDeVenta(destino = location.hash.slice(1)) {
    const workspace = document.querySelector('.izzy-pos-workspace');
    if (!workspace) return;
    if (destino === 'caja' || destino === 'cuentas') {
      if (destino === 'caja' || window.REST_PRODUCTO?.capacidades.includes('cuentas_abiertas')) {
        history.replaceState(history.state, '', location.pathname + location.search);
        document.getElementById(destino === 'caja' ? 'btn-apertura-caja' : 'btn-cuentas-abiertas')?.click();
      }
      return;
    }
    const acciones = {
      nuevoCliente:'btn-nuevo-cliente-rapido', categorias:'btn-nueva-categoria', nuevoProducto:'btn-nuevo-producto',
      combos:'btn-gestionar-combos', existencias:'btn-gestionar-inventario', recetas:'rs-abrir-recetas',
      promociones:'btn-gestionar-promos', nuevaPromocion:'btn-nueva-promocion',
      promoProductos:'btn-asignar-promo-productos', promoCategorias:'btn-asignar-promo-categorias',
      facturasEmitidas:'btn-facturas-emitidas-restaurante', configuracionRestaurante:'btn-configuracion-restaurante'
    };
    const modoMesa = destino === 'mesas' && window.REST_MESAS_CONTRATADAS !== false;
    const modoComanda = destino === 'comanda';
    const destinoActivo = modoMesa ? 'pos-mesas' : modoComanda ? 'pos-comanda' : 'facturasRestaurante';
    for (const id of ['facturasRestaurante', 'pos-mesas', 'pos-comanda']) {
      const enlace = document.getElementById(id);
      if (id === destinoActivo) enlace?.setAttribute('aria-current', 'page');
      else enlace?.removeAttribute('aria-current');
    }
    if (Object.hasOwn(acciones, destino)) {
      if (location.hash) history.replaceState(history.state, '', location.pathname + location.search);
      const enlace = document.getElementById('pos-accion-' + destino);
      if (enlace && !enlace.classList.contains('perm-hidden')) document.getElementById(acciones[destino])?.click();
      else showAlert('warning', 'Acceso restringido', 'La cuenta no tiene acceso a esta acción.');
      return;
    }
    if (!modoMesa && !modoComanda) return;
    if (isMobileAssistantActive()) {
      rsMobileSetStep(modoMesa ? 'servicio' : 'pedido');
      return;
    }
    const panel = document.querySelector(modoMesa ? '.mesas-sidebar' : '#panel-comanda');
    if (panel) {
      panel.tabIndex = -1;
      panel.focus({preventScroll:true});
    }
  }

  async function init() {
    resetVentaNuevaLocal();
    setupEventListeners();
    initSelect2All();
    initHotkeys();

    // Estado inicial de cabecera
    setMesaSeleccionadaUI(null);
    setClienteInfoUI({ nombre:'Consumidor final', rtn:'' });

    toggleUIForCajaAbierta(false);
    initMobileAssistant();
    await Promise.all([
      cargarISV(),
      window.REST_MESAS_CONTRATADAS === false ? Promise.resolve() : cargarMesas(),
      cargarCategorias(),
      cargarProductos(),
      cargarClientes(),
      Promise.resolve(getCajero()),
      verificarAperturaCaja(),
      Promise.all([cargarConfiguracionOperacion(), cargarPermisosRestaurante()]).then(function(){
        contextoVentaListo = true;
        updateAccionPrincipalUI();
        window.addEventListener('hashchange', () => orientarPuntoDeVenta());
        document.addEventListener('click', event => {
          const enlace = event.target.closest?.('a[data-pos-accion]');
          if (!enlace || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
          event.preventDefault();
          orientarPuntoDeVenta(enlace.dataset.posAccion);
        });
        orientarPuntoDeVenta();
      })
    ]);
    const destino = new URL(location.href);
    const cuenta = Number(destino.searchParams.get('continuar'));
    const mesaId = Number(destino.searchParams.get('atender'));
    if (cuenta > 0 || mesaId > 0) {
      destino.searchParams.delete('continuar');
      destino.searchParams.delete('atender');
      history.replaceState(history.state, '', destino);
      if (cuenta > 0) await abrirCuentaAbierta(cuenta);
      else {
        const mesa = mesas.find(m => Number(m.id) === mesaId);
        if (mesa && mesa.estado !== 'mantenimiento') seleccionarMesa(mesa);
        else showAlert('warning','Mesas','La mesa ya no está disponible.');
      }
    }
  }

  window.addEventListener('pageshow', function(event){
    if (!event || !event.persisted) return;

    // El navegador restauró una página anterior desde memoria.
    // Nunca reutilizamos la venta anterior de forma automática.
    resetVentaNuevaLocal();

    Promise.allSettled([
      cargarMesas(),
      cargarProductos(),
      cargarCategorias(),
      cargarClientes(),
      verificarAperturaCaja()
    ]);
  });

  // Refresco periódico estable: no repinta si el estado no cambió y
  // no consulta mientras la pestaña está oculta.
  setInterval(function () {
    if (document.visibilityState === 'visible') verificarAperturaCaja();
  }, 15000);

   function getServicioTipo(){
      try {
        if (typeof servicioActual !== 'undefined' && (servicioActual === 'mesa' || servicioActual === 'llevar')) {
          return servicioActual;
        }
      } catch(e){}
      // Fallback por radios si existieran
      try {
        var rL = document.getElementById('srv-llevar');
        var rM = document.getElementById('srv-mesa');
        if (rL && rL.checked) return 'llevar';
        if (rM && rM.checked) return 'mesa';
      } catch(e){}
      return 'mesa';
   }

   function toJson(res){
    if (!res) return null;
    if (typeof res === 'object') return res; // ya viene parseado
    try {
      return JSON.parse(res);
    } catch(e) {
      // por si viene con warnings/HTML antes del JSON
      try {
        var m = String(res).match(/(\{[\s\S]*\}|\[[\s\S]*\])\s*$/);
        return m ? JSON.parse(m[1]) : null;
      } catch(e2){ return null; }
    }
  }
  
  function notifyErr(title, payload){
    var d = (payload && payload.responseJSON) || toJson(payload) || {};
    var msg = d.msg || d.message || (payload && payload.responseText) || (typeof payload === 'string' ? payload : 'No se pudo procesar');
    if (typeof showNotify === 'function') showNotify('error', title || 'Error', String(msg));
    else console.error(title || 'Error', String(msg));
  }  

  function isProductoDeCocina(prod) {
    return normalizeEstacion(prod) === 'cocina';
  }
  
  function getComandaProductIdsSet() {
    // lee cualquiera de las 3 variantes según cómo venga el item
    return new Set(
      comandaItems.map(it =>
        String(
          it.productos_id ||             // por si viene plano del backend
          it.producto_id  ||             // otra variante
          (it.producto && it.producto.id) // estructura actual { producto: {...} }
        )
      ).filter(Boolean)
    );
  }  

  function updateProductBadges() {
    const ids = getComandaProductIdsSet();
    document.querySelectorAll(PRODUCT_TILE_SELECTOR).forEach(el => {
      const pid = String(el.getAttribute('data-producto-id') || '');
      if (!pid) return;
      if (ids.has(pid)) {
        el.setAttribute('data-selected', '1');
      } else {
        el.removeAttribute('data-selected');
      }
    });
  }
  
  // ===== Botón contextual Guardar/Cobrar según servicio =====
  function etiquetaEstacion(clave){
    const cfg=window.REST_CONFIG||{};
    if(clave==='barra') return String(cfg.etiqueta_barra||'Barra').trim()||'Barra';
    return String(cfg.etiqueta_cocina||'Cocina').trim()||'Cocina';
  }

  function usaMesasOperacion(){
    return !(window.REST_CONFIG && Number(window.REST_CONFIG.usar_mesas)===0);
  }

  function usaComandasOperacion(){
    return !(window.REST_CONFIG && Number(window.REST_CONFIG.usar_comandas)===0);
  }


  let REST_TIPO_FACTURA = 'contado';

  function permiteCreditoOperacion(){
    return Number(window.REST_CONFIG && window.REST_CONFIG.permitir_facturas_credito) === 1;
  }

  function tipoFacturaRestauranteActual(){
    return permiteCreditoOperacion() && REST_TIPO_FACTURA === 'credito' ? 2 : 1;
  }

  function sincronizarTipoFacturaRestauranteUI(){
    const habilitado = permiteCreditoOperacion();
    const wrap = document.getElementById('tipo-factura-restaurante-wrap');
    if(wrap) wrap.style.display = habilitado ? '' : 'none';

    if(!habilitado) REST_TIPO_FACTURA = 'contado';

    document.querySelectorAll('[data-tipo-factura]').forEach(function(btn){
      const activo = String(btn.dataset.tipoFactura || '') === REST_TIPO_FACTURA;
      btn.classList.toggle('is-active', activo);
      btn.setAttribute('aria-pressed', activo ? 'true' : 'false');
    });

    const mobileContado = document.getElementById('rs-mobile-tipo-contado');
    const mobileCredito = document.getElementById('rs-mobile-tipo-credito');
    if(mobileContado){
      mobileContado.classList.toggle('is-active', REST_TIPO_FACTURA === 'contado');
      mobileContado.setAttribute('aria-pressed', REST_TIPO_FACTURA === 'contado' ? 'true' : 'false');
    }
    if(mobileCredito){
      mobileCredito.classList.toggle('is-active', REST_TIPO_FACTURA === 'credito');
      mobileCredito.setAttribute('aria-pressed', REST_TIPO_FACTURA === 'credito' ? 'true' : 'false');
    }

    const mobileWrap = document.getElementById('rs-mobile-invoice-type');
    if(mobileWrap) mobileWrap.style.display = habilitado ? '' : 'none';
  }

  function setTipoFacturaRestaurante(tipo, opciones={}){
    const solicitado = String(tipo || 'contado').toLowerCase() === 'credito' ? 'credito' : 'contado';

    if(solicitado === 'credito' && !permiteCreditoOperacion()){
      REST_TIPO_FACTURA = 'contado';
      sincronizarTipoFacturaRestauranteUI();
      if(!opciones.silencioso){
        showAlert('info','Facturación al crédito','Esta empresa trabaja únicamente con facturas de contado. Puede habilitar Crédito desde Configuración del módulo.');
      }
      return false;
    }

    REST_TIPO_FACTURA = solicitado;
    sincronizarTipoFacturaRestauranteUI();
    if(isMobileAssistantActive()) rsMobileUpdate();
    return true;
  }

  function destinoComandaOperacion(){
    if(!usaComandasOperacion()) return 'ninguna';
    const v=String((window.REST_CONFIG&&window.REST_CONFIG.destino_comanda)||'pantalla').toLowerCase().trim();
    return ['pantalla','ticket','ambos'].includes(v)?v:'pantalla';
  }

  function momentoTicketOperacion(){
    const v=String((window.REST_CONFIG&&window.REST_CONFIG.momento_ticket)||'enviar').toLowerCase().trim();
    return v==='cobrar'?'cobrar':'enviar';
  }

  function debeEnviarPantallaComanda(){
    const d=destinoComandaOperacion();
    return usaComandasOperacion() && (d==='pantalla' || d==='ambos');
  }

  function debeImprimirTicketComanda(){
    const d=destinoComandaOperacion();
    return usaComandasOperacion() && (d==='ticket' || d==='ambos');
  }

  function aplicarEtiquetasOperacion(){
    const usaComandas=usaComandasOperacion();
    const e1=etiquetaEstacion('cocina');
    const e2=etiquetaEstacion('barra');
    const setText=(id,text)=>{ const el=document.getElementById(id); if(el) el.textContent=text; };

    setText('label-fil-est-cocina',e1); setText('label-fil-est-barra',e2);
    setText('label-cat-est-cocina',e1); setText('label-cat-est-barra',e2);


    // Los grupos/estaciones son exclusivos del flujo de comandas.
    const filtroEstacion=document.getElementById('filtro-estacion');
    if(filtroEstacion) filtroEstacion.style.display=usaComandas?'':'none';
    const catEstWrap=document.getElementById('cat-estacion-wrap');
    if(catEstWrap) catEstWrap.style.display=usaComandas?'':'none';
    const configStations=document.getElementById('config-grupos-operacion');
    if(configStations) configStations.style.display=usaComandas?'':'none';
    setText('texto-btn-mostrar-comanda',usaComandas?'Ver Comanda':'Ver detalle');
    setText('texto-btn-ticket',usaComandas?'Ticket comanda':'Ticket de venta');
    setText('titulo-ticket-operacion',usaComandas?'Ticket de comanda':'Ticket de venta');

    const titulo=document.getElementById('titulo-panel-comanda');
    if(titulo) titulo.innerHTML=usaComandas
      ? '<i class="fas fa-clipboard-list"></i> Comanda'
      : '<i class="fas fa-file-invoice"></i> Detalle de venta';

    const btnMob=document.getElementById('btn-mostrar-comanda');
    if(btnMob) btnMob.title=usaComandas?'Ver comanda':'Ver detalle de la venta';
    if(btnImprimir) btnImprimir.title=usaComandas?'Vista e impresión del ticket de comanda':'Vista e impresión del ticket de venta';

    const helpTitulo=document.getElementById('help-titulo-operacion');
    if(helpTitulo) helpTitulo.innerHTML=usaComandas?'<i class="fas fa-receipt"></i> Comanda':'<i class="fas fa-file-invoice"></i> Venta';
    setText('help-accion-principal',usaComandas?'Cobrar / enviar a preparación':'Cobrar venta');
    setText('help-ticket-label',usaComandas?'Ticket de comanda':'Ticket de venta');
    setText('help-limpiar-label',usaComandas?'Limpiar comanda':'Limpiar detalle');
    setText('help-ver-panel-label',usaComandas?'Ver Productos/Comanda':'Ver Productos/Detalle');
    const flujo=document.getElementById('help-flujo-operacion');
    if(flujo){
      const ul=flujo.querySelector('.help-bullets');
      if(ul) ul.innerHTML=usaComandas
        ? `<li><b>Para llevar:</b> puede cobrar de inmediato o usar <b>Guardar cuenta</b> para continuarla más tarde.</li><li><b>En mesa:</b> seleccione la mesa, envíe a preparación y vuelva a abrirla desde la tarjeta de mesa o desde <b>Cuentas abiertas</b>.</li><li>Los productos de <b>${escapeHtml(e1)}</b> y <b>${escapeHtml(e2)}</b> se separan por su grupo/ruta.</li><li>La factura fiscal se muestra después del pago. <b>Ticket de comanda</b> es un documento interno.</li>`
        : `<li><b>Venta directa:</b> agregue productos y cobre de inmediato o use <b>Guardar cuenta</b> para continuarla más tarde.</li><li><b>Cuentas abiertas</b> permite recuperar una venta pendiente sin crear otra factura.</li><li>Use las <b>categorías</b> para organizar y filtrar el catálogo. Los grupos de preparación no se muestran en este modo.</li><li>La factura fiscal se muestra después del pago. <b>Ticket de venta</b> es un documento interno y no sustituye la factura.</li>`;
    }
  }

  function updateAccionPrincipalUI(){
    const el = document.getElementById('btn-guardar');
    if (!el) return;
    const btnGuardarCuenta = document.getElementById('btn-guardar-cuenta');
    const btnCuentas = document.getElementById('btn-cuentas-abiertas');
    const btnRecurrente = document.getElementById('btn-factura-recurrente');
    const tieneItems = Array.isArray(comandaItems) && comandaItems.length > 0;
    const tieneFactura = !!(facturaActual && (facturaActual.id || facturaActual.factura_id || facturaActual.facturas_id));
    const usarMesas = !(window.REST_CONFIG && Number(window.REST_CONFIG.usar_mesas) === 0);
    const esMesa = usarMesas && servicioActual === 'mesa';

    const lista = contextoVentaListo && ultimoEstadoCajaConfirmado !== null;
    const puedeOperar = lista && cajaAbierta;
    const puedeCobrar = puedeOperar && (fiscalDisponible || Boolean(facturaActual?.emitida));
    const monto = totalElement?.textContent || 'L 0.00';
    const etiqueta = esMesa ? (tieneFactura ? 'Actualizar pedido' : 'Guardar pedido') : (tieneItems ? 'Cobrar (' + monto + ')' : 'Cobrar');
    const texto = el.querySelector('[data-rs-accion-principal]');
    if (texto && texto.textContent !== etiqueta) texto.textContent = etiqueta;
    el.title = !lista ? 'Consultando el estado de caja' : !cajaAbierta ? 'Abre una caja para continuar'
      : !esMesa && !puedeCobrar ? 'Consulta la disponibilidad fiscal' : etiqueta;
    izzyEstadoAccion(el, true, tieneItems && (esMesa ? puedeOperar && Boolean(mesaSeleccionada) : puedeCobrar));

    const cuentasPermitidas = el.closest('.rs-workspace').dataset.cuentasAbiertas === '1';
    izzyEstadoAccion(btnGuardarCuenta, cuentasPermitidas && puedeOperar && !esMesa && tieneItems);
    if (btnCobrarMesa) {
      btnCobrarMesa.style.display = '';
      izzyEstadoAccion(btnCobrarMesa, puedeOperar && esMesa && Boolean(mesaSeleccionada) && tieneItems, puedeCobrar);
    }
    if (btnCerrar) {
      btnCerrar.style.display = '';
      izzyEstadoAccion(btnCerrar, puedeOperar && !esMesa && tieneFactura);
    }
    izzyEstadoAccion(btnRecurrente, lista && !esMesa, puedeOperar && !esMesa);
    if (btnImprimir) {
      btnImprimir.style.display = '';
      izzyEstadoAccion(btnImprimir, lista && tieneItems);
    }
    if (btnCuentas) btnCuentas.disabled = !contextoVentaListo;

  }

  // Click único del botón
  // ============= REEMPLAZO EXACTO =============
  function onAccionPrincipalClick(){
    try {
      // Delegamos todo (confirm + notificaciones) a guardarFactura()
      guardarFactura();
    } catch (e) {
      // log silencioso para no duplicar notificaciones
    }
    // evita cualquier acción extra del botón (por si es <button type="submit">)
    return false;
  }
  // =========== FIN REEMPLAZO EXACTO ===========  

  // ===========================================================
  //  UI: Botón Apertura/Cierre + Modal
  // ===========================================================
  function validateForm(formId) {
      const form = document.getElementById(formId);
      if (!form) {
          return false;
      }
      
      form.classList.remove('was-validated');
      
      if (!form.checkValidity()) {
          form.classList.add('was-validated');
          form.reportValidity();
          
          // Enfocar el primer campo inválido
          const firstInvalid = form.querySelector(':invalid');
          if (firstInvalid) {
              firstInvalid.focus();
          }
          
          return false;
      }
      
      return true;
  }

  function limpiarValidacionFormulario(formId) {
      const form = document.getElementById(formId);
      if (!form) return;
      
      // Remover clase de validación
      form.classList.remove('was-validated');
      
      // Limpiar estilos de campos
      const campos = form.querySelectorAll('.form-control, .form-select');
      campos.forEach(campo => {
          campo.classList.remove('is-valid', 'is-invalid');
      });
      
      // Ocultar mensajes de error
      const mensajesError = form.querySelectorAll('.invalid-feedback');
      mensajesError.forEach(mensaje => {
          mensaje.style.display = 'none';
      });
  }

  // --- Helper para abrir modales con BS4 (jQuery) y BS5 (todas las versiones)
  var cajeroActualId = 0;

  function getCajero() {
    var url = BASE + 'core/getCajero.php';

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
      cajeroActualId = parseInt(id, 10) || 0;
      // Apertura de caja (como ya lo tenías)
      $('#formAperturaCaja #colaboradores_id_apertura').val(id);
      $('#formAperturaCaja #usuario_apertura').val(nom);
      $('#cajero-nombre').text('Cajero: ' + nom);
    })
    .fail(function(xhr){

    });
  }

  function findProductoById(pid){
    pid = String(pid);
    return productos.find(p => String(p.productos_id) === pid);
  }

  // ==== ESTACIONES (Cocina/Barra) ====
  function normalizeEstacion(cat){
    // tomar la mejor fuente, recortar y bajar a minúsculas
    let est = (cat.estacion || cat.station || cat.ruta || cat.tipo || '')
      .toString()
      .trim()          // <- importante para "cocina " / " barra"
      .toLowerCase();
  
    // alias comunes por si llegan de BD/servicios
    if (est === 'kitchen' || est === 'cuisine') est = 'cocina';
    if (est === 'bar' || est === 'barra de tragos') est = 'barra';
  
    // compatibilidad con flags antiguos
    if (!est) {
      if (String(cat.es_cocina || '').trim() === '1') est = 'cocina';
      else if (String(cat.es_barra || '').trim() === '1') est = 'barra';
      else est = 'ninguna';
    }
  
    if (!['cocina','barra','ninguna'].includes(est)) est = 'ninguna';
    return est;
  }  

  function estacionSeleccionadaUI(){
    // En modo genérico los grupos Cocina/Barra no forman parte de la experiencia.
    if (!usaComandasOperacion()) return 'todas';
    const r = document.querySelector('#filtro-estacion input[name="filEst"]:checked');
    return r ? r.value : 'todas';
  }

  function setMesaSeleccionadaUI(nombreMesa) {
    if (!mesaSeleccionadaElement) return;
    const id = nombreMesa && mesaSeleccionada?.id;
    $(mesaSeleccionadaElement).val(id ? String(id) : '').trigger('change.select2');
  }

  // Asume que tienes: const clienteInfoElement = document.getElementById('cliente-info');
  function setClienteInfoUI({ clientes_id = 1, nombre = 'Consumidor final', rtn = '' } = {}) {
    if (!clienteInfoElement) return;
  
    // Asegurar la estructura (icono + .cli-datos con nombre y RTN)
    let datos = clienteInfoElement.querySelector('.cli-datos');
    if (!datos) {
      clienteInfoElement.innerHTML = `
        <input type="hidden" class="cli-id" id="clientes_id" name="clientes_id" value="0">
        <span class="cli-datos">
          <span class="cli-nombre-wrap"><i class="fas fa-user"></i><span class="cli-nombre"></span></span>
          <small class="cli-rtn-wrap is-hidden"><i class="fas fa-id-card"></i><span class="cli-rtn-label">RTN</span><span class="cli-rtn"></span></small>
        </span>
      `;
      datos = clienteInfoElement.querySelector('.cli-datos');
    }
  
    const elId = clienteInfoElement.querySelector('.cli-id');
    const elNombre = clienteInfoElement.querySelector('.cli-nombre');
    const elWrap = clienteInfoElement.querySelector('.cli-rtn-wrap');
    const elRtn = clienteInfoElement.querySelector('.cli-rtn');
  
    // CORRECCIÓN: Usar value en lugar de .val()
    elId.value = clientes_id;
    
    // Setear nombre
    elNombre.textContent = (nombre || 'Consumidor final').trim();
  
    // Mostrar/ocultar RTN debajo del nombre
    const hasRtn = !!(rtn && String(rtn).trim());
    if (hasRtn) {
      elRtn.textContent = String(rtn).trim();
      elWrap.classList.remove('is-hidden');
    } else {
      elRtn.textContent = '';
      elWrap.classList.add('is-hidden');
    }
  }

  /**
   * Habilita/deshabilita la UI según el estado de la caja
   * @param {boolean} abierta
   */
  function toggleUIForCajaAbierta(abierta) {
    var disable = !abierta;

    // Bloquear botones principales
    $('#btn-guardar').prop('disabled', disable);
    $('#btn-cerrar').prop('disabled', disable);
    $('#btn-cobrar-mesa').prop('disabled', disable);
    $('#btn-factura-recurrente').prop('disabled', disable).attr('aria-disabled', disable ? 'true' : 'false');
    
    // Bloquear otros elementos de la UI (manteniendo tu código original)
    $('#agregar-producto').prop('disabled', disable);
    $('#procesar-factura-top, #procesar-factura-bottom').prop('disabled', disable);
    $('#cancelar-factura-top, #cancelar-factura-bottom').prop('disabled', disable);

    $('#cliente-select, #vendedor-select, #producto-select, #cantidad, #descuento, #codigo-barra, #notas')
      .prop('disabled', disable);

    // Refrescar selects bootstrap-select
    if ($('#cliente-select').hasClass('selectpicker')) $('#cliente-select').selectpicker('refresh');
    if ($('#vendedor-select').hasClass('selectpicker')) $('#vendedor-select').selectpicker('refresh');
    if ($('#producto-select').hasClass('selectpicker')) $('#producto-select').selectpicker('refresh');

    updateAccionPrincipalUI();

    if (isMobileAssistantActive()) rsMobileUpdate();
  }

// ==============================
// ATAJOS DE TECLADO – SOLO combinaciones (evita disparos al escribir)
// Windows/Linux: Ctrl; Mac: Cmd (metaKey)
// Algunas acciones usan Alt para no chocar con el navegador
// ==============================
function initHotkeys(){
  const clickFirst = (selectors=[])=>{
    for (const sel of selectors){
      const el = document.querySelector(sel);
      if (el && !el.disabled){ el.click(); return true; }
    }
    return false;
  };
  const focusFirst = (selectors=[])=>{
    for (const sel of selectors){
      const el = document.querySelector(sel);
      if (el){ el.focus(); el.select && el.select(); return true; }
    }
    return false;
  };

  // Mapa de combinaciones seguras
  // ctrlOrMeta = Ctrl (Win/Linux) o Cmd (Mac)
  // alt = true para combos que podrían chocar con atajos del navegador
  const HK = [
    // Comanda
    { key:'g', ctrlOrMeta:true, alt:false, type:'click', targets:['#btn-guardar'] },
    { key:'i', ctrlOrMeta:true, alt:false, type:'click', targets:['#btn-imprimir'] },
    { key:'l', ctrlOrMeta:true, alt:true,  type:'click', targets:['#btn-limpiar'] },
    { key:'x', ctrlOrMeta:true, alt:true,  type:'click', targets:['#btn-cerrar'] },
    { key:'f', ctrlOrMeta:true, alt:true,  type:'focus', targets:['#buscar-producto'] },
    { key:'v', ctrlOrMeta:true, alt:true,  type:'toggleView' },

    // Gestión
    { key:'m', ctrlOrMeta:true, alt:false, type:'click', targets:['#btn-nueva-mesa'] },
    { key:'c', ctrlOrMeta:true, alt:true,  type:'click', targets:['#btn-cambiar-cliente'] },
    { key:'r', ctrlOrMeta:true, alt:true,  type:'click', targets:['#btn-nuevo-cliente-rapido', '#btn-nuevo-cliente'] },
    { key:'p', ctrlOrMeta:true, alt:true,  type:'click', targets:['#btn-nuevo-producto'] },
    { key:'k', ctrlOrMeta:true, alt:true,  type:'click', targets:['#btn-nueva-categoria'] },
    { key:'b', ctrlOrMeta:true, alt:true,  type:'click', targets:['#btn-gestionar-combos'] },
  ];

  document.addEventListener('keydown', (e)=>{
    // Requiere SIEMPRE ctrl/meta: sin modificadores, no hacemos nada.
    const ctrlOrMeta = !!e.ctrlKey || !!e.metaKey;
    if (!ctrlOrMeta) return;

    const alt = !!e.altKey;
    const k   = (e.key || '').toLowerCase();

    // Si estás escribiendo en inputs/selects/textarea, SÍ permitimos combos (porque llevan Ctrl/Cmd)
    // Esto NO interfiere con texto normal (no hay letra suelta).
    const match = HK.find(h => h.key === k && h.ctrlOrMeta === true && (!!h.alt) === alt);
    if (!match) return;

    // Evita que el navegador se “robe” el atajo (ej. Ctrl+P, Ctrl+F, etc.)
    // OJO: Nosotros solo usamos 'i' (imprimir), NO 'p'; y usamos Alt para F, P, etc., así que es seguro.
    e.preventDefault();

    if (match.type === 'click'){ clickFirst(match.targets); return; }
    if (match.type === 'focus'){ focusFirst(match.targets); return; }
    if (match.type === 'toggleView'){
      const panelProductos = document.getElementById('panel-productos');
      const panelComanda   = document.getElementById('panel-comanda');
      const btnVerProd     = document.getElementById('btn-mostrar-productos');
      const btnVerCom      = document.getElementById('btn-mostrar-comanda');

      const productosVisibles = panelProductos && panelProductos.style.display !== 'none';
      if (productosVisibles){
        if (btnVerCom) btnVerCom.click();
        else {
          if (panelProductos) panelProductos.style.display = 'none';
          if (panelComanda)   panelComanda.style.display   = '';
        }
      } else {
        if (btnVerProd) btnVerProd.click();
        else {
          if (panelProductos) panelProductos.style.display = '';
          if (panelComanda)   panelComanda.style.display   = 'none';
        }
      }
    }
  });
}
  // ===========================================================
  //  AJAX de backend
  // ===========================================================

  // 1) Consulta si la caja está abierta (1) o cerrada (2) SIN bloquear la interfaz
  async function getConsultarAperturaCaja() {
    try {
      const datos = await restPost('loadCajaActiva');
      if (datos?.status !== true) return null;
      return datos.caja ? 1 : 2;
    } catch (_) {
      return null;
    }
  }

  // 2) Contador SAR, protegido contra solicitudes solapadas
  function getTotalFacturasDisponibles() {
    if (contadorSarEnCurso) return Promise.resolve(null);
    contadorSarEnCurso = true;

    return $.ajax({
      type: 'POST',
      url: BASE + 'core/getTotalFacturasDisponibles.php?_=' + Date.now(),
      dataType: 'json',
      timeout: REQUEST_TIMEOUT_MS
    })
      .done(function (datos) {
        if (!datos || typeof datos.facturasPendientes === 'undefined') {
          showErrorState();
          return;
        }
        facturasDisponibles = Number(datos.facturasPendientes) || 0;
        renderCounter(datos);
      })
      .fail(function () {
        showErrorState();
      })
      .always(function () {
        contadorSarEnCurso = false;
      });
  }

  function showErrorState(){ if (typeof paintCounterError === 'function') paintCounterError(); } 

  // Abre modal para APERTURA
  function presentarModalCaja(cerrar, control) {
    const modal = $('#modal_apertura_caja');
    const form = $('#formAperturaCaja');
    $('#titulo-modal-caja').text(cerrar ? 'Cierre de caja' : 'Apertura de caja');
    $('#subtitulo-modal-caja').text(cerrar ? 'Finaliza la operación de tu punto de venta.' : 'Inicia la operación de tu punto de venta.');
    $('#datos-modal-caja').text(cerrar ? 'Datos de cierre' : 'Datos de apertura');
    $('#open_caja').toggle(!cerrar);
    $('#close_caja').toggle(cerrar);
    $('#monto_apertura_grupo').toggle(!cerrar);
    $('#rs-caja-observaciones').prop('hidden', cerrar);
    $('#observacion_apertura').prop('disabled', cerrar);
    $('#monto_apertura').prop({ required:!cerrar, disabled:cerrar }).attr('min', '0');
    $('#rs-caja-arqueo').prop('hidden', !cerrar);
    $('#rs-efectivo-contado').prop({ required:cerrar, disabled:!cerrar });
    $('#rs-observacion-cierre').prop('disabled', !cerrar);
    const esperado = $('#caja-activa-efectivo').data('calculado');
    const contado = $('#rs-efectivo-contado');
    const recalcularArqueo = () => {
      const diferencia = contado.val() === '' ? null : Number(contado.val()) - esperado;
      $('#rs-resumen-arqueo').text(Number.isFinite(esperado)
        ? 'Efectivo esperado ' + rsFacturaMoney(esperado) + (diferencia === null ? '' : ' · Diferencia ' + rsFacturaMoney(diferencia))
        : 'Efectivo esperado no disponible.');
    };
    contado.off('input.rsArqueo').on('input.rsArqueo',recalcularArqueo);
    if (cerrar) recalcularArqueo();
    form.attr({ 'data-form': 'save', 'action': BASE + (cerrar ? 'ajax/addCierreCajaFacturasAjax.php' : 'ajax/addAperturaCajaAjax.php') });
    modal.off('shown.bs.modal.rsCaja').one('shown.bs.modal.rsCaja', function () {
      form.trigger('izzy:form-baseline');
      if (matchMedia('(pointer:fine)').matches) {
        if (cerrar) $('#rs-efectivo-contado').trigger('focus');
        else $('#monto_apertura').trigger('focus');
      }
    });
    modal.modal({show:false, keyboard:true, backdrop:'static'}).modal('show', control);
  }

  // ===== Verificación de estado de caja y bloqueo de UI =====
  async function verificarAperturaCaja() {
    if (cajaCheckEnCurso) return null;
    cajaCheckEnCurso = true;
    try {
      const estado = await getConsultarAperturaCaja();

      // null = no hubo respuesta confiable. Conservamos exactamente
      // el último estado visual; jamás mostramos "caja cerrada" por timeout.
      if (estado !== 1 && estado !== 2) {
        await getTotalFacturasDisponibles();
        return ultimoEstadoCajaConfirmado;
      }

      const nuevoAbierta = (estado === 1);
      const cambioReal = (ultimoEstadoCajaConfirmado === null || ultimoEstadoCajaConfirmado !== estado);

      cajaAbierta = nuevoAbierta;

      // Solo tocamos el DOM si el servidor confirmó un cambio real.
      // Así desaparece el efecto Aperturar/Cerrar/No disponible durante polling.
      if (cambioReal) {
        ultimoEstadoCajaConfirmado = estado;

        const caja = document.getElementById('btn-apertura-caja');
        if (caja) {
          caja.disabled = false;
          caja.dataset.abierta = cajaAbierta ? '1' : '0';
          caja.title = cajaAbierta ? 'Administrar caja' : 'Abrir caja';
          caja.setAttribute('aria-label', cajaAbierta ? 'Administrar caja abierta' : 'Abrir caja');
          caja.querySelector('span').textContent = cajaAbierta ? 'Caja abierta' : 'Abrir caja';
          caja.querySelector('i').className = cajaAbierta ? 'fas fa-cash-register' : 'fas fa-lock-open';
        }

        toggleUIForCajaAbierta(cajaAbierta);
      }

      await getTotalFacturasDisponibles();
      return estado;
    } catch (e) {
      // Mantener la interfaz estable ante errores transitorios.
      return ultimoEstadoCajaConfirmado;
    } finally {
      cajaCheckEnCurso = false;
    }
  }

  // Si el modal se cierra, revalida
  $(document).on('hidden.bs.modal', '#modal_apertura_caja', function () {
    verificarAperturaCaja();
  });

  // ===========================================================
  //  UI: Contador SAR
  // ===========================================================
  function renderCounter(datos) {
    var count = Number(datos.facturasPendientes) || 0;
    var daysLeft = parseInt(datos.contador, 10);
    var fechaLimite = datos.fechaLimite;

    var state = getCurrentState(count, daysLeft, fechaLimite, datos.estado);
    var cfg = getStateConfig(state, count, daysLeft, fechaLimite);

    var $counter = $('#factura-counter');
    if (!$counter.length) return;

    // icono
    if ($counter.find('i').length) {
      $counter.find('i').first().attr('class', cfg.icon);
    } else {
      $counter.prepend('<i class="' + cfg.icon + '"></i> ');
    }

    // valor + hint
    var $value = $('#factura-disponibles');
    if (!$value.length) {
      $counter.append('<span id="factura-disponibles" class="counter-value"></span>');
      $value = $('#factura-disponibles');
    }
    $value.text(cfg.mainText);
    $counter.find('.rs-facturas-movil').text('Facturas (' + count + ')');
    $counter.find('summary').attr('aria-label', cfg.mainText + '. Consultar disponibilidad fiscal y vigencia del CAI');

    const detail = document.getElementById('rs-fiscal-info');
    if (detail) detail.textContent = new Intl.NumberFormat('es-HN').format(count) + ' facturas disponibles';
    const vigencia = document.querySelector('[data-rs-fiscal-vigencia]');
    if (vigencia) {
      const iso = /^\d{4}-\d{2}-\d{2}/.exec(String(fechaLimite))?.[0];
      const dia = iso ? new Date(iso + 'T12:00:00') : null;
      const fecha = vigencia.querySelector('time');
      fecha.textContent = dia && !isNaN(dia) ? new Intl.DateTimeFormat('es-HN',{dateStyle:'medium'}).format(dia) : 'Sin definir';
      vigencia.hidden = false;
    }
    $counter.find('.counter-hint').html(cfg.hintHtml || '');

    // clases de estado
    $counter
      .removeClass(function (i, c) { return (c.match(/\bcounter-\S+/g) || []).join(' '); })
      .addClass(cfg.class);

    lastState = state;

    updateButtonsState(count, fechaLimite, daysLeft);
  }

  function paintCounterError() {
    var $counter = $('#factura-counter');
    if (!$counter.length) return;
    if ($counter.find('i').length) $counter.find('i').first().attr('class', 'fas fa-exclamation-circle');
    var $value = $('#factura-disponibles');
    if (!$value.length) {
      $counter.append('<span id="factura-disponibles" class="counter-value"></span>');
      $value = $('#factura-disponibles');
    }
    $value.text('CAI sin confirmar');
    $counter.find('.rs-facturas-movil').text('CAI');
    fiscalDisponible = false;
    updateAccionPrincipalUI();
    $('#rs-fiscal-info').text('No se pudo consultar la disponibilidad fiscal.');
    $('[data-rs-fiscal-vigencia]').prop('hidden',true);
    $counter.find('.counter-hint').empty();
    $counter
      .removeClass(function (i, c) { return (c.match(/\bcounter-\S+/g) || []).join(' '); })
      .addClass('counter-danger');
  }

  function getCurrentState(count, daysLeft, fechaLimite, estadoFiscal) {
    if (!fechaLimite || String(fechaLimite).trim() === 'Sin definir') return 'no-config';
    if (estadoFiscal === 'no_iniciada') return 'upcoming';
    if (daysLeft < 0) return 'expired';
    if (count <= 0) return 'blocked';
    if (daysLeft <= 5) return 'danger';
    if (count <= 9) return 'danger';
    if (count <= 30) return 'warning';
    return 'normal';
  }

  /**
   * Devuelve la config visual del contador SAR.
   * @param {('normal'|'warning'|'danger'|'expired'|'blocked'|'no-config'|string)} state
   * @param {number} count        Cantidad de facturas disponibles
   * @param {?number} daysLeft    Días para vencer (negativo = vencido). Puede ser null/undefined.
   * @param {?string|Date} fechaLimite  (Opcional) fecha de límite, solo informativo
   */
  function getStateConfig(state, count, daysLeft, fechaLimite) {
    // Sanitizar entradas
    var nCount = Number.isFinite(Number(count)) ? Number(count) : 0;
    var nDays  = (typeof daysLeft === 'number' && Number.isFinite(daysLeft)) ? daysLeft : null;

    // Texto principal
    var main = nCount.toLocaleString('es-HN') + (nCount === 1 ? ' factura disponible' : ' facturas disponibles');

    // Hint dinámico (solo cuando faltan <= 5 días)
    var hint = '';
    if (nDays !== null && nDays <= 5) {
      if (nDays < 0)       hint = 'Autorizaciones vencidas';
      else if (nDays === 0) hint = 'Vencen hoy';
      else                  hint = 'Vencen en ' + nDays + ' día(s)';
    }

    // (Opcional) agrega fecha límite al hint si la tienes y aplica
    if (hint && fechaLimite) {
      try {
        var d = (fechaLimite instanceof Date) ? fechaLimite : new Date(String(fechaLimite).replace(' ', 'T'));
        if (!Number.isNaN(d.getTime())) {
          var fechaTxt = d.toLocaleDateString('es-HN', { year:'numeric', month:'2-digit', day:'2-digit' });
          hint += ' · límite: ' + fechaTxt;
        }
      } catch (_e) { /* noop */ }
    }

    var hintHtml = hint ? ('<small class="d-block">' + hint + '</small>') : '';

    // Enlaces reutilizables
    var linkHtml = function (texto) {
      return '<small class="d-block"><a href="' + BASE + 'secuencia/" target="_blank" rel="noopener" class="text-white text-decoration-underline">' + texto + '</a></small>';
    };
    var linkCfg = linkHtml('Configurar');
    var linkUpd = linkHtml('Actualizar');

    // Tabla de estados
    var configs = {
      normal:     { icon:'fas fa-file-invoice',         class:'counter-normal',     mainText: main,                         hintHtml: hintHtml },
      warning:    { icon:'fas fa-hourglass-half',       class:'counter-warning',    mainText: main,                         hintHtml: hintHtml },
      danger:     { icon:'fas fa-exclamation-triangle', class:'counter-danger',     mainText: main,                         hintHtml: hintHtml },
      upcoming:   { icon:'fas fa-calendar-alt',   class:'counter-warning',   mainText:main, estadoTexto:'CAI aún no vigente',      hintHtml:linkCfg },
      expired:    { icon:'fas fa-calendar-times', class:'counter-expired',   mainText:main, estadoTexto:'Autorización vencida',    hintHtml:linkUpd },
      blocked:    { icon:'fas fa-ban',            class:'counter-blocked',   mainText:main, estadoTexto:'Límite alcanzado',        hintHtml:linkCfg },
      'no-config':{ icon:'fas fa-calendar-times', class:'counter-no-config', mainText:main, estadoTexto:'Sin autorización activa', hintHtml:linkCfg }
    };

    return configs[state] || configs.normal;
  }

  // Habilitar / deshabilitar acciones según caja + SAR
  function updateButtonsState(count, fechaLimite, daysLeft) {
    fiscalDisponible = count > 0 && Boolean(fechaLimite) && String(fechaLimite).trim() !== 'Sin definir'
      && daysLeft >= 0 && !['upcoming','expired','blocked','no-config'].includes(lastState);
    updateAccionPrincipalUI();
  }

  function setupEventListeners() {
    document.getElementById('rs-filtros-catalogo')?.addEventListener('click', function () {
      const abierto = this.closest('.productos-panel').classList.toggle('rs-filtros-abiertos');
      this.setAttribute('aria-expanded', String(abierto));
    });
    const workspace = panelProductos?.closest('.rs-workspace');
    document.addEventListener('izzy:pedido-qr-recibido', () => {
      cargarMesas();
      if (document.getElementById('modal-cuentas-abiertas')?.classList.contains('show')) cargarCuentasAbiertasUI();
    });
    const expandir = document.getElementById('rs-expandir-catalogo');
    function presentarCatalogo(expandido) {
      if (!workspace || !expandir) return;
      workspace.classList.toggle('rs-catalogo-expandido', expandido);
      expandir.setAttribute('aria-pressed', String(expandido));
      expandir.title = expandido ? 'Restaurar catálogo' : 'Expandir catálogo';
      expandir.setAttribute('aria-label', expandir.title);
      expandir.firstElementChild.className = expandido ? 'fas fa-compress' : 'fas fa-expand';
    }
    expandir?.addEventListener('click', () => presentarCatalogo(expandir.getAttribute('aria-pressed') !== 'true'));
    workspace?.addEventListener('keydown', event => {
      if (event.key !== 'Escape' || expandir?.getAttribute('aria-pressed') !== 'true') return;
      presentarCatalogo(false);
      expandir.focus();
    });
    workspace?.querySelectorAll('[data-rs-vista]').forEach(button => {
      button.addEventListener('click', () => rsMobileSetStep(button.dataset.rsVista));
    });
    workspace?.querySelectorAll('[data-rs-accion]').forEach(button => {
      button.addEventListener('click', () => document.getElementById(button.dataset.rsAccion)?.click());
    });
    $(mesaSeleccionadaElement).on('change.restMesa', function () {
      if (!this.disabled) elegirMesa(Number(this.value), false);
    });
    if (buscarMesaRapido) {
      buscarMesaRapido.addEventListener('input', function(){ filtroMesaRapido=this.value||''; paginaMesas=1; renderizarMesas(); });
      buscarMesaRapido.addEventListener('keydown', function(e){ if(e.key==='Escape'){ this.value=''; filtroMesaRapido=''; paginaMesas=1; renderizarMesas(); } });
    }
    // Delegación: selección/deselección de mesa sin ocuparla por el simple clic
    document.addEventListener('click', function(e){
      const tile = e.target.closest(MESA_TILE_SELECTOR);
      if (!tile) return;
      if (e.target.closest('.mesa-actions')) return;

      const mesaId = parseInt(tile.getAttribute('data-mesa-id'), 10);
      elegirMesa(mesaId, true);
    });

    function elegirMesa(mesaId, desdeTarjeta) {
      const mesa = mesas.find(m => Number(m.id || m.mesa_id) === mesaId);
      if (mesaId && !mesa) return;
      const estado = String(mesa?.estado || 'disponible').toLowerCase();
      if (estado === 'mantenimiento') {
        showAlert('warning','Mesa no disponible','La mesa se encuentra en mantenimiento.');
        return;
      }

      const actualId = mesaSeleccionada && Number(mesaSeleccionada.id || mesaSeleccionada.mesa_id || mesaSeleccionada || 0);
      if (!mesaId || (desdeTarjeta && actualId === mesaId)) {
        // Quitar selección NO libera ni cancela una cuenta guardada.
        // Todo cambio que todavía no fue Guardado/Enviado se descarta localmente.
        // Si la mesa tenía una cuenta persistida, al volver a abrirla se reconstruye
        // exclusivamente desde el servidor.
        cargaFacturaMesaSecuencia++;
        mesaSeleccionada = null;
        facturaActual = null;
        limpiarPedidoLocalNoPersistido({limpiarCliente:true, limpiarObservaciones:true});
        setTipoFacturaRestaurante('contado',{silencioso:true});
        setServicioTipo('llevar');
        setMesaSeleccionadaUI(null);
        highlightMesaSeleccionada();
        if (facturaTitle) facturaTitle.innerHTML = usaComandasOperacion()?'<i class="fas fa-receipt"></i> Nueva Comanda':'<i class="fas fa-cash-register"></i> Nueva venta';
        if (btnImprimir) btnImprimir.disabled = true;
        updateAccionPrincipalUI();
        return;
      }

      // Si es reserva, precargar el cliente reservado; la mesa se vuelve ocupada hasta guardar la cuenta.
      if (estado === 'reservada' && mesa.reserva && mesa.reserva.clientes_id) {
        clienteSeleccionado = {
          id: Number(mesa.reserva.clientes_id),
          nombre: mesa.reserva.cliente_nombre || 'Cliente reservado',
          identificacion: mesa.reserva.cliente_rtn || ''
        };
        pintarClienteInfoHeader();
      }

      seleccionarMesa(mesa);
      updateAccionPrincipalUI();
    }

    // Click del botón único (abre el modal correcto)
    $(document).on('click', '#btn-apertura-caja', async function () {
      if (this.disabled) return;
      this.disabled = true;
      try {
        const estado = ultimoEstadoCajaConfirmado ?? await verificarAperturaCaja();
        if (estado === 2) { presentarModalCaja(false, this); return; }
        if (estado !== 1) throw new Error();
        const datos = await restPost('loadCajaActiva');
        if (!datos?.status || !datos.caja) {
          verificarAperturaCaja();
          throw new Error();
        }
        const caja = datos.caja;
        $('#caja-activa-usuario').text(caja.usuario || '');
        $('#caja-activa-numero').text('Apertura #' + caja.apertura_id);
        const fechaTexto = String(caja.fecha_registro || '').replace(' ', 'T');
        const fecha = new Date(fechaTexto + 'Z');
        const fechaValida = Number.isFinite(fecha.getTime());
        $('#caja-activa-fecha').attr('datetime', fechaValida ? fechaTexto : null)
          .text(fechaValida ? fecha.toLocaleDateString('es-HN', {day:'2-digit', month:'2-digit', year:'numeric', timeZone:'UTC'}) : 'No disponible');
        $('#caja-activa-hora').text(fechaValida ? fecha.toLocaleTimeString('es-HN', {timeStyle:'short', timeZone:'UTC'}) : '');
        $('#caja-activa-monto').text(rsFacturaMoney(caja.apertura));
        const movimientos = $('#btn-movimientos-caja-activa').prop('disabled', true).attr('aria-expanded', 'false');
        movimientos.find('span').text('Ver movimientos');
        $('#caja-activa-movimientos').prop('hidden', true);
        $('#caja-activa-movimientos-lista').empty();
        const efectivo = $('#caja-activa-efectivo').text('Consultando…').data('apertura', caja.apertura_id).removeData('calculado');
        $('#modal-caja-activa').modal({backdrop:'static', keyboard:true, show:false}).modal('show', this);
        const body = new URLSearchParams({modo:'caja', apertura_id:caja.apertura_id, origen:'facturacion', solo_mi_caja:'1'});
        fetchWithTimeout(BASE+'core/caja/getCuadreDiaCaja.php', {method:'POST', body})
          .then(respuesta => respuesta.json())
          .then(resultado => {
            if (efectivo.data('apertura') !== caja.apertura_id) return;
            if (!resultado?.success || !Number.isFinite(Number(resultado.resumen?.efectivo_esperado))) throw new Error();
            efectivo.data('calculado',Number(resultado.resumen.efectivo_esperado)).text(rsFacturaMoney(resultado.resumen.efectivo_esperado));
            const lista = $('#caja-activa-movimientos-lista');
            const filas = [
              ['Total cobrado', resultado.resumen.total_cobrado],
              ...(resultado.medios_pago || []).map(item => ['Cobros · ' + item.medio, item.cobrado]),
              ...(resultado.gastos || []).map(item => [item.tipo + ' · ' + item.cuenta, item.monto]),
              ...(resultado.inversiones || []).map(item => [item.tipo + ' · ' + item.cuenta, item.monto])
            ];
            for (const [nombre, monto] of filas) {
              lista.append($('<div>').append($('<dt>').text(nombre), $('<dd>').text(rsFacturaMoney(monto))));
            }
            movimientos.prop('disabled', false);
          })
          .catch(() => {
            if (efectivo.data('apertura') === caja.apertura_id) efectivo.text('No disponible');
          });
      } catch (_) {
        showAlert('warning', 'Caja', 'No se pudo consultar la apertura actual. Intenta de nuevo.');
      } finally {
        this.disabled = false;
      }
    });

    $(document).on('click', '#btn-movimientos-caja-activa', function () {
      const expandido = this.getAttribute('aria-expanded') === 'true';
      $('#caja-activa-movimientos').prop('hidden', expandido);
      this.setAttribute('aria-expanded', String(!expandido));
      this.querySelector('span').textContent = expandido ? 'Ver movimientos' : 'Ocultar movimientos';
      if (!expandido) document.getElementById('caja-activa-movimientos').scrollIntoView({block:'nearest'});
    });

    $(document).on('click', '#btn-cierre-caja-activa', async function () {
      if (this.disabled) return;
      this.disabled = true;
      try {
        const d = await restPost('loadCuentasAbiertas');
        if (!d?.status || !Array.isArray(d.cuentas)) throw new Error();
        const abiertas = d.cuentas.some(c => Number(c.mesa_id || 0) > 0);
        const modal = $('#modal-caja-activa');
        if (abiertas) {
          showAlert('warning', 'Cuentas de mesa abiertas', 'Resuelve las cuentas de mesa abiertas antes de cerrar caja.');
          return;
        }
        modal.one('hidden.bs.modal', () => queueMicrotask(() =>
          presentarModalCaja(true, document.getElementById('btn-apertura-caja'))
        ));
        modal.modal('hide');
      } catch (_) {
        showAlert('warning', 'Caja', 'No se pudieron verificar las cuentas abiertas. Intenta de nuevo.');
      } finally {
        this.disabled = false;
      }
    });

    // ====== Promos: abrir modales
    $('#btn-gestionar-promos').on('click', async function(){
      abrirDialogoRestaurante('#modal-promociones-list');
      await cargarPromocionesListado();
    });

    $('#btn-nueva-promocion, #btn-abrir-nueva-promocion').on('click', function(){
      // reset simple
      $('#form-promocion')[0].reset();
      $('#promo-id').val('');
      $('#promo-tipo').val('PORC').trigger('change.select2');
      $('#promo-aplica-a').val('PRODUCTO').trigger('change.select2');
      $('#titulo-modal-promocion').text('Nueva promoción');
      cargarImagenPromocion(null);
      // limpiar checks de días
      $('.promo-dia').prop('checked', false);

      // LIMPIAR VALIDACIÓN ANTES DE MOSTRAR
      limpiarValidacionFormulario('form-promocion');

      abrirDialogoRestaurante('#modal-promocion');
    });

    $('#btn-asignar-promo-productos').on('click', async function(){
      abrirDialogoRestaurante('#modal-promo-productos');
      renderListLoading($('#pp-listado'), 'Cargando productos asignados…');
      try {
        izzyRefreshSelect2($('#pp-promocion'));
        await llenarSelectsPromoProductos();
      } catch (e) {
        renderListError($('#pp-listado'), e.message || 'No se pudo cargar la información');
        showAlert('error','Error', e.message || 'No se pudo cargar la información de promociones');
      }
    });

    $('#btn-asignar-promo-categorias').on('click', async function(){
      abrirDialogoRestaurante('#modal-promo-categorias');
      renderListLoading($('#pc-listado'), 'Cargando categorías asignadas…');
      try {
        izzyRefreshSelect2($('#pc-promocion'));
        await llenarSelectsPromoCategorias();
      } catch (e) {
        renderListError($('#pc-listado'), e.message || 'No se pudo cargar la información');
        showAlert('error','Error', e.message || 'No se pudo cargar la información de promociones');
      }
    });

    /* ============================================================
    * ========== PROMOS - EVENTOS (dentro de setupEventListeners) =
    * ============================================================ */

    // Guardar promoción (Crear/Actualizar)
    $(document).on('click', '#btn-guardar-promocion', async function(){
      const btn = this;
      if (btn.disabled) return;
      try{
        if (!validateForm('form-promocion')) return;
        const data = recogerFormPromocion();
        const accion = data.promo_id ? 'updatePromocion' : 'savePromocion';
        setButtonBusy(btn, true, data.promo_id ? 'Actualizando…' : 'Guardando…');

        const archivo = document.getElementById('promo-imagen').files[0];
        const res = await apiPromos(accion, {...data, retirar_imagen: retirarImagenPromocion ? 1 : 0}, archivo);
        if(!res || !res.status){ throw new Error(res && res.message ? res.message : 'No se pudo guardar'); }
        const id = Number(data.promo_id || res.promo_id);
        if (archivo || retirarImagenPromocion) versionImagenPromocion = Date.now();
        cargarImagenPromocion({promo_id:id,tiene_imagen:Boolean(archivo || (imagenPromocionActual && !retirarImagenPromocion))});
        $('#promo-id').val(id);
        $('#titulo-modal-promocion').text('Editar promoción');
        showAlert('success','Éxito', data.promo_id ? 'Promoción actualizada' : 'Promoción creada');
        // El modal permanece abierto después de guardar/editar.
        // Solo se cierra por X, botón Cerrar/Cancelar o tecla ESC.

        await Promise.allSettled([
          llenarPromosSelect($('#pp-promocion')),
          llenarPromosSelect($('#pc-promocion')),
          cargarPromocionesListado(),
          refrescarPromocionesCatalogo()
        ]);
      }catch(e){
        showAlert('error','Error', e.message || 'Error al guardar la promoción');
      } finally {
        setButtonBusy(btn, false);
      }
    });

    $('#promo-imagen').on('change', function () {
      const archivo = this.files[0];
      if (archivo?.size > 2 * 1024 * 1024) {
        this.value = '';
        showNotify('error','Promociones','Selecciona una fotografía de hasta 2 MB.');
      }
      pintarImagenPromocion();
    });
    $('#promo-retirar-imagen').on('click', function () {
      const archivo = document.getElementById('promo-imagen');
      retirarImagenPromocion = !archivo.files.length;
      archivo.value = '';
      pintarImagenPromocion();
    });

    $(document).on('click', '.promo-edit', function(){
      const id = parseInt($(this).data('id'), 10);
      if (id) abrirEdicionPromocion(id);
    });
    $(document).on('click', '.promo-retirar', async function () {
      const promocion = promocionesListado.find(item => Number(item.promo_id) === Number(this.dataset.id));
      if (!promocion) return;
      const confirmado = await swal({
        title:'¿Retirar la promoción?',text:promocion.nombre,icon:'warning',
        buttons:['Cancelar','Retirar'],dangerMode:true,closeOnClickOutside:false
      });
      if (!confirmado) return;
      try {
        const resultado = await apiPromos('updatePromocion',{promo_id:promocion.promo_id,estado:0});
        if (!resultado?.status) throw new Error(resultado?.message || 'No se pudo retirar la promoción.');
        await Promise.all([cargarPromocionesListado(),refrescarPromocionesCatalogo()]);
        showNotify('success','Promociones','Promoción retirada del catálogo.');
      } catch (error) {
        showNotify('error','Promociones',error.message);
      }
    });

    if (srvMesa) {
      srvMesa.addEventListener('change', () => setServicioTipo('mesa'));
    }

    if (srvLlevar) {
      srvLlevar.addEventListener('change', () => setServicioTipo('llevar'));
    }

    // Cambiar promo en "Asignar productos": carga la lista asignada
    $(document).on('change', '#pp-promocion', async function(){
      const pid = $(this).val();
      $('#pp-listado').html('');
      if (pid) await cargarAsignadosProductos(pid);
      else { $('#pp-productos').val(null).trigger('change'); renderPromoProductosPicker(window.__promoProductosPicker || []); syncPromoPickerCount('producto'); }
    });

    // Guardar asignación productos -> promo
    $(document).on('click', '#btn-guardar-promo-productos', async function(){
      const btn = this;
      if (btn.disabled) return;
      const promo_id = $('#pp-promocion').val();
      const productos_ids = ($('#pp-productos').val() || []).map(v => parseInt(v,10)).filter(Boolean);
      if(!promo_id){ showAlert('warning','Atención','Seleccione una promoción'); return; }
      if(!productos_ids.length){ showAlert('warning','Atención','Seleccione al menos un producto'); return; }
      try{
        setButtonBusy(btn, true, 'Guardando…');
        const res = await apiPromos('assignPromoProductos', { promo_id, productos_ids });
        if(!res || !res.status){ throw new Error(res && res.message ? res.message : 'No se pudo asignar'); }
        showAlert('success','Éxito','Productos asignados');
        $('#pp-productos').val(null).trigger('change');
        renderPromoProductosPicker(window.__promoProductosPicker || []); syncPromoPickerCount('producto');
        await cargarAsignadosProductos(promo_id);
      }catch(e){
        showAlert('error','Error', e.message || 'Error al asignar productos');
      } finally {
        setButtonBusy(btn, false);
      }
    });

    // Quitar producto de una promo (delegado)
    $(document).on('click', '.pp-del', async function(){
      const producto_id = $(this).data('pid');
      const promo_id    = $(this).data('promo');
      if(!promo_id || !producto_id) return;
      showConfirm('Quitar producto','¿Desea quitar este producto de la promoción?', async ()=>{
        try{
          const res = await apiPromos('removePromoProducto', { promo_id, producto_id });
          if(!res || !res.status){ throw new Error(res && res.message ? res.message : 'No se pudo quitar'); }
          await cargarAsignadosProductos(promo_id);
        }catch(e){
          showAlert('error','Error', e.message || 'Error al quitar producto');
        }
      });
    });

    // Cambiar promo en "Asignar categorías": carga la lista asignada
    $(document).on('change', '#pc-promocion', async function(){
      const pid = $(this).val();
      $('#pc-listado').html('');
      if (pid) await cargarAsignadosCategorias(pid);
      else { $('#pc-categorias').val(null).trigger('change'); renderPromoCategoriasPicker(window.__promoCategoriasPicker || []); syncPromoPickerCount('categoria'); }
    });

    // Guardar asignación categorías -> promo
    $(document).on('click', '#btn-guardar-promo-categorias', async function(){
      const btn = this;
      if (btn.disabled) return;
      const promo_id = $('#pc-promocion').val();
      const categorias_ids = ($('#pc-categorias').val() || []).map(v => parseInt(v,10)).filter(Boolean);
      if(!promo_id){ showAlert('warning','Atención','Seleccione una promoción'); return; }
      if(!categorias_ids.length){ showAlert('warning','Atención','Seleccione al menos una categoría'); return; }
      try{
        setButtonBusy(btn, true, 'Guardando…');
        const res = await apiPromos('assignPromoCategorias', { promo_id, categorias_ids });
        if(!res || !res.status){ throw new Error(res && res.message ? res.message : 'No se pudo asignar'); }
        showAlert('success','Éxito','Categorías asignadas');
        $('#pc-categorias').val(null).trigger('change');
        renderPromoCategoriasPicker(window.__promoCategoriasPicker || []); syncPromoPickerCount('categoria');
        await cargarAsignadosCategorias(promo_id);
      }catch(e){
        showAlert('error','Error', e.message || 'Error al asignar categorías');
      } finally {
        setButtonBusy(btn, false);
      }
    });

    // Quitar categoría de una promo (delegado)
    $(document).on('click', '.pc-del', async function(){
      const categoria_id = $(this).data('cid');
      const promo_id     = $(this).data('promo');
      if(!promo_id || !categoria_id) return;
      showConfirm('Quitar categoría','¿Desea quitar esta categoría de la promoción?', async ()=>{
        try{
          const res = await apiPromos('removePromoCategoria', { promo_id, categoria_id });
          if(!res || !res.status){ throw new Error(res && res.message ? res.message : 'No se pudo quitar'); }
          await cargarAsignadosCategorias(promo_id);
        }catch(e){
          showAlert('error','Error', e.message || 'Error al quitar categoría');
        }
      });
    });

    $(document).off('input.promoPickerProductos','#pp-buscar-producto').on('input.promoPickerProductos','#pp-buscar-producto',function(){ renderPromoProductosPicker(window.__promoProductosPicker || [], this.value); });
    $(document).off('input.promoPickerCategorias','#pc-buscar-categoria').on('input.promoPickerCategorias','#pc-buscar-categoria',function(){ renderPromoCategoriasPicker(window.__promoCategoriasPicker || [], this.value); });

    const categoriaActiva = () => categoriaCatalogo?.value || null;
    let buscarPendiente;
    const aplicarBusqueda = () => {
      clearTimeout(buscarPendiente);
      if (buscarProductoInput?.isConnected) filtrarProductos(buscarProductoInput.value, categoriaActiva());
    };
    buscarProductoInput?.addEventListener('input', () => {
      clearTimeout(buscarPendiente);
      buscarPendiente = setTimeout(aplicarBusqueda, 120);
    });
    buscarProductoInput?.addEventListener('keydown', event => {
      if (event.key !== 'Enter' || event.isComposing) return;
      event.preventDefault();
      clearTimeout(buscarPendiente);
      if (tryBarcodeAdd(buscarProductoInput.value)) buscarProductoInput.value = '';
      aplicarBusqueda();
    });
    btnBuscar?.addEventListener('click', aplicarBusqueda);
    $(categoriaCatalogo).on('change.restCategoria', () => {
      editarCategoriaCatalogo.hidden = !categoriaCatalogo.value;
      aplicarBusqueda();
    });
    editarCategoriaCatalogo?.addEventListener('click', () => {
      const categoria = categorias.find(c => String(c.id) === categoriaCatalogo.value);
      if (categoria) autorizarGestionRestaurante('Editar categoría', () => abrirEdicionCategoria(categoria), categoria.id);
    });
    document.getElementById('rs-escanear')?.addEventListener('click', () => {
      buscarProductoInput?.focus();
      buscarProductoInput?.select();
    });

    // Nueva mesa
    if (btnNuevaMesa) btnNuevaMesa.addEventListener('click', mostrarModalMesa);

    // Guardar mesa (crear/editar)
    if (formMesa) {
      formMesa.addEventListener('submit', function (e) {
        e.preventDefault();
        guardarMesa();
      });
    }

    // Guardar factura
    if (btnGuardar) btnGuardar.addEventListener('click', onAccionPrincipalClick);

    // Otros
    if (btnLimpiar) btnLimpiar.addEventListener('click', limpiarComanda);
    if (btnCerrar) btnCerrar.addEventListener('click', cerrarFactura);

    // Cliente: seleccionar / buscar
    const btnCambiarCliente = document.getElementById('btn-cambiar-cliente');
    if (btnCambiarCliente) btnCambiarCliente.addEventListener('click', mostrarModalCliente);

    const buscarClienteInput = document.getElementById('buscar-cliente');
    if (buscarClienteInput) buscarClienteInput.addEventListener('input', function () { filtrarClientes(this.value); });

    const btnBuscarCliente = document.getElementById('btn-buscar-cliente');
    if (btnBuscarCliente) btnBuscarCliente.addEventListener('click', function (e) {
      e.preventDefault(); filtrarClientes((document.getElementById('buscar-cliente') || {}).value || '');
    });

    // Abrir modal de nuevo cliente (desde selector) y botón rápido en cabecera
    const btnNuevoCliente = document.getElementById('btn-nuevo-cliente');
    const btnNuevoClienteRapido = document.getElementById('btn-nuevo-cliente-rapido');
    if (btnNuevoCliente) btnNuevoCliente.addEventListener('click', abrirModalNuevoCliente);
    if (btnNuevoClienteRapido) btnNuevoClienteRapido.addEventListener('click', abrirModalNuevoCliente);

    // Acciones del modal de clientes
    const btnEditarSel = document.getElementById('btn-editar-cliente-seleccionado');
    const btnSeleccionar = document.getElementById('btn-seleccionar-cliente');
    if (btnEditarSel) btnEditarSel.addEventListener('click', ()=> {
      if (selectedClienteForModal && selectedClienteForModal.id !== 0) {
        autorizarGestionRestaurante('Editar cliente', ()=>abrirEdicionCliente(mapearClienteObjeto(selectedClienteForModal)), selectedClienteForModal && (selectedClienteForModal.clientes_id || selectedClienteForModal.id || ''));
      }
    });
    if (btnSeleccionar) btnSeleccionar.addEventListener('click', confirmarSeleccionCliente);

    // Guardar nuevo/editar cliente
    if (formNuevoCliente) {
      formNuevoCliente.addEventListener('submit', function(e){
        e.preventDefault();
        guardarClienteBasico();
      });
    }

    // Toggle vistas
    if (btnMostrarProductos) btnMostrarProductos.addEventListener('click', () => mostrarVista('productos'));
    if (btnMostrarComanda)   btnMostrarComanda.addEventListener('click', () => mostrarVista('comanda'));

    // Filtro Estación (Todas/Cocina/Barra) — refresca categorías Y productos
    document.querySelectorAll('#filtro-estacion input[name="filEst"]').forEach(radio=>{
      radio.addEventListener('change', ()=> {
        renderizarCategorias();
        filtrarProductos(buscarProductoInput ? buscarProductoInput.value : '');
      });
    });

    // Segmentado estación del modal de Producto.
    // La estación pertenece al PRODUCTO; cambiar Cocina/Barra NO debe borrar la categoría.
    const btnNuevaCategoria = document.getElementById('btn-nueva-categoria');
    const btnNuevoProducto  = document.getElementById('btn-nuevo-producto');

    if (btnNuevaCategoria) btnNuevaCategoria.addEventListener('click', ()=>{
      const inp = document.getElementById('cat-nombre');
      const hid = document.getElementById('cat-id');
      document.getElementById('titulo-modal-categoria') && (document.getElementById('titulo-modal-categoria').textContent = 'Nueva Categoría');
      if (inp) inp.value='';
      if (hid) hid.value='';
    
      setCatEstacion('cocina'); // ← **este es el fix**
    
      if (modalCategoria) abrirDialogoRestaurante(modalCategoria);

      // LIMPIAR VALIDACIÓN ANTES DE MOSTRAR
      limpiarValidacionFormulario('form-categoria');

      if (!matchMedia('(pointer: coarse)').matches) inp?.focus();
    });    

    btnNuevoProducto?.addEventListener('click', () => window.modal_productos(true));
    const btnGuardarCategoria = document.getElementById('btn-guardar-categoria');
    if (btnGuardarCategoria) btnGuardarCategoria.addEventListener('click', guardarCategoriaDesdeModal);
    // Gestión de combos - listeners
    if (btnGestionarCombos) btnGestionarCombos.addEventListener('click', abrirModalCombos);
    if (btnNuevoCombo) btnNuevoCombo.addEventListener('click', ()=> {
      abrirEditorComboNuevo();
    });
    if (btnAddComboItem) btnAddComboItem.addEventListener('click', ()=> addComboItemRow());
    if (btnGuardarCombo) btnGuardarCombo.addEventListener('click', guardarCombo);

    // Delegación: acciones en grid de combos (editar / eliminar)
    if (combosGrid) {
      combosGrid.addEventListener('click', (e)=>{
        const btn = e.target.closest('button[data-action]');
        if (!btn) return;
        const action = btn.getAttribute('data-action');
        const id = btn.getAttribute('data-id');
        if (!id) return;
        if (action === 'edit') abrirEditorComboExistente(parseInt(id,10));
        if (action === 'delete') eliminarCombo(parseInt(id,10));
      });
    }

    if (btnAddRegla) btnAddRegla.addEventListener('click', ()=>{
      const cur = collectReglasCategoria();
      cur.push({ categoria_id: (categorias[0]?.id || null), max_seleccion: 1 });
      renderReglasCategoria(cur);
    });

    // Delegación: quitar fila en items de combo
    const comboItemsContainer = document.getElementById('combo-items-container');
    if (comboItemsContainer) {
      comboItemsContainer.addEventListener('click', (e)=>{
        const btn = e.target.closest('button[data-remove-row="1"]');
        if (!btn) return;
        const row = btn.closest('.component-row');
        if (row && row.parentNode) {
          row.parentNode.removeChild(row);
          reindexComboItems();
        }
      });
    }

    // Exponer refrescar clientes al global
    window.refrescarClientes = function (nuevoCliente) {
      cargarClientes().then(() => {
        if (nuevoCliente && nuevoCliente.clientes_id) {
          clienteSeleccionado = {
            id: nuevoCliente.clientes_id,
            nombre: nuevoCliente.nombre || 'Cliente',
            identificacion: (nuevoCliente.identificacion || nuevoCliente.rtn || '').trim()
          };
          pintarClienteInfoHeader();
        }
      });
    };    
  }

  /* ============================================================
  * ===== PROMOS - FUNCIONES (fuera de setupEventListeners) =====
  *    PÉGALAS en el mismo archivo, dentro del scope de
  *    DOMContentLoaded, por ejemplo después de tus helpers de
  *    productos/categorías y antes de "/* ========= Helpers =========
  * ============================================================ */
  // URL de AJAX
  const AJAX_PROMOS = BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php';

  // Post JSON con manejo de error
  async function apiPromos(action, data, archivo){
    data = {...data, csrf:document.getElementById('form-promocion')?.dataset.csrf};
    const payload = {method:'POST'};
    if (archivo) {
      const form = new FormData();
      form.set('action', action);
      Object.entries(data).forEach(([clave, valor]) => form.set(clave, valor ?? ''));
      form.set('imagen_promocion', archivo);
      payload.body = form;
    } else {
      payload.headers = {'Content-Type':'application/json'};
      payload.body = JSON.stringify({action, data});
    }
    const r = await fetchWithTimeout(AJAX_PROMOS, {
      ...payload
    });
    let j=null; try{ j = await r.json(); }catch(_){}
    return j;
  }

  let imagenPromocionActual = '';
  let imagenPromocionTemporal = '';
  let retirarImagenPromocion = false;
  let versionImagenPromocion = 0;

  function urlImagenPromocion(promo) {
    return promo?.tiene_imagen ? `${AJAX_PROMOS}?imagen_promocion=${Number(promo.promo_id)}&v=${versionImagenPromocion}` : '';
  }

  function cargarImagenPromocion(promo) {
    document.getElementById('promo-imagen').value = '';
    imagenPromocionActual = urlImagenPromocion(promo);
    retirarImagenPromocion = false;
    pintarImagenPromocion();
  }

  function pintarImagenPromocion() {
    if (imagenPromocionTemporal) URL.revokeObjectURL(imagenPromocionTemporal);
    const archivo = document.getElementById('promo-imagen').files[0];
    imagenPromocionTemporal = archivo ? URL.createObjectURL(archivo) : '';
    const origen = imagenPromocionTemporal || (retirarImagenPromocion ? '' : imagenPromocionActual);
    const vista = document.getElementById('promo-imagen-vista');
    if (origen) vista.src = origen;
    else vista.removeAttribute('src');
    vista.hidden = !origen;
    document.getElementById('promo-retirar-imagen').hidden = !origen;
  }

  // ======= PROMOS: estado y utilidades =======
  const nfHNL = new Intl.NumberFormat('es-HN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const fmtHNL = n => nfHNL.format(Number(n || 0));

  /**
   * Carga las promociones vigentes desde el servidor
   */
  function fetchPromosVigentesProductos() {
    return fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'action=loadPromocionesVigentesProductos'
    })
    .then(r => r.json())
    .then(data => {
      if (data.status && data.promociones) {
        PROMOS_VIGENTES = data.promociones;
      }
      return data;
    })
    .catch(error => {
      return {status: false};
    });
  }

  async function refrescarPromocionesCatalogo() {
    await fetchPromosVigentesProductos();
    filtrarProductos(buscarProductoInput?.value || '',
      categoriaCatalogo?.value || null, true);
  }

  /**
   * Calcula el precio con descuento de promoción
   */
  function precioConPromo(producto, promo) {
    const base = Number(producto.precio_venta || 0);
    if (!promo) return { base, promo: null };

    if (promo.tipo_descuento === 'PORC') {
      const p = Math.max(0, base * (1 - (Number(promo.valor) / 100)));
      return { base, promo: p };
    }
    if (promo.tipo_descuento === 'MONTO') {
      const p = Math.max(0, base - Number(promo.valor));
      return { base, promo: p };
    }
    return { base, promo: null };
  }

  function promocionProducto(productoId) {
    const contrato = window.REST_PRODUCTO;
    if (contrato?.producto === 'pos' && !contrato.capacidades?.some(c => c === 'promociones' || c === 'ofertas')) return null;
    const oferta = PROMOS_VIGENTES[Number(productoId)];
    if (!oferta?.promo_id || countdownLabel(oferta.fin_iso || '') === 'expirada') return null;
    return oferta;
  }

  function precioPromocionalParaComanda(producto) {
    const oferta = promocionProducto(producto.id);
    if (!oferta) return {};
    const { base, promo } = precioConPromo({precio_venta:producto.precio},oferta);
    return promo === null ? {} : { promo_id:Number(oferta.promo_id), descuentoUnitario:base-promo };
  }

  /**
   * Formatea el tiempo restante para una promoción
   */
  function countdownLabel(finISO) {
    try {
      const fin = new Date(finISO.replace(' ', 'T'));
      if (Number.isNaN(fin.getTime())) return '';
      
      const diff = fin - new Date();
      if (diff <= 0) return 'expirada';
      
      const s = Math.floor(diff / 1000);
      const d = Math.floor(s / 86400);
      const h = Math.floor((s % 86400) / 3600);
      const m = Math.floor((s % 3600) / 60);
      
      if (d > 0) return `${d}d ${h}h`;
      if (h > 0) return `${h}h ${m}m`;
      return `${m}m`;
    } catch (e) {
      return '';
    }
  }

  /**
   * Crea el HTML del badge de promoción
   */
  function buildPromoBadge(promo) {
    const tipo = promo.tipo_descuento; // PORC | MONTO
    const fmt = (n) => new Intl.NumberFormat('es-HN', { 
      minimumFractionDigits: 2, 
      maximumFractionDigits: 2 
    }).format(n);
    
    const etiqueta = (tipo === 'PORC') ? 
      `-${promo.valor}%` : 
      `-L ${fmt(promo.valor)}`;
    
    const fin = promo.fin_iso || `${promo.fecha_fin} ${promo.hora_fin || '23:59:59'}`;
    const tooltip = `${promo.nombre || 'Promoción'} · finaliza ${fin}`;

    return `
      <div class="badge-promocion" data-tipo="${escapeHtml(tipo)}" data-tooltip="${escapeHtml(tooltip)}">
        <i class="fas fa-bolt"></i>
        <span class="badge-promo-text">${etiqueta}</span>
        <span class="badge-promo-count" data-ends="${fin}">${countdownLabel(fin)}</span>
      </div>
    `;
  }

  /**
   * Inicia el contador que actualiza los badges de promoción cada 30 segundos
   */
  function startPromosTicker() {
    // Detener ticker anterior si existe
    stopPromosTicker();
    
    PROMOS_TICKER = setInterval(async () => {
      if (document.visibilityState !== 'visible') return;
      const anterior = JSON.stringify(PROMOS_VIGENTES);
      if (!productosContainer?.contains(document.activeElement) &&
        (window.REST_PRODUCTO?.producto !== 'pos' || window.REST_PRODUCTO?.capacidades?.some(c => c === 'promociones' || c === 'ofertas'))) {
        await fetchPromosVigentesProductos();
        if (anterior !== JSON.stringify(PROMOS_VIGENTES)) {
          filtrarProductos(buscarProductoInput?.value || '',categoriaCatalogo?.value || null,true);
        }
      }
      // Actualizar contadores de promociones
      document.querySelectorAll('.badge-promo-count').forEach(el => {
        const fin = el.getAttribute('data-ends');
        if (fin) {
          el.textContent = countdownLabel(fin);
        }
      });
    }, 30000); // 30 segundos
  }

  /**
   * Detiene el contador de promociones
   */
  function stopPromosTicker() {
    if (PROMOS_TICKER) {
      clearInterval(PROMOS_TICKER);
      PROMOS_TICKER = null;
    }
  }

  // Construye el payload desde el form del modal de promoción
  function recogerFormPromocion(){
    const promo_id   = ($('#promo-id').val() || '').trim();
    const empresa_id = parseInt($('#promo-empresa-id').val(),10) || 1;
    const nombre     = ($('#promo-nombre').val() || '').trim();
    const descripcion= ($('#promo-descripcion').val() || '').trim();
    const tipo_descuento = $('#promo-tipo').val();
    const valor      = parseFloat($('#promo-valor').val() || '0') || 0;

    const fecha_inicio = $('#promo-fecha-inicio').val(); // YYYY-MM-DD
    const fecha_fin    = $('#promo-fecha-fin').val();

    // Horario diario opcional
    const usaHorario   = $('#promo-usa-horario').is(':checked');
    const hora_inicio  = usaHorario ? ($('#promo-hora-inicio').val() || null) : null;
    const hora_fin     = usaHorario ? ($('#promo-hora-fin').val() || null) : null;

    // Días de la semana: SET en MySQL => "mon,tue,wed"
    const dias_semana = $('.promo-dia:checked').map(function(){ return $(this).val(); }).get().join(',') || null;

    const prioridad   = parseInt($('#promo-prioridad').val(),10) || 0;
    const aplica_a    = $('#promo-aplica-a').val();  // 'PRODUCTO' | 'CATEGORIA' | 'TODOS'
    const acumula_con_mayoreo = $('#promo-acumula').is(':checked') ? 1 : 0;
    const estado      = $('#promo-estado').is(':checked') ? 1 : 0;

    if(!nombre){ throw new Error('El nombre es obligatorio'); }
    if(!fecha_inicio || !fecha_fin){ throw new Error('Seleccione fecha inicio y fin'); }

    return {
      promo_id: promo_id ? parseInt(promo_id,10) : null,
      empresa_id, nombre, descripcion,
      tipo_descuento, valor,
      fecha_inicio, fecha_fin,
      hora_inicio, hora_fin,
      dias_semana,
      prioridad, aplica_a, acumula_con_mayoreo, estado
    };
  }

  let promocionesListado = [];

  function renderListLoading($container, text){
    if (!$container || !$container.length) return;
    $container.html(`<div class="rs-list-state"><i class="fas fa-spinner fa-spin"></i><span>${escapeHtml(text || 'Cargando…')}</span></div>`);
  }

  function renderListError($container, text){
    if (!$container || !$container.length) return;
    $container.html(`<div class="rs-list-state rs-list-state-error"><i class="fas fa-exclamation-circle"></i><span>${escapeHtml(text || 'No se pudo cargar')}</span></div>`);
  }

  function fmtPromoValor(p){
    return String(p.tipo_descuento || '').toUpperCase() === 'PORC'
      ? `${Number(p.valor || 0).toFixed(2)}%`
      : `L ${fmtHNL(p.valor || 0)}`;
  }

  async function cargarPromocionesListado(){
    const $list = $('#promos-rows');
    if (!$list.length) return;
    renderListLoading($list, 'Cargando promociones…');
    try {
      const res = await apiPromos('loadPromociones', {});
      if (!res || !res.status) throw new Error((res && res.message) || 'No se pudieron cargar las promociones');
      promocionesListado = Array.isArray(res.promociones) ? res.promociones : [];
      $list.empty();
      if (!promocionesListado.length) {
        $list.html('<div class="rs-list-state"><i class="fas fa-tags"></i><span>No hay promociones registradas</span></div>');
        return;
      }
      promocionesListado.forEach(p => {
        const horario = (p.hora_inicio || p.hora_fin) ? `${escapeHtml(p.hora_inicio || '00:00')} - ${escapeHtml(p.hora_fin || '23:59')}` : 'Todo el día';
        const estado = Number(p.estado) === 1 ? 'Activa' : 'Inactiva';
        const estadoClass = Number(p.estado) === 1 ? 'is-active' : 'is-inactive';
        $list.append(`
          <div class="promo-list-item" data-promo-id="${Number(p.promo_id)}">
            <div class="promo-list-main">
              <div class="promo-list-title">${escapeHtml(p.nombre || '')}</div>
              <div class="promo-list-desc">${escapeHtml(p.descripcion || 'Sin descripción')}</div>
            </div>
            <div class="promo-list-field"><span>Descuento</span><strong>${escapeHtml(fmtPromoValor(p))}</strong></div>
            <div class="promo-list-field"><span>Vigencia</span><strong>${escapeHtml(p.fecha_inicio || '')} → ${escapeHtml(p.fecha_fin || '')}</strong><small>${horario}</small></div>
            <div class="promo-list-field"><span>Aplica a</span><strong>${escapeHtml(p.aplica_a || '')}</strong></div>
            <div class="promo-list-field"><span>Prioridad</span><strong>${Number(p.prioridad || 0)}</strong></div>
            <div class="promo-list-field"><span>Estado</span><strong class="promo-state ${estadoClass}">${estado}</strong></div>
            <div class="promo-list-actions dropdown">
              <button type="button" class="btn btn-sm btn-secondary dropdown-toggle" data-toggle="dropdown" aria-expanded="false"><i class="fas fa-cog" aria-hidden="true"></i> Acciones</button>
              <div class="dropdown-menu dropdown-menu-right">
                <button type="button" class="dropdown-item promo-edit" data-id="${Number(p.promo_id)}"><i class="fas fa-edit text-primary mr-1" aria-hidden="true"></i> Editar</button>
                ${Number(p.estado) === 1 ? `<button type="button" class="dropdown-item promo-retirar" data-id="${Number(p.promo_id)}"><i class="fas fa-archive text-danger mr-1" aria-hidden="true"></i> Retirar</button>` : ''}
              </div>
            </div>
          </div>`);
      });
    } catch (e) {
      renderListError($list, e.message || 'No se pudieron cargar las promociones');
    }
  }

  function abrirEdicionPromocion(id){
    const p = promocionesListado.find(x => Number(x.promo_id) === Number(id));
    if (!p) { showAlert('warning','Atención','No se encontró la promoción seleccionada'); return; }
    const form = document.getElementById('form-promocion');
    if (form) form.classList.remove('was-validated');
    $('#promo-id').val(p.promo_id || '');
    cargarImagenPromocion(p);
    $('#promo-nombre').val(p.nombre || '');
    $('#promo-descripcion').val(p.descripcion || '');
    $('#promo-tipo').val(p.tipo_descuento || 'PORC').trigger('change');
    $('#promo-valor').val(Number(p.valor || 0).toFixed(2));
    $('#promo-fecha-inicio').val(p.fecha_inicio || '');
    $('#promo-fecha-fin').val(p.fecha_fin || '');
    const usaHorario = !!(p.hora_inicio || p.hora_fin);
    $('#promo-usa-horario').prop('checked', usaHorario).trigger('change');
    $('#promo-hora-inicio').val((p.hora_inicio || '').substring(0,5));
    $('#promo-hora-fin').val((p.hora_fin || '').substring(0,5));
    $('.promo-dia').prop('checked', false);
    String(p.dias_semana || '').split(',').filter(Boolean).forEach(d => $(`.promo-dia[value="${d}"]`).prop('checked', true));
    $('#promo-prioridad').val(Number(p.prioridad || 0));
    $('#promo-aplica-a').val(p.aplica_a || 'PRODUCTO').trigger('change');
    $('#promo-acumula').prop('checked', Number(p.acumula_con_mayoreo) === 1);
    $('#promo-estado').prop('checked', Number(p.estado) === 1);
    $('#titulo-modal-promocion').text('Editar promoción');
    abrirDialogoRestaurante('#modal-promocion');
  }

  /* ---------- SELECTS (llenado) ---------- */
  async function llenarPromosSelect($sel){
    const res = await apiPromos('loadPromocionesMin', {});
    const list = (res && res.promociones) ? res.promociones : [];
    const selected = String($sel.val() || '');
    $sel.empty().append(`<option value=""></option>`);
    list.forEach(p => {
      const opt = new Option(`${p.nombre}`, p.promo_id, false, selected===String(p.promo_id));
      $sel.append(opt);
    });
    $sel.trigger('change');
  }

  function syncPromoPickerCount(kind){
    const sel = document.getElementById(kind === 'producto' ? 'pp-productos' : 'pc-categorias');
    const count = sel ? Array.from(sel.selectedOptions || []).length : 0;
    const out = document.getElementById(kind === 'producto' ? 'pp-seleccion-count' : 'pc-seleccion-count');
    if (out) out.textContent = `${count} ${kind === 'producto' ? (count===1?'seleccionado':'seleccionados') : (count===1?'seleccionada':'seleccionadas')}`;
  }

  function togglePromoPickerSelection(selectId, value, card, kind){
    const sel = document.getElementById(selectId);
    if (!sel) return;
    const opt = Array.from(sel.options).find(o => String(o.value) === String(value));
    if (!opt) return;
    opt.selected = !opt.selected;
    card.classList.toggle('selected', opt.selected);
    card.setAttribute('aria-pressed', opt.selected ? 'true' : 'false');
    $(sel).trigger('change');
    syncPromoPickerCount(kind);
  }

  function renderPromoProductosPicker(list, query=''){
    const grid = document.getElementById('pp-productos-grid');
    if (!grid) return;
    const q = String(query||'').trim().toLowerCase();
    const sel = document.getElementById('pp-productos');
    const selected = new Set(sel ? Array.from(sel.selectedOptions).map(o=>String(o.value)) : []);
    const items = (list||[]).filter(p => !q || String(p.nombre||'').toLowerCase().includes(q) || String(p.barCode||'').toLowerCase().includes(q));
    if (!items.length){ grid.innerHTML='<div class="promo-picker-empty"><i class="fas fa-search"></i><span>No encontramos productos con ese filtro.</span></div>'; return; }
    grid.innerHTML = items.map(p=>{
      const id=String(p.productos_id); const isSel=selected.has(id);
      const img=p.file_name ? `${SERVERURL}vistas/plantilla/img/products/${encodeURIComponent(p.file_name)}` : `${SERVERURL}vistas/plantilla/img/products/image_preview.png`;
      const est=normalizeEstacion(p);
      return `<button type="button" class="promo-product-card ${isSel?'selected':''}" data-picker-product="${id}" aria-pressed="${isSel?'true':'false'}">
        <span class="promo-card-check"><i class="fas fa-check"></i></span>
        <span class="promo-product-image"><img src="${img}" alt="${escapeHtml(p.nombre||'Producto')}" loading="lazy"></span>
        <span class="promo-product-info"><strong>${escapeHtml(p.nombre||'')}</strong><small>${escapeHtml(p.barCode||'Sin código')}</small>${usaComandasOperacion()?`<em><i class="${est==='barra'?'fas fa-glass-martini-alt':'fas fa-utensils'}"></i> ${escapeHtml(etiquetaEstacion(est==='barra'?'barra':'cocina'))}</em>`:''}</span>
      </button>`;
    }).join('');
    grid.querySelectorAll('[data-picker-product]').forEach(card=> card.addEventListener('click', ()=>togglePromoPickerSelection('pp-productos',card.dataset.pickerProduct,card,'producto')));
  }

  function renderPromoCategoriasPicker(list, query=''){
    const grid = document.getElementById('pc-categorias-grid');
    if (!grid) return;
    const q=String(query||'').trim().toLowerCase();
    const sel=document.getElementById('pc-categorias');
    const selected=new Set(sel ? Array.from(sel.selectedOptions).map(o=>String(o.value)) : []);
    const items=(list||[]).filter(c=>!q || String(c.nombre||'').toLowerCase().includes(q));
    if(!items.length){ grid.innerHTML='<div class="promo-picker-empty"><i class="fas fa-search"></i><span>No encontramos categorías con ese filtro.</span></div>'; return; }
    grid.innerHTML=items.map(c=>{ const id=String(c.id||c.categoria_id); const on=selected.has(id); const est=normalizeEstacion(c); const sub=usaComandasOperacion()?`<small>${est==='ninguna'?'Sin estación sugerida':escapeHtml(etiquetaEstacion(est==='barra'?'barra':'cocina'))}</small>`:''; return `<button type="button" class="promo-category-card ${on?'selected':''}" data-picker-category="${id}" aria-pressed="${on?'true':'false'}"><span class="promo-card-check"><i class="fas fa-check"></i></span><span class="promo-category-icon"><i class="fas fa-layer-group"></i></span><span><strong>${escapeHtml(c.nombre||'')}</strong>${sub}</span></button>`; }).join('');
    grid.querySelectorAll('[data-picker-category]').forEach(card=>card.addEventListener('click',()=>togglePromoPickerSelection('pc-categorias',card.dataset.pickerCategory,card,'categoria')));
  }

  async function llenarProductosSelect($sel){
    const res = await apiPromos('loadProductos', {});
    const list = (res && res.productos) ? res.productos : [];
    window.__promoProductosPicker = list;
    $sel.empty();
    list.forEach(p=>$sel.append(new Option(p.nombre || `Producto ${p.productos_id}`, p.productos_id, false, false)));
    $sel.trigger('change');
    renderPromoProductosPicker(list, (document.getElementById('pp-buscar-producto')||{}).value || '');
    syncPromoPickerCount('producto');
  }

  async function llenarCategoriasSelect($sel){
    const res = await apiPromos('loadCategorias', { estacion:'todas' });
    const list = (res && res.categorias) ? res.categorias : [];
    window.__promoCategoriasPicker = list;
    $sel.empty();
    list.forEach(c=>$sel.append(new Option(c.nombre || `Categoría ${c.id}`, c.id, false, false)));
    $sel.trigger('change');
    renderPromoCategoriasPicker(list, (document.getElementById('pc-buscar-categoria')||{}).value || '');
    syncPromoPickerCount('categoria');
  }

  // Helpers para apertura de modales de asignación
  async function llenarSelectsPromoProductos(){
    await Promise.all([
      llenarPromosSelect($('#pp-promocion')),
      llenarProductosSelect($('#pp-productos'))
    ]);
    // Si la promo ya está seleccionada, cargar asignados
    const pid = $('#pp-promocion').val();
    if (pid) await cargarAsignadosProductos(pid);
  }

  async function llenarSelectsPromoCategorias(){
    await Promise.all([
      llenarPromosSelect($('#pc-promocion')),
      llenarCategoriasSelect($('#pc-categorias'))
    ]);
    const pid = $('#pc-promocion').val();
    if (pid) await cargarAsignadosCategorias(pid);
  }

  /* ---------- Listados asignados + render ---------- */
  async function cargarAsignadosProductos(promo_id){
    const $list = $('#pp-listado');
    renderListLoading($list, 'Cargando productos asignados…');
    try {
      const res = await apiPromos('loadPromoProductos', { promo_id });
      if (!res || !res.status) throw new Error((res && res.message) || 'No se pudieron cargar los productos');
      const items = Array.isArray(res.items) ? res.items : [];
      const selectedIds = items.map(x=>String(x.producto_id || x.productos_id || '')).filter(Boolean);
      $('#pp-productos').val(selectedIds).trigger('change');
      renderPromoProductosPicker(window.__promoProductosPicker || [], (document.getElementById('pp-buscar-producto')||{}).value || '');
      syncPromoPickerCount('producto');
      $list.empty();
      if(!items.length){
        $list.html('<div class="rs-list-state"><i class="fas fa-box-open"></i><span>Sin productos asignados</span></div>');
        return;
      }
      items.forEach(row=>{
        $list.append(`
          <div class="assignment-list-item">
            <div class="assignment-main"><strong>${escapeHtml(row.nombre || '')}</strong><small>${escapeHtml(row.barCode || 'Sin código')}</small></div>
            <button type="button" class="btn btn-sm btn-danger pp-del" data-promo="${Number(promo_id)}" data-pid="${Number(row.producto_id)}" title="Quitar producto"><i class="fas fa-trash"></i></button>
          </div>`);
      });
    } catch (e) {
      renderListError($list, e.message || 'No se pudieron cargar los productos');
    }
  }

  async function cargarAsignadosCategorias(promo_id){
    const $list = $('#pc-listado');
    renderListLoading($list, 'Cargando categorías asignadas…');
    try {
      const res = await apiPromos('loadPromoCategorias', { promo_id });
      if (!res || !res.status) throw new Error((res && res.message) || 'No se pudieron cargar las categorías');
      const items = Array.isArray(res.items) ? res.items : [];
      const selectedIds = items.map(x=>String(x.categoria_id || '')).filter(Boolean);
      $('#pc-categorias').val(selectedIds).trigger('change');
      renderPromoCategoriasPicker(window.__promoCategoriasPicker || [], (document.getElementById('pc-buscar-categoria')||{}).value || '');
      syncPromoPickerCount('categoria');
      $list.empty();
      if(!items.length){
        $list.html('<div class="rs-list-state"><i class="fas fa-layer-group"></i><span>Sin categorías asignadas</span></div>');
        return;
      }
      items.forEach(row=>{
        $list.append(`
          <div class="assignment-list-item">
            <div class="assignment-main"><strong>${escapeHtml(row.nombre || '')}</strong></div>
            <button type="button" class="btn btn-sm btn-danger pc-del" data-promo="${Number(promo_id)}" data-cid="${Number(row.categoria_id)}" title="Quitar categoría"><i class="fas fa-trash"></i></button>
          </div>`);
      });
    } catch (e) {
      renderListError($list, e.message || 'No se pudieron cargar las categorías');
    }
  }

// Utilidad: escapar HTML (si ya tienes escapeHtml, esta usa la tuya)
function escapeHtml(s){ return String(s ?? '').replace(/[&<>"']/g, m=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m])); }

  function mostrarVista(que) {
    if (isMobileAssistantActive()) {
      rsMobileSetStep(que === 'productos' ? 'productos' : 'pedido');
      return;
    }
    if (que === 'productos') {
      if (panelProductos) panelProductos.style.display = '';
      if (panelComanda) panelComanda.style.display = 'none';
      if (btnMostrarProductos) btnMostrarProductos.style.display = 'none';
      if (btnMostrarComanda) btnMostrarComanda.style.display = '';
    } else {
      if (panelProductos) panelProductos.style.display = 'none';
      if (panelComanda) panelComanda.style.display = '';
      if (btnMostrarProductos) btnMostrarProductos.style.display = '';
      if (btnMostrarComanda) btnMostrarComanda.style.display = 'none';
    }
  }

  // ===== ISV (para totales de la comanda) =====
  // MISMA REGLA QUE FACTURA.PHP:
  // isv_id=1 => ISV1 | isv_id=2 => ISV2.
  // No usar isv_tipo_id para decidir la tasa porque ese campo puede repetirse.
  function normalizarValorISVRestaurante(valor){
    if(valor && typeof valor === 'object'){
      if(valor.valor !== undefined) valor = valor.valor;
      else if(Array.isArray(valor) && valor.length) valor = valor[0];
    }
    const n = parseFloat(valor || 0);
    return Number.isFinite(n) ? n : 0;
  }

  async function obtenerISVPorIdRestaurante(isvId){
    const fallback = Number(isvId) === 1 ? 15 : (Number(isvId) === 2 ? 18 : 0);

    try{
      const response = await fetchWithTimeout(BASE + 'core/getISV.php', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},
        body:'isv_id=' + encodeURIComponent(String(isvId))
      });

      const data = await response.json();
      let valor = 0;

      if(data && typeof data === 'object' && !Array.isArray(data) && data.valor !== undefined){
        valor = normalizarValorISVRestaurante(data.valor);
      }else if(Array.isArray(data) && data.length){
        valor = normalizarValorISVRestaurante(data[0]);
      }else{
        valor = normalizarValorISVRestaurante(data);
      }

      return valor > 0 ? valor : fallback;
    }catch(_){
      return fallback;
    }
  }

  async function cargarISV() {
    const tasas = await Promise.all([
      obtenerISVPorIdRestaurante(1),
      obtenerISVPorIdRestaurante(2)
    ]);

    isvRates[1] = Number(tasas[0] || 0);
    isvRates[2] = Number(tasas[1] || 0);

    actualizarEtiquetasISVCabecera();
    return isvRates;
  }

  function formatearTasaISVRestaurante(valor){
    const n = Number(valor || 0);
    if(!Number.isFinite(n)) return '0';
    return Number.isInteger(n) ? String(n) : n.toFixed(2).replace(/\.?0+$/,'');
  }

  function actualizarEtiquetasISVCabecera(){
    if (impuesto1Label) impuesto1Label.textContent = `Impuesto (ISV ${formatearTasaISVRestaurante(isvRates[1])}%):`;
    if (impuesto2Label) impuesto2Label.textContent = `Impuesto (ISV ${formatearTasaISVRestaurante(isvRates[2])}%):`;
  }

  // ===== Mesas =====
  function cargarMesas() {
    return fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'action=loadMesas'
    })
      .then(response => response.json())
      .then(data => {
        if (data.status) {
          mesas = data.mesas;
          if (mesaSeleccionadaElement) {
            mesaSeleccionadaElement.replaceChildren(new Option('Seleccione una mesa', ''), ...mesas.map(mesa => {
              const opcion = new Option('Mesa ' + mesa.numero, mesa.id || mesa.mesa_id);
              opcion.disabled = String(mesa.estado).toLowerCase() === 'mantenimiento';
              return opcion;
            }));
            mesaSeleccionadaElement.disabled = !mesas.some(mesa => String(mesa.estado).toLowerCase() !== 'mantenimiento');
            setMesaSeleccionadaUI(mesaSeleccionada?.numero);
          }
          renderizarMesas();
        }
        else { showAlert('error', 'Error', 'No se pudieron cargar las mesas'); }
      })
      .catch(() => { showAlert('error', 'Error', 'Error al cargar las mesas'); });
  }

  function setServicioTipo(tipo) {
    // Normalizamos a 'mesa' | 'llevar'
    servicioActual = (tipo === 'llevar') ? 'llevar' : 'mesa';
  
    // 1) Refleja en los radios (conserva tu comportamiento original)
    if (servicioActual === 'mesa') {
      if (srvMesa)   srvMesa.checked   = true;
      if (srvLlevar) srvLlevar.checked = false;
    } else {
      if (srvLlevar) srvLlevar.checked = true;
      if (srvMesa)   srvMesa.checked   = false;
    }
  
    // 2) Si es "para llevar", limpiamos mesa seleccionada en estado y en UI
    if (servicioActual === 'llevar') {
      // Estado
      if (typeof mesaSeleccionada !== 'undefined') mesaSeleccionada = null;
      // UI (tu helper)
      if (typeof setMesaSeleccionadaUI === 'function') setMesaSeleccionadaUI(null);
      // Quitar highlight visual de cualquier tile de mesa
      document.querySelectorAll(MESA_TILE_SELECTOR + '.seleccionada')
        .forEach(el => el.classList.remove('seleccionada'));
    }
  
    // 3) Mantén tu lógica visual extra si ya la tenías
    if (typeof toggleServicioUI === 'function') {
      toggleServicioUI(servicioActual);
    }

    document.body && document.body.setAttribute('data-servicio', servicioActual);
    updateAccionPrincipalUI();
  }

  function toggleServicioUI(tipo){
    // Si es "para llevar", no exigimos mesa y mostramos "No seleccionada"
    if (tipo === 'llevar') {
      mesaSeleccionada = null;
      setMesaSeleccionadaUI(null);   // mantiene el ícono y pone "No seleccionada"
      highlightMesaSeleccionada();   // <-- agrega esto para quitar el highlight
    } else {
      if (!mesaSeleccionada) setMesaSeleccionadaUI(null);
    }
  }  

  // Cambios por usuario en el control
  if (servicioSwitch){
    servicioSwitch.addEventListener('change', ()=>{
      setServicioTipo(getServicioTipo());
    });
  }

  // Estado inicial recomendado:
  setServicioTipo('llevar');  // Por defecto funciona como "supermercado"
  setMesaSeleccionadaUI(null);
    
  function mostrarPaginas(contenedor, pagina, total) {
    const inicio = Math.max(1, Math.min(pagina - 1, total - 2));
    const anterior = document.activeElement;
    const paginas = Array.from({length:Math.min(3,total)}, (_, indice) => {
      const numero = inicio + indice;
      const boton = document.createElement('button');
      boton.type = 'button';
      boton.className = 'btn btn-sm';
      boton.dataset.rsPagina = numero;
      boton.textContent = numero;
      boton.setAttribute('aria-label', 'Página ' + numero + ' de ' + total);
      boton.setAttribute('aria-current', numero === pagina ? 'page' : 'false');
      return boton;
    });
    contenedor.replaceChildren(...paginas);
    if (anterior?.dataset?.rsPagina && !anterior.isConnected) {
      contenedor.querySelector('[aria-current="page"]')?.focus({preventScroll:true});
    }
  }

  let filtroEstadoMesa = '';
  let paginaMesas = 1;
  const mesasPorPagina = 6;
  const navegadorMesas = document.getElementById('rs-mesas-paginas');
  navegadorMesas?.addEventListener('click', event => {
    const boton = event.target.closest('[data-mesa-pagina],[data-rs-pagina]');
    if (!boton || boton.disabled) return;
    paginaMesas = boton.dataset.rsPagina ? Number(boton.dataset.rsPagina) : paginaMesas + Number(boton.dataset.mesaPagina);
    renderizarMesas();
  });
  const botonesMesa = document.querySelectorAll('[data-mesa-filtro]');
  botonesMesa.forEach(button => button.addEventListener('click', () => {
    filtroEstadoMesa = button.dataset.mesaFiltro;
    paginaMesas = 1;
    botonesMesa.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
    renderizarMesas();
  }));

  const botonesVista = document.querySelectorAll('[data-catalogo-vista]');
  botonesVista.forEach(button => button.addEventListener('click', () => {
    if (!productosContainer) return;
    productosContainer.classList.toggle('rs-catalog-list', button.dataset.catalogoVista === 'lista');
    botonesVista.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
  }));

  function renderizarMesas() {
    if (!mesasContainer) return;
    mesasContainer.innerHTML = '';
    const todasMesas = Array.isArray(mesas) ? mesas : [];
    const termino = String(filtroMesaRapido || '').toLowerCase().trim();
    const mesasVisibles = todasMesas.filter(m => {
      if (filtroEstadoMesa && String(m.estado || "disponible").toLowerCase() !== filtroEstadoMesa) return false;
      const texto = [m.numero,m.ubicacion,m.estado,m.reserva && m.reserva.cliente_nombre].filter(Boolean).join(' ').toLowerCase();
      return texto.includes(termino);
    });
    const cantidadPaginas = Math.max(1, Math.ceil(mesasVisibles.length / mesasPorPagina));
    paginaMesas = Math.max(1, Math.min(paginaMesas, cantidadPaginas));
    if (navegadorMesas) {
      navegadorMesas.hidden = cantidadPaginas === 1;
      mostrarPaginas(document.getElementById('rs-mesas-pagina-actual'), paginaMesas, cantidadPaginas);
      navegadorMesas.querySelector('[data-mesa-pagina="-1"]').disabled = paginaMesas === 1;
      navegadorMesas.querySelector('[data-mesa-pagina="1"]').disabled = paginaMesas === cantidadPaginas;
    }
    if (mesasCount) mesasCount.textContent = (termino || filtroEstadoMesa) ? `${mesasVisibles.length}/${todasMesas.length}` : String(todasMesas.length);
    if (!todasMesas.length) {
      mesasContainer.innerHTML = `<div class="mesa-empty-state"><i class="fas fa-chair"></i><strong>Sin mesas</strong><span>Crea una con “Nueva”.</span></div>`;
      return;
    }
    if (!mesasVisibles.length) {
      mesasContainer.innerHTML = `<div class="mesa-empty-state"><i class="fas fa-search"></i><strong>Sin coincidencias</strong><span>No hay mesas que coincidan con la búsqueda.</span></div>`;
      return;
    }

    const iconFor = (estado) => {
      switch ((estado || 'disponible').toLowerCase()) {
        case 'ocupada':       return 'fas fa-times-circle';
        case 'reservada':     return 'fas fa-calendar-check';
        case 'mantenimiento': return 'fas fa-tools';
        default:              return 'fas fa-check-circle';
      }
    };

    mesasVisibles.slice((paginaMesas - 1) * mesasPorPagina, paginaMesas * mesasPorPagina).forEach(mesa => {
      const id       = mesa.id || mesa.mesa_id;
      const numero   = mesa.numero;
      const nombreMesa = /^mesa\b/i.test(String(numero)) ? numero : 'Mesa ' + numero;
      const cap      = mesa.capacidad || 4;
      const ubic     = mesa.ubicacion || 'Interior';
      const estado   = (mesa.estado || 'disponible').toLowerCase();
      const reserva  = mesa.reserva || null;

      const mesaElement = document.createElement('div');
      mesaElement.className = `mesa-item ${estado}`;
      mesaElement.setAttribute('data-mesa-id', String(id));
      mesaElement.setAttribute('data-estado', estado);
      mesaElement.setAttribute('data-ocupada', estado === 'ocupada' ? '1' : '0');
      mesaElement.setAttribute('data-nombre', numero);
      if (reserva) mesaElement.title = [reserva.cliente_nombre, reserva.fecha_reserva, reserva.hora_reserva?.slice(0, 5)].filter(Boolean).join(' · ');

      const reservaHtml = reserva ? `
        <div class="mesa-reserva-info">
          <strong><i class="fas fa-user-clock"></i> ${escapeHtml(reserva.cliente_nombre || 'Cliente reservado')}</strong>
          <span>${escapeHtml(reserva.fecha_reserva || '')}${reserva.hora_reserva ? ' · '+escapeHtml(String(reserva.hora_reserva).slice(0,5)) : ''}${reserva.personas ? ' · '+reserva.personas+' pers.' : ''}</span>
        </div>` : '';

      mesaElement.innerHTML = `
        <div class="mesa-header mesa-header--clean">
          <div class="rs-mesa-identidad">
            <i class="fas fa-chair" aria-hidden="true"></i>
            <span class="mesa-numero">${escapeHtml(nombreMesa)}</span>
          </div>
          <span class="mesa-capacidad" title="Capacidad"><i class="fas fa-user-friends" aria-hidden="true"></i> ${cap}</span>
        </div>
        ${tienePermisoRestaurante('restaurante_mesas') ? `
          <div class="mesa-actions acciones-dropdown dropdown">
            <button data-izzy-actions-icon-only title="Acciones de mesa" type="button" aria-label="Acciones de ${escapeHtml(nombreMesa)}" aria-haspopup="true" aria-expanded="false"><i class="fas fa-ellipsis-v" aria-hidden="true"></i></button>
            <div class="dropdown-menu acciones-menu">
              ${estado === 'disponible' ? '<button class="dropdown-item accion-item btn-reservar-mesa" type="button"><i class="fas fa-calendar-plus text-primary" aria-hidden="true"></i> Reservar mesa</button>' : ''}
              ${estado === 'reservada' ? '<button class="dropdown-item accion-item btn-cancelar-reserva" type="button"><i class="fas fa-calendar-times text-warning" aria-hidden="true"></i> Cancelar reserva</button>' : ''}
              ${estado === 'ocupada' ? '<button class="dropdown-item accion-item btn-liberar-mesa" type="button"><i class="fas fa-door-open text-success" aria-hidden="true"></i> Liberar mesa</button>' : ''}
              <button class="dropdown-item accion-item btn-edit-mesa" type="button"><i class="fas fa-pen text-primary" aria-hidden="true"></i> Editar mesa</button>
              ${!['ocupada','reservada'].includes(estado) ? '<button class="dropdown-item accion-item btn-delete-mesa" type="button"><i class="fas fa-trash-alt text-danger" aria-hidden="true"></i> Eliminar mesa</button>' : ''}
            </div>
          </div>` : ''}
        <div class="mesa-info">
          <span class="sr-only">${escapeHtml(ubic)}</span>
          <span class="mesa-estado estado ${estado}"><i class="${iconFor(estado)}" aria-hidden="true"></i> ${estado === 'disponible' ? 'Libre' : estado === 'reservada' ? 'Reserva' : escapeHtml(estado)}</span>
          ${estado === 'ocupada' && mesa.minutos_ocupada != null ? `<span class="rs-mesa-tiempo"><i class="fas fa-clock" aria-hidden="true"></i> ${Number(mesa.minutos_ocupada)} min</span>` : ''}
        </div>
        ${reservaHtml}`;

      const edit = mesaElement.querySelector('.btn-edit-mesa');
      if (edit) edit.addEventListener('click', (e)=>{ e.stopPropagation(); autorizarGestionRestaurante('Editar mesa', ()=>abrirEdicionMesa(mesa), mesa.id || mesa.mesa_id || ''); });
      const del = mesaElement.querySelector('.btn-delete-mesa');
      if (del) del.addEventListener('click', (e)=>{ e.stopPropagation(); eliminarMesaUI(mesa, del); });
      const reserve = mesaElement.querySelector('.btn-reservar-mesa');
      if (reserve) reserve.addEventListener('click', (e)=>{ e.stopPropagation(); abrirReservaMesa(mesa); });
      const cancel = mesaElement.querySelector('.btn-cancelar-reserva');
      if (cancel) cancel.addEventListener('click', (e)=>{ e.stopPropagation(); cancelarReservaMesaUI(mesa); });
      const liberar = mesaElement.querySelector('.btn-liberar-mesa');
      if (liberar) liberar.addEventListener('click', (e)=>{ e.stopPropagation(); liberarMesaManual(mesa, liberar); });

      mesasContainer.appendChild(mesaElement);
    });

    highlightMesaSeleccionada();
    updateAccionPrincipalUI();
  }

  function liberarMesaManual(mesa, boton){
    const mesaId = Number(mesa && (mesa.id || mesa.mesa_id) || 0);
    if (!mesaId) return;
    const tieneCuenta = Number(mesa && mesa.tiene_cuenta_abierta || 0) === 1;
    const texto = tieneCuenta
      ? `¿Desea liberar la Mesa ${mesa.numero}? La cuenta abierta NO se eliminará: seguirá disponible en “Cuentas abiertas” para cobrarla o continuarla después.`
      : `¿Desea liberar la Mesa ${mesa.numero}? La mesa quedará disponible inmediatamente.`;
    showConfirm('Liberar mesa', texto, async ()=>{
      try{
        setButtonBusy(boton, true, '');
        const d = await restPost('liberarMesa', {mesa_id: mesaId});
        if (!d || !(d.ok || d.status)) throw new Error((d && (d.message || d.msg)) || 'No se pudo liberar la mesa');
        const actualId = Number((mesaSeleccionada && (mesaSeleccionada.id || mesaSeleccionada.mesa_id)) || mesaSeleccionada || 0);
        if (actualId === mesaId) {
          cargaFacturaMesaSecuencia++;
          mesaSeleccionada=null;
          facturaActual=null;
          limpiarPedidoLocalNoPersistido({limpiarCliente:true, limpiarObservaciones:true});
          setTipoFacturaRestaurante('contado',{silencioso:true});
          setServicioTipo('llevar');
          setMesaSeleccionadaUI(null);
        }
        showAlert('success','Mesa disponible',d.cuenta_conservada?`Mesa liberada. La cuenta #${d.factura_id} continúa abierta en “Cuentas abiertas”.`:'La mesa fue liberada correctamente.');
        await cargarMesas();
      }catch(e){ showAlert('error','No se puede liberar',e.message || 'No se pudo liberar la mesa'); }
      finally { setButtonBusy(boton, false); }
    }, {danger:false});
  }

  function highlightMesaSeleccionada(){
    document.querySelectorAll('.mesa-item').forEach(el => el.classList.remove('seleccionada'));
    if (!mesaSeleccionada || !mesaSeleccionada.id) return;
    const el = document.querySelector(`.mesa-item[data-mesa-id="${mesaSeleccionada.id}"]`);
    if (el) el.classList.add('seleccionada');
  }  

  function seleccionarMesa(mesa){
    const mesaId = Number(mesa && (mesa.id || mesa.mesa_id) || 0);
    if (!mesaId) return;

    // Regla de aislamiento del pedido:
    // cambiar/seleccionar una mesa NUNCA arrastra productos locales no guardados.
    // Una cuenta existente se reconstruye exclusivamente con lo persistido en BD.
    cargaFacturaMesaSecuencia++;
    facturaActual = null;
    limpiarPedidoLocalNoPersistido({limpiarCliente:true, limpiarObservaciones:true});
    setTipoFacturaRestaurante('contado',{silencioso:true});

    // En móvil NO recuperar automáticamente una cuenta existente.
    // El usuario decide expresamente si quiere continuarla.
    const tieneCuentaAbierta =
      Number(mesa && mesa.tiene_cuenta_abierta || 0) === 1 ||
      String(mesa && mesa.estado || '').toLowerCase() === 'ocupada';

    if (isMobileAssistantActive() && tieneCuentaAbierta) {
      if (typeof swal === 'undefined') {
        showAlert('warning','Cuenta abierta','Esta mesa tiene una cuenta abierta. Puede recuperarla desde “Cuentas”.');
        return;
      }

      swal({
        title: 'Cuenta abierta en esta mesa',
        text: `La Mesa ${mesa.numero || ''} ya tiene una cuenta activa. ¿Desea recuperarla y continuar ese pedido?`,
        icon: 'info',
        buttons: {
          cancel: {
            text: 'No, elegir otra',
            value: null,
            visible: true,
            closeModal: true
          },
          confirm: {
            text: 'Abrir cuenta',
            value: true,
            visible: true,
            closeModal: true
          }
        },
        dangerMode: false,
        closeOnEsc: true,
        closeOnClickOutside: false
      }).then((abrir)=>{
        if (!abrir) {
          mesaSeleccionada = null;
          setMesaSeleccionadaUI(null);
          highlightMesaSeleccionada();
          rsMobileUpdate();
          return;
        }

        setServicioTipo('mesa');
        mesaSeleccionada = {
          id: mesaId,
          numero: mesa.numero,
          capacidad: mesa.capacidad,
          ubicacion: mesa.ubicacion,
          estado: mesa.estado
        };

        setMesaSeleccionadaUI(mesaSeleccionada.numero);
        if (btnImprimir) btnImprimir.disabled = true;
        highlightMesaSeleccionada();

        // Se carga únicamente cuando el usuario lo confirma y SOLO desde servidor.
        cargarFacturaMesa(mesaId);
        rsMobileSetStep('productos');
      });
      return;
    }

    // Mesa disponible o escritorio/tablet:
    // jamás transportar un carrito local de una mesa/venta anterior.
    setServicioTipo('mesa');

    mesaSeleccionada = {
      id: mesaId,
      numero: mesa.numero,
      capacidad: mesa.capacidad,
      ubicacion: mesa.ubicacion,
      estado: mesa.estado
    };

    setMesaSeleccionadaUI(mesaSeleccionada.numero);
    if (btnImprimir) btnImprimir.disabled = true;
    highlightMesaSeleccionada();

    // REGLA DEFINITIVA:
    // Una mesa que el catálogo acaba de declarar DISPONIBLE y sin cuenta abierta
    // SIEMPRE inicia vacía. No hacemos una segunda consulta que pueda rescatar
    // por accidente un contexto viejo de días anteriores.
    const mesaTieneCuentaHoy =
      Number(mesa && mesa.tiene_cuenta_abierta || 0) === 1 ||
      String(mesa && mesa.estado || '').toLowerCase() === 'ocupada';

    if (mesaTieneCuentaHoy) {
      cargarFacturaMesa(mesaSeleccionada.id);
    } else {
      facturaActual = null;
      limpiarPedidoLocalNoPersistido({limpiarCliente:true, limpiarObservaciones:true});
      setTipoFacturaRestaurante('contado',{silencioso:true});
      updateProductBadges();
      updateAccionPrincipalUI();
      if (isMobileAssistantActive()) rsMobileSetStep('productos');
    }
  }

  function abrirEdicionMesa(mesa){
    const n  = document.getElementById('numero-mesa');
    const c  = document.getElementById('capacidad-mesa');
    const u  = document.getElementById('ubicacion-mesa');
    const id = document.getElementById('mesa-id');
    const t  = document.getElementById('titulo-modal-mesa');
    const eSel = document.getElementById('estado-mesa');

    if (t) t.textContent = 'Editar Mesa';
    if (id) id.value = mesa.id || mesa.mesa_id || '';
    if (n) n.value  = mesa.numero || '';
    if (c) c.value  = mesa.capacidad || 4;
    if (u) {
      const salon=mesa.ubicacion || 'Interior';
      if (u.options && !Array.from(u.options).some(o=>o.value===salon)) u.add(new Option(salon,salon));
      u.value=salon;
      $(u).trigger('change.select2');
    }
    if (eSel) eSel.value = String(mesa.estado || 'disponible').toLowerCase()==='mantenimiento' ? 'mantenimiento' : 'disponible';

    limpiarValidacionFormulario('form-mesa');

    if (modalMesa) abrirDialogoRestaurante(modalMesa);
  }

  function mostrarModalMesa() {
    const n = document.getElementById('numero-mesa');
    const c = document.getElementById('capacidad-mesa');
    const u = document.getElementById('ubicacion-mesa');
    const id = document.getElementById('mesa-id');
    const t = document.getElementById('titulo-modal-mesa');

    if (t) t.textContent = 'Nueva Mesa';
    if (id) id.value = '';
    if (n) n.value = '';
    if (c) c.value = '4';
    if (u) u.value = 'Interior';
    const eSel = document.getElementById('estado-mesa'); if (eSel) eSel.value = 'disponible';
    limpiarValidacionFormulario('form-mesa');
    if (modalMesa) abrirDialogoRestaurante(modalMesa);
  }

  function eliminarMesaUI(mesa, boton) {
    const mesaId = Number((mesa && (mesa.id || mesa.mesa_id)) || 0);
    const numero = String((mesa && mesa.numero) || '').trim();
    if (!mesaId) {
      showAlert('error','Mesa','No se pudo identificar la mesa.');
      return;
    }

    autorizarGestionRestaurante('Eliminar mesa', function(){
      showConfirm(
        'Eliminar Mesa',
        `¿Desea eliminar la mesa ${numero || mesaId}? Solo podrá eliminarse si nunca ha tenido cuentas, comandas ni reservas.`,
        function(){
          setButtonBusy(boton,true,'Eliminando');
          restPost('deleteMesa',{mesa_id:mesaId})
            .then(function(data){
              if(!data || data.status!==true){
                showAlert('warning','Mesa no eliminada',(data && data.message) || 'No se pudo eliminar la mesa.');
                return;
              }
              if(mesaSeleccionada && Number(mesaSeleccionada.id || mesaSeleccionada.mesa_id || 0)===mesaId){
                mesaSeleccionada=null;
                setServicioTipo('llevar');
                setMesaSeleccionadaUI(null);
              }
              showAlert('success','Mesa eliminada',data.message || 'Mesa eliminada correctamente.');
              cargarMesas();
            })
            .catch(function(error){
              showAlert('error','Error',(error && error.message) || 'Error al eliminar la mesa.');
            })
            .finally(function(){ setButtonBusy(boton,false); });
        }
      );
    }, mesaId);
  }

  function guardarMesa() {
    const mesaId     = (document.getElementById('mesa-id') || {}).value || '';
    const numeroMesa = (document.getElementById('numero-mesa') || {}).value?.trim() || '';
    const capacidad  = (document.getElementById('capacidad-mesa') || {}).value || '4';
    const ubicacion  = (document.getElementById('ubicacion-mesa') || {}).value || 'Interior';
    const estado     = (document.getElementById('estado-mesa') || {}).value || 'disponible';
  
    if (!validateForm('form-mesa')) return;
  
    const accion  = mesaId ? 'editar' : 'guardar';
    const mensaje = mesaId
      ? `¿Está seguro que desea editar la mesa ${numeroMesa}?`
      : `¿Está seguro que desea guardar la nueva mesa ${numeroMesa}?`;
  
    showConfirm(accion === 'editar' ? 'Editar Mesa' : 'Nueva Mesa', mensaje, () => {
      const fd = new FormData();
      fd.append('action', mesaId ? 'updateMesa' : 'saveMesa');
      fd.append('csrf',csrfSalon());
      if (mesaId) fd.append('mesa_id', mesaId);
      fd.append('numero', numeroMesa);
      fd.append('capacidad', capacidad);
      fd.append('ubicacion', ubicacion);
      fd.append('estado', estado); // ⬅️ importante
  
      fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
          if (data.status) {
            showAlert('success', 'Éxito', mesaId ? 'Mesa actualizada correctamente' : 'Mesa guardada correctamente');
            // Mantener el modal abierto después de guardar/editar la mesa.
            // El cierre queda exclusivamente a decisión del usuario.
            (document.getElementById('mesa-id')||{}).value = '';
            cargarMesas(); // repinta con el estado correcto
          } else {
            showAlert('error', 'Error', data.message || 'No se pudo guardar la mesa');
          }
        })
        .catch(() => { showAlert('error', 'Error', 'Error al guardar la mesa'); });
    });
  }  

  // ===== Categorías / Productos =====
  function cargarCategorias() {
    return fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'action=loadCategorias'
    })
      .then(r => r.json())
      .then(data => {
        if (data.status) {
          categorias = (data.categorias || []).map(c => ({
            id: c.id || c.categoria_id,
            nombre: c.nombre || c.categoria || `Cat ${c.id || c.categoria_id}`,
            estacion: normalizeEstacion(c)
          }));
          renderizarCategorias();
        }
      });
  }

  function renderizarCategorias() {
    if (!categoriaCatalogo) return;
    const seleccion = categoriaCatalogo.value;

    const estSel = estacionSeleccionadaUI();
    // Las pestañas de categoría siguen a los PRODUCTOS visibles de la estación.
    // Así una categoría puede contener productos de Cocina y Barra sin desaparecer del filtro correcto.
    let catsFiltradas = categorias;
    if (usaComandasOperacion() && estSel !== 'todas') {
      const idsVisibles = new Set((productos || [])
        .filter(p => normalizeEstacion(p) === estSel)
        .map(p => String(p.categoria_id)));
      catsFiltradas = categorias.filter(c => idsVisibles.has(String(c.id)));
    }

    categoriaCatalogo.replaceChildren(
      new Option('Todas las categorías',''),
      ...catsFiltradas.map(categoria => new Option(categoria.nombre,categoria.id))
    );
    categoriaCatalogo.value = catsFiltradas.some(c => String(c.id) === seleccion) ? seleccion : '';
    $(categoriaCatalogo).trigger('change.select2');
    editarCategoriaCatalogo.hidden = !categoriaCatalogo.value;
  }

  function cargarProductos() {
    productosContainer?.setAttribute("aria-busy", "true");
    return fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'action=loadProductos'
    })
    .then(r => r.json())
    .then(async data => {
      if (data.status) {
        const contratoCombos = window.REST_PRODUCTO?.producto !== 'pos' || window.REST_PRODUCTO?.capacidades?.includes('combos');
        productos = (data.productos || []).filter(producto => contratoCombos || !producto.combo_id);
        window.__comboProductoIds = new Set(productos.filter(producto => producto.combo_id).map(producto => Number(producto.productos_id)));
  
        // === CARGAR PROMOCIONES ===
        try {
          await fetchPromosVigentesProductos();
        } catch (e) {
          // Continuar aunque falle las promociones
        }
  
        renderizarProductos(productos);

  
        // Iniciar contador de promociones
        try {
          startPromosTicker();
        } catch (e) {

        }
  
        if (!categorias.length) {
          const map = new Map();
          productos.forEach(p => { map.set(p.categoria_id, true); });
          categorias = [...map.keys()].map(id => ({ id, nombre: `Cat. ${id}`, estacion: 'ninguna' }));
          renderizarCategorias();
        }
      } else {
        throw new Error('No se pudieron cargar los productos');
      }
    })
    .catch(error => {
      if (!productosContainer) return;
      console.error('[Restaurante] Catálogo:', error);
      productosContainer.innerHTML = '<div class="rs-catalog-status" role="status"><strong>No se pudo cargar el catálogo.</strong><button type="button" class="btn btn-primary">Volver a intentar</button></div>';
      productosContainer.querySelector('button').addEventListener('click', event => {
        event.currentTarget.disabled = true;
        cargarProductos();
      });
    })
    .finally(() => productosContainer?.setAttribute('aria-busy', 'false'));
  }

  const catalogoPaginado = { pagina: 1, lista: [], tipo: 'todos' };
  const claveFavoritos = `izzy.restaurante.favoritos.${window.REST_DB}.${window.REST_EMPRESA}.${window.REST_COLABORADOR_ID}`;
  let favoritos = new Set();
  try {
    const registro = JSON.parse(localStorage.getItem(claveFavoritos) || '[]');
    if (Array.isArray(registro)) favoritos = new Set(registro.filter(Number.isSafeInteger));
  } catch (_) {}


  function paginarCatalogo(lista, conservar) {
    const nav = document.getElementById('rs-catalogo-paginacion');
    if (!nav) return lista;
    const anteriores = catalogoPaginado.lista;
    if (!conservar && (lista.length !== anteriores.length || lista.some((p,i) => p.productos_id !== anteriores[i]?.productos_id))) {
      catalogoPaginado.pagina = 1;
    }
    catalogoPaginado.lista = lista;
    const selector = document.getElementById('rs-catalogo-limite');
    const opcionTodos = selector.querySelector('[value=todos]');
    const textoTodos = 'Todos (' + lista.length + ')';
    if (opcionTodos.textContent !== textoTodos) {
      const todosSeleccionado = opcionTodos.selected;
      opcionTodos.replaceWith(new Option(textoTodos,'todos',false,todosSeleccionado));
      $(selector).trigger('change.select2');
    }
    const limite = Number(selector.value) || Math.max(1,lista.length);
    const max = Math.max(1,Math.ceil(lista.length/limite));
    const pagina = Math.min(max,Math.max(1,catalogoPaginado.pagina));
    catalogoPaginado.pagina = pagina;
    const primero = (pagina-1)*limite;
    const ultimo = Math.min(primero + limite,lista.length);
    document.getElementById('rs-catalogo-conteo').textContent = lista.length
      ? 'Mostrando ' + (primero+1) + '–' + ultimo + ' de ' + lista.length + ' productos' : 'Sin productos';
    mostrarPaginas(document.getElementById('rs-catalogo-pagina'), pagina, max);
    nav.querySelector('[data-catalogo-pagina="-1"]').disabled = pagina === 1;
    nav.querySelector('[data-catalogo-pagina="1"]').disabled = pagina === max;
    return lista.slice(primero,ultimo);
  }

  if (matchMedia('(min-width:900px) and (max-width:1249px)').matches) {
    const limiteCatalogo = document.getElementById('rs-catalogo-limite');
    $(limiteCatalogo).val('6').trigger('change.select2');
  }
  $('#rs-catalogo-limite').on('change.restLimite', () => {
    catalogoPaginado.pagina = 1;
    renderizarProductos(catalogoPaginado.lista,true);
  });
  document.getElementById('rs-catalogo-paginacion')?.addEventListener('click', evento => {
    const boton = evento.target.closest('[data-catalogo-pagina],[data-rs-pagina]');
    if (!boton || boton.disabled) return;
    catalogoPaginado.pagina = boton.dataset.rsPagina ? Number(boton.dataset.rsPagina) : catalogoPaginado.pagina + Number(boton.dataset.catalogoPagina);
    renderizarProductos(catalogoPaginado.lista,true);
  });
  document.getElementById('rs-catalogo-tipos')?.addEventListener('click', evento => {
    const boton = evento.target.closest('[data-catalogo-tipo]');
    if (!boton) return;
    catalogoPaginado.tipo = boton.dataset.catalogoTipo;
    if (catalogoPaginado.tipo === 'todos' && estacionSeleccionadaUI() !== 'todas') {
      const todas = document.getElementById('fil-est-todas');
      todas.checked = true;
      renderizarCategorias();
    }
    for (const control of boton.parentElement.querySelectorAll('button')) {
      control.setAttribute('aria-pressed',String(control === boton));
    }
    filtrarProductos(document.getElementById('buscar-producto')?.value || '',categoriaCatalogo?.value || null);
  });

  function renderizarProductos(productosList, conservarPagina = false) {
    productosList = paginarCatalogo(Array.isArray(productosList) ? productosList : [], conservarPagina);
    if (!productosContainer) return;
    productosContainer.innerHTML = '';
  
    if (!productosList.length) {
      const sinFavoritos = catalogoPaginado.tipo === 'favoritos' && favoritos.size === 0;
      const sinCatalogo = !Array.isArray(productos) || !productos.length;
      const titulo = sinFavoritos ? 'Sin favoritos' : sinCatalogo ? 'Sin productos' : 'Sin coincidencias';
      const consejo = sinFavoritos ? 'Marca el corazón de una tarjeta para guardarla.'
        : sinCatalogo ? 'El catálogo aún no tiene productos disponibles.' : 'Prueba otra búsqueda o cambia los filtros.';
      productosContainer.innerHTML = `
        <div class="state-empty">
          <div class="icon"><i class="fas fa-shopping-basket" aria-hidden="true"></i></div>
          <h4>${titulo}</h4>
          <p>${consejo}</p>
        </div>`;
      return;
    }
  
    const formatNumber = (num) =>
      new Intl.NumberFormat('es-HN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(num);
  
    const escapeHtml = (s='') =>
      String(s).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
  
    productosList.forEach(producto => {
      const isCombo = !!(window.__comboProductoIds && window.__comboProductoIds.has(parseInt(producto.productos_id,10)));
      const comboBadge = isCombo
        ? '<span class="badge badge-pill badge-primary" style="position:absolute;top:8px;left:8px;z-index:2;">Combo</span>'
        : '';
  
      const productoElement = document.createElement('div');
      productoElement.className = 'producto-item';
      if (!productoElement.style.position) productoElement.style.position = 'relative';
      productoElement.setAttribute('data-producto-id', String(producto.productos_id));
      const promoData = promocionProducto(producto.productos_id);
      const fotoPromocion = urlImagenPromocion(promoData);
  
      // Acciones (editar)
      const actions = document.createElement('div');
      actions.className = 'card-actions';
      const btnZoom = document.createElement('button');
      btnZoom.type = 'button';
      btnZoom.className = 'btn-icon btn-icon--sm btn-zoom-producto';
      btnZoom.title = 'Ver imagen';
      btnZoom.setAttribute('aria-label','Ver imagen de '+(producto.nombre||'producto'));
      btnZoom.innerHTML = '<i class="fas fa-search-plus"></i>';
      const archivoReal = producto.file_name && !/^(image_preview|sin[_-]imagen|no[_-]image)\./i.test(producto.file_name);
      const fotoCompleta = fotoPromocion || (archivoReal ? BASE + 'vistas/plantilla/img/products/' + encodeURIComponent(producto.file_name) : '');
      if (fotoCompleta) {
        btnZoom.hidden = true;
        btnZoom.classList.add('iv-trigger');
        btnZoom.dataset.ivSrc = fotoCompleta;
        btnZoom.dataset.ivTitle = producto.nombre || 'Producto';
        actions.appendChild(btnZoom);
      }

      const favorito = document.createElement('button');
      favorito.type = 'button';
      favorito.className = 'btn-icon btn-icon--sm rs-producto-favorito';
      favorito.innerHTML = '<i class="fas fa-heart" aria-hidden="true"></i>';
      const idFavorito = Number(producto.productos_id);
      const pintarFavorito = () => {
        const marcado = favoritos.has(idFavorito);
        const etiqueta = (marcado ? 'Quitar de favoritos: ' : 'Añadir a favoritos: ') + producto.nombre;
        favorito.setAttribute('aria-pressed', String(marcado));
        favorito.setAttribute('aria-label', etiqueta);
        favorito.title = etiqueta;
      };
      pintarFavorito();
      favorito.addEventListener('click', event => {
        event.stopPropagation();
        if (!favoritos.delete(idFavorito)) favoritos.add(idFavorito);
        try { localStorage.setItem(claveFavoritos, JSON.stringify(Array.from(favoritos))); } catch (_) {}
        if (catalogoPaginado.tipo === 'favoritos') {
          const filtro = document.querySelector('[data-catalogo-tipo=favoritos]');
          filtro?.click();
          filtro?.focus();
        } else {
          pintarFavorito();
        }
      });
      actions.appendChild(favorito);

      const btnEditar = document.createElement('button');
      btnEditar.type = 'button';
      btnEditar.className = 'btn-icon btn-icon--sm btn-edit-producto-admin';
      btnEditar.style.display = tienePermisoRestaurante('restaurante_productos') ? '' : 'none';
      btnEditar.title = 'Editar';
      btnEditar.innerHTML = '<i class="fas fa-pen"></i>';
      btnEditar.addEventListener('click', (e) => {
        e.stopPropagation();
        autorizarGestionRestaurante('Editar producto', ()=>window.productosEditar(producto, true), producto.productos_id || '');
      });
      actions.appendChild(btnEditar);
      productoElement.appendChild(actions);
  
      // Imagen
      const imagenContainer = document.createElement('div');
      imagenContainer.className = 'producto-imagen-container';
      const imagenDiv = document.createElement('div');
      imagenDiv.className = 'producto-imagen';
      const marcarSinImagen = () => {
        btnZoom.remove();
        imagenDiv.classList.add('sin-imagen');
        const icono = document.createElement('i');
        icono.className = 'fas fa-box-open';
        icono.setAttribute('aria-hidden','true');
        imagenDiv.replaceChildren(icono);
      };
      if (fotoPromocion || archivoReal) {
        const img = document.createElement('img');
        const file = /^(?:pos_)[0-9a-f]{32}\.(webp|png)$/.test(producto.file_name) ? 'thumb_' + producto.file_name : producto.file_name;
        const fotoProducto = producto.file_name ? `${SERVERURL}vistas/plantilla/img/products/${encodeURIComponent(file)}` : '';
        img.src = fotoPromocion || fotoProducto;
        img.alt = producto.nombre;
        img.className = 'imagen-producto';
        img.loading = 'lazy';
        img.addEventListener('load', () => {
          btnZoom.hidden = false;
          if (fotoProducto && img.src === fotoProducto && archivoReal) {
            btnZoom.dataset.ivSrc = BASE + 'vistas/plantilla/img/products/' + encodeURIComponent(producto.file_name);
          }
        });
        img.addEventListener('error', () => {
          if (fotoPromocion && fotoProducto && archivoReal && img.src !== fotoProducto) img.src = fotoProducto;
          else marcarSinImagen();
        });
        imagenDiv.appendChild(img);
      } else {
        marcarSinImagen();
      }
  
      // Badge de promo (si hay)
      if (promoData) {
        const wrap = document.createElement('div');
        wrap.innerHTML = buildPromoBadge(promoData);
        imagenContainer.appendChild(wrap.firstElementChild);
      }
  
      imagenContainer.appendChild(imagenDiv);
      productoElement.appendChild(imagenContainer);
  
      // Contenido
      const contenidoDiv = document.createElement('div');
      contenidoDiv.className = 'producto-contenido';
  
      const mostrarMayoreo = (producto.cantidad_mayoreo > 0 && producto.precio_mayoreo > 0);
      const calc = precioConPromo(producto, promoData);
  
      const nombreHtml = `<h4 class="producto-nombre">${escapeHtml(producto.nombre)}</h4>`;
  
      // === AQUÍ: descripción en small, entre nombre y precio ===
      const descTxt = producto.descripcion ? escapeHtml(producto.descripcion) : '';
      const descHtml = `<small class="producto-desc" title="${descTxt}">${descTxt}</small>`;
  
      let preciosHtml = '';
      if (calc.promo !== null) {
        preciosHtml = `
          <div class="producto-precios">
            <div class="precio-regular"><span class="precio-valor"><del>L ${formatNumber(calc.base)}</del></span></div>
            <div class="precio-regular"><span class="precio-valor">L ${formatNumber(calc.promo)}</span></div>
            ${mostrarMayoreo ? `<div class="precio-mayoreo"><span class="mayoreo-info">${producto.cantidad_mayoreo} x L ${formatNumber(producto.precio_mayoreo)}</span></div>` : ''}
          </div>`;
      } else {
        preciosHtml = `
          <div class="producto-precios">
            <div class="precio-regular"><span class="precio-valor">L ${formatNumber(producto.precio_venta)}</span></div>
            ${mostrarMayoreo ? `<div class="precio-mayoreo"><span class="mayoreo-info">${producto.cantidad_mayoreo} x L ${formatNumber(producto.precio_mayoreo)}</span></div>` : ''}
          </div>`;
      }
  
      const estacion = normalizeEstacion(producto);
      const estacionHtml = usaComandasOperacion() && estacion !== 'ninguna' ? `
        <div class="producto-meta-line">
          <span class="producto-estacion-badge producto-estacion-${estacion}">
            <i class="${estacion==='barra'?'fas fa-glass-martini-alt':'fas fa-utensils'}"></i>
            ${escapeHtml(etiquetaEstacion(estacion))}
          </span>
        </div>` : '';
      contenidoDiv.innerHTML = `
        ${comboBadge}
        ${nombreHtml}
        <span class="rs-en-comanda"><i class="fas fa-check-circle" aria-hidden="true"></i> En comanda</span>
        ${estacionHtml}
        ${descHtml}
        <div class="rs-producto-compra">${preciosHtml}</div>
      `;
      productoElement.appendChild(contenidoDiv);
  
      // Botón Agregar
      const btnAgregar = document.createElement('button');
      btnAgregar.className = 'btn-agregar';
      btnAgregar.type = 'button';
      btnAgregar.setAttribute('aria-label', 'Agregar ' + producto.nombre);
      btnAgregar.title = 'Agregar ' + producto.nombre;
      btnAgregar.innerHTML = '<i class="fas fa-cart-plus" aria-hidden="true"></i><span>Agregar</span>';
      contenidoDiv.querySelector(".rs-producto-compra").appendChild(btnAgregar);
  
      // Payload para comanda
      const datosProducto = {
        id: producto.productos_id,
        nombre: producto.nombre,
        precio: parseFloat(producto.precio_venta),
        descripcion: producto.descripcion || '',
        imagen: producto.file_name ? `${SERVERURL}vistas/plantilla/img/products/${producto.file_name}` : `${SERVERURL}vistas/plantilla/img/products/image_preview.png`,
        categoria_id: producto.categoria_id,
        isv_venta: Number(producto.isv_venta),
        isv1: parseInt(producto.isv1 || 0) === 1,
        isv2: parseInt(producto.isv2 || 0) === 1,
        para_cocina: normalizeEstacion(producto) === 'cocina' ? 1 : 0,
        estacion: normalizeEstacion(producto),
        barCode: producto.barCode || '',
        almacen_id: Number(producto.almacen_id || 0),
        medida_id: Number(producto.medida_id || 0),
        medida: producto.medida || 'Und'
      };
  
      btnAgregar.addEventListener('click', (e) => { e.stopPropagation(); agregarProductoConValidacionCombo(datosProducto); });
      productoElement.addEventListener('click', () => agregarProductoConValidacionCombo(datosProducto));
  
      productosContainer.appendChild(productoElement);
    });
  }  

  function comboPorProductoId(productoId){
    const combo = (combos || []).find(c =>
      Number(c.productos_id || c.producto_id || 0) === Number(productoId || 0)
      && Number(c.activo == null ? 1 : c.activo) === 1
    );
    if (combo) return combo;
    return productoMaestroPorId(productoId)?.combo_id ? productoMaestroPorId(productoId) : null;
  }


  async function abrirPersonalizacionRestaurante(producto) {
    const dialogo = document.getElementById('rs-personalizar');
    if (dialogo.open) return false;
    const form = dialogo.querySelector('form');
    const estado = dialogo.querySelector('[role="status"]');
    const opciones = document.getElementById('rs-personalizar-ingredientes');
    const cantidad = document.getElementById('rs-personalizar-cantidad');
    const nota = document.getElementById('rs-personalizar-nota');
    const total = document.getElementById('rs-personalizar-total');
    const enviar = form.querySelector('[type="submit"]');
    form.reset();
    opciones.replaceChildren();
    total.textContent = '';
    estado.textContent = 'Consultando ingredientes…';
    document.getElementById('rs-personalizar-producto').textContent = producto.nombre;
    const foto = document.getElementById('rs-personalizar-foto');
    foto.hidden = !producto.imagen;
    if (producto.imagen) foto.src = producto.imagen;
    enviar.disabled = true;
    dialogo.showModal();

    let activo = true;
    let ocupado = false;
    const nombres = {};
    const cerrar = () => { if (!ocupado) dialogo.close(); };
    for (const boton of dialogo.querySelectorAll('[data-personalizacion-cerrar]')) boton.onclick = cerrar;
    dialogo.oncancel = evento => { evento.preventDefault(); cerrar(); };
    dialogo.onclose = () => { activo = false; form.onsubmit = null; form.oninput = null; };
    const recetaRespuesta = await restPost('loadRecetaRestaurante',{productos_id:producto.id}).catch(() => null);
    if (!activo) return false;
    const receta = recetaRespuesta?.receta;
    if (!receta || receta.modo !== 'preparacion') {
      estado.textContent = 'Esta preparación ya no está disponible. Actualiza el catálogo.';
      return false;
    }

    function agregarOpciones(titulo,lineas) {
      if (!lineas.length) return;
      const grupo = document.createElement('fieldset');
      const leyenda = document.createElement('legend');
      leyenda.textContent = titulo;
      grupo.append(leyenda);
      for (const linea of lineas) {
        const etiqueta = document.createElement('label');
        etiqueta.className = 'rs-personalizacion-opcion';
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.value = linea.insumo_id;
        input.dataset.tipo = linea.tipo;
        input.dataset.adicional = linea.adicional;
        input.dataset.producto = linea.productos_id;
        input.dataset.sustituye = linea.sustituye_id;
        input.checked = linea.tipo === 'base';
        input.disabled = linea.tipo === 'base' && Number(linea.removible) !== 1;
        const aumento = Number(linea.adicional) > 0 ? ' · + L ' + Number(linea.adicional).toFixed(2) : '';
        const texto = linea.tipo === 'sustitucion'
          ? (nombres[linea.sustituye_id] || 'Ingrediente') + ' por ' + linea.nombre
          : linea.nombre;
        etiqueta.append(input,texto+aumento);
        grupo.append(etiqueta);
      }
      opciones.append(grupo);
    }

    for (const insumo of receta.insumos) {
      if (insumo.tipo === 'base') nombres[insumo.productos_id] = insumo.nombre;
    }
    agregarOpciones('Incluidos',receta.insumos.filter(i => i.tipo === 'base'));
    agregarOpciones('Extras',receta.insumos.filter(i => i.tipo === 'extra'));
    agregarOpciones('Sustituciones',receta.insumos.filter(i => i.tipo === 'sustitucion'));

    function mostrarTotal() {
      const adicionales = Array.from(opciones.querySelectorAll('input:checked')).reduce((precio,input) =>
        precio + (input.dataset.tipo === 'base' ? 0 : Number(input.dataset.adicional)),0);
      total.textContent = 'Total L ' + ((Number(receta.precio_venta)+adicionales)*Number(cantidad.value || 1)).toFixed(2);
    }
    form.oninput = evento => {
      const input = evento.target;
      if (input.dataset.tipo === 'sustitucion' && input.checked) {
        for (const otro of opciones.querySelectorAll('[data-tipo="sustitucion"]')) {
          if (otro !== input && otro.dataset.sustituye === input.dataset.sustituye) otro.checked = false;
        }
        for (const base of opciones.querySelectorAll('[data-tipo="base"]')) {
          if (base.dataset.producto === input.dataset.sustituye) base.checked = true;
        }
      }
      if (input.dataset.tipo === 'base' && !input.checked) {
        for (const otro of opciones.querySelectorAll('[data-tipo="sustitucion"]')) {
          if (otro.dataset.sustituye === input.dataset.producto) otro.checked = false;
        }
      }
      mostrarTotal();
    };
    mostrarTotal();
    estado.textContent = '';
    enviar.disabled = false;

    form.onsubmit = async evento => {
      evento.preventDefault();
      if (ocupado) return;
      ocupado = true;
      enviar.disabled = true;
      const ids = selector => Array.from(opciones.querySelectorAll(selector), input => Number(input.value));
      const seleccion = {
        retirados:ids('[data-tipo="base"]:not(:checked)'),
        extras:ids('[data-tipo="extra"]:checked'),
        sustituciones:ids('[data-tipo="sustitucion"]:checked'),
        nota:nota.value.trim()
      };
      try {
        const d = await restPost('cotizarPersonalizacionRestaurante',{productos_id:producto.id,
          receta_id:receta.receta_id,seleccion:JSON.stringify(seleccion),cantidad:cantidad.value});
        if (!d?.status) throw Error(d?.message || 'No se pudo calcular la preparación.');
        const linea = crypto.randomUUID();
        const imp = d.personalizacion;
        const unidades = Number(cantidad.value);
        comandaItems.push({ producto:{...producto,descripcion:imp.instrucciones.join(' · ')}, cantidad:unidades,
          precio:Number(imp.precio),total:unidades*Number(imp.precio), linea, receta_id:imp.receta_id,seleccion:imp.seleccion,
          instrucciones:imp.instrucciones,...precioPromocionalParaComanda(producto) });
        actualizarComandaUI();
        if (isMobileAssistantActive()) rsMobileUpdate();
        dialogo.close();
      } catch (error) {
        estado.textContent = error.message;
      } finally {
        enviar.disabled = false;
        ocupado = false;
      }
    };
    return true;
  }

  async function agregarProductoConValidacionCombo(datosProducto){
    const producto = productoMaestroPorId(datosProducto?.id);
    const recetaId = Number(producto?.receta_preparacion_id || 0);
    if (recetaId) {
      const contratado = window.REST_PRODUCTO?.producto !== 'pos' || window.REST_PRODUCTO?.capacidades?.includes('personalizaciones');
      if (contratado) return abrirPersonalizacionRestaurante(datosProducto);
      agregarProductoComanda(datosProducto, recetaId);
      return true;
    }

    if (!comboPorProductoId(datosProducto?.id)) {
      agregarProductoComanda(datosProducto);
      return true;
    }
    return abrirComboVenta(datosProducto);
  }

  async function abrirComboVenta(producto) {
    const dialogo = document.getElementById('rs-combo-venta');
    if (dialogo.open) return false;
    const formulario = dialogo.querySelector('form');
    const estado = dialogo.querySelector('[data-combo-estado]');
    const componentes = dialogo.querySelector('[data-combo-componentes]');
    const enviar = formulario.querySelector('[type=submit]');
    const cerrar = () => { if (!ocupado) dialogo.close(); };
    let ocupado = false;
    let config;
    enviar.disabled = true;
    formulario.onsubmit = null;
    dialogo.oncancel = evento => { evento.preventDefault(); cerrar(); };
    for (const boton of dialogo.querySelectorAll('[data-combo-cerrar]')) boton.onclick = cerrar;
    dialogo.querySelector('[data-combo-nombre]').textContent = producto.nombre;
    componentes.replaceChildren();
    estado.textContent = 'Consultando componentes…';
    dialogo.showModal();
    try{
      const datos = await restPost('loadComboVenta',{productos_id:producto.id});
      if (!dialogo.open) return false;
      if (!datos?.status) throw new Error(datos?.message || 'No se pudo consultar el combo.');
      config = datos.config;
      for (const parte of config.componentes) {
        const bloque = document.createElement('fieldset');
        bloque.dataset.componente = parte.combo_detalle_id;
        const titulo = document.createElement('legend');
        titulo.textContent = parte.nombre;
        bloque.append(titulo);
        const fijo = Number(parte.obligatorio) === 1;
        const etiqueta = document.createElement('label');
        etiqueta.className = 'rs-personalizacion-opcion';
        const opcion = document.createElement('input');
        opcion.type = 'checkbox';
        opcion.dataset.opcion = '';
        opcion.checked = fijo;
        opcion.disabled = fijo;
        const adicional = Number(parte.precio_extra);
        etiqueta.append(opcion, fijo ? 'Incluido' : 'Añadir' + (adicional ? ' · + L ' + adicional.toFixed(2) : ''));
        bloque.append(etiqueta);
        const ingredientes = document.createElement('fieldset');
        ingredientes.dataset.ingredientes = '';
        ingredientes.disabled = !fijo;
        for (const insumo of parte.ingredientes || []) {
          const etiquetaInsumo = document.createElement('label');
          etiquetaInsumo.className = 'rs-personalizacion-opcion';
          const input = document.createElement('input');
          input.type = 'checkbox';
          input.value = insumo.insumo_id;
          input.dataset.tipo = insumo.tipo;
          input.dataset.producto = insumo.productos_id;
          input.dataset.sustituye = insumo.sustituye_id;
          input.checked = insumo.tipo === 'base';
          input.disabled = insumo.tipo === 'base' && Number(insumo.removible) !== 1;
          const base = parte.ingredientes.find(i => i.tipo === 'base' && Number(i.productos_id) === Number(insumo.sustituye_id));
          const texto = insumo.tipo === 'extra' ? 'Extra ' + insumo.nombre
            : insumo.tipo === 'sustitucion' ? (base?.nombre || 'Ingrediente') + ' por ' + insumo.nombre : insumo.nombre;
          const precio = Number(insumo.adicional);
          etiquetaInsumo.append(input,texto + (precio ? ' · + L ' + precio.toFixed(2) : ''));
          ingredientes.append(etiquetaInsumo);
        }
        opcion.onchange = () => { ingredientes.disabled = !opcion.checked; };
        if (ingredientes.childElementCount) bloque.append(ingredientes);
        componentes.append(bloque);
      }
      estado.textContent = 'Precio base ' + rsFacturaMoney(config.precio);
      enviar.disabled = !config.componentes.length;
      if (matchMedia('(pointer:fine)').matches) componentes.querySelector('input:not(:disabled)')?.focus();
    }catch(e){
      estado.textContent = e.message;
      return false;
    }
    formulario.onsubmit = async evento => {
      evento.preventDefault();
      if (ocupado) return;
      ocupado = true;
      enviar.disabled = true;
      const seleccion = {version:Number(config.version_actual),opciones:[],ajustes:{}};
      for (const bloque of componentes.children) {
        const opcion = bloque.querySelector('[data-opcion]');
        if (!opcion.checked) continue;
        const id = Number(bloque.dataset.componente);
        if (!opcion.disabled) seleccion.opciones.push(id);
        const ids = selector => Array.from(bloque.querySelectorAll(selector),control => Number(control.value));
        const ajustes = {
          retirados:ids('[data-tipo=base]:not(:checked)'),
          extras:ids('[data-tipo=extra]:checked'),
          sustituciones:ids('[data-tipo=sustitucion]:checked')
        };
        if (Object.values(ajustes).some(lista => lista.length)) seleccion.ajustes[id] = ajustes;
      }
      try {
        const datos = await restPost('cotizarComboVenta',{productos_id:producto.id,combo:JSON.stringify(seleccion)});
        if (!datos?.status) throw new Error(datos?.message || 'No se pudo añadir el combo.');
        const precio = Number(datos.precio);
        const oferta = precioPromocionalParaComanda({...producto,precio:Number(config.precio)});
        comandaItems.push({producto,cantidad:1,precio,total:precio,linea:crypto.randomUUID(),
          combo:seleccion,instrucciones:datos.instrucciones,...oferta});
        actualizarComandaUI();
        dialogo.close();
      } catch (error) {
        estado.textContent = error.message;
      } finally {
        ocupado = false;
        enviar.disabled = false;
      }
    };
    return true;
  }

  function filtrarProductos(termino, categoriaId = null, conservarPagina = false) {
    let productosFiltrados = Array.isArray(productos) ? productos.slice() : [];

    // La estación operativa viene del PRODUCTO; la categoría solo organiza el catálogo.
    // El filtro superior debe afectar tanto las pestañas como las tarjetas.
    const estacion = estacionSeleccionadaUI();
    if (usaComandasOperacion() && (estacion === 'cocina' || estacion === 'barra')) {
      productosFiltrados = productosFiltrados.filter(p => normalizeEstacion(p) === estacion);
    }

    if (termino) {
      const t = String(termino).toLowerCase().trim();
      productosFiltrados = productosFiltrados.filter(p =>
        (p.nombre && String(p.nombre).toLowerCase().includes(t)) ||
        (p.descripcion && String(p.descripcion).toLowerCase().includes(t)) ||
        [p.barCode, p.codigo, p.referencia].some(valor => String(valor || '').toLowerCase().includes(t))
      );
    }

    categoriaId ||= categoriaCatalogo?.value;
    if (categoriaId) {
      productosFiltrados = productosFiltrados.filter(p =>
        parseInt(p.categoria_id, 10) === parseInt(categoriaId, 10)
      );
    }

    if (catalogoPaginado.tipo === 'combos') {
      productosFiltrados = productosFiltrados.filter(p => window.__comboProductoIds?.has(Number(p.productos_id)));
    } else if (catalogoPaginado.tipo === 'productos') {
      productosFiltrados = productosFiltrados.filter(p => !Number(p.combo_id) && !window.__comboProductoIds?.has(Number(p.productos_id)));
    } else if (catalogoPaginado.tipo === 'favoritos') {
      productosFiltrados = productosFiltrados.filter(p => favoritos.has(Number(p.productos_id)));
    } else if (catalogoPaginado.tipo === 'promociones') {
      productosFiltrados = productosFiltrados.filter(p => Boolean(PROMOS_VIGENTES[Number(p.productos_id)]));
    }
    renderizarProductos(productosFiltrados, conservarPagina);
  }

  function tryBarcodeAdd(code){
    const c = String(code || '').trim();
    if (!c) return false;
    const prod = productos.find(p => String(p.barCode || '').trim() === c);
    if (!prod) return false;
    // Mapear el producto a la estructura que usa la comanda
    const datosProducto = {
      id: prod.productos_id,
      nombre: prod.nombre,
      precio: parseFloat(prod.precio_venta),
      descripcion: prod.descripcion || '',
      imagen: prod.file_name ? `${SERVERURL}vistas/plantilla/img/products/${prod.file_name}` : `${SERVERURL}vistas/plantilla/img/products/image_preview.png`,
      categoria_id: prod.categoria_id,
      isv_venta: Number(prod.isv_venta),
      isv1: parseInt(prod.isv1 || 0) === 1,
      isv2: parseInt(prod.isv2 || 0) === 1,
      para_cocina: normalizeEstacion(prod) === 'cocina' ? 1 : 0,
      estacion: normalizeEstacion(prod),
      barCode: prod.barCode || ''
    };
    agregarProductoConValidacionCombo(datosProducto);
    return true;
  }

  // =======================================================
  // CLIENTE: guardar (no limpia en edición; sí limpia en nuevo)
  // =======================================================
  function guardarClienteBasico(){
    const id        = (document.getElementById('cli-id')||{}).value || '';
    const nombre    = (document.getElementById('cli-nombre')||{}).value?.trim() || '';
    const rtn       = (document.getElementById('cli-rtn')||{}).value?.trim() || '';
    const localidad = (document.getElementById('cli-localidad')||{}).value?.trim() || '';
    const telefono  = (document.getElementById('cli-telefono')||{}).value?.trim() || '';
    const correo    = (document.getElementById('cli-correo')||{}).value?.trim() || '';

    if (!validateForm('form-nuevo-cliente')) return;

    const esEdicion   = !!id;
    const titulo      = esEdicion ? 'Editar Cliente' : 'Nuevo Cliente';
    const mensaje     = esEdicion
      ? `¿Está seguro que desea editar el cliente "${nombre}"?`
      : `¿Está seguro que desea guardar el nuevo cliente "${nombre}"?`;
    const prevFocusEl = document.activeElement; // <-- para no perder foco en edición

    showConfirm(titulo, mensaje, () => {
      const payload = {
        clientes_id: esEdicion ? parseInt(id,10) : undefined,
        nombre, rtn,
        fecha: new Date().toISOString().slice(0,10),
        departamentos_id: 0, municipios_id: 0,
        localidad, telefono, correo, estado: 1
      };
      const action = esEdicion ? 'updateClienteBasico' : 'saveClienteBasico';

      fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
        method:'POST',
        headers:{'Content-Type':'application/json'},
        body: JSON.stringify({ action, data: payload })
      })
      .then(r=>r.json())
      .then(d=>{
        if (!d || !d.status){
          showAlert('error','Error',(d && (d.message||d.msg)) || 'No se pudo guardar el cliente');
          return;
        }
        showAlert('success','Éxito', esEdicion ? 'Cliente actualizado' : 'Cliente guardado');

        if (!esEdicion){
          // NUEVO: limpiar y enfocar primer input
          const form = document.getElementById('form-nuevo-cliente');
          if (form){ form.reset(); form.classList.remove('was-validated'); }
          (document.getElementById('cli-id')||{}).value = '';
          const t = document.querySelector('#titulo-modal-cliente > span'); if (t) t.textContent = 'Nuevo cliente';
          const inp = document.getElementById('cli-nombre'); if (inp){ inp.focus({preventScroll:true}); inp.select?.(); }
        } else if (prevFocusEl && typeof prevFocusEl.focus === 'function'){
          // EDICIÓN: mantener foco donde estaba
          setTimeout(()=>{ try{ prevFocusEl.focus({preventScroll:true}); }catch(_){} }, 0);
        }

        // Recargar lista / reflejar cabecera
        const afterReload = () => {
          const cli = d.cliente;
          if (cli && cli.clientes_id){
            clienteSeleccionado = {
              id: cli.clientes_id,
              nombre: cli.nombre || nombre,
              identificacion: (cli.identificacion || cli.rtn || rtn || '').trim()
            };
            if (typeof pintarClienteInfoHeader === 'function') pintarClienteInfoHeader();
          }
        };
        if (typeof cargarClientes === 'function'){
          const maybe = cargarClientes();
          if (maybe && typeof maybe.then === 'function') maybe.then(afterReload); else afterReload();
        } else { afterReload(); }
      })
      .catch(()=> showAlert('error','Error','No se pudo guardar el cliente'));
    });
  }

  // ===================================================================
  // CATEGORÍA: guardar (no limpia en edición; sí limpia cuando es nueva)
  // ===================================================================
  function guardarCategoriaDesdeModal(){
    const nombre   = (document.getElementById('cat-nombre')||{}).value?.trim() || '';
    const idCat    = (document.getElementById('cat-id')||{}).value || '';
    const rChecked = document.querySelector('#form-categoria input[name="catEstacion"]:checked');
    const estacion = (rChecked && rChecked.value) ? String(rChecked.value).toLowerCase().trim() : '';

    if (!validateForm('form-categoria')) return;
    if (!['cocina','barra'].includes(estacion)){
      showAlert('warning','Falta grupo','Selecciona '+etiquetaEstacion('cocina')+' o '+etiquetaEstacion('barra')+'.'); return;
    }

    const esEdicion   = !!idCat;
    const titulo      = esEdicion ? 'Editar Categoría' : 'Nueva Categoría';
    const mensaje     = esEdicion
      ? `¿Está seguro que desea editar la categoría "${nombre}"?`
      : `¿Está seguro que desea guardar la nueva categoría "${nombre}"?`;
    const prevFocusEl = document.activeElement;

    showConfirm(titulo, mensaje, () => {
      const fd = new FormData();
      fd.append('nombre', nombre);
      fd.append('estacion', estacion);
      if (esEdicion){ fd.append('action','updateCategoria'); fd.append('categoria_id', idCat); }
      else          { fd.append('action','saveCategoria'); }

      fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', { method:'POST', body: fd })
        .then(r=>r.json())
        .then(d=>{
          if (!d || !d.status){
            showAlert('error','Error', (d && (d.message||d.msg)) || 'No se pudo guardar'); return;
          }
          showAlert('success','Éxito', esEdicion ? 'Categoría actualizada' : 'Categoría guardada');

          if (!esEdicion){
            const formCat = document.getElementById('form-categoria');
            if (formCat){ formCat.reset(); formCat.classList.remove('was-validated'); }
            (document.getElementById('cat-id')||{}).value = '';
            const t = document.getElementById('titulo-modal-categoria'); if (t) t.textContent = 'Nueva Categoría';
            const rSel = document.querySelector(`#form-categoria input[name="catEstacion"][value="${estacion}"]`);
            if (rSel) rSel.checked = true;
            const inp = document.getElementById('cat-nombre'); if (inp){ inp.focus({preventScroll:true}); inp.select?.(); }
          } else if (prevFocusEl && typeof prevFocusEl.focus === 'function'){
            setTimeout(()=>{ try{ prevFocusEl.focus({preventScroll:true}); }catch(_){} }, 0);
          }

          if (typeof cargarCategorias === 'function') cargarCategorias();
        })
        .catch(()=> showAlert('error','Error','No se pudo guardar'));
    });
  }

  // ===================================================================
  // PRODUCTO: guardar (no limpia en edición; sí limpia cuando es nuevo)
  // ===================================================================
  function cargarClientes() {
    return fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'action=loadClientes'
    })
      .then(r => r.json())
      .then(data => {
        if (data.status) {
          clientes = data.clientes || [];
          if (modalCliente && modalCliente.classList.contains('show')) renderizarClientes();
        } else {
          showAlert('error', 'Error', 'No se pudieron cargar los clientes');
        }
      })
      .catch(() => { showAlert('error', 'Error', 'Error al cargar los clientes'); });
  }

  function mapearClienteObjeto(c){
    return {
      clientes_id: c.id || c.clientes_id,
      nombre: c.nombre,
      identificacion: c.identificacion || c.rtn || ''
    };
  }

  function renderizarClientes() {
    const cont = document.getElementById('clientes-container');
    const btnEditarSel = document.getElementById('btn-editar-cliente-seleccionado');
    const btnSeleccionar = document.getElementById('btn-seleccionar-cliente');

    if (!cont) return;
    cont.innerHTML = '';
    selectedClienteForModal = null;
    actualizarBotonesModalCliente();

    // Consumidor Final
    const cf = document.createElement('div');
    cf.className = 'cliente-item';
    cf.dataset.id = '0';
    cf.innerHTML = `
      <div class="cliente-nombre">CONSUMIDOR FINAL</div>
      <div class="cliente-identificacion">Cliente genérico</div>`;
    cf.addEventListener('click', () => {
      marcarSeleccionClienteItem(cf);
      selectedClienteForModal = { id: 0, nombre: 'CONSUMIDOR FINAL', identificacion: '' };
      actualizarBotonesModalCliente();
    });
    cf.addEventListener('dblclick', confirmarSeleccionCliente);
    cont.appendChild(cf);

    // Resto de clientes
    clientes.forEach(c => {
      const el = document.createElement('div');
      el.className = 'cliente-item';
      el.dataset.id = String(c.clientes_id);
      el.innerHTML = `
        <div class="cliente-nombre">${c.nombre}</div>
        <div class="cliente-identificacion">${c.identificacion || 'Sin identificación'}</div>
        <button class="btn-edit-cli btn-icon btn-icon--sm" title="Editar" type="button"><i class="fas fa-pen"></i></button>
      `;
      el.querySelector('.btn-edit-cli').addEventListener('click', (e)=>{
        e.stopPropagation();
        autorizarGestionRestaurante('Editar cliente', ()=>abrirEdicionCliente(c), c.clientes_id || c.id || '');
      });
      el.addEventListener('click', () => {
        marcarSeleccionClienteItem(el);
        selectedClienteForModal = { id: c.clientes_id, nombre: c.nombre, identificacion: c.identificacion || '' };
        actualizarBotonesModalCliente();
      });
      el.addEventListener('dblclick', confirmarSeleccionCliente);

      cont.appendChild(el);
    });

    function actualizarBotonesModalCliente(){
      if (btnSeleccionar) btnSeleccionar.disabled = !selectedClienteForModal;
      if (btnEditarSel) {
        const editable = !!(selectedClienteForModal && selectedClienteForModal.id && Number(selectedClienteForModal.id) > 0);
        btnEditarSel.disabled = !editable;
      }
    }
  }

  function marcarSeleccionClienteItem(el){
    const cont = document.getElementById('clientes-container');
    if (!cont) return;
    cont.querySelectorAll('.cliente-item').forEach(n => n.classList.remove('selected'));
    el.classList.add('selected');
  }

  function confirmarSeleccionCliente(){
    if (!selectedClienteForModal) return;
  
    clienteSeleccionado = {
      id: Number(selectedClienteForModal.id || selectedClienteForModal.clientes_id || 0),
      nombre: selectedClienteForModal.nombre,
      identificacion: (selectedClienteForModal.identificacion || selectedClienteForModal.rtn || '').trim()
    };
  
    pintarClienteInfoHeader();
  
    if (modalCliente) jQuery(modalCliente).modal('hide');
  }  

  function mostrarModalCliente() {
    renderizarClientes();
    const buscador = document.getElementById('buscar-cliente');
    const btnSeleccionar = document.getElementById('btn-seleccionar-cliente');
    const btnEditarSel = document.getElementById('btn-editar-cliente-seleccionado');

    selectedClienteForModal = null;
    if (btnSeleccionar) btnSeleccionar.disabled = true;
    if (btnEditarSel) btnEditarSel.disabled = true;

    if (buscador) buscador.value = '';
    if (modalCliente) abrirDialogoRestaurante(modalCliente);
  }

  function filtrarClientes(termino) {
    const t = (termino || '').toLowerCase();
    const cont = document.getElementById('clientes-container');
    if (!cont) return;
    const items = cont.querySelectorAll('.cliente-item');
    if (!items.length) return;

    for (let i = 0; i < items.length; i++) {
      const nombre = items[i].querySelector('.cliente-nombre').textContent.toLowerCase();
      const identEl = items[i].querySelector('.cliente-identificacion');
      const ident = identEl ? identEl.textContent.toLowerCase() : '';
      items[i].style.display = (nombre.includes(t) || ident.includes(t)) ? 'block' : 'none';
    }
  }

  function abrirModalNuevoCliente(){
    const campos = ['cli-id','cli-nombre','cli-rtn','cli-localidad','cli-telefono','cli-correo'];
    campos.forEach(id => { const el = document.getElementById(id); if (el) el.value=''; });
    const titulo = document.querySelector('#titulo-modal-cliente > span');
    if (titulo) titulo.textContent = 'Nuevo cliente';
    limpiarValidacionFormulario('form-nuevo-cliente');
    if (modalNuevoCliente) abrirDialogoRestaurante(modalNuevoCliente);
  }

  function abrirEdicionCliente(c){
    // Guarda id en tu contexto de edición
    editContext.clienteId = c?.clientes_id || '';
  
    // Limpia estados de validación previos
    limpiarValidacionFormulario('form-nuevo-cliente');
  
    // Título y mostrar modal
    const titulo = document.querySelector('#titulo-modal-cliente > span');
    if (titulo) titulo.textContent = 'Editar Cliente';
    if (modalNuevoCliente) abrirDialogoRestaurante(modalNuevoCliente);
  
    // Precargar campos (con fallback seguros)
    setTimeout(() => {
      const vals = {
        'cli-id'       : c?.clientes_id ?? '',
        'cli-nombre'   : c?.nombre ?? '',
        'cli-rtn'      : (c?.identificacion ?? c?.rtn ?? ''),
        'cli-localidad': c?.localidad ?? '',
        'cli-telefono' : c?.telefono ?? '',
        'cli-correo'   : c?.correo ?? ''
      };
  
      Object.keys(vals).forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = vals[id];
      });
  
      // 👉 Foco al primer input y seleccionar texto para editar directo
      const inp = document.getElementById('cli-nombre');
      if (inp) {
        inp.focus({ preventScroll: true });
        inp.select?.();
      }
    }, 50); // pequeño delay para asegurar que el modal ya está visible
  }  

  // ===== FACTURAS =====
  // La mesa se reconstruye SIEMPRE desde el servidor.
  // Nunca se fusionan productos locales no guardados con otra mesa/cuenta.
  function cargarFacturaMesa(mesaId){
    const mesaSolicitada = Number(mesaId || 0);
    if(!mesaSolicitada) return Promise.resolve(false);

    // Antes de consultar servidor, el estado visual queda vacío.
    // Así el asistente móvil nunca puede mostrar el carrito anterior mientras
    // espera una respuesta de red.
    facturaActual = null;
    limpiarPedidoLocalNoPersistido({limpiarCliente:true, limpiarObservaciones:true});
    updateProductBadges();
    updateAccionPrincipalUI();
    if(isMobileAssistantActive()) rsMobileUpdate();

    // SeleccionarMesa incrementa primero. Tomamos el valor actual como identidad
    // de esta carga. Una nueva selección incrementará la secuencia y esta respuesta
    // quedará automáticamente obsoleta.
    const secuenciaCarga = cargaFacturaMesaSecuencia;

    return fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: `action=loadFacturaMesa&mesa_id=${encodeURIComponent(mesaSolicitada)}`
    })
    .then(r => r.json())
    .then(data => {
      const mesaActualId = Number(
        mesaSeleccionada &&
        (mesaSeleccionada.id || mesaSeleccionada.mesa_id || mesaSeleccionada) || 0
      );

      // Si el usuario cambió de mesa mientras esperaba, ignorar por completo
      // esta respuesta para que una petición lenta no contamine la venta actual.
      if(secuenciaCarga !== cargaFacturaMesaSecuencia || mesaActualId !== mesaSolicitada){
        return false;
      }

      if (data && data.status) {
        // Cuenta YA GUARDADA: reconstruir exclusivamente desde BD.
        setServicioTipo('mesa');

        facturaActual = data.factura || null;
        mesaSeleccionada = data.mesa || mesaSeleccionada;

        if (facturaActual && (facturaActual.cliente_id || facturaActual.clientes_id)) {
          clienteSeleccionado = {
            id: Number(facturaActual.cliente_id || facturaActual.clientes_id),
            nombre: facturaActual.cliente_nombre || 'Cliente',
            identificacion: facturaActual.cliente_identificacion || ''
          };
          pintarClienteInfoHeader();
        } else {
          clienteSeleccionado = { id: 1, nombre: 'CONSUMIDOR FINAL', identificacion: '' };
          pintarClienteInfoHeader();
        }

        setTipoFacturaRestaurante(
          Number(facturaActual && facturaActual.tipo_factura) === 2 ? 'credito' : 'contado',
          {silencioso:true}
        );

        // CRÍTICO: reemplazar, no fusionar.
        // Aquí solo pueden existir productos realmente persistidos en facturas_detalles.
        comandaItems = (Array.isArray(data.items) ? data.items : []).map(item => ({
          producto: {
            id: item.productos_id,
            nombre: item.nombre_producto,
            precio: parseFloat(item.precio),
            descripcion: item.descripcion_producto || '',
            isv_venta: Number(item.isv_venta),
            isv1: Number(item.isv1 || 0) === 1,
            isv2: Number(item.isv2 || 0) === 1,
            para_cocina: 0,
            medida: item.medida || 'Und'
          },
          cantidad: parseFloat(item.cantidad),
          precio: parseFloat(item.precio),
          total: parseFloat(item.precio) * parseFloat(item.cantidad),
          descuento: Number(item.descuento || 0),
          promo_id: Number(item.promo_id || 0),
          descuentoUnitario: Number(item.descuento || 0) / Number(item.cantidad),
          isv_valor: Number(item.isv_valor || 0),
          linea:item.linea, receta_id:item.receta_id, seleccion:item.seleccion, combo:item.combo, instrucciones:item.instrucciones
        }));

        const nomMesa = mesaSeleccionada
          ? (mesaSeleccionada.numero || mesaSeleccionada.Numero || mesaSeleccionada.nombre || mesaSeleccionada.nombre_mesa || null)
          : null;
        setMesaSeleccionadaUI(nomMesa);

        const numFactura = facturaActual
          ? (facturaActual.number || facturaActual.numero || facturaActual.factura_numero || facturaActual.id || facturaActual.factura_id)
          : null;

        if (facturaTitle) {
          facturaTitle.innerHTML = `<i class="fas fa-receipt"></i> ${numFactura ? 'Cuenta #'+numFactura : 'Cuenta abierta'}`;
        }
        if (observacionesTextarea) {
          observacionesTextarea.value = (facturaActual && (facturaActual.notas || facturaActual.observaciones || '')) || '';
        }
        if (btnImprimir) btnImprimir.disabled = false;

        actualizarComandaUI();
        updateProductBadges();
        highlightMesaSeleccionada();
        updateAccionPrincipalUI();
        if(isMobileAssistantActive()) rsMobileUpdate();
        return true;
      }

      // Mesa SIN cuenta guardada:
      // debe quedar 100% limpia aunque una venta anterior haya tenido productos
      // en memoria. Nada no persistido puede sobrevivir a esta selección.
      setServicioTipo('mesa');
      facturaActual = null;
      limpiarPedidoLocalNoPersistido({limpiarCliente:true, limpiarObservaciones:true});
      setTipoFacturaRestaurante('contado',{silencioso:true});

      if (facturaTitle) {
        facturaTitle.innerHTML = usaComandasOperacion()
          ? '<i class="fas fa-receipt"></i> Nueva Comanda'
          : '<i class="fas fa-cash-register"></i> Nueva venta';
      }
      if (btnImprimir) btnImprimir.disabled = true;

      const nomMesa = mesaSeleccionada
        ? (mesaSeleccionada.numero || mesaSeleccionada.Numero || null)
        : null;
      setMesaSeleccionadaUI(nomMesa);
      highlightMesaSeleccionada();
      updateAccionPrincipalUI();
      if(isMobileAssistantActive()) rsMobileUpdate();
      return true;
    })
    .catch((error) => {
      const mesaActualId = Number(
        mesaSeleccionada &&
        (mesaSeleccionada.id || mesaSeleccionada.mesa_id || mesaSeleccionada) || 0
      );

      // No mostrar error de una petición que ya fue reemplazada por otra selección.
      if(secuenciaCarga !== cargaFacturaMesaSecuencia || mesaActualId !== mesaSolicitada){
        return false;
      }

      // Ante fallo de red NO reutilizar carrito viejo.
      facturaActual = null;
      limpiarPedidoLocalNoPersistido({limpiarCliente:true, limpiarObservaciones:true});
      setTipoFacturaRestaurante('contado',{silencioso:true});
      showAlert('error', 'Error', 'No se pudo comprobar la cuenta de esta mesa. El pedido local se mantuvo vacío para evitar mezclar productos.');
      return false;
    });
  }

  function agregarProductoComanda(producto, recetaId = 0) {
    const oferta = precioPromocionalParaComanda(producto);
    const existente = comandaItems.find(i => !i.linea && Number(i.producto.id) === Number(producto.id)
      && Number(i.promo_id || 0) === Number(oferta.promo_id || 0));
    if (existente) {
      existente.cantidad += 1;
      existente.total = existente.cantidad * existente.precio;
    } else {
      const receta = recetaId ? {linea:crypto.randomUUID(), receta_id:recetaId, seleccion:{}} : {};
      comandaItems.push({ producto, cantidad: 1, precio: producto.precio, total: producto.precio, ...oferta, ...receta });
    }
    actualizarComandaUI();
    if (window.innerWidth <= 768 && !isMobileAssistantActive()) {
      mostrarVista('comanda');
    } else if (isMobileAssistantActive()) {
      rsMobileUpdate();
    }
  }

  function actualizarComandaUI() {
    if (!comandaItemsContainer) return;
    comandaItemsContainer.innerHTML = '';

    if (!comandaItems.length) {
      comandaItemsContainer.innerHTML = '<div class="rs-order-empty"><i class="fas fa-shopping-basket" aria-hidden="true"></i><strong>Tu comanda está vacía</strong><span>Agrega un producto para empezar.</span></div>';
      calcularTotales();
      return;
    }
    const table = document.createElement('table');
    table.className = 'comanda-table';
    table.innerHTML = `
      <colgroup>
        <col class="rs-comanda-col-producto">
        <col class="rs-comanda-col-cantidad">
        <col class="rs-comanda-col-subtotal">
        <col class="rs-comanda-col-acciones">
      </colgroup>
      <thead><tr>
        <th scope="col">Producto</th>
        <th scope="col">Cantidad</th>
        <th scope="col">Subtotal</th>
        <th scope="col">Acciones</th>
      </tr></thead>`;

    const tbody = document.createElement('tbody');
    const formatNumber = (num) => new Intl.NumberFormat('es-HN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(num);

    comandaItems.forEach((item, index) => {
      if (item.promo_id) {
        item.descuento = Math.round((Number(item.cantidad) * item.descuentoUnitario + Number.EPSILON) * 100) / 100;
      }
      const row = document.createElement('tr');
      row.className = 'fade-in';
      const nombre = String(item.producto.nombre || '');
      const descripcion = item.instrucciones?.length ? item.instrucciones.join(' · ') : String(item.producto.descripcion || '');
      const maestro = productoMaestroPorId(item.producto.id);
      const medida = maestro?.medida || item.producto.medida || 'Und';
      const archivo = String(maestro?.file_name || item.producto.file_name || '');
      const foto = /^[a-z0-9_.-]+$/i.test(archivo) && archivo !== '..'
        ? '<img class="rs-comanda-foto" alt="" loading="lazy" src="' + escapeHtml(BASE) +
          'vistas/plantilla/img/products/' + encodeURIComponent(archivo) + '">'
        : '<span class="rs-comanda-foto rs-comanda-placeholder"><i class="fas fa-box" aria-hidden="true"></i></span>';
      const importe = Math.max(0, Number(item.total) - Number(item.descuento || 0));
      row.innerHTML = `
        <td class="comanda-celda-producto">
          <div class="comanda-producto-info">
            ${foto}
            <span class="comanda-producto-nombre" title="${escapeHtml(nombre)}">${escapeHtml(nombre)}</span>
            <small class="rs-comanda-precio">L ${formatNumber(item.precio)} / ${escapeHtml(medida)}</small>
            ${descripcion ? `<small class="comanda-producto-desc${item.instrucciones?.length ? ' comanda-instrucciones' : ''}" title="${escapeHtml(descripcion)}">${escapeHtml(descripcion)}</small>` : ''}
            ${item.promo_id ? '<small class="comanda-producto-desc text-success"><i class="fas fa-tag" aria-hidden="true"></i> Promoción</small>' : ''}
          </div>
        </td>
        <td class="comanda-celda-cantidad">
          <div class="comanda-item-cantidad">
            <button class="btn-cantidad" data-index="${index}" data-action="decrement" aria-label="Reducir cantidad"><i class="fas fa-minus" aria-hidden="true"></i></button>
            <input type="number" min="0.000001" max="999999999999.999999" step="0.000001" value="${item.cantidad}" data-index="${index}" aria-label="Cantidad en ${escapeHtml(medida)}">
            <button class="btn-cantidad" data-index="${index}" data-action="increment" aria-label="Aumentar cantidad"><i class="fas fa-plus" aria-hidden="true"></i></button>
          </div>
        </td>
        <td class="comanda-item-total"><span class="moneda">L</span> ${formatNumber(importe)}</td>
        <td class="comanda-item-eliminar">
          <button class="btn-eliminar" type="button" aria-label="Quitar producto" data-index="${index}"><i class="fas fa-trash"></i></button>
        </td>
      `;
      const miniatura = row.querySelector('img.rs-comanda-foto');
      miniatura?.addEventListener('error', () => {
        miniatura.src = BASE + 'vistas/plantilla/img/products/image_preview.png';
      }, {once:true});
      tbody.appendChild(row);
    });

    table.appendChild(tbody);
    comandaItemsContainer.appendChild(table);

    document.querySelectorAll('.btn-cantidad').forEach(btn => {
      btn.addEventListener('click', function () {
        const index = parseInt(this.getAttribute('data-index'));
        const action = this.getAttribute('data-action');
        actualizarCantidad(index, action);
      });
    });
    document.querySelectorAll('.comanda-item-cantidad input').forEach(input => {
      input.addEventListener('change', function () {
        const idx = parseInt(this.getAttribute('data-index'));
        if (!this.validity.valid || !this.value) {
          this.value = comandaItems[idx].cantidad;
          showNotify('warning','Cantidad','Ingresa una cantidad positiva de hasta seis decimales.');
          return;
        }
        actualizarCantidadInput(idx, this.valueAsNumber);
      });
    });
    document.querySelectorAll('.btn-eliminar').forEach(btn => {
      btn.addEventListener('click', function () {
        const index = parseInt(this.getAttribute('data-index'));
        eliminarItemComanda(index);
      });
    });

    calcularTotales();

    updateProductBadges();
  }

  // Fusiona items por producto y precio (suma cantidades)
  function mergeComandaItems(baseList, addList){
    const dst = Array.isArray(baseList) ? baseList.slice() : [];
    (Array.isArray(addList) ? addList : []).forEach(src => {
      const idx = dst.findIndex(d => d.producto && src.producto &&
        Number(d.producto.id) === Number(src.producto.id) &&
        Number(d.precio) === Number(src.precio));
      if (idx > -1) {
        dst[idx].cantidad += Number(src.cantidad || 1);
        dst[idx].total = dst[idx].cantidad * dst[idx].precio;
      } else {
        dst.push({
          producto: src.producto,
          cantidad: Number(src.cantidad || 1),
          precio: Number(src.precio),
          total: Number(src.precio) * Number(src.cantidad || 1)
        });
      }
    });
    return dst;
  }

  function actualizarCantidad(index, action) {
    if (index < 0 || index >= comandaItems.length) return;
    const actual = Number(comandaItems[index].cantidad);
    if (action === 'increment') actualizarCantidadInput(index, Number((actual + 1).toFixed(6)));
    else if (action === 'decrement') {
      if (actual > 1) actualizarCantidadInput(index, Number((actual - 1).toFixed(6)));
      else eliminarItemComanda(index);
    }
  }

  function actualizarCantidadInput(index, nuevaCantidad) {
    if (index < 0 || index >= comandaItems.length || !Number.isFinite(nuevaCantidad) || nuevaCantidad < 0.000001) return;
    comandaItems[index].cantidad = nuevaCantidad;
    comandaItems[index].total = comandaItems[index].cantidad * comandaItems[index].precio;
    actualizarComandaUI();
  }

  function eliminarItemComanda(index) {
    if (index < 0 || index >= comandaItems.length) return;
    comandaItems.splice(index, 1);
    actualizarComandaUI();
  }

  function impuestosLineaRestaurante(baseNeta, producto) {
    if (Number(producto?.isv_venta) !== 1) return [0, 0];
    const general = Number(producto.isv1 || 0);
    const especial = Number(producto.isv2 || 0);
    const impuesto = id => Math.round((baseNeta * (Number(isvRates[id]) || 0)) + Number.EPSILON) / 100;
    if (especial === 1) return [0, impuesto(2)];
    return general === 1 || (general === 0 && especial === 0) ? [impuesto(1), 0] : [0, 0];
  }

  function calcularTotales() {
    let subtotal = 0;
    let descuentos = 0;
    let imp1 = 0;
    let imp2 = 0;

    (comandaItems || []).forEach(it => {
      const precio = Number(it.precio || (it.producto && it.producto.precio) || 0);
      const cantidad = Number(it.cantidad || 1);
      const descuento = Math.max(0, Number(it.descuento || 0));
      const baseBruta = precio * cantidad;
      const baseNeta = Math.max(0, baseBruta - descuento);

      subtotal += baseBruta;
      descuentos += descuento;

      const [isvGeneral, isvEspecial] = impuestosLineaRestaurante(baseNeta, it.producto);
      imp1 += isvGeneral;
      imp2 += isvEspecial;
    });

    const total = (subtotal - descuentos) + imp1 + imp2;
    const fmt = (n) => new Intl.NumberFormat('es-HN', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    }).format(Number(n || 0));

    if (subtotalElement) subtotalElement.textContent = `L ${fmt(subtotal)}`;
    if (impuesto1Element) impuesto1Element.textContent = `L ${fmt(imp1)}`;
    if (impuesto2Element) impuesto2Element.textContent = `L ${fmt(imp2)}`;
    if (totalElement) totalElement.textContent = `L ${fmt(total)}`;
    updateAccionPrincipalUI();

    const pantalla = {
      subtotal, descuento:descuentos, isv15:imp1, isv18:imp2, total,
      productos:(comandaItems || []).map(item => {
        const cantidad = Number(item.cantidad || 1);
        const descuento = Math.max(0, Number(item.descuento || 0));
        const precio = Number(item.precio || item.producto?.precio || 0);
        return {nombre:item.producto?.nombre || 'Producto', cantidad, descuento, importe:Math.max(0, precio * cantidad - descuento)};
      })
    };
    if (window.IzzyPantallaCliente) window.IzzyPantallaCliente.actualizar(pantalla);
    else window.IzzyVistaClientePendiente = pantalla;

    actualizarEtiquetasISVCabecera();
    updateAccionPrincipalUI();
  }

  function hoyLocalISO(){
    const d = new Date();
    const off = d.getTimezoneOffset();
    return new Date(d.getTime() - off * 60000).toISOString().slice(0,10);
  }

  function horaLocalHHMM(){
    const d = new Date();
    return String(d.getHours()).padStart(2,'0') + ':' + String(d.getMinutes()).padStart(2,'0');
  }

  function abrirReservaMesa(mesa){
    const modal = document.getElementById('modal-reserva-mesa');
    const sel = document.getElementById('reserva-cliente');
    if (!modal || !sel) return;
    document.getElementById('reserva-mesa-id').value = mesa.id || mesa.mesa_id || '';
    sel.innerHTML = '<option value="">Seleccione un cliente…</option>';
    (clientes || []).forEach(c => {
      const id = c.clientes_id || c.id;
      if (!id) return;
      const op = document.createElement('option');
      op.value = id;
      op.textContent = c.nombre + ((c.identificacion || c.rtn) ? ' · ' + (c.identificacion || c.rtn) : '');
      sel.appendChild(op);
    });
    if (clienteSeleccionado && Number(clienteSeleccionado.id || 0) > 1) sel.value = String(clienteSeleccionado.id);
    document.getElementById('reserva-fecha').value = hoyLocalISO();
    document.getElementById('reserva-hora').value = horaLocalHHMM();
    document.getElementById('reserva-personas').value = Math.min(Number(mesa.capacidad || 2), 2) || 2;
    document.getElementById('reserva-notas').value = '';
    abrirDialogoRestaurante(modal);
  }

  function cancelarReservaMesaUI(mesa){
    showConfirm('Cancelar reserva', `¿Desea cancelar la reserva de la Mesa ${mesa.numero}?`, async ()=>{
      try{
        const body = new URLSearchParams({action:'cancelarReservaMesa',csrf:csrfSalon(), mesa_id:String(mesa.id || mesa.mesa_id || 0)});
        const r = await fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
          method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:body.toString()
        });
        const d = await r.json();
        if (!d || !d.status) throw new Error((d && d.message) || 'No se pudo cancelar la reserva');
        showAlert('success','Reserva',d.message || 'Reserva cancelada');
        await cargarMesas();
      }catch(e){ showAlert('error','Error',e.message || 'No se pudo cancelar la reserva'); }
    });
  }

  $(document).off('click.restReserva','#btn-guardar-reserva-mesa').on('click.restReserva','#btn-guardar-reserva-mesa', async function(){
    const btn=this;
    const mesa_id=Number($('#reserva-mesa-id').val() || 0);
    const clientes_id=Number($('#reserva-cliente').val() || 0);
    const fecha_reserva=$('#reserva-fecha').val();
    const hora_reserva=$('#reserva-hora').val();
    const personas=Number($('#reserva-personas').val() || 0);
    const notas=String($('#reserva-notas').val() || '').trim();
    if (!mesa_id || !clientes_id || !fecha_reserva || !hora_reserva || personas <= 0){
      showAlert('warning','Datos incompletos','Seleccione cliente, fecha, hora y cantidad de personas.'); return;
    }
    setButtonBusy(btn,true,'Guardando…');
    try{
      const body=new URLSearchParams({action:'reservarMesa',csrf:csrfSalon(),mesa_id:String(mesa_id),clientes_id:String(clientes_id),fecha_reserva,hora_reserva,personas:String(personas),notas});
      const r=await fetchWithTimeout(BASE+'core/facturasRestaurante/facturasRestauranteAjax.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:body.toString()});
      const d=await r.json();
      if(!d || !d.status) throw new Error((d&&d.message)||'No se pudo reservar la mesa');
      // La reserva se guarda sin cerrar el modal automáticamente.
      // Solo X/Cerrar/Cancelar/ESC deben cerrarlo.
      showAlert('success','Reserva',d.message || 'Mesa reservada correctamente');
      await cargarMesas();
    }catch(e){showAlert('error','Error',e.message||'No se pudo reservar la mesa');}
    finally{setButtonBusy(btn,false);}
  });

  function obtenerTotalComanda(){
    const txt = totalElement ? String(totalElement.textContent || '') : '';
    const n = Number(txt.replace(/[^0-9.,-]/g,'').replace(/,/g,''));
    if (txt.trim() && Number.isFinite(n) && n >= 0) return n;
    return (comandaItems || []).reduce((a,it)=>a+(Number(it.precio||it.producto?.precio||0)*Number(it.cantidad||1)),0);
  }

  function prepararDetalleRestaurante(){
    return JSON.stringify((comandaItems || []).map(it=>({
      productos_id:(it.productos_id || it.producto_id || (it.producto && it.producto.id)),
      cantidad:Number(it.cantidad || 1),
      precio:Number(it.precio || (it.producto && it.producto.precio) || 0),
      isv_valor:Number(it.isv_valor || 0),
      descuento:Number(it.descuento || 0),
      promo_id:it.promo_id,
      medida:(it.producto?.medida || it.medida || productoMaestroPorId(it.producto?.id)?.medida || 'Und'),
      linea:it.linea,receta_id:it.receta_id,seleccion:it.seleccion,combo:it.combo
    })));
  }

  function clienteIdActual(){
    const el=document.getElementById('clientes_id');
    return Number((el && el.value) || (clienteSeleccionado && clienteSeleccionado.id) || 1) || 1;
  }

  function mesaIdActual(){
    return Number(mesaSeleccionada && (mesaSeleccionada.id || mesaSeleccionada.mesa_id || mesaSeleccionada) || 0);
  }

  function facturaIdActual(){
    return Number(facturaActual && (facturaActual.facturas_id || facturaActual.factura_id || facturaActual.id) || 0);
  }

  function hayProductoCocinaActual(){
    return (comandaItems || []).some(it=>{
      const pid=String(it.productos_id || it.producto_id || (it.producto && it.producto.id) || '');
      const prod=(productos || []).find(p=>String(p.productos_id || p.id)===pid);
      return prod ? isProductoDeCocina(prod) : false;
    });
  }

  function guardarCuentaMesa({silencioso=false,imprimirAlEnviar=false,enviarComanda=false}={}){
    const mesa_id=mesaIdActual();
    if(!mesa_id) return Promise.reject(new Error('Debe seleccionar una mesa'));
    if(!Array.isArray(comandaItems)||!comandaItems.length) return Promise.reject(new Error('Agregue productos a la comanda'));
    const payload={
      action:'guardarFacturaRestaurante', servicio:'mesa', mesa_id,
      factura_id:facturaIdActual(), clientes_id:clienteIdActual(),
      tipo_factura:tipoFacturaRestauranteActual(),
      observaciones:String((observacionesTextarea&&observacionesTextarea.value)||'').trim(),
      detalle:prepararDetalleRestaurante(), enviar_comanda:(enviarComanda&&debeEnviarPantallaComanda())?1:0
    };
    return new Promise((resolve,reject)=>{
      $.ajax({type:'POST',url:BASE+'core/facturasRestaurante/facturasRestauranteAjax.php',data:payload,dataType:'json'})
        .done(async d=>{
          if(!d||!d.ok){reject(new Error((d&&(d.msg||d.message))||'No se pudo guardar la cuenta'));return;}
          facturaActual={id:Number(d.factura_id),factura_id:Number(d.factura_id),facturas_id:Number(d.factura_id)};
          if(facturaTitle) facturaTitle.innerHTML='<i class="fas fa-receipt"></i> Cuenta abierta #'+d.factura_id;
          if(btnImprimir) btnImprimir.disabled=false;
          const tile=document.querySelector(`${MESA_TILE_SELECTOR}[data-mesa-id="${mesa_id}"]`);
          if(tile){tile.classList.remove('disponible','reservada');tile.classList.add('ocupada');tile.setAttribute('data-estado','ocupada');tile.setAttribute('data-ocupada','1');}
          updateAccionPrincipalUI();
          cargarMesas();
          if(imprimirAlEnviar && debeImprimirTicketComanda() && momentoTicketOperacion()==='enviar'){
            const snap=crearSnapshotTicket({factura_id:Number(d.factura_id||facturaIdActual()||0)});
            setTimeout(()=>imprimirTicketAutomatico(snap),120);
          }
          if(!silencioso){
            if(enviarComanda && usaComandasOperacion()){
              const nuevos=Number(d.nuevos_comanda||0);
              showAlert('success','Comanda',nuevos>0 ? `Cuenta actualizada y ${nuevos} producto(s) nuevo(s) enviados a preparación.` : 'Cuenta actualizada. No había productos nuevos por enviar.');
            }else{
              showAlert('success','Cuenta',d.updated ? 'Cuenta actualizada correctamente.' : 'Cuenta guardada correctamente.');
            }
          }
          resolve(d);
        }).fail(xhr=>reject(new Error((xhr.responseJSON&&(xhr.responseJSON.msg||xhr.responseJSON.message))||xhr.responseText||'Error de comunicación')));
    });
  }

  // ============================================================
  // COBRO RESTAURANTE -> FLUJO OFICIAL DE FACTURACIÓN IZZY
  // ============================================================
  // No crea pagos ni números de factura dentro de Restaurante.
  // addFacturaAjax.php/facturasControlador asigna el número real y su
  // respuesta abre pago() del modal unificado oficial.
  let contextoPagoRestaurante = null;
  let facturandoRestaurante = false;
  let confirmandoCobroMesa = false;

  function clienteNombreActual(){
    return String((clienteSeleccionado && clienteSeleccionado.nombre) || 'CONSUMIDOR FINAL').trim() || 'CONSUMIDOR FINAL';
  }

  function productoMaestroPorId(pid){
    return (productos || []).find(p=>Number(p.productos_id || p.id || 0)===Number(pid||0)) || null;
  }

  function construirPayloadFacturaNormal(facturaId){
    const params = new URLSearchParams();
    const clienteId = clienteIdActual();
    const clienteNombre = clienteNombreActual();
    const colaboradorId = Number(window.REST_COLABORADOR_ID || 0);
    const cajeroNombre = String($('#cajero-nombre').text() || '').replace(/^Cajero:\s*/i,'').trim() || 'Cajero';
    const fecha = String(window.REST_FECHA_SERVIDOR || new Date().toISOString().slice(0,10));

    params.set('cliente_id', String(clienteId));
    params.set('cliente', clienteNombre);
    params.set('colaborador_id', String(colaboradorId));
    params.set('colaborador', cajeroNombre);
    params.set('fecha', fecha);
    params.set('fecha_dolar', fecha);
    params.set('notesBill', String((observacionesTextarea && observacionesTextarea.value) || '').trim());
    const tipoFactura = tipoFacturaRestauranteActual();
    params.set('facturas_activo', tipoFactura === 2 ? '0' : '1'); // UI backend: 1=Contado, 0=Crédito
    params.set('facturas_proforma', '0');                         // factura fiscal normal
    params.set('tipo_factura', String(tipoFactura));              // compatibilidad: 1=Contado, 2=Crédito
    if (facturaId) params.set('facturas_id', String(facturaId));

    (comandaItems || []).forEach((it, idx)=>{
      const pid = Number(it.productos_id || it.producto_id || (it.producto && it.producto.id) || 0);
      const master = productoMaestroPorId(pid) || {};
      const prod = it.producto || master || {};
      const nombre = String(prod.nombre || master.nombre || ('Producto '+pid));
      const cantidad = Number(it.cantidad || 1);
      const precio = Number(it.precio != null ? it.precio : (prod.precio != null ? prod.precio : master.precio_venta || 0));
      const descuento = Number(it.descuento || 0);
      const medida = String(prod.medida || it.medida || master.medida || 'Und');
      const almacen = Number(prod.almacen_id || master.almacen_id || 0);
      const barcode = String(prod.barCode || master.barCode || '');

      params.append('productos_id[]', String(pid));
      params.append('productName[]', nombre);
      params.append('quantity[]', String(cantidad));
      params.append('price[]', String(precio));
      params.append('discount[]', String(descuento));
      params.append('medida[]', medida);
      params.append('bodega[]', String(almacen));
      params.append('referenciaProducto[]', barcode);
      params.append('precio_real[]', String(precio));
      // El controlador normal vuelve a calcular el ISV desde productos.
      params.append('valor_isv[]', '0');
      params.append('valor_isv1[]', '0');
    });
    return params;
  }

  function limpiarTextoRespuestaFactura(html){
    const tmp=document.createElement('div');
    tmp.innerHTML=String(html||'');
    return String(tmp.textContent||tmp.innerText||'').replace(/\s+/g,' ').trim();
  }

  function extraerFacturaIdDeRespuesta(html){
    const raw=String(html||'');
    // La respuesta oficial de Facturas incluye pago(<facturas_id>, ...).
    // Solo extraemos el ID: NO ejecutamos el script completo porque contiene
    // instrucciones propias de la pantalla Facturas (por ejemplo reset del
    // formulario #formulario_facturacion), elementos que no existen aquí.
    const patrones=[
      /\bpago\s*\(\s*["']?(\d+)["']?/i,
      /\bprintBill\s*\(\s*["']?(\d+)["']?/i,
      /facturas?_id[^0-9]{0,20}(\d+)/i
    ];
    for(const re of patrones){
      const m=raw.match(re);
      if(m && Number(m[1])>0) return Number(m[1]);
    }
    return 0;
  }

  function validarRespuestaFacturaNormal(html){
    const raw=String(html||'').trim();
    if(!raw) throw new Error('El servidor no devolvió una respuesta de facturación.');
    const facturaId=extraerFacturaIdDeRespuesta(raw);
    if(facturaId>0) return facturaId;

    const texto=limpiarTextoRespuestaFactura(raw);
    const msgMatch=raw.match(/(?:showNotify|swal)\s*\([^)]*?["']([^"']{4,220})["']/i);
    const msg=(msgMatch && msgMatch[1]) ? msgMatch[1] : texto;
    throw new Error(msg || 'El sistema no devolvió el identificador de la factura generada.');
  }

  async function registrarComandaPostPago(contexto){
    if(!contexto || !contexto.factura_id) return true;
    if(contexto.comanda_enviada===true) return true;
    if(!debeEnviarPantallaComanda()) return true;
    if(contexto.servicio!=='llevar') return true;
    try{
      const r=await $.ajax({
        type:'POST',
        url:BASE+'core/facturasRestaurante/facturasRestauranteAjax.php',
        dataType:'json',
        data:{action:'registrarComandaCocina',factura_id:contexto.factura_id,mesa_id:0,servicio:'llevar',comentarios:contexto.observaciones||''},
        timeout:15000
      });
      if(!r || !r.ok){
        throw new Error((r&&(r.msg||r.message))||'No se pudo registrar la comanda');
      }
      contexto.comanda_enviada=true;
      return true;
    }catch(e){
      showAlert('warning','Factura pagada','La factura se pagó correctamente, pero no se pudo enviar la orden a preparación: '+(e.message||'Error desconocido'));
      return false;
    }
  }

  async function finalizarUITrasPagoRestaurante(contexto){
    if(!contexto || contexto.finalizado) return;
    contexto.finalizado=true;
    try {
      const cierre = await restPost('cerrarCuentaOperativa', {
        factura_id: contexto.factura_id,
        modo: contexto.esCredito ? 'credito' : 'pago'
      });
      if (cierre?.status !== true) throw new Error('La cuenta aún tiene saldo o sigue pendiente de confirmar.');
    } catch (error) {
      contexto.finalizado = false;
      showAlert('warning', 'Cuenta en revisión', error.message);
      return;
    }
    // Para llevar se envía a preparación DESPUÉS de confirmar el pago.
    // Así no aparece una orden en Cocina si el cliente abandona/cancela el pago.
    window.izzyOfferDocumentShare?.('factura',contexto.factura_id,'facturasRestaurante');
    await registrarComandaPostPago(contexto);
    const imprimirPorCobro = debeImprimirTicketComanda() && (
      momentoTicketOperacion()==='cobrar' ||
      (contexto.servicio==='llevar' && momentoTicketOperacion()==='enviar')
    );
    if(imprimirPorCobro && contexto.ticket_snapshot){
      setTimeout(()=>imprimirTicketAutomatico(contexto.ticket_snapshot),250);
    }

    if(contexto.servicio==='mesa' && contexto.liberar_mesa && contexto.mesa_id){
      try{
        const r = await restPost('liberarMesa', {mesa_id: contexto.mesa_id, factura_confirmada: contexto.factura_id});
        if(!r || !(r.ok || r.status)) showAlert('warning','Mesa','La factura se pagó, pero no se pudo liberar la mesa automáticamente.');
      }catch(e){
        showAlert('warning','Mesa','La factura se pagó, pero no se pudo liberar la mesa automáticamente.');
      }
    }

    cargaFacturaMesaSecuencia++;
    facturaActual=null;
    limpiarPedidoLocalNoPersistido({limpiarCliente:false, limpiarObservaciones:false});
    updateProductBadges();
    if(observacionesTextarea) observacionesTextarea.value='';
    clienteSeleccionado={id:1,nombre:'CONSUMIDOR FINAL',identificacion:''};
    pintarClienteInfoHeader();
    mesaSeleccionada=null;
    setServicioTipo('llevar');
    setMesaSeleccionadaUI(null);
    setTipoFacturaRestaurante('contado',{silencioso:true});
    if(facturaTitle) facturaTitle.innerHTML=usaComandasOperacion()?'<i class="fas fa-receipt"></i> Nueva Comanda':'<i class="fas fa-cash-register"></i> Nueva venta';
    if(btnImprimir) btnImprimir.disabled=true;
    updateAccionPrincipalUI();
    await cargarMesas();
    contextoPagoRestaurante=null;
  }

  document.addEventListener('izzy:pago-confirmado', (evento) => {
    const contexto = contextoPagoRestaurante;
    if (contexto && !contexto.finalizado && Number(evento.detail?.facturaId) === Number(contexto.factura_id)) {
      finalizarUITrasPagoRestaurante(contexto);
    }
  });

  function inyectarOpcionLiberarMesaPago(){
    const bar=document.getElementById('global_options_bar');
    if(!bar || document.getElementById('rest-liberar-mesa-option')) return;
    const wrap=document.createElement('div');
    wrap.className='option-item rest-release-option';
    wrap.id='rest-liberar-mesa-option';
    wrap.style.display='none';
    wrap.innerHTML=`<label class="payment-switch mb-0"><span class="switch-label">Liberar mesa al pagar</span><input type="checkbox" id="rest-liberar-mesa-switch" checked><span class="payment-slider round"></span></label><span class="question mb-0 ml-2">Sí</span>`;
    bar.appendChild(wrap);
    $(document).off('change.restRelease','#rest-liberar-mesa-switch').on('change.restRelease','#rest-liberar-mesa-switch',function(){
      const on=$(this).is(':checked');
      $('#rest-liberar-mesa-option .question').text(on?'Sí':'No');
      if(contextoPagoRestaurante) contextoPagoRestaurante.liberar_mesa=on;
    });
  }

  function prepararModalPagoContextual(contexto){
    inyectarOpcionLiberarMesaPago();
    const mesa=contexto && contexto.servicio==='mesa';
    $('#rest-liberar-mesa-option').toggle(!!mesa);
    $('#rest-liberar-mesa-switch').prop('checked',true).trigger('change.restRelease');
  }

  async function facturarConFlujoNormal(servicio, opciones){
    opciones = opciones || {};
    if(facturandoRestaurante) return;
    if(!cajaAbierta){
      showAlert('warning','Caja cerrada','Debe aperturar la caja antes de cobrar.');
      return;
    }
    if(!Array.isArray(comandaItems)||!comandaItems.length){showAlert('warning','Sin productos','Agregue productos antes de cobrar.');return;}
    servicio = servicio==='mesa' ? 'mesa' : 'llevar';
    if(servicio==='mesa' && !mesaIdActual()){showAlert('warning','Mesa requerida','Seleccione una mesa antes de cobrar.');return;}
    if(Number(window.REST_COLABORADOR_ID||0)<=0){showAlert('error','Cajero no identificado','No se pudo identificar el colaborador de la sesión.');return;}

    // El SweetAlert de confirmación del pago se muestra JUSTO ANTES
    // de abrir el modal oficial de pagos. No se confirma aquí para evitar
    // que el usuario confirme demasiado pronto.
    confirmandoCobroMesa=false;
    facturandoRestaurante=true;
    const cobrarBtn = servicio==='mesa' ? document.getElementById('btn-cobrar-mesa') : document.getElementById('btn-guardar');
    setButtonBusy(cobrarBtn,true,'Preparando factura…');
    try{
      let facturaId = facturaIdActual();
      const usaBorradorFiscal = comandaItems.some(item => item.linea || item.promo_id);
      if(servicio==='mesa' && !(facturaActual?.emitida && usaBorradorFiscal)){
        const saved=await guardarCuentaMesa({silencioso:true,imprimirAlEnviar:false,enviarComanda:false});
        facturaId=Number(saved.factura_id||facturaId||0);
      } else if (usaBorradorFiscal && !facturaActual?.emitida) {
        const saved = await restPost('guardarFacturaRestaurante', { servicio:'llevar', factura_id:facturaId,
          clientes_id:clienteIdActual(), tipo_factura:tipoFacturaRestauranteActual(),
          observaciones:String(observacionesTextarea?.value||''),detalle:prepararDetalleRestaurante(),enviar_comanda:0 });
        if (!saved?.ok) throw Error(saved?.msg || 'No se pudo guardar la preparación.');
        facturaId = Number(saved.factura_id || 0);
        facturaActual = {facturas_id:facturaId};
      }

      contextoPagoRestaurante={
        servicio,
        factura_id:facturaId,
        mesa_id:servicio==='mesa'?mesaIdActual():0,
        liberar_mesa:servicio==='mesa',
        observaciones:String((observacionesTextarea&&observacionesTextarea.value)||'').trim(),
        ticket_snapshot:crearSnapshotTicket({factura_id:facturaId}),
        finalizado:false
      };
      const response=await $.ajax({
        type:'POST',
        url:BASE+'ajax/addFacturaAjax.php',
        data:construirPayloadFacturaNormal(facturaId).toString(),
        contentType:'application/x-www-form-urlencoded; charset=UTF-8',
        dataType:'text',
        timeout:20000
      });

      const realId=validarRespuestaFacturaNormal(response);
      contextoPagoRestaurante.factura_id=realId;
      if(contextoPagoRestaurante.ticket_snapshot) contextoPagoRestaurante.ticket_snapshot.factura_id=realId;
      facturaActual={id:realId,factura_id:realId,facturas_id:realId,emitida:true};

      // IMPORTANTE: no ejecutar con eval() el script devuelto por addFacturaAjax.
      // Ese script pertenece a la vista normal de Facturas y puede intentar
      // resetear #formulario_facturacion, que no existe en Restaurante.
      // El backend oficial YA hizo la factura/numeración; desde aquí abrimos
      // solamente el flujo oficial de pago con el ID real generado.
      const esCredito = tipoFacturaRestauranteActual() === 2;
      contextoPagoRestaurante.esCredito = esCredito;

      if(esCredito){
        // El controlador oficial ya registró la CxC. No existe pago inmediato.
        if(typeof printBill === 'function'){
          try{ printBill(realId); }catch(_){}
        }else{
          showAlert('info','Factura al crédito','La factura fue registrada correctamente. Puede imprimirla desde el historial de facturas.');
        }

        await finalizarUITrasPagoRestaurante(contextoPagoRestaurante);
        showAlert('success','Factura al crédito','La factura al crédito fue registrada correctamente.');
      }else{
        // PUNTO EXACTO DE CONFIRMACIÓN:
        // la factura ya está preparada, pero el modal de pagos TODAVÍA NO se abre.
        // Solo después de aceptar el SweetAlert se llama a pago().
        const confirmarPago = await confirmarRegistroPagoRestaurante(contextoPagoRestaurante);

        if(!confirmarPago){
          // No abrir el modal ni registrar el pago si el usuario cancela.
          contextoPagoRestaurante = null;
          showNotify && typeof showNotify === 'function'
            ? showNotify('info','Pago cancelado','No se abrió el método de pago.')
            : null;
          return;
        }

        prepararModalPagoContextual(contextoPagoRestaurante);

        if(typeof pago !== 'function'){
          throw new Error('No está disponible el flujo oficial de pagos.');
        }

        pago(realId, 1, 'factura');
      }
    }catch(e){
      contextoPagoRestaurante=null;
      showAlert('error','No se pudo facturar',e && e.message ? e.message : 'Ocurrió un error al registrar la factura.');
    }finally{
      facturandoRestaurante=false;
      setButtonBusy(cobrarBtn,false);
      updateAccionPrincipalUI();
    }
  }

  $(document).off('click.restCobrarMesa','#btn-cobrar-mesa').on('click.restCobrarMesa','#btn-cobrar-mesa',function(e){
    if(e){ e.preventDefault(); e.stopImmediatePropagation(); }
    if(facturandoRestaurante || confirmandoCobroMesa) return;
    facturarConFlujoNormal('mesa');
  });

  function guardarFactura(){
    if (!Array.isArray(comandaItems) || !comandaItems.length) {
      showAlert('warning','Sin productos','Agregue productos a la comanda.');
      return false;
    }
    const esLlevar=getServicioTipo()==='llevar';
    if(esLlevar){
      facturarConFlujoNormal('llevar');
      return false;
    }
    const mesa_id=mesaIdActual();
    if(!mesa_id){showAlert('warning','Mesa requerida','Debe seleccionar una mesa.');return false;}
    const tile=document.querySelector(`${MESA_TILE_SELECTOR}[data-mesa-id="${mesa_id}"]`);
    const estado=String((tile&&tile.getAttribute('data-estado'))||'disponible').toLowerCase();
    if(estado==='mantenimiento'){showAlert('warning','Mesa no disponible','La mesa se encuentra en mantenimiento.');return false;}

    showConfirm(
      'Guardar pedido',
      usaComandasOperacion()
        ? (facturaIdActual()
            ? '¿Desea guardar los cambios? Si agregó productos nuevos, solo esos productos se enviarán a preparación.'
            : '¿Desea guardar el pedido y enviar los productos a preparación?')
        : (facturaIdActual() ? '¿Desea guardar los cambios de esta cuenta?' : '¿Desea guardar esta cuenta?'),
      ()=>{
        if(guardandoFactura) return;
        guardandoFactura=true;
        setButtonBusy(btnGuardar,true,'Guardando…');
        guardarCuentaMesa({silencioso:false,imprimirAlEnviar:true,enviarComanda:true})
          .catch(e=>showAlert('error','Error',e.message||'No se pudo guardar el pedido'))
          .finally(()=>{guardandoFactura=false;setButtonBusy(btnGuardar,false);updateAccionPrincipalUI();if(isMobileAssistantActive())rsMobileUpdate();});
      });
    return false;
  }

  function cerrarFactura() {
    if (!facturaActual || !(facturaActual.id || facturaActual.factura_id)) {
      showAlert('warning','Advertencia','No hay factura abierta'); 
      return; 
    }
    if(getServicioTipo()==='mesa'){
      showAlert('info','Cuenta de mesa','Esta cuenta debe finalizarse mediante “Cobrar mesa”.');
      return;
    }
    const fid = facturaActual.id || facturaActual.factura_id;
  
    showConfirm('Cancelar cuenta', '¿Desea cancelar esta cuenta abierta? Se retirará de Cuentas abiertas y, si tenía mesa, la mesa quedará disponible. La cuenta no se elimina físicamente: queda marcada como cancelada para conservar trazabilidad.', () => {
      fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `action=closeFactura&csrf=${encodeURIComponent(csrfSalon())}&factura_id=${encodeURIComponent(fid)}`
      })
        .then(r => r.json())
        .then(data => {
          if (!data.status) { showAlert('error','Error', data.message || 'Error al cerrar la factura'); return; }
  
          showAlert('success','Cuenta cancelada','La cuenta fue cancelada correctamente.');
          facturaActual = null;
          comandaItems = [];
          actualizarComandaUI();
  
          // UI neutral
          setServicioTipo('llevar');      
          setMesaSeleccionadaUI(null);    
          if (facturaTitle) facturaTitle.innerHTML = usaComandasOperacion()?'<i class="fas fa-receipt"></i> Nueva Comanda':'<i class="fas fa-cash-register"></i> Nueva venta';
          if (btnImprimir) btnImprimir.disabled = true;
  
          cargarMesas();
        })
        .catch(() => { showAlert('error','Error','Error al cerrar la factura'); });
    });
  }  

  function limpiarComanda() {
    limpiarPedidoLocalNoPersistido();
  }

  // ======= ISV del modal de Producto =======
  function abrirEdicionCategoria(cat){
    editContext.categoriaId = cat.id;
    const inp = document.getElementById('cat-nombre');
    const hid = document.getElementById('cat-id');
  
    if (inp) inp.value = cat.nombre || '';
    if (hid) hid.value = String(cat.id || '');
  
    const titulo = document.getElementById('titulo-modal-categoria');
    if (titulo) titulo.textContent = 'Editar Categoría';
  
    // Establecer estación correcta
    const estacionActual = normalizeEstacion(cat);
    const radioEstacion = document.querySelector(`#form-categoria input[name="catEstacion"][value="${estacionActual}"]`);
    if (radioEstacion) radioEstacion.checked = true;
  
    // Limpiar validación antes de mostrar
    limpiarValidacionFormulario('form-categoria');
  
    // Mostrar modal
    if (modalCategoria) abrirDialogoRestaurante(modalCategoria);
  
    // 👉 Foco inmediato al input nombre
    if (inp) {
      setTimeout(() => {
        inp.focus({ preventScroll: true });
        inp.select?.(); // selecciona el texto
      }, 50); // pequeño delay por el render del modal
    }
  }  

  // ===== Uploader de imagen producto =====
function abrirModalCombos(){
  if (!modalCombos) return;
  abrirDialogoRestaurante(modalCombos);
  cargarCombos();
}

// Lista combos (grid)
function cargarCombos(){
  return fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body: 'action=loadCombos'
  })
  .then(r=>r.json())
  .then(data=>{
    if (!data || !data.status){
      showAlert('error','Error','No se pudieron cargar los combos');
      return;
    }
    combos = data.combos || [];

    window.__comboProductoIds = new Set((combos || []).map(c => parseInt(c.productos_id || c.producto_id, 10)).filter(Boolean));
    
    renderizarCombos();
  })
  .catch(()=> showAlert('error','Error','Error al cargar combos'));
}

// Render tarjetas de combos
function renderizarCombos(){
  if (!combosGrid) return;
  combosGrid.innerHTML = '';

  // 🔹 Construye (o actualiza) el Set global de productos que SON combos
  //    Lo usamos luego al pintar la grilla de productos para mostrar el badge.
  try {
    window.__comboProductoIds = new Set((combos || [])
      .map(c => parseInt(c.productos_id || c.producto_id, 10))
      .filter(Boolean));
  } catch(e){
    window.__comboProductoIds = new Set();
  }

  if (!combos || !combos.length){
    combosGrid.innerHTML = `
      <div class="state-empty">
        <div class="icon"><i class="fas fa-layer-group"></i></div>
        <h4>No hay combos configurados</h4>
        <p>Crea tu primer combo con el botón "Nuevo combo"</p>
      </div>`;
    return;
  }

  const fmt = (n)=> new Intl.NumberFormat('es-HN',{minimumFractionDigits:2, maximumFractionDigits:2}).format(n);

  combos.forEach(c => {
    const comboId   = c.combo_id || c.id;
    const maestroId = c.productos_id || c.producto_id;
    const prod      = findProductoById(maestroId) || { nombre: c.nombre_combo || `Producto #${maestroId}`, precio_venta: 0 };
    const nombre    = c.nombre_combo || prod.nombre || `Combo #${comboId}`;
    // Si combo.precio_venta es NULL => usa precio del producto padre
    const precio    = (c.precio_venta===null || typeof c.precio_venta==='undefined')
                        ? (prod.precio_venta ? `L ${fmt(parseFloat(prod.precio_venta))}` : '-')
                        : `L ${fmt(parseFloat(c.precio_venta))}`;
    const activo    = (String(c.activo)==='1' || c.activo===true);
    const version   = c.version_actual ? `v${c.version_actual}` : '';

    const card = document.createElement('div');
    card.className = 'combo-card';
    card.innerHTML = `
      <div class="combo-card-header">
        <h4 class="combo-card-title">${nombre} <small class="text-muted">${version}</small></h4>
        <div class="combo-card-status ${activo ? 'active' : 'inactive'}">
          <span class="status-indicator ${activo ? 'active' : 'inactive'}"></span>
          ${activo ? 'Activo' : 'Inactivo'}
        </div>
      </div>
      <div class="combo-card-body">
        <div class="combo-card-info">
          <div class="combo-card-price">${precio}</div>
          <div class="combo-card-items">${c.items_count ?? (c.componentes_resumen || '-') } componentes</div>
          <div class="combo-card-producto">Maestro: <strong>${prod.nombre}</strong></div>
        </div>
      </div>
      <div class="combo-card-actions">
        <button class="btn btn-sm btn-primary" data-action="edit" data-id="${comboId}">
          <i class="fas fa-edit"></i> Editar
        </button>
        <button class="btn btn-sm btn-danger" data-action="delete" data-id="${comboId}">
          <i class="fas fa-trash"></i> Eliminar
        </button>
      </div>`;
    combosGrid.appendChild(card);
  });

  combosGrid.onclick = (e)=>{
    const btn = e.target.closest('button[data-action]');
    if(!btn) return;
    const id = btn.getAttribute('data-id');
    const action = btn.getAttribute('data-action');
    if (action==='edit')   abrirEditorComboExistente(id);
    if (action==='delete') eliminarCombo(id);
  };
}

// ----- Editor de Combo -----

function abrirEditorComboNuevo() {
  if (!modalComboEditor) return;

  setComboEditorTitle('Nuevo combo');
  setComboEditorIds('', 1, '');   // comboId vacío, activo=1, sin maestro
  clearComboItemsContainer();
  fillComboProductoOptions(null, null); // llena selector maestro excluyendo ya usados
  setPrecioComboUI(null);          // null => hereda precio del producto maestro
  addComboItemRow();

  const help = document.getElementById('combo-help-message');
  if (help){
    help.innerHTML = `
      <div class="combo-guide">
        <div class="combo-guide-step"><span>1</span><div><strong>Elige el producto combo</strong><small>Es el producto que verá y cobrará el cajero.</small></div></div>
        <div class="combo-guide-step"><span>2</span><div><strong>Agrega sus componentes</strong><small>Define productos, cantidades, unidad y merma.</small></div></div>
        <div class="combo-guide-step"><span>3</span><div><strong>Configura opciones</strong><small>Solo si el cliente puede elegir entre categorías.</small></div></div>
      </div>`;
  }
  renderReglasCategoria([]);

  abrirDialogoRestaurante(modalComboEditor);
  
  initSelect2All('#modal-combo-editor');
  $('#combo-producto').trigger('focus');
}


function abrirEditorComboExistente(comboId){
  // Busca info básica del combo en la lista ya cargada
  const combo = combos.find(x => parseInt(x.combo_id||x.id,10) === parseInt(comboId,10));
  const maestroPid = combo ? (combo.productos_id || combo.producto_id) : null;
  const activo = combo ? (String(combo.activo)==='1' ? 1 : 0) : 1;
  // Si el combo tiene precio propio -> número; si hereda -> null/undefined
  const precioCombo = (combo && combo.hasOwnProperty('precio_venta')) ? combo.precio_venta : null;

  // Carga el detalle de componentes
  fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php',{
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body: `action=loadComboDetalle&combo_id=${encodeURIComponent(comboId)}`
  })
  .then(r=>r.json())
  .then(data=>{
    if (!data || !data.status){
      showAlert('error','Error','No se pudo cargar el detalle del combo');
      return;
    }

    const items = data.combo_detalle || [];

    // Configura encabezado/estado/maestro
    setComboEditorTitle('Editar combo');
    setComboEditorIds(comboId, activo, maestroPid);               // setea hidden del padre
    clearComboItemsContainer();
    fillComboProductoOptions(maestroPid, comboId);                 // llena select del padre
    initSelect2All();
    setPrecioComboUI(precioCombo);                                 // precio propio vs heredado

    // Pinta filas
    if (Array.isArray(items) && items.length){
      items.sort((a,b)=> (parseInt(a.orden||1)-parseInt(b.orden||1)));
      items.forEach(it => addComboItemRow({
        productos_id: it.productos_id,
        cantidad_por_porcion: it.cantidad_por_porcion,
        unidad: it.unidad || '',
        merma_pct: it.merma_pct || 0,
        obligatorio: (String(it.obligatorio)==='1'),
        precio_extra: it.precio_extra || 0,
        orden: it.orden || 1
      }));
    } else {
      addComboItemRow();
    }
    
    // 🔒 FILTRO DURO: oculta el padre en TODAS las filas ya pintadas
    refiltrarComponentesContraPadre();

     // 🔹 Cargar y pintar reglas por categoría
    cargarReglasCombo(comboId).then(reglas => renderReglasCategoria(reglas));

    const help = document.getElementById('combo-help-message');
    if (help){
      help.innerHTML = `
        <div class="combo-guide combo-guide--edit">
          <div class="combo-guide-step"><span><i class="fas fa-edit"></i></span><div><strong>Editando combo</strong><small>Actualiza componentes, precio u opciones sin cambiar el producto maestro.</small></div></div>
        </div>`;
    }

    // Muestra modal
    if (modalComboEditor) abrirDialogoRestaurante(modalComboEditor);
  })
  .catch(()=> showAlert('error','Error','Error al cargar el detalle del combo'));
}

function setComboEditorTitle(text){
  const el = document.getElementById('titulo-modal-combo');
  if (el) el.textContent = text;
}

// comboId + switch activo + maestro (hidden en edición o select en creación)
function setComboEditorIds(comboId, activo, productos_id){
  const hid = document.getElementById('combo-id');
  if (hid) hid.value = comboId ? String(comboId) : '';

  // Hidden maestro (edición) para mantener relación
  let hidProd = document.getElementById('combo-producto-hidden');
  if (!hidProd){
    hidProd = document.createElement('input');
    hidProd.type = 'hidden';
    hidProd.id   = 'combo-producto-hidden';
    hidProd.name = 'combo_producto_hidden';
    (modalComboEditor || document.body).appendChild(hidProd);
  }
  hidProd.value = productos_id ? String(productos_id) : '';

  // Switch Activo
  const switchContainer = document.getElementById('combo-activo-container');
  if (switchContainer) {
    switchContainer.innerHTML = `
      <label class="switch">
        <input type="checkbox" id="combo-activo-switch" ${activo ? 'checked' : ''}>
        <span class="slider round"></span>
      </label>
      <span class="switch-label">Combo activo</span>`;
  }

  // Mostrar maestro en edición
  const productoDisplay = document.getElementById('combo-producto-display');
  const productoSelectContainer = document.getElementById('combo-producto-container');

  if (productos_id && comboId) {
    const producto = findProductoById(productos_id);
    if (producto && productoDisplay) {
      productoDisplay.innerHTML = `
        <div class="selected-product-display">
          <strong>Producto maestro:</strong>
          <span class="product-name-highlight">${producto.nombre}</span>
        </div>
        <p class="help-text"><small>Este producto representa el combo en ventas.</small></p>`;
      productoDisplay.style.display = 'block';
    }
    if (productoSelectContainer) productoSelectContainer.style.display = 'none';
  } else {
    if (productoDisplay) productoDisplay.style.display = 'none';
    if (productoSelectContainer) productoSelectContainer.style.display = 'block';
  }
}

// Precio del combo: null => hereda del producto maestro; número => precio propio
function setPrecioComboUI(precio){
  const wrap = document.getElementById('combo-precio-wrap');
  if (!wrap) return;

  const propio = (precio !== null && precio !== undefined && precio !== '');
  wrap.innerHTML = `
    <div class="combo-price-header">
      <span class="combo-price-icon"><i class="fas fa-tags"></i></span>
      <div><strong>Precio del combo</strong><small>Usa el precio del producto maestro o define uno especial.</small></div>
    </div>
    <div class="combo-price-options">
      <label class="combo-price-option">
        <input type="radio" name="comboPrecioModo" value="heredar" ${!propio ? 'checked':''}>
        <span><i class="fas fa-link"></i><strong>Heredar precio</strong><small>Usar el precio actual del producto maestro.</small></span>
      </label>
      <label class="combo-price-option">
        <input type="radio" name="comboPrecioModo" value="propio" ${propio ? 'checked':''}>
        <span><i class="fas fa-dollar-sign"></i><strong>Precio propio</strong><small>Definir un precio exclusivo para este combo.</small></span>
      </label>
      <div class="combo-price-input">
        <label for="combo-precio-valor">Precio especial</label>
        <input type="number" class="form-control" id="combo-precio-valor" min="0" step="0.01" placeholder="0.00" ${!propio ? 'disabled':''} value="${propio ? Number(precio).toFixed(2) : ''}">
      </div>
    </div>
  `;

  const radios = wrap.querySelectorAll('input[name="comboPrecioModo"]');
  const inputPrecio = document.getElementById('combo-precio-valor');
  radios.forEach(r=>{
    r.addEventListener('change', ()=>{
      const esPropio = r.checked && r.value === 'propio';
      if (!r.checked) return;
      inputPrecio.disabled = !esPropio;
      if (esPropio){
        if (!inputPrecio.value) inputPrecio.value = '0.00';
        inputPrecio.focus();
        inputPrecio.select?.();
      } else {
        inputPrecio.value = '';
      }
    });
  });
}

// Llena el select del producto maestro (excluye los ya usados por otros combos)
// === Helpers para saber qué productos ya son padre de un combo
function getUsadosComoPadreSet(currentComboId){
  const usados = new Set();
  (combos || []).forEach(c=>{
    const cid = String(c.combo_id || c.id || '');
    const pid = String(c.productos_id || c.producto_id || '');
    if (!pid) return;
    // Si estoy editando, permito el padre del combo actual
    if (currentComboId && String(currentComboId) === cid) return;
    usados.add(pid);
  });
  return usados;
}

function isProductoUsadoComoPadre(pid, currentComboId){
  return getUsadosComoPadreSet(currentComboId).has(String(pid));
}

// === Llenar el select del producto maestro (mostrar todos, marcar los ya usados)
function fillComboProductoOptions(selectedProductoId, currentComboId){
  const sel = document.getElementById('combo-producto');
  if (!sel) return;

  // Productos ya usados como padre por otros combos (excepto el actual al editar)
  const usados = getUsadosComoPadreSet(currentComboId);

  const opts = productos.map(p=>{
    const idStr = String(p.productos_id);
    const selected = (String(selectedProductoId) === idStr) ? 'selected' : '';
    const disabled = (usados.has(idStr) && !selected) ? 'disabled' : '';
    const badge = (usados.has(idStr) && !selected) ? ' (ya es combo)' : '';
    return `<option value="${p.productos_id}" ${selected} ${disabled}>${p.nombre}${badge}</option>`;
  }).join('');

  sel.innerHTML = `<option value=""></option>${opts}`;
  if (selectedProductoId) sel.value = String(selectedProductoId);

  izzyRefreshSelect2($(sel));

  // Cuando cambie el padre, actualiza hidden + refiltra componentes
  $(sel).off('change.restCombo').on('change.restCombo', ()=>{
    const hid = document.getElementById('combo-producto-hidden');
    if (hid) hid.value = sel.value || '';
    refiltrarComponentesContraPadre();
  });
}

// Re-filtra TODAS las filas de componentes para ocultar el producto padre actual
function refiltrarComponentesContraPadre(){
  // Padre vigente: usa hidden (edición) o select (creación)
  const padreId = (document.getElementById('combo-producto-hidden')?.value)
               || (document.getElementById('combo-producto')?.value) || '';

  const rows = document.querySelectorAll('#combo-items-container .component-row');
  rows.forEach(row=>{
    const selProd = row.querySelector('select.combo-item-producto');
    if (!selProd) return;

    // Valor actual antes de reconstruir opciones
    const valorPrevio = selProd.value || '';

    // Reconstruye opciones EXCLUYENDO al padre
    const opciones = productos
      .filter(p => String(p.productos_id) !== String(padreId))
      .map(p => `<option value="${p.productos_id}">${p.nombre}</option>`)
      .join('');

    selProd.innerHTML = `<option value=""></option>${opciones}`;

    // Restaura selección si no era el padre; si era el padre, se limpia
    if (valorPrevio && String(valorPrevio) !== String(padreId)){
      selProd.value = valorPrevio;
    } else {
      selProd.value = '';
    }

    // Refresca Select2 si está activo
    if (typeof $ !== 'undefined' && $.fn.select2){
      $(selProd).trigger('change.select2');
    }
  });
}

function calcularDisponibilidadComboUI(comboId, cantidad=1){
  if (!comboId){
    showAlert('info','Info','Guarda el combo primero para calcular disponibilidad.');
    return;
  }
  const fd = new FormData();
  fd.append('action','calcComboDisponibilidad');
  fd.append('combo_id', String(comboId));
  fd.append('cantidad', String(cantidad));

  fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', { method:'POST', body: fd })
    .then(r=>r.json())
    .then(res=>{
      if(!res || !res.status){ showAlert('error','Error',res?.message||'No se pudo calcular'); return; }
      showAlert('success','Disponibilidad', `Disponibles: ${res.disponibles} | ¿Alcanza para ${cantidad}? ${res.alcanza_para.toUpperCase()}`);
    })
    .catch(()=> showAlert('error','Error','Error al consultar disponibilidad'));
}

// Limpia contenedor de componentes
function clearComboItemsContainer(){
  const container = document.getElementById('combo-items-container');
  if (container) container.innerHTML = '';
}

function addComboItemRow(data){
  const container = document.getElementById('combo-items-container');
  if (!container) return;

  if (container.children.length >= MAX_COMPONENTES){
    showAlert('warning','Máximo alcanzado',`Solo se permiten ${MAX_COMPONENTES} componentes por combo.`);
    return;
  }

  const idx = container.children.length + 1;
  const d = Object.assign({
    productos_id: '',
    cantidad_por_porcion: 1,
    unidad: 'und',
    merma_pct: 0,
    obligatorio: true,
    precio_extra: 0,
    orden: idx
  }, data || {});

  // Padre actual (hidden o select)
  const productoMaestroId =
      (document.getElementById('combo-producto-hidden')?.value) ||
      (document.getElementById('combo-producto')?.value) || '';

  // Lista filtrada: NUNCA incluir el padre
  const productosFiltrados = productos.filter(p =>
    String(p.productos_id) !== String(productoMaestroId)
  );

  const options = productosFiltrados.map(p => {
    const sel = (String(p.productos_id) === String(d.productos_id)) ? 'selected' : '';
    return `<option value="${p.productos_id}" ${sel}>${p.nombre}</option>`;
  }).join('');

  const unidadOpts = UNIDADES_COMBO.map(u=>{
    const sel = (String(u).toLowerCase()===String(d.unidad||'').toLowerCase()) ? 'selected':'';
    return `<option value="${u}" ${sel}>${u}</option>`;
  }).join('');

  const row = document.createElement('div');
  row.className = 'component-row card';
  row.innerHTML = `
    <div class="component-header">
      <h5>Componente #${idx}</h5>
      <button type="button" class="btn btn-sm btn-danger" data-remove-row="1" title="Quitar">
        <i class="fas fa-times"></i>
      </button>
    </div>

    <div class="component-body">
      <!-- PRODUCTO -->
      <div class="form-group">
        <label>Producto <small class="text-muted">(insumo o artículo hijo)</small></label>
        <select class="combo-item-producto select2" data-placeholder="Selecciona un producto">
          <option value=""></option>
          ${options}
        </select>
      </div>

      <!-- CANTIDAD -->
      <div class="form-group">
        <label>Cantidad por porción</label>
        <input type="number" class="form-control combo-item-cantidad" min="0.0001" step="0.0001" value="${d.cantidad_por_porcion}">
      </div>

      <!-- UNIDAD -->
      <div class="form-group">
        <label>Unidad</label>
        <select class="form-control combo-item-unidad">
          ${unidadOpts}
        </select>
      </div>

      <!-- MERMA -->
      <div class="form-group">
        <label>Merma (%) <small class="text-muted">Ej.: 10 = consumir 10% extra (pérdidas)</small></label>
        <input type="number" class="form-control combo-item-merma" min="0" max="100" step="0.01" value="${Number(d.merma_pct).toFixed(2)}">
      </div>

      <!-- OBLIGATORIO -->
      <div class="form-group">
        <label>Componente obligatorio</label>
        <label class="checkbox-container" style="margin-top:4px;">
          <input type="checkbox" class="combo-item-obligatorio" ${d.obligatorio ? 'checked' : ''}>
          <span class="checkmark"></span>
          <span style="margin-left:6px;">Siempre incluido</span>
        </label>
      </div>

      <!-- PRECIO EXTRA -->
      <div class="form-group">
        <label>Precio extra <small class="text-muted">(si aplica)</small></label>
        <input type="number" class="form-control combo-item-extra" min="0" step="0.01" value="${Number(d.precio_extra).toFixed(2)}">
      </div>

      <!-- ORDEN -->
      <div class="form-group">
        <label>Orden</label>
        <input type="number" class="form-control combo-item-orden" min="1" step="1" value="${d.orden}">
      </div>
    </div>
  `;
  container.appendChild(row);

  appendInlineHelpsForComboRow(row);

  // Quitar fila
  row.querySelector('[data-remove-row]')?.addEventListener('click', ()=>{
    row.remove();
    reindexComboItems();
  });

  // Activa Select2 en la fila
  initSelect2ForComboRow(row);
  reindexComboItems();
}

  // Pegarlo en facturasRestaurante.js (por ejemplo, debajo de addComboItemRow)
  function appendInlineHelpsForComboRow(row){
    const defs = [
      ['.combo-item-producto',      'Insumo que compone el combo y se descuenta del inventario.'],
      ['.combo-item-cantidad',      'Consumo por 1 combo. Debe ser > 0.'],
      ['.combo-item-unidad',        'Unidad compatible con tu inventario (g, ml, und, etc.).'],
      ['.combo-item-merma',         'Pérdida prevista. 10 = +10% al consumo para cubrir desperdicio.'],
      ['.combo-item-extra',         'Si el componente es opcional y se elige, suma este monto.'],
      ['.combo-item-obligatorio',   'Si está marcado, siempre se incluye y descuenta.'],
      ['.combo-item-orden',         'Posición de visualización del componente.']
    ];

    defs.forEach(([selector, help])=>{
      const input = row.querySelector(selector);
      if (!input) return;

      const group = input.closest('.form-group');
      const label = group ? group.querySelector('label') : null;

      // small debajo del label
      if (label && !label.querySelector('.help-inline')){
        const sm = document.createElement('small');
        sm.className = 'help-inline text-muted';
        sm.textContent = help;
        label.appendChild(sm);
      }
      // tooltip nativo
      input.setAttribute('title', help);
    });
  }

function reindexComboItems(){
  const rows = document.querySelectorAll('#combo-items-container .component-row');
  let n = 1;
  rows.forEach(r => {
    const ord = r.querySelector('.combo-item-orden');
    if (ord) ord.value = n++;
    const header = r.querySelector('.component-header h5');
    if (header) header.textContent = `Componente #${n-1}`;
  });
}

// Recolecta items listos para enviar a combo_detalle
function collectComboItems(){
  const rows = document.querySelectorAll('#combo-items-container .component-row');
  const items = [];
  for (let r of rows){
    const prodSel   = r.querySelector('select.combo-item-producto');
    const producto_id = prodSel ? (prodSel.value || '') : '';
    if (!producto_id) continue;

    const cantidad   = parseFloat((r.querySelector('.combo-item-cantidad')||{}).value || '1') || 1;
    const unidad     = (r.querySelector('.combo-item-unidad')||{}).value || 'und';
    const merma      = parseFloat((r.querySelector('.combo-item-merma')||{}).value || '0') || 0;
    const obligatorio= (r.querySelector('.combo-item-obligatorio')||{}).checked ? 1 : 0;
    const precioExtra= parseFloat((r.querySelector('.combo-item-extra')||{}).value || '0') || 0;
    const orden      = parseInt((r.querySelector('.combo-item-orden')||{}).value || '1',10) || 1;

    items.push({
      productos_id: parseInt(producto_id,10),
      cantidad_por_porcion: cantidad,
      unidad: unidad || null,
      merma_pct: Math.max(0, Math.min(100, merma)),
      obligatorio,
      precio_extra: precioExtra,
      orden
    });
  }
  return items;
}

// ====== Reglas por categoría (UI) ======
function renderReglasCategoria(reglas = []) {
  const body = document.getElementById('combo-reglas-rows');
  if (!body) return;

  const opts = (Array.isArray(categorias) ? categorias : []).map(c => {
    const id = c.id || c.categoria_id || c.categoriaId || '';
    const nombre = c.nombre || c.text || '';
    return `<option value="${id}">${escapeHtml(nombre)}</option>`;
  }).join('');

  body.innerHTML = '';

  if (!reglas || !reglas.length) {
    body.innerHTML = `
      <div class="combo-rules-empty">
        <i class="fas fa-sliders-h"></i>
        <div>
          <strong>Sin reglas especiales</strong>
          <small>Agrega una regla solo si deseas limitar cuántos productos puede elegir el cliente de una categoría.</small>
        </div>
      </div>`;
    return;
  }

  (reglas || []).forEach((r, index) => {
    const row = document.createElement('div');
    row.className = 'combo-rule-row';
    row.innerHTML = `
      <div class="combo-rule-number">${index + 1}</div>
      <div class="form-group">
        <label>Categoría</label>
        <select class="form-control regla-categoria">
          <option value="">Seleccione una categoría…</option>
          ${opts}
        </select>
      </div>
      <div class="form-group combo-rule-max">
        <label>Máx. selección</label>
        <input type="number" class="form-control regla-max" min="1" value="${parseInt(r.max_seleccion||1,10)}">
      </div>
      <button type="button" class="btn btn-danger btn-sm combo-rule-remove" data-remove-regla="1" title="Quitar regla">
        <i class="fas fa-trash"></i>
      </button>
    `;
    body.appendChild(row);
    const sel = row.querySelector('.regla-categoria');
    if (sel) sel.value = String(r.categoria_id || '');
  });

  body.onclick = (e)=>{
    const btn = e.target.closest('button[data-remove-regla="1"]');
    if (!btn) return;
    const row = btn.closest('.combo-rule-row');
    if (row) row.remove();
    if (!body.querySelector('.combo-rule-row')) renderReglasCategoria([]);
  };
}

function collectReglasCategoria(){
  const rows = Array.from(document.querySelectorAll('#combo-reglas-rows .combo-rule-row'));
  return rows.map(row => {
    const cat = row.querySelector('.regla-categoria')?.value || '';
    const max = parseInt(row.querySelector('.regla-max')?.value || '1', 10);
    if (!cat) return null;
    return { categoria_id: parseInt(cat,10), max_seleccion: isNaN(max) ? 1 : Math.max(1, max) };
  }).filter(Boolean);
}

function cargarReglasCombo(comboId){
  return fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:`action=loadComboCategoriaReglas&combo_id=${encodeURIComponent(comboId)}`
  })
  .then(r=>r.json())
  .then(d => (d && d.status) ? (d.reglas || []) : []);
}

// Botón Añadir regla
(function(){
  const btnAddRegla = document.getElementById('btn-add-regla');
  if (btnAddRegla){
    btnAddRegla.addEventListener('click', ()=>{
      const cur = collectReglasCategoria();
      // intenta seleccionar la primera categoría disponible por defecto
      const primeraCatId = (Array.isArray(categorias) && categorias.length) ? (categorias[0].id || categorias[0].categoria_id) : null;
      cur.push({ categoria_id: primeraCatId, max_seleccion: 1 });
      renderReglasCategoria(cur);
    });
  }

  // ===========================================================
  //  CENTRO DE AYUDA DINÁMICO
  //  Solo documentación/UI. No modifica lógica de negocio.
  // ===========================================================
  const RS_HELP_TOPICS = [
    {
      id:'inicio', category:'Primeros pasos', icon:'fa-play-circle',
      title:'Cómo iniciar una venta',
      keywords:['inicio','nueva venta','empezar','venta','pedido','flujo'],
      short:'El flujo básico para comenzar una venta desde cero.',
      body:()=>`
        <ol class="rs-help-steps">
          <li><b>Revise la caja:</b> si está cerrada, primero debe aperturarla.</li>
          ${usaMesasOperacion()
            ? '<li><b>Elija el servicio:</b> Para llevar o En mesa. Si es En mesa, seleccione una mesa disponible.</li>'
            : '<li><b>Venta directa:</b> agregue los productos; este negocio no requiere selección de mesa.</li>'}
          <li><b>Seleccione el cliente:</b> puede usar Consumidor final o cambiarlo antes de cobrar.</li>
          <li><b>Agregue productos:</b> use tarjetas, búsqueda o escáner de código.</li>
          ${usaComandasOperacion()
            ? '<li><b>Preparación:</b> los artículos asignados a Cocina/Barra pueden enviarse a sus pantallas o ticket de orden.</li>'
            : ''}
          <li><b>Finalice:</b> cobre de inmediato o guarde la cuenta para continuarla más tarde.</li>
        </ol>`
    },
    {
      id:'cuenta-abierta', category:'Ventas y cuentas', icon:'fa-folder-open',
      title:'¿Qué es una cuenta abierta?',
      keywords:['cuenta','cuenta abierta','abierta','guardar cuenta','borrador','pendiente','recuperar'],
      short:'Una venta guardada que todavía no ha sido cobrada ni finalizada.',
      body:()=>`
        <p>Una <b>cuenta abierta</b> conserva cliente, productos, cantidades, mesa cuando aplica y el avance de preparación, pero todavía no representa una venta final pagada.</p>
        <div class="rs-help-callout"><i class="fas fa-lightbulb"></i><span>Úsela cuando el cliente seguirá pidiendo productos y desea cobrar todo al final.</span></div>
        <ul>
          <li><b>Guardar cuenta:</b> conserva la venta actual sin cobrarla.</li>
          <li><b>Cuentas abiertas:</b> muestra únicamente cuentas que siguen activas.</li>
          <li><b>Recuperar:</b> abre la misma factura; no crea una factura duplicada.</li>
          <li><b>Cerrar cuenta:</b> permite cerrar una cuenta que ya no se utilizará, según las validaciones del sistema.</li>
          <li>Las cuentas pagadas, canceladas o finalizadas <b>no deben volver a cargarse</b> como abiertas.</li>
        </ul>`
    },
    {
      id:'factura-vs-cuenta', category:'Ventas y cuentas', icon:'fa-file-invoice',
      title:'Cuenta abierta, comanda y factura: diferencias',
      keywords:['factura','comanda','cuenta abierta','diferencia','orden'],
      short:'Cada concepto cumple una función diferente.',
      body:()=>`
        <div class="rs-help-compare">
          <div><b>Cuenta abierta</b><span>Venta guardada que todavía puede modificarse y cobrarse después.</span></div>
          <div><b>Comanda / orden</b><span>Información de preparación enviada a Cocina/Barra. No sustituye la factura fiscal.</span></div>
          <div><b>Factura</b><span>Documento final generado por el proceso normal de facturación al completar el cobro.</span></div>
        </div>`
    },
    {
      id:'mesas', category:'Servicio', icon:'fa-chair',
      title:'Mesas',
      keywords:['mesa','mesas','ocupada','disponible','liberar','comer aqui','en mesa'],
      short:'Cómo seleccionar, ocupar, recuperar y liberar mesas.',
      visible:()=>usaMesasOperacion(),
      body:()=>`
        <ul>
          <li>Una mesa <b>Disponible</b> puede iniciar una venta nueva.</li>
          <li>Una mesa <b>Ocupada</b> normalmente está vinculada a una cuenta activa del día.</li>
          <li>En móvil, si una mesa tiene una cuenta existente, el sistema le pide confirmación antes de recuperarla.</li>
          <li>Las cuentas anteriores pueden conservarse para consulta sin mantener ocupada la mesa indefinidamente.</li>
          <li>Al cobrar/cerrar correctamente la cuenta, la mesa debe quedar disponible según el flujo configurado.</li>
        </ul>`
    },
    {
      id:'para-llevar', category:'Servicio', icon:'fa-bag-shopping',
      title:'Para llevar / venta directa',
      keywords:['para llevar','llevar','venta directa','sin mesa'],
      short:'Venta que no necesita una mesa.',
      body:()=>`
        <p><b>Para llevar</b> permite vender sin asignar mesa. Puede cambiar cliente, guardar una cuenta o cobrar normalmente.</p>
        ${usaComandasOperacion()
          ? '<p>Si contiene productos de preparación, esos productos pueden enviarse a Cocina/Barra aunque el pedido sea Para llevar.</p>'
          : '<p>Si las comandas están desactivadas, la venta funciona sin enviar órdenes a pantallas de preparación.</p>'}`
    },
    {
      id:'comandas', category:'Preparación', icon:'fa-clipboard-list',
      title:'Comandas y preparación',
      keywords:['comanda','cocina','barra','preparacion','enviar cocina','actualizar cocina','orden'],
      short:'Qué se envía a preparación y cómo se actualiza.',
      visible:()=>usaComandasOperacion(),
      body:()=>`
        <p>La <b>comanda</b> es la orden interna de preparación. Los productos se separan por su estación configurada.</p>
        <ul>
          <li><b>Enviar a cocina/preparación:</b> guarda la cuenta cuando corresponde y envía los productos pendientes.</li>
          <li><b>Actualizar cocina:</b> aparece al recuperar una cuenta que ya había enviado productos anteriormente.</li>
          <li>El envío es <b>incremental</b>: si ya se enviaron 1 papas y luego agrega otra, se envía únicamente la nueva cantidad.</li>
          <li>Un artículo ya finalizado en cocina no debe reaparecer como nuevo salvo que se agregue otra unidad/pedido.</li>
          <li>Los productos de Barra no deben aparecer en la pantalla de Cocina y viceversa.</li>
        </ul>`
    },
    {
      id:'estaciones', category:'Preparación', icon:'fa-fire-burner',
      title:'Cocina, Barra y grupos de preparación',
      keywords:['cocina','barra','grupo','estacion','estación','filtros'],
      short:'Clasificación interna de productos para preparación.',
      body:()=>`
        <p>Cocina y Barra son los dos grupos internos usados para clasificar productos. Sus nombres visibles pueden configurarse cuando el módulo usa comandas.</p>
        <p>Además existen las <b>categorías comerciales</b> (por ejemplo Bebidas, Entradas, Comida), que sirven para organizar el catálogo y son independientes de la estación de preparación.</p>`
    },
    {
      id:'cocina-estados', category:'Preparación', icon:'fa-kitchen-set',
      title:'Estados en la pantalla de Cocina',
      keywords:['pendiente','urgente','preparacion','finalizar','cocina estado'],
      short:'Cómo interpretar Pendiente, En preparación, Urgente y Finalizado.',
      visible:()=>usaComandasOperacion(),
      body:()=>`
        <ul>
          <li><b>Pendiente:</b> la orden llegó y espera atención.</li>
          <li><b>En preparación:</b> cocina ya comenzó a trabajarla.</li>
          <li><b>Urgente:</b> prioridad visual para llamar la atención; no debe duplicarse el indicador.</li>
          <li><b>Finalizar:</b> marca la orden como completada y deja de aparecer entre pendientes.</li>
        </ul>
        <p>El flujo puede configurarse como paso a paso o finalización directa.</p>`
    },
    {
      id:'tickets', category:'Documentos', icon:'fa-receipt',
      title:'Ticket de comanda / ticket de venta',
      keywords:['ticket','ticket comanda','ticket venta','imprimir','impresora','orden'],
      short:'Comprobante interno de la orden, separado de la factura fiscal.',
      body:()=>`
        <p>El ticket de orden sirve para preparación o control interno. <b>No reemplaza la factura fiscal.</b></p>
        <ul>
          <li>En modo restaurante/comandas puede llamarse <b>Ticket de comanda</b>.</li>
          <li>En venta directa puede mostrarse como <b>Ticket de venta</b>.</li>
          <li>La salida de la comanda permite decidir si se usa pantalla, ticket o el comportamiento configurado.</li>
          <li>La factura fiscal conserva su impresión normal desde el módulo de facturación.</li>
        </ul>`
    },
    {
      id:'clientes', category:'Clientes', icon:'fa-user',
      title:'Clientes y RTN',
      keywords:['cliente','rtn','consumidor final','cambiar cliente','crear cliente'],
      short:'Seleccionar el cliente correcto antes de finalizar.',
      body:()=>`
        <ul>
          <li><b>Consumidor final:</b> cliente genérico para ventas que no requieren datos específicos.</li>
          <li><b>Cambiar:</b> permite seleccionar otro cliente mientras la venta no haya culminado.</li>
          <li>Cuando el cliente tiene RTN, se muestra junto al nombre para poder identificarlo mejor.</li>
          <li>La creación/edición administrativa de clientes está sujeta a permisos.</li>
        </ul>`
    },
    {
      id:'factura-credito', category:'Facturación', icon:'fa-file-invoice-dollar',
      title:'Facturas de contado y crédito',
      keywords:['credito','crédito','contado','cuenta por cobrar','condicion factura','condición factura'],
      short:'Cómo elegir la condición de una factura cuando Crédito está habilitado.',
      visible:()=>permiteCreditoOperacion(),
      body:()=>`
        <p>Cuando <b>Permitir facturas al crédito</b> está activa, cada venta nueva inicia en <b>Contado</b> y el cajero puede cambiarla a <b>Crédito</b> antes de finalizar.</p>
        <ul>
          <li><b>Contado:</b> utiliza el flujo normal de cobro y métodos de pago.</li>
          <li><b>Crédito:</b> registra la factura como cuenta por cobrar y no solicita pago inmediato.</li>
          <li>Una cuenta abierta conserva la condición seleccionada al guardarse y recuperarse.</li>
          <li>Si Crédito está deshabilitado, el módulo trabaja únicamente en Contado.</li>
        </ul>`
    },
    {
      id:'caja', category:'Caja y pago', icon:'fa-cash-register',
      title:'Apertura, cierre de caja y cobro',
      keywords:['caja','apertura','cerrar caja','cobrar','pago','efectivo','tarjeta','transferencia'],
      short:'Estado de caja y proceso de cobro.',
      body:()=>`
        <p>El estado real de caja se consulta al servidor. La interfaz conserva visualmente el último estado confirmado durante consultas periódicas para evitar parpadeos por un timeout.</p>
        <ul>
          <li>Si la caja está cerrada debe <b>aperturarla</b> antes de vender.</li>
          <li><b>Cobrar</b> utiliza el método de pago estándar del sistema.</li>
          <li>Los medios disponibles dependen de la configuración normal de Facturas.</li>
          <li>Un error temporal de red no debe cambiar visualmente una caja abierta a cerrada.</li>
        </ul>`
    },
    {
      id:'reservas', category:'Servicio', icon:'fa-calendar-check',
      title:'Reservaciones de mesas',
      keywords:['reserva','reservacion','reservación','reservar mesa','fecha','hora','personas'],
      short:'Registrar una mesa para un cliente en una fecha y hora.',
      visible:()=>usaMesasOperacion(),
      body:()=>`
        <p>La reserva relaciona una mesa con un cliente, fecha, hora, cantidad de personas y notas.</p>
        <ul>
          <li>Use el icono de reserva de la mesa.</li>
          <li>Seleccione el cliente mediante el selector con búsqueda.</li>
          <li>Complete fecha, hora, personas y notas cuando sea necesario.</li>
          <li>Una reserva no es lo mismo que una cuenta abierta; la venta se inicia cuando el cliente es atendido.</li>
        </ul>`
    },
    {
      id:'productos', category:'Catálogo', icon:'fa-box',
      title:'Productos',
      keywords:['producto','productos','buscar','escanear','codigo','imagen','lupa','editar producto'],
      short:'Buscar, escanear, visualizar y agregar productos.',
      body:()=>`
        <ul>
          <li>Puede buscar por nombre o descripción.</li>
          <li>El campo de código permite trabajar con lector/escáner.</li>
          <li>La lupa abre la imagen en tamaño mayor sin agregar el producto.</li>
          <li>El botón <b>Agregar</b> incorpora el artículo al pedido.</li>
          <li>La edición de productos es una acción administrativa y depende de permisos/autenticación.</li>
        </ul>`
    },
    {
      id:'categorias', category:'Catálogo', icon:'fa-tags',
      title:'Categorías y filtros',
      keywords:['categoria','categoría','categorias','filtro','bebidas','comida'],
      short:'Organizan los productos para encontrarlos rápidamente.',
      body:()=>`
        <p>Las categorías comerciales agrupan productos como Bebidas, Entradas o Comida. Al seleccionarlas se filtran las tarjetas visibles.</p>
        <p>No confunda <b>categoría</b> con <b>estación de preparación</b>: son conceptos independientes.</p>`
    },
    {
      id:'promociones', category:'Promociones', icon:'fa-percent',
      title:'Promociones',
      keywords:['promocion','promoción','descuento','vigencia','horario','dias','prioridad'],
      short:'Crear descuentos con vigencia, horario y reglas de aplicación.',
      body:()=>`
        <ul>
          <li>Puede definir descuento por <b>porcentaje</b> o <b>monto fijo</b>.</li>
          <li>La promoción puede aplicar a productos, categorías o al alcance configurado.</li>
          <li>Puede establecer fecha inicial/final, horario diario y días de la semana.</li>
          <li>La prioridad ayuda a resolver reglas cuando existen varias promociones aplicables.</li>
          <li>Las promociones se administran desde <b>Gestionar</b> cuando el usuario tiene permiso.</li>
        </ul>`
    },
    {
      id:'promo-productos', category:'Promociones', icon:'fa-boxes-stacked',
      title:'Asignar productos o categorías a una promoción',
      keywords:['asignar promocion','producto promocion','categoria promocion','regla promocion'],
      short:'Define exactamente qué artículos participan en una promoción.',
      body:()=>`
        <p>Después de crear una promoción puede relacionarla con los productos o categorías correspondientes. El sistema utiliza esas asignaciones al evaluar la promoción durante la venta.</p>
        <div class="rs-help-callout"><i class="fas fa-circle-info"></i><span>Si una promoción no tiene la asignación esperada, revise primero su tipo “Aplica a”, vigencia y reglas.</span></div>`
    },
    {
      id:'combos', category:'Promociones', icon:'fa-boxes-packing',
      title:'Combos',
      keywords:['combo','combos','paquete','regla combo','producto combo'],
      short:'Agrupa varios productos bajo una regla de venta.',
      body:()=>`
        <p>Los combos permiten definir un producto representativo y sus componentes/reglas. Se gestionan desde las opciones administrativas del módulo.</p>
        <p>Al modificar un combo revise sus productos relacionados y reglas para que el precio y contenido correspondan a la configuración deseada.</p>`
    },
    {
      id:'recurrentes', category:'Facturación', icon:'fa-calendar-days',
      title:'Facturas recurrentes',
      keywords:['recurrente','recurrentes','programar','diaria','semanal','mensual','proforma'],
      short:'Programa futuras facturas utilizando los productos de la venta.',
      body:()=>`
        <ul>
          <li>Puede consultar programaciones existentes sin tener productos cargados.</li>
          <li>Para <b>guardar una nueva recurrencia</b> sí debe tener al menos un producto en la venta actual.</li>
          <li>Permite documento normal o proforma, fecha/hora inicial y periodicidad disponible.</li>
          <li>La condición de pago de las recurrentes utiliza el flujo configurado para este módulo.</li>
          <li>Desde el panel puede revisar activas, generadas, errores, próximas ejecuciones y cancelar una programación.</li>
        </ul>`
    },
    {
      id:'configuracion', category:'Administración', icon:'fa-sliders',
      title:'Configuración del módulo',
      keywords:['configuracion','configuración','usar mesas','usar comandas','flujo','salida comanda','modo operacion'],
      short:'Adapta el POS a restaurante o venta directa.',
      body:()=>`
        <div class="rs-help-compare">
          <div><b>Usar mesas</b><span>Muestra mesas y permite trabajar Para llevar / En mesa.</span></div>
          <div><b>Usar comandas</b><span>Habilita estaciones de preparación y envío a Cocina/Barra.</span></div>
          <div><b>Ambas</b><span>Flujo completo de restaurante.</span></div>
          <div><b>Ninguna</b><span>Venta directa genérica; no necesita mesas ni preparación.</span></div>
        </div>
        <p>Cuando las comandas están activas también puede configurar nombres visibles, destino de la orden, momento del ticket y flujo de preparación.</p>
        <div class="rs-help-callout"><i class="fas fa-shield-halved"></i><span><b>Configuración del módulo siempre solicita credenciales administrativas</b>, incluso cuando la clave adicional para otras acciones de gestión está desactivada.</span></div>`
    },
    {
      id:'gestionar', category:'Administración', icon:'fa-screwdriver-wrench',
      title:'Administración desde el menú lateral',
      keywords:['gestionar','permiso','administrador','super administrador','seguridad','autenticacion'],
      short:'Acciones sensibles disponibles únicamente para usuarios autorizados.',
      body:()=>`
        <p>Abre <b>Clientes</b>, <b>Productos</b> o <b>Inventario</b> en el menú lateral para administrar cada área.</p>
        <p>En <b>Sistema</b> encontrarás las facturas emitidas, las notas de crédito y la configuración del módulo según tus permisos.</p>
        ${solicitarClaveGestionOperacion()
          ? '<p>Además, esta empresa tiene activa la <b>validación con clave administrativa</b> para acciones de gestión.</p>'
          : ''}`
    },
    {
      id:'seguridad-clave', category:'Administración', icon:'fa-shield-halved',
      title:'Validación con clave administrativa',
      keywords:['clave','password','seguridad','validacion','validación','administrador','editar','crear cliente','gestionar'],
      short:'Protección adicional para cambios administrativos del módulo.',
      visible:()=>solicitarClaveGestionOperacion(),
      body:()=>`
        <p>Esta empresa tiene activa la opción <b>Solicitar clave para gestión</b>.</p>
        <p>Por seguridad, acciones como crear o editar clientes, mesas, categorías, productos, promociones y combos solicitarán credenciales administrativas antes de continuar.</p>
        <div class="rs-help-callout"><i class="fas fa-shield-halved"></i><span>La clave es una protección adicional. Los permisos del usuario siempre se siguen respetando.</span></div>
        <p><b>Configuración del módulo siempre solicita credenciales administrativas</b>, aunque “Solicitar clave para gestión” esté desactivado.</p><p>Un usuario autorizado puede cambiar el comportamiento de las demás acciones desde <b>Sistema → Configuración del módulo</b>.</p>`
    },
    {
      id:'ayuda-movil', category:'Móvil', icon:'fa-mobile-screen-button',
      title:'Asistente móvil',
      keywords:['movil','móvil','celular','asistente','pasos','telefono'],
      short:'Flujo simplificado para teléfonos sin alterar PC o tablet.',
      body:()=>`
        <p>En teléfonos el módulo se organiza en pasos para evitar una pantalla horizontal:</p>
        <ol class="rs-help-steps">
          <li>Servicio / Mesa</li>
          <li>Productos</li>
          <li>Pedido</li>
          <li>Cliente / Caja</li>
        </ol>
        <p>PC y tablet conservan la distribución completa. El asistente móvil utiliza las mismas funciones de negocio; solo cambia la presentación.</p>`
    },
    {
      id:'atajos', category:'Atajos', icon:'fa-keyboard',
      title:'Atajos de teclado',
      keywords:['atajo','atajos','teclado','ctrl','cmd','alt','enter'],
      short:'Acciones rápidas disponibles desde teclado.',
      body:()=>`
        <div class="rs-help-shortcuts">
          <div><span>Buscar producto</span><kbd>Ctrl/Cmd</kbd><kbd>Alt</kbd><kbd>F</kbd></div>
          <div><span>Guardar cuenta</span><kbd>Ctrl/Cmd</kbd><kbd>Alt</kbd><kbd>S</kbd></div>
          <div><span>Cuentas abiertas</span><kbd>Ctrl/Cmd</kbd><kbd>Alt</kbd><kbd>A</kbd></div>
          <div><span>Cambiar cliente</span><kbd>Ctrl/Cmd</kbd><kbd>Alt</kbd><kbd>C</kbd></div>
          ${usaMesasOperacion()?'<div><span>Nueva mesa</span><kbd>Ctrl/Cmd</kbd><kbd>M</kbd></div>':''}
          <div><span>Confirmar escaneo/búsqueda</span><kbd>Enter</kbd></div>
        </div>`
    }
  ];

  let rsHelpCategory = 'Todos';
  let rsHelpInitialized = false;

  function rsHelpNormalize(value){
    return String(value || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g,'')
      .toLowerCase()
      .trim();
  }

  function rsHelpVisibleTopics(){
    return RS_HELP_TOPICS.filter(function(topic){
      return typeof topic.visible !== 'function' || topic.visible();
    });
  }

  function rsHelpModeText(){
    const mesas = usaMesasOperacion();
    const comandas = usaComandasOperacion();
    if (mesas && comandas) return '<i class="fas fa-utensils"></i><span><b>Modo restaurante</b><small>Mesas + preparación</small></span>';
    if (mesas) return '<i class="fas fa-chair"></i><span><b>Modo mesas</b><small>Sin pantalla de preparación</small></span>';
    if (comandas) return '<i class="fas fa-fire-burner"></i><span><b>Venta + preparación</b><small>Sin mesas</small></span>';
    return '<i class="fas fa-cash-register"></i><span><b>Venta directa</b><small>Sin mesas ni comandas</small></span>';
  }

  function rsHelpRenderCategories(){
    const host = document.getElementById('rs-help-categories');
    if (!host) return;
    const topics = rsHelpVisibleTopics();
    const categories = ['Todos'].concat([...new Set(topics.map(t=>t.category))]);
    if (!categories.includes(rsHelpCategory)) rsHelpCategory='Todos';
    host.innerHTML = categories.map(function(cat){
      const count = cat === 'Todos' ? topics.length : topics.filter(t=>t.category===cat).length;
      return `<button type="button" class="rs-help-category ${cat===rsHelpCategory?'active':''}" data-help-category="${escapeHtml(cat)}">
        <span>${escapeHtml(cat)}</span><small>${count}</small>
      </button>`;
    }).join('');
  }

  function rsHelpRender(){
    const search = document.getElementById('rs-help-search');
    const results = document.getElementById('rs-help-results');
    const empty = document.getElementById('rs-help-empty');
    const summary = document.getElementById('rs-help-summary');
    const mode = document.getElementById('rs-help-mode');
    if (!results || !empty || !summary) return;

    if (mode) mode.innerHTML = rsHelpModeText();

    const q = rsHelpNormalize(search ? search.value : '');
    const topics = rsHelpVisibleTopics().filter(function(topic){
      if (rsHelpCategory !== 'Todos' && topic.category !== rsHelpCategory) return false;
      if (!q) return true;
      const haystack = rsHelpNormalize([
        topic.title, topic.short, topic.category,
        ...(topic.keywords || [])
      ].join(' '));
      return q.split(/\s+/).every(word=>haystack.includes(word));
    });

    summary.innerHTML = q
      ? `<i class="fas fa-filter"></i> ${topics.length} resultado(s) para <b>“${escapeHtml(search.value.trim())}”</b>`
      : `<i class="fas fa-book-open"></i> ${topics.length} tema(s) disponibles`;

    empty.style.display = topics.length ? 'none' : 'flex';

    results.innerHTML = topics.map(function(topic,index){
      return `<article class="rs-help-topic" data-help-topic="${escapeHtml(topic.id)}">
        <button type="button" class="rs-help-topic-head" aria-expanded="false">
          <span class="rs-help-topic-icon"><i class="fas ${escapeHtml(topic.icon)}"></i></span>
          <span class="rs-help-topic-copy">
            <strong>${escapeHtml(topic.title)}</strong>
            <small>${escapeHtml(topic.short)}</small>
          </span>
          <span class="rs-help-topic-category">${escapeHtml(topic.category)}</span>
          <i class="fas fa-chevron-down rs-help-chevron"></i>
        </button>
        <div class="rs-help-topic-body" hidden>${topic.body()}</div>
      </article>`;
    }).join('');

    // Si hay una búsqueda exacta o un único resultado, abrirlo automáticamente.
    if (topics.length === 1 || (q && topics.length <= 3)) {
      results.querySelectorAll('.rs-help-topic').forEach(function(card){
        const head=card.querySelector('.rs-help-topic-head');
        const body=card.querySelector('.rs-help-topic-body');
        if(head&&body){ head.setAttribute('aria-expanded','true'); body.hidden=false; card.classList.add('open'); }
      });
    }
  }

  function rsHelpOpen(){
    const modal = document.getElementById('modal-help');
    if (!modal) return;

    rsHelpRenderCategories();
    rsHelpRender();
    abrirDialogoRestaurante(modal);
  }

  function rsHelpInit(){
    if (rsHelpInitialized) return;
    rsHelpInitialized=true;

    document.addEventListener('click', function(e){
      const helpBtn=e.target.closest && e.target.closest('#btn-help');
      if(helpBtn){
        e.preventDefault();
        rsHelpOpen();
        return;
      }

      const category=e.target.closest && e.target.closest('[data-help-category]');
      if(category){
        rsHelpCategory=category.getAttribute('data-help-category') || 'Todos';
        rsHelpRenderCategories();
        rsHelpRender();
        return;
      }

      const head=e.target.closest && e.target.closest('.rs-help-topic-head');
      if(head){
        const card=head.closest('.rs-help-topic');
        const body=card && card.querySelector('.rs-help-topic-body');
        if(!card||!body) return;
        const open=head.getAttribute('aria-expanded')==='true';
        head.setAttribute('aria-expanded', open?'false':'true');
        body.hidden=open;
        card.classList.toggle('open',!open);
        return;
      }

      const clear=e.target.closest && e.target.closest('#rs-help-clear');
      if(clear){
        const input=document.getElementById('rs-help-search');
        if(input){ input.value=''; input.focus(); }
        rsHelpRender();
      }
    });

    document.addEventListener('input',function(e){
      if(e.target && e.target.id==='rs-help-search') rsHelpRender();
    });
  }

  rsHelpInit();


})();

// Validaciones adicionales
function validarComponentesComboV2(items, maestroId){
  if (!items.length) return { ok:false, msg:'Agregue al menos un componente.' };
  const seen = new Set();
  for (const it of items){
    if (String(it.productos_id) === String(maestroId)){
      return { ok:false, msg:'El producto maestro no puede estar entre los componentes.' };
    }
    const key = String(it.productos_id);
    if (seen.has(key)){
      return { ok:false, msg:'Hay productos repetidos entre los componentes.' };
    }
    seen.add(key);
    if (!(it.cantidad_por_porcion>0)){
      return { ok:false, msg:'Todas las cantidades deben ser mayores a 0.' };
    }
    if (it.precio_extra<0){
      return { ok:false, msg:'El precio extra no puede ser negativo.' };
    }
    if (it.merma_pct<0 || it.merma_pct>100){
      return { ok:false, msg:'La merma debe estar entre 0 y 100%.' };
    }
  }
  return { ok:true };
}

// Guardar / Actualizar combo
function guardarCombo(){
  const comboId = (document.getElementById('combo-id')||{}).value || '';

  // Maestro (hidden en edición o select en creación)
  const productos_id =
    comboId
      ? (document.getElementById('combo-producto-hidden')?.value || '')
      : (document.getElementById('combo-producto')?.value || '');

  const activoSwitch = document.getElementById('combo-activo-switch');
  const activo = activoSwitch ? (activoSwitch.checked ? 1 : 0) : 1;

  if (!productos_id){
    showAlert('warning','Validación','Seleccione el producto maestro del combo');
    return;
  }

  const items = collectComboItems();
  const valid = validarComponentesComboV2(items, productos_id);
  if (!valid.ok){
    showAlert('warning','Validación', valid.msg);
    return;
  }

  // Precio del combo (heredado vs propio)
  const modo = document.querySelector('input[name="comboPrecioModo"]:checked')?.value || 'heredar';
  const precioInput = document.getElementById('combo-precio-valor');
  let precio_venta = null;
  if (modo === 'propio'){
    const v = parseFloat(precioInput?.value || '0');
    if (isNaN(v) || v < 0){
      showAlert('warning','Validación','Precio del combo inválido');
      return;
    }
    precio_venta = Number(v.toFixed(2));
  } else {
    precio_venta = null; // heredado
  }

  const accion = comboId ? 'editar' : 'guardar';
  const mensaje = comboId ? '¿Desea actualizar este combo?' : '¿Desea guardar este combo?';

  showConfirm(accion==='editar' ? 'Editar Combo' : 'Nuevo Combo', mensaje, async () => {
    const btn = document.getElementById('btn-guardar-combo');
    if (btn && btn.disabled) return;

    const payload = {
      productos_id: parseInt(productos_id,10),
      activo,
      precio_venta,
      items,
      reglas: collectReglasCategoria()
    };
    let action = 'saveCombo';
    if (comboId){
      action = 'updateCombo';
      payload.combo_id = parseInt(comboId,10);
    }

    try{
      setButtonBusy(btn, true, comboId ? 'Actualizando…' : 'Guardando…');
      const r = await fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php',{
        method:'POST',
        headers:{'Content-Type':'application/json'},
        body: JSON.stringify({ action, data: payload })
      });
      const d = await r.json();
      if (!d || !d.status){
        throw new Error(d && d.message ? d.message : 'No se pudo guardar el combo');
      }
      showAlert('success','Éxito', comboId ? 'Combo actualizado' : 'Combo creado');
      if (modalComboEditor) jQuery(modalComboEditor).modal('hide');
      if (modalCombos && modalCombos.classList.contains('show')) await cargarCombos();
    }catch(e){
      showAlert('error','Error', e.message || 'Error al guardar combo');
    }finally{
      setButtonBusy(btn, false);
    }
  });
}

function eliminarCombo(comboId){
  showConfirm('Eliminar Combo', '¿Está seguro que desea eliminar este combo?', () => {
    const fd = new FormData();
    fd.append('action','deleteCombo');
    fd.append('combo_id', String(comboId));
    fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php',{
      method:'POST',
      body: fd
    })
    .then(r=>r.json())
    .then(d=>{
      if (!d || !d.status){
        showAlert('error','Error', d && d.message ? d.message : 'No se pudo eliminar');
        return;
      }
      showAlert('success','Éxito','Combo eliminado');
      cargarCombos();
    })
    .catch(()=> showAlert('error','Error','Error al eliminar combo'));
  });
}

/* ========= Helpers ========= */
  // ===== Helper para el título "Nueva Comanda" (con ícono) =====
  function setFacturaTitle(text){
    const el = document.getElementById('factura-title') || facturaTitle;
    if (!el) return;
    const label = (text && String(text).trim()) ? text : 'Nueva Comanda';
    el.innerHTML = `<i class="fas fa-receipt"></i> ${label}`;
  }

// === Mostrar cliente en la cabecera (NOMBRE + RTN en línea) ===
function pintarClienteInfoHeader(){
  // Usa el estado global que ya manejas
  const clientes_id = (clienteSeleccionado && clienteSeleccionado.id) ? clienteSeleccionado.id : '1';
  const nombre = (clienteSeleccionado && clienteSeleccionado.nombre) ? clienteSeleccionado.nombre : 'Consumidor final';
  const rtn    = (clienteSeleccionado && (clienteSeleccionado.identificacion || clienteSeleccionado.rtn)) ? String(clienteSeleccionado.identificacion || clienteSeleccionado.rtn).trim() : '';

  // Pinta: nombre arriba, RTN (si hay) abajo en pequeño
  setClienteInfoUI({ clientes_id, nombre, rtn });
}

// Mapa rápido producto_id -> categoria_id
function getCategoriaIdDeProducto(pid){
  pid = parseInt(pid,10);
  const p = productos.find(x => parseInt(x.productos_id,10) === pid);
  return p ? parseInt(p.categoria_id,10) : null;
}

// Nombre de categoría por id
function getCategoriaNombre(cid){
  const c = categorias.find(x => parseInt(x.id,10) === parseInt(cid,10));
  return c ? c.nombre : `Cat #${cid}`;
}

// Evita maestro como hijo y duplicados de hijo (mismo producto dentro del combo)
function validarComponentesCombo(items, maestroId){
  const seen = new Set();
  for (const it of items){
    if (String(it.productos_id) === String(maestroId)){
      return { ok:false, msg:'El producto maestro no puede estar entre los componentes.' };
    }
    const key = String(it.productos_id);
    if (seen.has(key)){
      return { ok:false, msg:'Hay productos repetidos entre los componentes.' };
    }
    seen.add(key);
    if (!(it.cantidad_por_porcion>0)){
      return { ok:false, msg:'Todas las cantidades deben ser mayores a 0.' };
    }
    if (it.precio_extra<0){
      return { ok:false, msg:'El precio extra no puede ser negativo.' };
    }
  }
  return { ok:true };
}

// === CATEGORÍA: estación (Cocina/Barra) ===
function setCatEstacion(value='cocina'){
  const radio = document.querySelector(`#cat-estacion input[value="${value}"]`);
  if (radio) radio.checked = true;
}

// Asegura que 'categorias' esté cargado antes de usarlo
function ensureCategoriasReady(){
  if (Array.isArray(categorias) && categorias.length) return Promise.resolve();
  return cargarCategorias(); // ya devuelve Promise
}

function findProductoById(id){
  id = parseInt(id,10);
  return productos.find(p => parseInt(p.productos_id,10) === id);
}

function initSelect2All(scope = document){
  izzyInitSelect2($(scope).find('select'));
}

function initSelect2ForComboRow(row){
  initSelect2All(row);
}

  // ===== Abrir selectores =====
  window.abrirEdicionProducto = producto => window.productosEditar(producto, true);
  document.addEventListener('izzy:producto-guardado', () => {
    cargarCategorias();
    cargarProductos();
  });
  window.abrirEdicionCategoria = abrirEdicionCategoria;
  window.abrirEdicionCliente = abrirEdicionCliente;
  window.abrirEdicionMesa = abrirEdicionMesa;

  // ==========================================================
  // FACTURAS RECURRENTES - reutiliza el módulo público existente
  // ==========================================================
  var detallesFacturasRecurrentesRest = {};
  var solicitudListadoRecurrentesRest = null;
  var temporizadorListadoRecurrentesRest = null;
  var firmaListadoRecurrentesRest = '';
  var filtroEstadoRecurrenteRest = '1';

  function recurrenteModalDisponibleRest(){
    return !!document.getElementById('recurringBillModal');
  }

  function recurrenteTieneProductosRest(){
    return Array.isArray(comandaItems) && comandaItems.length > 0;
  }

  function recurrenteClienteIdRest(){
    return parseInt(clienteSeleccionado && clienteSeleccionado.id, 10) || 0;
  }

  function recurrenteColaboradorIdRest(){
    if (cajeroActualId > 0) return cajeroActualId;
    var desdeCaja = parseInt($('#formAperturaCaja #colaboradores_id_apertura').val(), 10) || 0;
    return desdeCaja;
  }

  function recurrenteNumeroRest(v){
    var n = parseFloat(v || 0);
    return Number.isFinite(n) ? n : 0;
  }

  function recurrenteDetalleRest(){
    return (Array.isArray(comandaItems) ? comandaItems : []).map(function(item){
      var p = item && item.producto ? item.producto : {};
      var precio = recurrenteNumeroRest(item.precio != null ? item.precio : p.precio);
      var cantidad = recurrenteNumeroRest(item.cantidad);
      var tasa1 = p.isv1 ? recurrenteNumeroRest(isvRates[1]) : 0;
      var tasa2 = p.isv2 ? recurrenteNumeroRest(isvRates[2]) : 0;
      return {
        productos_id: parseInt(p.id || item.productos_id || item.producto_id, 10) || 0,
        producto: String(p.nombre || item.nombre || 'Producto'),
        cantidad: cantidad,
        precio: precio,
        descuento: 0,
        isv_valor: tasa1,
        isv_valor1: tasa2,
        medida: String(p.medida || item.medida || 'Und'),
        almacen_id: parseInt(p.almacen_id || item.almacen_id, 10) || 0,
        precio_real: precio,
        referencia_producto: String(p.barCode || item.barCode || '')
      };
    }).filter(function(x){ return x.productos_id > 0 && x.cantidad > 0; });
  }

  function recurrenteLocalISOStringRest(dt){
    var pad = function(n){ return String(n).padStart(2,'0'); };
    return dt.getFullYear()+'-'+pad(dt.getMonth()+1)+'-'+pad(dt.getDate())+'T'+pad(dt.getHours())+':'+pad(dt.getMinutes());
  }

  function recurrenteSincronizarInicioRest(){
    var fecha = $('#rec_fecha_inicio').val();
    var hora = $('#rec_hora_inicio').val();
    $('#rec_start_at').val(fecha && hora ? fecha + 'T' + hora : '');
  }

  function recurrenteFechaLocalRest(){
    var fecha = $('#rec_fecha_inicio').val();
    var hora = $('#rec_hora_inicio').val();
    if (!fecha || !hora) return null;
    var f = fecha.split('-').map(Number), h = hora.split(':').map(Number);
    return new Date(f[0], f[1]-1, f[2], h[0], h[1] || 0, 0, 0);
  }

  function recurrenteFormatearFechaVistaRest(fecha){
    return new Intl.DateTimeFormat('es-HN', {weekday:'long',day:'numeric',month:'long',year:'numeric',hour:'numeric',minute:'2-digit'}).format(fecha);
  }

  function recurrenteSiguienteFechaRest(actual, frecuencia, diaOriginal){
    var siguiente = new Date(actual.getTime());
    if (frecuencia === 'daily') siguiente.setDate(siguiente.getDate()+1);
    if (frecuencia === 'weekly') siguiente.setDate(siguiente.getDate()+7);
    if (frecuencia === 'monthly') {
      var hora=siguiente.getHours(), minuto=siguiente.getMinutes();
      siguiente=new Date(siguiente.getFullYear(), siguiente.getMonth()+1, 1, hora, minuto, 0, 0);
      var ultimoDia=new Date(siguiente.getFullYear(), siguiente.getMonth()+1, 0).getDate();
      siguiente.setDate(Math.min(diaOriginal, ultimoDia));
    }
    return siguiente;
  }


  function recurrentePrimeraEjecucionRest(inicio, frecuencia){
    if(!inicio) return null;
    var omitir=$('#rec_omitir_primera').is(':checked') && frecuencia!=='once';
    return omitir ? recurrenteSiguienteFechaRest(inicio,frecuencia,inicio.getDate()) : new Date(inicio.getTime());
  }

  function recurrenteActualizarOpcionPrimeraRest(){
    var frecuencia=$('#rec_periodicidad').val() || 'monthly';
    var $toggle=$('#rec_omitir_primera'), $ayuda=$('#rec_omitir_primera_ayuda');
    if(frecuencia==='once'){
      if(!$toggle.prop('disabled')) $toggle.data('estado-anterior',$toggle.is(':checked'));
      $toggle.prop('checked',false).prop('disabled',true);
      $ayuda.text('Para “Una vez” se ejecutará exactamente en la fecha y hora seleccionadas.');
      return;
    }
    if($toggle.prop('disabled')){
      var previo=$toggle.data('estado-anterior');
      $toggle.prop('checked',previo===undefined?true:!!previo).removeData('estado-anterior');
    }
    $toggle.prop('disabled',false);
    $ayuda.text($toggle.is(':checked')
      ? 'Activado: la factura actual no se genera por la recurrencia; la primera ejecución automática será en el siguiente período. Puedes emitir la factura actual normalmente si lo deseas.'
      : 'Desactivado: la recurrencia incluye la primera fecha configurada. No emitas la misma factura manualmente para evitar duplicarla.');
  }

  function recurrenteActualizarResumenRest(){
    recurrenteSincronizarInicioRest();
    var inicio = recurrenteFechaLocalRest();
    var frecuencia = $('#rec_periodicidad').val() || 'monthly';
    var $lista = $('#rec_proximas_fechas').empty();
    recurrenteActualizarOpcionPrimeraRest();
    if (!inicio || isNaN(inicio.getTime())) {
      $('#rec_resumen_texto').text('Selecciona una fecha y una hora válidas.');
      return;
    }
    var primeraEjecucion=recurrentePrimeraEjecucionRest(inicio,frecuencia);
    var omitirPrimera=$('#rec_omitir_primera').is(':checked') && frecuencia!=='once';
    var dias=['domingo','lunes','martes','miércoles','jueves','viernes','sábado'];
    var horaTexto=new Intl.DateTimeFormat('es-HN',{hour:'numeric',minute:'2-digit'}).format(inicio);
    var texto='';
    if(frecuencia==='once') texto='Se generará una sola vez: '+recurrenteFormatearFechaVistaRest(inicio)+'.';
    if(frecuencia==='daily') texto='Se generará todos los días a las '+horaTexto+', comenzando el '+recurrenteFormatearFechaVistaRest(primeraEjecucion)+'.';
    if(frecuencia==='weekly') texto='Se generará cada '+dias[inicio.getDay()]+' a las '+horaTexto+', comenzando el '+recurrenteFormatearFechaVistaRest(primeraEjecucion)+'.';
    if(frecuencia==='monthly') texto='Se generará el día '+inicio.getDate()+' de cada mes a las '+horaTexto+', comenzando el '+recurrenteFormatearFechaVistaRest(primeraEjecucion)+'.';
    if(omitirPrimera) texto += ' La fecha actual se omite y la primera generación será en el siguiente período.';
    if ($('#rec_sin_fin').is(':checked') && frecuencia!=='once') texto += ' Continuará hasta que la canceles.';
    if (!$('#rec_sin_fin').is(':checked') && $('#rec_until').val() && frecuencia!=='once') texto += ' Finalizará el '+$('#rec_until').val()+'.';
    $('#rec_resumen_texto').text(texto);
    var cantidad=frecuencia==='once'?1:4, cursor=new Date(primeraEjecucion.getTime());
    var hasta=(!$('#rec_sin_fin').is(':checked') && $('#rec_until').val())?$('#rec_until').val():null;
    for(var i=0;i<cantidad;i++){
      var iso=cursor.getFullYear()+'-'+String(cursor.getMonth()+1).padStart(2,'0')+'-'+String(cursor.getDate()).padStart(2,'0');
      if(hasta && iso>hasta) break;
      $lista.append('<li>'+escapeHtml(recurrenteFormatearFechaVistaRest(cursor))+'</li>');
      cursor=recurrenteSiguienteFechaRest(cursor,frecuencia,inicio.getDate());
    }
    if(!$lista.children().length) $lista.append('<li>La fecha final no permite ninguna generación.</li>');
  }

  function abrirFacturaRecurrenteRest(){
    if (!cajaAbierta) {
      showNotify('warning','Caja cerrada','Debes aperturar la caja antes de programar una factura recurrente.');
      return;
    }
    if (!recurrenteModalDisponibleRest()) {
      showNotify('error','Modal no disponible','El modal público de Factura Recurrente no está cargado en esta plantilla.');
      return;
    }

    // Consultar recurrencias NO exige tener una venta preparada.
    // Cliente/productos/cajero se validan únicamente al guardar una NUEVA recurrencia.
    filtroEstadoRecurrenteRest='1';
    $('#confirmRecurring').prop('disabled',false).html('<i class="fas fa-calendar-check mr-1"></i> Guardar recurrencia');
    $('#rec_tipo_factura').val('2');
    $('#rec_tipo_documento').val('0');
    $('#btn-rec-tipo-normal').addClass('btn-primary').removeClass('btn-outline-primary');
    $('#btn-rec-tipo-proforma').addClass('btn-outline-primary').removeClass('btn-primary');
    var now=new Date(); now.setMinutes(now.getMinutes()+10);
    var inicio=recurrenteLocalISOStringRest(now).split('T');
    $('#rec_fecha_inicio').val(inicio[0]);
    $('#rec_hora_inicio').val(inicio[1]);
    recurrenteSincronizarInicioRest();
    $('#rec_periodicidad').val('monthly');
    $('.rec-frecuencia').removeClass('active').filter('[data-frecuencia="monthly"]').addClass('active');
    $('#rec_until').val('');
    $('#rec_sin_fin').prop('checked',true);
    $('#rec_omitir_primera').prop('disabled',false).prop('checked',true).removeData('estado-anterior');
    $('#rec_fin_contenedor').hide();
    $('#rec_enviar_correo').prop('checked',true);
    $('#rec_info').show(); $('#rec_spinner').hide();
    recurrenteActualizarResumenRest();
    $('#recurringBillModal').modal('show');
    listarFacturasRecurrentesRest();
  }

  $(document).off('click.recurrenteRest','#btn-factura-recurrente').on('click.recurrenteRest','#btn-factura-recurrente',function(e){
    e.preventDefault();
    abrirFacturaRecurrenteRest();
  });

  $(document).off('click.recurrenteRest','.rec-frecuencia').on('click.recurrenteRest','.rec-frecuencia',function(){
    var frecuencia=String($(this).data('frecuencia'));
    $('#rec_periodicidad').val(frecuencia);
    $('.rec-frecuencia').removeClass('active'); $(this).addClass('active');
    var una=frecuencia==='once';
    $('#rec_sin_fin').closest('.custom-control').toggle(!una);
    $('#rec_fin_contenedor').toggle(!una && !$('#rec_sin_fin').is(':checked'));
    recurrenteActualizarOpcionPrimeraRest();
    recurrenteActualizarResumenRest();
  });
  $(document).off('change.recurrenteRest input.recurrenteRest','#rec_fecha_inicio, #rec_hora_inicio, #rec_until')
    .on('change.recurrenteRest input.recurrenteRest','#rec_fecha_inicio, #rec_hora_inicio, #rec_until',recurrenteActualizarResumenRest);
  $(document).off('change.recurrenteRest','#rec_omitir_primera').on('change.recurrenteRest','#rec_omitir_primera',function(){ recurrenteActualizarOpcionPrimeraRest(); recurrenteActualizarResumenRest(); });
  $(document).off('change.recurrenteRest','#rec_sin_fin').on('change.recurrenteRest','#rec_sin_fin',function(){
    $('#rec_fin_contenedor').toggle(!this.checked && $('#rec_periodicidad').val()!=='once');
    if(this.checked) $('#rec_until').val('');
    recurrenteActualizarResumenRest();
  });
  $(document).off('click.recurrenteRest','#btn-rec-tipo-normal, #btn-rec-tipo-proforma').on('click.recurrenteRest','#btn-rec-tipo-normal, #btn-rec-tipo-proforma',function(){
    var tipo=String($(this).data('tipo'));
    $('#rec_tipo_documento').val(tipo);
    $('#btn-rec-tipo-normal').toggleClass('btn-primary',tipo==='0').toggleClass('btn-outline-primary',tipo!=='0');
    $('#btn-rec-tipo-proforma').toggleClass('btn-primary',tipo==='1').toggleClass('btn-outline-primary',tipo!=='1');
  });

  $(document).off('click.recurrenteRest','#confirmRecurring').on('click.recurrenteRest','#confirmRecurring',function(){
    var clienteId=recurrenteClienteIdRest(), colaboradorId=recurrenteColaboradorIdRest(), detalle=recurrenteDetalleRest();
    if(clienteId<=0){ showNotify('warning','Cliente requerido','Seleccione un cliente antes de guardar la recurrencia.'); return; }
    if(colaboradorId<=0){ showNotify('error','Cajero no identificado','No se pudo identificar el colaborador actual.'); return; }
    if(!detalle.length){ showNotify('warning','Factura sin productos','Agregue al menos un producto antes de guardar la recurrencia.'); return; }
    recurrenteSincronizarInicioRest();
    var startAt=$('#rec_start_at').val();
    if(!startAt){ showNotify('warning','Fecha requerida','Debe indicar la fecha y hora de inicio.'); return; }
    if($('#rec_periodicidad').val()!=='once' && !$('#rec_sin_fin').is(':checked') && !$('#rec_until').val()){
      showNotify('warning','Fecha final requerida','Seleccione hasta cuándo se repetirá o active “Repetir sin fecha final”.'); return;
    }
    var payload={
      clientes_id:clienteId,
      colaboradores_id:colaboradorId,
      notas:observacionesTextarea ? String(observacionesTextarea.value || '') : '',
      fecha_dolar:new Date().toISOString().slice(0,10),
      tipo_documento:$('#rec_tipo_documento').val() || '0',
      tipo_factura:2,
      start_at:startAt,
      saltar_primera:($('#rec_omitir_primera').is(':checked') && $('#rec_periodicidad').val()!=='once')?1:0,
      periodicidad:$('#rec_periodicidad').val() || 'monthly',
      until:($('#rec_periodicidad').val()==='once'||$('#rec_sin_fin').is(':checked'))?null:($('#rec_until').val()||null),
      enviar_correo:$('#rec_enviar_correo').is(':checked')?1:2,
      exoneracion_orden:null,
      exoneracion_constancia:null,
      exoneracion_sag:null,
      exoneracion_orden_interno:null,
      detalle:detalle
    };
    var $btn=$('#confirmRecurring');
    $('#rec_info').hide(); $('#rec_spinner').show(); $btn.prop('disabled',true);
    $.ajax({type:'POST',url:BASE+'core/facturas/agregarFacturaRecurrente.php',data:{data:JSON.stringify(payload)},dataType:'json',timeout:15000})
      .done(function(res){
        if(res && (res.ok===true || res.success===true)){
          $('#rec_info').show(); $('#rec_spinner').hide();
          $btn.prop('disabled',true).html('<i class="fas fa-check-circle mr-1"></i> Recurrencia guardada');
          showNotify('success','Recurrencia creada',payload.saltar_primera===1?'La recurrencia quedó guardada para iniciar en el siguiente período. Puedes emitir la factura actual normalmente.':'La recurrencia incluye la primera fecha configurada. No emitas esta misma factura manualmente para evitar duplicarla.');
          listarFacturasRecurrentesRest();
        }else{
          $('#rec_info').show(); $('#rec_spinner').hide(); $btn.prop('disabled',false);
          showNotify('error','No se pudo guardar',(res && (res.msg||res.message)) || 'No se pudo guardar la recurrencia.');
        }
      }).fail(function(xhr,status){
        $('#rec_info').show(); $('#rec_spinner').hide(); $btn.prop('disabled',false);
        showNotify('error','Error de comunicación',status==='timeout'?'La solicitud tardó demasiado.':'No fue posible guardar la recurrencia.');
      });
  });

  function escaparRecurrenteRest(v){ return $('<div>').text(v==null?'':String(v)).html(); }
  function etiquetaPeriodicidadRest(v){ return ({once:'Una vez',daily:'Diaria',weekly:'Semanal',monthly:'Mensual'})[v] || v; }
  function monedaRecurrenteRest(v){ var n=parseFloat(v||0); return 'L. '+n.toLocaleString('es-HN',{minimumFractionDigits:2,maximumFractionDigits:2}); }
  function fechaRecurrenteRest(v){
    if(!v) return 'Sin próxima fecha';
    var m=String(v).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/);
    if(!m) return String(v);
    var f=new Date(+m[1],+m[2]-1,+m[3],+(m[4]||0),+(m[5]||0));
    return f.toLocaleString('es-HN',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'});
  }
  function actualizarCantidadesRecurrentesRest(datos){
    var c={'1':0,'2':0,'3':0};
    (datos||[]).forEach(function(i){var e=String(parseInt(i.estado,10)); if(c[e]!=null)c[e]++;});
    $('#rec_cantidad_pendientes').text(c['1']); $('#rec_cantidad_canceladas').text(c['2']); $('#rec_cantidad_finalizadas').text(c['3']); $('#rec_cantidad_todas').text((datos||[]).length);
  }
  function pintarResumenRecurrentesRest(resumen){
    resumen = resumen || {};
    $('#rec_kpi_activas').text((parseInt(resumen.activas || 0, 10) || 0).toLocaleString('es-HN'));
    $('#rec_kpi_generadas').text((parseInt(resumen.generadas || 0, 10) || 0).toLocaleString('es-HN'));
    $('#rec_kpi_correos').text((parseInt(resumen.correos_enviados || 0, 10) || 0).toLocaleString('es-HN'));
    $('#rec_kpi_errores').text((parseInt(resumen.errores || 0, 10) || 0).toLocaleString('es-HN'));
    $('#rec_kpi_total').text(monedaRecurrenteRest(resumen.total_facturado || 0));
    $('#rec_kpi_proxima').text(resumen.proxima_generacion ? fechaRecurrenteRest(resumen.proxima_generacion) : 'Sin programación');
    $('#rec_kpi_actualizado').text('Resumen actualizado automáticamente');
  }
  function aplicarFiltroRecurrenteRest(){
    var visibles=0;
    $('#listaFacturasRecurrentes .rec-card').each(function(){var ok=filtroEstadoRecurrenteRest==='todas'||String($(this).data('estado'))===filtroEstadoRecurrenteRest; $(this).toggle(ok); if(ok)visibles++;});
    $('#rec_filtro_sin_resultados').remove();
    if(!visibles && $('#listaFacturasRecurrentes .rec-card').length){ $('#listaFacturasRecurrentes').append('<div id="rec_filtro_sin_resultados" class="text-center text-muted py-4">No hay programaciones con este filtro.</div>'); }
    $('.rec-filtro-estado').removeClass('active').filter('[data-estado="'+filtroEstadoRecurrenteRest+'"]').addClass('active');
  }
  function listarFacturasRecurrentesRest(opciones){
    opciones=opciones||{}; var silencioso=opciones.silencioso===true, $l=$('#listaFacturasRecurrentes');
    if(!$l.length) return; if(solicitudListadoRecurrentesRest) return solicitudListadoRecurrentesRest;
    if(!silencioso)$l.html('<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin mr-1"></i>Cargando programaciones...</div>');
    solicitudListadoRecurrentesRest=$.ajax({type:'GET',url:BASE+'core/facturas/listarFacturasRecurrentes.php',dataType:'json',cache:false,timeout:15000})
      .done(function(res){
        if(!res||res.ok!==true){if(!silencioso)$l.html('<div class="alert alert-danger mb-0">'+escaparRecurrenteRest((res&&res.msg)||'No se pudo cargar el listado.')+'</div>');return;}

        // El mismo endpoint de Facturas devuelve también el resumen/KPIs.
        // Se pinta SIEMPRE, incluso cuando la lista no cambió o está vacía.
        pintarResumenRecurrentesRest(res.resumen);

        if(!Array.isArray(res.data)||!res.data.length){firmaListadoRecurrentesRest='[]';actualizarCantidadesRecurrentesRest([]);$l.html('<div class="text-center text-muted py-4"><i class="far fa-calendar-times fa-2x d-block mb-2"></i>No hay programaciones registradas.</div>');return;}
        var firma=JSON.stringify(res.data); if(silencioso&&firma===firmaListadoRecurrentesRest)return; firmaListadoRecurrentesRest=firma;
        detallesFacturasRecurrentesRest={}; actualizarCantidadesRecurrentesRest(res.data); var html='';
        res.data.forEach(function(item){
          var estado=parseInt(item.estado,10), txt=estado===1?'Activa':(estado===2?'Cancelada':'Finalizada'), cls=estado===1?'success':(estado===2?'danger':'secondary'), id=parseInt(item.rec_id,10);
          detallesFacturasRecurrentesRest[id]=Array.isArray(item.detalle)?item.detalle:[];
          html+='<div class="rec-card" data-estado="'+estado+'"><div class="rec-card-main"><div class="d-flex justify-content-between align-items-start"><div class="rec-card-title"><i class="fas fa-user mr-1 text-primary"></i>'+escaparRecurrenteRest(item.cliente)+'</div><span class="badge badge-'+cls+'">'+txt+'</span></div><div class="rec-card-meta"><span class="rec-chip"><i class="far fa-file-alt mr-1"></i>'+escaparRecurrenteRest(item.documento)+'</span><span class="rec-chip"><i class="far fa-calendar-alt mr-1"></i>'+escaparRecurrenteRest(etiquetaPeriodicidadRest(item.periodicidad))+'</span><span class="rec-chip"><i class="fas fa-credit-card mr-1"></i>Crédito</span></div><div class="rec-card-datos"><div class="rec-dato"><small>Próxima generación</small><strong>'+escaparRecurrenteRest(fechaRecurrenteRest(item.next_run_at))+'</strong></div><div class="rec-dato"><small>Productos</small><strong>'+parseInt(item.cantidad_productos||0,10)+' producto(s)</strong></div><div class="rec-dato"><small>Total estimado</small><strong>'+escaparRecurrenteRest(monedaRecurrenteRest(item.total_estimado))+'</strong></div></div><div class="rec-card-actions"><button type="button" class="btn btn-outline-primary btn-sm ver-detalle-recurrente" data-id="'+id+'"><i class="fas fa-eye mr-1"></i>Ver detalle</button>'+(estado===1?'<button type="button" class="btn btn-outline-danger btn-sm cancelar-recurrente" data-id="'+id+'"><i class="fas fa-ban mr-1"></i>Cancelar</button>':'')+'</div></div><div class="rec-detalle" id="rec-detalle-'+id+'"></div></div>';
        });
        $l.html(html); aplicarFiltroRecurrenteRest();
      }).fail(function(xhr,status){if(!silencioso)$l.html('<div class="alert alert-danger mb-0">'+(status==='timeout'?'La consulta tardó demasiado.':'No se pudieron cargar las programaciones.')+'</div>');})
      .always(function(){solicitudListadoRecurrentesRest=null;});
    return solicitudListadoRecurrentesRest;
  }
  $(document).off('click.recurrenteRest','.rec-filtro-estado').on('click.recurrenteRest','.rec-filtro-estado',function(){filtroEstadoRecurrenteRest=String($(this).data('estado')||'1');aplicarFiltroRecurrenteRest();});
  $(document).off('click.recurrenteRest','#recargarRecurrentes').on('click.recurrenteRest','#recargarRecurrentes',function(){listarFacturasRecurrentesRest();});
  $(document).off('click.recurrenteRest','.ver-detalle-recurrente').on('click.recurrenteRest','.ver-detalle-recurrente',function(){
    var id=parseInt($(this).data('id'),10), $d=$('#rec-detalle-'+id); if(!id||!$d.length)return;
    if($d.is(':visible')){$d.slideUp(150);$(this).html('<i class="fas fa-eye mr-1"></i>Ver detalle');return;}
    $d.slideDown(150);$(this).html('<i class="fas fa-eye-slash mr-1"></i>Ocultar detalle'); if($d.data('cargado'))return;
    var ps=detallesFacturasRecurrentesRest[id]||[], total=0, html='';
    if(!ps.length)html='<div class="text-muted">Esta programación no tiene productos guardados.</div>'; else {html='<div class="rec-producto font-weight-bold text-muted"><span>Producto</span><span>Cantidad</span><span>Precio</span><span>Total</span></div>';ps.forEach(function(p){total+=parseFloat(p.total_linea||0);html+='<div class="rec-producto"><strong>'+escaparRecurrenteRest(p.producto)+'</strong><span>'+escaparRecurrenteRest(p.cantidad)+' '+escaparRecurrenteRest(p.medida||'')+'</span><span>'+escaparRecurrenteRest(monedaRecurrenteRest(p.precio))+'</span><span>'+escaparRecurrenteRest(monedaRecurrenteRest(p.total_linea))+'</span></div>';});html+='<div class="rec-detalle-total">Total programado: '+escaparRecurrenteRest(monedaRecurrenteRest(total))+'</div>';}
    $d.data('cargado',true).html(html);
  });
  $(document).off('click.recurrenteRest','.cancelar-recurrente').on('click.recurrenteRest','.cancelar-recurrente',function(){
    var id=parseInt($(this).data('id'),10); if(!id)return;
    swal({title:'Cancelar factura recurrente',text:'¿Está seguro de cancelar esta programación?',icon:'warning',buttons:{cancel:{text:'No, mantener activa',visible:true},confirm:{text:'Sí, cancelar',closeModal:false}},dangerMode:true,closeOnEsc:false,closeOnClickOutside:false}).then(function(ok){
      if(ok!==true)return;
      $.ajax({type:'POST',url:BASE+'core/facturas/cancelarFacturaRecurrente.php',dataType:'json',data:{rec_id:id},timeout:15000}).done(function(res){swal.close();if(res&&res.ok===true){showNotify('success','Recurrencia cancelada',res.msg||'La programación fue cancelada.');listarFacturasRecurrentesRest();}else showNotify('error','No se pudo cancelar',(res&&res.msg)||'No se pudo cancelar la recurrencia.');}).fail(function(){swal.close();showNotify('error','Error de comunicación','No fue posible cancelar la recurrencia.');});
    });
  });
  $('#recurringBillModal').off('shown.bs.modal.recurrenteRest hidden.bs.modal.recurrenteRest').on('shown.bs.modal.recurrenteRest',function(){
    if(temporizadorListadoRecurrentesRest)clearInterval(temporizadorListadoRecurrentesRest);
    temporizadorListadoRecurrentesRest=setInterval(function(){if($('#recurringBillModal').hasClass('show'))listarFacturasRecurrentesRest({silencioso:true});},20000);
  }).on('hidden.bs.modal.recurrenteRest',function(){if(temporizadorListadoRecurrentesRest){clearInterval(temporizadorListadoRecurrentesRest);temporizadorListadoRecurrentesRest=null;}});


  // ======= SweetAlert Helpers =======
  function showAlert(icon, title, text) {
    if (typeof showNotify === 'function') {
      showNotify(icon, title, text);
    } else {
      console[(icon === 'error') ? 'error' : 'log'](title || '', text || '');
    }
  }

  function showConfirm(title, text, callback, options) {
    options = options || {};
    const danger = options.danger === true || /eliminar|anular|cancelar cuenta|borrar/i.test(String(title||''));
    if (typeof swal !== 'undefined') {
      swal({
        title: title,
        text: text,
        icon: danger ? "warning" : "info",
        buttons: true,
        dangerMode: danger,
        closeOnEsc: true,
        closeOnClickOutside: false
      }).then((willConfirm) => {
        if (willConfirm) callback();
      });
      return;
    }
    showAlert('error', 'SweetAlert no disponible', 'No se puede confirmar la operación de forma segura.');
  }

  function confirmarRegistroPagoRestaurante(contexto){
    return new Promise((resolve)=>{
      if(typeof swal === 'undefined'){
        showAlert('error','SweetAlert no disponible','No se puede registrar el pago sin confirmación.');
        resolve(false);
        return;
      }

      const total = obtenerTotalComanda();
      const numeroMesa = mesaSeleccionada && (mesaSeleccionada.numero || mesaSeleccionada.Numero);
      const destino = contexto && contexto.servicio === 'mesa'
        ? (numeroMesa ? 'Mesa ' + numeroMesa : 'la mesa seleccionada')
        : 'esta venta';

      confirmandoCobroMesa = true;

      swal({
        title:'Confirmar pago',
        text:`¿Desea registrar el pago de ${destino} por L ${formatNumber(total)}?`,
        icon:'warning',
        buttons:{
          cancel:{
            text:'Cancelar',
            value:false,
            visible:true,
            closeModal:true
          },
          confirm:{
            text:'Sí, registrar pago',
            value:true,
            visible:true,
            closeModal:true
          }
        },
        dangerMode:false,
        closeOnEsc:true,
        closeOnClickOutside:false
      }).then((ok)=>{
        confirmandoCobroMesa=false;
        resolve(ok === true);
      }).catch(()=>{
        confirmandoCobroMesa=false;
        resolve(false);
      });
    });
  }


  // ===== Integración con componentes oficiales de Facturación =====
  function normalizarOpcionesSelect(data, valueKeys, labelKeys){
    if (typeof data === 'string') {
      const raw=data.trim();
      if (!raw) return '';
      if (raw[0] !== '{' && raw[0] !== '[') return data;
      try { data=JSON.parse(raw); } catch (_) { return data; }
    }
    let rows=[];
    if (Array.isArray(data)) rows=data;
    else if (data && Array.isArray(data.data)) rows=data.data;
    if (!rows.length) return '';
    return rows.map(function(x){
      let value=''; let label='';
      for (const k of valueKeys){ if(x && x[k] != null){ value=x[k]; break; } }
      for (const k of labelKeys){ if(x && x[k] != null){ label=x[k]; break; } }
      const sub=(x && (x.cuenta || x.identidad || x.descripcion)) ? String(x.cuenta || x.identidad || x.descripcion) : '';
      return `<option value="${escapeHtml(value)}"${sub?` data-subtext="${escapeHtml(sub)}"`:''}>${escapeHtml(label || value)}</option>`;
    }).join('');
  }

  window.getBanco = window.getBanco || function(){
    return $.ajax({type:'POST',url:BASE+'core/getBanco.php',timeout:15000})
      .done(function(data){
        const opts=normalizarOpcionesSelect(data,['bancos_id','banco_id','id'],['nombre','banco']);
        const sels=$('#formTransferenciaBill #bk_nm,#formChequeBill #bk_nm_chk');
        if(opts) sels.html(opts);
        try{sels.selectpicker('refresh');}catch(_){}
      })
      .fail(function(){showAlert('error','Error','No se pudieron cargar los bancos.');});
  };

  window.getCollaboradoresModalPagoFacturas = window.getCollaboradoresModalPagoFacturas || function(){
    const sels=$('#formEfectivoBill #usuario_efectivo,#formTarjetaBill #usuario_tarjeta,#formTransferenciaBill #usuario_transferencia,#formChequeBill #usuario_cheque,#formPuntosBill #usuario_puntos');
    const aplicar=function(data){
      const opts=normalizarOpcionesSelect(data,['colaboradores_id','colaborador_id','id'],['nombre','colaborador']);
      if(opts) sels.html(opts);
      try{sels.selectpicker('refresh');}catch(_){}
    };
    // En instalaciones históricas de IZZY existe con ambas grafías; se intenta sin duplicar la carga.
    return $.ajax({type:'POST',url:BASE+'core/getColaboradores.php',timeout:15000})
      .done(aplicar)
      .fail(function(){
        return $.ajax({type:'POST',url:BASE+'core/getCollaboradores.php',timeout:15000})
          .done(aplicar)
          .fail(function(){showAlert('error','Error','No se pudieron cargar los colaboradores del pago.');});
      });
  };

  // ===========================================================
  // INVENTARIO RESTAURANTE — conecta el modal existente con el backend
  // ===========================================================
  window.IzzyRestauranteAdmin?.iniciarInventario({restPost, escapeHtml, showAlert, showConfirm, setButtonBusy});
  window.IzzyRestauranteAdmin?.iniciarEditorRecetas({restPost, rsFacturaMoney, cargarProductos});

  /* ================================================================
     CIERRE FUNCIONAL RESTAURANTE - CONFIG / CUENTAS / TICKET / AUTH
     ================================================================ */
  window.REST_CONFIG = window.REST_CONFIG || {usar_mesas:1, usar_comandas:1, etiqueta_cocina:'Cocina', etiqueta_barra:'Barra', destino_comanda:'pantalla', momento_ticket:'enviar', flujo_cocina:'pasos', solicitar_clave_gestion:0, permitir_facturas_credito:0};
  let REST_TIPO_USUARIO = 0;
  let REST_PERMISOS = {};
  let REST_AUTH_BYPASS = false;

  function restJsonSeguro(v, fallback){
    if (v && typeof v === 'object') return v;
    try { return JSON.parse(String(v||'')); } catch(_) { return fallback; }
  }

  function csrfSalon(){return document.getElementById('izzy-salon-csrf').value;}
  function restPost(action, data={}){
    if (['deleteMesa','closeFactura','liberarMesa'].includes(action)) data={...data,csrf:csrfSalon()};
    return fetchWithTimeout(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
      method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
      body:new URLSearchParams(Object.assign({action},data)).toString()
    }, undefined, true).then(async r=>{
      let d=null; try{ d=await r.json(); }catch(_){ throw new Error('Respuesta inválida del servidor'); }
      if(r.status===401 && d.redirect){ window.location.href=d.redirect; throw new Error(d.message||'Sesión expirada'); }
      return d;
    });
  }

  // ===========================================================
  // FACTURAS EMITIDAS / NOTA DE CRÉDITO COMPARTIDA
  // ===========================================================
  const ventasDia = document.getElementById('rs-ventas-dia');
  if (ventasDia) {
    let consulta;
    const estado = ventasDia.querySelector('[data-ventas-estado]');
    const datos = ventasDia.querySelector('[data-ventas-datos]');
    const actualizar = ventasDia.querySelector('[data-ventas-actualizar]');
    const pintarVentas = (facturas, pagina) => {
      const visibles = izzyPaginaListado(ventasDia,facturas,pagina,8,destino => pintarVentas(facturas,destino),'comprobantes recientes');
      ventasDia.querySelector('tbody').replaceChildren(...visibles.map(factura => {
        const fila = document.createElement('tr');
        for (const valor of [factura.numero,Number(factura.estado) === 3 ? 'Crédito' : 'Pagada',rsFacturaMoney(factura.importe)]) {
          fila.insertCell().textContent = valor;
        }
        fila.lastElementChild.className = 'text-right';
        return fila;
      }));
    };
    async function consultarVentas() {
      consulta?.abort();
      const lectura = new AbortController();
      consulta = lectura;
      actualizar.disabled = true;
      datos.hidden = true;
      pintarVentas([],1);
      izzyEstadoListado(estado,'cargando','Consultando ventas…','Estamos cargando los comprobantes del día.');
      const mensajeError = 'No se pudieron consultar las ventas. Usa Actualizar para volver a intentarlo.';
      try {
        const respuesta = await fetch(BASE + 'core/facturasRestaurante/facturasRestauranteAjax.php', {
          method:'POST',body:new URLSearchParams({action:'ventasDelDiaPos'}),
          signal:AbortSignal.any([lectura.signal,AbortSignal.timeout(15000)])
        });
        const ventas = await respuesta.json().catch(() => null);
        if (lectura.signal.aborted) return;
        if (!respuesta.ok || !ventas?.status) {
          izzyEstadoListado(estado,'error','Ventas no disponibles',ventas?.message || mensajeError);
          return;
        }
        estado.hidden = true;
        if (!ventas.cantidad) izzyEstadoListado(estado,'vacio','No hay ventas registradas','Las ventas realizadas desde Punto de venta aparecerán aquí.','fa-receipt');
        ventasDia.querySelector('[data-ventas-fecha]').textContent = ventas.fecha;
        ventasDia.querySelector('[data-ventas-total]').textContent = rsFacturaMoney(ventas.total);
        ventasDia.querySelector('[data-ventas-cantidad]').textContent = ventas.cantidad;
        pintarVentas(ventas.facturas,1);
        datos.hidden = !ventas.cantidad;
      } catch {
        if (!lectura.signal.aborted) izzyEstadoListado(estado,'error','Ventas no disponibles',mensajeError);
      } finally {
        if (consulta === lectura) actualizar.disabled = false;
      }
    }
    $(ventasDia).on('show.bs.modal', consultarVentas).on('hide.bs.modal', () => consulta?.abort());
    actualizar.addEventListener('click', consultarVentas);
  }
  function rsFacturaMoney(v){ const n=Number(v||0); return 'L '+(Number.isFinite(n)?n:0).toLocaleString('es-HN',{minimumFractionDigits:2,maximumFractionDigits:2}); }

  function renderFacturasEmitidasRestaurante(rows,pagina=1){
    const box=document.getElementById('listado-facturas-emitidas-restaurante'); if(!box) return;
    rows=Array.isArray(rows)?rows:[];
    const modal = box.closest('.modal');
    const estado = modal.querySelector('[data-facturas-estado]');
    estado.hidden = Boolean(rows.length);
    if (!rows.length) izzyEstadoListado(estado,'vacio','No hay facturas emitidas','Cambia la búsqueda para ver otros comprobantes.','fa-receipt');
    const visibles = izzyPaginaListado(modal,rows,pagina,8,destino=>renderFacturasEmitidasRestaurante(rows,destino),'facturas');
    box.innerHTML=visibles.map(r=>`<article class="rs-issued-row"><div><strong>${escapeHtml(r.numero||('#'+r.facturas_id))}</strong><small>${escapeHtml(r.fecha||'')}</small></div><div><strong>${escapeHtml(r.cliente||'Consumidor Final')}</strong><small>${r.rtn?'RTN: '+escapeHtml(r.rtn):'Sin RTN'}</small></div><div><span class="rs-issued-state ${Number(r.estado)===3?'is-credit':'is-paid'}">${escapeHtml(r.estado_texto||'')}</span></div><div class="rs-issued-total">${rsFacturaMoney(r.importe)}</div><div class="rs-issued-actions"><button type="button" class="btn btn-info btn-sm btn-rest-nota-credito" data-factura-id="${Number(r.facturas_id||0)}"><i class="fas fa-file-invoice-dollar"></i> Nota de Crédito</button></div></article>`).join('');
  }

  async function cargarFacturasEmitidasRestaurante(){
    const box=document.getElementById('listado-facturas-emitidas-restaurante');
    if (!box) return;
    box.replaceChildren();
    const modal = box.closest('.modal');
    const estado = modal.querySelector('[data-facturas-estado]');
    izzyEstadoListado(estado,'cargando','Consultando facturas…','Estamos cargando los comprobantes.');
    izzyPaginaListado(modal,[],1,8,()=>{},'facturas');
    try{
      const buscar=String($('#buscar-facturas-emitidas-restaurante').val()||'').trim();
      const d=await restPost('loadFacturasEmitidasRestaurante',{buscar,limite:100});
      if(!d||d.status!==true) throw new Error((d&&d.message)||'No se pudieron consultar las facturas.');
      renderFacturasEmitidasRestaurante(d.facturas||[]);
    }catch(error){ izzyEstadoListado(estado,'error','Facturas no disponibles',error.message||'Usa Actualizar para reintentar.'); }
  }

  $(document).off('click.restIssued','#btn-facturas-emitidas-restaurante').on('click.restIssued','#btn-facturas-emitidas-restaurante',function(e){
    e.preventDefault(); e.stopPropagation();
    $('#buscar-facturas-emitidas-restaurante').val('');
    cargarFacturasEmitidasRestaurante();
    abrirDialogoRestaurante('#modal-facturas-emitidas-restaurante');
  });
  $(document).off('click.restIssued','#actualizar-facturas-emitidas-restaurante').on('click.restIssued','#actualizar-facturas-emitidas-restaurante',cargarFacturasEmitidasRestaurante);
  $(document).off('click.restIssued','#limpiar-facturas-emitidas-restaurante').on('click.restIssued','#limpiar-facturas-emitidas-restaurante',function(){ $('#buscar-facturas-emitidas-restaurante').val(''); cargarFacturasEmitidasRestaurante(); });
  let REST_ISSUED_SEARCH_TIMER=null;
  $(document).off('input.restIssued','#buscar-facturas-emitidas-restaurante').on('input.restIssued','#buscar-facturas-emitidas-restaurante',function(){ clearTimeout(REST_ISSUED_SEARCH_TIMER); REST_ISSUED_SEARCH_TIMER=setTimeout(cargarFacturasEmitidasRestaurante,250); });
  $(document).off('click.restIssued','.btn-rest-nota-credito').on('click.restIssued','.btn-rest-nota-credito',function(){
    const id=Number($(this).data('factura-id')||0); if(!id) return;
    if(!window.IZZYNotaCredito||typeof window.IZZYNotaCredito.abrir!=='function'){ showAlert('error','Nota de Crédito','No se pudo inicializar el módulo compartido de Nota de Crédito.'); return; }
    jQuery('#modal-facturas-emitidas-restaurante').modal('hide');
    window.IZZYNotaCredito.abrir(id);
  });

  async function cargarPermisosRestaurante(){
    try{
      const snapshot = document.getElementById('izzy-permisos-vista');
      if (snapshot) {
        const permisos = JSON.parse(snapshot.textContent);
        REST_TIPO_USUARIO = Number(permisos.type);
        REST_PERMISOS = Object.fromEntries((permisos.actions || []).map(p=>[p.tipo_permiso.toLowerCase(),Number(p.estado)===1]));
        aplicarPermisosRestauranteUI();
        return;
      }
      const tipoRaw = await $.ajax({type:'POST',url:BASE+'core/getPrivilegioUsuarioTipo.php',timeout:15000});
      const tipoData = restJsonSeguro(tipoRaw, []);
      REST_TIPO_USUARIO = Number(Array.isArray(tipoData) ? tipoData[0] : (tipoData.tipo_user_id || tipoData.id || 0));
      let rows=[];
      if(REST_TIPO_USUARIO>0){
        const pRaw=await $.ajax({type:'POST',url:BASE+'core/getTipoUsuarioAccesos.php',data:{permisos_tipo_user_id:REST_TIPO_USUARIO},timeout:15000});
        rows=restJsonSeguro(pRaw,[]) || [];
      }
      REST_PERMISOS={};
      (Array.isArray(rows)?rows:[]).forEach(r=>{ if(r && r.tipo_permiso) REST_PERMISOS[String(r.tipo_permiso).toLowerCase()]=Number(r.estado)===1; });
    }catch(_){ REST_TIPO_USUARIO=0; REST_PERMISOS={}; }
    aplicarPermisosRestauranteUI();
  }

  function tienePermisoRestaurante(nombre){
    if(REST_TIPO_USUARIO===1 || REST_TIPO_USUARIO===2) return true;
    return REST_PERMISOS[String(nombre||'').toLowerCase()]===true || REST_PERMISOS.restaurante_gestionar===true;
  }

  function aplicarPermisosRestauranteUI(){
    document.querySelectorAll('.btn-edit-mesa').forEach(x=>x.style.display=tienePermisoRestaurante('restaurante_mesas')?'':'none');
    document.querySelectorAll('.edit-cat-btn').forEach(x=>x.style.display=tienePermisoRestaurante('restaurante_categorias')?'':'none');
    document.querySelectorAll('.btn-edit-producto-admin').forEach(x=>x.style.display=tienePermisoRestaurante('restaurante_productos')?'':'none');
    const nm=document.getElementById('btn-nueva-mesa'); if(nm) nm.style.display=tienePermisoRestaurante('restaurante_mesas')?'':'none';
    const nc=document.getElementById('btn-nuevo-cliente'); if(nc) nc.style.display=tienePermisoRestaurante('restaurante_clientes')?'':'none';
    const ec=document.getElementById('btn-editar-cliente-seleccionado'); if(ec) ec.style.display=tienePermisoRestaurante('restaurante_clientes')?'':'none';
  }

  function solicitarClaveGestionOperacion(){
    // La clave adicional SOLO aplica cuando el valor guardado es exactamente 1.
    return Number(window.REST_CONFIG && window.REST_CONFIG.solicitar_clave_gestion) === 1;
  }

  function alCerrarValidacionAdministrativa(callback){
    const modal = $('#modalAutenticacionAdminSistema');
    if (modal.data('bs.modal')?._isTransitioning) {
      modal.one('hidden.bs.modal', () => queueMicrotask(callback));
    } else {
      callback();
    }
  }

  function autorizarGestionRestaurante(accion, callback, referencia){
    if(typeof callback!=='function') return;
    if(!solicitarClaveGestionOperacion()){
      callback();
      return;
    }
    if(typeof window.validarAdminSistema!=='function'){
      showAlert('error','Validación administrativa','No está disponible la validación administrativa del sistema.');
      return;
    }
    window.validarAdminSistema(function(ok){ if(ok) alCerrarValidacionAdministrativa(callback); },{
      modulo:'Restaurante', accion:accion||'Gestión de restaurante', referencia_id:String(referencia||''),
      referencia_texto:String(accion||''), mensaje:'Esta acción modifica configuración o datos maestros. Ingrese credenciales de administrador para continuar.'
    });
  }
  window.autorizarGestionRestaurante=autorizarGestionRestaurante;

  // Configuración del módulo SIEMPRE requiere validación administrativa.
  // NO depende del switch "Solicitar clave para gestión".
  function autorizarConfiguracionRestaurante(callback){
    if(typeof callback!=='function') return;

    if(typeof window.validarAdminSistema!=='function'){
      showAlert(
        'error',
        'Validación administrativa',
        'No está disponible la validación administrativa del sistema.'
      );
      return;
    }

    window.validarAdminSistema(function(ok){
      if(ok) alCerrarValidacionAdministrativa(callback);
    },{
      modulo:'Restaurante',
      accion:'Configuración del módulo',
      referencia_id:'',
      referencia_texto:'Configuración del módulo',
      mensaje:'La configuración del módulo siempre requiere credenciales de administrador para continuar.'
    });
  }
  window.autorizarConfiguracionRestaurante=autorizarConfiguracionRestaurante;

  // Protege accesos de creación/gestión antes de que disparen sus listeners originales.
  document.addEventListener('click', function(ev){
    const target=ev.target && ev.target.closest ? ev.target.closest('#btn-nuevo-cliente-rapido,#btn-nuevo-cliente,#btn-editar-cliente-seleccionado,#btn-nueva-mesa,#btn-nueva-categoria,#btn-nuevo-producto,#btn-gestionar-combos,#btn-gestionar-promos,#btn-gestionar-inventario,#btn-nueva-promocion,#btn-asignar-promo-productos,#btn-asignar-promo-categorias') : null;
    if(!target || REST_AUTH_BYPASS) return;
    ev.preventDefault(); ev.stopPropagation(); ev.stopImmediatePropagation();
    const label=(target.textContent||target.title||'Administrar').trim();
    autorizarGestionRestaurante(label, function(){
      REST_AUTH_BYPASS = true;
      try { target.click(); } finally { REST_AUTH_BYPASS = false; }
    });
  }, true);

  function formatoMonedaTicket(valor){
    return new Intl.NumberFormat('es-HN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
      .format(Number(valor || 0));
  }

  function crearSnapshotTicket(extra={}){
    const items=(comandaItems||[]).map(it=>{
      const p=it.producto||productoMaestroPorId(it.productos_id||it.producto_id)||{};
      return {
        nombre:String(p.nombre||it.nombre_producto||'Producto'),
        cantidad:Number(it.cantidad||1),
        precio:Number(it.precio||p.precio||0),
        estacion:normalizeEstacion(p)
      };
    });
    const nombreCliente=String((clienteSeleccionado&&clienteSeleccionado.nombre)||'Consumidor Final');
    const rtnCliente=String((clienteSeleccionado&&(clienteSeleccionado.identificacion||clienteSeleccionado.rtn))||'').trim();
    const mesa=(mesaSeleccionada&&(mesaSeleccionada.numero||mesaSeleccionada.nombre))
      ? 'Mesa '+(mesaSeleccionada.numero||mesaSeleccionada.nombre)
      : 'Venta directa / Para llevar';
    const obs=String((observacionesTextarea&&observacionesTextarea.value)||'').trim();
    const subtotal=items.reduce((sum,it)=>sum+(it.precio*it.cantidad),0);
    const totalPantalla=Number(String((totalElement&&totalElement.textContent)||'').replace(/[^0-9.-]/g,''));
    const total=Number.isFinite(totalPantalla)&&totalPantalla>0?totalPantalla:subtotal;
    return {
      items,
      cliente:nombreCliente,
      rtn:rtnCliente,
      contexto:mesa,
      observaciones:obs,
      total:Number(extra.total!=null?extra.total:total),
      fecha:extra.fecha||new Date().toISOString(),
      factura_id:Number(extra.factura_id||facturaIdActual()||0),
      modo_comanda:usaComandasOperacion()
    };
  }

  function construirTicketComandaHtml(snapshot=null){
    const snap=snapshot||crearSnapshotTicket();
    const rows=(snap.items||[]).map(it=>{
      const n=escapeHtml(it.nombre||'Producto');
      const q=Number(it.cantidad||1);
      return `<div class="rs-ticket-row"><strong>${q} × ${n}</strong><span>L ${formatoMonedaTicket(Number(it.precio||0)*q)}</span></div>`;
    }).join('');
    const tipoTicket=snap.modo_comanda!==false?'ORDEN / COMANDA':'TICKET DE VENTA';
    const fecha=new Date(snap.fecha||Date.now());
    const numero=snap.factura_id>0?`<span>Cuenta/Factura #${snap.factura_id}</span>`:'';
    const rtn=snap.rtn?`<span>RTN ${escapeHtml(snap.rtn)}</span>`:'';
    return `<div class="rs-ticket-brand"><strong>${tipoTicket}</strong><span>${escapeHtml(snap.contexto||'Venta')}</span>${numero}</div>
      <div class="rs-ticket-meta"><span>${escapeHtml(snap.cliente||'Consumidor Final')}${rtn?'<br>'+rtn:''}</span><span>${fecha.toLocaleString('es-HN')}</span></div>
      <div class="rs-ticket-items">${rows}</div>
      ${snap.observaciones?`<div class="rs-ticket-notes"><strong>Observaciones</strong><span>${escapeHtml(snap.observaciones)}</span></div>`:''}
      <div class="rs-ticket-total"><span>Total referencial</span><strong>L ${formatoMonedaTicket(Number(snap.total||0))}</strong></div>
      <small class="rs-ticket-foot">${snap.modo_comanda!==false?'Documento interno de orden/comanda.':'Ticket interno de venta.'} No sustituye la factura fiscal.</small>`;
  }

  function abrirTicketComanda(snapshot=null){
    const snap=snapshot||crearSnapshotTicket();
    if(!Array.isArray(snap.items)||!snap.items.length){ showAlert('warning','Sin productos','Agregue productos antes de generar el ticket.'); return; }
    const preview=document.getElementById('ticket-comanda-preview');
    if(preview) preview.innerHTML=construirTicketComandaHtml(snap);
    const modal=document.getElementById('modal-ticket-comanda');
    if(!modal){ showAlert('error','Ticket','No se encontró la vista previa del ticket.'); return; }
    modal.dataset.ticketSnapshot=encodeURIComponent(JSON.stringify(snap));
    abrirDialogoRestaurante(modal);
    const paper=modal.querySelector('.rs-ticket-paper');
    if(paper) paper.scrollTop=0;
  }

  function documentoTicketImpresion(snapshot){
    const snap=snapshot||crearSnapshotTicket();
    const html=construirTicketComandaHtml(snap);
    const titulo=snap.modo_comanda!==false?'Ticket de comanda':'Ticket de venta';
    return `<!doctype html><html><head><meta charset="utf-8"><title>${titulo}</title><style>
      body{font-family:Arial,sans-serif;width:72mm;margin:0 auto;padding:5mm;color:#111;font-size:12px}
      .rs-ticket-brand{text-align:center;border-bottom:1px dashed #777;padding-bottom:8px;display:flex;flex-direction:column;gap:3px}
      .rs-ticket-meta{display:flex;justify-content:space-between;gap:8px;padding:8px 0;border-bottom:1px dashed #aaa;font-size:10px}
      .rs-ticket-row{display:flex;justify-content:space-between;gap:8px;padding:7px 0;border-bottom:1px dotted #ccc}
      .rs-ticket-notes{padding:8px 0;display:flex;flex-direction:column;gap:4px}
      .rs-ticket-total{border-top:1px solid #111;margin-top:6px;padding-top:8px;display:flex;justify-content:space-between;font-size:14px}
      .rs-ticket-foot{display:block;text-align:center;margin-top:12px}
      @page{size:80mm auto;margin:3mm}@media print{body{width:auto}}
    </style></head><body>${html}</body></html>`;
  }

  function imprimirTicketAutomatico(snapshot){
    const snap=snapshot||crearSnapshotTicket();
    if(!snap.items||!snap.items.length) return false;
    try{
      const iframe=document.createElement('iframe');
      iframe.setAttribute('aria-hidden','true');
      iframe.style.position='fixed';
      iframe.style.right='0';
      iframe.style.bottom='0';
      iframe.style.width='1px';
      iframe.style.height='1px';
      iframe.style.opacity='0';
      iframe.style.pointerEvents='none';
      iframe.srcdoc=documentoTicketImpresion(snap);
      iframe.onload=function(){
        setTimeout(()=>{
          try{
            iframe.contentWindow.focus();
            iframe.contentWindow.print();
          }catch(e){
            showAlert('warning','Impresión de comanda','No se pudo abrir la impresión automática. Use “Ticket comanda” para imprimir manualmente.');
          }
          setTimeout(()=>iframe.remove(),1500);
        },120);
      };
      document.body.appendChild(iframe);
      return true;
    }catch(e){
      showAlert('warning','Impresión de comanda','No se pudo preparar el ticket automático.');
      return false;
    }
  }

  function imprimirTicketComanda(){
    const modal=document.getElementById('modal-ticket-comanda');
    let snap=null;
    if(modal&&modal.dataset.ticketSnapshot){
      try{ snap=JSON.parse(decodeURIComponent(modal.dataset.ticketSnapshot)); }catch(_){}
    }
    snap=snap||crearSnapshotTicket();
    const w=window.open('','_blank','width=420,height=700');
    if(!w){ showAlert('warning','Ventana bloqueada','Permita ventanas emergentes para imprimir el ticket.'); return; }
    w.document.open();
    w.document.write(documentoTicketImpresion(snap).replace('</body>','<script>window.onload=function(){window.print();setTimeout(function(){window.close();},500)}<\\/script></body>'));
    w.document.close();
  }

  async function guardarCuentaAbiertaGeneral(){
    const btn=document.getElementById('btn-guardar-cuenta');
    if (!btn || btn.disabled || btn.hidden) return;
    setButtonBusy(btn,true,'Guardando…');
    try{
      if(getServicioTipo()==='mesa' && window.REST_CONFIG.usar_mesas){
        await guardarCuentaMesa({silencioso:true,imprimirAlEnviar:false,enviarComanda:false});
      } else {
        const d=await $.ajax({type:'POST',url:BASE+'core/facturasRestaurante/facturasRestauranteAjax.php',dataType:'json',data:{
          action:'guardarFacturaRestaurante',servicio:'llevar',mesa_id:0,factura_id:facturaIdActual(),clientes_id:clienteIdActual(),
          tipo_factura:tipoFacturaRestauranteActual(),
          observaciones:String((observacionesTextarea&&observacionesTextarea.value)||'').trim(),detalle:prepararDetalleRestaurante(),
          enviar_comanda:0,guardar_cuenta_abierta:1
        }});
        if(!d||!d.ok) throw new Error((d&&(d.msg||d.message))||'No se pudo guardar la cuenta');
        facturaActual={id:Number(d.factura_id),factura_id:Number(d.factura_id),facturas_id:Number(d.factura_id)};
        if(debeImprimirTicketComanda() && momentoTicketOperacion()==='enviar'){
          const snap=crearSnapshotTicket({factura_id:Number(d.factura_id||0)});
          setTimeout(()=>imprimirTicketAutomatico(snap),120);
        }
        if(facturaTitle) facturaTitle.innerHTML='<i class="fas fa-bookmark"></i> Cuenta abierta #'+d.factura_id;
      }
      showAlert('success','Cuenta abierta','La cuenta quedó guardada. Puede recuperarla desde “Cuentas abiertas”.');
      updateAccionPrincipalUI();
    }catch(e){ showAlert('error','Error',e.message||'No se pudo guardar la cuenta'); }
    finally{ setButtonBusy(btn,false); updateAccionPrincipalUI(); }
  }

  function mapCuentaItems(items){
    return (Array.isArray(items)?items:[]).map(item=>{
      const master=productoMaestroPorId(item.productos_id)||{};
      return {producto:{id:item.productos_id,nombre:item.nombre_producto||master.nombre||'Producto',precio:Number(item.precio||0),descripcion:item.descripcion_producto||'',isv_venta:Number(item.isv_venta),isv1:Number(item.isv1||0)===1,isv2:Number(item.isv2||0)===1,estacion:normalizeEstacion(master),medida:item.medida||master.medida||'Und',file_name:master.file_name||''},cantidad:Number(item.cantidad||1),precio:Number(item.precio||0),total:Number(item.precio||0)*Number(item.cantidad||1),descuento:Number(item.descuento||0),promo_id:Number(item.promo_id||0),descuentoUnitario:Number(item.descuento||0)/Number(item.cantidad||1),linea:item.linea,receta_id:item.receta_id,seleccion:item.seleccion,combo:item.combo,instrucciones:item.instrucciones};
    });
  }

  function cuentaOperativamenteAbierta(cuenta){
    if (!cuenta || typeof cuenta !== 'object') return false;

    // Si el backend expone cualquier estado, debe indicar explícitamente abierto.
    const rcEstado = String(
      cuenta.cuenta_estado ??
      cuenta.estado_cuenta ??
      cuenta.contexto_estado ??
      ''
    ).toLowerCase().trim();

    if (rcEstado && !['abierta','abierto','1','activa','activo'].includes(rcEstado)) return false;

    const facturaEstadoRaw =
      cuenta.factura_estado ??
      cuenta.estado_factura ??
      cuenta.estado;

    if (facturaEstadoRaw !== undefined && facturaEstadoRaw !== null && facturaEstadoRaw !== '') {
      const fe = String(facturaEstadoRaw).toLowerCase().trim();
      // En IZZY la factura operativa abierta usa estado 1.
      if (!['1','abierta','abierto','activa','activo','borrador'].includes(fe)) return false;
    }

    return true;
  }

  function calcularTotalCuentaAbierta(cuenta) {
    const monto = cuenta?.total_con_isv ?? cuenta?.total_final ?? cuenta?.total ?? cuenta?.importe_total ?? cuenta?.importe;
    const totalServidor = Number(monto);
    if (monto != null && Number.isFinite(totalServidor)) return totalServidor;
    const items = Array.isArray(cuenta?.items) ? cuenta.items : [];
    return items.reduce((suma, item) => suma + Number(item.cantidad || 0) * Number(item.precio || 0)
      - Number(item.descuento || 0) + Number(item.isv_valor || 0) + Number(item.isv_valor1 || 0), 0);
  }

  async function hidratarTotalesCuentasAbiertas(cuentas){
    const lista = Array.isArray(cuentas) ? cuentas : [];
    if (!lista.length) return [];

    const resultados = await Promise.allSettled(lista.map(async function(cuenta){
      const fid = Number(cuenta && cuenta.facturas_id || 0);
      if (!fid || !cuentaOperativamenteAbierta(cuenta)) return null;

      try{
        // Segunda validación contra el servidor.
        // Si ya fue pagada/cancelada/cerrada, loadCuentaAbierta debe rechazarla.
        const detalle = await restPost('loadCuentaAbierta',{factura_id:String(fid)});
        if (!detalle || !detalle.status || !detalle.cuenta) return null;

        const cuentaServidor = detalle.cuenta;
        if (!cuentaOperativamenteAbierta(cuentaServidor)) return null;

        cuenta.items = Array.isArray(cuentaServidor.items) ? cuentaServidor.items : [];
        cuenta.total_mostrar = calcularTotalCuentaAbierta(cuentaServidor);
        return cuenta;
      }catch(_){
        // Ante duda no mostramos una cuenta que no pudimos confirmar abierta.
        return null;
      }
    }));

    return resultados
      .filter(function(r){ return r.status === 'fulfilled' && r.value; })
      .map(function(r){ return r.value; });
  }

  async function cargarCuentasAbiertasUI(){
    const modal=document.getElementById('modal-cuentas-abiertas');
    const list=document.getElementById('cuentas-abiertas-listado');
    if(!modal||!list) return;
    list.replaceChildren();
    const estado = modal.querySelector('[data-cuentas-estado]');
    izzyEstadoListado(estado,'cargando','Consultando cuentas…','Estamos cargando las cuentas pendientes.');
    izzyPaginaListado(modal,[],1,8,()=>{},'cuentas');
    abrirDialogoRestaurante(modal);
    try{
      const d=await restPost('loadCuentasAbiertas');
      if(!d||!d.status) throw new Error(d&&d.message?d.message:'No se pudieron cargar las cuentas');
      const cuentasBase=Array.isArray(d.cuentas)?d.cuentas:[];
      const cuentas=await hidratarTotalesCuentasAbiertas(cuentasBase);
      window.__REST_CUENTAS_ABIERTAS=cuentas;
      renderCuentasAbiertas(cuentas, modal.querySelector('#buscar-cuenta-abierta').value);
    }catch(e){ izzyEstadoListado(estado,'error','Cuentas no disponibles',e.message || 'Vuelve a abrir el listado para reintentar.'); }
  }

  function renderCuentasAbiertas(cuentas,term='',pagina=1){
    const list=document.getElementById('cuentas-abiertas-listado'); if(!list) return;
    const t=String(term||'').toLowerCase().trim();
    const arr=(cuentas||[])
      .filter(c=>cuentaOperativamenteAbierta(c))
      .filter(c=>!t || [c.facturas_id,c.cliente_nombre,c.cliente_rtn,c.mesa_numero,c.servicio_tipo].join(' ').toLowerCase().includes(t));
    const modal = list.closest('.modal');
    const estado = modal.querySelector('[data-cuentas-estado]');
    estado.hidden = Boolean(arr.length);
    if(!arr.length) izzyEstadoListado(estado,'vacio',t?'Sin coincidencias':'No hay cuentas abiertas',
      t?'Cambia la búsqueda para ver otras cuentas.':'Las cuentas que guardes para continuar después aparecerán aquí.','fa-folder-open');
    const visibles = izzyPaginaListado(modal,arr,pagina,8,destino=>renderCuentasAbiertas(cuentas,term,destino),'cuentas');
    list.innerHTML=visibles.map(c=>{
      const esAnterior=Number(c.es_anterior||0)===1;
      const ubicacion=c.servicio_tipo==='mesa'
        ? (esAnterior?`Cuenta anterior · Mesa ${escapeHtml(c.mesa_numero||'')} (mesa liberada)`:'Mesa '+escapeHtml(c.mesa_numero||''))
        :'Para llevar / venta directa';
      const rtn=String(c.cliente_rtn||'').trim();
      const enviadas=Number(c.enviadas_preparacion||0);
      const unidades=Number(c.unidades||0);
      const estadoPrep=usaComandasOperacion()
        ? `<small class="rs-open-account-prep"><i class="fas fa-fire"></i> ${enviadas>0?`${enviadas} unidad(es) ya enviadas a preparación`:'Aún no enviada a preparación'}</small>`
        : '';
      const fid=Number(c.facturas_id);
      return `<div class="rs-open-account-card${esAnterior?' rs-open-account-card--previous':''}" data-fid="${fid}">
        <button type="button" class="rs-open-account-load" data-fid="${fid}" title="Abrir cuenta #${fid}">
          <span class="rs-open-account-icon"><i class="fas ${c.servicio_tipo==='mesa'?'fa-chair text-primary':'fa-shopping-bag text-success'}"></i></span>
          <span class="rs-open-account-main">
            <strong>${escapeHtml(c.cliente_nombre||'Consumidor Final')}</strong>
            ${rtn?`<small class="rs-open-account-rtn"><i class="fas fa-id-card"></i> RTN ${escapeHtml(rtn)}</small>`:''}
            <small><i class="fas fa-map-marker-alt"></i> ${ubicacion} · ${unidades} unidad(es)</small>
            ${estadoPrep}
          </span>
          <span class="rs-open-account-total"><small>Cuenta #${fid}</small><strong>L ${fmtHNL(Number(c.total_mostrar ?? c.importe ?? 0))}</strong></span>
          <span class="rs-open-account-open"><i class="fas fa-arrow-right"></i></span>
        </button>
        <button type="button" class="rs-open-account-close" data-fid="${fid}" title="Cerrar esta cuenta sin abrirla">
          <i class="fas fa-times-circle"></i><span>Cerrar cuenta</span>
        </button>
      </div>`;
    }).join('');
  }

  async function cerrarCuentaDesdeListado(facturaId){
    const fid=Number(facturaId||0);
    if(!fid) return;
    showConfirm(
      'Cerrar cuenta',
      `¿Desea cerrar la cuenta #${fid} sin abrirla? La cuenta quedará cancelada, desaparecerá de Cuentas abiertas y cualquier mesa asociada quedará disponible.`,
      async ()=>{
        const btn=document.querySelector(`.rs-open-account-close[data-fid="${fid}"]`);
        setButtonBusy(btn,true,'Cerrando…');
        try{
          const d=await restPost('closeFactura',{factura_id:String(fid)});
          if(!d||!d.status) throw new Error(d&&d.message?d.message:'No se pudo cerrar la cuenta');

          // Si por alguna razón la misma cuenta estaba cargada en pantalla,
          // limpiamos el contexto local para no dejar una factura cancelada editable.
          if(Number(facturaIdActual()||0)===fid){
            facturaActual=null;
            comandaItems=[];
            actualizarComandaUI();
            updateProductBadges();
            setServicioTipo('llevar');
            setMesaSeleccionadaUI(null);
            if(facturaTitle) facturaTitle.innerHTML=usaComandasOperacion()?'<i class="fas fa-receipt"></i> Nueva Comanda':'<i class="fas fa-cash-register"></i> Nueva venta';
            updateAccionPrincipalUI();
          }

          showAlert('success','Cuenta cerrada',`La cuenta #${fid} fue cerrada correctamente.`);
          await cargarMesas();
          await cargarCuentasAbiertasUI();
          const buscador=document.getElementById('buscar-cuenta-abierta');
          if(buscador && buscador.value) renderCuentasAbiertas(window.__REST_CUENTAS_ABIERTAS||[],buscador.value);
        }catch(e){
          showAlert('error','Error',e.message||'No se pudo cerrar la cuenta');
        }finally{
          setButtonBusy(btn,false);
        }
      },
      {danger:true}
    );
  }

  async function abrirCuentaAbierta(facturaId){
    // Recuperar una cuenta explícitamente también invalida cualquier carga de mesa previa.
    const secuenciaCuenta = ++cargaFacturaMesaSecuencia;
    try{
      const d=await restPost('loadCuentaAbierta',{factura_id:String(facturaId)});
      if(secuenciaCuenta !== cargaFacturaMesaSecuencia) return;
      if(!d||!d.status||!d.cuenta || !cuentaOperativamenteAbierta(d.cuenta)) {
        window.__REST_CUENTAS_ABIERTAS = (window.__REST_CUENTAS_ABIERTAS || [])
          .filter(c => Number(c.facturas_id) !== Number(facturaId));
        renderCuentasAbiertas(window.__REST_CUENTAS_ABIERTAS || []);
        throw new Error('Esta cuenta ya fue cerrada, pagada o cancelada y no puede volver a cargarse.');
      }
      const c=d.cuenta;
      facturaActual={id:Number(c.facturas_id),factura_id:Number(c.facturas_id),facturas_id:Number(c.facturas_id),notas:c.notas||''};
      setTipoFacturaRestaurante(Number(c.tipo_factura)===2?'credito':'contado',{silencioso:true});
      clienteSeleccionado={id:Number(c.clientes_id||1),nombre:c.cliente_nombre||'Consumidor Final',identificacion:c.cliente_rtn||''};
      pintarClienteInfoHeader();
      comandaItems=mapCuentaItems(c.items);
      if(observacionesTextarea) observacionesTextarea.value=c.notas||'';
      if(window.REST_CONFIG.usar_mesas && c.servicio_tipo==='mesa' && Number(c.mesa_id)>0){
        mesaSeleccionada=(mesas||[]).find(m=>Number(m.id||m.mesa_id)===Number(c.mesa_id)) || {id:Number(c.mesa_id),numero:c.mesa_numero||''};
        setServicioTipo('mesa'); setMesaSeleccionadaUI(c.mesa_numero||''); highlightMesaSeleccionada();
      }else{ mesaSeleccionada=null; setServicioTipo('llevar'); setMesaSeleccionadaUI(null); }
      if(facturaTitle) facturaTitle.innerHTML='<i class="fas fa-bookmark"></i> Cuenta abierta #'+c.facturas_id;
      actualizarComandaUI(); updateProductBadges(); updateAccionPrincipalUI();
      const modal=document.getElementById('modal-cuentas-abiertas'); if(modal) jQuery(modal).modal('hide');
      showAlert('success','Cuenta recuperada','Puede seguir agregando productos o cobrarla cuando corresponda.');
    }catch(e){ showAlert('error','Error',e.message||'No se pudo abrir la cuenta'); }
  }

  async function cargarConfiguracionOperacion(){
    try{
      const d=await restPost('loadConfiguracionOperacion');
      if(d&&d.status&&d.config) window.REST_CONFIG={
        usar_mesas:Number(d.config.usar_mesas)!==0?1:0,
        usar_comandas:Number(d.config.usar_comandas)!==0?1:0,
        etiqueta_cocina:String(d.config.etiqueta_cocina||'Cocina'),
        etiqueta_barra:String(d.config.etiqueta_barra||'Barra'),
        destino_comanda:String(d.config.destino_comanda||'pantalla'),
        momento_ticket:String(d.config.momento_ticket||'enviar'),
        flujo_cocina:String(d.config.flujo_cocina||'pasos'),
        solicitar_clave_gestion:Number(d.config.solicitar_clave_gestion)!==0?1:0,
        permitir_facturas_credito:Number(d.config.permitir_facturas_credito)===1?1:0
      };
    }catch(_){
      const anterior=window.REST_CONFIG||{};
      window.REST_CONFIG={
        usar_mesas:Number(anterior.usar_mesas)!==0?1:0,
        usar_comandas:Number(anterior.usar_comandas)!==0?1:0,
        etiqueta_cocina:String(anterior.etiqueta_cocina||'Cocina'),
        etiqueta_barra:String(anterior.etiqueta_barra||'Barra'),
        destino_comanda:String(anterior.destino_comanda||'pantalla'),
        momento_ticket:String(anterior.momento_ticket||'enviar'),
        flujo_cocina:String(anterior.flujo_cocina||'pasos'),
        solicitar_clave_gestion:Number(anterior.solicitar_clave_gestion)===1?1:0,
        permitir_facturas_credito:Number(anterior.permitir_facturas_credito)===1?1:0
      };
    }
    aplicarConfiguracionOperacion();
  }

  function aplicarConfiguracionOperacion(){
    const producto = window.REST_PRODUCTO;
    if (producto?.producto === 'pos') {
      if (!window.REST_MESAS_CONTRATADAS) window.REST_CONFIG.usar_mesas = 0;
      if (!producto.capacidades.includes('comandas') ||
          !producto.capacidades.some(capacidad => capacidad === 'cocina' || capacidad === 'barra')) {
        window.REST_CONFIG.usar_comandas = 0;
      }
    }
    const usar=Number(window.REST_CONFIG.usar_mesas)!==0;
    const usarComandasCfg=Number(window.REST_CONFIG.usar_comandas)!==0;
    document.body.classList.toggle('rs-modo-venta-directa',!usar);
    document.body.classList.toggle('rs-sin-comandas',!usarComandasCfg);
    const sidebar=document.querySelector('.mesas-sidebar'); if(sidebar) sidebar.style.display=usar?'':'none';
    const sw=document.getElementById('servicio-switch'); if(sw) sw.style.display=usar?'':'none';
    const mesaMeta=document.getElementById('rs-selector-mesa'); if(mesaMeta) mesaMeta.hidden=!usar;
    if(!usar){
      mesaSeleccionada=null; setServicioTipo('llevar'); setMesaSeleccionadaUI(null);
      if(!facturaIdActual() && facturaTitle) facturaTitle.innerHTML='<i class="fas fa-cash-register"></i> Nueva venta';
    } else if(!facturaIdActual() && facturaTitle) {
      facturaTitle.innerHTML=usaComandasOperacion()?'<i class="fas fa-receipt"></i> Nueva Comanda':'<i class="fas fa-cash-register"></i> Nueva venta';
    }
    const c1=document.getElementById('config-usar-mesas'); if(c1)c1.checked=usar;
    const c2=document.getElementById('config-usar-comandas'); if(c2)c2.checked=Number(window.REST_CONFIG.usar_comandas)!==0;
    const usaComandas=usaComandasOperacion();
    const configGrupos=document.getElementById('config-grupos-operacion'); if(configGrupos) configGrupos.style.display=usaComandas?'':'none';
    const filtroEst=document.getElementById('filtro-estacion'); if(filtroEst) filtroEst.style.display=usaComandas?'':'none';
    const ec=document.getElementById('config-etiqueta-cocina'); if(ec)ec.value=etiquetaEstacion('cocina');
    const eb=document.getElementById('config-etiqueta-barra'); if(eb)eb.value=etiquetaEstacion('barra');
    const salidaWrap=document.getElementById('config-salida-comanda'); if(salidaWrap) salidaWrap.style.display=usaComandas?'':'none';
    const destino=document.getElementById('config-destino-comanda'); if(destino) destino.value=destinoComandaOperacion();
    const momento=document.getElementById('config-momento-ticket'); if(momento) momento.value=momentoTicketOperacion();
    const flujo=document.getElementById('config-flujo-cocina'); if(flujo) flujo.value=String(window.REST_CONFIG.flujo_cocina||'pasos');
    const claveGestion=document.getElementById('config-solicitar-clave-gestion');
    if(claveGestion) claveGestion.checked=solicitarClaveGestionOperacion();
    const permitirCredito=document.getElementById('config-permitir-facturas-credito');
    if(permitirCredito) permitirCredito.checked=permiteCreditoOperacion();
    const creditoEstado=document.getElementById('config-credito-estado');
    if(creditoEstado){
      creditoEstado.innerHTML=permiteCreditoOperacion()
        ? '<i class="fas fa-credit-card"></i> Contado + Crédito'
        : '<i class="fas fa-money-bill-wave"></i> Solo contado';
      creditoEstado.classList.toggle('is-off',!permiteCreditoOperacion());
    }
    sincronizarTipoFacturaRestauranteUI();
    const seguridadEstado=document.getElementById('config-seguridad-estado');
    if(seguridadEstado){
      seguridadEstado.innerHTML=solicitarClaveGestionOperacion()
        ? '<i class="fas fa-shield-halved"></i> Protección activa'
        : '<i class="fas fa-unlock"></i> Sin clave adicional';
      seguridadEstado.classList.toggle('is-off',!solicitarClaveGestionOperacion());
    }
    sincronizarTodosBotonesConfiguracion();
    aplicarEtiquetasOperacion();
    renderizarCategorias();
    filtrarProductos(buscarProductoInput ? buscarProductoInput.value : '');
    updateAccionPrincipalUI();
    if (isMobileAssistantActive()) rsMobileUpdate();
  }

  function sincronizarBotonesConfiguracion(targetId){
    const input=document.getElementById(targetId);
    if(!input) return;
    const value=String(input.value||'');
    document.querySelectorAll(`.rs-config-choice-list[data-choice-target="${targetId}"] .rs-config-choice`).forEach(btn=>{
      const active=String(btn.dataset.value||'')===value;
      btn.classList.toggle('is-active',active);
      btn.setAttribute('aria-pressed',active?'true':'false');
      btn.tabIndex=active?0:-1;
    });
  }

  function sincronizarTodosBotonesConfiguracion(){
    ['config-destino-comanda','config-momento-ticket','config-flujo-cocina'].forEach(sincronizarBotonesConfiguracion);
  }

  document.addEventListener('click',function(ev){
    const btn=ev.target&&ev.target.closest?ev.target.closest('.rs-config-choice'):null;
    if(!btn) return;
    const list=btn.closest('.rs-config-choice-list');
    if(!list) return;
    const targetId=String(list.dataset.choiceTarget||'');
    const input=document.getElementById(targetId);
    if(!input) return;
    ev.preventDefault();
    input.value=String(btn.dataset.value||'');
    input.dispatchEvent(new Event('change',{bubbles:true}));
    sincronizarBotonesConfiguracion(targetId);
  });

  $(document)
    .off('click.restTipoFactura','[data-tipo-factura],[data-rs-tipo-factura]')
    .on('click.restTipoFactura','[data-tipo-factura],[data-rs-tipo-factura]',function(e){
      e.preventDefault();
      const tipo = String(this.dataset.tipoFactura || this.dataset.rsTipoFactura || 'contado');
      setTipoFacturaRestaurante(tipo);
    });

  async function guardarConfiguracionOperacionUI(){
    const btn=document.getElementById('btn-guardar-configuracion-restaurante');
    setButtonBusy(btn,true,'Guardando…');
    try{
      const d=await restPost('saveConfiguracionOperacion',{
        usar_mesas:document.getElementById('config-usar-mesas').checked?'1':'0',
        usar_comandas:document.getElementById('config-usar-comandas').checked?'1':'0',
        etiqueta_cocina:String(document.getElementById('config-etiqueta-cocina').value||'Cocina').trim(),
        etiqueta_barra:String(document.getElementById('config-etiqueta-barra').value||'Barra').trim(),
        destino_comanda:String((document.getElementById('config-destino-comanda')||{}).value||'pantalla'),
        momento_ticket:String((document.getElementById('config-momento-ticket')||{}).value||'enviar'),
        flujo_cocina:String((document.getElementById('config-flujo-cocina')||{}).value||'pasos'),
        solicitar_clave_gestion:(document.getElementById('config-solicitar-clave-gestion')||{}).checked?'1':'0',
        permitir_facturas_credito:(document.getElementById('config-permitir-facturas-credito')||{}).checked?'1':'0'
      });
      if(!d||!d.status) throw new Error(d&&d.message?d.message:'No se pudo guardar');
      window.REST_CONFIG=d.config||window.REST_CONFIG; aplicarConfiguracionOperacion();
      rsConfigEstadoBase=rsConfigCapturarEstado();
      rsConfigActualizarEstadoCambios();
      // Guardar configuración NO cierra el Centro de configuración.
      // El usuario decide cuándo salir con X, Cerrar/Cancelar o ESC.
      showAlert('success','Configuración','La configuración del módulo fue actualizada.');
    }catch(e){showAlert('error','Error',e.message||'No se pudo guardar');}
    finally{setButtonBusy(btn,false);}
  }


  $('#btn-guardar-cuenta').off('click.restSaveAccount').on('click.restSaveAccount',guardarCuentaAbiertaGeneral);
  $('#btn-cuentas-abiertas').off('click.restOpenAccounts').on('click.restOpenAccounts',cargarCuentasAbiertasUI);
  $('#buscar-cuenta-abierta').off('input.restOpenAccounts').on('input.restOpenAccounts',function(){renderCuentasAbiertas(window.__REST_CUENTAS_ABIERTAS||[],this.value);});
  $(document).off('click.restOpenAccount','.rs-open-account-load').on('click.restOpenAccount','.rs-open-account-load',function(e){e.preventDefault();e.stopPropagation();abrirCuentaAbierta(Number($(this).data('fid')));});
  $(document).off('click.restCloseAccount','.rs-open-account-close').on('click.restCloseAccount','.rs-open-account-close',function(e){e.preventDefault();e.stopPropagation();cerrarCuentaDesdeListado(Number($(this).data('fid')));});
  $('#btn-imprimir').off('click.restTicketOpen').on('click.restTicketOpen',function(e){e.preventDefault();e.stopPropagation();abrirTicketComanda();});
    $('#btn-imprimir-ticket-comanda').off('click.restTicket').on('click.restTicket',imprimirTicketComanda);
  $('#btn-configuracion-restaurante').off('click.restCfg').on('click.restCfg',function(e){
    e.preventDefault();e.stopPropagation();

    // SIEMPRE autenticación administrativa para entrar a Configuración.
    autorizarConfiguracionRestaurante(()=>{
      aplicarConfiguracionOperacion();
      const modalConfig = document.getElementById('modal-configuracion-restaurante');
      if(modalConfig) abrirDialogoRestaurante(modalConfig);
      rsConfigPrepararCentro();
      initSelect2All();
    });
  });
  $('#btn-guardar-configuracion-restaurante').off('click.restCfgSave').on('click.restCfgSave',guardarConfiguracionOperacionUI);

  // ===========================================================
  // CENTRO DE CONFIGURACIÓN — NAVEGACIÓN / BÚSQUEDA
  // La vista usa paneles con .is-active. Este bloque es el único
  // responsable de cambiar entre General / Operación / Facturación /
  // Cocina / Dispositivos / Seguridad sin alterar el layout existente.
  // ===========================================================
  let rsConfigTabActual = 'general';

  function rsConfigNormalizarTexto(valor){
    return String(valor || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g,'')
      .toLowerCase()
      .trim();
  }

  function rsConfigComandasActivas(){
    const control=document.getElementById('config-usar-comandas');
    if(control) return !!control.checked;
    return !(window.REST_CONFIG && Number(window.REST_CONFIG.usar_comandas)===0);
  }

  function rsConfigActualizarDependencias(){
    const comandas=rsConfigComandasActivas();
    const aviso=document.getElementById('config-dependencias-aviso');

    document.querySelectorAll('[data-config-requires-comandas-nav="1"]').forEach(el=>{
      el.disabled=!comandas;
      el.classList.toggle('is-disabled',!comandas);
      el.setAttribute('aria-disabled',!comandas?'true':'false');
      el.title=!comandas?'Active “Usar comandas” para habilitar esta categoría.':'';
    });

    document.querySelectorAll('[data-config-requires-comandas="1"]').forEach(el=>{
      el.style.display=comandas?'':'none';
    });

    if(!comandas && (rsConfigTabActual==='cocina' || rsConfigTabActual==='dispositivos')){
      rsConfigActivarTab('general',{silencioso:true});
      if(aviso){
        aviso.innerHTML='<i class="fas fa-circle-info"></i><span>Active <b>Usar comandas</b> para configurar Cocina y dispositivos vinculados.</span>';
        aviso.style.display='flex';
      }
    }else if(aviso){
      aviso.style.display='none';
    }
  }

  function rsConfigActivarTab(tab,opciones={}){
    const modal=document.getElementById('modal-configuracion-restaurante');
    if(!modal) return false;

    const nombre=String(tab||'general');
    const nav=modal.querySelector(`.rs-settings-nav-item[data-config-tab="${nombre}"]`);
    const panel=modal.querySelector(`.rs-settings-panel[data-config-panel="${nombre}"]`);
    if(!nav || !panel) return false;

    if(nav.disabled || nav.getAttribute('aria-disabled')==='true'){
      if(!opciones.silencioso && typeof showNotify==='function'){
        showNotify('info','Configuración','Active “Usar comandas” para acceder a esta categoría.');
      }
      return false;
    }

    rsConfigTabActual=nombre;
    modal.classList.remove('rs-settings-searching');

    const search=document.getElementById('config-buscar-ajuste');
    const clear=document.getElementById('config-limpiar-busqueda');
    const empty=document.getElementById('config-sin-resultados');
    if(search && !opciones.conservarBusqueda) search.value='';
    if(clear && !opciones.conservarBusqueda) clear.style.display='none';
    if(empty) empty.style.display='none';

    modal.querySelectorAll('.rs-settings-nav-item[data-config-tab]').forEach(btn=>{
      const activo=btn===nav;
      btn.classList.toggle('is-active',activo);
      btn.setAttribute('aria-current',activo?'page':'false');
    });

    modal.querySelectorAll('.rs-settings-panel[data-config-panel]').forEach(sec=>{
      const activo=sec===panel;
      sec.classList.toggle('is-active',activo);
      sec.classList.remove('has-search-results');
    });

    const content=document.getElementById('config-centro-contenido');
    if(content) content.scrollTop=0;
    return true;
  }

  function rsConfigBuscar(valor){
    const modal=document.getElementById('modal-configuracion-restaurante');
    if(!modal) return;

    const query=rsConfigNormalizarTexto(valor);
    const clear=document.getElementById('config-limpiar-busqueda');
    const empty=document.getElementById('config-sin-resultados');
    if(clear) clear.style.display=query?'inline-flex':'none';

    if(!query){
      modal.classList.remove('rs-settings-searching');
      modal.querySelectorAll('.rs-settings-item[data-config-search]').forEach(item=>item.style.display='');
      modal.querySelectorAll('.rs-settings-panel').forEach(panel=>panel.classList.remove('has-search-results'));
      if(empty) empty.style.display='none';
      rsConfigActivarTab(rsConfigTabActual,{silencioso:true,conservarBusqueda:true});
      rsConfigActualizarDependencias();
      return;
    }

    modal.classList.add('rs-settings-searching');
    let total=0;

    modal.querySelectorAll('.rs-settings-panel[data-config-panel]').forEach(panel=>{
      let resultados=0;
      panel.querySelectorAll('.rs-settings-item[data-config-search]').forEach(item=>{
        const requiere=item.getAttribute('data-config-requires-comandas')==='1';
        const permitido=!requiere || rsConfigComandasActivas();
        const texto=rsConfigNormalizarTexto(item.getAttribute('data-config-search')+' '+item.textContent);
        const match=permitido && texto.includes(query);
        item.style.display=match?'':'none';
        if(match) resultados++;
      });
      panel.classList.toggle('has-search-results',resultados>0);
      total+=resultados;
    });

    if(empty) empty.style.display=total===0?'flex':'none';
  }

  function rsConfigCapturarEstado(){
    const ids=[
      'config-usar-mesas','config-usar-comandas','config-etiqueta-cocina','config-etiqueta-barra',
      'config-destino-comanda','config-momento-ticket','config-flujo-cocina',
      'config-solicitar-clave-gestion','config-permitir-facturas-credito'
    ];
    const estado={};
    ids.forEach(id=>{
      const el=document.getElementById(id);
      if(!el) return;
      estado[id]=(el.type==='checkbox')?!!el.checked:String(el.value||'');
    });
    return estado;
  }

  let rsConfigEstadoBase=null;

  function rsConfigActualizarEstadoCambios(){
    const badge=document.getElementById('config-cambios-pendientes');
    const footer=document.getElementById('config-footer-estado');
    if(!badge || !rsConfigEstadoBase) return;
    const actual=JSON.stringify(rsConfigCapturarEstado());
    const base=JSON.stringify(rsConfigEstadoBase);
    const dirty=actual!==base;
    badge.classList.toggle('is-clean',!dirty);
    badge.classList.toggle('is-dirty',dirty);
    badge.innerHTML=dirty
      ? '<i class="fas fa-circle-exclamation"></i> Cambios pendientes'
      : '<i class="fas fa-circle-check"></i> Sin cambios pendientes';
    if(footer){
      footer.innerHTML=dirty
        ? '<i class="fas fa-circle-exclamation"></i> Hay cambios sin guardar.'
        : '<i class="fas fa-circle-info"></i> Los cambios de categorías se guardan juntos.';
    }
  }

  function rsConfigPrepararCentro(){
    rsConfigActualizarDependencias();
    rsConfigActivarTab('general',{silencioso:true});
    rsConfigEstadoBase=rsConfigCapturarEstado();
    rsConfigActualizarEstadoCambios();
  }

  $(document)
    .off('click.restConfigTabs','.rs-settings-nav-item[data-config-tab]')
    .on('click.restConfigTabs','.rs-settings-nav-item[data-config-tab]',function(e){
      e.preventDefault();
      e.stopPropagation();
      rsConfigActivarTab(this.dataset.configTab);
    });

  $('#config-buscar-ajuste')
    .off('input.restConfigSearch')
    .on('input.restConfigSearch',function(){rsConfigBuscar(this.value);});

  $('#config-limpiar-busqueda')
    .off('click.restConfigSearch')
    .on('click.restConfigSearch',function(e){
      e.preventDefault();
      const search=document.getElementById('config-buscar-ajuste');
      if(search){search.value='';search.focus();}
      rsConfigBuscar('');
    });

  $(document)
    .off('change.restConfigDirty input.restConfigDirty','#modal-configuracion-restaurante input,#modal-configuracion-restaurante select')
    .on('change.restConfigDirty input.restConfigDirty','#modal-configuracion-restaurante input,#modal-configuracion-restaurante select',function(){
      rsConfigActualizarDependencias();
      rsConfigActualizarEstadoCambios();
    });

  $('#config-usar-comandas').off('change.restCfgComandas').on('change.restCfgComandas',function(){
    const wrap=document.getElementById('config-grupos-operacion');
    const salida=document.getElementById('config-salida-comanda');
    if(wrap) wrap.style.display=this.checked?'':'none';
    if(salida) salida.style.display=this.checked?'':'none';
  });

  $('#config-solicitar-clave-gestion').off('change.restCfgClave').on('change.restCfgClave',function(){
    const estado=document.getElementById('config-seguridad-estado');
    if(estado){
      estado.innerHTML=this.checked
        ? '<i class="fas fa-shield-halved"></i> Protección activa'
        : '<i class="fas fa-unlock"></i> Sin clave adicional';
      estado.classList.toggle('is-off',!this.checked);
    }
  });

  $('#config-permitir-facturas-credito').off('change.restCfgCredito').on('change.restCfgCredito',function(){
    const estado=document.getElementById('config-credito-estado');
    if(estado){
      estado.innerHTML=this.checked
        ? '<i class="fas fa-credit-card"></i> Contado + Crédito'
        : '<i class="fas fa-money-bill-wave"></i> Solo contado';
      estado.classList.toggle('is-off',!this.checked);
    }
  });

  // Captura única y robusta para el ticket actual. Evita que handlers heredados del antiguo botón Imprimir lo bloqueen.
  if(!window.__REST_TICKET_CAPTURE_BOUND){
    window.__REST_TICKET_CAPTURE_BOUND=true;
    document.addEventListener('click',function(e){
      const btn=e.target&&e.target.closest?e.target.closest('#btn-imprimir'):null;
      if(!btn) return;
      e.preventDefault(); e.stopPropagation(); e.stopImmediatePropagation();
      abrirTicketComanda();
    },true);
  }

  // Atajos adicionales; mantiene los existentes y agrega los que realmente existen en esta versión.
  document.addEventListener('keydown',function(e){
    const mod=e.ctrlKey||e.metaKey; if(!mod||!e.altKey) return;
    const k=String(e.key||'').toLowerCase();
    if(k==='s'){e.preventDefault();document.getElementById('btn-guardar-cuenta')?.click();}
    if(k==='a'){e.preventDefault();document.getElementById('btn-cuentas-abiertas')?.click();}
  });

  // Estado dinámico de acciones cada vez que cambia la comanda.
  const _actualizarComandaUIOriginal=actualizarComandaUI;
  actualizarComandaUI=function(){ const r=_actualizarComandaUIOriginal.apply(this,arguments); updateAccionPrincipalUI(); return r; };

  const restPermObserver = new MutationObserver(function(){ aplicarPermisosRestauranteUI(); });
  ['mesas-container','productos-container','categorias-tabs'].forEach(function(id){ const el=document.getElementById(id); if(el) restPermObserver.observe(el,{childList:true,subtree:true}); });


});

/* ================================================================
   FIX — CENTRO DE CONFIGURACIÓN / PANTALLA DE COCINA
   La vista ya contiene los controles de Cocina/Dispositivos, pero
   esta integración no existía en el JS principal. Sin ella el bloque
   #config-dispositivos-cocina queda permanentemente en "Cargando…".
   Este bloque es autocontenido para no alterar el flujo POS existente.
   ================================================================ */
(function(){
  'use strict';

  function ready(fn){
    if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn, {once:true});
    else fn();
  }

  ready(function(){
    const devicesBox = document.getElementById('config-dispositivos-cocina');
    if(!devicesBox) return;

    const base = String(window.SERVERURL || (typeof SERVERURL !== 'undefined' ? SERVERURL : '/') || '/').replace(/\/?$/, '/');
    const endpoint = base + 'core/cocina/cocinaAccesoAdminAjax.php';
    const adminContext = String(window.REST_COCINA_ADMIN_CONTEXT || '');
    const REQUEST_TIMEOUT = 15000;
    let loadingDevices = false;
    let lastLoadAt = 0;
    let pairingDeviceInProgress = false;

    // Equipos ocultos SOLO EN ESTA VISTA/NAVEGADOR.
    // No se elimina ni modifica ningún registro en la base de datos.
    const HIDDEN_DEVICES_KEY = 'izzy_restaurante_cocina_dispositivos_ocultos';

    function getHiddenDevices(){
      try{
        const raw = JSON.parse(localStorage.getItem(HIDDEN_DEVICES_KEY) || '[]');
        return new Set((Array.isArray(raw) ? raw : []).map(v => String(v)));
      }catch(_){
        return new Set();
      }
    }

    function saveHiddenDevices(set){
      try{ localStorage.setItem(HIDDEN_DEVICES_KEY, JSON.stringify(Array.from(set))); }catch(_){}
    }

    function hideDeviceFromView(id){
      const hidden = getHiddenDevices();
      hidden.add(String(id));
      saveHiddenDevices(hidden);
    }

    function restoreHiddenDevices(){
      try{ localStorage.removeItem(HIDDEN_DEVICES_KEY); }catch(_){}
    }

    function esc(v){
      return String(v == null ? '' : v)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
        .replace(/"/g,'&quot;').replace(/'/g,'&#039;');
    }

    function notify(type,title,message){
      if(typeof window.showNotify === 'function'){
        window.showNotify(type,title,message);
        return;
      }
      if(typeof window.swal === 'function'){
        window.swal(title || '', message || '', type === 'error' ? 'error' : (type === 'success' ? 'success' : 'info'));
        return;
      }
      if(message) console[type === 'error' ? 'error' : 'log']('[Restaurante/Cocina]', message);
    }

    function setBusy(btn,busy,text){
      if(!btn) return;
      if(busy){
        if(!btn.dataset.rsKitchenHtml) btn.dataset.rsKitchenHtml = btn.innerHTML;
        btn.disabled = true;
        btn.setAttribute('aria-busy','true');
        if(text) btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> ' + esc(text);
      }else{
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
        if(btn.dataset.rsKitchenHtml){
          btn.innerHTML = btn.dataset.rsKitchenHtml;
          delete btn.dataset.rsKitchenHtml;
        }
      }
    }

    function responseOk(data){
      if(!data || typeof data !== 'object') return false;
      if(Object.prototype.hasOwnProperty.call(data,'status')) return !!data.status;
      if(Object.prototype.hasOwnProperty.call(data,'success')) return !!data.success;
      if(Object.prototype.hasOwnProperty.call(data,'ok')) return !!data.ok;
      return true;
    }

    function messageOf(data, fallback){
      return String((data && (data.message || data.mensaje || data.error)) || fallback || 'No se pudo completar la operación.');
    }

    function actionUnsupported(data){
      const m = messageOf(data,'').toLowerCase();
      return /acci[oó]n|action/.test(m) && /no (?:especificada|v[aá]lida|permitida|soportada|existe|encontrada)|desconocida|inv[aá]lida/.test(m);
    }

    async function postOnce(action,data){
      const payload = Object.assign({}, data || {});
      payload.action = action;
      // Se envían aliases del contexto para mantener compatibilidad con
      // versiones previas del endpoint sin tocar el backend existente.
      payload.admin_context = adminContext;
      payload.contexto_admin = adminContext;
      payload.contexto = adminContext;
      payload.context = adminContext;

      const body = new URLSearchParams();
      Object.keys(payload).forEach(function(k){
        const v = payload[k];
        if(v === undefined || v === null) return;
        if(Array.isArray(v)) v.forEach(function(x){ body.append(k + '[]', String(x)); });
        else body.append(k, String(v));
      });

      const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
      const timer = controller ? setTimeout(function(){ controller.abort(); }, REQUEST_TIMEOUT) : null;
      try{
        const res = await fetch(endpoint, {
          method:'POST',
          credentials:'same-origin',
          headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8','X-Requested-With':'XMLHttpRequest'},
          body:body.toString(),
          signal:controller ? controller.signal : undefined
        });
        if(res.status === 401){
          let auth = null;
          try{ auth = await res.clone().json(); }catch(_){}
          if(auth && auth.redirect) window.location.href = auth.redirect;
          throw new Error(messageOf(auth,'La sesión expiró.'));
        }
        const raw = await res.text();
        let json = null;
        try{ json = raw ? JSON.parse(raw) : {}; }
        catch(_){ throw new Error('La respuesta de Cocina no es JSON válido.'); }
        if(!res.ok) throw new Error(messageOf(json,'Error HTTP ' + res.status));
        return json;
      }catch(e){
        if(e && e.name === 'AbortError') throw new Error('La consulta de pantallas tardó demasiado tiempo.');
        throw e;
      }finally{
        if(timer) clearTimeout(timer);
      }
    }

    async function postCompat(actions,data){
      let last = null;
      for(let i=0;i<actions.length;i++){
        const d = await postOnce(actions[i],data);
        last = d;
        if(responseOk(d) || !actionUnsupported(d)) return d;
      }
      return last;
    }

    function arrayFrom(data,keys){
      if(Array.isArray(data)) return data;
      if(!data || typeof data !== 'object') return [];
      for(const k of keys){ if(Array.isArray(data[k])) return data[k]; }
      if(data.data && typeof data.data === 'object'){
        for(const k of keys){ if(Array.isArray(data.data[k])) return data.data[k]; }
      }
      return [];
    }

    function first(obj,keys,def){
      if(!obj || typeof obj !== 'object') return def;
      for(const k of keys){
        if(Object.prototype.hasOwnProperty.call(obj,k) && obj[k] !== null && obj[k] !== '') return obj[k];
      }
      return def;
    }

    function boolish(v,def){
      if(v === undefined || v === null || v === '') return !!def;
      if(typeof v === 'boolean') return v;
      const s = String(v).toLowerCase();
      return !['0','false','no','off','inactivo','revocado','disabled'].includes(s);
    }

    function formatDate(v){
      if(!v) return 'Sin conexión registrada';
      const raw = String(v);
      const d = new Date(raw.replace(' ','T'));
      if(Number.isNaN(d.getTime())) return raw;
      try{
        return d.toLocaleString('es-HN',{year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit'});
      }catch(_){ return raw; }
    }

    function deviceState(dev){
      const active = boolish(first(dev,['activo','active','estado_activo','habilitado'],1),true);
      if(!active) return {cls:'is-off',label:'Desvinculada',active:false};
      const last = first(dev,['ultima_conexion','ultimo_acceso','last_seen','last_connection','fecha_ultimo_acceso','fecha_actualizacion'],null);
      if(!last) return {cls:'is-idle',label:'Vinculada',active:true};
      const d = new Date(String(last).replace(' ','T'));
      if(!Number.isNaN(d.getTime()) && (Date.now()-d.getTime()) <= 5*60*1000) return {cls:'is-online',label:'En línea',active:true};
      return {cls:'is-idle',label:'Vinculada',active:true};
    }

    function renderDevices(list){
      if(!Array.isArray(list) || list.length === 0){
        devicesBox.innerHTML = '<div class="rs-kitchen-device-empty"><i class="fas fa-display"></i> No hay pantallas vinculadas todavía.</div>';
        return;
      }

      const hidden = getHiddenDevices();
      const visibles = [];
      let ocultos = 0;

      list.forEach(function(dev,index){
        const id = first(dev,['dispositivo_id','device_id','id','cocina_dispositivo_id','token_id'],index+1);
        const st = deviceState(dev);

        // Un equipo activo jamás se oculta. Solo se puede ocultar si ya está desvinculado.
        if(!st.active && hidden.has(String(id))){
          ocultos++;
          return;
        }
        visibles.push({dev,index,id,st});
      });

      let html = '';

      if(ocultos > 0){
        html += '<div class="rs-kitchen-hidden-toolbar" style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin:0 0 10px 0;padding:8px 10px;border:1px dashed #cbd5e1;border-radius:10px;background:#f8fafc;">' +
          '<small style="color:#64748b;"><i class="fas fa-eye-slash"></i> '+ocultos+' dispositivo'+(ocultos===1?' oculto':'s ocultos')+'</small>' +
          '<button type="button" class="btn btn-light btn-sm rs-kitchen-restore-hidden"><i class="fas fa-eye"></i> Mostrar ocultos</button>' +
        '</div>';
      }

      if(visibles.length === 0){
        html += '<div class="rs-kitchen-device-empty"><i class="fas fa-display"></i> No hay pantallas visibles en esta lista.</div>';
        devicesBox.innerHTML = html;
        return;
      }

      html += visibles.map(function(row){
        const dev = row.dev;
        const index = row.index;
        const id = row.id;
        const st = row.st;
        const name = first(dev,['nombre','nombre_dispositivo','device_name','alias'], 'Pantalla ' + (index+1));
        const last = first(dev,['ultima_conexion','ultimo_acceso','last_seen','last_connection','fecha_ultimo_acceso','fecha_actualizacion'],null);
        const agent = first(dev,['user_agent','navegador','device_info','descripcion'],'');

        return '<div class="rs-kitchen-device-card '+(st.cls==='is-off'?'is-off':'')+'" data-kitchen-device-id="'+esc(id)+'">' +
          '<div class="rs-kitchen-device-icon"><i class="fas fa-display"></i></div>' +
          '<div class="rs-kitchen-device-info">' +
            '<div class="rs-kitchen-device-title"><strong>'+esc(name)+'</strong><span class="rs-kitchen-device-status '+esc(st.cls)+'"><i class="fas fa-circle"></i> '+esc(st.label)+'</span></div>' +
            '<small><i class="fas fa-clock"></i> '+esc(formatDate(last))+'</small>' +
            (agent ? '<small title="'+esc(agent)+'"><i class="fas fa-globe"></i> '+esc(agent)+'</small>' : '') +
          '</div>' +
          (st.active
            ? '<div class="rs-kitchen-device-actions"><button type="button" class="btn btn-primary btn-sm rs-kitchen-test-device" data-device-id="'+esc(id)+'" data-device-name="'+esc(name)+'" title="Enviar prueba solo a esta pantalla"><i class="fas fa-paper-plane"></i> Probar</button><button type="button" class="btn btn-light btn-sm rs-kitchen-rename" data-device-id="'+esc(id)+'" data-device-name="'+esc(name)+'"><i class="fas fa-pen"></i> Renombrar</button><button type="button" class="btn btn-danger btn-sm rs-kitchen-unlink" data-device-id="'+esc(id)+'"><i class="fas fa-unlink"></i> Desvincular</button></div>'
            : '<div class="rs-kitchen-device-actions"><button type="button" class="btn btn-light btn-sm rs-kitchen-hide-device" data-device-id="'+esc(id)+'" title="Ocultar solo de esta vista; no borra el registro"><i class="fas fa-eye-slash"></i> Ocultar</button></div>') +
        '</div>';
      }).join('');

      devicesBox.innerHTML = html;
    }

    function ensureDevicesTestButton(){
      const refreshBtn = document.getElementById('btn-refrescar-dispositivos-cocina');
      if(!refreshBtn || document.getElementById('btn-probar-pantalla-cocina-dispositivos')) return;
      const actions = refreshBtn.parentElement;
      if(!actions) return;
      actions.classList.add('rs-kitchen-devices-head-actions');
      const testBtn = document.createElement('button');
      testBtn.type = 'button';
      testBtn.id = 'btn-probar-pantalla-cocina-dispositivos';
      testBtn.className = 'btn btn-primary btn-sm';
      testBtn.innerHTML = '<i class="fas fa-paper-plane"></i> Enviar prueba';
      testBtn.setAttribute('title','Enviar una prueba a las pantallas vinculadas');
      actions.insertBefore(testBtn,refreshBtn);
    }

    async function loadDevices(force){
      ensureDevicesTestButton();
      if(loadingDevices) return;
      if(!force && Date.now()-lastLoadAt < 1500) return;
      loadingDevices = true;
      devicesBox.setAttribute('aria-busy','true');
      devicesBox.innerHTML = '<div class="rs-kitchen-device-empty"><i class="fas fa-spinner fa-spin"></i> Cargando pantallas…</div>';
      try{
        if(!adminContext) throw new Error('No se pudo generar el contexto administrativo de Cocina. Recargue la página e intente de nuevo.');
        const d = await postCompat(['listar','listar_dispositivos','listarDispositivos','dispositivos','listDevices'],{});
        if(!responseOk(d)) throw new Error(messageOf(d,'No se pudieron cargar las pantallas vinculadas.'));
        renderDevices(arrayFrom(d,['dispositivos','devices','pantallas','items']));
        lastLoadAt = Date.now();
      }catch(e){
        devicesBox.innerHTML = '<div class="rs-kitchen-device-empty is-error"><i class="fas fa-triangle-exclamation"></i> '+esc(e.message || 'No se pudieron cargar las pantallas.')+'</div>';
        console.error('[Restaurante][Cocina] cargar dispositivos:',e);
      }finally{
        loadingDevices = false;
        devicesBox.removeAttribute('aria-busy');
      }
    }

    function setKitchenStatus(active){
      const sw = document.getElementById('config-pantalla-cocina-activa');
      const badge = document.getElementById('config-cocina-estado');
      if(sw) sw.checked = !!active;
      if(badge){
        badge.classList.toggle('is-on',!!active);
        badge.classList.toggle('is-off',!active);
        badge.innerHTML = active ? '<i class="fas fa-circle"></i> Activa' : '<i class="fas fa-circle"></i> Inactiva';
      }
    }

    async function loadKitchenState(){
      try{
        if(!adminContext) return;
        const d = await postCompat(['load'],{});
        if(!responseOk(d)) return;
        const source = d.config || d.data || d;
        const active = boolish(first(source,['pantalla_cocina_activa','activo','active','habilitado'],false),false);
        setKitchenStatus(active);
      }catch(e){ console.warn('[Restaurante][Cocina] estado:',e.message); }
    }

    async function pairDevice(btn){
      if(pairingDeviceInProgress) return;

      const input = document.getElementById('config-codigo-vinculacion-cocina');
      const nameInput = document.getElementById('config-nombre-dispositivo-cocina');
      const code = String(input ? input.value : '').replace(/\D/g,'').slice(0,6);
      const name = String(nameInput ? nameInput.value : '').trim();

      if(code.length !== 6){
        notify('info','Vincular TV','Escriba los 6 dígitos que muestra la pantalla.');
        if(input) input.focus();
        return;
      }

      pairingDeviceInProgress = true;
      setBusy(btn,true,'Vinculando…');

      try{
        // cocinaAccesoAdminAjax.php acepta exactamente "vincularDispositivo"
        // y recibe el código en "codigo". No enviamos acciones alternativas
        // que puedan generar 403 ni modificamos el código mostrado por la TV.
        const d = await postOnce('vincularDispositivo',{
          codigo:code,
          nombre:name
        });

        if(!responseOk(d)) throw new Error(messageOf(d,'No se pudo vincular la pantalla.'));

        if(input) input.value='';
        if(nameInput) nameInput.value='';

        notify('success','Pantalla de Cocina',messageOf(d,'Pantalla vinculada correctamente.'));
        renderDevices(arrayFrom(d,['dispositivos','devices','pantallas','items']));
        lastLoadAt = Date.now();
      }catch(e){
        notify('error','Pantalla de Cocina',e.message || 'No se pudo vincular la pantalla.');
      }finally{
        pairingDeviceInProgress = false;
        setBusy(btn,false);
      }
    }

    async function renameDevice(btn,id,currentName){
      if(!id) return;
      const current = String(currentName || '').trim();
      const run = async function(name){
        name = String(name || '').trim();
        if(!name){ notify('info','Renombrar pantalla','Escriba un nombre para la pantalla.'); return; }
        setBusy(btn,true,'Guardando…');
        try{
          const d = await postCompat(['renombrarPantalla'],{dispositivo_id:id,device_id:id,id:id,nombre:name});
          if(!responseOk(d)) throw new Error(messageOf(d,'No se pudo renombrar la pantalla.'));
          notify('success','Pantalla de Cocina',messageOf(d,'Nombre de la pantalla actualizado.'));
          renderDevices(arrayFrom(d,['dispositivos','devices','pantallas','items']));
          lastLoadAt = Date.now();
        }catch(e){ notify('error','Pantalla de Cocina',e.message || 'No se pudo renombrar la pantalla.'); }
        finally{ setBusy(btn,false); }
      };
      if(typeof window.swal === 'function'){
        window.swal({title:'Renombrar pantalla',text:'Escriba el nombre que desea mostrar para este dispositivo.',content:{element:'input',attributes:{value:current,placeholder:'Ej. Cocina principal',maxlength:'100',autocomplete:'off'}},buttons:['Cancelar','Guardar']}).then(function(value){ if(value !== null) run(value); });
      }
    }

    async function unlinkDevice(btn,id){
      if(!id) return;
      const run = async function(){
        setBusy(btn,true,'Desvinculando…');
        try{
          const d = await postCompat(['desvincularDispositivo'],{
            dispositivo_id:id, device_id:id, id:id
          });
          if(!responseOk(d)) throw new Error(messageOf(d,'No se pudo desvincular la pantalla.'));
          notify('success','Pantalla de Cocina',messageOf(d,'Pantalla desvinculada.'));
          await loadDevices(true);
        }catch(e){ notify('error','Pantalla de Cocina',e.message || 'No se pudo desvincular la pantalla.'); }
        finally{ setBusy(btn,false); }
      };
      if(typeof window.swal === 'function'){
        window.swal({title:'Desvincular pantalla',text:'Este equipo perderá el acceso a Cocina. Las demás pantallas no se verán afectadas.',icon:'warning',buttons:['Cancelar','Desvincular'],dangerMode:true}).then(function(ok){ if(ok) run(); });
      }else if(window.confirm('¿Desvincular esta pantalla de Cocina?')) run();
    }

    async function testScreens(btn,deviceId,deviceName){
      const targetId = String(deviceId || '').trim();
      const targetName = String(deviceName || '').trim();
      setBusy(btn,true,'Enviando…');
      try{
        const payload = targetId ? {dispositivo_id:targetId} : {};
        const d = await postCompat(['enviarPrueba'],payload);
        if(!responseOk(d)) throw new Error(messageOf(d,'No se pudo enviar la prueba.'));
        const fallback = targetId
          ? 'Prueba enviada únicamente a '+(targetName || 'la pantalla seleccionada')+'.'
          : 'Prueba enviada a todas las pantallas vinculadas.';
        notify('success','Pantalla de Cocina',messageOf(d,fallback));
      }catch(e){ notify('error','Pantalla de Cocina',e.message || 'No se pudo enviar la prueba.'); }
      finally{ setBusy(btn,false); }
    }

    async function regenerateAccess(btn){
      const run = async function(){
        setBusy(btn,true,'Regenerando…');
        try{
          const d = await postCompat(['regenerar'],{});
          if(!responseOk(d)) throw new Error(messageOf(d,'No se pudo regenerar el acceso.'));
          notify('success','Pantalla de Cocina',messageOf(d,'Acceso regenerado. Las pantallas deberán vincularse nuevamente.'));
          await Promise.allSettled([loadDevices(true),loadKitchenState()]);
        }catch(e){ notify('error','Pantalla de Cocina',e.message || 'No se pudo regenerar el acceso.'); }
        finally{ setBusy(btn,false); }
      };
      if(typeof window.swal === 'function'){
        window.swal({title:'Regenerar acceso de Cocina',text:'Se invalidará el acceso de todas las pantallas vinculadas.',icon:'warning',buttons:['Cancelar','Regenerar'],dangerMode:true}).then(function(ok){ if(ok) run(); });
      }else if(window.confirm('¿Regenerar el acceso y desvincular todas las pantallas?')) run();
    }

    async function toggleKitchen(sw){
      const desired = !!sw.checked;
      const old = !desired;
      sw.disabled = true;
      try{
        const d = await postCompat(['guardar'],{
          activo:desired ? 1 : 0,
          active:desired ? 1 : 0,
          pantalla_cocina_activa:desired ? 1 : 0
        });
        if(!responseOk(d)) throw new Error(messageOf(d,'No se pudo cambiar el estado de Pantalla de Cocina.'));
        setKitchenStatus(desired);
      }catch(e){
        sw.checked = old;
        setKitchenStatus(old);
        notify('error','Pantalla de Cocina',e.message || 'No se pudo cambiar el estado.');
      }finally{ sw.disabled = false; }
    }

    async function copyInput(id){
      const el = document.getElementById(id);
      if(!el) return;
      const value = String(el.value || '').trim();
      if(!value) return;
      try{
        if(navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(value);
        else { el.focus(); el.select(); document.execCommand('copy'); }
        notify('success','Copiado','Dirección copiada al portapapeles.');
      }catch(_){ notify('info','Copiar','Seleccione la dirección y cópiela manualmente.'); }
    }

    // Dirección corta de Cocina: la vista no necesita esperar AJAX para mostrarla.
    ['config-enlace-tv-cocina','config-url-cocina-seguridad','config-enlace-cocina'].forEach(function(id){
      const el = document.getElementById(id);
      if(el && !String(el.value || '').trim()) el.value = base + 'cocina/';
    });

    document.addEventListener('input',function(e){
      if(e.target && e.target.id === 'config-codigo-vinculacion-cocina'){
        const digits = String(e.target.value || '').replace(/\D/g,'').slice(0,6);
        e.target.value = digits.length > 3 ? digits.slice(0,3)+' '+digits.slice(3) : digits;
      }
    });

    document.addEventListener('click',function(e){
      const refresh = e.target.closest && e.target.closest('#btn-refrescar-dispositivos-cocina');
      if(refresh){ e.preventDefault(); loadDevices(true); return; }

      const pair = e.target.closest && e.target.closest('#btn-vincular-tv-cocina');
      if(pair){ e.preventDefault(); pairDevice(pair); return; }

      const rename = e.target.closest && e.target.closest('.rs-kitchen-rename');
      if(rename){ e.preventDefault(); renameDevice(rename,String(rename.dataset.deviceId || ''),String(rename.dataset.deviceName || '')); return; }

      const unlink = e.target.closest && e.target.closest('.rs-kitchen-unlink');
      if(unlink){ e.preventDefault(); unlinkDevice(unlink,String(unlink.dataset.deviceId || '')); return; }

      const hideDevice = e.target.closest && e.target.closest('.rs-kitchen-hide-device');
      if(hideDevice){
        e.preventDefault();
        const id = String(hideDevice.dataset.deviceId || '');
        if(id){
          hideDeviceFromView(id);
          loadDevices(true);
        }
        return;
      }

      const restoreHidden = e.target.closest && e.target.closest('.rs-kitchen-restore-hidden');
      if(restoreHidden){
        e.preventDefault();
        restoreHiddenDevices();
        loadDevices(true);
        return;
      }

      const testDevice = e.target.closest && e.target.closest('.rs-kitchen-test-device');
      if(testDevice){ e.preventDefault(); testScreens(testDevice,String(testDevice.dataset.deviceId || ''),String(testDevice.dataset.deviceName || '')); return; }

      const test = e.target.closest && e.target.closest('#btn-probar-pantalla-cocina, #btn-probar-pantalla-cocina-dispositivos');
      if(test){ e.preventDefault(); testScreens(test); return; }

      const regen = e.target.closest && e.target.closest('#btn-regenerar-enlace-cocina');
      if(regen){ e.preventDefault(); regenerateAccess(regen); return; }

      const copyTv = e.target.closest && e.target.closest('#btn-copiar-url-tv-cocina');
      if(copyTv){ e.preventDefault(); copyInput('config-enlace-tv-cocina'); return; }

      const copySec = e.target.closest && e.target.closest('#btn-copiar-url-seguridad-cocina');
      if(copySec){ e.preventDefault(); copyInput('config-url-cocina-seguridad'); return; }

      const nav = e.target.closest && e.target.closest('.rs-settings-nav-item[data-config-tab]');
      if(nav){
        const tab = String(nav.getAttribute('data-config-tab') || '');
        if(tab === 'dispositivos') setTimeout(function(){ loadDevices(true); },0);
        if(tab === 'cocina') setTimeout(function(){ loadKitchenState(); },0);
      }
    });

    const sw = document.getElementById('config-pantalla-cocina-activa');
    if(sw) sw.addEventListener('change',function(){ toggleKitchen(sw); });

    ensureDevicesTestButton();

    // Si el panel de Dispositivos se activa por búsqueda/navegación interna,
    // también se carga. Esto evita depender del orden de otros handlers.
    const panelDevices = document.querySelector('.rs-settings-panel[data-config-panel="dispositivos"]');
    if(panelDevices && typeof MutationObserver !== 'undefined'){
      new MutationObserver(function(){
        if(panelDevices.classList.contains('is-active')) loadDevices(false);
      }).observe(panelDevices,{attributes:true,attributeFilter:['class']});
    }

    // Al abrir el Centro de configuración precargamos estado y dispositivos.
    const modalCfg = document.getElementById('modal-configuracion-restaurante');
    if(modalCfg && typeof MutationObserver !== 'undefined'){
      new MutationObserver(function(){
        if(modalCfg.classList.contains('show')){
          loadKitchenState();
          loadDevices(false);
        }
      }).observe(modalCfg,{attributes:true,attributeFilter:['style','class']});
    }
  });
})();
