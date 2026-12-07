<?php
require_once dirname(__DIR__, 2).'/core/facturasRestaurante/facturasRestauranteModelo.php';
$esc = static fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
$moneda = static fn($valor) => 'L '.number_format((float)$valor, 2);
$cantidad = static fn($valor) => rtrim(rtrim(number_format((float)$valor, 6, '.', ','), '0'), '.');
$resumen = null;
$periodo = is_string($consultaOriginal['periodo'] ?? null) ? (int)$consultaOriginal['periodo'] : 1;
$colaborador = filter_var($consultaOriginal['usuario'] ?? 0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]) ?: 0;
$zona=new DateTimeZone('America/Tegucigalpa');
$actual=new DateTimeImmutable('today',$zona);
$fechaValida=static function ($valor) use ($zona) {
    if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D',$valor)) return null;
    $dia=DateTimeImmutable::createFromFormat('!Y-m-d',$valor,$zona);
    return $dia && $dia->format('Y-m-d')===$valor ? $dia : null;
};
$fin=$fechaValida($consultaOriginal['hasta'] ?? null) ?? $actual;
$personalizado=($consultaOriginal['periodo'] ?? '')==='personalizado';
if (!in_array($periodo,[1,7,14,30],true)) $periodo=7;
$desde=$personalizado ? $fechaValida($consultaOriginal['desde'] ?? null) : $fin->modify('-'.($periodo-1).' days');
$invalido=!$desde || $desde>$fin || $fin>$actual || $desde->diff($fin)->days>=366
    || (isset($consultaOriginal['hasta']) && !$fechaValida($consultaOriginal['hasta']));
