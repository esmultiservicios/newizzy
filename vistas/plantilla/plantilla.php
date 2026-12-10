<?php
if(!isset($_SESSION)){ 
    session_start(['name'=>'SD']); 
}

$izzyAssetVersion = static function (string $relativePath): string {
    $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
    $projectRoot = dirname(__DIR__, 2);
    $absolutePath = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

    if (is_file($absolutePath)) {
        $modifiedAt = filemtime($absolutePath);
        if ($modifiedAt !== false) {
            return (string) $modifiedAt;
        }
    }

    return '1';
};

$serverUrlSafe = htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8');

require_once dirname(__DIR__, 2).'/core/IzzyRutasPos.php';
$rutaSolicitada = '';

if (is_string($_GET['views'] ?? null)) {
    $rutaSolicitada = trim((string)$_GET['views'], '/');
}

$partesRuta = $rutaSolicitada !== ''
    ? explode('/', $rutaSolicitada)
    : [];

$rutaHttp = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$baseHttp = (string)parse_url(SERVERURL, PHP_URL_PATH);
$rutaRelativa = str_starts_with($rutaHttp, $baseHttp) ? trim(substr($rutaHttp, strlen($baseHttp)), '/') : '';
$posCanonico = $rutaRelativa === 'pos' || str_starts_with($rutaRelativa, 'pos/');
if ($posCanonico) {
    $partesRuta = array_slice(explode('/', $rutaRelativa), 1);
    $slug = $partesRuta[0] ?? 'dashboard';
    $partesRuta[0] = array_search($slug, IzzyRutasPos::catalogo(), true) ?: 'ruta-pos-desconocida';
}
$vistaSolicitada = $partesRuta[0] ?? '';

$esRutaPublicaInicial =
    $vistaSolicitada === '' ||
    $vistaSolicitada === 'login' ||
    $vistaSolicitada === 'index';

$sesionValida =
    isset($_SESSION['token_sd']) &&
    isset($_SESSION['user_sd']) &&
    $_SESSION['user_sd'] !== null &&
    $_SESSION['user_sd'] !== '';

$modoSoloLecturaPagoActivo =
    $sesionValida &&
    isset($_SESSION['modo_solo_lectura_pago']) &&
    $_SESSION['modo_solo_lectura_pago'] === 'SI';

if (!$esRutaPublicaInicial && !$sesionValida) {
    header('Location: ' . SERVERURL . 'login/');
    exit;
}
    $peticionAjax = false;
    require_once "./controladores/vitasControlador.php";
    $vt = new vistasControlador();
    $consultaOriginal = [];
    parse_str((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY), $consultaOriginal);
    $entornoSolicitado = ($posCanonico || ($consultaOriginal['entorno'] ?? '') === 'pos' || $vistaSolicitada === 'facturasRestaurante') && $sesionValida && $izzyProducto['producto'] !== 'pos';
    $rolEntorno = (int)($_SESSION['privilegio_sd'] ?? 0);
    $capacidadesRestaurante = array_keys(IzzyPlanComercial::CAPACIDADES);
    $productoPos = $izzyProducto['producto'] === 'pos';
    $inicioPos = $sesionValida && ($productoPos || $entornoSolicitado)
        && ($esRutaPublicaInicial || ($vistaSolicitada === 'dashboard' && ($consultaOriginal['inicio_pos'] ?? '') === '1'));
    $modeloEntrada = new mainModel();
    $accesoRestaurante = $entornoSolicitado
        && $modeloEntrada->getMenuAccesoLoginConsulta($rolEntorno, 'facturasRestaurante')->num_rows > 0;
    $izzyContextoRestaurante = $accesoRestaurante && ($inicioPos
        || IzzyProductoEmpresa::permiteRutaPos($modeloEntrada->connection(), $vistaSolicitada, ['capacidades'=>$capacidadesRestaurante]));
    $inicioPos = $inicioPos && ($productoPos || $izzyContextoRestaurante);
    $vistasR = $vistaSolicitada === '' ? 'login' : $vt->getVistasControlador($vistaSolicitada);
    if ($inicioPos || (($productoPos || $izzyContextoRestaurante) && $vistaSolicitada === 'dashboard')) {
        $modeloEntrada = new mainModel();
        if ($modeloEntrada->getMenuAccesoLoginConsulta($rolEntorno, 'dashboard')->num_rows) {
            if ($vistaSolicitada !== 'dashboard' || isset($consultaOriginal['inicio_pos'])) {
                header('Location: '.IzzyRutasPos::url('dashboard'));
                exit;
            }
            $vistasR = './vistas/contenido/dashboard-pos-view.php';
            $partesRuta[0] = 'dashboard-pos';
        } elseif ($inicioPos) {
            require_once __DIR__.'/modulos/DynamicNavbar.php';
            $contexto = $productoPos ? $izzyProducto : ['capacidades'=>$capacidadesRestaurante];
            $menu = new DynamicNavbar(IzzyPlanComercial::MENU_POS, $contexto['capacidades']);
            foreach ($menu->rutasNavegables($modeloEntrada, $rolEntorno) as $rutaPos) {
                if (!IzzyProductoEmpresa::permiteRutaPos($modeloEntrada->connection(), $rutaPos, $contexto)
                    || $vt->getVistasControlador($rutaPos) !== './vistas/contenido/'.$rutaPos.'-view.php') continue;
                header('Location: '.IzzyRutasPos::url($rutaPos));
                exit;
            }
            http_response_code(403);
            $vistasR = './vistas/contenido/401-view.php';
        } else {
            http_response_code(403);
            $vistasR = './vistas/contenido/401-view.php';
        }
    }
