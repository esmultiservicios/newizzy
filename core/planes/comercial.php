<?php
$peticionAjax = true;
require_once __DIR__.'/../configGenerales.php';
require_once __DIR__.'/../mainModel.php';
require_once __DIR__.'/PlanesSyncHelper.php';
require_once __DIR__.'/IzzyPlanComercial.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    $model = new mainModel();
    if (!PlanesSyncHelper::autorizarAdministracion($model, $_POST['csrf'] ?? null)) {
        http_response_code(403);
        throw new DomainException('No tienes acceso a la configuración comercial.');
    }
    $id = filter_var($_POST['plan_id'] ?? '0', FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
    $accion = $_POST['accion'] ?? '';
    if ($id === false || !in_array($accion, ['consultar','guardar'], true) || ($accion === 'consultar' && !$id)) {
        throw new DomainException('Selecciona un plan válido.');
    }
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = PlanesSyncHelper::conectarPrincipal($model);
    if ($accion === 'consultar') {
        echo json_encode(['data'=>IzzyPlanComercial::obtener($db,$id)],JSON_THROW_ON_ERROR);
        return;
    }

    $llave = "CONCAT('izzy-planes:',LEFT(SHA2(DATABASE(),256),40))";
    if ((int)$db->query("SELECT GET_LOCK($llave,5)")->fetch_row()[0] !== 1) {
        throw new DomainException('Hay otro cambio de planes en curso. Vuelve a intentarlo.');
    }
    try {
        $plan = IzzyPlanComercial::aplicarPlan($db, $id, $_POST);
        $pendientes = 0;
        foreach (PlanesSyncHelper::obtenerBasesClientesActivas($db) as $baseCliente) {
            $cliente = null;
            try {
                $cliente = PlanesSyncHelper::conectarCliente($model, $baseCliente);
                if (!$cliente) throw new RuntimeException('Conexión no disponible.');
                PlanesSyncHelper::upsertPlanCliente($cliente, $plan['id'], $plan['nombre'], $plan['estado'],
                    $plan['fecha'], $plan['configuraciones']);
            } catch (Throwable $error) {
                ++$pendientes;
                error_log('[Planes] Falló la sincronización de un plan. Código '.$error->getCode());
            } finally {
                if ($cliente) $cliente->close();
            }
        }
        $mensaje = $pendientes
            ? "El plan se guardó. Hay $pendientes base(s) de clientes pendientes de sincronizar."
            : 'Plan guardado correctamente.';
        echo json_encode(['type'=>'success','title'=>'Plan guardado','message'=>$mensaje,'id'=>$plan['id']],JSON_THROW_ON_ERROR);
    } finally {
        $db->query("SELECT RELEASE_LOCK($llave)");
    }
} catch (DomainException $e) {
    if (http_response_code() !== 403) http_response_code(422);
    echo json_encode(['message'=>$e->getMessage()]);
} catch (Throwable $e) {
    error_log('IZZY: error de configuración comercial del plan. Código '.$e->getCode());
    http_response_code(500);
    echo json_encode(['message'=>'No se pudo procesar la configuración comercial.']);
}
