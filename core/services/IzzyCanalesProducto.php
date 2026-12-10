<?php
declare(strict_types=1);

final class IzzyCanalesProducto
{
    public static function filtro(mysqli $conexion, string $canal, string $legado = '1'): string
    {
        if (!in_array($canal, ['empresarial','pos','qr'], true) || !in_array($legado, ['1','p.restaurante'], true)) {
            throw new InvalidArgumentException('Canal comercial inválido.');
        }
        $esquema = $conexion->query("SHOW TABLES LIKE 'producto_config_comercial'");
        if (!$esquema->num_rows) return "$legado=1";
        return "COALESCE((SELECT pc.$canal FROM producto_config_comercial pc
                           WHERE pc.empresa_id=p.empresa_id AND pc.productos_id=p.productos_id),$legado)=1";
    }

    public static function validar(mysqli $conexion, int $empresa, int $producto, string $canal): void
    {
        $filtro = self::filtro($conexion, $canal);
        $existe = $conexion->execute_query(
            "SELECT 1 FROM productos p WHERE p.empresa_id=? AND p.productos_id=? AND p.estado=1 AND $filtro",
            [$empresa,$producto]
        )->fetch_row();
        if (!$existe) throw new DomainException('El producto no está disponible en este canal de venta.');
    }
}