$izzyPanelPos = IzzyRutasPos::panel($vistaSolicitada);
if ($izzyPanelPos !== null) {
    $modeloPos = new mainModel();
    $rolPos = (int)($_SESSION['privilegio_sd'] ?? 0);
    $capacidadesPos = $izzyContextoRestaurante ? $capacidadesRestaurante : $izzyProducto['capacidades'];
    $operacionPos = $modeloPos->getMenuAccesoLoginConsulta($rolPos, 'facturasRestaurante')->num_rows > 0;
    $autorizadoPos = match ($izzyPanelPos) {
        'mesas' => $izzyContextoRestaurante || IzzyProductoEmpresa::usaMesas($izzyProducto),
        'comandas' => in_array('comandas',$capacidadesPos,true),
        'produccion' => in_array($rolPos,[1,2],true) && (bool)array_intersect(['recetas','produccion'],$capacidadesPos),
        'inventario' => in_array('inventario',$capacidadesPos,true) && $modeloPos->getSubMenuAccesoLoginConsulta($rolPos,'inventario')->num_rows > 0,
        'clientes' => $modeloPos->getSubMenuAccesoLoginConsulta($rolPos,'clientes')->num_rows > 0,
        'combos' => in_array('combos',$capacidadesPos,true) && $modeloPos->puedeGestionarRestaurante('combos'),
        'promociones' => (bool)array_intersect(['promociones','ofertas'],$capacidadesPos) && $modeloPos->puedeGestionarRestaurante('promociones'),
        'configuracion' => $modeloPos->puedeGestionarRestaurante('configuracion')
    };
    if (($izzyProducto['producto'] === 'pos' || $izzyContextoRestaurante) && $operacionPos && $autorizadoPos && $modeloPos->puedeAbrirModuloPos($vistaSolicitada)) {
        $vistasR = in_array($izzyPanelPos,['combos','promociones','configuracion'],true)
            ? './vistas/contenido/gestion-pos-view.php' : (in_array($izzyPanelPos,['mesas','comandas'],true)
                ? './vistas/contenido/salon-pos-view.php' : './vistas/contenido/administracion-pos-view.php');
    } else {
        http_response_code(403);
        $vistasR = './vistas/contenido/401-view.php';
    }
}

