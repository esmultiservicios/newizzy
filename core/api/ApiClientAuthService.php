<?php
/** Emisión de tokens OAuth client_credentials para integraciones de servidor. */
declare(strict_types=1);

final class IzzyApiClientAuthService
{
    private mysqli $db;

    public function __construct()
    {
        $peticionAjax = true;
        require_once dirname(__DIR__) . '/configGenerales.php';
        require_once dirname(__DIR__) . '/mainModel.php';
        $this->db = (new mainModel())->connectionDBLocal(DB_MAIN);
    }

    public function emitirToken(string $clientId, string $secret): array
    {
        if (!preg_match('/^izzy_cli_[a-f0-9]{24}$/D',$clientId) || !preg_match('/^izzy_sec_[A-Za-z0-9_-]{43}$/D',$secret)) throw new DomainException('Credenciales inválidas.');
        $this->db->begin_transaction();
        try {
            $integration = $this->db->execute_query(
                'SELECT i.id,i.scopes,i.server_customers_id,s.db,s.sistema_id,b.empresa_id,b.db_registrada
                 FROM api_integrations i
                 JOIN api_empresa_autorizacion a ON a.server_customers_id=i.server_customers_id AND a.habilitada=1
                 JOIN server_customers s ON s.server_customers_id=i.server_customers_id AND s.estado=1
                 LEFT JOIN api_business_bindings b ON b.integration_id=i.id AND b.server_customers_id=i.server_customers_id
                 WHERE i.client_id=? AND i.secret_hash=? AND i.revoked_at IS NULL
                   AND (i.expires_at IS NULL OR i.expires_at>NOW()) FOR UPDATE', [$clientId,hash('sha256',$secret)]
            )->fetch_assoc();
            if (!$integration || !preg_match('/^[a-zA-Z0-9_]+$/D',(string)$integration['db'])) {
                throw new DomainException('Integración no autorizada.');
            }
            $this->verificarVinculo($integration);
            $token='izzya_'.bin2hex(random_bytes(32));
            $scopes=(string)$integration['scopes'];
            $this->db->execute_query(
                'INSERT INTO api_integration_tokens (token_hash,integration_id,scopes,expires_at)
                 VALUES (?,?,?,DATE_ADD(NOW(),INTERVAL 60 MINUTE))',
                [hash('sha256',$token),(int)$integration['id'],$scopes]
            );
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
        return ['access_token'=>$token,'token_type'=>'Bearer','expires_in'=>3600,'scope'=>$scopes];
    }

    public function autenticarToken(string $token,string $scope): array
    {
        if (!preg_match('/^izzya_[a-f0-9]{64}$/D',$token)) throw new DomainException('Token inválido.');
        $hash=hash('sha256',$token);
        $stmt=$this->db->prepare('SELECT i.server_customers_id,s.db,s.sistema_id,s.planes_id,b.empresa_id,b.db_registrada,i.scopes,t.scopes AS issued_scopes FROM api_integration_tokens t INNER JOIN api_integrations i ON i.id=t.integration_id INNER JOIN api_empresa_autorizacion a ON a.server_customers_id=i.server_customers_id AND a.habilitada=1 INNER JOIN server_customers s ON s.server_customers_id=i.server_customers_id AND s.estado=1 LEFT JOIN api_business_bindings b ON b.integration_id=i.id AND b.server_customers_id=i.server_customers_id WHERE t.token_hash=? AND t.revoked_at IS NULL AND t.expires_at>NOW() AND i.revoked_at IS NULL AND (i.expires_at IS NULL OR i.expires_at>NOW()) LIMIT 1');
        $stmt->bind_param('s',$hash);$stmt->execute();$row=$stmt->get_result()->fetch_assoc();$stmt->close();
        if (!$row || !preg_match('/^[a-zA-Z0-9_]+$/D',(string)$row['db'])) throw new DomainException('Token no autorizado.');
        $company=$this->verificarVinculo($row);
        $current = preg_split('/\s+/', trim((string)$row['scopes']), -1, PREG_SPLIT_NO_EMPTY);
        $issued = preg_split('/\s+/', trim((string)$row['issued_scopes']), -1, PREG_SPLIT_NO_EMPTY);
        $effective = array_intersect($issued, $current);
        if (!$effective || ($scope !== '' && !in_array($scope, $effective, true))) {
            throw new DomainException('Alcance no autorizado.');
        }
        return ['server_customers_id'=>(int)$row['server_customers_id'],'db_cliente'=>(string)$row['db'],'scopes'=>implode(' ', $effective),'empresa_id'=>$company,'planes_id'=>(int)$row['planes_id']];
    }

    private function verificarVinculo(array $row): ?int
    {
        require_once __DIR__.'/ApiServiceBillingConfig.php';
        require_once __DIR__.'/ApiBusinessBinding.php';
        $scopes = preg_split('/\s+/', trim((string)$row['scopes']), -1, PREG_SPLIT_NO_EMPTY);
        $billing = array_intersect($scopes, array_keys(IzzyApiServiceBillingConfig::SCOPES));
        if ($billing) {
            if (count($scopes) !== 1) throw new DomainException('Integración no autorizada.');
            // Facturación de servicios resuelve su emisor, cliente y producto en DB_MAIN.
            return null;
        }
        $company = (int)($row['empresa_id'] ?? 0);
        if ((int)$row['sistema_id'] !== 1 || !$scopes || $company <= 0 || $row['db_registrada'] !== $row['db']) {
            throw new DomainException('Integración pendiente de conciliación de empresa.');
        }
        return IzzyApiBusinessBinding::empresa($row['db'], (int)$row['server_customers_id'], $company);
    }

    public function __destruct()
    {
        if (isset($this->db) && $this->db instanceof mysqli) $this->db->close();
    }
}
