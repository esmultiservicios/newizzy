<?php

require_once __DIR__ . '/IzzyInventario.php';
require_once __DIR__ . '/IzzyUnidadesProducto.php';

final class IzzyRecetas
{
    private array $subrecetas = [];
    private int $insumosDesglosados = 0;

    public function __construct(private mysqli $db, private int $empresa, private int $usuario)
    {
    }

    public function vigente(int $producto, bool $incluirInactivo = false): ?array
    {
        $receta = $this->db->execute_query(
            'SELECT r.*,p.nombre,p.medida_id,p.precio_venta,p.file_name
             FROM pos_recetas r JOIN productos p ON p.productos_id=r.productos_id AND p.empresa_id=r.empresa_id
             WHERE r.empresa_id=? AND r.productos_id=? AND (p.estado=1 OR ?=1)
             ORDER BY r.version DESC LIMIT 1', [$this->empresa, $producto, (int)$incluirInactivo]
        )->fetch_assoc();
        if (!$receta || !(int)$receta['activa']) return null;
        $receta['insumos'] = $this->insumos((int)$receta['receta_id']);
        return $receta;
    }

    private function insumos(int $receta): array
    {
        return $this->db->execute_query(
            'SELECT i.*,p.nombre,m.nombre unidad,me.nombre unidad_stock
             FROM pos_receta_insumos i JOIN pos_recetas r ON r.receta_id=i.receta_id
             JOIN productos p ON p.productos_id=i.productos_id AND p.empresa_id=r.empresa_id
             JOIN medida m ON m.medida_id=i.medida_id
             JOIN medida me ON me.medida_id=i.medida_stock_id
             WHERE i.receta_id=? AND r.empresa_id=? ORDER BY i.insumo_id',
            [$receta, $this->empresa]
        )->fetch_all(MYSQLI_ASSOC);
    }

    public function editor(): array
    {
        $productos = $this->db->execute_query(
            'SELECT p.productos_id,p.nombre,p.medida_id,p.almacen_id,p.precio_compra,p.precio_venta,p.restaurante,p.file_name,p.barCode,c.nombre categoria,
                    COALESCE((SELECT SUM(m.cantidad_entrada-m.cantidad_salida) FROM movimientos m
                      WHERE m.empresa_id=p.empresa_id AND m.productos_id=p.productos_id),0) existencia,
                    EXISTS(SELECT 1 FROM pos_receta_insumos i JOIN pos_recetas ri ON ri.receta_id=i.receta_id
                      WHERE ri.empresa_id=p.empresa_id AND ri.activa=1 AND i.productos_id=p.productos_id) es_insumo,
                    IF(vigente.activa=1,vigente.modo,NULL) receta_modo,
                    IF(vigente.activa=1,vigente.receta_id,NULL) receta_id,vigente.version receta_version
             FROM productos p
             LEFT JOIN categoria c ON c.categoria_id=p.categoria_id
             LEFT JOIN pos_recetas vigente ON vigente.receta_id=(
                 SELECT r.receta_id FROM pos_recetas r WHERE r.empresa_id=p.empresa_id AND r.productos_id=p.productos_id
                 ORDER BY r.version DESC LIMIT 1
             )
             WHERE p.empresa_id=? AND p.estado=1 AND p.tipo_producto_id<>2 ORDER BY p.nombre', [$this->empresa]
        )->fetch_all(MYSQLI_ASSOC);
        $medidas = $this->db->query('SELECT medida_id,nombre FROM medida WHERE estado=1 ORDER BY nombre')->fetch_all(MYSQLI_ASSOC);
        $almacenes = $this->db->execute_query(
            'SELECT almacen_id,nombre FROM almacen WHERE empresa_id=? AND estado=1 ORDER BY nombre', [$this->empresa]
        )->fetch_all(MYSQLI_ASSOC);
        return compact('productos','medidas','almacenes');
    }

    public function versionActual(int $producto): int
    {
        $fila = $this->db->execute_query(
            'SELECT version FROM pos_recetas WHERE empresa_id=? AND productos_id=? ORDER BY version DESC LIMIT 1',
            [$this->empresa, $producto]
        )->fetch_assoc();
        return (int)($fila['version'] ?? 0);
    }

