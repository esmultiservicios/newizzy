<?php
// facturasControlador.php - Factura Escritorio
require_once __DIR__ . '/../modelos/facturasModelo.php';
require_once __DIR__ . '/../core/services/IzzyVentaInventario.php';
require_once __DIR__ . '/../core/notaCredito/creditoFavorService.php';

class facturasControlador extends facturasModelo {
    private array $detallesEmisionUtilizados = [];
    private array $preciosPendientesEmision = [];
    private bool $conservarComboBorrador = false;

    /* ===========================
     * SECUENCIA: N° FACTURA (con FOR UPDATE y recuperación de fallidos)
     * =========================== */
    protected function obtenerNumeroFactura($empresa_id, $documento_id, $conexion = null) {
        /*
         * Regla:
         * 1) Primero intenta usar secuencia_factura_fallida.
         * 2) Antes de usar un número fallido, valida si ya existe en facturas.
         *    Si existe, lo elimina de secuencia_factura_fallida y busca otro.
         * 3) Si no hay fallidos válidos, toma el siguiente de secuencia_facturacion.
         * 4) Si el siguiente ya existe en facturas, lo salta y avanza hasta encontrar uno libre.
         */
        $conexionLocal = false;

        try {
            if($conexion === null) {
                $conexion = mainModel::connection();
                $conexionLocal = true;
            }

            if($conexionLocal) {
                $conexion->begin_transaction();
            }

            $sec = self::secuenciaFiscalActiva($conexion, (int)$empresa_id, (int)$documento_id, true);
            if (!$sec) {
                if ($conexionLocal) $conexion->rollback();
                return ['error'=>true, 'mensaje'=>'No se encontró secuencia activa'];
            }

            $hoyFiscal = self::fechaFiscalActual()->format('Y-m-d');
            if ($hoyFiscal < $sec['fecha_activacion'] || $hoyFiscal > $sec['fecha_limite']) {
                if ($conexionLocal) $conexion->rollback();
                return ['error'=>true, 'mensaje'=>'Secuencia fiscal fuera de su período autorizado (activación/vencimiento).'];
            }
            if ((int)$sec['rango_inicial'] <= 0 || (int)$sec['rango_final'] < (int)$sec['rango_inicial']) {
                if ($conexionLocal) $conexion->rollback();
                return ['error'=>true, 'mensaje'=>'Rango fiscal inválido.'];
            }
            $secuenciaId = (int)$sec['secuencia_facturacion_id'];

            // Helper local: verifica si el número ya existe en facturas para esta empresa/secuencia.
            $numeroExiste = function($numero) use ($conexion, $empresa_id, $secuenciaId) {
                $numero = (int)$numero;
                $stmtExiste = $conexion->prepare(
                    "SELECT facturas_id
                     FROM facturas
                     WHERE empresa_id = ?
                       AND secuencia_facturacion_id = ?
                       AND number = ?
                     LIMIT 1"
                );

                if(!$stmtExiste){
                    // Si no puede validar, por seguridad se considera existente.
                    error_log("No se pudo validar duplicado de factura: ".$conexion->error);
                    return true;
                }

                $stmtExiste->bind_param("iii", $empresa_id, $secuenciaId, $numero);
                $stmtExiste->execute();
                $resExiste = $stmtExiste->get_result();
                $existe = ($resExiste && $resExiste->num_rows > 0);
                $stmtExiste->close();

                return $existe;
            };

            // 1) Procesar números fallidos, eliminando los que ya existen en facturas.
            while(true){
                $sqlFallido = "SELECT numero
                               FROM secuencia_factura_fallida
                               WHERE empresa_id = ? AND documento_id = ?
                               ORDER BY numero ASC
                               LIMIT 1 FOR UPDATE";
                $stmtFallido = $conexion->prepare($sqlFallido);
                if(!$stmtFallido){
                    if($conexionLocal) $conexion->rollback();
                    return ['error'=>true, 'mensaje'=>'Error al preparar secuencia fallida: '.$conexion->error];
                }

                $stmtFallido->bind_param("ii", $empresa_id, $documento_id);
                $stmtFallido->execute();
                $resFallido = $stmtFallido->get_result();

                if(!$resFallido || $resFallido->num_rows === 0){
                    $stmtFallido->close();
                    break;
                }

                $rowFallido = $resFallido->fetch_assoc();
                $numeroFallido = (int)$rowFallido['numero'];
                $stmtFallido->close();

                // Siempre se elimina el fallido que se está evaluando.
                $stmtDel = $conexion->prepare(
                    "DELETE FROM secuencia_factura_fallida
                     WHERE empresa_id = ? AND documento_id = ? AND numero = ?"
                );
                if($stmtDel){
                    $stmtDel->bind_param("iii", $empresa_id, $documento_id, $numeroFallido);
                    $stmtDel->execute();
                    $stmtDel->close();
                }

                if($numeroFallido < (int)$sec['rango_inicial'] || $numeroFallido > (int)$sec['rango_final']){
                    continue;
                }

                if($numeroExiste($numeroFallido)){
                    error_log("Número fallido {$numeroFallido} descartado porque ya existe en facturas. Empresa={$empresa_id}, secuencia={$secuenciaId}");
                    continue;
                }

                if($conexionLocal) $conexion->commit();

                return [
                    'error'=>false,
                    'data'=>[
                        'secuencia_facturacion_id'=>$secuenciaId,
                        'numero'=>$numeroFallido,
                        'prefijo'=>$sec['prefijo'] ?? '',
                        'relleno'=>$sec['relleno'] ?? ''
                    ]
                ];
            }

            // 2) Secuencia normal: saltar cualquier número que ya exista en facturas.
            $siguiente = max((int)$sec['siguiente'], (int)$sec['rango_inicial']);
            $rangoFinal = (int)$sec['rango_final'];
            $incremento = (int)$sec['incremento'];

            if($incremento <= 0){
                $incremento = 1;
            }

            while($siguiente <= $rangoFinal){
                if(!$numeroExiste($siguiente)){
                    $nuevo = $siguiente + $incremento;

                    $stmtUpd = $conexion->prepare(
                        "UPDATE secuencia_facturacion
                         SET siguiente = ?
                         WHERE secuencia_facturacion_id = ?"
                    );

                    if(!$stmtUpd){
                        if($conexionLocal) $conexion->rollback();
                        return ['error'=>true, 'mensaje'=>'Error al preparar actualización de secuencia: '.$conexion->error];
                    }

                    $stmtUpd->bind_param("ii", $nuevo, $secuenciaId);

                    if(!$stmtUpd->execute()){
                        $stmtUpd->close();
                        if($conexionLocal) $conexion->rollback();
                        return ['error'=>true, 'mensaje'=>'Error al actualizar secuencia'];
                    }

                    $stmtUpd->close();

                    if($conexionLocal) $conexion->commit();

                    return [
                        'error'=>false,
                        'data'=>[
                            'secuencia_facturacion_id'=>$secuenciaId,
                            'numero'=>$siguiente,
                            'prefijo'=>$sec['prefijo'] ?? '',
                            'relleno'=>$sec['relleno'] ?? ''
                        ]
                    ];
                }

                error_log("Número {$siguiente} saltado porque ya existe en facturas. Empresa={$empresa_id}, secuencia={$secuenciaId}");
                $siguiente += $incremento;
            }

            // Actualizar la secuencia al valor siguiente aunque ya se terminó el rango, para no repetir intentos.
            $stmtFin = $conexion->prepare(
                "UPDATE secuencia_facturacion
                 SET siguiente = ?
                 WHERE secuencia_facturacion_id = ?"
            );
            if($stmtFin){
                $stmtFin->bind_param("ii", $siguiente, $secuenciaId);
                $stmtFin->execute();
                $stmtFin->close();
            }

            if($conexionLocal) $conexion->rollback();

            return ['error'=>true, 'mensaje'=>'Se ha alcanzado el límite del rango de numeración'];

        } catch (Exception $e) {
            if($conexionLocal && isset($conexion)) {
                $conexion->rollback();
            }

            error_log("Error en obtenerNumeroFactura: ".$e->getMessage());

            return [
                'error'=>true,
                'mensaje'=>'Error al generar número de factura: '.$e->getMessage()
            ];
        }
    }

    /* ===========================
     * MAPEO DE DATOS DE FACTURA
     * =========================== */
    protected function prepararDatosFactura($tipo_factura, $tipo_documento) {
        $usuario = $_SESSION['colaborador_id_sd'];
        $empresa_id = $_SESSION['empresa_id_sd'];

        // Documentos: 0=Factura Electrónica, 1=Proforma
        $documento_id = ($tipo_documento === "1") ? "4" : "1";
        $documento_nombre = ($tipo_documento === "1") ? "Factura Proforma" : "Factura Electronica";

        // Estado: 2=contado, 3=crédito
        $estado = ($tipo_factura == 1) ? 2 : 3;

        return compact('usuario','empresa_id','documento_id','documento_nombre','estado');
    }

    /* ===========================
     * VALIDACIONES BÁSICAS
     * =========================== */
    protected function validarDatosFormulario() {
        if(empty($_POST['cliente_id']) || empty($_POST['colaborador_id'])) {
            return [
                'error'=>true,
                'notification'=>[
                    "title"=>"Error",
                    "text"=>"El cliente y el vendedor no pueden quedar en blanco",
                    "type"=>"error"
                ]
            ];
        }

        if(empty($_POST['productName']) || empty($_POST['productName'][0])) {
            return [
                'error'=>true,
                'notification'=>[
                    "title"=>"Error",
                    "text"=>"Debe seleccionar por lo menos un producto",
                    "type"=>"error"
                ]
            ];
        }

        return ['error'=>false];
    }


