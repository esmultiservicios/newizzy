<?php
declare(strict_types=1);

final class IzzyTasasFiscales
{
    public static function catalogo(mysqli $conexion): array
    {
        return $conexion->query(
            'SELECT i.isv_id, i.valor, i.activar, t.nombre FROM isv i
             JOIN isv_tipo t USING (isv_tipo_id) WHERE i.isv_id IN (1,2,3,4) ORDER BY i.isv_id'
        )->fetch_all(MYSQLI_ASSOC);
    }

    public static function ventas(mysqli $conexion, bool $valoresRegistrados = false): array
    {
        $tasas = [1=>0.0, 2=>0.0];
        $condicion = $valoresRegistrados ? 'valor>0' : 'activar=1';
        $filas = $conexion->query("SELECT isv_id, valor FROM isv WHERE isv_id IN (1,2) AND $condicion");
        while ($fila = $filas->fetch_assoc()) {
            $tasas[(int)$fila['isv_id']] = (float)$fila['valor'];
        }
        return $tasas;
    }
}
