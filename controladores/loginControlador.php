<?php
// loginControlador.php
require_once __DIR__.'/../core/IzzyRutasPos.php';

if($peticionAjax){		
    require_once "../modelos/loginModel.php";	
    require_once "../core/registro/Database.php";
    require_once "../core/correo/sendEmail.php";
}else{		
    require_once "./modelos/loginModel.php";
    require_once "./core/registro/Database.php";
    require_once "./core/correo/sendEmail.php";
}

class loginControlador extends loginModel{
    
    public function iniciar_sesion_controlador(?int $supportOperator = null) {
        $username = is_string($_POST['inputEmail'] ?? null) ? mainModel::cleanString($_POST['inputEmail']) : '';
        $password = is_string($_POST['inputPassword'] ?? null) ? $_POST['inputPassword'] : '';
        $inputCliente = isset($_POST['inputCliente']) ? mainModel::cleanString($_POST['inputCliente']) : "";
        $inputPin = isset($_POST['inputPin']) ? mainModel::cleanString($_POST['inputPin']) : "";

        if ($password === '' || strlen($password) > 4096 || strlen($username) > 254) {
            return json_encode(['', 'ErrorS']);
        }
        $address = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        try {
            IzzyAuthRateLimit::consume($supportOperator === null ? $username : (string)$supportOperator,
                $address, $supportOperator === null ? 'web' : 'support');
        } catch (OverflowException) {
            return json_encode(['', 'ErrorS']);
        } catch (Throwable) {
            error_log('IZZY: no se pudo aplicar el límite de acceso web.');
            return json_encode(['', 'ErrorS']);
        }

        if ($supportOperator === null && $this->validar_pago_pendiente_main_server_controlador() !== '1') {
            return json_encode(['', 'ErrorS']);
        }

        if (!isset($GLOBALS['db']) || empty($GLOBALS['db'])) {
            $GLOBALS['db'] = $GLOBALS['DB_MAIN'];
        }

        $operator = null;
        if ($inputCliente !== '' || $inputPin !== '') {
            require_once __DIR__.'/../core/IzzySupportAccess.php';
            if ($supportOperator === null || $supportOperator !== IzzySupportAccess::operatorId() || $password === '') {
                return json_encode(['', 'SupportDenied']);
            }

            $main = $this->connectionDBLocal(DB_MAIN);
            $stmt = $main->prepare('SELECT users_id,password FROM users WHERE users_id=? AND estado=1
                AND privilegio_id=1 AND empresa_id=1');
            $stmt->bind_param('i', $supportOperator);
            $stmt->execute();
            $operator = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$operator || !IzzyPassword::verify($password, $operator['password'])) return json_encode(['', 'SupportDenied']);
        }

        $respuesta = false;
        $codigoCliente = "";
        $pingInvalido = false;
        $Consultacliente = false;
        $mantenimiento = false;
        $consultaServeruser = null;
        $datosPinSoporte = false;

        if ($inputCliente !== "" && $inputPin !== "") {

            if (!preg_match('/^[0-9]{1,8}$/D', $inputCliente) || !preg_match('/^[0-9]{1,6}$/D', $inputPin)) {
                $pingInvalido = true;
                $respuesta = false;

            } else {
                $datosPinSoporte = $this->validarPinSoporteClienteModelo((int)$inputCliente, (int)$inputPin);

                if ($datosPinSoporte) {
                    $Consultacliente = true;
                    $respuesta = true;
                    $codigoCliente = $datosPinSoporte['codigo_cliente'];

                    $consultaServeruser = [
                        "server_customers_id" => $datosPinSoporte['server_customers_id'],
                        "clientes_id" => $datosPinSoporte['clientes_id'],
                        "db" => $datosPinSoporte['db'],
                        "codigo_cliente" => $datosPinSoporte['codigo_cliente'],
                        "planes_id" => $datosPinSoporte['planes_id'],
                        "sistema_id" => $datosPinSoporte['sistema_id'],
                        "validar" => $datosPinSoporte['validar'],
                        "estado" => $datosPinSoporte['estado']
                    ];

                    $GLOBALS['db'] = $datosPinSoporte['db'] === "" ? $GLOBALS['DB_MAIN'] : $datosPinSoporte['db'];

                } else {
                    $pingInvalido = true;
                    $respuesta = false;
                }
            }

        } else if ($inputCliente === "" && $inputPin === "") {

            if ($username !== "") {
                $respuesta = true;
            } else {
                $respuesta = false;
            }

        } else {
            $respuesta = false;
        }

        if ($respuesta) {

            if (!$Consultacliente) {
                $resultServerUser = loginModel::obtener_server_customer_por_email_modelo($username);

                if ($resultServerUser && $resultServerUser->num_rows > 0) {
                    $consultaServeruser = $resultServerUser->fetch_assoc();
                    $codigoCliente = $consultaServeruser['codigo_cliente'];
                    $GLOBALS['db'] = $consultaServeruser['db'] === "" ? $GLOBALS['DB_MAIN'] : $consultaServeruser['db'];
                }
            }

            if ($consultaServeruser) {

                $datosLogin = [
                    "username" => $username,
                    "password" => $password,
                    "db" => $GLOBALS['db'],
                ];

                if ($Consultacliente) {
                    if ($GLOBALS['db'] === DB_MAIN) return json_encode(['', 'SupportDenied']);
                    $result = $this->iniciar_sesion_soporte_modelo($GLOBALS['db'], (int)$consultaServeruser['server_customers_id']);
                    if (!$result || $result->num_rows !== 1) return json_encode(['', 'SupportDenied']);
                    $mantenimiento = true;
                    $row = $result->fetch_assoc();
                } else {
                    $row = $this->iniciar_sesion_modelo($datosLogin);
                }

                if ($row) {
                    if (IZZY_PUBLIC_DEMO && ($GLOBALS['db'] !== DB_MAIN || (int)$row['users_id'] !== 1)) {
                        return json_encode(['', 'ErrorS']);
                    }
                    $factorError = $this->verifyLoginFactors($row, $operator, $inputCliente, $inputPin);
                    if ($factorError !== null) {
                        if (str_ends_with($factorError, 'Invalid')) IzzySecurityEvents::record($GLOBALS['db'], (int)$row['users_id'], 'web_2fa_failed');
                        return json_encode($this->factorSetup ? ['', $factorError, $this->factorSetup] : ['', $factorError]);
                    }

                    if (!$Consultacliente) {
                        try { IzzyPassword::upgrade($GLOBALS['db'], $row, $password); }
                        catch (Throwable) { error_log('IZZY: no se pudo actualizar el formato de una contraseña.'); }
                    }

                    $fechaActual = date("Y-m-d");
                    $añoActual = date("Y");
                    $horaActual = date("H:i:s");

                    $query = "SELECT bitacora_id FROM bitacora";
                    $result1 = mainModel::ejecutar_consulta_simple($query);

                    $numero = ($result1->num_rows) + 1;
                    $codigoB = mainModel::getRandom("CB", 7, $numero);

                    $datosBitacora = [
                        "bitacoraCodigo" => $codigoB,
                        "bitacoraFecha" => $fechaActual,
                        "bitacoraHoraInicio" => $horaActual,
                        "bitacoraHoraFinal" => "Sin Registro",
                        "bitacoraTipo" => $row['tipo_user_id'],
                        "bitacoraYear" => $añoActual,
                        "user_id" => $row['users_id']
                    ];

                    $insertarBitacora = mainModel::guardar_bitacora($datosBitacora);

                    if ($insertarBitacora && IzzyWebSession::rotate(time())) {
                        IzzyWebRegistry::logout();
                        if ($Consultacliente) $_SESSION = [];
                        $_SESSION['izzy_session_rotated_at'] = time();
                        $_SESSION['izzy_factor_verified'] = $this->factorVerified;
                        $_SESSION['users_id_sd'] = $row['users_id'];
                        $_SESSION['user_sd'] = $row['users_id'];
                        $_SESSION['tipo_sd'] = $row['cuentaTipo'];
                        $_SESSION['privilegio_sd'] = $row['privilegio_id'];
                        $_SESSION['tipo_user_id_sd'] = $row['tipo_user_id'];
                        $_SESSION['token_sd'] = bin2hex(random_bytes(32));
                        $_SESSION['server_token'] = $_SESSION['token_sd'];
                        $_SESSION['colaborador_id_sd'] = $row['colaboradores_id'];
                        $_SESSION['empresa_id_sd'] = $row['empresa_id'];
                        $_SESSION['codigo_bitacora_sd'] = $codigoB;
                        $_SESSION['identidad'] = $row['identidad'];
                        $_SESSION['codigoCliente'] = $codigoCliente;
                        unset($_SESSION['izzy_obsolete_at']);
                        $_SESSION['session_time'] = time();
                        $_SESSION['izzy_session_started_at'] = $_SESSION['session_time'];
                        $_SESSION['izzy_last_activity'] = $_SESSION['session_time'];
                        $_SESSION['izzy_activity_csrf'] = bin2hex(random_bytes(32));

                        if ($Consultacliente) {
                            $_SESSION['server_customers_id'] = $consultaServeruser['server_customers_id'];
                        } else {
                            $_SESSION['server_customers_id'] = $row['server_customers_id'];
                        }

                        $resultPlanSistema = mainModel::getPlanSistema()->fetch_assoc();
                        $_SESSION['planes_id'] = $resultPlanSistema['plan_id'];
                        $_SESSION['planes_id_sistema'] = $resultPlanSistema['planes_id'];

                        if ($mantenimiento) {
                            $_SESSION['modo_soporte'] = "SI";
                        } else {
                            $_SESSION['modo_soporte'] = "NO";
                        }

                        $_SESSION['db_cliente'] = $consultaServeruser['db'];
                        try { IzzyWebRegistry::register(); }
                        catch (Throwable) {
                            $_SESSION = ['user_sd'=>null];
                            return json_encode(['','Error']);
                        }

                        /* =====================================================
                           MODO CONSULTA POR PAGO PENDIENTE
                           -----------------------------------------------------
                           El cliente siempre puede iniciar sesión. Si existe un
                           pago vencido, la sesión queda marcada como solo lectura.
                           Soporte, DB principal y clientes con validar=2 no se
                           restringen. Detalles de Facturación se habilita desde
                           la capa global de interfaz para consultar/pagar.
                           ===================================================== */
                        $_SESSION['modo_solo_lectura_pago'] =
                            $this->debe_activar_modo_solo_lectura_pago($mantenimiento, $consultaServeruser)
                                ? "SI"
                                : "NO";

                        IzzySecurityEvents::record($GLOBALS['db'], (int)$row['users_id'], $mantenimiento ? 'support_login' : 'web_login');
                        if ($mantenimiento && $operator) IzzySecurityEvents::record(DB_MAIN, (int)$operator['users_id'], 'support_login');
                        if (!$mantenimiento) {
                            /* El aviso por correo nunca debe contaminar el JSON del login
                               ni impedir la autenticación por errores SMTP/Graph. */
                            register_shutdown_function(function () use ($row, $codigoCliente) {
                                if (function_exists('fastcgi_finish_request')) {
                                    fastcgi_finish_request();
                                }
                                $nivelBuffer = ob_get_level();
                                ob_start();
                                try {
                                    $this->enviarCorreoInicioSesion($row, $codigoCliente);
                                } catch (Throwable $errorCorreoLogin) {
                                    error_log('IZZY: no se pudo emitir la notificación de acceso.');
                                } finally {
                                    while (ob_get_level() > $nivelBuffer) {
                                        ob_end_clean();
                                    }
                                }
                            });
                        }

                        $result_consultaMenu = loginModel::getMenuAccesoLogin($row['privilegio_id']);

                        if ($result_consultaMenu->num_rows > 0) {
                            $result_MenuAcceso = $result_consultaMenu->fetch_assoc();
                            $consultaMenu = $result_MenuAcceso['name'];

                            $url = SERVERURL . $consultaMenu . "/";

                        } else {
                            $result_consultaSubMenu = loginModel::getSubMenuAccesoLogin($row['privilegio_id']);

                            if ($result_consultaSubMenu->num_rows > 0) {
                                $result_SubMenuAcceso = $result_consultaSubMenu->fetch_assoc();
                                $consultaSubMenu = $result_SubMenuAcceso['name'];

                                $url = SERVERURL . $consultaSubMenu . "/";

                            } else {
                                $result_consultaSubMenu1 = loginModel::getSubMenu1AccesoLogin($row['privilegio_id']);

                                if ($result_consultaSubMenu1->num_rows > 0) {
                                    $result_SubMenu1Acceso = $result_consultaSubMenu1->fetch_assoc();
                                    $consultaSubMenu1 = $result_SubMenu1Acceso['name'];

                                    $url = SERVERURL . $consultaSubMenu1 . "/";

                                } else {
                                    $url = SERVERURL . "dashboard/";
                                }
                            }
                        }

                        require_once __DIR__.'/../core/planes/IzzyProductoEmpresa.php';
                        if (IzzyProductoEmpresa::sesion(new mainModel())['producto'] === 'pos') {
                            $url = IzzyRutasPos::url('dashboard', ['inicio_pos'=>1]);
                        }

                        $datos = [
                            0 => $url,
                            1 => "",
                        ];

                    } else {
                        $datos = [
                            0 => "",
                            1 => "Error",
                        ];
                    }

                } else {
                    $datos = [
                        0 => "",
                        1 => "ErrorS",
                    ];
                }

            } else {
                IzzyPassword::equalizeRejectedAttempt($password);
                $datos = [
                    0 => "",
                    1 => "ErrorC",
                ];
            }

        } else {
            if ($pingInvalido) {
                $datos = [
                    0 => "",
                    1 => "ErrorPinInvalido",
                ];
            } else {
                $datos = [
                    0 => "",
                    1 => "ErrorVacio",
                ];
            }
        }

        if ($supportOperator === null && ($datos[1] ?? '') === 'ErrorC') $datos[1] = 'ErrorS';
        return json_encode($datos);
    }

