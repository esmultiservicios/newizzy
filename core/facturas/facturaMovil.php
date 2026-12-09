<?php
// facturaMovil.php
$peticionAjax = true;

require_once __DIR__ . '/../configGenerales.php';
require_once __DIR__ . '/../mainModel.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    if (!isset($_SESSION['user_sd'])) {
        session_start(['name' => 'SD']);
    } else {
        session_start();
    }
}

header('Content-Type: application/json; charset=utf-8');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$mainModel = new mainModel();
$entradaCompatible = defined('IZZY_EMISION_COMPATIBLE');
$sesion = mainModel::validarSesion();
if ($sesion['error']) {
    http_response_code(401);
    echo json_encode(['success'=>false,'estado'=>false,'message'=>$sesion['mensaje']],JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__.'/../IzzyNavigationPermissions.php';
    $rol = (int)$_SESSION['privilegio_sd'];
    $autorizaRuta = static fn(string $ruta): bool =>
        $mainModel->getMenuAccesoLoginConsulta($rol,$ruta)->num_rows
        || $mainModel->getSubMenuAccesoLoginConsulta($rol,$ruta)->num_rows
        || $mainModel->getSubMenu1AccesoLoginConsulta($rol,$ruta)->num_rows;
    if (!IzzyNavigationPermissions::autorizado() || !($autorizaRuta('facturaMovil') || ($entradaCompatible && $autorizaRuta('facturas')))) {
        http_response_code(403);
        echo json_encode(['success'=>false,'estado'=>false,'message'=>'No tiene acceso a Facturación móvil.'],JSON_UNESCAPED_UNICODE);
        exit;
    }
}
$conn = $mainModel->connection();

if (!$conn) {
    echo json_encode([
        'success' => false,
        'estado' => false,
        'message' => 'No se pudo conectar a la base de datos'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonResponse($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getJsonInput() {
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);

    if (!is_array($data)) {
        jsonResponse([
            'success' => false,
            'estado' => false,
            'message' => 'JSON inválido'
        ]);
    }

    return $data;
}

function stmtFetchAll($conn, $sql, $types = '', $params = []) {
    $stmt = $conn->prepare($sql);

    if ($types !== '' && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];

    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }

    $stmt->close();

    return $rows;
}

function stmtFetchOne($conn, $sql, $types = '', $params = []) {
    $rows = stmtFetchAll($conn, $sql, $types, $params);
    return count($rows) > 0 ? $rows[0] : null;
}

function stmtExec($conn, $sql, $types = '', $params = []) {
    $stmt = $conn->prepare($sql);

    if ($types !== '' && !empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function moneyValue($value) {
    return round(floatval($value), 2);
}

function intValue($value) {
    return intval($value);
}

function obtenerConfigActivar($conn, $accion, $default = 0) {
    $config = stmtFetchOne(
        $conn,
        "SELECT activar
         FROM config
         WHERE accion = ?
         LIMIT 1",
        "s",
        [$accion]
    );

    if (!$config) {
        return intval($default);
    }

    return intval($config['activar']);
}

function obtenerSiguienteIdManual($conn, $table, $column) {
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column);

    if ($table === '' || $column === '') {
        throw new Exception('Tabla o columna inválida para generar ID');
    }

    $row = stmtFetchOne(
        $conn,
        "SELECT COALESCE(MAX(`$column`), 0) + 1 AS siguiente_id
         FROM `$table`"
    );

    return intval($row['siguiente_id'] ?? 1);
}

function obtenerSecuenciaActiva($conn, $documento_id, $forUpdate = false) {
    $sql = "SELECT *
            FROM secuencia_facturacion
            WHERE activo = 1
              AND documento_id = ?
            LIMIT 1";

    if ($forUpdate) {
        $sql .= " FOR UPDATE";
    }

    return stmtFetchOne($conn, $sql, "i", [$documento_id]);
}

function insertarPagoDetalle($conn, $pagos_id, $tipo_pago_id, $monto, $descripcion1 = '', $descripcion2 = '', $descripcion3 = '') {
    if ($monto <= 0) {
        return;
    }

    $pagos_detalles_id = obtenerSiguienteIdManual($conn, 'pagos_detalles', 'pagos_detalles_id');

    stmtExec(
        $conn,
        "INSERT INTO pagos_detalles (
            pagos_detalles_id,
            pagos_id,
            tipo_pago_id,
            banco_id,
            efectivo,
            descripcion1,
            descripcion2,
            descripcion3
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
        "iiiidsss",
        [
            $pagos_detalles_id,
            $pagos_id,
            $tipo_pago_id,
            0,
            $monto,
            $descripcion1,
            $descripcion2,
            $descripcion3
        ]
    );
}

function registrarCuentaPorCobrarCliente($conn, $cliente_id, $factura_id, $fecha, $saldo, $estado, $tipo_factura, $usuario, $empresa_id, $fecha_registro) {
    $existe = stmtFetchOne(
        $conn,
        "SELECT cobrar_clientes_id
         FROM cobrar_clientes
         WHERE facturas_id = ?
           AND empresa_id = ?
         LIMIT 1",
        "ii",
        [$factura_id, $empresa_id]
    );

    if ($existe) {
        stmtExec(
            $conn,
            "UPDATE cobrar_clientes
             SET clientes_id = ?,
                 fecha = ?,
                 saldo = ?,
                 estado = ?,
                 tipo_factura = ?,
                 usuario = ?,
                 fecha_registro = ?
             WHERE cobrar_clientes_id = ?",
            "isdiiisi",
            [
                $cliente_id,
                $fecha,
                $saldo,
                $estado,
                $tipo_factura,
                $usuario,
                $fecha_registro,
                intval($existe['cobrar_clientes_id'])
            ]
        );

        return intval($existe['cobrar_clientes_id']);
    }

    $cobrar_clientes_id = obtenerSiguienteIdManual($conn, 'cobrar_clientes', 'cobrar_clientes_id');

    stmtExec(
        $conn,
        "INSERT INTO cobrar_clientes (
            cobrar_clientes_id,
            clientes_id,
            facturas_id,
            fecha,
            saldo,
            estado,
            tipo_factura,
            usuario,
            empresa_id,
            fecha_registro
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        "iiisdiiiis",
        [
            $cobrar_clientes_id,
            $cliente_id,
            $factura_id,
            $fecha,
            $saldo,
            $estado,
            $tipo_factura,
            $usuario,
            $empresa_id,
            $fecha_registro
        ]
    );

    return $cobrar_clientes_id;
}

function marcarCuentaPorCobrarComoPagada($conn, $factura_id, $empresa_id) {
    stmtExec(
        $conn,
        "UPDATE cobrar_clientes
         SET saldo = 0,
             estado = 2
         WHERE facturas_id = ?
           AND empresa_id = ?",
        "ii",
        [
            $factura_id,
            $empresa_id
        ]
    );
}

// ===============================
// GET: CLIENTES
// ===============================
if (isset($_GET['getClientes'])) {
    $clientes = stmtFetchAll(
        $conn,
        "SELECT clientes_id, nombre, rtn
         FROM clientes
         WHERE estado = 1
         ORDER BY nombre"
    );

    jsonResponse($clientes);
}

// ===============================
// GET: VENDEDORES
// ===============================
if (isset($_GET['getVendedores'])) {
    $vendedores = stmtFetchAll(
        $conn,
        "SELECT colaboradores_id, nombre
         FROM colaboradores
         WHERE estado = 1
         ORDER BY nombre"
    );

    jsonResponse($vendedores);
}

// ===============================
// GET: PRODUCTOS
// ===============================
if (isset($_GET['getProductos'])) {
    $productos = stmtFetchAll(
        $conn,
        "SELECT
            productos_id,
            nombre,
            precio_venta,
            isv_venta,
            CASE
                WHEN isv_venta = 1 AND isv2 = 1 THEN 2
                WHEN isv_venta = 1 AND isv1 = 1 THEN 1
                WHEN isv_venta = 1 THEN 1
                ELSE 0
            END AS isv_id_aplicado,
            CASE
                WHEN isv_venta = 1 AND isv2 = 1 THEN 0.18
                WHEN isv_venta = 1 AND isv1 = 1 THEN 0.15
                WHEN isv_venta = 1 THEN 0.15
                ELSE 0
            END AS isv_rate_decimal,
            CASE
                WHEN isv_venta = 1 AND isv2 = 1 THEN 'ISV 18.00%'
                WHEN isv_venta = 1 AND isv1 = 1 THEN 'ISV 15.00%'
                WHEN isv_venta = 1 THEN 'ISV 15.00%'
                ELSE ''
            END AS isv_label
         FROM productos
         WHERE estado = 1
         ORDER BY nombre"
    );

    jsonResponse($productos);
}

// ===============================
// GET: CONFIG FACTURA MÓVIL
// ===============================
if (isset($_GET['getConfigFacturaMovil'])) {
    require_once __DIR__.'/../../controladores/facturasControlador.php';
    $proformaActiva = obtenerConfigActivar($conn, 'Activar Proforma', 0);
    $proformaRebajarInventario = obtenerConfigActivar($conn, 'Activar Rebajar Inventario Proforma', 0);

    jsonResponse([
        'success' => true,
        'proforma_activa' => $proformaActiva,
        'proforma_aplica_isv' => (new facturasControlador())->proformaAplicaISV(),
        'proforma_rebajar_inventario' => $proformaRebajarInventario
    ]);
}

// ===============================
// GET: SECUENCIA FACTURA / PROFORMA
// ===============================
if (isset($_GET['getSecuenciaFactura'])) {
    $documento_id = isset($_GET['documento_id']) ? intval($_GET['documento_id']) : 1;
    $secuencia = obtenerSecuenciaActiva($conn, $documento_id, false);

    if ($secuencia) {
        jsonResponse($secuencia);
    }

    jsonResponse([
        'success' => false,
        'error' => $documento_id == 4
            ? 'No hay secuencia de proforma activa'
            : 'No hay secuencia de facturación activa'
    ]);
}

// ===============================
// POST JSON: REGISTRAR PAGO
// ===============================
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($entradaCompatible || strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false)
    && isset($_GET['registrarPago'])
) {
    $data = getJsonInput();

    $factura_id = intValue($data['facturaId'] ?? 0);
    $efectivo = moneyValue($data['efectivo'] ?? 0);
    $transferencia = moneyValue($data['transferencia'] ?? 0);
    $tarjeta = moneyValue($data['tarjeta'] ?? 0);
    $cambio = moneyValue($data['cambio'] ?? 0);

    $empresa_id = intValue($_SESSION['empresa_id_sd'] ?? 1);
    if ($empresa_id <= 0) {
        $empresa_id = 1;
    }

    $usuario = intValue($_SESSION['colaborador_id_sd'] ?? 1);

    if ($usuario <= 0) {
        $usuario = 1;
    }

    if ($factura_id <= 0) {
        jsonResponse([
            'success' => false,
            'message' => 'ID de factura es requerido'
        ]);
    }

    try {
        $conn->begin_transaction();

        $factura = stmtFetchOne(
            $conn,
            "SELECT facturas_id, clientes_id, importe, tipo_factura
             FROM facturas
             WHERE facturas_id = ?
             LIMIT 1
             FOR UPDATE",
            "i",
            [$factura_id]
        );

        if (!$factura) {
            throw new Exception('Factura no encontrada');
        }

        if (intval($factura['tipo_factura']) === 3) {
            throw new Exception('Una proforma no debe registrar pago');
        }

        $total_factura = moneyValue($factura['importe']);
        $total_pago = moneyValue($efectivo + $transferencia + $tarjeta - $cambio);

        if (abs($total_pago - $total_factura) > 0.01) {
            throw new Exception('El pago no coincide con el total de la factura');
        }

        $fecha_actual = date('Y-m-d');
        $fecha_registro = date('Y-m-d H:i:s');

        $pagos_id = obtenerSiguienteIdManual($conn, 'pagos', 'pagos_id');

        stmtExec(
            $conn,
            "INSERT INTO pagos (
                pagos_id,
                facturas_id,
                tipo_pago,
                fecha,
                importe,
                efectivo,
                cambio,
                tarjeta,
                usuario,
                estado,
                empresa_id,
                fecha_registro
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            "iiisddddiiis",
            [
                $pagos_id,
                $factura_id,
                1,
                $fecha_actual,
                $total_factura,
                $efectivo,
                $cambio,
                $tarjeta,
                $usuario,
                1,
                $empresa_id,
                $fecha_registro
            ]
        );

        insertarPagoDetalle($conn, $pagos_id, 1, $efectivo, 'EFECTIVO', '', '');
        insertarPagoDetalle($conn, $pagos_id, 2, $tarjeta, 'TARJETA', '', '');
        insertarPagoDetalle($conn, $pagos_id, 3, $transferencia, 'TRANSFERENCIA', '', '');

        stmtExec(
            $conn,
            "UPDATE facturas
             SET estado = 2
             WHERE facturas_id = ?",
            "i",
            [$factura_id]
        );

        $cobrarCliente = stmtFetchOne(
            $conn,
            "SELECT cobrar_clientes_id
             FROM cobrar_clientes
             WHERE facturas_id = ?
               AND empresa_id = ?
             LIMIT 1",
            "ii",
            [
                $factura_id,
                $empresa_id
            ]
        );

        if ($cobrarCliente) {
            marcarCuentaPorCobrarComoPagada($conn, $factura_id, $empresa_id);
        } else {
            registrarCuentaPorCobrarCliente(
                $conn,
                intval($factura['clientes_id']),
                $factura_id,
                $fecha_actual,
                0,
                2,
                intval($factura['tipo_factura']),
                $usuario,
                $empresa_id,
                $fecha_registro
            );
        }

        $conn->commit();

        jsonResponse([
            'success' => true,
            'pago_id' => $pagos_id,
            'factura_id' => $factura_id,
            'imprimir' => true
        ]);
    } catch (Exception $e) {
        $conn->rollback();

        jsonResponse([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
}

// Facturación móvil adapta el JSON al flujo fiscal compartido de Empresarial y POS.
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false
    && (isset($_GET['procesarFactura']) || !isset($_GET['registrarPago']))
) {
    require_once __DIR__.'/../../controladores/facturasControlador.php';

    try {
        $data = $entradaCompatible && $_POST ? $_POST : getJsonInput();
        $empresa = (int)$_SESSION['empresa_id_sd'];
        $colaborador = (int)$_SESSION['colaborador_id_sd'];
        $cliente = filter_var($data['clienteId'] ?? null,FILTER_VALIDATE_INT);
        $vendedor = filter_var($data['vendedorId'] ?? 0,FILTER_VALIDATE_INT);
        $tipo = filter_var($data['tipoFactura'] ?? 1,FILTER_VALIDATE_INT);
        $factura = filter_var($data['facturaId'] ?? 0,FILTER_VALIDATE_INT);
        $borrador = !$entradaCompatible && ($data['borrador'] ?? false) === true;
        $productos = $data['productos'] ?? null;
        if (!$cliente || $cliente < 0 || $vendedor === false || $vendedor < 0 || $factura === false || $factura < 0
            || !in_array($tipo,$entradaCompatible ? [1,2] : [1,2,3],true) || !is_array($productos) || !$productos) {
            throw new DomainException('Revise el cliente, vendedor, documento y productos.');
        }
        $vendedor = $vendedor ?: $colaborador;
        if (!$conn->execute_query('SELECT 1 FROM clientes WHERE clientes_id=? AND estado=1',[$cliente])->num_rows
            || !$conn->execute_query('SELECT 1 FROM colaboradores WHERE colaboradores_id=? AND empresa_id=? AND estado=1',
                [$vendedor,$empresa])->num_rows) {
            throw new DomainException('El cliente o vendedor no está disponible.');
        }
        if ($factura && (!$conn->execute_query('SELECT 1 FROM facturas f WHERE f.facturas_id=? AND f.empresa_id=? AND f.usuario=?
            AND NOT EXISTS (SELECT 1 FROM factura_restaurante_cuentas r WHERE r.factura_id=f.facturas_id AND r.empresa_id=f.empresa_id)',
            [$factura,$empresa,$colaborador])->num_rows)) {
            throw new DomainException('El borrador no está disponible en Facturación móvil.');
        }
        if ($tipo === 3 && obtenerConfigActivar($conn,'Activar Proforma',0) !== 1) {
            throw new DomainException('La opción de Proforma no está activa en configuración.');
        }
        $fecha = date('Y-m-d');
        $operacion = $data['operacion'] ?? '';
        if (!is_string($operacion) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$operacion)) {
            throw new DomainException('La referencia de emisión no es válida.');
        }
        $formulario = [
            'cliente_id'=>$cliente,'colaborador_id'=>$vendedor,'fecha'=>$fecha,'fecha_dolar'=>$fecha,
            'facturas_activo'=>$tipo === 1 ? 1 : 0,'facturas_proforma'=>$tipo === 3 ? 1 : 0,
            'notesBill'=>is_string($data['notas'] ?? '') ? ($data['notas'] ?? '') : '',
            'facturas_id'=>$factura,'operacion_emision'=>$operacion
        ];
        $fichas = [];
        foreach ($productos as $item) {
            if (!is_array($item)) throw new DomainException('Revise los productos de la factura.');
            $id = filter_var($item['productoId'] ?? $item['productos_id'] ?? null,FILTER_VALIDATE_INT);
            $precio = filter_var($item['precio'] ?? null,FILTER_VALIDATE_FLOAT);
            $descuento = filter_var($item['descuento'] ?? 0,FILTER_VALIDATE_FLOAT);
            $cantidad = IzzyInventario::unidades($item['cantidad'] ?? null);
            if (!$id || $id < 0 || $precio === false || !is_finite($precio) || $precio < 0 || (!$entradaCompatible && $precio === 0.0)
                || $cantidad <= 0 || $descuento === false || !is_finite($descuento) || $descuento < 0
                || $descuento > $precio * $cantidad / 1000000) {
                throw new DomainException('Revise las cantidades, los precios y los descuentos.');
            }
            $fichas[$id] ??= $conn->execute_query(
                'SELECT p.nombre,p.almacen_id,m.nombre unidad FROM productos p LEFT JOIN medida m USING(medida_id)
                 WHERE p.productos_id=? AND p.empresa_id=? AND p.estado=1',[$id,$empresa])->fetch_assoc();
            $producto = $fichas[$id];
            if (!$producto) throw new DomainException('Un producto no está disponible para esta empresa.');
            $formulario['productos_id'][] = $id;
            $formulario['productName'][] = $producto['nombre'];
            $formulario['quantity'][] = IzzyInventario::decimal($cantidad);
            $formulario['price'][] = $precio;
            $formulario['discount'][] = $descuento;
            $formulario['bodega'][] = (int)$producto['almacen_id'];
            $formulario['medida'][] = $producto['unidad'] ?? 'Und';
        }
        $entrada = $_POST;
        try {
            $_POST = $formulario;
            $resultado = (new facturasControlador())->agregar_facturas_controlador(true,$borrador,!empty($data['bajarInventario']));
        } finally {
            $_POST = $entrada;
        }
        if ($entradaCompatible && $resultado['success']) {
            $resultado['total'] = number_format($resultado['total'],2,'.','');
        }
        jsonResponse($resultado);
    } catch (DomainException $error) {
        jsonResponse(['success'=>false,'estado'=>false,'message'=>$error->getMessage()]);
    } catch (Throwable $error) {
        error_log('IZZY Facturación móvil: '.$error->getCode());
        http_response_code(503);
        jsonResponse(['success'=>false,'estado'=>false,'message'=>'No se pudo procesar la factura.']);
    }
}

jsonResponse([
    'success' => false,
    'estado' => false,
    'message' => 'Petición no válida'
]);
