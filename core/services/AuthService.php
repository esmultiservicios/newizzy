<?php
/**
 * IZZY API v1 - Servicio de autenticación móvil.
 * Las conexiones se invocan como métodos de instancia para PHP 8.2.
 * No modifica los modelos ni el controlador de login del sitio web.
 */
$peticionAjax = true;
require_once dirname(__DIR__) . '/configGenerales.php';
require_once dirname(__DIR__) . '/mainModel.php';

/** Reutiliza las mismas consultas y el mismo cifrado del login web. */
final class IzzyApiLoginModel extends mainModel
{
    public function buscarCliente(string $email)
    {
        $cn = $this->connectionDBLocal(DB_MAIN);
        try {
            $sql = "SELECT COALESCE(s.server_customers_id, 0) AS server_customers_id,
                           COALESCE(s.db, ?) AS db,
                           COALESCE(s.codigo_cliente, 0) AS codigo_cliente,
                           COALESCE(s.clientes_id, 0) AS clientes_id,
                           COALESCE(s.planes_id, 0) AS planes_id,
                           COALESCE(s.validar, 1) AS validar,
                           COALESCE(s.estado, 0) AS estado
                    FROM users AS u
                    LEFT JOIN server_customers AS s
                      ON u.server_customers_id = s.server_customers_id
                    WHERE BINARY u.email = ? LIMIT 1";
            $stmt = $cn->prepare($sql);
            if (!$stmt) {
                throw new RuntimeException('No se pudo consultar el correo.');
            }
            $default = DB_MAIN;
            $stmt->bind_param('ss', $default, $email);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return $result[0] ?? null;
        } finally {
            $cn->close();
        }
    }

    public function buscarClientePorUsuario(string $username)
    {
        $cn = $this->connectionDBLocal(DB_MAIN);
        try {
            $sql = "SELECT COALESCE(s.server_customers_id, 0) AS server_customers_id,
                           COALESCE(s.db, ?) AS db,
                           COALESCE(s.codigo_cliente, 0) AS codigo_cliente,
                           COALESCE(s.clientes_id, 0) AS clientes_id,
                           COALESCE(s.planes_id, 0) AS planes_id,
                           COALESCE(s.validar, 1) AS validar,
                           COALESCE(s.estado, 0) AS estado
                    FROM users AS u
                    LEFT JOIN server_customers AS s
                      ON u.server_customers_id = s.server_customers_id
                    WHERE BINARY u.username = ? LIMIT 1";
            $stmt = $cn->prepare($sql);
            if (!$stmt) {
                throw new RuntimeException('No se pudo consultar el usuario.');
            }
            $default = DB_MAIN;
            $stmt->bind_param('ss', $default, $username);
            $stmt->execute();
            $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return $result[0] ?? null;
        } finally {
            $cn->close();
        }
    }

    public function autenticar(string $identificador, string $plain, string $db, bool $esCorreo)
    {
        $cn = $this->connectionDBLocal($db);
        try {
            $columna = $esCorreo ? 'u.email' : 'u.username';
            $sql = "SELECT u.*, tu.nombre AS cuentaTipo, c.identidad, p.nombre AS privilegio_nombre
                    FROM users AS u
                    INNER JOIN tipo_user AS tu ON u.tipo_user_id = tu.tipo_user_id
                    INNER JOIN colaboradores AS c ON u.colaboradores_id = c.colaboradores_id
                    LEFT JOIN privilegio AS p ON p.privilegio_id = u.privilegio_id
                    WHERE BINARY {$columna} = ? AND u.estado = 1";
            $stmt = $cn->prepare($sql);
            if (!$stmt) {
                throw new RuntimeException('No se pudo validar el inicio de sesión.');
            }
            $stmt->bind_param('s', $identificador);
            $stmt->execute();
            $account = IzzyPassword::match($stmt->get_result(), $plain, $db);
            $stmt->close();
            return $account;
        } finally {
            $cn->close();
        }
    }