    private ?array $factorSetup = null;
    private bool $factorVerified = false;

    private function verifyLoginFactors(array $account, ?array $operator, string $client, string $pin): ?string
    {
        require_once __DIR__.'/../core/IzzyTwoFactor.php';

        try {
            $main = $this->connectionDBLocal(DB_MAIN);
            $database = (string)$GLOBALS['db'];
            $target = (int)$account['users_id'];
            $targetEnabled = IzzyTwoFactor::state($main, $database, $target) !== null;
            $actor = $operator ? (int)$operator['users_id'] : null;

            if ($actor === null || ($database === DB_MAIN && $actor === $target)) {
                unset($_SESSION['izzy_support_factor']);
                if (!$targetEnabled) {
                    $policy = IzzyTwoFactorPolicy::mode($main, $database, (int)$account['empresa_id']);
                    if (!IzzyTwoFactorPolicy::applies($policy, (int)$account['privilegio_id'])) return null;
                    return $this->enrollForPolicy($main, $database, $account);
                }
                unset($_SESSION['izzy_login_enrollment']);
                $recovery = $_POST['izzy_recovery_code'] ?? '';
                if ($actor === null && is_string($recovery) && $recovery !== '') {
                    $this->factorVerified = IzzyRecoveryCodes::consume($main, $database, $target, $recovery);
                    return $this->factorVerified ? null : 'TwoFactorInvalid';
                }
                $status = $this->checkLoginCode($main, $database, $target, 'izzy_otp', 'TwoFactor');
                $this->factorVerified = $status === null;
                return $status;
            }

            $actorEnabled = IzzyTwoFactor::state($main, DB_MAIN, $actor) !== null;
            if (!$actorEnabled || !$targetEnabled) {
                unset($_SESSION['izzy_support_factor']);
                return 'SupportEnrollmentRequired';
            }
            $scope = hash_hmac('sha256', json_encode([$actor, $database, $target, $client, $pin]), IzzyCrypto::signingKey('support') ?? SECRET_KEY);
            $grant = $_SESSION['izzy_support_factor'] ?? [];
            $hasGrant = ($grant['expires'] ?? 0) > time() && hash_equals($scope, $grant['scope'] ?? '');

            if (!$hasGrant) {
                unset($_SESSION['izzy_support_factor']);
                $status = $this->checkLoginCode($main, DB_MAIN, $actor, 'izzy_otp', 'TwoFactor');
                if ($status !== null) return $status;
                $_SESSION['izzy_support_factor'] = ['scope'=>$scope, 'expires'=>time()+90];
            }
            $status = $this->checkLoginCode($main, $database, $target, 'izzy_support_otp', 'SupportFactor');
            if ($status !== null) return $status;

            unset($_SESSION['izzy_support_factor']);
            $this->factorVerified = true;
            return null;
        } catch (Throwable $error) {
            unset($_SESSION['izzy_support_factor']);
            error_log('IZZY 2FA: fallo al comprobar acceso ('.get_class($error).' '.$error->getCode().')');
            return 'TwoFactorUnavailable';
        } finally {
            if (isset($main)) $main->close();
        }
    }

