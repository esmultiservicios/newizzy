<?php	
	//llenarDataTableClientes.php
	$peticionAjax = true;
	require_once "configGenerales.php";
	require_once "mainModel.php";
	require_once __DIR__ . "/registro/Database.php";
	
	$insMainModel = new mainModel();
	$database = new Database();
		
	$estado = (isset($_POST['estado']) && $_POST['estado'] !== '') ? $_POST['estado'] : 1;

	$result = $insMainModel->getClientes($estado);
	
	$resumen = [];
    $rol = (int)($_SESSION['privilegio_sd'] ?? 0);
    $empresa = (int)($_SESSION['empresa_id_sd'] ?? 0);
    if (isset($_POST['perfil_pos']) && $empresa && $rol
        && $insMainModel->getMenuAccesoLoginConsulta($rol,'facturasRestaurante')->num_rows
        && $insMainModel->getSubMenuAccesoLoginConsulta($rol,'clientes')->num_rows) {
        $consultas = [
            'facturas' => 'SELECT clientes_id, COUNT(*) compras, SUM(importe) total, MAX(fecha) ultima
                          FROM facturas WHERE empresa_id=? AND estado IN (2,3) GROUP BY clientes_id',
            'cobrarClientes' => 'SELECT clientes_id, SUM(saldo) saldo FROM cobrar_clientes
                                WHERE empresa_id=? AND estado=1 GROUP BY clientes_id'
        ];
        $defaults = [];
        foreach ($consultas as $ruta => $sql) {
            if (!$insMainModel->getSubMenuAccesoLoginConsulta($rol,$ruta)->num_rows) continue;
            $datos = $insMainModel->ejecutar_consulta_simple_preparada($sql,'i',[$empresa]);
            if (!$datos) continue;
            $defaults += $ruta==='facturas' ? ['compras'=>0,'total'=>0,'ultima'=>null] : ['saldo'=>0];
            while ($fila=$datos->fetch_assoc()) {
                $id=$fila['clientes_id'];
                $resumen[$id]=($resumen[$id] ?? [])+$fila;
            }
        }
    }
    $arreglo = array();
	$data = array();
	
	while($row = $result->fetch_assoc()){        
		$data[] = ($resumen[$row['clientes_id']] ?? []) + ($defaults ?? []) + array(
			"clientes_id"=>$row['clientes_id'],
			"cliente"=>$row['cliente'],
			"rtn"=>$row['rtn'],
			"localidad"=>$row['localidad'],
			"telefono"=>$row['telefono'],
			"correo"=>$row['correo'],
			"departamento"=>$row['departamento'],
			"municipio"=>$row['municipio'],
			"sistema"=>$row['db_values'],
			"eslogan" => $row['eslogan'],
			"otra_informacion" => $row['otra_informacion'],
			"whatsapp" => $row['whatsapp'],
			"empresa" => $row['empresa'],
			"estado" => $row['estado'],
			"puntos" => $row['puntos'] // Agregar este campo
		);        
	}
	
	$arreglo = array(
		"echo" => 1,
		"totalrecords" => count($data),
		"totaldisplayrecords" => count($data),
		"data" => $data
	);

	echo json_encode($arreglo);