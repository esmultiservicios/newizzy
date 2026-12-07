<?php
require_once __DIR__.'/../../core/planes/PlanesSyncHelper.php';
require_once __DIR__.'/../../core/planes/IzzyPlanComercial.php';
require_once __DIR__.'/../../core/planes/IzzyProductoEmpresa.php';

$model = new mainModel();
$base = ($_SESSION['db_cliente'] ?? '') ?: DB_MAIN;
$rol = (int)($_SESSION['privilegio_sd'] ?? 0);
if ($base !== DB_MAIN || $rol !== 1 || IZZY_PUBLIC_DEMO || !empty($model->validarSesion()['error'])
    || !$model->getSubMenuAccesoLoginConsulta($rol, 'productosComerciales')->num_rows) {
    http_response_code(403);
    require __DIR__.'/401-view.php';
    return;
}

$productos = [
    'empresarial'=>['nombre'=>'IZZY Empresarial', 'plantilla'=>'Empresarial', 'icono'=>'fa-building',
        'descripcion'=>'Facturación y gestión empresarial.', 'planes'=>[], 'empresas'=>0, 'activas'=>0, 'modulos'=>[]],
    'pos'=>['nombre'=>'IZZY POS', 'plantilla'=>'Punto de venta', 'icono'=>'fa-shopping-cart',
        'descripcion'=>'Catálogo visual, comercio y restaurante.', 'planes'=>[], 'empresas'=>0, 'activas'=>0, 'modulos'=>[]],
];
$asignados = ['empresarial'=>[], 'pos'=>[]];
$capacidadesPosAsignadas = [];
$catalogoPos = ['dashboard'=>['Dashboard','fa-tachometer-alt','cyan']] + IzzyPlanComercial::MODULOS_POS;
foreach ($catalogoPos as $clave=>[$nombre,$icono,$color]) {
    $productos['pos']['modulos'][$clave] = [$nombre,'fas '.$icono,$color];
}
$coloresFamilia = ['dashboard'=>'cyan','ventas'=>'green','compras'=>'orange','almacen'=>'purple','contabilidad'=>'purple',
    'recursosHumanos'=>'cyan','reportes'=>'gold','configuracion'=>'blue','sistema'=>'blue','facturasRestaurante'=>'green','cocina'=>'rose'];
