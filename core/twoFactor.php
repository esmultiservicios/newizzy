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
    $database = (string)(($_SESSION['db_cliente'] ?? '') ?: DB_MAIN);
    $id = (int)$_SESSION['user_sd'];
    $action = (string)($_POST['action'] ?? 'status');
    if (!in_array($action, ['alerts','read_alerts','policy','status','start','confirm','disable','reset','scope','users','companies','overview','revoke_mobile','revoke_session','recovery_codes'], true)) $send(['message'=>'Acción inválida.'], 400);

    if (IZZY_PUBLIC_DEMO || (IZZY_DEMO_SITE && $database === DB_MAIN && $id === 1 && !IZZY_DEMO_2FA_TEST)) {
        $send(['message'=>IZZY_PUBLIC_DEMO ? 'Esta operación no está disponible en Demo.'
            : 'La prueba con esta cuenta requiere habilitar el modo privado de 2FA en el servidor de Demo.'], 403);
    }

    $main = $model->connectionDBLocal(DB_MAIN);
    if ($action === 'alerts' || $action === 'read_alerts') {
        $send(['alerts'=>IzzySecurityEvents::alerts($main, $database, $id, $action === 'read_alerts')]);
    }
    $state = IzzyTwoFactor::state($main, $database, $id);
    $displayName = "COALESCE(NULLIF(c.empresa,''), c.nombre)";
    $registry = "FROM server_customers sc JOIN clientes c ON c.clientes_id=sc.clientes_id
        WHERE sc.sistema_id=1 AND sc.estado=1 AND sc.db_imported=1
        AND sc.db <> ? AND sc.db REGEXP '^[a-zA-Z0-9_]{1,64}$'";
    $mainName = DB_MAIN;
    $notifyChange = static function (bool $active) use ($model, $database, $id): void {
        register_shutdown_function(static function () use ($model, $database, $id, $active): void {
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            ob_start();
            try {
                $account = $model->connectionDBLocal($database);
                $stmt = $account->prepare("SELECT email, username, empresa_id FROM users WHERE users_id=? AND estado=1");
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$user || !filter_var($user['email'], FILTER_VALIDATE_EMAIL)) return;
                require_once __DIR__.'/correo/sendEmail.php';
                $tone = $active ? 'success' : 'warning';
                $body = emailTemplates::title($active ? 'Su cuenta está más protegida' : 'Verificación desactivada',
                    $active ? 'Verificación en dos pasos activa' : 'Cambio de seguridad', $tone)
                    .emailTemplates::card(['Cuenta asociada'=>$user['email']], 'Aplicación autenticadora')
                    .emailTemplates::notice('Protección de su cuenta', $active
                        ? 'En sus próximos inicios de sesión deberá ingresar el código de su autenticador.'
                        : 'Puede volver a configurar un autenticador desde Seguridad de la cuenta.', $tone)
                    .emailTemplates::notice('¿No reconoce esta actividad?', 'Contacte a soporte para proteger su cuenta.', 'warning')
                    .emailTemplates::action('Revisar mi cuenta', emailTemplates::origin().'/login/', true);
                (new sendEmail($database))->enviarCorreo([$user['email']=>$user['username']], [],
                    $active ? 'IZZY | Verificación en dos pasos activada' : 'IZZY | Verificación en dos pasos desactivada',
                    $body, 1, (int)$user['empresa_id'], [], $tone);
            } catch (Throwable $error) {
                error_log('IZZY 2FA: no se pudo emitir la notificación de cambio.');
            } finally { ob_end_clean(); }
        });
    };
    if ($action === 'status') {
        $context = null;
        if ($database !== DB_MAIN && (int)($_SESSION['privilegio_sd'] ?? 0) === 2) {
            $stmt = $main->prepare("SELECT sc.codigo_cliente code, $displayName name $registry AND sc.db=? ORDER BY sc.server_customers_id LIMIT 1");
            $stmt->bind_param('ss', $mainName, $database);
            $stmt->execute();
            $context = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
        $send(['enabled'=>!!$state,'mobile'=>!empty($state['mobile_required']),'context'=>$context]);
    }

    if ($action === 'overview') {
        $account = $model->connectionDBLocal($database);
        $stmt = $account->prepare("SELECT u.email, u.colaboradores_id, u.empresa_id, u.privilegio_id, COALESCE(c.nombre,u.username) name, e.nombre company, p.nombre role, job.nombre position
            FROM users u LEFT JOIN colaboradores c ON c.colaboradores_id=u.colaboradores_id
            LEFT JOIN empresa e ON e.empresa_id=u.empresa_id LEFT JOIN privilegio p ON p.privilegio_id=u.privilegio_id
            LEFT JOIN puestos job ON job.puestos_id=c.puestos_id
            WHERE u.users_id=? AND u.estado=1");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $identity = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$identity) $send(['message'=>'Cuenta inactiva.'], 403);
        $before = max(0, (int)($_POST['before'] ?? 0));
        $stmt = $account->prepare('SELECT historial_acceso_id id, fecha, acceso FROM historial_acceso
            WHERE colaboradores_id=? AND (?=0 OR historial_acceso_id<?) ORDER BY historial_acceso_id DESC LIMIT 6');
        $stmt->bind_param('iii', $identity['colaboradores_id'], $before, $before);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $activity = array_slice($rows, 0, 5);
        $next = count($rows)>5 ? (int)$activity[4]['id'] : null;
        $stmt = $main->prepare('SELECT COUNT(DISTINCT r.family_id) total FROM api_auth_refresh_tokens r
            WHERE r.db_cliente=? AND r.users_id=? AND r.rotated_at IS NULL AND r.revoked_at IS NULL AND r.expires_at>NOW()
            AND NOT EXISTS (SELECT 1 FROM api_auth_refresh_tokens origin
                WHERE origin.family_id=r.family_id AND origin.created_at<=NOW()-INTERVAL 30 DAY)');
        $stmt->bind_param('si', $database, $id);
        $stmt->execute();
        $mobileSessions = (int)$stmt->get_result()->fetch_assoc()['total'];
        $stmt->close();
        $companyId = (int)$_SESSION['empresa_id_sd'];
        $web = IzzyWebRegistry::active($main, $database, $id, $companyId);
        $stmt = $main->prepare('SELECT active_refresh.family_id id, UNIX_TIMESTAMP(MIN(origin.created_at)) started_at,
            UNIX_TIMESTAMP(active_refresh.created_at) activity_at, metadata.ip, metadata.user_agent
            FROM api_auth_refresh_tokens active_refresh JOIN api_auth_refresh_tokens origin ON origin.family_id=active_refresh.family_id
            LEFT JOIN izzy_mobile_sessions metadata ON metadata.family_id=active_refresh.family_id
            WHERE active_refresh.db_cliente=? AND active_refresh.users_id=? AND active_refresh.empresa_id=?
            AND active_refresh.rotated_at IS NULL AND active_refresh.revoked_at IS NULL AND active_refresh.expires_at>NOW()
            GROUP BY active_refresh.family_id,active_refresh.created_at,metadata.ip,metadata.user_agent HAVING MIN(origin.created_at)>NOW()-INTERVAL 30 DAY');
        $stmt->bind_param('sii', $database, $id, $companyId);
        $stmt->execute();
        $mobile = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $events = IzzySecurityEvents::recent($main, $database, $id);
        $policy = IzzyTwoFactorPolicy::mode($main, $database, $companyId);
        $canSetPolicy = IzzyTwoFactorPolicy::administrator((int)$identity['privilegio_id'])
            && ($_SESSION['modo_soporte'] ?? '') !== 'SI';
        unset($identity['privilegio_id'], $identity['empresa_id']);
        $send(['identity'=>['id'=>$id]+$identity, 'enabled'=>(bool)$state, 'activity'=>$activity, 'next'=>$next,
            'mobileSessions'=>$mobileSessions, 'policy'=>$policy,'canSetPolicy'=>$canSetPolicy,'webRegistry'=>IzzyWebRegistry::enabled(), 'web'=>$web, 'mobileFamilies'=>$mobile, 'events'=>$events]);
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
        IzzyTwoFactor::activate($main, $database, $id, $pending['key'], $step);
        unset($_SESSION['izzy_2fa_pending']);
        $_SESSION['izzy_factor_verified'] = true;
        $notifyChange(true);
        $send(['enabled'=>true,'message'=>'Verificación en dos pasos activada.']);
    }

    $account = $model->connectionDBLocal($database);
    $stmt = $account->prepare('SELECT u.users_id, u.password, u.empresa_id, u.privilegio_id, u.email, u.username, c.nombre display_name
        FROM users u LEFT JOIN colaboradores c ON c.colaboradores_id=u.colaboradores_id WHERE u.users_id=? AND u.estado=1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $password = (string)($_POST['password'] ?? '');
    if (!$user) $send(['message'=>'Cuenta inactiva.'], 403);
    if (!in_array($action, ['companies','users'], true) && ($password === '' || strlen($password) > 120
        || !IzzyPassword::verify($password, $user['password']))) {
        $send(['message'=>'La contraseña actual no coincide.'], 403);
    }
    if ($action === 'start') {
        if ($state) $send(['message'=>'La verificación ya está activa.'], 409);
        $key = random_bytes(20);
        $_SESSION['izzy_2fa_pending'] = ['key'=>$key,'expires'=>time()+300,'attempts'=>0,'database'=>$database,'user'=>$id];
        $send(IzzyTwoFactor::enrollment($main, $database, $user, $key));
    }
    if (!in_array($action, ['users','companies'], true) && $state && !IzzyTwoFactor::verify($main, $database, $id, (string)($_POST['code'] ?? ''))) {
        $send(['message'=>'Ingrese un código vigente de su autenticador.'], 403);
    }

    if ($action === 'policy') {
        $mode = (string)($_POST['policy'] ?? '');
        if (!IzzyTwoFactorPolicy::administrator((int)$user['privilegio_id']) || ($_SESSION['modo_soporte'] ?? '') === 'SI') {
            $send(['message'=>'No tienes permiso para cambiar la política de esta empresa.'], 403);
        }
        if (!$state || !in_array($mode, IzzyTwoFactorPolicy::MODES, true)) {
            $send(['message'=>'Activa tu autenticador y selecciona una política válida.'], 409);
        }
        IzzyTwoFactorPolicy::change($main, $database, (int)$user['empresa_id'], $id, $mode);
        $_SESSION['izzy_factor_verified'] = true;
        $send(['message'=>'Política de seguridad actualizada.']);
    }

    if ($action === 'recovery_codes') {
        if (!$state) $send(['message'=>'Configura primero el autenticador.'], 409);
        $send(['codes'=>IzzyRecoveryCodes::replace($main, $database, $id)]);
    }

    if ($action === 'revoke_session') {
        $mode = (string)($_POST['mode'] ?? '');
        $kind = (string)($_POST['kind'] ?? '');
        $company = (int)$_SESSION['empresa_id_sd'];
        if ($kind === 'web' && IzzyWebRegistry::enabled() && in_array($mode, ['one','others','all'], true)) {
            $active = IzzyWebRegistry::active($main, $database, $id, $company);
            $sessionId = (int)($_POST['session'] ?? 0);
            $current = $mode === 'all';
            if ($mode === 'one') foreach ($active as $entry) {
                if ((int)$entry['id'] === $sessionId && (bool)$entry['is_current']) $current = true;
            }
            IzzyWebRegistry::revoke($main, $database, $id, $company, $mode, $sessionId);
            IzzySecurityEvents::add($main, $database, $id, 'web_session_revoked');
            $send(['message'=>'Se cerraron las sesiones seleccionadas.', 'signedOut'=>$current]);
        }
        $family = (string)($_POST['session'] ?? '');
        if ($kind !== 'mobile' || $mode !== 'one' || !preg_match('/\A[a-f0-9]{32}\z/', $family)) {
            $send(['message'=>'Sesión no válida.'], 400);
        }
        $main->begin_transaction();
        try {
            $stmt = $main->prepare('UPDATE api_auth_refresh_tokens SET revoked_at=NOW() WHERE family_id=?
                AND db_cliente=? AND users_id=? AND empresa_id=? AND revoked_at IS NULL');
            $stmt->bind_param('ssii', $family, $database, $id, $company);
            $stmt->execute();
            $changed = $stmt->affected_rows > 0;
            $stmt->close();
            if ($changed) {
                $stmt = $main->prepare('UPDATE api_auth_tokens SET revoked_at=NOW() WHERE refresh_family_id=?
                    AND db_cliente=? AND users_id=? AND empresa_id=? AND revoked_at IS NULL');
                $stmt->bind_param('ssii', $family, $database, $id, $company);
                $stmt->execute();
                $stmt->close();
                IzzySecurityEvents::add($main, $database, $id, 'mobile_session_revoked');
            }
            $main->commit();
        } catch (Throwable $error) {
            $main->rollback();
            throw $error;
        }
        $send(['message'=>$changed ? 'Sesión móvil cerrada.' : 'La sesión ya no está activa.']);
    }

    if ($action === 'revoke_mobile') {
        $main->begin_transaction();
        try {
            IzzyTwoFactor::revokeMobile($main, $database, $id);
            IzzySecurityEvents::add($main, $database, $id, 'mobile_sessions_revoked');
            $main->commit();
        } catch (Throwable $error) {
            $main->rollback();
            throw $error;
        }
        $send(['message'=>'Sesiones móviles cerradas.']);
    }

    if ($action === 'scope') {
        if (!$state) $send(['message'=>'Activa el autenticador primero.'], 409);
        $mobile = isset($_POST['mobile']) ? 1 : 0;
        $main->begin_transaction();
        try {
            $stmt = $main->prepare('UPDATE user_two_factor SET mobile_required=? WHERE account_db=? AND user_id=?');
            $stmt->bind_param('isi', $mobile, $database, $id);
            $stmt->execute();
            $changed = $stmt->affected_rows === 1;
            $stmt->close();
            if ($changed && $mobile) IzzyTwoFactor::revokeMobile($main, $database, $id);
            if ($changed) IzzySecurityEvents::add($main, $database, $id, 'mobile_factor_changed');
            $main->commit();
        } catch (Throwable $error) {
            $main->rollback();
            throw $error;
        }
        $send(['enabled'=>true,'mobile'=>!!$mobile,'message'=>'Preferencia de acceso móvil guardada.']);
    }

    if ($action === 'reset' && !$state) {
        $send(['message'=>'Configura tu autenticador antes de restablecer el de otra cuenta.'], 409);
    }
    if (in_array($action, ['reset','users','companies'], true)) {
        $company = (int)$user['empresa_id'];
        $privilege = (int)$user['privilegio_id'];
        $isMainAdmin = $database === DB_MAIN && $privilege === 1 && $company === 1;
        if (!$isMainAdmin && ($database === DB_MAIN || $privilege !== 2 || $action === 'companies')) {
            $send(['message'=>'No tiene permisos para administrar la recuperación.'], 403);
        }

        $query = trim((string)($_POST['q'] ?? ''));
        if (strlen($query) > 120) $send(['results'=>[], 'pagination'=>['more'=>false]]);
        $page = max(1, min(100, (int)($_POST['page'] ?? 1)));
        $offset = ($page - 1) * 20;
        if ($action === 'companies') {
            $stmt = $main->prepare("SELECT sc.server_customers_id id, sc.codigo_cliente code, c.rtn,
                    $displayName text $registry
                    AND (LOCATE(?, $displayName)>0 OR LOCATE(?,c.rtn)>0 OR LOCATE(?,CAST(sc.codigo_cliente AS CHAR))>0)
                    ORDER BY text, id LIMIT 21 OFFSET ?");
            $stmt->bind_param('ssssi', $mainName, $query, $query, $query, $offset);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $send(['results'=>array_slice($rows, 0, 20), 'pagination'=>['more'=>count($rows)>20]]);
        }

        $targetDb = $database;
        $companyLabel = $isMainAdmin ? 'Usuarios internos' : 'Mi empresa';
        $companyCode = null;
        if ($isMainAdmin) {
            $origin = (string)($_POST['origin'] ?? 'internal');
            if (!in_array($origin, ['internal','customer'], true)) $send(['message'=>'Origen inválido.'], 400);
            if ($origin === 'customer') {
                $customer = filter_var($_POST['customer'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
                if (!$customer) $send(['message'=>'Selecciona una empresa cliente.'], 400);
                $stmt = $main->prepare("SELECT sc.db, sc.codigo_cliente, $displayName AS nombre $registry AND sc.server_customers_id=? LIMIT 1");
                $stmt->bind_param('si', $mainName, $customer);
                $stmt->execute();
                $record = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$record) $send(['message'=>'No se encontró una cuenta IZZY activa.'], 404);
                $targetDb = $record['db'];
                $companyLabel = $record['nombre'];
                $companyCode = $record['codigo_cliente'];
            }
        } else {
            $stmt = $main->prepare("SELECT sc.codigo_cliente, $displayName AS nombre $registry AND sc.db=? LIMIT 1");
            $stmt->bind_param('ss', $mainName, $database);
            $stmt->execute();
            $record = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $companyLabel = $record['nombre'] ?? $companyLabel;
            $companyCode = $record['codigo_cliente'] ?? null;
        }

        $targetDbConn = $targetDb === $database ? $account : $model->connectionDBLocal($targetDb);
        $scope = $isMainAdmin ? 'u.privilegio_id <> 1' : 'u.privilegio_id NOT IN (1,2) AND u.empresa_id=?';
        $userQuery = "SELECT u.users_id id, u.email, u.empresa_id, COALESCE(NULLIF(c.nombre,''), u.username) text,
                    COALESCE(p.nombre,'') role
                    FROM users u LEFT JOIN colaboradores c ON c.colaboradores_id=u.colaboradores_id
                    LEFT JOIN privilegio p ON p.privilegio_id=u.privilegio_id
                    WHERE $scope AND u.estado=1";
        if ($action === 'users') {
            $stmt = $targetDbConn->prepare("$userQuery AND (LOCATE(?,COALESCE(NULLIF(c.nombre,''),u.username))>0
                    OR LOCATE(?,u.email)>0 OR LOCATE(?,CAST(u.users_id AS CHAR))>0)
                    ORDER BY text, u.users_id LIMIT 21 OFFSET ?");
            if ($isMainAdmin) $stmt->bind_param('sssi', $query, $query, $query, $offset);
            else $stmt->bind_param('isssi', $company, $query, $query, $query, $offset);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            $results = array_slice($rows, 0, 20);
            if ($results) {
                $ids = array_column($results, 'id');
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = $main->prepare("SELECT user_id FROM user_two_factor WHERE account_db=? AND user_id IN ($placeholders)");
                $stmt->bind_param('s'.str_repeat('i', count($ids)), $targetDb, ...$ids);
                $stmt->execute();
                $enabledIds = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'user_id'));
                $stmt->close();
                foreach ($results as &$row) {
                    $row['enabled'] = in_array((int)$row['id'], $enabledIds, true);
                    $row['company'] = $companyLabel;
                    $row['code'] = $companyCode;
                }
                unset($row);
            }
            $send(['results'=>$results, 'pagination'=>['more'=>count($rows)>20], 'context'=>['name'=>$companyLabel, 'code'=>$companyCode]]);
        }

        $targetId = filter_var($_POST['target'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if (!$targetId || ($targetDb === $database && $targetId === $id)) $send(['message'=>'Selecciona otro usuario autorizado.'], 400);
        $stmt = $targetDbConn->prepare("$userQuery AND u.users_id=? LIMIT 1");
        if ($isMainAdmin) $stmt->bind_param('i', $targetId);
        else $stmt->bind_param('ii', $company, $targetId);
        $stmt->execute();
        $target = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$target) $send(['message'=>'Ese usuario no se puede restablecer desde esta cuenta.'], 403);

        $main->begin_transaction();
        try {
            $stmt = $main->prepare('DELETE FROM user_two_factor WHERE account_db=? AND user_id=?');
            $stmt->bind_param('si', $targetDb, $targetId);
            $stmt->execute();
            $changed = $stmt->affected_rows === 1;
            $stmt->close();
            if ($changed) {
                IzzyRecoveryCodes::clear($main, $targetDb, $targetId);
                IzzySecurityEvents::add($main, $targetDb, $targetId, 'totp_reset');
                IzzyTwoFactor::revokeMobile($main, $targetDb, $targetId);
                IzzyWebRegistry::revoke($main, $targetDb, $targetId, (int)$target['empresa_id'], 'all');
                IzzySecurityEvents::add($main, $database, $id, 'totp_admin_reset');
                $stmt = $main->prepare('INSERT INTO user_two_factor_audit (actor_db,actor_user,target_db,target_user) VALUES (?,?,?,?)');
                $stmt->bind_param('sisi', $database, $id, $targetDb, $targetId);
                $stmt->execute();
                $stmt->close();
            }
            $main->commit();
        } catch (Throwable $error) {
            $main->rollback();
            throw $error;
        }

        if ($changed && filter_var($target['email'], FILTER_VALIDATE_EMAIL)) {
            register_shutdown_function(static function () use ($target, $targetDb) {
                if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                ob_start();
                try {
                    require_once __DIR__.'/correo/sendEmail.php';
                    $title = 'Restablecimiento de verificación en dos pasos';
                    $body = emailTemplates::title($title, 'Cambio administrativo', 'warning')
                        .emailTemplates::card(['Cuenta afectada'=>$target['email']])
                        .emailTemplates::notice('Configure nuevamente su autenticador',
                            'Un administrador retiró la vinculación anterior y revocó los accesos registrados.', 'warning')
                        .emailTemplates::action('Revisar mi cuenta', emailTemplates::origin().'/login/', true);
                    (new sendEmail($targetDb))->enviarCorreo([$target['email']=>$target['text']], [], 'IZZY | '.$title,
                        $body, 1, (int)$target['empresa_id'], [], 'warning');
                } catch (Throwable $error) {
                    error_log('IZZY 2FA: no se pudo emitir la notificación de restablecimiento.');
                } finally { ob_end_clean(); }
            });
        }
        $send(['enabled'=>!!$state,'mobile'=>!empty($state['mobile_required']),
            'message'=>$changed ? 'Verificación restablecida.' : 'El usuario no tenía la verificación activa.']);
    }

    $main->begin_transaction();
    try {
        IzzyTwoFactor::state($main, $database, $id, true);
        $mode = IzzyTwoFactorPolicy::mode($main, $database, (int)$user['empresa_id']);
        if (IzzyTwoFactorPolicy::applies($mode, (int)$user['privilegio_id'])) {
            $main->rollback();
            $send(['message'=>'Tu empresa requiere verificación en dos pasos.'], 409);
        }
        $stmt = $main->prepare('DELETE FROM user_two_factor WHERE account_db=? AND user_id=?');
        $stmt->bind_param('si', $database, $id);
        $stmt->execute();
        $stmt->close();
        IzzyRecoveryCodes::clear($main, $database, $id);
        if ($state) {
            IzzyTwoFactor::revokeMobile($main, $database, $id);
            IzzySecurityEvents::add($main, $database, $id, 'totp_disabled');
        }
        $main->commit();
    } catch (Throwable $error) {
        $main->rollback();
        throw $error;
    }
    unset($_SESSION['izzy_2fa_pending']);
    if ($state) $notifyChange(false);
    $send(['enabled'=>false,'mobile'=>false,'message'=>'Verificación en dos pasos desactivada.']);
} catch (Throwable $error) {
    error_log('IZZY 2FA: fallo en configuración ('.get_class($error).' '.$error->getCode().')');
    $send(['message'=>'No se pudo completar la operación de seguridad.'], 503);
}
