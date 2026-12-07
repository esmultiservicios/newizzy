<?php
//pagoFacturaControlador.php
if ($peticionAjax) {
    require_once "../modelos/pagoFacturaModelo.php";
    require_once "../core/notaCredito/creditoFavorService.php";
} else {
    require_once "./modelos/pagoFacturaModelo.php";
    require_once "./core/notaCredito/creditoFavorService.php";
}

class pagoFacturaControlador extends pagoFacturaModelo {

    /* ===========================
    * PREPARAR DATOS DEL PAGO
    * =========================== */
    protected function prepararDatosPago($tipoPago, ?array $payload = null) {
        $post = $payload ?? $_POST;
        $validacion = mainModel::validarSesion();
        if ($validacion['error']) {
            return [
                "status"   => false,
                "title"    => "Error de sesión",
                "message"  => $validacion['mensaje'],
                "redirect" => $validacion['redireccion']
            ];
        }

        /* ==========================================================
         * Helpers de lectura
         * ----------------------------------------------------------
         * Se leen varios nombres porque el modal nuevo y algunos JS
         * antiguos no siempre envían el mismo name/id.
         * ========================================================== */
        $getAny = function($keys) use ($post) {
            if (!is_array($keys)) {
                $keys = [$keys];
            }

            foreach ($keys as $key) {
                if (isset($post[$key]) && trim((string)$post[$key]) !== '') {
                    return trim((string)$post[$key]);
                }
            }

            return '';
        };

        $get = function($key, $alt = null) use ($getAny) {
            $keys = [$key];
            if ($alt !== null) {
                $keys[] = $alt;
            }
            return $getAny($keys);
        };

        $getInt = function($key, $alt = null) use ($get) {
            $v = $get($key, $alt);
            return ($v === '') ? 0 : intval($v);
        };

        $getMoneyAny = function($keys) use ($getAny) {
            $v = $getAny($keys);
            return ($v === '') ? 0.0 : $this->parseMonto($v);
        };

        $campoId      = "factura_id_" . $tipoPago;     // factura_id_efectivo/tarjeta/transferencia/cheque/puntos
        $campoFecha   = "fecha_" . $tipoPago;          // fecha_efectivo/tarjeta/transferencia/cheque/puntos
        $campoUsuario = "usuario_" . $tipoPago;        // usuario_efectivo/usuario_tarjeta/...

        if (!isset($post[$campoId]) || intval($post[$campoId]) <= 0) {
            return ["status"=>false,"title"=>"Error","message"=>"No se recibió el ID de la factura"];
        }

        $facturas_id = intval($post[$campoId]);

        if (!$this->facturaPerteneceAEmpresa(mainModel::staticConnection(), $facturas_id, (int)$_SESSION['empresa_id_sd'])) {
            return ["status"=>false,"title"=>"Error","message"=>"No se encontró la factura"];
        }
        // === Factura ===
        $rsFactura = mainModel::getFactura($facturas_id);
        $factura = ($rsFactura && $rsFactura->num_rows > 0) ? $rsFactura->fetch_assoc() : null;
        if(!$factura) {
            return ["status"=>false,"title"=>"Error","message"=>"No se encontró la factura"];
        }

        // 1=contado, 2=crédito/abonos
        $tipo_factura_post = isset($post['tipo_factura']) ? intval($post['tipo_factura'])
                        : (isset($post['tipo_factura_'.$tipoPago]) ? intval($post['tipo_factura_'.$tipoPago])
                        : (isset($post['tipo_factura_transferencia']) ? intval($post['tipo_factura_transferencia'])
                        : (isset($post['tipo_factura_cheque']) ? intval($post['tipo_factura_cheque'])
                        : ((isset($post['facturas_activo']) && $post['facturas_activo']=='1') ? 1 : 2))));

        $origen_pago = isset($post['origen_pago']) ? trim((string)$post['origen_pago']) : 'facturacion';
        $esCxc = ($origen_pago === 'cxc' || $origen_pago === 'CxC');

        // === Saldo pendiente CxC ===
        $saldoPendiente = 0.00;
        $saldoRes = mainModel::staticConnection()->query(
            "SELECT ROUND(saldo,2) AS saldo FROM cobrar_clientes WHERE facturas_id = '".$facturas_id."' LIMIT 1"
        );
        if ($saldoRes && $saldoRes->num_rows > 0) {
            $saldoPendiente = round((float)$saldoRes->fetch_assoc()['saldo'] + 1e-9, 2);
        }

        // === Total real de la factura ===
        $totalFacturaBD = 0.00;
        if (isset($factura['importe'])) {
            $totalFacturaBD = round((float)$factura['importe'] + 1e-9, 2);
        }

        if ($totalFacturaBD <= 0) {
            $rsTotalFactura = mainModel::staticConnection()->query(
                "SELECT ROUND(importe,2) AS importe FROM facturas WHERE facturas_id = '".$facturas_id."' LIMIT 1"
            );

            if ($rsTotalFactura && $rsTotalFactura->num_rows > 0) {
                $rowTotalFactura = $rsTotalFactura->fetch_assoc();
                $totalFacturaBD = round((float)$rowTotalFactura['importe'] + 1e-9, 2);
            }
        }

        /* ==========================================================
         * CRÉDITO A FAVOR POR NOTA DE CRÉDITO
         * ----------------------------------------------------------
         * Solo se consulta aquí. La aplicación real ocurre después,
         * cuando el usuario confirma el pago.
         * ========================================================== */
        $usarCreditoFavor = !isset($post['usar_credito_favor'])
            || intval($post['usar_credito_favor']) === 1;

        $resumenCredito = CreditoFavorService::resumenDisponible(
            mainModel::staticConnection(),
            intval($_SESSION['empresa_id_sd']),
            $facturas_id
        );

        $creditoFavorAplicable = $usarCreditoFavor
            ? round((float)($resumenCredito['credito_aplicable'] ?? 0), 2)
            : 0.00;

        $baseCobro = $saldoPendiente > 0
            ? $saldoPendiente
            : $totalFacturaBD;

        $totalCobrarDespuesNc = round(
            max(0, $baseCobro - $creditoFavorAplicable),
            2
        );

        // === valores digitados / aplicados ===
        $montoEntregadoCliente = 0.0;   // lo que escribe el cajero (solo efectivo)
        $montoAplicado         = 0.0;   // lo que realmente se aplica al saldo
        $monto                 = 0.0;   // valor recibido por el método seleccionado

        // === Monto según tipo de pago ===
        switch ($tipoPago) {
            case 'efectivo':
                $montoEntregadoCliente = $getMoneyAny([
                    'efectivo_bill',
                    'efectivo_recibido',
                    'monto_efectivo_recibido',
                    'importe_efectivo',
                    'efectivo',
                    'cash_bill'
                ]);

                $montoAplicado = $getMoneyAny([
                    'monto_efectivo',
                    'importe_aplicado_efectivo',
                    'total_efectivo',
                    'importe'
                ]);

                if ($montoEntregadoCliente <= 0 && $montoAplicado > 0) {
                    $montoEntregadoCliente = $montoAplicado;
                }

                $monto = $montoEntregadoCliente;
                break;

            case 'tarjeta':
                $monto = $getMoneyAny([
                    'importe_tarjeta',
                    'monto_tarjeta',
                    'total_tarjeta',
                    'importe_aplicado_tarjeta',
                    'importe'
                ]);
                $montoAplicado = $monto;
                break;

            case 'transferencia':
                $monto = $getMoneyAny([
                    'importe_transferencia',
                    'monto_transferencia',
                    'total_transferencia',
                    'importe_aplicado_transferencia',
                    'importe'
                ]);
                $montoAplicado = $monto;
                break;

            case 'cheque':
                $monto = $getMoneyAny([
                    'importe_cheque',
                    'monto_cheque',
                    'total_cheque',
                    'importe_aplicado_cheque',
                    'importe'
                ]);
                $montoAplicado = $monto;
                break;

            case 'puntos':
                $monto = $getMoneyAny([
                    'importe_puntos',
                    'monto_puntos',
                    'equivalente_puntos',
                    'importe'
                ]);
                $montoAplicado = $monto;
                break;

            default:
                $monto = $getMoneyAny(['importe', 'monto', 'total_pago']);
                $montoAplicado = $monto;
                break;
        }

        // Normaliza a 2 decimales
        $monto                 = round((float)$monto + 1e-9, 2);
        $montoAplicado          = round((float)$montoAplicado + 1e-9, 2);
        $montoEntregadoCliente  = round((float)$montoEntregadoCliente + 1e-9, 2);

        // Si es contado desde facturación y el método no es efectivo, el pago debe cubrir el total.
        // Esto evita falsos errores cuando el JS no envía importe_tarjeta/transferencia/cheque
        // porque el modal ya asumió el total de la factura.
        if ($tipo_factura_post == 1 && !$esCxc && $tipoPago !== 'efectivo' && $monto <= 0 && $totalCobrarDespuesNc > 0) {
            $monto = $totalCobrarDespuesNc;
            $montoAplicado = $totalCobrarDespuesNc;
        }

        // Tolerancia
        $EPS = 0.005;

        // === Importe que afecta saldo ===
        if ($tipo_factura_post == 1) {
            // Contado: el medio de pago cubre únicamente el neto después de NC.
            $importeReal = $totalCobrarDespuesNc;
        } else {
            // Crédito / abono: el usuario puede abonar hasta el saldo neto.
            $importeReal = ($montoAplicado > 0 ? $montoAplicado : $monto);
        }

        $importeReal = round((float)$importeReal + 1e-9, 2);

        // === Validaciones por tipo de factura ===
        $cubiertaSoloConCredito = (
            $totalCobrarDespuesNc <= $EPS &&
            $creditoFavorAplicable > $EPS
        );

        if ($tipo_factura_post == 1) { // contado
            if (!$cubiertaSoloConCredito) {
                if ($importeReal <= 0) {
                    return [
                        "status"=>false,"title"=>"Error",
                        "message"=>"No se pudo determinar el total a cobrar."
                    ];
                }

                if ($tipoPago === 'efectivo') {
                    if ($montoEntregadoCliente <= 0) {
                        return ["status"=>false,"title"=>"Error","message"=>"El efectivo recibido debe ser mayor que cero"];
                    }

                    if ($montoEntregadoCliente + $EPS < $importeReal) {
                        return [
                            "status"=>false,"title"=>"Error",
                            "message"=>"El monto recibido no puede ser menor al total a cobrar (L. ".number_format($importeReal,2).")"
                        ];
                    }
                } else {
                    if ($monto <= 0) {
                        return ["status"=>false,"title"=>"Error","message"=>"El monto debe ser mayor que cero"];
                    }

                    if ($monto + $EPS < $importeReal) {
                        return [
                            "status"=>false,"title"=>"Error",
                            "message"=>"El monto recibido no puede ser menor al total a cobrar (L. ".number_format($importeReal,2).")"
                        ];
                    }
                }
            }
        } else { // crédito / abono
            if (!$cubiertaSoloConCredito && $importeReal <= 0) {
                return ["status"=>false,"title"=>"Error","message"=>"El monto debe ser mayor que cero"];
            }

            $saldoNetoDisponible = round(max(0, $saldoPendiente - $creditoFavorAplicable), 2);

            if (
                $saldoNetoDisponible > 0 &&
                ($importeReal - $saldoNetoDisponible > $EPS)
            ) {
                return [
                    "status"=>false,"title"=>"Error",
                    "message"=>"El monto no puede ser mayor al saldo pendiente después de NC (L. ".number_format($saldoNetoDisponible,2).")"
                ];
            }
        }

        // Número formateado
        $relleno         = isset($factura['relleno']) ? intval($factura['relleno']) : 8;
        $numeroEntero    = isset($factura['numero_factura']) ? intval($factura['numero_factura']) : 0;
        $factura_number  = ($numeroEntero > 0) ? str_pad($numeroEntero, $relleno, "0", STR_PAD_LEFT) : '';

        // Usuario (permite override por campo específico del método)
        $usuario = (isset($post[$campoUsuario]) && $post[$campoUsuario] !== '')
            ? intval($post[$campoUsuario])
            : $_SESSION['users_id_sd'];

        // === Cambio (solo contado, solo efectivo) ===
        $cambio = 0.00;
        if ($tipo_factura_post == 1) {
            $entregado = ($tipoPago === 'efectivo') ? $montoEntregadoCliente : $monto;
            $cambio = max(0, round($entregado - $importeReal, 2));
        }

        /* ===============================
        * REFERENCIAS POR TIPO DE PAGO
        * =============================== */
        $referencia1 = '';
        $referencia2 = '';
        $referencia3 = '';
        $banco_id    = 0;

        switch ($tipoPago) {
            case 'tarjeta':
                // Números vienen del JS (packCardForSubmit): cr_bill, exp, cvcpwd, usuario_tarjeta
                $referencia1 = $get('cr_bill', 'numero_tarjeta');       // Nº de tarjeta (enmascarado/parcial)
                $referencia2 = $get('exp', 'expiracion');                // Expiración (MMYY o MM/YY)
                $referencia3 = $get('cvcpwd', 'numero_aprobacion');      // Nº aprobación / voucher
                $usrTarjeta  = $getInt('usuario_tarjeta', 'usuario_recibe');
                if ($usrTarjeta > 0) $usuario = $usrTarjeta;
                $banco_id    = $getInt('banco_id_tarjeta', 'banco_id');  // opcional
                break;

            case 'transferencia':
                $referencia1 = $get('ref_transferencia', 'numero_referencia'); // Nº referencia
                $referencia2 = $get('ben_nm', 'beneficiario');                 // Beneficiario
                $referencia3 = $get('cta_transferencia', 'cuenta');            // Cuenta / observación
                $banco_id    = $getInt('banco_id_transferencia', 'banco_id');
                break;

            case 'cheque':
                $referencia1 = $get('check_num', 'numero_cheque');             // Nº cheque
                $referencia2 = $get('banco_cheque', 'banco');                   // Banco
                $referencia3 = $get('titular_cheque', 'titular');               // Titular / obs.
                $banco_id    = $getInt('banco_id_cheque', 'banco_id');
                break;

            case 'puntos':
                $referencia1 = $get('puntos_uso', 'puntos_usar');               // Puntos usados
                $referencia2 = $get('equivalente_puntos');                      // Equivalente en moneda
                $referencia3 = 'Programa de puntos';
                break;

            // efectivo/no aplica -> referencias vacías
        }

        return [
            'multiple_pago'      => ($tipo_factura_post == 2 ? 1 : 0),
            'facturas_id'        => $facturas_id,
            'fecha'              => isset($post[$campoFecha]) ? $post[$campoFecha] : date('Y-m-d'),
            'importe'            => $importeReal,                       // lo que aplica al saldo
            'cambio'             => $cambio,                            // cambio (si aplica)
            'usuario'            => $usuario,
            'estado'             => 1,
            'tipo_factura'       => $tipo_factura_post,
            'fecha_registro'     => date('Y-m-d H:i:s'),
            'empresa'            => intval($_SESSION['empresa_id_sd']),
            'abono'              => $saldoPendiente,
            'print_comprobante'  => isset($post['comprobante_print']) ? $post['comprobante_print'] : 0,
            'colaboradores_id'   => intval($_SESSION['colaborador_id_sd']),
            'efectivo'           => ($tipoPago === 'efectivo') ? $montoEntregadoCliente : 0.0,  // guarda lo digitado en efectivo
            'tarjeta'            => ($tipoPago === 'tarjeta') ? $importeReal : 0,               // normalizado
            'banco_id'           => $banco_id,
            'referencia_pago1'   => $referencia1,
            'referencia_pago2'   => $referencia2,
            'referencia_pago3'   => $referencia3,
            'clientes_id'        => isset($factura['clientes_id']) ? $factura['clientes_id'] : 0,
            'factura_number'     => $factura_number,
            'origen_pago'        => $origen_pago,
            'usar_credito_favor' => $usarCreditoFavor ? 1 : 0,
            'credito_favor_estimado' => $creditoFavorAplicable,
            'total_factura_original' => $totalFacturaBD,
            'total_cobrar_nc'    => $totalCobrarDespuesNc
        ];
    }

