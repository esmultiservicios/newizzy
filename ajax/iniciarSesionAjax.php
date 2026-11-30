<?php
$peticionAjax = true;
require_once '../core/configGenerales.php';
header('Cache-Control: no-store');

if (isset($_POST['inputEmail']) && isset($_POST['inputPassword'])) {
	require_once '../controladores/loginControlador.php';

    $login = new loginControlador();
    echo $login->iniciar_sesion_controlador();
} else {
	// Identificar campos faltantes
	$missingFields = [];
	
	if (!isset($_POST['inputEmail'])) $missingFields[] = "Correo Electrónico";
	if (!isset($_POST['inputPassword'])) $missingFields[] = "Contraseña";

	// Preparar el mensaje
	$missingText = implode(", ", $missingFields);
	$title = "Error 🚨";
	$message = "Faltan los siguientes campos: $missingText. Por favor, corrígelos.";
	
	// Escapar comillas para JavaScript
	$title = addslashes($title);
	$message = addslashes($message);
	
	// Llamar a TU función showNotify exactamente como está definida
	echo "<script>
		showNotify('error', '$title', '$message');
	</script>";
}