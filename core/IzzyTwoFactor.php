<?php
require_once __DIR__ . '/IzzyCrypto.php';
final class IzzyTwoFactor {
    public static function code(string $key, int $step): string {
        $hash = hash_hmac('sha1', pack('N2', intdiv($step, 4294967296), $step % 4294967296), $key, true);
        $number = unpack('N', substr($hash, ord($hash[19]) & 15, 4))[1] & 0x7fffffff;
        return str_pad((string)($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function base32(string $key): string {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split($key) as $byte) $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        $result = '';
        foreach (str_split($bits, 5) as $block) $result .= $alphabet[bindec(str_pad($block, 5, '0'))];
        return $result;
    }

    public static function provisioningUri(string $secret, string $identity, string $company, bool $demo, string $companyCode = ''): string
    {
        $identity = str_replace(':', ' ', trim($identity));
        $company = str_replace(':', ' ', trim($company));
        $context = implode(' ', array_filter([$company, $companyCode]));
        $environment = $demo ? ' (Demo)' : '';
        $uri = static function (string $name, string $context) use ($environment, $secret): string {
            $label = $name.($context !== '' ? ' · '.$context : '').$environment;
            return 'otpauth://totp/IZZY:'.rawurlencode($label).'?secret='.$secret.'&issuer=IZZY';
        };
        $result = $uri($identity, $context);
        if (strlen($result) <= 271) return $result;
        $result = $uri($identity, $companyCode);
        if (strlen($result) <= 271) return $result;

        $suffix = ' · '.substr(hash('sha256', $identity), 0, 8);
        preg_match_all('/./us', $identity, $characters);
        $prefix = '';
        foreach ($characters[0] as $character) {
            if (strlen($uri($prefix.$character.$suffix, $companyCode)) > 271) break;
            $prefix .= $character;
        }
        return $uri($prefix.$suffix, $companyCode);
    }

    private static function encryptionKey(): string {
        return hash_hkdf('sha256', SECRET_KEY, 32, 'IZZY TOTP v1');
    }

    public static function seal(string $key, string $database, int $user): string {
        if (IzzyCrypto::activeId() !== null) return IzzyCrypto::seal($key, 'totp', $database.':'.$user);
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($key, 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, $iv, $tag, $database.':'.$user);
        if ($cipher === false) throw new RuntimeException('No se pudo proteger la clave del autenticador.');
        return base64_encode($iv.$tag.$cipher);
    }

    private static function open(string $stored, string $database, int $user): string {
        if (IzzyCrypto::isEnvelope($stored)) return IzzyCrypto::open($stored, 'totp', $database.':'.$user);
        $bytes = base64_decode($stored, true);
        if ($bytes === false || strlen($bytes) !== 48) throw new RuntimeException('Clave del autenticador inválida.');
        $key = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA,
            substr($bytes, 0, 12), substr($bytes, 12, 16), $database.':'.$user);
        if ($key === false) throw new RuntimeException('No se pudo validar el autenticador.');
        return $key;
    }

    public static function rewrap(string $stored, string $database, int $user): string {
        $plain = self::open($stored, $database, $user);
        if (strlen($plain) !== 20 || IzzyCrypto::activeId() === null) {
            throw new RuntimeException('No se puede migrar el autenticador.');
        }
        if (IzzyCrypto::isCurrent($stored)) return $stored;
        $next = self::seal($plain, $database, $user);
        if (!hash_equals($plain, self::open($next, $database, $user))) {
            throw new RuntimeException('No se pudo verificar el autenticador migrado.');
        }
        return $next;
    }

    public static function state(mysqli $db, string $database, int $id, bool $lock = false): ?array {
        $sql = 'SELECT secret, last_step, mobile_required, failures, blocked_until FROM user_two_factor WHERE account_db=? AND user_id=?';
        $stmt = $db->prepare($sql.($lock ? ' FOR UPDATE' : ''));
        $stmt->bind_param('si', $database, $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    public static function match(string $key, string $code, int $previous = -1): ?int {
        if (!preg_match('/^[0-9]{6}$/D', $code)) return null;
        $step = intdiv(time(), 30);
        foreach ([$step, $step - 1, $step + 1] as $candidate) {
            if ($candidate > $previous && hash_equals(self::code($key, $candidate), $code)) return $candidate;
        }
        return null;
    }

    public static function revokeMobile(mysqli $main, string $database, int $id): void {
        foreach (['api_auth_tokens','api_auth_refresh_tokens'] as $table) {
            $stmt = $main->prepare("UPDATE $table SET revoked_at=NOW() WHERE db_cliente=? AND users_id=? AND revoked_at IS NULL");
            $stmt->bind_param('si', $database, $id);
            $stmt->execute();
            $stmt->close();
        }
    }

    public static function verify(mysqli $db, string $database, int $id, string $code): bool {
        $db->begin_transaction();
        try {
            $row = self::state($db, $database, $id, true);
            $now = time();
            if (!$row || (int)$row['blocked_until'] > $now) {
                $db->commit();
                return false;
            }
            $step = self::match(self::open($row['secret'], $database, $id), $code, (int)$row['last_step']);
            if ($step !== null) {
                $stmt = $db->prepare('UPDATE user_two_factor SET last_step=?, failures=0, blocked_until=0 WHERE account_db=? AND user_id=?');
                $stmt->bind_param('isi', $step, $database, $id);
            } else {
                $failures = (int)$row['blocked_until'] ? 1 : (int)$row['failures'] + 1;
                $blocked = $failures >= 5 ? $now + 300 : 0;
                $stmt = $db->prepare('UPDATE user_two_factor SET failures=?, blocked_until=? WHERE account_db=? AND user_id=?');
                $stmt->bind_param('iisi', $failures, $blocked, $database, $id);
            }
            $stmt->execute();
            $stmt->close();
            $db->commit();
            return $step !== null;
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
    }
}
