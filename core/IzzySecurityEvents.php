<?php
final class IzzySecurityEvents
{
    private const ALERTS = [
        'password_changed'=>'Contraseña modificada',
        'password_recovered'=>'Contraseña establecida mediante enlace',
        'password_admin_reset'=>'Contraseña restablecida por un administrador',
        'totp_enabled'=>'Verificación en dos pasos activada',
        'totp_reset'=>'Verificación en dos pasos restablecida',
        'totp_disabled'=>'Verificación en dos pasos desactivada',
        'recovery_code_used'=>'Uso de un código de recuperación',
        'policy_changed'=>'Política de verificación modificada',
        'role_changed'=>'Privilegios de la cuenta modificados',
        'mobile_token_reuse'=>'Reutilización de credencial móvil detectada'
    ];

    public static function alerts(mysqli $db, string $database, int $user, bool $markRead): array
    {
        $types = implode("','", array_keys(self::ALERTS));
        if ($markRead) {
            $stmt = $db->prepare("INSERT INTO izzy_security_alert_state (account_db,user_id,last_read)
                SELECT ?,?,COALESCE(MAX(id),0) FROM izzy_security_events WHERE account_db=? AND user_id=? AND event_type IN ('$types')
                ON DUPLICATE KEY UPDATE last_read=GREATEST(last_read,VALUES(last_read))");
            $stmt->bind_param('sisi', $database, $user, $database, $user);
            $stmt->execute();
            $stmt->close();
        }
        $stmt = $db->prepare("SELECT e.id,e.event_type,e.recorded_at,e.id<=COALESCE(s.last_read,0) is_read
            FROM izzy_security_events e LEFT JOIN izzy_security_alert_state s
                ON s.account_db=e.account_db AND s.user_id=e.user_id
            WHERE e.account_db=? AND e.user_id=? AND e.event_type IN ('$types') ORDER BY e.id DESC LIMIT 20");
        $stmt->bind_param('si', $database, $user);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as &$row) $row['label'] = self::ALERTS[$row['event_type']];
        unset($row);
        return $rows;
    }

    public static function add(mysqli $db, string $database, int $user, string $type, ?string $owner = null): void
    {
        if ($owner !== null && $owner !== DB_MAIN) throw new InvalidArgumentException();
        $table = $owner === null ? 'izzy_security_events' : '`'.DB_MAIN.'`.izzy_security_events';
        $stmt = $db->prepare("INSERT INTO $table (account_db,user_id,event_type) VALUES (?,?,?)");
        $stmt->bind_param('sis', $database, $user, $type);
        try { $stmt->execute(); } finally { $stmt->close(); }
    }

    public static function record(string $database, int $user, string $type): void
    {
        if ($user < 1) return;
        try {
            $db = (new mainModel())->connectionDBLocal(DB_MAIN);
            try { self::add($db, $database, $user, $type); } finally { $db->close(); }
        } catch (Throwable) {
            error_log('IZZY: registro de eventos de seguridad no disponible.');
        }
    }

    public static function recent(mysqli $db, string $database, int $user): array
    {
        $stmt = $db->prepare('SELECT id,event_type,recorded_at FROM izzy_security_events
            WHERE account_db=? AND user_id=? ORDER BY id DESC LIMIT 25');
        $stmt->bind_param('si', $database, $user);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as &$row) {
            $row['alert'] = isset(self::ALERTS[$row['event_type']]);
        }
        unset($row);
        return $rows;
    }
}
