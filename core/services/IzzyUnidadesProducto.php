<?php
declare(strict_types=1);

require_once __DIR__.'/IzzyInventario.php';

final class IzzyUnidadesProducto
{
    public function __construct(private mysqli $db, private int $empresa)
    {
    }

    public function catalogo(?int $producto = null): array
    {
        try {
            $filas = $this->db->execute_query(
                'SELECT u.productos_id, u.medida_id, m.nombre, u.factor
                 FROM producto_unidades u
                 JOIN productos p ON p.empresa_id=u.empresa_id AND p.productos_id=u.productos_id
                 JOIN medida m ON m.medida_id=u.medida_id AND m.estado=1
                 WHERE u.empresa_id=? AND u.medida_id<>p.medida_id'
                 .($producto === null ? '' : ' AND u.productos_id=?').' ORDER BY u.medida_id',
                $producto === null ? [$this->empresa] : [$this->empresa, $producto]
            )->fetch_all(MYSQLI_ASSOC);
        } catch (mysqli_sql_exception $error) {
            if ((int)$error->getCode() === 1146) return [];
            throw $error;
        }
        $porProducto = [];
        foreach ($filas as $fila) {
            $porProducto[(int)$fila['productos_id']][] = $fila;
        }
        return $porProducto;
    }

    public function guardar(int $producto, array $equivalencias): void
    {
        try {
            $existentes = $this->db->execute_query(
                'SELECT medida_id FROM producto_unidades WHERE empresa_id=? AND productos_id=? FOR UPDATE',
                [$this->empresa, $producto]
            )->fetch_all(MYSQLI_ASSOC);
        } catch (mysqli_sql_exception $error) {
            if ((int)$error->getCode() !== 1146) throw $error;
            if (!$equivalencias) return;
            throw new DomainException('Aplica la actualización producto-unidades para guardar las equivalencias.');
        }

        $ficha = $this->db->execute_query(
            'SELECT medida_id,tipo_producto_id FROM productos WHERE empresa_id=? AND productos_id=?',
            [$this->empresa, $producto]
        )->fetch_assoc();
        if (!$ficha) throw new DomainException('El producto no pertenece a esta empresa.');
        if ($equivalencias) {
            if ((int)$ficha['tipo_producto_id'] === 2 || !(int)$ficha['medida_id']) {
                throw new DomainException('Selecciona un producto inventariable y su unidad base.');
            }

        }

        foreach ($equivalencias as $medida => $factor) {
            $valida = $this->db->execute_query(
                'SELECT 1 FROM medida WHERE medida_id=? AND estado=1 AND CHAR_LENGTH(nombre)<=12',
                [$medida]
            )->fetch_row();
            if (!$valida || (int)$ficha['medida_id'] === $medida) {
                throw new DomainException('Selecciona una unidad de compra activa y diferente de la unidad base.');
            }
            $this->db->execute_query(
                'INSERT INTO producto_unidades (empresa_id,productos_id,medida_id,factor) VALUES (?,?,?,?)
                 ON DUPLICATE KEY UPDATE factor=?',
                [$this->empresa, $producto, $medida, $factor, $factor]
            );
        }
        foreach ($existentes as $fila) {
            if (isset($equivalencias[$fila['medida_id']])) continue;
            $this->db->execute_query(
                'DELETE FROM producto_unidades WHERE empresa_id=? AND productos_id=? AND medida_id=?',
                [$this->empresa, $producto, $fila['medida_id']]
            );
        }
    }

    public static function validar(mixed $json): array
    {
        if (!is_string($json) || strlen($json) > 4096) {
            throw new DomainException('Las equivalencias de unidades no son válidas.');
        }
        $lista = json_decode($json, true);
        if (!is_array($lista) || !array_is_list($lista) || count($lista) > 20) {
            throw new DomainException('Configura hasta 20 equivalencias por producto.');
        }
        $equivalencias = [];
        foreach ($lista as $fila) {
            $medida = filter_var($fila['medida_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $factor = IzzyInventario::unidades($fila['factor'] ?? null);
            if (!$medida || isset($equivalencias[$medida]) || $factor <= 0) {
                throw new DomainException('Cada unidad requiere un factor positivo y una sola equivalencia.');
            }
            $equivalencias[$medida] = IzzyInventario::decimal($factor);
        }
        return $equivalencias;
    }

    public function convertirComponente(int $producto, int $cantidad, string $origen, string $base): int
    {
        $origen = trim($origen);
        if ($origen === '' || strcasecmp($origen, trim($base)) === 0) return $cantidad;

        $alias = array_values(array_filter($this->catalogo($producto)[$producto] ?? [],
            static fn(array $unidad): bool => strcasecmp(trim($unidad['nombre']), $origen) === 0));
        if (count($alias) > 1) throw new DomainException('La unidad tiene más de una equivalencia con el mismo nombre.');
        if ($alias) return self::convertir($cantidad, IzzyInventario::unidades($alias[0]['factor']));

        require_once __DIR__.'/IzzyRecetas.php';
        return IzzyRecetas::convertir($cantidad, 1, 2, [1=>$origen,2=>$base]);
    }

    public static function convertir(int $cantidad, int $factor): int
    {
        $escala = 1_000_000;
        $maximo = 999_999_999_999_999_999;
        if ($cantidad <= 0 || $factor <= 0) throw new DomainException('La cantidad y el factor deben ser positivos.');
        $entero = intdiv($cantidad, $escala);
        $resto = $cantidad % $escala;
        $fraccion = $resto * intdiv($factor, $escala)
            + intdiv($resto * ($factor % $escala) + intdiv($escala, 2), $escala);
        if ($fraccion > $maximo || $entero > intdiv($maximo - $fraccion, $factor)) {
            throw new DomainException('La cantidad convertida excede la precisión admitida.');
        }
        $resultado = $entero * $factor + $fraccion;
        if (!$resultado) throw new DomainException('La equivalencia genera menos de una millonésima de la unidad base.');
        return $resultado;
    }
}
