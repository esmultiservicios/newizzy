<?php
// core/getProductoBarCode.php
$peticionAjax = true;
require_once "configGenerales.php";
require_once "mainModel.php";

$insMainModel = new mainModel();

// Validar sesión primero
$validacion = $insMainModel->validarSesion();
if ($validacion['error']) {
    echo json_encode([
        "error"   => true,
        "mensaje" => $validacion['mensaje']
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_POST['contexto'] ?? '') === 'compras') {
    header('Content-Type: application/json; charset=utf-8');
    $rol = (int)$_SESSION['privilegio_sd'];
    $permitido = $insMainModel->getSubMenuAccesoLoginConsulta($rol, 'facturaCompras')->num_rows
        || $insMainModel->getSubMenu1AccesoLoginConsulta($rol, 'facturaCompras')->num_rows;
    if (!$permitido) {
        http_response_code(403);
        echo json_encode([]);
        exit;
    }
    require_once __DIR__.'/services/IzzyUnidadesProducto.php';
    $conexionCompras = $insMainModel->connection();
    $empresa = (int)$_SESSION['empresa_id_sd'];
    $productoCompra = $conexionCompras->execute_query(
        'SELECT p.productos_id,p.nombre,p.precio_compra,p.isv_compra,m.nombre AS medida
         FROM productos p LEFT JOIN medida m USING (medida_id)
         WHERE p.empresa_id=? AND p.estado=1 AND p.barCode=? LIMIT 1',
        [$empresa, (string)($_POST['barcode'] ?? '')]
    )->fetch_assoc();
    if (!$productoCompra) {
        echo json_encode([]);
        exit;
    }
    $id = (int)$productoCompra['productos_id'];
    $productoCompra['unidades_compra'] = (new IzzyUnidadesProducto($conexionCompras, $empresa))->catalogo($id)[$id] ?? [];
    echo json_encode($productoCompra, JSON_UNESCAPED_UNICODE);
    exit;
}

$data = [
    "barcode"       => $_POST['barcode'] ?? '',
    "empresa_id_sd" => $_SESSION['empresa_id_sd'],
    "bodega"        => ''
];

$datos = []; // respuesta

$resultCantidad = $insMainModel->getProductosCantidad($data);
if ($resultCantidad && $resultCantidad->num_rows > 0) {
    $row = $resultCantidad->fetch_assoc();

    // ===== Saldo (por lote o global) =====
    $lote_id = isset($row['lote_id']) ? $row['lote_id'] : null;
    if ($lote_id) {
        $saldoLote = $insMainModel->getSaldoPorLote($row['productos_id'], $lote_id);
        $saldo = $saldoLote ? (float)$saldoLote['saldo'] : 0.0;
    } else {
        // OJO: esta función devuelve un result, hay que fetch_assoc
        $rsSaldo = $insMainModel->getSaldoProductosMovimientos($row['productos_id']);
        if ($rsSaldo && $rsSaldo->num_rows > 0) {
            $saldoRow = $rsSaldo->fetch_assoc();
            $saldo = isset($saldoRow['saldo']) ? (float)$saldoRow['saldo'] : 0.0;
        } else {
            $saldo = 0.0;
        }
    }

    // Flags del producto
    $impuesto_venta = isset($row['impuesto_venta']) ? (int)$row['impuesto_venta'] : 0;
    $prod_isv1      = isset($row['isv1']) ? (int)$row['isv1'] : 0; // 1 si aplica ISV id=1
    $prod_isv2      = isset($row['isv2']) ? (int)$row['isv2'] : 0; // 1 si aplica ISV id=2

    // Porcentajes actuales (tabla isv)
    $valor_isv1 = 0.0; // id=1 (ej. 15.00)
    $valor_isv2 = 0.0; // id=2 (ej. 18.00)
    $db = $insMainModel->connection();
    if ($db) {
        if ($rs1 = $db->query("SELECT valor FROM isv WHERE isv_id = 1 AND activar = 1 LIMIT 1")) {
            if ($rs1->num_rows > 0) $valor_isv1 = (float)$rs1->fetch_assoc()['valor'];
            $rs1->free();
        }
        if ($rs2 = $db->query("SELECT valor FROM isv WHERE isv_id = 2 AND activar = 1 LIMIT 1")) {
            if ($rs2->num_rows > 0) $valor_isv2 = (float)$rs2->fetch_assoc()['valor'];
            $rs2->free();
        }
    }

    // Si el producto no grava o el flag está en 0 → % = 0
    $porc_isv_id1 = ($impuesto_venta === 1 && $prod_isv1 === 1) ? $valor_isv1 : 0.0;
    $porc_isv_id2 = ($impuesto_venta === 1 && $prod_isv2 === 1) ? $valor_isv2 : 0.0;

    $datos = [
        "nombre"            => $row['nombre'],
        "precio_venta"      => $row['precio_venta'],
        "productos_id"      => $row['productos_id'],
        "impuesto_venta"    => $impuesto_venta,     // 1 = grava, 0 = exento
        "isv1"              => $prod_isv1,          // flag producto
        "isv2"              => $prod_isv2,          // flag producto
        "valor_isv"         => $porc_isv_id1,       // % id=1 (ej. 15.00) o 0
        "valor_isv1"        => $porc_isv_id2,       // % id=2 (ej. 18.00) o 0
        "cantidad_mayoreo"  => $row['cantidad_mayoreo'],
        "precio_mayoreo"    => $row['precio_mayoreo'],
        "saldo"             => $saldo,
        "almacen_id"        => $row['almacen_id'],
        "medida"            => $row['medida'],
        "tipo_producto_id"  => $row['tipo_producto_id'],
        "precio_compra"     => $row['precio_compra']
    ];
}

echo json_encode($datos, JSON_UNESCAPED_UNICODE);