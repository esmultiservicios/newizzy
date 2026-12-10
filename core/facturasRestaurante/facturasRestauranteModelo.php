<?php
// core/facturasRestaurante/facturasRestauranteModelo.php
require_once __DIR__ . '/../mainModel.php';
require_once __DIR__ . '/../services/IzzyInventario.php';
require_once __DIR__ . '/../services/IzzyRecetas.php';
require_once __DIR__ . '/../services/IzzyCombosVenta.php';
require_once __DIR__ . '/../services/IzzyCanalesProducto.php';

class facturasRestauranteModelo extends mainModel {

    /* ===== Helpers de sesión ===== */
    protected function empresaId()     { return intval($_SESSION['empresa_id_sd'] ?? 1); }
    protected function usuarioId()     { return (int)($_SESSION['users_id_sd'] ?? $_SESSION['user_sd'] ?? 1); }
    protected function colaboradorId() { return intval($_SESSION['colaborador_id_sd'] ?? 1); }
    protected function aperturaId()    { return intval($_SESSION['apertura_id_sd'] ?? 0); } // 0 si no hay caja abierta

    /* ===== Cache columnas (para manejar categoria.estacion opcional) ===== */
    private $columnCache = [];
    protected function hasColumn(string $table, string $column): bool {
        $k = $table.'.'.$column;
        if (isset($this->columnCache[$k])) return $this->columnCache[$k];

        // Usar INFORMATION_SCHEMA con prepared statements (SHOW no soporta placeholders)
        $sql = "SELECT 1
                FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = ?
                AND COLUMN_NAME = ?
                LIMIT 1";
        $rs = $this->ejecutar_consulta_simple_preparada($sql, "ss", [$table, $column]);
        $ok = ($rs && $rs->num_rows > 0);

        $this->columnCache[$k] = $ok;
        return $ok;
    }

    /** Cache de existencia de tablas opcionales del módulo */
    private $tableCache = [];
    protected function hasTable(string $table): bool {
        if (isset($this->tableCache[$table])) return $this->tableCache[$table];
        $rs = $this->ejecutar_consulta_simple_preparada(
            "SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? LIMIT 1",
            "s", [$table]
        );
        $ok = ($rs && $rs->num_rows > 0);
        $this->tableCache[$table] = $ok;
        return $ok;
    }

    /* ===== Sanitizador ===== */
    public function cleanString($str){ return parent::cleanString($str); }

    /* ===== ISV ===== */
    protected function getISVActivosMap(?mysqli $db = null) {
        return $this->consultarTasasISV(false, $db);
    }

    private function consultarTasasISV(bool $valoresRegistrados, ?mysqli $db = null): array {
        require_once __DIR__.'/../services/IzzyTasasFiscales.php';
        return IzzyTasasFiscales::ventas($db ?? $this->connection(), $valoresRegistrados);
    }

    public function obtenerISVTiposPublico(bool $valoresRegistrados = false) {
        $m = $valoresRegistrados ? $this->consultarTasasISV(true) : $this->getISVActivosMap();
        return [['id'=>1,'valor'=>$m[1]??0],['id'=>2,'valor'=>$m[2]??0]];
    }

    /* ===== Mesas ===== */
    public function obtenerMesas() {
        $empresaId = $this->empresaId();

        // La ocupación real se deriva de una factura ABIERTA asociada a la mesa.
        // Esto corrige estados viejos que podían quedar guardados como "ocupada" aunque ya no existiera cuenta abierta.
        $abiertas = [];
        if ($this->hasTable('factura_restaurante_cuentas')) {
            $fechaOriginal = "CASE WHEN rc.fecha_actualizacion IS NULL OR rc.fecha_actualizacion = rc.fecha_registro
                                  THEN rc.fecha_registro END";
            $inicio = $this->hasColumn('factura_restaurante_cuentas', 'fecha_ocupacion')
                ? "COALESCE(rc.fecha_ocupacion, $fechaOriginal)" : $fechaOriginal;
            $qa = $this->ejecutar_consulta_simple_preparada(
                "SELECT rc.mesa_id,
                    TIMESTAMPDIFF(MINUTE,MIN(CASE
                        WHEN ($inicio) BETWEEN f.fecha_registro AND NOW()
                        THEN ($inicio) END),NOW()) minutos
                 FROM factura_restaurante_cuentas rc
                 INNER JOIN facturas f ON f.facturas_id=rc.factura_id AND f.empresa_id=rc.empresa_id
                 WHERE rc.empresa_id=? AND rc.estado='abierta' AND rc.mesa_id>0 AND f.estado=1
                 GROUP BY rc.mesa_id",
                "i", [$empresaId]
            );
            if ($qa) while($a=$qa->fetch_assoc()) $abiertas[(int)$a['mesa_id']] = $a['minutos'] === null ? null : (int)$a['minutos'];
        }

        $reservas=[];
        if ($this->hasTable('mesas_reservas')) {
            $rr = $this->ejecutar_consulta_simple_preparada(
                "SELECT r.mesa_reserva_id, r.mesa_id, r.clientes_id, r.fecha_reserva, r.hora_reserva,
                        r.personas, r.notas, c.nombre AS cliente_nombre, c.rtn AS cliente_rtn
                 FROM mesas_reservas r
                 LEFT JOIN clientes c ON c.clientes_id=r.clientes_id
                 WHERE r.empresa_id=? AND r.estado='activa'",
                "i", [$empresaId]
            );
            if ($rr) while($q=$rr->fetch_assoc()) $reservas[(int)$q['mesa_id']]=$q;
        }

        $rs = $this->ejecutar_consulta_simple_preparada(
            "SELECT mesa_id AS id, numero, capacidad, ubicacion, estado
             FROM mesas
             WHERE empresa_id = ?
             ORDER BY numero+0, numero ASC",
            "i", [$empresaId]
        );

        $out=[];
        if (!$rs) return $out;

        while($r=$rs->fetch_assoc()){
            $id=(int)$r['id'];
            $res=$reservas[$id] ?? null;
            $estadoBD=strtolower(trim((string)($r['estado'] ?? 'disponible')));
            $tieneCuenta=array_key_exists($id,$abiertas);

            if ($estadoBD === 'mantenimiento') {
                $estado = 'mantenimiento';
            } elseif ($tieneCuenta) {
                $estado = 'ocupada';
            } elseif ($res) {
                $estado = 'reservada';
            } else {
                $estado = 'disponible';
            }

            $out[]=[
                'id'=>$id,
                'numero'=>$r['numero'],
                'capacidad'=>(int)$r['capacidad'],
                'ubicacion'=>$r['ubicacion'],
                'estado'=>$estado,
                'tiene_cuenta_abierta'=>$tieneCuenta ? 1 : 0,
                'minutos_ocupada'=>$abiertas[$id] ?? null,
                'reserva'=>$res ? [
                    'mesa_reserva_id'=>(int)$res['mesa_reserva_id'],
                    'clientes_id'=>(int)$res['clientes_id'],
                    'cliente_nombre'=>$res['cliente_nombre'] ?? '',
                    'cliente_rtn'=>$res['cliente_rtn'] ?? '',
                    'fecha_reserva'=>$res['fecha_reserva'] ?? '',
                    'hora_reserva'=>$res['hora_reserva'] ?? '',
                    'personas'=>(int)($res['personas'] ?? 0),
                    'notas'=>$res['notas'] ?? ''
                ] : null,
            ];
        }
        return $out;
    }

    public function guardarMesa($numero,$capacidad,$ubicacion){
        $numero = $this->cleanString($numero);
        if($numero===''){ return ['status'=>false,'message'=>'Número requerido']; }
    
        $dup = $this->ejecutar_consulta_simple_preparada(
            "SELECT 1 FROM mesas WHERE numero=? AND empresa_id=?", "si", [$numero,$this->empresaId()]);
        if($dup && $dup->num_rows){ return ['status'=>false,'message'=>'Ya existe una mesa con ese número']; }
    
        $db=$this->connection();
        try {
            $ubicacion=trim($ubicacion) ?: 'Interior';
            if (mb_strlen($numero)>20 || mb_strlen($ubicacion)>80 || (int)$capacidad<1)
                throw new DomainException('Revise el nombre, el salón y la capacidad de la mesa.');
            $db->execute_query("INSERT INTO mesas(numero,capacidad,ubicacion,estado,colaborador_id,empresa_id)
                VALUES(?,?,?,'disponible',?,?)",[$numero,(int)$capacidad,$ubicacion,$this->colaboradorId(),$this->empresaId()]);
            return ['status'=>true,'id'=>$db->insert_id,'message'=>'Mesa guardada'];
        } catch (Throwable $e) {
            return ['status'=>false,'message'=>$e instanceof DomainException ? $e->getMessage() : 'No se pudo registrar la mesa. Revise el número y el salón.'];
        }
    }

    public function actualizarMesa($mesa_id,$numero,$capacidad,$ubicacion,$estado=''){
        $id=(int)$mesa_id;
        $empresa=$this->empresaId();
        $numero=trim($this->cleanString($numero));
        $ubicacion=trim($this->cleanString($ubicacion)) ?: 'Interior';
        if ($id<=0 || $numero==='' || mb_strlen($numero)>20 || mb_strlen($ubicacion)>80 || (int)$capacidad<1)
            return ['status'=>false,'message'=>'Revise el nombre, el salón y la capacidad de la mesa.'];
        $db=$this->connection();
        $db->begin_transaction();
        try {
            $mesa=$this->bloquearMesa($db,$id);
            $reserva=$db->execute_query("SELECT personas FROM mesas_reservas WHERE empresa_id=? AND mesa_id=? AND estado='activa' FOR UPDATE",[$empresa,$id])->fetch_assoc();
            if ($reserva && (int)$reserva['personas']>(int)$capacidad) throw new DomainException('La capacidad es inferior a la reserva.');
            $nuevo=$mesa['estado'];
            if (in_array($estado,['disponible','mantenimiento'],true)) {
                if ($reserva || $this->mesaConCuenta($db,$id)) {
                    if ($estado==='mantenimiento') throw new DomainException('La mesa tiene una reserva o cuenta abierta.');
                } else $nuevo=$estado;
            }
            $db->execute_query('UPDATE mesas SET numero=?,capacidad=?,ubicacion=?,estado=? WHERE mesa_id=? AND empresa_id=?',
                [$numero,(int)$capacidad,$ubicacion,$nuevo,$id,$empresa]);
            $db->commit();
            return ['status'=>true,'message'=>'Mesa actualizada correctamente'];
        } catch (Throwable $e) {
            $db->rollback();
            return ['status'=>false,'message'=>$e instanceof DomainException ? $e->getMessage() : 'Revise el salón y que el número no esté repetido.'];
        }
    }

    public function distribuirMesas(array $origen,string $destino): array {
        $destino=trim($destino);
        if (!$origen || $destino==='' || mb_strlen($destino)>80 || preg_match('/[[:cntrl:]]/u',$destino))
            return ['status'=>false,'message'=>'Seleccione las mesas e indique el salón de destino.'];
        ksort($origen,SORT_NUMERIC);
        $db=$this->connection();
        $db->begin_transaction();
        try {
            foreach ($origen as $id=>$anterior) {
                if (!is_int($id) || $id<1 || !is_string($anterior)) throw new DomainException('Selección de mesas inválida.');
                $mesa=$this->bloquearMesa($db,$id);
                if ((string)$mesa['ubicacion']!==$anterior)
                    throw new DomainException('El salón cambió mientras editaba. Actualice las mesas antes de continuar.');
                $db->execute_query('UPDATE mesas SET ubicacion=? WHERE empresa_id=? AND mesa_id=?',
                    [$destino,$this->empresaId(),$id]);
            }
            $db->commit();
            return ['status'=>true,'message'=>'Distribución de mesas actualizada.'];
        } catch (Throwable $e) {
            $db->rollback();
            return ['status'=>false,'message'=>$e instanceof DomainException ? $e->getMessage() : 'No se pudo guardar la distribución.'];
        }
    }

    private function bloquearMesa(mysqli $db,int $id): array {
        $mesa=$db->execute_query('SELECT estado,capacidad,ubicacion FROM mesas WHERE empresa_id=? AND mesa_id=? FOR UPDATE',
            [$this->empresaId(),$id])->fetch_assoc();
        if (!$mesa) throw new DomainException('Mesa no encontrada.');
        return $mesa;
    }

    private function mesaConCuenta(mysqli $db,int $id): bool {
        return (bool)$db->execute_query("SELECT 1 FROM factura_restaurante_cuentas rc JOIN facturas f
            ON f.facturas_id=rc.factura_id AND f.empresa_id=rc.empresa_id
            WHERE rc.empresa_id=? AND rc.mesa_id=? AND rc.estado='abierta' AND f.estado=1 LIMIT 1",
            [$this->empresaId(),$id])->num_rows;
    }

    /**
     * Elimina una mesa únicamente cuando todavía no tiene historial operativo.
     * Si ya fue utilizada, debe conservarse por trazabilidad y colocarse en
     * mantenimiento desde Editar mesa.
     */
    public function eliminarMesa($mesa_id){
        $mesaId = (int)$mesa_id;
        $empresaId = $this->empresaId();

        if ($mesaId <= 0) {
            return ['status'=>false,'message'=>'La mesa indicada no es válida.'];
        }

        $cn = $this->connection();
        if (!$cn) {
            return ['status'=>false,'message'=>'No se pudo conectar con la base de datos.'];
        }

        try {
            $cn->begin_transaction();

            $stmt = $cn->prepare("SELECT numero, estado FROM mesas WHERE mesa_id=? AND empresa_id=? LIMIT 1 FOR UPDATE");
            if (!$stmt) throw new RuntimeException('No se pudo validar la mesa.');
            $stmt->bind_param('ii', $mesaId, $empresaId);
            $stmt->execute();
            $rs = $stmt->get_result();
            $mesa = $rs ? $rs->fetch_assoc() : null;
            $stmt->close();

            if (!$mesa) {
                $cn->rollback();
                return ['status'=>false,'message'=>'La mesa no existe o no pertenece a la empresa actual.'];
            }

            $estado = strtolower(trim((string)($mesa['estado'] ?? 'disponible')));
            if (in_array($estado, ['ocupada','reservada'], true)) {
                $cn->rollback();
                return ['status'=>false,'message'=>'No puede eliminar una mesa ocupada o reservada. Libérela o cancele la reserva primero.'];
            }

            $referenciada = false;
            $checks = [];

            if ($this->hasTable('factura_restaurante_cuentas')) {
                $checks[] = "SELECT 1 FROM factura_restaurante_cuentas WHERE empresa_id=? AND mesa_id=? LIMIT 1";
            }
            if ($this->hasTable('mesas_reservas')) {
                $checks[] = "SELECT 1 FROM mesas_reservas WHERE empresa_id=? AND mesa_id=? LIMIT 1";
            }
            if ($this->hasTable('factura_comanda')) {
                $checks[] = "SELECT 1 FROM factura_comanda fc INNER JOIN facturas f ON f.facturas_id=fc.factura_id WHERE f.empresa_id=? AND fc.mesa_id=? LIMIT 1";
            }

            foreach ($checks as $sql) {
                $check = $cn->prepare($sql);
                if (!$check) continue;
                $check->bind_param('ii', $empresaId, $mesaId);
                $check->execute();
                $checkRs = $check->get_result();
                $tiene = $checkRs && $checkRs->num_rows > 0;
                $check->close();
                if ($tiene) { $referenciada = true; break; }
            }

            if ($referenciada) {
                $cn->rollback();
                return [
                    'status'=>false,
                    'message'=>'Esta mesa ya tiene historial. Para conservar la trazabilidad no puede eliminarse; edítela y colóquela en Mantenimiento.'
                ];
            }

            $del = $cn->prepare("DELETE FROM mesas WHERE mesa_id=? AND empresa_id=? LIMIT 1");
            if (!$del) throw new RuntimeException('No se pudo preparar la eliminación de la mesa.');
            $del->bind_param('ii', $mesaId, $empresaId);
            $ok = $del->execute();
            $afectadas = $del->affected_rows;
            $error = $del->error;
            $del->close();

            if (!$ok || $afectadas !== 1) {
                throw new RuntimeException($error ?: 'No se pudo eliminar la mesa.');
            }

            $cn->commit();
            return ['status'=>true,'message'=>'Mesa eliminada correctamente.'];
        } catch (Throwable $e) {
            try { $cn->rollback(); } catch (Throwable $ignored) {}
            return ['status'=>false,'message'=>'No se pudo eliminar la mesa: '.$e->getMessage()];
        }
    }

    /**
     * Facturas emitidas desde Restaurante. Se usa como punto de entrada a la
     * misma Nota de Crédito fiscal que utiliza Facturación normal.
     */
    public function obtenerFacturasEmitidasRestaurante($buscar='', $limite=100){
        $empresaId = $this->empresaId();
        $buscar = trim((string)$buscar);
        $limite = max(10, min(200, (int)$limite));

        if (!$this->hasTable('factura_restaurante_cuentas')) {
            return ['status'=>true,'facturas'=>[]];
        }

        $base = "SELECT DISTINCT
                    f.facturas_id, f.fecha, f.number, f.importe, f.estado,
                    c.nombre AS cliente, c.rtn,
                    sf.prefijo, sf.relleno
                 FROM factura_restaurante_cuentas rc
                 INNER JOIN facturas f ON f.facturas_id=rc.factura_id AND f.empresa_id=rc.empresa_id
                 LEFT JOIN clientes c ON c.clientes_id=f.clientes_id
                 LEFT JOIN secuencia_facturacion sf ON sf.secuencia_facturacion_id=f.secuencia_facturacion_id
                 WHERE rc.empresa_id=?
                   AND rc.estado='cerrada'
                   AND f.estado IN (2,3)";

        $cn = $this->connection();
        if (!$cn) return ['status'=>false,'message'=>'No se pudo conectar con la base de datos.','facturas'=>[]];

        if ($buscar !== '') {
            $sql = $base . " AND (c.nombre LIKE ? OR c.rtn LIKE ? OR CAST(f.number AS CHAR) LIKE ? OR CONCAT(COALESCE(sf.prefijo,''),LPAD(f.number,GREATEST(COALESCE(sf.relleno,1),1),'0')) LIKE ?) ORDER BY f.fecha DESC,f.facturas_id DESC LIMIT ?";
            $stmt = $cn->prepare($sql);
            if (!$stmt) return ['status'=>false,'message'=>'No se pudo preparar la consulta de facturas.','facturas'=>[]];
            $like = '%'.$buscar.'%';
            $stmt->bind_param('issssi',$empresaId,$like,$like,$like,$like,$limite);
        } else {
            $sql = $base . " ORDER BY f.fecha DESC,f.facturas_id DESC LIMIT ?";
            $stmt = $cn->prepare($sql);
            if (!$stmt) return ['status'=>false,'message'=>'No se pudo preparar la consulta de facturas.','facturas'=>[]];
            $stmt->bind_param('ii',$empresaId,$limite);
        }

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            return ['status'=>false,'message'=>$error ?: 'No se pudieron consultar las facturas.','facturas'=>[]];
        }

        $rs = $stmt->get_result();
        $out = [];
        while ($rs && ($r=$rs->fetch_assoc())) {
            $relleno = max(1,(int)($r['relleno'] ?? 1));
            $numero = trim((string)($r['prefijo'] ?? '')) . str_pad((string)((int)$r['number']),$relleno,'0',STR_PAD_LEFT);
            $out[] = [
                'facturas_id'=>(int)$r['facturas_id'],
                'fecha'=>(string)$r['fecha'],
                'numero'=>$numero,
                'cliente'=>(string)($r['cliente'] ?? 'Consumidor Final'),
                'rtn'=>(string)($r['rtn'] ?? ''),
                'importe'=>(float)$r['importe'],
                'estado'=>(int)$r['estado'],
                'estado_texto'=>(int)$r['estado']===3 ? 'Crédito' : 'Pagada'
            ];
        }
        $stmt->close();
        return ['status'=>true,'facturas'=>$out];
    }

    /* ===== Catálogo ===== */

    /** Solo categorías con productos restaurante=1; incluye estacion SI existe la columna */
    public function obtenerCategoriasProductos($estacion = 'todas'){
        // ¿La tabla categoria tiene columna 'estacion'?
        $tieneEst = $this->hasColumn('categoria','estacion');
    
        // Valor a devolver en 'estacion'
        $selEst = $tieneEst
            ? "LOWER(TRIM(COALESCE(NULLIF(c.estacion,''),'ninguna')))"
            : "'ninguna'";
    
        // WHERE base
        $where = "WHERE c.estado = 1";
    
        // Filtrar por estación según el parámetro
        if ($tieneEst) {
            if ($estacion === 'cocina') {
                $where .= " AND LOWER(TRIM(c.estacion)) = 'cocina'";
            } elseif ($estacion === 'barra') {
                $where .= " AND LOWER(TRIM(c.estacion)) = 'barra'";
            } elseif ($estacion === 'todas') {
                // IMPORTANT: incluir solo cocina y barra, excluir 'ninguna'
                $where .= " AND LOWER(TRIM(c.estacion)) IN ('cocina','barra')";
            }
            // cualquier otro valor/por defecto no agrega filtro extra
        }
    
        $sql = "SELECT
                    c.categoria_id AS id,
                    c.nombre,
                    {$selEst} AS estacion
                FROM categoria AS c
                {$where}
                ORDER BY c.nombre ASC";
    
        $rs = $this->ejecutar_consulta_simple($sql);
    
        $out = [];
        while ($r = $rs->fetch_assoc()){
            $est = strtolower(trim($r['estacion'] ?? 'ninguna'));
            if (!in_array($est, ['cocina','barra','ninguna'], true)) {
                $est = 'ninguna';
            }
            $out[] = [
                'id'       => (int)$r['id'],
                'nombre'   => $r['nombre'],
                'estacion' => $est,
            ];
        }
        return $out;
    }    
         
    /** Guardar categoría (requiere estacion cocina|barra si existe la columna) */
    public function guardarCategoria($nombre, $estacion){
        $nombre   = $this->cleanString($nombre);
        $estacion = strtolower($this->cleanString($estacion));

        if ($nombre === '') {
            return ['status'=>false,'message'=>'Nombre requerido'];
        }
        if (!in_array($estacion, ['cocina','barra'], true)) {
            return ['status'=>false,'message'=>'Seleccione estación válida (cocina o barra)'];
        }

        $dup = $this->ejecutar_consulta_simple_preparada(
            "SELECT 1 FROM categoria WHERE nombre=? LIMIT 1", "s", [$nombre]
        );
        if ($dup && $dup->num_rows) {
            return ['status'=>false,'message'=>'La categoría ya existe'];
        }

        $id = mainModel::correlativo("categoria_id","categoria");

        if ($this->hasColumn('categoria','estacion')) {
            $ok = $this->ejecutar_consulta_simple_preparada(
                "INSERT INTO categoria(categoria_id,nombre,estacion,estado,fecha_registro) 
                VALUES(?, ?, ?, 1, NOW())",
                "iss",
                [$id,$nombre,$estacion]
            );
        } else {
            // Si tu esquema SIEMPRE tiene columna 'estacion', esto no ocurrirá,
            // pero lo dejamos por compatibilidad.
            $ok = $this->ejecutar_consulta_simple_preparada(
                "INSERT INTO categoria(categoria_id,nombre,estado,fecha_registro) 
                VALUES(?, ?, 1, NOW())",
                "is",
                [$id,$nombre]
            );
        }

        return $ok ? ['status'=>true,'categoria_id'=>$id]
                : ['status'=>false,'message'=>'No se pudo guardar la categoría'];
    }

    /** Actualizar categoría con mensajes claros y sin falsos errores */
    public function actualizarCategoria($categoria_id, $nombre, $estacion){
        $categoria_id = intval($categoria_id);
        $nombre   = $this->cleanString($nombre);
        $estacion = strtolower($this->cleanString($estacion));

        if ($categoria_id <= 0 || $nombre === '') {
            return ['status'=>false,'message'=>'Datos inválidos'];
        }
        $usaEstacion = $this->hasColumn('categoria','estacion');
        if ($usaEstacion && !in_array($estacion, ['cocina','barra'], true)) {
            return ['status'=>false,'message'=>'Seleccione estación válida (cocina o barra)'];
        }

        // 1) Cargar valores actuales para detectar "sin cambios"
        $curr = $this->ejecutar_consulta_simple_preparada(
            $usaEstacion
                ? "SELECT nombre, estacion FROM categoria WHERE categoria_id=? LIMIT 1"
                : "SELECT nombre FROM categoria WHERE categoria_id=? LIMIT 1",
            "i",
            [$categoria_id]
        );
        if (!$curr || !$curr->num_rows) {
            return ['status'=>false,'message'=>'Categoría no encontrada'];
        }
        $row = $curr->fetch_assoc();
        if ($usaEstacion) {
            $actualIgual = (strcasecmp($row['nombre'] ?? '', $nombre) === 0)
                        && (strcasecmp($row['estacion'] ?? '', $estacion) === 0);
        } else {
            $actualIgual = (strcasecmp($row['nombre'] ?? '', $nombre) === 0);
        }
        if ($actualIgual) {
            // Nada cambió: éxito “silencioso”
            return ['status'=>true,'message'=>'Sin cambios'];
        }

        // 2) Chequear duplicado EXCLUYENDO el propio ID
        if ($usaEstacion) {
            $dup = $this->ejecutar_consulta_simple_preparada(
                "SELECT 1 FROM categoria WHERE nombre=? AND estacion=? AND categoria_id<>? LIMIT 1",
                "ssi",
                [$nombre, $estacion, $categoria_id]
            );
        } else {
            $dup = $this->ejecutar_consulta_simple_preparada(
                "SELECT 1 FROM categoria WHERE nombre=? AND categoria_id<>? LIMIT 1",
                "si",
                [$nombre, $categoria_id]
            );
        }
        if ($dup && $dup->num_rows) {
            return [
                'status'=>false,
                'message'=>'Ya existe una categoría con ese nombre' . ($usaEstacion ? ' en esa estación' : '')
            ];
        }

        // 3) Ejecutar UPDATE
        if ($usaEstacion) {
            $res = $this->ejecutar_consulta_simple_preparada(
                "UPDATE categoria SET nombre=?, estacion=? WHERE categoria_id=?",
                "ssi",
                [$nombre, $estacion, $categoria_id]
            );
        } else {
            $res = $this->ejecutar_consulta_simple_preparada(
                "UPDATE categoria SET nombre=? WHERE categoria_id=?",
                "si",
                [$nombre, $categoria_id]
            );
        }

        // 4) Si falló el UPDATE, re-verifica por si es un choque de índice único
        if ($res === false) {
            if ($usaEstacion) {
                $dup2 = $this->ejecutar_consulta_simple_preparada(
                    "SELECT 1 FROM categoria WHERE nombre=? AND estacion=? AND categoria_id<>? LIMIT 1",
                    "ssi",
                    [$nombre, $estacion, $categoria_id]
                );
            } else {
                $dup2 = $this->ejecutar_consulta_simple_preparada(
                    "SELECT 1 FROM categoria WHERE nombre=? AND categoria_id<>? LIMIT 1",
                    "si",
                    [$nombre, $categoria_id]
                );
            }
            if ($dup2 && $dup2->num_rows) {
                return [
                    'status'=>false,
                    'message'=>'Ya existe una categoría con ese nombre' . ($usaEstacion ? ' en esa estación' : '')
                ];
            }
            return ['status'=>false,'message'=>'No se pudo actualizar la categoría'];
        }

        // 5) Éxito (aunque affected_rows sea 0, ya filtramos “sin cambios” arriba)
        return ['status'=>true,'message'=>'Categoría actualizada'];
    }
    /** Heurística de estación cuando no está definida */
    protected function esParaCocinaHeuristica($catNombre, $prodNombre){
        $s = mb_strtolower($catNombre.' '.$prodNombre,'UTF-8');
        $keysCocina = ['comida','plato','menu','menú','almuerzo','desayuno','cena','pollo','carne','pescado','sopa','pasta','arroz','taco','tamal','ensalada','frito','asado','parrilla','horno'];
        $keysNo    = ['refresco','soda','gaseosa','bebida','agua','cerveza','vino','licor','café','cafe','té','te','postre','snack'];
        foreach($keysNo as $k){ if(strpos($s,$k)!==false) return false; }
        foreach($keysCocina as $k){ if(strpos($s,$k)!==false) return true; }
        return false;
    }