$errorProductos = false;
try {
    $db = PlanesSyncHelper::conectarPrincipal($model);
    $planes = $db->query("SELECT COALESCE(c.producto,'empresarial') producto,p.nombre,p.estado
        FROM planes p LEFT JOIN izzy_plan_comercial c ON c.planes_id=p.planes_id ORDER BY p.nombre");
    if (!$planes) throw new RuntimeException('No se pudo consultar los planes.');
    foreach ($planes as $fila) $productos[$fila['producto']]['planes'][] = $fila;

    $empresas = $db->prepare("SELECT producto,COUNT(*) total,SUM(activa) activas FROM (
        SELECT CASE WHEN c.producto='pos' AND e.modalidad IS NOT NULL AND s.db<>? THEN 'pos'
                    ELSE 'empresarial' END producto,
               CASE WHEN s.estado=1 AND s.db_imported=1 THEN 1 ELSE 0 END activa
        FROM server_customers s LEFT JOIN izzy_plan_comercial c ON c.planes_id=s.planes_id
        LEFT JOIN izzy_empresa_pos e ON e.server_customers_id=s.server_customers_id AND e.planes_id=s.planes_id
        WHERE s.sistema_id=1 AND s.planes_id>0
    ) empresas_por_familia GROUP BY producto");
    $main = DB_MAIN;
    $empresas->bind_param('s',$main);
    $empresas->execute();
    foreach ($empresas->get_result() as $fila) {
        $productos[$fila['producto']]['empresas'] = (int)$fila['total'];
        $productos[$fila['producto']]['activas'] = (int)$fila['activas'];
    }

    foreach ($db->query("SELECT name,descripcion,icon FROM menu WHERE visible=1 ORDER BY orden,name") as $modulo) {
        $clave = $modulo['name'];
        $productos['empresarial']['modulos'][$clave] = [
            $modulo['descripcion'],$modulo['icon'] ?: 'fas fa-cube',$coloresFamilia[$clave] ?? 'blue'];
    }
    $modulos = $db->query("SELECT DISTINCT COALESCE(c.producto,'empresarial') producto,m.name
        FROM menu_plan mp JOIN menu m USING(menu_id) JOIN planes p USING(planes_id)
        LEFT JOIN izzy_plan_comercial c ON c.planes_id=p.planes_id
        WHERE m.visible=1 AND mp.estado=1 AND p.estado=1
        UNION SELECT DISTINCT 'pos', sm.name FROM submenu sm JOIN submenu_plan sp USING(submenu_id)
        JOIN planes p USING(planes_id) JOIN izzy_plan_comercial c USING(planes_id)
        WHERE c.producto='pos' AND p.estado=1 AND sp.estado=1 AND sm.name IN ('productos','clientes')");
    foreach ($modulos as $modulo) $asignados[$modulo['producto']][$modulo['name']]=true;
    if (isset($asignados['pos']['facturasRestaurante'])) $asignados['pos']['dashboard'] = true;

    $capacidades = $db->query("SELECT DISTINCT h.capacidad FROM izzy_plan_capacidades h
        JOIN planes p USING(planes_id) JOIN izzy_plan_comercial c USING(planes_id)
        WHERE c.producto='pos' AND p.estado=1");
    foreach ($capacidades as $fila) {
        $capacidad = $fila['capacidad'];
        $capacidadesPosAsignadas[$capacidad] = true;
        if (isset($catalogoPos[$capacidad]) && $capacidad !== 'cocina') $asignados['pos'][$capacidad]=true;
    }
} catch (Throwable $e) {
    $errorProductos = true;
    error_log('[Productos comerciales] Código '.(string)$e->getCode());
}

$verPlanes = (bool)$model->getSubMenuAccesoLoginConsulta($rol,'registrarPlanes')->num_rows;
$esc = static fn($valor) => htmlspecialchars((string)$valor,ENT_QUOTES,'UTF-8');
$baseUrl = htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8');
?>
<link rel="stylesheet" href="<?= $baseUrl ?>vistas/plantilla/css/productos-comerciales.css?v=<?= filemtime(__DIR__.'/../plantilla/css/productos-comerciales.css') ?>">
<section class="container-fluid py-4 productos-comerciales" aria-labelledby="productos-comerciales-titulo">
    <nav class="breadcrumb-container" aria-label="Ruta de navegación">
        <ol class="breadcrumb-harmony">
            <li class="breadcrumb-item"><i class="fas fa-tools breadcrumb-icon" aria-hidden="true"></i> Sistema</li>
            <li class="breadcrumb-separator" aria-hidden="true">/</li>
            <li class="breadcrumb-item active" aria-current="page">Productos comerciales</li>
        </ol>
    </nav>
    <header class="pc-heading">
        <span class="pc-family-icon"><i class="fas fa-layer-group" aria-hidden="true"></i></span>
        <div><h1 id="productos-comerciales-titulo">Productos comerciales</h1>
        <p>Consulta las familias, sus plantillas y las empresas asignadas.</p></div>
    </header>
    <?php if ($errorProductos): ?>
        <p class="alert alert-warning" role="status">No se pudieron consultar las cifras de planes y empresas.</p>
    <?php else: ?>
        <div class="pc-core"><i class="fas fa-layer-group" aria-hidden="true"></i><div><strong>IZZY Core</strong><span>Servicios y motor de facturación compartidos</span></div></div>
    <?php endif; ?>
    <div class="pc-grid">
        <?php foreach ($productos as $codigo=>$producto): ?>
            <article class="pc-card<?= $codigo === 'pos' ? ' pc-card-pos' : '' ?>">
                <header class="pc-heading">
                    <span class="pc-family-icon"><i class="fas <?= $producto['icono'] ?>" aria-hidden="true"></i></span>
                    <div><h2><?= $producto['nombre'] ?></h2><p><?= $producto['descripcion'] ?></p></div>
                </header>
                <div class="pc-card-detail">
                    <div class="pc-metadata">
                        <dl>
                            <dt><i class="fas fa-window-maximize" aria-hidden="true"></i> Plantilla</dt><dd><?= $producto['plantilla'] ?></dd>
                            <dt><i class="fas fa-layer-group" aria-hidden="true"></i> Planes</dt><dd><?= $errorProductos ? '—' : count($producto['planes']) ?></dd>
                            <dt><i class="fas fa-building" aria-hidden="true"></i> Empresas asignadas</dt><dd><?= $errorProductos ? '—' : $producto['empresas'] ?></dd>
                            <dt><i class="fas fa-check-circle" aria-hidden="true"></i> Empresas activas</dt><dd><?= $errorProductos ? '—' : $producto['activas'] ?></dd>
                        </dl>
                        <?php if ($verPlanes): ?>
                        <a class="btn btn-primary pc-action" href="<?= $baseUrl ?>registrarPlanes/?producto=<?= $codigo ?>">
                            <i class="fas fa-layer-group" aria-hidden="true"></i><span>Ver planes</span>
                        </a>
                        <?php endif; ?>
                        <?php if (!$errorProductos && $producto['planes']): ?>
                        <details class="pc-plan-list"><summary>Planes registrados</summary><ul class="mb-0">
                            <?php foreach ($producto['planes'] as $plan): ?><li><?= $esc($plan['nombre']) ?><?= (int)$plan['estado'] === 1 ? '' : ' · Inactivo' ?></li><?php endforeach; ?>
                        </ul></details>
                        <?php endif; ?>
                    </div>
                    <section class="pc-modules" aria-label="Módulos del producto">
                        <h3><i class="fas fa-th-large" aria-hidden="true"></i><span>Módulos del producto</span></h3>
                        <ul>
                            <?php foreach ($producto['modulos'] as $clave=>[$nombre,$icono,$color]): ?>
                                <li data-module="<?= $esc($clave) ?>">
                                    <i class="<?= $esc($icono) ?> pc-color-<?= $esc($color) ?>" aria-hidden="true"></i><span><?= $esc($nombre) ?></span>
                                    <?php if (isset($asignados[$codigo][$clave])): ?>
                                        <span class="pc-assigned" title="Configurado en al menos un plan activo"><i class="fas fa-check" aria-hidden="true"></i><span class="sr-only">Configurado</span></span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if (!$producto['modulos']): ?><p class="pc-note">No se pudo consultar el catálogo institucional.</p><?php endif; ?>
                        <?php if ($asignados[$codigo]): ?><p class="pc-note"><i class="fas fa-check" aria-hidden="true"></i> Configurado en algún plan activo.</p><?php endif; ?>
                    </section>
                </div>
                <?php if ($codigo === 'pos'): ?>
                <details class="pc-capabilities">
                    <summary><i class="fas fa-sliders-h" aria-hidden="true"></i> Capacidades configurables</summary>
                    <ul>
                        <?php foreach (IzzyPlanComercial::CAPACIDADES as $clave=>$nombre): ?>
                            <li><i class="fas <?= isset($capacidadesPosAsignadas[$clave]) ? 'fa-check-circle' : 'fa-circle' ?>" aria-hidden="true"></i><?= $esc($nombre) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </details>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>
