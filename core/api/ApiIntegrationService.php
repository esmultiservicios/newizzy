<?php
/** Registro de credenciales servidor a servidor de la API IZZY. */
declare(strict_types=1);

final class IzzyApiIntegrationService
{
    private mysqli $db;

    public function __construct()
    {
        $peticionAjax = true;
        require_once dirname(__DIR__) . '/configGenerales.php';
        require_once dirname(__DIR__) . '/mainModel.php';
        $this->db = (new mainModel())->connectionDBLocal(DB_MAIN);
    }

    public function listar(): array
    {
        $result = $this->db->query('SELECT i.id, i.nombre, i.client_id, i.server_customers_id, i.scopes, i.expires_at, i.revoked_at, i.created_at, '
            . 'b.empresa_id, b.db_registrada, s.db AS db_actual, '
            . 'COALESCE(NULLIF(TRIM(c.nombre),\'\'),\'Empresa sin nombre\') AS nombre_empresa '
            . 'FROM api_integrations i LEFT JOIN server_customers s ON s.server_customers_id=i.server_customers_id '
            . 'LEFT JOIN api_business_bindings b ON b.integration_id=i.id '
            . 'LEFT JOIN clientes c ON c.clientes_id=s.clientes_id ORDER BY i.created_at DESC, i.id DESC LIMIT 200');
        if (!$result) throw new RuntimeException('No se pudieron cargar las integraciones. Verifique la migración api_integrations.');
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function autorizaciones(): array
    {
        $result=$this->db->query('SELECT s.server_customers_id, s.codigo_cliente, s.db, s.estado, s.sistema_id, '
            .'COALESCE(NULLIF(TRIM(si.nombre),\'\'),\'Sin sistema\') AS sistema_nombre, '
            .'COALESCE(NULLIF(TRIM(c.nombre),\'\'),\'Empresa sin nombre\') AS nombre_empresa, '
            .'COALESCE(a.habilitada,0) AS habilitada '
            .'FROM server_customers s LEFT JOIN clientes c ON c.clientes_id=s.clientes_id '
            .'LEFT JOIN sistema si ON si.sistema_id=s.sistema_id '
            .'LEFT JOIN api_empresa_autorizacion a ON a.server_customers_id=s.server_customers_id '
            .'ORDER BY s.server_customers_id DESC');
        if (!$result) throw new RuntimeException('No se pudo consultar la autorización de empresas.');
        require_once __DIR__.'/ApiServiceBillingConfig.php';
        $config = new IzzyApiServiceBillingConfig();
        $rows = $result->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as &$row) {
            $row['alcances_facturacion_servicio'] = $config->scopes((int)$row['server_customers_id']);
        }
        return $rows;
    }

