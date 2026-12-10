<?php
declare(strict_types=1);

require_once __DIR__.'/IzzyRecetas.php';

final class IzzyCombosVenta
{
    private IzzyRecetas $recetas;

    public function __construct(private mysqli $db, private int $empresa, int $usuario)
    {
        $this->recetas = new IzzyRecetas($db, $empresa, $usuario);
    }

    public static function horario(array $datos): array
    {
        $horario=[];
        foreach (['vigente_desde','vigente_hasta','hora_desde','hora_hasta'] as $campo) {
            $valor=trim((string)($datos[$campo] ?? ''));
            $formato=str_starts_with($campo,'hora') ? 'H:i' : 'Y-m-d';
            if ($valor!=='') {
                $fecha=DateTimeImmutable::createFromFormat('!'.$formato,$valor);
                if (!$fecha || $fecha->format($formato)!==$valor) throw new DomainException('Revise las fechas y horas del combo.');
            }
            $horario[$campo]=$valor==='' ? null : $valor;
        }
        if ($horario['vigente_desde'] && $horario['vigente_hasta'] && $horario['vigente_desde']>$horario['vigente_hasta'])
            throw new DomainException('La fecha final del combo es anterior al inicio.');
        return $horario;
    }

    public static function vigente(array $fila, ?DateTimeImmutable $ahora=null): bool
    {
        $ahora ??= new DateTimeImmutable('now',new DateTimeZone('America/Tegucigalpa'));
        $inicio=substr($fila['hora_desde'] ?? '00:00',0,5);
        $fin=substr($fila['hora_hasta'] ?? '23:59',0,5);
        $hora=$ahora->format('H:i');
        if ($inicio>$fin && $hora<=$fin) $ahora=$ahora->modify('-1 day');
        $dia=$ahora->format('Y-m-d');
        return ($fila['vigente_desde'] ?? '0000-01-01')<=$dia && $dia<=($fila['vigente_hasta'] ?? '9999-12-31')
            && ($inicio<=$fin ? ($hora>=$inicio && $hora<=$fin) : ($hora>=$inicio || $hora<=$fin));
    }

    public function configuracion(int $producto, bool $bloquear = false): ?array
    {
        $actual = $this->db->execute_query(
            'SELECT c.*,COALESCE(c.precio_venta,p.precio_venta) precio
             FROM combos c JOIN productos p ON p.productos_id=c.productos_id
             WHERE c.productos_id=? AND c.activo=1 AND p.empresa_id=? AND p.estado=1'
             .($bloquear ? ' FOR UPDATE' : ''), [$producto,$this->empresa]
        )->fetch_assoc();
        if (!$actual) return null;
        if (!self::vigente($actual)) throw new DomainException('El combo está fuera de su vigencia u horario.');
        $actual['componentes'] = $this->db->execute_query(
            "SELECT d.combo_detalle_id,d.productos_id,d.obligatorio,d.cantidad_por_porcion,d.merma_pct,
                d.unidad,d.precio_extra,p.nombre,p.categoria_id,p.tipo_producto_id,p.medida_id,m.nombre unidad_stock,
                LOWER(TRIM(COALESCE(NULLIF(p.estacion,''),c.estacion,'ninguna'))) estacion
             FROM combo_detalle d JOIN productos p ON p.productos_id=d.productos_id AND p.empresa_id=?
             JOIN medida m ON m.medida_id=p.medida_id LEFT JOIN categoria c ON c.categoria_id=p.categoria_id
             WHERE d.combo_id=? AND d.version=? AND p.estado=1 ORDER BY d.obligatorio DESC,d.orden,d.combo_detalle_id",
            [$this->empresa,$actual['combo_id'],$actual['version_actual']]
        )->fetch_all(MYSQLI_ASSOC);
        $actual['limites'] = array_column($this->db->execute_query(
            'SELECT categoria_id,max_seleccion FROM combo_categoria_regla WHERE combo_id=?', [$actual['combo_id']]
        )->fetch_all(MYSQLI_ASSOC),'max_seleccion','categoria_id');
        return $actual;
    }