    /** Trae productos restaurante=1 + flags ISV y estación por categoría si existe */
    public function obtenerProductos(bool $gestion=false, string $canal='pos'){
        $disponibilidad = IzzyCanalesProducto::filtro($this->connection(), $canal, 'p.restaurante');
        $tieneEstCat  = $this->hasColumn('categoria','estacion');
        $tieneEstProd = $this->hasColumn('productos','estacion');
        $catEstSel    = $tieneEstCat ? "LOWER(TRIM(COALESCE(NULLIF(c.estacion,''),'ninguna')))" : "'ninguna'";
        $prodEstSel   = $tieneEstProd ? "LOWER(TRIM(COALESCE(NULLIF(p.estacion,''), $catEstSel, 'ninguna')))" : $catEstSel;

        $receta = "NULL";
        if ($this->hasTable('pos_recetas')) {
            $activa = $this->hasColumn('pos_recetas', 'activa') ? ' AND r.activa=1' : '';
            $receta = "(SELECT CASE WHEN r.modo='preparacion'$activa THEN r.receta_id ELSE NULL END
                FROM pos_recetas r WHERE r.empresa_id=p.empresa_id AND r.productos_id=p.productos_id ORDER BY r.version DESC LIMIT 1)";
        }
        $tieneCombos = $this->hasTable('combos');
        $precio = $tieneCombos ? 'COALESCE(combo.precio_venta,p.precio_venta)' : 'p.precio_venta';
        $comboId = $tieneCombos ? 'combo.combo_id' : 'NULL';
        $joinCombos = $tieneCombos ? 'LEFT JOIN combos combo ON combo.productos_id=p.productos_id AND combo.activo=1' : '';
        $horario=$tieneCombos && $this->hasColumn('combos','hora_hasta')
            ? 'combo.vigente_desde,combo.vigente_hasta,combo.hora_desde,combo.hora_hasta,' : '';
        $sql="SELECT $horario p.productos_id,$receta receta_preparacion_id, $comboId combo_id, p.nombre, p.descripcion, $precio precio_venta,p.precio_compra,
                     p.cantidad_mayoreo, p.precio_mayoreo, p.file_name, p.categoria_id,
                     p.isv_venta, p.isv1, p.isv2, p.tipo_producto_id, p.barCode, p.almacen_id, p.medida_id,
                     COALESCE(me.nombre, 'Und') AS medida,
                     COALESCE(a.nombre, '') AS almacen_nombre, COALESCE(a.facturar_cero,0) AS facturar_cero,
                     c.nombre AS categoria_nombre,
                     $catEstSel AS categoria_estacion,
                     $prodEstSel AS producto_estacion
              FROM productos p
              $joinCombos
              INNER JOIN categoria c ON c.categoria_id = p.categoria_id
              LEFT JOIN medida me ON me.medida_id = p.medida_id
              LEFT JOIN almacen a ON a.almacen_id=p.almacen_id AND a.empresa_id=p.empresa_id
              WHERE p.empresa_id=? AND p.estado=1 AND $disponibilidad
              ORDER BY p.nombre ASC";
        $rs=$this->ejecutar_consulta_simple_preparada($sql, 'i', [$this->empresaId()]);
        $out=[];
        if (!$rs) return $out;
        while($r=$rs->fetch_assoc()){
            if (!$gestion && $r['combo_id'] && !IzzyCombosVenta::vigente($r)) continue;
            $est = strtolower(trim($r['producto_estacion'] ?? 'ninguna'));
            if(!in_array($est,['ninguna','cocina','barra'],true)) $est='ninguna';
            $catEst = strtolower(trim($r['categoria_estacion'] ?? 'ninguna'));
            if(!in_array($catEst,['ninguna','cocina','barra'],true)) $catEst='ninguna';

            $out[]=[
                'productos_id'     => intval($r['productos_id']),
                'receta_preparacion_id' => (int)($r['receta_preparacion_id'] ?? 0),
                'combo_id'         => (int)($r['combo_id'] ?? 0),
                'nombre'           => $r['nombre'],
                'descripcion'      => $r['descripcion'],
                'precio_venta'     => floatval($r['precio_venta']),
                'precio_compra'    => floatval($r['precio_compra']),
                'cantidad_mayoreo' => floatval($r['cantidad_mayoreo']),
                'precio_mayoreo'   => floatval($r['precio_mayoreo']),
                'file_name'        => $r['file_name'],
                'categoria_id'     => intval($r['categoria_id']),
                'categoria_nombre' => $r['categoria_nombre'],
                'isv_venta'        => intval($r['isv_venta']),
                'isv1'             => intval($r['isv1']),
                'isv2'             => intval($r['isv2']),
                'barCode'          => $r['barCode'] ?? '',
                'tipo_producto_id' => (int)$r['tipo_producto_id'],
                'almacen_id'       => intval($r['almacen_id'] ?? 0),
                'medida_id'        => intval($r['medida_id'] ?? 0),
                'medida'           => $r['medida'] ?? 'Und',
                'almacen_nombre'   => $r['almacen_nombre'] ?? '',
                'facturar_cero'    => intval($r['facturar_cero'] ?? 0),
                'estacion'         => $est,
                'categoria_estacion'=> $catEst,
                'para_cocina'      => $est === 'cocina' ? 1 : 0
            ];
        }
        return $out;
    }    

    /** Guardar producto básico para restaurante (con imagen OPCIONAL en la misma petición) */
    private function leerFotoProducto(string $campo = 'imagen_producto'): ?GdImage {
        $file = $_FILES[$campo] ?? null;
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) return null;
        $path = $file['tmp_name'];
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($path) || filesize($path) > 2 * 1024 * 1024) {
            throw new DomainException('Selecciona una fotografía de hasta 2 MB.');
        }
        $info = @getimagesize($path);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!$info || $info['mime'] !== $mime || !in_array($mime, ['image/png','image/jpeg','image/gif','image/webp'], true)
            || $info[0] * $info[1] > 12000000) {
            throw new DomainException('La fotografía debe ser JPG, PNG, GIF o WebP de hasta 12 megapíxeles.');
        }
        $image = @imagecreatefromstring(file_get_contents($path));
        if (!$image) throw new DomainException('No se pudo leer la fotografía.');
        return $image;
    }

    public function prepararImagenPromocion(): ?string {
        $foto = $this->leerFotoProducto('imagen_promocion');
        if (!$foto) return null;
        $escala = min(1, 960 / max(imagesx($foto), imagesy($foto)));
        $imagen = imagescale($foto, max(1,(int)round(imagesx($foto)*$escala)), max(1,(int)round(imagesy($foto)*$escala)));
        if (!$imagen) throw new DomainException('No se pudo preparar la fotografía.');
        imagesavealpha($imagen, true);
        ob_start();
        try {
            $ok = function_exists('imagewebp') ? imagewebp($imagen, null, 82) : imagepng($imagen);
            $imagenCodificada = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (!$ok || !$imagenCodificada || strlen($imagenCodificada) > 2 * 1024 * 1024) {
            throw new DomainException('No se pudo comprimir la fotografía a 2 MB.');
        }
        return $imagenCodificada;
    }

    public function imagenPromocion(int $promoId): ?string {
        return $this->ejecutar_consulta_simple_preparada(
            'SELECT imagen FROM promociones WHERE empresa_id=? AND promo_id=?',
            'ii', [$this->empresaId(), $promoId]
        )->fetch_row()[0] ?? null;
    }

    public function obtenerAlmacenesInventario(){
        $rs=$this->ejecutar_consulta_simple_preparada(
            "SELECT almacen_id,nombre,facturar_cero
             FROM almacen
             WHERE empresa_id=? AND estado=1
             ORDER BY CASE WHEN LOWER(nombre) LIKE '%principal%' THEN 0 ELSE 1 END, almacen_id ASC",
            "i",[$this->empresaId()]
        );
        $out=[];
        if($rs) while($r=$rs->fetch_assoc()){
            $out[]=['almacen_id'=>(int)$r['almacen_id'],'nombre'=>$r['nombre'],'facturar_cero'=>(int)$r['facturar_cero']];
        }
        return $out;
    }

    public function obtenerMedidasInventario(){
        $rs=$this->ejecutar_consulta_simple("SELECT medida_id,nombre,descripcion FROM medida WHERE estado=1 ORDER BY medida_id ASC");
        $out=[];
        if($rs) while($r=$rs->fetch_assoc()){
            $out[]=['medida_id'=>(int)$r['medida_id'],'nombre'=>$r['nombre'],'descripcion'=>$r['descripcion']];
        }
        return $out;
    }

    protected function obtenerAlmacenPrincipalId(){
        $almacenes=$this->obtenerAlmacenesInventario();
        return !empty($almacenes)?(int)$almacenes[0]['almacen_id']:0;
    }

    protected function almacenInventarioValido($almacenId){
        $rs=$this->ejecutar_consulta_simple_preparada(
            "SELECT almacen_id,nombre,facturar_cero FROM almacen WHERE almacen_id=? AND empresa_id=? AND estado=1 LIMIT 1",
            "ii",[(int)$almacenId,$this->empresaId()]
        );
        return ($rs && $rs->num_rows)?$rs->fetch_assoc():null;
    }

    protected function productoInventarioValido($productoId){
        $rs=$this->ejecutar_consulta_simple_preparada(
            "SELECT productos_id,nombre,almacen_id,medida_id,tipo_producto_id FROM productos WHERE productos_id=? AND empresa_id=? AND estado=1 LIMIT 1",
            "ii",[(int)$productoId,$this->empresaId()]
        );
        return ($rs && $rs->num_rows)?$rs->fetch_assoc():null;
    }

    protected function saldoVendibleProductoAlmacen($productoId, $almacenId) {
        $inventario = new IzzyInventario($this->connection(), $this->empresaId());
        return (float)IzzyInventario::decimal($inventario->saldoVendible((int)$productoId, (int)$almacenId));
    }

    protected function esProductoComboActivo($productoId){
        if(!$this->hasTable('combos')) return null;
        $rs=$this->ejecutar_consulta_simple_preparada(
            "SELECT combo_id,version_actual FROM combos WHERE productos_id=? AND activo=1 LIMIT 1",
            "i",[(int)$productoId]
        );
        return ($rs && $rs->num_rows)?$rs->fetch_assoc():null;
    }

    public function obtenerInventarioRestaurante(bool $administracion = false){
        $empresaId=$this->empresaId();
        $alcance = $administracion ? 'p.tipo_producto_id<>2' : 'p.restaurante=1';
        $almacenes=$this->obtenerAlmacenesInventario();
        $medidas=$this->obtenerMedidasInventario();
        $productos=[];
        $rs=$this->ejecutar_consulta_simple_preparada(
            "SELECT p.productos_id,p.nombre,p.file_name,p.barCode,p.cantidad_minima,p.precio_compra,p.precio_venta,
                    ca.nombre categoria,p.almacen_id,p.medida_id,COALESCE(me.nombre,'Und') medida,
                    c.combo_id
             FROM productos p
             LEFT JOIN medida me ON me.medida_id=p.medida_id
             LEFT JOIN categoria ca ON ca.categoria_id=p.categoria_id
             LEFT JOIN combos c ON c.productos_id=p.productos_id AND c.activo=1
             WHERE p.empresa_id=? AND p.estado=1 AND $alcance
             ORDER BY p.nombre ASC",
            "i",[$empresaId]
        );
        if($rs) while($r=$rs->fetch_assoc()){
            $productos[]=[
                'productos_id'=>(int)$r['productos_id'],'nombre'=>$r['nombre'],
                'file_name'=>(string)($r['file_name']??''),
                'codigo'=>$r['barCode'],'categoria'=>$r['categoria'],'minimo'=>(float)$r['cantidad_minima'],
                'costo'=>(float)$r['precio_compra'],'precio'=>(float)$r['precio_venta'],
                'almacen_id'=>(int)$r['almacen_id'],'medida_id'=>(int)$r['medida_id'],'medida'=>$r['medida'],
                'combo_id'=>$r['combo_id']!==null?(int)$r['combo_id']:0
            ];
        }

        $saldos=[];
        $rsS=$this->ejecutar_consulta_simple_preparada(
            "SELECT m.productos_id,m.almacen_id,a.nombre almacen_nombre,a.facturar_cero,
                    COALESCE(SUM(m.cantidad_entrada),0)-COALESCE(SUM(m.cantidad_salida),0) saldo
             FROM movimientos m
             INNER JOIN productos p ON p.productos_id=m.productos_id AND p.empresa_id=m.empresa_id
             LEFT JOIN almacen a ON a.almacen_id=m.almacen_id AND a.empresa_id=m.empresa_id
             WHERE m.empresa_id=? AND p.estado=1 AND $alcance
             GROUP BY m.productos_id,m.almacen_id,a.nombre,a.facturar_cero
             ORDER BY m.productos_id,m.almacen_id",
            "i",[$empresaId]
        );
        if($rsS) while($r=$rsS->fetch_assoc()){
            $saldos[]=[
                'productos_id'=>(int)$r['productos_id'],'almacen_id'=>(int)$r['almacen_id'],
                'almacen_nombre'=>$r['almacen_nombre']??('Almacén #'.$r['almacen_id']),
                'facturar_cero'=>(int)($r['facturar_cero']??0),'saldo'=>(float)$r['saldo']
            ];
        }

        $detalleLotes=[];
        $lotes=null;
        if ($administracion) {
            $lotes=['activos'=>0,'por_vencer'=>0,'vencidos'=>0];
            $rsLotes=$this->ejecutar_consulta_simple_preparada(
                "SELECT l.productos_id,l.almacen_id,a.nombre almacen,l.numero_lote,l.cantidad,l.fecha_vencimiento,
                        DATEDIFF(l.fecha_vencimiento,?) dias
                 FROM lotes l JOIN productos p ON p.productos_id=l.productos_id AND p.empresa_id=l.empresa_id
                 LEFT JOIN almacen a ON a.almacen_id=l.almacen_id AND a.empresa_id=l.empresa_id
                 WHERE l.empresa_id=? AND l.cantidad>0 AND l.estado='Activo' AND p.estado=1 AND $alcance
                 ORDER BY l.fecha_vencimiento IS NULL,l.fecha_vencimiento,l.lote_id",
                'si',[self::fechaFiscalActual()->format('Y-m-d'),$empresaId]);
            while ($l=$rsLotes->fetch_assoc()) {
                $lotes['activos']++;
                $l['alerta']='activo';
                if ($l['dias']!==null && (int)$l['dias']<=7) {
                    $l['alerta']=(int)$l['dias']<0?'vencidos':'por_vencer';
                    $lotes[$l['alerta']]++;
                }
                $detalleLotes[]=$l;
            }
        }
        return ['status'=>true,'almacenes'=>$almacenes,'medidas'=>$medidas,'productos'=>$productos,'saldos'=>$saldos,'detalle_lotes'=>$detalleLotes,'lotes_resumen'=>$lotes,'almacen_principal_id'=>$this->obtenerAlmacenPrincipalId()];
    }

    public function importarLotes(string $csv,int $almacen): array {
        if (strlen($csv)>262144) return ['status'=>false,'message'=>'El archivo supera 256 KB.'];
        $lineas=preg_split('/\R/u',trim($csv));
        $cabecera=ltrim((string)array_shift($lineas),"\xEF\xBB\xBF");
        if ($cabecera!=='codigo,lote,cantidad,vencimiento' || !$lineas || count($lineas)>500)
            return ['status'=>false,'message'=>'Revise el encabezado y use entre 1 y 500 filas.'];
        $filas=[];
        foreach ($lineas as $i=>$linea) {
            $campos=array_map('trim',str_getcsv($linea,',','"',''));
            if (count($campos)!==4 || $campos[0]==='' || $campos[1]==='')
                return ['status'=>false,'message'=>'Revise los campos de la fila '.($i+2).'.'];
            $filas[]=['codigo'=>$campos[0],'numero_lote'=>$campos[1],'cantidad'=>$campos[2],
                'fecha_vencimiento'=>$campos[3],'almacen_id'=>$almacen,'comentario'=>'Importación de lotes'];
        }
        return $this->registrarEntradas($filas,true);
    }

    public function registrarEntradaInventarioRestaurante($data, ?mysqli $conexion = null) {
        return $this->registrarEntradas([$data],false,$conexion);
    }

    private function registrarEntradas(array $filas,bool $importar, ?mysqli $conexion = null): array {
        $db=$conexion ?? $this->connection();
        $empresa=$this->empresaId();
        $fila=0;
        try {
            if (!$conexion) $db->begin_transaction();
            $inventario=new IzzyInventario($db,$empresa);
            if ($importar) {
                foreach ($filas as $i=>$datos) {
                    $fila=$i+2;
                    $ids=$db->execute_query("SELECT p.productos_id FROM productos p WHERE p.empresa_id=?
                        AND p.estado=1 AND p.tipo_producto_id<>2 AND p.barCode=?
                        AND NOT EXISTS (SELECT 1 FROM combos c WHERE c.productos_id=p.productos_id AND c.activo=1) LIMIT 2",
                        [$empresa,$datos['codigo']])->fetch_all();
                    if (count($ids)!==1) throw new DomainException('El código debe identificar un único producto de inventario activo.');
                    $filas[$i]['productos_id']=(int)$ids[0][0];
                }
            }
            $inventario->bloquearProductos(array_column($filas,'productos_id'));
            $inventario->almacen((int)$filas[0]['almacen_id']);
            foreach ($filas as $i=>$data) {
                $fila=$i+2;
                $producto=(int)$data['productos_id'];
                $almacen=(int)$data['almacen_id'];
                $vencimiento=trim((string)($data['fecha_vencimiento'] ?? ''));
                $lote=trim((string)($data['numero_lote'] ?? ''));
                $comentario=trim((string)($data['comentario'] ?? 'Entrada de inventario desde Restaurante'));
                if ($vencimiento !== '') {
                    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $vencimiento);
                    if (!$fecha || $fecha->format('Y-m-d') !== $vencimiento || $vencimiento < date('Y-m-d')) {
                        throw new DomainException('La fecha de vencimiento es inválida o anterior a hoy.');
                    }
                }
                if ($lote !== '' && !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $lote)) {
                    throw new DomainException('El lote admite letras, números, guiones y guiones bajos.');
                }
                if ($vencimiento !== '' && $lote === '') {
                    $lote = 'LOT-' . strtoupper(bin2hex(random_bytes(9)));
                }

                if ($importar && $db->execute_query('SELECT lote_id FROM lotes WHERE empresa_id=? AND numero_lote=? LIMIT 1 FOR UPDATE',
                    [$empresa,$lote])->num_rows) throw new DomainException('Ya existe este lote.');
                $resultado=$inventario->ingresar($producto,$almacen,IzzyInventario::unidades($data['cantidad'] ?? null),
                    'Entrada Restaurante',$comentario,$lote!==''?$lote:null,$vencimiento ?: null);
                $db->execute_query('UPDATE movimientos SET documento=? WHERE movimientos_id=? AND empresa_id=?',
                    ['Movimiento '.$resultado['movimiento_id'],$resultado['movimiento_id'],$empresa]);
            }
            if (!$conexion) $db->commit();
            return $importar ? ['status'=>true,'message'=>count($filas).' lotes registrados.']
                : ['status'=>true,'message'=>'Entrada registrada correctamente',...$resultado];
        } catch (Throwable $error) {
            if ($conexion) throw $error;
            $db->rollback();
            $fallo=(int)$error->getCode()===1062 ? ['status'=>false,'message'=>'El número de lote ya existe.']
                : $this->errorInventarioRestaurante($error);
            if ($importar) $fallo['message']='Importación revertida. Fila '.$fila.'. '.$fallo['message'];
            return $fallo;
        } finally {
            if (!$conexion) $db->close();
        }
    }

    public function transferirInventarioRestaurante($data) {
        $producto = (int)($data['productos_id'] ?? 0);
        $origen = (int)($data['almacen_origen_id'] ?? 0);
        $destino = (int)($data['almacen_destino_id'] ?? 0);
        $comentario = trim((string)($data['comentario'] ?? 'Transferencia desde Restaurante'));
        $db = $this->connection();
        try {
            if ($origen === $destino) throw new DomainException('Selecciona almacenes diferentes.');
            $db->begin_transaction();
            $inventario = new IzzyInventario($db, $this->empresaId());
            $inventario->bloquearProductos([$producto]);
            $almacenOrigen = $inventario->almacen($origen);
            $inventario->almacen($destino);
            $combo = $db->execute_query('SELECT 1 FROM combos WHERE productos_id=? AND activo=1', [$producto])->fetch_row();
            if ($combo) throw new DomainException('Transfiere los componentes del combo. El combo no tiene existencia propia.');
            $referencia = 'TRF-' . strtoupper(bin2hex(random_bytes(9)));
            $documento = 'Transferencia '.$referencia;
            $salida = $inventario->retirar($producto, $origen, IzzyInventario::unidades($data['cantidad'] ?? null),
                $documento, $comentario, 0, (int)$almacenOrigen['facturar_cero'] === 1);
            foreach ($salida['detalle'] as $detalle) {
                $numero = $detalle['lote_id'] ? substr($detalle['numero_lote'], 0, 26).'-'.$referencia : null;
                $inventario->ingresar($producto, $destino, $detalle['unidades'], $documento, $comentario,
                    $numero, $detalle['vencimiento']);
            }
            if (!empty($data['usar_destino_predeterminado'])) {
                $db->execute_query('UPDATE productos SET almacen_id=? WHERE productos_id=? AND empresa_id=?',
                    [$destino, $producto, $this->empresaId()]);
            }
            $saldoDestino = (float)IzzyInventario::decimal($inventario->saldo($producto, $destino));
            $db->commit();
            return ['status'=>true,'message'=>'Transferencia realizada correctamente','referencia'=>$referencia,
                'saldo_origen'=>$salida['saldo_final'],'saldo_destino'=>$saldoDestino];
        } catch (Throwable $error) {
            $db->rollback();
            return $this->errorInventarioRestaurante($error);
        } finally {
            $db->close();
        }
    }

    private function errorInventarioRestaurante(Throwable $error): array {
        if ($error instanceof DomainException) return ['status'=>false,'message'=>$error->getMessage()];
        error_log('IZZY: fallo de inventario de Restaurante. Código '.$error->getCode());
        return ['status'=>false,'message'=>'No se pudo guardar el movimiento de inventario.'];
    }

    public function obtenerLotesInventarioRestaurante($productoId,$almacenId=0){
        $productoId=(int)$productoId; $almacenId=(int)$almacenId; $empresa=$this->empresaId();
        if(!$this->productoInventarioValido($productoId)) return ['status'=>false,'message'=>'Producto inválido','lotes'=>[]];
        $sql="SELECT l.lote_id,l.numero_lote,l.cantidad,l.fecha_vencimiento,l.fecha_ingreso,l.almacen_id,l.estado,a.nombre almacen_nombre,
                    CASE WHEN l.fecha_vencimiento IS NOT NULL AND l.fecha_vencimiento<? THEN 1 ELSE 0 END vencido,
                    CASE WHEN l.fecha_vencimiento IS NULL THEN NULL ELSE DATEDIFF(l.fecha_vencimiento,?) END dias_vencimiento
             FROM lotes l LEFT JOIN almacen a ON a.almacen_id=l.almacen_id AND a.empresa_id=l.empresa_id
             WHERE l.productos_id=? AND l.empresa_id=?";
        $hoy=self::fechaFiscalActual()->format('Y-m-d');
        $types='ssii'; $params=[$hoy,$hoy,$productoId,$empresa];
        if($almacenId>0){ $sql.=' AND l.almacen_id=?'; $types.='i'; $params[]=$almacenId; }
        $sql.=" ORDER BY CASE WHEN l.fecha_vencimiento IS NULL THEN 1 ELSE 0 END,l.fecha_vencimiento,l.fecha_ingreso,l.lote_id";
        $rs=$this->ejecutar_consulta_simple_preparada($sql,$types,$params); $out=[];
        if($rs) while($r=$rs->fetch_assoc()){
            $out[]=['lote_id'=>(int)$r['lote_id'],'numero_lote'=>$r['numero_lote'],'cantidad'=>(float)$r['cantidad'],'fecha_vencimiento'=>$r['fecha_vencimiento'],'fecha_ingreso'=>$r['fecha_ingreso'],'almacen_id'=>(int)$r['almacen_id'],'almacen_nombre'=>$r['almacen_nombre'],'estado'=>$r['estado'],'vencido'=>(int)$r['vencido'],'dias_vencimiento'=>isset($r['dias_vencimiento'])?(int)$r['dias_vencimiento']:null];
        }
        return ['status'=>true,'lotes'=>$out];
    }

    public function obtenerClientes(bool $detalle = false){
        $contacto = $detalle ? ', localidad, telefono, correo' : '';
        $sql="SELECT clientes_id, nombre, rtn AS identificacion $contacto
              FROM clientes WHERE estado=1 ORDER BY nombre ASC";
        $rs=$this->ejecutar_consulta_simple($sql);
        $out=[];
        while($r=$rs->fetch_assoc()){
            $out[]=[
                'clientes_id'=>intval($r['clientes_id']),
                'nombre'=>$r['nombre'],
                'identificacion'=>$r['identificacion'] ?? '',
            ];
            if ($detalle) {
                $out[array_key_last($out)] += array_intersect_key($r, array_flip(['localidad','telefono','correo']));
            }
        }
        return $out;
    }

    /** Guardar cliente básico conforme a tu estructura */
    public function guardarClienteBasico($data){
        $nombre  = $this->cleanString($data['nombre'] ?? '');
        if($nombre===''){ return ['status'=>false,'message'=>'Nombre requerido']; }
    
        $rtn       = $this->cleanString($data['rtn'] ?? '');
        $fecha     = $this->cleanString($data['fecha'] ?? date('Y-m-d'));
        $dept      = intval($data['departamentos_id'] ?? 0);
        $mun       = intval($data['municipios_id'] ?? 0);
        $localidad = $this->cleanString($data['localidad'] ?? '');
        $telefono  = $this->cleanString($data['telefono'] ?? '');
        $correo    = $this->cleanString($data['correo'] ?? '');
        $estado    = intval($data['estado'] ?? 1);
    
        // Campos corporativos
        $empresaTxt = '';
        $eslogan    = '';
        $otraInfo   = '';
        $whatsapp   = '';
    
        $clientes_id = mainModel::correlativo("clientes_id","clientes");
    
        $ok = $this->ejecutar_consulta_simple_preparada(
            "INSERT INTO clientes(
                clientes_id, nombre, rtn, fecha, departamentos_id, municipios_id, localidad,
                telefono, correo, estado, colaboradores_id, fecha_registro,
                empresa, eslogan, otra_informacion, whatsapp
            ) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?)",
            "isssiisssiissss",
            [
                $clientes_id, $nombre, $rtn, $fecha, $dept, $mun, $localidad,
                $telefono, $correo, $estado, $this->colaboradorId(),
                $empresaTxt, $eslogan, $otraInfo, $whatsapp
            ]
        );
    
        return $ok ? ['status'=>true,'cliente'=>['clientes_id'=>$clientes_id,'nombre'=>$nombre,'rtn'=>$rtn]]
                   : ['status'=>false,'message'=>'No se pudo guardar el cliente'];
    }

    /** Actualizar cliente básico */
    public function actualizarClienteBasico($data){
        $clientes_id = intval($data['clientes_id'] ?? 0);
        $nombre  = $this->cleanString($data['nombre'] ?? '');
        if($clientes_id<=0 || $nombre===''){ return ['status'=>false,'message'=>'Datos inválidos']; }

        $rtn       = $this->cleanString($data['rtn'] ?? '');
        $fecha     = $this->cleanString($data['fecha'] ?? date('Y-m-d'));
        $dept      = intval($data['departamentos_id'] ?? 0);
        $mun       = intval($data['municipios_id'] ?? 0);
        $localidad = $this->cleanString($data['localidad'] ?? '');
        $telefono  = $this->cleanString($data['telefono'] ?? '');
        $correo    = $this->cleanString($data['correo'] ?? '');
        $estado    = intval($data['estado'] ?? 1);
        $empresaTxt= $this->cleanString($data['empresa'] ?? '');
        $eslogan   = $this->cleanString($data['eslogan'] ?? '');
        $otraInfo  = $this->cleanString($data['otra_informacion'] ?? '');
        $whatsapp  = $this->cleanString($data['whatsapp'] ?? '');

        $ok = $this->ejecutar_consulta_simple_preparada(
            "UPDATE clientes SET
                nombre=?, rtn=?, fecha=?, departamentos_id=?, municipios_id=?, localidad=?,
                telefono=?, correo=?, estado=?, colaboradores_id=?, empresa=?, eslogan=?, otra_informacion=?, whatsapp=?
             WHERE clientes_id=?",
            "sssiisssiissssi",
            [
                $nombre, $rtn, $fecha, $dept, $mun, $localidad,
                $telefono, $correo, $estado, $this->colaboradorId(),
                $empresaTxt, $eslogan, $otraInfo, $whatsapp,
                $clientes_id
            ]
        );
        return $ok ? ['status'=>true,'message'=>'Cliente actualizado'] : ['status'=>false,'message'=>'No se pudo actualizar el cliente'];
    }

    /* ===== Secuencia con condición de carrera ===== */

    protected function reservarNumeroFactura($empresa_id, $documento_id=1){
        $cnn = $this->connection();
        $cnn->begin_transaction();

        // 1) ¿Hay fallidas?
        $stmt = $cnn->prepare("SELECT id, numero FROM secuencia_factura_fallida WHERE empresa_id=? AND documento_id=? ORDER BY numero ASC LIMIT 1 FOR UPDATE");
        $stmt->bind_param("ii",$empresa_id,$documento_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $fallida = $res->fetch_assoc();
        $stmt->close();

        // obtener secuencia activa
        $s = $cnn->prepare("SELECT * FROM secuencia_facturacion WHERE empresa_id=? AND documento_id=? AND activo=1 LIMIT 1 FOR UPDATE");
        $s->bind_param("ii",$empresa_id,$documento_id);
        $s->execute();
        $rs = $s->get_result();
        if(!$rs->num_rows){
            $cnn->rollback();
            return ['error'=>true,'mensaje'=>'No hay secuencia activa'];
        }
        $seq = $rs->fetch_assoc();
        $s->close();

        if ($fallida) {
            $cnn->query("DELETE FROM secuencia_factura_fallida WHERE id=".intval($fallida['id'])." LIMIT 1");
            $cnn->commit();
            return [
                'error'=>false,
                'data'=>[
                    'secuencia_facturacion_id'=>intval($seq['secuencia_facturacion_id']),
                    'numero'  => intval($fallida['numero']),
                    'prefijo' => $seq['prefijo'],
                    'relleno' => intval($seq['relleno'])
                ],
                'fuente'=>'fallida'
            ];
        }

        // 2) Consumir siguiente
        $siguiente = intval($seq['siguiente']);
        if ($siguiente > intval($seq['rango_final'])) {
            $cnn->rollback();
            return ['error'=>true,'mensaje'=>'Se alcanzó el rango final de la secuencia'];
        }

        $nuevo = $siguiente + intval($seq['incremento']);
        $up = $cnn->prepare("UPDATE secuencia_facturacion SET siguiente=? WHERE secuencia_facturacion_id=?");
        $up->bind_param("ii", $nuevo, $seq['secuencia_facturacion_id']);
        if(!$up->execute()){
            $cnn->rollback();
            return ['error'=>true,'mensaje'=>'No se pudo avanzar secuencia'];
        }
        $up->close();
        $cnn->commit();

        return [
            'error'=>false,
            'data'=>[
                'secuencia_facturacion_id'=>intval($seq['secuencia_facturacion_id']),
                'numero'  => $siguiente,
                'prefijo' => $seq['prefijo'],
                'relleno' => intval($seq['relleno'])
            ],
            'fuente'=>'secuencia'
        ];
    }

    protected function registrarNumeroFallido($empresa_id,$documento_id,$numero){
        if($numero<=0) return;
        $id = mainModel::correlativo("id","secuencia_factura_fallida");
        $this->ejecutar_consulta_simple_preparada(
            "INSERT INTO secuencia_factura_fallida(id, empresa_id, documento_id, numero, fecha_registro)
             VALUES(?, ?, ?, ?, NOW())",
            "iiii", [$id,$empresa_id,$documento_id,intval($numero)]
        );
    }

    /* ===== Factura: leer por mesa ===== */
    public function obtenerFacturaMesa($mesa_id){
        $mesa_id=(int)$mesa_id;
        if($mesa_id<=0) return null;

        $empresa=$this->empresaId();

        // Una mesa solo puede recuperar una cuenta operativa del DÍA ACTUAL.
        // Los borradores/contextos viejos se conservan para trazabilidad, pero jamás
        // deben reaparecer automáticamente al seleccionar hoy una mesa disponible.
        $sql="SELECT
                f.*,
                rc.mesa_id,
                m.numero AS numero_mesa, m.capacidad AS capacidad_mesa, m.ubicacion AS ubicacion_mesa,
                c.clientes_id AS cliente_id, c.nombre AS cliente_nombre, c.rtn AS cliente_identificacion
              FROM facturas f
              INNER JOIN factura_restaurante_cuentas rc
                ON rc.factura_id=f.facturas_id
               AND rc.empresa_id=f.empresa_id
               AND rc.estado='abierta'
              INNER JOIN mesas m
                ON m.mesa_id=rc.mesa_id
               AND m.empresa_id=rc.empresa_id
              INNER JOIN clientes c ON c.clientes_id=f.clientes_id
              WHERE rc.mesa_id=?
                AND rc.empresa_id=?
                AND rc.servicio_tipo='mesa'
                AND f.estado=1
              ORDER BY COALESCE(rc.fecha_actualizacion,rc.fecha_registro) DESC, f.facturas_id DESC
              LIMIT 1";
        $rs=$this->ejecutar_consulta_simple_preparada($sql,"ii",[$mesa_id,$empresa]);
        return $rs && $rs->num_rows ? $rs->fetch_assoc() : null;
    }

    public function obtenerDetallesFactura($factura_id){
        $sql="SELECT fd.facturas_detalle_id, fd.productos_id, fd.cantidad, fd.precio, fd.isv_valor, fd.isv_valor1, fd.descuento, fd.medida,
                     p.nombre AS nombre_producto, p.descripcion AS descripcion_producto, p.isv_venta, p.isv1, p.isv2
              FROM facturas_detalles fd
              INNER JOIN productos p ON p.productos_id = fd.productos_id
              WHERE fd.facturas_id = ?";
        $rs=$this->ejecutar_consulta_simple_preparada($sql,"i",[intval($factura_id)]);
        $out=[];
        $personalizaciones = [];
        if ($this->hasTable('pos_venta_receta')) {
            $datos = $this->ejecutar_consulta_simple_preparada(
                'SELECT detalle_id,linea,receta_id,seleccion,instrucciones,consumida FROM pos_venta_receta WHERE empresa_id=? AND factura_id=?',
                'ii',[$this->empresaId(),(int)$factura_id]
            )->fetch_all(MYSQLI_ASSOC);
            $personalizaciones = array_column($datos,null,'detalle_id');
        }
        $promociones = $this->hasTable('pos_venta_promocion') ? array_column($this->ejecutar_consulta_simple_preparada(
            'SELECT detalle_id,promo_id FROM pos_venta_promocion WHERE empresa_id=? AND factura_id=?',
            'ii',[$this->empresaId(),(int)$factura_id])->fetch_all(MYSQLI_ASSOC),'promo_id','detalle_id') : [];
        $combos = $this->hasTable('pos_venta_combo') ? array_column($this->ejecutar_consulta_simple_preparada(
            'SELECT detalle_id,linea,seleccion,composicion FROM pos_venta_combo WHERE empresa_id=? AND factura_id=?',
            'ii',[$this->empresaId(),(int)$factura_id])->fetch_all(MYSQLI_ASSOC),null,'detalle_id') : [];
        while($r=$rs->fetch_assoc()){
            $personalizacion = $personalizaciones[$r['facturas_detalle_id']] ?? null;
            $combo = $combos[$r['facturas_detalle_id']] ?? null;
            $composicion = $combo ? json_decode($combo['composicion'],true,64,JSON_THROW_ON_ERROR) : [];
            $out[]=[
                'facturas_detalle_id'=>intval($r['facturas_detalle_id']),
                'productos_id'       =>intval($r['productos_id']),
                'nombre_producto'    =>$r['nombre_producto'],
                'descripcion_producto'=>$r['descripcion_producto']??'',
                'cantidad'           =>floatval($r['cantidad']),
                'precio'             =>floatval($r['precio']),
                'isv_valor'          =>floatval($r['isv_valor']),
                'isv_valor1'         =>floatval($r['isv_valor1']),
                'isv_venta'          =>intval($r['isv_venta']),
                'descuento'          =>floatval($r['descuento']),
                'promo_id'           =>(int)($promociones[$r['facturas_detalle_id']] ?? 0),
                'medida'             =>$r['medida'],
                'isv1'               =>intval($r['isv1']),
                'isv2'               =>intval($r['isv2']),
                'linea'              =>$personalizacion['linea'] ?? $combo['linea'] ?? null,
                'receta_id'          =>(int)($personalizacion['receta_id'] ?? 0),
                'seleccion'          =>json_decode($personalizacion['seleccion'] ?? '{}',true),
                'combo'              =>$combo ? json_decode($combo['seleccion'],true,64,JSON_THROW_ON_ERROR) : null,
                'instrucciones'      =>$composicion['instrucciones'] ?? json_decode($personalizacion['instrucciones'] ?? '[]',true)
            ];
        }
        return $out;
    }

    /* ===== Guardar / Actualizar factura ===== */

    protected function calcularTotalesDesdeItems(array $items){
        if(empty($items)) return ['subtotal'=>0,'imp1'=>0,'imp2'=>0,'total'=>0];

        // aceptar producto_id o productos_id
        $ids = [];
        foreach ($items as $i) {
            $ids[] = intval($i['producto_id'] ?? $i['productos_id'] ?? 0);
        }
        $ids = array_values(array_filter($ids));
        if (empty($ids)) return ['subtotal'=>0,'imp1'=>0,'imp2'=>0,'total'=>0];

        $place = implode(',', array_fill(0,count($ids),'?'));
        $types = str_repeat('i', count($ids));
        $rs = $this->ejecutar_consulta_simple_preparada(
            "SELECT productos_id, isv1, isv2 FROM productos WHERE productos_id IN ($place)", $types, $ids);

        $flags=[]; while($r=$rs->fetch_assoc()){
            $flags[intval($r['productos_id'])]=['isv1'=>intval($r['isv1'])==1,'isv2'=>intval($r['isv2'])==1];
        }

        $isv = $this->getISVActivosMap();
        $r1 = ($isv[1]??0)/100.0; $r2 = ($isv[2]??0)/100.0;

        $subtotal=0; $imp1=0; $imp2=0;
        foreach($items as $it){
            $pid=intval($it['producto_id'] ?? $it['productos_id'] ?? 0);
            $qty=floatval($it['cantidad'] ?? 0);
            $pu=floatval($it['precio'] ?? 0);
            if ($pid<=0 || $qty<=0) continue;
            $subtotal += $qty*$pu;
            $f=$flags[$pid] ?? ['isv1'=>false,'isv2'=>false];
            if($f['isv1']) $imp1 += ($pu*$r1)*$qty;
            if($f['isv2']) $imp2 += ($pu*$r2)*$qty;
        }
        return ['subtotal'=>round($subtotal,2), 'imp1'=>round($imp1,2), 'imp2'=>round($imp2,2), 'total'=>round($subtotal+$imp1+$imp2,2)];
    }

    protected function tipoPagoIdDetalle($metodo){
        $m = strtolower(trim((string)$metodo));
        if ($m==='tarjeta') return 2;
        if ($m==='transferencia') return 3;
        return 1; // efectivo
    }

    /** Crea una factura como borrador o pagada (con comanda mesa/para llevar) */
    public function guardarFactura($data, $mesaId = 0, $servicioTipo = 'llevar'){
        $cnn = $this->connection();
        $numeroReservado = null;

        // Normaliza mesa/servicio por si vienen en $data
        $mesaId = intval($mesaId ?: ($data['mesa_id'] ?? 0));
        $servicioTipo = strtolower(trim((string)$servicioTipo));
        if (!in_array($servicioTipo, ['mesa','llevar'], true)) {
            $servicioTipo = ((($data['servicio_tipo'] ?? '') === 'mesa') ? 'mesa' : 'llevar');
        }

        try {
            $cliente_id= intval($data['cliente_id'] ?? 0);
            $items     = is_array($data['items'] ?? null) ? $data['items'] : [];
            $metodo    = trim((string)($data['metodo_pago'] ?? ''));
            $notas     = $this->cleanString($data['observaciones'] ?? '');

            if (empty($items)) return ['status'=>false,'message'=>'No hay items'];

            $tot = $this->calcularTotalesDesdeItems($items);

            // Reservar número
            $res = $this->reservarNumeroFactura($this->empresaId(), 1);
            if($res['error']) return ['status'=>false,'message'=>$res['mensaje']];
            $numeroReservado = intval($res['data']['numero']);

            $cnn->begin_transaction();

            // Insert factura
            $factura_id = mainModel::correlativo("facturas_id","facturas");
            $estado = ($metodo==='') ? 1 : 2; // 1=Borrador, 2=Pagada
            $tipo_factura = 1; // contado
            $hoy = date('Y-m-d');

            $q = "INSERT INTO facturas(
                    facturas_id, clientes_id, secuencia_facturacion_id, apertura_id, number,
                    tipo_factura, colaboradores_id, importe, notas, fecha, estado,
                    usuario, empresa_id, fecha_registro, fecha_dolar,
                    no_orden, constancia, identificativo_sag, numero_interno
                )
                VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, NULL, NULL, NULL, NULL)";
            $ok = $this->ejecutar_consulta_simple_preparada($q,"iiiiiiidssiiis",
                [
                    $factura_id,
                    $cliente_id,
                    $res['data']['secuencia_facturacion_id'],
                    $this->aperturaId(),
                    $numeroReservado,
                    $tipo_factura,
                    $this->colaboradorId(),
                    $tot['total'],
                    $notas,
                    $hoy,
                    $estado,
                    $this->usuarioId(),
                    $this->empresaId(),
                    $hoy
                ]
            );
            if(!$ok){ throw new Exception("No se pudo crear la factura"); }

            // Detalles
            $isv = $this->getISVActivosMap(); $r1=($isv[1]??0)/100.0; $r2=($isv[2]??0)/100.0;
            $ids = [];
            foreach ($items as $i) { $ids[] = intval($i['producto_id'] ?? $i['productos_id'] ?? 0); }
            $ids = array_values(array_filter($ids));
            $flags=[];
            if (!empty($ids)) {
                $place = implode(',', array_fill(0,count($ids),'?'));
                $types = str_repeat('i', count($ids));
                $rs = $this->ejecutar_consulta_simple_preparada("SELECT productos_id,isv1,isv2 FROM productos WHERE productos_id IN ($place)", $types, $ids);
                while($r=$rs->fetch_assoc()){
                    $flags[intval($r['productos_id'])]=['isv1'=>intval($r['isv1'])==1,'isv2'=>intval($r['isv2'])==1];
                }
            }
            foreach($items as $it){
                $pid=intval($it['producto_id'] ?? $it['productos_id'] ?? 0);
                $qty=max(1,intval($it['cantidad'] ?? 0));
                $pu=floatval($it['precio'] ?? 0);
                if ($pid<=0 || $qty<=0) continue;
                $f=$flags[$pid] ?? ['isv1'=>false,'isv2'=>false];
                $taxUnit = ($f['isv1']?($pu*$r1):0)+($f['isv2']?($pu*$r2):0);
                $isv_line = $taxUnit*$qty;
                $det_id = mainModel::correlativo("facturas_detalle_id","facturas_detalles");
                $this->ejecutar_consulta_simple_preparada(
                    "INSERT INTO facturas_detalles(facturas_detalle_id, facturas_id, productos_id, cantidad, precio, isv_valor, descuento, medida)
                    VALUES(?, ?, ?, ?, ?, ?, 0, 'UNIDAD')",
                    "iiiidd", [$det_id,$factura_id,$pid,$qty,$pu,$isv_line]
                );
            }

            // ===================== COMANDA PARA COCINA/BARRA =====================
            // Creamos/actualizamos la comanda si hay mesa O si es "para llevar".
            // (para llevar se registra con mesa_id = 0; la vista de cocina lo sabe por servicio_tipo)
            if ($mesaId > 0 || $servicioTipo === 'llevar') {

                // ¿ya existe comanda ligada a esta factura?
                $existe = $this->ejecutar_consulta_simple_preparada(
                    "SELECT id FROM factura_comanda WHERE factura_id=?",
                    "i",
                    [$factura_id]
                );

                if ($existe && $existe->num_rows) {
                    // UPDATE incluye servicio_tipo
                    $this->ejecutar_consulta_simple_preparada(
                        "UPDATE factura_comanda 
                        SET mesa_id=?, comentarios_cocina=?, servicio_tipo=? 
                        WHERE factura_id=?",
                        "issi",
                        [$mesaId, $notas, $servicioTipo, $factura_id]
                    );
                } else {
                    // INSERT con servicio_tipo
                    $cid = mainModel::correlativo("id","factura_comanda");
                    $this->ejecutar_consulta_simple_preparada(
                        "INSERT INTO factura_comanda 
                            (id, factura_id, mesa_id, comentarios_cocina, estado, servicio_tipo, fecha_registro) 
                        VALUES (?, ?, NULLIF(?,0), ?, 'pendiente', ?, NOW())",
                        "iiiss",
                        [$cid, $factura_id, $mesaId, $notas, $servicioTipo]
                    );
                }

                // Si es en mesa, marcamos la mesa como ocupada
                if ($mesaId > 0) {
                    $this->ejecutar_consulta_simple_preparada(
                        "UPDATE mesas SET estado='ocupada' WHERE mesa_id=?",
                        "i",
                        [$mesaId]
                    );
                }
            }

            // Pago (si ya viene método)
            if ($metodo!=='') {
                $tipo = 1; // Contado
                $pagos_id = mainModel::correlativo("pagos_id","pagos");
                $efectivo = ($metodo==='efectivo') ? $tot['total'] : 0.00;
                $tarjeta  = ($metodo==='tarjeta' || $metodo==='transferencia') ? $tot['total'] : 0.00;

                $this->ejecutar_consulta_simple_preparada(
                    "INSERT INTO pagos(pagos_id, facturas_id, tipo_pago, fecha, importe, efectivo, cambio, tarjeta, usuario, estado, empresa_id, fecha_registro, contabilizado, referencia_ingreso_id)
                    VALUES(?, ?, ?, CURDATE(), ?, ?, 0, ?, ?, 1, ?, NOW(), 0, NULL)",
                    "iiidddii",
                    [$pagos_id, $factura_id, $tipo, $tot['total'], $efectivo, $tarjeta, $this->usuarioId(), $this->empresaId()]
                );

                $pd_id = mainModel::correlativo("pagos_detalles_id","pagos_detalles");
                $tipo_det = $this->tipoPagoIdDetalle($metodo);
                $this->ejecutar_consulta_simple_preparada(
                    "INSERT INTO pagos_detalles(pagos_detalles_id, pagos_id, tipo_pago_id, banco_id, efectivo, descripcion1, descripcion2, descripcion3)
                    VALUES(?, ?, ?, 0, ?, '', '', '')",
                    "iiid", [$pd_id,$pagos_id,$tipo_det,$tot['total']]
                );
            }

            $cnn->commit();

            return [
                'status'=>true,
                'message'=>'Factura creada',
                'factura'=>[
                    'id'=>$factura_id,
                    'factura_id'=>$factura_id,
                    'number'=>$numeroReservado,
                    'total'=>$tot['total']
                ]
            ];

        } catch (Throwable $e) {
            $cnn->rollback();
            if($numeroReservado){
                $this->registrarNumeroFallido($this->empresaId(),1,$numeroReservado);
            }
            return ['status'=>false,'message'=>'Error al guardar: '.$e->getMessage()];
        }
    }

    /** Actualiza items y puede registrar pago (mantiene comanda mesa/para llevar) */
    public function actualizarFactura($data, $mesaId = 0, $servicioTipo = 'llevar'){
        $cnn = $this->connection();

        // Normaliza mesa/servicio por si vienen en $data
        $mesaId = intval($mesaId ?: ($data['mesa_id'] ?? 0));
        $servicioTipo = strtolower(trim((string)$servicioTipo));
        if (!in_array($servicioTipo, ['mesa','llevar'], true)) {
            $servicioTipo = ((($data['servicio_tipo'] ?? '') === 'mesa') ? 'mesa' : 'llevar');
        }

        try{
            $factura_id = intval($data['factura_id']);
            $cliente_id = intval($data['cliente_id'] ?? 0);
            $items      = is_array($data['items'] ?? null) ? $data['items'] : [];
            $metodo     = trim((string)($data['metodo_pago'] ?? ''));
            $notas      = $this->cleanString($data['observaciones'] ?? '');

            if (empty($items)) return ['status'=>false,'message'=>'No hay items'];

            $tot = $this->calcularTotalesDesdeItems($items);

            $cnn->begin_transaction();

            // Estado actual
            $rs = $this->ejecutar_consulta_simple_preparada("SELECT estado FROM facturas WHERE facturas_id=?","i",[$factura_id]);
            if(!$rs || !$rs->num_rows){ throw new Exception("Factura no existe"); }
            $estadoActual = intval($rs->fetch_assoc()['estado']);

            $nuevoEstado = ($metodo==='') ? $estadoActual : 2; // si paga -> Pagada
            $this->ejecutar_consulta_simple_preparada(
                "UPDATE facturas SET clientes_id=?, importe=?, notas=?, estado=? WHERE facturas_id=?",
                "idsii", [$cliente_id, $tot['total'], $notas, $nuevoEstado, $factura_id]
            );

            // ===================== COMANDA PARA COCINA/BARRA =====================
            if ($mesaId > 0 || $servicioTipo === 'llevar') {

                $existe = $this->ejecutar_consulta_simple_preparada(
                    "SELECT id FROM factura_comanda WHERE factura_id=?",
                    "i",
                    [$factura_id]
                );

                if ($existe && $existe->num_rows) {
                    $this->ejecutar_consulta_simple_preparada(
                        "UPDATE factura_comanda 
                        SET mesa_id=?, comentarios_cocina=?, servicio_tipo=? 
                        WHERE factura_id=?",
                        "issi",
                        [$mesaId, $notas, $servicioTipo, $factura_id]
                    );
                } else {
                    $cid = mainModel::correlativo("id","factura_comanda");
                    $this->ejecutar_consulta_simple_preparada(
                        "INSERT INTO factura_comanda 
                            (id, factura_id, mesa_id, comentarios_cocina, estado, servicio_tipo, fecha_registro) 
                        VALUES (?, ?, NULLIF(?,0), ?, 'pendiente', ?, NOW())",
                        "iiiss",
                        [$cid, $factura_id, $mesaId, $notas, $servicioTipo]
                    );
                }

                if ($mesaId > 0) {
                    $this->ejecutar_consulta_simple_preparada(
                        "UPDATE mesas SET estado='ocupada' WHERE mesa_id=?",
                        "i",
                        [$mesaId]
                    );
                }
            }

            // Reemplazar detalles
            $this->ejecutar_consulta_simple_preparada("DELETE FROM facturas_detalles WHERE facturas_id=?","i",[$factura_id]);

            $isv=$this->getISVActivosMap(); $r1=($isv[1]??0)/100.0; $r2=($isv[2]??0)/100.0;
            $ids = [];
            foreach ($items as $i) { $ids[] = intval($i['producto_id'] ?? $i['productos_id'] ?? 0); }
            $ids = array_values(array_filter($ids));
            $flags=[];
            if (!empty($ids)) {
                $place = implode(',', array_fill(0,count($ids),'?')); $types = str_repeat('i', count($ids));
                $rs2 = $this->ejecutar_consulta_simple_preparada("SELECT productos_id,isv1,isv2 FROM productos WHERE productos_id IN ($place)", $types, $ids);
                while($r=$rs2->fetch_assoc()){ $flags[intval($r['productos_id'])]=['isv1'=>intval($r['isv1'])==1,'isv2'=>intval($r['isv2'])==1]; }
            }

            foreach($items as $it){
                $pid=intval($it['producto_id'] ?? $it['productos_id'] ?? 0);
                $qty=max(1,intval($it['cantidad'] ?? 0));
                $pu=floatval($it['precio'] ?? 0);
                if ($pid<=0 || $qty<=0) continue;
                $f=$flags[$pid] ?? ['isv1'=>false,'isv2'=>false];
                $taxUnit = ($f['isv1']?($pu*$r1):0)+($f['isv2']?($pu*$r2):0);
                $isv_line = $taxUnit*$qty;
                $det_id = mainModel::correlativo("facturas_detalle_id","facturas_detalles");
                $this->ejecutar_consulta_simple_preparada(
                    "INSERT INTO facturas_detalles(facturas_detalle_id, facturas_id, productos_id, cantidad, precio, isv_valor, descuento, medida)
                    VALUES(?, ?, ?, ?, ?, ?, 0, 'UNIDAD')",
                    "iiiidd", [$det_id,$factura_id,$pid,$qty,$pu,$isv_line]
                );
            }

            // Si se paga ahora:
            if ($metodo!=='') {
                $tipo = 1; // contado
                $rp = $this->ejecutar_consulta_simple_preparada("SELECT pagos_id FROM pagos WHERE facturas_id=? AND estado=1","i",[$factura_id]);
                if ($rp && $rp->num_rows){
                    $pid = intval($rp->fetch_assoc()['pagos_id']);
                    $efectivo = ($metodo==='efectivo') ? $tot['total'] : 0.00;
                    $tarjeta  = ($metodo==='tarjeta'||$metodo==='transferencia') ? $tot['total'] : 0.00;
                    $this->ejecutar_consulta_simple_preparada(
                        "UPDATE pagos SET tipo_pago=?, importe=?, efectivo=?, tarjeta=?, cambio=0 WHERE pagos_id=?",
                        "idddi", [$tipo,$tot['total'],$efectivo,$tarjeta,$pid]
                    );
                }else{
                    $pid = mainModel::correlativo("pagos_id","pagos");
                    $efectivo = ($metodo==='efectivo') ? $tot['total'] : 0.00;
                    $tarjeta  = ($metodo==='tarjeta'||$metodo==='transferencia') ? $tot['total'] : 0.00;
                    $this->ejecutar_consulta_simple_preparada(
                        "INSERT INTO pagos(pagos_id, facturas_id, tipo_pago, fecha, importe, efectivo, cambio, tarjeta, usuario, estado, empresa_id, fecha_registro, contabilizado, referencia_ingreso_id)
                        VALUES(?, ?, ?, CURDATE(), ?, ?, 0, ?, ?, 1, ?, NOW(), 0, NULL)",
                        "iiidddii",
                        [$pid, $factura_id, $tipo, $tot['total'], $efectivo, $tarjeta, $this->usuarioId(), $this->empresaId()]
                    );
                }
                $pd_id = mainModel::correlativo("pagos_detalles_id","pagos_detalles");
                $tipo_det = $this->tipoPagoIdDetalle($metodo);
                $this->ejecutar_consulta_simple_preparada(
                    "INSERT INTO pagos_detalles(pagos_detalles_id, pagos_id, tipo_pago_id, banco_id, efectivo, descripcion1, descripcion2, descripcion3)
                    VALUES(?, ?, ?, 0, ?, '', '', '')",
                    "iiid", [$pd_id,$pid,$tipo_det,$tot['total']]
                );
            }

            $cnn->commit();
            return ['status'=>true,'message'=>'Factura actualizada','factura_id'=>$factura_id];

        }catch(Throwable $e){
            $cnn->rollback();
            return ['status'=>false,'message'=>'Error al actualizar: '.$e->getMessage()];
        }
    }
    public function directorioComandas(string $desde,string $hasta): array {
        $sql="SELECT rc.factura_id id,rc.fecha_registro fecha,f.importe,f.notas,
            c.nombre cliente,co.nombre responsable,COALESCE(m.numero,rc.servicio_tipo) mesa,
            rc.estado='abierta' AND f.estado=1 editable,
            CASE WHEN f.estado=4 THEN 'cancelada' WHEN k.pendientes>0 THEN 'pendiente'
                WHEN k.preparando>0 THEN 'en preparación' WHEN k.listas>0 THEN 'preparada'
                WHEN k.total>0 THEN 'completada' WHEN rc.estado='abierta' THEN 'abierta' ELSE 'cerrada' END estado,
            COALESCE(k.estaciones,'') estacion,
            f.estado IN (1,2,3) AND COALESCE(k.preparando,0)>0 en_preparacion,
            f.estado IN (1,2,3) AND COALESCE(k.urgentes,0)>0 urgente
            FROM factura_restaurante_cuentas rc
            JOIN facturas f ON f.facturas_id=rc.factura_id AND f.empresa_id=rc.empresa_id
            LEFT JOIN clientes c ON c.clientes_id=f.clientes_id
            LEFT JOIN colaboradores co ON co.colaboradores_id=f.colaboradores_id AND co.empresa_id=f.empresa_id
            LEFT JOIN mesas m ON m.mesa_id=rc.mesa_id AND m.empresa_id=rc.empresa_id
            LEFT JOIN (SELECT factura_id,COUNT(*) total,GROUP_CONCAT(DISTINCT estacion ORDER BY estacion) estaciones,
                SUM(estado IN ('pendiente','urgente')) pendientes,SUM(estado='en_preparacion') preparando,
                SUM(estado='urgente') urgentes,SUM(estado='preparada') listas FROM factura_comanda_items GROUP BY factura_id) k ON k.factura_id=rc.factura_id
            WHERE rc.empresa_id=?";
        $args=[$this->empresaId()];
        foreach ([$desde,$hasta] as $indice=>$fecha) {
            if ($fecha==='') continue;
            $dia=DateTimeImmutable::createFromFormat('!Y-m-d',$fecha);
            if (!$dia || $dia->format('Y-m-d')!==$fecha) throw new InvalidArgumentException('Fecha inválida.');
            $sql.=$indice ? ' AND rc.fecha_registro<DATE_ADD(?,INTERVAL 1 DAY)' : ' AND rc.fecha_registro>=?';
            $args[]=$fecha;
        }
        return $this->connection()->execute_query($sql.' ORDER BY rc.fecha_registro DESC,rc.factura_id DESC',$args)->fetch_all(MYSQLI_ASSOC);
    }

    public function detalleComanda(int $id): array {
        return $this->connection()->execute_query(
            "SELECT p.nombre,d.cantidad,d.precio,d.descuento FROM factura_restaurante_cuentas rc
             JOIN facturas f ON f.facturas_id=rc.factura_id AND f.empresa_id=rc.empresa_id
             JOIN facturas_detalles d ON d.facturas_id=f.facturas_id
             LEFT JOIN productos p ON p.productos_id=d.productos_id
             WHERE rc.empresa_id=? AND rc.factura_id=? ORDER BY d.facturas_detalle_id",
            [$this->empresaId(),$id])->fetch_all(MYSQLI_ASSOC);
    }

    public function cerrarFactura($factura_id){
        $db=$this->connection();
        $empresa=$this->empresaId();
        $id=(int)$factura_id;
        $db->begin_transaction();
        try {
            $cuenta=$db->execute_query("SELECT rc.mesa_id FROM factura_restaurante_cuentas rc
                JOIN facturas f ON f.facturas_id=rc.factura_id AND f.empresa_id=rc.empresa_id
                WHERE rc.factura_id=? AND rc.empresa_id=? AND rc.estado='abierta' AND f.estado=1
                AND NOT EXISTS (SELECT 1 FROM pagos WHERE facturas_id=f.facturas_id AND estado=1) FOR UPDATE",
                [$id,$empresa])->fetch_assoc();
            if (!$cuenta) throw new DomainException('Solo puede cancelar una cuenta abierta sin pagos.');
            if (!$db->execute_query("UPDATE facturas SET estado=4 WHERE facturas_id=? AND empresa_id=?",[$id,$empresa])
                || !$db->execute_query("UPDATE factura_restaurante_cuentas SET estado='cerrada',fecha_actualizacion=NOW() WHERE factura_id=? AND empresa_id=?",[$id,$empresa]))
                throw new RuntimeException();
            // Estado terminal del ENUM histórico. La factura distingue la cancelación.
            foreach (['factura_comanda','factura_comanda_items'] as $tabla) {
                if (!$db->execute_query("UPDATE $tabla SET estado='preparada',fecha_actualizacion=NOW()
                    WHERE factura_id=? AND estado IN ('pendiente','en_preparacion','urgente')",[$id])) throw new RuntimeException();
            }
            if ($cuenta['mesa_id'] && !$db->execute_query("UPDATE mesas SET estado='disponible' WHERE mesa_id=? AND empresa_id=?
                AND estado='ocupada' AND NOT EXISTS (SELECT 1 FROM factura_restaurante_cuentas WHERE empresa_id=? AND mesa_id=? AND estado='abierta')",
                [$cuenta['mesa_id'],$empresa,$cuenta['mesa_id']])) throw new RuntimeException();
            $db->commit();
            return ['status'=>true,'message'=>'Cuenta cancelada correctamente.'];
        } catch (Throwable $e) {
            $db->rollback();
            return ['status'=>false,'message'=>$e instanceof DomainException ? $e->getMessage() : 'No se pudo cancelar la cuenta.'];
        }
    }

    public function obtenerComandasCocina($estado=null){
        // estados visibles por defecto (dejamos fuera 'completada')
        $permitidos = ['pendiente','en_preparacion','preparada','urgente','completada'];
        $filtroEstado = null;
        $params = [$this->empresaId()];
        $types  = "i";

        $sql = "SELECT 
                    fc.id            AS comanda_id,
                    fc.factura_id,
                    fc.mesa_id,
                    fc.estado,
                    fc.comentarios_cocina,
                    fc.fecha_registro,
                    f.notas,
                    c.nombre         AS cliente_nombre,
                    m.numero         AS mesa_numero
                FROM factura_comanda fc
                INNER JOIN facturas f   ON f.facturas_id = fc.factura_id
                LEFT  JOIN clientes c   ON c.clientes_id = f.clientes_id
                LEFT  JOIN mesas m      ON m.mesa_id     = fc.mesa_id
                WHERE f.empresa_id = ? ";

        // por defecto ocultamos completadas; si piden explicitamente, se muestran
        if ($estado !== null) {
            $estado = strtolower(trim((string)$estado));
            if (in_array($estado, $permitidos, true)) {
                $sql   .= " AND fc.estado = ? ";
                $types .= "s";
                $params[] = $estado;
            }
        } else {
            $sql .= " AND fc.estado <> 'completada' ";
        }

        // ordenar: urgentes primero, luego pendientes, luego en preparación, luego preparadas; por fecha asc
        $sql .= " ORDER BY 
                    CASE fc.estado 
                        WHEN 'urgente'        THEN 0
                        WHEN 'pendiente'      THEN 1
                        WHEN 'en_preparacion' THEN 2
                        WHEN 'preparada'      THEN 3
                        ELSE 4
                    END,
                    fc.fecha_registro ASC";

        $rs = $this->ejecutar_consulta_simple_preparada($sql, $types, $params);

        $rows = [];
        $facturas = [];
        while($r = $rs->fetch_assoc()){
            $rows[] = $r;
            $facturas[] = intval($r['factura_id']);
        }

        // mapear items de cada factura de una sola vez
        $itemsMap = [];
        if (!empty($facturas)) {
            $facturas = array_values(array_unique($facturas));
            $place = implode(',', array_fill(0, count($facturas), '?'));
            $types = str_repeat('i', count($facturas));
            $qr = "SELECT fd.facturas_id, fd.cantidad, p.nombre
                   FROM facturas_detalles fd
                   INNER JOIN productos p ON p.productos_id = fd.productos_id
                   WHERE fd.facturas_id IN ($place)
                   ORDER BY fd.facturas_id, p.nombre";
            $rd = $this->ejecutar_consulta_simple_preparada($qr, $types, $facturas);
            while($d = $rd->fetch_assoc()){
                $fid = intval($d['facturas_id']);
                if (!isset($itemsMap[$fid])) $itemsMap[$fid] = [];
                $itemsMap[$fid][] = [
                    'nombre'   => $d['nombre'],
                    'cantidad' => floatval($d['cantidad'])
                ];
            }
        }

        // armar salida para el front
        $out = [];
        foreach($rows as $r){
            $fid  = intval($r['factura_id']);
            $hora = $r['fecha_registro'] ? date('H:i', strtotime($r['fecha_registro'])) : '';
            $est  = (string)$r['estado'];
            $out[] = [
                // MUY IMPORTANTE: el front usa este id como factura_id en los POST
                'id'                 => $fid,
                'mesa'               => $r['mesa_numero'] ?? null,
                'cliente_nombre'     => $r['cliente_nombre'] ?? 'Sin nombre',
                'hora'               => $hora,
                'estado'             => $est,
                'urgente'            => ($est === 'urgente') ? 1 : 0,
                'observaciones'      => $r['notas'] ?? '',
                'comentarios_cocina' => $r['comentarios_cocina'] ?? '',
                'items'              => $itemsMap[$fid] ?? []
            ];
        }

        return $out;
    }

    public function enviarComandaCocina($data){
        try{
            $factura_id = intval($data['factura_id'] ?? 0);
            $coment     = $this->cleanString($data['observaciones'] ?? '');

            if ($factura_id>0){
                $chk = $this->ejecutar_consulta_simple_preparada("SELECT id FROM factura_comanda WHERE factura_id=?","i",[$factura_id]);
                if($chk && $chk->num_rows){
                    $this->ejecutar_consulta_simple_preparada("UPDATE factura_comanda SET comentarios_cocina=?, estado='pendiente' WHERE factura_id=?","si",[$coment,$factura_id]);
                }else{
                    $cid=mainModel::correlativo("id","factura_comanda");
                    $this->ejecutar_consulta_simple_preparada("INSERT INTO factura_comanda(id, factura_id, mesa_id, comentarios_cocina, estado, fecha_registro)
                        VALUES(?, ?, 0, ?, 'pendiente', NOW())","iis",[$cid,$factura_id,$coment]);
                }
            }
            return ['status'=>true,'message'=>'Comanda enviada'];
        }catch(Throwable $e){
            return ['status'=>false,'message'=>'Error: '.$e->getMessage()];
        }
    }

    public function marcarComandaPreparada($factura_id){
        $factura_id=intval($factura_id);
        $ok1 = $this->ejecutar_consulta_simple_preparada("UPDATE factura_comanda SET estado='preparada' WHERE factura_id=?","i",[$factura_id]);
        $ok2 = $this->ejecutar_consulta_simple_preparada("UPDATE factura_comanda_items SET estado='preparada' WHERE factura_id=? AND estado IN ('pendiente','en_preparacion','urgente')","i",[$factura_id]);
        return ($ok1 && $ok2) ? ['status'=>true] : ['status'=>false,'message'=>'No se pudo actualizar'];
    }
    public function marcarComandaUrgente($factura_id,$urgente){
        $factura_id=intval($factura_id);
        $estado = $urgente ? 'urgente' : 'pendiente';
        $ok1 = $this->ejecutar_consulta_simple_preparada("UPDATE factura_comanda SET estado=? WHERE factura_id=?","si",[$estado,$factura_id]);
        $ok2 = $this->ejecutar_consulta_simple_preparada("UPDATE factura_comanda_items SET estado=? WHERE factura_id=? AND estado IN ('pendiente','en_preparacion','urgente')","si",[$estado,$factura_id]);
        return ($ok1 && $ok2) ? ['status'=>true] : ['status'=>false,'message'=>'No se pudo actualizar'];
    }
    public function marcarComandaEnPreparacion($factura_id){
        $factura_id=intval($factura_id);
        $ok1 = $this->ejecutar_consulta_simple_preparada("UPDATE factura_comanda SET estado='en_preparacion' WHERE factura_id=?","i",[$factura_id]);
        $ok2 = $this->ejecutar_consulta_simple_preparada("UPDATE factura_comanda_items SET estado='en_preparacion' WHERE factura_id=? AND estado IN ('pendiente','urgente')","i",[$factura_id]);
        return ($ok1 && $ok2) ? ['status'=>true] : ['status'=>false,'message'=>'No se pudo actualizar'];
    }

    /* SOLO items cuya estación operativa del PRODUCTO coincide con $estacion.
       categoria.estacion se conserva únicamente como respaldo para datos antiguos. */
    public function getComandasPorEstacion(string $estacion = 'cocina'): array {
        $estacion = strtolower(trim($estacion));
        if(!in_array($estacion,['cocina','barra'],true)) $estacion='cocina';

        $sql = "SELECT
                    fc.id AS comanda_id,
                    fc.factura_id,
                    fc.mesa_id,
                    fci.estado AS estado,
                    fc.fecha_registro,
                    fc.comentarios_cocina,
                    f.notas,
                    COALESCE(cli.nombre,'Consumidor Final') cliente_nombre,
                    COALESCE(m.numero,'') mesa_numero,
                    fci.productos_id,
                    SUM(fci.cantidad) cantidad,fci.instrucciones,
                    p.nombre producto_nombre
                FROM factura_comanda fc
                INNER JOIN facturas f ON f.facturas_id=fc.factura_id
                LEFT JOIN clientes cli ON cli.clientes_id=f.clientes_id
                LEFT JOIN mesas m ON m.mesa_id=fc.mesa_id
                INNER JOIN factura_comanda_items fci ON fci.factura_id=fc.factura_id
                INNER JOIN productos p ON p.productos_id=fci.productos_id
                WHERE f.empresa_id=?
                  AND fci.estacion=?
                  AND fci.estado IN ('pendiente','en_preparacion','urgente')
                GROUP BY fc.id,fc.factura_id,fc.mesa_id,fci.estado,fc.fecha_registro,
                         fc.comentarios_cocina,f.notas,cli.nombre,m.numero,
                         fci.productos_id,p.nombre,fci.pos_linea,fci.instrucciones
                ORDER BY fc.fecha_registro ASC, fc.id ASC, p.nombre ASC";

        $rs=$this->ejecutar_consulta_simple_preparada($sql,"is",[$this->empresaId(),$estacion]);
        $map=[];
        if($rs) while($r=$rs->fetch_assoc()){
            $fid=(int)$r['factura_id'];
            if(!isset($map[$fid])){
                $map[$fid]=[
                    'id'=>$fid,
                    'factura_id'=>$fid,
                    'comanda_id'=>(int)$r['comanda_id'],
                    'mesa'=>$r['mesa_numero']!==''?$r['mesa_numero']:null,
                    'cliente_nombre'=>$r['cliente_nombre']??'Consumidor Final',
                    'hora'=>$r['fecha_registro']?date('H:i',strtotime($r['fecha_registro'])):'',
                    'estado'=>$r['estado']??'pendiente',
                    'urgente'=>($r['estado']==='urgente')?1:0,
                    'observaciones'=>$r['notas']??'',
                    'comentarios_cocina'=>$r['comentarios_cocina']??'',
                    'items'=>[]
                ];
            }
            $map[$fid]['items'][]=[
                'nombre'=>$r['producto_nombre'],
                'cantidad'=>(float)$r['cantidad'],
                'instrucciones'=>json_decode($r['instrucciones'] ?? '[]',true) ?: []
            ];
        }
        return array_values($map);
    }

    /* Update por FACTURA (para: en_preparacion, urgente/pendiente) */
    public function updateComandaEstadoByFactura(int $factura_id, string $nuevoEstado): bool {
        $factura_id   = max(0, $factura_id);
        $nuevoEstado  = $this->cleanString($nuevoEstado);
        if ($factura_id <= 0) return false;

        $ok1 = (bool)$this->ejecutar_consulta_simple_preparada(
            "UPDATE factura_comanda
             SET estado=?, fecha_actualizacion=NOW()
             WHERE factura_id=?",
            "si", [$nuevoEstado,$factura_id]
        );

        // La pantalla consume factura_comanda_items. Mantener ambas capas sincronizadas.
        $ok2 = (bool)$this->ejecutar_consulta_simple_preparada(
            "UPDATE factura_comanda_items
             SET estado=?
             WHERE factura_id=? AND estado IN ('pendiente','en_preparacion','urgente')",
            "si", [$nuevoEstado,$factura_id]
        );
        return $ok1 && $ok2;
    }

    /* Update por COMANDA (para: preparada) */
    public function updateComandaEstadoById(int $comanda_id, string $nuevoEstado): bool {
        $comanda_id   = max(0, $comanda_id);
        $nuevoEstado  = $this->cleanString($nuevoEstado);
        if ($comanda_id <= 0) return false;

        $rf=$this->ejecutar_consulta_simple_preparada(
            "SELECT factura_id FROM factura_comanda WHERE id=? LIMIT 1",
            "i",[$comanda_id]
        );
        if(!$rf || !$rf->num_rows) return false;
        $factura_id=(int)$rf->fetch_assoc()['factura_id'];

        $ok1=(bool)$this->ejecutar_consulta_simple_preparada(
            "UPDATE factura_comanda
             SET estado=?, fecha_actualizacion=NOW()
             WHERE id=?",
            "si",[$nuevoEstado,$comanda_id]
        );
        $ok2=(bool)$this->ejecutar_consulta_simple_preparada(
            "UPDATE factura_comanda_items
             SET estado=?
             WHERE factura_id=? AND estado IN ('pendiente','en_preparacion','urgente')",
            "si",[$nuevoEstado,$factura_id]
        );
        return $ok1 && $ok2;
    }

    /* ============================================================
     * ===================== COMBOS ===============================
     * ============================================================ */

    /** Lista de combos por empresa (lee del producto maestro) */
    public function obtenerCombos(){
        $sql = "SELECT c.*,
                       COALESCE(c.precio_venta, p.precio_venta) AS combo_precio,c.precio_venta,
                       p.nombre AS combo_nombre,
                    (SELECT COUNT(*) FROM combo_detalle d WHERE d.combo_id=c.combo_id AND d.version=c.version_actual) AS items_count
                FROM combos c
                INNER JOIN productos p ON p.productos_id = c.productos_id
                WHERE p.empresa_id = ?
                ORDER BY c.combo_id DESC";
        $rs = $this->ejecutar_consulta_simple_preparada($sql, "i", [$this->empresaId()]);
        $out = [];
        while($r = $rs->fetch_assoc()){
            $out[] = [
                'combo_id'      => intval($r['combo_id']),
                'productos_id'  => intval($r['productos_id']),
                'combo_nombre'  => $r['combo_nombre'],
                'vigente_desde'=>$r['vigente_desde'] ?? null,'vigente_hasta'=>$r['vigente_hasta'] ?? null,
                'hora_desde'=>$r['hora_desde'] ?? null,'hora_hasta'=>$r['hora_hasta'] ?? null,
                'en_horario'=>IzzyCombosVenta::vigente($r),
                'combo_precio'  => floatval($r['combo_precio']),
                'precio_venta'  => $r['precio_venta'] === null ? null : (float)$r['precio_venta'],
                'activo'        => intval($r['activo']) ? 1 : 0,
                'items_count'   => (int)$r['items_count'],
                'version_actual' => (int)$r['version_actual']
            ];
        }
        return $out;
    }

    /** Reglas por categoría (max_seleccion) de un combo */
    public function obtenerComboCategoriaReglas($combo_id){
        $combo_id = intval($combo_id);
        $sql = "SELECT r.combo_categoria_regla_id, r.categoria_id, r.max_seleccion,
                       c.nombre AS categoria_nombre
                FROM combo_categoria_regla r
                LEFT JOIN categoria c ON c.categoria_id = r.categoria_id
                INNER JOIN combos co ON co.combo_id=r.combo_id
                INNER JOIN productos p ON p.productos_id=co.productos_id
                WHERE r.combo_id = ? AND p.empresa_id=?
                ORDER BY c.nombre ASC";
        $rs = $this->ejecutar_consulta_simple_preparada($sql, "ii", [$combo_id,$this->empresaId()]);
        $out = [];
        while($r = $rs->fetch_assoc()){
            $out[] = [
                'combo_categoria_regla_id' => intval($r['combo_categoria_regla_id']),
                'categoria_id'             => intval($r['categoria_id']),
                'categoria_nombre'         => $r['categoria_nombre'] ?? '',
                'max_seleccion'            => intval($r['max_seleccion']),
            ];
        }
        return $out;
    }

    /** Detalle de un combo (componentes) – nueva estructura */
    public function obtenerComboDetalle($combo_id){
        $combo_id = intval($combo_id);

        // Cabecera (con precio_venta del combo si lo definiste en combos)
        $cab = $this->ejecutar_consulta_simple_preparada(
            "SELECT c.combo_id, c.productos_id, c.activo, c.version_actual,
                    COALESCE(c.precio_venta, p.precio_venta) AS combo_precio,
                    p.nombre AS combo_nombre
             FROM combos c
             INNER JOIN productos p ON p.productos_id = c.productos_id
             WHERE c.combo_id=? AND p.empresa_id=?","ii",[$combo_id,$this->empresaId()]
        );
        if(!$cab || !$cab->num_rows) return null;
        $head = $cab->fetch_assoc();

        // Detalle (receta)
        $sql="SELECT d.combo_detalle_id, d.productos_id,
                     pr.nombre, pr.precio_venta, pr.medida_id AS medida_base_id, m.nombre AS medida_base,
                     d.cantidad_por_porcion, d.unidad, d.merma_pct, d.obligatorio,
                     d.precio_extra, d.version, d.orden
              FROM combo_detalle d
              INNER JOIN productos pr ON pr.productos_id = d.productos_id
              LEFT JOIN medida m ON m.medida_id=pr.medida_id
              WHERE d.combo_id = ? AND d.version=? AND pr.empresa_id=?
              ORDER BY d.obligatorio DESC, d.orden ASC, pr.nombre ASC";
        $rs = $this->ejecutar_consulta_simple_preparada($sql,"iii",[$combo_id,(int)$head['version_actual'],$this->empresaId()]);

        $det=[];
        while($r=$rs->fetch_assoc()){
            $det[]=[
                'combo_detalle_id'    => intval($r['combo_detalle_id']),
                'productos_id'        => intval($r['productos_id']),
                'nombre'              => $r['nombre'],
                'precio_venta'        => floatval($r['precio_venta']),
                'cantidad_por_porcion'=> floatval($r['cantidad_por_porcion']),
                'unidad'              => $r['unidad'],
                'medida_base_id'      => (int)$r['medida_base_id'],
                'medida_base'         => $r['medida_base'],
                'merma_pct'           => floatval($r['merma_pct']),
                'obligatorio'         => intval($r['obligatorio']) ? 1 : 0,
                'precio_extra'        => floatval($r['precio_extra']),
                'version'             => intval($r['version']),
                'orden'               => intval($r['orden'])
            ];
        }

        // Puedes devolver también cabecera si la necesitas
        // return ['cabecera'=>$head, 'detalle'=>$det];
        return $det; // como ya usabas
    }

    /** Valida receta y reglas antes de guardar/editar un combo. */
    protected function validarComboPayload(int $productoPadre, array $items, array $reglas, mysqli $db): array {
        if($productoPadre<=0) return ['status'=>false,'message'=>'Producto combo inválido'];
        if(!$items) return ['status'=>false,'message'=>'El combo debe tener al menos un componente'];

        $vistos=[]; $opcionalesPorCategoria=[];
        foreach($items as $it){
            if (!is_array($it)) return ['status'=>false,'message'=>'Hay un componente inválido'];
            $pid=(int)($it['productos_id']??0);
            $cant=(float)($it['cantidad_por_porcion']??$it['cantidad']??0);
            $merma=(float)($it['merma_pct']??0);
            $extra=(float)($it['precio_extra']??0);
            $obligatorio=$this->componenteObligatorio($it);

            if($pid<=0) return ['status'=>false,'message'=>'Hay un componente sin producto'];
            if($pid===$productoPadre) return ['status'=>false,'message'=>'El producto maestro no puede ser componente de sí mismo'];
            if(isset($vistos[$pid])) return ['status'=>false,'message'=>'No se permiten componentes repetidos'];
            if(!is_finite($cant) || $cant<=0) return ['status'=>false,'message'=>'La cantidad de cada componente debe ser mayor a 0'];
            if($merma<0 || $merma>100) return ['status'=>false,'message'=>'La merma debe estar entre 0 y 100%'];
            if($extra<0) return ['status'=>false,'message'=>'El precio extra no puede ser negativo'];

            $rp=$this->ejecutar_consulta_simple_preparada(
                "SELECT categoria_id FROM productos WHERE productos_id=? AND empresa_id=? AND estado=1 LIMIT 1",
                "ii",[$pid,$this->empresaId()],$db
            );
            if(!$rp || !$rp->num_rows) return ['status'=>false,'message'=>'Un componente no existe, está inactivo o pertenece a otra empresa'];
            $cat=(int)$rp->fetch_assoc()['categoria_id'];
            if(!$obligatorio) $opcionalesPorCategoria[$cat]=($opcionalesPorCategoria[$cat]??0)+1;
            $vistos[$pid]=1;
        }

        $cats=[];
        foreach($reglas as $rg){
            if (!is_array($rg)) return ['status'=>false,'message'=>'Hay una regla inválida'];
            $cat=(int)($rg['categoria_id']??0);
            $max=max(1,(int)($rg['max_seleccion']??1));
            if($cat<=0) return ['status'=>false,'message'=>'Hay una regla sin categoría'];
            if(isset($cats[$cat])) return ['status'=>false,'message'=>'No se puede repetir una categoría en las reglas'];
            $rc=$this->ejecutar_consulta_simple_preparada("SELECT categoria_id FROM categoria WHERE categoria_id=? AND estado=1 LIMIT 1","i",[$cat],$db);
            if(!$rc || !$rc->num_rows) return ['status'=>false,'message'=>'Una categoría de regla no existe o está inactiva'];
            $disponibles=(int)($opcionalesPorCategoria[$cat]??0);
            if($disponibles<=0) return ['status'=>false,'message'=>'Una regla no tiene componentes opcionales de esa categoría'];
            if($max>$disponibles) return ['status'=>false,'message'=>'Una regla permite más selecciones que opciones disponibles'];
            $cats[$cat]=1;
        }
        return ['status'=>true];
    }


    private function escribirComponentesCombo(mysqli $db, int $combo, int $version, array $items): void {
        $stmt = $db->prepare('INSERT INTO combo_detalle
            (combo_id, productos_id, cantidad_por_porcion, unidad, merma_pct, obligatorio, precio_extra, version, orden)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($items as $indice => $item) {
            $producto = (int)$item['productos_id'];
            $cantidad = (float)($item['cantidad_por_porcion'] ?? $item['cantidad']);
            $unidad = isset($item['unidad']) ? trim((string)$item['unidad']) : null;
            $merma = (float)($item['merma_pct'] ?? 0);
            $obligatorio = $this->componenteObligatorio($item) ? 1 : 0;
            $extra = (float)($item['precio_extra'] ?? 0);
            $orden = (int)($item['orden'] ?? ($indice + 1));
            $versionDetalle = (int)($item['version'] ?? $version);
            $stmt->bind_param('iidsdidii', $combo, $producto, $cantidad, $unidad, $merma, $obligatorio, $extra, $versionDetalle, $orden);
            if (!$stmt->execute()) throw new RuntimeException('No se pudo guardar un componente.');
        }
    }

    private function componenteObligatorio(array $item): bool {
        return isset($item['obligatorio']) ? (int)$item['obligatorio'] === 1 : empty($item['es_opcional']);
    }

    private function escribirReglasCombo(mysqli $db, int $combo, array $reglas): void {
        $stmt = $db->prepare('INSERT INTO combo_categoria_regla (combo_id, categoria_id, max_seleccion) VALUES (?, ?, ?)');
        foreach ($reglas as $regla) {
            $categoria = (int)$regla['categoria_id'];
            $maximo = max(1, (int)($regla['max_seleccion'] ?? 1));
            $stmt->bind_param('iii', $combo, $categoria, $maximo);
            if (!$stmt->execute()) throw new RuntimeException('No se pudo guardar una regla de selección.');
        }
    }

    public function guardarCombo($payload) {
        return $this->guardarComposicionCombo(0, $payload);
    }

    public function actualizarCombo($payload) {
        $combo = (int)($payload['combo_id'] ?? 0);
        if ($combo <= 0) return ['status'=>false, 'message'=>'Combo inválido'];
        return $this->guardarComposicionCombo($combo, $payload);
    }

    public function guardarComposicionCombo(int $combo, array $datos, ?mysqli $conexion = null): array {
        $db = $conexion ?? $this->connection();
        $edicion = $combo > 0;
        $empresa = $this->empresaId();
        try {
            if ($conexion === null) $db->begin_transaction();
            $anterior = [];
            if ($edicion) {
                $anterior = $this->ejecutar_consulta_simple_preparada(
                    'SELECT c.productos_id, c.activo, c.precio_venta, c.version_actual FROM combos c
                    JOIN productos p ON p.productos_id=c.productos_id
                    WHERE c.combo_id=? AND p.empresa_id=? FOR UPDATE', 'ii', [$combo, $empresa], $db
                )->fetch_assoc();
                if (!$anterior) throw new DomainException('Combo no disponible');
            }

            $producto = (int)($datos['productos_id'] ?? $anterior['productos_id'] ?? 0);
            $valido = $this->ejecutar_consulta_simple_preparada(
                'SELECT productos_id FROM productos WHERE productos_id=? AND empresa_id=? LIMIT 1 FOR UPDATE',
                'ii', [$producto, $empresa], $db
            );
            if (!$valido->num_rows) throw new DomainException('El producto combo no pertenece a la empresa');
            $duplicado = $this->ejecutar_consulta_simple_preparada(
                'SELECT combo_id FROM combos WHERE productos_id=? AND combo_id<>? LIMIT 1',
                'ii', [$producto, $combo], $db
            );
            if ($duplicado->num_rows) throw new DomainException('Ya existe un combo para ese producto');

            $precio = $datos['precio_venta'] ?? null;
            if (!array_key_exists('precio_venta', $datos) || $precio === '__omit__') $precio = $anterior['precio_venta'] ?? null;
            if ($precio !== null && (!is_numeric($precio) || !is_finite((float)$precio) || (float)$precio < 0
                || (float)$precio > 9999999999.99)) throw new DomainException('El precio del combo no es válido');
            $activo = (int)($datos['activo'] ?? $anterior['activo'] ?? 1) ? 1 : 0;
            $version = (int)($datos['version'] ?? $anterior['version_actual'] ?? 1);

            $items = $datos['items'] ?? null;
            if ($edicion && $conexion !== null && $items !== null) {
                if ($version !== (int)$anterior['version_actual']) {
                    throw new DomainException('El combo cambió. Reabre el producto antes de guardar.');
                }
                ++$version;
            }
            $reglas = $datos['reglas'] ?? null;
            if (($items !== null && !is_array($items)) || ($reglas !== null && !is_array($reglas))) {
                throw new DomainException('El detalle del combo no es válido');
            }
            if (!$edicion || $items !== null || $reglas !== null || $producto !== (int)$anterior['productos_id']) {
                $componentes = $items ?? ($edicion
                    ? $this->ejecutar_consulta_simple_preparada('SELECT productos_id, cantidad_por_porcion, unidad, merma_pct, obligatorio,
                        precio_extra FROM combo_detalle WHERE combo_id=? AND version=?', 'ii', [$combo, (int)$anterior['version_actual']], $db)->fetch_all(MYSQLI_ASSOC)
                    : []);
                $limites = $reglas ?? ($edicion
                    ? $this->ejecutar_consulta_simple_preparada('SELECT categoria_id, max_seleccion FROM combo_categoria_regla
                        WHERE combo_id=?', 'i', [$combo], $db)->fetch_all(MYSQLI_ASSOC)
                    : []);
                $validacion = $this->validarComboPayload($producto, $componentes, $limites, $db);
                if (!$validacion['status']) throw new DomainException($validacion['message']);
            }

            if ($edicion) {
                $this->ejecutar_consulta_simple_preparada(
                    'UPDATE combos SET productos_id=?, activo=?, precio_venta=?, version_actual=?, fecha_actualizacion=NOW() WHERE combo_id=?',
                    'iidii', [$producto, $activo, $precio, $version, $combo], $db
                );
            } else {
                $this->ejecutar_consulta_simple_preparada(
                    'INSERT INTO combos (productos_id, activo, precio_venta, version_actual) VALUES (?, ?, ?, ?)',
                    'iidi', [$producto, $activo, $precio, $version], $db
                );
                $combo = (int)$db->insert_id;
            }

            if (array_key_exists('vigente_desde',$datos)) {
                $horario=IzzyCombosVenta::horario($datos);
                if ($this->hasColumn('combos','hora_hasta')) {
                    $db->execute_query('UPDATE combos SET vigente_desde=?,vigente_hasta=?,hora_desde=?,hora_hasta=? WHERE combo_id=?',
                        [...array_values($horario),$combo]);
                } elseif (array_filter($horario)) throw new DomainException('Aplique la actualización de vigencias de combos antes de programar horarios.');
            }
            if ($items !== null) {
                if ($conexion === null) {
                    $db->execute_query('DELETE FROM combo_detalle WHERE combo_id=? AND version=?', [$combo,$version]);
                }
                $this->escribirComponentesCombo($db, $combo, $version, array_values($items));
            }
            if ($reglas !== null) {
                $this->ejecutar_consulta_simple_preparada('DELETE FROM combo_categoria_regla WHERE combo_id=?', 'i', [$combo], $db);
                $this->escribirReglasCombo($db, $combo, $reglas);
            }

            if ($conexion === null) $db->commit();
            return ['status'=>true, 'message'=>$edicion ? 'Combo actualizado' : 'Combo creado', 'combo_id'=>$combo];
        } catch (Throwable $error) {
            if ($conexion !== null) throw $error;
            $db->rollback();
            if ($error instanceof DomainException) return ['status'=>false, 'message'=>$error->getMessage()];
            error_log('IZZY: fallo al guardar combo. Código '.$error->getCode());
            return ['status'=>false, 'message'=>'No se pudo guardar el combo.'];
        } finally {
            if ($conexion === null) $db->close();
        }
    }

    public function eliminarCombo($combo_id) {
        $combo = (int)$combo_id;
        if ($combo <= 0) return ['status'=>false, 'message'=>'Combo inválido'];
        try {
            $eliminado = $this->ejecutar_consulta_simple_preparada(
                'DELETE c FROM combos c JOIN productos p ON p.productos_id=c.productos_id
                WHERE c.combo_id=? AND p.empresa_id=?', 'ii', [$combo, $this->empresaId()]
            );
            return $eliminado
                ? ['status'=>true, 'message'=>'Combo eliminado']
                : ['status'=>false, 'message'=>'Combo no disponible'];
        } catch (Throwable $error) {
            error_log('IZZY: fallo al eliminar combo. Código '.$error->getCode());
            return ['status'=>false, 'message'=>'No se pudo eliminar el combo.'];
        }
    }

    /** Disponibilidad del combo según hijos OBLIGATORIOS (backflush) usando 'movimientos' */
    public function calcularDisponibilidadCombo($combo_id, $cantidadSolicitada = 1){
        $combo_id=intval($combo_id);
        $cantidadSolicitada=max(1,intval($cantidadSolicitada));
        $empresaId=$this->empresaId();
        $cab=$this->ejecutar_consulta_simple_preparada("SELECT c.version_actual FROM combos c INNER JOIN productos p ON p.productos_id=c.productos_id WHERE c.combo_id=? AND c.activo=1 AND p.empresa_id=? LIMIT 1","ii",[$combo_id,$empresaId]);
        if(!$cab || !$cab->num_rows) return ['status'=>false,'message'=>'Combo no disponible'];
        $version=(int)($cab->fetch_assoc()['version_actual']??0);
        $sql="SELECT d.productos_id,d.cantidad_por_porcion,d.merma_pct,p.almacen_id,a.facturar_cero,a.nombre almacen_nombre
              FROM combo_detalle d INNER JOIN productos p ON p.productos_id=d.productos_id
              LEFT JOIN almacen a ON a.almacen_id=p.almacen_id AND a.empresa_id=p.empresa_id
              WHERE d.combo_id=? AND d.obligatorio=1 AND p.empresa_id=?";
        $types='ii'; $params=[$combo_id,$empresaId];
        if($version>0){ $sql.=' AND d.version=?'; $types.='i'; $params[]=$version; }
        $rs=$this->ejecutar_consulta_simple_preparada($sql,$types,$params);
        if(!$rs || !$rs->num_rows) return ['status'=>false,'message'=>'El combo no tiene componentes obligatorios'];
        $posibles=PHP_INT_MAX; $hayRestriccion=false;
        while($r=$rs->fetch_assoc()){
            $base=(float)$r['cantidad_por_porcion']; $merma=max(0,min(100,(float)$r['merma_pct']));
            $consumo=$base*(1+($merma/100)); if($consumo<=0) return ['status'=>false,'message'=>'La receta contiene una cantidad inválida'];
            if((int)($r['facturar_cero']??0)===1) continue;
            $hayRestriccion=true;
            $saldo=$this->saldoVendibleProductoAlmacen((int)$r['productos_id'],(int)$r['almacen_id']);
            $porciones=(int)floor(($saldo+0.000001)/$consumo);
            $posibles=min($posibles,max(0,$porciones));
        }
        if(!$hayRestriccion) $posibles=999999999;
        if($posibles===PHP_INT_MAX) $posibles=0;
        return ['status'=>true,'disponibles'=>(int)$posibles,'alcanza_para'=>$posibles>=$cantidadSolicitada?'si':'no','solicitados'=>$cantidadSolicitada,'inventario_sin_limite'=>!$hayRestriccion?1:0];
    }

    /* ============================================================
     * ====================  PROMOCIONES  =========================
     * ============================================================ */

    /** Resume líneas comerciales facturadas en el alcance del usuario. */
    public function desempenoComercialPos(bool $combo,int $dias): array {
        $empresa = $this->empresaId();
        $rol = (int)($_SESSION['privilegio_sd'] ?? 0);
        $fecha = self::fechaFiscalActual();
        $desde = $fecha->modify('-'.($dias-1).' days')->format('Y-m-d');
        $parametros = [$empresa,$desde,$fecha->format('Y-m-d')];
        $tipos = 'iss';
        $alcance = '';
        if (!$this->getMenuAccesoLoginConsulta($rol,'reportes')->num_rows || !$this->getSubMenuAccesoLoginConsulta($rol,'reporteVentas')->num_rows) {
            $alcance = ' AND f.colaboradores_id=?';
            $tipos .= 'i';
            $parametros[] = $this->colaboradorId();
        }
        $tabla = $combo ? 'pos_venta_combo' : 'pos_venta_promocion';
        $campo = $combo ? 'productos_id' : 'promo_id';
        return $this->ejecutar_consulta_simple_preparada(
            "SELECT r.$campo id,COUNT(DISTINCT r.factura_id) ordenes,SUM(d.cantidad) unidades,
             SUM(d.cantidad*d.precio-d.descuento) importe,SUM(d.cantidad*d.costo_unitario) costo
             FROM $tabla r JOIN facturas f ON f.facturas_id=r.factura_id AND f.empresa_id=r.empresa_id
             JOIN facturas_detalles d ON d.facturas_detalle_id=r.detalle_id AND d.facturas_id=f.facturas_id
             WHERE r.empresa_id=? AND f.fecha BETWEEN ? AND ? AND f.estado IN (2,3) AND f.number>0 $alcance
             GROUP BY r.$campo WITH ROLLUP",$tipos,$parametros
        )->fetch_all(MYSQLI_ASSOC);
    }

    /** Obtener promociones completas de la empresa actual para gestión */
    public function obtenerPromociones() {
        $empresa=$this->empresaId();
        $asignaciones=[];
        $vinculos=$this->ejecutar_consulta_simple_preparada(
            "SELECT a.promo_id,p.nombre FROM promo_productos a
             JOIN promociones r ON r.promo_id=a.promo_id
             JOIN productos p ON p.productos_id=a.producto_id AND p.empresa_id=r.empresa_id
             WHERE r.empresa_id=?
             UNION ALL
             SELECT a.promo_id,c.nombre FROM promo_categorias a
             JOIN promociones r ON r.promo_id=a.promo_id
             JOIN categoria c ON c.categoria_id=a.categoria_id
             WHERE r.empresa_id=? ORDER BY nombre",'ii',[$empresa,$empresa]);
        while ($v=$vinculos->fetch_assoc()) $asignaciones[$v['promo_id']][]=$v['nombre'];
        $sql = "SELECT promo_id, nombre, descripcion, tipo_descuento, valor,
                       fecha_inicio, fecha_fin, hora_inicio, hora_fin, dias_semana,
                       prioridad, aplica_a, acumula_con_mayoreo, estado, imagen IS NOT NULL AS tiene_imagen
                FROM promociones
                WHERE empresa_id = ?
                ORDER BY estado DESC, prioridad DESC, fecha_fin DESC, nombre ASC";
        $rs = $this->ejecutar_consulta_simple_preparada($sql, "i", [$this->empresaId()]);
        $out = [];
        if ($rs) {
            while ($r = $rs->fetch_assoc()) {
                $out[] = [
                    'promo_id' => intval($r['promo_id']),
                    'asignaciones' => $asignaciones[$r['promo_id']] ?? [],
                    'nombre' => $r['nombre'],
                    'descripcion' => $r['descripcion'] ?? '',
                    'tipo_descuento' => $r['tipo_descuento'],
                    'valor' => floatval($r['valor']),
                    'fecha_inicio' => $r['fecha_inicio'],
                    'fecha_fin' => $r['fecha_fin'],
                    'hora_inicio' => $r['hora_inicio'],
                    'hora_fin' => $r['hora_fin'],
                    'dias_semana' => $r['dias_semana'],
                    'prioridad' => intval($r['prioridad']),
                    'aplica_a' => $r['aplica_a'],
                    'acumula_con_mayoreo' => intval($r['acumula_con_mayoreo']),
                    'estado' => intval($r['estado']),
                    'tiene_imagen' => (bool)$r['tiene_imagen']
                ];
            }
        }
        return $out;
    }

    /** Obtener listado mínimo de promociones para selects */
    public function obtenerPromocionesMin() {
        $sql = "SELECT promo_id, nombre 
                FROM promociones 
                WHERE empresa_id = ? AND estado = 1
                ORDER BY nombre ASC";
        $rs = $this->ejecutar_consulta_simple_preparada($sql, "i", [$this->empresaId()]);
        $out = [];
        while($r = $rs->fetch_assoc()) {
            $out[] = [
                'promo_id' => intval($r['promo_id']),
                'nombre' => $r['nombre']
            ];
        }
        return $out;
    }

    private function validarReglasPromocion(array $reglas): void {
        $nombre = trim((string)$reglas['nombre']);
        if ($nombre === '' || mb_strlen($nombre) > 120) {
            throw new DomainException('Ingresa un nombre de hasta 120 caracteres.');
        }
        $valor = (float)$reglas['valor'];
        if (!is_finite($valor) || $valor <= 0 || $valor > 9999999999.99 || ($reglas['tipo_descuento'] === 'PORC' && $valor > 100)) {
            throw new DomainException('Ingresa un descuento positivo. El porcentaje máximo es 100 %.');
        }
        foreach (['fecha_inicio', 'fecha_fin'] as $campo) {
            $fecha = substr((string)$reglas[$campo], 0, 10);
            $fechaVerificada = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
            if (!$fechaVerificada || $fechaVerificada->format('Y-m-d') !== $fecha) {
                throw new DomainException('Verifica las fechas de vigencia.');
            }
        }
        if (substr($reglas['fecha_inicio'], 0, 10) > substr($reglas['fecha_fin'], 0, 10)) {
            throw new DomainException('La fecha final debe ser igual o posterior a la inicial.');
        }
    }

    /** Guardar una nueva promoción */
    public function guardarPromocion($data, ?mysqli $db = null) {
        $empresa_id = $this->empresaId();
        $nombre = $this->cleanString($data['nombre'] ?? '');
        $descripcion = $this->cleanString($data['descripcion'] ?? '');
        $tipo_descuento = $this->cleanString($data['tipo_descuento'] ?? 'PORC');
        $valor = floatval($data['valor'] ?? 0);
        $fecha_inicio = $this->cleanString($data['fecha_inicio'] ?? '');
        $fecha_fin = $this->cleanString($data['fecha_fin'] ?? '');
        $hora_inicio = $data['hora_inicio'] ?? null;
        $hora_fin = $data['hora_fin'] ?? null;
        $dias_semana = $data['dias_semana'] ?? null;
        $prioridad = intval($data['prioridad'] ?? 0);
        $aplica_a = $this->cleanString($data['aplica_a'] ?? 'PRODUCTO');
        $acumula_con_mayoreo = intval($data['acumula_con_mayoreo'] ?? 0) ? 1 : 0;
        $estado = intval($data['estado'] ?? 1) ? 1 : 0;
        $creado_por = $this->colaboradorId();

        $this->validarReglasPromocion(compact('nombre','tipo_descuento','valor','fecha_inicio','fecha_fin'));

        try {
            $sql = "INSERT INTO promociones (
                empresa_id, nombre, descripcion, imagen, tipo_descuento, valor,
                fecha_inicio, fecha_fin, hora_inicio, hora_fin, dias_semana,
                prioridad, aplica_a, acumula_con_mayoreo, estado, creado_por, creado_en
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            
            $db ??= $this->connection();
            $ok = $this->ejecutar_consulta_simple_preparada(
                $sql, 
                "issssdsssssisiii",
                [
                    $empresa_id, $nombre, $descripcion, $data['imagen'] ?? null, $tipo_descuento, $valor,
                    $fecha_inicio, $fecha_fin, $hora_inicio, $hora_fin, $dias_semana,
                    $prioridad, $aplica_a, $acumula_con_mayoreo, $estado, $creado_por
                ], $db
            );
            
            if ($ok) {
                return ['status' => true, 'message' => 'Promoción guardada', 'promo_id' => $db->insert_id];
            } else {
                return ['status' => false, 'message' => 'No se pudo guardar la promoción'];
            }
        } catch (Throwable $e) {
            error_log('IZZY: error al guardar promoción: '.$e->getMessage());
            return ['status' => false, 'message' => 'No se pudo guardar la promoción.'];
        }
    }

    /** Actualizar una promoción existente */
    public function actualizarPromocion($promo_id, $fields, ?mysqli $db = null) {
        $promo_id = intval($promo_id);
        if ($promo_id <= 0) {
            return ['status' => false, 'message' => 'ID de promoción inválido'];
        }
        $actual = $this->ejecutar_consulta_simple_preparada(
            'SELECT nombre,tipo_descuento,valor,fecha_inicio,fecha_fin FROM promociones WHERE promo_id=? AND empresa_id=?',
            'ii', [$promo_id,$this->empresaId()], $db
        )->fetch_assoc();
        if (!$actual) throw new DomainException('Promoción no disponible en esta empresa.');
        if (array_intersect_key($fields,$actual)) $this->validarReglasPromocion(array_replace($actual,$fields));

        // Construir la consulta dinámicamente
        $sets = [];
        $types = '';
        $values = [];
        if (array_key_exists('imagen', $fields)) {
            $sets[] = 'imagen = ?';
            $types .= 's';
            $values[] = $fields['imagen'];
        }
        
        if (isset($fields['nombre'])) {
            $sets[] = "nombre = ?";
            $types .= 's';
            $values[] = $this->cleanString($fields['nombre']);
        }
        
        if (isset($fields['descripcion'])) {
            $sets[] = "descripcion = ?";
            $types .= 's';
            $values[] = $this->cleanString($fields['descripcion']);
        }
        
        if (isset($fields['tipo_descuento'])) {
            $sets[] = "tipo_descuento = ?";
            $types .= 's';
            $values[] = $this->cleanString($fields['tipo_descuento']);
        }
        
        if (isset($fields['valor'])) {
            $sets[] = "valor = ?";
            $types .= 'd';
            $values[] = floatval($fields['valor']);
        }
        
        if (isset($fields['fecha_inicio'])) {
            $sets[] = "fecha_inicio = ?";
            $types .= 's';
            $values[] = $this->cleanString($fields['fecha_inicio']);
        }
        
        if (isset($fields['fecha_fin'])) {
            $sets[] = "fecha_fin = ?";
            $types .= 's';
            $values[] = $this->cleanString($fields['fecha_fin']);
        }
        
        if (array_key_exists('hora_inicio', $fields)) {
            $sets[] = "hora_inicio = ?";
            $types .= 's';
            $values[] = $fields['hora_inicio'];
        }
        
        if (array_key_exists('hora_fin', $fields)) {
            $sets[] = "hora_fin = ?";
            $types .= 's';
            $values[] = $fields['hora_fin'];
        }
        
        if (array_key_exists('dias_semana', $fields)) {
            $sets[] = "dias_semana = ?";
            $types .= 's';
            $values[] = $fields['dias_semana'];
        }
        
        if (isset($fields['prioridad'])) {
            $sets[] = "prioridad = ?";
            $types .= 'i';
            $values[] = intval($fields['prioridad']);
        }
        
        if (isset($fields['aplica_a'])) {
            $sets[] = "aplica_a = ?";
            $types .= 's';
            $values[] = $this->cleanString($fields['aplica_a']);
        }
        
        if (isset($fields['acumula_con_mayoreo'])) {
            $sets[] = "acumula_con_mayoreo = ?";
            $types .= 'i';
            $values[] = intval($fields['acumula_con_mayoreo']) ? 1 : 0;
        }
        
        if (isset($fields['estado'])) {
            $sets[] = "estado = ?";
            $types .= 'i';
            $values[] = intval($fields['estado']) ? 1 : 0;
        }
        
        if (empty($sets)) {
            return ['status' => false, 'message' => 'No se proporcionaron campos para actualizar'];
        }
        
        $types .= 'i'; // Para el ID al final
        $values[] = $promo_id;
        
        $sql = "UPDATE promociones SET " . implode(', ', $sets) . " WHERE promo_id = ? AND empresa_id = " . $this->empresaId();
        
        $ok = $this->ejecutar_consulta_simple_preparada($sql, $types, $values, $db);
        
        if ($ok) {
            return ['status' => true, 'message' => 'Promoción actualizada'];
        } else {
            return ['status' => false, 'message' => 'No se pudo actualizar la promoción'];
        }
    }

    /** Obtener productos asignados a una promoción */
    public function obtenerProductosDePromo($promo_id) {
        $promo_id = intval($promo_id);
        if ($promo_id <= 0) {
            return [];
        }
        
        $sql = "SELECT pp.producto_id, p.nombre, p.precio_venta
                FROM promo_productos pp
                INNER JOIN productos p ON p.productos_id = pp.producto_id
                INNER JOIN promociones pr ON pr.promo_id=pp.promo_id AND pr.empresa_id=p.empresa_id
                WHERE pp.promo_id = ? AND pr.empresa_id=?
                ORDER BY p.nombre ASC";
        
        $rs = $this->ejecutar_consulta_simple_preparada($sql, "ii", [$promo_id,$this->empresaId()]);
        $out = [];
        
        while ($r = $rs->fetch_assoc()) {
            $out[] = [
                'producto_id' => intval($r['producto_id']),
                'nombre' => $r['nombre'],
                'precio_venta' => floatval($r['precio_venta'])
            ];
        }
        
        return $out;
    }

    public function asignarProductosAPromo($promo_id, $productos_ids) {
        return $this->reemplazarAsignacionesPromo((int)$promo_id, $productos_ids, true);
    }

    public function quitarProductoDePromo($promo_id, $producto_id) {
        return $this->quitarAsignacionPromo((int)$promo_id, (int)$producto_id, true);
    }

    /** Obtener categorías asignadas a una promoción */
    public function obtenerCategoriasDePromo($promo_id) {
        $promo_id = intval($promo_id);
        if ($promo_id <= 0) {
            return [];
        }
        
        $sql = "SELECT pc.categoria_id, c.nombre
                FROM promo_categorias pc
                INNER JOIN categoria c ON c.categoria_id = pc.categoria_id
                INNER JOIN promociones pr ON pr.promo_id=pc.promo_id
                WHERE pc.promo_id = ? AND pr.empresa_id=?
                ORDER BY c.nombre ASC";
        
        $rs = $this->ejecutar_consulta_simple_preparada($sql, "ii", [$promo_id,$this->empresaId()]);
        $out = [];
        
        while ($r = $rs->fetch_assoc()) {
            $out[] = [
                'categoria_id' => intval($r['categoria_id']),
                'nombre' => $r['nombre']
            ];
        }
        
        return $out;
    }

    public function asignarCategoriasAPromo($promo_id, $categorias_ids) {
        return $this->reemplazarAsignacionesPromo((int)$promo_id, $categorias_ids, false);
    }

    public function quitarCategoriaDePromo($promo_id, $categoria_id) {
        return $this->quitarAsignacionPromo((int)$promo_id, (int)$categoria_id, false);
    }

    public function guardarPromocionConAsignaciones(array $datos,array $asignaciones,int $promo = 0): array {
        if (!is_array($asignaciones['productos'] ?? null) || !is_array($asignaciones['categorias'] ?? null)) {
            throw new DomainException('Asignaciones de promoción inválidas.');
        }
        $requerida = ['PRODUCTO'=>'productos','CATEGORIA'=>'categorias'][$datos['aplica_a'] ?? 'PRODUCTO'] ?? null;
        if ($requerida && !$asignaciones[$requerida]) throw new DomainException('Agrega las asignaciones requeridas por la promoción.');
        $db = $this->connection();
        $db->begin_transaction();
        try {
            $resultado = $promo ? $this->actualizarPromocion($promo,$datos,$db) : $this->guardarPromocion($datos,$db);
            if (!$resultado['status']) throw new DomainException($resultado['message']);
            $id = $promo ?: $resultado['promo_id'];
            foreach (['productos','categorias'] as $tipo) {
                $asignada = $this->reemplazarAsignacionesPromo($id,$asignaciones[$tipo],$tipo === 'productos',$db);
                if (!$asignada['status']) throw new DomainException($asignada['message']);
            }
            $db->commit();
            return $resultado;
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        } finally {
            $db->close();
        }
    }

    private function reemplazarAsignacionesPromo(int $promo, array $ids, bool $productos, ?mysqli $conexion = null): array {
        $ids = array_unique(array_map('intval', $ids));
        if ((!$ids && !$conexion) || ($ids && min($ids) <= 0)) return ['status'=>false, 'message'=>'Seleccione asignaciones válidas.'];
        [$tabla, $columna] = $productos ? ['promo_productos', 'producto_id'] : ['promo_categorias', 'categoria_id'];
        $empresa = $this->empresaId();
        $db = $conexion ?? $this->connection();
        try {
            if (!$conexion) $db->begin_transaction();
            $promocion = $this->ejecutar_consulta_simple_preparada(
                'SELECT promo_id FROM promociones WHERE promo_id=? AND empresa_id=? LIMIT 1 FOR UPDATE',
                'ii', [$promo, $empresa], $db
            );
            if (!$promocion->num_rows) throw new DomainException('Promoción no disponible.');
            $this->ejecutar_consulta_simple_preparada("DELETE FROM $tabla WHERE promo_id=?", 'i', [$promo], $db);

            $consulta = $productos
                ? 'SELECT ?, productos_id FROM productos WHERE productos_id=? AND empresa_id=? AND estado=1'
                : 'SELECT ?, categoria_id FROM categoria WHERE categoria_id=? AND estado=1';
            $stmt = $db->prepare("INSERT INTO $tabla (promo_id, $columna) $consulta");
            $id = 0;
            if ($productos) {
                $stmt->bind_param('iii', $promo, $id, $empresa);
            } else {
                $stmt->bind_param('ii', $promo, $id);
            }
            foreach ($ids as $id) {
                if (!$stmt->execute() || $stmt->affected_rows !== 1) {
                    throw new DomainException('Una opción seleccionada no está disponible.');
                }
            }
            if (!$conexion) $db->commit();
            return ['status'=>true, 'message'=>'Asignaciones guardadas.'];
        } catch (Throwable $error) {
            if (!$conexion) $db->rollback();
            if ($error instanceof DomainException) return ['status'=>false, 'message'=>$error->getMessage()];
            error_log('IZZY: fallo al guardar asignaciones de promoción. Código '.$error->getCode());
            return ['status'=>false, 'message'=>'No se pudieron guardar las asignaciones.'];
        } finally {
            if (!$conexion) $db->close();
        }
    }

    private function quitarAsignacionPromo(int $promo, int $id, bool $productos): array {
        [$tabla, $columna] = $productos ? ['promo_productos', 'producto_id'] : ['promo_categorias', 'categoria_id'];
        $ok = $this->ejecutar_consulta_simple_preparada(
            "DELETE asignacion FROM $tabla asignacion JOIN promociones p USING(promo_id)
             WHERE asignacion.promo_id=? AND asignacion.$columna=? AND p.empresa_id=?",
            'iii', [$promo, $id, $this->empresaId()]
        );
        return $ok ? ['status'=>true, 'message'=>'Asignación eliminada.']
            : ['status'=>false, 'message'=>'Asignación no disponible.'];
    }

    /** Obtener, para cada producto, la promoción vigente con MAYOR prioridad
     *  e incluir fecha/hora de fin para el contador en el front. */
    public function obtenerPromocionesVigentesProductos(array $productos = [], ?mysqli $db = null) {
        $marcas = $productos ? 'AND v.producto_id IN ('.implode(',',array_fill(0,count($productos),'?')).')' : '';
        $sql = "SELECT elegida.producto_id, elegida.promo_id, elegida.tipo_descuento, elegida.valor, elegida.prioridad,
                       pr.nombre AS promo_nombre, DATE(pr.fecha_fin) AS fecha_fin, pr.hora_fin,
                       pr.imagen IS NOT NULL AS tiene_imagen,
                       CASE
                           WHEN pr.hora_inicio > pr.hora_fin AND TIME(UTC_TIMESTAMP() - INTERVAL 6 HOUR) >= pr.hora_inicio
                               THEN DATE(UTC_TIMESTAMP() - INTERVAL 6 HOUR + INTERVAL 1 DAY)
                           WHEN pr.hora_fin IS NOT NULL OR pr.hora_inicio IS NOT NULL OR COALESCE(pr.dias_semana,'') <> ''
                               THEN DATE(UTC_TIMESTAMP() - INTERVAL 6 HOUR)
                           ELSE pr.fecha_fin
                       END AS fecha_fin_ventana
                FROM (
                    SELECT v.*, ROW_NUMBER() OVER (PARTITION BY v.producto_id
                        ORDER BY v.prioridad DESC, v.promo_id DESC) AS posicion
                    FROM v_promos_vigentes_producto v
                    WHERE v.empresa_id=? $marcas
                ) elegida
                JOIN promociones pr ON pr.promo_id=elegida.promo_id
                WHERE elegida.posicion=1";
        $rs = $this->ejecutar_consulta_simple_preparada($sql,str_repeat('i',count($productos)+1),[$this->empresaId(),...$productos],$db);

        $promos = [];
        while ($r = $rs->fetch_assoc()) {
            $pid = (int)$r['producto_id'];
            $fecha_fin = (string)$r['fecha_fin'];
            $hora_fin  = $r['hora_fin'] ? (string)$r['hora_fin'] : '23:59:59';
            $fin_iso   = $r['fecha_fin_ventana'] . 'T' . $hora_fin . '-06:00';

            $promos[$pid] = [
                'promo_id'       => (int)$r['promo_id'],
                'nombre'         => $r['promo_nombre'],
                'tiene_imagen'   => (bool)$r['tiene_imagen'],
                'tipo_descuento' => $r['tipo_descuento'],
                'valor'          => (float)$r['valor'],
                'prioridad'      => (int)$r['prioridad'],
                'fecha_fin'      => $fecha_fin,
                'hora_fin'       => $r['hora_fin'],
                'fin_iso'        => $fin_iso
            ];
        }
        return $promos;
    }
    
    /** Crear factura en BORRADOR (estado=1) + detalle, sin usar $db externo */
    private function prepararDetalleBorrador(array $items, mysqli $db, int $factura = 0, string $canal = 'pos'): array {
        if (!$items) throw new DomainException('El detalle de la venta está vacío.');
        $ids = array_values(array_unique(array_map(static fn(array $item) =>
            (int)($item['productos_id'] ?? $item['producto_id'] ?? 0), $items)));
        IzzySuperiorPendiente::validar($db, $this->empresaId(), $ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $recetaActual = $this->hasColumn('pos_recetas','activa')
            ? "(SELECT IF(r.activa=1 AND r.modo='preparacion',r.receta_id,0) FROM pos_recetas r
                 WHERE r.empresa_id=p.empresa_id AND r.productos_id=p.productos_id ORDER BY version DESC LIMIT 1)"
            : '0';
        $disponibilidad = IzzyCanalesProducto::filtro($db, $canal);
        $productos = $this->ejecutar_consulta_simple_preparada(
            "SELECT p.productos_id, COALESCE(c.precio_venta,p.precio_venta) precio_venta,
                ($disponibilidad) AS disponible_canal,
                p.isv_venta,p.isv1,p.isv2,c.combo_id,$recetaActual receta_actual
             FROM productos p LEFT JOIN combos c ON c.productos_id=p.productos_id AND c.activo=1
             WHERE p.empresa_id=? AND p.estado=1 AND p.productos_id IN ($placeholders)",
            str_repeat('i', count($ids) + 1), [$this->empresaId(), ...$ids], $db
        )->fetch_all(MYSQLI_ASSOC);
        $impuestos = array_column($productos, null, 'productos_id');
        $pendientesQr = [];
        if ($factura > 0 && $canal === 'pos' && $this->hasTable('pos_menu_qr_pedidos')
            && $db->execute_query('SELECT 1 FROM pos_menu_qr_pedidos WHERE empresa_id=? AND factura_id=?',
                [$this->empresaId(),$factura])->fetch_row()) {
            $pendientesQr = array_column($db->execute_query(
                'SELECT productos_id, SUM(cantidad) cantidad FROM facturas_detalles WHERE facturas_id=? GROUP BY productos_id',
                [$factura]
            )->fetch_all(MYSQLI_ASSOC),'cantidad','productos_id');
        }
        $tasas = $this->getISVActivosMap($db);
        $conOferta = array_values(array_unique(array_map(static fn(array $item): int =>
            (int)($item['productos_id'] ?? $item['producto_id'] ?? 0),
            array_filter($items,static fn(array $item): bool => !empty($item['promo_id'])))));
        $promos = $conOferta ? $this->obtenerPromocionesVigentesProductos($conOferta,$db) : [];
        $versiones = [];
        if ($factura > 0 && $this->hasTable('pos_venta_receta')) {
            $versiones = array_column($db->execute_query('SELECT * FROM pos_venta_receta WHERE empresa_id=? AND factura_id=? FOR UPDATE',
                [$this->empresaId(),$factura])->fetch_all(MYSQLI_ASSOC),null,'linea');
        }
        $recetas = new IzzyRecetas($db,$this->empresaId(),$this->usuarioId());
        $composiciones = $factura > 0 && $this->hasTable('pos_venta_combo') ? array_column($db->execute_query(
            'SELECT * FROM pos_venta_combo WHERE empresa_id=? AND factura_id=? FOR UPDATE',
            [$this->empresaId(),$factura])->fetch_all(MYSQLI_ASSOC),null,'linea') : [];
        $comboVenta = new IzzyCombosVenta($db,$this->empresaId(),$this->usuarioId());
        $enviadas = [];
        $combosEnviados = [];
        $lineas = [];
        $total = 0.0;
        foreach ($items as $item) {
            $id = (int)($item['productos_id'] ?? $item['producto_id'] ?? 0);
            $cantidad = (float)IzzyInventario::decimal(IzzyInventario::unidades($item['cantidad'] ?? null));
            $precio = filter_var($item['precio'] ?? null, FILTER_VALIDATE_FLOAT);
            $descuento = filter_var($item['descuento'] ?? 0, FILTER_VALIDATE_FLOAT);
            if (!isset($impuestos[$id])) throw new DomainException('Un producto no está disponible para esta empresa.');
            if ((int)$impuestos[$id]['disponible_canal'] !== 1) {
                $restante = isset($pendientesQr[$id]) ? IzzyInventario::unidades($pendientesQr[$id]) : 0;
                $solicitado = IzzyInventario::unidades($item['cantidad'] ?? null);
                if ($solicitado > $restante) throw new DomainException('No se puede agregar este producto en el canal de venta actual.');
                $pendientesQr[$id] = IzzyInventario::decimal($restante - $solicitado);
            }
            if ($cantidad <= 0 || $precio === false || $descuento === false || $precio < 0 || $descuento < 0
                || $descuento > $cantidad * $precio) throw new DomainException('Revise las cantidades, precios y descuentos.');
            $personalizacion = null;
            $composicion = null;
            if (empty($item['receta_id']) && !empty($impuestos[$id]['receta_actual'])) {
                throw new DomainException('Actualiza el catálogo y vuelve a añadir el producto con su receta.');
            }
            if (!empty($impuestos[$id]['combo_id'])) $precio = (float)$impuestos[$id]['precio_venta'];
            if (!empty($item['combo'])) {
                $linea = strtolower((string)($item['linea'] ?? ''));
                if (!preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D',$linea)
                    || isset($combosEnviados[$linea]) || !empty($item['receta_id'])) {
                    throw new DomainException('La línea del combo no es válida.');
                }
                $seleccion = $item['combo'];
                if (!is_array($seleccion) || !is_array($seleccion['opciones'] ?? null) || !is_array($seleccion['ajustes'] ?? null)) {
                    throw new DomainException('Revisa las opciones del combo.');
                }
                $seleccion = [
                    'version'=>(int)($seleccion['version'] ?? 0), 'opciones'=>$seleccion['opciones'], 'ajustes'=>$seleccion['ajustes']
                ];
                $ajustesJson = json_encode($seleccion,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $anterior = $composiciones[$linea] ?? null;
                if ($anterior && ((int)$anterior['productos_id'] !== $id || (float)$anterior['despachada'] > $cantidad
                    || $anterior['seleccion'] !== $ajustesJson)) throw new DomainException('El combo guardado cambió. Añádelo en una línea nueva.');
                $datosCombo = $anterior
                    ? json_decode($anterior['composicion'],true,64,JSON_THROW_ON_ERROR)
                    : $comboVenta->cotizar($id,$seleccion['version'],$seleccion['opciones'],$seleccion['ajustes'],true);
                $precio = (float)$datosCombo['precio'];
                $composicion = [$linea,$ajustesJson,json_encode($datosCombo,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
                $combosEnviados[$linea] = true;
            }
            if (!empty($item['receta_id'])) {
                $linea = strtolower((string)($item['linea'] ?? ''));
                if (!preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D',$linea) || isset($enviadas[$linea])) {
                    throw new DomainException('La identificación de una línea personalizada no es válida.');
                }
                $anterior = $versiones[$linea] ?? null;
                $recetaId = (int)$item['receta_id'];
                $seleccion = $item['seleccion'] ?? [];
                if (!is_array($seleccion)) throw new DomainException('La selección de ingredientes no es válida.');
                if ($anterior && ((int)$anterior['productos_id'] !== $id || (int)$anterior['receta_id'] !== $recetaId
                    || (float)$anterior['consumida'] > $cantidad)) {
                    throw new DomainException('Una línea enviada a preparación no puede alterarse.');
                }
                if (!$anterior) {
                    $vigente = $recetas->vigente($id);
                    if ((int)($vigente['receta_id'] ?? 0) !== $recetaId) {
                        throw new DomainException('La receta fue actualizada. Vuelve a añadir el producto.');
                    }
                }
                $resumen = $recetas->personalizar($id,$recetaId,$seleccion);
                $preferencias = json_encode($resumen['seleccion'],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                if ($anterior && $preferencias !== $anterior['seleccion']) {
                    throw new DomainException('Quita la línea no preparada y agrega la nueva selección.');
                }
                $precio = (float)($anterior['precio'] ?? $resumen['precio']);
                if ($descuento > $cantidad * $precio) throw new DomainException('El descuento supera el precio de la línea.');
                $personalizacion = [$linea,$recetaId,$preferencias,$anterior['insumos'] ?? json_encode($resumen['consumo'],JSON_THROW_ON_ERROR),
                    $anterior['instrucciones'] ?? json_encode($resumen['instrucciones'],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
                $enviadas[$linea] = true;
            }

            $promoId = (int)($item['promo_id'] ?? 0);
            if ($promoId > 0) {
                $promo = $promos[$id] ?? null;
                if (!$promo || $promo['promo_id'] !== $promoId) {
                    throw new DomainException('La promoción cambió de vigencia. Actualiza el catálogo y vuelve a añadir el producto.');
                }
                $basePromocion = (float)$impuestos[$id]['precio_venta'];
                if (!$personalizacion && !$composicion) $precio = $basePromocion;
                $basePromocion = min($precio,$basePromocion);
                $unitario = $promo['tipo_descuento'] === 'PORC' ? $basePromocion*$promo['valor']/100 : $promo['valor'];
                $descuento = min($cantidad*$precio,round(min($basePromocion,max(0,$unitario))*$cantidad,2));
            }
            $base = max(0,$cantidad * $precio - $descuento);
            ['isv_valor'=>$isv1, 'isv_valor1'=>$isv2] =
                self::calcularImpuestosVenta($impuestos[$id], $base, $tasas[1], $tasas[2]);
            $medida = (string)($item['medida'] ?? 'UNIDAD');
            $lineas[] = [$id, $cantidad, $precio, $isv1, $isv2, $descuento, $medida, $personalizacion, $promoId, $composicion];
            $total += $base + $isv1 + $isv2;
        }
        foreach (array_diff_key($composiciones,$combosEnviados) as $faltante) {
            if ((float)$faltante['despachada'] > 0) throw new DomainException('La cuenta incluye un combo enviado a preparación.');
            $db->execute_query('DELETE FROM pos_venta_combo WHERE empresa_id=? AND factura_id=? AND linea=?',
                [$this->empresaId(),$factura,$faltante['linea']]);
        }
        foreach (array_diff_key($versiones,$enviadas) as $faltante) {
            if ((float)$faltante['consumida'] > 0) throw new DomainException('La cuenta incluye una preparación con consumo registrado.');
            $db->execute_query('DELETE FROM pos_venta_receta WHERE empresa_id=? AND factura_id=? AND linea=?',
                [$this->empresaId(),$factura,$faltante['linea']]);
        }
        return [round($total, 2), $lineas];
    }

    private function guardarDetalleBorrador(mysqli $db, int $factura, array $lineas, bool $reemplazar): void {
        $ultimo = $db->query(
            'SELECT facturas_detalle_id FROM facturas_detalles ORDER BY facturas_detalle_id DESC LIMIT 1 FOR UPDATE'
        )->fetch_row();
        $id = (int)($ultimo[0] ?? 0);
        $idsPorLinea = [];
        if ($reemplazar) {
            foreach (['pos_venta_receta','pos_venta_combo'] as $tabla) {
                if (!$this->hasTable($tabla)) continue;
                $idsPorLinea += array_column($db->execute_query(
                    "SELECT linea,detalle_id FROM $tabla WHERE empresa_id=? AND factura_id=?",
                    [$this->empresaId(),$factura]
                )->fetch_all(MYSQLI_ASSOC),'detalle_id','linea');
            }
            $conservar = array_values($idsPorLinea);
            $excluir = $conservar ? ' AND facturas_detalle_id NOT IN ('.implode(',',array_fill(0,count($conservar),'?')).')' : '';
            $db->execute_query('DELETE FROM facturas_detalles WHERE facturas_id=?'.$excluir,[$factura,...$conservar]);
        }
        $stmt = $db->prepare(
            'INSERT INTO facturas_detalles
             (facturas_detalle_id, facturas_id, productos_id, cantidad, precio, isv_valor, isv_valor1, descuento, medida)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE cantidad=VALUES(cantidad),precio=VALUES(precio),isv_valor=VALUES(isv_valor),
                isv_valor1=VALUES(isv_valor1),descuento=VALUES(descuento),medida=VALUES(medida)'
        );
        $combos = new IzzyCombosVenta($db,$this->empresaId(),$this->usuarioId());
        foreach ($lineas as [$producto, $cantidad, $precio, $isv1, $isv2, $descuento, $medida, $personalizacion, $promoId, $composicion]) {
            $lineaPersistente = $personalizacion[0] ?? $composicion[0] ?? '';
            $detalleId = (int)($idsPorLinea[$lineaPersistente] ?? 0);
            if (!$detalleId) $detalleId = ++$id;
            $stmt->bind_param('iiiddddds', $detalleId, $factura, $producto, $cantidad, $precio, $isv1, $isv2, $descuento, $medida);
            if (!$stmt->execute()) throw new RuntimeException('No se pudo registrar el detalle de la factura.');
            if ($promoId > 0) $db->execute_query(
                'INSERT INTO pos_venta_promocion (empresa_id,factura_id,detalle_id,promo_id) VALUES (?,?,?,?)
                 ON DUPLICATE KEY UPDATE promo_id=VALUES(promo_id)',
                [$this->empresaId(),$factura,$detalleId,$promoId]);
            elseif (isset($idsPorLinea[$lineaPersistente]) && $this->hasTable('pos_venta_promocion')) {
                $db->execute_query('DELETE FROM pos_venta_promocion WHERE empresa_id=? AND factura_id=? AND detalle_id=?',
                    [$this->empresaId(),$factura,$detalleId]);
            }
            if ($personalizacion) {
                [$linea,$receta,$seleccion,$insumos,$instrucciones] = $personalizacion;
                $db->execute_query(
                    'INSERT INTO pos_venta_receta (empresa_id,factura_id,linea,detalle_id,productos_id,receta_id,cantidad,precio,seleccion,insumos,instrucciones)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?)
                     ON DUPLICATE KEY UPDATE detalle_id=VALUES(detalle_id),cantidad=VALUES(cantidad)',
                    [$this->empresaId(),$factura,$linea,$detalleId,$producto,$receta,$cantidad,$precio,$seleccion,$insumos,$instrucciones]
                );
            }
            if ($composicion) {
                [$linea,$seleccion,$datos] = $composicion;
                $combos->guardarComposicion($factura,$linea,$detalleId,$producto,$cantidad,$precio,$seleccion,$datos);
            }
        }
    }

    public function crearFacturaBorrador(array $params): array {
        $db = $this->connection();
        try {
            $db->begin_transaction();
            $factura = $this->insertarBorrador($db, $params);
            $db->commit();
            return ['status'=>true, 'factura_id'=>$factura];
        } catch (Throwable $error) {
            $db->rollback();
            if ($error instanceof DomainException) return ['status'=>false, 'message'=>$error->getMessage()];
            error_log('IZZY: fallo al crear borrador de Restaurante. Código '.$error->getCode());
            return ['status'=>false, 'message'=>'No se pudo registrar la factura.'];
        } finally {
            $db->close();
        }
    }

    private function insertarBorrador(mysqli $db, array $params, string $canal = 'pos'): int
    {
        [$importe, $detalle] = $this->prepararDetalleBorrador($params['detalle'] ?? [], $db, 0, $canal);
        $ultimo = $db->query('SELECT facturas_id FROM facturas ORDER BY facturas_id DESC LIMIT 1 FOR UPDATE')->fetch_row();
        $factura = (int)($ultimo[0] ?? 0) + 1;
        $fecha = date('Y-m-d');
        $guardado = $this->ejecutar_consulta_simple_preparada(
            'INSERT INTO facturas
             (facturas_id, clientes_id, secuencia_facturacion_id, apertura_id, number, tipo_factura, colaboradores_id,
              importe, notas, fecha, estado, usuario, empresa_id, fecha_registro, fecha_dolar)
             VALUES (?, ?, ?, ?, 0, ?, ?, ?, ?, ?, 1, ?, ?, NOW(), ?)',
            'iiiiiidssiis',
            [$factura, (int)$params['clientes_id'], (int)$params['secuencia_facturacion_id'],
             (int)$params['apertura_id'], (int)$params['tipo_factura'], $this->colaboradorId(), $importe,
             $this->cleanString($params['notas'] ?? ''), $fecha, $this->usuarioId(), $this->empresaId(), $fecha], $db
        );
        if (!$guardado) throw new RuntimeException('No se pudo crear la factura.');
        $this->guardarDetalleBorrador($db, $factura, $detalle, false);
        if (isset($params['servicio_tipo'])) {
            $guardado = $this->guardarContextoCuenta($factura, (int)$params['mesa_id'], $params['servicio_tipo'], $db);
            if (!$guardado['status']) throw new DomainException($guardado['message']);
        }
        return $factura;
    }

    public function recibirPedidoMenuQr(int $id): int
    {
        $db = $this->connection();
        try {
            $db->begin_transaction();
            $empresa = $this->empresaId();
            $pedido = $db->execute_query(
                'SELECT mesa_id, detalle, observaciones, factura_id FROM pos_menu_qr_pedidos
                 WHERE empresa_id=? AND pedido_id=? FOR UPDATE', [$empresa, $id]
            )->fetch_assoc();
            if (!$pedido) throw new DomainException('El pedido ya no está disponible.');
            if ($pedido['factura_id']) {
                $db->commit();
                return (int)$pedido['factura_id'];
            }
            $caja = $this->obtenerCajaActiva($db);
            if (!$caja) throw new DomainException('Abre tu caja para recibir el pedido.');
            $cliente = $db->execute_query(
                "SELECT clientes_id FROM clientes WHERE estado=1 AND LOWER(TRIM(nombre))='consumidor final' ORDER BY clientes_id LIMIT 1"
            )->fetch_row();
            if (!$cliente) throw new DomainException('Configura el cliente Consumidor final para recibir el pedido.');
            $items = $this->detalleMenuQr($db, json_decode((string)$pedido['detalle'], true, 64, JSON_THROW_ON_ERROR));
            $factura = $this->insertarBorrador($db, [
                'detalle'=>$items, 'clientes_id'=>(int)$cliente[0], 'secuencia_facturacion_id'=>1,
                'apertura_id'=>(int)$caja['apertura_id'], 'tipo_factura'=>1,
                'notas'=>$pedido['observaciones'], 'mesa_id'=>(int)$pedido['mesa_id'], 'servicio_tipo'=>'mesa',
            ], 'qr');
            $db->execute_query('UPDATE pos_menu_qr_pedidos SET factura_id=? WHERE empresa_id=? AND pedido_id=?', [$factura,$empresa,$id]);
            $db->commit();
            return $factura;
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        } finally {
            $db->close();
        }
    }

    public function detalleMenuQr(mysqli $db, array $items): array
    {
        $catalogo = array_column($this->catalogoMenuQr(), null, 'productos_id');
        $inventario = new IzzyInventario($db, $this->empresaId());
        $recetas = new IzzyRecetas($db,$this->empresaId(),$this->usuarioId());
        $detalle = [];
        $consumo = [];
        foreach ($items as $item) {
            if (!is_array($item)) throw new DomainException('Revise el carrito.');
            $id = filter_var($item['productos_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $cantidad = filter_var($item['cantidad'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>50]]);
            $producto = $catalogo[$id] ?? null;
            if (!$producto || $cantidad === false || isset($detalle[$id])) throw new DomainException('Revise los productos y cantidades.');
            if (!is_numeric($item['precio'] ?? null) || round((float)$item['precio'],2) !== round($producto['precio_venta'],2))
                throw new DomainException('Cambió un precio. Actualice el menú antes de enviar el pedido.');
            $receta = $producto['receta_preparacion_id'];
            if ($receta) {
                $preparacion = $recetas->personalizar($id,$receta,[]);
                foreach ($preparacion['consumo'] as $insumo) {
                    $ingrediente = (int)$insumo['productos_id'];
                    $consumo[$ingrediente] = ($consumo[$ingrediente] ?? 0) + IzzyInventario::unidades($insumo['cantidad'])*$cantidad;
                }
            } elseif ($producto['tipo_producto_id'] === 1) {
                $consumo[$id] = ($consumo[$id] ?? 0) + IzzyInventario::unidades($cantidad);
            }
            $detalle[$id] = [
                'productos_id'=>$id,'cantidad'=>$cantidad,'precio'=>$producto['precio_venta'],
                'receta_id'=>$receta,'medida'=>$producto['medida'],
                'linea'=>$item['linea'] ?? null,'seleccion'=>[],
            ];
        }
        if ($consumo) {
            $ids = array_keys($consumo);
            $marcas = implode(',',array_fill(0,count($ids),'?'));
            $fichas = $db->execute_query(
                "SELECT p.productos_id,p.nombre,p.almacen_id,a.facturar_cero FROM productos p
                 JOIN almacen a ON a.empresa_id=p.empresa_id AND a.almacen_id=p.almacen_id AND a.estado=1
                 WHERE p.empresa_id=? AND p.estado=1 AND p.productos_id IN ($marcas)", [$this->empresaId(),...$ids]
            )->fetch_all(MYSQLI_ASSOC);
            if (count($fichas) !== count($ids)) throw new DomainException('Hay productos o ingredientes fuera de disponibilidad.');
            foreach ($fichas as $ficha) {
                $id = (int)$ficha['productos_id'];
                if (!(int)$ficha['facturar_cero'] && $inventario->saldoVendible($id,(int)$ficha['almacen_id']) < $consumo[$id])
                    throw new DomainException('El pedido supera la disponibilidad actual de ' . $ficha['nombre'] . '.');
            }
        }
        return array_values($detalle);
    }

    public function catalogoMenuQr(): array
    {
        return array_values(array_filter($this->obtenerProductos(false, 'qr'), static fn(array $producto): bool => !$producto['combo_id']));
    }

    /** Cambiar estado de mesa a ocupada/disponible – sin $db externo */
    public function setMesaEstado($mesa_id, $ocupada = true){
        $mesa_id = intval($mesa_id);
        if ($mesa_id <= 0) return ['status'=>false,'message'=>'Mesa inválida'];

        if (!$ocupada) {
            [$factura] = $this->getFacturaAbiertaPorMesa($mesa_id);
            if ($factura) {
                return ['status'=>false,'message'=>'La mesa tiene una cuenta abierta. Cóbrela o cierre la cuenta antes de liberarla.'];
            }
        }

        $estado = $ocupada ? 'ocupada' : 'disponible';
        $ok = $this->ejecutar_consulta_simple_preparada(
            "UPDATE mesas SET estado=? WHERE mesa_id=? AND empresa_id=?",
            "sii", [$estado, $mesa_id, $this->empresaId()]
        );
        return $ok ? ['status'=>true,'message'=>$ocupada?'Mesa ocupada':'Mesa liberada'] : ['status'=>false,'message'=>'No se pudo actualizar la mesa'];
    }

    /** Libera una mesa de forma idempotente y conserva las cuentas abiertas en liberaciones manuales. */
    public function liberarMesaConservandoCuenta(int $mesaId, int $facturaConfirmada = 0): array
    {
        if ($mesaId <= 0) return ['status'=>false,'message'=>'Mesa inválida'];
        $empresa = $this->empresaId();
        $db = $this->connection();
        try {
            $db->begin_transaction();
            $mesa = $db->execute_query('SELECT estado FROM mesas WHERE mesa_id=? AND empresa_id=? FOR UPDATE',
                [$mesaId,$empresa])->fetch_assoc();
            if (!$mesa) throw new DomainException('La mesa no existe.');
            $abierta = $db->execute_query(
                "SELECT rc.factura_id FROM factura_restaurante_cuentas rc
                 JOIN facturas f ON f.facturas_id=rc.factura_id AND f.empresa_id=rc.empresa_id
                 WHERE rc.empresa_id=? AND rc.mesa_id=? AND rc.estado='abierta' AND f.estado=1
                 ORDER BY rc.fecha_actualizacion DESC,rc.factura_id DESC LIMIT 1 FOR UPDATE",
                [$empresa,$mesaId]
            )->fetch_assoc();
            $facturaAbierta = (int)($abierta['factura_id'] ?? 0);
            if ($facturaConfirmada) {
                $confirmada = $db->execute_query(
                    "SELECT 1 FROM factura_restaurante_cuentas rc
                     JOIN facturas f ON f.facturas_id=rc.factura_id AND f.empresa_id=rc.empresa_id
                     WHERE rc.empresa_id=? AND rc.mesa_id=? AND rc.factura_id=? AND rc.estado='cerrada'
                       AND (f.estado=2 OR (f.estado=3 AND f.tipo_factura=2 AND f.number>0))",
                    [$empresa,$mesaId,$facturaConfirmada]
                )->num_rows;
                if (!$confirmada) throw new DomainException('La factura no corresponde a una cuenta cerrada de esta mesa.');
                if ($facturaAbierta || in_array($mesa['estado'],['mantenimiento','reservada'],true)) {
                    $db->commit();
                    return ['status'=>true,'message'=>'La mesa tiene un uso posterior al cobro.'];
                }
            } elseif ($facturaAbierta) {
                $liberarOcupacion = $this->hasColumn('factura_restaurante_cuentas', 'fecha_ocupacion')
                    ? 'fecha_ocupacion=NULL,' : '';
                $db->execute_query(
                    "UPDATE factura_restaurante_cuentas SET {$liberarOcupacion}mesa_id=0,servicio_tipo='llevar',fecha_actualizacion=NOW()
                     WHERE factura_id=? AND empresa_id=? AND estado='abierta'", [$facturaAbierta,$empresa]
                );
            }
            $db->execute_query("UPDATE mesas SET estado='disponible' WHERE mesa_id=? AND empresa_id=?",[$mesaId,$empresa]);
            $db->commit();
            return ['status'=>true,'message'=>$facturaAbierta ? 'Mesa liberada; la cuenta continúa abierta' : 'Mesa liberada',
                'cuenta_conservada'=>$facturaAbierta>0,'factura_id'=>$facturaAbierta];
        } catch (Throwable $error) {
            $db->rollback();
            if ($error instanceof DomainException) return ['status'=>false,'message'=>$error->getMessage()];
            error_log('IZZY: fallo al liberar mesa. Código '.$error->getCode());
            return ['status'=>false,'message'=>'No se pudo liberar la mesa.'];
        } finally {
            $db->close();
        }
    }

    /** Traer última factura ABIERTA (estado=1) por mesa + su detalle – sin $db externo */
    public function getFacturaAbiertaPorMesa($mesa_id){
        $mesa_id = intval($mesa_id);
        if ($mesa_id <= 0) return [null, []];

        // La cuenta abierta se apoya en su contexto operativo, no en la comanda.
        $sql = "SELECT f.*
                FROM facturas f
                INNER JOIN factura_restaurante_cuentas rc
                  ON rc.factura_id=f.facturas_id AND rc.empresa_id=f.empresa_id AND rc.estado='abierta'
                WHERE rc.mesa_id = ? AND rc.servicio_tipo='mesa' AND f.estado = 1
                  AND rc.empresa_id = ?
                ORDER BY f.facturas_id DESC
                LIMIT 1";
        $rs = $this->ejecutar_consulta_simple_preparada($sql, "ii", [$mesa_id,$this->empresaId()]);
        if (!$rs || !$rs->num_rows) return [null, []];

        $factura = $rs->fetch_assoc();
        $factura_id = intval($factura['facturas_id']);

        // Reusar helper existente para detalle
        $detalle = $this->obtenerDetallesFactura($factura_id);

        return [$factura, $detalle];
    }

/** Marcar estado de factura: 1=Borrador, 2=Pagada, 3=Crédito, 4=Cancelada */
public function marcarFacturaEstado(int $factura_id, int $estado, ?string $notas = null){
    $factura_id = intval($factura_id);
    $estado     = intval($estado);
    if ($factura_id <= 0) return ['status'=>false,'message'=>'ID de factura inválido'];

    if ($notas !== null) {
        $notas = $this->cleanString($notas);
        $ok = $this->ejecutar_consulta_simple_preparada(
            "UPDATE facturas SET estado=?, notas=? WHERE facturas_id=?",
            "isi", [$estado, $notas, $factura_id]
        );
    } else {
        $ok = $this->ejecutar_consulta_simple_preparada(
            "UPDATE facturas SET estado=? WHERE facturas_id=?",
            "ii", [$estado, $factura_id]
        );
    }
    return $ok ? ['status'=>true] : ['status'=>false,'message'=>'No se pudo actualizar el estado de la factura'];
}

/**
 * Crear pago contado (o el que indiques en tipo_pago) + detalle de pago.
 * $data = [
 *   'facturas_id'=>int, 'tipo_pago'=>int(1 contado, 2 crédito), 'importe'=>float,
 *   'efectivo'=>float, 'cambio'=>float, 'tarjeta'=>float,
 *   'usuario'=>int, 'empresa_id'=>int, 'tipo_pago_id'=>int(1 efectivo,2 tarjeta,3 transf),
 *   'banco_id'=>int
 * ]
 */
public function crearPagoContado(array $data){
    $facturas_id = intval($data['facturas_id'] ?? 0);
    if ($facturas_id <= 0) return ['status'=>false,'message'=>'Factura inválida'];

    $ya = $this->ejecutar_consulta_simple_preparada(
        "SELECT pagos_id FROM pagos WHERE facturas_id=? AND estado=1 LIMIT 1", "i", [$facturas_id]
    );
    if ($ya && $ya->num_rows) return ['status'=>false,'message'=>'La factura ya tiene un pago registrado'];

    $tipo_pago    = intval($data['tipo_pago']    ?? 1);          // 1=Contado
    $importe      = floatval($data['importe']    ?? 0);
    $efectivo     = floatval($data['efectivo']   ?? 0);
    $cambio       = floatval($data['cambio']     ?? 0);
    $tarjeta      = floatval($data['tarjeta']    ?? 0);
    $usuario      = intval($data['usuario']      ?? $this->usuarioId());
    $empresa_id   = intval($data['empresa_id']   ?? $this->empresaId());
    $tipo_pago_id = intval($data['tipo_pago_id'] ?? 1);
    $banco_id     = intval($data['banco_id']     ?? 0);
    $referencia    = $this->cleanString($data['referencia'] ?? '');

    // Crear encabezado de pago
    $pagos_id = mainModel::correlativo("pagos_id","pagos");
    $ok = $this->ejecutar_consulta_simple_preparada(
        "INSERT INTO pagos(
            pagos_id, facturas_id, tipo_pago, fecha, importe, efectivo, cambio, tarjeta,
            usuario, estado, empresa_id, fecha_registro, contabilizado, referencia_ingreso_id
        ) VALUES(
            ?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, 1, ?, NOW(), 0, NULL
        )",
        // 9 parámetros: i i i d d d d i i
        "iiiddddii",
        [$pagos_id, $facturas_id, $tipo_pago, $importe, $efectivo, $cambio, $tarjeta, $usuario, $empresa_id]
    );
    if (!$ok) return ['status'=>false,'message'=>'No se pudo registrar el pago'];

    // Detalle del pago
    $pagos_detalles_id = mainModel::correlativo("pagos_detalles_id","pagos_detalles");
    $desc1=$referencia; $desc2=''; $desc3='';
    $okDet = $this->ejecutar_consulta_simple_preparada(
        "INSERT INTO pagos_detalles(
            pagos_detalles_id, pagos_id, tipo_pago_id, banco_id, efectivo, descripcion1, descripcion2, descripcion3
        ) VALUES(?, ?, ?, ?, ?, ?, ?, ?)",
        // tipos: i i i i d s s s
        "iiiidsss",
        [$pagos_detalles_id, $pagos_id, $tipo_pago_id, $banco_id, $importe, $desc1, $desc2, $desc3]
    );
    if (!$okDet) return ['status'=>false,'message'=>'Pago creado, pero no se pudo registrar el detalle'];

    return ['status'=>true,'pagos_id'=>$pagos_id,'pagos_detalles_id'=>$pagos_detalles_id];
}


    /* ===== Reservas de mesas ===== */
    public function reservarMesa(array $data){
        if (!$this->hasTable('mesas_reservas')) {
            return ['status'=>false,'message'=>'Falta crear la tabla mesas_reservas. Ejecute el SQL incluido con esta fase.'];
        }
        $mesa_id=(int)($data['mesa_id'] ?? 0);
        $cliente_id=(int)($data['clientes_id'] ?? 0);
        $fecha=$this->cleanString($data['fecha_reserva'] ?? date('Y-m-d'));
        $hora=$this->cleanString($data['hora_reserva'] ?? date('H:i:s'));
        $personas=max(1,(int)($data['personas'] ?? 1));
        $notas=$this->cleanString($data['notas'] ?? '');
        if($mesa_id<=0 || $cliente_id<=0) return ['status'=>false,'message'=>'Mesa y cliente son obligatorios'];
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$fecha) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/',$hora)) {
            return ['status'=>false,'message'=>'Fecha u hora de reserva inválida'];
        }
        $momento=strtotime($fecha.' '.$hora);
        if($momento===false || $momento < time()-60) return ['status'=>false,'message'=>'La reserva no puede quedar en una fecha u hora pasada'];

        $empresa=$this->empresaId();
        $db=$this->connection();
        $db->begin_transaction();
        try {
            $mesa=$this->bloquearMesa($db,$mesa_id);
            if ($personas>(int)$mesa['capacidad']) throw new DomainException('La cantidad de personas supera la capacidad de la mesa.');
            if ($mesa['estado']==='mantenimiento' || $this->mesaConCuenta($db,$mesa_id))
                throw new DomainException('La mesa no está disponible.');
            if (!$db->execute_query('SELECT 1 FROM clientes WHERE clientes_id=? AND estado=1',[$cliente_id])->num_rows)
                throw new DomainException('Seleccione un cliente activo.');
            if ($db->execute_query("SELECT 1 FROM mesas_reservas WHERE mesa_id=? AND empresa_id=? AND estado='activa' FOR UPDATE",[$mesa_id,$empresa])->num_rows)
                throw new DomainException('La mesa ya tiene una reserva activa.');
            $db->execute_query("INSERT INTO mesas_reservas(mesa_id,clientes_id,fecha_reserva,hora_reserva,personas,notas,estado,usuario_id,empresa_id,fecha_registro)
                VALUES(?,?,?,?,?,?,'activa',?,?,NOW())",[$mesa_id,$cliente_id,$fecha,$hora,$personas,$notas,$this->usuarioId(),$empresa]);
            $id=$db->insert_id;
            $db->execute_query("UPDATE mesas SET estado='reservada' WHERE mesa_id=? AND empresa_id=?",[$mesa_id,$empresa]);
            $db->commit();
            return ['status'=>true,'message'=>'Mesa reservada correctamente','mesa_reserva_id'=>$id];
        } catch (Throwable $e) {
            $db->rollback();
            return ['status'=>false,'message'=>$e instanceof DomainException ? $e->getMessage() : 'No se pudo registrar la reserva.'];
        }
    }

    public function cancelarReservaMesa($mesa_id){
        $id=(int)$mesa_id;
        $empresa=$this->empresaId();
        $db=$this->connection();
        $db->begin_transaction();
        try {
            $this->bloquearMesa($db,$id);
            $db->execute_query("UPDATE mesas_reservas SET estado='cancelada',fecha_actualizacion=NOW()
                WHERE mesa_id=? AND empresa_id=? AND estado='activa'",[$id,$empresa]);
            if (!$db->affected_rows) throw new DomainException('No hay una reserva activa.');
            $db->execute_query("UPDATE mesas SET estado=? WHERE mesa_id=? AND empresa_id=? AND estado='reservada'",
                [$this->mesaConCuenta($db,$id)?'ocupada':'disponible',$id,$empresa]);
            $db->commit();
            return ['status'=>true,'message'=>'Reserva cancelada'];
        } catch (Throwable $e) {
            $db->rollback();
            return ['status'=>false,'message'=>$e instanceof DomainException ? $e->getMessage() : 'No se pudo cancelar la reserva.'];
        }
    }

    public function consumirReservaMesa($mesa_id, ?mysqli $db = null){
        if (!$this->hasTable('mesas_reservas')) return true;
        $mesa_id=(int)$mesa_id;
        if($mesa_id<=0) return false;
        $this->ejecutar_consulta_simple_preparada(
            "UPDATE mesas_reservas SET estado='atendida', fecha_actualizacion=NOW() WHERE mesa_id=? AND empresa_id=? AND estado='activa'",
            "ii", [$mesa_id,$this->empresaId()], $db
        );
        return true;
    }

    /* ===== Mesas (acciones directas para el front) ===== */

    /** Marca una mesa como ocupada */
    public function ocuparMesa($mesa_id){
        $mesa_id = intval($mesa_id);
        if($mesa_id <= 0){
            return ['ok'=>false,'msg'=>'Mesa inválida'];
        }
        $ok = $this->ejecutar_consulta_simple_preparada(
            "UPDATE mesas SET estado='ocupada' WHERE mesa_id=?",
            "i", [$mesa_id]
        );
        return $ok ? ['ok'=>true] : ['ok'=>false,'msg'=>'No se pudo ocupar la mesa'];
    }

    /**
     * Devuelve la última factura "abierta" (estado=1) asociada a la mesa,
     * junto con su detalle, para que el front reconstruya la comanda.
     */
    public function getFacturaMesaAbierta($mesa_id){
        $mesa_id = intval($mesa_id);
        if($mesa_id <= 0){
            return ['ok'=>false,'msg'=>'Mesa inválida'];
        }

        // Buscamos la factura más reciente en estado 1 vinculada a esa mesa
        $sql = "SELECT 
                    f.facturas_id,
                    f.clientes_id,
                    f.importe,
                    f.notas,
                    f.estado,
                    f.number
                FROM facturas f
                INNER JOIN factura_comanda fc ON fc.factura_id = f.facturas_id
                WHERE fc.mesa_id = ?
                  AND f.estado = 1
                ORDER BY f.facturas_id DESC
                LIMIT 1";
        $rs = $this->ejecutar_consulta_simple_preparada($sql, "i", [$mesa_id]);
        if(!$rs || !$rs->num_rows){
            return ['ok'=>false,'msg'=>'No hay factura abierta para esta mesa'];
        }

        $factura = $rs->fetch_assoc();
        $factura_id = intval($factura['facturas_id']);

        // Traemos detalle usando tu helper existente
        $detalle = $this->obtenerDetallesFactura($factura_id);

        // Formato que tu front ya consume
        return [
            'ok'      => true,
            'factura' => [
                'facturas_id' => $factura_id,
                'factura_id'  => $factura_id,
                'clientes_id' => intval($factura['clientes_id']),
                'importe'     => floatval($factura['importe']),
                'notas'       => (string)$factura['notas'],
                'estado'      => intval($factura['estado']),
                'number'      => intval($factura['number'])
            ],
            'detalle' => array_map(function($d){
                return [
                    'facturas_detalle_id' => $d['facturas_detalle_id'],
                    'productos_id'        => $d['productos_id'],
                    'cantidad'            => $d['cantidad'],
                    'precio'              => $d['precio'],
                    'isv_valor'           => $d['isv_valor'],
                    'descuento'           => $d['descuento'],
                    'medida'              => $d['medida'],
                ];
            }, $detalle)
        ];
    } 
    
    /** Apertura más reciente del turno, limitada al responsable y su empresa. */
    public function obtenerCajaActiva(?mysqli $db = null): ?array {
        $fila = $this->ejecutar_consulta_simple_preparada(
            'SELECT a.apertura_id, a.apertura, a.fecha_registro, a.estado, c.nombre usuario
             FROM apertura a JOIN colaboradores c ON c.colaboradores_id=a.colaboradores_id
             WHERE a.empresa_id=? AND a.colaboradores_id=? AND a.fecha=?
             ORDER BY a.apertura_id DESC LIMIT 1'.($db ? ' FOR UPDATE' : ''),
            'iis', [$this->empresaId(), $this->colaboradorId(), date('Y-m-d')], $db
        )->fetch_assoc();
        return $fila && (int)$fila['estado'] === 1 ? $fila : null;
    }

    private const FILTRO_VENTAS_POS = 'f.empresa_id=? AND f.fecha BETWEEN ? AND ? AND f.estado IN (2,3) AND f.number>0
            AND EXISTS (SELECT 1 FROM factura_restaurante_cuentas r WHERE r.empresa_id=f.empresa_id AND r.factura_id=f.facturas_id)';

    public function ventasDelDiaPos(): array
    {
        $fecha = self::fechaFiscalActual()->format('Y-m-d');
        $db = $this->connection();
        $filtro = self::FILTRO_VENTAS_POS;
        $filas = $db->execute_query(
            "SELECT f.number numero, f.importe, f.estado, COUNT(*) OVER() cantidad, SUM(f.importe) OVER() total
             FROM facturas f WHERE $filtro ORDER BY f.fecha_registro DESC,f.facturas_id DESC LIMIT 20",
            [$this->empresaId(),$fecha,$fecha]
        )->fetch_all(MYSQLI_ASSOC);
        return ['fecha'=>$fecha,'cantidad'=>(int)($filas[0]['cantidad'] ?? 0),
            'total'=>(float)($filas[0]['total'] ?? 0),'facturas'=>$filas];
    }

    public function resumenDashboardPos(array $producto, int $dias = 7, int $colaborador = 0, ?DateTimeImmutable $corte = null): array {
        $empresa = $this->empresaId();
        $rol = (int)($_SESSION['privilegio_sd'] ?? 0);
        $capacidades = $producto['capacidades'];
        $config = $this->obtenerConfiguracionOperacion();
        $hoy = $corte ?? self::fechaFiscalActual();
        $inicio = $hoy->modify('-'.($dias - 1).' days');
        $puedeReportes = self::getMenuAccesoLoginConsulta($rol, 'reportes')->num_rows
            && self::getSubMenu1AccesoLoginConsulta($rol, 'reporteVentas')->num_rows;
        $filtro = self::FILTRO_VENTAS_POS;
        $parametros = [$empresa, $inicio->format('Y-m-d'), $hoy->format('Y-m-d')];
        $tipos = 'iss';
        if (!$puedeReportes || $colaborador > 0) {
            $filtro .= ' AND f.colaboradores_id=?';
            $parametros[] = $puedeReportes ? $colaborador : $this->colaboradorId();
            $tipos .= 'i';
        }

        $filas = $this->ejecutar_consulta_simple_preparada(
            "SELECT f.fecha, COUNT(*) facturas, SUM(f.importe) ventas FROM facturas f WHERE $filtro GROUP BY f.fecha",
            $tipos, $parametros)->fetch_all(MYSQLI_ASSOC);
        $porDia = array_column($filas, null, 'fecha');
        $inicioSerie = $dias === 1 ? $hoy->modify('-6 days') : $inicio;
        $seriePorDia = $porDia;
        if ($dias === 1) {
            $parametrosSerie = $parametros;
            $parametrosSerie[1] = $inicioSerie->format('Y-m-d');
            $seriePorDia = array_column($this->ejecutar_consulta_simple_preparada(
                "SELECT f.fecha, SUM(f.importe) ventas FROM facturas f WHERE $filtro GROUP BY f.fecha",
                $tipos,$parametrosSerie)->fetch_all(MYSQLI_ASSOC),null,'fecha');
        }
        $semana = [];
        for ($dia = $inicioSerie; $dia <= $hoy; $dia = $dia->modify('+1 day')) {
            $fecha = $dia->format('Y-m-d');
            $semana[] = ['fecha'=>$dia, 'ventas'=>(float)($seriePorDia[$fecha]['ventas'] ?? 0)];
        }
        $productos = $this->ejecutar_consulta_simple_preparada(
            "SELECT p.productos_id,p.nombre,p.file_name,c.nombre categoria,SUM(d.cantidad) cantidad,
                SUM(d.cantidad*d.precio-d.descuento) importe,
                SUM(SUM(d.cantidad*d.precio-d.descuento)) OVER () total_neto
             FROM facturas f JOIN facturas_detalles d ON d.facturas_id=f.facturas_id
             JOIN productos p ON p.productos_id=d.productos_id AND p.empresa_id=f.empresa_id
             LEFT JOIN categoria c ON c.categoria_id=p.categoria_id
             WHERE $filtro GROUP BY p.productos_id,p.nombre,p.file_name,c.nombre ORDER BY cantidad DESC,p.nombre LIMIT 5",
            $tipos, $parametros)->fetch_all(MYSQLI_ASSOC);
        $comprobantes = $this->ejecutar_consulta_simple_preparada(
            "SELECT f.number numero, f.fecha, f.fecha_registro, f.importe, f.estado FROM facturas f WHERE $filtro
             ORDER BY f.fecha DESC,f.facturas_id DESC LIMIT 5",
            $tipos, $parametros)->fetch_all(MYSQLI_ASSOC);

        $periodoAnterior = $parametros;
        $periodoAnterior[1] = $inicio->modify('-'.$dias.' days')->format('Y-m-d');
        $periodoAnterior[2] = $inicio->modify('-1 day')->format('Y-m-d');
        $anterior = $this->ejecutar_consulta_simple_preparada(
            "SELECT COUNT(*) facturas,COALESCE(SUM(f.importe),0) ventas FROM facturas f WHERE $filtro",
            $tipos,$periodoAnterior)->fetch_assoc();
        $ordenesBase = " FROM factura_restaurante_cuentas r
            JOIN facturas f ON f.empresa_id=r.empresa_id AND f.facturas_id=r.factura_id
            WHERE r.empresa_id=? AND r.fecha_registro>=? AND r.fecha_registro<? AND f.estado IN (1,2,3)";
        $rangoOrdenes = [$empresa,$inicio->format('Y-m-d'),$hoy->modify('+1 day')->format('Y-m-d')];
        if (isset($parametros[3])) {
            $ordenesBase .= ' AND f.colaboradores_id=?';
            $rangoOrdenes[] = $parametros[3];
        }
        $canales = $this->ejecutar_consulta_simple_preparada(
            "SELECT r.servicio_tipo servicio,COUNT(*) cantidad, SUM(CASE WHEN f.estado IN (2,3) AND f.number>0 THEN f.importe ELSE 0 END) importe"
                .$ordenesBase.' GROUP BY r.servicio_tipo ORDER BY cantidad DESC,servicio',$tipos,$rangoOrdenes
        )->fetch_all(MYSQLI_ASSOC);
        $actividad = [];
        foreach ($comprobantes as $f) {
            $actividad[] = ['fecha'=>$f['fecha_registro'],'titulo'=>'Factura '.$f['numero'],
                'detalle'=>'Comprobante fiscal emitido','importe'=>$f['importe'],'icono'=>'file-invoice','tono'=>'azul'];
        }
        if (self::getMenuAccesoLoginConsulta($rol,'facturasRestaurante')->num_rows) {
            $ordenes = $this->ejecutar_consulta_simple_preparada(
                'SELECT r.factura_id,r.fecha_registro,r.estado,r.mesa_id,r.servicio_tipo'
                    .$ordenesBase.' ORDER BY r.fecha_registro DESC,r.factura_id DESC LIMIT 5',
                $tipos,$rangoOrdenes)->fetch_all(MYSQLI_ASSOC);
            foreach ($ordenes as $r) {
                $servicio = ['mesa'=>'Salón','llevar'=>'Para llevar','domicilio'=>'Delivery'][$r['servicio_tipo']] ?? ucfirst($r['servicio_tipo']);
                $detalle = $servicio.($r['mesa_id'] ? ' · Mesa '.$r['mesa_id'] : '').' · Estado actual: '.ucfirst($r['estado']);
                $actividad[] = ['fecha'=>$r['fecha_registro'],'titulo'=>'Orden #'.$r['factura_id'],'detalle'=>$detalle,
                    'importe'=>null,'icono'=>'clipboard-list','tono'=>'violeta'];
            }
        }
        $clientes = $this->ejecutar_consulta_simple_preparada(
            'SELECT COUNT(DISTINCT NULLIF(f.clientes_id,0)) cantidad'.$ordenesBase,$tipos,$rangoOrdenes
        )->fetch_assoc()['cantidad'];
        $rangoOrdenes[1]=$periodoAnterior[1];
        $rangoOrdenes[2]=$inicio->format('Y-m-d');
        $anterior += $this->ejecutar_consulta_simple_preparada(
            'SELECT COUNT(*) ordenes,COUNT(DISTINCT NULLIF(f.clientes_id,0)) clientes'.$ordenesBase,$tipos,$rangoOrdenes
        )->fetch_assoc();
        $pagos = $this->ejecutar_consulta_simple_preparada(
            "SELECT COALESCE(t.nombre,'Otro método') nombre,SUM(d.efectivo) importe FROM facturas f
             JOIN pagos p ON p.facturas_id=f.facturas_id AND p.empresa_id=f.empresa_id AND p.estado=1
             JOIN pagos_detalles d ON d.pagos_id=p.pagos_id LEFT JOIN tipo_pago t ON t.tipo_pago_id=d.tipo_pago_id
             WHERE $filtro GROUP BY t.tipo_pago_id,t.nombre ORDER BY importe DESC",$tipos,$parametros)->fetch_all(MYSQLI_ASSOC);
        $colaboradores = $puedeReportes ? $this->ejecutar_consulta_simple_preparada(
            'SELECT colaboradores_id,nombre FROM colaboradores WHERE empresa_id=? AND estado=1 ORDER BY nombre','i',[$empresa]
        )->fetch_all(MYSQLI_ASSOC) : [];
        $caja = $this->obtenerCajaActiva();
        if ($caja) {
            $apertura = (int)$caja['apertura_id'];
            $caja['ingresos'] = $this->ejecutar_consulta_simple_preparada(
                "SELECT COALESCE(SUM(d.efectivo),0) monto FROM facturas f JOIN pagos p
                 ON p.facturas_id=f.facturas_id AND p.empresa_id=f.empresa_id AND p.estado=1
                 JOIN pagos_detalles d ON d.pagos_id=p.pagos_id
                 WHERE f.empresa_id=? AND f.apertura_id=? AND f.estado IN (2,3) AND d.tipo_pago_id=1",
                'ii',[$empresa,$apertura])->fetch_assoc()['monto'];
            $caja['retiros'] = $this->ejecutar_consulta_simple_preparada(
                'SELECT CASE WHEN EXISTS(SELECT 1 FROM tipo_pago WHERE tipo_pago_id=1 AND cuentas_id>0)
                    THEN COALESCE(SUM(monto),0) END monto
                 FROM caja_retiros WHERE empresa_id=? AND apertura_id=? AND estado=1
                   AND cuentas_id=(SELECT cuentas_id FROM tipo_pago WHERE tipo_pago_id=1)',
                'ii',[$empresa,$apertura])->fetch_assoc()['monto'];
        }
        if ($caja && substr($caja['fecha_registro'],0,10)>=$inicio->format('Y-m-d')
            && substr($caja['fecha_registro'],0,10)<=$hoy->format('Y-m-d')
            && (!$puedeReportes || !$colaborador || $colaborador===$this->colaboradorId())) {
            $actividad[] = ['fecha'=>$caja['fecha_registro'],'titulo'=>'Apertura #'.$caja['apertura_id'],
                'detalle'=>'Caja propia · Turno abierto','importe'=>$caja['apertura'],'icono'=>'cash-register','tono'=>'verde'];
        }
        $fiscal = $this->disponibilidadFiscal($empresa);
        $fiscal['secuencia'] = self::secuenciaFiscalActiva($this->connection(),$empresa,1);
        $resumen = [
            'hoy'=>$hoy, 'semana'=>$semana, 'ventas'=>(float)end($semana)['ventas'],
            'facturas'=>(int)($porDia[$hoy->format('Y-m-d')]['facturas'] ?? 0),
            'alcance'=>$puedeReportes && !$colaborador ? 'Empresa' : ($puedeReportes ? 'Usuario seleccionado' : 'Mis ventas'),
            'productos'=>$productos, 'comprobantes'=>$comprobantes,'inicio'=>$inicio,'anterior'=>$anterior,
            'total'=>array_sum(array_column($filas,'ventas')),'emitidas'=>array_sum(array_column($filas,'facturas')),
            'canales'=>$canales,'pagos'=>$pagos,'colaboradores'=>$colaboradores,
            'caja'=>$caja, 'fiscal'=>$fiscal, 'clientes'=>$clientes, 'ordenes'=>array_sum(array_column($canales,'cantidad'))
        ];
        if (in_array('cuentas_abiertas', $capacidades, true)) {
            $resumen['cuentas'] = $this->ejecutar_consulta_simple_preparada(
                "SELECT COUNT(*) abiertas FROM factura_restaurante_cuentas c JOIN facturas f
                 ON f.facturas_id=c.factura_id AND f.empresa_id=c.empresa_id
                 WHERE c.empresa_id=? AND c.estado='abierta' AND f.estado=1", 'i', [$empresa])->fetch_assoc()['abiertas'];
        }
        if (IzzyProductoEmpresa::usaMesas($producto) && (int)$config['usar_mesas'] === 1) {
            $resumen['mesas'] = $this->ejecutar_consulta_simple_preparada(
                "SELECT COUNT(*) total, COALESCE(SUM(estado='ocupada'),0) ocupadas FROM mesas WHERE empresa_id=?",
                'i', [$empresa])->fetch_assoc();
        }
        $estaciones = array_values(array_intersect(['cocina','barra'], $capacidades));
        if ($estaciones && (int)$config['usar_comandas'] === 1 && self::getMenuAccesoLoginConsulta($rol, 'cocina')->num_rows) {
            $marcas = implode(',', array_fill(0, count($estaciones), '?'));
            $cocina = $this->ejecutar_consulta_simple_preparada(
                "SELECT COUNT(DISTINCT i.factura_id) pendientes,
                    COUNT(DISTINCT CASE WHEN i.estado='en_preparacion' THEN i.factura_id END) preparacion,
                    COUNT(DISTINCT CASE WHEN i.estado='urgente' THEN i.factura_id END) urgentes
                 FROM factura_comanda_items i JOIN facturas f ON f.facturas_id=i.factura_id
                 WHERE f.empresa_id=? AND f.estado IN (1,2,3) AND i.estacion IN ($marcas)
                  AND i.estado IN ('pendiente','en_preparacion','urgente')",
                'i'.str_repeat('s', count($estaciones)), [$empresa, ...$estaciones])->fetch_assoc();
            $resumen['pedidos'] = $cocina['pendientes'];
            $resumen['preparacion'] = $cocina['preparacion'];
            $resumen['urgentes'] = $cocina['urgentes'];
            $rangoComandas = $parametros;
            $rangoComandas[2] = $hoy->modify('+1 day')->format('Y-m-d');
            $porColaborador = isset($parametros[3]) ? ' AND f.colaboradores_id=?' : '';
            $comandasRecientes = $this->ejecutar_consulta_simple_preparada(
                "SELECT c.id,c.estado,c.fecha_registro FROM factura_comanda c
                 JOIN facturas f ON f.facturas_id=c.factura_id
                 WHERE f.empresa_id=? AND c.fecha_registro>=? AND c.fecha_registro<? AND f.estado IN (1,2,3)
                 $porColaborador AND EXISTS(SELECT 1 FROM factura_comanda_items i
                    WHERE i.factura_id=c.factura_id AND i.estacion IN ($marcas))
                 ORDER BY c.fecha_registro DESC,c.id DESC LIMIT 5",
                $tipos.str_repeat('s',count($estaciones)), [...$rangoComandas,...$estaciones])->fetch_all(MYSQLI_ASSOC);
            foreach ($comandasRecientes as $c) {
                $actividad[] = ['fecha'=>$c['fecha_registro'],'titulo'=>'Comanda #'.$c['id'],
                    'detalle'=>'Estado actual: '.ucfirst(str_replace('_',' ',(string)$c['estado'])),
                    'importe'=>null,'icono'=>'utensils','tono'=>'ambar'];
            }
        }
        if (in_array('inventario', $capacidades, true) && self::getSubMenuAccesoLoginConsulta($rol, 'inventario')->num_rows) {
            $resumen['inventario'] = $this->ejecutar_consulta_simple_preparada(
                "SELECT p.nombre,p.cantidad_minima,COALESCE(SUM(m.cantidad_entrada-m.cantidad_salida),0) saldo,
                        COUNT(*) OVER () total_alertas
                 FROM productos p LEFT JOIN movimientos m ON m.empresa_id=p.empresa_id AND m.productos_id=p.productos_id
                 WHERE p.empresa_id=? AND p.estado=1 AND p.cantidad_minima>0
                 GROUP BY p.productos_id,p.nombre,p.cantidad_minima
                 HAVING saldo <= p.cantidad_minima ORDER BY saldo,p.nombre LIMIT 10",
                'i', [$empresa])->fetch_all(MYSQLI_ASSOC);
        }

        usort($actividad,static fn($a,$b)=>strcmp($b['fecha'],$a['fecha']));
        $resumen['actividad'] = array_slice($actividad,0,5);
        return $resumen;
    }

    /* ===============================
    * FILTROS POR ESTACIÓN (cocina/barra)
    * =============================== */

    /** Devuelve los items de una factura filtrados por estación (cocina/barra) */
    public function obtenerItemsFacturaPorEstacion(int $factura_id, string $estacion){
        $factura_id = intval($factura_id);
        $estacion   = ($estacion === 'barra') ? 'barra' : 'cocina'; // default cocina

        $sql = "SELECT 
                    fd.facturas_detalle_id,
                    fd.facturas_id,
                    fd.productos_id,
                    fd.cantidad,
                    fd.precio,
                    p.nombre AS producto_nombre,
                    LOWER(TRIM(COALESCE(NULLIF(p.estacion,''), NULLIF(c.estacion,''), 'cocina'))) AS estacion
                FROM facturas_detalles fd
                INNER JOIN productos p  ON p.productos_id = fd.productos_id
                INNER JOIN categoria c  ON c.categoria_id = p.categoria_id
                WHERE fd.facturas_id = ?
                  AND LOWER(TRIM(COALESCE(NULLIF(p.estacion,''), NULLIF(c.estacion,''), 'cocina'))) = ?";

        $rs = $this->ejecutar_consulta_simple_preparada($sql, "is", [$factura_id, $estacion]);
        $out = [];
        while($row = $rs->fetch_assoc()){
            $out[] = [
                'facturas_detalle_id' => (int)$row['facturas_detalle_id'],
                'facturas_id'         => (int)$row['facturas_id'],
                'productos_id'        => (int)$row['productos_id'],
                'cantidad'            => (float)$row['cantidad'],
                'precio'              => (float)$row['precio'],
                'producto_nombre'     => (string)$row['producto_nombre'],
                'estacion'            => (string)$row['estacion'],
            ];
        }
        return $out;
    }

    /** Lista comandas pendientes/en_preparacion para una estación dada, incluyendo items filtrados */
    public function listarComandasPorEstacion(string $estacion){
        $estacion = ($estacion === 'barra') ? 'barra' : 'cocina'; // default cocina

        // Trae encabezados de comanda ligados a factura
        $sql = "SELECT 
                    fc.id                 AS factura_comanda_id,
                    fc.factura_id,
                    fc.mesa_id,
                    fc.comentarios_cocina,
                    fc.estado,
                    fc.fecha_registro,
                    f.clientes_id,
                    f.fecha,
                    f.notas
                FROM factura_comanda fc
                INNER JOIN facturas f ON f.facturas_id = fc.factura_id
                WHERE fc.estado IN ('pendiente','en_preparacion')
                ORDER BY fc.fecha_registro ASC";
        $rs = $this->ejecutar_consulta_simple($sql);

        $out = [];
        while($row = $rs->fetch_assoc()){
            $factura_id = (int)$row['factura_id'];
            // Filtra items por estación
            $items = $this->obtenerItemsFacturaPorEstacion($factura_id, $estacion);
            if (!count($items)) {
                // Si la factura no tiene items de esta estación, no la mostramos
                continue;
            }
            $out[] = [
                'factura_comanda_id' => (int)$row['factura_comanda_id'],
                'factura_id'         => $factura_id,
                'mesa_id'            => (int)$row['mesa_id'],
                'comentarios'        => (string)$row['comentarios_cocina'],
                'estado'             => (string)$row['estado'],
                'fecha_registro'     => (string)$row['fecha_registro'],
                'clientes_id'        => (int)$row['clientes_id'],
                'fecha'              => (string)$row['fecha'],
                'notas'              => (string)$row['notas'],
                'items'              => $items
            ];
        }
        return $out;
    }

    /* ===== Configuración / cuentas abiertas (cierre del módulo) ===== */
    public function obtenerConfiguracionOperacion(): array {
        $cfg = [
            'usar_mesas'=>1,
            'usar_comandas'=>1,
            'etiqueta_cocina'=>'Cocina',
            'etiqueta_barra'=>'Barra',
            'destino_comanda'=>'pantalla',
            'momento_ticket'=>'enviar',
            'flujo_cocina'=>'pasos',
            'solicitar_clave_gestion'=>0,
            'permitir_facturas_credito'=>0
        ];
        if (!$this->hasTable('restaurante_configuracion')) return $cfg;

        $hasEC=$this->hasColumn('restaurante_configuracion','etiqueta_cocina');
        $hasEB=$this->hasColumn('restaurante_configuracion','etiqueta_barra');
        $hasDC=$this->hasColumn('restaurante_configuracion','destino_comanda');
        $hasMT=$this->hasColumn('restaurante_configuracion','momento_ticket');
        $hasFC=$this->hasColumn('restaurante_configuracion','flujo_cocina');
        $hasSCG=$this->hasColumn('restaurante_configuracion','solicitar_clave_gestion');
        $hasPFC=$this->hasColumn('restaurante_configuracion','permitir_facturas_credito');

        $cols='usar_mesas, usar_comandas'
            .($hasEC?', etiqueta_cocina':'')
            .($hasEB?', etiqueta_barra':'')
            .($hasDC?', destino_comanda':'')
            .($hasMT?', momento_ticket':'')
            .($hasFC?', flujo_cocina':'')
            .($hasSCG?', solicitar_clave_gestion':'')
            .($hasPFC?', permitir_facturas_credito':'');

        $rs = $this->ejecutar_consulta_simple_preparada(
            "SELECT {$cols} FROM restaurante_configuracion WHERE empresa_id=? LIMIT 1",
            "i", [$this->empresaId()]
        );

        if ($rs && $rs->num_rows) {
            $r=$rs->fetch_assoc();
            $cfg['usar_mesas']=(int)$r['usar_mesas']===1?1:0;
            $cfg['usar_comandas']=(int)$r['usar_comandas']===1?1:0;

            if($hasEC && trim((string)($r['etiqueta_cocina']??''))!=='') {
                $cfg['etiqueta_cocina']=trim((string)$r['etiqueta_cocina']);
            }
            if($hasEB && trim((string)($r['etiqueta_barra']??''))!=='') {
                $cfg['etiqueta_barra']=trim((string)$r['etiqueta_barra']);
            }

            if($hasDC){
                $destino=strtolower(trim((string)($r['destino_comanda']??'pantalla')));
                if(in_array($destino,['pantalla','ticket','ambos'],true)) $cfg['destino_comanda']=$destino;
            }
            if($hasMT){
                $momento=strtolower(trim((string)($r['momento_ticket']??'enviar')));
                if(in_array($momento,['enviar','cobrar'],true)) $cfg['momento_ticket']=$momento;
            }
            if($hasFC){
                $flujo=strtolower(trim((string)($r['flujo_cocina']??'pasos')));
                if(in_array($flujo,['pasos','directo'],true)) $cfg['flujo_cocina']=$flujo;
            }
            if($hasSCG){
                $cfg['solicitar_clave_gestion']=(int)($r['solicitar_clave_gestion']??0)===1?1:0;
            }
            if($hasPFC){
                $cfg['permitir_facturas_credito']=(int)($r['permitir_facturas_credito']??0)===1?1:0;
            }
        }
        return $cfg;
    }

    public function guardarConfiguracionOperacion(
        int $usarMesas,
        int $usarComandas,
        string $etiquetaCocina='Cocina',
        string $etiquetaBarra='Barra',
        string $destinoComanda='pantalla',
        string $momentoTicket='enviar',
        string $flujoCocina='pasos',
        int $solicitarClaveGestion=1,
        int $permitirFacturasCredito=0
    ): array {
        if (!$this->hasTable('restaurante_configuracion')) {
            return ['status'=>false,'message'=>'Falta ejecutar el SQL de configuración incluido en esta entrega.'];
        }

        $empresa=$this->empresaId();
        $usuario=$this->usuarioId();
        $usarMesas=$usarMesas?1:0;
        $usarComandas=$usarComandas?1:0;
        $etiquetaCocina=trim($etiquetaCocina)!==''?substr(trim($etiquetaCocina),0,30):'Cocina';
        $etiquetaBarra=trim($etiquetaBarra)!==''?substr(trim($etiquetaBarra),0,30):'Barra';

        $destinoComanda=strtolower(trim($destinoComanda));
        if(!in_array($destinoComanda,['pantalla','ticket','ambos'],true)) $destinoComanda='pantalla';

        $momentoTicket=strtolower(trim($momentoTicket));
        if(!in_array($momentoTicket,['enviar','cobrar'],true)) $momentoTicket='enviar';

        $flujoCocina=strtolower(trim($flujoCocina));
        if(!in_array($flujoCocina,['pasos','directo'],true)) $flujoCocina='pasos';
        $solicitarClaveGestion=$solicitarClaveGestion?1:0;
        $permitirFacturasCredito=$permitirFacturasCredito?1:0;

        $hasEC=$this->hasColumn('restaurante_configuracion','etiqueta_cocina');
        $hasEB=$this->hasColumn('restaurante_configuracion','etiqueta_barra');
        $hasDC=$this->hasColumn('restaurante_configuracion','destino_comanda');
        $hasMT=$this->hasColumn('restaurante_configuracion','momento_ticket');
        $hasFC=$this->hasColumn('restaurante_configuracion','flujo_cocina');
        $hasSCG=$this->hasColumn('restaurante_configuracion','solicitar_clave_gestion');
        $hasPFC=$this->hasColumn('restaurante_configuracion','permitir_facturas_credito');

        $ex=$this->ejecutar_consulta_simple_preparada(
            "SELECT empresa_id FROM restaurante_configuracion WHERE empresa_id=? LIMIT 1",
            "i",[$empresa]
        );

        $fullBase = $hasEC && $hasEB && $hasDC && $hasMT && $hasFC;

        if($ex && $ex->num_rows){
            if($fullBase){
                if($hasSCG && $hasPFC){
                    $ok=$this->ejecutar_consulta_simple_preparada(
                        "UPDATE restaurante_configuracion
                         SET usar_mesas=?, usar_comandas=?, etiqueta_cocina=?, etiqueta_barra=?,
                             destino_comanda=?, momento_ticket=?, flujo_cocina=?,
                             solicitar_clave_gestion=?, permitir_facturas_credito=?,
                             usuario_id=?, fecha_actualizacion=NOW()
                         WHERE empresa_id=?",
                        "iisssssiiii",
                        [$usarMesas,$usarComandas,$etiquetaCocina,$etiquetaBarra,$destinoComanda,$momentoTicket,$flujoCocina,$solicitarClaveGestion,$permitirFacturasCredito,$usuario,$empresa]
                    );
                } elseif($hasSCG){
                    $ok=$this->ejecutar_consulta_simple_preparada(
                        "UPDATE restaurante_configuracion
                         SET usar_mesas=?, usar_comandas=?, etiqueta_cocina=?, etiqueta_barra=?,
                             destino_comanda=?, momento_ticket=?, flujo_cocina=?, solicitar_clave_gestion=?,
                             usuario_id=?, fecha_actualizacion=NOW()
                         WHERE empresa_id=?",
                        "iisssssiii",
                        [$usarMesas,$usarComandas,$etiquetaCocina,$etiquetaBarra,$destinoComanda,$momentoTicket,$flujoCocina,$solicitarClaveGestion,$usuario,$empresa]
                    );
                } elseif($hasPFC){
                    $ok=$this->ejecutar_consulta_simple_preparada(
                        "UPDATE restaurante_configuracion
                         SET usar_mesas=?, usar_comandas=?, etiqueta_cocina=?, etiqueta_barra=?,
                             destino_comanda=?, momento_ticket=?, flujo_cocina=?, permitir_facturas_credito=?,
                             usuario_id=?, fecha_actualizacion=NOW()
                         WHERE empresa_id=?",
                        "iisssssiii",
                        [$usarMesas,$usarComandas,$etiquetaCocina,$etiquetaBarra,$destinoComanda,$momentoTicket,$flujoCocina,$permitirFacturasCredito,$usuario,$empresa]
                    );
                } else {
                    $ok=$this->ejecutar_consulta_simple_preparada(
                        "UPDATE restaurante_configuracion
                         SET usar_mesas=?, usar_comandas=?, etiqueta_cocina=?, etiqueta_barra=?,
                             destino_comanda=?, momento_ticket=?, flujo_cocina=?,
                             usuario_id=?, fecha_actualizacion=NOW()
                         WHERE empresa_id=?",
                        "iisssssii",
                        [$usarMesas,$usarComandas,$etiquetaCocina,$etiquetaBarra,$destinoComanda,$momentoTicket,$flujoCocina,$usuario,$empresa]
                    );
                }
            } else {
                $ok=$this->ejecutar_consulta_simple_preparada(
                    "UPDATE restaurante_configuracion
                     SET usar_mesas=?, usar_comandas=?, usuario_id=?, fecha_actualizacion=NOW()
                     WHERE empresa_id=?",
                    "iiii",[$usarMesas,$usarComandas,$usuario,$empresa]
                );
            }
        } else {
            if($fullBase){
                if($hasSCG && $hasPFC){
                    $ok=$this->ejecutar_consulta_simple_preparada(
                        "INSERT INTO restaurante_configuracion
                         (empresa_id,usar_mesas,usar_comandas,etiqueta_cocina,etiqueta_barra,destino_comanda,momento_ticket,flujo_cocina,solicitar_clave_gestion,permitir_facturas_credito,usuario_id,fecha_registro,fecha_actualizacion)
                         VALUES(?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())",
                        "iiisssssiii",
                        [$empresa,$usarMesas,$usarComandas,$etiquetaCocina,$etiquetaBarra,$destinoComanda,$momentoTicket,$flujoCocina,$solicitarClaveGestion,$permitirFacturasCredito,$usuario]
                    );
                } elseif($hasSCG){
                    $ok=$this->ejecutar_consulta_simple_preparada(
                        "INSERT INTO restaurante_configuracion
                         (empresa_id,usar_mesas,usar_comandas,etiqueta_cocina,etiqueta_barra,destino_comanda,momento_ticket,flujo_cocina,solicitar_clave_gestion,usuario_id,fecha_registro,fecha_actualizacion)
                         VALUES(?,?,?,?,?,?,?,?,?,?,NOW(),NOW())",
                        "iiisssssii",
                        [$empresa,$usarMesas,$usarComandas,$etiquetaCocina,$etiquetaBarra,$destinoComanda,$momentoTicket,$flujoCocina,$solicitarClaveGestion,$usuario]
                    );
                } elseif($hasPFC){
                    $ok=$this->ejecutar_consulta_simple_preparada(
                        "INSERT INTO restaurante_configuracion
                         (empresa_id,usar_mesas,usar_comandas,etiqueta_cocina,etiqueta_barra,destino_comanda,momento_ticket,flujo_cocina,permitir_facturas_credito,usuario_id,fecha_registro,fecha_actualizacion)
                         VALUES(?,?,?,?,?,?,?,?,?,?,NOW(),NOW())",
                        "iiisssssii",
                        [$empresa,$usarMesas,$usarComandas,$etiquetaCocina,$etiquetaBarra,$destinoComanda,$momentoTicket,$flujoCocina,$permitirFacturasCredito,$usuario]
                    );
                } else {
                    $ok=$this->ejecutar_consulta_simple_preparada(
                        "INSERT INTO restaurante_configuracion
                         (empresa_id,usar_mesas,usar_comandas,etiqueta_cocina,etiqueta_barra,destino_comanda,momento_ticket,flujo_cocina,usuario_id,fecha_registro,fecha_actualizacion)
                         VALUES(?,?,?,?,?,?,?,?,?,NOW(),NOW())",
                        "iiisssssi",
                        [$empresa,$usarMesas,$usarComandas,$etiquetaCocina,$etiquetaBarra,$destinoComanda,$momentoTicket,$flujoCocina,$usuario]
                    );
                }
            } else {
                $ok=$this->ejecutar_consulta_simple_preparada(
                    "INSERT INTO restaurante_configuracion
                     (empresa_id,usar_mesas,usar_comandas,usuario_id,fecha_registro,fecha_actualizacion)
                     VALUES(?,?,?,?,NOW(),NOW())",
                    "iiii",[$empresa,$usarMesas,$usarComandas,$usuario]
                );
            }
        }

        return $ok
            ? ['status'=>true,'message'=>'Configuración guardada','config'=>$this->obtenerConfiguracionOperacion()]
            : ['status'=>false,'message'=>'No se pudo guardar la configuración'];
    }


    /**
     * Contexto operativo de una cuenta abierta.
     * Se mantiene separado de factura_comanda para que Guardar cuenta funcione
     * aunque el negocio no use pantallas/comandas.
     */
    public function guardarContextoCuenta(int $facturaId, int $mesaId = 0, string $servicioTipo = 'llevar', ?mysqli $db = null): array {
        $facturaId = (int)$facturaId;
        $mesaId = max(0, (int)$mesaId);
        $servicioTipo = $servicioTipo === 'mesa' ? 'mesa' : 'llevar';
        if ($facturaId <= 0) return ['status'=>false,'message'=>'Factura inválida'];

        $mesaEnTransaccion = $db !== null && $servicioTipo === 'mesa';
        $empresa = $this->empresaId();
        $usuario = $this->usuarioId();

        if ($mesaEnTransaccion) {
            $mesa = $this->ejecutar_consulta_simple_preparada(
                'SELECT estado FROM mesas WHERE mesa_id=? AND empresa_id=? FOR UPDATE',
                'ii', [$mesaId, $empresa], $db
            )->fetch_assoc();
            if (!$mesa || $mesa['estado'] === 'mantenimiento') {
                return ['status'=>false, 'message'=>'La mesa no está disponible.'];
            }
            $ocupada = $this->ejecutar_consulta_simple_preparada(
                "SELECT rc.factura_id FROM factura_restaurante_cuentas rc JOIN facturas f ON f.facturas_id=rc.factura_id
                 WHERE rc.mesa_id=? AND rc.empresa_id=? AND f.empresa_id=rc.empresa_id AND f.estado=1
                   AND rc.estado='abierta' AND rc.factura_id<>?
                   LIMIT 1 FOR UPDATE",
                'iii', [$mesaId, $empresa, $facturaId], $db
            );
            if ($ocupada->num_rows) return ['status'=>false, 'message'=>'La mesa ya tiene una cuenta abierta.'];
        }

        $rs = $this->ejecutar_consulta_simple_preparada(
            "SELECT factura_id FROM factura_restaurante_cuentas WHERE factura_id=? AND empresa_id=? LIMIT 1",
            "ii", [$facturaId,$empresa], $db
        );

        $registrarOcupacion = $this->hasColumn('factura_restaurante_cuentas', 'fecha_ocupacion');
        if ($rs && $rs->num_rows) {
            // Evaluar la mesa y el estado previos antes de asignarles sus nuevos valores.
            $actualizarOcupacion = $registrarOcupacion
                ? "fecha_ocupacion=CASE WHEN ? <= 0 THEN NULL
                    WHEN mesa_id <> ? OR estado <> 'abierta' THEN NOW()
                    WHEN fecha_ocupacion IS NULL AND (fecha_actualizacion IS NULL OR fecha_actualizacion = fecha_registro)
                        THEN fecha_registro
                    ELSE fecha_ocupacion END," : '';
            $parametros = [$mesaId, $servicioTipo, $usuario, $facturaId, $empresa];
            $db ??= $this->connection();
            $ok = (bool)$db->execute_query(
                "UPDATE factura_restaurante_cuentas
                 SET {$actualizarOcupacion}mesa_id=?, servicio_tipo=?, estado='abierta', usuario_id=?, fecha_actualizacion=NOW()
                 WHERE factura_id=? AND empresa_id=?",
                $registrarOcupacion ? array_merge([$mesaId, $mesaId], $parametros) : $parametros
            );
        } else {
            $columnaOcupacion = $registrarOcupacion ? ', fecha_ocupacion' : '';
            $valorOcupacion = $registrarOcupacion ? ', IF(? > 0, NOW(), NULL)' : '';
            $parametros = [$facturaId, $mesaId, $servicioTipo, $usuario, $empresa];
            if ($registrarOcupacion) $parametros[] = $mesaId;
            $ok = $this->ejecutar_consulta_simple_preparada(
                "INSERT INTO factura_restaurante_cuentas
                 (factura_id, mesa_id, servicio_tipo, estado, usuario_id, empresa_id, fecha_registro, fecha_actualizacion$columnaOcupacion)
                 VALUES(?, ?, ?, 'abierta', ?, ?, NOW(), NOW()$valorOcupacion)",
                $registrarOcupacion ? 'iisiii' : 'iisii', $parametros, $db
            );
        }
        if ($ok && $mesaEnTransaccion) {
            $this->ejecutar_consulta_simple_preparada(
                "UPDATE mesas SET estado='ocupada' WHERE mesa_id=? AND empresa_id=?", 'ii', [$mesaId, $empresa], $db
            );
            $this->consumirReservaMesa($mesaId, $db);
        }
        return $ok ? ['status'=>true] : ['status'=>false,'message'=>'No se pudo guardar el contexto de la cuenta'];
    }

    public function cerrarContextoCuenta(int $factura, ?string $modoConfirmacion = null): bool {
        if ($factura <= 0) return false;
        $empresa = $this->empresaId();
        if ($modoConfirmacion !== null) {
            $confirmada = $modoConfirmacion === 'credito'
                ? 'f.estado=3 AND f.tipo_factura=2 AND f.number>0'
                : 'f.estado=2 AND NOT EXISTS (
                    SELECT 1 FROM cobrar_clientes cc WHERE cc.facturas_id=f.facturas_id AND ROUND(cc.saldo,2)>0
                   )';
            $facturaConfirmada = $this->ejecutar_consulta_simple_preparada(
                "SELECT f.facturas_id FROM facturas f WHERE f.facturas_id=? AND f.empresa_id=? AND $confirmada",
                'ii', [$factura, $empresa]
            );
            if (!$facturaConfirmada->num_rows) return false;
        }
        $db = $this->connection();
        $stmt = $db->prepare(
            "UPDATE factura_restaurante_cuentas SET estado='cerrada', fecha_actualizacion=NOW()
             WHERE factura_id=? AND empresa_id=? AND estado<>'cerrada'"
        );
        $stmt->bind_param('ii', $factura, $empresa);
        $ejecutada = $stmt->execute();
        return $ejecutada && ($modoConfirmacion !== null || $stmt->affected_rows > 0);
    }

    /**
     * Actualiza únicamente el borrador de restaurante.
     * No registra pagos, no numera fiscalmente y no envía comanda.
     */
    public function actualizarCuentaBorrador(array $data, int $mesaId = 0, string $servicioTipo = 'llevar'): array {
        $cnn = $this->connection();
        $facturaId = (int)($data['factura_id'] ?? 0);
        $clienteId = (int)($data['cliente_id'] ?? 0);
        $tipoFactura = ((int)($data['tipo_factura'] ?? 1) === 2) ? 2 : 1;
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        $notas = $this->cleanString($data['observaciones'] ?? '');
        $mesaId = max(0,(int)$mesaId);
        $servicioTipo = $servicioTipo === 'mesa' ? 'mesa' : 'llevar';

        if ($facturaId <= 0) return ['status'=>false,'message'=>'Cuenta inválida'];
        if (!$items) return ['status'=>false,'message'=>'No hay productos en la cuenta'];

        try {
            $cnn->begin_transaction();

            $rf = $this->ejecutar_consulta_simple_preparada(
                "SELECT estado FROM facturas WHERE facturas_id=? AND empresa_id=? LIMIT 1 FOR UPDATE",
                "ii", [$facturaId,$this->empresaId()], $cnn
            );
            if (!$rf || !$rf->num_rows) throw new Exception('La cuenta no existe');
            if ((int)$rf->fetch_assoc()['estado'] !== 1) throw new Exception('La cuenta ya no está abierta');

            [$importeActual, $detalle] = $this->prepararDetalleBorrador($items, $cnn, $facturaId);

            // IMPORTANTE:
            // Al cobrar una mesa, la cuenta normalmente ya fue guardada/enviada a Cocina.
            // Por eso este UPDATE puede dejar exactamente los mismos valores y afectar 0 filas.
            // Eso NO es un error: la cuenta sigue siendo válida y debe continuar al modal de pago.
            //
            // Usamos mysqli directamente para distinguir:
            // - execute() = true + affected_rows = 0  -> correcto, no hubo cambios.
            // - execute() = false                    -> error SQL real.
            $sqlUpdateCuenta = "UPDATE facturas
                                SET clientes_id=?, tipo_factura=?, importe=?, notas=?
                                WHERE facturas_id=? AND empresa_id=? AND estado=1";
            $stmtUpdateCuenta = $cnn->prepare($sqlUpdateCuenta);
            if (!$stmtUpdateCuenta) {
                throw new Exception('No se pudo preparar la actualización de la cuenta: '.$cnn->error);
            }

            $empresaActual = $this->empresaId();
            $stmtUpdateCuenta->bind_param(
                "iidsii",
                $clienteId,
                $tipoFactura,
                $importeActual,
                $notas,
                $facturaId,
                $empresaActual
            );

            if (!$stmtUpdateCuenta->execute()) {
                $errorUpdate = $stmtUpdateCuenta->error ?: $cnn->error;
                $stmtUpdateCuenta->close();
                throw new Exception('No se pudo actualizar la cuenta'.($errorUpdate ? ': '.$errorUpdate : ''));
            }
            $stmtUpdateCuenta->close();

            $this->guardarDetalleBorrador($cnn, $facturaId, $detalle, true);
            $ctx=$this->guardarContextoCuenta($facturaId,$mesaId,$servicioTipo,$cnn);
            if(empty($ctx['status'])) throw new DomainException($ctx['message'] ?? 'No se pudo guardar el contexto');

            $cnn->commit();
            return ['status'=>true,'message'=>'Cuenta actualizada','factura_id'=>$facturaId];
        } catch(Throwable $e){
            $cnn->rollback();
            return ['status'=>false,'message'=>'Error al actualizar: '.$e->getMessage()];
        }
    }

    /** Envía a preparación únicamente lo que todavía falta registrar para la factura. */
    public function registrarNuevosItemsComanda(
        int $factura, int $mesa = 0, string $comentarios = '', string $servicio = 'llevar',
        array $estaciones = ['cocina','barra']
    ): array {
        if ($factura <= 0) return ['status'=>false, 'message'=>'Factura inválida.'];
        $db = $this->connection();
        $empresa = $this->empresaId();
        $servicio = $servicio === 'mesa' ? 'mesa' : 'llevar';
        try {
            $db->begin_transaction();
            $cuenta = $this->ejecutar_consulta_simple_preparada(
                'SELECT facturas_id FROM facturas WHERE facturas_id=? AND empresa_id=? AND estado IN (1,2,3) FOR UPDATE',
                'ii', [$factura, $empresa], $db
            );
            if (!$cuenta->num_rows) throw new DomainException('La cuenta no está disponible.');

            $productosCuenta = $db->execute_query(
                'SELECT DISTINCT productos_id FROM facturas_detalles WHERE facturas_id=?', [$factura]
            )->fetch_all(MYSQLI_ASSOC);
            IzzySuperiorPendiente::validar($db, $empresa, array_column($productosCuenta,'productos_id'));

            $hayCombos = $this->hasTable('pos_venta_combo');
            $omitirCombos = $hayCombos ? 'AND NOT EXISTS (
                SELECT 1 FROM pos_venta_combo co WHERE co.empresa_id=p.empresa_id AND co.factura_id=d.facturas_id AND co.detalle_id=d.facturas_detalle_id
            )' : '';
            $rs = $this->ejecutar_consulta_simple_preparada(
                "SELECT p.productos_id, SUM(d.cantidad) AS solicitada,v.linea,v.instrucciones,
                        LOWER(TRIM(COALESCE(NULLIF(p.estacion,''),NULLIF(c.estacion,''),'ninguna'))) AS estacion,
                        COALESCE((SELECT SUM(i.cantidad) FROM factura_comanda_items i
                                  WHERE i.factura_id=? AND i.productos_id=p.productos_id AND i.pos_linea <=> v.linea),0) AS enviada
                 FROM facturas_detalles d JOIN productos p ON p.productos_id=d.productos_id
                 LEFT JOIN categoria c ON c.categoria_id=p.categoria_id
                 LEFT JOIN pos_venta_receta v ON v.empresa_id=p.empresa_id AND v.factura_id=d.facturas_id AND v.detalle_id=d.facturas_detalle_id
                 WHERE d.facturas_id=? AND p.empresa_id=? $omitirCombos
                 GROUP BY p.productos_id, p.estacion, c.estacion, v.linea, v.instrucciones",
                'iii', [$factura, $factura, $empresa], $db
            );
            $pendientes = [];
            foreach ($rs as $item) {
                $cantidad = round((float)$item['solicitada'] - (float)$item['enviada'], 6);
                if ($cantidad > 0 && in_array($item['estacion'], $estaciones, true)) {
                    $pendientes[] = ['producto'=>(int)$item['productos_id'],'cantidad'=>$cantidad,'estacion'=>$item['estacion'],
                        'linea'=>$item['linea'],'instrucciones'=>$item['instrucciones']];
                }
            }

            if ($hayCombos) {
                $despachadas = [];
                foreach ($db->execute_query(
                    'SELECT pos_linea,productos_id,estacion,SUM(cantidad) cantidad FROM factura_comanda_items
                     WHERE factura_id=? AND pos_linea IS NOT NULL GROUP BY pos_linea,productos_id,estacion',
                    [$factura]
                )->fetch_all(MYSQLI_ASSOC) as $entrega) {
                    $despachadas[$entrega['pos_linea']][$entrega['productos_id'].':'.$entrega['estacion']] = (float)$entrega['cantidad'];
                }
                $combos = $db->execute_query(
                    'SELECT linea,cantidad,despachada,composicion FROM pos_venta_combo WHERE empresa_id=? AND factura_id=? FOR UPDATE',
                    [$empresa,$factura]
                );
                foreach ($combos as $combo) {
                    $detalle = json_decode($combo['composicion'],true,64,JSON_THROW_ON_ERROR);
                    $incluido = false;
                    foreach ($detalle['despacho'] as $parte) {
                        if (!in_array($parte['estacion'],$estaciones,true)) continue;
                        $entregada = $despachadas[$combo['linea']][$parte['producto'].':'.$parte['estacion']] ?? 0;
                        $cantidad = round($parte['cantidad'] * (float)$combo['cantidad'] - $entregada,6);
                        if ($cantidad <= 0) continue;
                        $pendientes[] = [
                            'producto'=>$parte['producto'], 'cantidad'=>$cantidad,
                            'estacion'=>$parte['estacion'], 'linea'=>$combo['linea'], 'es_combo'=>true,
                            'instrucciones'=>json_encode($parte['instrucciones'],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                        ];
                        $incluido = true;
                    }
                    if ($incluido) {
                        $db->execute_query('UPDATE pos_venta_combo SET despachada=cantidad WHERE empresa_id=? AND factura_id=? AND linea=?',
                            [$empresa,$factura,$combo['linea']]);
                    }
                }
            }

            $cabecera = $this->ejecutar_consulta_simple_preparada(
                'SELECT id FROM factura_comanda WHERE factura_id=? ORDER BY id LIMIT 1 FOR UPDATE', 'i', [$factura], $db
            )->fetch_assoc();
            $id = (int)($cabecera['id'] ?? 0);
            if ($pendientes) {
                $personalizadas = [];
                foreach ($pendientes as $item) {
                    if ($item['linea'] === null || !empty($item['es_combo'])) continue;
                    $registro = $db->execute_query(
                        'SELECT cantidad,consumida FROM pos_venta_receta WHERE empresa_id=? AND factura_id=? AND linea=? FOR UPDATE',
                        [$empresa,$factura,$item['linea']]
                    )->fetch_assoc();
                    if (!$registro) throw new DomainException('La preparación ya no está disponible.');
                    $saldo = IzzyInventario::unidades($registro['cantidad']) - IzzyInventario::unidades($registro['consumida']);
                    $consumo = min($saldo,IzzyInventario::unidades($item['cantidad']));
                    if ($consumo > 0) {
                        $personalizadas[] = ['linea'=>$item['linea'],'cantidad'=>IzzyInventario::decimal($consumo)];
                    }
                }
                if ($personalizadas) {
                    (new IzzyRecetas($db,$empresa,$this->usuarioId()))->consumirLineasVenta($factura,$personalizadas);
                }
                $comentarios = $this->cleanString($comentarios);
                if ($id) {
                    $this->ejecutar_consulta_simple_preparada(
                        "UPDATE factura_comanda SET mesa_id=NULLIF(?,0), comentarios_cocina=?, servicio_tipo=?,
                           estado=CASE WHEN estado IN ('preparada','completada') THEN 'pendiente' ELSE estado END,
                           fecha_actualizacion=NOW() WHERE id=?",
                        'issi', [$mesa, $comentarios, $servicio, $id], $db
                    );
                } else {
                    $this->ejecutar_consulta_simple_preparada(
                        "INSERT INTO factura_comanda (factura_id, mesa_id, comentarios_cocina, estado, servicio_tipo)
                         VALUES (?, NULLIF(?,0), ?, 'pendiente', ?)",
                        'iiss', [$factura, $mesa, $comentarios, $servicio], $db
                    );
                    $id = (int)$db->insert_id;
                }
                $stmt = $db->prepare(
                    "INSERT INTO factura_comanda_items (factura_id, productos_id, cantidad, estacion, pos_linea, instrucciones, estado)
                     VALUES (?, ?, ?, ?, ?, ?, 'pendiente')"
                );
                foreach ($pendientes as $item) {
                    $stmt->bind_param('iidsss', $factura, $item['producto'], $item['cantidad'], $item['estacion'],
                        $item['linea'], $item['instrucciones']);
                    if (!$stmt->execute()) throw new RuntimeException('No se pudo enviar el detalle.');
                }
            }

            $db->commit();
            return ['status'=>true, 'factura_comanda_id'=>$id, 'nuevos'=>count($pendientes)];
        } catch (Throwable $error) {
            $db->rollback();
            if ($error instanceof DomainException) return ['status'=>false, 'message'=>$error->getMessage()];
            error_log('IZZY: fallo al registrar comanda. Código '.$error->getCode());
            return ['status'=>false, 'message'=>'No se pudo enviar la comanda a preparación.'];
        } finally {
            $db->close();
        }
    }

    public function obtenerCuentasAbiertas(): array {
        $empresa=$this->empresaId();
        $sql="SELECT f.facturas_id, f.clientes_id, f.tipo_factura, f.importe, f.notas, f.fecha, f.fecha_registro,
                    COALESCE(c.nombre,'Consumidor Final') cliente_nombre,
                    COALESCE(c.rtn,'') cliente_rtn,
                    COALESCE(rc.mesa_id,0) mesa_id,
                    COALESCE(rc.servicio_tipo,'llevar') servicio_tipo,
                    CASE WHEN DATE(COALESCE(rc.fecha_actualizacion,rc.fecha_registro)) < CURDATE() THEN 1 ELSE 0 END es_anterior,
                    COALESCE(m.numero,'') mesa_numero,
                    COUNT(fd.facturas_detalle_id) lineas,
                    COALESCE(SUM(fd.cantidad),0) unidades,
                    COALESCE((SELECT SUM(fci.cantidad) FROM factura_comanda_items fci WHERE fci.factura_id=f.facturas_id),0) enviadas_preparacion
             FROM facturas f
             LEFT JOIN clientes c ON c.clientes_id=f.clientes_id
             INNER JOIN factura_restaurante_cuentas rc
                ON rc.factura_id=f.facturas_id AND rc.empresa_id=f.empresa_id AND rc.estado='abierta'
             LEFT JOIN mesas m ON m.mesa_id=rc.mesa_id
             LEFT JOIN facturas_detalles fd ON fd.facturas_id=f.facturas_id
             WHERE f.empresa_id=? AND f.estado=1
             GROUP BY f.facturas_id,f.clientes_id,f.importe,f.notas,f.fecha,f.fecha_registro,
                      c.nombre,c.rtn,rc.mesa_id,rc.servicio_tipo,rc.fecha_actualizacion,rc.fecha_registro,m.numero
             ORDER BY COALESCE(rc.fecha_actualizacion,rc.fecha_registro) DESC, f.facturas_id DESC";
        $rs=$this->ejecutar_consulta_simple_preparada($sql,'i',[$empresa]);
        $out=[];
        if($rs) while($r=$rs->fetch_assoc()){
            $out[]=[
                'facturas_id'=>(int)$r['facturas_id'],
                'clientes_id'=>(int)$r['clientes_id'],
                'tipo_factura'=>(int)($r['tipo_factura']??1)===2?2:1,
                'cliente_nombre'=>$r['cliente_nombre'],
                'cliente_rtn'=>$r['cliente_rtn'],
                'importe'=>(float)$r['importe'],
                'notas'=>$r['notas']??'',
                'fecha'=>$r['fecha']??'',
                'fecha_registro'=>$r['fecha_registro']??'',
                'mesa_id'=>(int)$r['mesa_id'],
                'mesa_numero'=>$r['mesa_numero']??'',
                'servicio_tipo'=>$r['servicio_tipo']==='mesa'?'mesa':'llevar',
                'es_anterior'=>(int)($r['es_anterior']??0),
                'lineas'=>(int)$r['lineas'],
                'unidades'=>(float)$r['unidades'],
                'enviadas_preparacion'=>(float)$r['enviadas_preparacion']
            ];
        }
        return $out;
    }

    public function obtenerCuentaAbiertaPorId(int $facturaId): ?array {
        if($facturaId<=0) return null;
        $empresa=$this->empresaId();
        $rs=$this->ejecutar_consulta_simple_preparada(
            "SELECT f.facturas_id,f.clientes_id,f.tipo_factura,f.importe,f.notas,f.fecha,
                    COALESCE(c.nombre,'Consumidor Final') cliente_nombre,
                    COALESCE(c.rtn,'') cliente_rtn,
                    COALESCE(rc.mesa_id,0) mesa_id,
                    COALESCE(rc.servicio_tipo,'llevar') servicio_tipo,
                    CASE WHEN DATE(COALESCE(rc.fecha_actualizacion,rc.fecha_registro)) < CURDATE() THEN 1 ELSE 0 END es_anterior,
                    COALESCE(m.numero,'') mesa_numero
             FROM facturas f
             LEFT JOIN clientes c ON c.clientes_id=f.clientes_id
             INNER JOIN factura_restaurante_cuentas rc
                ON rc.factura_id=f.facturas_id AND rc.empresa_id=f.empresa_id AND rc.estado='abierta'
             LEFT JOIN mesas m ON m.mesa_id=rc.mesa_id
             WHERE f.facturas_id=? AND f.empresa_id=? AND f.estado=1 LIMIT 1",
            'ii',[$facturaId,$empresa]
        );
        if(!$rs || !$rs->num_rows) return null;
        $f=$rs->fetch_assoc();
        $f['items']=$this->obtenerDetallesFactura($facturaId);
        return $f;
    }

}
