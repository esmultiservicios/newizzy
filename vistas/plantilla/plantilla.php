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

$rutaSolicitada = '';

if (isset($_GET['views'])) {
    $rutaSolicitada = trim((string)$_GET['views'], '/');
}

$partesRuta = $rutaSolicitada !== ''
    ? explode('/', $rutaSolicitada)
    : [];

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
            const keys = {desktop: 'izzy.sidebar.compact', mobile: 'izzy.sidebar.mobile.compact'};
            const preferences = {desktop: false, mobile: false};
            for (const [mode, key] of Object.entries(keys)) {
                try { preferences[mode] = localStorage.getItem(key) === '1'; } catch {}
            }
            const mode = () => dock.matches ? 'desktop' : 'mobile';
            const compact = () => preferences[mode()];
            const apply = () => document.documentElement.classList.toggle('izzy-sidebar-compact', compact());
            apply();
            dock.addEventListener('change', apply);
            return {
                dock, compact,
                toggle() {
                    const current = mode();
                    preferences[current] = !preferences[current];
                    try { localStorage.setItem(keys[current], preferences[current] ? '1' : '0'); } catch {}
                    apply();
                }
            };
        })();
    </script>
    <title><?php echo htmlspecialchars(COMPANY, ENT_QUOTES, 'UTF-8');?></title>
    <link href="<?php echo $serverUrlSafe; ?>ajax/bootstrap/css/bootstrap.min.css?v=<?php echo rawurlencode($izzyAssetVersion('ajax/bootstrap/css/bootstrap.min.css')); ?>" rel="stylesheet" crossorigin="anonymous" />
    <link href="<?php echo $serverUrlSafe; ?>ajax/bootstrap/css/dataTables.bootstrap4.min.css?v=<?php echo rawurlencode($izzyAssetVersion('ajax/bootstrap/css/dataTables.bootstrap4.min.css')); ?>" rel="stylesheet" crossorigin="anonymous" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/styles.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/styles.css')); ?>" rel="stylesheet" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/my_style.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/my_style.css')); ?>" rel="stylesheet" />
    <link href="<?php echo $serverUrlSafe; ?>vistas/plantilla/css/plantilla.css?v=<?php echo rawurlencode($izzyAssetVersion('vistas/plantilla/css/plantilla.css')); ?>" rel="stylesheet" />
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

</head>

<body class="sb-nav-fixed<?php echo $modoSoloLecturaPagoActivo ? ' izzy-payment-readonly' : ''; ?>"
<?php if (!empty($_SESSION['user_sd'])):
    $_SESSION['izzy_activity_csrf'] ??= bin2hex(random_bytes(32)); ?>
    data-session-activity="<?= htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') ?>core/renovar_sesion.php"
    data-session-activity-token="<?= htmlspecialchars($_SESSION['izzy_activity_csrf'], ENT_QUOTES, 'UTF-8') ?>"
<?php endif; ?>>
    <?php
        if (defined('SISTEMA_PRUEBA_LABEL') && SISTEMA_PRUEBA_LABEL !== '') {
            echo '<div class="env-badge" data-toggle="tooltip" data-placement="left" title="Entorno de demostración - Datos no reales">
                    <i class="fas fa-flask"></i> ' . htmlspecialchars(SISTEMA_PRUEBA_LABEL, ENT_QUOTES, 'UTF-8') . '
                </div>';
        }
    ?>

    <?php
    $peticionAjax = false;
    require_once "./controladores/vitasControlador.php";
    $vt = new vistasControlador();
    $vistasR = $vt->getVistasControlador();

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
        $ruta = explode("/", htmlspecialchars($_GET['views'], ENT_QUOTES, 'UTF-8'));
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
            <?php require_once "./vistas/plantilla/modulos/navbarlateral.php";?>
        </div>

        <div id="layoutSidenav_content">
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

            <main>
                <?php 			
                require_once htmlspecialchars($vistasR, ENT_QUOTES, 'UTF-8');
                ?>

                <?php 
                if(is_file("./vistas/plantilla/modulos/".htmlspecialchars($ruta[0], ENT_QUOTES, 'UTF-8').".php")){
                    require_once "./vistas/plantilla/modulos/".htmlspecialchars($ruta[0], ENT_QUOTES, 'UTF-8').".php"; 
                }else{
                    require_once "./vistas/plantilla/modulos/footer.php";
                }  			
                ?>
            </main>
        </div>
    </div>

    <?php 
    if(is_file("./vistas/contenido/modals/".htmlspecialchars($ruta[0], ENT_QUOTES, 'UTF-8').".php")){
        require_once "./vistas/contenido/modals/".htmlspecialchars($ruta[0], ENT_QUOTES, 'UTF-8').".php"; 
    }       
    require_once "./vistas/contenido/modals/vistasModals.php";   
    require_once "./vistas/plantilla/modulos/script.php";
    echo '<script src="' . htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') . 'vistas/plantilla/js/plantilla.js?v=' . rawurlencode($izzyAssetVersion('vistas/plantilla/js/plantilla.js')) . '"></script>';

    echo '<script src="' . htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') . 'ajax/librerias/select2.min.js"></script>';
    require_once "./vistas/plantilla/modulos/logoutScript.php";
    require_once "./ajax/js/main.php";
    if(is_file("./ajax/js/".htmlspecialchars($ruta[0], ENT_QUOTES, 'UTF-8').".php")){
        require_once "./ajax/js/".htmlspecialchars($ruta[0], ENT_QUOTES, 'UTF-8').".php"; 
    }                    
    endif; 		
    ?>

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
