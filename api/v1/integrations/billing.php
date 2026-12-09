<?php
declare(strict_types=1);

header('Cache-Control: private, no-store');
header('Vary: Authorization');
header('X-Content-Type-Options: nosniff');

$reply = static function (int $code, string $status, ?array $data = null): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => $code < 400, 'estado' => $status, 'data' => $data],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};

if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    $reply(403, 'https_requerido');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    $reply(405, 'metodo_no_permitido');
}
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
if ($authorization === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $name => $value) {
        if (strcasecmp($name, 'Authorization') === 0) {
            $authorization = $value;
            break;
        }
    }
}
if (!preg_match('/^Bearer\s+(izzya_[a-f0-9]{64})$/iD', trim($authorization), $match)) {
    header('WWW-Authenticate: Bearer');
    $reply(401, 'credencial_no_valida');
}

try {
    define('IZZY_SESSIONLESS_READ', true);
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require_once dirname(__DIR__, 3).'/core/api/ApiClientAuthService.php';
    require_once dirname(__DIR__, 3).'/core/api/ApiServiceBillingConfig.php';
    require_once dirname(__DIR__, 3).'/core/api/ApiServiceBilling.php';
    $auth = new IzzyApiClientAuthService();
    try {
        $identity = $auth->autenticarToken($match[1], '');
    } catch (DomainException $denied) {
        header('WWW-Authenticate: Bearer');
        $reply(401, 'credencial_no_valida');
    }
    $product = IzzyApiServiceBillingConfig::SCOPES[$identity['scopes']] ?? null;
    if ($product === null) {
        $reply(403, 'alcance_insuficiente');
    }

    $action = $_GET['accion'] ?? 'estado';
    $parameters = match ($action) {
        'estado' => [],
        'facturas' => ['pagina', 'limite'],
        'detalle', 'pdf' => ['id'],
        default => null,
    };
    if ($parameters === null || array_diff(array_keys($_GET), ['accion', ...$parameters])) {
        $reply(422, 'parametros_invalidos');
    }
    $number = static function (string $key, int $max, ?int $default = null) use ($reply): int {
        $value = filter_var($_GET[$key] ?? $default, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => $max]]);
        if ($value === false) {
            $reply(422, 'parametros_invalidos');
        }
        return $value;
    };
    $id = in_array($action, ['detalle','pdf'], true) ? $number('id', 2147483647) : null;
    $page = $action === 'facturas' ? $number('pagina', 10000, 1) : 1;
    $size = $action === 'facturas' ? $number('limite', 100, 25) : 25;

    $tenant = $identity['server_customers_id'];
    $account = (new IzzyApiServiceBillingConfig())->account($tenant);
    if ($account !== null && !in_array($product, $account['consumidores'], true)) {
        $reply(403, 'alcance_insuficiente');
    }
    $db = (new mainModel())->connectionDBLocal(DB_MAIN);
    // Usa una sola instantánea para pertenencia, estado, cabecera, líneas y abonos.
    if (!$db->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ')
        || !$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY | MYSQLI_TRANS_START_WITH_CONSISTENT_SNAPSHOT)) {
        throw new RuntimeException('No se pudo iniciar una lectura consistente de facturación.');
    }
    try {
        $service = $account !== null && IzzyApiServiceBilling::linked($db, $tenant, $account)
            ? new IzzyApiServiceBilling($db, $account, $product)
            : null;
        $data = ['producto' => $product];
        $status = 'cuenta_no_vinculada';
        $file = null;
        if ($id !== null && $service === null) {
            throw new OutOfBoundsException('factura_no_encontrada');
        }
        if ($service !== null) {
            if ($id !== null) {
                $data['factura'] = $action === 'pdf' ? $service->invoice($id) : $service->detail($id);
                $status = 'factura_consultada';
                if ($action === 'pdf') {
                    $file = $data['factura']['pdf_disponible'] ? $service->openPdf($id) : null;
                }
            } else {
                $data = $service->status();
                $status = $data['estado'];
                unset($data['estado']);
                if ($action === 'facturas') {
                    $data += $service->invoices($page, $size);
                }
            }
        } elseif ($action === 'facturas') {
            $data += ['facturas' => [], 'pagina' => $page, 'limite' => $size, 'hay_mas' => false];
        }
        if (!$db->commit()) {
            throw new RuntimeException('No se pudo cerrar la lectura de facturación.');
        }
    } finally {
        $db->close();
    }
    if ($action === 'pdf') {
        if ($file === null) {
            $reply(404, 'pdf_no_disponible');
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="factura-'.$id.'.pdf"');
        header('Content-Length: '.$file['size']);
        fpassthru($file['stream']);
        fclose($file['stream']);
        exit;
    }
    $reply(200, $status, $data);
} catch (OutOfBoundsException $error) {
    $reply(404, 'factura_no_encontrada');
} catch (Throwable $error) {
    error_log('IZZY API facturación de servicios: '.get_class($error).' / '.(int)$error->getCode());
    $reply(503, 'servicio_no_disponible');
}
