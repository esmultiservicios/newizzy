<?php
declare(strict_types=1);

final class IzzyApiBusinessBinding
{
    /** La pertenencia se acredita con una cuenta activa del cliente en la empresa registrada. */
    public static function empresa(string $database, int $customer, int $requested = 0): int
    {
        if ($customer <= 0 || $database === DB_MAIN || !preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $database)) {
            throw new DomainException('Vínculo de empresa no autorizado.');
        }
        $db = (new mainModel())->connectionDBLocal($database);
        try {
            if ($requested === 0) {
                $companies = $db->query('SELECT empresa_id FROM empresa ORDER BY empresa_id LIMIT 2')->fetch_all(MYSQLI_ASSOC);
                if (count($companies) !== 1) throw new DomainException('La base requiere conciliación explícita de empresa.');
                $requested = (int)$companies[0]['empresa_id'];
            }
            $row = $db->execute_query(
                'SELECT 1 FROM empresa e WHERE e.empresa_id=? AND e.estado=1
                 AND EXISTS (SELECT 1 FROM users u WHERE u.empresa_id=e.empresa_id AND u.estado=1 AND u.server_customers_id=?)
                 AND NOT EXISTS (SELECT 1 FROM users u WHERE u.empresa_id=e.empresa_id AND u.estado=1
                                 AND u.server_customers_id>0 AND u.server_customers_id<>?)',
                [$requested, $customer, $customer]
            )->fetch_row();
            if (!$row || $requested <= 0) throw new DomainException('No hay una cuenta activa que vincule al cliente con esa empresa.');
            return $requested;
        } finally {
            $db->close();
        }
    }
}