if ($izzyProducto['producto'] === 'pos' && (
    !$inicioPos && !IzzyProductoEmpresa::permiteRutaPos((new mainModel())->connection(), $vistaSolicitada, $izzyProducto)
)) {
    http_response_code(403);
    $vistasR = './vistas/contenido/401-view.php';
}
$izzyVistaRestaurante = $vistasR === './vistas/contenido/facturasRestaurante-view.php';
$izzyDashboardPos = $vistasR === './vistas/contenido/dashboard-pos-view.php';
$izzyClientePos = $izzyProducto['producto'] === 'pos';
$izzyVolverEmpresarial = null;
if (($izzyVistaRestaurante || $izzyContextoRestaurante) && !$izzyClientePos) {
    if ($modeloEntrada->getMenuAccesoLoginConsulta($rolEntorno, 'dashboard')->num_rows) {
        $izzyVolverEmpresarial = SERVERURL.'dashboard/';
    } else {
        require_once __DIR__.'/modulos/DynamicNavbar.php';
        foreach ((new DynamicNavbar())->rutasNavegables($modeloEntrada, $rolEntorno) as $rutaEmpresarial) {
            if ($vt->getVistasControlador($rutaEmpresarial) !== './vistas/contenido/'.$rutaEmpresarial.'-view.php') continue;
            $izzyVolverEmpresarial = SERVERURL.$rutaEmpresarial.'/';
            break;
        }
    }
}
$izzyNavegacionOperativa = $izzyClientePos || $izzyVistaRestaurante || $izzyContextoRestaurante;
if (($entornoSolicitado && !$izzyContextoRestaurante)
    || ($posCanonico && !isset(IzzyRutasPos::catalogo()[$vistaSolicitada]))) {
    http_response_code(403);
    $vistasR = './vistas/contenido/401-view.php';
}
if ($sesionValida && ($izzyNavegacionOperativa || $posCanonico)) {
    require_once dirname(__DIR__, 2).'/core/IzzyNavigationPermissions.php';
    if (!IzzyNavigationPermissions::autorizado()) {
        http_response_code(403);
        $vistasR = './vistas/contenido/401-view.php';
    }
}
if ($izzyNavegacionOperativa && isset(IzzyRutasPos::catalogo()[$vistaSolicitada])
    && $vistasR !== './vistas/contenido/401-view.php'
    && in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET','HEAD'], true)) {
    $consultaCanonica = $consultaOriginal;
    unset($consultaCanonica['entorno'], $consultaCanonica['inicio_pos'], $consultaCanonica['views']);
    $destino = IzzyRutasPos::url($vistaSolicitada, $consultaCanonica, array_slice($partesRuta, 1));
    if ($rutaHttp !== parse_url($destino, PHP_URL_PATH) || $consultaCanonica !== $consultaOriginal) {
        header('Location: '.$destino);
        exit;
    }
}
$izzyRutaOperativa = static fn(string $ruta, array $consulta = []): string => $izzyNavegacionOperativa
    ? IzzyRutasPos::url($ruta, $consulta)
    : SERVERURL.$ruta.'/'.($consulta ? '?'.http_build_query($consulta) : '');
// La pantalla vinculada conserva su documento propio después de validar el acceso POS.
if ($posCanonico && $vistasR === './vistas/contenido/cocina-view.php') {
    return require dirname(__DIR__, 2).'/cocina/index.php';
}
$izzySinMesas = $izzyVistaRestaurante && $izzyProducto['producto'] === 'pos' && !IzzyProductoEmpresa::usaMesas($izzyProducto);
$izzySinPreparacion = $izzyVistaRestaurante && $izzyProducto['producto'] === 'pos'
    && !array_intersect(['cocina','barra'], $izzyProducto['capacidades']);
$izzyConfiguracionRestaurante = null;
if ($vistasR === './vistas/contenido/facturasRestaurante-view.php') {
    require_once dirname(__DIR__, 2).'/core/facturasRestaurante/facturasRestauranteModelo.php';
    $izzyConfiguracionRestaurante = (new facturasRestauranteModelo())->obtenerConfiguracionOperacion();
    if ($izzySinMesas) $izzyConfiguracionRestaurante['usar_mesas'] = 0;
    if ($izzySinPreparacion) $izzyConfiguracionRestaurante['usar_comandas'] = 0;
}
// The renderer and client share the same route catalog.
$vistasConCicloIzzy = [
    'dashboard'=>['dashboard-view.php','dashboard-pos-view.php'],
    'productos'=>['productos-view.php'], 'clientes'=>['clientes-view.php'],
    'facturas'=>['facturas-view.php'], 'cotizacion'=>['cotizacion-view.php'], 'facturaCompras'=>['facturaCompras-view.php'], 'asistencia'=>['asistencia-view.php'], 'cajas'=>['cajas-view.php'], 'inventario'=>['inventario-view.php'],
    'posMesas'=>['salon-pos-view.php'], 'posComandas'=>['salon-pos-view.php'],
    'posProduccion'=>['administracion-pos-view.php'], 'posInventario'=>['administracion-pos-view.php'],
    'posClientes'=>['administracion-pos-view.php'], 'posCombos'=>['gestion-pos-view.php'],
    'posPromociones'=>['gestion-pos-view.php'], 'posConfiguracion'=>['gestion-pos-view.php']
];
$izzyNavegacionParcial = !$modoSoloLecturaPagoActivo
    && in_array(basename($vistasR), $vistasConCicloIzzy[$vistaSolicitada] ?? [], true);
