<?php

final class IzzyWebRegistry
{
    public static function enabled(): bool
    {
        return getenv('IZZY_WEB_REGISTRY') === '1';
    }

    private static function connection(): mysqli
    {
        $db = new mysqli(SERVER, USER, PASS, DB_MAIN);
        $db->set_charset('utf8mb4');
        return $db;
    }

    public static function register(): void
    {
        if (!self::enabled()) return;
        $db = self::connection();
        $hash = self::currentHash();
        $database = (string)(($_SESSION['db_cliente'] ?? '') ?: DB_MAIN);
        $user = (int)$_SESSION['user_sd'];
        $company = (int)$_SESSION['empresa_id_sd'];
        $now = time();
        $ip = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: null;
        $agent = substr(preg_replace('/[^\x20-\x7e]/', '', $_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null;
        $end = $now + (($_SESSION['modo_soporte'] ?? '') === 'SI' ? IzzyWebSession::SUPPORT_LIMIT : IzzyWebSession::ABSOLUTE_LIMIT);
        $stmt = $db->prepare('INSERT INTO izzy_web_sessions
            (session_hash,account_db,user_id,company_id,ip,user_agent,started_at,activity_at,absolute_at)
            VALUES (?,?,?,?,?,?,?,?,?)');
        $stmt->bind_param('ssiissiii', $hash, $database, $user, $company, $ip, $agent, $now, $now, $end);
        $stmt->execute();
        $stmt->close();
        $db->close();
    }

    private static function currentHash(): string
    {
        return hash('sha256', (string)($_SESSION['token_sd'] ?? ''));
    }

    public static function enforce(): void
    {
        if (empty($_SESSION['user_sd'])) return;
        require_once __DIR__.'/IzzyTwoFactor.php';
        if (!self::enabled() && IZZY_PUBLIC_DEMO) return;
        try {
            $db = self::connection();
            $hash = self::currentHash();
            $database = (string)(($_SESSION['db_cliente'] ?? '') ?: DB_MAIN);
            $user = (int)$_SESSION['user_sd'];
            $company = (int)($_SESSION['empresa_id_sd'] ?? 0);
            $valid = true;
            if (self::enabled()) {
                $now = time();
                $idle = $now - IzzyWebSession::IDLE_LIMIT;
                $stmt = $db->prepare('SELECT 1 FROM izzy_web_sessions WHERE session_hash=? AND account_db=? AND
                    user_id=? AND company_id=? AND revoked_at IS NULL AND absolute_at>? AND activity_at>?');
                $stmt->bind_param('ssiiii', $hash, $database, $user, $company, $now, $idle);
                $stmt->execute();
                $valid = $stmt->get_result()->num_rows === 1;
                $stmt->close();
            }
            $mode = IzzyTwoFactorPolicy::mode($db, $database, $company);
            if ($valid && $mode !== 'optional') {
                if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $database)) throw new RuntimeException();
                $stmt = $db->prepare("SELECT privilegio_id FROM `$database`.users WHERE users_id=? AND empresa_id=? AND estado=1");
                $stmt->bind_param('ii', $user, $company);
                $stmt->execute();
                $role = $stmt->get_result()->fetch_row()[0] ?? null;
                $stmt->close();
                $valid = $role !== null && (!IzzyTwoFactorPolicy::applies($mode, (int)$role)
                    || (!empty($_SESSION['izzy_factor_verified']) && IzzyTwoFactor::state($db, $database, $user) !== null));
            }
            $db->close();
        } catch (Throwable) {
            error_log('IZZY: verificación del registro de sesiones web no disponible.');
            $valid = false;
        }
        if (!$valid) {
            $_SESSION = ['user_sd'=>null,'izzy_obsolete_at'=>time(),'izzy_obsolete_reason'=>'revoked'];
            $GLOBALS['db'] = DB_MAIN;
        }
    }

    public static function touch(): void
    {
        if (!self::enabled() || empty($_SESSION['user_sd'])) return;
        $db = self::connection();
        $hash = self::currentHash();
        $now = time();
        $idle = $now - IzzyWebSession::IDLE_LIMIT;
        $stmt = $db->prepare('UPDATE izzy_web_sessions SET activity_at=?
            WHERE session_hash=? AND revoked_at IS NULL AND absolute_at>? AND activity_at>?');
        $stmt->bind_param('isii', $now, $hash, $now, $idle);
        $stmt->execute();
        $stmt->close();
        $db->close();
    }

    public static function active(mysqli $db, string $database, int $user, int $company): array
    {
        if (!self::enabled()) return [];
        $hash = self::currentHash();
        $now = time();
        $idle = $now - IzzyWebSession::IDLE_LIMIT;
        $stmt = $db->prepare('SELECT id,ip,user_agent,started_at,activity_at,session_hash=? AS is_current
            FROM izzy_web_sessions WHERE account_db=? AND user_id=? AND company_id=?
            AND revoked_at IS NULL AND absolute_at>? AND activity_at>? ORDER BY is_current DESC,activity_at DESC');
        $stmt->bind_param('ssiiii', $hash, $database, $user, $company, $now, $idle);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    public static function revoke(mysqli $db, string $database, int $user, int $company, string $mode, int $id = 0, ?string $owner = null): int
    {
        if (!self::enabled() || !in_array($mode, ['one','others','all'], true)) return 0;
        $now = time();
        $hash = self::currentHash();
        if ($owner !== null && $owner !== DB_MAIN) throw new InvalidArgumentException();
        $table = $owner === null ? 'izzy_web_sessions' : '`'.DB_MAIN.'`.izzy_web_sessions';
        $stmt = $db->prepare("UPDATE $table SET revoked_at=? WHERE account_db=? AND user_id=?
            AND company_id=? AND revoked_at IS NULL AND
            (?='all' OR (?='one' AND id=?) OR (?='others' AND session_hash<>?))");
        $stmt->bind_param('isiississ', $now, $database, $user, $company, $mode, $mode, $id, $mode, $hash);
        $stmt->execute();
        $count = $stmt->affected_rows;
        $stmt->close();
        return $count;
    }

    public static function logout(): void
    {
        if (!self::enabled() || empty($_SESSION['token_sd'])) return;
        try {
            $db = self::connection();
            $hash = self::currentHash();
            $now = time();
            $stmt = $db->prepare('UPDATE izzy_web_sessions SET revoked_at=? WHERE session_hash=? AND revoked_at IS NULL');
            $stmt->bind_param('is', $now, $hash);
            $stmt->execute();
            $stmt->close();
            $db->close();
        } catch (Throwable) {
            error_log('IZZY: no se pudo cerrar el registro de la sesión web.');
        }
    }
}
