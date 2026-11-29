<?php
final class IzzySupportAccess
{
    public static function operatorId(): ?int
    {
        if (strcasecmp((string)($_SERVER['SERVER_NAME'] ?? ''), 'sistema.izzycloud.app') !== 0
            || empty($_SESSION['token_sd']) || (($_SESSION['db_cliente'] ?? '') ?: DB_MAIN) !== DB_MAIN
            || (int)($_SESSION['privilegio_sd'] ?? 0) !== 1 || (int)($_SESSION['empresa_id_sd'] ?? 0) !== 1
            || ($_SESSION['modo_soporte'] ?? '') === 'SI') {
            return null;
        }

        $id = (int)($_SESSION['user_sd'] ?? 0);
        return $id > 0 ? $id : null;
    }
}
