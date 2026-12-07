<?php
// getTotalFacturasDisponibles.php
$peticionAjax = true;
require_once 'configGenerales.php';
require_once 'mainModel.php';

$insMainModel = new mainModel();

// Validar sesión
$validacion = $insMainModel->validarSesion();
if ($validacion['error']) {
    echo $insMainModel->showNotification([
        "title" => "Error de sesión",
        "text" => $validacion['mensaje'],
        "type" => "error",
        "funcion" => "window.location.href = '" . $validacion['redireccion'] . "'"
    ]);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode($insMainModel->disponibilidadFiscal((int)$_SESSION['empresa_id_sd']), JSON_UNESCAPED_UNICODE);
exit;