$izzyScriptModulo = ['facturas-view.php'=>'facturas','cotizacion-view.php'=>'cotizacion','facturaCompras-view.php'=>'facturaCompras','cajas-view.php'=>'cajas','inventario-view.php'=>'inventario'][basename($vistasR)] ?? '';
$izzyModalesVista = in_array($izzyScriptModulo, ['facturas','inventario','cotizacion','facturaCompras'], true)
    ? __DIR__."/../contenido/modals/$izzyScriptModulo.php" : null;
$izzyPantallaCompartida = $izzyNavegacionOperativa && ($izzyNavegacionParcial || in_array(basename($vistasR),[
    'administracion-pos-view.php','gestion-pos-view.php','salon-pos-view.php'
],true)) && (new mainModel())->puedeGestionarRestaurante('configuracion');
$izzyDocumentoConPie = in_array($izzyScriptModulo, ['facturas','cotizacion','facturaCompras'], true);
$izzyIdCuerpo = ['facturas'=>'view_bill','cotizacion'=>'view_quote'][$izzyScriptModulo] ?? '';
$izzyNombreVista = pathinfo($vistasR, PATHINFO_FILENAME);
$izzyNombreVista = preg_replace('/-view$/', '', $izzyNombreVista);
$izzyTitulosVista = ['dashboard'=>'Dashboard', 'facturas'=>'Facturas', 'facturasRestaurante'=>'Punto de venta',
    'cotizacion'=>'Cotización', 'facturaCompras'=>'Factura de compras', 'cajas'=>'Caja', 'inventario'=>'Inventario'];
$izzyTituloVista = $izzyTitulosVista[$izzyNombreVista] ?? ucfirst(str_replace('-', ' ', preg_replace('/([a-z])([A-Z])/', '$1 $2', $izzyNombreVista)));
$izzyTituloAtributo = ' data-izzy-titulo="'.htmlspecialchars($izzyTituloVista, ENT_QUOTES, 'UTF-8').'"';
$izzyScriptAtributo = $izzyTituloAtributo.($izzyScriptModulo === '' ? '' : ' data-izzy-modulo="'.$izzyScriptModulo.
    '" data-izzy-script="'.$serverUrlSafe.'core/izzy-vista-script.php?modulo='.$izzyScriptModulo.
    '&amp;v='.$izzyAssetVersion("ajax/js/$izzyScriptModulo.php").'" data-izzy-cuerpo="'.$izzyIdCuerpo.'"');
