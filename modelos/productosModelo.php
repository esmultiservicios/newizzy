<?php
// productosModelo.php
require_once __DIR__ . '/../core/mainModel.php';
require_once __DIR__ . '/../core/services/IzzyUnidadesProducto.php';
require_once __DIR__ . '/../core/services/IzzyFichaComercial.php';

class productosModelo extends mainModel{
    private function estacionProducto(mysqli $db, array $datos): array
    {
        $estacion = $datos['estacion'] ?? null;
        if ($estacion === null) return [];
        if (!$db->query("SHOW COLUMNS FROM productos LIKE 'estacion'")->num_rows) {
            if ($estacion === 'ninguna') return [];
            throw new DomainException('Actualiza el esquema de Restaurante antes de asignar la estación.');
        }
        return ['estacion'=>$estacion];
    }

    private function descripcionEnriquecida(mysqli $db, array $datos): array
    {
        if (!array_key_exists('descripcion_html', $datos)) {
            return [];
        }
        if (!$db->query("SHOW COLUMNS FROM productos LIKE 'descripcion_html'")->num_rows) {
            $html = $datos['descripcion_html'];
            if ($html !== null && $html !== strip_tags($html)) {
                throw new DomainException('Aplica la migración producto-descripcion-enriquecida para guardar el formato.');
            }
            return [];
        }
        return ['descripcion_html' => $datos['descripcion_html']];
    }

    protected function agregar_productos_modelo($datos){
        $db = $this->connection();
        $db->begin_transaction();
        try {
            $ultimo = $db->query('SELECT productos_id FROM productos ORDER BY productos_id DESC LIMIT 1 FOR UPDATE')->fetch_row();
            $id = (int)($ultimo[0] ?? 0) + 1;
            $campos = [
                'productos_id'=>$id,'barCode'=>$datos['bar_code_product'],'almacen_id'=>$datos['almacen_id'],
                'medida_id'=>$datos['medida_id'],'categoria_id'=>$datos['categoria_id'],'nombre'=>$datos['nombre'],
                'descripcion'=>$datos['descripcion'],'tipo_producto_id'=>$datos['tipo_producto'],
                'precio_compra'=>$datos['precio_compra'],'porcentaje_venta'=>$datos['porcentaje_venta'],
                'precio_venta'=>$datos['precio_venta'],'cantidad_mayoreo'=>$datos['cantidad_mayoreo'],
                'precio_mayoreo'=>$datos['precio_mayoreo'],'cantidad_minima'=>$datos['cantidad_minima'],
                'cantidad_maxima'=>$datos['cantidad_maxima'],'estado'=>$datos['estado'],'isv_venta'=>$datos['isv_venta'],
                'isv_compra'=>$datos['isv_compra'],'colaborador_id'=>$datos['colaborador_id'],'file_name'=>$datos['file'],
                'empresa_id'=>$datos['empresa'],'fecha_registro'=>$datos['fecha_registro'],
                'id_producto_superior'=>0,'restaurante'=>$datos['restaurante'],
                'isv1'=>$datos['isv1'],'isv2'=>$datos['isv2'],
            ] + $this->estacionProducto($db,$datos) + $this->descripcionEnriquecida($db,$datos);
            $columnas=implode(',',array_keys($campos));
            $marcas=implode(',',array_fill(0,count($campos),'?'));
            $db->execute_query("INSERT INTO productos ($columnas) VALUES ($marcas)",array_values($campos));
            if (($datos['inventario_inicial'] ?? 0) > 0) {
                require_once __DIR__.'/../core/facturasRestaurante/facturasRestauranteModelo.php';
                (new facturasRestauranteModelo())->registrarEntradaInventarioRestaurante([
                    'productos_id'=>$id,'almacen_id'=>$datos['almacen_id'],'cantidad'=>$datos['inventario_inicial'],
                    'fecha_vencimiento'=>$datos['vencimiento'],'comentario'=>'Inventario inicial al registrar producto',
                ],$db);
            }
            if (isset($datos['equivalencias'])) {
                (new IzzyUnidadesProducto($db, (int)$datos['empresa']))->guardar($id, $datos['equivalencias']);
            }
            if (isset($datos['ficha_comercial'])) {
                (new IzzyFichaComercial($db,(int)$datos['empresa'],(int)$_SESSION['users_id_sd']))
                    ->guardar($id,$datos['ficha_comercial']);
            }
            $db->commit();
            return $id;
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        } finally {
            $db->close();
        }
    }