    public function cotizar(int $producto, int $version, array $opciones, array $ajustes, bool $bloquear = false): array
    {
        $config = $this->configuracion($producto, $bloquear);
        if (!$config || (int)$config['version_actual'] !== $version) {
            throw new DomainException('El combo cambió. Actualiza el catálogo y vuelve a añadirlo.');
        }
        $normalizadas = [];
        foreach ($opciones as $opcion) {
            if (!is_int($opcion) || $opcion <= 0 || isset($normalizadas[$opcion])) {
                throw new DomainException('La selección del combo no es válida.');
            }
            $normalizadas[$opcion] = true;
        }
        $despacho = [];
        $insumos = [];
        $instrucciones = [];
        $limites = [];
        $importe = 0.0;
        $this->armar($config, $normalizadas, $ajustes, 1.0, [$producto], $despacho, $insumos, $instrucciones, $limites, $importe);
        if ($normalizadas || $ajustes) {
            throw new DomainException('Una opción o personalización ya no corresponde a este combo.');
        }
        if (!$bloquear) $this->verificarDisponible($insumos);
        return [
            'id'=>(int)$config['combo_id'], 'version'=>$version, 'precio'=>round((float)$config['precio'] + $importe,2),
            'opciones'=>$opciones, 'despacho'=>array_values($despacho),
            'insumos'=>array_values($insumos), 'instrucciones'=>$instrucciones
        ];
    }

    public function guardarComposicion(int $factura, string $linea, int $detalle, int $producto,
        float $cantidad, float $precio, string $seleccion, string $composicion): void
    {
        $this->db->execute_query(
            'INSERT INTO pos_venta_combo (empresa_id,factura_id,linea,detalle_id,productos_id,cantidad,precio,seleccion,composicion)
             VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE detalle_id=VALUES(detalle_id),cantidad=VALUES(cantidad)',
            [$this->empresa,$factura,$linea,$detalle,$producto,$cantidad,$precio,$seleccion,$composicion]
        );
    }

    private function armar(array $config, array &$opciones, array &$ajustes, float $tandas, array $ruta,
        array &$despacho, array &$insumos, array &$instrucciones, array &$limites, float &$importe): void
    {
        if (count($ruta) > 8 || !$config['componentes']) throw new DomainException('La composición del combo no es válida.');
        $incluidos = 0;
        foreach ($config['componentes'] as $fila) {
            $id = (int)$fila['combo_detalle_id'];
            $producto = (int)$fila['productos_id'];
            if (!(int)$fila['obligatorio'] && !isset($opciones[$id])) continue;
            ++$incluidos;
            if (in_array($producto,$ruta,true)) throw new DomainException('Hay una referencia circular entre combos.');
            if (!(int)$fila['obligatorio']) {
                $categoria = (int)$fila['categoria_id'];
                $limites[$categoria] = ($limites[$categoria] ?? 0) + 1;
                if ($limites[$categoria] > (int)($config['limites'][$categoria] ?? PHP_INT_MAX)) {
                    throw new DomainException('Se superó el máximo de opciones de una categoría.');
                }
                $importe += (float)$fila['precio_extra'] * $tandas;
                $instrucciones[] = $fila['nombre'];
                unset($opciones[$id]);
            }
            $unidades = $this->cantidadComponente($fila, $tandas);
            $cantidad = (float)IzzyInventario::decimal($unidades);
            $comboHijo = $this->configuracion($producto);
            if ($comboHijo) {
                $sinOpciones = $sinAjustes = $sinLimites = [];
                $this->armar($comboHijo,$sinOpciones,$sinAjustes,$cantidad,[...$ruta,$producto],$despacho,$insumos,$instrucciones,$sinLimites,$importe);
                continue;
            }
            $receta = $this->recetas->vigente($producto);
            $instruccionesComponente = [];
            if (($receta['modo'] ?? '') === 'preparacion') {
                $seleccion = $ajustes[$id] ?? [];
                if (!is_array($seleccion)) throw new DomainException('Revisa los ingredientes del combo.');
                unset($ajustes[$id]);
                $detalle = $this->recetas->personalizar($producto,(int)$receta['receta_id'],$seleccion);
                $importe += max(0.0,(float)$detalle['precio'] - (float)$receta['precio_venta']) * $cantidad;
                foreach ($detalle['consumo'] as $insumo) {
                    $this->acumularInsumo($insumos,(int)$insumo['productos_id'],(int)$insumo['medida_id'],round((float)$insumo['cantidad']*$cantidad,6));
                }
                $instruccionesComponente = $detalle['instrucciones'];
                foreach ($instruccionesComponente as $nota) $instrucciones[] = $fila['nombre'].': '.$nota;
            } elseif ((int)$fila['tipo_producto_id'] !== 2) {
                $this->acumularInsumo($insumos,$producto,(int)$fila['medida_id'],$cantidad);
            }
            if (in_array($fila['estacion'],['cocina','barra'],true)) {
                $clave = $producto.':'.$fila['estacion'];
                $despacho[$clave] ??= ['producto'=>$producto,'estacion'=>$fila['estacion'],'cantidad'=>0.0,'instrucciones'=>[]];
                $despacho[$clave]['cantidad'] += (float)IzzyInventario::decimal($this->cantidadComponente($fila,$tandas,false));
                $despacho[$clave]['instrucciones'] = array_values(array_unique([...$despacho[$clave]['instrucciones'],...$instruccionesComponente]));
            }
        }
        if (!$incluidos) throw new DomainException('Selecciona por lo menos un componente para este combo.');
    }

