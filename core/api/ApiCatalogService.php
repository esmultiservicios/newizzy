<?php
/** Consultas paginadas y limitadas al tenant autenticado. Sin consultas a otras DB. */
declare(strict_types=1);

final class IzzyApiCatalogService
{
    private mysqli $db;
    private ?int $empresa;
    private const CATALOGOS=[
        'clientes'=>['tabla'=>'clientes','id'=>'clientes_id','columnas'=>'clientes_id,nombre,rtn,telefono,correo,localidad,estado,fecha_registro'],
        'proveedores'=>['tabla'=>'proveedores','id'=>'proveedores_id','columnas'=>'proveedores_id,nombre,rtn,telefono,correo,localidad,estado,fecha_registro'],
        'productos'=>['tabla'=>'productos','id'=>'productos_id','columnas'=>'productos_id,barCode,nombre,descripcion,precio_venta,precio_compra,almacen_id,medida_id,categoria_id,estado,empresa_id'],
        'facturas'=>['tabla'=>'facturas','id'=>'facturas_id','columnas'=>'facturas_id,clientes_id,secuencia_facturacion_id,number,tipo_factura,importe,fecha,estado,empresa_id,fecha_registro'],
        'empresa'=>['tabla'=>'empresa','id'=>'empresa_id','columnas'=>'empresa_id,razon_social,nombre,eslogan,telefono,celular,correo,rtn,ubicacion,sitioweb,horario,estado'],
        'secuencias'=>['tabla'=>'secuencia_facturacion','id'=>'secuencia_facturacion_id','columnas'=>'secuencia_facturacion_id,empresa_id,cai,prefijo,relleno,incremento,siguiente,rango_inicial,rango_final,fecha_activacion,fecha_limite,activo,documento_id']
    ];

    public function __construct(array $identidad)
    {
        $db=(string)($identidad['db']??'');
        if(!preg_match('/^[a-zA-Z0-9_]+$/D',$db)) throw new DomainException('Base de datos no autorizada.');
        $this->empresa=$identidad['empresa_id']===null?null:(int)$identidad['empresa_id'];
        $peticionAjax=true;
        require_once dirname(__DIR__).'/configGenerales.php';
        require_once dirname(__DIR__).'/mainModel.php';
        $this->db=(new mainModel())->connectionDBLocal($db);
        $this->db->set_charset('utf8mb4');
    }

    public function consultar(string $modulo,int $id,int $pagina,int $limite): array
    {
        if (!isset(self::CATALOGOS[$modulo])) throw new InvalidArgumentException('Módulo no reconocido.');
        $cfg=self::CATALOGOS[$modulo];$pagina=max(1,$pagina);$limite=max(1,min(100,$limite));$offset=($pagina-1)*$limite;
        if($offset>1000000) throw new InvalidArgumentException('Página fuera de rango.');
        $companyScope=in_array($modulo,['productos','facturas','secuencias'],true)&&$this->empresa!==null;
        $where=[];$types='';$values=[];
        if($companyScope || ($modulo==='empresa' && $this->empresa!==null)){$where[]='empresa_id=?';$types.='i';$values[]=$this->empresa;}
        if($id>0){$where[]=$cfg['id'].'=?';$types.='i';$values[]=$id;}
        $condition=$where?' WHERE '.implode(' AND ',$where):'';
        $sql='SELECT '.$cfg['columnas'].' FROM '.$cfg['tabla'].$condition.' ORDER BY '.$cfg['id'].' DESC LIMIT ? OFFSET ?';
        $stmt=$this->db->prepare($sql);if(!$stmt)throw new RuntimeException('No se pudo preparar la consulta.');
        $types.='ii';$values[]=$id>0?1:$limite;$values[]=$id>0?0:$offset;
        $stmt->bind_param($types,...$values);$stmt->execute();$items=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
        if($id>0 && !$items)throw new OutOfBoundsException('Registro no encontrado en esta empresa.');
        return ['registros'=>$items,'pagina'=>$pagina,'limite'=>$limite,'siguiente_pagina'=>$id===0&&count($items)===$limite?$pagina+1:null];
    }

    public function detalleFactura(int $facturaId): array
    {
        $encabezado=$this->consultar('facturas',$facturaId,1,1)['registros'][0];
        $stmt=$this->db->prepare('SELECT facturas_detalle_id,productos_id,cantidad,precio,costo_unitario,isv_valor,isv_valor1,descuento,medida FROM facturas_detalles WHERE facturas_id=? ORDER BY facturas_detalle_id LIMIT 300');
        if(!$stmt)throw new RuntimeException('No se pudo consultar el detalle.');
        $stmt->bind_param('i',$facturaId);$stmt->execute();$encabezado['detalles']=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
        return $encabezado;
    }


