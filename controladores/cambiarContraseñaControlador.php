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

		public function edit_contraseña_controlador(){

			$validacion = mainModel::validarSesion();

			if($validacion['error']) {
				return mainModel::showNotification([
					"title" => "Error de sesión",
					"text" => $validacion['mensaje'],
					"type" => "error",
					"funcion" => "window.location.href = '".$validacion['redireccion']."'"
				]);
			}

            $anterior = $_POST['contranaterior'] ?? null;
            $nueva = $_POST['nuevacontra'] ?? null;
            if (!is_string($anterior) || !is_string($nueva) || $anterior === '' || $nueva === $anterior
                || $nueva !== ($_POST['repcontra'] ?? null) || !preg_match('/^.{8,}$/uD', $nueva)
                || !preg_match('/[A-Z]/', $nueva) || !preg_match('/[a-z]/', $nueva)
                || !preg_match('/[0-9]/', $nueva) || !preg_match('~[!@#$%&*¡?¿|°/+.:,;()\~<>-]~u', $nueva)) {
                return $this->showNotification(['type'=>'warning','title'=>'Cambiar contraseña',
                    'text'=>'Comprueba los requisitos y confirma una contraseña nueva diferente de la actual.']);
            }
            $database = new Database();
            $users_id = (int)$_SESSION['user_sd'];
            $query = $this->cambiarClavePersonal($users_id, $this->encryption($anterior), $this->encryption($nueva));

			if($query){

				/* =========================================================
				   OBTENER NOMBRE DEL COLABORADOR
				   OJO: La tabla colaboradores NO tiene apellido
				========================================================= */

				$tablColaborador = "colaboradores";
				$camposColaborador = ["nombre"];
				$condicionesColaborador = ["colaboradores_id" => (int)$_SESSION['colaborador_id_sd']];
				$orderBy = "";
				$tablaJoin = "";
				$condicionesJoin = [];

				$resultadoColaborador = $database->consultarTabla(
					$tablColaborador,
					$camposColaborador,
					$condicionesColaborador,
					$orderBy,
					$tablaJoin,
					$condicionesJoin
				);

				$colaborador_nombre = "";

				if (!empty($resultadoColaborador)) {
					$colaborador_nombre = trim($resultadoColaborador[0]['nombre']);
				}

				if ($colaborador_nombre == "") {
					$colaborador_nombre = "Usuario";
				}
			
				/* =========================================================
				   OBTENER CORREO DEL USUARIO
				========================================================= */

				$tablaUsuario = "users";
				$camposUsuario = ["email", "server_customers_id"];
				$condicionesUsuario = ["users_id" => $users_id];
				$orderBy = "";
				$tablaJoin = "";
				$condicionesJoin = [];

				$resultadoUsuario = $database->consultarTabla(
					$tablaUsuario,
					$camposUsuario,
					$condicionesUsuario,
					$orderBy,
					$tablaJoin,
					$condicionesJoin
				);

				$correo_usuario = "";
				$server_customers_id = 0;
				$estado = 1;

				if (!empty($resultadoUsuario)) {
					$correo_usuario = trim($resultadoUsuario[0]['email']);
					$server_customers_id = trim($resultadoUsuario[0]['server_customers_id']);
				}
				
				/* =========================================================
				   OBTENER NOMBRE DE LA EMPRESA
				========================================================= */

				$empresa_id_sesion = $_SESSION['empresa_id_sd'];

				$tablaEmpresa = "empresa";
				$camposEmpresa = ["nombre"];
				$condicionesEmpresa = ["empresa_id" => $empresa_id_sesion];
				$orderBy = "";
				$tablaJoin = "";
				$condicionesJoin = [];

				$resultadoEmpresa = $database->consultarTabla(
					$tablaEmpresa,
					$camposEmpresa,
					$condicionesEmpresa,
					$orderBy,
					$tablaJoin,
					$condicionesJoin
				);
			
				$empresa_nombre = "";
			
				if (!empty($resultadoEmpresa)) {
					$empresa_nombre = strtoupper(trim($resultadoEmpresa[0]['nombre']));
				}

				if ($empresa_nombre == "") {
					$empresa_nombre = "IZZY";
				}

				/* =========================================================
				   ENVÍO DE CORREO
				   Si el correo falla, NO debe deshacer el cambio.
				========================================================= */

				if ($correo_usuario != "" && filter_var($correo_usuario, FILTER_VALIDATE_EMAIL)) {
					try {
						$sendEmail = new sendEmail();

						$correo_tipo_id = "1";

						$destinatarios = [
							$correo_usuario => $colaborador_nombre
						];

						$bccDestinatarios = [];

						$asunto = "Contraseña actualizada";
                        $mensaje = emailTemplates::title($asunto, 'Cambio confirmado', 'success')
                            .emailTemplates::card(['Cuenta afectada'=>$correo_usuario])
                            .emailTemplates::notice('¿No reconoce este cambio?', 'Contacte con soporte para proteger su cuenta.', 'warning')
                            .emailTemplates::action('Revisar mi cuenta', emailTemplates::origin().'/login/', true);

                        $archivos_adjuntos = [];

						$sendEmail->enviarCorreo(
							$destinatarios,
							$bccDestinatarios,
							$asunto,
							$mensaje,
							$correo_tipo_id,
							$empresa_id_sesion,
							$archivos_adjuntos,
							'success'
						);

					} catch (Exception $e) {

					} catch (Error $e) {

					}
				}
				
				$alert = [
					"alert" => "cerrar",
					"title" => "Registro modificado",
					"text" => "La contraseña se ha cambiado satisfactoriamente",
					"type" => "success",
					"btn-class" => "btn-primary",
					"btn-text" => "¡Bien Hecho!",
				];

			}else{
				$alert = [
					"alert" => "simple",
					"title" => "Ocurrió un error inesperado",
					"text" => "No hemos podido procesar su solicitud",
					"type" => "error",
					"btn-class" => "btn-danger"
				];
			}
			
			return mainModel::sweetAlert($alert);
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