    /**
     * Aplica el crédito a favor únicamente cuando el pago ya fue confirmado.
     * Si el pago posterior falla, restaura las aplicaciones creadas en este intento.
     */
    private function procesarPagoConCreditoFavor(array $datos): array
    {
        $conexion = mainModel::staticConnection();
        $credito = [
            'aplicado' => 0.0,
            'saldo' => null,
            'saldo_antes' => null,
            'aplicaciones_ids' => []
        ];

        $datos['credito_favor_aplicado'] = 0.0;
        $datos['saldo_antes_credito_favor'] = null;

        try {
            if (!empty($datos['usar_credito_favor']) && !empty($datos['credito_favor_estimado'])) {
                $credito = CreditoFavorService::aplicarDisponible(
                    $conexion,
                    (int)$datos['empresa'],
                    (int)$datos['clientes_id'],
                    (int)$datos['facturas_id'],
                    (int)$datos['usuario'],
                    true
                );

                $datos['credito_favor_aplicado'] = round(
                    (float)($credito['aplicado'] ?? 0),
                    2
                );
                $datos['saldo_antes_credito_favor'] = isset($credito['saldo_antes'])
                    ? round((float)$credito['saldo_antes'], 2)
                    : null;

                $esperado = round((float)$datos['credito_favor_estimado'], 2);
                $aplicado = round((float)($credito['aplicado'] ?? 0), 2);

                // Evita cobrar con un resumen desactualizado.
                if (abs($esperado - $aplicado) > 0.01) {
                    CreditoFavorService::revertirAplicacionesPago(
                        $conexion,
                        (int)$datos['empresa'],
                        (int)$datos['clientes_id'],
                        (int)$datos['facturas_id'],
                        $credito['aplicaciones_ids'] ?? [],
                        isset($credito['saldo_antes']) ? (float)$credito['saldo_antes'] : null
                    );

                    return [
                        'status' => false,
                        'title' => 'Crédito a favor actualizado',
                        'message' => 'El saldo disponible de Nota de Crédito cambió. Abra nuevamente el pago para recalcularlo.'
                    ];
                }

                // Si la NC cubre todo, no se crea un pago de importe cero.
                if (
                    $aplicado > 0.005 &&
                    (float)($credito['saldo'] ?? 0) <= 0.005 &&
                    (float)$datos['importe'] <= 0.005
                ) {
                    return [
                        'status' => true,
                        'title' => 'Factura saldada',
                        'message' => 'La factura quedó saldada completamente con crédito a favor de Nota de Crédito.',
                        'funcion' => "printBill(".$datos['facturas_id'].",".$datos['print_comprobante'].");listar_cuentas_por_cobrar_clientes();getCollaboradoresModalPagoFacturas();",
                        'closeAllModals' => true,
                        'credito_favor_aplicado' => $aplicado,
                        'convertida_a_factura' => false,
                        'numero_factura' => 0,
                        'factura_formateada' => ''
                    ];
                }
            }

            $result = pagoFacturaModelo::agregar_pago_factura_base($datos);

            if (isset($result['status']) && $result['status'] === false) {
                CreditoFavorService::revertirAplicacionesPago(
                    $conexion,
                    (int)$datos['empresa'],
                    (int)$datos['clientes_id'],
                    (int)$datos['facturas_id'],
                    $credito['aplicaciones_ids'] ?? [],
                    isset($credito['saldo_antes']) ? (float)$credito['saldo_antes'] : null
                );
            } else {
                $result['credito_favor_aplicado'] = round(
                    (float)($credito['aplicado'] ?? 0),
                    2
                );
            }

            return $result;
        } catch (Throwable $e) {
            try {
                CreditoFavorService::revertirAplicacionesPago(
                    $conexion,
                    (int)($datos['empresa'] ?? 0),
                    (int)($datos['clientes_id'] ?? 0),
                    (int)($datos['facturas_id'] ?? 0),
                    $credito['aplicaciones_ids'] ?? [],
                    isset($credito['saldo_antes']) ? (float)$credito['saldo_antes'] : null
                );
            } catch (Throwable $rollbackError) {
                error_log('Error restaurando crédito a favor: ' . $rollbackError->getMessage());
            }

            return [
                'status' => false,
                'title' => 'Error',
                'message' => $e->getMessage()
            ];
        }
    }