    private function enrollForPolicy(mysqli $main, string $database, array $account): ?string
    {
        $id = (int)$account['users_id'];
        $scope = hash('sha256', serialize([$database, $id, $account['password']]));
        $pending = $_SESSION['izzy_login_enrollment'] ?? [];
        if (($pending['scope'] ?? '') !== $scope || ($pending['expires'] ?? 0) <= time()
            || ($pending['attempts'] ?? 0) >= 5) {
            $pending = ['scope'=>$scope,'expires'=>time()+300,'attempts'=>0,'key'=>random_bytes(20)];
            $_SESSION['izzy_login_enrollment'] = $pending;
        }
        $code = $_POST['izzy_enroll_code'] ?? '';
        $submitted = is_string($code) && $code !== '';
        if ($submitted) {
            $_SESSION['izzy_login_enrollment']['attempts']++;
            $step = IzzyTwoFactor::match($pending['key'], $code);
            if ($step !== null) {
                IzzyTwoFactor::activate($main, $database, $id, $pending['key'], $step);
                unset($_SESSION['izzy_login_enrollment']);
                $this->factorVerified = true;
                return null;
            }
        }
        $setup = IzzyTwoFactor::enrollment($main, $database, $account, $pending['key']);
        $this->factorSetup = ['qr'=>$setup['qr'],'manual'=>$setup['key'],'invalid'=>$submitted];
        return 'TwoFactorEnroll';
    }

