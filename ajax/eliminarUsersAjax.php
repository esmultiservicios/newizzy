<?php
$peticionAjax = true;
require_once __DIR__.'/../core/configGenerales.php';
require_once __DIR__.'/../controladores/usuarioControlador.php';

header('Content-Type: application/json; charset=utf-8');
if (!isset($_POST['users_id']) && isset($_POST['usuarios_id'])) {
    $_POST['users_id'] = $_POST['usuarios_id'];
}
echo (new usuarioControlador())->delete_user_controlador();