    /* ===========================
     * EFECTIVO
     * =========================== */
    public function agregar_pago_factura_controlador_mixto(): void
    {
        $sesion = mainModel::validarSesion();
        if ($sesion['error']) {
            $this->json(['status'=>false, 'title'=>'Error de sesión', 'message'=>$sesion['mensaje']]);
            return;
        }
        $csrf = $_POST['csrf'] ?? null;
        if (!is_string($csrf) || empty($_SESSION['izzy_pago_mixto_csrf'])
            || !hash_equals($_SESSION['izzy_pago_mixto_csrf'], $csrf)) {
            http_response_code(403);
            $this->json(['status'=>false, 'title'=>'Pago mixto', 'message'=>'Vuelve a abrir la pantalla de facturación para continuar.']);
            return;
        }

        $metodos = ['cash' => ['efectivo', 1], 'card' => ['tarjeta', 2],
            'transfer' => ['transferencia', 3], 'check' => ['cheque', 4]];
        $solicitud = $_POST['medios'] ?? [];
        if (!is_array($solicitud) || count($solicitud) < 2 || array_diff_key($solicitud, $metodos)) {
            $this->json(['status'=>false, 'title'=>'Pago mixto', 'message'=>'Seleccione al menos dos medios válidos.']);
            return;
        }

        $medios = [];
        $factura = null;
        $centavos = 0;
        foreach ($solicitud as $clave => $campos) {
            if (!is_string($campos) || strlen($campos) > 12000) {
                $this->json(['status'=>false, 'title'=>'Pago mixto', 'message'=>'Revise los datos de los medios.']);
                return;
            }
            parse_str($campos, $formulario);
            foreach ($formulario as $campo) {
                if (!is_scalar($campo)) {
                    $this->json(['status'=>false, 'title'=>'Pago mixto', 'message'=>'Revise los datos de los medios.']);
                    return;
                }
            }

            [$tipo, $id] = $metodos[$clave];
            try {
                $link = $tipo === 'transferencia' ? $this->medioLinkPago($formulario) : null;
            } catch (DomainException $error) {
                $this->json(['status'=>false,'title'=>'Link de pago','message'=>$error->getMessage()]);
            }
            $formulario['tipo_factura'] = 2;
            $formulario['origen_pago'] = 'facturacion';
            $formulario['usar_credito_favor'] = 0;
            $datos = $this->prepararDatosPago($tipo, $formulario);
            if (($datos['status'] ?? null) === false) {
                $this->json($datos);
                return;
            }
            if ($factura !== null && $factura !== $datos['facturas_id']) {
                $this->json(['status'=>false, 'title'=>'Pago mixto', 'message'=>'Todos los medios deben corresponder a la misma factura.']);
                return;
            }
            $factura = $datos['facturas_id'];
            $datos['usuario'] = (int)$_SESSION['users_id_sd'];
            $datos['tipo_pago_id'] = $link['id'] ?? $id;
            if ($link) {
                $datos['banco_id'] = 0;
                $datos['referencia_pago1'] = $link['referencia'];
                $datos['referencia_pago2'] = '';
                $datos['referencia_pago3'] = '';
                $datos['referencia_link_pago'] = $link['referencia'];
            }
            $datos['tipo_factura'] = 1;
            if ($tipo === 'efectivo') {
                if ($datos['efectivo'] < $datos['importe']) {
                    $this->json(['status'=>false, 'title'=>'Pago mixto', 'message'=>'El efectivo recibido es menor al importe aplicado.']);
                    return;
                }
                $datos['cambio'] = round($datos['efectivo'] - $datos['importe'], 2);
            }
            $centavos += (int)round($datos['importe'] * 100);
            $medios[] = $datos;
        }

        $db = mainModel::staticConnection();
        $tipos = array_column($medios, 'tipo_pago_id');
        $marcas = implode(',', array_fill(0, count($tipos), '?'));
        $consulta = $db->prepare("SELECT COUNT(*) FROM tipo_pago WHERE estado=1 AND tipo_pago_id IN ($marcas)");
        $consulta->bind_param(str_repeat('i', count($tipos)), ...$tipos);
        $consulta->execute();
        $habilitados = (int)$consulta->get_result()->fetch_row()[0];
        $consulta->close();
        if ($habilitados !== count($tipos)) {
            $this->json(['status'=>false, 'title'=>'Pago mixto', 'message'=>'Uno de los medios ya no está habilitado.']);
            return;
        }

        $datos = $medios[0];
        $datos['importe'] = $centavos / 100;
        $datos['medios'] = $medios;
        $datos['flag_multiple'] = 0;
        $this->json($this->agregar_pago_factura_base($datos));
    }

