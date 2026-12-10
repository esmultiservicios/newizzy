<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/IzzyNavigationPermissions.php';

final class IzzyApiCentralAccess
{
    public static function exigir(): int
    {
        $user = (int)($_SESSION['user_sd'] ?? 0);
        $company = (int)($_SESSION['empresa_id_sd'] ?? 0);
        if (IZZY_PUBLIC_DEMO || mainModel::validarSesion()['error'] || empty($_SESSION['token_sd'])
            || ($_SESSION['db_cliente'] ?? '') !== DB_MAIN || ($_SESSION['modo_soporte'] ?? '') === 'SI'
            || ($_SESSION['modo_solo_lectura_pago'] ?? '') === 'SI' || $user <= 0 || $company <= 0
            || !IzzyNavigationPermissions::autorizado()) {
            throw new DomainException('Se requiere una sesión central autorizada para administrar APIs.');
        }

        $db = (new mainModel())->connectionDBLocal(DB_MAIN);
        try {
            $grant = $db->execute_query(
                'SELECT 1 FROM api_central_operadores a JOIN empresa e ON e.empresa_id=a.empresa_id AND e.estado=1
                 WHERE a.usuario_id=? AND a.empresa_id=? AND a.activo=1', [$user, $company]
            )->fetch_row();
            if (!$grant) throw new DomainException('No tiene autorización vigente para administrar APIs.');
            return $user;
        } finally {
            $db->close();
        }
    }
}