    public function estimarTanda(array $receta, ?int $almacen = null): array
    {
        $insumos = [];
        $this->insumosDesglosados = 0;
        foreach ($receta['insumos'] as $fila) {
            if ($fila['tipo'] === 'base') {
                $this->desglosarInsumo($fila, 1000000, $insumos, [(int)$receta['productos_id']]);
            }
        }
        if (!$insumos) return ['costo' => 0, 'tandas' => 0];
        $ids = array_keys($insumos);
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $fichas = array_column($this->db->execute_query(
            "SELECT productos_id,medida_id,almacen_id,precio_compra FROM productos
             WHERE empresa_id=? AND estado=1 AND productos_id IN ($marcas)", [$this->empresa, ...$ids]
        )->fetch_all(MYSQLI_ASSOC), null, 'productos_id');
        $inventario = new IzzyInventario($this->db, $this->empresa);
        if ($almacen !== null) $inventario->almacen($almacen);
        $costo = 0.0;
        $tandas = PHP_INT_MAX;
        foreach ($insumos as $id => $insumo) {
            $ficha = $fichas[$id] ?? null;
            if (!$ficha || (int)$ficha['medida_id'] !== (int)$insumo['medida_id']) {
                throw new DomainException('Revisa las unidades y el estado de los ingredientes de esta receta.');
            }
            $costo += (float)$insumo['cantidad'] * (float)$ficha['precio_compra'];
            $disponible = $inventario->saldoVendible($id, $almacen ?? (int)$ficha['almacen_id']);
            $tandas = min($tandas, intdiv(max(0, $disponible), IzzyInventario::unidades($insumo['cantidad'])));
        }
        return ['costo' => round($costo, 2), 'tandas' => $tandas];
    }

    public function historialProduccion(int $producto): array
    {
        return $this->db->execute_query(
            'SELECT pr.produccion_id,pr.fecha_registro,pr.cantidad,pr.merma,pr.rendimiento,pr.costo,
                r.version,l.numero_lote,a.nombre almacen
             FROM pos_produccion pr JOIN pos_recetas r ON r.receta_id=pr.receta_id
             LEFT JOIN lotes l ON l.lote_id=pr.lote_id AND l.empresa_id=pr.empresa_id
             LEFT JOIN almacen a ON a.almacen_id=pr.almacen_id AND a.empresa_id=pr.empresa_id
             WHERE pr.empresa_id=? AND pr.productos_id=? ORDER BY pr.produccion_id DESC LIMIT 20',
            [$this->empresa,$producto]
        )->fetch_all(MYSQLI_ASSOC);
    }

    public function retirar(int $producto, int $version, bool $transaccionPropia = true): array
    {
        if ($transaccionPropia) $this->db->begin_transaction();
        try {
            (new IzzyInventario($this->db, $this->empresa))->bloquearProductos([$producto]);
            $actual = $this->db->execute_query(
                'SELECT version,modo,rendimiento,activa FROM pos_recetas WHERE empresa_id=? AND productos_id=?
                 ORDER BY version DESC LIMIT 1 FOR UPDATE', [$this->empresa, $producto]
            )->fetch_assoc();
            if (!$actual || !(int)$actual['activa'] || $version !== (int)$actual['version']) {
                throw new DomainException('La receta cambió. Consulta la versión vigente.');
            }
            ++$version;
            $this->db->execute_query(
                'INSERT INTO pos_recetas (empresa_id,productos_id,version,modo,rendimiento,activa,usuario_id)
                 VALUES (?,?,?,?,?,0,?)',
                [$this->empresa, $producto, $version, $actual['modo'], $actual['rendimiento'], $this->usuario]
            );
            if ($transaccionPropia) $this->db->commit();
            return ['version' => $version];
        } catch (Throwable $error) {
            if ($transaccionPropia) $this->db->rollback();
            throw $error;
        }
    }

