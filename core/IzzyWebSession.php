<?php

final class IzzyWebSession
{
    public const ROTATE_AFTER = 900;
    public const IDLE_LIMIT = 1800;
    public const ABSOLUTE_LIMIT = 43200;
    public const SUPPORT_LIMIT = 1800;

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
            session_start([
                'name'=>'SD', 'use_strict_mode'=>1, 'use_only_cookies'=>1,
                'use_trans_sid'=>0, 'gc_maxlifetime'=>self::ABSOLUTE_LIMIT,
                'cookie_lifetime'=>0, 'cookie_domain'=>'', 'cookie_path'=>'/',
                'cookie_secure'=>true, 'cookie_httponly'=>true, 'cookie_samesite'=>'Lax',
            ]);
        }
    }

    public static function enforce(int $now): void
    {
        if (!empty($_SESSION['izzy_obsolete_at'])) {
            // Preserve the old file and deny its use without emitting a stale cookie.
            $_SESSION = ['user_sd'=>null, 'izzy_obsolete_at'=>$_SESSION['izzy_obsolete_at'],
                'izzy_obsolete_reason'=>$_SESSION['izzy_obsolete_reason'] ?? 'expired'];
            return;
        }
        if (empty($_SESSION['user_sd'])) return;
        if (($_SESSION['modo_soporte'] ?? '') === 'SI') {
            $_SESSION = ['user_sd'=>null, 'izzy_obsolete_at'=>$now, 'izzy_obsolete_reason'=>'soporte_heredado'];
            return;
        }
        $_SESSION['izzy_session_started_at'] ??= (int)($_SESSION['session_time'] ?? $now);
        $_SESSION['izzy_last_activity'] ??= $now;
        if (self::remaining($now) < 1) {
            $_SESSION = ['user_sd'=>null, 'izzy_obsolete_at'=>$now, 'izzy_obsolete_reason'=>'expired'];
        }
    }

    public static function remaining(int $now): int
    {
        if (empty($_SESSION['user_sd'])) return 0;
        $maximum = ($_SESSION['modo_soporte'] ?? '') === 'SI' ? self::SUPPORT_LIMIT : self::ABSOLUTE_LIMIT;
        return max(0, min(
            (int)$_SESSION['izzy_session_started_at'] + $maximum - $now,
            (int)$_SESSION['izzy_last_activity'] + self::IDLE_LIMIT - $now
        ));
    }

    public static function touch(int $now): void
    {
        self::enforce($now);
        if (empty($_SESSION['user_sd'])) return;
        $_SESSION['izzy_last_activity'] = $now;
        $_SESSION['izzy_session_rotated_at'] ??= $now;
        if ($now - $_SESSION['izzy_session_rotated_at'] >= self::ROTATE_AFTER) self::rotate($now);
    }

    public static function rotate(int $now): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE || headers_sent()) return false;
        $_SESSION['izzy_obsolete_at'] = $now;
        $_SESSION['izzy_obsolete_reason'] = 'rotated';
        $rotated = session_regenerate_id(false);
        if ($rotated) $_SESSION['izzy_session_rotated_at'] = $now;
        unset($_SESSION['izzy_obsolete_at'], $_SESSION['izzy_obsolete_reason']);
        return $rotated;
    }
}