    protected function agregar_movimientos_productos_modelo($datos){
        $movimientos_id = mainModel::correlativo("movimientos_id", "movimientos");
        $documento = "Entrada Productos ".$movimientos_id;
        $insert = "INSERT INTO movimientos 
            VALUES(
                '$movimientos_id','".$datos['productos_id']."','$documento','".$datos['cantidad_entrada']."',
            '".$datos['cantidad_salida']."','".$datos['saldo']."','".$datos['empresa']."','".$datos['fecha_registro']."',
            '".$datos['clientes_id']."','".$datos['comentario']."','".$datos['almacen_id']."')";
                
        $result = mainModel::connection()->query($insert) or die(mainModel::connection()->error);
    
        return $result;			
    }
    
    protected function valid_bar_code_productos_modelo($bar_code_product, $empresa){
        $query = "SELECT productos_id FROM productos WHERE barCode = '$bar_code_product' AND empresa_id = '$empresa'";

        $sql = mainModel::connection()->query($query) or die(mainModel::connection()->error);
        
        return $sql;
    }	

    protected function valid_nombre_producto_modelo($nombre, $empresa){
        $query = "SELECT productos_id FROM productos WHERE nombre = '$nombre' AND empresa_id = '$empresa'";

        $sql = mainModel::connection()->query($query) or die(mainModel::connection()->error);
        
        return $sql;
    }			

    protected function edit_productos_modelo($datos){
        $db=$this->connection();
        $empresa = (int)$_SESSION['empresa_id_sd'];
        $producto = (int)$datos['productos_id'];
        $db->begin_transaction();
        try {
            $campos=array_intersect_key($datos,array_flip([
                'nombre','descripcion','precio_compra','porcentaje_venta','precio_venta','precio_mayoreo',
                'cantidad_mayoreo','cantidad_minima','cantidad_maxima','estado','isv_venta','isv_compra',
                'restaurante','isv1','isv2','almacen_id','medida_id','categoria_id',
            ])) + $this->estacionProducto($db,$datos) + $this->descripcionEnriquecida($db,$datos);
            if ($datos['cargarLogo']) $campos['file_name']=$datos['file'];
            $asignaciones=implode(',',array_map(static fn($campo)=>"$campo=?",array_keys($campos)));
            $ok = $db->execute_query("UPDATE productos SET $asignaciones WHERE productos_id=? AND empresa_id=?",
                [...array_values($campos), $producto, $empresa]);
            if (isset($datos['equivalencias'])) {
                (new IzzyUnidadesProducto($db, $empresa))->guardar($producto, $datos['equivalencias']);
            }
            if (isset($datos['ficha_comercial'])) {
                (new IzzyFichaComercial($db,$empresa,(int)$_SESSION['users_id_sd']))
                    ->guardar($producto,$datos['ficha_comercial']);
            }
            $db->commit();
            return $ok;
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        } finally {
            $db->close();
        }
    }

    protected function edit_bodega_productos_modelo($datos){
        $update = "UPDATE productos
        SET				
            almacen_id = '".$datos['bodega']."'			
        WHERE productos_id = '".$datos['productos_id']."'";
        $sql = mainModel::connection()->query($update) or die(mainModel::connection()->error);
        return $sql;			
    }
    
    protected function delete_productos_modelo($productos_id){
        $delete = "DELETE FROM productos WHERE productos_id = '$productos_id'";
        $sql = mainModel::connection()->query($delete) or die(mainModel::connection()->error);
    
        return $sql;			
    }

    protected function valid_productos_movimientos($productos_id){
        $query = "SELECT movimientos_id  
            FROM movimientos 
            WHERE productos_id = '$productos_id'";
        $sql = mainModel::connection()->query($query) or die(mainModel::connection()->error);
        
        return $sql;			
    }		
    
    protected function consultar_codigo_producto($producto){
        $query = "SELECT productos_id
            FROM productos
            WHERE nombre = '$producto'";
            
        $sql = mainModel::connection()->query($query) or die(mainModel::connection()->error);
        
        return $sql;					
    }


    protected function tipo_producto_modelo($productos_id){
        $result = mainModel::getTipoProducto($productos_id);
        
        return $result;			
    }	
    
    public function getTotalProductosRegistrados() {
        try {
            // Obtener conexión a la base de datos
            $conexion = $this->connection();
            
            // Consulta SQL para contar clientes activos (ajusta según tu esquema de BD)
            $query = "SELECT COUNT(productos_id) AS total FROM productos WHERE estado = 1";
            
            // Ejecutar consulta
            $resultado = $conexion->query($query);
            
            if (!$resultado) {
                throw new Exception("Error al contar clientes: " . $conexion->error);
            }
            
            // Obtener el total
            $fila = $resultado->fetch_assoc();
            return (int)$fila['total'];
            
        } catch (Exception $e) {
            error_log("Error en getTotalClientesRegistrados: " . $e->getMessage());
            return 0; // Retorna 0 si hay error para no bloquear el sistema
        }
    }		
}