    public function guardar(array $datos, bool $transaccionPropia = true): array
    {
        $producto = (int)($datos['productos_id'] ?? 0);
        $modo = $datos['modo'] ?? '';
        $rendimiento = IzzyInventario::unidades($datos['rendimiento'] ?? null);
        $insumos = $datos['insumos'] ?? [];
        if ($producto <= 0 || !in_array($modo,['preparacion','produccion'],true) || $rendimiento <= 0
            || !is_array($insumos) || !$insumos || count($insumos) > 80) {
            throw new DomainException('Completa el producto, rendimiento e ingredientes de la receta.');
        }

        if ($transaccionPropia) $this->db->begin_transaction();
        try {
            $inventario = new IzzyInventario($this->db, $this->empresa);
            $fichas = $inventario->bloquearProductos([$producto, ...array_column($insumos,'productos_id')]);
            if ((int)$fichas[$producto]['tipo_producto_id'] === 2) {
                throw new DomainException('Selecciona un producto inventariable.');
            }
            if ($this->db->execute_query('SELECT 1 FROM combos WHERE productos_id=? AND activo=1', [$producto])->fetch_row()) {
                throw new DomainException('Administra los componentes de este producto desde Combos.');
            }
            $medidas = array_column($this->db->query('SELECT medida_id,nombre FROM medida WHERE estado=1')
                ->fetch_all(MYSQLI_ASSOC), 'nombre','medida_id');
            $ultima = $this->db->execute_query(
                'SELECT version FROM pos_recetas WHERE empresa_id=? AND productos_id=? ORDER BY version DESC LIMIT 1 FOR UPDATE',
                [$this->empresa, $producto]
            )->fetch_assoc();
            $version = (int)($ultima['version'] ?? 0);
            if ($version !== (int)($datos['version'] ?? 0)) {
                throw new DomainException('La receta cambió. Consulta la versión vigente antes de guardar.');
            }

            $bases = [];
            foreach ($insumos as $insumo) {
                if (($insumo['tipo'] ?? '') === 'base') $bases[(int)$insumo['productos_id']] = true;
            }
            if (!$bases) throw new DomainException('La receta necesita al menos un ingrediente base.');

            $conversion = new IzzyUnidadesProducto($this->db, $this->empresa);
            $lineas = [];
            $this->insumosDesglosados = 0;
            foreach ($insumos as $insumo) {
                $id = (int)($insumo['productos_id'] ?? 0);
                $tipo = $insumo['tipo'] ?? '';
                $sustituye = $tipo === 'sustitucion' ? (int)($insumo['sustituye_id'] ?? 0) : 0;
                $medida = (int)($insumo['medida_id'] ?? 0);
                $stock = (int)($fichas[$id]['medida_id'] ?? 0);
                $cantidad = IzzyInventario::unidades($insumo['cantidad'] ?? null);
                $adicional = IzzyInventario::unidades($insumo['adicional'] ?? 0);
                if ($id === $producto || !isset($fichas[$id],$medidas[$medida],$medidas[$stock])
                    || (int)$fichas[$id]['tipo_producto_id'] === 2 || $cantidad <= 0
                    || !in_array($tipo,['base','extra','sustitucion'],true) || ($modo === 'produccion' && $tipo !== 'base')
                    || ($tipo === 'sustitucion' && (!isset($bases[$sustituye]) || $id === $sustituye))
                    || $adicional < 0 || $adicional % 10000 !== 0 || ($tipo === 'base' && $adicional !== 0)) {
                    throw new DomainException('Revisa las unidades, precios e ingredientes de la receta.');
                }
                $clave = "$tipo:$id:$sustituye";
                if (isset($lineas[$clave])) throw new DomainException('Un ingrediente está repetido en el mismo grupo.');
                $convertida = $conversion->convertirComponente($id,$cantidad,$medidas[$medida],$medidas[$stock]);
                $removible = $tipo === 'base' && $modo === 'preparacion' && !empty($insumo['removible']);
                $subreceta = (int)($insumo['subreceta_id'] ?? 0) ?: null;
                if ($subreceta !== null) {
                    $prueba = [];
                    $this->desglosarInsumo(['productos_id'=>$id,'medida_stock_id'=>$stock,
                        'cantidad_stock'=>IzzyInventario::decimal($convertida),'subreceta_id'=>$subreceta],
                        $rendimiento,$prueba,[$producto]);
                }
                $lineas[$clave] = [$id,$tipo,$sustituye,$removible ? 1 : 0,$medida,IzzyInventario::decimal($cantidad),
                    $stock,IzzyInventario::decimal($convertida),IzzyInventario::decimal($adicional),$subreceta];
            }

            $this->db->execute_query('INSERT INTO pos_recetas (empresa_id,productos_id,version,modo,rendimiento,usuario_id,armar_al_vender)
                VALUES (?,?,?,?,?,?,?)', [$this->empresa,$producto,$version + 1,$modo,IzzyInventario::decimal($rendimiento),
                    $this->usuario,$modo === 'produccion' && !empty($datos['armar_al_vender']) ? 1 : 0]);
            $receta = (int)$this->db->insert_id;
            foreach ($lineas as $linea) {
                $this->db->execute_query('INSERT INTO pos_receta_insumos (receta_id,productos_id,tipo,sustituye_id,removible,
                    medida_id,cantidad,medida_stock_id,cantidad_stock,adicional,subreceta_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$receta,...$linea]);
            }

