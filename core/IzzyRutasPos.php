<?php

final class IzzyRutasPos
{
    private const PANELES = [
        'posMesas'=>'mesas', 'posComandas'=>'comandas', 'posProduccion'=>'produccion', 'posInventario'=>'inventario',
        'posClientes'=>'clientes', 'posCombos'=>'combos', 'posPromociones'=>'promociones', 'posConfiguracion'=>'configuracion',
    ];

    public static function panel(string $vista): ?string
    {
        return self::PANELES[$vista] ?? null;
    }

    public static function esExclusiva(string $vista): bool
    {
        return self::panel($vista) !== null || in_array($vista, ['facturasRestaurante', 'cocina'], true);
    }

    private const NOMBRES = [
        'facturasRestaurante' => 'punto-de-venta',
        'posMesas' => 'mesas',
        'posComandas' => 'comandas',
        'posProduccion' => 'recetas-y-produccion',
        'posInventario' => 'inventario',
        'inventario' => 'inventario-general',
        'posClientes' => 'gestion-de-clientes',
        'posCombos' => 'combos',
        'posPromociones' => 'promociones',
        'posConfiguracion' => 'configuracion-del-modulo',
        'users' => 'usuarios',
        'tipoUser' => 'permisos-por-tipo-de-usuario',
        'confCategoria' => 'categorias',
        'facturaCompras' => 'compras',
        'transferencia' => 'movimientos-de-inventario',
    ];

    public static function catalogo(): array
    {
        static $rutas;
        if ($rutas !== null) return $rutas;

        $rutas = self::NOMBRES;
        foreach (glob(dirname(__DIR__).'/vistas/contenido/*-view.php') as $archivo) {
            $vista = basename($archivo, '-view.php');
            if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $vista)
                || in_array($vista, ['login', 'dashboard-pos'], true)) continue;
            $rutas[$vista] ??= strtolower(preg_replace('/(?<=[a-z0-9])([A-Z])/', '-$1', str_replace('_', '-', $vista)));
        }
        return $rutas;
    }

    public static function url(string $vista, array $consulta = [], array $segmentos = []): string
    {
        $ruta = self::catalogo()[$vista] ?? $vista;
        $sufijo = $segmentos ? implode('/', array_map('rawurlencode', $segmentos)).'/' : '';
        return SERVERURL.'pos/'.$ruta.'/'.$sufijo.($consulta ? '?'.http_build_query($consulta) : '');
    }
}
