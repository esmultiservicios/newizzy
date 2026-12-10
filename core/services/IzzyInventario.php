<?php

require_once __DIR__.'/IzzySuperiorPendiente.php';

final class IzzyInventario
{
    private const ESCALA = 1000000;

    public function __construct(private mysqli $db, private int $empresa)
    {
    }

    public static function unidades(mixed $valor): int
    {
        if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
            throw new DomainException('Cantidad inválida.');
        }
        if (is_float($valor)) {
            $valor = rtrim(rtrim(sprintf('%.6F', $valor), '0'), '.');
        }
        if (!preg_match('/^(-?)([0-9]{1,12})(?:\.([0-9]{1,6}))?$/D', (string)$valor, $partes)) {
            throw new DomainException('Usa cantidades con hasta seis decimales.');
        }
        $cantidad = (int)$partes[2] * self::ESCALA + (int)str_pad($partes[3] ?? '', 6, '0');
        return $partes[1] === '-' ? -$cantidad : $cantidad;
    }

    public static function decimal(int $cantidad): string
    {
        $magnitud = abs($cantidad);
        return ($cantidad < 0 ? '-' : '') . intdiv($magnitud, self::ESCALA) . '.'
            . str_pad((string)($magnitud % self::ESCALA), 6, '0', STR_PAD_LEFT);
    }

    public function bloquearProductos(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        if (!$ids) {
            throw new DomainException('Selecciona un producto.');
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $filas = $this->db->execute_query(
            "SELECT productos_id,nombre,almacen_id,medida_id,precio_compra,tipo_producto_id
             FROM productos WHERE empresa_id=? AND estado=1 AND productos_id IN ($marcas)
             ORDER BY productos_id FOR UPDATE",
            [$this->empresa, ...$ids]
        )->fetch_all(MYSQLI_ASSOC);
        if (count($filas) !== count($ids)) {
            throw new DomainException('Un producto no está activo o no pertenece a esta empresa.');
        }
        return array_column($filas, null, 'productos_id');
    }

    public function almacen(int $id): array
    {
        $fila = $this->db->execute_query(
            'SELECT nombre,facturar_cero FROM almacen WHERE almacen_id=? AND empresa_id=? AND estado=1',
            [$id, $this->empresa]
        )->fetch_assoc();
        if (!$fila) {
            throw new DomainException('El almacén no está activo o no pertenece a esta empresa.');
        }
        return $fila;
    }

    public function saldo(int $producto, int $almacen, bool $sinLote = false, bool $lecturaActual = false): int
    {
        $sql = 'SELECT COALESCE(SUM(cantidad_entrada-cantidad_salida),0) FROM movimientos
                WHERE empresa_id=? AND productos_id=? AND almacen_id=?';
        $valor = $this->db->execute_query($sql . ($sinLote ? ' AND lote_id=0' : '') . ($lecturaActual ? ' FOR UPDATE' : ''),
            [$this->empresa, $producto, $almacen])->fetch_row()[0];
        return self::unidades($valor);
    }

    public function saldoVendible(int $producto, int $almacen): int
    {
        $valor = $this->db->execute_query(
            "SELECT COALESCE(SUM(cantidad),0) FROM lotes
             WHERE empresa_id=? AND productos_id=? AND almacen_id=? AND estado='Activo' AND cantidad>0
               AND (fecha_vencimiento IS NULL OR fecha_vencimiento>=CURDATE())",
            [$this->empresa, $producto, $almacen]
        )->fetch_row()[0];
        return $this->saldo($producto, $almacen, true) + self::unidades($valor);
    }

    /** Ejecutar dentro de la transacción que bloqueó el producto. */
    public function retirar(
        int $producto, int $almacen, int $cantidad, string $documento, string $comentario,
        int $cliente = 0, bool $admitirNegativo = false, array $origen = [], ?int $loteProducido = null
    ): array {
        IzzySuperiorPendiente::validar($this->db, $this->empresa, [$producto]);
        if ($cantidad <= 0) {
            throw new DomainException('La cantidad debe ser mayor a cero.');
        }

        $sinLote = $this->saldo($producto, $almacen, true, true);
        $lotes = $this->db->execute_query(
            "SELECT lote_id,numero_lote,cantidad,fecha_vencimiento FROM lotes
             WHERE empresa_id=? AND productos_id=? AND almacen_id=? AND estado='Activo' AND cantidad>0
               AND (fecha_vencimiento IS NULL OR fecha_vencimiento>=CURDATE())"
             . ($loteProducido === null ? '' : ' AND lote_id=?')
             . ' ORDER BY fecha_vencimiento IS NULL,fecha_vencimiento,fecha_ingreso,lote_id FOR UPDATE',
            $loteProducido === null ? [$this->empresa, $producto, $almacen]
                : [$this->empresa, $producto, $almacen, $loteProducido]
        )->fetch_all(MYSQLI_ASSOC);

        $disponible = $loteProducido === null ? $sinLote : 0;
        foreach ($lotes as $lote) {
            $disponible += self::unidades($lote['cantidad']);
        }
        if (!$admitirNegativo && $cantidad > $disponible) {
            throw new DomainException('Existencia vendible insuficiente. Disponible: ' . self::decimal(max(0, $disponible)) . '.');
        }

        $saldo = $this->saldo($producto, $almacen, false, true);
        $restante = $cantidad;
        $detalle = [];
        foreach ($lotes as $lote) {
            if ($restante === 0) break;
            $existencia = self::unidades($lote['cantidad']);
            $utilizado = min($existencia, $restante);
            $final = $existencia - $utilizado;
            $loteId = (int)$lote['lote_id'];
            $this->db->execute_query('UPDATE lotes SET cantidad=?,estado=? WHERE lote_id=?',
                [self::decimal($final), $final === 0 ? 'Inactivo' : 'Activo', $loteId]);
            $saldo -= $utilizado;
            $restante -= $utilizado;
            $this->movimiento($producto, $almacen, $loteId, 0, $utilizado, $saldo, $cliente, $documento, $comentario, $origen);
            $detalle[] = ['lote_id'=>$loteId, 'numero_lote'=>$lote['numero_lote'], 'vencimiento'=>$lote['fecha_vencimiento'],
                'usado'=>(float)self::decimal($utilizado), 'unidades'=>$utilizado,
                'almacen_id'=>$almacen, 'saldo_final'=>(float)self::decimal($saldo)];
        }
        if ($restante > 0) {
            $saldo -= $restante;
            $this->movimiento($producto, $almacen, 0, 0, $restante, $saldo, $cliente, $documento, $comentario, $origen);
            $detalle[] = ['lote_id'=>0, 'numero_lote'=>'', 'vencimiento'=>null, 'usado'=>(float)self::decimal($restante),
                'unidades'=>$restante, 'almacen_id'=>$almacen, 'saldo_final'=>(float)self::decimal($saldo)];
        }
        return ['detalle'=>$detalle, 'saldo_final'=>(float)self::decimal($saldo)];
    }

    /** Ejecutar dentro de la transacción que bloqueó el producto. */
    public function ingresar(
        int $producto, int $almacen, int $cantidad, string $documento, string $comentario,
        ?string $numeroLote = null, ?string $vencimiento = null, array $origen = [],
        int $proveedor = 0, bool $acumularPorVencimiento = false
    ): array {
        IzzySuperiorPendiente::validar($this->db, $this->empresa, [$producto]);
        if ($cantidad <= 0) {
            throw new DomainException('La cantidad debe ser mayor a cero.');
        }

        $lote = 0;
        if ($acumularPorVencimiento && $vencimiento !== null) {
            $existente = $this->db->execute_query(
                "SELECT lote_id FROM lotes WHERE empresa_id=? AND almacen_id=? AND productos_id=?
                 AND fecha_vencimiento=? AND estado='Activo' ORDER BY lote_id LIMIT 1 FOR UPDATE",
                [$this->empresa,$almacen,$producto,$vencimiento]
            )->fetch_assoc();
            $lote = (int)($existente['lote_id'] ?? 0);
        }
        if ($lote > 0) {
            $this->db->execute_query('UPDATE lotes SET cantidad=cantidad+? WHERE lote_id=?',
                [self::decimal($cantidad),$lote]);
        } elseif ($numeroLote !== null) {
            $this->db->execute_query(
                "INSERT INTO lotes (numero_lote,productos_id,cantidad,fecha_vencimiento,fecha_ingreso,almacen_id,empresa_id,estado)
                 VALUES (?,?,?,?,NOW(),?,?,'Activo')",
                [$numeroLote, $producto, self::decimal($cantidad), $vencimiento, $almacen, $this->empresa]
            );
            $lote = (int)$this->db->insert_id;
        }

        $saldo = $this->saldo($producto, $almacen, false, true) + $cantidad;
        $movimiento = $this->movimiento($producto, $almacen, $lote, $cantidad, 0, $saldo, $proveedor, $documento, $comentario, $origen);
        return ['movimiento_id'=>$movimiento, 'lote_id'=>$lote, 'saldo'=>(float)self::decimal($saldo)];
    }

    /** Baja administrativa de una réplica ya identificada, bajo la misma transacción de conciliación. */
    public function retirarReplicaConciliada(int $producto, int $almacen, int $lote, int $cantidad, string $firma, string $costo): int
    {
        IzzySuperiorPendiente::validar($this->db, $this->empresa, [$producto]);
        $actual = $this->db->execute_query(
            'SELECT COALESCE(SUM(cantidad_entrada-cantidad_salida),0) FROM movimientos
             WHERE empresa_id=? AND productos_id=? AND almacen_id=? AND lote_id=? FOR UPDATE',
            [$this->empresa,$producto,$almacen,$lote]
        )->fetch_row()[0];
        if ($cantidad <= 0 || self::unidades($actual) !== $cantidad) {
            throw new DomainException('Cambió el saldo de la réplica.');
        }
        if ($lote > 0) {
            $this->db->execute_query(
                "UPDATE lotes SET cantidad=0,estado='Inactivo' WHERE empresa_id=? AND productos_id=? AND almacen_id=? AND lote_id=? AND cantidad=?",
                [$this->empresa,$producto,$almacen,$lote,self::decimal($cantidad)]
            );
            if ($this->db->affected_rows !== 1) throw new DomainException('Cambió la cantidad del lote replicado.');
        }
        return $this->movimiento($producto,$almacen,$lote,0,$cantidad,$this->saldo($producto,$almacen,false,true)-$cantidad,0,
            'Conciliación '.substr($firma,0,18),'Baja de saldo replicado de Producto Superior',
            ['evento'=>'conciliacion_superior','costo_unitario'=>$costo]);
    }

    private function movimiento(
        int $producto, int $almacen, int $lote, int $entrada, int $salida, int $saldo, int $cliente,
        string $documento, string $comentario, array $origen
    ): int {
        $this->db->execute_query(
            'INSERT INTO movimientos (productos_id,documento,cantidad_entrada,cantidad_salida,saldo,empresa_id,
                 fecha_registro,clientes_id,comentario,almacen_id,lote_id)
             VALUES (?,?,?,?,?,?,NOW(),?,?,?,?)',
            [$producto, $documento, self::decimal($entrada), self::decimal($salida), self::decimal($saldo),
                $this->empresa, $cliente, $comentario, $almacen, $lote]
        );
        $id = (int)$this->db->insert_id;
        if ($origen) {
            $produccion = $lote > 0 && $salida > 0 ? $this->db->execute_query(
                'SELECT produccion_id,costo/NULLIF(cantidad,0) AS costo_unitario
                 FROM pos_produccion WHERE empresa_id=? AND lote_id=? LIMIT 1',
                [$this->empresa,$lote]
            )->fetch_assoc() : null;
            $this->db->execute_query(
                'INSERT INTO inventario_traza_comercial
                 (movimiento_id,empresa_id,factura_id,detalle_id,produccion_id,linea,evento,producto_id,almacen_id,lote_id,costo_unitario)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [$id,$this->empresa,$origen['factura_id'] ?? null,$origen['detalle_id'] ?? null,
                    $origen['produccion_id'] ?? $produccion['produccion_id'] ?? null,$origen['linea'] ?? null,
                    $origen['evento'],$producto,$almacen,$lote,$produccion['costo_unitario'] ?? $origen['costo_unitario']]
            );
        }
        return $id;
    }
}

