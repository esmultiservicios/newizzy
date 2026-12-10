<?php
declare(strict_types=1);
require_once __DIR__.'/../core/configGenerales.php';
require_once __DIR__.'/../core/mainModel.php';
require_once __DIR__.'/../core/IzzySupportAccess.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        exit;
    }
    $csrf = $_SESSION['izzy_support_csrf'] ?? '';
    if (mainModel::validarSesion()['error'] || $csrf === '' || !is_string($_POST['csrf'] ?? null)
        || !hash_equals($csrf,$_POST['csrf'])) {
        throw new DomainException('La sesión o la autorización venció.');
    }
    $central = IzzySupportAccess::central();
    $accion = $_POST['action'] ?? 'autorizar';
    if ($accion === 'autorizar') {
        $operador = IzzySupportAccess::operatorId();
        if ($operador === null) throw new DomainException('Operador no autorizado.');
        IzzyAuthRateLimit::consume((string)$operador,$_SERVER['REMOTE_ADDR'] ?? '','soporte-operador');
        $resultado = IzzySupportAccess::autorizar($central,$operador,$_POST);
    } else {
        $ctx = IzzySupportAccess::contextoPerfil();
        if ($accion === 'generar') IzzyAuthRateLimit::consume($ctx['cliente_id'].':'.$ctx['usuario_id'],$_SERVER['REMOTE_ADDR'] ?? '','soporte-pin');
        $resultado = match ($accion) {
            'perfil' => IzzySupportAccess::perfil($central,$ctx),
            'generar' => IzzySupportAccess::generar($central,$ctx,$_POST),
            'revocar' => IzzySupportAccess::revocar($central,$ctx),
            default => throw new DomainException('Acción no autorizada.')
        };
    }
    echo json_encode(['ok'=>true,'datos'=>$resultado],JSON_THROW_ON_ERROR);
} catch (OverflowException $error) {
    http_response_code(429);
    echo json_encode(['ok'=>false,'mensaje'=>$error->getMessage()]);
} catch (DomainException $error) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'mensaje'=>$error->getMessage()]);
} catch (Throwable) {
    http_response_code(503);
    echo json_encode(['ok'=>false,'mensaje'=>'El servicio de soporte no está disponible.']);
}
