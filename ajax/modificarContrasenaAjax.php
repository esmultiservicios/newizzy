<?php
$peticionAjax = true;
require_once __DIR__.'/../core/configGenerales.php';
require_once __DIR__.'/../core/mainModel.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$reply = static function (int $status, string $code, string $message): never {
    http_response_code($status);
    echo json_encode(['code'=>$code, 'message'=>$message], JSON_UNESCAPED_UNICODE);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $reply(405, 'method', 'Método no permitido.');
if (mainModel::validarSesion()['error']) $reply(401, 'session', 'Tu sesión terminó. Vuelve a iniciar sesión.');
if (IZZY_PUBLIC_DEMO) $reply(403, 'demo', 'El cambio de contraseña está restringido en Demo público.');
$csrf = $_POST['csrf'] ?? null;
if (!is_string($csrf) || empty($_SESSION['izzy_password_csrf']) || !hash_equals($_SESSION['izzy_password_csrf'], $csrf)) {
    $reply(403, 'forbidden', 'La solicitud no está autorizada. Recarga la página y vuelve a intentarlo.');
}
$now = time();
$failures = array_values(array_filter($_SESSION['izzy_password_failures'] ?? [], static fn ($when) => $now - $when < 300));
if (count($failures) >= 5) $reply(429, 'limited', 'Demasiados intentos. Espera unos minutos antes de volver a intentarlo.');

try {
    require_once __DIR__.'/../controladores/cambiarContraseñaControlador.php';
    $result = (new cambiarContraseñaControlador())->edit_contraseña_controlador($_POST);
} catch (Throwable $error) {
    error_log('IZZY: error interno en el cambio de contraseña.');
    $reply(500, 'internal', 'El servidor no pudo procesar el cambio. Inténtalo de nuevo.');
}
if ($result === 'incorrect_password') $_SESSION['izzy_password_failures'] = [...$failures, $now];

[$status,$message] = match ($result) {
    'changed' => [200, 'La contraseña se actualizó.'],
    'incorrect_password' => [422, 'La contraseña actual es incorrecta.'],
    'invalid_new' => [422, 'Comprueba los requisitos y confirma una contraseña diferente de la actual.'],
    'factor_required' => [422, 'Ingresa el código de tu aplicación autenticadora para confirmar el cambio.'],
    'factor_invalid' => [422, 'Usa un código vigente que aún no hayas utilizado.'],
    'credential_changed' => [409, 'La contraseña cambió durante la solicitud. Vuelve a verificarla.'],
    default => [403, 'Esta sesión no está autorizada para modificar la cuenta.'],
};
$reply($status, $result, $message);
