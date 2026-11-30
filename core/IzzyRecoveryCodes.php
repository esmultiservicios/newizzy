<?php
require_once __DIR__.'/IzzySecurityEvents.php';

final class IzzyRecoveryCodes
{
    public static function clear(mysqli $db, string $database, int $user): void
    {
        $stmt = $db->prepare('DELETE FROM izzy_recovery_codes WHERE account_db=? AND user_id=?');
        $stmt->bind_param('si', $database, $user);
        $stmt->execute();
        $stmt->close();
    }

    public static function replace(mysqli $db, string $database, int $user): array
    {
        $db->begin_transaction();
        try {
            if (!IzzyTwoFactor::state($db, $database, $user, true)) {
                throw new DomainException('Configura primero la verificación en dos pasos.');
            }
            self::clear($db, $database, $user);
            $stmt = $db->prepare('INSERT INTO izzy_recovery_codes (account_db,user_id,digest) VALUES (?,?,?)');
            $stmt->bind_param('sis', $database, $user, $digest);
            $codes = [];
            for ($i = 0; $i < 8; $i++) {
                $plain = strtoupper(bin2hex(random_bytes(16)));
                $digest = hash('sha256', $plain);
                $stmt->execute();
                $codes[] = implode('-', str_split($plain, 8));
            }
            $stmt->close();
            IzzySecurityEvents::add($db, $database, $user, 'recovery_codes_generated');
            $db->commit();
            return $codes;
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
    }

    public static function consume(mysqli $db, string $database, int $user, string $input): bool
    {
        if (strlen($input) > 50) return false;
        $plain = strtoupper(str_replace('-', '', trim($input)));
        if (!preg_match('/\A[A-F0-9]{32}\z/', $plain)) return false;
        $db->begin_transaction();
        try {
            $factor = IzzyTwoFactor::state($db, $database, $user, true);
            if (!$factor || (int)$factor['blocked_until'] > time()) {
                $db->commit();
                return false;
            }
            $hash = hash('sha256', $plain);
            $stmt = $db->prepare('UPDATE izzy_recovery_codes SET used_at=NOW()
                WHERE account_db=? AND user_id=? AND digest=? AND used_at IS NULL');
            $stmt->bind_param('sis', $database, $user, $hash);
            $stmt->execute();
            $used = $stmt->affected_rows === 1;
            $stmt->close();

            if ($used) {
                IzzySecurityEvents::add($db, $database, $user, 'recovery_code_used');
                $failures = 0;
                $until = 0;
            } else {
                $failures = (int)$factor['failures'] + 1;
                $until = $failures >= 5 ? time() + 300 : 0;
                if ($until) $failures = 0;
            }
            $stmt = $db->prepare('UPDATE user_two_factor SET failures=?,blocked_until=? WHERE account_db=? AND user_id=?');
            $stmt->bind_param('iisi', $failures, $until, $database, $user);
            $stmt->execute();
            $stmt->close();
            $db->commit();
            return $used;
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
    }
}