    public function agregar_pago_factura_controlador_efectivo() {
        $datos = $this->prepararDatosPago('efectivo');
        if (isset($datos['status']) && $datos['status'] === false) {
            $this->json(["status"=>false, "title"=>$datos['title'], "message"=>$datos['message'], "redirect"=>$datos['redirect'] ?? ""]);
        }

        $datos['tipo_pago_id'] = 1; // efectivo
        $datos['banco_id']     = 0;
        $datos['tarjeta']      = 0; // asegurar índice

        $result = $this->procesarPagoConCreditoFavor($datos);
        if (isset($result['status']) && $result['status'] === false) {
            $this->json(["status"=>false, "title"=>$result['title'] ?? "Error", "message"=>$result['message'] ?? "No se pudo registrar el pago"]);
        }

        $this->json([
            "status"=>true,
            "title"=>$result['title'] ?? "Pago registrado",
            "message"=>$result['message'] ?? "Pago en efectivo registrado correctamente",
            "form"=>"formEfectivoBill",
            "funcion"=>$result['funcion'] ?? "listar_cuentas_por_cobrar_clientes();getCollaboradoresModalPagoFacturas();",
            "closeAllModals"=>true,
            "convertida_a_factura"=>$result['convertida_a_factura'] ?? false,
            "numero_factura"=>$result['numero_factura'] ?? 0,
            "factura_formateada"=>$result['factura_formateada'] ?? ""
        ]);
    }

