<?php
declare(strict_types=1);

/** Clientes y proveedores históricos carecen de dueño explícito en el catálogo. */
final class IzzyApiPartyScope
{
    public static function empresa(mysqli $db, array $identity): int
    {
        $company = (int)($identity['empresa_id'] ?? 0);
        if ($company <= 0 || !$db->execute_query('SELECT 1 FROM empresa WHERE empresa_id=? AND estado=1', [$company])->fetch_row()) {
            throw new DomainException('Empresa no autorizada.');
        }
        return $company;
    }

    public static function condition(): string
    {
        return 'api_empresa_id=?';
    }

    public static function consultar(mysqli $db, string $module, int $company, int $id, int $page, int $limit): array
    {
        if (!in_array($module, ['clientes', 'proveedores'], true)) throw new InvalidArgumentException('Catálogo no reconocido.');
        $key = $module.'_id';
        $page = max(1, $page);
        $limit = max(1, min(100, $limit));
        $offset = ($page-1)*$limit;
        if ($offset > 1000000) throw new InvalidArgumentException('Página fuera de rango.');
        $args = [$company];
        $where = self::condition();
        if ($id > 0) {
            $where .= " AND $key=?";
            $args[] = $id;
        }
        $args[] = $id > 0 ? 1 : $limit;
        $args[] = $id > 0 ? 0 : $offset;
        $rows = $db->execute_query(
            "SELECT $key,nombre,rtn,telefono,correo,localidad,estado,fecha_registro FROM $module
             WHERE $where ORDER BY $key DESC LIMIT ? OFFSET ?", $args
        )->fetch_all(MYSQLI_ASSOC);
        if ($id > 0 && !$rows) throw new OutOfBoundsException('Registro no encontrado en esta empresa.');
        return ['registros'=>$rows,'pagina'=>$page,'limite'=>$limit,
            'siguiente_pagina'=>$id===0 && count($rows)===$limit ? $page+1 : null];
    }
}
