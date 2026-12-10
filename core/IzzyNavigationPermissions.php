<?php
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/mainModel.php';
require_once __DIR__.'/planes/IzzyProductoEmpresa.php';

final class IzzyNavigationPermissions
{
    public static function respond(string $level): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') self::error(405);
        if (mainModel::validarSesion()['error']) self::error(401);

        try {
            $snapshot = self::snapshot($level);
            if ($snapshot === null) self::error(401);
            echo json_encode($level === 'all' ? $snapshot : $snapshot[$level], JSON_THROW_ON_ERROR);
            exit;
        } catch (Throwable) {
            error_log('IZZY: no se pudieron consultar los permisos de navegación.');
            self::error(503);
        }
    }

    public static function context(array $producto, array $permisos): string
    {
        $scope = [];
        foreach (['user_sd','empresa_id_sd','db_cliente','privilegio_sd','tipo_user_id_sd','planes_id_sistema'] as $key) {
            $scope[] = $_SESSION[$key] ?? null;
        }
        $capacidades = $producto['capacidades'] ?? [];
        sort($capacidades, SORT_STRING);
        $scope[] = [$producto['producto'], $producto['modalidad'], $capacidades, $producto['pos_adicional'] ?? null];
        foreach ($permisos as $filas) {
            $registros = array_map('serialize', $filas);
            sort($registros, SORT_STRING);
            $scope[] = $registros;
        }
        return hash_hmac('sha256', serialize($scope), (string)($_SESSION['token_sd'] ?? ''));
    }

    public static function autorizado(): bool
    {
        $db = (new mainModel())->connectionDBLocal((string)(($_SESSION['db_cliente'] ?? '') ?: DB_MAIN));
        try {
            return self::actor($db) !== null;
        } finally {
            $db->close();
        }
    }

    private static function actor(mysqli $db): ?array
    {
        $user = (int)($_SESSION['user_sd'] ?? 0);
        $company = (int)($_SESSION['empresa_id_sd'] ?? 0);
        $stmt = $db->prepare('SELECT u.privilegio_id, u.tipo_user_id FROM users u
            JOIN privilegio p ON p.privilegio_id=u.privilegio_id AND p.estado=1
            WHERE u.users_id=? AND u.empresa_id=? AND u.estado=1');
        $stmt->bind_param('ii', $user, $company);
        $stmt->execute();
        $actor = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$actor || (int)$actor['privilegio_id'] <= 0 || (int)$actor['privilegio_id'] !== (int)($_SESSION['privilegio_sd'] ?? 0)
            || (isset($_SESSION['tipo_user_id_sd']) && (int)$actor['tipo_user_id'] !== (int)$_SESSION['tipo_user_id_sd'])) return null;
        return $actor;
    }

    public static function snapshot(string $level = 'all', ?array $producto = null): ?array
    {
        $model = new mainModel();
        $database = (string)(($_SESSION['db_cliente'] ?? '') ?: DB_MAIN);
        $db = $model->connectionDBLocal($database);
        try {
            $actor = self::actor($db);
            if (!$actor) return null;
            $role = (int)$actor['privilegio_id'];
            $levels = $level === 'all' ? ['menu','submenu','submenu1'] : [$level];
            $navigation = [];
            foreach ($levels as $name) {
                $rows = match ($name) {
                    'menu' => $model->getPrivilegiosAccesoMenu($role, $db),
                    'submenu' => $model->getPrivilegiosAccesoSubMenu($role, $db),
                    'submenu1' => $model->getPrivilegiosAccesoSubMenu1($role, $db),
                };
                $navigation[$name] = $rows->fetch_all(MYSQLI_ASSOC);
            }
            if ($level === 'all') {
                $type = (int)$actor['tipo_user_id'];
                $navigation['type'] = $type;
                $navigation['actions'] = $type ? array_map(static function (array $row): array {
                    return ['tipo_permiso'=>$row['tipo_permiso'],'estado'=>$row['estado']];
                }, $model->getTipoUsuariosAcceso($type, $db)->fetch_all(MYSQLI_ASSOC)) : [];
                $navigation['context'] = self::context(
                    $producto ?? IzzyProductoEmpresa::sesion($model),
                    array_intersect_key($navigation, array_flip(['menu','submenu','submenu1','actions']))
                );
            }
            return $navigation;
        } finally {
            $db->close();
        }
    }

    private static function error(int $status): never
    {
        http_response_code($status);
        echo json_encode(['error'=>$status === 401 ? 'session_expired' : 'navigation_unavailable']);
        exit;
    }
}