    /* ===========================
    * TARJETA
    * =========================== */
    public function agregar_pago_factura_controlador_tarjeta() {
        $datos = $this->prepararDatosPago('tarjeta');
        if (isset($datos['status']) && $datos['status'] === false) {
            $this->json(["status"=>false, "title"=>$datos['title'], "message"=>$datos['message'], "redirect"=>$datos['redirect'] ?? ""]);
        }

        // Tipo y banco
        $datos['tipo_pago_id'] = 2; // tarjeta
        $datos['banco_id']     = isset($_POST['bk_nm']) ? intval($_POST['bk_nm']) : 0;

        // Guardar también el monto en la columna "tarjeta" de la tabla pagos
        $datos['tarjeta'] = $datos['importe'];

        // Descripciones para pagos_detalles (se refuerzan desde el modelo igualmente)
        $datos['referencia_pago1'] = isset($_POST['cr_bill']) ? $_POST['cr_bill'] : ($datos['referencia_pago1'] ?? '');
        $datos['referencia_pago2'] = isset($_POST['exp']) ? $_POST['exp'] : ($datos['referencia_pago2'] ?? '');
        $datos['referencia_pago3'] = isset($_POST['cvcpwd']) ? $_POST['cvcpwd'] : ($datos['referencia_pago3'] ?? '');

        $result = $this->procesarPagoConCreditoFavor($datos);
        if (isset($result['status']) && $result['status'] === false) {
            $this->json(["status"=>false, "title"=>$result['title'] ?? "Error", "message"=>$result['message'] ?? "No se pudo registrar el pago"]);
        }

        $this->json([
            "status"        => true,
            "title"         => $result['title']   ?? "Pago registrado",
            "message"       => $result['message'] ?? "Pago con tarjeta registrado correctamente",
            "form"          => "formTarjetaBill",
            "funcion"       => $result['funcion'] ?? "listar_cuentas_por_cobrar_clientes();getCollaboradoresModalPagoFacturas();",
            "closeAllModals"=> true,
            "convertida_a_factura"=>$result['convertida_a_factura'] ?? false,
            "numero_factura"=>$result['numero_factura'] ?? 0,
            "factura_formateada"=>$result['factura_formateada'] ?? ""
        ]);
    }