if ($sesionValida) {
    require_once dirname(__DIR__, 2).'/core/IzzyNavigationPermissions.php';
}
$izzyEntornoVista = $izzyClientePos ? 'pos' : ($izzyNavegacionOperativa ? 'restaurante' : 'empresarial');
if ($sesionValida && ($_SERVER['HTTP_X_IZZY_VISTA'] ?? '') === 'operacion-pos') {
    header('Cache-Control: private, no-store');
    if (!$izzyNavegacionParcial || http_response_code() >= 400 || $izzyEntornoVista !== ($_SERVER['HTTP_X_IZZY_ENTORNO'] ?? '')
        || !IzzyNavigationPermissions::autorizado()) {
        http_response_code(204);
        return;
    }
    header('X-Izzy-Vista: operacion-pos');
    header('X-Izzy-Contexto: '.(IzzyNavigationPermissions::snapshot('all', $izzyProducto)['context'] ?? ''));
    $ruta=$partesRuta;
    echo '<div id="izzy-contenido-parcial"'.$izzyScriptAtributo.'>';
    require $vistasR;
    if ($izzyModalesVista) require_once $izzyModalesVista;
    echo '</div>';
    return;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="description" content="" />
    <meta name="author" content="" />
    <script>
        const izzySidebarPreferences = (() => {
            const dock = matchMedia('(min-width: 768px)');
            const tablet = matchMedia('(min-width: 768px) and (max-width: 1199px)');
            const pos = <?= $izzyNavegacionOperativa ? 'true' : 'false' ?>;
            const cuenta = <?= json_encode((int)($_SESSION['server_customers_id'] ?? 0).'.'.(int)($_SESSION['empresa_id_sd'] ?? 0).'.'.(int)($_SESSION['user_sd'] ?? 0)) ?>;
            const clavePos = <?= $izzyClientePos ? "'izzy.sidebar.pos.'" : "'izzy.sidebar.restaurante.'" ?> + cuenta;
            const keys = pos ? {desktop: clavePos + '.compact'}
                : {desktop: 'izzy.sidebar.compact', mobile: 'izzy.sidebar.mobile.compact'};
            const preferences = {desktop: null, mobile: false};
            for (const [mode, key] of Object.entries(keys)) {
                try {
                    const almacenada = localStorage.getItem(key);
                    if (almacenada !== null) preferences[mode] = almacenada === '1';
                } catch {}
            }
            const mode = () => dock.matches ? 'desktop' : 'mobile';
            const compact = () => preferences[mode()] ?? (pos && tablet.matches);
            const apply = () => {
                document.documentElement.classList.toggle('izzy-sidebar-compact', compact());
            };
            apply();
            dock.addEventListener('change', apply);
            tablet.addEventListener('change', apply);
            return {
                dock, compact, pos,
                toggle() {
                    const current = mode();
                    preferences[current] = !compact();
                    try { if (keys[current]) localStorage.setItem(keys[current], preferences[current] ? '1' : '0'); } catch {}
                    apply();
                }
            };
        })();
    </script>
    <title><?php echo htmlspecialchars($sesionValida && $izzyTituloVista !== '' ? $izzyTituloVista.' | IZZY' : COMPANY, ENT_QUOTES, 'UTF-8');?></title>
    <link href="<?php echo $serverUrlSafe; ?>ajax/bootstrap/css/bootstrap.min.css?v=<?php echo rawurlencode($izzyAssetVersion('ajax/bootstrap/css/bootstrap.min.css')); ?>" rel="stylesheet" crossorigin="anonymous" />
    <link href="<?php echo $serverUrlSafe; ?>ajax/bootstrap/css/dataTables.bootstrap4.min.css?v=<?php echo rawurlencode($izzyAssetVersion('ajax/bootstrap/css/dataTables.bootstrap4.min.css')); ?>" rel="stylesheet" crossorigin="anonymous" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/styles.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/styles.css')); ?>" rel="stylesheet" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/izzy-pos-visual.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/izzy-pos-visual.css')); ?>" rel="stylesheet" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/my_style.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/my_style.css')); ?>" rel="stylesheet" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/pagos.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/pagos.css')); ?>" rel="stylesheet" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/facturasMovil.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/facturasMovil.css')); ?>" rel="stylesheet" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/main_cards.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/main_cards.css')); ?>" rel="stylesheet" />
    <link href="<?php echo $serverUrlSafe; ?>ajax/bootstrap/css/bootstrap-select.min.css?v=<?php echo rawurlencode($izzyAssetVersion('ajax/bootstrap/css/bootstrap-select.min.css')); ?>" rel="stylesheet" crossorigin="anonymous" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/select2.min.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/select2.min.css')); ?>" rel="stylesheet">
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/select2-izzy.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/select2-izzy.css')); ?>" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo $serverUrlSafe; ?>fontawesome/css/all.min.css?v=<?php echo rawurlencode($izzyAssetVersion('fontawesome/css/all.min.css')); ?>">
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/notyf.min.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/notyf.min.css')); ?>" rel="stylesheet" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/notyf-premium.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/notyf-premium.css')); ?>" rel="stylesheet" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/izzy-nav-premium.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/izzy-nav-premium.css')); ?>" rel="stylesheet" />
    <link rel="shortcut icon" href="<?php echo $serverUrlSafe; ?>vistas/plantilla/img/icono.png?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/img/icono.png')); ?>">

    <style>.perm-hidden { display: none !important; } .sb-topnav.nav-loading .link { visibility: hidden; }</style>

    <script src="<?= $serverUrlSafe ?>vistas/plantilla/js/fullscreen.js?v=<?= $izzyAssetVersion('vistas/plantilla/js/fullscreen.js') ?>"></script>
    <?php if ($izzyVistaRestaurante || ($izzyNavegacionParcial && $izzyNavegacionOperativa) || in_array($vistasR,['./vistas/contenido/administracion-pos-view.php','./vistas/contenido/gestion-pos-view.php'],true)): ?>
        <?php foreach (['facturasRestaurante','restaurante-workspace','nota_credito'] as $estilo): ?>
            <link rel="stylesheet" href="<?= $serverUrlSafe ?>vistas/plantilla/css/<?= $estilo ?>.css?v=<?= $izzyAssetVersion("vistas/plantilla/css/$estilo.css") ?>">
        <?php endforeach; ?>
    <?php endif; ?>
    <script defer src="<?= $serverUrlSafe ?>vistas/plantilla/js/izzy-ciclo-vista.js?v=<?= $izzyAssetVersion('vistas/plantilla/js/izzy-ciclo-vista.js') ?>"></script>
    <?php if ($izzyNavegacionParcial): ?>
        <link rel="stylesheet" href="<?= $serverUrlSafe ?>vistas/plantilla/css/dashboard-pos.css?v=<?= $izzyAssetVersion('vistas/plantilla/css/dashboard-pos.css') ?>">
        <script defer src="<?= $serverUrlSafe ?>vistas/plantilla/js/navegacion-parcial.js?v=<?= $izzyAssetVersion('vistas/plantilla/js/navegacion-parcial.js') ?>"></script>
    <?php endif; ?>
    <link rel="stylesheet" href="<?= $serverUrlSafe ?>vistas/plantilla/css/izzy-shell.css?v=<?= $izzyAssetVersion('vistas/plantilla/css/izzy-shell.css') ?>">
