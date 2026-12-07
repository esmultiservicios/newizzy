<?php
declare(strict_types=1);
$peticionAjax = true;
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/services/IzzyMenuDigital.php';
require_once __DIR__.'/IzzyNavigationPermissions.php';
require_once __DIR__.'/IzzyAuthenticatorQr.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    if (!empty(mainModel::validarSesion()['error']) || !IzzyNavigationPermissions::autorizado())
        throw new DomainException('Inicia sesión para continuar.',401);
    $descarga = $_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['accion'] ?? '') === 'descargar';
    if (!$descarga && ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['izzy_menu_qr_csrf'])
        || !hash_equals($_SESSION['izzy_menu_qr_csrf'],(string)($_POST['csrf'] ?? ''))))
        throw new DomainException('Actualiza la página para continuar.',403);
    $modelo = new facturasRestauranteModelo();
    $accion = $descarga ? 'descargar' : (string)($_POST['accion'] ?? '');
    $rol = (int)($_SESSION['privilegio_sd'] ?? 0);
    $empresa = (int)($_SESSION['empresa_id_sd'] ?? 0);
    $administracion = in_array($accion,['configuracion','cambiar','descargar'],true);
    $producto = IzzyProductoEmpresa::sesion($modelo);
    if (!$empresa || !$modelo->getMenuAccesoLoginConsulta($rol,'facturasRestaurante')->num_rows
        || !IzzyProductoEmpresa::usaMesas($producto)
        || ($administracion && (!$modelo->puedeAbrirModuloPos('posConfiguracion') || !$modelo->puedeGestionarRestaurante('configuracion'))))
        throw new DomainException('No tienes permisos para esta acción.',403);

    $conexionQr = $modelo->connection();
    if ($administracion) {
        $mesa = (int)(($descarga ? $_GET['mesa'] ?? 0 : $_POST['mesa'] ?? 0));
        $mesas = IzzyMenuDigital::mesas($conexionQr,$empresa);
        if ($mesa && !in_array($mesa,array_map('intval',array_column($mesas,'mesa_id')),true))
            throw new DomainException('Selecciona una mesa disponible.',422);
        if ($accion === 'cambiar') {
            if (empty($_SESSION['admin_config_token']) || (int)($_SESSION['admin_config_token_expira'] ?? 0) <= time())
                throw new DomainException('Confirma la autorización administrativa para cambiar el código.',403);
            $activo = (int)($_POST['activo'] ?? 0) === 1 ? 1 : 0;
            if ($activo) {
                if (!$modelo->obtenerConfiguracionOperacion()['usar_mesas']) throw new DomainException('Habilita primero el uso de mesas.',422);
                $token = bin2hex(random_bytes(24));
                $conexionQr->execute_query(
                    'INSERT INTO pos_menu_qr(empresa_id,mesa_id,token_hash,token_cifrado,activo) VALUES(?,?,?,?,1)
                     ON DUPLICATE KEY UPDATE activo=1',
                    [$empresa,$mesa,hash('sha256',$token),CocinaTokenService::encryptToken($token)]
                );
            } else {
                $conexionQr->execute_query('UPDATE pos_menu_qr SET activo=0 WHERE empresa_id=? AND mesa_id=?', [$empresa,$mesa]);
            }
        }
        $codigo = $conexionQr->execute_query('SELECT activo,token_cifrado FROM pos_menu_qr WHERE empresa_id=? AND mesa_id=?',
            [$empresa,$mesa])->fetch_assoc();
        $respuesta = ['ok'=>true,'mesas'=>$mesas,'activo'=>!empty($codigo['activo'])];
        if ($descarga && !$respuesta['activo']) throw new DomainException('El código QR está desactivado.',410);
        if ($respuesta['activo']) {
            $token = CocinaTokenService::decryptToken($codigo['token_cifrado']);
            if (!preg_match('/^[a-f0-9]{48}$/D',$token)) throw new RuntimeException('Código no recuperable');
            $base = (string)$GLOBALS['db'];
            $cliente = $base === DB_MAIN ? 0 : (int)($_SESSION['server_customers_id'] ?? 0);
            if ($cliente === 0 && $base !== DB_MAIN) throw new DomainException('La empresa no tiene un acceso público registrado.',422);
            $url = SERVERURL.'menu-digital/index.php#'.$cliente.'.'.$token;
            $qr = IzzyAuthenticatorQr::dataUrl($url);
            if ($descarga) {
                header('Content-Type: image/svg+xml; charset=utf-8',true);
                header('Content-Disposition: attachment; filename="menu-digital-qr.svg"');
                header('X-Content-Type-Options: nosniff');
                echo base64_decode(explode(',',$qr,2)[1],true);
                exit;
            }
            $respuesta += ['url'=>$url,'qr'=>$qr,'mesa'=>$mesa];
        }
    } elseif ($accion === 'pedidos') {
        $pedidos = $conexionQr->execute_query(
            "SELECT p.pedido_id,p.creado,p.detalle,p.observaciones,p.factura_id,m.numero FROM pos_menu_qr_pedidos p
             LEFT JOIN mesas m ON m.mesa_id=p.mesa_id AND m.empresa_id=p.empresa_id
             WHERE p.empresa_id=? ORDER BY (p.factura_id IS NULL) DESC,p.pedido_id DESC LIMIT 100",[$empresa]
        )->fetch_all(MYSQLI_ASSOC);
        $catalogo = array_column($modelo->catalogoMenuQr(),'nombre','productos_id');
        foreach ($pedidos as &$pedido) {
            $pedido['items'] = array_map(static fn(array $item): array => [
                'nombre'=>$catalogo[$item['productos_id']] ?? 'Producto #'.(int)$item['productos_id'],
                'cantidad'=>(int)$item['cantidad'],
                'precio'=>is_numeric($item['precio'] ?? null) ? (float)$item['precio'] : null,
            ], json_decode($pedido['detalle'],true,64,JSON_THROW_ON_ERROR));
            $importes = array_map(static fn(array $item): ?float => $item['precio'] === null
                ? null : round($item['cantidad'] * $item['precio'], 2), $pedido['items']);
            $pedido['importe'] = in_array(null, $importes, true) ? null : round(array_sum($importes), 2);
            unset($pedido['detalle']);
        }
        unset($pedido);
        $respuesta = ['ok'=>true,'pedidos'=>$pedidos];
    } elseif ($accion === 'recibir') {
        $id = $modelo->recibirPedidoMenuQr((int)($_POST['pedido'] ?? 0));
        $respuesta = ['ok'=>true,'factura'=>$id];
    } else {
        throw new DomainException('Acción inválida.',400);
    }
} catch (DomainException $e) {
    http_response_code($e->getCode() ?: 422);
    $respuesta = ['ok'=>false,'mensaje'=>$e->getMessage()];
} catch (Throwable $e) {
    http_response_code(503);
    error_log('Administración de menú digital: código interno '.$e->getCode());
    $mensaje = 'No se pudo completar la operación del menú digital.';
    if (isset($conexionQr) && $e instanceof mysqli_sql_exception && $e->getCode() === 1146) {
        $faltantes = $conexionQr->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('pos_menu_qr','pos_menu_qr_pedidos')")->fetch_row();
        if ((int)$faltantes[0] !== 2) $mensaje = 'Este esquema requiere la actualización pos-menu-digital-qr.';
    }
    $respuesta = ['ok'=>false,'mensaje'=>$mensaje];
}
echo json_encode($respuesta,JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
