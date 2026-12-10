<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__.'/../core/services/IzzyConciliacionSuperior.php';

try {
    $accion = $argv[1] ?? '';
    $base = $argv[2] ?? '';
    $empresa = filter_var($argv[3] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $producto = filter_var($argv[4] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $puerto = filter_var(getenv('IZZY_CONCILIACION_PORT') ?: '3306',FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
    $cuenta = getenv('IZZY_CONCILIACION_USER');
    if (!in_array($accion,['consultar','aplicar'],true) || !$empresa || !$producto || !$puerto || !$cuenta
        || !preg_match('/^[A-Za-z0-9_]{1,64}$/D',$base) || ($accion === 'aplicar' && !isset($argv[5]))) {
        throw new DomainException('Uso: php scripts/conciliar_producto_superior.php consultar|aplicar ESQUEMA_CLIENTE EMPRESA PRODUCTO [DECISION.json]. Define IZZY_CONCILIACION_USER.');
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli('127.0.0.1',$cuenta,getenv('IZZY_CONCILIACION_PASSWORD') ?: '',$base,$puerto);
    $db->set_charset('utf8mb4');
    $conciliacion = new IzzyConciliacionSuperior($db,$empresa);
    if ($accion === 'consultar') {
        $evidencia = $conciliacion->evidencia($producto);
        $resultado = ['esquema'=>$base,'producto_referencia'=>$producto,'firma'=>IzzyConciliacionSuperior::firma($evidencia),'evidencia'=>$evidencia];
    } else {
        if (!is_readable($argv[5]) || filesize($argv[5]) > 2_000_000) throw new DomainException('El acta JSON no está disponible o excede 2 MB.');
        $decision = json_decode(file_get_contents($argv[5]),true,64,JSON_THROW_ON_ERROR);
        if (!is_array($decision) || ($decision['esquema'] ?? '') !== $base
            || ($decision['empresa'] ?? 0) !== $empresa || ($decision['producto_referencia'] ?? 0) !== $producto) {
            throw new DomainException('El esquema, la empresa y el producto del acta deben coincidir con la orden.');
        }
        $resultado = $conciliacion->aplicar($producto,$decision);
    }
    echo json_encode($resultado,JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR,$error->getMessage().PHP_EOL);
    exit(1);
}