            if ($transaccionPropia) $this->db->commit();
            return ['receta_id'=>$receta,'version'=>$version+1];
        } catch (Throwable $error) {
            if ($transaccionPropia) $this->db->rollback();
            throw $error;
        }
    }

    public static function convertir(int $cantidad, int $origen, int $destino, array $medidas): int
    {
        if ($origen === $destino) return $cantidad;
        $unidades = [
            'kg'=>['masa',1000], 'g'=>['masa',1], 'mg'=>['masa',0.001], 'lbs'=>['masa',453.59237], 'lb'=>['masa',453.59237],
            'l'=>['volumen',1000], 'ml'=>['volumen',1],
            'm'=>['longitud',1000], 'cm'=>['longitud',10], 'mm'=>['longitud',1],
            'und'=>['conteo',1], 'doc'=>['conteo',12]
        ];
        $a = $unidades[strtolower(trim($medidas[$origen]))] ?? null;
        $b = $unidades[strtolower(trim($medidas[$destino]))] ?? null;
        if (!$a || !$b || $a[0] !== $b[0]) {
            throw new DomainException('Las unidades del ingrediente y del inventario no son compatibles.');
        }
        $unidades = round($cantidad * $a[1] / $b[1]);
        if ($unidades < 1 || $unidades >= 1e18) throw new DomainException('La cantidad convertida excede la precisión admitida.');
        return (int)$unidades;
    }


    /** Calcula una preparación con los ingredientes y precios autorizados de una versión. */
    public function personalizar(int $producto, int $recetaId, array $seleccion): array
    {
        $receta = $this->db->execute_query(
            'SELECT r.receta_id,r.rendimiento,p.nombre,p.precio_venta
             FROM pos_recetas r JOIN productos p ON p.productos_id=r.productos_id AND p.empresa_id=r.empresa_id
             WHERE r.empresa_id=? AND r.productos_id=? AND r.receta_id=? AND r.modo=? AND p.estado=1',
            [$this->empresa,$producto,$recetaId,'preparacion']
        )->fetch_assoc();
        if (!$receta) throw new DomainException('La receta no está disponible para este producto.');

        $filas = $this->insumos($recetaId);
        $idMap = array_column($filas,null,'insumo_id');
        $retirados = $this->seleccionIds($seleccion['retirados'] ?? []);
        $extras = $this->seleccionIds($seleccion['extras'] ?? []);
        $sustituciones = $this->seleccionIds($seleccion['sustituciones'] ?? []);
        $reemplazos = [];
        $instrucciones = [];
        foreach ($retirados as $id) {
            $fila = $idMap[$id] ?? null;
            if (!$fila || $fila['tipo'] !== 'base' || (int)$fila['removible'] !== 1) {
                throw new DomainException('La receta no permite retirar ese ingrediente.');
            }
            $instrucciones[] = 'Sin '.$fila['nombre'];
        }

        foreach ($sustituciones as $id) {
            $fila = $idMap[$id] ?? null;
            $ingrediente = $fila ? (int)$fila['sustituye_id'] : 0;
            if (!$fila || $fila['tipo'] !== 'sustitucion' || isset($reemplazos[$ingrediente])) {
                throw new DomainException('Selecciona una sola sustitución autorizada para cada ingrediente.');
            }
            $reemplazos[$ingrediente] = $fila;
        }

        $rendimiento = IzzyInventario::unidades($receta['rendimiento']);
        $consumo = [];
        $this->insumosDesglosados = 0;
        $adicionales = 0;
        foreach ($filas as $fila) {
            if ($fila['tipo'] !== 'base') continue;
            $id = (int)$fila['insumo_id'];
            $reemplazo = $reemplazos[(int)$fila['productos_id']] ?? null;
            if (in_array($id,$retirados,true)) {
                if ($reemplazo) throw new DomainException('El ingrediente no puede retirarse y sustituirse al mismo tiempo.');
                continue;
            }
            if ($reemplazo) {
                $instrucciones[] = $fila['nombre'].' por '.$reemplazo['nombre'];
                $adicionales += IzzyInventario::unidades($reemplazo['adicional']);
            }
            $this->desglosarInsumo($reemplazo ?? $fila,$rendimiento,$consumo,[$producto]);
        }
        foreach ($extras as $id) {
            $extra = $idMap[$id] ?? null;
            if (!$extra || $extra['tipo'] !== 'extra') throw new DomainException('El extra no pertenece a esta receta.');
            $this->desglosarInsumo($extra,$rendimiento,$consumo,[$producto]);
            $adicionales += IzzyInventario::unidades($extra['adicional']);
            $instrucciones[] = 'Extra '.$extra['nombre'];
        }
        $nota = trim((string)($seleccion['nota'] ?? ''));
        if (mb_strlen($nota) > 180) throw new DomainException('La observación debe tener hasta 180 caracteres.');
        if ($nota !== '') $instrucciones[] = $nota;

        return ['receta_id'=>$recetaId,'seleccion'=>compact('retirados','extras','sustituciones','nota'),
            'precio'=>round((float)$receta['precio_venta'] + (float)IzzyInventario::decimal($adicionales),2),
            'consumo'=>array_values($consumo),'instrucciones'=>$instrucciones];
    }

    /** Cotiza una nueva preparación sin reservar sus insumos. */
    public function cotizar(int $producto, int $recetaId, array $seleccion, mixed $unidades): array
    {
        $cantidad = IzzyInventario::unidades($unidades);
        if ($cantidad <= 0) throw new DomainException('La cantidad debe ser mayor a cero.');
        $vigente = $this->vigente($producto);
        if ((int)($vigente['receta_id'] ?? 0) !== $recetaId) {
            throw new DomainException('La receta fue actualizada. Vuelve a añadir el producto.');
        }
        $cotizacion = $this->personalizar($producto,$recetaId,$seleccion);
        if (!$cotizacion['consumo']) return $cotizacion;

        $ids = array_column($cotizacion['consumo'],'productos_id');
        $marcas = implode(',', array_fill(0,count($ids),'?'));
        $fichas = array_column($this->db->execute_query(
            "SELECT p.productos_id,p.nombre,p.medida_id,p.almacen_id
             FROM productos p JOIN almacen a ON a.almacen_id=p.almacen_id AND a.empresa_id=p.empresa_id AND a.estado=1
             WHERE p.empresa_id=? AND p.estado=1 AND p.productos_id IN ($marcas)",
            [$this->empresa,...$ids]
        )->fetch_all(MYSQLI_ASSOC),null,'productos_id');
        $inventario = new IzzyInventario($this->db,$this->empresa);
        foreach ($cotizacion['consumo'] as $insumo) {
            $id = (int)$insumo['productos_id'];
            $ficha = $fichas[$id] ?? null;
            if (!$ficha || (int)$ficha['medida_id'] !== $insumo['medida_id']) {
                throw new DomainException('Un ingrediente cambió de unidad o no tiene un almacén activo.');
            }
            $requerida = self::escalar(IzzyInventario::unidades($insumo['cantidad']),$cantidad);
            if ($inventario->saldoVendible($id,(int)$ficha['almacen_id']) < $requerida) {
                throw new DomainException('Existencia insuficiente para preparar la cantidad solicitada de '.$vigente['nombre'].
                    '. Ingrediente: '.$ficha['nombre'].'.');
            }
        }
        return $cotizacion;
    }

    private function seleccionIds(mixed $datos): array
    {
        if (!is_array($datos) || count($datos) > 80) throw new DomainException('La selección no es válida.');
        $ids = [];
        foreach ($datos as $id) {
            $id = filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($id === false || isset($ids[$id])) throw new DomainException('La selección no es válida.');
            $ids[$id] = $id;
        }
        return array_values($ids);
    }

    /**
     * Convierte una línea en materias primas. Los preparados almacenados se tratan
     * como existencias normales. Solo se desglosan los vínculos explícitos a una versión.
     */
    private function desglosarInsumo(array $fila, int $rendimiento, array &$consumo, array $camino, int $porciones = 1000000): void
    {
        if (++$this->insumosDesglosados > 2048) throw new DomainException('La composición contiene demasiados ingredientes.');
        $id = (int)$fila['productos_id'];
        if (in_array($id,$camino,true)) throw new DomainException('La composición contiene un ciclo entre recetas.');
        $unidad = (int)$fila['medida_stock_id'];
        $cantidad = round(IzzyInventario::unidades($fila['cantidad_stock']) / $rendimiento * $porciones);
        if ($cantidad < 1 || $cantidad >= 1e18) throw new DomainException('La ración excede la precisión del inventario.');
        $cantidad = (int)$cantidad;
        $subreceta = (int)($fila['subreceta_id'] ?? 0);
        if ($subreceta > 0) {
            if (count($camino) >= 8) throw new DomainException('La composición supera ocho niveles de subrecetas.');
            if (!isset($this->subrecetas[$subreceta])) {
                $datos = $this->db->execute_query(
                    'SELECT productos_id,rendimiento FROM pos_recetas WHERE empresa_id=? AND receta_id=? AND modo=?',
                    [$this->empresa,$subreceta,'preparacion']
                )->fetch_assoc();
                if (!$datos) throw new DomainException('La subreceta no es una preparación de esta empresa.');
                $datos['base'] = array_values(array_filter($this->insumos($subreceta),static fn(array $i): bool => $i['tipo']==='base'));
                $this->subrecetas[$subreceta] = $datos;
            }
            $datos = $this->subrecetas[$subreceta];
            if ((int)$datos['productos_id'] !== $id || !$datos['base']) {
                throw new DomainException('La subreceta seleccionada no corresponde al ingrediente.');
            }
            $raciones = IzzyInventario::unidades($datos['rendimiento']);
            foreach ($datos['base'] as $ingrediente) {
                $this->desglosarInsumo($ingrediente,$raciones,$consumo,[...$camino,$id],$cantidad);
            }
            return;
        }
        if (isset($consumo[$id])) {
            if ($unidad !== $consumo[$id]['medida_id']) throw new DomainException('Las subrecetas deben usar la misma unidad de inventario.');
            $cantidad += IzzyInventario::unidades($consumo[$id]['cantidad']);
            if ($cantidad >= 1e18) throw new DomainException('La composición excede la precisión del inventario.');
        }
        $consumo[$id] = ['productos_id'=>$id,'medida_id'=>$unidad,'cantidad'=>IzzyInventario::decimal($cantidad)];
    }

    /** Una venta aporta su transacción y su línea fiscal. Una producción independiente administra su transacción. */
    public function producir(array $datos, array $venta = []): array
    {
        $producto = (int)($datos['productos_id'] ?? 0);
        $almacen = (int)($datos['almacen_id'] ?? 0);
        $recetaId = (int)($datos['receta_id'] ?? 0);
        $terminado = IzzyInventario::unidades($datos['cantidad'] ?? null);
        $tandas = IzzyInventario::unidades($datos['tandas'] ?? null);
        $operacion = strtolower(trim((string)($datos['operacion'] ?? '')));
        $lote = trim((string)($datos['numero_lote'] ?? ''));
        $pesoInicial = ($datos['peso_inicial'] ?? '') === '' ? null : IzzyInventario::unidades($datos['peso_inicial']);
        $pesoFinal = ($datos['peso_final'] ?? '') === '' ? null : IzzyInventario::unidades($datos['peso_final']);
        if ($producto <= 0 || $recetaId <= 0 || $tandas <= 0 || $terminado <= 0
            || !preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D',$operacion)
            || ($lote !== '' && !preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$lote))
            || (($pesoInicial === null) !== ($pesoFinal === null)) || ($pesoInicial !== null && ($pesoInicial <= 0 || $pesoFinal <= 0))) {
            throw new DomainException('Revisa receta, cantidades, lote y pesos de producción.');
        }
        $firma = hash('sha256',json_encode([$producto,$almacen,$recetaId,$terminado,$tandas,$lote,$pesoInicial,$pesoFinal]));
        $receta = $this->db->execute_query('SELECT * FROM pos_recetas WHERE empresa_id=? AND productos_id=? AND receta_id=? AND modo=?',
            [$this->empresa,$producto,$recetaId,'produccion'])->fetch_assoc();
        if (!$receta) throw new DomainException('Selecciona una receta de producción de la empresa.');
        $insumos = [];
        $this->insumosDesglosados = 0;
        foreach ($this->insumos($recetaId) as $fila) {
            $this->desglosarInsumo($fila,1000000,$insumos,[$producto],$tandas);
        }

        if (!$venta) $this->db->begin_transaction();
        try {
            $inventario = new IzzyInventario($this->db,$this->empresa);
            $fichas = $inventario->bloquearProductos([$producto,...array_column($insumos,'productos_id')]);
            $existente = $this->db->execute_query('SELECT produccion_id, solicitud, costo, lote_id FROM pos_produccion
                WHERE empresa_id=? AND operacion=? FOR UPDATE',[$this->empresa,$operacion])->fetch_assoc();
            if ($existente) {
                if ($existente['solicitud'] !== $firma) throw new DomainException('La operación ya identifica una producción diferente.');
                if (!$venta) $this->db->commit();
                unset($existente['solicitud']);
                return $existente;
            }

            $actual = $this->db->execute_query(
                'SELECT receta_id FROM pos_recetas WHERE empresa_id=? AND productos_id=? ORDER BY version DESC LIMIT 1 FOR UPDATE',
                [$this->empresa,$producto]
            )->fetch_assoc();
            if ((int)($actual['receta_id'] ?? 0) !== $recetaId || !$insumos) {
                throw new DomainException('Carga la receta vigente antes de producir.');
            }
            $inventario->almacen($almacen);
            $esperado = self::escalar(IzzyInventario::unidades($receta['rendimiento']),$tandas);
            $merma = $pesoInicial === null ? null : IzzyInventario::decimal(max(0,$pesoInicial-$pesoFinal));
            $rendimiento = round(($pesoInicial === null ? $terminado/$esperado : $pesoFinal/$pesoInicial)*100,6);
            $this->db->execute_query(
                'INSERT INTO pos_produccion (empresa_id,receta_id,productos_id,almacen_id,usuario_id,cantidad,lotes_preparados,
                peso_inicial,peso_final,merma,rendimiento,operacion,solicitud,historial) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$this->empresa,$recetaId,$producto,$almacen,$this->usuario,IzzyInventario::decimal($terminado),
                    IzzyInventario::decimal($tandas),$pesoInicial === null ? null : IzzyInventario::decimal($pesoInicial),
                    $pesoFinal === null ? null : IzzyInventario::decimal($pesoFinal),$merma,$rendimiento,$operacion,$firma,'[]']
            );
            $id = (int)$this->db->insert_id;
            $documento = 'Producción '.$id;
            $costo = 0.0;
            $historial = [];
            foreach ($insumos as $insumo) {
                $insumoId = (int)$insumo['productos_id'];
                if ((int)$fichas[$insumoId]['medida_id'] !== (int)$insumo['medida_id']) {
                    throw new DomainException('La unidad de inventario de un ingrediente cambió. Actualiza su receta.');
                }
                $cantidad = IzzyInventario::unidades($insumo['cantidad']);
                $costoUnidad = (float)$fichas[$insumoId]['precio_compra'];
                $salida = $inventario->retirar($insumoId,$almacen,$cantidad,$documento,'Consumo de materia prima',
                    origen: $venta + ['produccion_id'=>$id,'evento'=>'armado_componente','costo_unitario'=>$costoUnidad]);
                $importe = round((float)IzzyInventario::decimal($cantidad)*$costoUnidad,6);
                $costo += $importe;
                $historial[] = ['productos_id'=>$insumoId,'nombre'=>$fichas[$insumoId]['nombre'],'medida_id'=>(int)$insumo['medida_id'],
                    'cantidad'=>IzzyInventario::decimal($cantidad),'costo_unitario'=>$costoUnidad,'costo'=>$importe,'lotes'=>$salida['detalle']];
            }
            $entrada = $inventario->ingresar($producto,$almacen,$terminado,$documento,'Producto terminado',$lote ?: 'PROD-'.$id,
                origen: $venta + ['produccion_id'=>$id,'evento'=>'armado_terminado','costo_unitario'=>round($costo/(float)IzzyInventario::decimal($terminado),6)]);
            $this->db->execute_query('UPDATE pos_produccion SET costo=?,lote_id=?,historial=? WHERE produccion_id=?',
                [round($costo,6),$entrada['lote_id'],json_encode($historial,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),$id]);
            if (!$venta) $this->db->commit();
            return ['produccion_id'=>$id,'costo'=>round($costo,6),'lote_id'=>$entrada['lote_id']];
        } catch (Throwable $error) {
            if (!$venta) $this->db->rollback();
            throw $error;
        }
    }


    /** Usa la transacción de la orden. Consume solo lo que aún no se ha entregado a preparación. */
    public function consumirLineasVenta(int $factura, array $lineas): void
    {
        $consumos = [];
        $ids = [];
        foreach ($lineas as $entrega) {
            $id = (string)$entrega['linea'];
            $datos = $this->db->execute_query(
                'SELECT insumos,consumida,cantidad,detalle_id FROM pos_venta_receta WHERE empresa_id=? AND factura_id=? AND linea=? FOR UPDATE',
                [$this->empresa,$factura,$id]
            )->fetch_assoc();
            if (!$datos) throw new DomainException('La composición de la preparación no está disponible.');
            $entregada = IzzyInventario::unidades($entrega['cantidad']);
            $hecha = IzzyInventario::unidades($datos['consumida']);
            if ($entregada <= 0 || $hecha + $entregada > IzzyInventario::unidades($datos['cantidad'])) {
                throw new DomainException('La cantidad a preparar ya cambió.');
            }
            $insumos = json_decode($datos['insumos'],true,512,JSON_THROW_ON_ERROR);
            $ids = [...$ids,...array_column($insumos,'productos_id')];
            $consumos[] = [$id,$entregada,$hecha,$insumos,(int)$datos['detalle_id']];
        }

        $inventario = new IzzyInventario($this->db,$this->empresa);
        $fichas = $ids ? $inventario->bloquearProductos($ids) : [];
        foreach ($consumos as [$linea,$entregada,$hecha,$insumos,$detalle]) {
            foreach ($insumos as $insumo) {
                $id = (int)$insumo['productos_id'];
                $ficha = $fichas[$id];
                if ((int)$ficha['medida_id'] !== (int)$insumo['medida_id']) {
                    throw new DomainException('La unidad de inventario de un ingrediente cambió.');
                }
                $almacen = (int)$ficha['almacen_id'];
                $inventario->almacen($almacen);
                $cantidad = self::escalar(IzzyInventario::unidades($insumo['cantidad']),$entregada);
                $inventario->retirar($id,$almacen,$cantidad,'Preparación '.$factura,'Insumo entregado a preparación',
                    origen: ['factura_id'=>$factura,'detalle_id'=>$detalle,'linea'=>$linea,
                        'evento'=>'preparacion','costo_unitario'=>$ficha['precio_compra']]);
            }
            $this->db->execute_query('UPDATE pos_venta_receta SET consumida=? WHERE empresa_id=? AND factura_id=? AND linea=?',
                [IzzyInventario::decimal($hecha+$entregada),$this->empresa,$factura,$linea]);
        }
    }

    private static function escalar(int $cantidad, int $tandas): int
    {
        $total = round(($cantidad / 1000000) * $tandas);
        if ($total < 1 || $total >= 1e18) throw new DomainException('La cantidad calculada excede la precisión del inventario.');
        return (int)$total;
    }
}

