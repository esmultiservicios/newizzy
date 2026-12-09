<?php
declare(strict_types=1);

require_once __DIR__.'/../core/IzzyNavigationPermissions.php';

header('Cache-Control: no-store');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');

function billingHelpResponse(int $status, array $data = [], string $message = ''): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => $status === 200, 'message' => $message, 'data' => $data], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function billingHelpUpstream(string $origin, string $apiKey, string $company, array $payload): array
{
    $installation = trim((string) getenv('IZZY_NIVO_NATIVE_INSTALLATION'));
    $secret = (string) getenv('IZZY_NIVO_NATIVE_SECRET');
    $headers = ['Content-Type: application/json'];
    $route = 'v1/izzy/billing-help';
    if ($installation !== '') {
        if (!preg_match('/^[a-f0-9]{64}$/D', $secret)) {
            billingHelpResponse(503, [], 'La credencial de la instalación nativa no está configurada.');
        }
        $route = 'v1/native/help';
        $payload += ['company'=>$company, 'actor'=>(int) $_SESSION['user_sd'], 'module'=>'facturas', 'permission'=>'facturas:read'];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $headers[] = 'X-Zynko-Native-Installation: '.$installation;
        $headers[] = 'X-Zynko-Native-Time: '.$timestamp;
        $headers[] = 'X-Zynko-Native-Signature: '.hash_hmac('sha256', "POST\n".$route."\n".$installation."\n".$timestamp."\n".$body, hex2bin($secret));
    } else {
        $headers[] = 'Authorization: Bearer '.$apiKey;
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
    }
    $http = curl_init($origin.'/api.php?r='.$route);
    $caFile = trim((string) getenv('IZZY_NIVO_LARAGON_CA_FILE'));
    $tlsOptions = [];
    if ($caFile !== '') {
        if (!is_file($caFile) || !is_readable($caFile)) {
            billingHelpResponse(503, [], 'No se puede leer el certificado de confianza local de NIVO.');
        }
        $tlsOptions[CURLOPT_CAINFO] = $caFile;
    }
    curl_setopt_array($http, $tlsOptions + [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $body,
    ]);
    $raw = curl_exec($http);
    header('Server-Timing: nivo_upstream;dur='.round(curl_getinfo($http, CURLINFO_TOTAL_TIME)*1000, 1));
    $status = curl_getinfo($http, CURLINFO_RESPONSE_CODE);
    curl_close($http);
    return [$status, is_string($raw) ? json_decode($raw, true) : null];
}


function billingHelpCanOpen(mainModel $model, int $role, string $route): bool
{
    return $model->getMenuAccesoLoginConsulta($role, $route)->num_rows > 0
        || $model->getSubMenuAccesoLoginConsulta($role, $route)->num_rows > 0
        || $model->getSubMenu1AccesoLoginConsulta($role, $route)->num_rows > 0;
}

function billingHelpInvoiceText(array $invoice, string $facet = ''): string
{
    $state = [1=>'Borrador', 2=>'Pagada', 3=>'Crédito', 4=>'Cancelada'][(int) $invoice['estado']] ?? 'Sin estado reconocido';
    $paid = (int) $invoice['pagos']['cantidad'];
    $balance = $invoice['saldo'] !== null ? number_format((float) $invoice['saldo'], 2)
        : ((int) $invoice['estado'] === 2 ? '0.00 (factura pagada)' : 'Sin saldo confirmado');
    $heading = 'Factura '.$invoice['number'];
    if ($facet === 'cliente') {
        $linked = trim((string) ($invoice['cliente_vinculado'] ?? ''));
        // The current invoice report uses the associated client's name when there is no fiscal snapshot.
        $billed = trim((string) ($invoice['nombre_facturado'] ?? $linked));
        $answer = $heading.': '.($billed !== '' ? 'el nombre facturado es '.$billed.'.' : 'no hay un nombre facturado disponible.');
        if ($linked !== '' && $linked !== $billed) $answer .= "\nCliente vinculado: ".$linked.'.';
        return $answer;
    }
    if ($facet === 'saldo') return $heading."\nSaldo: ".$balance;
    if ($facet === 'pagos') return $heading."\nPagos activos: ".$paid." · Importe registrado: ".number_format((float) $invoice['pagos']['total'], 2);
    if ($facet === 'estado') return $heading."\nEstado: ".$state;

    return $heading." · ".$invoice['fecha']." · ".$state
        ."\nTotal: ".number_format((float) $invoice['importe'], 2)
        ."\nPagos activos: ".$paid." · Importe registrado: ".number_format((float) $invoice['pagos']['total'], 2)
        ."\nSaldo: ".$balance;
}

