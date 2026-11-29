<?php
//configGenerales.php
// Redirigir a HTTPS si no está en HTTPS
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    $redirectURL = 'https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    header('Location: ' . $redirectURL);
    exit;
}

// Obtener el protocolo (http o https)
$protocol = 'https://';  // Forzar siempre HTTPS

// Obtener el nombre del servidor
$serverName = $_SERVER['SERVER_NAME'];

// Obtener el puerto si no es el puerto estándar
$port = ($_SERVER['SERVER_PORT'] != '80' && $_SERVER['SERVER_PORT'] != '443') ? ':' . $_SERVER['SERVER_PORT'] : '';

// Obtener la ruta base
$basePath = $serverName == 'localhost' ? '/devizzy/' : '/';

// Construir la URL base
$baseURL = $protocol . $serverName . $port . $basePath;
define('SERVERURL', $baseURL);
define('IZZY_DEMO_SITE', $serverName === 'demo.izzycloud.app' || strcasecmp($serverName, 'demo.izzycloud.app') === 0);
define('IZZY_PUBLIC_DEMO', IZZY_DEMO_SITE && getenv('IZZY_PUBLIC_DEMO') === '1');
define('IZZY_DEMO_2FA_TEST', IZZY_DEMO_SITE && !IZZY_PUBLIC_DEMO && getenv('IZZY_DEMO_2FA_TEST') === '1');
if (IZZY_DEMO_2FA_TEST) {
    $operator = (string)getenv('IZZY_DEMO_2FA_OPERATOR');
    $authenticated = (string)($_SERVER['REMOTE_USER'] ?? $_SERVER['REDIRECT_REMOTE_USER'] ?? '');
    if ($operator === '' || !hash_equals($operator, $authenticated)) {
        header('Cache-Control: no-store');
        http_response_code(403);
        exit('Demo en mantenimiento privado.');
    }
}


// Construir la URL de Windows según el entorno.
// LOCAL (.test, .local, .localhost, localhost o 127.0.0.1) usa el servicio local.
// DEMO y PRODUCCIÓN usan el servicio publicado.
$hostActual = strtolower(
    preg_replace(
        '/:\\d+$/',
        '',
        (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '')
    )
);

$esEntornoLocal = (
    $hostActual === 'localhost' ||
    $hostActual === '127.0.0.1' ||
    str_ends_with($hostActual, '.test') ||
    str_ends_with($hostActual, '.local') ||
    str_ends_with($hostActual, '.localhost')
);

$urlWindows = $esEntornoLocal
    ? 'http://localhost:58197/esmultiservicios.aspx'
    : 'https://reportes.esmultiservicios.com/Rpt/esmultiservicios.aspx';

define('SERVERURLWINDOWS', $urlWindows);

$urlLogo = "https://reportes.esmultiservicios.com/files/";
define('SERVERURLLOGO', $urlLogo);

// Otras constantes
define('PRODUCT_PATH', '/vistas/plantilla/img/products/');
define('ENTERPRISE_PATH', '/vistas/plantilla/img/enterprise/');
define('COMPANY', 'IZZY :: ES MULTISERVICIOS');

/* =========================================================
   VERSIÓN DEL PROYECTO
   ---------------------------------------------------------
   Orden de resolución:
   1. Variable de entorno IZZY_APP_VERSION.
   2. Tag/commit actual de Git mediante `git describe`.
   3. Versión de respaldo definida aquí.

   De esta forma no es necesario modificar múltiples vistas o archivos
   cada vez que se publique una nueva versión del sistema.
   ========================================================= */
function izzyDetectProjectVersion(): string
{
    $versionEntorno = getenv('IZZY_APP_VERSION');

    if ($versionEntorno !== false && trim((string) $versionEntorno) !== '') {
        return trim((string) $versionEntorno);
    }

    $projectRoot = dirname(__DIR__);

    if (function_exists('shell_exec') && is_dir($projectRoot . '/.git')) {
        $command = 'git -C ' . escapeshellarg($projectRoot) . ' describe --tags --always --dirty 2>&1';
        $gitVersion = @shell_exec($command);

        if ($gitVersion !== null) {
            $gitVersion = trim($gitVersion);

            if (
                $gitVersion !== '' &&
                preg_match('/^[A-Za-z0-9._-]+$/', $gitVersion)
            ) {
                return $gitVersion;
            }
        }
    }

    return 'v6.87';
}

define('APP_VERSION', izzyDetectProjectVersion());
define('APP_VERSION_LABEL', str_starts_with(APP_VERSION, 'v') ? APP_VERSION : 'v' . APP_VERSION);

// Configurar la zona horaria
date_default_timezone_set('America/Tegucigalpa');
