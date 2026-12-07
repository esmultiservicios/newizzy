<?php
    require_once "./modelos/vistasModelo.php";
    require_once __DIR__.'/../core/planes/IzzyProductoEmpresa.php';
    
    class vistasControlador extends vistasModelo{
        
        public function getPlantillaControlador(){
            $izzyProducto = ['producto'=>'empresarial', 'modalidad'=>null, 'capacidades'=>[]];
            if (empty(mainModel::validarSesion()['error'])) {
                $izzyProducto = IzzyProductoEmpresa::sesion(new mainModel());
            }
            if ($izzyProducto['producto'] === 'pos') {
                return require __DIR__.'/../vistas/plantilla/plantilla-pos.php';
            }
            return require_once "./vistas/plantilla/plantilla.php";
        } 

        public function getVistasControlador(?string $vistaInicial = null){
            if ($vistaInicial !== null) return $this->getVistasModelo($vistaInicial);
            if(isset($_GET['views'])){
                $ruta = explode("/", $_GET['views']);
                $respuesta = vistasModelo::getVistasModelo($ruta[0]);
            }else{
                $respuesta = "login";
            }
            return $respuesta;
        }
    }