function billingHelpInvoiceIntent(string $question, bool $hasInvoice): ?array
{
    $facet = match (true) {
        preg_match('/\b(?:cliente|nombre|pertenece|qui[eé]n|titular)\b/iu', $question) === 1 => 'cliente',
        preg_match('/\b(?:saldo|debe|resta|pendiente)\b/iu', $question) === 1 => 'saldo',
        preg_match('/\b(?:pagos?|pag[oó]|paga|pagad[ao]|abonos?)\b/iu', $question) === 1 => 'pagos',
        preg_match('/\bestado\b/iu', $question) === 1 => 'estado',
        default => '',
    };
    if (preg_match('/\bfactura\s+(?:(?:n[úu]mero|folio|n[.º°]+)\s*)?#?\s*(\d+(?:-\d+)*)(?![\w-])/iu', $question, $match)) {
        return [$match[1], $facet];
    }
    if (preg_match('/\b(?:esta|esa|dicha|aquella) factura\b/iu', $question)
        || ($hasInvoice && $facet !== '' && !preg_match('/\b(?:cliente|producto)\s+[^?!.]+/iu', $question)
            && ($facet !== 'cliente' || preg_match('/\b(?:pertenece|titular|qui[eé]n|vinculad[oa])\b/iu', $question)))) {
        return ['', $facet];
    }
    return null;
}

function billingHelpOperation(string $question, mainModel $model, int $role, array $identity, array &$chat): ?array
{
    if (preg_match('/^[¿\s]*(?:c[oó]mo|d[oó]nde|qu[eé] debo)\b/iu', $question)) return null;
    if (preg_match('/^(?:en la )?bodega\s+(\d+)[.! ]*$/iu', $question, $warehouse) && !empty($chat['product'])) {
        if (!billingHelpCanOpen($model, $role, 'productos') || !billingHelpCanOpen($model, $role, 'inventario')) {
            return ['Tu sesión no tiene permiso para consultar existencias.', null];
        }
        require_once __DIR__.'/../core/api/ApiCatalogService.php';
        $stock = (new IzzyApiCatalogService($identity))->existenciaOperativa((int)$chat['product'], (int)$warehouse[1]);
        if (!$stock || $stock['existencia'] === null) return ['No encontré una existencia confirmada para ese producto y bodega.', null];
        return ['Existencia en '.$stock['nombre'].': '.$stock['existencia'], null];
    }
    $invoiceIntent = billingHelpInvoiceIntent($question, !empty($chat['invoice']));
    $id = 0;
    $facet = '';
    if ($invoiceIntent !== null) {
        $kind = 'factura';
        [$term, $facet] = $invoiceIntent;
        if ($term !== '') {
            unset($chat['invoice']);
        } else {
            $id = (int) ($chat['invoice'] ?? 0);
            if (!$id) return ['Indica el folio de la factura para poder identificarla.', null];
        }
    } elseif (preg_match('/\b(?:este|ese) (cliente|producto)\b/iu', $question, $deictic)) {
        return ['Indica el código o nombre de '.$deictic[1].' para identificar el registro.', null];
    } elseif (preg_match('/\b(cliente|producto)\s+(?:(?:n[úu]mero|c[oó]digo)\s+|#\s*)?(.+?)[?.!\s]*$/iu', $question, $parts)) {
        $kind = mb_strtolower($parts[1]);
        $term = trim($parts[2]);
    } else {
        return null;
    }

    $route = ['factura'=>'facturas', 'cliente'=>'clientes', 'producto'=>'productos'][$kind];
    if (!billingHelpCanOpen($model, $role, $route)) return ['Tu sesión no tiene permiso para consultar ese módulo.', null];
    require_once __DIR__.'/../core/api/ApiCatalogService.php';
    $catalog = new IzzyApiCatalogService($identity);
    if (!$id) {
        $rows = $catalog->buscarDocumentoOperativo($kind, $term);
        if (!$rows) return ['No encontré un registro accesible con ese dato.', null];
        if (count($rows) > 1) {
            $detail = $kind === 'factura' ? implode("\n", array_map(static fn(array $row): string => $row['folio'].' · '.$row['fecha'], $rows)) : '';
            return [($kind === 'factura' ? 'Hay varias coincidencias. Indica el folio completo.' : 'Hay varias coincidencias. Indica el código exacto.').($detail !== '' ? "\n".$detail : ''), null];
        }
        $record = $rows[0];
        if ($kind === 'cliente') return ['Cliente '.$record['clientes_id'].' · '.$record['nombre'].' · '.((int)$record['estado'] === 1 ? 'Activo' : 'Inactivo'), null];
        if ($kind === 'producto') {
            $chat['product'] = (int) $record['productos_id'];
            return ['Producto '.$record['barCode'].' · '.$record['nombre']."\nPrecio base: ".number_format((float)$record['precio_venta'],2)."\nPara consultar existencia, indica el código de bodega, por ejemplo «bodega 1».", null];
        }
        $id = (int) $record['facturas_id'];
    }
    try {
        $invoice = $catalog->facturaOperativa($id);
    } catch (OutOfBoundsException) {
        unset($chat['invoice']);
        return ['No encontré un registro accesible con ese dato.', null];
    }
    $chat['invoice'] = $id;
    return [billingHelpInvoiceText($invoice, $facet), SERVERURL.'ajax/nivo-billing-help.php?invoice='.$id];
}

