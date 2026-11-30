<?php
// La contraseña actual se verifica al guardar desde modificarContrasenaAjax.php.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
http_response_code(410);
echo '{"code":"retired","message":"Recarga la página para cambiar la contraseña."}';
