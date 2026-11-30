<?php

/** Keyring for new authenticated envelopes. Existing SECRET_KEY remains a legacy reader. */
final class IzzyCrypto
{
    private const PREFIX = 'iz2:';
    private const CIPHER = 'aes-256-gcm';

    private static function keyring(): array
    {
        $keys = [];
        foreach (['IZZY_CRYPTO_KEY', 'IZZY_CRYPTO_PREVIOUS_KEY'] as $variable) {
            $hex = getenv($variable);
            if ($hex === false || $hex === '') continue;
            if (!preg_match('/\A[a-fA-F0-9]{64}\z/', $hex)) {
                throw new RuntimeException('Formato inválido para '.$variable.'.');
            }
            $key = hex2bin($hex);
            $id = substr(hash('sha256', $key), 0, 16);
            if (isset($keys[$id])) throw new RuntimeException('La clave activa y la anterior deben ser distintas.');
            $keys[$id] = $key;
        }
        if ($keys && !getenv('IZZY_CRYPTO_KEY')) {
            throw new RuntimeException('Falta la clave criptográfica activa.');
        }
        return $keys;
    }

    public static function activeId(): ?string
    {
        return array_key_first(self::keyring());
    }

    public static function signingKey(string $purpose): ?string
    {
        $keyring = self::keyring();
        $id = array_key_first($keyring);
        return $id === null ? null : hash_hkdf('sha256', $keyring[$id], 32, 'IZZY signing v2 '.$purpose);
    }

    public static function isEnvelope(string $stored): bool
    {
        return str_starts_with($stored, self::PREFIX);
    }

    public static function isCurrent(string $stored): bool
    {
        $id = self::activeId();
        return $id !== null && str_starts_with($stored, self::PREFIX.$id.':');
    }

    public static function seal(string $plain, string $purpose, string $context): string
    {
        $keyring = self::keyring();
        $id = array_key_first($keyring);
        if ($id === null) throw new RuntimeException('Falta la clave criptográfica activa.');
        $header = self::PREFIX.$id.':';
        $key = hash_hkdf('sha256', $keyring[$id], 32, 'IZZY envelope v2 '.$purpose);
        $nonce = random_bytes(12);
        $cipher = openssl_encrypt($plain, self::CIPHER, $key, OPENSSL_RAW_DATA, $nonce, $tag,
            $header."\0".$purpose."\0".$context, 16);
        if ($cipher === false) throw new RuntimeException('No se pudo cifrar el valor.');
        return $header.base64_encode($nonce.$tag.$cipher);
    }

    public static function open(string $stored, string $purpose, string $context): string
    {
        if (!preg_match('/\Aiz2:([a-f0-9]{16}):([A-Za-z0-9+\/=]+)\z/', $stored, $parts)) {
            throw new RuntimeException('Formato cifrado inválido.');
        }
        $keyring = self::keyring();
        $id = $parts[1];
        $raw = base64_decode($parts[2], true);
        if (!isset($keyring[$id]) || $raw === false || strlen($raw) < 28) {
            throw new RuntimeException('No se pudo identificar la clave o el valor cifrado.');
        }
        $key = hash_hkdf('sha256', $keyring[$id], 32, 'IZZY envelope v2 '.$purpose);
        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $key, OPENSSL_RAW_DATA,
            substr($raw, 0, 12), substr($raw, 12, 16), self::PREFIX.$id.":\0".$purpose."\0".$context);
        if ($plain === false) throw new RuntimeException('No se pudo autenticar el valor cifrado.');
        return $plain;
    }
}