    /* ===========================
    * TRANSFERENCIA
    * =========================== */
    private function medioLinkPago(array $post): ?array
    {
        if (($post['medio_transferencia'] ?? '') !== 'link') return null;
        require_once __DIR__.'/../core/services/IzzyMetodoLinkPago.php';
        $referencia = IzzyMetodoLinkPago::referencia($post['ben_nm'] ?? null);
        $db = $this->connection();
        $id = IzzyMetodoLinkPago::activo($db);
        if (!$id) throw new DomainException('Activa Link de pago y asigna una cuenta contable en Tipos de pago.');
        return compact('id','referencia');
    }

    public function agregar_pago_factura_controlador_transferencia() {
        $datos = $this->prepararDatosPago('transferencia');
        if (isset($datos['status']) && $datos['status'] === false) {
            $this->json(["status"=>false, "title"=>$datos['title'], "message"=>$datos['message'], "redirect"=>$datos['redirect'] ?? ""]);
        }

        try {
            $link = $this->medioLinkPago($_POST);
        } catch (DomainException $error) {
            $this->json(['status'=>false,'title'=>'Link de pago','message'=>$error->getMessage()]);
        }
        $datos['tipo_pago_id'] = $link['id'] ?? 3;
        $datos['banco_id']     = isset($_POST['bk_nm']) ? intval($_POST['bk_nm']) : 0;
        $datos['tarjeta']      = 0;

        // refuerza referencias si vienen con otro nombre
        $datos['referencia_pago1'] = isset($_POST['ben_nm']) ? $_POST['ben_nm'] : ($datos['referencia_pago1'] ?? '');
        $datos['referencia_pago2'] = $datos['referencia_pago2'] ?? '';
        $datos['referencia_pago3'] = $datos['referencia_pago3'] ?? '';
        if ($link) {
            $datos['banco_id'] = 0;
            $datos['referencia_pago1'] = $link['referencia'];
            $datos['referencia_pago2'] = '';
            $datos['referencia_pago3'] = '';
            $datos['referencia_link_pago'] = $link['referencia'];
        }

        $result = $this->procesarPagoConCreditoFavor($datos);
        if (isset($result['status']) && $result['status'] === false) {
            $this->json(["status"=>false, "title"=>$result['title'] ?? "Error", "message"=>$result['message'] ?? "No se pudo registrar el pago"]);
        }

        $this->json([
            "status"        => true,
            "title"         => $result['title']   ?? "Pago registrado",
            "message"       => $result['message'] ?? ($link ? 'Link de pago registrado correctamente' : 'Transferencia registrada correctamente'),
            "form"          => "formTransferenciaBill",
            "funcion"       => $result['funcion'] ?? "listar_cuentas_por_cobrar_clientes();getCollaboradoresModalPagoFacturas();",
            "closeAllModals"=> true,
            "convertida_a_factura"=>$result['convertida_a_factura'] ?? false,
            "numero_factura"=>$result['numero_factura'] ?? 0,
            "factura_formateada"=>$result['factura_formateada'] ?? ""
        ]);
    }
    