    private function checkLoginCode(mysqli $main, string $database, int $user, string $field, string $status): ?string
    {
        $code = $_POST[$field] ?? '';
        if (!is_string($code) || $code === '') return $status.'Required';
        return IzzyTwoFactor::verify($main, $database, $user, $code) ? null : $status.'Invalid';
    }

    private function validarPinSoporteClienteModelo($codigoCliente, $pin) {
        try {
            $mysqli = mainModel::connectionDBLocal(DB_MAIN);

            $query = "SELECT 
                            sc.server_customers_id,
                            sc.clientes_id,
                            sc.codigo_cliente,
                            sc.db,
                            sc.planes_id,
                            sc.sistema_id,
                            sc.validar,
                            sc.estado
                      FROM pin p
                      INNER JOIN server_customers sc
                            ON sc.server_customers_id = p.server_customers_id
                            AND sc.codigo_cliente = p.codigo_cliente
                      WHERE p.codigo_cliente = ?
                      AND p.pin = ?
                      AND p.fecha_hora_inicio <= NOW()
                      AND p.fecha_hora_fin > NOW()
                      AND sc.estado = 1 AND sc.sistema_id = 1 AND sc.db_imported = 1
                      LIMIT 1";

            $stmt = $mysqli->prepare($query);

            if (!$stmt) {
                error_log("Error validarPinSoporteClienteModelo prepare: " . $mysqli->error);
                return false;
            }

            $stmt->bind_param("ii", $codigoCliente, $pin);

            if (!$stmt->execute()) {
                error_log("Error validarPinSoporteClienteModelo execute: " . $stmt->error);
                $stmt->close();
                $mysqli->close();
                return false;
            }

            $result = $stmt->get_result();

            if ($result->num_rows <= 0) {
                $stmt->close();
                $mysqli->close();
                return false;
            }

            $data = $result->fetch_assoc();

            $stmt->close();
            $mysqli->close();

            return $data;

        } catch (Throwable $e) {
            error_log("Error validarPinSoporteClienteModelo: " . $e->getMessage());
            return false;
        }
    }

