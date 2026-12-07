<?php
declare(strict_types=1);

$peticionAjax = true;
$canje = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_SERVER['HTTP_X_IZZY_CODIGO']);
$nuevaSolicitud = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_SERVER['HTTP_X_IZZY_SOLICITUD'] ?? '') === '1';
define('IZZY_SESSIONLESS_READ', ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' || $canje || $nuevaSolicitud);
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/mainModel.php';
require_once __DIR__.'/services/IzzyPantallaCliente.php';
require_once __DIR__.'/IzzyAuthRateLimit.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

try {
    $modelo = new mainModel();
    $metodo = $_SERVER['REQUEST_METHOD'] ?? '';
    $token = (string)($_SERVER['HTTP_X_IZZY_PANTALLA'] ?? '');
    if ($metodo === 'GET') {
        $pantalla = new IzzyPantallaCliente($modelo->connectionLogin());
        $resultado = isset($_SERVER['HTTP_X_IZZY_ESPERA']) && $pantalla->pendiente($token)
            ? ['pendiente'=>true] : ['vista' => $pantalla->leer($token, [$modelo, 'connectionDBLocal'])];
    } elseif ($nuevaSolicitud) {
        IzzyAuthRateLimit::consume('visor', (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'pantalla-solicitud');
        $resultado = (new IzzyPantallaCliente($modelo->connectionLogin()))->solicitarVinculo();
    } elseif ($canje) {
        $pantalla = new IzzyPantallaCliente($modelo->connectionLogin());
        $resultado = ['token'=>$pantalla->canjear((string)$_SERVER['HTTP_X_IZZY_CODIGO'])];
    } elseif ($metodo === 'POST') {
        $sesion = mainModel::validarSesion();
        $empresa = (int)($_SESSION['empresa_id_sd'] ?? 0);
        $colaborador = (int)($_SESSION['colaborador_id_sd'] ?? 0);
        $rol = (int)($_SESSION['privilegio_sd'] ?? 0);
        $base = (string)($GLOBALS['db'] ?? '');
        $csrf = (string)($_SESSION['izzy_pantalla_cliente_csrf'] ?? '');
        session_write_close();
        if (!empty($sesion['error']) || !$empresa || !$colaborador || $base === '') {
            throw new DomainException('Inicia sesión para vincular la pantalla.', 401);
        }
        if ($csrf === '' || !hash_equals($csrf, (string)($_SERVER['HTTP_X_IZZY_CSRF'] ?? ''))) {
            throw new DomainException('Actualiza Facturas o POS para volver a vincular la pantalla.', 403);
        }
        if (!$modelo->getMenuAccesoLoginConsulta($rol, 'facturasRestaurante')->num_rows
            && !$modelo->getMenuAccesoLoginConsulta($rol, 'facturas')->num_rows
            && !$modelo->getSubMenuAccesoLoginConsulta($rol, 'facturas')->num_rows
            && !$modelo->getSubMenu1AccesoLoginConsulta($rol, 'facturas')->num_rows) {
            throw new DomainException('La cuenta no tiene acceso a facturación.', 403);
        }
        $caja = IzzyPantallaCliente::cajaActiva($modelo->connection(), $empresa, $colaborador);
        if (!$caja) {
            throw new DomainException('Abre la caja para vincular la pantalla.', 409);
        }
        $entrada = file_get_contents('php://input', false, null, 0, 16385);
        if ($entrada === false || strlen($entrada) > 16384) {
            throw new DomainException('El detalle supera el tamaño permitido.', 413);
        }
        $datos = json_decode($entrada, true, 32, JSON_THROW_ON_ERROR);
        $pantalla = new IzzyPantallaCliente($modelo->connectionLogin());
        $resultado = [];
        switch ($datos['accion'] ?? '') {
            case 'estado':
                $resultado['dispositivos'] = $pantalla->dispositivos($base,$empresa,$caja);
                break;
            case 'aceptar':
                IzzyAuthRateLimit::consume("$base:$empresa:$colaborador", (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'pantalla-aceptar');
                $pantalla->aceptarVinculo($base,$empresa,$caja,(string)($datos['codigo'] ?? ''),(string)($datos['nombre'] ?? ''));
                break;
            case 'renombrar':
                if (!is_int($datos['id'] ?? null) || $datos['id'] < 1) throw new DomainException('Dispositivo inválido.', 422);
                $pantalla->renombrar($base,$empresa,$caja,$datos['id'],(string)($datos['nombre'] ?? ''));
                break;
            case 'monitor':
            case 'codigo':
                $resultado = $pantalla->prepararDispositivo($base,$empresa,$caja,$datos['accion'] === 'codigo');
                break;
            case 'publicarCaja':
                if (!is_array($datos['vista'] ?? null)) throw new DomainException('Detalle inválido.', 422);
                $pantalla->publicarCaja($base,$empresa,$caja,$datos['vista']);
                break;
            case 'quitar':
                if (!isset($datos['id']) || !is_int($datos['id']) || $datos['id'] < 0) {
                    throw new DomainException('Dispositivo inválido.', 422);
                }
                $pantalla->quitarDispositivo($base,$empresa,$caja,$datos['id']);
                break;
            case 'vincular':
                $resultado['token'] = $pantalla->vincular($base, $empresa, $caja);
                break;
            case 'publicar':
                if (!is_array($datos['vista'] ?? null)) throw new DomainException('Detalle inválido.', 422);
                $pantalla->publicar($base, $empresa, $caja, $token, $datos['vista']);
                break;
            case 'desvincular':
                $pantalla->desvincular($base, $empresa, $caja, $token);
                break;
            default:
                throw new DomainException('Acción de pantalla inválida.', 400);
        }
    } else {
        throw new DomainException('Método no permitido.', 405);
    }
    echo json_encode(['ok' => true, ...$resultado], JSON_THROW_ON_ERROR);
} catch (OverflowException $error) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'message' => $error->getMessage()]);
} catch (DomainException $error) {
    http_response_code($error->getCode());
    echo json_encode(['ok' => false, 'message' => $error->getMessage()]);
} catch (JsonException $error) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Solicitud de pantalla inválida.']);
} catch (mysqli_sql_exception $error) {
    error_log('IZZY Pantalla cliente: '.$error->getCode());
    http_response_code(503);
    $mensaje = (int)$error->getCode() === 1146
        ? 'La instalación requiere la actualización de Pantalla de cliente.'
        : 'No se pudo conectar la pantalla. Intenta de nuevo.';
    echo json_encode(['ok' => false, 'message' => $mensaje]);
} catch (Throwable $error) {
    error_log('IZZY Pantalla cliente: '.$error->getCode());
    http_response_code(503);
    echo json_encode(['ok' => false, 'message' => 'La pantalla de cliente no está disponible.']);
}