try {
    if (mainModel::validarSesion()['error']) {
        billingHelpResponse(401, [], 'Inicie sesión en IZZY.');
    }

    $model = new mainModel();
    $product = IzzyProductoEmpresa::sesion($model);
    $role = (int) ($_SESSION['privilegio_sd'] ?? 0);
    if ((int) ($_SESSION['colaborador_id_sd'] ?? 0) <= 0 || ($product['producto'] ?? '') === 'pos' || !IzzyNavigationPermissions::autorizado()
        || !($model->getMenuAccesoLoginConsulta($role, 'facturas')->num_rows
            || $model->getSubMenuAccesoLoginConsulta($role, 'facturas')->num_rows
            || $model->getSubMenu1AccesoLoginConsulta($role, 'facturas')->num_rows)) {
        billingHelpResponse(403, [], 'No tiene acceso a Facturación Empresarial.');
    }

    $identity = ['db'=>(string) (($_SESSION['db_cliente'] ?? '') ?: DB_MAIN), 'empresa_id'=>(int)$_SESSION['empresa_id_sd']];
    $company = $identity['db'].':'.$identity['empresa_id'];
    $keys = json_decode((string) getenv('IZZY_NIVO_BILLING_KEYS'), true);
    $apiKey = $keys[$company] ?? '';
    $origin = rtrim((string) getenv('IZZY_NIVO_LARAGON_ORIGIN'), '/');
    if ((!getenv('IZZY_NIVO_NATIVE_INSTALLATION') && (!is_string($apiKey) || !preg_match('/^zk_[a-z0-9_-]+\.[a-z0-9_-]+$/iD', $apiKey)))
        || !preg_match('~^https://[a-z0-9.-]+\.test(?::[0-9]{2,5})?$~iD', $origin)) {
        billingHelpResponse(503, [], 'El piloto de ayuda no está habilitado para esta empresa.');
    }

    // Bind the conversation to the authenticated company, user and web session.
    $_SESSION['izzy_nivo_billing_nonce'] ??= bin2hex(random_bytes(32));
    $context = hash_hmac('sha256', serialize([$company, $_SESSION['user_sd'], $role, session_id()]), $_SESSION['izzy_nivo_billing_nonce']);
    if (($_SESSION['izzy_nivo_billing_context'] ?? '') !== $context) {
        $_SESSION['izzy_nivo_billing_context'] = $context;
        unset($_SESSION['izzy_nivo_billing_chat']);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        if (isset($_GET['invoice']) && !hash_equals($context, (string) ($_SERVER['HTTP_X_NIVO_CONTEXT'] ?? ''))) {
            billingHelpResponse(403, [], 'El contexto cambió. Vuelva a abrir Ayuda NIVO.');
        }
        [$status, $authorization] = billingHelpUpstream($origin, (string) $apiKey, $company, ['operation' => 'authorize']);
        if ($status !== 200 || ($authorization['data']['module'] ?? null) !== 'facturas') {
            billingHelpResponse($status === 403 ? 403 : 503, [], 'La autorización del piloto de Facturación no está disponible.');
        }
        if (isset($_GET['invoice'])) {
            $invoiceId = filter_input(INPUT_GET, 'invoice', FILTER_VALIDATE_INT);
            if (!$invoiceId) billingHelpResponse(400, [], 'Factura inválida.');
            require_once __DIR__.'/../core/api/ApiCatalogService.php';
            try {
                $invoice = (new IzzyApiCatalogService($identity))->facturaOperativa($invoiceId);
            } catch (OutOfBoundsException) {
                billingHelpResponse(404, [], 'Factura no disponible.');
            }
            billingHelpResponse(200, ['invoice_id' => (int) $invoice['facturas_id']]);
        }
        header('Content-Type: application/javascript; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        $values = json_encode([$origin.'/nivo-widget.js', $context, SERVERURL.'ajax/nivo-billing-help.php'], JSON_THROW_ON_ERROR|JSON_HEX_TAG);
        echo '(()=>{const mount=document.currentScript?.parentElement;if(!mount?.isConnected)return;
            const [url,context,endpoint]='.$values.';
            const widget=document.createElement("script");
            widget.src=url;widget.dataset.zynkoKey=context;widget.dataset.zynkoSessionEndpoint=endpoint;
            mount.append(widget);
        })();';
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') billingHelpResponse(405);
    if (!hash_equals($context, (string) ($_SERVER['HTTP_X_NIVO_CONTEXT'] ?? ''))) {
        billingHelpResponse(403, [], 'El contexto cambió. Vuelva a abrir Ayuda NIVO.');
    }

    $_SESSION['izzy_nivo_billing_chat'] ??= ['messages' => [], 'previous' => '', 'lastId' => 0, 'seen' => []];
    $chat = &$_SESSION['izzy_nivo_billing_chat'];
    switch ($_POST['action'] ?? '') {
        case 'bootstrap':
            billingHelpResponse(200, [
                'widget' => ['accent_color' => '#087f72', 'header_title' => 'Ayuda NIVO',
                    'header_subtitle' => 'Facturación de IZZY', 'display_mode' => 'launcher',
                    'nivo_ai_enabled' => true, 'offset_x' => 8, 'offset_y' => 96,
                    'experience' => ['offline_send_guard' => false]],
                'conversation_id' => 1, 'messages' => $chat['messages'],
            ]);
        case 'messages':
            billingHelpResponse(200, ['conversation_id' => 1, 'messages' => $chat['messages']]);
        case 'send':
            $input = is_string($_POST['body'] ?? null) ? trim($_POST['body']) : '';
            $requestId = $_POST['client_message_id'] ?? '';
            if ($input === '' || mb_strlen($input) > 500 || !is_string($requestId)
                || !preg_match('/^[a-f0-9]{32}$/D', $requestId) || $_FILES) {
                billingHelpResponse(400, [], 'Escriba una pregunta de hasta 500 caracteres, sin archivos.');
            }
            if (isset($chat['seen'][$requestId])) {
                billingHelpResponse(200, ['conversation_id' => 1, 'messages' => $chat['messages']]);
            }
            [$permissionStatus, $authorization] = billingHelpUpstream($origin, (string) $apiKey, $company, ['operation'=>'authorize']);
            if ($permissionStatus !== 200 || ($authorization['data']['module'] ?? '') !== 'facturas') {
                billingHelpResponse($permissionStatus === 403 ? 403 : 503, [], 'La autorización nativa de Facturación no está disponible.');
            }
            $operation = billingHelpOperation($input, $model, $role, $identity, $chat);
            $helpUrl = null;
            if ($operation !== null) {
                [$reply, $helpUrl] = $operation;
                $answer = ['data'=>['continuation'=>true]];
            } else {
                [$status, $answer] = billingHelpUpstream($origin, (string) $apiKey, $company, ['question' => $input, 'previous_question' => $chat['previous']]);
                if ($status === 403) {
                    $reason = match ($answer['error']['code'] ?? '') {
                        'NATIVE_SITE_DENIED' => 'El sitio de IZZY ya no figura autorizado en ZYNKO local.',
                        'NATIVE_INSTALLATION_DENIED' => 'ZYNKO rechazó la autorización de la instalación nativa.',
                        'NATIVE_CONTEXT_DENIED' => 'ZYNKO no autorizó la empresa o el módulo de esta sesión.',
                        'API_SUBSCRIPTION_REQUIRED' => 'La empresa de ZYNKO no tiene un plan con acceso API.',
                        default => 'ZYNKO rechazó la consulta de ayuda.'
                    };
                    billingHelpResponse(403, [], $reason);
                }
                if ($status !== 200 || !is_string($answer['data']['reply'] ?? null)) {
                    billingHelpResponse(503, [], 'No se pudo consultar la ayuda de Facturación.');
                }
    
                $reply = $answer['data']['reply'];
                $sources = array_filter($answer['data']['sources'] ?? [], 'is_string');
                if ($sources) $reply .= "\n\nFuente: ".implode(', ', $sources);
            }
            foreach (['in' => $input, 'out' => $reply] as $direction => $text) {
                $chat['messages'][] = ['id' => ++$chat['lastId'], 'direction' => $direction, 'body' => $text,
                    'sender_name' => $direction === 'out' ? 'NIVO' : '', 'help_url' => $direction === 'out' ? $helpUrl : null, 'created_at' => gmdate('Y-m-d H:i:s')];
            }
            if (empty($answer['data']['continuation'])) $chat['previous'] = $input;
            $chat['seen'][$requestId] = true;
            $chat['seen'] = array_slice($chat['seen'], -50, null, true);
            $chat['messages'] = array_slice($chat['messages'], -100);
            billingHelpResponse(200, ['conversation_id' => 1, 'messages' => $chat['messages']]);
        default:
            billingHelpResponse(400, [], 'Acción de ayuda no disponible.');
    }
} catch (Throwable) {
    error_log('IZZY: no se pudo completar la solicitud de ayuda NIVO.');
    billingHelpResponse(503, [], 'No se pudo consultar la ayuda de Facturación.');
}
