<?php
/** La identidad solo puede proceder de la autenticación del servidor web. */
function izzyDemoHttpIdentity(): string
{
    foreach (['REMOTE_USER', 'REDIRECT_REMOTE_USER'] as $name) {
        $identity = $_SERVER[$name] ?? '';
        if (is_string($identity) && $identity !== '') return $identity;
        $identity = getenv($name);
        if (is_string($identity) && $identity !== '') return $identity;
    }

    return '';
}

function izzyRequireDemoOperator(string $operator): void
{
    $authenticated = izzyDemoHttpIdentity();
    if ($operator !== '' && hash_equals($operator, $authenticated)) return;

    $unavailable = $operator === '' || $authenticated === '';
    if ($unavailable) {
        error_log($operator === ''
            ? 'IZZY Demo: falta configurar el operador privado.'
            : 'IZZY Demo: Apache no entregó una identidad HTTP autenticada a PHP.');
    }

    http_response_code($unavailable ? 503 : 403);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    if (str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['message'=>'El acceso privado a IZZY Demo no está disponible para esta solicitud.']);
        exit;
    }

    header('Content-Type: text/html; charset=UTF-8');
    require __DIR__.'/../vistas/contenido/demo-privado.php';
    exit;
}
