<?php
declare(strict_types=1);

final class IzzySuperiorPendiente
{
    public const MENSAJE = 'El producto tiene inventario heredado pendiente de conciliación administrativa.';

    public static function validar(mysqli $db, int $empresa, array $productos): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productos))));
        if (!$ids) return;
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $pendiente = $db->execute_query(
            "SELECT 1 FROM productos p
             WHERE p.empresa_id=? AND p.productos_id IN ($marcas)
               AND (p.id_producto_superior<>0 OR EXISTS (
                 SELECT 1 FROM productos h WHERE h.id_producto_superior=p.productos_id
               )) LIMIT 1",
            [$empresa, ...$ids]
        )->fetch_row();
        if ($pendiente) throw new DomainException(self::MENSAJE);
    }
}
