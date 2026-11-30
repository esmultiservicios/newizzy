<?php
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/mainModel.php';

final class IzzyNavigationPermissions
{
    public static function respond(string $level): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') self::error(405);
        if (mainModel::validarSesion()['error']) self::error(401);

        try {
            $model = new mainModel();
            $database = (string)(($_SESSION['db_cliente'] ?? '') ?: DB_MAIN);
            $user = (int)$_SESSION['user_sd'];
            $company = (int)$_SESSION['empresa_id_sd'];
            $db = $model->connectionDBLocal($database);
            try {
                $stmt = $db->prepare('SELECT privilegio_id FROM users WHERE users_id=? AND empresa_id=? AND estado=1');
                $stmt->bind_param('ii', $user, $company);
                $stmt->execute();
                $role = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
                $stmt->close();
            } finally {
                $db->close();
            }
            if (!$role || $role !== (int)($_SESSION['privilegio_sd'] ?? 0)) self::error(401);

            $levels = $level === 'all' ? ['menu','submenu','submenu1'] : [$level];
            $navigation = [];
            foreach ($levels as $name) {
                $rows = match ($name) {
                    'menu' => $model->getPrivilegiosAccesoMenu($role),
                    'submenu' => $model->getPrivilegiosAccesoSubMenu($role),
                    'submenu1' => $model->getPrivilegiosAccesoSubMenu1($role),
                };
                $navigation[$name] = $rows->fetch_all(MYSQLI_ASSOC);
            }
            echo json_encode($level === 'all' ? $navigation : $navigation[$level], JSON_THROW_ON_ERROR);
            exit;
        } catch (Throwable) {
            error_log('IZZY: no se pudieron consultar los permisos de navegación.');
            self::error(503);
        }
    }

    private static function error(int $status): never
    {
        http_response_code($status);
        echo json_encode(['error'=>$status === 401 ? 'session_expired' : 'navigation_unavailable']);
        exit;
    }
}
