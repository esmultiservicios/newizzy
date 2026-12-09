<?php
// Entrada de compatibilidad. La numeración y los movimientos pasan por el motor comercial.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success'=>false,'estado'=>false,'message'=>'Método no permitido.']);
    exit;
}

define('IZZY_EMISION_COMPATIBLE',true);
$_GET = ['procesarFactura'=>'1'];
require __DIR__.'/facturaMovil.php';
