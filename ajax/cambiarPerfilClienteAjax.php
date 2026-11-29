<?php
$peticionAjax = true;
require_once __DIR__.'/../core/configGenerales.php';
require_once __DIR__.'/../core/IzzySupportAccess.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$operator = IzzySupportAccess::operatorId();
$csrf = (string)($_SESSION['izzy_support_csrf'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['', 'SupportDenied']);
    exit;
}
if ($operator === null || $csrf === '' || !is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
    http_response_code(403);
    echo json_encode(['', 'SupportDenied']);
    exit;
}
if (($_POST['action'] ?? '') === 'cancel') {
    unset($_SESSION['izzy_support_factor']);
    echo json_encode(['', 'Cancelled']);
    exit;
}
foreach (['inputCliente','inputPin','inputPassword'] as $field) {
    if (!is_string($_POST[$field] ?? null) || $_POST[$field] === '') {
        echo json_encode(['', 'ErrorVacio']);
        exit;
    }
}

require_once __DIR__.'/../controladores/loginControlador.php';
echo (new loginControlador())->iniciar_sesion_controlador($operator);
