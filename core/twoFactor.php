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
    if (!in_array($action, ['start','confirm','disable','reset','scope','users'], true)) $send(['message'=>'Acción inválida.'], 400);

    $demo = strtolower((string)parse_url(SERVERURL, PHP_URL_HOST)) === 'demo.izzycloud.app';
    if (IZZY_PUBLIC_DEMO || ($demo && $database === DB_MAIN && $id === 1)) {
        $send(['message'=>IZZY_PUBLIC_DEMO ? 'Esta operación no está disponible en Demo.'
            : 'Inicia sesión con tu cuenta privada de pruebas para administrar la verificación en dos pasos.'], 403);
    }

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
        if ($state) $send(['message'=>'La verificación ya está activa.'], 409);
        $key = random_bytes(20);
        $_SESSION['izzy_2fa_pending'] = ['key'=>$key,'expires'=>time()+300,'attempts'=>0,'database'=>$database,'user'=>$id];
        $secret = IzzyTwoFactor::base32($key);
        $uri = 'otpauth://totp/IZZY:Cuenta-'.$id.'?secret='.$secret.'&issuer=IZZY';
        $send(['key'=>$secret,'qr'=>IzzyAuthenticatorQr::dataUrl($uri)]);
    }
    if ($action !== 'users' && $state && !IzzyTwoFactor::verify($main, $database, $id, (string)($_POST['code'] ?? ''))) {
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
    if (in_array($action, ['reset','users'], true)) {
        $targetId = filter_var($_POST['target'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($action === 'reset' && !$targetId) $send(['message'=>'Indique el ID del usuario.'], 400);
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
        $company = (int)$user['empresa_id'];
        $scope = $database === DB_MAIN
            ? 'u.privilegio_id <> 1'
            : 'u.privilegio_id NOT IN (1, 2) AND u.empresa_id = ? AND u.users_id <> ?';
        if ($action === 'users') {
            $query = trim((string)($_POST['q'] ?? ''));
            if ($query === '' || strlen($query) > 120) $send(['results'=>[]]);
            $sql = "SELECT u.users_id, u.email, COALESCE(c.nombre, u.username) AS nombre
                    FROM users u LEFT JOIN colaboradores c ON c.colaboradores_id = u.colaboradores_id
                    WHERE $scope AND u.estado = 1 AND (
                        LOCATE(?, COALESCE(c.nombre, u.username)) > 0
                        OR LOCATE(?, u.email) > 0 OR LOCATE(?, CAST(u.users_id AS CHAR)) > 0)
                    ORDER BY nombre, u.users_id LIMIT 25";
            $stmt = $targetDbConn->prepare($sql);
            if ($database === DB_MAIN) {
                $stmt->bind_param('sss', $query, $query, $query);
            } else {
                $stmt->bind_param('iisss', $company, $id, $query, $query, $query);
            }
            $stmt->execute();
            $matches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $send(['results'=>array_map(static fn(array $row): array => [
                'id'=>(int)$row['users_id'],
                'text'=>sprintf('%s · %s · ID %d', $row['nombre'], $row['email'], $row['users_id'])
            ], $matches)]);
        }
        $stmt = $targetDbConn->prepare("SELECT 1 FROM users u WHERE $scope AND u.users_id = ? AND u.estado = 1 LIMIT 1");
        if ($database === DB_MAIN) {
            $stmt->bind_param('i', $targetId);
        } else {
            $stmt->bind_param('iii', $company, $id, $targetId);
        }
        $stmt->execute();
        $target = $stmt->get_result()->fetch_row();
        $stmt->close();
        if (!$target) $send(['message'=>'Ese usuario no se puede restablecer desde esta cuenta.'], 403);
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

