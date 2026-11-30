<?php
	// cambiarContraseñaControlador.php

    if($peticionAjax){
        require_once "../modelos/cambiarContraseñaModelo.php";
		require_once "../core/registro/Database.php";
		require_once "../core/correo/sendEmail.php";
    }else{
        require_once "./modelos/cambiarContraseñaModelo.php";
		require_once "./core/registro/Database.php";
		require_once "./core/correo/sendEmail.php";
    }
	
	class cambiarContraseñaControlador extends cambiarContraseñaModelo{

        public function edit_contraseña_controlador(array $input): string {
            $previous = $input['contranaterior'] ?? null;
            $next = $input['nuevacontra'] ?? null;
            if (!is_string($previous) || !is_string($next) || $previous === '' || strlen($previous) > 1024
                || strlen($next) > 120 || $next === $previous || $next !== ($input['repcontra'] ?? null)
                || !preg_match('/^.{8,}$/uD', $next) || !preg_match('/[A-Z]/', $next)
                || !preg_match('/[a-z]/', $next) || !preg_match('/[0-9]/', $next)
                || !preg_match('~[!@#$%&*¡?¿|°/+.:,;()\\~<>-]~u', $next)) {
                return 'invalid_new';
            }
            $database = (string)(($_SESSION['db_cliente'] ?? '') ?: DB_MAIN);
            $id = (int)$_SESSION['user_sd'];
            $company = (int)$_SESSION['empresa_id_sd'];
            $code = $input['factor'] ?? '';
            $result = $this->cambiarClavePersonal($database, $id, $company, $this->encryption($previous),
                $this->encryption($next), is_string($code) ? $code : '');
            if (!is_array($result)) return $result;

            // Una respuesta del proveedor de correo no forma parte del resultado de la actualización.
            unset($_SESSION['izzy_password_failures']);
            if (session_status() === PHP_SESSION_ACTIVE) {
                IzzyWebSession::rotate(time());
                session_write_close();
            }
            if (filter_var($result['email'], FILTER_VALIDATE_EMAIL)) {
                register_shutdown_function(static function () use ($result, $database, $company): void {
                    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                    ob_start();
                    try {
                        $title = 'Contraseña actualizada';
                        $body = emailTemplates::title($title, 'Cambio confirmado', 'success')
                            .emailTemplates::card(['Cuenta afectada'=>$result['email']])
                            .emailTemplates::notice('¿No reconoce este cambio?', 'Contacte con soporte para proteger su cuenta.', 'warning')
                            .emailTemplates::action('Revisar mi cuenta', emailTemplates::origin().'/login/', true);
                        (new sendEmail($database))->enviarCorreo([$result['email']=>$result['name']], [],
                            $title, $body, 1, $company, [], 'success');
                    } catch (Throwable $error) {
                        error_log('IZZY: no se pudo enviar el aviso de cambio de contraseña.');
                    } finally {
                        ob_end_clean();
                    }
                });
            }
            return 'changed';
        }

        public function resetear_contraseña_controlador(){
            $result = static function (bool $ok, string $message): string {
                return json_encode(['status'=>$ok ? 'success' : 'error',
                    'title'=>$ok ? 'Enlace solicitado' : 'No se pudo enviar el enlace',
                    'message'=>$message], JSON_UNESCAPED_UNICODE);
            };
            $csrf = $_POST['csrf'] ?? null;
            if (IZZY_PUBLIC_DEMO || !empty(mainModel::validarSesion()['error']) || !is_string($csrf)
                || empty($_SESSION['izzy_2fa_csrf']) || !hash_equals($_SESSION['izzy_2fa_csrf'], $csrf)) {
                return $result(false, 'La operación no está disponible para esta sesión.');
            }
            $targetId = filter_var($_POST['users_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if (!$targetId) return $result(false, 'Seleccione un usuario válido.');

            try {
                $db = $this->connection();
                $type = (int)($_SESSION['tipo_user_id_sd'] ?? 0);
                $stmt = $db->prepare("SELECT 1 FROM permisos WHERE tipo_user_id=? AND tipo_permiso='actualizar' AND estado=1 LIMIT 1");
                $stmt->bind_param('i', $type);
                $stmt->execute();
                $authorized = $stmt->get_result()->num_rows === 1;
                $stmt->close();
                if (!$authorized) return $result(false, 'La sesión no tiene permiso para actualizar usuarios.');

                $stmt = $db->prepare('SELECT email, server_customers_id FROM users WHERE users_id=? AND estado=1');
                $stmt->bind_param('i', $targetId);
                $stmt->execute();
                $target = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$target || !filter_var($target['email'], FILTER_VALIDATE_EMAIL)) {
                    return $result(false, 'El usuario debe tener un correo válido.');
                }

                require_once __DIR__.'/../core/IzzyPasswordLinks.php';
                $links = new IzzyPasswordLinks($this->connectionDBLocal(DB_MAIN));
                $account = $links->account($target['email'], (int)$target['server_customers_id']);
                if (!$account || (!empty($account['db']) && $account['db'] !== $_SESSION['db_cliente'] && $_SESSION['db_cliente'] !== DB_MAIN)) {
                    return $result(false, 'No se encontró una cuenta autorizada para este usuario.');
                }
                $url = $links->issue($account, 'admin_reset', emailTemplates::origin());
                if (!$url) return $result(false, 'No se pudo generar un enlace para esta cuenta.');
                $body = emailTemplates::title('Establezca su nueva contraseña', 'Restablecimiento administrativo', 'warning')
                    .emailTemplates::card(['Cuenta afectada'=>$account['email']])
                    .emailTemplates::notice('Enlace de un solo uso', 'Caduca en 30 minutos. Si no reconoce esta operación, contacte con soporte.', 'warning')
                    .emailTemplates::action('Establecer mi contraseña', $url);
                ob_start();
                try {
                    $sent = (new sendEmail())->enviarCorreo([$account['email']=>$account['name']], [],
                        'IZZY | Establezca su nueva contraseña', $body, 1, (int)$_SESSION['empresa_id_sd'], [], 'warning');
                } finally { ob_end_clean(); }
                return (int)$sent === 1 ? $result(true, 'El proveedor aceptó el correo para el usuario.')
                    : $result(false, 'El proveedor de correo no aceptó el mensaje. Inténtelo de nuevo.');
            } catch (Throwable $error) {
                error_log('IZZY contraseña: no se pudo enviar el enlace administrativo.');
                return $result(false, 'La solicitud no pudo completarse.');
            }
        }

		public function resetear_contraseña_login_controlador(){
            if (IZZY_PUBLIC_DEMO || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return 0;
            $email = $_POST['usu_forgot'] ?? '';
            if (!is_string($email) || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) return 1;
            try {
                require_once __DIR__.'/../core/IzzyPasswordLinks.php';
                $links = new IzzyPasswordLinks($this->connectionDBLocal(DB_MAIN));
                $account = $links->account(trim($email));
                if (!$account) return 1;
                $url = $links->issue($account, 'recovery', emailTemplates::origin());
                if (!$url) return 1;
                $body = emailTemplates::title('Restablecer contraseña', 'Seguridad de su cuenta', 'warning')
                    .'<p>Hola, <strong>'.emailTemplates::esc($account['name']).'</strong>.</p>'
                    .'<p>Hemos recibido una solicitud para restablecer su contraseña.</p>'
                    .emailTemplates::card(['Cuenta asociada'=>$account['email']])
                    .emailTemplates::action('Restablecer mi contraseña', $url)
                    .emailTemplates::notice('Aviso importante', 'El enlace dura 30 minutos y es de un solo uso. Si no solicitó el cambio, ignore este mensaje.', 'warning');
                ob_start();
                try {
                    (new sendEmail(DB_MAIN))->enviarCorreo([$account['email']=>$account['name']], [],
                        'IZZY | Restablecer contraseña', $body, 1, 1, [], 'warning');
                } finally { ob_end_clean(); }
            } catch (Throwable $error) {
                error_log('IZZY recuperación: error interno al solicitar un enlace.');
            }
            return 1;
        }
    }
