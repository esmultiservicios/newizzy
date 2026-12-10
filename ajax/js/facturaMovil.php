<?php if (empty($izzyScriptExterno)) echo '<script>'; ?>
// facturaMovil.js
// =======================================
// VISTA: Facturación Móvil
// =======================================

$(() => {
  // ===============================
  // VARIABLES GLOBALES
  // ===============================
  let productosAgregados = [];        // Array para almacenar productos agregados a la factura
  let currentFacturaId = null;        // ID de la factura actual en proceso
  let borradorFacturaId = 0;
  let contenidoBorrador = '';
  let operacionFactura = null;
  let escrituraFacturaEnCurso = false;
  let secuenciaFactura = null;        // Secuencia de facturación del SAR
  let facturasDisponibles = 0;        // Número de facturas disponibles del SAR
  let lastState = null;               // Último estado del contador de facturas (para no repintar)
  let lastFacturasCount = null;       // Último conteo de facturas (para no repintar)
  let currentProductPrice = 0;        // Precio del producto actual seleccionado (para modal descuento)
  let cajaAbierta = false;            // Estado de la caja (abierta/cerrada)
  let aperturaInfo = null;            // Información de apertura de caja
  let configProformaActiva = false;   // Config: permite mostrar proforma
  let configProformaAplicaISV = false;
  let configProformaRebajarInventario = false; // Config: marcar por defecto rebajar inventario en proforma
  let currentProductPriceIndex = null; // Índice actual para editar precio
  let cacheISVFacturaMovil = {};
  let consultaCajaFacturaMovil = null; // Evita solicitudes de caja superpuestas

  // Formateador de números para montos en lempiras
  const formatter = new Intl.NumberFormat('es-HN', {
    style: 'decimal',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });

  // ===============================
  // ISV DINÁMICO - FACTURA MÓVIL
  // ===============================

  function normalizarNumeroISVFacturaMovil(valor) {
    valor = String(valor || '0')
      .replace(/L/g, '')
      .replace(/\s/g, '')
      .replace(/[^\d.,-]/g, '');

    if (valor === '') {
      return 0;
    }

    if (valor.includes(',') && valor.includes('.')) {
      valor = valor.replace(/,/g, '');
    } else if (valor.includes(',') && !valor.includes('.')) {
      valor = valor.replace(/,/g, '.');
    }

    const numero = parseFloat(valor);

    return isNaN(numero) ? 0 : numero;
  }

  function fetchISVFacturaMovilSync(isv_id) {
    isv_id = parseInt(isv_id, 10);

    if (!isv_id || isv_id <= 0) {
      return $.Deferred().resolve(0).promise();
    }

    if (cacheISVFacturaMovil[isv_id] !== undefined) {
      return $.Deferred().resolve(cacheISVFacturaMovil[isv_id]).promise();
    }

    return $.ajax({
      type: 'POST',
      url: '<?php echo SERVERURL;?>core/getISV.php',
      data: {
        isv_id: isv_id
      },
      dataType: 'json',
    }).then(function(response) {
        let porcentaje = 0;
        if (response && response.success === true && response.valor !== undefined) {
          porcentaje = normalizarNumeroISVFacturaMovil(response.valor);
        } else if (response && response.valor !== undefined) {
          porcentaje = normalizarNumeroISVFacturaMovil(response.valor);
        } else if (response && response.porcentaje !== undefined) {
          porcentaje = normalizarNumeroISVFacturaMovil(response.porcentaje);
        } else if (response && response.isv !== undefined) {
          porcentaje = normalizarNumeroISVFacturaMovil(response.isv);
        } else if ($.isArray(response) && response.length > 0) {
          porcentaje = normalizarNumeroISVFacturaMovil(response[0]);
        } else if (typeof response === 'number' || typeof response === 'string') {
          porcentaje = normalizarNumeroISVFacturaMovil(response);
        }

        const activo = Number(response?.activar ?? 1) === 1 ? porcentaje : 0;
        cacheISVFacturaMovil[isv_id] = activo;
        return activo;
      }, function(xhr) {
        console.log(xhr.responseText);
        cacheISVFacturaMovil[isv_id] = 0;
        return 0;
    });
  }

  function getTextoISVFacturaMovil(isv_id) {
    return fetchISVFacturaMovilSync(isv_id).then(function(porcentaje) {
      return izzyEtiquetaISV(porcentaje);
    });
  }

  function actualizarLabelsISVFacturaMovil() {
    return $.when(getTextoISVFacturaMovil(1), getTextoISVFacturaMovil(2))
      .done(function(textoISV1, textoISV2) {
        $('#label-isv-15').text(textoISV1 + ':');
        $('#label-isv-18').text(textoISV2 + ':');
        $('#label-preview-isv15').text(textoISV1);
        $('#label-preview-isv18').text(textoISV2);
      });
  }

  function recargarLabelsISVFacturaMovil() {
    cacheISVFacturaMovil = {};
    actualizarLabelsISVFacturaMovil();
  }

  function asegurarPreviewPrecioMovil() {
    var $preview = $('#precio-total-preview');

    if ($preview.length && $preview.is('input')) {
      $preview.replaceWith(
        '<div id="precio-total-preview" class="alert alert-light border mb-0" style="line-height:1.6;">' +
          '<div class="d-flex justify-content-between"><span>Subtotal</span><strong id="preview-subtotal">L. 0.00</strong></div>' +
          '<div class="d-flex justify-content-between"><span id="label-preview-isv15">ISV</span><strong id="preview-isv15">L. 0.00</strong></div>' +
          '<div class="d-flex justify-content-between"><span id="label-preview-isv18">ISV</span><strong id="preview-isv18">L. 0.00</strong></div>' +
          '<hr class="my-2">' +
          '<div class="d-flex justify-content-between font-weight-bold"><span>Total</span><strong id="preview-total">L. 0.00</strong></div>' +
        '</div>'
      );
    } else if (!$preview.length) {
      // Si por alguna razón no existe el contenedor, no se rompe el JS.
      return;
    } else if (!$('#preview-subtotal').length) {
      $preview.html(
        '<div class="d-flex justify-content-between"><span>Subtotal</span><strong id="preview-subtotal">L. 0.00</strong></div>' +
        '<div class="d-flex justify-content-between"><span id="label-preview-isv15">ISV</span><strong id="preview-isv15">L. 0.00</strong></div>' +
        '<div class="d-flex justify-content-between"><span id="label-preview-isv18">ISV</span><strong id="preview-isv18">L. 0.00</strong></div>' +
        '<hr class="my-2">' +
        '<div class="d-flex justify-content-between font-weight-bold"><span>Total</span><strong id="preview-total">L. 0.00</strong></div>'
      );
    }

    actualizarLabelsISVFacturaMovil();
  }

  // ===============================
  // 1. CARGAR DATOS INICIALES
  // ===============================
  cargarClientes();                   // Cargar lista de clientes
  cargarVendedores();                 // Cargar lista de vendedores
  cargarProductos();                  // Cargar lista de productos (con ISV desde PHP)
  actualizarLabelsISVFacturaMovil();
  obtenerSecuenciaFactura();          // Obtener secuencia de facturación
  getTotalFacturasDisponibles();      // Obtener facturas disponibles del SAR
  verificarAperturaCaja();            // Verificar estado de la caja
  cargarConfiguracionFacturaMovil();  // Configuración: Proforma activa/inactiva
  getCajero();                        // Tu método global (no tocar)

  // ===============================
  // 2. EVENTOS PRINCIPALES
  // ===============================
  $('#agregar-producto').click(agregarProducto);
  $('#fm-nuevo-producto').on('click', () => modal_productos());
  $('#fm-editar-producto').on('click', () => {
    const id = Number($('#producto-select').val());
    if (Number.isSafeInteger(id) && id > 0) productosEditar({productos_id: id});
  });
  $('#producto-select').on('change.productoMovil', actualizarAccionEditarProducto);
  if (document.getElementById('fm-nuevo-producto')) {
    document.addEventListener('izzy:producto-guardado', cargarProductos);
  }

  function actualizarAccionEditarProducto() {
    const id = Number($('#producto-select').val());
    $('#fm-editar-producto').prop('disabled', !Number.isSafeInteger(id) || id <= 0);
  }
  $('#procesar-factura-top, #procesar-factura-bottom').click(procesarFactura);
  $('#guardar-borrador-movil').click(e => procesarFactura(e,true));
  $('#cancelar-factura-top, #cancelar-factura-bottom').click(cancelarFactura);
  $('#efectivo-pago, #transferencia-pago, #tarjeta-pago').on('input', calcularCambio);
  $('#registrar-pago').click(registrarPago);
  $('#guardar-descuento').click(guardarDescuento);
  $('#guardar-precio').click(guardarPrecio);
  $('#nuevo-descuento-monto').on('input', actualizarDescuentoDesdeMonto);
  $('#nuevo-descuento-porcentaje').on('input', actualizarDescuentoDesdePorcentaje);
  $('#nuevo-precio-producto').on('input', actualizarVistaNuevoPrecio);

  // Cuando selecciona Contado o Crédito, automáticamente se desactiva Proforma
  $('input[name="tipo-factura"]').on('change', function () {
    if ($(this).is(':checked')) {
      $('#proforma').prop('checked', false);
    }
    actualizarOpcionesProforma();
    actualizarListaProductos();
    calcularTotales();
  });

  // Cuando marca Proforma, se desmarcan Contado y Crédito
  $('#proforma').on('change', function () {
    if ($(this).is(':checked')) {
      $('input[name="tipo-factura"]').prop('checked', false);

      // Cuando se activa Proforma, aplicar la configuración por defecto:
      // si en config está activo "Rebajar Inventario Proforma", queda chequeado.
      aplicarConfigRebajarInventarioProforma();
    } else {
      $('#contado').prop('checked', true);
      $('#proforma-bajar-inventario').prop('checked', false);
      actualizarVisualRebajarInventarioProforma();
    }

    actualizarOpcionesProforma();
    actualizarListaProductos();
    calcularTotales();
  });

  $('#proforma-bajar-inventario').on('change', function () {
    actualizarVisualRebajarInventarioProforma();
  });

  // Búsqueda por código de barras
  $('#codigo-barra').on('change keyup paste', function () {
    const codigo = $(this).val().trim();
    if (codigo.length > 3) buscarProductoPorCodigo(codigo);
  });

  // Apertura/Cierre de caja
  $(document).on('click', '#btn-apertura-caja', function () {
    var mode = $(this).data('mode');
    if (mode === 'abrir') {
      formAperturaBill();
    } else {
      formCierreBill();
    }
  });

  // Cuando se cierra el modal de apertura/cierre
  $('#modal_apertura_caja').on('hidden.bs.modal', function () {
    verificarAperturaCaja();
  });


  // ===============================
  // 2.1 CONFIGURACIÓN DE FACTURACIÓN MÓVIL
  // ===============================
  function cargarConfiguracionFacturaMovil() {
    $.ajax({
      url: '<?php echo SERVERURL;?>core/facturas/facturaMovil.php?getConfigFacturaMovil=1',
      type: 'GET',
      dataType: 'json',
      success: function (resp) {
        configProformaActiva = !!(resp && Number(resp.proforma_activa) === 1);
        configProformaAplicaISV = resp?.proforma_aplica_isv === true;
        configProformaRebajarInventario = !!(resp && Number(resp.proforma_rebajar_inventario) === 1);

        if (configProformaActiva) {
          $('#tipo-proforma-wrapper').removeClass('d-none').show();

          // Si Proforma está activa en config, inicia como Proforma por defecto.
          // Por eso se desmarcan Contado y Crédito.
          $('input[name="tipo-factura"]').prop('checked', false);

          $('#proforma')
            .prop('disabled', !cajaAbierta)
            .prop('checked', true);

          // Nuevo: marcar por defecto rebajar inventario si la configuración está activa.
          aplicarConfigRebajarInventarioProforma();
        } else {
          $('#proforma').prop('checked', false).prop('disabled', true);
          $('#tipo-proforma-wrapper').addClass('d-none').hide();
          $('#proforma-opciones').addClass('d-none').hide();
          $('#proforma-bajar-inventario').prop('checked', false).prop('disabled', true);

          $('#contado').prop('checked', true);
          actualizarVisualRebajarInventarioProforma();
        }

        actualizarOpcionesProforma();
        if (productosAgregados.length) {
          actualizarListaProductos();
          calcularTotales();
        }
      },
      error: function () {
        configProformaActiva = false;
        configProformaAplicaISV = false;
        configProformaRebajarInventario = false;

        $('#proforma').prop('checked', false).prop('disabled', true);
        $('#tipo-proforma-wrapper').addClass('d-none').hide();
        $('#proforma-opciones').addClass('d-none').hide();
        $('#proforma-bajar-inventario').prop('checked', false).prop('disabled', true);

        $('#contado').prop('checked', true);
        actualizarVisualRebajarInventarioProforma();

        actualizarOpcionesProforma();
      }
    });
  }

  function aplicarConfigRebajarInventarioProforma() {
    const esProforma = configProformaActiva && $('#proforma').is(':checked');

    if (!esProforma) {
      $('#proforma-bajar-inventario').prop('checked', false);
      actualizarVisualRebajarInventarioProforma();
      return;
    }

    $('#proforma-bajar-inventario')
      .prop('checked', configProformaRebajarInventario === true)
      .prop('disabled', !cajaAbierta);

    actualizarVisualRebajarInventarioProforma();
  }

  function actualizarVisualRebajarInventarioProforma() {
    const activo = $('#proforma-bajar-inventario').is(':checked');

    $('#proforma-bajar-inventario').val(activo ? 1 : 0);

    // Por si en tu HTML existe un label/badge para mostrar Sí/No.
    $('#label-proforma-bajar-inventario, #label_bajar_inventario_proforma')
      .toggleClass('badge-success text-white', activo)
      .toggleClass('badge-light', !activo)
      .html(activo ? 'Sí' : 'No');
  }

  function actualizarOpcionesProforma() {
    const esProforma = configProformaActiva && $('#proforma').is(':checked');

    if (configProformaActiva) {
      $('#tipo-proforma-wrapper').removeClass('d-none').show();
      $('#proforma').prop('disabled', !cajaAbierta);
    } else {
      $('#tipo-proforma-wrapper').addClass('d-none').hide();
      $('#proforma').prop('checked', false).prop('disabled', true);
      $('#proforma-opciones').addClass('d-none').hide();
      $('#proforma-bajar-inventario').prop('checked', false).prop('disabled', true);
      actualizarVisualRebajarInventarioProforma();

      if (!$('input[name="tipo-factura"]:checked').length) {
        $('#contado').prop('checked', true);
      }
    }

    if (esProforma) {
      // Proforma y factura normal son excluyentes.
      // Si Proforma está activa, ningún radio Contado/Crédito debe quedar seleccionado.
      $('input[name="tipo-factura"]').prop('checked', false);

      $('#proforma-opciones').removeClass('d-none').show();
      $('#proforma-bajar-inventario').prop('disabled', !cajaAbierta);
      actualizarVisualRebajarInventarioProforma();

      $('#procesar-factura-top, #procesar-factura-bottom')
        .html('<i class="fas fa-file-invoice mr-1"></i> Registrar Proforma');
    } else {
      $('#proforma-opciones').addClass('d-none').hide();
      $('#proforma-bajar-inventario').prop('checked', false).prop('disabled', true);
      actualizarVisualRebajarInventarioProforma();

      // Si no es proforma, debe quedar una factura normal seleccionada.
      if (!$('input[name="tipo-factura"]:checked').length) {
        $('#contado').prop('checked', true);
      }

      if (cajaAbierta) {
        $('#procesar-factura-top, #procesar-factura-bottom')
          .html('<i class="fas fa-save mr-1"></i> Registrar Factura');
      }
    }
  }

  // ===============================
  // 3. FUNCIONES DE CAJA
  // ===============================

  /**
   * Consulta el estado de apertura de caja del usuario
   * @returns {number} 1 = caja abierta, 2 = caja cerrada
   */
  function getConsultarAperturaCaja() {
    var url = '<?php echo SERVERURL; ?>core/getAperturaCajaUsuario.php';

    if (consultaCajaFacturaMovil) {
      return consultaCajaFacturaMovil;
    }

    consultaCajaFacturaMovil = $.ajax({
      type: 'POST',
      url: url
    }).then(function (registro) {
        try {
          var valores = JSON.parse(registro);
          return Number(valores[0]) || 2;
        } catch (e) {
          console.error("Error parsing apertura caja response:", e);
          return 2;
        }
      }, function () {
        console.error("Error en AJAX getAperturaCajaUsuario");
        return 2;
    }).always(function() {
      consultaCajaFacturaMovil = null;
    });

    return consultaCajaFacturaMovil;
  }

  /**
   * Verifica y actualiza el estado de la caja
   */
  function verificarAperturaCaja() {
    return getConsultarAperturaCaja().done(function(estado) {
    cajaAbierta = (Number(estado) === 1);

    // Actualizar botón de apertura/cierre
    var $btn = $('#btn-apertura-caja');
    if ($btn.length) {
      izzyEstadoAccion($btn[0],true,true);
      if (cajaAbierta) {
        $btn.removeClass('btn-primary').addClass('btn-warning')
          .html('<i class="fas fa-lock mr-1"></i> Cerrar Caja')
          .data('mode', 'cerrar');
      } else {
        $btn.removeClass('btn-warning').addClass('btn-primary')
          .html('<i class="fas fa-lock-open mr-1"></i> Aperturar Caja')
          .data('mode', 'abrir');
      }
    }

    // Habilitar/Deshabilitar UI
    toggleUIForCajaAbierta(cajaAbierta);

    // Actualizar contador SAR
    getTotalFacturasDisponibles();

    // Mantener estado visual correcto
    actualizarOpcionesProforma();
    });
  }

  /**
   * Habilita/deshabilita la UI según el estado de la caja
   * @param {boolean} abierta
   */
  function toggleUIForCajaAbierta(abierta) {
    var disable = !abierta;

    $('#agregar-producto').prop('disabled', disable);
    $('#procesar-factura-top, #procesar-factura-bottom').prop('disabled', disable);
    $('#guardar-borrador-movil').prop('disabled', disable || escrituraFacturaEnCurso);
    $('#cancelar-factura-top, #cancelar-factura-bottom').prop('disabled', !cajaAbierta);

    $('#cliente-select, #vendedor-select, #producto-select, #cantidad, #descuento, #codigo-barra, #notas')
      .prop('disabled', disable);

    if (configProformaActiva) {
      $('#proforma').prop('disabled', disable);
      $('#proforma-bajar-inventario').prop('disabled', disable || !$('#proforma').is(':checked'));
      actualizarVisualRebajarInventarioProforma();
    } else {
      $('#proforma').prop('checked', false).prop('disabled', true);
      $('#proforma-bajar-inventario').prop('checked', false).prop('disabled', true);
    }

    // Refrescar selects bootstrap-select
    if ($('#cliente-select').hasClass('selectpicker')) $('#cliente-select').selectpicker('refresh');
    if ($('#vendedor-select').hasClass('selectpicker')) $('#vendedor-select').selectpicker('refresh');
    if ($('#producto-select').hasClass('selectpicker')) $('#producto-select').selectpicker('refresh');

    // Botones de procesar
    if (disable) {
      $('#procesar-factura-top, #procesar-factura-bottom')
        .removeClass('btn-success')
        .addClass('btn-outline-danger')
        .html('<i class="fas fa-ban mr-1"></i> No disponible (Caja cerrada)');
    } else {
      $('#procesar-factura-top, #procesar-factura-bottom')
        .removeClass('btn-outline-danger')
        .addClass('btn-success');

      if (configProformaActiva && $('#proforma').is(':checked')) {
        $('#procesar-factura-top, #procesar-factura-bottom')
          .html('<i class="fas fa-file-invoice mr-1"></i> Registrar Proforma');
      } else {
        $('#procesar-factura-top, #procesar-factura-bottom')
          .html('<i class="fas fa-save mr-1"></i> Registrar Factura');
      }
    }
  }

  /**
   * Muestra el modal para aperturar caja
   */
  function formAperturaBill() {
    $('#formAperturaCaja #proceso_aperturaCaja').val("Aperturar Caja");
    $('#open_caja').show();
    $('#close_caja').hide();
    $('#formAperturaCaja #monto_apertura_grupo').show();

    $('#formAperturaCaja').attr({ 'data-form': 'save' });
    $('#formAperturaCaja').attr({ 'action': '<?php echo SERVERURL; ?>ajax/addAperturaCajaAjax.php' });

    $('#modal_apertura_caja').modal({
      show: true,
      keyboard: false,
      backdrop: 'static'
    });
  }

  /**
   * Muestra el modal para cerrar caja
   */
  function formCierreBill() {
    $('#formAperturaCaja #proceso_aperturaCaja').val("Cerrar Caja");
    $('#open_caja').hide();
    $('#close_caja').show();
    $('#formAperturaCaja #monto_apertura_grupo').hide();

    $('#formAperturaCaja').attr({ 'data-form': 'save' });
    $('#formAperturaCaja').attr({ 'action': '<?php echo SERVERURL; ?>ajax/addCierreCajaFacturasAjax.php' });

    $('#modal_apertura_caja').modal({
      show: true,
      keyboard: false,
      backdrop: 'static'
    });
  }

  // ===============================
  // 4. FACTURAS DISPONIBLES (CONTADOR)
  // ===============================

  function getTotalFacturasDisponibles() {
    $.ajax({
      type: 'POST',
      url: '<?php echo SERVERURL; ?>core/getTotalFacturasDisponibles.php?_=' + new Date().getTime(),
      dataType: 'json'
    })
      .done(function (datos) {
        if (!datos || typeof datos.facturasPendientes === 'undefined') {
          showErrorState();
          return;
        }
        facturasDisponibles = Number(datos.facturasPendientes) || 0;
        renderCounter(datos);
      })
      .fail(function (jqXHR, textStatus, errorThrown) {
        console.error('Error en AJAX:', textStatus, errorThrown);
        showErrorState();
      });
  }

  function renderCounter(datos) {
    const rawCount = datos.facturasPendientes;
    const facturasPendientes = Number(rawCount) || 0;
    const daysLeft = parseInt(datos.contador, 10);
    const fechaLimite = datos.fechaLimite;

    const state = getCurrentState(facturasPendientes, daysLeft, fechaLimite, datos.estado);
    const cfg = getStateConfig(state, facturasPendientes, daysLeft, fechaLimite);

    const $counter = $('#factura-counter');
    let $value = $('#factura-disponibles');
    if (!$value.length) {
      $counter.append('<span class="counter-value" id="factura-disponibles"></span>');
      $value = $('#factura-disponibles');
    }
    const $icon = $counter.find('i').first();

    const desiredText = (cfg.mainText ?? `${facturasPendientes.toLocaleString('es-HN')} facturas`).trim();
    const currentText = $value.text().trim();

    if (state === lastState && facturasPendientes === lastFacturasCount && currentText === desiredText) {
      updateButtonsState(facturasPendientes, fechaLimite, daysLeft);
      return;
    }

    if ($icon.length) {
      $icon.attr('class', cfg.icon);
    } else {
      $counter.prepend(`<i class="${cfg.icon}"></i> `);
    }

    $value.text(desiredText);

    $counter.find('.counter-hint').remove();
    if (cfg.hintHtml) {
      $counter.append(`<span class="counter-hint">${cfg.hintHtml}</span>`);
    }

    $counter.attr('data-count', String(facturasPendientes));
    $counter.attr('title', desiredText);

    $counter
      .removeClass(function (_i, c) {
        return (c.match(/\bcounter-\S+/g) || []).join(' ');
      })
      .addClass(cfg.class);

    $counter.removeClass('state-change');
    if ($counter.length) { void $counter[0].offsetWidth; }
    $counter.addClass('state-change');

    lastState = state;
    lastFacturasCount = facturasPendientes;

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
    const facturasFormateadas = Number(facturasPendientes).toLocaleString('es-HN');

    let hint = '';
    if (daysLeft <= 5) {
      hint = (daysLeft < 0)
        ? 'Autorizaciones vencidas'
        : (daysLeft === 0 ? 'Vencen hoy' : `Vencen en ${daysLeft} día(s)`);
    }

    const base = {
      mainText: `${facturasFormateadas} facturas`,
      hintHtml: hint ? `<small class="d-block">${hint}</small>` : ''
    };

    const map = {
      normal: { icon: 'fas fa-file-invoice', class: 'counter-normal', ...base },
      warning: { icon: 'fas fa-hourglass-half', class: 'counter-warning', ...base },
      danger: { icon: 'fas fa-exclamation-triangle', class: 'counter-danger', ...base },
      upcoming: { icon: 'fas fa-calendar-alt', class: 'counter-warning', mainText: 'CAI aún no vigente', hintHtml: '' },
      expired: {
        icon: 'fas fa-calendar-times',
        class: 'counter-expired',
        mainText: 'Autorizaciones vencidas',
        hintHtml:
          `<small class="d-block">
             <a href="<?php echo SERVERURL; ?>secuencia/" target="_blank" class="text-white">Actualizar</a>
           </small>`
      },
      blocked: {
        icon: 'fas fa-ban',
        class: 'counter-blocked',
        mainText: 'Límite alcanzado',
        hintHtml:
          `<small class="d-block">
             <a href="<?php echo SERVERURL; ?>secuencia/" target="_blank" class="text-white">Configurar</a>
           </small>`
      },
      'no-config': {
        icon: 'fas fa-calendar-times',
        class: 'counter-no-config',
        mainText: 'Sin fecha límite',
        hintHtml:
          `<small class="d-block">
             <a href="<?php echo SERVERURL; ?>secuencia/" target="_blank" class="text-white">Establecer</a>
           </small>`
      }
    };

    return map[state] || map.normal;
  }

  function showErrorState() {
    const $counter = $('#factura-counter');
    let $value = $('#factura-disponibles');
    if (!$value.length) {
      $counter.append('<span class="counter-value" id="factura-disponibles"></span>');
      $value = $('#factura-disponibles');
    }

    $counter
      .removeClass(function (_i, c) {
        return (c.match(/\bcounter-\S+/g) || []).join(' ');
      })
      .addClass('counter-danger');

    if ($counter.find('i').length) {
      $counter.find('i').first().attr('class', 'fas fa-exclamation-circle');
    } else {
      $counter.prepend('<i class="fas fa-exclamation-circle"></i> ');
    }
    $value.text('Error al cargar');
    $counter.attr('data-count', '0');
  }

  function updateButtonsState(facturasPendientes, fechaLimite, daysLeft) {
    const vencimientoPasado = daysLeft < 0;
    const sarDisabled = facturasPendientes <= 0 || !fechaLimite || String(fechaLimite).trim() === "Sin definir" || vencimientoPasado;
    const disabled = sarDisabled || !cajaAbierta;

    $('#procesar-factura-top, #procesar-factura-bottom').prop('disabled', disabled);
    $('#agregar-producto, #cancelar-factura-top, #cancelar-factura-bottom').prop('disabled', !cajaAbierta);

    if (disabled) {
      if (sarDisabled && cajaAbierta) {
        $('#procesar-factura-top, #procesar-factura-bottom')
          .removeClass('btn-success')
          .addClass('btn-danger')
          .html('<i class="fas fa-ban mr-1"></i> No disponible (Límite SAR)');
      } else if (!cajaAbierta) {
        $('#procesar-factura-top, #procesar-factura-bottom')
          .removeClass('btn-success')
          .addClass('btn-danger')
          .html('<i class="fas fa-ban mr-1"></i> No disponible (Caja cerrada)');
      }
    } else {
      $('#procesar-factura-top, #procesar-factura-bottom')
        .removeClass('btn-danger')
        .addClass('btn-success');

      if (configProformaActiva && $('#proforma').is(':checked')) {
        $('#procesar-factura-top, #procesar-factura-bottom')
          .html('<i class="fas fa-file-invoice mr-1"></i> Registrar Proforma');
      } else {
        $('#procesar-factura-top, #procesar-factura-bottom')
          .html('<i class="fas fa-save mr-1"></i> Registrar Factura');
      }
    }

    // Actualizar botón de caja
    if (cajaAbierta) {
      $('#btn-apertura-caja')
        .removeClass('btn-primary')
        .addClass('btn-warning')
        .html('<i class="fas fa-lock mr-1"></i> Cerrar Caja')
        .data('mode', 'cerrar');
    } else {
      $('#btn-apertura-caja')
        .removeClass('btn-warning')
        .addClass('btn-primary')
        .html('<i class="fas fa-lock-open mr-1"></i> Aperturar Caja')
        .data('mode', 'abrir');
    }

    actualizarOpcionesProforma();
  }

  // ===============================
  // 5. PRODUCTOS Y FACTURACIÓN
  // ===============================

  function resolverIdISVFacturaMovil(id, tasa) {
    const configurado = Number(id);
    if (configurado === 1 || configurado === 2) return configurado;
    if (!(tasa > 0)) return 0;
    const candidatos = [1, 2].filter(tipo =>
      Math.abs((cacheISVFacturaMovil[tipo] || 0) / 100 - tasa) < 0.000001
    );
    return candidatos.length === 1 ? candidatos[0] : 0;
  }

  function agregarProducto() {
    const $opt = $('#producto-select option:selected');
    const productoId   = $opt.val();
    const productoText = $opt.text();
    const precio       = parseFloat($opt.data('precio'));
    const cantidad     = Number($('#cantidad').val());
    const descuento    = parseFloat($('#descuento').val()) || 0;

    // Nuevos data-* desde getProductos.php
    const isvVenta   = parseInt($opt.data('isvventa')) === 1;     // 1 = sí aplica
    const isvRate    = parseFloat($opt.data('isvrate')) || 0;
    const isvLabel   = ($opt.data('isvlabel') || '').toString();
    const isvId      = resolverIdISVFacturaMovil($opt.data('isvid'), isvRate);

    if (!productoId) {
      showNotify("warning", "Advertencia", "Seleccione un producto");
      return;
    }
    if (!Number.isFinite(cantidad) || cantidad < 0.000001) {
      showNotify("warning", "Cantidad inválida", "Indique una cantidad mayor a cero.");
      return;
    }

    // isv por unidad
    const isvUnit = isvVenta ? ((precio || 0) * isvRate) : 0;

    const index = productosAgregados.findIndex(p => p.productoId == productoId);

    if (index >= 0) {
      swal({
        title: "Producto existente",
        text: "Este producto ya está en la lista. ¿Desea actualizar la cantidad o agregar como nuevo?",
        icon: "warning",
        buttons: {
          cancel: { text: "Cancelar", visible: true },
          confirm: { text: "¡Si, actualizar!" }
        },
        dangerMode: true,
        closeOnEsc: false,
        closeOnClickOutside: false
      }).then((result) => {
        if ((result && result.isConfirmed) || result === true) {
          productosAgregados[index].cantidad  += cantidad;
          productosAgregados[index].descuento += descuento;
          actualizarListaProductos();
          calcularTotales();
        } else if (result && result.isDenied) {
          productosAgregados.push({ productoId, productoText, precio, cantidad, descuento, isv: isvUnit, isvRate, isvId, isvLabel });
          actualizarListaProductos();
          calcularTotales();
        } else if (result === true) {
          productosAgregados[index].cantidad  += cantidad;
          productosAgregados[index].descuento += descuento;
          actualizarListaProductos();
          calcularTotales();
        }
      });
    } else {
      productosAgregados.push({ productoId, productoText, precio, cantidad, descuento, isv: isvUnit, isvRate, isvId, isvLabel });
      actualizarListaProductos();
      calcularTotales();
    }

    $('#producto-select').val('').selectpicker('refresh');
    $('#cantidad').val(1);
    $('#descuento').val('').attr('placeholder', '');
    $('#codigo-barra').val('').focus();
  }

  function importeISVLinea(producto, base) {
    if (configProformaActiva && $('#proforma').is(':checked') && !configProformaAplicaISV) return 0;
    return Math.round((base * (producto.isvRate || 0) + Number.EPSILON) * 100) / 100;
  }

  function actualizarListaProductos() {
    const $container = $('#productos-agregados');
    $container.empty();

    if (productosAgregados.length === 0) {
      $container.append('<div class="alert alert-info">No hay productos agregados</div>');
      return;
    }

    productosAgregados.forEach((producto, index) => {
      producto.precio    = producto.precio || 0;
      producto.cantidad  = producto.cantidad || 1;
      producto.descuento = producto.descuento || 0;
      producto.isv       = producto.isv || 0; // por unidad
      producto.isvRate   = producto.isvRate || 0;
      producto.isvLabel  = producto.isvLabel || '';
      producto.isvId     = producto.isvId || 0;

      const baseLinea = (producto.precio * producto.cantidad) - producto.descuento;
      const subtotal = baseLinea < 0 ? 0 : baseLinea;
      const isvTotal = importeISVLinea(producto, subtotal);
      producto.isv = (producto.isvRate || 0) > 0 ? (producto.precio * producto.isvRate) : 0;

      $container.append(`
        <div class="product-item" data-index="${index}">
          <div class="d-flex justify-content-between align-items-start">
            <h6 class="mb-0">${producto.productoText}${producto.isvLabel ? ' · ' + producto.isvLabel : ''}</h6>
          </div>
          <div class="product-details">
            <div class="product-detail">
              <span>Precio:</span>
              <strong>L. ${formatter.format(producto.precio)}</strong>
                <button type="button" class="btn btn-outline-primary btn-sm ml-2 btn-edit-price" data-index="${index}" title="Cambiar precio">
                  <i class="fas fa-edit mr-1"></i> Cambiar precio
                </button>
            </div>
            <div class="product-detail">
              <div class="d-flex align-items-center justify-content-between">
                <span>Cantidad:</span>
                <div class="cantidad-group d-flex align-items-center mt-2">
                  <button class="btn btn-outline-secondary btn-sm btn-cantidad-minus" type="button" data-index="${index}">
                    <i class="fas fa-minus"></i>
                  </button>
                  <input type="number" class="form-control text-center input-cantidad mx-1" value="${producto.cantidad}" min="0.000001" step="0.000001" data-index="${index}" style="width: 50px;">
                  <button class="btn btn-outline-secondary btn-sm btn-cantidad-plus" type="button" data-index="${index}">
                    <i class="fas fa-plus"></i>
                  </button>
                </div>
              </div>
            </div>
            <div class="product-detail">
              <span>Descuento:</span>
              <strong>L. ${formatter.format(producto.descuento)}</strong>
            </div>
            <div class="product-detail">
              <span>${producto.isvLabel ? producto.isvLabel : 'ISV'}:</span>
              <strong>L. ${formatter.format(isvTotal)}</strong>
            </div>
          </div>
          <div class="product-actions">
            <button type="button" class="btn btn-warning btn-sm btn-edit-product" data-index="${index}">
              <i class="fas fa-edit"></i>
            </button>
            <button type="button" class="btn btn-danger btn-sm btn-eliminar-producto">
              <i class="fas fa-trash"></i>
            </button>
          </div>
          <div class="product-subtotal">
            Subtotal: L. ${formatter.format(subtotal)}
          </div>
        </div>
      `);
    });

    // Eliminar producto
    $(document).off('click', '.btn-eliminar-producto').on('click', '.btn-eliminar-producto', function () {
      const index = $(this).closest('.product-item').data('index');
      const producto = productosAgregados[index];

      if (index === undefined || !producto) {
        showNotify("error", "Error", "No se pudo encontrar el producto para eliminar");
        return;
      }

      swal({
        title: "¿Estás seguro?",
        text: `¿Desea eliminar el producto: ${producto.productoText}?`,
        icon: "warning",
        buttons: {
          cancel: { text: "Cancelar", visible: true },
          confirm: { text: "¡Si, eliminar!" }
        },
        dangerMode: true,
        closeOnEsc: false,
        closeOnClickOutside: false
      }).then((result) => {
        if ((result && result.isConfirmed) || result === true) {
          productosAgregados.splice(index, 1);
          actualizarListaProductos();
          calcularTotales();
          showNotify("success", "Éxito", "Producto eliminado correctamente");
        }
      });
    });

    // Editar producto (abrir modal de descuento)
    $(document).off('click', '.btn-edit-product').on('click', '.btn-edit-product', function () {
      const idx = Number($(this).data('index'));
      if (!isNaN(idx) && productosAgregados[idx]) {
        currentProductPrice = (productosAgregados[idx].precio * productosAgregados[idx].cantidad) || 0;
        $('#producto-index').val(idx);
        $('#nuevo-descuento-monto').val(productosAgregados[idx].descuento || 0);
        $('#nuevo-descuento-porcentaje').val(currentProductPrice > 0 ? ((productosAgregados[idx].descuento || 0) / currentProductPrice * 100).toFixed(2) : '0.00');
        $('#descuento-total').val(`L. ${formatter.format(productosAgregados[idx].descuento || 0)} (${currentProductPrice > 0 ? ((productosAgregados[idx].descuento || 0) / currentProductPrice * 100).toFixed(2) : '0.00'}%)`);
        $('#editarDescuentoModal').modal('show');
      }
    });

    // Editar precio del producto
    $(document).off('click', '.btn-edit-price').on('click', '.btn-edit-price', function () {
      const idx = Number($(this).data('index'));
      if (!isNaN(idx) && productosAgregados[idx]) {
        currentProductPriceIndex = idx;
        $('#producto-precio-index').val(idx);
        $('#nuevo-precio-producto').val((productosAgregados[idx].precio || 0).toFixed(2));
        actualizarVistaNuevoPrecio();
        $('#editarPrecioModal').modal('show');
      }
    });

    // Cambiar cantidad con botones
    $(document).off('click', '.btn-cantidad-minus').on('click', '.btn-cantidad-minus', function () {
      const idx = Number($(this).data('index'));
      if (!isNaN(idx) && productosAgregados[idx]) {
        const cantidad = productosAgregados[idx].cantidad;
        if (cantidad > 1) productosAgregados[idx].cantidad = Number((cantidad - 1).toFixed(6));
        actualizarListaProductos();
        calcularTotales();
      }
    });

    $(document).off('click', '.btn-cantidad-plus').on('click', '.btn-cantidad-plus', function () {
      const idx = Number($(this).data('index'));
      if (!isNaN(idx) && productosAgregados[idx]) {
        productosAgregados[idx].cantidad = Number((productosAgregados[idx].cantidad + 1).toFixed(6));
        actualizarListaProductos();
        calcularTotales();
      }
    });

    // Cambiar cantidad editando el input
    $(document).off('change', '#productos-agregados .input-cantidad').on('change', '#productos-agregados .input-cantidad', function () {
      const idx = Number($(this).data('index'));
      const val = Number($(this).val());
      if (productosAgregados[idx]) {
        if (!Number.isFinite(val) || val < 0.000001) {
          $(this).val(productosAgregados[idx].cantidad);
          return;
        }
        productosAgregados[idx].cantidad = Number(val.toFixed(6));
        actualizarListaProductos();
        calcularTotales();
      }
    });
  }

  function calcularTotales() {
    let subtotalBruto = 0;
    let subtotalNeto = 0;
    let totalDescuento = 0;
    let isv15 = 0;
    let isv18 = 0;
    let isvSinIdentificador = 0;

    productosAgregados.forEach(producto => {
      producto.precio    = parseFloat(producto.precio || 0);
      producto.descuento = parseFloat(producto.descuento || 0);
      producto.isvRate   = parseFloat(producto.isvRate || 0);
      producto.isvId     = resolverIdISVFacturaMovil(producto.isvId, producto.isvRate);

      const lineaBruta = producto.precio * producto.cantidad;
      let baseISV = lineaBruta - producto.descuento;
      if (baseISV < 0) baseISV = 0;

      subtotalBruto += lineaBruta;
      subtotalNeto += baseISV;
      totalDescuento += producto.descuento;

      const isvLinea = importeISVLinea(producto, baseISV);

      if (producto.isvId === 1) {
        isv15 += isvLinea;
      } else if (producto.isvId === 2) {
        isv18 += isvLinea;
      } else {
        isvSinIdentificador += isvLinea;
      }

      // Mantener compatibilidad: isv sigue siendo unitario para otros puntos del JS,
      // pero los totales se calculan correctamente por línea y cantidad.
      producto.isv = producto.isvRate > 0 ? (producto.precio * producto.isvRate) : 0;
    });

    const totalIsv = isv15 + isv18 + isvSinIdentificador;
    const total = subtotalNeto + totalIsv;

    $('#subtotal').text(`L. ${formatter.format(subtotalNeto)}`);
    $('#isv-15').text(`L. ${formatter.format(isv15)}`);
    $('#isv-18').text(`L. ${formatter.format(isv18)}`);
    $('#total-descuento').text(`L. ${formatter.format(totalDescuento)}`);
    $('#total').text(`L. ${formatter.format(total)}`);
  }

  function procesarFactura(e, guardarBorrador = false) {
    e.preventDefault();
    if (escrituraFacturaEnCurso) return;

    if (!cajaAbierta) {
      showNotify("warning", "Caja cerrada", "No puedes procesar facturas sin aperturar caja");
      formAperturaBill();
      return;
    }

    // Toma el valor desde selectpicker si .val() viniera vacío
    const clienteId  = $('#cliente-select').val()  || $('#cliente-select').selectpicker('val');
    const vendedorId = $('#vendedor-select').val() || $('#vendedor-select').selectpicker('val') || 0;

    if (!clienteId) {
      showNotify("warning", "Advertencia", "Seleccione un cliente");
      return;
    }

    if (productosAgregados.length === 0) {
      showNotify("warning", "Advertencia", "Agregue al menos un producto");
      return;
    }

    const esProforma = configProformaActiva && $('#proforma').is(':checked');

    let tipoFacturaRadio = parseInt($('input[name="tipo-factura"]:checked').val(), 10);

    if (!esProforma && (!tipoFacturaRadio || isNaN(tipoFacturaRadio))) {
      showNotify("warning", "Advertencia", "Seleccione si la factura será Contado o Crédito");
      return;
    }

    const tipoFactura = esProforma ? 3 : tipoFacturaRadio;
    const documentoId = esProforma ? 4 : 1;

    // Factura normal siempre rebaja inventario.
    // Proforma solo rebaja inventario si el usuario marca #proforma-bajar-inventario.
    const bajarInventario = esProforma ? ($('#proforma-bajar-inventario').is(':checked') ? 1 : 0) : 1;

    const datos = {
      clienteId: clienteId,
      vendedorId: vendedorId,
      tipoFactura: tipoFactura,       // 1=Contado, 2=Crédito, 3=Proforma
      documentoId: documentoId,       // 1=Factura normal, 4=Proforma
      bajarInventario: bajarInventario,
      productos: productosAgregados,  // incluye precio editado, isvId e isvRate; backend recalcula saldo/movimientos.
      notas: $('#notas').val(),
      aperturaId: (aperturaInfo && aperturaInfo.apertura_id) ? aperturaInfo.apertura_id : null
      // secuencia_facturacion_id opcional
    };

    const contenido = JSON.stringify(datos);
    if (!guardarBorrador && borradorFacturaId && contenido !== contenidoBorrador) {
      showNotify("info", "Borrador modificado", "Guarde el borrador actualizado antes de registrar la factura.");
      return;
    }
    if (guardarBorrador && borradorFacturaId && contenido === contenidoBorrador) {
      showNotify("info", "Borrador guardado", "El documento ya contiene estos datos.");
      return;
    }
    datos.facturaId = borradorFacturaId;
    datos.borrador = guardarBorrador;
    const referencia = JSON.stringify(datos);
    if (operacionFactura?.referencia !== referencia) {
      operacionFactura = {referencia, id: crypto.randomUUID()};
    }
    datos.operacion = operacionFactura.id;
    escrituraFacturaEnCurso = true;
    const acciones = $('#procesar-factura-top, #procesar-factura-bottom, #guardar-borrador-movil, #cancelar-factura-top, #cancelar-factura-bottom');
    acciones.prop('disabled', true);
    showNotify("info", guardarBorrador ? "Guardando borrador" : "Procesando factura", "Por favor espere...", true);

    $.ajax({
      url: '<?php echo SERVERURL;?>core/facturas/facturaMovil.php?procesarFactura=1',
      type: 'POST',
      dataType: 'json',
      data: JSON.stringify(datos),
      contentType: 'application/json',
      success: function (response) {
        if (response.estado || response.success) {
          if (response.borrador) {
            borradorFacturaId = response.factura_id;
            contenidoBorrador = contenido;
            showNotify("success", "Borrador guardado", "Puede continuar editando o registrar la factura.");
            return;
          }
          currentFacturaId = response.factura_id;

          if (tipoFactura === 1) {
            // Contado → abrir modal de pago
            pago(
              currentFacturaId,
              1,
              'facturacion',
              response.total,
              $('#cliente-select option:selected').text()
            );
          } else if (tipoFactura === 3) {
            // Proforma → NO llama pago
            showNotify("success", "Éxito", "Proforma registrada correctamente");
            resetearFormulario();
            cargarClientes();                // deja “Consumidor Final” (ID 1)
          } else {
            // Crédito → NO llama pago
            showNotify("success", "Éxito", "Factura al crédito registrada correctamente");
            window.izzyOfferDocumentShare?.('factura',response.factura_id,'facturaMovil');
            resetearFormulario();
            cargarClientes();                // deja “Consumidor Final” (ID 1)
          }

          getTotalFacturasDisponibles();
        } else {
          showNotify("error", "Error", response.message || 'Error al procesar la factura');
        }
      },
      error: function (xhr) {
        showNotify("error", "Error", (xhr.responseJSON && xhr.responseJSON.message) || 'Error al procesar la factura');
      },
      complete: function () {
        escrituraFacturaEnCurso = false;
        acciones.prop('disabled', !cajaAbierta);
      }
    });
  }

  // ===============================
  // 6. PAGO
  // ===============================

  function registrarPago() {
    const efectivo = parseFloat($('#efectivo-pago').val()) || 0;
    const transferencia = parseFloat($('#transferencia-pago').val()) || 0;
    const tarjeta = parseFloat($('#tarjeta-pago').val()) || 0;
    const totalPago = efectivo + transferencia + tarjeta;
    const montoFactura = parseFloat($('#monto-pago').val()) || 0;

    if (totalPago < montoFactura) {
      showNotify("warning", "Advertencia", "El pago no cubre el total de la factura");
      return;
    }

    const faltanteTrasNoEfectivo = Math.max(0, montoFactura - (transferencia + tarjeta));
    const cambioDesdeEfectivo = Math.max(0, efectivo - faltanteTrasNoEfectivo);
    $('#cambio-pago').val(formatter.format(cambioDesdeEfectivo));

    const datos = {
      facturaId: $('#factura-id-pago').val(),
      efectivo: efectivo,
      transferencia: transferencia,
      tarjeta: tarjeta,
      cambio: cambioDesdeEfectivo
    };

    showNotify("info", "Registrando pago", "Por favor espere...", true);

    $.ajax({
      url: '<?php echo SERVERURL;?>core/facturas/facturaMovil.php?registrarPago=1',
      type: 'POST',
      dataType: 'json',
      data: JSON.stringify(datos),
      contentType: 'application/json',
      success: function (response) {
        if (response.success) {
          $('#pagoModal').modal('hide');
          showNotify("success", "Éxito", "Pago registrado correctamente");

          window.izzyOfferDocumentShare?.('factura',response.factura_id || datos.facturaId,'facturaMovil');

          // imprimir si es contado
          if (response.imprimir && response.factura_id) {
            try { printBillMovil(response.factura_id); } catch (e) { console.error(e); }
          }

          resetearFormulario();
          cargarClientes();  
          getTotalFacturasDisponibles();
        } else {
          showNotify("error", "Error", response.message || 'Error al registrar el pago');
        }
      },
      error: function (xhr) {
        showNotify("error", "Error", (xhr.responseJSON && xhr.responseJSON.message) || 'Error al registrar el pago');
      }
    });
  }

  function calcularCambio() {
    const efectivo = parseFloat($('#efectivo-pago').val()) || 0;
    const transferencia = parseFloat($('#transferencia-pago').val()) || 0;
    const tarjeta = parseFloat($('#tarjeta-pago').val()) || 0;
    const montoFactura = parseFloat($('#monto-pago').val()) || 0;

    const cambioDesdeEfectivo = Math.max(0, efectivo - Math.max(0, montoFactura - (transferencia + tarjeta)));
    $('#cambio-pago').val(cambioDesdeEfectivo > 0 ? formatter.format(cambioDesdeEfectivo) : '');
  }

  // Cuando se muestre el modal de pago, enfocar en "Efectivo"
  $('#pagoModal').on('shown.bs.modal', function () {
    $('#efectivo-pago').trigger('focus');
  });


  // ===============================
  // 7. AUXILIARES
  // ===============================
  function cargarClientes() {
    $.ajax({
      url: '<?php echo SERVERURL;?>core/facturas/getClientes.php',
      type: 'GET',
      dataType: 'json',
      success: function (resp) {
        const clientes = Array.isArray(resp) ? resp : (resp.data || []);
        const $sel = $('#cliente-select');

        $sel.empty().append('<option value="">Seleccione un cliente</option>');

        clientes.forEach(c => {
          const nombre = (c && c.nombre) ? c.nombre : 'Sin nombre';
          const rtn    = (c && c.rtn && c.rtn.trim() !== '') ? c.rtn : 'Sin RTN';
          $sel.append(`<option value="${c.clientes_id}">${nombre} - ${rtn}</option>`);
        });

        // Refrescar y seleccionar "Consumidor Final" (ID = 1)
        $sel.selectpicker('refresh');
        $sel.selectpicker('val', '1');

        if (window.innerWidth < 768) {
          $('.bootstrap-select').addClass('mobile-select');
          $('.dropdown-menu').addClass('mobile-dropdown');
        }
      },
      error: function () {
        showNotify("error", "Error", "No se pudieron cargar los clientes");
      }
    });
  }

  function cargarVendedores() {
    $.ajax({
      url: '<?php echo SERVERURL;?>core/facturas/getVendedores.php',
      type: 'GET',
      dataType: 'json',
      success: function (data) {
        $('#vendedor-select').empty().append('<option value="">Seleccione un vendedor</option>');
        $.each(data, function (index, vendedor) {
          $('#vendedor-select').append(`<option value="${vendedor.colaboradores_id}">${vendedor.nombre}</option>`);
        });
        $('#vendedor-select').selectpicker('refresh');
      },
      error: function () {
        showNotify("error", "Error", "No se pudieron cargar los vendedores");
      }
    });
  }

  /**
   * IMPORTANTE: este PHP debe devolver por producto:
   * - productos_id, nombre, precio_venta, isv_venta
   * - isv_id_aplicado (1 o 2), isv_rate_decimal (0.15/0.18), isv_label ("ISV 15.00%" / "ISV 18.00%")
   *   tomando prioridad isv2=1 sobre isv1=1 y solo cuando isv_venta=1
   */
  function cargarProductos() {
    $.ajax({
      url: '<?php echo SERVERURL;?>core/facturas/getProductos.php',
      type: 'GET',
      dataType: 'json',
      success: function (data) {
        // Asegurar que 'lista' sea realmente un array de productos
        let lista = [];
        if (Array.isArray(data)) {
          lista = data;
        } else if (data && Array.isArray(data.productos)) {
          lista = data.productos;
        } else if (data && Array.isArray(data.items)) {
          lista = data.items;
        } else {
          console.warn('Formato inesperado en getProductos.php:', data);
        }

        const selector = document.getElementById('producto-select');
        const seleccionado = selector.value;
        selector.replaceChildren(new Option('Seleccione un producto', ''));

        lista.forEach((p) => {
          const id        = (p.productos_id != null) ? p.productos_id : p.id;
          const nombre    = (p.nombre != null) ? p.nombre : p.descripcion || 'Producto';
          const precio    = Number(p.precio_venta != null ? p.precio_venta : p.precio) || 0;
          const isvVenta  = Number(p.isv_venta || 0);
          const isvId     = Number(p.isv_id_aplicado || 0);
          const isvRate   = Number(p.isv_rate_decimal || 0);
          const isvLabel  = (p.isv_label || '').toString();

          if (!id || !nombre) return;

          const opcion = new Option(
            nombre + ' - L. ' + formatter.format(precio) + (isvLabel ? ' · ' + isvLabel : ''),
            id
          );
          Object.assign(opcion.dataset, {precio, isvventa: isvVenta, isvid: isvId, isvrate: isvRate, isvlabel: isvLabel});
          selector.add(opcion);
        });

        if ([...selector.options].some(opcion => opcion.value === seleccionado)) selector.value = seleccionado;
        $(selector).selectpicker('refresh');
        actualizarAccionEditarProducto();
      },
      error: function () {
        showNotify("error", "Error", "No se pudieron cargar los productos");
      }
    });
  }

  function obtenerSecuenciaFactura() {
    $.ajax({
      url: '<?php echo SERVERURL;?>core/facturas/getSecuenciaFactura.php',
      type: 'GET',
      dataType: 'json',
      success: function (data) {
        secuenciaFactura = data;
      },
      error: function () {
        showNotify("error", "Error", "No se pudo obtener la secuencia de facturación");
      }
    });
  }

  function cancelarFactura() {
    if (productosAgregados.length === 0) {
      resetearFormulario();
      return;
    }

    swal({
      title: "¿Estás seguro?",
      text: "¿Desea cancelar la factura en proceso? Se perderán todos los datos ingresados",
      icon: "warning",
      buttons: {
        cancel: { text: "Cancelar", visible: true },
        confirm: { text: "¡Si, cancelar!" }
      },
      dangerMode: true,
      closeOnEsc: false,
      closeOnClickOutside: false
    }).then((result) => {
      if ((result && result.isConfirmed) || result === true) {
        resetearFormulario();
        showNotify("success", "Éxito", "Factura cancelada correctamente");
      }
    });
  }

  function resetearFormulario() {
    productosAgregados = [];
    currentFacturaId = null;
    borradorFacturaId = 0;
    contenidoBorrador = '';
    operacionFactura = null;

    $('#cliente-select, #vendedor-select, #producto-select').val('').selectpicker('refresh');
    $('#cantidad').val(1);
    $('#descuento').val('').attr('placeholder', '0.00');
    $('#notas').val('');
    $('#proforma-bajar-inventario').prop('checked', false);
    actualizarVisualRebajarInventarioProforma();

    // Si la configuración está activa, cada nueva operación inicia como Proforma por defecto.
    // Proforma y factura normal son excluyentes, por eso se desmarcan Contado y Crédito.
    if (configProformaActiva) {
      $('#tipo-proforma-wrapper').removeClass('d-none').show();
      $('input[name="tipo-factura"]').prop('checked', false);
      $('#proforma').prop('checked', true).prop('disabled', !cajaAbierta);
      aplicarConfigRebajarInventarioProforma();
    } else {
      $('#proforma').prop('checked', false).prop('disabled', true);
      $('#tipo-proforma-wrapper').addClass('d-none').hide();
      $('#proforma-opciones').addClass('d-none').hide();
      $('#proforma-bajar-inventario').prop('checked', false).prop('disabled', true);
      actualizarVisualRebajarInventarioProforma();
      $('#contado').prop('checked', true);
    }

    actualizarOpcionesProforma();
    actualizarListaProductos();
    calcularTotales();
    obtenerSecuenciaFactura();
  }

  /**
   * Este PHP debe devolver los mismos campos ISV que getProductos.php para el item encontrado.
   */
  function buscarProductoPorCodigo(codigo) {
    $.ajax({
      url: '<?php echo SERVERURL;?>core/facturas/buscarProductoPorCodigo.php',
      type: 'POST',
      data: { codigo: codigo },
      dataType: 'json',
      success: function (response) {
        if (response.success && response.producto) {
          const p = response.producto;

          // Si no existe la opción aún, la agregamos al select con los data-* correctos
          if (!$(`#producto-select option[value="${p.productos_id}"]`).length) {
            const isvId   = Number(p.isv_id_aplicado || 0);
            const isvRate = Number(p.isv_rate_decimal || 0);
            const isvLbl  = (p.isv_label || '');

            $('#producto-select').append(
              `<option value="${p.productos_id}"
                       data-precio="${p.precio_venta}"
                       data-isvventa="${p.isv_venta}"
                       data-isvid="${isvId}"
                       data-isvrate="${isvRate}"
                       data-isvlabel="${isvLbl}">
                 ${p.nombre} - L. ${formatter.format(p.precio_venta)}${isvLbl ? ' · ' + isvLbl : ''}
               </option>`
            ).selectpicker('refresh');
          }

          $('#producto-select').val(p.productos_id).selectpicker('refresh');
          agregarProducto();
          $('#codigo-barra').val('').focus();
        } else {
          showNotify("warning", "Advertencia", "Producto no encontrado");
        }
      },
      error: function () {
        showNotify("error", "Error", "No se pudo buscar el producto");
      }
    });
  }

  // ===============================
  // 8. DESCUENTOS
  // ===============================

  function actualizarDescuentoDesdeMonto() {
    const monto = parseFloat($('#nuevo-descuento-monto').val()) || 0;
    const porcentaje = currentProductPrice > 0 ? (monto / currentProductPrice) * 100 : 0;
    $('#nuevo-descuento-porcentaje').val(porcentaje.toFixed(2));
    $('#descuento-total').val(`L. ${formatter.format(monto)} (${porcentaje.toFixed(2)}%)`);
  }

  function actualizarDescuentoDesdePorcentaje() {
    const porcentaje = parseFloat($('#nuevo-descuento-porcentaje').val()) || 0;
    const monto = (porcentaje / 100) * currentProductPrice;
    $('#nuevo-descuento-monto').val((monto || 0).toFixed(2));
    $('#descuento-total').val(`L. ${formatter.format(monto || 0)} (${porcentaje.toFixed(2)}%)`);
  }

  function guardarDescuento() {
    const index = $('#producto-index').val();
    const nuevoDescuento = parseFloat($('#nuevo-descuento-monto').val()) || 0;

    if (index !== null && productosAgregados[index]) {
      const precioTotal = (productosAgregados[index].precio * productosAgregados[index].cantidad) || 0;
      if (nuevoDescuento > precioTotal) {
        showNotify("error", "Error", "El descuento no puede ser mayor al precio total");
        return;
      }

      productosAgregados[index].descuento = nuevoDescuento;
      actualizarListaProductos();
      calcularTotales();

      $('#editarDescuentoModal').modal('hide');
      showNotify("success", "Éxito", "Descuento actualizado correctamente");
    } else {
      showNotify("error", "Error", "No se pudo actualizar el descuento: producto no encontrado");
    }
  }

  // Eventos del modal de descuento
  $('#editarDescuentoModal').on('shown.bs.modal', function () {
    $('#descuento-tab .nav-link').first().trigger('click');
    $('#nuevo-descuento-monto').trigger('focus');
  });

  $('#editarDescuentoModal').on('hidden.bs.modal', function () {
    $('#editar-descuento-form')[0].reset();
    $('#descuento-total').val('');
    $('#producto-index').val('');
  });


  // ===============================
  // 8.1 PRECIOS
  // ===============================
  function setPrecioPreviewMovil(subtotal, isv15, isv18, total) {
    asegurarPreviewPrecioMovil();

    subtotal = parseFloat(subtotal || 0);
    isv15 = parseFloat(isv15 || 0);
    isv18 = parseFloat(isv18 || 0);
    total = parseFloat(total || 0);

    // Modal nuevo con vista en tarjetas/grilla
    if ($('#preview-subtotal').length) $('#preview-subtotal').text('L. ' + formatter.format(subtotal));
    if ($('#preview-isv15').length) $('#preview-isv15').text('L. ' + formatter.format(isv15));
    if ($('#preview-isv18').length) $('#preview-isv18').text('L. ' + formatter.format(isv18));
    if ($('#preview-total').length) $('#preview-total').text('L. ' + formatter.format(total));

    // Compatibilidad con el modal viejo donde la vista previa era un input
    if ($('#precio-total-preview').length && $('#precio-total-preview').is('input')) {
      $('#precio-total-preview').val(
        'Subtotal: L. ' + formatter.format(subtotal) +
        ' | ' + getTextoISVFacturaMovil(1) + ': L. ' + formatter.format(isv15) +
        ' | ' + getTextoISVFacturaMovil(2) + ': L. ' + formatter.format(isv18) +
        ' | Total: L. ' + formatter.format(total)
      );
    }
  }

  function limpiarPrecioPreviewMovil() {
    asegurarPreviewPrecioMovil();
    actualizarLabelsISVFacturaMovil();

    if ($('#preview-subtotal').length) $('#preview-subtotal').text('L. 0.00');
    if ($('#preview-isv15').length) $('#preview-isv15').text('L. 0.00');
    if ($('#preview-isv18').length) $('#preview-isv18').text('L. 0.00');
    if ($('#preview-total').length) $('#preview-total').text('L. 0.00');

    if ($('#precio-total-preview').length && $('#precio-total-preview').is('input')) {
      $('#precio-total-preview').val('');
    }
  }

  function actualizarVistaNuevoPrecio() {
    const index = $('#producto-precio-index').val();
    const nuevoPrecio = parseFloat($('#nuevo-precio-producto').val()) || 0;

    if (index !== null && productosAgregados[index] && nuevoPrecio > 0) {
      const cantidad = productosAgregados[index].cantidad;
      const isvRate = parseFloat(productosAgregados[index].isvRate || 0);
      const isvId = resolverIdISVFacturaMovil(productosAgregados[index].isvId, isvRate);
      const descuento = parseFloat(productosAgregados[index].descuento || 0);

      let subtotal = (nuevoPrecio * cantidad) - descuento;
      if (subtotal < 0) subtotal = 0;

      const isvTotal = isvRate > 0 ? subtotal * isvRate : 0;
      const isv15 = isvId === 1 ? isvTotal : 0;
      const isv18 = isvId === 2 ? isvTotal : 0;
      const total = subtotal + isvTotal;

      setPrecioPreviewMovil(subtotal, isv15, isv18, total);
    } else {
      limpiarPrecioPreviewMovil();
    }
  }

  function guardarPrecio() {
    const index = $('#producto-precio-index').val();
    const nuevoPrecio = parseFloat($('#nuevo-precio-producto').val()) || 0;

    if (index === null || !productosAgregados[index]) {
      showNotify("error", "Error", "No se pudo actualizar el precio: producto no encontrado");
      return;
    }

    if (nuevoPrecio <= 0) {
      showNotify("warning", "Advertencia", "El precio debe ser mayor a cero");
      return;
    }

    const cantidad = productosAgregados[index].cantidad || 1;
    const descuentoActual = productosAgregados[index].descuento || 0;
    const totalLinea = nuevoPrecio * cantidad;

    if (descuentoActual > totalLinea) {
      showNotify("warning", "Advertencia", "El descuento actual es mayor al nuevo precio total. Ajuste primero el descuento.");
      return;
    }

    productosAgregados[index].precio = nuevoPrecio;
    productosAgregados[index].isv = (productosAgregados[index].isvRate || 0) > 0 ? (nuevoPrecio * productosAgregados[index].isvRate) : 0;

    actualizarListaProductos();
    calcularTotales();

    $('#editarPrecioModal').modal('hide');
    showNotify("success", "Éxito", "Precio actualizado correctamente");
  }

  $('#editarPrecioModal').on('shown.bs.modal', function () {
    $('#nuevo-precio-producto').trigger('focus').select();
  });

  $('#editarPrecioModal').on('hidden.bs.modal', function () {
    $('#editar-precio-form')[0].reset();
    limpiarPrecioPreviewMovil();
    $('#producto-precio-index').val('');
    currentProductPriceIndex = null;
  });

  // ===============================
  // 9. INTERVALOS
  // ===============================
  // Cada 5s: comprobar caja y contador SAR
  setInterval(() => {
    verificarAperturaCaja();
  }, 5000);

  // ===============================
  // 10. STUBS OPCIONALES
  // ===============================
  // (Ninguno: tus globales showNotify/getCajero ya existen)
});
<?php if (empty($izzyScriptExterno)) echo '</script>'; ?>
