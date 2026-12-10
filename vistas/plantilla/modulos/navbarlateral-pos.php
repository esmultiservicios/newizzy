<?php
require_once __DIR__.'/DynamicNavbar.php';
require_once __DIR__.'/../../../core/planes/IzzyPlanComercial.php';

$capacidadesNavegacion = $izzyProductoPos['capacidades'];
if (!IzzyProductoEmpresa::usaMesas($izzyProductoPos)) {
    $capacidadesNavegacion = array_diff($capacidadesNavegacion, ['mesas']);
}

$navbar = new DynamicNavbar(
    IzzyPlanComercial::MENU_POS,
    $capacidadesNavegacion,
    $izzyVolverEmpresarial
);
echo $navbar->generarNavbar();
