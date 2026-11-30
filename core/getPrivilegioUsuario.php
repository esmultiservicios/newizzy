<?php
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/mainModel.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (mainModel::validarSesion()['error']) {
    echo json_encode(['error'=>'session_expired']);
    exit;
}
echo json_encode([(int)($_SESSION['privilegio_sd'] ?? 0)]);
