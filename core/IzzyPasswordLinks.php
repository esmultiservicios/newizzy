<?php
require_once __DIR__.'/mainModel.php';
require_once __DIR__.'/IzzyTwoFactor.php';
require_once __DIR__.'/correo/emailTemplates.php';

/** Los enlaces se verifican en DB_MAIN. El validador nunca se guarda en la cola. */
final class IzzyPasswordLinks
{
    public function __construct(private mysqli $main) {}

    private function validator(string $selector): string
    {
        return hash_hmac('sha256', $selector, (IzzyCrypto::signingKey('password-link') ?? hash_hkdf('sha256', SECRET_KEY, 32, 'IZZY enlaces de contraseña')));
    }

    public function account(string $email, int $customer = 0): ?array
    {
        $sql = "SELECT u.users_id, u.email, u.password, u.server_customers_id,
                COALESCE(NULLIF(c.nombre,''),u.username) name, sc.db, sc.db_imported, sc.estado customer_active
                FROM users u LEFT JOIN colaboradores c ON c.colaboradores_id=u.colaboradores_id
                LEFT JOIN server_customers sc ON sc.server_customers_id=u.server_customers_id
                WHERE BINARY u.email=? AND u.estado=1";
        $stmt = $this->main->prepare($sql.($customer > 0 ? ' AND u.server_customers_id=?' : '').' LIMIT 2');
        if ($customer > 0) $stmt->bind_param('si', $email, $customer);
        else $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $account = $result->num_rows === 1 ? $result->fetch_assoc() : null;
        $stmt->close();
        return $account && (empty($account['db']) || ((int)$account['db_imported'] === 1 && (int)$account['customer_active'] === 1))
            ? $account : null;
    }

    public function issue(array $account, string $purpose, string $origin): ?string
    {
        $initial = $purpose === 'initial';
        $user = (int)$account['users_id'];
        $selector = $initial
            ? substr(hash_hmac('sha256', 'initial:'.$account['server_customers_id'].':'.$user, IzzyCrypto::signingKey('initial-selector') ?? SECRET_KEY), 0, 32)
            : bin2hex(random_bytes(16));
        $validator = $this->validator($selector);
        $digest = hash('sha256', $validator);
        $revision = hash('sha256', $account['password']);
        $ttl = $initial ? 2880 : 30;

        $this->main->begin_transaction();
        try {
            $lock = $this->main->prepare('SELECT password FROM users WHERE users_id=? AND estado=1 FOR UPDATE');
            $lock->bind_param('i', $user);
            $lock->execute();
            $current = $lock->get_result()->fetch_assoc();
            $lock->close();
            if (!$current || !hash_equals($revision, hash('sha256', $current['password']))) return null;

            if (!$initial) {
                $stmt = $this->main->prepare("SELECT 1 FROM izzy_password_links WHERE users_id=? AND purpose='recovery'
                    AND created_at > NOW()-INTERVAL 10 MINUTE LIMIT 1");
                $stmt->bind_param('i', $user);
                $stmt->execute();
                $recent = $stmt->get_result()->num_rows > 0;
                $stmt->close();
                if ($recent) return null;
            }
            $stmt = $this->main->prepare('INSERT INTO izzy_password_links
                (selector,token_hash,password_revision,users_id,purpose,expires_at) VALUES (?,?,?,?,?,NOW()+INTERVAL ? MINUTE)
                ON DUPLICATE KEY UPDATE selector=VALUES(selector)');
            $stmt->bind_param('sssisi', $selector, $digest, $revision, $user, $purpose, $ttl);
            $stmt->execute();
            $stmt->close();
            $this->main->commit();
        } finally {
            $this->main->rollback();
        }
        return $origin.'/core/establecerContrasena.php#'.$selector.'.'.$validator;
    }

    public function consume(string $token, string $password): bool
    {
        if (!preg_match('/^([a-f0-9]{32})\.([a-f0-9]{64})$/D', $token, $parts)) return false;

        $stmt = $this->main->prepare('SELECT users_id FROM izzy_password_links WHERE selector=?');
        $stmt->bind_param('s', $parts[1]);
        $stmt->execute();
        $user = (int)($stmt->get_result()->fetch_row()[0] ?? 0);
        $stmt->close();
        if (!$user) return false;

        $this->main->begin_transaction();
        try {
            $stmt = $this->main->prepare("SELECT u.email,u.password,u.empresa_id,u.server_customers_id,sc.db,sc.db_imported,sc.estado customer_active
                FROM users u LEFT JOIN server_customers sc ON sc.server_customers_id=u.server_customers_id
                WHERE u.users_id=? AND u.estado=1 FOR UPDATE");
            $stmt->bind_param('i', $user);
            $stmt->execute();
            $account = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $stmt = $this->main->prepare('SELECT token_hash,password_revision FROM izzy_password_links
                WHERE selector=? AND users_id=? AND used_at IS NULL AND expires_at>NOW() FOR UPDATE');
            $stmt->bind_param('si', $parts[1], $user);
            $stmt->execute();
            $link = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$account || !$link || !hash_equals($link['token_hash'], hash('sha256', $parts[2]))
                || !hash_equals($link['password_revision'], hash('sha256', $account['password']))) return false;

            $encrypted = IzzyPassword::encode($password, $account['password']);
            $tenant = $account['db'] ?: DB_MAIN;
            $tenantUser = $user;
            $company = (int)$account['empresa_id'];
            if ($tenant !== DB_MAIN) {
                if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $tenant) || (int)$account['db_imported'] !== 1 || (int)$account['customer_active'] !== 1) return false;
                $stmt = $this->main->prepare("SELECT users_id,empresa_id FROM `$tenant`.users
                    WHERE BINARY email=? AND server_customers_id=? AND estado=1 LIMIT 2 FOR UPDATE");
                $stmt->bind_param('si', $account['email'], $account['server_customers_id']);
                $stmt->execute();
                $target = $stmt->get_result();
                $identity = $target->num_rows === 1 ? $target->fetch_row() : null;
                $tenantUser = (int)($identity[0] ?? 0);
                $company = (int)($identity[1] ?? 0);
                $stmt->close();
                if (!$tenantUser) return false;
                $stmt = $this->main->prepare("UPDATE `$tenant`.users SET password=? WHERE users_id=?");
                $stmt->bind_param('si', $encrypted, $tenantUser);
                $stmt->execute();
                $stmt->close();
            }
            $stmt = $this->main->prepare('UPDATE users SET password=? WHERE users_id=?');
            $stmt->bind_param('si', $encrypted, $user);
            $stmt->execute();
            $stmt->close();
            $stmt = $this->main->prepare('UPDATE izzy_password_links SET used_at=NOW() WHERE users_id=? AND used_at IS NULL');
            $stmt->bind_param('i', $user);
            $stmt->execute();
            $stmt->close();
            IzzyTwoFactor::revokeMobile($this->main, $tenant, $tenantUser);
            IzzyWebRegistry::revoke($this->main, $tenant, $tenantUser, $company, 'all');
            IzzySecurityEvents::add($this->main, $tenant, $tenantUser, 'password_recovered');
            $this->main->commit();
            return true;
        } finally {
            $this->main->rollback();
        }
    }
}
