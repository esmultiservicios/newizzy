<?php
declare(strict_types=1);
define('IZZY_SESSIONLESS_READ',true);
require_once __DIR__.'/../configGenerales.php';
require_once __DIR__.'/../mainModel.php';
require_once __DIR__.'/../IzzySupportAccess.php';
require_once __DIR__.'/../../modelos/facturasModelo.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

$ref = (string)($_POST['ref'] ?? $_GET['sesion'] ?? '');
$esc = static fn($text): string => htmlspecialchars((string)$text,ENT_QUOTES,'UTF-8');
$path = parse_url(SERVERURL.'core/soporte/',PHP_URL_PATH);
$error = '';
$estado = '';
$operacion = (string)($_POST['accion'] ?? '');
$solicitudValida = !IZZY_PUBLIC_DEMO && preg_match('/^[a-f0-9]{16}$/D', $ref);
$cookie = IzzySupportAccess::COOKIE.$ref;
$opciones = ['path'=>$path,'secure'=>true,'httponly'=>true,'samesite'=>'Strict'];
$token = (string)($_COOKIE[$cookie] ?? '');
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$central = null;
$transaccion = false;

try {
    if (!$solicitudValida) throw new DomainException('Acceso de soporte no disponible.');
    $central = IzzySupportAccess::central();
    if ($post && $operacion === 'abrir') {
        $nuevo = IzzySupportAccess::abrir($central,$ref,(string)($_POST['entrega'] ?? ''));
        setcookie($cookie,$nuevo,$opciones + ['expires'=>time()+IzzyWebSession::SUPPORT_LIMIT]);
        header('Location: index.php?sesion='.$ref,true,303);
        exit;
    }

    $csrf = hash_hmac('sha256','acciones:'.$ref,$token);
    if ($post) {
        if (!hash_equals($csrf,(string)($_POST['csrf'] ?? ''))) throw new DomainException('La solicitud venció.');
        $central->begin_transaction();
        $transaccion = true;
    }
    [$sesion,$cuenta,$tenant,$permiso] = IzzySupportAccess::activa($central,$ref,$token,$post);

    if ($post && $operacion === 'finalizar') {
        IzzySupportAccess::finalizar($central,$sesion);
        $central->commit();
        header('Location: index.php?sesion='.$ref, true, 303);
        exit;
    } elseif ($post) {
        if ($operacion !== 'comentario' || !$permiso['escritura']) throw new DomainException('Esta sesión no autoriza cambios.');
        $factura = filter_var($_POST['factura'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $comentario = trim((string)($_POST['comentario'] ?? ''));
        $motivo = trim((string)($_POST['motivo'] ?? ''));
        if (!$factura || $comentario === '' || $motivo === '' || mb_strlen($comentario)>2000 || mb_strlen($motivo)>500) {
            throw new DomainException('Completa el comentario y el motivo dentro de los límites indicados.');
        }
        $base = $sesion['base_cliente'];
        $tablas = $central->execute_query(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND ENGINE='InnoDB'
             AND TABLE_NAME IN ('facturas','facturas_modificaciones')",[$base]
        )->fetch_row()[0];
        if ((int)$tablas !== 2) throw new DomainException('El esquema cliente no admite este cambio en una transacción.');
        $central->select_db($base);
        try {
            $valida = $central->execute_query(
                'SELECT 1 FROM facturas WHERE facturas_id=? AND empresa_id=? AND estado IN (2,3) AND number>0 FOR UPDATE',
                [$factura,$sesion['empresa_id']]
            )->fetch_row();
            if (!$valida) throw new DomainException('La factura emitida no está disponible para esta empresa.');
            (new facturasModelo())->actualizar_comentario_factura_modelo([
                'facturas_id'=>$factura,'empresa_id'=>$sesion['empresa_id'],'usuario_id'=>$sesion['usuario_id'],
                'comentario_nuevo'=>$comentario,'motivo'=>$motivo,'fecha_registro'=>date('Y-m-d H:i:s')
            ],$central);
        } finally {
            $central->select_db(DB_MAIN);
        }
        IzzySupportAccess::registrarCambio($central,$sesion,$factura);
        $central->commit();
        $transaccion = false;
        header('Location: index.php?sesion='.$ref.'&guardado=1',true,303);
        exit;
    }
} catch (DomainException $exception) {
    if ($transaccion) {
        // Si la sesión caducó, conservar solo su evento de vencimiento.
        if (!isset($sesion)) $central->commit();
        else $central->rollback();
    }
    $error = $exception->getMessage();
    if ($central && $token !== '' && !isset($sesion)) {
        $row = IzzySupportAccess::fila($central, $ref);
        if ($row && is_string($row['sesion_hash']) && hash_equals($row['sesion_hash'], hash('sha256', $token))) {
            $estado = match (true) {
                $row['revocado_en'] !== null => 'revocado',
                $row['cerrada_en'] !== null && (int)$row['cerrada_en'] < (int)$row['vence_sesion'] => 'finalizado',
                (int)$row['vence_sesion'] <= time() => 'vencido',
                default => '',
            };
        }
    }
    http_response_code($estado === 'finalizado' ? 200 : 403);
} catch (Throwable $exception) {
    if ($transaccion) $central->rollback();
    $error = 'No se pudo completar la operación de soporte.';
    http_response_code(503);
}

$registros = [];
if (isset($sesion)) {
    try {
        $registros = $tenant->execute_query(
            'SELECT facturas_id,number,fecha,importe,estado,notas FROM facturas
             WHERE empresa_id=? AND number>0 ORDER BY facturas_id DESC LIMIT 50',[$sesion['empresa_id']]
        )->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable) {
        $error = 'No se pudieron cargar las facturas de la empresa.';
        http_response_code(503);
    }
}
$estados = [
    'finalizado' => ['Soporte finalizado', 'La sesión de soporte ha finalizado correctamente. El acceso delegado a la información del cliente ha sido revocado.', 'shield-alt', 'success'],
    'vencido' => ['Soporte vencido', 'El tiempo de la sesión delegada terminó. Solicita una nueva autorización si necesitas continuar.', 'clock', 'warning'],
    'revocado' => ['Acceso revocado', 'La autorización de soporte fue revocada. Los datos del cliente ya no están disponibles en esta pestaña.', 'ban', 'danger'],
    '' => ['Acceso no autorizado', 'No fue posible verificar una sesión de soporte vigente para esta pestaña.', 'lock', 'danger'],
];
[$tituloEstado, $descripcionEstado, $iconoEstado, $tonoEstado] = $estados[$estado];
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Conexión a Cliente · IZZY</title>
<link rel="stylesheet" href="<?= $esc(SERVERURL) ?>ajax/bootstrap/css/bootstrap.min.css">
<link rel="stylesheet" href="<?= $esc(SERVERURL) ?>fontawesome/css/all.min.css">
<link rel="stylesheet" href="<?= $esc(SERVERURL) ?>vistas/plantilla/css/soporte.css?v=<?= $esc(filemtime(__DIR__ . '/../../vistas/plantilla/css/soporte.css')) ?>">
<script src="soporte.js?v=<?= $esc(filemtime(__DIR__ . '/soporte.js')) ?>" defer></script>
</head>
<body>
<header class="izzy-soporte-barra">
    <img src="<?= $esc(SERVERURL) ?>vistas/plantilla/img/logo.svg" alt="IZZY">
    <strong>Conexión a Cliente</strong>
</header>
<main class="container py-3<?= isset($sesion) ? '' : ' izzy-soporte-terminal' ?>"<?= isset($sesion) ? ' data-soporte-activo' : '' ?>>
    <?php if ($error !== '' && isset($sesion)): ?><p class="alert alert-danger" role="alert"><?= $esc($error) ?></p><?php endif; ?>
    <?php if (isset($sesion)): ?>
        <section class="izzy-soporte-panel mb-3">
            <div class="izzy-soporte-cabecera">
                <div><span class="badge badge-primary"><i class="fas fa-shield-alt"></i> Soporte activo</span>
                <h1><?= $esc($cuenta['empresa']) ?></h1>
                <p class="mb-0">Usuario autorizante <?= $esc($cuenta['username']) ?> · Operador ID <?= $esc($sesion['operador_id']) ?></p></div>
                <form method="post">
                    <input type="hidden" name="ref" value="<?= $esc($ref) ?>">
                    <input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
                    <button class="btn btn-danger" name="accion" value="finalizar"><i class="fas fa-sign-out-alt"></i> Finalizar soporte</button>
                </form>
            </div>
            <p class="mb-0 mt-2"><i class="far fa-clock"></i> Tiempo restante <strong data-soporte-vence="<?= $esc($sesion['vence_sesion']-time()) ?>">Hasta 30 minutos</strong>
            · <?= $permiso['escritura'] ? 'Consulta y edición de comentarios de facturas' : 'Solo consulta' ?></p>
        </section>
        <?php if (isset($_GET['guardado'])): ?><p class="alert alert-success" role="status">Comentario registrado en la auditoría.</p><?php endif; ?>
        <section class="izzy-soporte-panel">
            <h2>Facturas recientes</h2>
            <?php if (!$registros && $error === ''): ?><p class="mb-0">Esta empresa no tiene facturas emitidas para mostrar.</p><?php endif; ?>
            <?php foreach ($registros as $fila): ?>
                <details class="izzy-soporte-factura">
                    <summary><strong>Factura <?= $esc($fila['number']) ?></strong><span><?= $esc($fila['fecha']) ?></span>
                        <span>L <?= $esc(number_format((float)$fila['importe'],2)) ?></span></summary>
                    <p><?= $esc($fila['notas'] ?: 'Sin comentario registrado.') ?></p>
                    <?php if ($permiso['escritura'] && in_array((int)$fila['estado'],[2,3],true)): ?>
                        <form method="post" class="mb-2">
                            <input type="hidden" name="ref" value="<?= $esc($ref) ?>">
                            <input type="hidden" name="csrf" value="<?= $esc($csrf) ?>">
                            <input type="hidden" name="factura" value="<?= $esc($fila['facturas_id']) ?>">
                            <label for="nota-<?= $esc($fila['facturas_id']) ?>">Nuevo comentario</label>
                            <textarea class="form-control mb-2" id="nota-<?= $esc($fila['facturas_id']) ?>" name="comentario" maxlength="2000" required></textarea>
                            <label for="motivo-<?= $esc($fila['facturas_id']) ?>">Motivo</label>
                            <input class="form-control mb-2" id="motivo-<?= $esc($fila['facturas_id']) ?>" name="motivo" maxlength="500" required>
                            <button class="btn btn-success" name="accion" value="comentario"><i class="fas fa-save"></i> Guardar comentario</button>
                        </form>
                    <?php endif; ?>
                </details>
            <?php endforeach; ?>
        </section>
    <?php else: ?>
        <section class="izzy-soporte-estado" data-tono="<?= $esc($tonoEstado) ?>" aria-labelledby="titulo-soporte">
            <span class="izzy-soporte-icono"><i class="fas fa-<?= $esc($iconoEstado) ?>" aria-hidden="true"></i></span>
            <h1 id="titulo-soporte"><?= $esc($tituloEstado) ?></h1>
            <p><?= $esc($descripcionEstado) ?></p>
            <aside class="izzy-soporte-aviso">
                <i class="fas fa-lock" aria-hidden="true"></i>
                <div><strong>Tu sesión principal sigue activa</strong><small>Puedes continuar trabajando normalmente en IZZY.</small></div>
            </aside>
            <button type="button" class="btn izzy-soporte-cerrar" data-soporte-cerrar><i class="fas fa-sign-out-alt" aria-hidden="true"></i> Cerrar pestaña</button>
            <p role="status" data-soporte-cierre-manual hidden>Cierra esta pestaña con el control de tu navegador.</p>
            <small class="izzy-soporte-seguridad">Acceso seguro · Sesión protegida</small>
        </section>
    <?php endif; ?>
</main>
<footer class="izzy-soporte-pie"><span>Copyright © 2020–<?= $esc(date('Y')) ?></span><span>IZZY · v<?= $esc(APP_VERSION) ?></span></footer>
</body>
</html>
