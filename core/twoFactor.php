<?php
$peticionAjax = true;
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/mainModel.php';
require_once __DIR__.'/IzzyTwoFactor.php';
require_once __DIR__.'/IzzyAuthenticatorQr.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$send = static function (array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $send(['message'=>'Método no permitido.'], 405);
if (!empty(mainModel::validarSesion()['error'])) $send(['message'=>'Inicie sesión de nuevo.'], 401);
$csrf = (string)($_SESSION['izzy_2fa_csrf'] ?? '');
if ($csrf === '' || !hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
    $send(['message'=>'Recargue la página y vuelva a intentarlo.'], 403);
}

try {
    $model = new mainModel();
    $database = (string)($_SESSION['db_cliente'] ?: DB_MAIN);
    $id = (int)$_SESSION['user_sd'];
    $privilege = (int)($_SESSION['privilegio_sd'] ?? 0);
    $main = $model->connectionDBLocal(DB_MAIN);
    $state = IzzyTwoFactor::state($main, $database, $id);
    $action = (string)($_POST['action'] ?? 'status');
    if ($action === 'status') $send(['enabled'=>!!$state,'mobile'=>!empty($state['mobile_required'])]);
    if (!in_array($action, ['start','confirm','disable','reset','scope'], true)) $send(['message'=>'Acción inválida.'], 400);

    if ($action === 'confirm') {
        $pending = $_SESSION['izzy_2fa_pending'] ?? [];
        if (($pending['database'] ?? null) !== $database || ($pending['user'] ?? null) !== $id
            || ($pending['expires'] ?? 0) < time() || $state || ($pending['attempts'] ?? 0) >= 5) {
            unset($_SESSION['izzy_2fa_pending']);
            $send(['message'=>'La configuración expiró. Empiece de nuevo.'], 409);
        }
        $_SESSION['izzy_2fa_pending']['attempts']++;
        $step = IzzyTwoFactor::match($pending['key'], (string)($_POST['code'] ?? ''));
        if ($step === null) $send(['message'=>'El código no es válido.'], 400);
        $secret = IzzyTwoFactor::seal($pending['key'], $database, $id);
        $stmt = $main->prepare('INSERT INTO user_two_factor (account_db,user_id,secret,last_step) VALUES (?,?,?,?)');
        $stmt->bind_param('sisi', $database, $id, $secret, $step);
        $stmt->execute();
        $stmt->close();
        unset($_SESSION['izzy_2fa_pending']);
        $send(['enabled'=>true,'message'=>'Verificación en dos pasos activada.']);
    }

    $account = $model->connectionDBLocal($database);
    $stmt = $account->prepare('SELECT password, empresa_id FROM users WHERE users_id=? AND estado=1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $password = (string)($_POST['password'] ?? '');
    if (!$user || $password === '' || strlen($password) > 120
        || !hash_equals((string)$user['password'], (string)$model->encryption($password))) {
        $send(['message'=>'La contraseña actual no coincide.'], 403);
    }
    if ($action === 'start') {
        $host = strtolower((string)parse_url(SERVERURL, PHP_URL_HOST));
        if ($host === 'demo.izzycloud.app' && $database === DB_MAIN && $id === 1) {
            $send(['message'=>'Usa una cuenta personal para configurar un autenticador en Demo.'], 403);
        }
        if ($state) $send(['message'=>'La verificación ya está activa.'], 409);
        $key = random_bytes(20);
        $_SESSION['izzy_2fa_pending'] = ['key'=>$key,'expires'=>time()+300,'attempts'=>0,'database'=>$database,'user'=>$id];
        $secret = IzzyTwoFactor::base32($key);
        $uri = 'otpauth://totp/IZZY:Cuenta-'.$id.'?secret='.$secret.'&issuer=IZZY';
        $send(['key'=>$secret,'qr'=>IzzyAuthenticatorQr::dataUrl($uri)]);
    }
    if ($state && !IzzyTwoFactor::verify($main, $database, $id, (string)($_POST['code'] ?? ''))) {
        $send(['message'=>'Ingrese un código vigente de su autenticador.'], 403);
    }

    if ($action === 'scope') {
        if (!$state) $send(['message'=>'Activa el autenticador primero.'], 409);
        $mobile = isset($_POST['mobile']) ? 1 : 0;
        $stmt = $main->prepare('UPDATE user_two_factor SET mobile_required=? WHERE account_db=? AND user_id=?');
        $stmt->bind_param('isi', $mobile, $database, $id);
        $stmt->execute();
        $stmt->close();
        $send(['enabled'=>true,'mobile'=>!!$mobile,'message'=>'Preferencia de acceso móvil guardada.']);
    }

    $targetDb = $database;
    $targetId = $id;
    if ($action === 'reset') {
        $targetId = filter_var($_POST['target'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$targetId) $send(['message'=>'Indique el ID del usuario.'], 400);
        if ($database === DB_MAIN && $privilege === 1 && (int)$user['empresa_id'] === 1) {
            $customer = filter_var($_POST['customer'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if (!$customer) $send(['message'=>'Indique el código de cliente.'], 400);
            $stmt = $main->prepare('SELECT db FROM server_customers WHERE codigo_cliente=? AND sistema_id=1 AND estado=1 AND db_imported=1 LIMIT 2');
            $stmt->bind_param('i', $customer);
            $stmt->execute();
            $rows = $stmt->get_result();
            $targetDb = $rows->num_rows === 1 ? (string)$rows->fetch_row()[0] : '';
            $stmt->close();
            if ($targetDb === '' || $targetDb === DB_MAIN || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $targetDb)) {
                $send(['message'=>'No se encontró una cuenta IZZY activa para ese código.'], 404);
            }
        } elseif ($database === DB_MAIN || $privilege !== 2) {
            $send(['message'=>'No tiene permisos para restablecer este usuario.'], 403);
        }
        $targetDbConn = $model->connectionDBLocal($targetDb);
        $stmt = $targetDbConn->prepare('SELECT empresa_id, privilegio_id FROM users WHERE users_id=? LIMIT 1');
        $stmt->bind_param('i', $targetId);
        $stmt->execute();
        $target = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$target || (int)$target['privilegio_id'] === 1 || ($database !== DB_MAIN &&
            ((int)$target['empresa_id'] !== (int)$user['empresa_id'] || $targetId === $id || (int)$target['privilegio_id'] === 2))) {
            $send(['message'=>'Ese usuario no se puede restablecer desde esta cuenta.'], 403);
        }
    }
    $stmt = $main->prepare('DELETE FROM user_two_factor WHERE account_db=? AND user_id=?');
    $stmt->bind_param('si', $targetDb, $targetId);
    $stmt->execute();
    $changed = $stmt->affected_rows === 1;
    $stmt->close();
    unset($_SESSION['izzy_2fa_pending']);
    if ($action === 'reset' && $changed) {
        error_log(sprintf('IZZY 2FA: restablecimiento administrativo actor=%s/%d destino=%s/%d', $database, $id, $targetDb, $targetId));
    }
    $send(['enabled'=>$action === 'reset' && !!$state,'mobile'=>$action === 'reset' && !empty($state['mobile_required']),'message'=>$changed ? 'Verificación restablecida.' : 'El usuario no tenía la verificación activa.']);
} catch (Throwable $error) {
    error_log('IZZY 2FA: fallo en configuración ('.get_class($error).' '.$error->getCode().')');
    $send(['message'=>'No se pudo completar la operación de seguridad.'], 503);
}