    private function cantidadComponente(array $fila, float $tandas, bool $conMerma = true): int
    {
        $real = IzzyInventario::unidades(number_format(
            (float)$fila['cantidad_por_porcion'] * (1+($conMerma ? (float)$fila['merma_pct']/100 : 0)) * $tandas, 6, '.', ''
        ));
        $origen = trim((string)$fila['unidad']);
        if ($origen === '' || strcasecmp($origen,(string)$fila['unidad_stock']) === 0) return $real;
        return (new IzzyUnidadesProducto($this->db,$this->empresa))
            ->convertirComponente((int)$fila['productos_id'],$real,$origen,(string)$fila['unidad_stock']);
    }

    private function acumularInsumo(array &$insumos, int $producto, int $medida, float $cantidad): void
    {
        if ($cantidad <= 0) throw new DomainException('La cantidad del componente excede la precisión admitida.');
        $insumos[$producto] ??= ['productos_id'=>$producto,'medida_id'=>$medida,'cantidad'=>0.0];
        if ($insumos[$producto]['medida_id'] !== $medida) throw new DomainException('Las unidades de un componente son incompatibles.');
        $insumos[$producto]['cantidad'] = round($insumos[$producto]['cantidad'] + $cantidad,6);
    }

    private function verificarDisponible(array $insumos): void
    {
        if (!$insumos) return;
        $marcas = implode(',',array_fill(0,count($insumos),'?'));
        $fichas = array_column($this->db->execute_query(
            "SELECT productos_id,nombre,almacen_id,medida_id FROM productos
             WHERE empresa_id=? AND estado=1 AND productos_id IN ($marcas)",
            [$this->empresa,...array_keys($insumos)])->fetch_all(MYSQLI_ASSOC),null,'productos_id');
        $inventario = new IzzyInventario($this->db,$this->empresa);
        foreach ($insumos as $id => $insumo) {
            $ficha = $fichas[$id] ?? null;
            if (!$ficha || (int)$ficha['medida_id'] !== $insumo['medida_id']) {
                throw new DomainException('Un ingrediente del combo cambió de unidad o está inactivo.');
            }
            $almacen = (int)$ficha['almacen_id'];
            $inventario->almacen($almacen);
            if ($inventario->saldoVendible($id,$almacen) < IzzyInventario::unidades($insumo['cantidad'])) {
                throw new DomainException('Existencia insuficiente para el combo. Componente: '.$ficha['nombre'].'.');
            }
        }
    }

    public function consumir(int $factura, array $insumos, float $tandas, array $origen): void
    {
        if (!$insumos) return;
        $inventario = new IzzyInventario($this->db,$this->empresa);
        $fichas = $inventario->bloquearProductos(array_column($insumos,'productos_id'));
        foreach ($insumos as $insumo) {
            $id = (int)$insumo['productos_id'];
            $ficha = $fichas[$id];
            if ((int)$ficha['medida_id'] !== (int)$insumo['medida_id']) {
                throw new DomainException('La unidad de un componente cambió. Revisa el inventario de la cuenta.');
            }
            $almacen = (int)$ficha['almacen_id'];
            $inventario->almacen($almacen);
            $cantidad = IzzyInventario::unidades(number_format((float)$insumo['cantidad'] * $tandas,6,'.',''));
            $inventario->retirar($id,$almacen,$cantidad,'Venta '.$factura,'Componente de combo',
                origen: $origen + ['evento'=>'venta_combo','costo_unitario'=>$ficha['precio_compra']]);
        }
    }
}
