<?php
$peticionAjax = true;
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/mainModel.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$response = ['success'=>false, 'show_db'=>false, 'message'=>'Credenciales incorrectas', 'is_test'=>(DB_MAIN === DB_PRUEBA)];
$email = $_POST['email'] ?? null;
$password = $_POST['pass'] ?? null;
if (is_string($email) && $email !== '' && is_string($password) && $password !== '') {
    try {
        $model = new mainModel();
        $db = $model->connectionDBLocal(DB_MAIN);
        $column = $email === 'admin' ? 'username' : 'email';
        $encrypted = $model->encryption($password);
        $stmt = $db->prepare("SELECT 1 FROM users u
            WHERE BINARY u.$column=? AND BINARY u.password=? AND u.estado=1 LIMIT 1");
        $stmt->bind_param('ss', $email, $encrypted);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($user) {
            $response['success'] = true;
            $response['message'] = '';

        }
    } catch (Throwable $error) {
        error_log('IZZY acceso: fallo de validación previa de credenciales.');
    }
}

echo json_encode($response);
