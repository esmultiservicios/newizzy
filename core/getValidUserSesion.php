<?php
$peticionAjax = true;
require_once __DIR__.'/configGenerales.php';
require_once __DIR__.'/mainModel.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$response = ['success'=>false, 'show_db'=>false, 'message'=>'Credenciales incorrectas', 'is_test'=>(DB_MAIN === DB_PRUEBA)];
$email = $_POST['email'] ?? null;
$password = $_POST['pass'] ?? null;
if (is_string($email) && $email !== '' && strlen($email) <= 254 && is_string($password) && $password !== '' && strlen($password) <= 4096) {
    try {
        IzzyAuthRateLimit::consume($email, (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'web-preview');
        $model = new mainModel();
        $db = $model->connectionDBLocal(DB_MAIN);
        $column = $email === 'admin' ? 'username' : 'email';
        $stmt = $db->prepare("SELECT u.password FROM users u
            WHERE BINARY u.$column=? AND u.estado=1");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = IzzyPassword::match($stmt->get_result(), $password);
        $stmt->close();
        if ($user) {
            $response['success'] = true;
            $response['message'] = '';

        }
    } catch (OverflowException) {
        // Conserva la respuesta genérica.
    } catch (Throwable $error) {
        error_log('IZZY acceso: fallo de validación previa de credenciales.');
    }
}

echo json_encode($response);
