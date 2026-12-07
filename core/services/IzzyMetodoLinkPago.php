<?php
declare(strict_types=1);

final class IzzyMetodoLinkPago
{
    public static function activo(mysqli $db): int
    {
        $filas = $db->query(
            "SELECT tp.tipo_pago_id FROM tipo_pago tp JOIN cuentas c ON c.cuentas_id=tp.cuentas_id
             WHERE LOWER(TRIM(tp.nombre))='link de pago' AND tp.estado=1 AND c.estado=1 LIMIT 2"
        )->fetch_all(MYSQLI_ASSOC);
        return count($filas) === 1 ? (int)$filas[0]['tipo_pago_id'] : 0;
    }

    public static function referencia(mixed $valor): string
    {
        $referencia = is_string($valor) ? trim($valor) : '';
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9 ._:\/-]{2,49}\z/',$referencia)) {
            throw new DomainException('Indica la referencia de un Link de pago ya confirmado por tu proveedor.');
        }
        return $referencia;
    }
}
