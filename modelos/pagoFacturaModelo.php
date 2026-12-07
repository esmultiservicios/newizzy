<?php
//pagoFacturaModelo.php
if ($peticionAjax) {
    require_once "../core/mainModel.php";
} else {
    require_once "./core/mainModel.php";
}

class pagoFacturaModelo extends mainModel {
    private ?mysqli $transaccionPago = null;

    private function conexionPago(): mysqli
    {
        return $this->transaccionPago ?? mainModel::staticConnection();
    }

    private function siguienteIdPago(string $campo, string $tabla): int
    {
        $fila = $this->conexionPago()->query(
            "SELECT $campo FROM $tabla ORDER BY $campo DESC LIMIT 1 FOR UPDATE"
        )->fetch_row();
        return (int)($fila[0] ?? 0) + 1;
    }

    protected function facturaPerteneceAEmpresa(mysqli $conexion, int $factura, int $empresa, bool $bloquear = false): bool
    {
        $sql = 'SELECT facturas_id FROM facturas WHERE facturas_id=? AND empresa_id=?';
        $stmt = $conexion->prepare($sql . ($bloquear ? ' FOR UPDATE' : ''));
        $stmt->bind_param('ii', $factura, $empresa);
        $stmt->execute();
        $existe = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();
        return $existe;
    }


    /* ==========================================================
       CRUD PAGO / DETALLE PAGO
       ========================================================== */