    /** Conserva el criterio vigente de pagos vencidos del modelo web. */
    public function pagosVencidos(string $db): bool
    {
        $cn = $this->connectionDBLocal(DB_MAIN);
        try {
            $fechaEfectiva = "(CASE WHEN cc.fecha = LAST_DAY(cc.fecha)
                AND DATE(cc.fecha_registro) = cc.fecha
                AND TIME(cc.fecha_registro) >= '23:00:00'
                THEN DATE_ADD(cc.fecha, INTERVAL 1 DAY) ELSE cc.fecha END)";
            $sql = "SELECT 1 FROM server_customers AS sc
                    INNER JOIN clientes AS c ON sc.clientes_id = c.clientes_id
                    INNER JOIN cobrar_clientes AS cc ON cc.clientes_id = sc.clientes_id
                    WHERE cc.estado = 1 AND sc.db = ?
                    AND ({$fechaEfectiva} < DATE_FORMAT(CURDATE(), '%Y-%m-01')
                         OR (DAY(CURDATE()) >= 16
                             AND YEAR({$fechaEfectiva}) = YEAR(CURDATE())
                             AND MONTH({$fechaEfectiva}) = MONTH(CURDATE())))
                    LIMIT 1";
            $stmt = $cn->prepare($sql);
            if (!$stmt) {
                throw new RuntimeException('No se pudo consultar la cuenta.');
            }
            $stmt->bind_param('s', $db);
            $stmt->execute();
            $pendiente = $stmt->get_result()->num_rows > 0;
            $stmt->close();
            return $pendiente;
        } finally {
            $cn->close();
        }
    }
}

final class IzzyApiAuthService {
    private IzzyApiLoginModel $modelo;
    public function __construct() { $this->modelo = new IzzyApiLoginModel(); }

    public function limitarIntentos(string $correo, string $ip): void {
        IzzyAuthRateLimit::consume($correo, $ip);
    }