    public function buscarDocumentoOperativo(string $tipo, string $texto): array
    {
        if (($this->empresa ?? 0) < 1) throw new DomainException('Empresa no autorizada.');
        $texto = trim($texto);
        if ($texto === '' || mb_strlen($texto) > 100) return [];
        $pattern = '%'.strtr($texto, ['!'=>'!!', '%'=>'!%', '_'=>'!_']).'%';
        switch ($tipo) {
            case 'factura':
                $sql = "SELECT f.facturas_id, f.number, f.fecha, f.estado, f.importe,
                    CONCAT(COALESCE(s.prefijo,''),LPAD(f.number,COALESCE(NULLIF(s.relleno,0),8),'0')) folio
                    FROM facturas f LEFT JOIN secuencia_facturacion s ON s.secuencia_facturacion_id=f.secuencia_facturacion_id AND s.empresa_id=f.empresa_id
                    WHERE f.empresa_id=? AND f.number>0 AND (CAST(f.number AS CHAR)=? OR CONCAT(COALESCE(s.prefijo,''),LPAD(f.number,COALESCE(NULLIF(s.relleno,0),8),'0'))=?)
                    ORDER BY f.fecha DESC LIMIT 5";
                $args = [$this->empresa, $texto, $texto];
                break;
            case 'cliente':
                $sql = "SELECT c.clientes_id, c.nombre, c.estado,
                    (CAST(c.clientes_id AS CHAR)=? OR c.rtn=? OR c.nombre=?) AS exacta
                    FROM clientes c
                    WHERE EXISTS(SELECT 1 FROM facturas f WHERE f.clientes_id=c.clientes_id AND f.empresa_id=?)
                    AND (CAST(c.clientes_id AS CHAR)=? OR c.rtn=? OR c.nombre LIKE ? ESCAPE '!')
                    ORDER BY exacta DESC,c.nombre,c.clientes_id LIMIT 5";
                $args = [$texto, $texto, $texto, $this->empresa, $texto, $texto, $pattern];
                break;
            case 'producto':
                $sql = "SELECT p.productos_id, p.barCode, p.nombre, p.estado, p.almacen_id, p.precio_venta,
                    (p.barCode=? OR p.nombre=?) AS exacta
                    FROM productos p WHERE p.empresa_id=? AND (p.barCode=? OR p.nombre LIKE ? ESCAPE '!')
                    ORDER BY exacta DESC,p.nombre,p.productos_id LIMIT 5";
                $args = [$texto, $texto, $this->empresa, $texto, $pattern];
                break;
            default:
                throw new InvalidArgumentException('Consulta no permitida.');
        }

        $rows = $this->db->execute_query($sql, $args)->fetch_all(MYSQLI_ASSOC);
        if (!empty($rows[0]['exacta'])) {
            return array_values(array_filter($rows, static fn(array $row): bool => (bool) $row['exacta']));
        }
        return $rows;
    }

    public function facturaOperativa(int $id): array
    {
        if (($this->empresa ?? 0) < 1 || $id < 1) throw new OutOfBoundsException();
        $stmt = $this->db->prepare("SELECT f.facturas_id,f.number,f.fecha,f.estado,f.importe,f.clientes_id,
                c.nombre AS cliente_vinculado
            FROM facturas f LEFT JOIN clientes c ON c.clientes_id=f.clientes_id
            WHERE f.empresa_id=? AND f.facturas_id=? AND f.number>0 LIMIT 1");
        $stmt->bind_param('ii', $this->empresa, $id);
        $stmt->execute();
        $factura = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$factura) throw new OutOfBoundsException();
        $stmt = $this->db->prepare("SELECT COUNT(*) cantidad, COALESCE(SUM(importe),0) total
            FROM pagos WHERE empresa_id=? AND facturas_id=? AND estado=1");
        $stmt->bind_param('ii', $this->empresa, $id);
        $stmt->execute();
        $factura['pagos'] = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $stmt = $this->db->prepare("SELECT saldo FROM cobrar_clientes
            WHERE empresa_id=? AND facturas_id=? AND clientes_id=? ORDER BY cobrar_clientes_id DESC LIMIT 1");
        $stmt->bind_param('iii', $this->empresa, $id, $factura['clientes_id']);
        $stmt->execute();
        $factura['saldo'] = $stmt->get_result()->fetch_assoc()['saldo'] ?? null;
        $stmt->close();
        return $factura;
    }

    public function existenciaOperativa(int $producto, int $bodega): ?array
    {
        if (($this->empresa ?? 0) < 1 || $producto < 1 || $bodega < 1) return null;
        $stmt = $this->db->prepare("SELECT a.nombre, SUM(m.cantidad_entrada-m.cantidad_salida) existencia
            FROM almacen a JOIN productos p ON p.empresa_id=a.empresa_id AND p.productos_id=? AND p.estado=1
            LEFT JOIN movimientos m ON m.empresa_id=a.empresa_id AND m.almacen_id=a.almacen_id AND m.productos_id=p.productos_id
            WHERE a.empresa_id=? AND a.almacen_id=? AND a.estado=1 GROUP BY a.almacen_id,a.nombre");
        $stmt->bind_param('iii', $producto, $this->empresa, $bodega);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    public function __destruct(){if(isset($this->db))$this->db->close();}
}
