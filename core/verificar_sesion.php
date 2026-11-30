<?php
require_once __DIR__.'/configGenerales.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$seconds = IzzyWebSession::remaining(time());
if ($seconds < 1) {
    echo json_encode(['estado'=>'expired']);
    exit;
}
echo json_encode([
    'estado'=>$seconds <= 120 ? 'show_notification' : 'active',
    'tiempoRestante'=>round($seconds / 60, 2),
    'tiempoSesion'=>IzzyWebSession::IDLE_LIMIT / 60,
    'renovar'=>false,
]);
