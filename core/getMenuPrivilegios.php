<?php
$peticionAjax = true;
require_once __DIR__.'/IzzyNavigationPermissions.php';
IzzyNavigationPermissions::respond(($_POST['all'] ?? null) === '1' ? 'all' : 'menu');
