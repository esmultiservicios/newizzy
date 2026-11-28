<?php
$quotaRoutes = [
    'facturas' => ['facturas', 'facturasModelo', 'getTotalFacturasRegistradas', 'Facturas del mes'],
    'productos' => ['productos', 'productosModelo', 'getTotalProductosRegistrados', 'Productos'],
    'clientes' => ['clientes', 'clientesModelo', 'getTotalClientesRegistrados', 'Clientes'],
    'empresa' => ['empresas', 'empresaModelo', 'getTotalEmpresasRegistradas', 'Empresas'],
    'users' => ['usuarios', 'usuarioModelo', 'getTotalUsuarios', 'Usuarios activos'],
    'proveedores' => ['proveedores', 'proveedoresModelo', 'getTotalProveedoresRegistrados', 'Proveedores'],
    'colaboradores' => ['colaboradores', 'colaboradorModelo', 'getTotalColaboradoresRegistrados', 'Colaboradores'],
    'confAlmacen' => ['almacenes', 'almacenModelo', 'getTotalAlmacenesRegistrados', 'Almacenes'],
    'confCategoria' => ['categorias', 'categoriaProductosModelo', 'getTotalCategoriasRegistrados', 'Categorías'],
    'confUbicacion' => ['ubicaciones', 'ubicacionModelo', 'getTotalUbicacionesRegistrados', 'Ubicaciones'],
    'facturaCompras' => ['compras', 'comprasModelo', 'getTotalComprasRegistradas', 'Compras del mes'],
    'cotizacion' => ['cotizaciones', 'cotizacionModelo', 'getTotalCotizacionesRegistradas', 'Cotizaciones del mes'],
    'contrato' => ['contratos', 'contratoModelo', 'getTotalContratosRegistrados', 'Contratos'],
    'cuentasContabilidad' => ['cuentas', 'cuentaContabilidadModelo', 'getTotalCuentasRegistradas', 'Cuentas contables'],
    'ingresosContabilidad' => ['ingresos', 'ingresosContabilidadModelo', 'getTotalIngresosRegistrados', 'Ingresos'],
    'gastosContabilidad' => ['egresos', 'egresosContabilidadModelo', 'getTotalEgresosRegistrados', 'Egresos'],
    'secuencia' => ['secuencias', 'secuenciaFacturacionModelo', 'getTotalSecuenciaRegistradas', 'Secuencias'],
    'confTipoPago' => ['tipo_pago', 'tipoPagoModelo', 'getTotalTipoPagoRegistrados', 'Tipos de pago'],
];
$quotaRoute = $ruta[0] ?? '';
if (!isset($quotaRoutes[$quotaRoute]) || basename($vistasR) !== $quotaRoute.'-view.php') {
    return;
}
[$quotaKey, $quotaModel, $quotaMethod, $quotaLabel] = $quotaRoutes[$quotaRoute];
try {
    $quotaConfig = (new mainModel())->getPlanConfiguracionMainModel(true);
    if (!isset($quotaConfig[$quotaKey])) {
        return;
    }
    require_once __DIR__.'/../../../modelos/'.$quotaModel.'.php';
    $quotaCounter = new $quotaModel();
    $quotaUsed = (int)$quotaCounter->$quotaMethod();
    $quotaLimit = max(0, (int)$quotaConfig[$quotaKey]);
    if ($quotaKey === 'usuarios') {
        $quotaLimit += max(0, (int)$quotaCounter->getTotalUsuariosExtras());
    }
} catch (Throwable $error) {
    error_log('IZZY: no se pudo mostrar el cupo en '.$quotaRoute.' ('.get_class($error).').');
    return;
}
$quotaAvailable = max(0, $quotaLimit - $quotaUsed);
?>
<style>
.izzy-plan-quota{display:inline-flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:.35rem;margin-left:auto;text-align:right}
.izzy-plan-quota-item{margin-left:auto;list-style:none}
.izzy-plan-quota-heading{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem}
.izzy-plan-quota .badge{white-space:normal}
</style>
<span class="izzy-plan-quota" role="status">
    <span class="badge badge-info badge-pill p-2"><?= htmlspecialchars($quotaLabel, ENT_QUOTES, 'UTF-8') ?> · <?= $quotaUsed ?> / <?= $quotaLimit ?> usados</span>
    <span class="badge badge-info badge-pill p-2"><i class="fas <?= $quotaAvailable ? 'fa-check-circle' : 'fa-lock' ?>" aria-hidden="true"></i> <?= $quotaAvailable ?> disponibles según el plan</span>
</span>
<?php if ($quotaAvailable === 0): ?>
<script>
(() => {
    const selectors = {
        facturas: '#reg_factura, #guardar_factura',
        cotizacion: '#reg_cotizacion',
        facturaCompras: '#reg_factura',
        clientes: '#btn_nuevo_cliente',
        secuencia: '#btn_nueva_secuencia',
        gastosContabilidad: '#btnEgresosIngresar'
    };
    const selector = selectors[<?= json_encode($quotaRoute, JSON_HEX_TAG) ?>] || 'button.table_crear, a.table_crear';
    const lock = () => document.querySelectorAll(selector).forEach(button => {
        button.setAttribute('aria-disabled', 'true');
        button.classList.add('disabled');
        if ('disabled' in button) button.disabled = true;
    });
    document.addEventListener('click', event => {
        if (!(event.target instanceof Element) || !event.target.closest(selector)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
    }, true);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', lock);
    else lock();
})();
</script>
<?php endif; ?>