    private function invalidarPinSoporteClienteModelo($serverCustomersId, $codigoCliente, $pin) {
        try {
            $mysqli = mainModel::connectionDBLocal(DB_MAIN);

            $fechaActual = date("Y-m-d H:i:s");

            $query = "UPDATE pin
                      SET fecha_hora_fin = ?
                      WHERE server_customers_id = ?
                      AND codigo_cliente = ?
                      AND pin = ?
                      AND fecha_hora_fin > NOW()";

            $stmt = $mysqli->prepare($query);

            if (!$stmt) {
                error_log("Error invalidarPinSoporteClienteModelo prepare: " . $mysqli->error);
                return false;
            }

            $stmt->bind_param("siii", $fechaActual, $serverCustomersId, $codigoCliente, $pin);
            $result = $stmt->execute();

            $stmt->close();
            $mysqli->close();

            return $result;

        } catch (Throwable $e) {
            error_log("Error invalidarPinSoporteClienteModelo: " . $e->getMessage());
            return false;
        }
    }

    private function obtenerNombreSistemaCorreo() {
        $nombreSistema = "IZZY";

        if (defined('COMPANY') && trim(COMPANY) != "") {
            $company = trim(COMPANY);

            if (strpos($company, "::") !== false) {
                $partes = explode("::", $company);
                $nombreSistema = trim($partes[0]);
            } else {
                $nombreSistema = trim($company);
            }
        }

        if ($nombreSistema == "") {
            $nombreSistema = "IZZY";
        }

        return strtoupper($nombreSistema);
    }

