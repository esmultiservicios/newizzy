<?php
$peticionAjax = true;
require_once "../core/configGenerales.php";
require_once "../controladores/pagoFacturaControlador.php";

header('Content-Type: application/json; charset=utf-8');

$controlador = new pagoFacturaControlador();
$controlador->agregar_pago_factura_controlador_mixto();
