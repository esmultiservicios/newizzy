<?php
// Menu navegación dinámico desde base de datos
class DynamicNavbar {
    private $conexion;
    
    public function __construct() {
        // Inicializa la conexión a la base de datos (ajusta según tu configuración)
        $this->conexion = $this->conectar();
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
        
        $query = "
            SELECT m.menu_id, m.name, m.icon, m.descripcion
            FROM plan p
            INNER JOIN menu_plan mp ON p.planes_id = mp.planes_id
            INNER JOIN menu m ON mp.menu_id = m.menu_id
            WHERE m.visible = 1 AND mp.estado = 1
            ORDER BY m.orden ASC, m.menu_id ASC";
        
        $result = $this->conexion->query($query);
        
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $menus[] = $row;
            }
        }
        
        return $menus;
    }

    // Obtener los submenús de nivel 1 para un menú específico
    public function getSubmenus($menu_id) {
        $submenus = [];
        
        $query = "
            SELECT sm.submenu_id, sm.name, sm.icon, sm.descripcion
            FROM plan p
            INNER JOIN submenu_plan sp ON p.planes_id = sp.planes_id
            INNER JOIN submenu sm ON sp.submenu_id = sm.submenu_id
            WHERE sm.visible = 1 AND sp.estado = 1 
            AND sm.menu_id = ?
            ORDER BY sm.orden ASC, sm.submenu_id ASC";
        
        $stmt = $this->conexion->prepare($query);
        $stmt->bind_param("i", $menu_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $submenus[] = $row;
            }
        }
        
        return $submenus;
    }

    // Obtener los submenús de nivel 2 para un submenú de nivel 1 específico
    public function getSubmenus1($submenu_id) {
        $submenus1 = [];
        
        $query = "
            SELECT sm1.submenu1_id, sm1.name, sm1.icon, sm1.descripcion
            FROM plan p
            INNER JOIN submenu1_plan sp1 ON p.planes_id = sp1.planes_id
            INNER JOIN submenu1 sm1 ON sp1.submenu1_id = sm1.submenu1_id
            WHERE sm1.visible = 1 AND sp1.estado = 1 
            AND sm1.submenu_id = ?
            ORDER BY sm1.orden ASC, sm1.submenu1_id ASC";
        
        $stmt = $this->conexion->prepare($query);
        $stmt->bind_param("i", $submenu_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $submenus1[] = $row;
            }
        }
        
        return $submenus1;
    }
    
    // Determinar si el usuario actual tiene permisos para ver el menú
    private function tienePermiso($id, $tipo) {
        // Aquí puedes implementar la lógica para verificar permisos
        // Por ahora asumimos que todos tienen permiso
        return true;
    }
    
    // Generar el HTML del navbar dinámicamente
    public function generarNavbar() {
        $base = htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8');
        $html = '<nav class="sb-sidenav accordion bg-color-navarlateral nav-loading" id="sidenavAccordion" aria-label="Menú lateral">
            <div class="izzy-sidebar-header">
                <a class="izzy-sidebar-brand" href="' . $base . 'dashboard/" aria-label="IZZY, ir al Dashboard"><span class="izzy-sidebar-mark" aria-hidden="true"><img src="' . $base . 'vistas/plantilla/img/logos/logo.svg" alt="" width="126" height="33"></span><strong>IZZY</strong></a>
                <button class="izzy-sidebar-control" data-sidebar-compact type="button" aria-pressed="false" aria-label="Mostrar solo iconos" title="Mostrar solo iconos"><i class="fas fa-angle-double-left" aria-hidden="true"></i></button>
                <button class="izzy-sidebar-control" data-sidebar-close type="button" aria-label="Cerrar menú lateral" title="Cerrar menú lateral"><i class="fas fa-times" aria-hidden="true"></i></button>
            </div>
            <span class="izzy-sidebar-loading" role="status">Cargando navegación…</span>
            <div class="sb-sidenav-menu">
                <div class="nav">';

        
        // Obtener todos los menús principales
        $menus = $this->getMenus();
        
        foreach ($menus as $menu) {
            $menu_id = $menu['menu_id'];
            $menu_name = $menu['name'];
            if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $menu_name)) continue;
            $menu_descripcion = $menu['descripcion'];
            $menu_icon = $menu['icon'];
            $display = $this->tienePermiso($menu_id, 'menu') ? '' : 'style="display:none"';
            
            // Obtener los submenús de nivel 1 para este menú
            $submenus = $this->getSubmenus($menu_id);
            
            // Si no hay submenús, es un enlace directo
            if (empty($submenus)) {
                $html .= '
                <a class="nav-link link" href="' . htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') . $menu_name . '/" id="' . $menu_name . '" ' . $display . '>
                    <div class="sb-nav-link-icon"><i class="' . htmlspecialchars($menu_icon, ENT_QUOTES, 'UTF-8') . '"></i></div>
                    <span class="menu-text">' . htmlspecialchars($menu_descripcion, ENT_QUOTES, 'UTF-8') . '</span>
                </a>';
            } else {
                // Si tiene submenús, es un menú desplegable
                $html .= '
                <a class="nav-link collapsed link" href="#" data-toggle="collapse" data-target="#collapse' . ucfirst($menu_name) . '"
                    aria-expanded="false" aria-controls="collapse' . ucfirst($menu_name) . '" id="' . $menu_name . '" ' . $display . '>
                    <div class="sb-nav-link-icon"><i class="' . htmlspecialchars($menu_icon, ENT_QUOTES, 'UTF-8') . '"></i></div>
                    <span class="menu-text">' . htmlspecialchars(ucfirst($menu_descripcion), ENT_QUOTES, 'UTF-8') . '</span>
                    <div class="sb-sidenav-collapse-arrow"><i class="fas fa-angle-down"></i></div>
                </a>
                <div class="collapse" id="collapse' . ucfirst($menu_name) . '" aria-labelledby="' . $menu_name . '" data-parent="#sidenavAccordion">
                    <nav class="sb-sidenav-menu-nested nav' . ($menu_name == 'reportes' ? ' accordion" id="sidenavAccordionPages"' : '"') . '>';
                
                foreach ($submenus as $submenu) {
                    $submenu_id = $submenu['submenu_id'];
                    $submenu_name = $submenu['name'];
                    if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $submenu_name)) continue;
                    $submenu_descripcion = $submenu['descripcion'];
                    $submenu_icon = $submenu['icon'];
                    $submenu_display = $this->tienePermiso($submenu_id, 'submenu') ? '' : 'style="display:none"';
                    
                    // Obtener los submenús de nivel 2 para este submenú
                    $submenus1 = $this->getSubmenus1($submenu_id);
                    
                    // Si no hay submenús de nivel 2, es un enlace directo
                    if (empty($submenus1)) {
                        $html .= '
                        <a class="nav-link link" href="' . htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') . $submenu_name . '/" id="' . $submenu_name . '" ' . $submenu_display . '>
                            <div class="sb-nav-link-icon"><i class="' . htmlspecialchars($submenu_icon, ENT_QUOTES, 'UTF-8') . '"></i></div><span class="menu-text">' . htmlspecialchars(ucfirst(str_replace('_', ' ', $submenu_descripcion)), ENT_QUOTES, 'UTF-8') . '</span>
                        </a>';
                    } else {
                        // Si tiene submenús de nivel 2, es un menú desplegable
                        $html .= '
                        <a class="nav-link collapsed link" href="#" data-toggle="collapse" data-target="#' . $submenu_name . 'Collapse"
                            aria-expanded="false" aria-controls="' . $submenu_name . 'Collapse" id="' . $submenu_name . '" ' . $submenu_display . '>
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
                            $submenu1_display = $this->tienePermiso($submenu1_id, 'submenu1') ? '' : 'style="display:none"';
                            
                            $html .= '
                            <a class="nav-link link" href="' . htmlspecialchars(SERVERURL, ENT_QUOTES, 'UTF-8') . $submenu1_name . '/" id="' . $submenu1_name . '" ' . $submenu1_display . '>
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
                <summary aria-label="Base de datos" title="Base de datos"><i class="fas fa-database" aria-hidden="true"></i><span><small>Base de datos</small><strong>' . htmlspecialchars($nombre_db_final, ENT_QUOTES, 'UTF-8') . '</strong></span></summary>
                <span class="izzy-sidebar-db-detail">' . htmlspecialchars($nombre_db_final, ENT_QUOTES, 'UTF-8') . '</span>
            </details>
        </div>
        </nav>';        
        
        return $html;
    }
}