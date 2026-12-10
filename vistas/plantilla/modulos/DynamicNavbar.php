<?php
require_once __DIR__.'/../../../core/IzzyRutasPos.php';
require_once __DIR__.'/../../../core/IzzySupportAccess.php';
// Menu navegación dinámico desde base de datos
class DynamicNavbar {
    private $conexion;
    
    public function __construct(private ?array $menuPos = null, private array $capacidadesPos = [],
        private ?string $volverEmpresarial = null, private ?string $irPos = null) {
        // Inicializa la conexión a la base de datos (ajusta según tu configuración)
        $this->conexion = $this->conectar();
    }

    private function enlace(string $ruta): string {
        return htmlspecialchars(($this->menuPos !== null ? IzzyRutasPos::url($ruta) : SERVERURL.$ruta.'/'), ENT_QUOTES, 'UTF-8');
    }
    
    private function filtrarNavegacion(array $opciones): array
    {
        return $this->menuPos !== null ? $opciones : array_filter($opciones,
            static fn(array $opcion): bool => !IzzyRutasPos::esExclusiva($opcion['name']));
    }

    private function conectar() {
        // Configura la conexión a la base de datos según tu entorno
        $servidor = SERVER;
        $usuario = USER;
        $clave = PASS;
        $base_datos = $GLOBALS['db']; // Usando la variable global de la base de datos
        
        $conexion = new mysqli($servidor, $usuario, $clave, $base_datos);
        
        // Verificar conexión
        if ($conexion->connect_error) {
            die("Error de conexión: " . $conexion->connect_error);
        }
        
        $conexion->set_charset("utf8");
        return $conexion;
    }
    
