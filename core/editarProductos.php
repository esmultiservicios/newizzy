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
	
	$datos = array(
		0 => $valores2['almacen_id'],
		1 => $valores2['medida_id'],
		2 => $valores2['nombre'],
		3 => $valores2['descripcion'],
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
        27 => $valores2['estacion'] ?? 'ninguna'
	);
	echo json_encode($datos);