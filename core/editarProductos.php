<?php	
	$peticionAjax = true;
	require_once "configGenerales.php";
	require_once __DIR__."/productosFormulario.php";
	
	$insMainModel = new mainModel();
	
	$productos_id = (int)($_POST['productos_id'] ?? 0);
    $estadoFormulario = $productos_id > 0 ? izzyAutorizarFormularioProducto(false,$productos_id) : 400;
    if ($estadoFormulario !== 200) {
        http_response_code($estadoFormulario);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
	$result = $insMainModel->getTipoProductosEdit($productos_id);
	$valores2 = $result->fetch_assoc();
	
    if (!$valores2) {
        http_response_code(404);
        exit;
    }

    $composicion = null;
    try {
        require_once __DIR__.'/services/IzzyFichaComercial.php';
        $conexionProducto = $insMainModel->connection();
        $empresa = (int)$_SESSION['empresa_id_sd'];
        $composicion = (new IzzyFichaComercial($conexionProducto,$empresa,(int)$_SESSION['users_id_sd']))
            ->ficha($productos_id);
    } catch (mysqli_sql_exception $error) {
        // Un esquema anterior puede permitir editar la ficha sin contar con las tablas de composición.
        if ($error->getCode() !== 1146) throw $error;
    }

    $descripcionHtml = null;
    if (!empty($valores2['descripcion_html'])) {
        require_once __DIR__.'/IzzyDescripcionProducto.php';
        try {
            [$descripcionHtml] = IzzyDescripcionProducto::limpiar($valores2['descripcion_html']);
        } catch (DomainException) {
            $descripcionHtml = null;
        }
    }

    require_once __DIR__.'/services/IzzyUnidadesProducto.php';
    $unidades = new IzzyUnidadesProducto($insMainModel->connection(), (int)$_SESSION['empresa_id_sd']);
    $datos = array(
		0 => $valores2['almacen_id'],
		1 => $valores2['medida_id'],
		2 => $valores2['nombre'],
		3 => html_entity_decode($valores2['descripcion'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
		4 => $valores2['precio_compra'],
		5 => $valores2['precio_venta'],
		6 => $valores2['tipo_producto_id'],
		7 => $valores2['isv_venta'],	
		8 => $valores2['isv_compra'],	
		9 => $valores2['estado'],	
		10 => $valores2['file_name'],	
		11 => $valores2['empresa_id'],	
		12 => $valores2['tipo_producto'],
		13 => $valores2['porcentaje_venta'],	
		14 => $valores2['cantidad_minima'],	
		15 => $valores2['cantidad_maxima'],	
		16 => $valores2['categoria_id'],
		17 => $valores2['precio_mayoreo'],	
		18 => $valores2['cantidad_mayoreo'],
		19 => $valores2['barCode'],	
		20 => $valores2['id_producto_superior'],
		21 => SERVERURL."vistas/plantilla/img/products/".rawurlencode((string)$valores2['file_name']),
        22 => null,
        23 => null,
        24 => (int)$valores2['restaurante'],
        25 => (int)$valores2['isv1'],
        26 => (int)$valores2['isv2'],
        27 => $valores2['estacion'] ?? 'ninguna',
        28 => $descripcionHtml,
        29 => $composicion,
        30 => $unidades->catalogo($productos_id)[$productos_id] ?? []
	);
	echo json_encode($datos);