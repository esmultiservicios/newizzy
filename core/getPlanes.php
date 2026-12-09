<?php
$peticionAjax = true;
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/mainModel.php';
require_once __DIR__.'/planes/PlanesSyncHelper.php';

header('Content-Type: text/html; charset=utf-8');
$model = new mainModel();
if (!empty($model->validarSesion()['error'])) {
    http_response_code(401);
    exit;
}

$conexionPlanes = $model->connection();
$base = ($_SESSION['db_cliente'] ?? '') ?: DB_MAIN;
$central = $base === DB_MAIN && PlanesSyncHelper::tablaExiste($conexionPlanes, 'izzy_plan_comercial');
$resultado = $central
    ? $conexionPlanes->query("SELECT p.planes_id,p.nombre,COALESCE(c.producto,'empresarial') producto,
        EXISTS(SELECT 1 FROM izzy_plan_capacidades cap WHERE cap.planes_id=p.planes_id AND cap.capacidad='mesas') mesas
        FROM planes p LEFT JOIN izzy_plan_comercial c ON c.planes_id=p.planes_id WHERE p.estado=1 ORDER BY p.nombre")
    : $model->getPlanesConsulta();

echo '<option value="">Seleccione un plan</option>';
foreach ($resultado as $plan) {
    $esPos = ($plan['producto'] ?? '') === 'pos';
    $producto = $esPos ? 'pos' : 'empresarial';
    $nombre = (string)$plan['nombre'];
    if ($central) $nombre .= $esPos ? ' · IZZY POS' : ' · IZZY Empresarial';
    echo '<option value="'.(int)$plan['planes_id'].'" data-producto="'.$producto.'" data-mesas="'.(int)($plan['mesas'] ?? 0).'">'
        .htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8').'</option>';
}
