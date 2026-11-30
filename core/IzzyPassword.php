<?php

final class IzzyPassword
{
    private const ARGON_OPTIONS = ['memory_cost'=>19456, 'time_cost'=>2, 'threads'=>1];

    public static function enabled(): bool
    {
        return getenv('IZZY_ARGON2ID') === '1';
    }

    public static function verify(string $plain, string $stored): bool
    {
        if ($plain === '' || $stored === '' || strlen($plain) > 4096) return false;
        if (str_starts_with($stored, '$')) return password_verify($plain, $stored);
        return hash_equals($stored, (new mainModel())->encryption($plain));
    }

    public static function encode(string $plain, string $existing = ''): string
    {
        if (!self::enabled() && !str_starts_with($existing, '$argon2id$')) return (new mainModel())->encryption($plain);
        if (!in_array('argon2id', password_algos(), true)) {
            throw new RuntimeException('Esta instalación PHP no dispone de Argon2id.');
        }
        return password_hash($plain, PASSWORD_ARGON2ID, self::ARGON_OPTIONS);
    }

    public static function upgrade(string $database, array $account, string $plain): void
    {
        if (!self::enabled() || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $database)) return;
        $stored = $account['password'];
        if (!in_array('argon2id', password_algos(), true) ||
            !password_needs_rehash($stored, PASSWORD_ARGON2ID, self::ARGON_OPTIONS)) return;

        $next = self::encode($plain);
        $user = (int)$account['users_id'];
        $db = (new mainModel())->connectionDBLocal(DB_MAIN);
        $db->begin_transaction();
        try {
            // Match the lock order used by self-service password recovery.
            $mirrorUser = $database === DB_MAIN ? $user : null;
            $customer = (int)($account['server_customers_id'] ?? 0);
            if ($database !== DB_MAIN && $customer > 0) {
                $mirror = $db->prepare('SELECT u.users_id FROM users u
                    JOIN server_customers sc ON sc.server_customers_id=u.server_customers_id
                    WHERE u.server_customers_id=? AND BINARY u.email=? AND BINARY sc.db=?
                    AND u.estado=1 AND BINARY u.password=? LIMIT 2 FOR UPDATE');
                $mirror->bind_param('isss', $customer, $account['email'], $database, $stored);
                $mirror->execute();
                $mirrors = $mirror->get_result()->fetch_all(MYSQLI_ASSOC);
                $mirror->close();
                if (count($mirrors) > 1) throw new RuntimeException('Cuenta espejo ambigua.');
                if ($mirrors) {
                    $mirrorUser = (int)$mirrors[0]['users_id'];
                    $mirror = $db->prepare('UPDATE users SET password=? WHERE users_id=?');
                    $mirror->bind_param('si', $next, $mirrorUser);
                    $mirror->execute();
                    $mirror->close();
                }
            }
            $stmt = $db->prepare("UPDATE `$database`.users SET password=? WHERE users_id=? AND estado=1 AND BINARY password=?");
            $stmt->bind_param('sis', $next, $user, $stored);
            $stmt->execute();
            $changed = $stmt->affected_rows;
            $stmt->close();
            if ($changed !== 1) {
                $db->rollback();
                return;
            }
            if ($mirrorUser !== null) {
                // Existing links retain their validity when only the storage format changes.
                $before = hash('sha256', $stored);
                $after = hash('sha256', $next);
                $links = $db->prepare('UPDATE izzy_password_links SET password_revision=?
                    WHERE users_id=? AND password_revision=? AND used_at IS NULL AND expires_at>NOW()');
                $links->bind_param('sis', $after, $mirrorUser, $before);
                $links->execute();
                $links->close();
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        } finally {
            $db->close();
        }
    }

    /** Verify the matching rows without letting a duplicated identifier authenticate ambiguously. */
    public static function match(mysqli_result $rows, string $plain): ?array
    {
        $account = null;
        while ($row = $rows->fetch_assoc()) {
            if (!self::verify($plain, (string)$row['password'])) continue;
            if ($account !== null) return null;
            $account = $row;
        }
        return $account;
    }
}