    private function enviarCorreoInicioSesion($rowUsuario, $codigoCliente = "") {
        try {
            $correoUsuario = "";

            if (isset($rowUsuario['email']) && filter_var($rowUsuario['email'], FILTER_VALIDATE_EMAIL)) {
                $correoUsuario = trim($rowUsuario['email']);
            }

            if ($correoUsuario == "") {
                return false;
            }

            $nombreUsuario = "Usuario";

            if (isset($rowUsuario['nombre']) && trim($rowUsuario['nombre']) != "") {
                $nombreUsuario = trim($rowUsuario['nombre']);
            } else if (isset($rowUsuario['colaborador']) && trim($rowUsuario['colaborador']) != "") {
                $nombreUsuario = trim($rowUsuario['colaborador']);
            } else if (isset($rowUsuario['nombre_completo']) && trim($rowUsuario['nombre_completo']) != "") {
                $nombreUsuario = trim($rowUsuario['nombre_completo']);
            } else {
                $nombreUsuario = $correoUsuario;
            }

            $empresa_id = isset($rowUsuario['empresa_id']) ? (int)$rowUsuario['empresa_id'] : 0;

            if ($empresa_id <= 0 && isset($_SESSION['empresa_id_sd'])) {
                $empresa_id = (int)$_SESSION['empresa_id_sd'];
            }

            if ($empresa_id <= 0) {
                $empresa_id = 1;
            }

            $sendEmail = new sendEmail();

            $empresaData = $sendEmail->obtenerDatosEmpresa($empresa_id);

            $empresaNombre = isset($empresaData['nombre']) && trim($empresaData['nombre']) != "" 
                ? strtoupper(trim($empresaData['nombre'])) 
                : "LA EMPRESA";

            $sistemaNombre = $this->obtenerNombreSistemaCorreo();

            $fechaHora = date("d/m/Y h:i:s a");
            $ip = $this->obtenerIpCliente();
            $navegador = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : "No identificado";

            // Resumen legible para móvil: conservamos la información de acceso sin
            // imprimir el User-Agent completo, que puede ocupar más de diez líneas.
            $navegadorResumen = 'No identificado';
            if (preg_match('/Edg\/([0-9.]+)/i', $navegador, $coincide)) {
                $navegadorResumen = 'Microsoft Edge ' . $coincide[1];
            } elseif (preg_match('/OPR\/([0-9.]+)/i', $navegador, $coincide)) {
                $navegadorResumen = 'Opera ' . $coincide[1];
            } elseif (preg_match('/Firefox\/([0-9.]+)/i', $navegador, $coincide)) {
                $navegadorResumen = 'Firefox ' . $coincide[1];
            } elseif (preg_match('/Chrome\/([0-9.]+)/i', $navegador, $coincide)) {
                $navegadorResumen = 'Google Chrome ' . $coincide[1];
            } elseif (preg_match('/Version\/([0-9.]+).*Safari/i', $navegador, $coincide)) {
                $navegadorResumen = 'Safari ' . $coincide[1];
            }
            $dispositivo = 'Dispositivo no identificado';
            if (stripos($navegador, 'Windows') !== false) $dispositivo = 'Windows';
            elseif (stripos($navegador, 'Android') !== false) $dispositivo = 'Android';
            elseif (stripos($navegador, 'iPhone') !== false || stripos($navegador, 'iPad') !== false) $dispositivo = 'iOS / iPadOS';
            elseif (stripos($navegador, 'Mac OS') !== false) $dispositivo = 'macOS';
            elseif (stripos($navegador, 'Linux') !== false) $dispositivo = 'Linux';

            $details = ['Sistema'=>$sistemaNombre,'Empresa'=>$empresaNombre,'Usuario'=>$correoUsuario,
                'Fecha y hora'=>$fechaHora,'IP'=>$ip,'Dispositivo / Navegador'=>$dispositivo.' · '.$navegadorResumen];
            if ((int)$codigoCliente > 0) $details['Código de cliente'] = $codigoCliente;
            $asunto = 'Nuevo inicio de sesión en '.$sistemaNombre;
            $mensaje = emailTemplates::title($asunto)
                .'<p>Hola, <strong>'.emailTemplates::esc($nombreUsuario).'</strong>.</p>'
                .emailTemplates::card($details, 'Detalles del acceso')
                .emailTemplates::notice('¿No reconoce este acceso?', 'Cambie su contraseña y contacte a soporte.', 'warning')
                .emailTemplates::action('Revisar mi cuenta', emailTemplates::origin().'/login/', true);

            $destinatarios = [
                $correoUsuario => $nombreUsuario
            ];

            $bccDestinatarios = [];
            $correo_tipo_id = 1;
            $archivos_adjuntos = [];

            $sendEmail->enviarCorreo(
                $destinatarios,
                $bccDestinatarios,
                $asunto,
                $mensaje,
                $correo_tipo_id,
                $empresa_id,
                $archivos_adjuntos
            );

            return true;

        } catch (Throwable $e) {
            error_log("Error enviando correo de inicio de sesión: " . $e->getMessage());
            return false;
        }
    }

