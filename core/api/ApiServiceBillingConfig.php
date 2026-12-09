<?php
declare(strict_types=1);

final class IzzyApiServiceBillingConfig
{
    public const SCOPES = [
        'facturacion-cami:read' => 'cami',
        'facturacion-zynko:read' => 'zynko',
    ];

    private array $accounts = [];

    public function __construct()
    {
        $accounts = json_decode(izzyEnv('IZZY_SERVICE_BILLING_ACCOUNTS', '{}'), false, 16, JSON_THROW_ON_ERROR);
        if (!is_object($accounts)) {
            throw new RuntimeException('Configuración inválida de facturación de servicios.');
        }
        $mapping = [];
        $owners = [];
        foreach ((array)$accounts as $tenant => $entry) {
            if (!is_int($tenant) || $tenant < 1 || $tenant > 2147483647) {
                throw new RuntimeException('Identificador inválido de vínculo de facturación.');
            }
            $account = $this->parseAccount($entry);
            $key = $account['empresa_id'].':'.$account['clientes_id'];
            if (isset($mapping[$key]) && $mapping[$key] != $account['productos']) {
                throw new RuntimeException('Atribuciones incompatibles para una misma cuenta de facturación.');
            }
            $mapping[$key] = $account['productos'];
            foreach ($account['consumidores'] as $product) {
                if (isset($owners[$key][$product])) {
                    throw new RuntimeException('Dos vínculos reclaman el mismo producto de una cuenta de facturación.');
                }
                $owners[$key][$product] = $tenant;
            }
            $this->accounts[$tenant] = $account;
        }
    }

    public function account(int $tenant): ?array
    {
        return $this->accounts[$tenant] ?? null;
    }

    private function parseAccount(mixed $entry): array
    {
        if (!is_object($entry) || !is_int($entry->clientes_id ?? null) || $entry->clientes_id < 1
            || !is_int($entry->empresa_id ?? null) || $entry->empresa_id < 1
            || !is_array($entry->consumidores ?? null) || !$entry->consumidores
            || !is_object($entry->productos ?? null)) {
            throw new RuntimeException('Vínculo inválido de facturación de servicios.');
        }
        foreach ($entry->consumidores as $consumer) {
            if (!is_string($consumer) || !in_array($consumer, self::SCOPES, true)) {
                throw new RuntimeException('Consumidor inválido de facturación de servicios.');
            }
        }
        $products = (array)$entry->productos;
        foreach ($products as $id => $product) {
            if (!is_int($id) || $id < 1 || $id > 2147483647
                || !is_string($product) || !in_array($product, self::SCOPES, true)) {
                throw new RuntimeException('Atribución inválida de facturación de servicios.');
            }
        }
        return [
            'clientes_id' => $entry->clientes_id,
            'empresa_id' => $entry->empresa_id,
            'consumidores' => array_values(array_unique($entry->consumidores)),
            'productos' => $products,
        ];
    }

    public function scopes(int $tenant): array
    {
        $account = $this->account($tenant);
        return array_keys(array_intersect(self::SCOPES, $account['consumidores'] ?? []));
    }
}
