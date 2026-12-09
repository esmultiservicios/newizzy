<?php
declare(strict_types=1);

require_once __DIR__.'/IzzyCombosVenta.php';

/** Resolución de recetas para una línea ya persistida dentro de la transacción fiscal. */
final class IzzyVentaInventario
{
    public function __construct(private mysqli $db, private int $empresa, private int $usuario)
    {
    }

    public function consumirReceta(int $producto, mixed $cantidad, int $almacen, int $cliente, array $origen): bool
    {
        $recetas = new IzzyRecetas($this->db,$this->empresa,$this->usuario);
        $receta = $recetas->vigente($producto);
        if (!$receta) return false;
        $inventario = new IzzyInventario($this->db,$this->empresa);
        $unidades = IzzyInventario::unidades($cantidad);
        $factura = (int)$origen['factura_id'];
        if ($receta['modo'] === 'preparacion') {
            $seleccion = $recetas->personalizar($producto,(int)$receta['receta_id'],[]);
            (new IzzyCombosVenta($this->db,$this->empresa,$this->usuario))->consumir(
                $factura,$seleccion['consumo'],(float)$cantidad,$origen + ['evento'=>'venta_receta']
            );
            return true;
        }

        $lote = null;
        if (!empty($receta['armar_al_vender'])) {
            $rendimiento = IzzyInventario::unidades($receta['rendimiento']);
            $tandas = (int)round($unidades * 1000000.0 / $rendimiento);
            if ($tandas <= 0) throw new DomainException('La cantidad no admite el rendimiento de esta receta.');
            $hash = hash('sha256','armado-venta:'.$this->empresa.':'.$factura.':'.$origen['detalle_id']);
            $uuid = substr($hash,0,8).'-'.substr($hash,8,4).'-'.substr($hash,12,4).'-'.substr($hash,16,4).'-'.substr($hash,20,12);
            $armado = $recetas->producir([
                'productos_id'=>$producto,'receta_id'=>$receta['receta_id'],'almacen_id'=>$almacen,
                'cantidad'=>IzzyInventario::decimal($unidades),'tandas'=>IzzyInventario::decimal($tandas),
                'operacion'=>$uuid
            ],$origen);
            $lote = (int)$armado['lote_id'];
        }
        $ficha = $inventario->bloquearProductos([$producto])[$producto];
        $inventario->almacen($almacen);
        $inventario->retirar($producto,$almacen,$unidades,'Factura '.$factura,'Salida de inventario por venta',$cliente,
            origen: $origen + ['evento'=>'venta_terminado','costo_unitario'=>$ficha['precio_compra']], loteProducido: $lote);
        return true;
    }

    public function actualizarCostoLinea(int $factura, int $detalle): void
    {
        $this->db->execute_query(
            "UPDATE facturas_detalles d
             JOIN (
                 SELECT t.detalle_id, SUM(t.costo_unitario*m.cantidad_salida) costo
                 FROM inventario_traza_comercial t JOIN movimientos m ON m.movimientos_id=t.movimiento_id
                 WHERE t.empresa_id=? AND t.factura_id=? AND t.detalle_id=?
                   AND t.evento NOT IN ('armado_componente','armado_terminado')
                 GROUP BY t.detalle_id
             ) tr ON tr.detalle_id=d.facturas_detalle_id
             SET d.costo_unitario=tr.costo/NULLIF(d.cantidad,0) WHERE d.facturas_id=? AND d.cantidad>0",
            [$this->empresa,$factura,$detalle,$factura]
        );
    }
}
