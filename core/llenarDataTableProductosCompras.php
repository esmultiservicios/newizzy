<?php	
	$peticionAjax = true;
	require_once "configGenerales.php";
	require_once "mainModel.php";
	require_once __DIR__."/services/IzzyUnidadesProducto.php";
	
	// Instanciar mainModel
	$insMainModel = new mainModel();

	// Validar sesión primero
	$validacion = $insMainModel->validarSesion();
	if($validacion['error']) {
		return $insMainModel->showNotification([
			"title" => "Error de sesión",
			"text" => $validacion['mensaje'],
			"type" => "error",
			"funcion" => "window.location.href = '".$validacion['redireccion']."'"
		]);
	}

	$bodega = '';

	if(isset($_POST['bodega'])){
		$bodega = $_POST['bodega'];
	}

	$datos = [
		"bodega" => $bodega,
		"barcode" => '',	
		"empresa_id_sd" => $_SESSION['empresa_id_sd']
	];
	
	$result = $insMainModel->getProductosCantidadCompras($datos);
	$unidades = (new IzzyUnidadesProducto($insMainModel->connection(), (int)$_SESSION['empresa_id_sd']))->catalogo();
	
	$arreglo = array();
	$data = array();
	
	while ($row = $result->fetch_assoc()) {
        $data[] = [
            "productos_id"=>$row['productos_id'],
            "barCode"=>$row['barCode'],
            "nombre"=>$row['nombre'],
            "medida"=>$row['medida'],
            "unidades_compra"=>$unidades[$row['productos_id']] ?? [],
            "tipo_producto_id"=>$row['tipo_producto_id'],
            "tipo_producto"=>$row['tipo_producto'],
            "image"=>$row['image'],
            "precio_compra"=>$row['precio_compra'],
        ];
    }
	$arreglo = array(
		"echo" => 1,
		"totalrecords" => count($data),
		"totaldisplayrecords" => count($data),
		"data" => $data
	);

	echo json_encode($arreglo);
?>