    /* ===========================
     * CONFIG: ISV EN PROFORMA
     * =========================== */
    public function proformaAplicaISV() {
        /*
         * Regla final:
         * config.accion = 'Activar ISV Proforma' / config_id = 6
         * activar = 1 => la proforma calcula ISV según producto.
         * activar = 2/no existe/error => la proforma fuerza ISV 0.
         *
         * Cache local para no consultar la tabla config por cada línea de producto.
         */
        static $cacheAplica = null;

        if($cacheAplica !== null){
            return $cacheAplica;
        }

        $cacheAplica = false;

        try {
            $cn = mainModel::connection();

            if(!$cn){
                return false;
            }

            $accion = 'Activar ISV Proforma';

            $stmt = $cn->prepare("
                SELECT activar
                FROM config
                WHERE TRIM(accion) = ?
                   OR config_id = 6
                ORDER BY CASE WHEN TRIM(accion) = ? THEN 0 ELSE 1 END
                LIMIT 1
            ");

            if(!$stmt){
                return false;
            }

            $stmt->bind_param("ss", $accion, $accion);
            $stmt->execute();

            $result = $stmt->get_result();

            if($result && $result->num_rows > 0){
                $row = $result->fetch_assoc();
                $cacheAplica = ((int)$row['activar'] === 1);
            }

            $stmt->close();
        } catch (Throwable $e) {
            error_log("Error al consultar config Activar ISV Proforma: ".$e->getMessage());
            $cacheAplica = false;
        }

        return $cacheAplica;
    }

    /* ===========================
     * CONFIG GENERAL FACTURACIÓN
     * =========================== */
    protected function configFacturaActiva($accion, $config_id = 0, $default = false) {
        static $cacheConfig = [];

        $accion = trim((string)$accion);
        $config_id = (int)$config_id;
        $cacheKey = $accion.'|'.$config_id;

        if(isset($cacheConfig[$cacheKey])){
            return $cacheConfig[$cacheKey];
        }

        $activo = (bool)$default;

        try {
            $cn = mainModel::connection();

            if(!$cn){
                $cacheConfig[$cacheKey] = $activo;
                return $activo;
            }

            if($config_id > 0){
                $stmt = $cn->prepare("SELECT activar FROM config WHERE TRIM(accion) = ? OR config_id = ? ORDER BY CASE WHEN TRIM(accion) = ? THEN 0 ELSE 1 END LIMIT 1");

                if(!$stmt){
                    $cacheConfig[$cacheKey] = $activo;
                    return $activo;
                }

                $stmt->bind_param("sis", $accion, $config_id, $accion);
            }else{
                $stmt = $cn->prepare("SELECT activar FROM config WHERE TRIM(accion) = ? LIMIT 1");

                if(!$stmt){
                    $cacheConfig[$cacheKey] = $activo;
                    return $activo;
                }

                $stmt->bind_param("s", $accion);
            }

            $stmt->execute();
            $result = $stmt->get_result();

            if($result && $result->num_rows > 0){
                $row = $result->fetch_assoc();
                $activo = ((int)$row['activar'] === 1);
            }

            $stmt->close();
        } catch (Throwable $e) {
            error_log("Error al consultar config {$accion}: ".$e->getMessage());
            $activo = (bool)$default;
        }

        $cacheConfig[$cacheKey] = $activo;
        return $activo;
    }

    /* ===========================
     * CONFIG: REBAJAR INVENTARIO EN PROFORMA
     * =========================== */
    protected function proformaRebajaInventario() {
        /*
         * Regla final del servidor:
         * - Factura normal (documento_id = 1): siempre rebaja inventario.
         * - Proforma (documento_id = 4): rebaja inventario SOLO si
         *   config_id = 4 / 'Activar Rebajar Inventario Proforma' tiene activar = 1.
         *
         * No dependemos del checkbox recibido por POST, porque el origen real
         * de la regla es la tabla config.
         */
        return $this->configFacturaActiva('Activar Rebajar Inventario Proforma', 4, false);
    }

    /* ===========================
     * REGISTRO AUXILIAR DE PROFORMA
     * =========================== */
    protected function guardarFacturaProformaRelacion($facturas_id, $clientes_id, $secuencia_facturacion_id, $numero, $importe, $usuario, $empresa_id, $fecha_creacion) {
        $datosProforma = [
            'facturas_id'              => (int)$facturas_id,
            'clientes_id'              => (int)$clientes_id,
            'secuencia_facturacion_id' => (int)$secuencia_facturacion_id,
            'numero'                   => (int)$numero,
            'importe'                  => number_format((float)$importe, 2, '.', ''),
            'usuario'                  => (int)$usuario,
            'empresa_id'               => (int)$empresa_id,
            'estado'                   => 0,
            'fecha_creacion'           => $fecha_creacion
        ];

        return facturasModelo::agregar_facturas_proforma_modelo($datosProforma,$this->conexionVentaReceta);
    }

    /* ===========================
     * PORCENTAJE ISV DESDE BD
     * =========================== */
    protected function obtenerPorcentajeISVDesdeBD($isv_id, $default = 0) {
        static $cachePorcentaje = [];

        $isv_id = (int)$isv_id;

        if($isv_id <= 0){
            return (float)$default;
        }

        if(isset($cachePorcentaje[$isv_id])){
            return (float)$cachePorcentaje[$isv_id];
        }

        $valor = (float)$default;

        try {
            $cn = mainModel::connection();

            if(!$cn){
                $cachePorcentaje[$isv_id] = $valor;
                return $valor;
            }

            $stmt = $cn->prepare("SELECT valor FROM isv WHERE isv_id = ? AND activar = 1 LIMIT 1");

            if(!$stmt){
                $cachePorcentaje[$isv_id] = $valor;
                return $valor;
            }

            $stmt->bind_param("i", $isv_id);
            $stmt->execute();
            $result = $stmt->get_result();

            if($result && $result->num_rows > 0){
                $row = $result->fetch_assoc();
                $valor = (float)$row['valor'];
            }

            $stmt->close();
        } catch (Throwable $e) {
            error_log("Error al consultar porcentaje ISV {$isv_id}: ".$e->getMessage());
            $valor = (float)$default;
        }

        $cachePorcentaje[$isv_id] = $valor;
        return $valor;
    }

    /* ===========================
     * DETALLE DE FACTURA
     * =========================== */
    protected function procesarDetalleFactura($facturas_id, $clientes_id, $fecha, $fecha_registro, $empresa_id, $bajarInventario = true, $tipo_documento = "0") {
        $total_valor  = 0.0;
        $descuentos   = 0.0;
        $isv15_total  = 0.0;
        $isv18_total  = 0.0;

        /*
         * Factura normal:
         *   Calcula ISV según la configuración del producto.
         *
         * Proforma:
         *   Si config 'Activar ISV Proforma' = 1, calcula ISV según producto.
         *   Si config 'Activar ISV Proforma' = 2/no existe, fuerza ISV 0.
         */
        $aplicarISVDocumento = true;

        if($tipo_documento === "1"){
            $aplicarISVDocumento = $this->proformaAplicaISV();
        }

        for ($i = 0; $i < count($_POST['productName']); $i++) {
            if (
                empty($_POST['productos_id'][$i]) ||
                empty($_POST['productName'][$i]) ||
                $_POST['quantity'][$i] === '' ||
                $_POST['price'][$i] === ''
            ) {
                continue;
            }

            $p = $this->procesarProducto(
                $facturas_id,
                $clientes_id,
                $fecha,
                $fecha_registro,
                $empresa_id,
                $i,
                $bajarInventario,
                $aplicarISVDocumento
            );

            $total_valor += $p['subtotal'];
            $descuentos  += $p['descuento'];
            $isv15_total += $p['isv_valor'];
            $isv18_total += $p['isv_valor1'];
        }

        return [
            'total_valor'       => $total_valor,
            'descuentos'        => $descuentos,
            'isv15_total'       => $isv15_total,
            'isv18_total'       => $isv18_total,
            'total_despues_isv' => ($total_valor - $descuentos) + $isv15_total + $isv18_total,
        ];
    }

    /* ===========================
     * CÁLCULO DE ISV EN SERVIDOR
     * =========================== */
    protected function calcularISVLineaProductoDesdeBD($productos_id, $price, $quantity, $discount, $empresa_id, $isv1Actual = 0, $isv2Actual = 0){
        $cn = mainModel::connection();

        if(!$cn){
            return [
                'isv_valor' => (float)$isv1Actual,
                'isv_valor1' => (float)$isv2Actual
            ];
        }

        $productos_id = (int)$productos_id;
        $empresa_id = (int)$empresa_id;
        $price = (float)$price;
        $quantity = (float)$quantity;
        $discount = (float)$discount;

        if($productos_id <= 0 || $price <= 0 || $quantity <= 0){
            return [
                'isv_valor' => 0,
                'isv_valor1' => 0
            ];
        }

        $sql = "SELECT productos_id, isv_venta, isv1, isv2
                FROM productos
                WHERE productos_id = ?
                  AND empresa_id = ?
                LIMIT 1";

        $stmt = $cn->prepare($sql);
        $stmt->bind_param("ii", $productos_id, $empresa_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $producto = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        if(!$producto){
            return [
                'isv_valor' => (float)$isv1Actual,
                'isv_valor1' => (float)$isv2Actual
            ];
        }

        return self::calcularImpuestosVenta(
            $producto, ($price * $quantity) - $discount,
            $this->obtenerPorcentajeISVDesdeBD(1, 15),
            $this->obtenerPorcentajeISVDesdeBD(2, 18)
        );
    }

    /* ===========================
    * OBTENER COSTO DEL PRODUCTO
    * =========================== */
    protected function obtenerCostoProducto($productos_id, $empresa_id){
        $cn = mainModel::connection();

        $productos_id = (int)$productos_id;
        $empresa_id = (int)$empresa_id;

        $sql = "SELECT precio_compra
                FROM productos
                WHERE productos_id = ?
                AND empresa_id = ?
                LIMIT 1";

        $stmt = $cn->prepare($sql);
        $stmt->bind_param("ii", $productos_id, $empresa_id);
        $stmt->execute();

        $result = $stmt->get_result();

        if($result && $result->num_rows > 0){
            $row = $result->fetch_assoc();
            $stmt->close();

            return number_format((float)$row['precio_compra'], 4, '.', '');
        }

        $stmt->close();

        return number_format(0, 4, '.', '');
    }

    /* ===========================
     * PRODUCTO
     * =========================== */
    protected function procesarProducto($facturas_id, $clientes_id, $fecha, $fecha_registro, $empresa_id, $index, $bajarInventario = true, $aplicarISVDocumento = true) {
        $isv_1 = number_format((float)($_POST['valor_isv'][$index] ?? 0), 4, '.', '');
        $isv_2 = number_format((float)($_POST['valor_isv1'][$index] ?? 0), 4, '.', '');

        $discount       = number_format((float)($_POST['discount'][$index] ?? 0), 4, '.', '');
        $productos_id   = $_POST['productos_id'][$index];
        $quantity       = (float)$_POST['quantity'][$index];
        $price          = number_format((float)$_POST['price'][$index], 4, '.', '');
        $medida         = $_POST['medida'][$index] ?? 'Und';
        $bodega         = $_POST['bodega'][$index] ?? 0;
        $referenciaProd = $_POST['referenciaProducto'][$index] ?? '';
        $price_anterior = number_format((float)($_POST['precio_real'][$index] ?? 0), 4, '.', '');

        /*
         * ISV por documento:
         * - Factura normal: siempre calcula según productos.
         * - Proforma: calcula solo si config 'Activar ISV Proforma' = 1.
         */
        if($aplicarISVDocumento === true){
            // Recalcular ISV en servidor para evitar errores cuando la cantidad es mayor a 1.
            // Respeta isv1/isv2 del producto y calcula sobre: (precio * cantidad) - descuento.
            $isvCalculado = $this->calcularISVLineaProductoDesdeBD(
                $productos_id,
                $price,
                $quantity,
                $discount,
                $empresa_id,
                $isv_1,
                $isv_2
            );

            $isv_1 = number_format((float)$isvCalculado['isv_valor'], 4, '.', '');
            $isv_2 = number_format((float)$isvCalculado['isv_valor1'], 4, '.', '');
        }else{
            $isv_1 = number_format(0, 4, '.', '');
            $isv_2 = number_format(0, 4, '.', '');
        }

        $costo_unitario = $this->obtenerCostoProducto(
            $productos_id,
            $empresa_id
        );
        
        $this->detalleVentaInventario = $this->guardarDetalleFactura(
            $facturas_id,
            $productos_id,
            $quantity,
            $price,
            $costo_unitario,
            $isv_1,
            $isv_2,
            $discount,
            $medida
        );

        if ($this->conservarComboBorrador && ($combo = $this->obtener_combo_activo_producto_modelo((int)$productos_id,(int)$empresa_id))) {
            $db = $this->conexionVentaReceta;
            $detalle = $this->detalleVentaInventario;
            $anterior = $db->execute_query('SELECT linea,seleccion,composicion FROM pos_venta_combo
                WHERE empresa_id=? AND factura_id=? AND detalle_id=? FOR UPDATE',
                [(int)$empresa_id,(int)$facturas_id,$detalle])->fetch_assoc();
            $motor = new IzzyCombosVenta($db,(int)$empresa_id,(int)($_SESSION['user_sd'] ?? 0));
            $version = (int)$combo['version_actual'];
            $seleccion = $anterior['seleccion'] ?? json_encode(['version'=>$version,'opciones'=>[],'ajustes'=>[]],JSON_THROW_ON_ERROR);
            $datosCombo = $anterior['composicion'] ?? json_encode($motor->cotizar((int)$productos_id,$version,[],[],true),JSON_THROW_ON_ERROR);
            $hex = bin2hex(random_bytes(16));
            $linea = $anterior['linea'] ?? vsprintf('%s%s-%s-%s-%s-%s%s%s',str_split($hex,4));
            $motor->guardarComposicion((int)$facturas_id,$linea,$detalle,(int)$productos_id,$quantity,(float)$price,$seleccion,$datosCombo);
        }

        if ($bajarInventario === true) {
            $this->procesarInventario(
                $facturas_id,
                $clientes_id,
                $productos_id,
                $quantity,
                $bodega,
                $empresa_id,
                $medida
            );
            if ($this->conexionVentaReceta && $this->detalleVentaInventario > 0) {
                (new IzzyVentaInventario($this->conexionVentaReceta,(int)$empresa_id,0))
                    ->actualizarCostoLinea((int)$facturas_id,$this->detalleVentaInventario);
            }
        }

        if ($referenciaProd !== "") {
            $precioRegistro = [
                $facturas_id,
                $productos_id,
                $clientes_id,
                $fecha,
                $referenciaProd,
                $price_anterior,
                $price,
                $fecha_registro
            ];
            if ($this->conexionVentaReceta) $this->preciosPendientesEmision[] = $precioRegistro;
            else $this->registrarCambioPrecio(...$precioRegistro);
        }

        return [
            'subtotal'   => (float)$price * (float)$quantity,
            'descuento'  => (float)$discount,
            'isv_valor'  => (float)$isv_1,
            'isv_valor1' => (float)$isv_2,
        ];
    }

    /* ===========================
     * GUARDA DETALLE
     * =========================== */
    protected function guardarDetalleFactura($facturas_id, $productos_id, $quantity, $price, $costo_unitario, $isv_valor, $isv_valor1, $discount, $medida){
        $datos = [
            "facturas_id"  => $facturas_id,
            "productos_id" => $productos_id,
            "cantidad"     => $quantity,
            "precio"       => $price,
            "isv_valor"    => $isv_valor,
            "isv_valor1"   => $isv_valor1,
            "descuento"    => $discount,
            "medida"       => $medida,
            "costo_unitario" => $costo_unitario,
        ];
        if ($db = $this->conexionVentaReceta) {
            $detalle = $db->execute_query(
                'SELECT facturas_detalle_id FROM facturas_detalles WHERE facturas_id=? AND productos_id=? ORDER BY facturas_detalle_id FOR UPDATE',
                [(int)$facturas_id,(int)$productos_id]
            )->fetch_all(MYSQLI_ASSOC);
            $candidatos = array_diff(array_column($detalle,'facturas_detalle_id'),$this->detallesEmisionUtilizados);
            $valores = [$quantity,$price,$costo_unitario,$isv_valor,$isv_valor1,$discount,$medida];
            if ($candidatos) {
                $id = (int)reset($candidatos);
                $db->execute_query('UPDATE facturas_detalles SET cantidad=?,precio=?,costo_unitario=?,isv_valor=?,isv_valor1=?,descuento=?,medida=? WHERE facturas_detalle_id=?',
                    [...$valores,$id]);
                $this->detallesEmisionUtilizados[] = $id;
                return $id;
            }
            $id = (int)($db->query('SELECT facturas_detalle_id FROM facturas_detalles ORDER BY facturas_detalle_id DESC LIMIT 1 FOR UPDATE')->fetch_row()[0] ?? 0) + 1;
            $db->execute_query('INSERT INTO facturas_detalles (facturas_detalle_id,facturas_id,productos_id,cantidad,precio,costo_unitario,isv_valor,isv_valor1,descuento,medida)
                VALUES (?,?,?,?,?,?,?,?,?,?)',[$id,(int)$facturas_id,(int)$productos_id,...$valores]);
            $this->detallesEmisionUtilizados[] = $id;
            return $id;
        }

        $result = facturasModelo::validDetalleFactura($facturas_id,$productos_id);

        if ($result->num_rows > 0) {
            facturasModelo::actualizar_detalle_facturas($datos);
        } else {
            facturasModelo::agregar_detalle_facturas_modelo($datos);
        }
        return 0;
    }

    /* ===========================
     * INVENTARIO
     * =========================== */
    protected function productoTieneMovimientoInventario($productos_id, $empresa_id, $bodega = 0){
        $cn = mainModel::connection();

        if(!$cn){
            return false;
        }

        $productos_id = (int)$productos_id;
        $empresa_id = (int)$empresa_id;
        $bodega = (int)$bodega;

        if($productos_id <= 0 || $empresa_id <= 0){
            return false;
        }

        if($bodega > 0){
            $sql = "SELECT movimientos_id
                    FROM movimientos
                    WHERE productos_id = ?
                      AND empresa_id = ?
                      AND almacen_id = ?
                    ORDER BY movimientos_id DESC
                    LIMIT 1";

            $stmt = $cn->prepare($sql);
            $stmt->bind_param("iii", $productos_id, $empresa_id, $bodega);
        }else{
            $sql = "SELECT movimientos_id
                    FROM movimientos
                    WHERE productos_id = ?
                      AND empresa_id = ?
                    ORDER BY movimientos_id DESC
                    LIMIT 1";

            $stmt = $cn->prepare($sql);
            $stmt->bind_param("ii", $productos_id, $empresa_id);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $existe = ($result && $result->num_rows > 0);
        $stmt->close();

        return $existe;
    }

    protected function procesarInventario($facturas_id,$clientes_id,$productos_id,$quantity,$bodega,$empresa_id,$medida){
        $productos_id = (int)$productos_id;
        $quantity = (float)$quantity;
        $bodega = (int)$bodega;
        $empresa_id = (int)$empresa_id;

        if($productos_id <= 0 || $quantity <= 0 || $empresa_id <= 0){
            return;
        }

        $combo = facturasModelo::obtener_combo_activo_producto_modelo($productos_id, $empresa_id);

        if ($this->conexionVentaReceta && $this->detalleVentaInventario > 0) {
            $db = $this->conexionVentaReceta;
            $usuario = (int)($_SESSION['users_id_sd'] ?? $_SESSION['user_sd'] ?? 0);
            $origen = ['factura_id'=>(int)$facturas_id,'detalle_id'=>$this->detalleVentaInventario];
            if ($combo) {
                $motor = new IzzyCombosVenta($db,$empresa_id,$usuario);
                $composicion = $motor->cotizar($productos_id,(int)$combo['version_actual'],[],[],true);
                $motor->consumir((int)$facturas_id,$composicion['insumos'],$quantity,$origen);
                return;
            }
            if ($this->tabla_combo_facturacion_existe_modelo('pos_recetas')) {
                $ficha = $db->execute_query('SELECT almacen_id FROM productos WHERE productos_id=? AND empresa_id=?',[$productos_id,$empresa_id])->fetch_assoc();
                if ($ficha && (new IzzyVentaInventario($db,$empresa_id,$usuario))->consumirReceta(
                    $productos_id,$quantity,$bodega ?: (int)$ficha['almacen_id'],(int)$clientes_id,$origen
                )) return;
            }
        }

        $tipo_producto = facturasModelo::tipo_producto_modelo($productos_id);

        if(!$tipo_producto || $tipo_producto->num_rows <= 0){
            return;
        }

        $consulta = $tipo_producto->fetch_assoc();
        $tipo = strtolower(trim($consulta["tipo_producto"] ?? ''));

        if(!in_array($tipo, ['producto', 'insumo'], true)){
            return;
        }

        if(!$this->productoTieneMovimientoInventario($productos_id, $empresa_id, $bodega)){
            return;
        }

        $this->registrarSalidaInventario(
            $facturas_id,
            $productos_id,
            $clientes_id,
            $quantity,
            $bodega,
            $empresa_id,
            $medida
        );
    }

    protected function registrarSalidaInventario($facturas_id,$productos_id,$clientes_id,$quantity,$bodega,$empresa_id,$medida){
        $doc = "Factura ".$facturas_id;

        $datos = [
            "productos_id" => $productos_id,
            "empresa"     => $empresa_id,
            "clientes_id" => $clientes_id ?: 0,
            "comentario"  => "Salida de inventario por venta",
            "almacen_id"  => $bodega ?: 0,
            "cantidad"    => $quantity,
            "empresa_id"  => $empresa_id,
            "documento"   => $doc,
            "facturas_id" => $facturas_id
        ];

        $salidaInventario = facturasModelo::registrar_salida_lote_modelo($datos);

        if (is_array($salidaInventario) && isset($salidaInventario['status']) && $salidaInventario['status'] === 'error') {
            throw new Exception($salidaInventario['message'] ?? 'No se pudo rebajar el inventario del producto.');
        }

        $this->procesarRelacionProductos(
            $facturas_id,
            $productos_id,
            $clientes_id,
            $quantity,
            $bodega,
            $empresa_id,
            $medida
        );
    }

    protected function debeProcesarProductosRelacionados($medidaName){
        $medidaName = strtolower(trim((string)$medidaName));

        // En venta normal por unidad no se deben rebajar productos padre/hijo.
        // La relación solo se procesa cuando la medida realmente requiere conversión.
        return in_array($medidaName, [
            'ton', 'tons', 'tonelada', 'toneladas',
            'lbs', 'lb', 'libra', 'libras'
        ], true);
    }

    protected function procesarRelacionProductos($facturas_id,$productos_id,$clientes_id,$quantity,$bodega,$empresa_id,$medida){
        $medidaName = strtolower(trim((string)$medida));

        // Evita el error donde un producto con saldo disponible queda bloqueado
        // por un producto relacionado sin inventario (ejemplo: venta en Und).
        if(!$this->debeProcesarProductosRelacionados($medidaName)){
            return;
        }

        $productoData = facturasModelo::cantidad_producto_modelo($productos_id);

        if(!$productoData || $productoData->num_rows <= 0){
            return;
        }

        $producto = $productoData->fetch_assoc();
        $producto_padre_id = isset($producto['id_producto_superior']) ? (int)$producto['id_producto_superior'] : 0;

        if($producto_padre_id === 0) {
            $this->procesarHijos(
                $facturas_id,
                $productos_id,
                $clientes_id,
                $quantity,
                $bodega,
                $empresa_id,
                $medidaName
            );
        } else {
            $this->procesarPadre(
                $facturas_id,
                $productos_id,
                $clientes_id,
                $quantity,
                $bodega,
                $empresa_id,
                $medidaName
            );
        }
    }

    protected function procesarHijos($facturas_id,$productos_id,$clientes_id,$quantity,$bodega,$empresa_id,$medidaName){
        $result = facturasModelo::total_hijos_segun_padre_modelo($productos_id);

        if($result->num_rows > 0){
            $valor = 0;

            while($c = $result->fetch_assoc()){
                $producto_hijo = (int)$c['productos_id'];
                $cantidad = IzzyInventario::decimal(IzzyInventario::convertirSuperior(IzzyInventario::unidades($quantity),$medidaName));
                if ((float)$cantidad === 0.0) return;

                $this->registrarSalidaHijo(
                    $facturas_id,
                    $producto_hijo,
                    $clientes_id,
                    $cantidad,
                    $bodega,
                    $empresa_id,
                    $valor
                );

                $valor++;
            }
        }
    }

    protected function procesarPadre($facturas_id,$productos_id,$clientes_id,$quantity,$bodega,$empresa_id,$medidaName){
        $result = facturasModelo::cantidad_producto_modelo($productos_id);

        if($result->num_rows > 0){
            $valor = 0;

            while($c = $result->fetch_assoc()){
                $producto_padre = (int)$c['id_producto_superior'];
                $cantidad = IzzyInventario::decimal(IzzyInventario::convertirSuperior(IzzyInventario::unidades($quantity),$medidaName));
                if ((float)$cantidad === 0.0) return;

                $this->registrarSalidaPadre(
                    $facturas_id,
                    $producto_padre,
                    $clientes_id,
                    $cantidad,
                    $bodega,
                    $empresa_id,
                    $valor
                );

                $valor++;
            }
        }
    }

    protected function registrarSalidaHijo($facturas_id,$producto_id,$clientes_id,$cantidad,$bodega,$empresa_id,$valor){
        $datos = [
            "productos_id" => $producto_id,
            "empresa"     => $empresa_id,
            "clientes_id" => $clientes_id ?: 0,
            "comentario"  => "Salida de inventario por venta",
            "almacen_id"  => $bodega ?: 0,
            "cantidad"    => $cantidad,
            "empresa_id"  => $empresa_id,
            "documento"   => "Factura ".$facturas_id."_".$valor,
            "facturas_id" => $facturas_id
        ];

        $salidaInventario = facturasModelo::registrar_salida_lote_modelo($datos);

        if (is_array($salidaInventario) && isset($salidaInventario['status']) && $salidaInventario['status'] === 'error') {
            throw new Exception($salidaInventario['message'] ?? 'No se pudo rebajar el inventario del producto relacionado.');
        }
    }

    protected function registrarSalidaPadre($facturas_id,$producto_id,$clientes_id,$cantidad,$bodega,$empresa_id,$valor){
        $this->registrarSalidaHijo(
            $facturas_id,
            $producto_id,
            $clientes_id,
            $cantidad,
            $bodega,
            $empresa_id,
            $valor
        );
    }

    /* ===========================
     * PRECIOS
     * =========================== */
    protected function registrarCambioPrecio($facturas_id,$productos_id,$clientes_id,$fecha,$referencia,$precio_anterior,$precio_nuevo,$fecha_registro){
        $datos = [
            "facturas_id"      => $facturas_id,
            "productos_id"     => $productos_id,
            "clientes_id"      => $clientes_id,
            "fecha"            => $fecha,
            "referencia"       => $referencia,
            "precio_anterior"  => $precio_anterior,
            "precio_nuevo"     => $precio_nuevo,
            "fecha_registro"   => $fecha_registro
        ];

        $res = facturasModelo::valid_precio_factura_modelo($datos);

        if($res->num_rows == 0) {
            facturasModelo::agregar_precio_factura_clientes($datos);
        }
    }

    /* ===========================
     * CXC
     * =========================== */
    protected function guardarCuentaPorCobrar($clientes_id,$facturas_id,$fecha,$total,$estado,$tipo_factura,$usuario,$fecha_registro,$empresa_id, ?mysqli $conexion = null){
        $datos = [
            "clientes_id"    => $clientes_id,
            "facturas_id"    => $facturas_id,
            "fecha"          => $fecha,
            "saldo"          => $total,
            "estado"         => $estado,
            "usuario"        => $usuario,
            "fecha_registro" => $fecha_registro,
            "empresa"        => $empresa_id,
            "tipo_factura"   => $tipo_factura
        ];

        $val = $conexion ? $conexion->execute_query('SELECT cobrar_clientes_id FROM cobrar_clientes WHERE facturas_id=?',[$facturas_id])
            : facturasModelo::validar_cobrarClientes_modelo($facturas_id);

        if($val->num_rows == 0){
            $ok = facturasModelo::agregar_cuenta_por_cobrar_clientes($datos,$conexion);

            if(!$ok){
                error_log("Error CxC factura: ".$facturas_id);
                return false;
            }
        }

        // El crédito a favor de NC se conserva disponible al registrar la CxC.
        // El modal global de pago lo consulta y lo aplica únicamente cuando
        // el usuario confirma el cobro. Aplica igual para contado y crédito.

        return true;
    }

    /* ===========================
     * HISTORIAL
     * =========================== */
    protected function guardarHistorialFactura($modulo,$status,$observacion){
        $datos = [
            "modulo"           => $modulo,
            "colaboradores_id" => $_SESSION['colaborador_id_sd'],
            "status"           => $status,
            "observacion"      => $observacion,
            "fecha_registro"   => date("Y-m-d H:i:s")
        ];

        mainModel::guardarHistorial($datos);
    }

    /* ===========================
     * PAGOS MÚLTIPLES
     * =========================== */
    protected function procesarPagosMultiples($facturas_id,$total_pagado){
        $saldo_cero = facturasModelo::verificar_saldo_cero($facturas_id);

        if($saldo_cero){
            facturasModelo::actualizar_estado_pago_completo($facturas_id);
            return "printBill(".$facturas_id.");";
        }

        return "";
    }

    /* ===========================
    * CADENA JS POST-GUARDADO CENTRALIZADA
    * =========================== */
    protected function armarFuncionesPostGuardado($facturas_id, $tipo_documento, $tipo_factura, $total_factura = 0, $cliente_nombre = "", $funcion_pagos = ""){
        $base = "limpiarTablaFactura();getCajero();getConsumidorFinal();validarAperturaCajaUsuario();cleanFooterValueBill();resetRow();";
        $resetTipo = "setTipoFactura(\"contado\");";

        $total_factura = number_format((float)$total_factura, 2, '.', '');
        $cliente_nombre_js = json_encode($cliente_nombre, JSON_UNESCAPED_UNICODE);

        /*
        * CONFIG:
        * accion  = Activar Cobro Proforma
        * activar = 1 Sí / 2 No
        */
        $cobrarProforma = false;

        try {
            $cn = mainModel::connection();

            $sqlConfig = "SELECT activar
                        FROM config
                        WHERE accion = 'Activar Cobro Proforma'
                        LIMIT 1";

            $rsConfig = $cn->query($sqlConfig);

            if ($rsConfig && $rsConfig->num_rows > 0) {
                $rowConfig = $rsConfig->fetch_assoc();
                $cobrarProforma = ((int)$rowConfig['activar'] === 1);
            }
        } catch (Exception $e) {
            error_log("Error al validar config Activar Cobro Proforma: ".$e->getMessage());
            $cobrarProforma = false;
        }

        /*
        * PROFORMA:
        * - Contado + config activo: abre modal de pago.
        * - Crédito: imprime proforma.
        * - Config apagado: imprime proforma.
        */
        if($tipo_documento === "1"){
            if((int)$tipo_factura === 1 && $cobrarProforma === true){
                return $base."pago({$facturas_id}, 1, 'facturacion', {$total_factura}, {$cliente_nombre_js});".$resetTipo;
            }

            return $base."printBill({$facturas_id});".$resetTipo;
        }

        /*
        * FACTURA NORMAL CONTADO:
        * Abre modal de pago normal.
        */
        if((int)$tipo_factura === 1){
            return $base."pago({$facturas_id}, 1, 'facturacion', {$total_factura}, {$cliente_nombre_js});getTotalFacturasDisponibles();".$funcion_pagos.$resetTipo;
        }

        /*
        * FACTURA NORMAL CRÉDITO:
        * Solo imprime.
        */
        return $base."printBill({$facturas_id});window.izzyOfferDocumentShare('factura',{$facturas_id},'facturas');".$funcion_pagos.$resetTipo;
    }

    /* ===========================
     * AGREGAR FACTURAS
     * =========================== */
    private function requiereEmisionDesdeBorrador(int $factura, int $empresa): bool
    {
        if (!$factura) return false;
        $db = $this->connection();
        try {
            $tablas = $db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('pos_venta_receta','pos_venta_promocion','pos_venta_combo')")->fetch_all(MYSQLI_ASSOC);
            foreach ($tablas as $fila) {
                $tabla = $fila['TABLE_NAME'];
                if ($db->execute_query("SELECT 1 FROM $tabla WHERE factura_id=? AND empresa_id=? LIMIT 1",
                    [$factura,$empresa])->num_rows) return true;
            }
            return false;
        } finally {
            $db->close();
        }
    }

    private function emitirCuentaPreparada(array $datos, int $usuario): array
    {
        $db = $this->connection();
        $factura = $datos['facturas_id'];
        $empresa = $datos['empresa'];
        $this->conexionVentaReceta = $db;
        try {
            $db->begin_transaction();
            $borrador = $db->execute_query('SELECT estado,number,secuencia_facturacion_id,importe FROM facturas WHERE facturas_id=? AND empresa_id=? FOR UPDATE',
                [$factura,$empresa])->fetch_assoc();
            if (!$borrador) throw new DomainException('La cuenta de Restaurante no está disponible.');
            if ((int)$borrador['number'] > 0 && in_array((int)$borrador['estado'],[1,2,3],true)) {
                $db->commit();
                return ['numero'=>(int)$borrador['number'],'total'=>(float)$borrador['importe'],'repetida'=>true];
            }
            if ((int)$borrador['estado'] !== 1) throw new DomainException('La cuenta ya no está abierta.');

            $lineas = $db->execute_query(
                'SELECT d.facturas_detalle_id,d.productos_id,d.cantidad,d.precio,d.medida,d.descuento,d.isv_valor,d.isv_valor1,p.almacen_id,
                    v.linea,v.consumida
                 FROM facturas_detalles d JOIN productos p ON p.productos_id=d.productos_id AND p.empresa_id=?
                 LEFT JOIN pos_venta_receta v ON v.empresa_id=p.empresa_id AND v.factura_id=d.facturas_id AND v.detalle_id=d.facturas_detalle_id
                 WHERE d.facturas_id=? ORDER BY d.productos_id,d.facturas_detalle_id',[$empresa,$factura]
            )->fetch_all(MYSQLI_ASSOC);
            if (!$lineas) throw new DomainException('La cuenta no tiene un detalle disponible.');
            $faltan = [];
            $composiciones = [];
            if ($db->query("SHOW TABLES LIKE 'pos_venta_combo'")->num_rows) {
                $composiciones = array_column($db->execute_query(
                    'SELECT detalle_id,linea,composicion FROM pos_venta_combo WHERE empresa_id=? AND factura_id=? FOR UPDATE',
                    [$empresa,$factura])->fetch_all(MYSQLI_ASSOC),null,'detalle_id');
            }
            $servicioCombo = new IzzyCombosVenta($db,$empresa,$usuario);
            $monto = 0;
            foreach ($lineas as $linea) {
                $this->detalleVentaInventario = (int)$linea['facturas_detalle_id'];
                $monto += (float)$linea['precio']*(float)$linea['cantidad'] - (float)$linea['descuento']
                    + (float)$linea['isv_valor'] + (float)$linea['isv_valor1'];
                if ($linea['linea']) {
                    $cantidad = IzzyInventario::unidades($linea['cantidad']) - IzzyInventario::unidades($linea['consumida']);
                    if ($cantidad > 0) $faltan[] = ['linea'=>$linea['linea'],'cantidad'=>IzzyInventario::decimal($cantidad)];
                } elseif (isset($composiciones[$linea['facturas_detalle_id']])) {
                    $guardado = $composiciones[$linea['facturas_detalle_id']];
                    $combo = json_decode($guardado['composicion'],true,64,JSON_THROW_ON_ERROR);
                    $servicioCombo->consumir($factura,$combo['insumos'],(float)$linea['cantidad'],[
                        'factura_id'=>$factura,'detalle_id'=>$this->detalleVentaInventario,'linea'=>$guardado['linea']
                    ]);
                } else {
                    $this->procesarInventario($factura,$datos['clientes_id'],$linea['productos_id'],(float)$linea['cantidad'],
                        $linea['almacen_id'],$empresa,$linea['medida']);
                }
            }
            if ($faltan) (new IzzyRecetas($db,$empresa,$usuario))->consumirLineasVenta($factura,$faltan);
            $costos = new IzzyVentaInventario($db,$empresa,$usuario);
            foreach ($lineas as $linea) {
                $costos->actualizarCostoLinea($factura,(int)$linea['facturas_detalle_id']);
            }

            $secuencia = $this->obtenerNumeroFactura($empresa,1,$db);
            if ($secuencia['error']) throw new DomainException($secuencia['mensaje']);
            $monto = round($monto,2);
            $datos['importe'] = $monto;
            $datos['numero'] = $secuencia['data']['numero'];
            $datos['secuencia_facturacion_id'] = $secuencia['data']['secuencia_facturacion_id'];
            if (!$this->guardar_facturas_modelo($datos,$db)
                || !$this->guardarCuentaPorCobrar($datos['clientes_id'],$factura,$datos['fecha'],$monto,1,$datos['tipo_factura'],
                    $datos['usuario'],$datos['fecha_registro'],$empresa,$db)) {
                throw new RuntimeException('No se pudo finalizar la emisión.');
            }
            $db->commit();
            return ['numero'=>$datos['numero'],'total'=>$monto];
        } catch (Throwable $error) {
            $db->rollback();
            if ($error instanceof DomainException) throw $error;
            error_log('IZZY: fallo al emitir cuenta de Restaurante. Código '.$error->getCode());
            throw new RuntimeException('No se pudo emitir la cuenta de Restaurante.');
        } finally {
            $this->conexionVentaReceta = null;
            $this->detalleVentaInventario = 0;
            $db->close();
        }
    }

    public function agregar_facturas_controlador(bool $movil = false, bool $borrador = false, ?bool $rebajarProforma = null): string|array {
        $ventaDb = null;
        $responder = function (array $aviso, array $documento = []) use ($movil): string|array {
            if (!$movil) return $this->showNotification($aviso);
            $ok = $aviso['type'] === 'success';
            return ['success'=>$ok,'estado'=>$ok,'message'=>$aviso['text']] + $documento;
        };
        $documento = static function (int $factura, float $total, int $tipo, string $tipoDocumento, bool $inventario, bool $esBorrador = false) use ($movil): array {
            if (!$movil) return [];
            $numero = '';
            if (!$esBorrador) {
                $db = mainModel::staticConnection();
                try {
                    $numero = (string)($db->execute_query(
                        "SELECT CONCAT(COALESCE(s.prefijo,''), IF(COALESCE(s.relleno,0)>LENGTH(f.number),LPAD(f.number,s.relleno,'0'),f.number))
                         FROM facturas f LEFT JOIN secuencia_facturacion s USING(secuencia_facturacion_id)
                         WHERE f.empresa_id=? AND f.facturas_id=?",
                        [(int)$_SESSION['empresa_id_sd'],$factura])->fetch_row()[0] ?? '');
                } finally {
                    $db->close();
                }
            }
            return ['factura_id'=>$factura,'total'=>$total,'numero_factura'=>$numero,
                'tipo_factura'=>$tipoDocumento === '1' ? 3 : $tipo,'documento_id'=>$tipoDocumento === '1' ? 4 : 1,
                'bajo_inventario'=>(int)$inventario,'borrador'=>$esBorrador];
        };
        try {
            // 0) Sesión
            $validacion = mainModel::validarSesion();

            if ($validacion['error']) {
                return $responder([
                    "title"   => "Error de sesión",
                    "text"    => $validacion['mensaje'],
                    "type"    => "error",
                    "redirect" => $validacion['redireccion']
                ]);
            }

            // 1) Límite del plan
            $mainModel = new mainModel();
            $planConfig = $mainModel->getPlanConfiguracionMainModel();

            if (!$borrador && isset($planConfig['facturas'])) {
                $limite = (int)$planConfig['facturas'];

                if ($limite === 0) {
                        return $responder([
                        "type"  => "error",
                        "title" => "Acceso restringido",
                        "text"  => "Su plan no incluye la creación de facturas."
                    ]);
                }

                $totalReg = (int)facturasModelo::getTotalFacturasRegistradas();

                if ($totalReg >= $limite) {
                        return $responder([
                        "type"  => "error",
                        "title" => "Límite alcanzado",
                        "text"  => "Ha excedido el límite mensual de facturas (Máximo: $limite)."
                    ]);
                }
            }

            // 2) Normalización UI: 1=contado, 0=crédito -> backend: 1/2
            $tipo_factura_input = isset($_POST['facturas_activo']) ? intval($_POST['facturas_activo']) : 1;
            $tipo_factura = ($tipo_factura_input === 1) ? 1 : 2;

            // Proforma
            $tipo_documento_input = isset($_POST['facturas_proforma']) ? intval($_POST['facturas_proforma']) : 0;
            $tipo_documento = ($tipo_documento_input === 1) ? "1" : "0";
            if ($movil && $tipo_documento === '1') $tipo_factura = 3;

            // Inventario:
            // Factura normal/credito: baja siempre.
            // Proforma: baja SOLO si config_id=4 / Activar Rebajar Inventario Proforma = 1.
            $bajarInventario = !$borrador;

            if ($tipo_documento === "1" && !$borrador) {
                $bajarInventario = $this->proformaRebajaInventario() && ($rebajarProforma ?? true);
            }

            // 3) Datos base
            $datosBasicos = $this->prepararDatosFactura($tipo_factura,$tipo_documento);
            $estado_final = $borrador ? 1 : ($movil && $tipo_documento === '1' ? 4 : $datosBasicos['estado']);

            // 4) Validación
            $valid = $this->validarDatosFormulario();

            if($valid['error']){
                return $responder($valid['notification']);
            }

            // 5) Datos comunes
            $clientes_id    = $_POST['cliente_id'];
            $colaborador_id = $_POST['colaborador_id'];
            $notas          = mainModel::cleanString($_POST['notesBill']);
            $fecha          = $_POST['fecha'];
            $fecha_dolar    = $_POST['fecha_dolar'];
            $fecha_registro = date("Y-m-d H:i:s");

            // Trazabilidad opcional de regeneración.
            // Este ID corresponde a la factura ANULADA usada como plantilla;
            // nunca sustituye facturas_id ni reutiliza su número fiscal.
            $factura_origen_regeneracion = isset($_POST['factura_origen_regeneracion'])
                ? (int)$_POST['factura_origen_regeneracion']
                : 0;
            $numero_origen_regeneracion = '';

            if ($factura_origen_regeneracion > 0) {
                $empresaOrigen = (int)$datosBasicos['empresa_id'];
                $cnOrigen = mainModel::connection();

                $stmtOrigen = $cnOrigen->prepare("
                    SELECT f.number, sf.prefijo, sf.relleno
                    FROM facturas f
                    LEFT JOIN secuencia_facturacion sf
                      ON sf.secuencia_facturacion_id = f.secuencia_facturacion_id
                    WHERE f.facturas_id = ?
                      AND f.empresa_id = ?
                      AND f.estado = 4
                    LIMIT 1
                ");

                if (!$stmtOrigen) {
                    throw new Exception('No se pudo validar la factura anulada de origen.');
                }

                $stmtOrigen->bind_param("ii", $factura_origen_regeneracion, $empresaOrigen);
                $stmtOrigen->execute();
                $resOrigen = $stmtOrigen->get_result();

                if (!$resOrigen || $resOrigen->num_rows === 0) {
                    $stmtOrigen->close();
                    throw new Exception('La factura de origen para regeneración no existe, no pertenece a la empresa o no está anulada.');
                }

                $rowOrigen = $resOrigen->fetch_assoc();
                $stmtOrigen->close();

                $numeroOrigen = (int)($rowOrigen['number'] ?? 0);
                $prefijoOrigen = trim((string)($rowOrigen['prefijo'] ?? ''));
                $rellenoOrigen = (int)($rowOrigen['relleno'] ?? 0);

                $numero_origen_regeneracion = $prefijoOrigen . (
                    $rellenoOrigen > 0
                        ? str_pad($numeroOrigen, $rellenoOrigen, '0', STR_PAD_LEFT)
                        : $numeroOrigen
                );
            }

            // Una regeneración crea un documento fiscal NUEVO.
            // No debe conservar la fecha de la factura anulada, porque la apertura
            // de caja y la emisión corresponden al día en que se genera la nueva factura.
            if ($factura_origen_regeneracion > 0) {
                $fecha = date("Y-m-d");
            }

            // Exoneración
            $exoneracion_orden         = $_POST['exoneracion_orden'] ?? null;
            $exoneracion_constancia    = $_POST['exoneracion_constancia'] ?? null;
            $exoneracion_sag           = $_POST['exoneracion_sag'] ?? null;
            $exoneracion_orden_interno = $_POST['exoneracion_orden_interno'] ?? null;

            // Un borrador pertenece a la empresa de la sesión.
            $idSolicitado = $_POST['facturas_id'] ?? 0;
            $facturas_id = filter_var($idSolicitado === '' ? 0 : $idSolicitado, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
            if ($facturas_id === false) throw new RuntimeException('Identificador de factura inválido.');
            $numeroFactura = null;

            if ($facturas_id > 0) {
                $facturaDisponible = $this->ejecutar_consulta_simple_preparada(
                    'SELECT 1 FROM facturas WHERE facturas_id=? AND empresa_id=? LIMIT 1',
                    'ii', [$facturas_id, (int)$datosBasicos['empresa_id']]
                )->num_rows;
                if (!$facturaDisponible) throw new DomainException('La factura indicada no está disponible.');
            }

            // 7) Apertura de caja
            $resultadoApertura = facturasModelo::getAperturaIDModelo([
                "colaboradores_id" => $datosBasicos['usuario'],
                "fecha"            => $fecha,
                "estado"           => 1
            ]);

            $apertura = $resultadoApertura ? $resultadoApertura->fetch_assoc() : null;

            if (!$apertura || empty($apertura['apertura_id'])) {
                return $responder([
                    "title" => "Caja no aperturada",
                    "text"  => "No se encontró una apertura de caja activa para la fecha ".date('d/m/Y', strtotime($fecha)).". Verifique la caja antes de registrar la factura.",
                    "type"  => "error"
                ]);
            }

            $apertura_id = (int)$apertura['apertura_id'];

            // 8) Tomar número
            $empresa_id   = $_SESSION['empresa_id_sd'];
            $documento_id = ($tipo_documento === "1") ? "4" : "1";

            $desdeBorrador = !$borrador && $this->requiereEmisionDesdeBorrador($facturas_id,(int)$empresa_id);
            if ($desdeBorrador && $tipo_documento !== '0') {
                throw new DomainException('Las cuentas guardadas de Restaurante se emiten como factura.');
            }
            if (!$desdeBorrador) {
                $ventaDb = $this->connection();
                $ventaDb->begin_transaction();
                $this->conexionVentaReceta = $ventaDb;
                $operacion = (string)($_POST['operacion_emision'] ?? '');
                $actor = (int)$datosBasicos['usuario'];
                if ($movil && $operacion === '' && !$facturas_id) {
                    throw new DomainException('La referencia de emisión es obligatoria.');
                }
                if ($operacion !== '') {
                    if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$operacion)) {
                        throw new DomainException('La referencia de emisión no es válida.');
                    }
                    $datosFirma = [
                        $facturas_id,$clientes_id,$tipo_factura,$tipo_documento,$fecha,$notas,
                        $_POST['productos_id'],$_POST['quantity'],$_POST['price'],$_POST['discount'] ?? [],
                        $_POST['bodega'] ?? [],$_POST['medida'] ?? [],$factura_origen_regeneracion,
                        $exoneracion_orden,$exoneracion_constancia,$exoneracion_sag,$exoneracion_orden_interno
                    ];
                    if ($borrador || $movil) array_push($datosFirma,$borrador,$bajarInventario);
                    $firma = hash('sha256',json_encode($datosFirma,JSON_THROW_ON_ERROR));
                    $ventaDb->execute_query('INSERT INTO factura_operacion_emision (empresa_id,usuario_id,operacion,firma)
                        VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE operacion=VALUES(operacion)',
                        [(int)$empresa_id,$actor,$operacion,$firma]);
                    $anterior = $ventaDb->execute_query('SELECT factura_id,firma FROM factura_operacion_emision
                        WHERE empresa_id=? AND usuario_id=? AND operacion=? FOR UPDATE',
                        [(int)$empresa_id,$actor,$operacion])->fetch_assoc();
                    if (!hash_equals($anterior['firma'],$firma)) throw new DomainException('La referencia corresponde a otra emisión.');
                    if ((int)$anterior['factura_id'] > 0) $facturas_id = (int)$anterior['factura_id'];
                }
                $yaEmitida = $facturas_id > 0 ? $ventaDb->execute_query(
                    'SELECT number,estado,importe,usuario FROM facturas WHERE facturas_id=? AND empresa_id=? FOR UPDATE',
                    [$facturas_id,(int)$empresa_id]
                )->fetch_assoc() : null;
                if ($facturas_id && !$yaEmitida) throw new DomainException('El documento no está disponible.');
                if ($borrador && $yaEmitida && (int)$yaEmitida['estado'] === 1 && (int)$yaEmitida['number'] === 0
                    && (int)($anterior['factura_id'] ?? 0) === $facturas_id) {
                    $ventaDb->commit();
                    return $responder(['type'=>'success','text'=>'El borrador ya estaba guardado.'],
                        $documento($facturas_id,(float)$yaEmitida['importe'],$tipo_factura,$tipo_documento,false,true));
                }
                if ($yaEmitida && !$borrador && (int)$yaEmitida['number'] > 0
                    && (in_array((int)$yaEmitida['estado'],[1,2,3],true) || ($movil && $tipo_documento === '1' && (int)$yaEmitida['estado'] === 4))) {
                    $total = (float)$yaEmitida['importe'];
                    $ventaDb->commit();
                    return $responder([
                        'type'=>'success','title'=>'Factura registrada','text'=>'La factura ya estaba emitida.',
                        'funcion'=>$this->armarFuncionesPostGuardado($facturas_id,$tipo_documento,$tipo_factura,$total,'')
                    ], $documento($facturas_id,$total,$tipo_factura,$tipo_documento,$bajarInventario));
                }
                if ($yaEmitida && ((int)$yaEmitida['estado'] !== 1 || (int)$yaEmitida['number'] !== 0)) {
                    throw new DomainException('La factura ya no es un borrador abierto.');
                }
                if ($borrador && $facturas_id && $this->tabla_combo_facturacion_existe_modelo('factura_restaurante_cuentas')
                    && $ventaDb->execute_query('SELECT 1 FROM factura_restaurante_cuentas WHERE factura_id=? AND empresa_id=?',
                        [$facturas_id,(int)$empresa_id])->num_rows) {
                    throw new DomainException('Edite esta cuenta desde Restaurante.');
                }
                if ($borrador && $facturas_id && $this->tabla_combo_facturacion_existe_modelo('pos_venta_receta')
                    && $ventaDb->execute_query('SELECT 1 FROM pos_venta_receta WHERE factura_id=? AND empresa_id=?',
                        [$facturas_id,(int)$empresa_id])->num_rows) {
                    throw new DomainException('Edite la receta de esta cuenta desde Restaurante.');
                }
                if ($borrador) {
                    $secuencia = self::secuenciaFiscalActiva($ventaDb,(int)$empresa_id,(int)$documento_id,true);
                    if (!$secuencia) throw new DomainException('No hay secuencia de facturación activa para este documento.');
                    $numeroFactura = ['error'=>false,'data'=>['secuencia_facturacion_id'=>$secuencia['secuencia_facturacion_id'],'numero'=>0]];
                } else {
                    $numeroFactura = $this->obtenerNumeroFactura($empresa_id,$documento_id,$ventaDb);
                }

                if($numeroFactura['error']){
                    return $responder([
                        "title" => "Error",
                        "text"  => $numeroFactura['mensaje'],
                        "type"  => "error"
                    ]);
                }
                if (!$facturas_id) {
                    $facturas_id = (int)($ventaDb->query('SELECT facturas_id FROM facturas ORDER BY facturas_id DESC LIMIT 1 FOR UPDATE')->fetch_row()[0] ?? 0) + 1;
                }
            }

            // 9) Guardar encabezado con importe provisional
            $datosFactura = [
                "facturas_id"               => $facturas_id,
                "clientes_id"               => $clientes_id,
                "secuencia_facturacion_id"  => $numeroFactura['data']['secuencia_facturacion_id'] ?? 0,
                "apertura_id"               => $apertura_id,
                "tipo_factura"              => $tipo_factura,
                "numero"                    => $numeroFactura['data']['numero'] ?? 0,
                "colaboradores_id"          => $colaborador_id,
                "importe"                   => 0,
                "notas"                     => $notas,
                "fecha"                     => $fecha,
                "estado"                    => $estado_final,
                "usuario"                   => $datosBasicos['usuario'],
                "fecha_registro"            => $fecha_registro,
                "empresa"                   => $datosBasicos['empresa_id'],
                "fecha_dolar"               => $fecha_dolar,
                "exoneracion_orden"         => $exoneracion_orden,
                "exoneracion_constancia"    => $exoneracion_constancia,
                "exoneracion_sag"           => $exoneracion_sag,
                "exoneracion_orden_interno" => $exoneracion_orden_interno
            ];

            if ($desdeBorrador) {
                $emision = $this->emitirCuentaPreparada($datosFactura,(int)($_SESSION['users_id_sd'] ?? $_SESSION['user_sd'] ?? 0));
                if (!empty($emision['repetida'])) {
                    return $responder([
                        'type'=>'success','title'=>'Factura registrada','text'=>'La factura ya estaba emitida.',
                        'funcion'=>$this->armarFuncionesPostGuardado($facturas_id,$tipo_documento,$tipo_factura,$emision['total'],'')
                    ], $documento($facturas_id,$emision['total'],$tipo_factura,$tipo_documento,$bajarInventario));
                }
                $totales = ['total_despues_isv'=>$emision['total']];
            } else {
                $okHead = facturasModelo::guardar_facturas_modelo($datosFactura,$ventaDb);

                if(!$okHead){
                    return $responder([
                        "title" => "Error",
                        "text"  => "No hemos podido procesar su solicitud",
                        "type"  => "error"
                    ]);
                }

                // 10) Detalle + totales + inventario según corresponda
                $this->conservarComboBorrador = $borrador && $tipo_documento === '0';
                $totales = $this->procesarDetalleFactura(
                    $facturas_id,
                    $clientes_id,
                    $fecha,
                    $fecha_registro,
                    $datosBasicos['empresa_id'],
                    $bajarInventario,
                    $tipo_documento
                );
                if (!$this->detallesEmisionUtilizados) throw new DomainException('La factura requiere un detalle válido.');
                $marcas = implode(',',array_fill(0,count($this->detallesEmisionUtilizados),'?'));
                $ventaDb->execute_query("DELETE FROM facturas_detalles WHERE facturas_id=? AND facturas_detalle_id NOT IN ($marcas)",
                    [$facturas_id,...$this->detallesEmisionUtilizados]);

                if ($borrador && $this->tabla_combo_facturacion_existe_modelo('pos_venta_combo')) {
                    $ventaDb->execute_query("DELETE FROM pos_venta_combo WHERE empresa_id=? AND factura_id=? AND detalle_id NOT IN ($marcas)",
                        [(int)$empresa_id,$facturas_id,...$this->detallesEmisionUtilizados]);
                }

                // 11) Actualizar importe real
                $okImporte = $ventaDb->execute_query('UPDATE facturas SET importe=? WHERE facturas_id=? AND empresa_id=?',
                    [$totales['total_despues_isv'],$facturas_id,(int)$empresa_id]);

                if(!$okImporte){
                    return $responder([
                        "title" => "Error",
                        "text"  => "Error al actualizar el importe de la factura",
                        "type"  => "error"
                    ]);
                }

                // 12) Si el documento es Proforma, registrar/actualizar también en facturas_proforma
                if ($tipo_documento === "1") {
                    $okProforma = $this->guardarFacturaProformaRelacion(
                        $facturas_id,
                        $clientes_id,
                        $numeroFactura['data']['secuencia_facturacion_id'],
                        $numeroFactura['data']['numero'],
                        $totales['total_despues_isv'],
                        $datosBasicos['usuario'],
                        $datosBasicos['empresa_id'],
                        $fecha_registro
                    );

                    if(!$okProforma){
                            return $responder([
                            "title" => "Error",
                            "text"  => "Error al registrar la proforma en facturas_proforma",
                            "type"  => "error"
                        ]);
                    }
                }

                // 13) CxC
                $estado_cuenta = 1;

                $okCxC = $borrador || ($movil && $tipo_documento === '1') || $this->guardarCuentaPorCobrar(
                    $clientes_id,
                    $facturas_id,
                    $fecha,
                    $totales['total_despues_isv'],
                    $estado_cuenta,
                    $tipo_factura,
                    $datosBasicos['usuario'],
                    $fecha_registro,
                    $datosBasicos['empresa_id'],
                    $ventaDb
                );

                if(!$okCxC){
                    return $responder([
                        "title" => "Error",
                        "text"  => "Error al registrar la cuenta por cobrar",
                        "type"  => "error"
                    ]);
                }
                if ($operacion !== '') {
                    $ventaDb->execute_query('UPDATE factura_operacion_emision SET factura_id=?
                        WHERE empresa_id=? AND usuario_id=? AND operacion=?',
                        [$facturas_id,(int)$empresa_id,$actor,$operacion]);
                }
                $ventaDb->commit();
                $ventaDb->close();
                $ventaDb = null;
                $this->conexionVentaReceta = null;
                if ($borrador) {
                    return $responder([
                        'type'=>'success','title'=>'Registro almacenado','text'=>'Factura en borrador registrada.',
                        'form'=>'invoice-form',
                        'funcion'=>'limpiarTablaFactura();getCajero();getConsumidorFinal();validarAperturaCajaUsuario();cleanFooterValueBill();resetRow();'
                    ], $documento($facturas_id,(float)$totales['total_despues_isv'],$tipo_factura,$tipo_documento,false,true));
                }
                foreach ($this->preciosPendientesEmision as $precio) {
                    try {
                        $this->registrarCambioPrecio(...$precio);
                    } catch (Throwable $error) {
                        error_log('IZZY: no se pudo registrar la referencia de precio de la factura '.$facturas_id);
                    }
                }
            }

            // 13) Historial
            $cliente = mainModel::consultar_tabla(
                'clientes',
                ['nombre','rtn'],
                "clientes_id = {$clientes_id}"
            )[0];

            $tipoTxt = ($tipo_factura == 1) ? 'contado' : 'crédito';

            if ($tipo_documento === "1") {
                $tipoTxt = $bajarInventario ? 'proforma con rebaja de inventario' : 'proforma sin rebaja de inventario';
            }

            $this->guardarHistorialFactura(
                'Facturas',
                'Registro',
                "Se registró la factura al {$tipoTxt} para el cliente {$cliente['nombre']} con el RTN {$cliente['rtn']}"
            );

            // Si esta factura nació de una factura anulada, dejar relación explícita
            // en el historial. La factura original permanece intacta y anulada.
            if ($factura_origen_regeneracion > 0) {
                $prefijoNuevo = trim((string)($numeroFactura['data']['prefijo'] ?? ''));
                $rellenoNuevo = (int)($numeroFactura['data']['relleno'] ?? 0);
                $numeroNuevo = (int)($numeroFactura['data']['numero'] ?? 0);
                $numero_nueva_regenerada = $prefijoNuevo . (
                    $rellenoNuevo > 0
                        ? str_pad($numeroNuevo, $rellenoNuevo, '0', STR_PAD_LEFT)
                        : $numeroNuevo
                );

                $this->guardarHistorialFactura(
                    'Facturación',
                    'Regeneración',
                    "Se emitió la factura {$numero_nueva_regenerada} (ID {$facturas_id}) a partir de la factura anulada {$numero_origen_regeneracion} (ID {$factura_origen_regeneracion})."
                );
            }

            if ($movil) {
                return $responder(['type'=>'success','text'=>'La factura se registró correctamente.'],
                    $documento($facturas_id,(float)$totales['total_despues_isv'],$tipo_factura,$tipo_documento,$bajarInventario));
            }

            // 14) Pagos múltiples
            $funcion_pagos = "";

            if(isset($_POST['total_pagado'])) {
                $funcion_pagos = $this->procesarPagosMultiples($facturas_id, $_POST['total_pagado']);
            }

            // 15) Cadena JS de salida
            $cliente_nombre_pago = $cliente['nombre'];

            if (!empty($cliente['rtn'])) {
                $cliente_nombre_pago .= " - " . $cliente['rtn'];
            }

            $funcion = $this->armarFuncionesPostGuardado(
                $facturas_id,
                $tipo_documento,
                $tipo_factura,
                $totales['total_despues_isv'],
                $cliente_nombre_pago,
                $funcion_pagos
            );

            return $responder([
                "type"    => "success",
                "title"   => "Registro almacenado",
                "text"    => "El registro se ha almacenado correctamente",
                "form"    => "invoice-form",
                "funcion" => $funcion
            ]);

        } catch (Throwable $e) {
            error_log("Error en agregar_facturas_controlador: ".$e->getMessage());

            return $responder([
                "title" => "Error",
                "text"  => $movil && !($e instanceof DomainException)
                    ? "No se pudo procesar la factura." : "Ocurrió un error al procesar la factura: ".$e->getMessage(),
                "type"  => "error"
            ]);
        } finally {
            if ($ventaDb) {
                $ventaDb->rollback();
                $ventaDb->close();
            }
            $this->conexionVentaReceta = null;
            $this->detalleVentaInventario = 0;
            $this->detallesEmisionUtilizados = [];
            $this->preciosPendientesEmision = [];
            $this->conservarComboBorrador = false;
        }
    }

    public function agregar_facturas_open_controlador(): string {
        return $this->agregar_facturas_controlador(false,true);
    }

    /* ===========================
     * CANCELAR FACTURA
     * =========================== */
    public function cancelar_facturas_controlador() {
        $facturas_id = $_POST['facturas_id'];

        $factura = mainModel::consultar_tabla(
            'facturas',
            ['number'],
            "facturas_id = {$facturas_id}"
        );

        $number = $factura[0]['number'] ?? null;

        $ok = facturasModelo::cancelar_facturas_modelo($facturas_id);

        if($ok){
            $this->guardarHistorialFactura(
                'Facturas',
                'Cancelar',
                "Se canceló la factura {$number}"
            );

            return mainModel::showNotification([
                "type"    => "success",
                "title"   => "Registro eliminado",
                "text"    => "El registro se ha eliminado correctamente",
                "funcion" => ""
            ]);
        }

        return mainModel::showNotification([
            "title" => "Error",
            "text"  => "No hemos podido procesar su solicitud",
            "type"  => "error"
        ]);
    }

    /* =========================================================
     * COMENTARIO DE FACTURA - CONSULTA / EDICIÓN AUTORIZADA
     * ========================================================= */
    public function comentario_factura_controlador() {
        $facturas_id = isset($_POST['facturas_id']) ? (int)$_POST['facturas_id'] : 0;
        $empresa_id = isset($_SESSION['empresa_id_sd']) ? (int)$_SESSION['empresa_id_sd'] : 0;

        if ($facturas_id <= 0 || $empresa_id <= 0) {
            return ['ok'=>false, 'mensaje'=>'No se pudo identificar la factura o la empresa activa.'];
        }

        $row = facturasModelo::obtener_comentario_factura_modelo($facturas_id, $empresa_id);
        if (!$row) return ['ok'=>false, 'mensaje'=>'No se encontró la factura seleccionada.'];

        return [
            'ok'=>true,
            'facturas_id'=>(int)$row['facturas_id'],
            'numero'=>$row['number'],
            'comentario_actual'=>(string)($row['notas'] ?? ''),
            'clientes_id'=>(int)($row['clientes_id'] ?? 0),
            'cliente'=>(string)($row['cliente'] ?? ''),
            'rtn'=>(string)($row['rtn'] ?? '')
        ];
    }

    public function actualizar_comentario_factura_controlador() {
        $facturas_id = isset($_POST['facturas_id']) ? (int)$_POST['facturas_id'] : 0;
        $empresa_id = isset($_SESSION['empresa_id_sd']) ? (int)$_SESSION['empresa_id_sd'] : 0;
        $usuario_id = isset($_SESSION['colaborador_id_sd']) ? (int)$_SESSION['colaborador_id_sd'] : 0;
        $comentario_nuevo = isset($_POST['comentario_nuevo']) ? trim((string)$_POST['comentario_nuevo']) : '';
        $motivo = isset($_POST['motivo']) ? trim((string)$_POST['motivo']) : '';

        if ($facturas_id <= 0 || $empresa_id <= 0 || $usuario_id <= 0) {
            return ['ok'=>false, 'mensaje'=>'Sesión o factura no válida.'];
        }
        if ($comentario_nuevo === '') return ['ok'=>false, 'mensaje'=>'Debe escribir el nuevo comentario.'];
        if (mb_strlen($comentario_nuevo, 'UTF-8') > 2000) return ['ok'=>false, 'mensaje'=>'El comentario no puede superar 2000 caracteres.'];
        if ($motivo === '') return ['ok'=>false, 'mensaje'=>'Debe indicar el motivo del cambio.'];
        if (mb_strlen($motivo, 'UTF-8') > 500) return ['ok'=>false, 'mensaje'=>'El motivo no puede superar 500 caracteres.'];

        $resultado = facturasModelo::actualizar_comentario_factura_modelo([
            'facturas_id'=>$facturas_id,
            'empresa_id'=>$empresa_id,
            'usuario_id'=>$usuario_id,
            'comentario_nuevo'=>$comentario_nuevo,
            'motivo'=>$motivo,
            'fecha_registro'=>date('Y-m-d H:i:s')
        ]);

        if (!empty($resultado['ok'])) {
            $numero = $resultado['numero'] ?? $facturas_id;
            $this->guardarHistorialFactura('Facturas', 'Editar comentario', "Se modificó con autorización administrativa el comentario de la factura {$numero}");
            return ['ok'=>true, 'mensaje'=>'Comentario actualizado y registrado en auditoría.'];
        }

        return ['ok'=>false, 'mensaje'=>$resultado['mensaje'] ?? 'No se pudo actualizar el comentario.'];
    }

    public function actualizar_cliente_factura_controlador() {
        $facturas_id=isset($_POST['facturas_id'])?(int)$_POST['facturas_id']:0;
        $empresa_id=isset($_SESSION['empresa_id_sd'])?(int)$_SESSION['empresa_id_sd']:0;
        $usuario_id=isset($_SESSION['colaborador_id_sd'])?(int)$_SESSION['colaborador_id_sd']:0;
        $nuevo=isset($_POST['clientes_id_nuevo'])?(int)$_POST['clientes_id_nuevo']:0;
        $motivo=isset($_POST['motivo'])?trim((string)$_POST['motivo']):'';
        if($facturas_id<=0||$empresa_id<=0||$usuario_id<=0) return ['ok'=>false,'mensaje'=>'Sesión o factura no válida.'];
        if($nuevo<=0) return ['ok'=>false,'mensaje'=>'Debe seleccionar el nuevo cliente.'];
        if($motivo==='') return ['ok'=>false,'mensaje'=>'Debe indicar el motivo del cambio.'];
        if(mb_strlen($motivo,'UTF-8')>500) return ['ok'=>false,'mensaje'=>'El motivo no puede superar 500 caracteres.'];
        $r=facturasModelo::actualizar_cliente_factura_modelo(['facturas_id'=>$facturas_id,'empresa_id'=>$empresa_id,'usuario_id'=>$usuario_id,'clientes_id_nuevo'=>$nuevo,'motivo'=>$motivo,'fecha_registro'=>date('Y-m-d H:i:s')]);
        if(!empty($r['ok'])){$this->guardarHistorialFactura('Facturas','Cambiar cliente','Se corrigió con autorización administrativa el cliente de la factura '.($r['numero']??$facturas_id));return ['ok'=>true,'mensaje'=>'Cliente actualizado y registrado en auditoría.'];}
        return ['ok'=>false,'mensaje'=>$r['mensaje']??'No se pudo actualizar el cliente.'];
    }

}
