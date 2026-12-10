<?php
declare(strict_types=1);

require_once __DIR__.'/IzzyCrypto.php';
require_once __DIR__.'/IzzyTwoFactor.php';

final class IzzySupportAccess
{
    public const COOKIE = 'IZZY_SUPPORT_';
    public const MAX_INTENTOS = 5;

    public static function operatorId(): ?int
    {
        if (IZZY_PUBLIC_DEMO || empty($_SESSION['token_sd']) || ($_SESSION['db_cliente'] ?? '') !== DB_MAIN
            || (int)($_SESSION['empresa_id_sd'] ?? 0) !== 1 || ($_SESSION['modo_soporte'] ?? '') === 'SI') {
            return null;
        }
        $id = (int)($_SESSION['user_sd'] ?? 0);
        if ($id < 1) return null;
        try {
            return self::operador(self::central(),$id) ? $id : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function central(): mysqli
    {
        return (new mainModel())->connectionDBLocal(DB_MAIN);
    }

    public static function factorOperador(int $operador): ?array
    {
        try {
            $central = self::central();
            $cuenta = self::operador($central, $operador);
            return $cuenta ? self::factor($central, DB_MAIN, 1, $cuenta) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function operador(mysqli $central,int $id): ?array
    {
        return $central->execute_query(
            'SELECT u.users_id,u.password,u.privilegio_id FROM izzy_soporte_operador a JOIN users u ON u.users_id=a.usuario_id
             JOIN privilegio p ON p.privilegio_id=u.privilegio_id
             WHERE a.activo=1 AND u.users_id=? AND u.empresa_id=1 AND u.estado=1 AND p.estado=1 AND u.privilegio_id IN(1,2)',
            [$id]
        )->fetch_assoc();
    }

    private static function cliente(mysqli $central,int $id): ?array
    {
        return $central->execute_query(
            'SELECT s.server_customers_id,s.codigo_cliente,s.db,s.planes_id,s.validar FROM server_customers s
             WHERE s.server_customers_id=? AND s.estado=1 AND s.sistema_id=1 AND s.db_imported=1 AND s.codigo_cliente>0
               AND (SELECT COUNT(*) FROM server_customers c WHERE c.codigo_cliente=s.codigo_cliente)=1',
            [$id]
        )->fetch_assoc();
    }

    private static function objetivo(mysqli $central,array $contexto): array
    {
        $cliente = self::cliente($central,(int)$contexto['cliente_id']);
        $base = (string)($cliente['db'] ?? '');
        if ($base === DB_MAIN || $base !== $contexto['base_cliente'] || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$base)) {
            throw new DomainException('Cliente sin vínculo único y activo.');
        }
        $tenant = (new mainModel())->connectionDBLocal($base);
        $cuenta = $tenant->execute_query(
            'SELECT u.users_id,u.password,u.privilegio_id,u.tipo_user_id,u.username,u.email,e.nombre empresa
             FROM users u JOIN empresa e ON e.empresa_id=u.empresa_id AND e.estado=1
             JOIN privilegio p ON p.privilegio_id=u.privilegio_id AND p.estado=1
             WHERE u.users_id=? AND u.empresa_id=? AND u.server_customers_id=? AND u.estado=1',
            [$contexto['usuario_id'],$contexto['empresa_id'],$contexto['cliente_id']]
        )->fetch_assoc();
        if (!$cuenta) throw new DomainException('La cuenta autorizante dejó de estar disponible.');
        return [$cliente,$cuenta,$tenant];
    }

    public static function contextoPerfil(): array
    {
        if (IZZY_PUBLIC_DEMO || empty($_SESSION['token_sd']) || ($_SESSION['modo_soporte'] ?? '') === 'SI') {
            throw new DomainException('Función disponible desde una sesión de cliente.');
        }
        return ['cliente_id'=>(int)($_SESSION['server_customers_id'] ?? 0),'base_cliente'=>(string)($_SESSION['db_cliente'] ?? ''),
            'empresa_id'=>(int)($_SESSION['empresa_id_sd'] ?? 0),'usuario_id'=>(int)($_SESSION['user_sd'] ?? 0)];
    }

    private static function factor(mysqli $central,string $base,int $empresa,array $cuenta): array
    {
        $activo = IzzyTwoFactor::state($central,$base,(int)$cuenta['users_id']) !== null;
        $obligatorio = IzzyTwoFactorPolicy::applies(IzzyTwoFactorPolicy::mode($central,$base,$empresa),(int)$cuenta['privilegio_id']);
        return ['activo'=>$activo,'requerido'=>$activo || $obligatorio];
    }

    private static function autenticar(mysqli $central,string $base,int $empresa,array $cuenta,string $clave,string $otp): bool
    {
        if (!IzzyPassword::verify($clave,$cuenta['password'])) throw new DomainException('Verifica la contraseña actual.');
        $factor = self::factor($central,$base,$empresa,$cuenta);
        if (!$factor['requerido']) return false;
        if (!$factor['activo'] || !IzzyTwoFactor::verify($central,$base,(int)$cuenta['users_id'],$otp)) throw new DomainException('Confirma un código vigente del autenticador.');
        return true;
    }

    private static function evento(mysqli $central,string $ref,?int $operador,string $evento,?int $objeto=null): void
    {
        $central->execute_query('INSERT INTO izzy_soporte_evento (referencia,operador_id,evento,objeto_id) VALUES (?,?,?,?)',
            [$ref,$operador,$evento,$objeto]);
    }

    private static function verificador(string $ref,string $pin): string
    {
        $key = IzzyCrypto::signingKey('conexion-cliente-pin');
        if ($key === null) throw new RuntimeException('La llave de soporte no está configurada.');
        return hash_hmac('sha256',$ref.':'.$pin,$key);
    }

    public static function perfil(mysqli $central,array $ctx): array
    {
        [$cliente,$cuenta,$tenant] = self::objetivo($central,$ctx);
        $permiso = self::permisos($tenant,(int)$cliente['planes_id'],$cuenta);
        if (!$permiso['lectura']) throw new DomainException('El perfil carece de permiso de consulta para delegar soporte.');
        $filtros = [$ctx['cliente_id'],$ctx['base_cliente'],$ctx['empresa_id'],$ctx['usuario_id']];
        $canales = $central->execute_query(
            'SELECT canal FROM izzy_soporte_contacto WHERE cliente_id=? AND base_cliente=? AND empresa_id=? AND usuario_id=? AND revocado_en IS NULL',
            $filtros
        )->fetch_all(MYSQLI_ASSOC);
        return ['codigo'=>(string)$cliente['codigo_cliente'],'escritura'=>$permiso['escritura']
                && ($_SESSION['modo_solo_lectura_pago'] ?? '') !== 'SI',
            'dos_factores'=>self::factor($central,$ctx['base_cliente'],$ctx['empresa_id'],$cuenta)['requerido'],
            'canales'=>array_column($canales,'canal')];
    }

    public static function generar(mysqli $central,array $ctx,array $entrada): array
    {
        [$cliente,$cuenta,$tenant] = self::objetivo($central,$ctx);
        $permiso = self::permisos($tenant,(int)$cliente['planes_id'],$cuenta);
        $alcance = $entrada['alcance'] ?? 'consulta';
        if (!$permiso['lectura'] || !in_array($alcance,['consulta','comentario_factura'],true)
            || ($alcance === 'comentario_factura' && (!$permiso['escritura'] || ($_SESSION['modo_solo_lectura_pago'] ?? '') === 'SI'))) {
            throw new DomainException('El perfil no puede delegar ese permiso.');
        }
        $factor = self::autenticar($central,$ctx['base_cliente'],$ctx['empresa_id'],$cuenta,
            (string)($entrada['clave'] ?? ''),(string)($entrada['otp'] ?? ''));
        $ref = bin2hex(random_bytes(8));
        $pin = sprintf('%06d',random_int(0,999999));
        $vence = time()+300;
        $verificador = self::verificador($ref,$pin);
        $central->begin_transaction();
        try {
            $central->execute_query('SELECT server_customers_id FROM server_customers WHERE server_customers_id=? FOR UPDATE',[$ctx['cliente_id']]);
            self::revocarFilas($central,$ctx,true);
            $central->execute_query(
                'INSERT INTO izzy_soporte_concesion
                 (referencia,cliente_id,base_cliente,empresa_id,usuario_id,alcance,factor_verificado,verificador,vence_pin)
                 VALUES (?,?,?,?,?,?,?,?,?)',
                [$ref,$ctx['cliente_id'],$ctx['base_cliente'],$ctx['empresa_id'],$ctx['usuario_id'],$alcance,(int)$factor,$verificador,$vence]
            );
            self::evento($central,$ref,null,'generado');
            $central->commit();
        } catch (Throwable $error) {
            $central->rollback();
            throw $error;
        }
        $credencial = $ref.'-'.$pin;
        $canal = (string)($entrada['canal'] ?? '');
        $entrega = '';
        if (in_array($canal,['correo','whatsapp'],true)) {
            try {
                $entrega = self::entregar($central,$ctx,$cuenta,$canal,$ref,$credencial) ? 'aceptada' : 'fallida';
                self::evento($central,$ref,null,$entrega === 'aceptada' ? 'entrega_aceptada' : 'entrega_fallida');
            } catch (Throwable) {
                $entrega = 'fallida';
            }
        }
        return ['codigo'=>(string)$cliente['codigo_cliente'],'pin'=>$credencial,'vence'=>$vence,'entrega'=>$entrega];
    }

    private static function entregar(mysqli $central,array $ctx,array $cuenta,string $canal,string $ref,string $pin): bool
    {
        $contacto = $central->execute_query(
            'SELECT destino,conexion_id FROM izzy_soporte_contacto WHERE cliente_id=? AND base_cliente=? AND empresa_id=? AND usuario_id=?
             AND canal=? AND revocado_en IS NULL AND verificado_en<=NOW() AND autorizado_por>0',
            [$ctx['cliente_id'],$ctx['base_cliente'],$ctx['empresa_id'],$ctx['usuario_id'],$canal]
        )->fetch_assoc();
        if (!$contacto) return false;
        if ($canal === 'whatsapp') {
            require_once __DIR__.'/api/ExternalProviderService.php';
            return (new IzzyExternalProviderService())->enviarPinSoporte((int)$contacto['conexion_id'],$ctx['base_cliente'],
                $ctx['empresa_id'],$contacto['destino'],$ref,$pin);
        }
        $correo = strtolower(trim((string)$cuenta['email']));
        if (!filter_var($correo,FILTER_VALIDATE_EMAIL) || !hash_equals(strtolower($contacto['destino']),$correo)) return false;
        require_once __DIR__.'/correo/sendEmail.php';
        $nivel = ob_get_level();
        ob_start();
        try {
            return (int)(new sendEmail())->enviarCorreo(
                [$correo=>$cuenta['username']],[],'PIN de soporte IZZY',
                '<p>Tu PIN de soporte de un solo uso es <strong>'.htmlspecialchars($pin,ENT_QUOTES,'UTF-8')
                    .'</strong>. Vence en cinco minutos.</p>',1,$ctx['empresa_id']
            ) === 1;
        } finally {
            while (ob_get_level() > $nivel) ob_end_clean();
        }
    }

    public static function revocar(mysqli $central,array $ctx): void
    {
        self::objetivo($central,$ctx);
        $central->begin_transaction();
        try {
            $central->execute_query('SELECT server_customers_id FROM server_customers WHERE server_customers_id=? FOR UPDATE',[$ctx['cliente_id']]);
            self::revocarFilas($central,$ctx,false);
            $central->commit();
        } catch (Throwable $error) {
            $central->rollback();
            throw $error;
        }
    }

    private static function revocarFilas(mysqli $central,array $ctx,bool $soloPendientes): void
    {
        $sql = 'SELECT referencia,operador_id FROM izzy_soporte_concesion WHERE cliente_id=? AND base_cliente=? AND empresa_id=? AND usuario_id=?
                AND revocado_en IS NULL AND cerrada_en IS NULL AND
                ((consumido_en IS NULL AND vence_pin>?)'.($soloPendientes ? '' : ' OR (vence_entrega>?) OR (vence_sesion>?)').') FOR UPDATE';
        $ahora = time();
        $parametros = [$ctx['cliente_id'],$ctx['base_cliente'],$ctx['empresa_id'],$ctx['usuario_id'],$ahora];
        if (!$soloPendientes) array_push($parametros,$ahora,$ahora);
        foreach ($central->execute_query($sql,$parametros) as $row) {
            $central->execute_query('UPDATE izzy_soporte_concesion SET revocado_en=? WHERE referencia=?',[$ahora,$row['referencia']]);
            self::evento($central,$row['referencia'],$row['operador_id'],'revocado');
        }
    }

    public static function permisos(mysqli $tenant,int $plan,array $cuenta): array
    {
        $model = new mainModel();
        $tipo = (int)$cuenta['tipo_user_id'];
        $rol = (int)$cuenta['privilegio_id'];
        $acciones = array_column($model->getTipoUsuariosAcceso($tipo,$tenant)->fetch_all(MYSQLI_ASSOC),'estado','tipo_permiso');
        $ruta = $plan > 0 && ($model->consultaRutaPorContexto($tenant,$plan,'submenu',$rol,'facturas')->num_rows > 0
            || $model->consultaRutaPorContexto($tenant,$plan,'menu',$rol,'facturas')->num_rows > 0);
        return ['lectura'=>$ruta && (int)($acciones['consultar'] ?? 0) === 1,
            'escritura'=>$ruta && IzzyTwoFactorPolicy::administrator($rol)
                && ((int)($acciones['editar'] ?? 0) === 1 || (int)($acciones['actualizar'] ?? 0) === 1)];
    }

    public static function autorizar(mysqli $central,int $operador,array $entrada): array
    {
        $cuenta = self::operador($central,$operador);
        if (!$cuenta) throw new DomainException('El operador no está autorizado.');
        self::autenticar($central,DB_MAIN,1,$cuenta,(string)($entrada['inputPassword'] ?? ''),(string)($entrada['izzy_otp'] ?? ''));
        $codigo = (string)($entrada['inputCliente'] ?? '');
        $credencial = strtolower(trim((string)($entrada['inputPin'] ?? '')));
        if (!preg_match('/^[1-9][0-9]{0,9}$/D',$codigo) || !preg_match('/^([a-f0-9]{16})-([0-9]{6})$/D',$credencial,$partes)) {
            throw new DomainException('Verifica el código del cliente y el PIN.');
        }
        $ref = $partes[1];
        $ahora = time();
        $central->begin_transaction();
        try {
            $row = self::fila($central,$ref,true);
            if (!$row || $row['consumido_en'] !== null || $row['revocado_en'] !== null
                || (int)$row['intentos'] >= self::MAX_INTENTOS) throw new DomainException('El código o el PIN no está disponible.');
            if ((int)$row['vence_pin'] <= $ahora) {
                self::vencer($central,$row,$ahora);
                $central->commit();
                throw new DomainException('El código o el PIN no está disponible.');
            }
            $cliente = self::cliente($central,(int)$row['cliente_id']);
            if (!$cliente || (string)$cliente['codigo_cliente'] !== $codigo
                || !hash_equals($row['verificador'],self::verificador($ref,$partes[2]))) {
                $central->execute_query('UPDATE izzy_soporte_concesion SET intentos=intentos+1 WHERE referencia=?',[$ref]);
                self::evento($central,$ref,$operador,'pin_rechazado');
                $central->commit();
                throw new DomainException('El código o el PIN no está disponible.');
            }
            [,,$permiso] = self::validarDelegacion($central,$row);
            if (!$permiso['lectura']) throw new DomainException('La cuenta autorizante ya no posee permiso de consulta.');
            $entrega = bin2hex(random_bytes(32));
            $central->execute_query(
                'UPDATE izzy_soporte_concesion SET operador_id=?,consumido_en=?,entrega_hash=?,vence_entrega=? WHERE referencia=?',
                [$operador,$ahora,hash('sha256',$entrega),$ahora+60,$ref]
            );
            self::evento($central,$ref,$operador,'autorizado');
            $central->commit();
            return ['ref'=>$ref,'entrega'=>$entrega];
        } catch (Throwable $error) {
            $central->rollback();
            throw $error;
        }
    }

    public static function fila(mysqli $central,string $ref,bool $lock=false): ?array
    {
        if (!preg_match('/^[a-f0-9]{16}$/D',$ref)) return null;
        return $central->execute_query('SELECT * FROM izzy_soporte_concesion WHERE referencia=?'.($lock?' FOR UPDATE':''),[$ref])->fetch_assoc();
    }

    private static function vencer(mysqli $central,array $row,int $ahora): void
    {
        $central->execute_query('UPDATE izzy_soporte_concesion SET cerrada_en=? WHERE referencia=? AND cerrada_en IS NULL',
            [$ahora,$row['referencia']]);
        if ($central->affected_rows) self::evento($central,$row['referencia'],$row['operador_id'],'vencido');
    }

    public static function abrir(mysqli $central,string $ref,string $entrega): string
    {
        $central->begin_transaction();
        try {
            $row = self::fila($central,$ref,true);
            $ahora = time();
            if (!$row || $row['revocado_en'] !== null || $row['cerrada_en'] !== null
                || $row['entrega_hash'] === null || !hash_equals($row['entrega_hash'],hash('sha256',$entrega))) {
                throw new DomainException('El acceso de soporte ya no está disponible.');
            }
            if ((int)$row['vence_entrega'] <= $ahora) {
                self::vencer($central,$row,$ahora);
                $central->commit();
                throw new DomainException('El acceso de soporte ya no está disponible.');
            }
            self::validarDelegacion($central,$row);
            $sesion = bin2hex(random_bytes(32));
            $central->execute_query(
                'UPDATE izzy_soporte_concesion SET entrega_hash=NULL,vence_entrega=NULL,sesion_hash=?,abre_en=?,vence_sesion=? WHERE referencia=?',
                [hash('sha256',$sesion),$ahora,$ahora+IzzyWebSession::SUPPORT_LIMIT,$ref]
            );
            self::evento($central,$ref,$row['operador_id'],'abierto');
            $central->commit();
            return $sesion;
        } catch (Throwable $error) {
            $central->rollback();
            throw $error;
        }
    }

    public static function activa(mysqli $central,string $ref,string $cookie,bool $lock=false): array
    {
        $row = self::fila($central,$ref,$lock);
        if (!$row || $row['revocado_en'] !== null || $row['cerrada_en'] !== null || $row['sesion_hash'] === null
            || !preg_match('/^[a-f0-9]{64}$/D',$cookie) || !hash_equals($row['sesion_hash'],hash('sha256',$cookie))) {
            throw new DomainException('La sesión de soporte no está disponible.');
        }
        if ((int)$row['vence_sesion'] <= time()) {
            self::vencer($central,$row,time());
            throw new DomainException('La sesión de soporte venció.');
        }
        [$cuenta,$tenant,$permiso] = self::validarDelegacion($central,$row);
        return [$row,$cuenta,$tenant,$permiso];
    }

    private static function validarDelegacion(mysqli $central,array $row): array
    {
        if ($row['operador_id'] !== null && !self::operador($central,(int)$row['operador_id'])) {
            throw new DomainException('El operador ya no tiene autorización.');
        }
        [$cliente,$cuenta,$tenant] = self::objetivo($central,$row);
        $modo = IzzyTwoFactorPolicy::mode($central,$row['base_cliente'],(int)$row['empresa_id']);
        $activo = IzzyTwoFactor::state($central,$row['base_cliente'],(int)$row['usuario_id']) !== null;
        if (($activo || (int)$row['factor_verificado'] || IzzyTwoFactorPolicy::applies($modo,(int)$cuenta['privilegio_id'])) && (!$activo || !(int)$row['factor_verificado'])) {
            throw new DomainException('La cuenta autorizante debe confirmar su verificación en dos pasos.');
        }
        $permiso = self::permisos($tenant,(int)$cliente['planes_id'],$cuenta);
        if (!$permiso['lectura']) throw new DomainException('La cuenta autorizante perdió el permiso de consulta.');
        $permiso['escritura'] = $permiso['escritura'] && $row['alcance'] === 'comentario_factura';
        if ($permiso['escritura'] && (int)$cliente['validar'] !== 2) {
            require_once __DIR__.'/services/AuthService.php';
            $permiso['escritura'] = !(new IzzyApiLoginModel())->pagosVencidos($row['base_cliente'], (int)$row['cliente_id']);
        }
        return [$cuenta,$tenant,$permiso];
    }

    public static function finalizar(mysqli $central,array $row): void
    {
        $central->execute_query('UPDATE izzy_soporte_concesion SET cerrada_en=? WHERE referencia=? AND cerrada_en IS NULL',
            [time(),$row['referencia']]);
        if ($central->affected_rows) self::evento($central,$row['referencia'],$row['operador_id'],'cerrado');
    }

    public static function registrarCambio(mysqli $central,array $row,int $factura): void
    {
        self::evento($central,$row['referencia'],$row['operador_id'],'comentario_factura',$factura);
    }
}