</head>

<body<?= $izzyIdCuerpo !== '' ? ' id="'.$izzyIdCuerpo.'"' : '' ?> class="sb-nav-fixed<?= !in_array($vistasR,['login','404'],true) ? ' izzy-shell' : '' ?><?php echo $modoSoloLecturaPagoActivo ? ' izzy-payment-readonly' : ''; ?><?= $izzyVistaRestaurante ? ' vista-facturacion-restaurante rs-visual-workspace izzy-pos-workspace rs-mobile-assistant-enabled' : '' ?><?= $izzyClientePos ? ' izzy-experiencia-pos' : '' ?><?= $izzyNavegacionOperativa ? ' izzy-navegacion-operativa' : '' ?><?= $izzySinMesas ? ' rs-modo-venta-directa' : '' ?><?= $izzySinPreparacion ? ' rs-sin-comandas' : '' ?>"
<?= $izzyVistaRestaurante ? ' data-rs-mobile-step="'.(empty($izzyConfiguracionRestaurante['usar_mesas']) ? 'productos' : 'servicio').'"' : '' ?>
<?= $izzyNavegacionOperativa ? ' data-pos-navegacion' : '' ?>
<?php if (!empty($_SESSION['user_sd'])):
    $_SESSION['izzy_activity_csrf'] ??= bin2hex(random_bytes(32)); ?>
    data-session-activity="<?= htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') ?>core/renovar_sesion.php"
    data-session-activity-token="<?= htmlspecialchars($_SESSION['izzy_activity_csrf'], ENT_QUOTES, 'UTF-8') ?>"
