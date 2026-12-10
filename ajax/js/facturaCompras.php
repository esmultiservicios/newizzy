(() => {
const lecturas = new Set(["editarUsarioSistema.php", "getProveedores.php", "getAlmacenCompras.php", "getColaboradores.php", "getProductoBarCode.php", "getFacturarCeroAlmacen.php", "get_image.php"]);
window.IzzyRegistrarVista('facturaCompras', (ambito, ciclo) => {
const $ = ambito.$;
ciclo.editado = () => [...ambito.raiz.querySelectorAll('input[name="productos_idPurchase[]"]')]
    .some(campo => Number(campo.value) > 0);
for (const [nombre, fn] of Object.entries({limpiarTablaCompras, getColaboradorCompras, cleanFooterValuePurchase, resetRowPurchase})) {
    const anterior = window[nombre];
    window[nombre] = fn;
    ambito.limpiar(() => {
        if (anterior === undefined) delete window[nombre];
        else window[nombre] = anterior;
    });
}
    $(document).ready(function () {
        getBancoPurchase();
        getColaboradorCompras();
        getMedida(0);
        getProveedores();
        getColaboradores();
        getAlmacenProductos(0);
        getCuentasProveedores();
        setRecordatorio();
    });

    function getColaboradorCompras() {
        var url = '<?php echo SERVERURL;?>core/editarUsarioSistema.php';

        $.ajax({
            type: 'POST',
            url: url,
            success: function (valores) {
                var datos = eval(valores);
                $('#purchase-form #colaborador_id').val(datos[0]);
                $('#purchase-form #colaborador').val(datos[1]);
                $('#purchase-form #facturaPurchase').focus();
                return false;
            }
        });
    }

    $('#purchase-form #tipoPurchase').on("change", function () {
        if ($(this).is(":checked")) {
            $('#purchase-form .recordatorio').hide();
        } else {
            $('#purchase-form .recordatorio').show();
        }
    });

    function setRecordatorio() {
        var selectRecordatorio = $("#recordatorio");

        // Agregar la opción sin valor por default
        selectRecordatorio.append("<option value=''>Seleccionar un recordatorio mensual</option>");

        for (var i = 1; i <= 31; i++) {
            selectRecordatorio.append("<option value='" + i + "'>" + i + " de cada mes</option>");
        }

        var diaActual = new Date().getDate();
        selectRecordatorio.val(diaActual);
        selectRecordatorio.selectpicker('refresh'); // Actualizar el Bootstrap Select
    }


    /* =========================================================
       HELPERS VISUALES PRODUCTOS - COMPRAS
       ---------------------------------------------------------
       Se usan únicamente en el DataTable de búsqueda de productos.
       Mantienen botones normales de DataTables y muestran el saldo
       como badge sin agrandar el precio.
    ========================================================= */

    function comprasNormalizarNumeroTablaProducto(valor) {
        if (valor === null || valor === undefined || valor === '') {
            return 0;
        }

        if (typeof valor === 'number') {
            return isNaN(valor) ? 0 : valor;
        }

        valor = String(valor)
            .replace(/L\./g, '')
            .replace(/L/g, '')
            .replace(/,/g, '')
            .replace(/<[^>]*>/g, '')
            .trim();

        var numero = parseFloat(valor);

        return isNaN(numero) ? 0 : numero;
    }

    function comprasFormatoNumeroTablaProducto(valor) {
        valor = comprasNormalizarNumeroTablaProducto(valor);

        return valor.toLocaleString('es-HN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function comprasRenderBadgeSaldoProducto(data, type) {
        var saldo = comprasNormalizarNumeroTablaProducto(data);

        if (type !== 'display') {
            return saldo;
        }

        var clase = 'producto-saldo-badge producto-saldo-ok';
        var icono = 'fa-check-circle';
        var texto = 'Disponible';

        if (saldo <= 0) {
            clase = 'producto-saldo-badge producto-saldo-danger';
            icono = 'fa-times-circle';
            texto = 'Sin saldo';
        } else if (saldo <= 5) {
            clase = 'producto-saldo-badge producto-saldo-warning';
            icono = 'fa-exclamation-circle';
            texto = 'Saldo bajo';
        }

        return ''
            + '<div class="producto-saldo-wrap">'
            + '    <span class="' + clase + '">'
            + '        <i class="fas ' + icono + '"></i> ' + comprasFormatoNumeroTablaProducto(saldo)
            + '    </span>'
            + '    <small>' + texto + '</small>'
            + '</div>';
    }

    function comprasRenderPrecioProductoNormal(data, type) {
        var precio = comprasNormalizarNumeroTablaProducto(data);

        if (type !== 'display') {
            return precio;
        }

        var number = $.fn.dataTable.render.number(',', '.', 2, 'L ').display(precio || 0);

        return '<span style="color:green; font-size:inherit !important; font-weight:inherit !important; line-height:inherit !important;">' + number + '</span>';
    }

    function comprasAplicarEstilosProductosBusqueda() {
        if ($('#styleProductosBusquedaCompras').length > 0) {
            return;
        }

        $('head').append(
            '<style id="styleProductosBusquedaCompras">' +
                '.producto-saldo-wrap{' +
                    'display:flex;' +
                    'flex-direction:column;' +
                    'align-items:center;' +
                    'justify-content:center;' +
                    'gap:3px;' +
                '}' +
                '.producto-saldo-wrap small{' +
                    'font-size:12px;' +
                    'font-weight:700;' +
                    'line-height:1.1;' +
                '}' +
                '.producto-saldo-badge{' +
                    'display:inline-flex;' +
                    'align-items:center;' +
                    'justify-content:center;' +
                    'gap:6px;' +
                    'border-radius:999px;' +
                    'padding:5px 11px;' +
                    'font-size:14px;' +
                    'font-weight:800;' +
                    'line-height:1;' +
                    'white-space:nowrap;' +
                '}' +
                '.producto-saldo-ok{' +
                    'background:#dcfce7;' +
                    'border:1px solid #86efac;' +
                    'color:#15803d;' +
                '}' +
                '.producto-saldo-warning{' +
                    'background:#fef3c7;' +
                    'border:1px solid #fde68a;' +
                    'color:#b45309;' +
                '}' +
                '.producto-saldo-danger{' +
                    'background:#fee2e2;' +
                    'border:1px solid #fecaca;' +
                    'color:#b91c1c;' +
                '}' +
                '#DatatableProductosBusquedaCompra tbody td:nth-child(8), #DatatableProductosBusquedaCompra tbody td:nth-child(8) span{' +
                    'font-size:inherit !important;' +
                    'font-weight:inherit !important;' +
                    'line-height:inherit !important;' +
                '}' +
            '</style>'
        );
    }

    function comprasConstruirHeaderProductosBusqueda() {
        var $tabla = $('#DatatableProductosBusquedaCompra');

        if ($tabla.length === 0) {
            return;
        }

        $tabla.find('thead').remove();

        $tabla.prepend(
            '<thead>' +
                '<tr>' +
                    '<th>Seleccione</th>' +
                    '<th>Imagen</th>' +
                    '<th>Bar Code</th>' +
                    '<th>Producto</th>' +
                    '<th>Saldo</th>' +
                    '<th>Medida</th>' +
                    '<th>Tipo Producto</th>' +
                    '<th>Precio Compra</th>' +
                '</tr>' +
            '</thead>'
        );
    }

    //INICIO PURCHARSE BILL
    $(document).ready(function () {
        $("#modal_buscar_productos_compras").on('shown.bs.modal', function () {
            $(this).find('#formulario_busqueda_productos_compras #buscar').focus();
        });
    });

    //INICIO BUSQUEDA PRODUCTOS COMPRAS
    $(document).ready(function () {
        $("#purchase-form #purchaseItem").on('click', '.buscar_productos_purchase', function (e) {
            e.preventDefault();
            listar_productos_compras_buscar();
            var row_index = $(this).closest("tr").index();
            var col_index = $(this).closest("td").index();


            $('#formulario_busqueda_productos_compras #row').val(row_index);
            $('#formulario_busqueda_productos_compras #col').val(col_index);
            $('#modal_buscar_productos_compras').modal({
                show: true,
                keyboard: false,
                backdrop: 'static'
            });
        });

    });

    $('#formulario_busqueda_productos_compras #almacen').on('change', function () {
        listar_productos_compras_buscar();
    });

    var listar_productos_compras_buscar = function () {
        comprasAplicarEstilosProductosBusqueda();
        comprasConstruirHeaderProductosBusqueda();

        var bodega = $("#formulario_busqueda_productos_compras #almacen").val();

        var table_productos_compras_buscar = $("#DatatableProductosBusquedaCompra").DataTable({
            "destroy": true,
            "processing": true,
            "deferRender": true,
            "pageLength": 10,
            "searchDelay": 350,
            "ajax": {
                "method": "POST",
                "url": "<?php echo SERVERURL;?>core/llenarDataTableProductosCompras.php",
                "data": {
                    "bodega": bodega
                }
            },
            "columns": [
                {
                    "defaultContent": "<button class='table_view btn btn-secondary ocultar'><span class='fas fa-cart-plus'></span></button>"
                },
                {
                    "data": "image",
                    "orderable": false,
                    "render": function (data, type, row, meta) {
                        var defaultImageUrl = '<?php echo SERVERURL; ?>vistas/plantilla/img/products/image_preview.png';
                        var imageUrl = data ? '<?php echo SERVERURL; ?>vistas/plantilla/img/products/' + data : defaultImageUrl;
                        var safeTitle = (row && row.nombre) ? String(row.nombre).replace(/"/g, '&quot;') : 'Imagen';

                        var imgHtml = '<img class="table-image mr-2" src="' + imageUrl + '" alt="' + safeTitle + '" style="cursor:pointer;">';

                        var btnHtml = '<button type="button" class="btn btn-light btn-icon btn-xs btn-zoom iv-trigger"'
                            + ' data-iv-src="' + imageUrl + '"'
                            + ' data-iv-fallback="' + defaultImageUrl + '"'
                            + ' data-iv-title="' + safeTitle + '"'
                            + ' title="Ver imagen grande">'
                            + '<i class="fas fa-search-plus"></i>'
                            + '</button>';

                        return '<div class="d-flex align-items-center">' + imgHtml + btnHtml + '</div>';
                    }
                },
                {
                    "data": "barCode"
                },
                {
                    "data": "nombre"
                },
                {
                    "data": "cantidad",
                    "render": function (data, type) {
                        return comprasRenderBadgeSaldoProducto(data, type);
                    }
                },
                {
                    "data": "medida"
                },
                {
                    "data": "tipo_producto"
                },
                {
                    "data": "precio_compra",
                    "render": function (data, type) {
                        return comprasRenderPrecioProductoNormal(data, type);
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
                {
                    width: "2%",
                    targets: 0
                },
                {
                    width: "14%",
                    targets: 1
                },
                {
                    width: "14%",
                    targets: 2
                },
                {
                    width: "18%",
                    targets: 3
                },
                {
                    width: "12%",
                    targets: 4,
                    className: "text-center"
                },
                {
                    width: "10%",
                    targets: 5
                },
                {
                    width: "14%",
                    targets: 6
                },
                {
                    width: "12%",
                    targets: 7,
                    className: "text-right"
                }
            ],
            "buttons": [
                {
                    text: '<i class="fas fa-sync-alt fa-lg"></i> Actualizar',
                    titleAttr: 'Actualizar Productos',
                    className: 'table_actualizar btn btn-secondary ocultar',
                    action: function () {
                        listar_productos_compras_buscar();
                    }
                },
                {
                    text: '<i class="fas fas fa-plus fa-lg crear"></i> Crear',
                    titleAttr: 'Agregar Productos',
                    className: 'table_crear btn btn-primary ocultar',
                    action: function () {
                        modal_productos();
                    }
                }
            ],
            "drawCallback": function (settings) {
                getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());
            }
        });

        table_productos_compras_buscar.search('').draw();

        $('#buscar').focus();

        view_productos_busqueda_compras_dataTable("#DatatableProductosBusquedaCompra tbody",
            table_productos_compras_buscar);
    }

    function resetRowPurchase() {
        row = 0;
        $("#purchase-form #pucharse_row").val(0);
    }

    var row = 0;
    var view_productos_busqueda_compras_dataTable = function (tbody, table) {
        $(tbody).off("click", "button.table_view, td img");
        $(tbody).on("click", "button.table_view, td img", function (e) {

            e.preventDefault();

            /*if ($("#purchase-form #facturaPurchase").val() != "" && $("#purchase-form #proveedores_id").val() !=
                "" && $("#purchase-form #proveedor").val() != "" && $("#purchase-form #colaborador_id").val() !=
                "" && $("#purchase-form #colaborador").val() != "") {*/

            var data = table.row($(this).parents("tr")).data();

            //var row = $('#formulario_busqueda_productos_facturacion #row').val();

            $('#purchase-form #purchaseItem #bar-code-idPurchase_' + row).val(data.barCode);
            $('#purchase-form #purchaseItem #productos_idPurchase_' + row).val(data.productos_id);
            $('#purchase-form #purchaseItem #productNamePurchase_' + row).val(data.nombre);
            $('#purchase-form #purchaseItem #quantityPurchase_' + row).val(1);
            $('#purchase-form #purchaseItem #quantityPurchase_' + row).focus();
            //$('#purchase-form #purchaseItem #pricePurchase_' + row).val(data.precio_compra);
            $('#purchase-form #purchaseItem #medidaPurchase_' + row).val(data.medida);
        izzyComprasUnidad(row, data.medida, data.unidades_compra);
            $('#purchase-form #purchaseItem #bodegaPurchase_' + row).val(data.almacen_id);
            $('#purchase-form #purchaseItem #discountPurchase_' + row).val(0);
            $('#purchase-form #purchaseItem #isvPurchase_' + row).val(data.isv_compra);

            var isv = 0;
            var isv_total = 0;
            var porcentaje_isv = 0;
            var porcentaje_calculo = 0;
            var isv_neto = 0;

            if (data.isv_compra == 1) {
                porcentaje_isv = parseFloat(getPorcentajeISV("Compras") / 100);
                if ($('#purchase-form #taxAmountPurchase').val() == "" || $(
                        '#purchase-form #taxAmountPurchase').val() == 0) {
                    porcentaje_calculo = (parseFloat(data.precio_compra) * porcentaje_isv).toFixed(2);
                    isv_neto = porcentaje_calculo;
                    $('#purchase-form #taxAmountPurchase').val(porcentaje_calculo);
                    $('#purchase-form #purchaseItem #valor_isvPurchase_' + row).val(porcentaje_calculo);
                } else {
                    isv_total = parseFloat($('#purchase-form #taxAmountPurchase').val());
                    porcentaje_calculo = (parseFloat(data.precio_compra) * porcentaje_isv).toFixed(2);
                    isv_neto = parseFloat(isv_total) + parseFloat(porcentaje_calculo);
                    $('#purchase-form #taxAmountPurchase').val(isv_neto);
                    $('#purchase-form #purchaseItem #valor_isvPurchase_' + row).val(porcentaje_calculo);
                }
            }

            calculateTotalCompras();
            addRowCompras();
            $('#modal_buscar_productos_compras').modal('hide');
            row++;
        });
    }
    //FIN BUSQUEDA PRODUCTOS COMPRAS

    $(document).ready(function () {
        $("#purchase-form #purchaseItem").on('blur', '.buscar_cantidad_purchase', function () {
            var row_index = $(this).closest("tr").index();
            var col_index = $(this).closest("td").index();
            var impuesto_compra = parseFloat($('#purchase-form #purchaseItem #isvPurchase_' + row_index)
                .val());
            var cantidad = parseFloat($('#purchase-form #purchaseItem #quantityPurchase_' + row_index)
                .val());
            var precio = parseFloat($('#purchase-form #purchaseItem #pricePurchase_' + row_index)
        .val());
            var total = parseFloat($('#purchase-form #purchaseItem #totalPurchase_' + row_index).val());
            var isv = 0;
            var isv_total = 0;
            var porcentaje_isv = 0;
            var porcentaje_calculo = 0;
            var isv_neto = 0;

            if (impuesto_compra == 1) {

                porcentaje_isv = parseFloat(getPorcentajeISV("Compras") / 100);

                if (total == "" || total == 0) {

                    porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad) * porcentaje_isv)
                        .toFixed(2);

                    isv_neto = parseFloat(porcentaje_calculo).toFixed(2);

                    $('#purchase-form #purchaseItem #valor_isvPurchase_' + row_index).val(
                        porcentaje_calculo);

                } else {

                    isv_total = parseFloat($('#purchase-form #taxAmountPurchase').val());

                    porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad) * porcentaje_isv)
                        .toFixed(2);

                    isv_neto = parseFloat(isv_total) + parseFloat(porcentaje_calculo);

                    $('#purchase-form #purchaseItem #valor_isvPurchase_' + row_index).val(
                        porcentaje_calculo);

                }

            }



            calculateTotalCompras();

        });

    });



    $(document).ready(function () {

        $("#purchase-form #purchaseItem").on('keyup', '.buscar_cantidad_purchase', function () {

            var row_index = $(this).closest("tr").index();

            var col_index = $(this).closest("td").index();



            var impuesto_compra = parseFloat($('#purchase-form #purchaseItem #isvPurchase_' + row_index)
                .val());

            var cantidad = parseFloat($('#purchase-form #purchaseItem #quantityPurchase_' + row_index)
                .val());

            var precio = parseFloat($('#purchase-form #purchaseItem #pricePurchase_' + row_index)
        .val());

            var total = parseFloat($('#purchase-form #purchaseItem #totalPurchase_' + row_index).val());



            var isv = 0;

            var isv_total = 0;

            var porcentaje_isv = 0;

            var porcentaje_calculo = 0;

            var isv_neto = 0;



            if (impuesto_compra == 1) {

                porcentaje_isv = parseFloat(getPorcentajeISV("Compras") / 100);

                if (total == "" || total == 0) {

                    porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad) * porcentaje_isv)
                        .toFixed(2);

                    isv_neto = parseFloat(porcentaje_calculo).toFixed(2);

                    $('#purchase-form #purchaseItem #valor_isvPurchase_' + row_index).val(
                        porcentaje_calculo);

                } else {

                    isv_total = parseFloat($('#purchase-form #taxAmountPurchase').val());

                    porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad) * porcentaje_isv)
                        .toFixed(2);

                    isv_neto = parseFloat(isv_total) + parseFloat(porcentaje_calculo);

                    $('#purchase-form #purchaseItem #valor_isvPurchase_' + row_index).val(
                        porcentaje_calculo);

                }

            }



            calculateTotalCompras();

        });

    });



    $(document).ready(function () {

        $("#purchase-form #purchaseItem").on('blur', '.buscar_price_purchase', function () {

            var row_index = $(this).closest("tr").index();

            var col_index = $(this).closest("td").index();



            var impuesto_compra = parseFloat($('#purchase-form #purchaseItem #isvPurchase_' + row_index)
                .val());

            var cantidad = parseFloat($('#purchase-form #purchaseItem #quantityPurchase_' + row_index)
                .val());

            var precio = parseFloat($('#purchase-form #purchaseItem #pricePurchase_' + row_index)
        .val());

            var total = parseFloat($('#purchase-form #purchaseItem #totalPurchase_' + row_index).val());



            var isv = 0;

            var isv_total = 0;

            var porcentaje_isv = 0;

            var porcentaje_calculo = 0;

            var isv_neto = 0;



            if (impuesto_compra == 1) {

                porcentaje_isv = parseFloat(getPorcentajeISV("Compras") / 100);

                if (total == "" || total == 0) {

                    porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad) * porcentaje_isv)
                        .toFixed(2);

                    isv_neto = parseFloat(porcentaje_calculo).toFixed(2);

                    $('#purchase-form #purchaseItem #valor_isvPurchase_' + row_index).val(
                        porcentaje_calculo);

                } else {

                    isv_total = parseFloat($('#purchase-form #taxAmountPurchase').val());

                    porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad) * porcentaje_isv)
                        .toFixed(2);

                    isv_neto = parseFloat(isv_total) + parseFloat(porcentaje_calculo);

                    $('#purchase-form #purchaseItem #valor_isvPurchase_' + row_index).val(
                        porcentaje_calculo);

                }

            }



            calculateTotalCompras();

        });

    });



    $(document).ready(function () {

        $("#purchase-form #purchaseItem").on('keyup', '.buscar_price_purchase', function () {

            var row_index = $(this).closest("tr").index();

            var col_index = $(this).closest("td").index();



            var impuesto_compra = parseFloat($('#purchase-form #purchaseItem #isvPurchase_' + row_index)
                .val());

            var cantidad = parseFloat($('#purchase-form #purchaseItem #quantityPurchase_' + row_index)
                .val());

            var precio = parseFloat($('#purchase-form #purchaseItem #pricePurchase_' + row_index)
        .val());

            var total = parseFloat($('#purchase-form #purchaseItem #totalPurchase_' + row_index).val());



            var isv = 0;

            var isv_total = 0;

            var porcentaje_isv = 0;

            var porcentaje_calculo = 0;

            var isv_neto = 0;



            if (impuesto_compra == 1) {

                porcentaje_isv = parseFloat(getPorcentajeISV("Compras") / 100);

                if (total == "" || total == 0) {

                    porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad) * porcentaje_isv)
                        .toFixed(2);

                    isv_neto = parseFloat(porcentaje_calculo).toFixed(2);

                    $('#purchase-form #purchaseItem #valor_isvPurchase_' + row_index).val(
                        porcentaje_calculo);

                } else {

                    isv_total = parseFloat($('#purchase-form #taxAmountPurchase').val());

                    porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad) * porcentaje_isv)
                        .toFixed(2);

                    isv_neto = parseFloat(isv_total) + parseFloat(porcentaje_calculo);

                    $('#purchase-form #purchaseItem #valor_isvPurchase_' + row_index).val(
                        porcentaje_calculo);

                }

            }

            calculateTotalCompras();

        });

    });

    function generarFilaCompra(count) {
        let htmlRow = '<tr>';
        htmlRow += '<td><input class="itemRowPurchase" type="checkbox"></td>';

        // Código del producto
        htmlRow += '<td><div class="input-group mb-3"><div class="input-group-prepend">';
        htmlRow +=
            '<button type="button" data-toggle="modal" class="btn btn-link buscar_productos_purchase p-0" data-toggle="tooltip" data-placement="top" title="Búsqueda de Productos" id="icon-search-bar_' +
            count + '">';
        htmlRow += '<i class="fas fa-search icon-color" style="font-size: 0.875rem;"></i></button></div>';
        htmlRow += '<input type="text" name="bar-code-idPurchase[]" id="bar-code-idPurchase_' + count +
            '" class="form-control product-bar-codePurchase inputfield-details1" placeholder="Código del Producto" autocomplete="off"></div></td>';

        // Nombre del producto y campos ocultos
        htmlRow += '<td><div class="input-group mb-3">';
        htmlRow += '<input type="hidden" name="isvPurchase[]" id="isvPurchase_' + count +
            '" class="form-control" autocomplete="off">';
        htmlRow += '<input type="hidden" name="valor_isvPurchase[]" id="valor_isvPurchase_' + count +
            '" class="form-control" autocomplete="off">';
        htmlRow += '<input type="hidden" name="productos_idPurchase[]" id="productos_idPurchase_' + count +
            '" class="form-control" autocomplete="off">';
        htmlRow += '<input type="text" name="productNamePurchase[]" id="productNamePurchase_' + count +
            '" class="form-control" autocomplete="off"></div></td>';

        // Cantidad
        htmlRow += '<td><input type="number" name="quantityPurchase[]" id="quantityPurchase_' + count +
            '" class="buscar_cantidad_purchase form-control" autocomplete="off" step="0.000001" min="0.000001"></td>';

        // Almacén (select)
        htmlRow += '<td><select id="almacenPurchase_' + count +
            '" name="almacenPurchase[]" class="selectpicker" required title="Almacén" data-live-search="true" data-size="5"></select></td>';

        // Campos ocultos y fecha de vencimiento
        htmlRow += '<td style="display: none;"><input type="hidden" name="unidadPurchase[]" id="unidadPurchase_' + count + '" value="">';
        htmlRow += '<input type="hidden" name="medidaPurchase[]" id="medidaPurchase_' +
            count + '" readonly class="form-control buscar_medida_purchase" autocomplete="off">';
        htmlRow += '<input type="hidden" name="bodegaPurchase[]" id="bodegaPurchase_' + count +
            '" class="buscar_bodega_purchase form-control"></td>';

        htmlRow += '<td><input type="date" name="vencimientoPurchase[]" id="vencimientoPurchase_' + count +
            '" class="form-control buscar_medida_purchase" autocomplete="off"></td>';

        // Precio unitario
        htmlRow += '<td><input type="number" name="pricePurchase[]" id="pricePurchase_' + count +
            '" class="buscar_price_purchase form-control" autocomplete="off" step="0.01"></td>';

        // ISV
        htmlRow += '<td><input type="number" name="isvPurchaseWrite[]" id="isvPurchaseWrite_' + count +
            '" class="form-control" autocomplete="off" step="0.01"></td>';

        // Descuento
        htmlRow += '<td><input type="number" name="discountPurchase[]" id="discountPurchase_' + count +
            '" class="form-control" autocomplete="off" step="0.01"></td>';

        // Total
        htmlRow += '<td><input type="number" name="totalPurchase[]" id="totalPurchase_' + count +
            '" class="form-control total" readonly autocomplete="off" step="0.01"></td>';

        htmlRow += '</tr>';
        return htmlRow;
    }

    function limpiarTablaCompras() {
        document.getElementById('purchase-form')?.dispatchEvent(new Event('izzy:form-baseline',{bubbles:true}));
        $("#purchase-form #purchaseItem > tbody").empty();
        let count = 0;
        $('#purchaseItem').append(generarFilaCompra(count));
        $("#purchase-form .tableFixHead").scrollTop(function () { return this.scrollHeight; });
        $("#purchase-form #purchaseItem #bar-code-idPurchase_" + count).focus();
    }

    function addRowCompras() {
        let count = parseInt($("#purchase-form #pucharse_row").val()) + 1;
        $('#purchaseItem').append(generarFilaCompra(count));

        // MOVER SCROLL FACTURA AL FINAL
        $("#purchase-form .tableFixHead").scrollTop(function () { return this.scrollHeight; });
        $("#purchase-form #purchaseItem #bar-code-idPurchase_" + count).focus();

        if (count > 0) {
            let icon_search = count - 1;
            $("#purchase-form #purchaseItem #icon-search-bar_" + icon_search).hide();
        }

        $("#purchase-form #pucharse_row").val(count);

        // Inicializar componentes adicionales
        getMedida(count);
        getAlmacenProductos(count);

        // Asignar el evento 'input' dinámicamente para cada nueva fila
        $("#bar-code-idPurchase_" + count).on("input", function() {
            checkBarcode(count);
        });
        
        // Asegurarnos que el campo Almacén no sea obligatorio inicialmente en la nueva fila
        $("#almacenPurchase_" + count).removeAttr('required');
    }

    // Función para manejar el cambio en el código de barras y habilitar/inhabilitar el campo 'Almacén'
    function checkBarcode(count) {
        var barcodeInput = $("#bar-code-idPurchase_" + count).val();
        var almacenSelect = $("#almacenPurchase_" + count);

        if (barcodeInput.trim() !== "") {
            // Si el código de barras tiene algún valor, hacemos el campo 'Almacén' obligatorio
            almacenSelect.attr('required', true);
        } else {
            // Si el código de barras está vacío, quitamos la obligación del campo 'Almacén'
            almacenSelect.removeAttr('required');
        }
    }

    // Función para validar todos los campos antes de enviar el formulario
    function validatePurchaseForm() {
        let isValid = true;
        const count = parseInt($("#purchase-form #pucharse_row").val());
        
        for (let i = 0; i <= count; i++) {
            const barcodeInput = $("#bar-code-idPurchase_" + i).val();
            const almacenSelect = $("#almacenPurchase_" + i);
            
            if (barcodeInput && barcodeInput.trim() !== "") {
                // Si hay código de barras, verificar que el almacén esté seleccionado
                if (!almacenSelect.val()) {
                    isValid = false;
                    almacenSelect.addClass('is-invalid');
                } else {
                    almacenSelect.removeClass('is-invalid');
                }
            } else {
                almacenSelect.removeClass('is-invalid');
            }
        }
        
        return isValid;
    }

    // Asignar la validación al evento submit del formulario
    $("#purchase-form").on("submit", function(e) {
        if (!validatePurchaseForm()) {
            e.preventDefault();
            alert("Por favor complete todos los campos obligatorios");
        }
    });


    $(document).ready(function () {

        $(document).on('click', '#checkAllPurchase', function () {

            $(".itemRowPurchase").attr("checked", this.checked);

        });

        $(document).on('click', '.itemRowPurchase', function () {

            if ($('.itemRowPurchase:checked').length == $('.Purchase').length) {

                $('#checkAllPurchase').attr('checked', true);

            } else {

                $('#checkAllPurchase').attr('checked', false);

            }

        });

        var count = $(".itemRowPurchase").length;

        $(document).on('click', '#addRowsPurchase', function () {
            if ($("#purchase-form #proveedor").val() != "") {
                addRowCompras();
            } else {
                showNotify('error', 'Error',
                    'Lo sentimos no puede agregar más filas, debe seleccionar un usuario antes de poder continuar'
                    );
            }
        });

        $(document).on('click', '#removeRowsPurchase', function () {

            if ($('.itemRowPurchase ').is(':checked')) {

                $(".itemRowPurchase:checked").each(function () {

                    $(this).closest('tr').remove();

                    count--;

                });

                $('#checkAllPurchase').attr('checked', false);

                calculateTotalCompras();

            } else {
                showNotify('error', 'Error',
                    'Lo sentimos debe seleccionar un fila antes de intentar eliminarla');
            }
        });

        $(document).on('blur', "[id^=quantityPurchase_]", function () {
            calculateTotalCompras();
        });

        $(document).on('keyup', "[id^=quantityPurchase_]", function () {
            calculateTotalCompras();
        });

        $(document).on('blur', "[id^=pricePurchase_]", function () {
            calculateTotalCompras();
        });

        $(document).on('keyup', "[id^=pricePurchase_]", function () {
            calculateTotalCompras();
        });

        $(document).on('blur', "[id^=discountPurchase_]", function () {
            calculateTotalCompras();
        });

        $(document).on('keyup', "[id^=discountPurchase_]", function () {
            calculateTotalCompras();
        });

        $(document).on('keyup', "[id^=isvPurchaseWrite_]", function () {
            calculateTotalCompras();
        });

        $(document).on('blur', "[id^=isvPurchaseWrite_]", function () {
            calculateTotalCompras();
        });

        $(document).on('blur', "#taxRatePurchase", function () {
            calculateTotalCompras();
        });

        $(document).on('blur', "#amountPaidPurchase", function () {

            var amountPaid = $(this).val();

            var totalAftertax = $('#totalAftertaxPurchase').val();

            if (amountPaid && totalAftertax) {

                totalAftertax = totalAftertax - amountPaid;

                $('#amountDuePurchase').val(totalAftertax);

            } else {

                $('#amountDuePurchase').val(totalAftertax);

            }

        });

        $(document).on('click', '.deleteInvoicePurchase', function () {

            var id = $(this).attr("id");

            if (confirm("Are you sure you want to remove this?")) {

                $.ajax({

                    url: "action.php",

                    method: "POST",

                    dataType: "json",

                    data: {
                        id: id,
                        action: 'delete_invoice'
                    },
                    success: function (response) {
                        if (response.status == 1) {
                            $('#' + id).closest("tr").remove();
                        }
                    }
                });
            } else {
                return false;
            }
        });

    });


    function calculateTotalCompras() {
        var totalAmount = 0;
        var totalDiscount = 0;
        var totalISV = 0;
        var totalGeneral = 0;
        var isv = 0;

        $("[id^='pricePurchase_']").each(function () {
            var id = $(this).attr('id');
            id = id.replace("pricePurchase_", '');
            var price = $('#pricePurchase_' + id).val();
            var isv_calculo = $('#valor_isvPurchase_' + id).val();
            var discount = $('#discountPurchase_' + id).val();
            var quantity = $('#quantityPurchase_' + id).val();
            var isv = $('#isvPurchaseWrite_' + id).val();

            console.log(isv + "<br/>");

            if (!discount) {
                discount = 0;
            }

            if (!quantity) {
                quantity = 1;
            }

            if (!isv_calculo) {
                isv_calculo = 0;
            }

            if (!isv) {
                isv = 0;
            }

            var total = ((price * quantity) + parseFloat(isv) - discount);
            var total1 = (price * quantity);
            $('#totalPurchase_' + id).val(parseFloat(total));
            totalAmount += total1;
            totalGeneral += (price * quantity);
            totalISV += parseFloat(isv);

            console.log(totalISV + "<br/>");

            totalDiscount += parseFloat(discount);
        });

        $('#subTotalPurchase').val(parseFloat(totalAmount).toFixed(2));
        $('#subTotalFooterPurchase').val(parseFloat(totalAmount).toFixed(2));
        $('#taxDescuentoPurchase').val(parseFloat(totalDiscount).toFixed(2));
        $('#taxDescuentoFooterPurchase').val(parseFloat(totalDiscount).toFixed(2));

        var taxRate = $("#taxRatePurchase").val();
        var subTotal = $('#subTotalPurchase').val();

        if (subTotal) {
            $('#subTotalImportePurchase').val(parseFloat(totalGeneral).toFixed(2));
            $('#taxAmountPurchase').val(parseFloat(totalISV).toFixed(2));

            $('#taxAmountFooterPurchase').val(parseFloat(totalISV).toFixed(2));

            subTotal = (parseFloat(subTotal) + parseFloat($('#taxAmountPurchase').val())) - parseFloat(totalDiscount);

            $('#totalAftertaxPurchase').val(parseFloat(subTotal).toFixed(2));

            $('#totalAftertaxFooterPurchase').val(parseFloat(subTotal).toFixed(2));

            var amountPaid = $('#amountPaidPurchase').val();

            var totalAftertax = $('#totalAftertaxPurchase').val();

            if (amountPaid && totalAftertax) {

                totalAftertax = totalAftertax - amountPaid;

                $('#amountDuePurchase').val(totalAftertax);

            } else {

                $('#amountDuePurchase').val(subTotal);

            }

        }

    }

    function cleanFooterValuePurchase() {
        $('#subTotalFooterPurchase').val("");
        $('#taxDescuentoFooterPurchase').val("");
        $('#taxAmountFooterPurchase').val("");
        $('#totalAftertaxFooterPurchase').val("");
    }


    $('#purchase-form #notesPurchase').keyup(function () {
        var max_chars = 2000;
        var chars = $(this).val().length;
        var diff = max_chars - chars;

        $('#purchase-form #charNum_notasPurchase').html(diff + ' Caracteres');

        if (diff == 0) {
            return false;
        }

    });

    function caracteresNotasCompras() {
        var max_chars = 2000;
        var chars = $('#purchase-form #notesPurchase').val().length;
        var diff = max_chars - chars;
        $('#purchase-form #charNum_notasPurchase').html(diff + ' Caracteres');
        if (diff == 0) {
            return false;
        }
    }

    $('#purchase-form #label_tipoPurchase').html("Contado");

    $('#purchase-form .switch').change(function () {
        if ($('input[name=tipoPurchase]').is(':checked')) {
            $('#purchase-form #label_tipoPurchase').html("Contado");
            return true;
        } else {
            $('#purchase-form #label_tipoPurchase').html("Crédito");
            return false;
        }
    });

    function getProveedores() {
        $.ajax({
            url: "<?php echo SERVERURL; ?>core/getProveedores.php",
            type: "POST",
            dataType: "json",
            success: function (response) {
                const select = $('#purchase-form #proveedor');
                select.empty();

                if (response.success) {
                    response.data.forEach(proveedor => {
                        select.append(`
                        <option value="${proveedor.proveedores_id}" 
                                data-subtext="${proveedor.rtn || 'Sin RTN'}">
                            ${proveedor.nombre}
                        </option>
                    `);
                    });

                    // Agrega este evento para actualizar el campo oculto
                    select.on('change', function () {
                        $('#proveedores_id').val($(this).val());
                    });
                } else {
                    select.append('<option value="">No hay proveedores disponibles</option>');
                }

                select.selectpicker('refresh');
            },
            error: function (xhr) {
                showNotify("error", "Error", "Error de conexión al cargar proveedores");
                $('#purchase-form #proveedor').html('<option value="">Error al cargar</option>');
                $('#purchase-form #proveedor').selectpicker('refresh');
            }
        });
    }

    function getAlmacenProductos(index) {
        var url = '<?php echo SERVERURL;?>core/getAlmacenCompras.php';

        $.ajax({
            type: "POST",
            url: url,
            async: true,
            success: function (data) {
                $('#purchase-form #almacenPurchase_' + index).html("");
                $('#purchase-form #almacenPurchase_' + index).html(data);
                $('#purchase-form #almacenPurchase_' + index).selectpicker('refresh');
            }
        });
    }


    $("#purchase-form #proveedor").on('change', function () {
        $('#purchase-form #proveedores_id').val($('#purchase-form #proveedor').val());
    });

    function getColaboradores() {
        $.ajax({
            url: "<?php echo SERVERURL; ?>core/getColaboradores.php",
            type: "POST",
            dataType: "json",
            success: function (response) {
                const select = $('#purchase-form #colaborador');
                select.empty();

                if (response.success) {
                    response.data.forEach(colaborador => {
                        select.append(`
                        <option value="${colaborador.colaboradores_id}" 
                                data-subtext="${colaborador.identidad || 'Sin identidad'}">
                            ${colaborador.nombre}
                        </option>
                    `);
                    });

                    // Seleccionar usuario del sistema sin bloquear la interfaz.
                    getuUuarioSistema().done(function (usuarioSistema) {
                        select.val(String(usuarioSistema || '').trim());
                        select.selectpicker('refresh');
                    });

                } else {
                    select.append('<option value="">No hay colaboradores disponibles</option>');
                    select.selectpicker('refresh');
                }
            },
            error: function (xhr) {
                showNotify("error", "Error", "Error de conexión al cargar colaboradores");
                $('#purchase-form #colaborador').html('<option value="">Error al cargar</option>');
                $('#purchase-form #colaborador').selectpicker('refresh');
            }
        });
    }

    function getuUuarioSistema() {
        var url = '<?php echo SERVERURL;?>core/editarUsarioSistema.php';
        return $.ajax({
            type: 'POST',
            url: url
        }).then(function (valores) {
            var UsuarioSistema = '';

            try {
                var datos = JSON.parse(valores);
                UsuarioSistema = datos[0];
            } catch (e) {
                console.error("Error al parsear JSON del usuario del sistema:", valores);
            }

            return UsuarioSistema;
        }, function () {
            return '';
        });
    }


    $("#purchase-form #colaborador").on('change', function () {
        $('#purchase-form #colaborador_id').val($('#purchase-form #colaborador').val());
    });


    //INICIO INGRESO POR ESCANER
    $(document).ready(function () {
        $("#purchase-form #purchaseItem").on('keydown', '.product-bar-codePurchase', function (event) {

            var row_index = $(this).closest("tr").index();

            if (event.which === 10 || event.which === 13) {
                manejarPresionEnterCompras(row_index);
            }

            if (event.which === 43 || event.which === 45) {
                manejarPresionTeclaMasMenosCompras(event.which, row_index);
            }
        });
    });

    function manejarPresionEnterCompras(row_index) {
        event.preventDefault();

        $(".product-bar-codePurchase").focus();

        var barCodeInput = $("#purchase-form #purchaseItem #bar-code-idPurchase_" + row_index);
        var barcode = barCodeInput.val();

        if (barcode !== "") {
            var url = '<?php echo SERVERURL;?>core/getProductoBarCode.php';
            var element = barcode.split('*');
            var cantidad = element[0] || 1;
            var barcodeValue = element[1] || cantidad;

            $.ajax({
                type: 'POST',
                url: url,
                data: {barcode: barcodeValue, contexto: 'compras'},
                dataType: 'json',
                success: function (producto) {

                    if (producto.productos_id) {
                        $("#purchase-form #purchaseItem #bar-code-idPurchase_" + row_index).val(barcode);

                        // Verificar si el valor ingresado contiene un '*'
                        if (barcode.includes('*')) {
                            var parts = barcode.split('*');
                            var cantidad = parseFloat(parts[0]) || 1;
                            var nuevoBarcode = parts[1];

                            // Asignar la cantidad y el código del producto a los campos correspondientes
                            $("#purchase-form #purchaseItem #quantityPurchase_" + row_index).val(cantidad);
                            $("#purchase-form #purchaseItem #bar-code-idPurchase_" + row_index).val(
                                nuevoBarcode);
                        } else {
                            // Si no hay '*', asumir que la cantidad es 1 y el código es el valor ingresado
                            $("#purchase-form #purchaseItem #quantityPurchase_" + row_index).val(1);
                            $("#purchase-form #purchaseItem #bar-code-idPurchase_" + row_index).val(
                            barcode);
                        }

                        $("#purchase-form #purchaseItem #productNamePurchase_" + row_index).val(producto.nombre);
                        $("#purchase-form #purchaseItem #pricePurchase_" + row_index).val(producto.precio_compra);
                        $("#purchase-form #purchaseItem #precio_real_" + row_index).val(producto.precio_compra);
                        $("#purchase-form #purchaseItem #productos_idPurchase_" + row_index).val(producto.productos_id);
                        $("#purchase-form #purchaseItem #isvPurchaseWrite_" + row_index).val(producto.isv_compra);
                        $('#purchase-form #purchaseItem #medidaPurchase_' + row_index).val(producto.medida);
                        izzyComprasUnidad(row_index, producto.medida, producto.unidades_compra);
                        $('#purchase-form #purchaseItem #discountPurchase_' + row_index).val(0);

                        var impuesto_venta = parseFloat($(
                            '#purchase-form #purchaseItem #isvPurchaseWrite_' +
                            row_index).val());
                        var cantidad1 = parseFloat($('#purchase-form #purchaseItem #quantityPurchase_' +
                            row_index).val());
                        var precio = parseFloat($('#purchase-form #purchaseItem #pricePurchase_' +
                                row_index)
                            .val());
                        var total = parseFloat($('#purchase-form #purchaseItem #totalPurchase_' + row_index)
                            .val());

                        var isv = 0;
                        var isv_total = 0;
                        var porcentaje_isv = 0;
                        var porcentaje_calculo = 0;
                        var isv_neto = 0;

                        if (impuesto_venta == 1) {
                            porcentaje_isv = parseFloat(getPorcentajeISV("Compras") / 100);

                            if (total == "" || total == 0) {
                                porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad1) *
                                    porcentaje_isv).toFixed(2);
                                isv_neto = parseFloat(porcentaje_calculo).toFixed(2);
                                $('#purchase-form #purchaseItem #isvPurchaseWrite_' + row_index).val(
                                    porcentaje_calculo);
                            } else {
                                isv_total = parseFloat($('#purchaseItem-form #taxAmount').val());
                                porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad1) *
                                    porcentaje_isv).toFixed(2);
                                isv_neto = parseFloat(isv_total) + parseFloat(porcentaje_calculo);
                                $('#purchase-form #purchaseItem #isvPurchaseWrite_' + row_index).val(
                                    porcentaje_calculo);
                            }
                        }

                        addRowCompras();

                        if (row_index > 0) {
                            var icon_search = row_index - 1;
                        }

                        $("#purchase-form #purchaseItem #icon-search-bar_" + row_index).hide();
                        $("#purchase-form #purchaseItem #icon-search-bar_" + icon_search).hide();

                        calculateTotalCompras();
                    } else {
                        showNotify('error', 'Error', 'Producto no encontrado, por favor corregir');
                        $("#purchase-form #purchaseItem #bar-code-id_" + row_index).val("");
                    }
                }
            });
        }
    }

    function facturarEnCeroAlmacen(almacen_id) {

        var url = '<?php echo SERVERURL; ?>core/getFacturarCeroAlmacen.php';
        return $.ajax({
            type: 'POST',
            url: url,
            data: 'almacen_id=' + almacen_id
        }).then(function (res) {
            return res;
        }, function () {
            return false;
        });
    }

    function manejarPresionTeclaMasMenosCompras(codigoTecla, row_index) {
        event.preventDefault();
        var cantidadInput = $("#purchase-form #itemRowPurchase #quantity_" + row_index);
        var cantidad = parseFloat(cantidadInput.val()) || 1;

        if (codigoTecla === 43) { // Tecla de suma
            cantidad++;
        } else if (codigoTecla === 45) { // Tecla de resta
            cantidad = Math.max(cantidad - 1, 1);
        }

        cantidadInput.val(cantidad);

        var impuesto_venta = parseFloat($('#purchase-form #itemRowPurchase #isv_' + row_index).val());
        var cantidad1 = parseFloat($('#purchase-form #itemRowPurchase #quantity_' + row_index).val());
        var precio = parseFloat($('#purchase-form #itemRowPurchase #price_' + row_index).val());
        var total = parseFloat($('#purchase-form #itemRowPurchase #total_' + row_index).val());

        var isv = 0;
        var isv_total = 0;
        var porcentaje_isv = 0;
        var porcentaje_calculo = 0;
        var isv_neto = 0;

        if (impuesto_venta == 1) {
            porcentaje_isv = parseFloat(getPorcentajeISV("Facturas") / 100);

            if (total == "" || total == 0) {
                porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad1) * porcentaje_isv).toFixed(2);
                isv_neto = parseFloat(porcentaje_calculo).toFixed(2);
                $('#purchase-form #itemRowPurchase #valor_isv_' + row_index).val(porcentaje_calculo);
            } else {
                isv_total = parseFloat($('#purchase-form #taxAmount').val());
                porcentaje_calculo = (parseFloat(precio) * parseFloat(cantidad1) * porcentaje_isv).toFixed(2);
                isv_neto = parseFloat(isv_total) + parseFloat(porcentaje_calculo);
                $('#purchase-form #itemRowPurchase #valor_isv_' + row_index).val(porcentaje_calculo);
            }
        }

        calculateTotalFacturas();
    }
    //FIN INGRESO POR ESCANER

    /* =========================================================
       IZZY | LISTADOS DIV PREMIUM
       Sin DataTable visible. Mantiene endpoints y acciones.
       ========================================================= */
    function izzyListEscape(value) {
        return $('<div>').text(value === null || value === undefined ? '' : String(value)).html();
    }

    function izzyListNumber(value) {
        if (typeof value === 'string') {
            value = value.replace(/L\./g,'').replace(/L/g,'').replace(/,/g,'').replace(/<[^>]*>/g,'').trim();
        }
        value = parseFloat(value || 0);
        return isNaN(value) ? 0 : value;
    }

    function izzyListMoney(value) {
        return 'L. ' + izzyListNumber(value).toLocaleString('es-HN', {
            minimumFractionDigits:2,
            maximumFractionDigits:2
        });
    }

    function izzyListRows(response) {
        if (typeof response === 'string') {
            try { response = JSON.parse(response); } catch(e) { return []; }
        }
        if (Array.isArray(response)) return response;
        if (response && Array.isArray(response.data)) return response.data;
        if (response && Array.isArray(response.aaData)) return response.aaData;
        return [];
    }

    function izzyListSearchText(row) {
        try { return JSON.stringify(row || {}).toLowerCase(); }
        catch(e) { return ''; }
    }

    function izzyMiniField(label, value) {
        return '<div class="fm-mini-field">' +
            '<span class="fm-mini-field-label">'+izzyListEscape(label)+'</span>' +
            '<span class="fm-mini-field-value">'+value+'</span>' +
        '</div>';
    }

    function izzyEmptyList() {
        return '<div class="fm-empty"><i class="fas fa-inbox"></i><strong>Sin registros</strong><span>No hay información que coincida con los criterios actuales.</span></div>';
    }

    function izzyProductImageHtml(row) {
        var fallback = '<?php echo SERVERURL; ?>vistas/plantilla/img/products/image_preview.png';
        var src = row && row.image
            ? '<?php echo SERVERURL; ?>vistas/plantilla/img/products/' + row.image
            : fallback;
        var title = izzyListEscape((row && row.nombre) || 'Producto');

        return '<div class="fm-product-image-wrap">' +
            '<img class="fm-product-image izzy-select-product-image" src="'+src+'" alt="'+title+'">' +
            '<button type="button" class="fm-product-zoom iv-trigger" data-iv-src="'+src+'" data-iv-fallback="'+fallback+'" data-iv-title="'+title+'" title="Ver imagen grande">' +
                '<i class="fas fa-search-plus"></i>' +
            '</button>' +
        '</div>';
    }

    function izzyApplyPermissions() {
        try {
            if (typeof getPermisosTipoUsuarioAccesosTable === 'function' &&
                typeof getPrivilegioTipoUsuario === 'function') {
                getPermisosTipoUsuarioAccesosTable(getPrivilegioTipoUsuario());
            }
        } catch(e) {}
    }

    function izzyCreateState(cfg) {
        return $.extend({
            rows:[],
            filtered:[],
            page:1,
            pageSize:10,
            view:'detalle',
            search:'',
            grid:'1fr',
            columns:[],
            renderMini:null,
            renderDetail:null,
            onSelect:null
        }, cfg || {});
    }

    function izzyFilterState(state) {
        var q = String(state.search || '').trim().toLowerCase();
        state.filtered = !q ? state.rows.slice() : state.rows.filter(function(row) {
            return izzyListSearchText(row).indexOf(q) !== -1;
        });
        var pages = Math.max(1, Math.ceil(state.filtered.length / state.pageSize));
        if (state.page > pages) state.page = pages;
        if (state.page < 1) state.page = 1;
    }

    function izzyRenderPagination(state) {
        var pages = Math.max(1, Math.ceil(state.filtered.length / state.pageSize));
        var html = '';
        function btn(label,page,disabled,active) {
            html += '<button type="button" data-page="'+page+'" '+(disabled?'disabled':'')+' class="'+(active?'active':'')+'">'+label+'</button>';
        }
        btn('<i class="fas fa-angle-double-left"></i> Inicio',1,state.page===1,false);
        btn('<i class="fas fa-angle-left"></i> Anterior',state.page-1,state.page===1,false);
        var from = Math.max(1,state.page-2);
        var to = Math.min(pages,from+4);
        from = Math.max(1,to-4);
        for(var p=from;p<=to;p++) btn(String(p),p,false,p===state.page);
        btn('Siguiente <i class="fas fa-angle-right"></i>',state.page+1,state.page===pages,false);
        btn('Final <i class="fas fa-angle-double-right"></i>',pages,state.page===pages,false);

        $(state.pagination).html(html)
            .off('click.izzyList','button[data-page]')
            .on('click.izzyList','button[data-page]',function(){
                if(this.disabled || $(this).hasClass('active')) return;
                state.page = parseInt($(this).attr('data-page'),10) || 1;
                izzyRenderState(state);
            });
    }

    function izzyRenderState(state) {
        izzyFilterState(state);

        var start = (state.page-1) * state.pageSize;
        var pageRows = state.filtered.slice(start,start+state.pageSize);
        var html = '';

        if (!pageRows.length) {
            html = izzyEmptyList();
        } else if (state.view === 'miniatura') {
            html = pageRows.map(function(row,idx){
                return state.renderMini(row,start+idx);
            }).join('');
        } else {
            html = '<div class="fm-detail-header" style="grid-template-columns:'+state.grid+'">' +
                state.columns.map(function(c){return '<div class="fm-cell '+(c.cls||'')+'">'+izzyListEscape(c.label)+'</div>';}).join('') +
            '</div>' +
            pageRows.map(function(row,idx){
                return state.renderDetail(row,start+idx);
            }).join('');
        }

        $(state.list).toggleClass('fm-view-miniatura',state.view==='miniatura').html(html);
        $(state.info).text(state.filtered.length
            ? 'Mostrando '+(start+1)+' a '+Math.min(start+pageRows.length,state.filtered.length)+' de '+state.filtered.length+' registros'
            : '0 registros');

        izzyRenderPagination(state);
        izzyApplyPermissions();

        $(state.modal).find('.fm-view-btn')
            .removeClass('active')
            .filter('[data-view="'+state.view+'"]').addClass('active');
    }

    function izzyBindState(state) {
        $(document)
            .off('input.izzyList',state.searchInput)
            .on('input.izzyList',state.searchInput,function(){
                state.search = $(this).val() || '';
                state.page = 1;
                izzyRenderState(state);
            })
            .off('click.izzyList',state.clearBtn)
            .on('click.izzyList',state.clearBtn,function(){
                $(state.searchInput).val('');
                state.search = '';
                state.page = 1;
                izzyRenderState(state);
                $(state.searchInput).focus();
            })
            .off('change.izzyList',state.pageSizeSelect)
            .on('change.izzyList',state.pageSizeSelect,function(){
                state.pageSize = parseInt($(this).val(),10) || 10;
                state.page = 1;
                izzyRenderState(state);
            })
            .off('click.izzyList',state.modal+' .fm-view-btn')
            .on('click.izzyList',state.modal+' .fm-view-btn',function(){
                state.view = $(this).attr('data-view') === 'miniatura' ? 'miniatura' : 'detalle';
                state.page = 1;
                izzyRenderState(state);
            })
            .off('click.izzyList',state.list+' [data-row-index]')
            .on('click.izzyList',state.list+' [data-row-index]',function(e){
                if ($(e.target).closest('.iv-trigger').length) return;
                var index = parseInt($(this).attr('data-row-index'),10);
                var row = state.filtered[index];
                if (row && typeof state.onSelect === 'function') state.onSelect(row);
            });
    }

    function izzyLoadState(state,url,data,done) {
        $(state.list).removeClass('fm-view-miniatura').html('<div class="fm-loading"><i class="fas fa-spinner fa-spin mr-1"></i> Cargando...</div>');
        $.ajax({
            type:'POST',
            url:url,
            data:data || {},
            cache:false
        }).done(function(response){
            state.rows = izzyListRows(response);
            state.page = 1;
            izzyRenderState(state);
            if (typeof done === 'function') done(state.rows);
        }).fail(function(){
            state.rows = [];
            state.filtered = [];
            izzyRenderState(state);
            if (typeof showNotify === 'function') {
                showNotify('error','Error','No fue posible cargar la información.');
            }
        });
    }


    var izzyComprasProductosState;


    function izzyComprasOrdenarHeaderModal($modal, titulo, subtitulo) {
        var $header = $modal.find('.modal-header').first();

        $modal.addClass('fm-modal');
        $header.addClass('fm-modal-header');

        var $close = $header.find('.close').first().detach();
        var $title = $header.find('.modal-title').first();

        if (!$header.find('.fm-modal-title-wrap').length) {
            var $wrap = $('<div class="fm-modal-title-wrap"></div>');
            $title.detach().appendTo($wrap);
            $wrap.append('<small class="d-block mt-1"></small>');
            $header.empty().append($wrap).append($close);
        }

        $header.find('.modal-title').text(titulo);
        $header.find('.fm-modal-title-wrap small').text(subtitulo);
    }

    function izzyComprasPrepareProductoModal() {
        var $modal = $('#modal_buscar_productos_compras');
        var $form = $('#formulario_busqueda_productos_compras');

        izzyComprasOrdenarHeaderModal(
            $modal,
            'Buscar Productos - Compras',
            'Seleccione un producto para agregarlo a la factura de compra.'
        );
        $modal.find('.modal-body').addClass('fm-modal-body');

        if (!$('#productosComprasListado').length) {
            $('#DatatableProductosBusquedaCompra').closest('.col-md-12').replaceWith(
                '<div class="fm-directory-card">' +
                    '<div class="fm-list-toolbar">' +
                        '<div class="fm-toolbar-left">' +
                            '<button type="button" id="btnActualizarProductosCompras" class="btn btn-info table_actualizar ocultar"><i class="fas fa-sync-alt"></i>Actualizar</button>' +
                            '<button type="button" id="btnNuevoProductoCompras" class="btn btn-primary table_crear ocultar"><i class="fas fa-plus"></i>Ingresar</button>' +
                        '</div>' +
                        '<div class="fm-toolbar-right">' +
                            '<label class="fm-page-size">Mostrar <select id="productosComprasPageSize" class="form-control form-control-sm fm-page-size-select"><option>10</option><option>25</option><option>50</option><option>100</option></select> registros</label>' +
                            '<div class="fm-view-switch"><button type="button" class="fm-view-btn active" data-view="detalle"><i class="fas fa-list"></i></button><button type="button" class="fm-view-btn" data-view="miniatura"><i class="fas fa-th-large"></i></button></div>' +
                            '<div class="fm-search-wrap"><i class="fas fa-search"></i><input type="search" id="productosComprasSearch" class="form-control form-control-sm" placeholder="Buscar..."><button type="button" id="productosComprasClear" class="fm-search-clear"><i class="fas fa-times"></i></button></div>' +
                        '</div>' +
                    '</div>' +
                    '<div id="productosComprasListado" class="fm-listado"></div>' +
                    '<div class="fm-list-footer"><span id="productosComprasInfo" class="fm-list-info">0 registros</span><div id="productosComprasPaginacion" class="fm-pagination"></div></div>' +
                '</div>'
            );
        }
    }

    function izzyComprasUnidad(index, base, equivalencias = []) {
        const almacenada = document.getElementById('unidadPurchase_' + index);
        const cantidad = document.getElementById('quantityPurchase_' + index);
        if (!almacenada || !cantidad) return;
        almacenada.value = '';
        const previa = cantidad.parentElement.querySelector('[data-compra-unidad]');
        if (previa) {
            if ($(previa).data('select2')) $(previa).select2('destroy');
            previa.remove();
        }
        if (!equivalencias.length) return;
        const select = document.createElement('select');
        select.className = 'form-control izzy-select2 mt-1';
        select.dataset.compraUnidad = '';
        select.dataset.noEmptyOption = '1';
        select.setAttribute('aria-label','Unidad de compra');
        select.add(new Option(base, ''));
        equivalencias.forEach(unidad => {
            select.add(new Option(unidad.nombre + ' · ' + Number(unidad.factor) + ' ' + base, unidad.medida_id));
        });
        $(select).on('change', () => { almacenada.value = select.value; });
        cantidad.after(select);
        izzyInitSelect2(select);
    }

    function izzyComprasSeleccionarProducto(data) {
        $('#purchase-form #purchaseItem #bar-code-idPurchase_' + row).val(data.barCode);
        $('#purchase-form #purchaseItem #productos_idPurchase_' + row).val(data.productos_id);
        $('#purchase-form #purchaseItem #productNamePurchase_' + row).val(data.nombre);
        $('#purchase-form #purchaseItem #quantityPurchase_' + row).val(1);
        $('#purchase-form #purchaseItem #quantityPurchase_' + row).focus();
        $('#purchase-form #purchaseItem #medidaPurchase_' + row).val(data.medida);
        izzyComprasUnidad(row, data.medida, data.unidades_compra);
        $('#purchase-form #purchaseItem #bodegaPurchase_' + row).val(data.almacen_id);
        $('#purchase-form #purchaseItem #discountPurchase_' + row).val(0);
        $('#purchase-form #purchaseItem #isvPurchase_' + row).val(data.isv_compra);

        if (data.isv_compra == 1) {
            var porcentaje_isv = parseFloat(getPorcentajeISV("Compras") / 100);
            var porcentaje_calculo = (parseFloat(data.precio_compra || 0) * porcentaje_isv).toFixed(2);
            var isv_total = parseFloat($('#purchase-form #taxAmountPurchase').val() || 0);
            $('#purchase-form #taxAmountPurchase').val((isv_total + parseFloat(porcentaje_calculo)).toFixed(2));
            $('#purchase-form #purchaseItem #valor_isvPurchase_' + row).val(porcentaje_calculo);
        }

        calculateTotalCompras();
        addRowCompras();
        $('#modal_buscar_productos_compras').modal('hide');
        row++;
    }

    function izzyComprasInitState() {
        izzyComprasPrepareProductoModal();

        izzyComprasProductosState = izzyCreateState({
            modal:'#modal_buscar_productos_compras',
            list:'#productosComprasListado',
            info:'#productosComprasInfo',
            pagination:'#productosComprasPaginacion',
            searchInput:'#productosComprasSearch',
            clearBtn:'#productosComprasClear',
            pageSizeSelect:'#productosComprasPageSize',
            grid:'130px minmax(280px,2fr) minmax(160px,1fr) 110px 100px minmax(150px,1fr) 150px',
            columns:[
                {label:'Agregar'},
                {label:'Producto'},
                {label:'Código'},
                {label:'Existencia'},
                {label:'Medida'},
                {label:'Tipo'},
                {label:'Precio Compra'}
            ],
            renderDetail:function(r,i){
                return '<div class="fm-detail-row" style="grid-template-columns:'+this.grid+'" data-row-index="'+i+'">' +
                    '<div class="fm-cell fm-text-center" data-label="Agregar"><button type="button" class="btn btn-primary btn-sm table_view ocultar"><i class="fas fa-cart-plus mr-1"></i>Agregar</button></div>' +
                    '<div class="fm-cell" data-label="Producto"><div class="fm-product-card-main">'+izzyProductImageHtml(r)+'<div class="fm-product-copy"><div class="fm-product-name">'+izzyListEscape(r.nombre||'')+'</div><div class="fm-product-kind">'+izzyListEscape(r.tipo_producto||'Producto')+'</div></div></div></div>' +
                    '<div class="fm-cell" data-label="Código">'+izzyListEscape(r.barCode||'')+'</div>' +
                    '<div class="fm-cell fm-text-center" data-label="Existencia">'+izzyListEscape(r.cantidad||0)+'</div>' +
                    '<div class="fm-cell" data-label="Medida">'+izzyListEscape(r.medida||'')+'</div>' +
                    '<div class="fm-cell" data-label="Tipo">'+izzyListEscape(r.tipo_producto||'')+'</div>' +
                    '<div class="fm-cell fm-text-right" data-label="Precio Compra"><strong>'+izzyListMoney(r.precio_compra)+'</strong></div>' +
                '</div>';
            },
            renderMini:function(r,i){
                return '<div class="fm-mini-card" data-row-index="'+i+'">' +
                    '<div class="fm-mini-header"><div class="fm-product-card-main">'+izzyProductImageHtml(r)+'<div class="fm-product-copy"><div class="fm-mini-title">'+izzyListEscape(r.nombre||'')+'</div><span class="fm-mini-subtitle">Código: '+izzyListEscape(r.barCode||'')+'</span></div></div><button class="btn btn-primary btn-sm table_view ocultar"><i class="fas fa-cart-plus mr-1"></i>Agregar</button></div>' +
                    '<div class="fm-mini-body">' +
                        izzyMiniField('Existencia',izzyListEscape(r.cantidad||0)) +
                        izzyMiniField('Medida',izzyListEscape(r.medida||'')) +
                        izzyMiniField('Tipo',izzyListEscape(r.tipo_producto||'')) +
                        izzyMiniField('Precio Compra','<strong>'+izzyListMoney(r.precio_compra)+'</strong>') +
                    '</div>' +
                '</div>';
            },
            onSelect:izzyComprasSeleccionarProducto
        });

        izzyBindState(izzyComprasProductosState);

        $('#btnActualizarProductosCompras').off('click.izzy').on('click.izzy',listar_productos_compras_buscar);
        $('#btnNuevoProductoCompras').off('click.izzy').on('click.izzy',function(){ if(typeof modal_productos==='function') modal_productos(); });
    }

    listar_productos_compras_buscar = function() {
        if (!izzyComprasProductosState) izzyComprasInitState();
        var bodega = $('#formulario_busqueda_productos_compras #almacen').val() || '';
        izzyLoadState(izzyComprasProductosState,'<?php echo SERVERURL;?>core/llenarDataTableProductosCompras.php',{bodega:bodega});
    };

    $(function(){
        izzyComprasInitState();
        $('#modal_buscar_productos_compras')
            .off('shown.bs.modal.izzyFocus')
            .on('shown.bs.modal.izzyFocus',function(){
                $('#productosComprasSearch').focus();
            });
    });


<?php require __DIR__.'/factura_compras_ui_premium.js'; ?>
}, opciones => lecturas.has(new URL(opciones.url,location.href).pathname.split('/').pop()));
})();
