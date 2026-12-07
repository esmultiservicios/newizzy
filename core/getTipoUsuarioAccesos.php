<?php
	//getTipoUsuarioAccesos.phps	
	$peticionAjax = true;
	require_once "configGenerales.php";
	require_once "mainModel.php";
	
	$insMainModel = new mainModel();
	
    header('Content-Type: application/json; charset=utf-8');
    $privilegio_id = filter_input(INPUT_POST, 'permisos_tipo_user_id', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$privilegio_id) {
        echo json_encode([]);
        exit;
    }
	
	$result = $insMainModel->getTipoUsuariosAcceso($privilegio_id);
	
	$arreglo = array();

	while($data = $result->fetch_assoc()){				
		$arreglo[] = $data;		
	}
	
	echo json_encode($arreglo);