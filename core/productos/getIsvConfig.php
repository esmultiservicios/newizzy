<?php
declare(strict_types=1);

$peticionAjax = true;
require_once __DIR__.'/../configGenerales.php';
require_once __DIR__.'/../productosFormulario.php';
require_once __DIR__.'/../services/IzzyTasasFiscales.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$estado = izzyAutorizarFormularioProducto(false);
if ($estado !== 200) {
    http_response_code($estado);
    echo json_encode(['success' => false]);
    exit;
}

try {
    $conexionProducto = (new mainModel())->connection();
    $tasas = IzzyTasasFiscales::catalogo($conexionProducto);
    echo json_encode(['success' => true, 'tasas' => $tasas], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log('IZZY: no se pudo consultar ISV de productos. Código '.$error->getCode());
    http_response_code(503);
    echo json_encode(['success' => false]);
}