    private function obtenerIpCliente() {
        $ip = "";

        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } else if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip = trim($ips[0]);
        } else if (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = $_SERVER['REMOTE_ADDR'];
        } else {
            $ip = "No identificada";
        }

        return $ip;
    }	
    
    public function cerrar_sesion_controlador($tokenParam = null){
        if(session_status() !== PHP_SESSION_ACTIVE){
            session_start(['name'=>'SD']);
        }

        $tokenSesion = $_SESSION['server_token'] ?? '';
        $token = $tokenParam ?: $tokenSesion;
        $hora = date("H:i:s");

        $datos = [
            "usuario" => $_SESSION['user_sd'] ?? '',
            "token_s" => $_SESSION['token_sd'] ?? '',
            "token" => $token,
            "codigo" => $_SESSION['codigo_bitacora_sd'] ?? '',
            "hora" => $hora,
        ];

        @mainModel::guardar_historial_accesos("Cierre de Sesion");

        $ok = 0;

        try{
            $ok = loginModel::cerrar_sesion_modelo($datos);
        }catch(Throwable $e){
            $ok = 0;
        }

        $_SESSION = [];

        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(), 
                '', 
                time() - 42000,
                $params["path"], 
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }

        IzzyWebRegistry::logout();
        IzzySecurityEvents::record((string)(($_SESSION['db_cliente'] ?? '') ?: DB_MAIN), (int)($_SESSION['user_sd'] ?? 0), 'web_logout');
        @session_destroy();

        return ($ok == 1) ? 1 : 0;
    }

    public function cerrar_sesion_controlador_json($tokenParam = null){
        if(session_status() !== PHP_SESSION_ACTIVE){
            session_start(['name'=>'SD']);
        }

        $result = $this->cerrar_sesion_controlador($tokenParam);

        if ($result == 1) {
            return json_encode([
                'ok' => true,
                'message' => 'Sesión cerrada correctamente.',
                'redirect' => SERVERURL . 'login/'
            ], JSON_UNESCAPED_UNICODE);

        } else {
            return json_encode([
                'ok' => true,
                'message' => 'Sesión cerrada.',
                'redirect' => SERVERURL . 'login/'
            ], JSON_UNESCAPED_UNICODE);
        }
    }	
    
    public function forzar_cierre_sesion_controlador(){
        if(session_status() !== PHP_SESSION_ACTIVE) {
            session_start(['name'=>'SD']);
        }
        
        $usuario = isset($_SESSION['user_sd']) ? $_SESSION['user_sd'] : 'Desconocido';
        
        mainModel::guardar_historial_accesos("Cierre de Sesión Forzado - Usuario: $usuario");
        
        $_SESSION = array();
        
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(), 
                '', 
                time() - 42000,
                $params["path"], 
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }
        
        session_destroy();
        
        header("Location: ".SERVERURL."login/");
        exit();
    }
    
    /**
     * Determina si la sesión debe quedar en modo consulta por pago vencido.
     * No bloquea el inicio de sesión; únicamente devuelve el estado que se
     * guardará en sesión después de autenticar correctamente al usuario.
     */
    private function debe_activar_modo_solo_lectura_pago($mantenimiento, $consultaServeruser){
        if ($mantenimiento) {
            return false;
        }

        if (defined('DB_MAIN_LOGIN_CONTROLADOR') && $GLOBALS['db'] == DB_MAIN_LOGIN_CONTROLADOR) {
            return false;
        }

        $validar = isset($consultaServeruser['validar'])
            ? (int)$consultaServeruser['validar']
            : 1;

        if ($validar === 2) {
            return false;
        }

        $resultPagoVencido = loginModel::validar_cliente_pagos_vencidos_main_server_modelo();

        return $resultPagoVencido && $resultPagoVencido->num_rows >= 1;
    }

    public function validar_pago_pendiente_main_server_controlador(){
        $username = is_string($_POST['inputEmail'] ?? null) ? mainModel::cleanString($_POST['inputEmail']) : '';

        if (!isset($GLOBALS['db']) || empty($GLOBALS['db'])) {
            $GLOBALS['db'] = $GLOBALS['DB_MAIN'];
        }

        if ($username !== "") {
            $resultServerUser = loginModel::obtener_server_customer_por_email_modelo($username);
                    
            if ($resultServerUser && $resultServerUser->num_rows > 0) {
                $consultaServeruser = $resultServerUser->fetch_assoc();
                $GLOBALS['db'] = $consultaServeruser['db'] === "" ? $GLOBALS['DB_MAIN'] : $consultaServeruser['db'];
            }
        }

        if ($GLOBALS['db'] == DB_MAIN_LOGIN_CONTROLADOR) {
            $datos = 1;
            return json_encode($datos);
        }

        $result_validar_cliente = loginModel::validar_cliente_server_modelo();

        if (!$result_validar_cliente || $result_validar_cliente->num_rows <= 0) {
            $datos = [
                0 => "",
                1 => "ErrorC",
            ];

            return json_encode($datos);
        }

        $row = $result_validar_cliente->fetch_assoc();
        $validar = isset($row['validar']) ? (int)$row['validar'] : 1;

        if ($validar === 2) {
            $datos = 1;
            return json_encode($datos);
        }

        /*
         * Ya no se bloquea el acceso por deuda. La condición de pago se
         * vuelve a comprobar después de autenticar y se guarda en sesión
         * como modo_solo_lectura_pago. Este método conserva su contrato
         * actual (1 = continuar) para no romper iniciarSesionAjax.php.
         */
        $datos = 1;

        return json_encode($datos);
    }
}