if (!$invalido) $periodo=$desde->diff($fin)->days+1;
try {
    $productoDashboard = $izzyProducto;
    if ($izzyContextoRestaurante) $productoDashboard['capacidades'] = $capacidadesRestaurante;
    if (!$invalido) $resumen = (new facturasRestauranteModelo())->resumenDashboardPos($productoDashboard, $periodo, $colaborador, $fin);
} catch (Throwable $error) {
    error_log('IZZY Dashboard POS: '.$error->getCode());
}
?>
<section class="pos-dashboard" aria-labelledby="pos-dashboard-titulo">
    <header class="pos-dashboard-header">
        <div class="pos-dashboard-titulo">
            <i class="fas fa-th-large" aria-hidden="true"></i>
            <div><h1 id="pos-dashboard-titulo">Dashboard POS</h1><p>Resumen general de ventas, operación e inventario del restaurante.</p></div>
        </div>
        <div class="pos-dashboard-barra-filtros">
            <?php if (!$invalido):
                $mesesFecha=['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
                $fechaMostrada=$desde==$fin ? $fin->format('j').' de '.$mesesFecha[(int)$fin->format('n')-1].' de '.$fin->format('Y') : $desde->format('d/m/Y').' – '.$fin->format('d/m/Y');
            ?>
            <div class="pos-dashboard-contexto">
                <span><i class="fas fa-calendar-alt" aria-hidden="true"></i><?= $esc($fechaMostrada) ?></span>
                <?php if ($resumen): ?><span><i class="fas fa-store" aria-hidden="true"></i><?= $esc($resumen['alcance']) ?></span><?php endif; ?>
            </div>
            <?php endif; ?>
        <form class="pos-dashboard-periodo izzy-filtros-alineados" method="get" action="<?= $esc($izzyRutaOperativa('dashboard')) ?>" data-navegacion-parcial>
            <div class="pos-periodo-campo"><label for="pos-periodo">Período</label>
            <select class="form-control" id="pos-periodo" name="periodo" data-no-empty-option="1">
                <?php foreach ([1,7,14,30] as $opcion): ?>
                    <option value="<?= $opcion ?>"<?= !$personalizado && $opcion === $periodo ? ' selected' : '' ?>><?= $opcion===1?'Hoy / un día':$opcion.' días' ?></option>
                <?php endforeach; ?>
                <option value="personalizado"<?= $personalizado?' selected':'' ?>>Personalizado</option>
            </select></div>
            <div class="pos-periodo-campo pos-periodo-fecha"><label for="pos-desde">Desde</label><input class="form-control" type="date" id="pos-desde" name="desde" required max="<?= $actual->format('Y-m-d') ?>" value="<?= $desde?->format('Y-m-d') ?>"></div>
            <div class="pos-periodo-campo pos-periodo-fecha"><label for="pos-hasta">Hasta</label><input id="pos-hasta" class="form-control" type="date" name="hasta" required max="<?= $actual->format('Y-m-d') ?>" value="<?= $fin->format('Y-m-d') ?>"></div>
            <?php if ($resumen && $resumen['colaboradores']): ?>
                <div class="pos-periodo-campo"><label for="pos-dashboard-usuario">Usuario</label><select class="form-control" id="pos-dashboard-usuario" name="usuario">
                    <option value="0">Todos los usuarios</option>
                    <?php foreach ($resumen['colaboradores'] as $fila): ?><option value="<?= (int)$fila['colaboradores_id'] ?>"<?= (int)$fila['colaboradores_id'] === $colaborador ? ' selected' : '' ?>><?= $esc($fila['nombre']) ?></option><?php endforeach; ?>
                </select></div>
            <?php endif; ?>
            <button class="btn btn-primary" type="submit"><i class="fas fa-sync-alt" aria-hidden="true"></i> Actualizar</button>
        </form>
        </div>
    </header>
    <?php if ($invalido): ?>
        <p role="alert" class="alert alert-warning">Elige fechas en orden, hasta hoy y con un máximo de 366 días.</p>
    <?php elseif ($resumen === null): ?>
        <div class="alert alert-warning" role="alert"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> No se pudo consultar el resumen. <a href="<?= htmlspecialchars($izzyRutaOperativa('dashboard'),ENT_QUOTES,'UTF-8') ?>">Volver a consultar</a></div>
    <?php else: ?>

<?php
$fiscal = $resumen['fiscal'];
$caja = $resumen['caja'];
$secuencia = $fiscal['secuencia'];
$anterior = $resumen['anterior'];
$ticket = $resumen['emitidas'] ? $resumen['total'] / $resumen['emitidas'] : 0;
$ticketAnterior = $anterior['facturas'] ? $anterior['ventas'] / $anterior['facturas'] : 0;
$mesas = $resumen['mesas'] ?? null;
$indicadores = [
    ['Ventas'.($periodo === 1 && $fin == $actual ? ' del día' : ' del período'), $moneda($resumen['total']), 'coins', 'verde', $resumen['total'], $anterior['ventas']],
    ['Órdenes', $cantidad($resumen['ordenes']), 'receipt', 'azul', $resumen['ordenes'], $anterior['ordenes']],
    ['Clientes atendidos', $cantidad($resumen['clientes']), 'users', 'violeta', $resumen['clientes'], $anterior['clientes']],
    ['Ticket promedio', $moneda($ticket), 'shopping-basket', 'ambar', $ticket, $ticketAnterior],
    ['Mesas ocupadas', $mesas ? $mesas['ocupadas'].' / '.$mesas['total'] : '—', 'concierge-bell', 'rojo', null, null]
];
$rol=(int)($_SESSION['privilegio_sd'] ?? 0);
$accesoModelo=new mainModel();
$permiso=static fn($nivel,$ruta) => (bool)($nivel==='menu'
    ? $accesoModelo->getMenuAccesoLoginConsulta($rol,$ruta)
    : ($nivel==='submenu1' ? $accesoModelo->getSubMenu1AccesoLoginConsulta($rol,$ruta)
        : $accesoModelo->getSubMenuAccesoLoginConsulta($rol,$ruta)))->num_rows;
$operacion=$permiso('menu','facturasRestaurante');
$puedeAdministrarCaja=$permiso('submenu','cajas');
$puedeConsultarComandas=$operacion && in_array('comandas',$productoDashboard['capacidades'],true) && $accesoModelo->puedeAbrirModuloPos('posComandas');
$accesos=[
    ['Punto de venta','facturasRestaurante','shopping-cart','verde',$operacion],
    ['Comandas','posComandas','clipboard-list','azul',$puedeConsultarComandas],
    ['Mesas','posMesas','chair','violeta',$operacion && $mesas !== null && $accesoModelo->puedeAbrirModuloPos('posMesas')],
    ['Caja','cajas','cash-register','ambar',$puedeAdministrarCaja],
    ['Productos','productos','box','azul',$permiso('submenu','productos')],
    ['Inventario','posInventario','cubes','verde',$operacion && isset($resumen['inventario'])],
    ['Clientes','clientes','users','cian',$permiso('submenu','clientes')],
    ['Cocina','cocina','utensils','rojo',isset($resumen['pedidos'])],
    ['Reportes','reporteVentas','chart-bar','violeta',$permiso('submenu1','reporteVentas')],
];
$alertas = [];
if (isset($resumen['inventario'])) $alertas[] = ['Stock bajo', (int)($resumen['inventario'][0]['total_alertas'] ?? 0), 'Existencia igual o menor al mínimo.', 'exclamation-triangle','ambar', $operacion ? $izzyRutaOperativa('posInventario', ['stock'=>'bajo']) : $izzyRutaOperativa('inventario')];
if (isset($resumen['pedidos']) && $puedeConsultarComandas) {
    $alertas[] = ['Comandas en preparación', (int)$resumen['preparacion'], 'En cocina y barra.', 'clipboard-list','rojo',$izzyRutaOperativa('posComandas', ['estado'=>'preparacion'])];
    $alertas[] = ['Pedidos urgentes', (int)$resumen['urgentes'], 'Marcados como urgentes en cocina.', 'clock','rojo',$izzyRutaOperativa('posComandas', ['estado'=>'urgentes'])];
}
$estadoVacio = static function(string $icono,string $titulo,string $detalle) use ($esc): void {
    ?>
    <div class="pos-dashboard-vacio">
        <i class="fas fa-<?= $esc($icono) ?>" aria-hidden="true"></i>
        <strong><?= $esc($titulo) ?></strong><p><?= $esc($detalle) ?></p>
    </div>
    <?php
};
$paleta = ['#0078F0','#7845D6','#009E55','#F59E0B','#00A6D6','#64748B'];
?>
<dl class="pos-dashboard-indicadores">
<?php foreach ($indicadores as $idx=>[$titulo,$valor,$icono,$tono,$cifra,$previo]): ?>
    <div class="pos-dashboard-indicador" data-tono="<?= $tono ?>">
        <dt><i class="fas fa-<?= $icono ?>" aria-hidden="true"></i><?= $esc($titulo) ?></dt><dd><?= $esc($valor) ?></dd>
        <dd class="pos-dashboard-nota">
        <?php if ($idx===4): ?>
            <?= $mesas && $mesas['total'] ? $esc(number_format(100*$mesas['ocupadas']/$mesas['total'],1)).' % de ocupación · Actual' : ($mesas ? 'Sin mesas registradas' : 'Sin servicio de mesas habilitado') ?>
        <?php elseif ($previo>0): $variacion=100*($cifra-$previo)/$previo; ?>
            <strong class="<?= $variacion<0?'pos-descenso':'pos-aumento' ?>"><?= $esc(sprintf('%+.1f %%',$variacion)) ?></strong> vs. período anterior
        <?php else: ?>Sin base de comparación<?php endif; ?>
        </dd>
    </div>
<?php endforeach; ?>
</dl>
<?php if ($alertas): ?><div class="pos-dashboard-alertas" aria-label="Alertas operativas actuales">
<?php foreach ($alertas as [$titulo,$valor,$detalle,$icono,$tono,$url]): ?>
    <a class="pos-dashboard-alerta" data-tono="<?= $tono ?>" href="<?= $esc($url) ?>"><i class="fas fa-<?= $icono ?>" aria-hidden="true"></i><span><strong><?= $valor ?> · <?= $esc($titulo) ?></strong><small><?= $esc($detalle) ?></small></span><i class="fas fa-arrow-right" aria-hidden="true"></i></a>
<?php endforeach; ?>
</div><?php endif; ?>

<div class="pos-dashboard-analitica">
<section class="pos-dashboard-panel" aria-labelledby="pos-dashboard-ventas">
    <h2 id="pos-dashboard-ventas"><i class="fas fa-chart-bar" aria-hidden="true"></i><?= $periodo===1 || $periodo===7 ? 'Ventas de los últimos 7 días' : 'Ventas del período' ?></h2>
    <?php
        $serie=$resumen['semana'];
        $pico=max(0,...array_column($serie,'ventas'));
        $paso=10**floor(log10(max(1,$pico)))/2;
        $maximo=max($paso,ceil($pico/$paso)*$paso);
    ?>
    <?php if ($pico<=0): $estadoVacio('chart-bar','Sin ventas registradas','No hay ventas facturadas en las fechas del gráfico.'); else: ?>
    <div class="pos-dashboard-eje-contenedor">
        <ul class="pos-dashboard-eje" aria-hidden="true"><?php for($i=4;$i>=0;$i--): ?><li>L <?= number_format($i*$maximo/4,0) ?></li><?php endfor; ?></ul>
    <ul class="pos-dashboard-grafico" style="--dias:<?= count($serie) ?>">
    <?php foreach ($serie as ['fecha'=>$fecha,'ventas'=>$importe]): $tooltip=$fecha->format('d/m/Y').' · '.$moneda($importe); ?>
        <li tabindex="0" title="<?= $esc($tooltip) ?>" aria-label="<?= $esc($tooltip) ?>">
            <span class="pos-dashboard-barra" style="--altura:<?= (float)max(0,$importe/$maximo*100) ?>%" data-importe="<?= $importe>0 ? $esc('L '.number_format($importe,0)) : '' ?>" aria-hidden="true"><?= $importe>0 ? $esc('L '.number_format($importe,0)) : '' ?></span>
            <time datetime="<?= $fecha->format('Y-m-d') ?>"><?= $fecha->format('d/m') ?></time>
        </li>
    <?php endforeach; ?>
    </ul></div><?php endif; ?>
</section>
<?php foreach (['pagos'=>['Ventas por método de pago','credit-card','importe'], 'canales'=>['Órdenes por canal','store','cantidad']] as $grupo=>[$titulo,$icono,$campo]):
    $filas=$resumen[$grupo];
    $total=array_sum(array_column($filas,$campo));
    ?>
    <section class="pos-dashboard-panel" aria-labelledby="pos-dashboard-<?= $grupo ?>">
        <h2 id="pos-dashboard-<?= $grupo ?>"><i class="fas fa-<?= $icono ?>" aria-hidden="true"></i><?= $titulo ?></h2>
        <?php if ($total<=0): ?><?php $estadoVacio($icono,'Sin movimientos','No hay registros para este período.'); ?><?php else: ?>
        <div class="pos-dashboard-desglose">
            <div class="pos-dashboard-anillo">
                <svg viewBox="0 0 108 108" role="img" aria-label="<?= $titulo ?>">
                    <circle cx="54" cy="54" r="42" fill="none" stroke="#DCE5F0" stroke-width="17"/>
                    <?php $inicioArco=0; foreach ($filas as $idx=>$fila):
                        $arco=max(0,$fila[$campo])/$total*100;
                        $nombre=$fila['nombre'] ?? (['mesa'=>'Salón','llevar'=>'Para llevar','domicilio'=>'Delivery'][$fila['servicio']] ?? ucfirst($fila['servicio']));
                        $filas[$idx]['nombreVisible']=$nombre;
                        $filas[$idx]['porcentaje']=$arco;
                    ?>
                    <?php if ($arco>0): ?><circle tabindex="0" class="pos-dashboard-segmento" cx="54" cy="54" r="42" pathLength="100" fill="none" stroke="<?= $paleta[$idx%count($paleta)] ?>" stroke-width="17" stroke-dasharray="<?= min(100,$arco) ?> 100" stroke-dashoffset="<?= -$inicioArco ?>" transform="rotate(-90 54 54)"><title><?= $esc($nombre.' · '.number_format($arco,1).' %') ?></title></circle><?php endif; ?>
                    <?php $inicioArco+=$arco; endforeach; ?>
                </svg>
                <span><strong><?= $grupo==='pagos'?$moneda($total):$cantidad($total) ?></strong><small><?= $grupo==='pagos'?'Total cobrado':'Órdenes' ?></small></span>
            </div>
            <ul class="pos-dashboard-distribucion">
                <?php foreach ($filas as $idx=>$fila): ?>
                <li<?= $grupo==='canales' ? ' title="'.$esc('Venta facturada · '.$moneda($fila['importe'])).'"' : '' ?>><i style="--muestra:<?= $paleta[$idx%count($paleta)] ?>" aria-hidden="true"></i><span><?= $esc($fila['nombreVisible']) ?></span><small><?= number_format($fila['porcentaje'],1) ?> %</small><strong><?= $grupo==='pagos'?$moneda($fila[$campo]):$cantidad($fila[$campo]) ?></strong></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
</div>

<div class="pos-dashboard-inferior">
<section class="pos-dashboard-panel" aria-labelledby="pos-dashboard-destacados">
    <div class="pos-dashboard-panel-heading"><h2 id="pos-dashboard-destacados"><i class="fas fa-trophy pos-ambar" aria-hidden="true"></i>Top 5 productos más vendidos</h2>
    <?php if ($permiso('submenu','productos')): ?><a class="pos-dashboard-enlace" href="<?= $esc($izzyRutaOperativa('productos')) ?>">Ver catálogo <i class="fas fa-arrow-right" aria-hidden="true"></i></a><?php endif; ?></div>
    <?php if (!$resumen['productos']): ?><?php $estadoVacio('box-open','Sin productos vendidos','Cuando se registren ventas, los productos aparecerán aquí.'); ?><?php else: ?>
    <table class="pos-dashboard-tabla"><thead><tr><th scope="col">#</th><th scope="col">Producto</th><th scope="col">Cantidad</th><th scope="col">Ventas</th></tr></thead><tbody>
        <?php foreach ($resumen['productos'] as $idx=>$item):
            $archivo=basename((string)$item['file_name']);
            $foto=$archivo!=='' && is_file(dirname(__DIR__).'/plantilla/img/products/'.$archivo) ? $serverUrlSafe.'vistas/plantilla/img/products/'.rawurlencode($archivo) : '';
        ?>
        <tr><td><?= $idx+1 ?></td><th scope="row">
            <?php if ($foto): ?><button type="button" class="iv-trigger pos-dashboard-foto" data-iv-src="<?= $foto ?>" data-iv-title="<?= $esc($item['nombre']) ?>" aria-label="Ampliar imagen de <?= $esc($item['nombre']) ?>"><img src="<?= $foto ?>" alt="" loading="lazy"></button><?php else: ?><span class="pos-dashboard-placeholder"><i class="fas fa-box" aria-hidden="true"></i></span><?php endif; ?>
            <span class="pos-dashboard-producto-nombre"><?= $esc($item['nombre']) ?><small><?= $esc($item['categoria'] ?: 'Sin categoría') ?></small></span></th><td><?= $cantidad($item['cantidad']) ?></td><td><?= $moneda($item['importe']) ?>
            <?php if ($item['total_neto']>0 && $item['importe']>0): $parte=min(100,100*$item['importe']/$item['total_neto']); ?><meter min="0" max="100" value="<?= $parte ?>" aria-label="<?= $esc(number_format($parte,1).' % de las ventas netas') ?>"></meter><?php endif; ?></td></tr>
        <?php endforeach; ?>
    </tbody></table><?php endif; ?>
</section>
<section class="pos-dashboard-panel" aria-labelledby="pos-dashboard-comprobantes">
    <div class="pos-dashboard-panel-heading"><h2 id="pos-dashboard-comprobantes"><i class="fas fa-clock" aria-hidden="true"></i>Actividad reciente</h2>
    <?php if ($permiso('submenu1','reporteVentas')): ?><a class="pos-dashboard-enlace" href="<?= $esc($izzyRutaOperativa('reporteVentas')) ?>">Ver reporte <i class="fas fa-arrow-right" aria-hidden="true"></i></a><?php endif; ?></div>
    <?php if (!$resumen['actividad']): $estadoVacio('history','Sin actividad reciente','No se registraron operaciones en el período.'); endif; ?>
    <ul class="pos-dashboard-lista pos-dashboard-actividad">
    <?php foreach ($resumen['actividad'] as $item): ?>
        <li>
            <i class="fas fa-<?= $esc($item['icono']) ?> pos-dashboard-evento" data-tono="<?= $esc($item['tono']) ?>" aria-hidden="true"></i>
            <span><strong><?= $esc($item['titulo']) ?></strong><small><?= $esc($item['detalle']) ?></small></span>
            <span><time datetime="<?= $esc(str_replace(' ','T',$item['fecha'])) ?>"><?= $esc(date('d/m H:i',strtotime($item['fecha']))) ?></time><?php if ($item['importe']!==null): ?><strong><?= $moneda($item['importe']) ?></strong><?php endif; ?></span>
        </li>
    <?php endforeach; ?>
    </ul>
</section>
<section class="pos-dashboard-panel" id="pos-dashboard-caja">
    <div class="pos-dashboard-panel-heading"><h2><i class="fas fa-cash-register" aria-hidden="true"></i>Estado de caja</h2><span class="pos-dashboard-estado" data-abierto="<?= $caja?'1':'0' ?>"><?= $caja?'Abierta':'Cerrada' ?></span></div>
    <?php if ($caja): ?>
    <p class="pos-dashboard-caja-contexto">Su turno está abierto · #<?= (int)$caja['apertura_id'] ?></p>
    <dl class="pos-dashboard-saldos">
        <div><dt>Saldo inicial</dt><dd><?= $moneda($caja['apertura']) ?></dd></div>
        <div><dt>Cobros en efectivo</dt><dd><?= $moneda($caja['ingresos']) ?></dd></div>
        <div><dt>Retiros en efectivo</dt><dd><?= $caja['retiros']===null ? 'Sin cuenta asignada' : $moneda($caja['retiros']) ?></dd></div>
        <div class="pos-dashboard-saldo"><dt>Efectivo esperado</dt><dd><?= $caja['retiros']===null ? '—' : $moneda($caja['apertura']+$caja['ingresos']-$caja['retiros']) ?></dd></div>
    </dl>
    <?php else: ?><?php $estadoVacio('lock','Caja cerrada','Sin caja abierta para su usuario.'); ?><?php endif; ?>
    <?php if ($puedeAdministrarCaja): ?><div class="pos-dashboard-caja-acciones"><a class="btn btn-primary pos-dashboard-enlace" href="<?= $esc($izzyRutaOperativa('cajas')) ?>"><i class="fas fa-cog" aria-hidden="true"></i> Administrar caja</a></div><?php endif; ?>
</section>
<section class="pos-dashboard-panel" id="pos-dashboard-cai">
    <?php $estados=['activa'=>(int)$fiscal['contador']<=5?'Próximo a vencer':'Vigente','vencida'=>'Vencido','agotada'=>'Agotado','no_iniciada'=>'Por iniciar','sin_configurar'=>'Sin configurar']; ?>
    <div class="pos-dashboard-panel-heading"><h2><i class="fas fa-file-alt" aria-hidden="true"></i>CAI · Facturación</h2><span class="pos-dashboard-estado" data-abierto="<?= $fiscal['estado']==='activa' && (int)$fiscal['contador']>5?'1':'0' ?>"><?= $esc($estados[$fiscal['estado']] ?? ucfirst($fiscal['estado'])) ?></span></div>
    <?php if ($secuencia && $fiscal['estado']!=='sin_configurar'):
        $pad=static fn($v)=>str_pad((string)$v,max(1,min(24,(int)$secuencia['relleno'])),'0',STR_PAD_LEFT);
        $totalRango=intdiv(max(0,(int)$secuencia['rango_final']-(int)$secuencia['rango_inicial']),max(1,(int)$secuencia['incremento']))+1;
    ?>
        <div class="pos-dashboard-fiscal-total"><span>Facturas disponibles</span><strong><?= $cantidad($fiscal['facturasPendientes']) ?></strong></div>
        <dl class="pos-dashboard-saldos">
            <div><dt>Prefijo</dt><dd><?= $esc($secuencia['prefijo']) ?></dd></div>
            <div><dt>Rango</dt><dd><?= $pad($secuencia['rango_inicial']) ?> – <?= $pad($secuencia['rango_final']) ?></dd></div>
            <div><dt>Siguiente</dt><dd><?= $pad($secuencia['siguiente']) ?></dd></div>
            <div><dt>Vence</dt><dd><?= $esc(date('d/m/Y',strtotime($fiscal['fechaLimite']))) ?></dd></div>
        </dl>
        <meter min="0" max="<?= $totalRango ?>" value="<?= min($totalRango,(int)$fiscal['facturasPendientes']) ?>" aria-label="Comprobantes disponibles"></meter><small class="pos-dashboard-cai-nota">Disponibilidad del rango autorizado</small>
    <?php else: ?><?php $estadoVacio('file-alt','Sin secuencia fiscal','No hay una secuencia fiscal configurada.'); ?><?php endif; ?>
</section>
</div>

<section class="pos-dashboard-panel pos-dashboard-respaldo" aria-label="Comparativo y accesos rápidos">
    <h2><i class="fas fa-chart-line" aria-hidden="true"></i>Comparativo con el período anterior</h2>
    <p>Conozca la evolución de las operaciones de su negocio.</p>
    <dl>
    <?php
    $comparativos = [
        ['Ventas',$resumen['total'],$anterior['ventas'],$moneda,'money-bill','verde'],
        ['Facturas',$resumen['emitidas'],$anterior['facturas'],$cantidad,'receipt','azul'],
        ['Cuentas abiertas',$resumen['cuentas']??null,null,$cantidad,'folder-open','violeta'],
        ['Facturas disponibles',$fiscal['facturasPendientes'],null,$cantidad,'file-alt','cian']
    ];
    foreach ($comparativos as [$titulo,$valor,$previo,$formato,$icono,$tono]): if ($valor===null) continue; ?>
        <div data-tono="<?= $tono ?>">
            <dt><i class="fas fa-<?= $icono ?>" aria-hidden="true"></i><?= $titulo ?></dt>
            <dd><?= $formato($valor) ?></dd>
            <?php if ($previo!==null): ?>
            <dd>Anterior <?= $formato($previo) ?> · Diferencia <?= $formato($valor-$previo) ?></dd>
            <dd><?= $previo>0 ? $esc(sprintf('%+.1f %%',100*($valor-$previo)/$previo)) : 'Sin base de comparación' ?></dd>
            <?php else: ?><dd>Estado actual</dd><?php endif; ?>
        </div>
    <?php endforeach; ?>
    </dl>
    <div class="pos-dashboard-rapidos">
        <h2 id="pos-dashboard-rapidos"><i class="fas fa-bolt pos-ambar" aria-hidden="true"></i>Accesos rápidos</h2>
        <div class="pos-dashboard-atajos" aria-labelledby="pos-dashboard-rapidos">
        <?php foreach ($accesos as [$titulo,$ruta,$icono,$tono,$autorizado]): if (!$autorizado) continue; ?>
            <a data-tono="<?= $tono ?>" href="<?= $esc($izzyRutaOperativa($ruta)) ?>"><i class="fas fa-<?= $icono ?>" aria-hidden="true"></i><?= $esc($titulo) ?></a>
        <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
</section>
