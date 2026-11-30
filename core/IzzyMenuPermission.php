<?php
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/mainModel.php';

final class IzzyMenuPermission
{
    public static function update(string $level): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $actor = (int)($_SESSION['user_sd'] ?? 0);
        $role = (int)($_SESSION['privilegio_sd'] ?? 0);
        $company = (int)($_SESSION['empresa_id_sd'] ?? 0);
        $database = (string)(($_SESSION['db_cliente'] ?? '') ?: DB_MAIN);
        $token = $_SESSION['token_sd'] ?? '';
        $csrf = $_POST['csrf'] ?? '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || isset(mainModel::validarSesion()['redireccion'])
            || IZZY_PUBLIC_DEMO || !in_array($role, [1, 2], true) || $token === ''
            || !is_string($csrf) || !hash_equals($token, $csrf)) {
            self::send(false, 'No tienes permiso para cambiar este acceso.', 403);
        }
        $column = match ($level) {
            'menu'=>'menu_id', 'submenu'=>'submenu_id', 'submenu1'=>'submenu1_id',
        };
        $item = filter_var($_POST[$column] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $target = filter_var($_POST['privilegio_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $state = filter_var($_POST['estado'] ?? null, FILTER_VALIDATE_INT);
        if (!$item || !$target || !in_array($state, [0, 1], true)) self::send(false, 'Revisa los datos de la asignación.', 400);
        if ($role === 2 && $target <= 2) self::send(false, 'Este privilegio está protegido.', 403);

        try {
            $db = (new mainModel())->connectionDBLocal($database);
            $check = $db->prepare('SELECT 1 FROM users WHERE users_id=? AND empresa_id=? AND privilegio_id=? AND estado=1');
            $check->bind_param('iii', $actor, $company, $role);
            $check->execute();
            $authorized = $check->get_result()->num_rows === 1;
            $check->close();
            if (!$authorized) self::send(false, 'La cuenta ya no tiene autorización.', 403);
            $table = 'acceso_'.$level;
            $query = $db->prepare("SELECT estado FROM $table WHERE $column=? AND privilegio_id=? LIMIT 1");
            $query->bind_param('ii', $item, $target);
            $query->execute();
            $old = $query->get_result()->fetch_row();
            $query->close();
            if ($old && (int)$old[0] === $state) self::send(true, 'La asignación ya tiene el estado solicitado.');
            $save = $old
                ? $db->prepare("UPDATE $table SET estado=?,fecha_registro=NOW() WHERE $column=? AND privilegio_id=?")
                : $db->prepare("INSERT INTO $table (estado,$column,privilegio_id,fecha_registro) VALUES (?,?,?,NOW())");
            $save->bind_param('iii', $state, $item, $target);
            $save->execute();
            $save->close();
            IzzySecurityEvents::record($database, $actor, 'menu_permission_changed');
            self::send(true, 'La asignación fue actualizada.');
        } catch (Throwable $error) {
            error_log('IZZY: no se pudo guardar la asignación de menú.');
            self::send(false, 'No se pudo guardar la asignación.', 503);
        }
    }

    private static function send(bool $ok, string $message, int $status = 200): never
    {
        http_response_code($status);
        echo json_encode(['type'=>$ok ? 'success' : 'error', 'title'=>$ok ? 'Privilegios actualizados' : 'Privilegios',
            'message'=>$message, 'estado'=>$ok], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