    // Obtener los menús principales
    public function getMenus() {
        $menus = [];
        $soporteCentral = IzzySupportAccess::operatorId() !== null;
        
        $query = "
            SELECT m.menu_id, m.name, m.icon, m.descripcion
            FROM menu m
            WHERE m.visible = 1
              AND (EXISTS (SELECT 1 FROM menu_plan portal JOIN plan p ON p.planes_id = portal.planes_id
                          WHERE portal.menu_id = m.menu_id AND portal.estado = 1)
                  OR (?=1 AND m.name='sistema'))
            ORDER BY m.orden ASC, m.menu_id ASC";
        
        $result = $this->conexion->execute_query($query,[(int)$soporteCentral]);
        
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $menus[] = $row;
            }
        }
        
        return $menus;
    }

    private ?array $submenusPorMenu = null;
    private ?array $submenusPorNivel = null;

    public function getSubmenus($menu_id): array
    {
        if ($this->submenusPorMenu === null) {
            $rows = $this->conexion->query("
                SELECT sm.menu_id, sm.submenu_id, sm.name, sm.icon, sm.descripcion
                FROM submenu sm
                WHERE sm.visible = 1
                  AND EXISTS (SELECT 1 FROM submenu_plan portal JOIN plan p ON p.planes_id = portal.planes_id
                              WHERE portal.submenu_id = sm.submenu_id AND portal.estado = 1)
                ORDER BY sm.menu_id, sm.orden, sm.submenu_id");
            $this->submenusPorMenu = [];
            foreach ($rows as $row) {
                $padre = $row['menu_id'];
                unset($row['menu_id']);
                $this->submenusPorMenu[$padre][] = $row;
            }
        }
        return $this->submenusPorMenu[$menu_id] ?? [];
    }

    public function getSubmenus1($submenu_id): array
    {
        if ($this->submenusPorNivel === null) {
            $rows = $this->conexion->query("
                SELECT sm1.submenu_id, sm1.submenu1_id, sm1.name, sm1.icon, sm1.descripcion
                FROM submenu1 sm1
                WHERE sm1.visible = 1
                  AND EXISTS (SELECT 1 FROM submenu1_plan portal JOIN plan p ON p.planes_id = portal.planes_id
                              WHERE portal.submenu1_id = sm1.submenu1_id AND portal.estado = 1)
                ORDER BY sm1.submenu_id, sm1.orden, sm1.submenu1_id");
            $this->submenusPorNivel = [];
            foreach ($rows as $row) {
                $padre = $row['submenu_id'];
                unset($row['submenu_id']);
                $this->submenusPorNivel[$padre][] = $row;
            }
        }
        return $this->submenusPorNivel[$submenu_id] ?? [];
    }

    private function proyectarMenuPos(array $menus): array {
        $roots = array_column($menus, null, 'name');
        $projected = [];
        foreach ($this->menuPos as $route) {
            if ($route === 'cocina' && !array_intersect(['cocina','barra'], $this->capacidadesPos)) continue;
            if ($route === 'almacen' && !in_array('inventario', $this->capacidadesPos, true)) continue;

            if (in_array($route, ['productos','clientes'], true)) {
                $parent = $route === 'productos' ? 'almacen' : 'ventas';
                if (!isset($roots[$parent])) continue;
                foreach ($this->getSubmenus($roots[$parent]['menu_id']) as $item) {
                    if ($item['name'] !== $route) continue;
                    $projected[] = $item + ['menu_id'=>null, 'level'=>'submenu'];
                    break;
                }
                continue;
            }

            if (isset($roots[$route])) $projected[] = $roots[$route];
        }
        return $projected;
    }


    private static function atributoTono(string $ruta, string $etiqueta, string $raiz = ''): string
    {
        $clave = strtolower(strtr($ruta.' '.$etiqueta, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','Á'=>'a','É'=>'e','Í'=>'i','Ó'=>'o','Ú'=>'u']));
        if (str_contains(strtolower($raiz), 'contabil')) {
            $tono = match (true) {
                str_contains($clave, 'ingreso') => 'green',
                (bool)preg_match('/gasto|egreso|cheque/', $clave) => 'orange',
                default => 'accounting',
            };
        } else {
            $tono = 'blue';
            foreach ([
                '/productoscomerciales|productos comerciales/' => 'violet',
                '/asignacionplanes|asignar planes|mesas/' => 'indigo',
                '/administrarapi|administracion de apis|^api /' => 'green',
                '/^menus? | menus$/' => 'blue',
                '/registrarplanes|^planes | planes$/' => 'orange',
                '/punto de venta|facturasrestaurante|ir a izzy pos|recursos humanos/' => 'teal',
                '/comandas?|^barra /' => 'orange',
                '/^(?:pos-)?cajas? /' => 'green',
                '/^almacen |^inventario /' => 'violet',
                '/^(?:pos)?sistema /' => 'slate',
                '/dashboard|inicio/' => 'cyan',
                '/venta|factura/' => 'green',
                '/compra|proveedor|restaurante/' => 'orange',
                '/almacen|inventario|producto|categoria/' => 'violet',
                '/contabil|banc|caja/' => 'indigo',
                '/recursos|usuario|cliente|personal|empleado/' => 'cyan',
                '/reporte|consulta/' => 'yellow',
                '/cocina|produccion/' => 'red',
            ] as $patron => $color) {
                if (preg_match($patron, $clave)) {
                    $tono = $color;
                    break;
                }
            }
        }
        return ' data-sidebar-tone="'.$tono.'"';
    }

    private function enlacesCatalogoPos(string $icono): string
    {
        $rama = static function (string $id, string $padre, string $nombre, string $icono): string {
            return '<a class="nav-link collapsed link" href="#" data-sidebar-branch role="button" aria-expanded="false"
                aria-controls="'.$padre.'" id="'.$id.'" data-nav-level="submenu" data-nav-permission="productos"'.self::atributoTono($id,$nombre).'>
                <div class="sb-nav-link-icon"><i class="'.$icono.'" aria-hidden="true"></i></div>
                <span class="menu-text">'.$nombre.'</span><div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down" aria-hidden="true"></i></div></a>';
        };
        $link = static function (string $id, string $url, string $nombre, string $icono, string $nivel = 'submenu', string $permiso = 'productos'): string {
            return '<a class="nav-link link" id="pos-'.$id.'" href="'.$url.'" data-nav-level="'.$nivel.'" data-nav-permission="'.$permiso.'"'.self::atributoTono('pos-'.$id,$nombre).'>
                <div class="sb-nav-link-icon"><i class="fas '.$icono.'" aria-hidden="true"></i></div>
                <span class="menu-text">'.$nombre.'</span></a>';
        };
        $html = $rama('productos','posProductosRama','Productos',$icono)
            .'<div class="collapse" id="posProductosRama" aria-labelledby="productos"><nav class="sb-sidenav-menu-nested nav">'
            .$rama('posCatalogo','posCatalogoRama','Catálogo','fas fa-th-large')
            .'<div class="collapse" id="posCatalogoRama" aria-labelledby="posCatalogo"><nav class="sb-sidenav-menu-nested nav">'
            .$link('ver-productos',$this->enlace('productos'),'Ver productos','fa-box')
            .($this->puedeGestionarPos('productos') ? $link('nuevo-producto',$this->enlace('productos').'#nuevoProducto','Nuevo producto','fa-plus') : '')
            .'</nav></div>'
            .$link('categorias',$this->enlace('confCategoria'),'Categorías','fa-folder-open','submenu','confCategoria');

        if (in_array('combos',$this->capacidadesPos,true) && $this->puedeGestionarPos('combos')) {
            $html .= $link('combos',$this->enlace('posCombos'),'Combos','fa-layer-group','submenu1','posCombos');
        }
        if (array_intersect(['promociones','ofertas'],$this->capacidadesPos) && $this->puedeGestionarPos('promociones')) {
            $html .= $rama('posPromos','posPromosRama','Promociones','fas fa-tags')
                .'<div class="collapse" id="posPromosRama" aria-labelledby="posPromos"><nav class="sb-sidenav-menu-nested nav">'
                .$link('promociones',$this->enlace('posPromociones'),'Ver promociones','fa-list','submenu1','posPromociones')
                .$link('nueva-promocion',$this->enlace('posPromociones').'#nueva','Nueva promoción','fa-tag','submenu1','posPromociones')
                .$link('asignar-productos',$this->enlace('posPromociones').'#productos','Asignar productos','fa-cart-plus','submenu1','posPromociones')
                .$link('asignar-categorias',$this->enlace('posPromociones').'#categorias','Asignar categorías','fa-sitemap','submenu1','posPromociones').'</nav></div>';
        }
        return $html.'</nav></div>';
    }

    private ?array $permisosGestionPos = null;

    private function puedeGestionarPos(string $permiso): bool
    {
        $tipo = (int)($_SESSION['tipo_user_id_sd'] ?? 0);
        if (in_array($tipo, [1,2], true)) return true;
        if (!$tipo) return false;
        if ($this->permisosGestionPos === null) {
            $accesos = (new mainModel())->getTipoUsuariosAcceso($tipo);
            $this->permisosGestionPos = $accesos ? array_column($accesos->fetch_all(MYSQLI_ASSOC), 'estado', 'tipo_permiso') : [];
        }
        if ($permiso === '') {
            foreach ($this->permisosGestionPos as $clave => $estado) {
                if (str_starts_with($clave, 'restaurante_') && (int)$estado === 1) return true;
            }
            return false;
        }
        return (int)($this->permisosGestionPos['restaurante_gestionar'] ?? 0) === 1
            || (int)($this->permisosGestionPos['restaurante_'.$permiso] ?? 0) === 1;
    }

    private function accionPos(string $url, string $accion, string $nombre, string $icono, ?string $permiso, string $nivel = 'menu'): string
    {
        if ($permiso !== null && !$this->puedeGestionarPos($permiso)) return '';
        return '<a class="nav-link link" id="pos-accion-'.$accion.'" href="'.$url.'#'.$accion.'"
            data-pos-accion="'.$accion.'" data-nav-level="menu" data-nav-permission="facturasRestaurante"'.self::atributoTono('pos-accion-'.$accion,$nombre).'>
            <div class="sb-nav-link-icon"><i class="fas '.$icono.'" aria-hidden="true"></i></div>
            <span class="menu-text">'.$nombre.'</span></a>';
    }

    private function ramaPos(string $id, string $nombre, string $icono, string $enlaces, string $permiso, string $nivel = 'menu'): string
    {
        return '<a class="nav-link collapsed link" href="#" id="'.$id.'" data-sidebar-branch role="button"
            aria-expanded="false" aria-controls="'.$id.'-panel" data-nav-level="'.$nivel.'" data-nav-permission="'.$permiso.'"'.self::atributoTono($id,$nombre).'>
            <div class="sb-nav-link-icon"><i class="fas '.$icono.'" aria-hidden="true"></i></div><span class="menu-text">'.$nombre.'</span>
            <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down" aria-hidden="true"></i></div></a>
            <div class="collapse" id="'.$id.'-panel" aria-labelledby="'.$id.'"><nav class="sb-sidenav-menu-nested nav">'.$enlaces.'</nav></div>';
    }

    public function rutasNavegables(mainModel $modelo, int $rol): array
    {
        $documento = new DOMDocument();
        $documento->loadHTML('<meta charset="utf-8">'.$this->generarNavbar(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $rutas = [];
        foreach ((new DOMXPath($documento))->query('//a[@data-nav-level and not(@data-pos-accion) and not(@data-sidebar-branch) and not(@data-sidebar-env-switch)]') as $enlace) {
            $url = $enlace->getAttribute('href');
            if (!str_starts_with($url, SERVERURL)) continue;
            $ruta = trim((string)parse_url(substr($url, strlen(SERVERURL)), PHP_URL_PATH), '/');
            if (str_starts_with($ruta, 'pos/')) {
                $ruta = array_search(substr($ruta, 4), IzzyRutasPos::catalogo(), true);
            }
            if (!is_string($ruta) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $ruta) || $ruta === 'dashboard') continue;
            $permiso = $enlace->getAttribute('data-nav-permission') ?: $ruta;
            $autorizado = match ($enlace->getAttribute('data-nav-level')) {
                'menu' => $modelo->getMenuAccesoLoginConsulta($rol, $permiso),
                'submenu' => $modelo->getSubMenuAccesoLoginConsulta($rol, $permiso),
                'submenu1' => $modelo->getSubMenu1AccesoLoginConsulta($rol, $permiso),
                default => null,
            };
            if ($autorizado && $autorizado->num_rows) $rutas[] = $ruta;
        }
        return array_unique($rutas);
    }

    // Generar el HTML del navbar dinámicamente
    public function generarNavbar() {
        $html = '<nav class="sb-sidenav accordion bg-color-navarlateral nav-loading" id="sidenavAccordion" aria-label="Menú lateral">
            <div class="izzy-sidebar-header">
                <button class="izzy-sidebar-control" data-sidebar-compact type="button" disabled aria-pressed="false" aria-label="Mostrar solo iconos" title="Mostrar solo iconos"><i class="fas fa-angle-double-left" aria-hidden="true"></i></button>
                <button class="izzy-sidebar-control" data-sidebar-close type="button" aria-label="Cerrar menú lateral" title="Cerrar menú lateral"><i class="fas fa-times" aria-hidden="true"></i></button>
            </div>
            <span class="izzy-sidebar-loading sr-only" role="status">Cargando navegación</span>
            <div class="izzy-sidebar-skeleton" aria-hidden="true">' . str_repeat('<div class="izzy-sidebar-placeholder"><span></span><span></span></div>', 7) . '</div>
            <div class="sb-sidenav-menu" aria-busy="true">
                <div class="nav">';

        
        // Obtener todos los menús principales
        $menus = $this->getMenus();
        $menus = $this->menuPos !== null ? $this->proyectarMenuPos($menus) : $this->filtrarNavegacion($menus);
        $operacion = $this->enlace('facturasRestaurante');
        if ($this->menuPos !== null) {
            $html .= '<a class="nav-link link" href="'.$this->enlace('dashboard').'" id="pos-dashboard" data-nav-level="menu" data-nav-permission="facturasRestaurante" data-sidebar-tone="cyan">
                <div class="sb-nav-link-icon"><i class="fas fa-tachometer-alt" aria-hidden="true"></i></div><span class="menu-text">Dashboard</span></a>';
        }
        
        foreach ($menus as $menu) {
            $menu_id = $menu['menu_id'];
            $menu_name = $menu['name'];
            if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $menu_name)) continue;
            $level = $menu['level'] ?? 'menu';
            $menu_descripcion = $menu['descripcion'];
            $menu_icon = $menu['icon'];
            if ($this->menuPos !== null) {
                [$menu_descripcion, $iconoPos] = IzzyPlanComercial::MODULOS_POS[$menu_name] ?? [$menu_descripcion,null];
                if ($iconoPos !== null) $menu_icon = 'fas '.$iconoPos;
                if ($menu_name === 'ventas') {
                    $enlacesCaja = '<a class="nav-link link" id="cajas" data-nav-level="submenu" data-sidebar-tone="green" href="'.$this->enlace('cajas').'">
                        <div class="sb-nav-link-icon"><i class="fas fa-wallet" aria-hidden="true"></i></div><span class="menu-text">Aperturas y movimientos</span></a>'
                        .'<a class="nav-link link" id="facturas" data-nav-level="submenu" data-sidebar-tone="green" href="'.$this->enlace('facturas').'">
                            <div class="sb-nav-link-icon"><i class="fas fa-file-invoice" aria-hidden="true"></i></div><span class="menu-text">Facturas</span></a>'
                        .$this->accionPos($operacion,'facturasEmitidas','Historial de comprobantes','fa-file-invoice-dollar',null,'submenu');
                    $html .= $this->ramaPos('pos-caja','Caja','fa-cash-register',$enlacesCaja,'facturasRestaurante');
                    continue;
                }
                if ($menu_name === 'clientes') {
                    $html .= '<a class="nav-link link" id="clientes" data-nav-level="submenu" data-sidebar-tone="cyan" href="'.$this->enlace('clientes').'">
                        <div class="sb-nav-link-icon"><i class="fas fa-users" aria-hidden="true"></i></div><span class="menu-text">Clientes</span></a>';
                    continue;
                }
                if ($menu_name === 'productos') {
                    $html .= $this->enlacesCatalogoPos($menu_icon);
                    if (array_intersect(['recetas','produccion'],$this->capacidadesPos) && isset(array_column($menus,null,'name')['facturasRestaurante'])
                        && in_array((int)($_SESSION['privilegio_sd'] ?? 0),[1,2],true)) {
                        $etiqueta = in_array('produccion',$this->capacidadesPos,true) ? 'Recetas y producción' : 'Recetas';
                        $html .= '<a class="nav-link link" id="pos-produccion" href="'.$this->enlace('posProduccion').'" data-nav-level="submenu" data-nav-permission="posProduccion" data-sidebar-tone="red">
                            <div class="sb-nav-link-icon"><i class="fas fa-industry" aria-hidden="true"></i></div><span class="menu-text">'.$etiqueta.'</span></a>';
                    }
                    continue;
                }
            }

            // Obtener los submenús de nivel 1 para este menú
            $submenus = $menu_id === null ? [] : $this->filtrarNavegacion($this->getSubmenus($menu_id));
            if ($menu_name === 'facturasRestaurante') {
                $submenus = array_filter($submenus, static fn($item) =>
                    !in_array($item['name'], ['posMesas','posComandas','posProduccion','posConfiguracion'], true));
            }
            if ($this->menuPos !== null) {
                $submenus = array_filter($submenus, static function ($item) use ($menu_name) {
                    return match ($menu_name) {
                        'ventas' => in_array($item['name'], ['facturas','cajas','cobrarClientes'],true),
                        'almacen' => $item['name'] !== 'productos',
                        default => true,
                    };
                });
            }
            
            $conexionCliente = $menu_name === 'sistema' && IzzySupportAccess::operatorId() !== null;
            // El acceso al modal puede ser la única entrada autorizada de Sistema.
            if (empty($submenus) && !$conexionCliente) {
                $html .= '
                <a class="nav-link link" href="' . $this->enlace($menu_name) . '" id="' . $menu_name . '" data-nav-level="' . $level . '"' . self::atributoTono($menu_name,$menu_descripcion) . '>
                    <div class="sb-nav-link-icon"><i class="' . htmlspecialchars($menu_icon, ENT_QUOTES, 'UTF-8') . '"></i></div>
                    <span class="menu-text">' . htmlspecialchars($menu_descripcion, ENT_QUOTES, 'UTF-8') . '</span>
                </a>';
                if ($this->menuPos !== null && $menu_name === 'facturasRestaurante') {
                    $secciones = [];
                    if (in_array('comandas', $this->capacidadesPos, true)) {
                        $secciones['comanda'] = ['Comandas','fas fa-clipboard-list'];
                    }
                    if (in_array('mesas', $this->capacidadesPos, true)) {
                        $secciones['mesas'] = ['Mesas','fas fa-chair'];
                    }
                    foreach ($secciones as $fragmento=>[$etiqueta,$icono]) {
                        $html .= '<a class="nav-link link" href="'.$this->enlace($fragmento === 'mesas' ? 'posMesas' : 'posComandas').'"
                            id="pos-'.$fragmento.'" data-nav-level="submenu" data-nav-permission="'.($fragmento === 'mesas' ? 'posMesas' : 'posComandas').'"'.self::atributoTono($fragmento,$etiqueta).'>
                            <div class="sb-nav-link-icon"><i class="'.$icono.'" aria-hidden="true"></i></div>
                            <span class="menu-text">'.$etiqueta.'</span></a>';
                    }
                }
            } else {
                // Si tiene submenús, es un menú desplegable
                $html .= '
                <a class="nav-link collapsed link" href="#" data-sidebar-branch role="button"
                    aria-expanded="false" aria-controls="collapse' . ucfirst($menu_name) . '" id="' . $menu_name . '" data-nav-level="menu"'
                     . self::atributoTono($menu_name,$menu_descripcion) . ($conexionCliente ? ' data-sidebar-soporte' : '') . '>
                    <div class="sb-nav-link-icon"><i class="' . htmlspecialchars($menu_icon, ENT_QUOTES, 'UTF-8') . '"></i></div>
                    <span class="menu-text">' . htmlspecialchars(ucfirst($menu_descripcion), ENT_QUOTES, 'UTF-8') . '</span>
                    <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down"></i></div>
                </a>
                <div class="collapse" id="collapse' . ucfirst($menu_name) . '" aria-labelledby="' . $menu_name . '">
                    <nav class="sb-sidenav-menu-nested nav' . ($menu_name == 'reportes' ? ' accordion" id="sidenavAccordionPages"' : '"') . '>';
                if ($this->menuPos !== null && $menu_name === 'almacen') {
                    $html .= '<a class="nav-link link" id="pos-existencias" href="'.$this->enlace('posInventario').'" data-nav-level="submenu" data-nav-permission="inventario" data-sidebar-tone="violet">
                        <div class="sb-nav-link-icon"><i class="fas fa-warehouse" aria-hidden="true"></i></div><span class="menu-text">Existencias y lotes</span></a>';
                }
                
                if ($conexionCliente) {
                    $html .= '<button type="button" class="nav-link text-left" data-sidebar-tone="teal" data-sidebar-soporte-accion data-toggle="modal" data-target="#izzySupportAccessModal">
                        <span class="sb-nav-link-icon"><i class="fas fa-headset" aria-hidden="true"></i></span>
                        <span class="menu-text">Conexión a Cliente</span></button>';
                }
                foreach ($submenus as $submenu) {
                    $submenu_id = $submenu['submenu_id'];
                    $submenu_name = $submenu['name'];
                    if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $submenu_name)) continue;
                    if ($submenu_name === 'productosComerciales' && (
                        IZZY_PUBLIC_DEMO || (($_SESSION['db_cliente'] ?? '') ?: DB_MAIN) !== DB_MAIN
                        || (int)($_SESSION['privilegio_sd'] ?? 0) !== 1
                    )) continue;
                    if ($this->menuPos !== null && $submenu_name === 'inventario'
                        && !in_array('inventario', $this->capacidadesPos, true)) continue;
                    $submenu_descripcion = $submenu['descripcion'];
                    $submenu_icon = $submenu['icon'];

                    
                    // Obtener los submenús de nivel 2 para este submenú
                    $submenus1 = $this->filtrarNavegacion($this->getSubmenus1($submenu_id));
                    
                    // Si no hay submenús de nivel 2, es un enlace directo
                    if (empty($submenus1)) {
                        $html .= '
                        <a class="nav-link link" href="' . $this->enlace($submenu_name) . '" id="' . $submenu_name . '" data-nav-level="submenu"' . self::atributoTono($submenu_name,$submenu_descripcion,$menu_name) . '>
                            <div class="sb-nav-link-icon"><i class="' . htmlspecialchars($submenu_icon, ENT_QUOTES, 'UTF-8') . '"></i></div><span class="menu-text">' . htmlspecialchars(ucfirst(str_replace('_', ' ', $submenu_descripcion)), ENT_QUOTES, 'UTF-8') . '</span>
                        </a>';
                    } else {
                        // Si tiene submenús de nivel 2, es un menú desplegable
                        $html .= '
                        <a class="nav-link collapsed link" href="#" data-sidebar-branch role="button"
                            aria-expanded="false" aria-controls="' . $submenu_name . 'Collapse" id="' . $submenu_name . '" data-nav-level="submenu"' . self::atributoTono($submenu_name,$submenu_descripcion,$menu_name) . '>
                            <div class="sb-nav-link-icon"><i class="' . htmlspecialchars($submenu_icon, ENT_QUOTES, 'UTF-8') . '"></i></div>
                            <span class="menu-text">' . htmlspecialchars(ucfirst(str_replace('_', ' ', $submenu_descripcion)), ENT_QUOTES, 'UTF-8') . '</span>
                            <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down fa-lg"></i></div>
                        </a>
                        <div class="collapse" id="' . $submenu_name . 'Collapse" aria-labelledby="' . $submenu_name . '">
                            <nav class="sb-sidenav-menu-nested nav">';
                        
                        foreach ($submenus1 as $submenu1) {
                            $submenu1_id = $submenu1['submenu1_id'];
                            $submenu1_name = $submenu1['name'];
                            if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $submenu1_name)) continue;
                            $submenu1_descripcion = $submenu1['descripcion'];
                            $submenu1_icon = $submenu1['icon'];

                            
                            $html .= '
                            <a class="nav-link link" href="' . $this->enlace($submenu1_name) . '" id="' . $submenu1_name . '" data-nav-level="submenu1"' . self::atributoTono($submenu1_name,$submenu1_descripcion,$menu_name) . '>
                                <div class="sb-nav-link-icon"><i class="' . htmlspecialchars($submenu1_icon, ENT_QUOTES, 'UTF-8') . '"></i></div><span class="menu-text">' . htmlspecialchars(ucfirst(str_replace('_', ' ', $submenu1_descripcion)), ENT_QUOTES, 'UTF-8') . '</span>
                            </a>';
                        }
                        
                        $html .= '
                            </nav>
                        </div>';
                    }
                }
                
                $html .= '
                    </nav>
                </div>';
            }
        }
        
        if ($this->menuPos !== null) {
            $sistema = $this->puedeGestionarPos('configuracion') ? '<a class="nav-link link" href="'.$this->enlace('posConfiguracion').'" id="pos-configuracion" data-nav-level="submenu" data-nav-permission="posConfiguracion" data-sidebar-tone="blue"><span class="sb-nav-link-icon"><i class="fas fa-sliders-h" aria-hidden="true"></i></span><span class="menu-text">Configuración del módulo</span></a>' : '';
            if ($sistema !== '') $html .= $this->ramaPos('posSistema','Sistema','fa-tools',$sistema,'facturasRestaurante');
        }
        $destino = $this->volverEmpresarial ?? $this->irPos;
        if ($destino) {
            $empresarial = $this->volverEmpresarial !== null;
            $etiqueta = $empresarial ? 'Volver a IZZY Empresarial' : 'Ir a IZZY POS';
            $icono = $empresarial ? 'fa-building' : 'fa-cash-register';
            $html .= '<a class="nav-link" href="'.htmlspecialchars($destino, ENT_QUOTES, 'UTF-8').'" data-sidebar-env-switch'
                .($empresarial ? ' data-volver-empresarial data-sidebar-tone="blue"' : ' data-sidebar-tone="teal"').'>
                <span class="sb-nav-link-icon"><i class="fas '.$icono.'" aria-hidden="true"></i></span><span class="menu-text">'.$etiqueta.'</span></a>';
        }
        $nombre_db_final = (string)$GLOBALS['db'];

        
        // Variables para WhatsApp
        $telefono_ws = "50489136844";
        $mensaje_ws = "Hola ES MULTISERVICIOS, nos gustaría que nos puedan brindar asistencia técnica, muchas gracias.";
        
        // Codificar mensaje para URL
        $mensaje_codificado = urlencode($mensaje_ws);
        
        // Construir URL de WhatsApp
        $url_ws = "https://api.whatsapp.com/send?phone={$telefono_ws}&text={$mensaje_codificado}";
        
        $html .= '
            </div>
        </div>
        <div class="sb-sidenav-footer">
            <a href="' . $url_ws . '" class="izzy-sidebar-whatsapp" target="_blank" rel="noopener noreferrer" aria-label="Soporte por WhatsApp" title="Soporte por WhatsApp">
                <i class="fab fa-whatsapp" aria-hidden="true"></i>
            </a>
            <details class="izzy-sidebar-database">
                <summary aria-label="Base de datos: ' . htmlspecialchars($nombre_db_final, ENT_QUOTES, 'UTF-8') . '" title="' . htmlspecialchars($nombre_db_final, ENT_QUOTES, 'UTF-8') . '"><i class="fas fa-database" aria-hidden="true"></i><span><small>Base de datos</small><strong>' . htmlspecialchars($nombre_db_final, ENT_QUOTES, 'UTF-8') . '</strong></span></summary>
                <span class="izzy-sidebar-db-detail" role="status">' . htmlspecialchars($nombre_db_final, ENT_QUOTES, 'UTF-8') . '</span>
            </details>
        </div>
        </nav>';        
        
        return $html;
    }
}