    public function login(string $correo, string $clave, string $otp = "", string $recovery = ""): array {
        $correo = trim($correo);
        if ($correo === '' || $clave === '' || strlen($correo) > 254 || strlen($clave) > 4096) {
            throw new InvalidArgumentException('Ingrese su correo y contraseña.');
        }
        $esCorreo=filter_var($correo,FILTER_VALIDATE_EMAIL)!==false;
        $cliente = $esCorreo ? $this->modelo->buscarCliente($correo) : $this->modelo->buscarClientePorUsuario($correo);
        if (!$cliente) {
            IzzyPassword::equalizeRejectedAttempt($clave);
            throw new DomainException('Credenciales inválidas.');
        }
        $db = trim((string)($cliente['db'] ?? '')) ?: DB_MAIN;
        // Nunca aceptar nombres de DB enviados por el dispositivo.
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $db)) throw new DomainException('No se pudo validar la cuenta.');
        if ($db !== DB_MAIN && (int)($cliente['estado'] ?? 0) !== 1) throw new DomainException('La cuenta del cliente no está activa.');
        if ($db !== DB_MAIN && (int)($cliente['server_customers_id'] ?? 0) <= 0) throw new DomainException('Cuenta sin asignación válida.');
        $GLOBALS['db'] = $db;
        // Resolver el tenant desde DB_MAIN y validar contra su base asignada.
        $u = $this->modelo->autenticar($correo, $clave, $db, $esCorreo);
        if (!$u) throw new DomainException('Credenciales inválidas.');
        require_once dirname(__DIR__).'/IzzyTwoFactor.php';
        $factorDb = $this->modelo->connectionDBLocal(DB_MAIN);
        try {
            $id = (int)$u['users_id'];
            $factor = IzzyTwoFactor::state($factorDb, $db, $id);
            $required = IzzyTwoFactorPolicy::applies(IzzyTwoFactorPolicy::mode($factorDb, $db, (int)$u['empresa_id']), (int)$u['privilegio_id']);
            if ($required && !$factor) return ['two_factor_enrollment_required'=>true];
            $verified = false;
            if ($required || !empty($factor['mobile_required'])) {
                $verified = $otp !== '' ? IzzyTwoFactor::verify($factorDb, $db, $id, $otp)
                    : ($recovery !== '' && IzzyRecoveryCodes::consume($factorDb, $db, $id, $recovery));
                if (!$verified) {
                    if ($otp !== '' || $recovery !== '') IzzySecurityEvents::record($db, $id, 'mobile_2fa_failed');
                    return ['two_factor_required'=>true];
                }
            }
        } finally {
            $factorDb->close();
        }
        try { IzzyPassword::upgrade($db, $u, $clave); }
        catch (Throwable) { error_log('IZZY: no se pudo actualizar el formato de una contraseña móvil.'); }
        $soloLectura = false;
        if ($db !== DB_MAIN && (int)($cliente['validar'] ?? 1) !== 2) {
            $soloLectura = $this->modelo->pagosVencidos($db);
        }
        // Resolver todos los permisos antes de emitir tokens; una consulta fallida
        // nunca debe dejar una sesión móvil creada sin perfil completo.
        $perfil = $this->perfilMovil($db, $u, $cliente, $soloLectura);
        $sesion = $this->crearSesionMovil(
            (int) $u['users_id'],
            (int) $u['empresa_id'],
            (int) ($cliente['server_customers_id'] ?? 0),
            $db, $verified
        );

        return array_merge($sesion, [
            'usuario' => $perfil['usuario'],
            'cliente' => $perfil['cliente'],
            'permisos' => $perfil['permisos'],
            'solo_lectura_pago' => $soloLectura
        ]);
    }


    /** La app debe construir sus menús con estos permisos; el servidor deberá
     * volver a comprobarlos en CADA endpoint protegido (nunca confiar en el móvil). */
    private function obtenerPermisos(string $db, int $privilegio, int $plan): array {
        $salida = ['menus'=>[], 'submenus'=>[], 'submenus1'=>[]];
        if ($privilegio <= 0 || $plan <= 0) return $salida;
        $cn = $this->modelo->connectionDBLocal($db);
        try {
            $consultas = [
                'menus' => 'SELECT m.name AS clave FROM acceso_menu a INNER JOIN menu m ON m.menu_id=a.menu_id INNER JOIN menu_plan p ON p.menu_id=m.menu_id AND p.planes_id=? WHERE a.privilegio_id=? AND a.estado=1 AND p.estado=1 ORDER BY m.menu_id',
                'submenus' => 'SELECT m.name AS clave FROM acceso_submenu a INNER JOIN submenu m ON m.submenu_id=a.submenu_id INNER JOIN submenu_plan p ON p.submenu_id=m.submenu_id AND p.planes_id=? WHERE a.privilegio_id=? AND a.estado=1 AND p.estado=1 ORDER BY m.submenu_id',
                'submenus1' => 'SELECT m.name AS clave FROM acceso_submenu1 a INNER JOIN submenu1 m ON m.submenu1_id=a.submenu1_id INNER JOIN submenu1_plan p ON p.submenu1_id=m.submenu1_id AND p.planes_id=? WHERE a.privilegio_id=? AND a.estado=1 AND p.estado=1 ORDER BY m.submenu1_id'
            ];
            foreach ($consultas as $tipo=>$sql) {
                $stmt=$cn->prepare($sql);
                if (!$stmt) throw new RuntimeException('No se pudo consultar los permisos de '.$tipo);
                $stmt->bind_param('ii',$plan,$privilegio);
                if (!$stmt->execute()) throw new RuntimeException('No se pudieron consultar los permisos.');
                $rs=$stmt->get_result();
                while ($fila=$rs->fetch_assoc()) $salida[$tipo][]=(string)$fila['clave'];
                $stmt->close();
            }
        } finally { $cn->close(); }
        return $salida;
    }

    private function perfilMovil(string $db, array $u, array $cliente, bool $soloLectura): array {
        $plan=(int)($cliente['planes_id']??0);
        $privilegio=(int)($u['privilegio_id']??0);
        return [
            'usuario'=>[
                'id'=>(int)$u['users_id'],
                'nombre'=>(string)($u['nombre']??$u['username']??''),
                'username'=>(string)($u['username']??''),
                'correo'=>(string)($u['email']??''),
                'empresa_id'=>(int)$u['empresa_id'],
                'colaborador_id'=>(int)($u['colaboradores_id']??0),
                'privilegio_id'=>$privilegio,
                'privilegio_nombre'=>(string)($u['privilegio_nombre']??''),
                'tipo_user_id'=>(int)($u['tipo_user_id']??0),
                'tipo_cuenta'=>(string)($u['cuentaTipo']??'')
            ],
            'cliente'=>[
                'codigo'=>(string)($cliente['codigo_cliente']??''),
                'plan_id'=>$plan,
                'server_customers_id'=>(int)($cliente['server_customers_id']??0),
                'solo_lectura_pago'=>$soloLectura
            ],
            'permisos'=>$this->obtenerPermisos($db,$privilegio,$plan),
            'acciones'=>$this->obtenerAccionesPermitidas($db,(int)($u['tipo_user_id']??0))
        ];
    }

    /** Permisos de operación existentes de IZZY (independientes del menú). */
    private function obtenerAccionesPermitidas(string $db,int $tipoUsuario): array {
        if ($tipoUsuario<=0) return [];
        $cn=$this->modelo->connectionDBLocal($db);
        try {
            $stmt=$cn->prepare('SELECT DISTINCT tipo_permiso FROM permisos WHERE tipo_user_id=? AND estado=1 ORDER BY tipo_permiso');
            if (!$stmt) throw new RuntimeException('No se pudieron consultar permisos de acción.');
            $stmt->bind_param('i',$tipoUsuario);$stmt->execute();$result=$stmt->get_result();$actions=[];
            while($row=$result->fetch_assoc())$actions[]=trim((string)$row['tipo_permiso']);
            $stmt->close();return $actions;
        } finally {$cn->close();}
    }

    /** Obtiene permisos actuales sin una segunda solicitud de contraseña. */
    public function miPerfil(string $token): array {
        $sesion=$this->autenticarToken($token);
        $db=$sesion['db_cliente'];
        $cn=$this->modelo->connectionDBLocal($db);
        try {
            $stmt=$cn->prepare('SELECT u.*, t.nombre AS cuentaTipo, p.nombre AS privilegio_nombre FROM users u INNER JOIN tipo_user t ON t.tipo_user_id=u.tipo_user_id LEFT JOIN privilegio p ON p.privilegio_id=u.privilegio_id WHERE u.users_id=? AND u.empresa_id=? AND u.estado=1 LIMIT 1');
            $id=(int)$sesion['users_id']; $empresa=(int)$sesion['empresa_id'];
            $stmt->bind_param('ii',$id,$empresa);$stmt->execute();$u=$stmt->get_result()->fetch_assoc();$stmt->close();
        } finally {$cn->close();}
        if (!$u) throw new DomainException('Usuario no autorizado.');
        $principal=$this->modelo->connectionDBLocal(DB_MAIN);
        try {
            $stmt=$principal->prepare('SELECT server_customers_id, codigo_cliente, planes_id, validar, estado FROM server_customers WHERE db=? LIMIT 1');
            $stmt->bind_param('s',$db);$stmt->execute();$cliente=$stmt->get_result()->fetch_assoc();$stmt->close();
        } finally {$principal->close();}
        if ($db !== DB_MAIN && (!$cliente || (int)$cliente['estado']!==1 || (int)$cliente['server_customers_id'] !== (int)$sesion['server_customers_id'])) throw new DomainException('Cuenta no autorizada.');
        if (!$cliente) $cliente=['planes_id'=>0];
        $soloLectura=false;
        if ($db !== DB_MAIN && (int)($cliente['validar']??1)!==2) {
            $GLOBALS['db']=$db;
            $soloLectura = $this->modelo->pagosVencidos($db);
        }
        return $this->perfilMovil($db,$u,$cliente,$soloLectura);
    }

    /** Construye el árbol de navegación efectivo para el usuario autenticado. */
    public function menusNavegacion(string $token): array {
        $perfil = $this->miPerfil($token);
        $plan = (int)($perfil['cliente']['plan_id'] ?? 0);
        $privilegio = (int)($perfil['usuario']['privilegio_id'] ?? 0);
        $sesion = $this->autenticarToken($token);
        if ($plan <= 0 || $privilegio <= 0) return [];

        $conn = $this->modelo->connectionDBLocal($sesion['db_cliente']);
        try {
            $menus = [];
            $sql = 'SELECT m.menu_id AS id, m.name AS clave, m.descripcion AS nombre, m.icon AS icono, m.orden '
                 . 'FROM menu m INNER JOIN acceso_menu a ON a.menu_id=m.menu_id '
                 . 'INNER JOIN menu_plan p ON p.menu_id=m.menu_id AND p.planes_id=? '
                 . 'WHERE a.privilegio_id=? AND a.estado=1 AND p.estado=1 AND m.visible=1 ORDER BY m.orden,m.menu_id';
            $stmt = $conn->prepare($sql);
            if (!$stmt) throw new RuntimeException('No se pudieron consultar los menús móviles.');
            $stmt->bind_param('ii', $plan, $privilegio); $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $row['id'] = (int)$row['id']; $row['orden'] = (int)$row['orden']; $row['submenus'] = [];
                $menus[$row['id']] = $row;
            }
            $stmt->close();

            $sql = 'SELECT s.submenu_id AS id, s.menu_id, s.name AS clave, s.descripcion AS nombre, s.icon AS icono, s.orden '
                 . 'FROM submenu s INNER JOIN acceso_submenu a ON a.submenu_id=s.submenu_id '
                 . 'INNER JOIN submenu_plan p ON p.submenu_id=s.submenu_id AND p.planes_id=? '
                 . 'WHERE a.privilegio_id=? AND a.estado=1 AND p.estado=1 AND s.visible=1 ORDER BY s.orden,s.submenu_id';
            $stmt = $conn->prepare($sql);
            if (!$stmt) throw new RuntimeException('No se pudieron consultar los submenús móviles.');
            $stmt->bind_param('ii', $plan, $privilegio); $stmt->execute();
            $result = $stmt->get_result(); $submenus = [];
            while ($row = $result->fetch_assoc()) {
                $parent = (int)$row['menu_id'];
                if (!isset($menus[$parent])) continue;
                $row['id'] = (int)$row['id']; $row['orden'] = (int)$row['orden']; $row['submenu_nivel_2'] = [];
                $submenus[$row['id']] = $row;
                $menus[$parent]['submenus'][] = $row['id'];
            }
            $stmt->close();

            $sql = 'SELECT s1.submenu1_id AS id, s1.submenu_id, s1.name AS clave, s1.descripcion AS nombre, s1.icon AS icono, s1.orden '
                 . 'FROM submenu1 s1 INNER JOIN acceso_submenu1 a ON a.submenu1_id=s1.submenu1_id '
                 . 'INNER JOIN submenu1_plan p ON p.submenu1_id=s1.submenu1_id AND p.planes_id=? '
                 . 'WHERE a.privilegio_id=? AND a.estado=1 AND p.estado=1 AND s1.visible=1 ORDER BY s1.orden,s1.submenu1_id';
            $stmt = $conn->prepare($sql);
            if (!$stmt) throw new RuntimeException('No se pudieron consultar los submenús móviles.');
            $stmt->bind_param('ii', $plan, $privilegio); $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $parent = (int)$row['submenu_id'];
                if (!isset($submenus[$parent])) continue;
                $row['id'] = (int)$row['id']; $row['orden'] = (int)$row['orden'];
                $submenus[$parent]['submenu_nivel_2'][] = $row;
            }
            $stmt->close();
            foreach ($menus as &$menu) {
                $submenusDelMenu = [];
                foreach ($menu['submenus'] as $submenuId) $submenusDelMenu[] = $submenus[$submenuId];
                $menu['submenus'] = $submenusDelMenu;
            }
            unset($menu);
            return array_values($menus);
        } finally { $conn->close(); }
    }

    public function autenticarToken(string $token): array {
        if (!preg_match('/^izzy_[a-f0-9]{64}$/D', $token)) throw new DomainException('Token inválido.');
        $hash = hash('sha256', $token);
        $conn = $this->modelo->connectionDBLocal(DB_MAIN);
        try {
            $stmt=$conn->prepare('SELECT users_id, empresa_id, server_customers_id, db_cliente, refresh_family_id family_id FROM api_auth_tokens WHERE token_hash=? AND revoked_at IS NULL AND expires_at > NOW() AND created_at > NOW()-INTERVAL 15 MINUTE LIMIT 1');
            $stmt->bind_param('s',$hash); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
            if ($row) $this->validarEmpresaRegistradaEnConexion($conn, (string)$row['db_cliente'], (int)$row['server_customers_id']);
        } finally { $conn->close(); }
        if (!$row) throw new DomainException('La sesión móvil venció o fue revocada.');
        $db=(string)$row['db_cliente'];
        if (!preg_match('/^[a-zA-Z0-9_]+$/D',$db)) throw new DomainException('Sesión inválida.');
        $GLOBALS['db']=$db;
        $dbconn=$this->modelo->connectionDBLocal($db);
        try {
            $stmt=$dbconn->prepare('SELECT users_id, empresa_id, estado, privilegio_id FROM users WHERE users_id=? AND empresa_id=? LIMIT 1');
            $id=(int)$row['users_id']; $eid=(int)$row['empresa_id'];
            $stmt->bind_param('ii',$id,$eid); $stmt->execute(); $actual=$stmt->get_result()->fetch_assoc(); $stmt->close();
        } finally { $dbconn->close(); }
        if (!$actual || (int)$actual['estado']!==1) throw new DomainException('Usuario no autorizado.');
        $principal = $this->modelo->connectionDBLocal(DB_MAIN);
        try { $this->checkMobilePolicy($principal, $row, (int)$actual['privilegio_id']); }
        finally { $principal->close(); }
        return ['users_id'=>$id, 'empresa_id'=>$eid, 'privilegio_id'=>(int)$actual['privilegio_id'], 'server_customers_id'=>(int)$row['server_customers_id'], 'db_cliente'=>$db];
    }

    private function checkMobilePolicy(mysqli $main, array $session, int $role): void
    {
        require_once dirname(__DIR__).'/IzzyTwoFactor.php';
        $database = (string)$session['db_cliente'];
        $required = IzzyTwoFactorPolicy::applies(IzzyTwoFactorPolicy::mode($main, $database, (int)$session['empresa_id']), $role);
        $factor = IzzyTwoFactor::state($main, $database, (int)$session['users_id']);
        if (!$required && empty($factor['mobile_required'])) return;
        $family = (string)($session['family_id'] ?? '');
        $stmt = $main->prepare('SELECT verified FROM izzy_mobile_sessions WHERE family_id=?');
        $stmt->bind_param('s', $family);
        $stmt->execute();
        $verified = (bool)($stmt->get_result()->fetch_row()[0] ?? false);
        $stmt->close();
        if (!$verified || !$factor) {
            throw new DomainException('Inicie sesión nuevamente con verificación en dos pasos.');
        }
    }

    /** Valida el vínculo inmutable del token con el cliente de DB_MAIN. */
    private function validarEmpresaRegistradaEnConexion(mysqli $cn, string $db, int $clienteId): void
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $db)) throw new DomainException('Sesión inválida.');
        if ($db === DB_MAIN) {
            if ($clienteId !== 0) throw new DomainException('Sesión inválida.');
            return;
        }
        if ($clienteId <= 0) throw new DomainException('Cuenta no autorizada.');
        $stmt=$cn->prepare('SELECT estado FROM server_customers WHERE server_customers_id=? AND db=? LIMIT 1');
        if (!$stmt) throw new RuntimeException('No se pudo verificar la cuenta.');
        $stmt->bind_param('is',$clienteId,$db); $stmt->execute(); $cliente=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$cliente || (int)$cliente['estado'] !== 1) throw new DomainException('Cuenta no autorizada.');
    }

    /**
     * Crea una sesión móvil: Access Token (15 min) + familia de renovación (30 días absolutos).
     * Se guarda únicamente el hash SHA-256 de cada token.
     */
    private function crearSesionMovil(int $userId, int $empresaId, int $clienteId, string $db, bool $verified): array
    {
        $familia = bin2hex(random_bytes(16));
        $accessToken = 'izzy_' . bin2hex(random_bytes(32));
        $refreshToken = 'izzyr_' . bin2hex(random_bytes(32));
        $accessHash = hash('sha256', $accessToken);
        $refreshHash = hash('sha256', $refreshToken);

        $cn = $this->modelo->connectionDBLocal(DB_MAIN);
        try {
            $cn->begin_transaction();
            try {
                $stmt = $cn->prepare(
                    'INSERT INTO api_auth_refresh_tokens '
                    . '(token_hash, family_id, users_id, empresa_id, server_customers_id, db_cliente, expires_at) '
                    . 'VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY))'
                );
                if (!$stmt) {
                    throw new RuntimeException('Falta instalar la actualización SQL de la API.');
                }
                $stmt->bind_param('ssiiis', $refreshHash, $familia, $userId, $empresaId, $clienteId, $db);
                $stmt->execute();
                $stmt->close();

                $stmt = $cn->prepare(
                    'INSERT INTO api_auth_tokens '
                    . '(token_hash, users_id, empresa_id, server_customers_id, db_cliente, expires_at, refresh_family_id) '
                    . 'VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE), ?)'
                );
                if (!$stmt) {
                    throw new RuntimeException('Falta instalar la actualización SQL de la API.');
                }
                $stmt->bind_param('siiiss', $accessHash, $userId, $empresaId, $clienteId, $db, $familia);
                $stmt->execute();
                $stmt->close();

                $ip = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: null;
                $agent = substr(preg_replace('/[^\\x20-\\x7e]/', '', $_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null;
                $metadata = $cn->prepare('INSERT INTO izzy_mobile_sessions (family_id,ip,user_agent,verified) VALUES (?,?,?,?)');
                $metadata->bind_param('sssi', $familia, $ip, $agent, $verified);
                $metadata->execute();
                $metadata->close();
                IzzySecurityEvents::add($cn, $db, $userId, 'mobile_login');
                $cn->commit();
            } catch (Throwable $e) {
                $cn->rollback();
                throw $e;
            }
        } finally {
            $cn->close();
        }

        return [
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'expires_in' => 900,
            'refresh_token' => $refreshToken,
            'refresh_expires_in' => 2592000
        ];
    }

    /**
     * Renueva ambos tokens de forma atómica. Un refresh token se usa una sola vez.
     * Si se reutiliza uno ya rotado, se invalida toda la familia de sesión.
     */
    public function renovarSesion(string $refreshToken): array
    {
        if (!preg_match('/^izzyr_[a-f0-9]{64}$/D', $refreshToken)) {
            throw new DomainException('Token de renovación inválido.');
        }

        $hash = hash('sha256', $refreshToken);
        $cn = $this->modelo->connectionDBLocal(DB_MAIN);
        try {
            $transaccionFinalizada = false;
            $cn->begin_transaction();
            try {
                $stmt = $cn->prepare(
                    'SELECT id, family_id, users_id, empresa_id, server_customers_id, '
                    . 'db_cliente, expires_at, expires_at > NOW() AS sin_vencer, revoked_at, rotated_at '
                    . 'FROM api_auth_refresh_tokens WHERE token_hash = ? LIMIT 1 FOR UPDATE'
                );
                $stmt->bind_param('s', $hash);
                $stmt->execute();
                $sesion = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$sesion) {
                    throw new DomainException('Sesión de renovación inválida.');
                }

                $familia = (string) $sesion['family_id'];
                if ($sesion['rotated_at'] !== null) {
                    $this->revocarFamiliaEnConexion($cn, $familia);
                    $once = $cn->prepare('INSERT INTO izzy_mobile_sessions (family_id,replay_detected_at)
                        VALUES (?,NOW()) ON DUPLICATE KEY UPDATE replay_detected_at=COALESCE(replay_detected_at,VALUES(replay_detected_at))');
                    $once->bind_param('s', $familia);
                    $once->execute();
                    if ($once->affected_rows > 0) {
                        IzzySecurityEvents::add($cn, $sesion['db_cliente'], (int)$sesion['users_id'], 'mobile_token_reuse');
                    }
                    $once->close();
                    $cn->commit();
                    $transaccionFinalizada = true;
                    throw new DomainException('La sesión fue invalidada por reutilización del token.');
                }

                if ($sesion['revoked_at'] !== null || !(bool) $sesion['sin_vencer']) {
                    throw new DomainException('La sesión de renovación venció o fue revocada.');
                }

                $stmt = $cn->prepare('SELECT LEAST(DATE_ADD(MIN(created_at), INTERVAL 30 DAY), ?) AS deadline,
                    TIMESTAMPDIFF(SECOND, NOW(), LEAST(DATE_ADD(MIN(created_at), INTERVAL 30 DAY), ?)) AS ttl
                    FROM api_auth_refresh_tokens WHERE family_id=?');
                $stmt->bind_param('sss', $sesion['expires_at'], $sesion['expires_at'], $familia);
                $stmt->execute();
                $lifetime = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $refreshSeconds = (int)$lifetime['ttl'];
                if ($refreshSeconds < 1) throw new DomainException('La sesión de renovación alcanzó su duración máxima.');

                $userId = (int) $sesion['users_id'];
                $empresaId = (int) $sesion['empresa_id'];
                $clienteId = (int) $sesion['server_customers_id'];
                $db = (string) $sesion['db_cliente'];

                if (!preg_match('/^[a-zA-Z0-9_]+$/D', $db)) {
                    throw new DomainException('Sesión inválida.');
                }

                $role = $this->validarCuentaParaRenovar($db, $userId, $empresaId, $clienteId);
                $this->checkMobilePolicy($cn, $sesion, $role);

                $nuevoAccess = 'izzy_' . bin2hex(random_bytes(32));
                $nuevoRefresh = 'izzyr_' . bin2hex(random_bytes(32));
                $nuevoAccessHash = hash('sha256', $nuevoAccess);
                $nuevoRefreshHash = hash('sha256', $nuevoRefresh);
                $refreshId = (int) $sesion['id'];

                $stmt = $cn->prepare(
                    'UPDATE api_auth_refresh_tokens SET revoked_at = NOW(), rotated_at = NOW() '
                    . 'WHERE id = ? AND revoked_at IS NULL'
                );
                $stmt->bind_param('i', $refreshId);
                $stmt->execute();
                $stmt->close();

                $stmt = $cn->prepare(
                    'INSERT INTO api_auth_refresh_tokens '
                    . '(token_hash, family_id, users_id, empresa_id, server_customers_id, db_cliente, expires_at) '
                    . 'VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('ssiiiss', $nuevoRefreshHash, $familia, $userId, $empresaId, $clienteId, $db, $lifetime['deadline']);
                $stmt->execute();
                $stmt->close();

                $stmt = $cn->prepare(
                    'INSERT INTO api_auth_tokens '
                    . '(token_hash, users_id, empresa_id, server_customers_id, db_cliente, expires_at, refresh_family_id) '
                    . 'VALUES (?, ?, ?, ?, ?, LEAST(DATE_ADD(NOW(), INTERVAL 15 MINUTE), ?), ?)'
                );
                $stmt->bind_param('siiisss', $nuevoAccessHash, $userId, $empresaId, $clienteId, $db, $lifetime['deadline'], $familia);
                $stmt->execute();
                $stmt->close();

                // Evita que un access token anterior siga en uso tras renovar.
                $stmt = $cn->prepare(
                    'UPDATE api_auth_tokens SET revoked_at = NOW() '
                    . 'WHERE refresh_family_id = ? AND token_hash <> ? AND revoked_at IS NULL'
                );
                $stmt->bind_param('ss', $familia, $nuevoAccessHash);
                $stmt->execute();
                $stmt->close();

                $cn->commit();

                return [
                    'access_token' => $nuevoAccess,
                    'token_type' => 'Bearer',
                    'expires_in' => min(900, $refreshSeconds),
                    'refresh_token' => $nuevoRefresh,
                    'refresh_expires_in' => $refreshSeconds
                ];
            } catch (Throwable $e) {
                if (!$transaccionFinalizada) {
                    $cn->rollback();
                }
                throw $e;
            }
        } finally {
            $cn->close();
        }
    }

    /** Valida usuario y cuenta antes de generar nuevas credenciales. */
    private function validarCuentaParaRenovar(string $db, int $userId, int $empresaId, int $clienteId): int
    {
        // La renovación no puede saltarse el bloqueo o reasignación del tenant.
        $principal = $this->modelo->connectionDBLocal(DB_MAIN);
        try { $this->validarEmpresaRegistradaEnConexion($principal, $db, $clienteId); }
        finally { $principal->close(); }

        $cn = $this->modelo->connectionDBLocal($db);
        try {
            $stmt = $cn->prepare(
                'SELECT estado, privilegio_id FROM users WHERE users_id = ? AND empresa_id = ? LIMIT 1'
            );
            $stmt->bind_param('ii', $userId, $empresaId);
            $stmt->execute();
            $usuario = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        } finally {
            $cn->close();
        }

        if (!$usuario || (int) $usuario['estado'] !== 1) {
            throw new DomainException('Usuario no autorizado.');
        }
        return (int)$usuario['privilegio_id'];
    }

    /** Revoca todos los Access y Refresh Tokens asociados a una sesión móvil. */
    private function revocarFamiliaEnConexion(mysqli $cn, string $familia): void
    {
        $stmt = $cn->prepare(
            'UPDATE api_auth_refresh_tokens SET revoked_at = COALESCE(revoked_at, NOW()) '
            . 'WHERE family_id = ?'
        );
        $stmt->bind_param('s', $familia);
        $stmt->execute();
        $stmt->close();

        $stmt = $cn->prepare(
            'UPDATE api_auth_tokens SET revoked_at = COALESCE(revoked_at, NOW()) '
            . 'WHERE refresh_family_id = ?'
        );
        $stmt->bind_param('s', $familia);
        $stmt->execute();
        $stmt->close();
    }

    /** Conserva compatibilidad con el logout actual basado en Bearer Token. */
    public function logout(string $token): void
    {
        $account = $this->autenticarToken($token);
        $hash = hash('sha256', $token);
        $cn = $this->modelo->connectionDBLocal(DB_MAIN);
        try {
            $cn->begin_transaction();
            try {
                $stmt = $cn->prepare(
                    'SELECT refresh_family_id FROM api_auth_tokens WHERE token_hash = ? LIMIT 1 FOR UPDATE'
                );
                $stmt->bind_param('s', $hash);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $familia = (string) ($row['refresh_family_id'] ?? '');
                if ($familia !== '') {
                    $this->revocarFamiliaEnConexion($cn, $familia);
                } else {
                    $stmt = $cn->prepare(
                        'UPDATE api_auth_tokens SET revoked_at = NOW() '
                        . 'WHERE token_hash = ? AND revoked_at IS NULL'
                    );
                    $stmt->bind_param('s', $hash);
                    $stmt->execute();
                    $stmt->close();
                }

                IzzySecurityEvents::add($cn, $account['db_cliente'], (int)$account['users_id'], 'mobile_logout');
                $cn->commit();
            } catch (Throwable $e) {
                $cn->rollback();
                throw $e;
            }
        } finally {
            $cn->close();
        }
    }

    /** Permite cerrar sesión con el Refresh Token cuando el Access Token ya venció. */
    public function logoutConRefresh(string $refreshToken): void
    {
        if (!preg_match('/^izzyr_[a-f0-9]{64}$/D', $refreshToken)) {
            throw new DomainException('Token de renovación inválido.');
        }
        $hash = hash('sha256', $refreshToken);
        $cn = $this->modelo->connectionDBLocal(DB_MAIN);
        try {
            $cn->begin_transaction();
            try {
                $stmt = $cn->prepare(
                    'SELECT family_id,db_cliente,users_id,revoked_at FROM api_auth_refresh_tokens WHERE token_hash = ? LIMIT 1 FOR UPDATE'
                );
                $stmt->bind_param('s', $hash);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$row) {
                    throw new DomainException('Sesión inválida.');
                }
                $this->revocarFamiliaEnConexion($cn, (string) $row['family_id']);
                if ($row['revoked_at'] === null) {
                    IzzySecurityEvents::add($cn, $row['db_cliente'], (int)$row['users_id'], 'mobile_logout');
                }
                $cn->commit();
            } catch (Throwable $e) {
                $cn->rollback();
                throw $e;
            }
        } finally {
            $cn->close();
        }
    }
}