<?php endif; ?>>
    <?php
    if($vistasR=="login" || $vistasR=="404"):
        if($vistasR=="login"){
            require_once "./vistas/contenido/login-view.php";
        }else{
            require_once "./vistas/contenido/404-view.php";
        } 
    else:		   
        require_once "./controladores/loginControlador.php";
        $lc = new loginControlador();
        if(!isset($_SESSION['token_sd']) || !isset($_SESSION['user_sd'])){
            $lc->forzar_cierre_sesion_controlador();
        }   
        $ruta = array_map(static fn($parte) => htmlspecialchars($parte, ENT_QUOTES, 'UTF-8'), $partesRuta);
    ?>

    <?php
    $nombre_db_final = (string)$GLOBALS['db'];
    if (DB_PREFIX !== null && str_starts_with($nombre_db_final, DB_PREFIX . "_")) {
        $nombre_db_final = substr($nombre_db_final, strlen(DB_PREFIX) + 1);
    }
    if (isset($_SESSION['modo_soporte']) && $_SESSION['modo_soporte'] === "SI") {
        echo '<div class="modo_soporte">
                <i class="fas fa-headset fa-lg"></i>
                <span>MODO SOPORTE ACTIVO - CLIENTE: '.htmlspecialchars($nombre_db_final, ENT_QUOTES, 'UTF-8').'</span>
            </div>';
    }
    ?>

    <?php require_once "./vistas/plantilla/modulos/navbartop.php";?>

    <div id="layoutSidenav">
        <div id="layoutSidenav_nav">
            <?php require __DIR__.'/modulos/'.($izzyNavegacionOperativa ? 'navbarlateral-pos.php' : 'navbarlateral.php'); ?>
        </div>

        <?php require __DIR__.'/modulos/permisos-navegacion.php'; ?>
        <div id="layoutSidenav_content">
            <?php require __DIR__.'/modulos/footer.php'; ?>
            <?php if ($modoSoloLecturaPagoActivo): ?>
                <div class="izzy-payment-readonly-banner" role="status" aria-live="polite">
                    <div class="izzy-payment-readonly-banner-copy">
                        <span class="izzy-payment-readonly-banner-icon" aria-hidden="true">
                            <i class="fas fa-exclamation-triangle"></i>
                        </span>
                        <div>
                            <strong>Cuenta con pago pendiente · Modo consulta</strong>
                            <span>Puede consultar toda la información del sistema, pero las acciones que modifican datos permanecerán deshabilitadas hasta regularizar el pago.</span>
                            <span class="izzy-payment-readonly-contact">
                                Por ahora, el pago se gestiona por WhatsApp al
                                <a href="https://wa.me/50489136844"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   data-izzy-payment-readonly-allowed="1"
                                   aria-label="Contactar por WhatsApp al +504 8913-6844">
                                    <i class="fab fa-whatsapp" aria-hidden="true"></i>
                                    <strong>+504 8913-6844</strong>
                                </a>.
                            </span>
                        </div>
                    </div>
                    <a href="<?php echo htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8'); ?>DetallesFacturacion/"
                       class="btn btn-warning izzy-payment-readonly-banner-action"
                       data-izzy-payment-readonly-allowed="1">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>Ver facturación</span>
                    </a>
                </div>
            <?php endif; ?>

            <main id="izzy-area-trabajo" data-izzy-base="<?= $serverUrlSafe ?>"
                data-izzy-mapa-pos="<?= htmlspecialchars(json_encode(IzzyRutasPos::catalogo()), ENT_QUOTES, 'UTF-8') ?>"
                data-izzy-rutas="<?= htmlspecialchars(implode(' ', array_keys($vistasConCicloIzzy)), ENT_QUOTES, 'UTF-8') ?>" data-izzy-entorno="<?= htmlspecialchars($izzyEntornoVista,ENT_QUOTES,'UTF-8') ?>">
                <?php if ($izzyNavegacionParcial || $izzyDocumentoConPie): ?><div id="izzy-contenido-parcial"<?= $izzyScriptAtributo ?>><?php endif; ?>
                <?php 			
                require_once htmlspecialchars($vistasR, ENT_QUOTES, 'UTF-8');
                if ($izzyModalesVista) require_once $izzyModalesVista;
                ?>
                <?php if ($izzyNavegacionParcial || $izzyDocumentoConPie): ?></div><?php endif; ?>

            </main>
            <?php
            $izzyBarraModulo = "./vistas/plantilla/modulos/".htmlspecialchars($ruta[0], ENT_QUOTES, 'UTF-8').".php";
            if (!$izzyDocumentoConPie && is_file($izzyBarraModulo)) require_once $izzyBarraModulo;
            if ($izzyNavegacionParcial || $izzyDocumentoConPie) echo '<div data-izzy-pie-slot></div>';
            ?>
        </div>
    </div>

    <?php 
    if(is_file("./vistas/contenido/modals/".htmlspecialchars($ruta[0], ENT_QUOTES, 'UTF-8').".php")){
        require_once "./vistas/contenido/modals/".htmlspecialchars($ruta[0], ENT_QUOTES, 'UTF-8').".php"; 
    }       
    require_once "./vistas/contenido/modals/vistasModals.php";   
    require_once "./vistas/plantilla/modulos/script.php";
    if ($izzyNavegacionOperativa && ($izzyNavegacionParcial || in_array(basename($vistasR), [
        'administracion-pos-view.php', 'gestion-pos-view.php', 'salon-pos-view.php'
    ], true))) {
        if ($izzyPantallaCompartida) require './vistas/contenido/modals/pantallaCliente.php';
        foreach (['restaurante-admin','salon-pos'] as $scriptPos) {
            $archivoPos = "vistas/plantilla/js/$scriptPos.js";
            echo '<script defer src="'.$serverUrlSafe.$archivoPos.'?v='.$izzyAssetVersion($archivoPos).'"></script>';
        }
        echo '<script defer src="'.$serverUrlSafe.'vistas/plantilla/js/gestion-pos.js?v='.$izzyAssetVersion('vistas/plantilla/js/gestion-pos.js').'"></script>';
    }
    if ($izzyVistaRestaurante || $izzyNavegacionOperativa) {
        $archivoMenuQr = 'vistas/plantilla/js/menu-digital.js';
        echo '<script defer src="'.$serverUrlSafe.$archivoMenuQr.'?v='.$izzyAssetVersion($archivoMenuQr).'"></script>';
    }
    echo '<script src="' . htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') . 'vistas/plantilla/js/plantilla.js?v=' . rawurlencode($izzyAssetVersion('vistas/plantilla/js/plantilla.js')) . '"></script>';

    if (!$izzyVistaRestaurante) {
        echo '<script src="' . htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') . 'ajax/librerias/select2.min.js"></script>';
    }
    require_once "./vistas/plantilla/modulos/logoutScript.php";
    require_once "./ajax/js/main.php";
    if ($izzyVistaRestaurante || ($puedeGestionarProductoMovil ?? false)) require_once "./ajax/js/productos.php";
    if ($izzyNavegacionParcial) {
        require_once "./ajax/js/productos.php";
        require_once "./ajax/js/clientes.php";
        if (!$izzyNavegacionOperativa) require_once "./ajax/js/dashboard.php";
    }
    $izzyScriptMovil = basename($vistasR) === 'facturaMovil-view.php';
    if ($izzyDocumentoConPie || $izzyScriptMovil) {
        $moduloScript = $izzyScriptMovil ? 'facturaMovil' : $izzyScriptModulo;
        echo '<script defer src="'.$serverUrlSafe.'core/izzy-vista-script.php?modulo='.$moduloScript.'&amp;v='.
            $izzyAssetVersion("ajax/js/$moduloScript.php").'"></script>';
    } elseif(is_file("./ajax/js/".htmlspecialchars($ruta[0], ENT_QUOTES, 'UTF-8').".php")){
        require_once "./ajax/js/".htmlspecialchars($ruta[0], ENT_QUOTES, 'UTF-8').".php"; 
    }                    
    endif; 		
    ?>
    <?php
    $izzyNivoKeys = json_decode((string) getenv('IZZY_NIVO_BILLING_KEYS'), true);
    $izzyNivoCompany = (string) (($_SESSION['db_cliente'] ?? '') ?: DB_MAIN).':'.(int) ($_SESSION['empresa_id_sd'] ?? 0);
    ?>
    <?php if (!$izzyNavegacionOperativa && (!empty($izzyNivoKeys[$izzyNivoCompany]) || getenv('IZZY_NIVO_NATIVE_INSTALLATION')) && getenv('IZZY_NIVO_LARAGON_ORIGIN')): ?>
    <span id="izzy-nivo-mount" hidden data-endpoint="<?= htmlspecialchars(SERVERURL.'ajax/nivo-billing-help.php', ENT_QUOTES, 'UTF-8') ?>"></span>
    <script>
    (() => {
        const mount = document.getElementById('izzy-nivo-mount');
        function syncNivo() {
            const module = document.querySelector('#izzy-area-trabajo [data-izzy-nivo-module]')?.dataset.izzyNivoModule;
            mount.hidden = module !== 'facturas';
            if (mount.hidden || mount.firstChild) return;
            const loader = document.createElement('script');
            loader.src = mount.dataset.endpoint;
            loader.onerror = () => loader.remove();
            mount.append(loader);
        }
        document.addEventListener('izzy:entrar-vista', syncNivo);
        syncNivo();
    })();
    </script>
    <?php endif; ?>



    <script>
        (function() {
            if (!window.jQuery) { console.error('jQuery no cargó aún'); return; }

            if (!$.fn.selectpicker) {
                $.fn.selectpicker = function(){ return this; };
            }

            window.safeRefresh = function($el){
                try {
                if ($el && $el.length && $.fn && $.fn.selectpicker) {
                    $el.selectpicker('refresh');
                }
                } catch(e) {
                }
            };
        })();
    </script>

    <!--
       ACCIONES GLOBAL: se carga al final porque cada vista inserta su CSS
       después del <head>. De esta forma el componente canónico gana
       la cascada y no depende del orden particular de cada módulo.
    -->
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/actions.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/actions.css')); ?>" rel="stylesheet" />

    <script defer src="<?= $serverUrlSafe ?>vistas/plantilla/js/password-visibility.js?v=<?= rawurlencode($izzyAssetVersion('vistas/plantilla/js/password-visibility.js')) ?>"></script>
    <script defer src="<?php echo $serverUrlSafe; ?>vistas/plantilla/js/izzy-components.js?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/js/izzy-components.js')); ?>"></script>
</body>

</html>