    public function autorizar(int $clienteId, bool $habilitar, int $operador): void
    {
        if ($clienteId<=0 || $operador<=0) throw new InvalidArgumentException('Empresa u operador inválido.');
        $stmt=$this->db->prepare('SELECT estado,sistema_id FROM server_customers WHERE server_customers_id=? LIMIT 1');
        $stmt->bind_param('i',$clienteId); $stmt->execute(); $cliente=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$cliente || ($habilitar && (int)$cliente['estado']!==1)) throw new InvalidArgumentException('La empresa debe existir y estar activa.');
        if ($habilitar && (int)$cliente['sistema_id']!==1 && !$this->billingScopes($clienteId)) {
            throw new InvalidArgumentException('Configure el vínculo de facturación antes de autorizar esta empresa.');
        }
        $enabled=$habilitar?1:0;
        $this->db->begin_transaction();
        try {
            $stmt=$this->db->prepare('INSERT INTO api_empresa_autorizacion (server_customers_id,habilitada,autorizado_por_users_id,autorizado_at) VALUES (?,?,?,IF(?=1,NOW(),NULL)) ON DUPLICATE KEY UPDATE habilitada=VALUES(habilitada),autorizado_por_users_id=VALUES(autorizado_por_users_id),autorizado_at=VALUES(autorizado_at)');
            $stmt->bind_param('iiii',$clienteId,$enabled,$operador,$enabled); $stmt->execute(); $stmt->close();
            if (!$habilitar) {
                $stmt=$this->db->prepare('UPDATE api_integration_tokens t INNER JOIN api_integrations i ON i.id=t.integration_id SET t.revoked_at=COALESCE(t.revoked_at,NOW()) WHERE i.server_customers_id=?');
                $stmt->bind_param('i',$clienteId); $stmt->execute(); $stmt->close();
            }
            $this->db->commit();
        } catch (Throwable $e) { $this->db->rollback(); throw $e; }
    }

    public function permitido(int $clienteId): bool
    {
        if ($clienteId<=0) return false;
        return $this->sistemaAutorizado($clienteId) === 1;
    }

    private function sistemaAutorizado(int $clienteId): ?int
    {
        $stmt=$this->db->prepare('SELECT s.sistema_id FROM api_empresa_autorizacion a INNER JOIN server_customers s ON s.server_customers_id=a.server_customers_id WHERE a.server_customers_id=? AND a.habilitada=1 AND s.estado=1 LIMIT 1');
        $stmt->bind_param('i',$clienteId); $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$row) return null;
        $sistema = (int)$row['sistema_id'];
        return $sistema === 1 || $this->billingScopes($clienteId) ? $sistema : null;
    }

    private function billingScopes(int $clienteId): array
    {
        require_once __DIR__.'/ApiServiceBillingConfig.php';
        return (new IzzyApiServiceBillingConfig())->scopes($clienteId);
    }

    public function listarCliente(int $clienteId, int $empresa): array
    {
        $stmt=$this->db->prepare('SELECT id,nombre,client_id,scopes,expires_at,revoked_at,created_at FROM api_integrations WHERE server_customers_id=?'.self::tenantIntegrationFilter().' ORDER BY id DESC LIMIT 100');
        $stmt->bind_param('ii',$clienteId,$empresa); $stmt->execute(); $rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $rows;
    }

    public function crear(string $name, int $expiresInDays, int $createdBy, int $clienteId, array $scopes, bool $centralBilling = false, int $empresa = 0): array
    {
        $name = trim($name);
        $nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($name === '' || $nameLength > 100) throw new InvalidArgumentException('Escriba un nombre de hasta 100 caracteres.');
        if (!in_array($expiresInDays, [0, 30, 90, 365], true)) throw new InvalidArgumentException('El vencimiento seleccionado no es válido.');
        if ($createdBy <= 0) throw new InvalidArgumentException('No se pudo identificar al administrador actual.');
        $sistema = $this->sistemaAutorizado($clienteId);
        if ($sistema === null) throw new DomainException('IZZY no ha autorizado el uso de integraciones para esta empresa.');
        require_once __DIR__.'/ApiModuleCatalog.php';
        $validos=array_map(static fn(array $module): string => $module['clave'].':read', IzzyApiModuleCatalog::integrations());
        foreach (['clientes','proveedores'] as $escribible) $validos[]=$escribible.':write';
        $scopes=array_values(array_unique(array_map('strval',$scopes)));
        if (!$scopes || array_diff($scopes,$validos)) throw new InvalidArgumentException('Seleccione alcances autorizados válidos.');
        require_once __DIR__.'/ApiServiceBillingConfig.php';
        $billing = array_intersect($scopes, array_keys(IzzyApiServiceBillingConfig::SCOPES));
        $binding = null;
        if ($billing || $sistema !== 1) {
            if (!$centralBilling || count($scopes) !== 1 || !$billing || array_diff($billing,$this->billingScopes($clienteId))) {
                throw new InvalidArgumentException('Seleccione exclusivamente un alcance de facturación habilitado para esta empresa.');
            }
        } else {
            $binding = $this->resolverVinculo($clienteId, $empresa);
        }

        $clientId = 'izzy_cli_' . bin2hex(random_bytes(12));
        $secret = 'izzy_sec_' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $secretHash = hash('sha256', $secret);
        $expiresAt = $expiresInDays > 0 ? date('Y-m-d H:i:s', time() + ($expiresInDays * 86400)) : null;

        $scopeText=implode(' ',$scopes);
        $this->db->begin_transaction();
        try {
            $this->db->execute_query(
                'INSERT INTO api_integrations (nombre,client_id,secret_hash,created_by,server_customers_id,scopes,expires_at)
                 VALUES (?,?,?,?,?,?,?)', [$name,$clientId,$secretHash,$createdBy,$clienteId,$scopeText,$expiresAt]
            );
            $id = (int)$this->db->insert_id;
            if ($binding !== null) $this->guardarVinculo($id, $clienteId, $binding, $createdBy);
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
        return ['id' => $id, 'nombre' => $name, 'client_id' => $clientId, 'client_secret' => $secret, 'expires_at' => $expiresAt];
    }

    public function diagnosticarVinculos(): array
    {
        return $this->db->query(
            'SELECT i.id,i.nombre,i.client_id,i.server_customers_id,i.scopes,i.revoked_at,i.expires_at,
                    s.db AS db_actual,b.db_registrada,b.empresa_id
             FROM api_integrations i LEFT JOIN server_customers s USING(server_customers_id)
             LEFT JOIN api_business_bindings b ON b.integration_id=i.id
             ORDER BY i.id DESC LIMIT 200'
        )->fetch_all(MYSQLI_ASSOC);
    }

    public function conciliar(int $id, int $empresa, int $operador): array
    {
        require_once __DIR__.'/ApiModuleCatalog.php';
        require_once __DIR__.'/ApiServiceBillingConfig.php';
        $this->db->begin_transaction();
        try {
            $row = $this->db->execute_query(
                'SELECT server_customers_id,scopes,revoked_at FROM api_integrations WHERE id=? FOR UPDATE', [$id]
            )->fetch_assoc();
            $scopes = preg_split('/\s+/', trim((string)($row['scopes'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
            $supported = array_map(static fn(array $module): string => $module['clave'].':read', IzzyApiModuleCatalog::integrations());
            $supported = array_diff([...$supported,'clientes:write','proveedores:write'], array_keys(IzzyApiServiceBillingConfig::SCOPES));
            if (!$row || $row['revoked_at'] !== null || !$scopes || array_diff($scopes,$supported)) {
                throw new DomainException('La credencial no tiene un cliente y alcances comerciales verificables.');
            }
            $customer = (int)$row['server_customers_id'];
            $binding = $this->resolverVinculo($customer, $empresa);
            $prior = $this->db->execute_query(
                'SELECT server_customers_id,db_registrada,empresa_id FROM api_business_bindings WHERE integration_id=?', [$id]
            )->fetch_assoc();
            if ($prior) {
                if ((int)$prior['server_customers_id'] !== $customer || $prior['db_registrada'] !== $binding['db']
                    || (int)$prior['empresa_id'] !== $binding['empresa_id']) {
                    throw new DomainException('La credencial ya tiene otro vínculo. Emita una credencial nueva y revoque la anterior.');
                }
            } else {
                $this->guardarVinculo($id, $customer, $binding, $operador);
                $this->db->execute_query('UPDATE api_integration_tokens SET revoked_at=NOW() WHERE integration_id=? AND revoked_at IS NULL', [$id]);
            }
            $this->db->commit();
            return $binding;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    private function resolverVinculo(int $cliente, int $empresa): array
    {
        require_once __DIR__.'/ApiBusinessBinding.php';
        $row = $this->db->execute_query(
            'SELECT s.db FROM server_customers s JOIN api_empresa_autorizacion a USING(server_customers_id)
             WHERE s.server_customers_id=? AND s.estado=1 AND s.sistema_id=1 AND a.habilitada=1', [$cliente]
        )->fetch_assoc();
        if (!$row) throw new DomainException('Cliente comercial no autorizado.');
        return ['db'=>$row['db'],'empresa_id'=>IzzyApiBusinessBinding::empresa($row['db'], $cliente, $empresa)];
    }

    private function guardarVinculo(int $id, int $cliente, array $binding, int $operador): void
    {
        $this->db->execute_query(
            'INSERT INTO api_business_bindings (integration_id,server_customers_id,db_registrada,empresa_id,operador_id)
             VALUES (?,?,?,?,?)', [$id,$cliente,$binding['db'],$binding['empresa_id'],$operador]
        );
    }

    public function rotar(int $id): array
    {
        $this->db->begin_transaction();
        try {
            $row = $this->db->execute_query(
                'SELECT client_id FROM api_integrations WHERE id=? AND revoked_at IS NULL
                 AND (expires_at IS NULL OR expires_at>NOW()) FOR UPDATE', [$id]
            )->fetch_assoc();
            if (!$row) throw new DomainException('La credencial no está vigente.');
            $secret = 'izzy_sec_'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $this->db->execute_query('UPDATE api_integrations SET secret_hash=? WHERE id=?', [hash('sha256',$secret),$id]);
            $this->db->execute_query('UPDATE api_integration_tokens SET revoked_at=NOW() WHERE integration_id=? AND revoked_at IS NULL', [$id]);
            $this->db->commit();
            return ['client_id'=>$row['client_id'],'client_secret'=>$secret];
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    public function revocar(int $id, ?int $clienteId = null, ?int $empresa = null): void
    {
        if ($id <= 0) throw new InvalidArgumentException('La integración seleccionada no es válida.');
        $tenantFilter = $clienteId !== null ? ' AND server_customers_id = ?'.self::tenantIntegrationFilter() : '';
        $stmt = $this->db->prepare('UPDATE api_integrations SET revoked_at = COALESCE(revoked_at, NOW()) WHERE id = ?'.$tenantFilter);
        if (!$stmt) throw new RuntimeException('No se pudo preparar la revocación.');
        if ($clienteId!==null) $stmt->bind_param('iii',$id,$clienteId,$empresa);
        else $stmt->bind_param('i', $id);
        $stmt->execute();
        $changed = $stmt->affected_rows;
        $stmt->close();
        if ($changed < 1) {
            $check = $this->db->prepare('SELECT id FROM api_integrations WHERE id = ?'.$tenantFilter.' LIMIT 1');
            if (!$check) throw new RuntimeException('No se pudo verificar la integración.');
            if ($clienteId!==null) $check->bind_param('iii',$id,$clienteId,$empresa);
            else $check->bind_param('i',$id);
            $check->execute();
            $exists = (bool)$check->get_result()->fetch_assoc(); $check->close();
            if (!$exists) throw new InvalidArgumentException('La integración ya no existe.');
        }
        $stmt=$this->db->prepare('UPDATE api_integration_tokens SET revoked_at=COALESCE(revoked_at,NOW()) WHERE integration_id=?');
        $stmt->bind_param('i',$id); $stmt->execute(); $stmt->close();
    }

    private static function tenantIntegrationFilter(): string
    {
        return ' AND EXISTS (SELECT 1 FROM api_business_bindings b WHERE b.integration_id=api_integrations.id
            AND b.server_customers_id=api_integrations.server_customers_id AND b.empresa_id=?)';
    }

    public function __destruct()
    {
        if (isset($this->db) && $this->db instanceof mysqli) $this->db->close();
    }
}
