<?php
final class IzzyTwoFactorPolicy
{
    public const MODES = ['optional', 'admins', 'all'];

    public static function mode(mysqli $main, string $database, int $company): string
    {
        if (IZZY_PUBLIC_DEMO) return 'optional';
        $stmt = $main->prepare('SELECT mode FROM izzy_two_factor_policies WHERE account_db=? AND company_id=?');
        $stmt->bind_param('si', $database, $company);
        $stmt->execute();
        $mode = $stmt->get_result()->fetch_row()[0] ?? 'optional';
        $stmt->close();
        return $mode;
    }

    public static function administrator(int $role): bool
    {
        return in_array($role, [1, 2], true);
    }

    public static function applies(string $mode, int $role): bool
    {
        return $mode === 'all' || ($mode === 'admins' && self::administrator($role));
    }

    public static function change(mysqli $main, string $database, int $company, int $user, string $mode): void
    {
        $main->begin_transaction();
        try {
            if (!IzzyTwoFactor::state($main, $database, $user, true)) throw new DomainException();
            $stmt = $main->prepare('INSERT INTO izzy_two_factor_policies (account_db,company_id,mode)
                VALUES (?,?,?) ON DUPLICATE KEY UPDATE mode=VALUES(mode)');
            $stmt->bind_param('sis', $database, $company, $mode);
            $stmt->execute();
            $stmt->close();
            IzzySecurityEvents::add($main, $database, $user, 'policy_changed');
            $main->commit();
        } catch (Throwable $error) {
            $main->rollback();
            throw $error;
        }
    }
}