    protected function agregar_pago_factura_modelo($datos) {
        $id = $this->siguienteIdPago('pagos_id', 'pagos');
        $stmt = $this->conexionPago()->prepare(
            'INSERT INTO pagos (pagos_id, facturas_id, tipo_pago, fecha, importe, efectivo, cambio, tarjeta,
                usuario, estado, empresa_id, fecha_registro, contabilizado, referencia_ingreso_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NULL)'
        );
        $valores = [$id, $datos['facturas_id'], $datos['tipo_pago_id'], $datos['fecha'], $datos['importe'],
            $datos['efectivo'], $datos['cambio'], $datos['tarjeta'] ?? 0, $datos['usuario'], $datos['estado'],
            $datos['empresa'], $datos['fecha_registro']];
        $stmt->bind_param('iiisddddiiis', ...$valores);
        if (!$stmt->execute()) {
            throw new RuntimeException('No se pudo registrar el pago.');
        }
        $stmt->close();
        return $id;
    }

    protected function agregar_pago_detalles_factura_modelo($datos) {
        $id = $this->siguienteIdPago('pagos_detalles_id', 'pagos_detalles');
        $stmt = $this->conexionPago()->prepare(
            'INSERT INTO pagos_detalles (pagos_detalles_id, pagos_id, tipo_pago_id, banco_id, efectivo,
                descripcion1, descripcion2, descripcion3) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $valores = [$id, $datos['pagos_id'], $datos['tipo_pago_id'], $datos['banco_id'], $datos['efectivo'],
            $datos['descripcion1'], $datos['descripcion2'], $datos['descripcion3']];
        $stmt->bind_param('iiiidsss', ...$valores);
        if (!$stmt->execute()) {
            throw new RuntimeException('No se pudo registrar el detalle del pago.');
        }
        $stmt->close();
        return true;
    }

    protected function marcar_pago_contabilizado($pagos_id, $ingresos_id){
        $update = "UPDATE pagos
            SET contabilizado = 1, referencia_ingreso_id = '$ingresos_id'
            WHERE pagos_id = '$pagos_id'";
        $ok = $this->conexionPago()->query($update);
        if (!$ok) throw new Exception("Error al marcar pago contabilizado: ".$this->conexionPago()->error);
        return true;
    }

    protected function cancelar_pago_modelo($pagos_id) {
        $update = "UPDATE pagos SET estado = 2 WHERE pagos_id = '$pagos_id'";
        $ok = $this->conexionPago()->query($update);
        if (!$ok) throw new Exception("Error al cancelar pago: ".$this->conexionPago()->error);
        return true;
    }

    protected function valid_pagos_factura($facturas_id) {
        $query = "SELECT pagos_id FROM pagos WHERE facturas_id = '$facturas_id' AND estado = 1";
        $rs = $this->conexionPago()->query($query);
        if ($rs === false) throw new Exception("Error en valid_pagos_factura: ".$this->conexionPago()->error);
        return $rs;
    }

    protected function consulta_cuenta_pago_modelo($tipo_pago_id) {
        $query = "SELECT cuentas_id FROM tipo_pago WHERE tipo_pago_id = '$tipo_pago_id'";
        $rs = $this->conexionPago()->query($query);
        if ($rs === false) throw new Exception("Error en consulta_cuenta_pago_modelo: ".$this->conexionPago()->error);
        return $rs;
    }

    protected function consultar_factura_cuentas_por_cobrar($facturas_id) {
        $query = "SELECT cobrar_clientes_id, facturas_id, clientes_id,
                         DATE(fecha) AS fecha,
                         ROUND(saldo,2) AS saldo,
                         estado, tipo_factura, usuario, empresa_id, fecha_registro
                  FROM cobrar_clientes
                  WHERE facturas_id = '$facturas_id'";
        $rs = $this->conexionPago()->query($query);
        if ($rs === false) throw new Exception("Error en consultar_factura_cuentas_por_cobrar: ".$this->conexionPago()->error);
        return $rs;
    }    

    protected function update_status_factura_cuentas_por_cobrar($facturas_id, $estado = 2, $importe = '') {
        if ($importe !== '' || $importe == 0) {
            // fuerza 2 decimales exactos en BD
            $importe = ', saldo = '.sprintf('%.2f', round((float)$importe + 1e-9, 2));
        }
        $update = "UPDATE cobrar_clientes SET estado = '$estado' $importe WHERE facturas_id = '$facturas_id'";
        $ok = $this->conexionPago()->query($update);
        if (!$ok) throw new Exception("Error en update_status_factura_cuentas_por_cobrar: ".$this->conexionPago()->error);
        return true;
    }    

    protected function update_status_factura($facturas_id) {
        $update = "UPDATE facturas SET estado = 2 WHERE facturas_id = '$facturas_id'";
        $ok = $this->conexionPago()->query($update);
        if (!$ok) throw new Exception("Error en update_status_factura: ".$this->conexionPago()->error);
        return true;
    }

    protected function es_factura_proforma($facturas_id) {
        $facturas_id = (int)$facturas_id;
        $query = "SELECT sf.documento_id
                  FROM facturas f
                  JOIN secuencia_facturacion sf ON f.secuencia_facturacion_id = sf.secuencia_facturacion_id
                  WHERE f.facturas_id = '$facturas_id'
                  LIMIT 1";
        $rs = $this->conexionPago()->query($query);
        if ($rs === false) throw new Exception("Error en es_factura_proforma: ".$this->conexionPago()->error);

        if ($rs->num_rows > 0) {
            $d = $rs->fetch_assoc();
            return intval($d['documento_id']) === 4; // 4 = proforma
        }
        return false;
    }

    /* ==========================================================
       PROFORMAS: SOLO ACTUALIZAR ESTADO DESDE PAGOS
       ----------------------------------------------------------
       Regla final:
       - Pagos NO crea registros en facturas_proforma.
       - Pagos NO elimina registros de facturas_proforma.
       - El histórico/identificador se crea únicamente al guardar la proforma
         desde facturación.
       - Si existe el registro en facturas_proforma y la proforma se paga,
         solo se actualiza estado = 1.
       - Si no existe el histórico, pagos no lo inventa; solo continúa para
         no bloquear el cobro. Ese caso debe corregirse en facturación.
       ========================================================== */
    protected function actualizar_estado_facturas_proforma_pago($facturas_id, $estado = 1) {
        $conexion = $this->conexionPago();
        $facturas_id = (int)$facturas_id;
        $estado = (int)$estado;

        if ($facturas_id <= 0) {
            return false;
        }

        if (!$this->es_factura_proforma($facturas_id)) {
            return true;
        }

        $stmtCheck = $conexion->prepare("SELECT facturas_proforma_id FROM facturas_proforma WHERE facturas_id = ? LIMIT 1");
        if (!$stmtCheck) {
            throw new Exception("Error preparando validación de facturas_proforma: " . $conexion->error);
        }

        $stmtCheck->bind_param("i", $facturas_id);
        if (!$stmtCheck->execute()) {
            $error = $stmtCheck->error;
            $stmtCheck->close();
            throw new Exception("Error validando facturas_proforma: " . $error);
        }

        $rsCheck = $stmtCheck->get_result();
        $existe = ($rsCheck && $rsCheck->num_rows > 0);
        $stmtCheck->close();

        if (!$existe) {
            error_log("Pago registrado en proforma sin histórico facturas_proforma. facturas_id={$facturas_id}. Pagos no crea el histórico; revisar guardado de facturación.");
            return true;
        }

        $stmt = $conexion->prepare("UPDATE facturas_proforma SET estado = ? WHERE facturas_id = ?");
        if (!$stmt) {
            throw new Exception("Error preparando actualización de facturas_proforma: " . $conexion->error);
        }

        $stmt->bind_param("ii", $estado, $facturas_id);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new Exception("Error actualizando estado de proforma por pago: " . $error);
        }

        $stmt->close();
        return true;
    }

    /* ==========================================================
       NUMERACIÓN (ROBUSTA)
       ========================================================== */
    /**
     * Genera/recupera número de factura (con soporte a reuso de fallidas).
     * - Si $conexion es null, el método controla su propia transacción.
     * - Si se pasa $conexion, NO abre/commit/rollback aquí (lo maneja el llamador).
     */
    protected function numeroFacturaYaExiste($empresa_id, $documento_id, $numero, $conexion = null) {
        $empresa_id = (int)$empresa_id;
        $documento_id = (int)$documento_id;
        $numero = (int)$numero;

        if ($empresa_id <= 0 || $documento_id <= 0 || $numero <= 0) {
            return false;
        }

        $cn = $conexion ?: $this->conexionPago();

        if (!$cn) {
            return false;
        }

        $sql = "SELECT f.facturas_id
                FROM facturas f
                INNER JOIN secuencia_facturacion sf
                    ON sf.secuencia_facturacion_id = f.secuencia_facturacion_id
                WHERE f.empresa_id = ?
                  AND sf.documento_id = ?
                  AND f.number = ?
                LIMIT 1";

        $stmt = $cn->prepare($sql);

        if (!$stmt) {
            error_log("Error preparando validación de número usado en pago: " . $cn->error);
            return false;
        }

        $stmt->bind_param("iii", $empresa_id, $documento_id, $numero);
        $stmt->execute();
        $result = $stmt->get_result();

        $existe = ($result && $result->num_rows > 0);

        $stmt->close();

        return $existe;
    }

    protected function obtenerNumeroFactura($empresa_id, $documento_id, $conexion = null) {
        $conexionLocal = false;

        try {
            $empresa_id = (int)$empresa_id;
            $documento_id = (int)$documento_id;

            if($conexion === null) {
                $conexion = $this->conexionPago();
                $conexionLocal = true;
                $conexion->begin_transaction();
            }

            if (!$conexion) {
                return ['error' => true, 'mensaje' => 'No se pudo conectar a la base de datos'];
            }

            $sqlSecuencia = "SELECT secuencia_facturacion_id, prefijo, siguiente, rango_final, incremento, relleno
                             FROM secuencia_facturacion
                             WHERE empresa_id = ?
                               AND documento_id = ?
                               AND activo = 1
                             LIMIT 1
                             FOR UPDATE";

            $stmtSecuencia = $conexion->prepare($sqlSecuencia);

            if (!$stmtSecuencia) {
                if($conexionLocal) $conexion->rollback();
                return ['error' => true, 'mensaje' => 'Error preparando consulta de secuencia: '.$conexion->error];
            }

            $stmtSecuencia->bind_param("ii", $empresa_id, $documento_id);
            $stmtSecuencia->execute();
            $resultSecuencia = $stmtSecuencia->get_result();

            if(!$resultSecuencia || $resultSecuencia->num_rows === 0){
                $stmtSecuencia->close();

                if($conexionLocal) $conexion->rollback();

                return ['error'=>true,'mensaje'=>'No se encontró secuencia activa para esta empresa y documento'];
            }

            $sec = $resultSecuencia->fetch_assoc();
            $stmtSecuencia->close();

            $incremento = (int)$sec['incremento'];
            if ($incremento <= 0) {
                $incremento = 1;
            }

            $sqlFallidos = "SELECT numero
                            FROM secuencia_factura_fallida
                            WHERE empresa_id = ?
                              AND documento_id = ?
                            ORDER BY numero ASC
                            FOR UPDATE";

            $stmtFallidos = $conexion->prepare($sqlFallidos);

            if (!$stmtFallidos) {
                if($conexionLocal) $conexion->rollback();
                return ['error' => true, 'mensaje' => 'Error preparando consulta de secuencias fallidas: '.$conexion->error];
            }

            $stmtFallidos->bind_param("ii", $empresa_id, $documento_id);
            $stmtFallidos->execute();
            $resultFallidos = $stmtFallidos->get_result();

            if ($resultFallidos && $resultFallidos->num_rows > 0) {
                while ($rowFallido = $resultFallidos->fetch_assoc()) {
                    $numeroFallido = (int)$rowFallido['numero'];

                    if ($numeroFallido <= 0) {
                        continue;
                    }

                    $stmtDeleteFallido = $conexion->prepare("DELETE FROM secuencia_factura_fallida WHERE empresa_id = ? AND documento_id = ? AND numero = ?");

                    if (!$stmtDeleteFallido) {
                        $stmtFallidos->close();
                        if($conexionLocal) $conexion->rollback();
                        return ['error' => true, 'mensaje' => 'Error preparando limpieza de secuencia fallida: '.$conexion->error];
                    }

                    $stmtDeleteFallido->bind_param("iii", $empresa_id, $documento_id, $numeroFallido);

                    if ($this->numeroFacturaYaExiste($empresa_id, $documento_id, $numeroFallido, $conexion)) {
                        $stmtDeleteFallido->execute();
                        $stmtDeleteFallido->close();
                        continue;
                    }

                    $stmtDeleteFallido->execute();
                    $stmtDeleteFallido->close();
                    $stmtFallidos->close();

                    if($conexionLocal) $conexion->commit();

                    return [
                        'error'=>false,
                        'data'=>[
                            'secuencia_facturacion_id'=>$sec['secuencia_facturacion_id'],
                            'numero'=>$numeroFallido,
                            'prefijo'=>$sec['prefijo'] ?? '',
                            'relleno'=>$sec['relleno'] ?? ''
                        ]
                    ];
                }
            }

            $stmtFallidos->close();

            $numeroUsar = (int)$sec['siguiente'];
            $rangoFinal = (int)$sec['rango_final'];

            while ($numeroUsar <= $rangoFinal && $this->numeroFacturaYaExiste($empresa_id, $documento_id, $numeroUsar, $conexion)) {
                $numeroUsar += $incremento;
            }

            if($numeroUsar > $rangoFinal){
                if($conexionLocal) $conexion->rollback();

                return ['error'=>true,'mensaje'=>'Se ha alcanzado el límite del rango de numeración'];
            }

            $nuevoSiguiente = $numeroUsar + $incremento;

            $stmtUpdate = $conexion->prepare("UPDATE secuencia_facturacion SET siguiente = ? WHERE secuencia_facturacion_id = ?");

            if (!$stmtUpdate) {
                if($conexionLocal) $conexion->rollback();
                return ['error'=>true,'mensaje'=>'Error preparando actualización de secuencia: '.$conexion->error];
            }

            $stmtUpdate->bind_param("ii", $nuevoSiguiente, $sec['secuencia_facturacion_id']);

            if(!$stmtUpdate->execute()){
                $error = $stmtUpdate->error;
                $stmtUpdate->close();

                if($conexionLocal) $conexion->rollback();

                return ['error'=>true,'mensaje'=>'Error al actualizar secuencia: '.$error];
            }

            $stmtUpdate->close();

            if($conexionLocal) $conexion->commit();

            return [
                'error'=>false,
                'data'=>[
                    'secuencia_facturacion_id'=>$sec['secuencia_facturacion_id'],
                    'numero'=>$numeroUsar,
                    'prefijo'=>$sec['prefijo'] ?? '',
                    'relleno'=>$sec['relleno'] ?? ''
                ]
            ];
        } catch (Throwable $e) {
            if($conexionLocal && isset($conexion)) {
                $conexion->rollback();
            }

            error_log("Error en obtenerNumeroFactura pago: ".$e->getMessage());

            return ['error'=>true, 'mensaje'=>'Error al generar número de factura: '.$e->getMessage()];
        }
    }

    protected function tablaExiste($tabla, $conexion = null) {
        $conexion = $conexion ?: $this->conexionPago();
        $tabla = $conexion->real_escape_string($tabla);
        $rs = $conexion->query("SHOW TABLES LIKE '$tabla'");
        return ($rs && $rs->num_rows > 0);
    }

    protected function columnaExiste($tabla, $columna, $conexion = null) {
        $conexion = $conexion ?: $this->conexionPago();
        $tabla = $conexion->real_escape_string($tabla);
        $columna = $conexion->real_escape_string($columna);
        $rs = $conexion->query("SHOW COLUMNS FROM `$tabla` LIKE '$columna'");
        return ($rs && $rs->num_rows > 0);
    }

    /**
     * Configuración para convertir una proforma pagada en factura normal.
     * Tabla config: activar = 1 (Sí), activar = 2 (No).
     * Si el registro no existe, conserva el comportamiento actual: no convertir.
     */
    protected function convertir_proforma_pagada_activo($conexion = null) {
        $conexion = $conexion ?: $this->conexionPago();

        $stmt = $conexion->prepare("SELECT activar FROM config WHERE config_id = 7 LIMIT 1");
        if (!$stmt) {
            throw new Exception("Error al consultar la configuración de conversión de proforma: " . $conexion->error);
        }

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new Exception("Error al validar la configuración de conversión de proforma: " . $error);
        }

        $resultado = $stmt->get_result();
        $activo = false;

        if ($resultado && $resultado->num_rows > 0) {
            $fila = $resultado->fetch_assoc();
            $activo = ((int)$fila['activar'] === 1);
        }

        $stmt->close();
        return $activo;
    }

    /**
     * Suma totales de la factura desde el detalle.
     * Soporta IZZY antiguo/nuevo:
     * - facturas_detalles con isv_valor + isv_valor1
     * - facturas_detalle con solo isv_valor
     */
    protected function obtener_totales_factura($facturas_id) {
        $conexion = $this->conexionPago();
        $facturas_id = (int)$facturas_id;

        if ($facturas_id <= 0) {
            return ['subtotal'=>0.00, 'descuento'=>0.00, 'impuesto'=>0.00, 'total'=>0.00];
        }

        $tablaDetalle = 'facturas_detalles';
        if (!$this->tablaExiste($tablaDetalle, $conexion)) {
            if ($this->tablaExiste('facturas_detalle', $conexion)) {
                $tablaDetalle = 'facturas_detalle';
            } else {
                throw new Exception("No se encontró la tabla de detalle de factura");
            }
        }

        $isvExtra = $this->columnaExiste($tablaDetalle, 'isv_valor1', $conexion) ? " + IFNULL(fd.isv_valor1,0)" : "";

        $q = "SELECT 
                ROUND(IFNULL(SUM(IFNULL(fd.cantidad,0) * IFNULL(fd.precio,0)),0), 2) AS subtotal,
                ROUND(IFNULL(SUM(IFNULL(fd.descuento,0)),0), 2) AS descuento,
                ROUND(IFNULL(SUM(IFNULL(fd.isv_valor,0)$isvExtra),0), 2) AS impuesto
              FROM `$tablaDetalle` fd
              WHERE fd.facturas_id = '$facturas_id'";

        $rs = $conexion->query($q);
        if ($rs === false) throw new Exception("Error al obtener totales de la factura: ".$conexion->error);

        $sub = 0.00; $desc = 0.00; $imp = 0.00;
        if ($rs->num_rows > 0) {
            $row = $rs->fetch_assoc();
            $sub  = round((float)$row['subtotal'] + 1e-9, 2);
            $desc = round((float)$row['descuento'] + 1e-9, 2);
            $imp  = round((float)$row['impuesto'] + 1e-9, 2);
        }
        $total = round($sub + $imp - $desc + 1e-9, 2);

        return ['subtotal'=>$sub, 'descuento'=>$desc, 'impuesto'=>$imp, 'total'=>$total];
    }

    /* ==========================================================
       CONVERSIÓN: PROFORMA → FACTURA NORMAL
       ========================================================== */
    protected function convertir_proforma_a_factura($facturas_id, $conexion) {
        $facturas_id = (int)$facturas_id;

        if ($facturas_id <= 0) {
            throw new Exception("El ID de la proforma no es válido");
        }

        /*
         * Bloquea la factura antes de revisar el documento.
         * Esto evita que dos pagos simultáneos consuman dos números normales.
         */
        $stmtFactura = $conexion->prepare(
            "SELECT f.empresa_id, sf.documento_id
             FROM facturas f
             INNER JOIN secuencia_facturacion sf
                ON sf.secuencia_facturacion_id = f.secuencia_facturacion_id
             WHERE f.facturas_id = ?
             LIMIT 1
             FOR UPDATE"
        );

        if (!$stmtFactura) {
            throw new Exception("Error al preparar la conversión de proforma: " . $conexion->error);
        }

        $stmtFactura->bind_param("i", $facturas_id);

        if (!$stmtFactura->execute()) {
            $error = $stmtFactura->error;
            $stmtFactura->close();
            throw new Exception("Error al consultar la proforma: " . $error);
        }

        $resultadoFactura = $stmtFactura->get_result();

        if (!$resultadoFactura || $resultadoFactura->num_rows === 0) {
            $stmtFactura->close();
            throw new Exception("No se encontró la factura proforma");
        }

        $factura = $resultadoFactura->fetch_assoc();
        $stmtFactura->close();

        // Ya fue convertida por otro proceso: no consumir otra secuencia.
        if ((int)$factura['documento_id'] !== 4) {
            return [
                'success' => true,
                'convertida' => false,
                'numero_factura' => 0,
                'secuencia_facturacion_id' => 0,
                'factura_formateada' => ''
            ];
        }

        // Documento 1 = factura normal. Usa la misma lógica robusta de Facturas.
        $numeroFactura = $this->obtenerNumeroFactura((int)$factura['empresa_id'], 1, $conexion);

        if (!empty($numeroFactura['error'])) {
            throw new Exception($numeroFactura['mensaje']);
        }

        $secuenciaId = (int)$numeroFactura['data']['secuencia_facturacion_id'];
        $numero = (int)$numeroFactura['data']['numero'];
        $prefijo = isset($numeroFactura['data']['prefijo']) ? (string)$numeroFactura['data']['prefijo'] : '';
        $relleno = isset($numeroFactura['data']['relleno']) ? (int)$numeroFactura['data']['relleno'] : 8;

        $stmtActualizar = $conexion->prepare(
            "UPDATE facturas
             SET secuencia_facturacion_id = ?,
                 number = ?,
                 estado = 2
             WHERE facturas_id = ?"
        );

        if (!$stmtActualizar) {
            throw new Exception("Error al preparar la actualización de la factura: " . $conexion->error);
        }

        $stmtActualizar->bind_param("iii", $secuenciaId, $numero, $facturas_id);

        if (!$stmtActualizar->execute()) {
            $error = $stmtActualizar->error;
            $stmtActualizar->close();
            throw new Exception("Error al convertir la proforma en factura: " . $error);
        }

        $stmtActualizar->close();

        // Conserva el registro histórico de la proforma y lo marca como completado.
        $stmtProforma = $conexion->prepare("UPDATE facturas_proforma SET estado = 1 WHERE facturas_id = ?");
        if (!$stmtProforma) {
            throw new Exception("Error al preparar la actualización del histórico de proforma: " . $conexion->error);
        }

        $stmtProforma->bind_param("i", $facturas_id);

        if (!$stmtProforma->execute()) {
            $error = $stmtProforma->error;
            $stmtProforma->close();
            throw new Exception("Error al actualizar el histórico de la proforma: " . $error);
        }

        $stmtProforma->close();

        return [
            'success' => true,
            'convertida' => true,
            'numero_factura' => $numero,
            'secuencia_facturacion_id' => $secuenciaId,
            'factura_formateada' => $prefijo . str_pad((string)$numero, $relleno, '0', STR_PAD_LEFT)
        ];
    }

    /* ==========================================================
       ENTRADA PRINCIPAL
       ========================================================== */

    protected function agregar_pago_factura_base($datos) {
        $conexion = mainModel::staticConnection();
        $conexion->begin_transaction();
    
        $this->transaccionPago = $conexion;
        try {
            if (!$this->facturaPerteneceAEmpresa($conexion, (int)$datos['facturas_id'], (int)$datos['empresa'], true)) {
                throw new DomainException('No se encontró la factura.');
            }
            $esProforma = $this->es_factura_proforma($datos['facturas_id']);
    
            /* -----------------------------------------------------------
             * Normalizar flags que vienen del front
             * ----------------------------------------------------------- */
            $tipoFactura   = isset($datos['tipo_factura']) ? intval($datos['tipo_factura']) : 1;
            $multipleFlag  = 0;
            if (isset($datos['flag_multiple'])) {
                $multipleFlag = intval($datos['flag_multiple']);
            } elseif (isset($_POST['multiple_pago'])) {
                $multipleFlag = intval($_POST['multiple_pago']);
            }
    
            // Si el usuario habilitó PAGOS MÚLTIPLES pero por error vino tipo_factura=1,
            // lo forzamos a crédito/abono (2) para permitir abonos adicionales.
            if ($multipleFlag === 1 && $tipoFactura === 1) {
                $tipoFactura = 2;
                $datos['tipo_factura'] = 2; // reflejar el cambio aguas abajo
            }
    
            /* -----------------------------------------------------------
             * Regla anti-doble pago de contado:
             * ----------------------------------------------------------- */
            $rsExist = $this->valid_pagos_factura($datos['facturas_id']);
            if ($tipoFactura === 1 && $rsExist->num_rows > 0) {
                throw new Exception("Ya existe un pago para esta factura. Habilite pagos múltiples si desea agregar otro pago.");
            }
    
            if (!empty($datos['medios'])) {
                $cuenta = $this->consultar_factura_cuentas_por_cobrar($datos['facturas_id'])->fetch_assoc();
                if (!$cuenta || (int)$cuenta['estado'] !== 1 || (int)$cuenta['tipo_factura'] !== 1
                    || (int)round((float)$cuenta['saldo'] * 100) !== (int)round($datos['importe'] * 100)) {
                    throw new DomainException('El total de los medios debe coincidir con el saldo al contado.');
                }
            }

            /* -----------------------------------------------------------
             * Enrutamiento por tipo de factura
             * ----------------------------------------------------------- */
            if ($tipoFactura === 1) {
                // Contado
                $res = $this->procesar_pago_contado_transaccion($conexion, $datos, $esProforma);
            } else {
                // Crédito / Abono (incluye flujo de pagos múltiples)
                $res = $this->procesar_pago_credito_transaccion($conexion, $datos, $esProforma);
            }
    
            $conexion->commit();
            return $res;
    
        } catch (Throwable $e) {
            $conexion->rollback();
            return [
                "status"  => false,
                "title"   => "Error",
                "message" => $e->getMessage()
            ];
        } finally {
            $this->transaccionPago = null;
        }
    }    

    private function registrarMedioFactura(array $datos): int
    {
        if (isset($datos['referencia_link_pago'])) {
            try {
                $this->conexionPago()->execute_query(
                    'INSERT INTO pos_link_pago_referencia (empresa_id,referencia,factura_id) VALUES (?,?,?)',
                    [$datos['empresa'],$datos['referencia_link_pago'],$datos['facturas_id']]
                );
            } catch (mysqli_sql_exception $error) {
                if ((int)$error->getCode() !== 1062) throw $error;
                throw new DomainException('La referencia de Link de pago ya fue registrada.');
            }
        }
        $pagoId = $this->agregar_pago_factura_modelo($datos);

        $this->agregar_pago_detalles_factura_modelo([
            "pagos_id"=>$pagoId,
            "tipo_pago_id"=>$datos['tipo_pago_id'],
            "banco_id"=>$datos['banco_id'],
            "efectivo"=>$datos['importe'],
            "descripcion1"=>$datos['referencia_pago1'],
            "descripcion2"=>$datos['referencia_pago2'],
            "descripcion3"=>$datos['referencia_pago3'],
        ]);

        return $pagoId;
    }

    protected function procesar_pago_contado_transaccion($conexion, $datos, $esProforma) {
        $conversion = [
            'convertida' => false,
            'numero_factura' => 0,
            'secuencia_facturacion_id' => 0,
            'factura_formateada' => ''
        ];

        $pagosIds = [];
        foreach ($datos['medios'] ?? [$datos] as $medio) {
            $pagosIds[] = $this->registrarMedioFactura($medio);
        }

        // La secuencia normal solo se asigna abajo cuando la proforma queda pagada
        // y config_id = 7 está activado. Una factura normal ya trae su número.

        // Cerrar factura y CxC
        $this->update_status_factura($datos['facturas_id']);
        $this->update_status_factura_cuentas_por_cobrar($datos['facturas_id'], 2, 0);

        // Si es proforma, mantener el histórico y marcarla como pagada.
        // Solo se convierte cuando config_id = 7 tiene activar = 1.
        if ($esProforma) {
            $this->actualizar_estado_facturas_proforma_pago($datos['facturas_id'], 1);

            if ($this->convertir_proforma_pagada_activo($conexion)) {
                $conversion = $this->convertir_proforma_a_factura($datos['facturas_id'], $conexion);
            }
        }

        // Contabilidad:
        // - Factura normal contado desde facturación → NO registra ingreso aquí; lo registra el cierre de caja.
        // - Proforma contado desde facturación → NO registra ingreso aquí; lo registra el cierre de caja.
        // - Pagos desde CxC → SÍ registra ingreso inmediato.
        $origen = isset($datos['origen_pago']) ? $datos['origen_pago'] : 'facturacion';
        if ($origen === 'cxc') {
            $ingreso_id = $this->registrar_contabilidad_pago($datos);
            $this->marcar_pago_contabilizado($pagosIds[0], $ingreso_id);
        }

        $creditoFavorAplicado = round((float)($datos['credito_favor_aplicado'] ?? 0), 2);

        $historial = "Se registró pago al contado por L. " . number_format((float)$datos['importe'], 2);
        if ($creditoFavorAplicado > 0.005) {
            $historial .= " y se aplicó crédito a favor de NC por L. " . number_format($creditoFavorAplicado, 2);
        }
        if (!empty($conversion['convertida'])) {
            $historial .= " y la proforma se convirtió en factura " . $conversion['factura_formateada'];
        }
        $this->registrarHistorial($historial);

        $mensaje = !empty($conversion['convertida'])
            ? "El pago se registró y la proforma se convirtió en la factura " . $conversion['factura_formateada']
            : "El pago se registró correctamente";

        if ($creditoFavorAplicado > 0.005) {
            $mensaje .= ". Crédito NC aplicado: L. " . number_format($creditoFavorAplicado, 2);
        }

        return [
            "status"=>true,
            "title"=>"Pago registrado",
            "message"=>$mensaje,
            "funcion"=>"printBill(".$datos['facturas_id'].",".$datos['print_comprobante'].");listar_cuentas_por_cobrar_clientes();mailBill(".$datos['facturas_id'].");getCollaboradoresModalPagoFacturas();",
            "closeAllModals"=>true,
            "convertida_a_factura"=>!empty($conversion['convertida']),
            "numero_factura"=>$conversion['numero_factura'],
            "factura_formateada"=>$conversion['factura_formateada']
        ];
    }

    protected function procesar_pago_credito_transaccion($conexion, $datos, $esProforma) {
        $conversion = [
            'convertida' => false,
            'numero_factura' => 0,
            'secuencia_facturacion_id' => 0,
            'factura_formateada' => ''
        ];

        // Validar saldo
        $saldoRes = $this->consultar_factura_cuentas_por_cobrar($datos['facturas_id']);
        if ($saldoRes->num_rows == 0) { throw new Exception("No se encontró la cuenta por cobrar para esta factura"); }
        $saldoRow = $saldoRes->fetch_assoc();
        
        $saldo = round((float)$saldoRow['saldo'] + 1e-9, 2);

        // valida con tolerancia
        $EPS = 0.005;
        if ($datos['importe'] - $saldo > $EPS) {
            throw new Exception("El abono es mayor al importe pendiente (L. ".number_format($saldo,2).")");
        }

        // nuevo saldo redondeado (nunca negativo)
        $nuevoSaldo = max(0, round($saldo - $datos['importe'] + 1e-9, 2));

        $pagoId = $this->registrarMedioFactura($datos);

        // Actualizar CxC y factura si queda saldada.
        // Si queda saldada, se cierra. La conversión depende únicamente de config_id = 7.
        $this->update_status_factura_cuentas_por_cobrar($datos['facturas_id'], ($nuevoSaldo==0?2:1), $nuevoSaldo);
        if ($nuevoSaldo == 0) {
            $this->update_status_factura($datos['facturas_id']);

            // Si es proforma y quedó pagada, mantener el histórico y marcarla como pagada.
            // La conversión a factura normal depende de config_id = 7.
            if ($esProforma) {
                $this->actualizar_estado_facturas_proforma_pago($datos['facturas_id'], 1);

                if ($this->convertir_proforma_pagada_activo($conexion)) {
                    $conversion = $this->convertir_proforma_a_factura($datos['facturas_id'], $conexion);
                }
            }
        }

        // Crédito/Abono o Proforma → registrar ingreso+mov y marcar contabilizado
        $ingreso_id = $this->registrar_contabilidad_pago($datos);
        $this->marcar_pago_contabilizado($pagoId, $ingreso_id);

        $creditoFavorAplicado = round((float)($datos['credito_favor_aplicado'] ?? 0), 2);

        $historial = "Se registró pago al crédito/abono por L. " . number_format((float)$datos['importe'], 2);
        if ($creditoFavorAplicado > 0.005) {
            $historial .= " y se aplicó crédito a favor de NC por L. " . number_format($creditoFavorAplicado, 2);
        }
        if (!empty($conversion['convertida'])) {
            $historial .= " y la proforma se convirtió en factura " . $conversion['factura_formateada'];
        }
        $this->registrarHistorial($historial);

        if ($nuevoSaldo > 0) {
            $mensajeParcial = "Pago registrado correctamente";
            if ($creditoFavorAplicado > 0.005) {
                $mensajeParcial .= ". Crédito NC aplicado: L. " . number_format($creditoFavorAplicado, 2);
            }

            return [
                "status"=>true,
                "title"=>"Pago registrado",
                "message"=>$mensajeParcial,
                "funcion"=>"pago(".$datos['facturas_id'].");saldoFactura(".$datos['facturas_id'].");",
                "convertida_a_factura"=>false,
                "numero_factura"=>0,
                "factura_formateada"=>''
            ];
        } else {
            $mensaje = !empty($conversion['convertida'])
                ? "El pago se completó y la proforma se convirtió en la factura " . $conversion['factura_formateada']
                : "El pago se completó correctamente";

            if ($creditoFavorAplicado > 0.005) {
                $mensaje .= ". Crédito NC aplicado: L. " . number_format($creditoFavorAplicado, 2);
            }

            return [
                "status"=>true,
                "title"=>"Pago completado",
                "message"=>$mensaje,
                "funcion"=>"printBill(".$datos['facturas_id'].",1);listar_cuentas_por_cobrar_clientes();getCollaboradoresModalPagoFacturas();",
                "closeAllModals"=>true,
                "convertida_a_factura"=>!empty($conversion['convertida']),
                "numero_factura"=>$conversion['numero_factura'],
                "factura_formateada"=>$conversion['factura_formateada']
            ];
        }
    }

    /* ==========================================================
       CONTABILIDAD (INGRESOS + MOVIMIENTOS)
       ========================================================== */

    protected function registrar_contabilidad_pago($datos) {
        // Cuenta contable según tipo de pago
        $rsCuenta = $this->consulta_cuenta_pago_modelo($datos['tipo_pago_id']);
        if (!$rsCuenta || $rsCuenta->num_rows === 0) {
            throw new Exception("No se encontró la cuenta contable asociada al tipo de pago");
        }
        $cuenta = $rsCuenta->fetch_assoc();

        // Traer factura con prefijo/numero_factura/relleno para referencia
        $rsFactura = mainModel::getFactura($datos['facturas_id']);
        if(!$rsFactura || $rsFactura->num_rows === 0) {
            throw new Exception("No se encontró la factura");
        }
        $factura = $rsFactura->fetch_assoc();

        // Referencia a guardar en ingresos.factura => prefijo + numero relleno (si aplica)
        $prefijo  = isset($factura['prefijo']) ? $factura['prefijo'] : '';
        $relleno  = isset($factura['relleno']) ? intval($factura['relleno']) : 8;
        $numero   = isset($factura['numero_factura']) ? intval($factura['numero_factura']) : 0;
        $referenciaFactura = ($numero > 0) ? ($prefijo . str_pad($numero, $relleno, "0", STR_PAD_LEFT)) : '';

        // Totales de la factura (para desglosar correctamente)
        $tot = $this->obtener_totales_factura($datos['facturas_id']);
        $totalFactura = max(0.0, $tot['total']);

        // Importe de este pago
        $pagoImporte = round((float)$datos['importe'] + 1e-9, 2);

        // Prorrateo si el pago es parcial. Si liquida (o es muy cercano), usa los totales completos.
        $EPS = 0.005;
        if ($totalFactura > 0 && ($pagoImporte + $EPS) < $totalFactura) {
            $ratio = $pagoImporte / $totalFactura;

            $sub  = round($tot['subtotal']  * $ratio + 1e-9, 2);
            $desc = round($tot['descuento'] * $ratio + 1e-9, 2);
            $imp  = round($tot['impuesto']  * $ratio + 1e-9, 2);

            // Ajuste de centavos para que sub+imp-desc == pagoImporte
            $calcTotal = round($sub + $imp - $desc + 1e-9, 2);
            $delta = round($pagoImporte - $calcTotal, 2);
            if (abs($delta) >= 0.01) {
                // Ajustamos impuesto por simplicidad
                $imp = round($imp + $delta, 2);
                if ($imp < 0) { $imp = 0; }
                $calcTotal = round($sub + $imp - $desc + 1e-9, 2);
            }

            $ing_subtotal  = $sub;
            $ing_descuento = $desc;
            $ing_impuesto  = $imp;
            $ing_total     = $calcTotal; // igual a $pagoImporte
        } else {
            // Pago total o no hay desglose: usa totales completos
            $ing_subtotal  = $tot['subtotal'];
            $ing_descuento = $tot['descuento'];
            $ing_impuesto  = $tot['impuesto'];
            $ing_total     = round($ing_subtotal + $ing_impuesto - $ing_descuento + 1e-9, 2);
        }

        // tipo_ingreso: 1=Ingresos Ventas
        $ingresos_id = $this->siguienteIdPago("ingresos_id", "ingresos");
        $obs = ($datos['tipo_factura']==1 ? "Pago de factura al contado" : "Abono a factura al crédito");

        $insert = "INSERT INTO ingresos (
            ingresos_id,
            cuentas_id,
            clientes_id,
            empresa_id,
            tipo_ingreso,
            fecha,
            factura,
            subtotal,
            descuento,
            nc,
            impuesto,
            total,
            observacion,
            estado,
            colaboradores_id,
            fecha_registro
        ) VALUES (
            '".$ingresos_id."',
            '".$cuenta['cuentas_id']."',
            '".$factura['clientes_id']."',
            '".$datos['empresa']."',
            '1',
            '".date("Y-m-d")."',
            '".$referenciaFactura."',
            '".$ing_subtotal."',
            '".$ing_descuento."',
            '0',
            '".$ing_impuesto."',
            '".$ing_total."',
            '".$obs."',
            '1',
            '".$datos['colaboradores_id']."',
            '".date("Y-m-d H:i:s")."'
        )";
        $ok = $this->conexionPago()->query($insert);
        if (!$ok) throw new Exception("Error al registrar ingreso contable: ".$this->conexionPago()->error);

        // Movimiento en cuenta: sumar al saldo actual
        $qSaldo = "SELECT saldo FROM movimientos_cuentas 
                   WHERE cuentas_id = '".$cuenta['cuentas_id']."' 
                   ORDER BY movimientos_cuentas_id DESC LIMIT 1";
        $r = $this->conexionPago()->query($qSaldo);
        if ($r === false) throw new Exception("Error al consultar saldo: ".$this->conexionPago()->error);

        $saldoActual = 0.0;
        if ($r->num_rows > 0) {
            $row = $r->fetch_assoc();
            $saldoActual = floatval($row['saldo']);
        }
        $nuevoSaldo = $saldoActual + floatval($ing_total);

        $mov_id = $this->siguienteIdPago("movimientos_cuentas_id", "movimientos_cuentas");
        $insMov = "INSERT INTO movimientos_cuentas (
            movimientos_cuentas_id,
            cuentas_id,
            empresa_id,
            fecha,
            ingreso,
            egreso,
            saldo,
            colaboradores_id,
            fecha_registro
        ) VALUES (
            '$mov_id',
            '".$cuenta['cuentas_id']."',
            '".$datos['empresa']."',
            '".date("Y-m-d")."',
            '".$ing_total."',
            '0',
            '".$nuevoSaldo."',
            '".$datos['colaboradores_id']."',
            '".date("Y-m-d H:i:s")."'
        )";
        $ok2 = $this->conexionPago()->query($insMov);
        if (!$ok2) throw new Exception("Error al registrar movimiento contable: ".$this->conexionPago()->error);

        return $ingresos_id;
    }

    /* ==========================================================
       HISTORIAL
       ========================================================== */
    protected function registrarHistorial($observacion) {
        $datos = [
            "modulo" => 'Pagos',
            "colaboradores_id" => $_SESSION['colaborador_id_sd'],
            "status" => "Registrar",
            "observacion" => $observacion,
            "fecha_registro" => date("Y-m-d H:i:s")
        ];
        mainModel::guardarHistorial($datos);
    }
}