    /* ===========================
    * CHEQUE
    * =========================== */
    public function agregar_pago_factura_controlador_cheque() {
        $datos = $this->prepararDatosPago('cheque');
        if (isset($datos['status']) && $datos['status'] === false) {
            $this->json(["status"=>false, "title"=>$datos['title'], "message"=>$datos['message'], "redirect"=>$datos['redirect'] ?? ""]);
        }

        $datos['tipo_pago_id'] = 4; // cheque
        $datos['banco_id']     = isset($_POST['bk_nm_chk']) ? intval($_POST['bk_nm_chk']) : 0;
        $datos['tarjeta']      = 0;

        $numCheque                 = isset($_POST['check_num']) ? $_POST['check_num'] : (isset($_POST['num_chk']) ? $_POST['num_chk'] : '');
        $datos['referencia_pago1'] = $numCheque;
        $datos['referencia_pago2'] = '';
        $datos['referencia_pago3'] = '';

        $result = $this->procesarPagoConCreditoFavor($datos);
        if (isset($result['status']) && $result['status'] === false) {
            $this->json(["status"=>false, "title"=>$result['title'] ?? "Error", "message"=>$result['message'] ?? "No se pudo registrar el pago"]);
        }

        $this->json([
            "status"        => true,
            "title"         => $result['title']   ?? "Pago registrado",
            "message"       => $result['message'] ?? "Cheque registrado correctamente",
            "form"          => "formChequeBill",
            "funcion"       => $result['funcion'] ?? "listar_cuentas_por_cobrar_clientes();getCollaboradoresModalPagoFacturas();",
            "closeAllModals"=> true,
            "convertida_a_factura"=>$result['convertida_a_factura'] ?? false,
            "numero_factura"=>$result['numero_factura'] ?? 0,
            "factura_formateada"=>$result['factura_formateada'] ?? ""
        ]);
    }

