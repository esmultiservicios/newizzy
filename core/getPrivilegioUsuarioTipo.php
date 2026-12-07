<?php
$peticionAjax = true;
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/mainModel.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (mainModel::validarSesion()['error']) {
    http_response_code(401);
    echo json_encode([null]);
    exit;
}

$tipo = filter_var($_SESSION['tipo_user_id_sd'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
echo json_encode([$tipo ?: null]);
