<?php
declare(strict_types=1);
define('IZZY_SESSIONLESS_READ', true);
$peticionAjax = true;
require_once __DIR__.'/../core/configGenerales.php';
require_once __DIR__.'/../core/services/IzzyMenuDigital.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SERVER['HTTP_X_IZZY_MENU'])
        || (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin'))
        throw new DomainException('Solicitud no admitida.',405);
    $entrada = json_decode(file_get_contents('php://input',false,null,0,16385),true);
    if (!is_array($entrada) || !is_string($entrada['codigo'] ?? null)) throw new DomainException('Revisa el código del menú.',400);
    [$conexionQr,$codigo,$modelo,$hash] = IzzyMenuDigital::resolver($entrada['codigo']);
    if (($entrada['accion'] ?? '') === 'enviar') {
        IzzyMenuDigital::recibir($conexionQr,$codigo,$modelo,$hash,$entrada);
        $respuesta = ['ok'=>true];
    } else {
        $mesas = IzzyMenuDigital::mesas($conexionQr,(int)$codigo['empresa_id']);
        if ($codigo['mesa_id']) $mesas = array_values(array_filter($mesas,static fn($mesa) => (int)$mesa['mesa_id'] === (int)$codigo['mesa_id']));
        $productos = array_map(static fn($p) => array_intersect_key($p,array_flip([
            'productos_id','nombre','descripcion','precio_venta','file_name','categoria_id','categoria_nombre','isv_venta','isv1','isv2'
        ])), $modelo->catalogoMenuQr());
        $respuesta = ['ok'=>true,'empresa'=>$codigo['nombre'],'individual'=>(int)$codigo['mesa_id']>0,
            'mesas'=>$mesas,'productos'=>$productos,'isv'=>$modelo->obtenerISVTiposPublico()];
    }
} catch (DomainException $e) {
    http_response_code(in_array($e->getCode(),[400,405,409,410,422],true) ? $e->getCode() : 422);
    $respuesta = ['ok'=>false,'mensaje'=>$e->getMessage()];
} catch (Throwable $e) {
    http_response_code(503);
    error_log('Menú digital QR: código interno '.$e->getCode());
    $respuesta = ['ok'=>false,'mensaje'=>'El menú no está disponible en este momento.'];
}
echo json_encode($respuesta,JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
