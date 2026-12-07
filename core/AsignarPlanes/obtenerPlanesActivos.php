<?php
// core/AsignarPlanes/obtenerPlanesActivos.php

$peticionAjax = true;

require_once __DIR__ . '/../configGenerales.php';
require_once __DIR__ . '/../mainModel.php';
require_once __DIR__ . '/AsignarPlanesSyncHelper.php';
require_once __DIR__.'/../planes/IzzyPlanComercial.php';

header('Content-Type: application/json; charset=utf-8');

$mainModel = new mainModel();

if (method_exists($mainModel, 'validarSesion')) {
    $validacion = $mainModel->validarSesion();

    if (!empty($validacion['error'])) {
        echo json_encode([
            'success' => false,
            'data' => [],
            'message' => $validacion['mensaje'] ?? 'Sesión inválida'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (!AsignarPlanesSyncHelper::puedeAdministrarAsignaciones($mainModel)) {
    http_response_code(403);
    AsignarPlanesSyncHelper::responder([
        'success' => false,
        'data' => [],
        'message' => 'Sin autorización para consultar asignaciones.'
    ]);
}

$conexion = null;
$stmt = null;

try {
    if (defined('DB_MAIN') && method_exists($mainModel, 'connectToDatabase')) {
        $conexion = $mainModel->connectToDatabase([
            "host" => SERVER,
            "user" => USER,
            "pass" => PASS,
            "name" => DB_MAIN
        ]);
    } else {
        $conexion = $mainModel->connection();
    }

    if (!$conexion) {
        throw new Exception("No se pudo conectar a la base principal.");
    }

    $sql = "
        SELECT 
            p.planes_id, p.nombre, COALESCE(c.producto,'empresarial') producto
        FROM planes p LEFT JOIN izzy_plan_comercial c ON c.planes_id=p.planes_id
        WHERE p.estado = 1
        ORDER BY nombre ASC
    ";

    $stmt = $conexion->prepare($sql);

    if (!$stmt) {
        throw new Exception("No se pudo preparar la consulta: " . $conexion->error);
    }

    $stmt->execute();

    $resultado = $stmt->get_result();
    $planes = [];

    while ($row = $resultado->fetch_assoc()) {
        $planes[] = [
            "planes_id" => (int)$row["planes_id"],
            "nombre" => $row["nombre"],
            "producto" => $row["producto"]
        ];
    }

    $modulos = [];
    $consulta = $conexion->query("SELECT mp.planes_id, m.name, m.descripcion FROM menu_plan mp JOIN menu m USING(menu_id)
        WHERE mp.estado=1 AND m.visible=1 ORDER BY m.orden,m.menu_id");
    foreach ($consulta as $fila) $modulos[(int)$fila['planes_id']][$fila['name']] = $fila['descripcion'];

    $submodulos = [];
    $consulta = $conexion->query("SELECT p.planes_id, m.name, m.descripcion FROM submenu_plan p JOIN submenu m USING(submenu_id)
        WHERE p.estado=1 AND m.visible=1 AND m.name IN ('productos','clientes')");
    foreach ($consulta as $fila) $submodulos[(int)$fila['planes_id']][$fila['name']] = $fila['descripcion'];

    $capacidades = [];
    foreach ($conexion->query('SELECT planes_id,capacidad FROM izzy_plan_capacidades') as $fila) {
        $capacidades[(int)$fila['planes_id']][] = $fila['capacidad'];
    }
    foreach ($planes as &$plan) {
        $id = $plan['planes_id'];
        $raiz = $modulos[$id] ?? [];
        $plan['modulos'] = array_values($raiz);
        $plan['capacidades'] = [];
        if ($plan['producto'] !== 'pos') continue;

        $caps = $capacidades[$id] ?? [];
        foreach ($caps as $capacidad) {
            if (isset(IzzyPlanComercial::CAPACIDADES[$capacidad])) $plan['capacidades'][] = IzzyPlanComercial::CAPACIDADES[$capacidad];
        }
        if (isset($raiz['almacen'], $submodulos[$id]['productos'])) $raiz['productos'] = 'Productos';
        if (isset($raiz['ventas'], $submodulos[$id]['clientes'])) $raiz['clientes'] = 'Clientes';
        if (!in_array('inventario', $caps, true)) unset($raiz['almacen']);
        if (!array_intersect(['cocina','barra'], $caps)) unset($raiz['cocina']);
        $labels = ['facturasRestaurante'=>'Punto de venta','ventas'=>'Facturación y caja','almacen'=>'Inventario'];
        $plan['modulos'] = isset($raiz['facturasRestaurante']) ? ['Dashboard'] : [];
        foreach (IzzyPlanComercial::MENU_POS as $ruta) {
            if (isset($raiz[$ruta])) $plan['modulos'][] = $labels[$ruta] ?? $raiz[$ruta];
        }
    }
    unset($plan);

    echo json_encode([
        'success' => true,
        'data' => $planes
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'data' => [],
        'message' => 'Error en el servidor: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);

} finally {
    if ($stmt) { $stmt->close(); }
    if ($conexion) { $conexion->close(); }
}
