<?php
require_once __DIR__.'/configGenerales.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success'=>false, 'message'=>'Método no permitido.']);
    exit;
}
if (empty($_SESSION['user_sd'])) {
    http_response_code(($_SESSION['izzy_obsolete_reason'] ?? '') === 'rotated' ? 409 : 401);
    echo json_encode(['success'=>false, 'message'=>'La sesión ya no se puede renovar.']);
    exit;
}
$csrf = $_SERVER['HTTP_X_IZZY_ACTIVITY'] ?? '';
if (empty($_SESSION['izzy_activity_csrf']) || !hash_equals($_SESSION['izzy_activity_csrf'], $csrf)) {
    http_response_code(403);
    echo json_encode(['success'=>false, 'message'=>'Solicitud no autorizada.']);
    exit;
}
$now = time();
IzzyWebRegistry::touch();
IzzyWebSession::touch($now);
echo json_encode(['success'=>true, 'tiempoSesion'=>round(IzzyWebSession::remaining($now) / 60, 2)]);
