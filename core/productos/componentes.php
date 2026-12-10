<?php
declare(strict_types=1);

$peticionAjax = true;
require_once __DIR__.'/../configGenerales.php';
require_once __DIR__.'/../productosFormulario.php';
require_once __DIR__.'/../services/IzzyUnidadesProducto.php';
require_once __DIR__.'/../services/IzzyRecetas.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$estado = izzyAutorizarFormularioProducto(false);
if ($estado !== 200) {
    http_response_code($estado);
    echo '[]';
    exit;
}
$modelo = new mainModel();
$conexionIngredientes = $modelo->connection();
$ingredientes = $conexionIngredientes->execute_query(
    'SELECT p.productos_id,p.nombre,p.medida_id,p.precio_compra,m.nombre unidad
     FROM productos p JOIN medida m USING(medida_id)
     WHERE p.empresa_id=? AND p.estado=1 AND p.tipo_producto_id<>2 ORDER BY p.nombre,p.productos_id',
    [(int)$_SESSION['empresa_id_sd']]
)->fetch_all(MYSQLI_ASSOC);
$medidas = array_column($conexionIngredientes->query(
    'SELECT medida_id,nombre FROM medida WHERE estado=1'
)->fetch_all(MYSQLI_ASSOC),'nombre','medida_id');
$unidadPorProducto = (new IzzyUnidadesProducto($conexionIngredientes, (int)$_SESSION['empresa_id_sd']))->catalogo();
$porUnidad = [];
foreach (array_unique(array_column($ingredientes,'medida_id')) as $base) {
    foreach ($medidas as $id => $nombre) {
        try {
            if ((int)$base === (int)$id || strcasecmp((string)($medidas[$base] ?? ''),$nombre) === 0) {
                $porUnidad[$base][$id] = '1.000000';
            } elseif (isset($medidas[$base])) {
                $porUnidad[$base][$id] = IzzyInventario::decimal(
                    IzzyRecetas::convertir(1_000_000,(int)$id,(int)$base,$medidas)
                );
            }
        } catch (DomainException) {
            // Unidades de otra dimensión quedan fuera de la estimación.
        }
    }
}
echo json_encode(['productos'=>$ingredientes,'equivalencias'=>$unidadPorProducto,'factores'=>$porUnidad],
    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
