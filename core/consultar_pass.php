<?php	
	$peticionAjax = true;
	require_once "configGenerales.php";
	require_once "mainModel.php";
	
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
	
    $actual = $_POST['contranaterior'] ?? null;
    if (!is_string($actual) || $actual === '' || IZZY_PUBLIC_DEMO) { echo '0'; exit; }
    $encrypted = $insMainModel->encryption($actual);
    $id = (int)$_SESSION['user_sd'];
    $stmt = $insMainModel->connection()->prepare('SELECT 1 FROM users WHERE users_id=? AND estado=1 AND BINARY password=?');
    $stmt->bind_param('is', $id, $encrypted);
    $stmt->execute();
    echo $stmt->get_result()->num_rows === 1 ? '1' : '0';
