<?php

require_once dirname(__DIR__).'/IzzyCrypto.php';

final class IzzyMailSecrets
{
    public const FIELDS = ['password', 'tenant_id', 'client_id', 'client_secret'];

    public static function context(string $database, int $id, string $field): string
    {
        if ($database === '' || $id < 1 || !in_array($field, self::FIELDS, true)) {
            throw new InvalidArgumentException('Contexto de correo inválido.');
        }
        return $database.':'.$id.':'.$field;
    }

    public static function encode(string $plain, string $database, int $id, string $field): string
    {
        if ($plain === '') return '';
        if (IzzyCrypto::activeId() === null) return (new mainModel())->encryption($plain);
        return IzzyCrypto::seal($plain, 'mail', self::context($database, $id, $field));
    }

    public static function decode(string $value, string $database, int $id, string $field, bool $strict = false): string
    {
        if ($value === '') return '';
        if (IzzyCrypto::isEnvelope($value)) {
            return IzzyCrypto::open($value, 'mail', self::context($database, $id, $field));
        }
        $inner = base64_decode($value, true);
        $binary = $inner === false ? false : base64_decode($inner, true);
        $legacy = $binary !== false && strlen($binary) >= 16 && strlen($binary) % 16 === 0
            && base64_encode($binary) === $inner && base64_encode($inner) === $value;
        if (!$legacy) return $value;

        $model = new mainModel();
        $plain = SECRET_KEY === '' ? false : $model->decryption($value);
        if ($plain !== false && hash_equals($value, $model->encryption($plain))) return $plain;
        if ($strict || SECRET_KEY === '') throw new RuntimeException('Formato de correo heredado sin verificar.');
        return $value;
    }

    public static function decodeRow(array $row, string $database): array
    {
        foreach (self::FIELDS as $field) {
            if ($row[$field] !== null) {
                $row[$field] = self::decode($row[$field], $database, (int)$row['correo_id'], $field);
            }
        }
        return $row;
    }

    public static function rewrap(string $value, string $database, int $id, string $field): string
    {
        if ($value === '') return '';
        $plain = self::decode($value, $database, $id, $field, true);
        if (IzzyCrypto::isCurrent($value)) return $value;
        $next = IzzyCrypto::seal($plain, 'mail', self::context($database, $id, $field));
        if (!hash_equals($plain, self::decode($next, $database, $id, $field, true))) {
            throw new RuntimeException('La verificación del secreto de correo falló.');
        }
        return $next;
    }
}