    /**
     * Sanea montos de forma segura.
     * Corrige el caso crítico: "L. 92.00" antes se convertía en 0.92
     * porque quedaba como ".92.00" al quitar solo la letra L.
     */
    private function parseMonto($str){
        $s = trim((string)$str);

        if ($s === '') {
            return 0.0;
        }

        $s = html_entity_decode($s, ENT_QUOTES, 'UTF-8');
        $s = strip_tags($s);
        $s = str_replace(["\xc2\xa0", ' '], '', $s);

        // Quitar moneda antes de limpiar símbolos para no dejar el punto de "L."
        $s = preg_replace('/\bHNL\b/i', '', $s);
        $s = preg_replace('/\bLPS\.?\b/i', '', $s);
        $s = preg_replace('/\bL\.\s*/i', '', $s);
        $s = preg_replace('/\bL\s*/i', '', $s);
        $s = str_replace(['₡', '$'], '', $s);

        // Si viene formato decimal con coma y sin punto: 92,50 => 92.50
        if (strpos($s, ',') !== false && strpos($s, '.') === false) {
            $s = str_replace(',', '.', $s);
        } else {
            // Formato normal: 1,500.00 => 1500.00
            $s = str_replace(',', '', $s);
        }

        // Dejar solo números, punto y signo negativo
        $s = preg_replace('/[^0-9.\-]/', '', $s);

        if ($s === '' || $s === '-' || $s === '.') {
            return 0.0;
        }

        // Si por cualquier razón quedaron varios puntos, conservar el último como decimal.
        if (substr_count($s, '.') > 1) {
            $negativo = (strpos($s, '-') === 0);
            $s = str_replace('-', '', $s);
            $partes = explode('.', $s);
            $decimal = array_pop($partes);
            $entero = implode('', $partes);
            $s = ($negativo ? '-' : '') . $entero . '.' . $decimal;
        }

        return round((float)$s + 1e-9, 2);
    }

    private function json($arr){
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($arr);
        exit;
    }    
}
