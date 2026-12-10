<?php
declare(strict_types=1);

require_once __DIR__.'/IzzyNavigationPermissions.php';

function izzyPuedeAdministrarProductoEmpresarial(mainModel $modelo, int $rol): bool
{
    return $rol > 0 && (
        $modelo->getMenuAccesoLoginConsulta($rol, 'productos')->num_rows > 0
        || $modelo->getSubMenuAccesoLoginConsulta($rol, 'productos')->num_rows > 0
        || $modelo->getSubMenu1AccesoLoginConsulta($rol, 'productos')->num_rows > 0
    );
}

function izzyAutorizarFormularioProducto(bool $mutacion, int $id = 0): int
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return 405;
    if (mainModel::validarSesion()['error'] || !IzzyNavigationPermissions::autorizado()) return 401;
    if (empty($_SESSION['izzy_producto_csrf'])
        || !hash_equals($_SESSION['izzy_producto_csrf'],(string)($_POST['producto_csrf'] ?? ''))) return 403;

    $m = new mainModel();
    $rol = (int)$_SESSION['privilegio_sd'];
    if (($_POST['producto_contexto'] ?? '') === 'pos') {
        if (!$m->getMenuAccesoLoginConsulta($rol,'facturasRestaurante')->num_rows
            || !$m->puedeGestionarRestaurante('productos')) return 403;
        if ($mutacion) {
            require_once __DIR__.'/facturasRestaurante/facturasRestauranteModelo.php';
            $config = (new facturasRestauranteModelo())->obtenerConfiguracionOperacion();
            if ((int)$config['solicitar_clave_gestion'] === 1
                && (int)($_SESSION['admin_config_token_expira'] ?? 0) <= time()) return 403;
        }
    } elseif (!izzyPuedeAdministrarProductoEmpresarial($m, $rol)) {
        return 403;
    }

    if ($id > 0 && !$m->ejecutar_consulta_simple_preparada(
        'SELECT 1 FROM productos WHERE productos_id=? AND empresa_id=?','ii',[$id,(int)$_SESSION['empresa_id_sd']]
    )->num_rows) return 404;
    return 200;
}
