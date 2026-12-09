<?php
$peticionAjax = true;
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/mainModel.php';

if (mainModel::validarSesion()['error']) {
    http_response_code(401);
    exit;
}
$modulos = ['cajas' => 'cajas.php', 'inventario' => 'inventario.php', 'facturas' => 'facturas.php', 'cotizacion' => 'cotizacion.php', 'facturaCompras' => 'facturaCompras.php', 'facturaMovil' => 'facturaMovil.php'];
$modulo = $_GET['modulo'] ?? '';
if (!is_string($modulo) || !isset($modulos[$modulo])) {
    http_response_code(404);
    exit;
}
header('Content-Type: application/javascript; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
session_write_close();
$izzyScriptExterno = true;
require dirname(__DIR__).'/ajax/js/'.$modulos[$modulo];
