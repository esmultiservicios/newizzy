<?php
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/IzzyPasswordLinks.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
if (IZZY_PUBLIC_DEMO) { http_response_code(403); exit('Esta operación no está disponible en Demo público.'); }
$_SESSION['izzy_password_csrf'] ??= bin2hex(random_bytes(32));
$message = '';
$success = false;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $token = $_POST['token'] ?? null;
    $password = $_POST['password'] ?? null;
    $csrf = $_POST['csrf'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['izzy_password_csrf'], $csrf)) {
        http_response_code(403);
        $message = 'Recargue el enlace e inténtelo de nuevo.';
    } elseif (!is_string($password) || !is_string($token) || $password !== ($_POST['confirmation'] ?? null)
        || mb_strlen($password) < 8 || strlen($password) > 120 || !preg_match('/[A-Z]/', $password)
        || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^a-zA-Z0-9\s]/u', $password)) {
        $message = 'Use una mayúscula, una minúscula, un número y un símbolo. Las dos contraseñas deben coincidir.';
    } else {
        try {
            $model = new mainModel();
            $success = (new IzzyPasswordLinks($model->connectionDBLocal(DB_MAIN)))->consume($token, $password);
            if ($success) unset($_SESSION['izzy_password_csrf']);
            $message = $success ? 'La contraseña se guardó correctamente.' : 'El enlace no es válido, ya se utilizó o ha caducado.';
        } catch (Throwable $error) {
            error_log('IZZY contraseña: no fue posible completar el establecimiento.');
            $message = 'No se pudo completar la operación. Intente más tarde.';
        }
    }
}
$postedToken = $_POST['token'] ?? '';
$postedToken = is_string($postedToken) && preg_match('/^[a-f0-9]{32}\.[a-f0-9]{64}$/D', $postedToken) ? $postedToken : '';
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Establecer contraseña · IZZY</title>
<style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#edf4fa;color:#112b40;font:16px/1.5 Arial,sans-serif}
main{box-sizing:border-box;width:min(34rem,calc(100% - 2rem));background:white;border:1px solid #cddfea;border-radius:1rem;overflow:hidden}
header{padding:1rem 1.4rem;background:#112b40;color:white;border-bottom:3px solid #00a5d5}
h1{margin:0;font-size:1.4rem}section{padding:1.4rem}label{display:block;margin:.85rem 0 .25rem;font-weight:bold}
input:not([type=hidden]){box-sizing:border-box;width:100%;padding:.65rem;border:1px solid #aec7da;border-radius:.45rem}
button,a{display:inline-block;margin-top:1rem;background:#0878b5;color:white;padding:.62rem .9rem;border:0;border-radius:.45rem;font-weight:bold;text-decoration:none}
p[role=status]{padding:.65rem;background:#e8f3fa;border-radius:.45rem}
</style>
</head>
<body><main><header><h1>Establecer contraseña</h1></header><section>
<?php if ($message !== ''): ?><p role="status"><?= emailTemplates::esc($message) ?></p><?php endif; ?>
<?php if ($success): ?><a href="<?= emailTemplates::esc(emailTemplates::origin().'/login/') ?>">Iniciar sesión en IZZY</a>
<?php else: ?>
<p id="passwordHelp">Ingrese y confirme su nueva contraseña. Use al menos ocho caracteres.</p>
<form method="post" autocomplete="off">
<input type="hidden" name="csrf" value="<?= emailTemplates::esc($_SESSION['izzy_password_csrf']) ?>">
<input type="hidden" name="token" id="linkToken" value="<?= emailTemplates::esc($postedToken) ?>">
<label for="newPassword">Nueva contraseña</label><input id="newPassword" type="password" name="password" minlength="8" maxlength="120" autocomplete="new-password" required>
<label for="confirmation">Confirmar contraseña</label><input id="confirmation" type="password" name="confirmation" minlength="8" maxlength="120" autocomplete="new-password" required>
<button id="savePassword" disabled>Guardar contraseña</button>
</form>
<script>
const token = document.getElementById('linkToken');
const candidate = location.hash.slice(1) || token.value;
if (/^[a-f0-9]{32}\.[a-f0-9]{64}$/.test(candidate)) {
    token.value = candidate;
    document.getElementById('savePassword').disabled = false;
} else document.getElementById('passwordHelp').textContent = 'Abra el enlace completo que recibió por correo.';
if (location.hash) history.replaceState(null, '', location.pathname);
</script>
<?php endif; ?>
</section></main></body></html>
