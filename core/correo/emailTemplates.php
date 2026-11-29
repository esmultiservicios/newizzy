<?php

class emailTemplates
{
    public const LOGO_CID = 'izzy-institucional';
    private const NAVY = '#112B40';
    private const BLUE = '#0878B5';
    private const PALETTE = [
        'info'=>['#0878B5','#E8F3FA','#174363','ℹ'],
        'success'=>['#159447','#DEF6E8','#17613A','✓'],
        'warning'=>['#C08000','#FFF2D9','#77490A','!'],
        'critical'=>['#DC3545','#FFE9EC','#962438','!'],
    ];

    public static function logoBytes(): string
    {
        static $bytes;
        return $bytes ??= (string)@file_get_contents(dirname(__DIR__, 2).'/vistas/plantilla/img/izzy-logo-correo.png');
    }

    public static function origin(string $host = ''): string
    {
        return strtolower($host ?: ($_SERVER['SERVER_NAME'] ?? '')) === 'demo.izzycloud.app'
            ? 'https://demo.izzycloud.app' : 'https://sistema.izzycloud.app';
    }

    public static function esc($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function colors(string $type): array
    {
        return self::PALETTE[$type] ?? self::PALETTE['info'];
    }

    public static function title(string $title, string $badge = '', string $type = 'info', string $symbol = ''): string
    {
        [, $soft,$ink,$icon] = self::colors($type);
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 16px"><tr>'
            .'<td width="54" valign="top"><span aria-hidden="true" style="display:inline-block;text-align:center;width:40px;line-height:40px;border-radius:10px;background:'.$soft.';color:'.$ink.';font-size:22px;font-weight:bold">'.self::esc($symbol ?: $icon).'</span></td>'
            .'<td valign="middle"><h1 style="margin:0;color:'.self::NAVY.';font-size:21px;line-height:1.25">'.self::esc($title).'</h1>'
            .($badge === '' ? '' : '<span style="display:inline-block;margin-top:5px;padding:2px 8px;border-radius:12px;background:'.$soft.';color:'.$ink.';font-size:11px;font-weight:bold">'.self::esc($badge).'</span>')
            .'</td></tr></table>';
    }

    public static function card(array $fields, string $title = ''): string
    {
        $rows = $title === '' ? '' : '<tr><td style="padding:10px 14px;color:'.self::NAVY.';background:#DCEEF9;font-weight:bold">'.self::esc($title).'</td></tr>';
        foreach ($fields as $label=>$value) {
            if ($value === null || $value === '') continue;
            $rows .= '<tr><td style="padding:10px 14px;border-top:1px solid #D7E4ED;overflow-wrap:anywhere"><span style="font-size:12px;color:#40576A">'.self::esc($label).'</span><br><strong style="color:'.self::NAVY.'">'.self::esc($value).'</strong></td></tr>';
        }
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #D7E4ED;border-radius:9px;background:#EFF6FB;margin:12px 0;table-layout:fixed">'.$rows.'</table>';
    }

    public static function notice(string $title, string $body, string $type = 'info'): string
    {
        [, $soft,$ink,$icon] = self::colors($type);
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:'.$soft.';border-radius:8px;margin:12px 0"><tr><td style="padding:11px 14px;color:'.$ink.'">'
            .'<strong>'.$icon.' '.self::esc($title).'</strong><br>'.self::esc($body).'</td></tr></table>';
    }

    public static function action(string $label, string $url, bool $secondary = false): string
    {
        if (!filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') return '';
        $safe = self::esc($url);
        return '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:14px 0 8px"><tr><td align="center" bgcolor="'.($secondary ? self::NAVY : self::BLUE).'" style="border-radius:7px">'
            .'<a href="'.$safe.'" style="display:block;padding:11px;color:#fff;text-decoration:none;font-weight:bold">↗ '.self::esc($label).'</a></td></tr></table>'
            .'<p style="margin:0 0 12px;font-size:12px;color:#40576A;overflow-wrap:anywhere;word-break:break-word">Si el botón no funciona, copie y pegue el siguiente enlace en su navegador.<br>'
            .'<a href="'.$safe.'" style="color:#086DA3;overflow-wrap:anywhere;word-break:break-all">'.$safe.'</a></p>';
    }

    public static function registration(string $name, string $company, string $plan, string $code, bool $managed): string
    {
        return self::title($managed ? 'Cuenta creada' : '¡Registro recibido!', 'En preparación', 'info', '▤')
            .'<p>Hola, <strong>'.self::esc($name).'</strong>.</p><p>'.($managed
                ? 'Hemos creado su cuenta de IZZY. Estamos preparando su espacio de trabajo y le notificaremos cuando esté disponible.'
                : 'Hemos recibido su registro y estamos preparando su espacio de trabajo.').'</p>'
            .self::card(['Empresa'=>$company,'Plan'=>$plan,'Código de cliente'=>$code])
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:12px 0;text-align:center;font-size:12px"><tr><td width="33%" style="color:#17613A">✓ Registro</td><td width="34%" style="color:#0878B5">● Preparación</td><td width="33%" style="color:#506275">○ Activación</td></tr></table>'
            .self::notice('¿Qué sucede ahora?', 'Le enviaremos otro correo cuando su cuenta esté lista para ingresar.');
    }

    public static function access(string $name, array $details, string $login, string $setup = ''): string
    {
        return self::title('¡Bienvenido a IZZY!', 'Acceso habilitado', 'success')
            .'<p>Hola, <strong>'.self::esc($name).'</strong>.</p><p>Su espacio de trabajo está listo.</p>'
            .self::card($details, 'Información de su cuenta')
            .($setup === '' ? '<p>Inicie sesión con su correo y la contraseña que eligió al registrarse.</p>'
                : self::notice('Proteja su cuenta', 'Establezca su contraseña mediante el enlace individual antes de iniciar sesión. El enlace caduca y es de un solo uso.', 'warning')
                .self::action('Establecer mi contraseña', $setup))
            .self::action('Iniciar sesión en IZZY', $login, $setup !== '');
    }

    public static function admin(array $details, string $url, bool $ready): string
    {
        $type = $ready ? 'success' : 'info';
        return self::title($ready ? 'Nuevo acceso habilitado' : 'Nuevo cliente registrado', (string)($details['Origen'] ?? ''), $type)
            .self::card($details, 'Cuenta del cliente')
            .self::notice($ready ? 'Acceso habilitado' : 'Aprovisionamiento en proceso', $ready
                ? 'La base de datos se importó y la cuenta está activa.' : 'La cuenta se habilitará cuando termine la importación.', $ready ? 'success' : 'warning')
            .self::action('Administrar clientes', $url);
    }

    public function plantillaContenido($titulo, $contenidoHtml, $datosEmpresa, $tipo = 'info'): string
    {
        $type = match ($tipo) {'success'=>'success','warning','security'=>'warning','critical','danger','error'=>'critical',default=>'info'};
        [$accent] = self::colors($type);
        $title = self::esc($titulo);
        $logo = self::logoBytes() !== ''
            ? '<img src="cid:'.self::LOGO_CID.'" width="102" alt="IZZY" style="display:inline-block;background:#fff;border-radius:5px;padding:4px 8px;border:0;width:102px;height:auto;color:#112B40">'
            : '<strong style="font-size:23px">IZZY</strong>';
        $company = trim((string)($datosEmpresa['nombre'] ?? ''));
        $company = $company !== '' && !in_array(strtoupper($company), ['IZZY','ES MULTISERVICIOS'], true) ? '<br>'.self::esc($company) : '';
        if (!str_contains($contenidoHtml, '<h1')) $contenidoHtml = self::title($titulo, '', $type).$contenidoHtml;
        return '<!doctype html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            .'<title>'.$title.'</title><style>@media(max-width:640px){.izzy-pad{padding-left:14px!important;padding-right:14px!important}.izzy-email img{max-width:100%!important;height:auto}}</style></head>'
            .'<body style="margin:0;background:#F1F5F8;color:#183047;font:15px/1.55 Arial,Helvetica,sans-serif"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:12px 8px">'
            .'<!--[if mso]><table role="presentation" width="620"><tr><td><![endif]--><table role="presentation" class="izzy-email" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;table-layout:fixed;border-radius:12px;background:white;overflow:hidden;border:1px solid #D8E3EC">'
            .'<tr><td align="center" bgcolor="'.self::NAVY.'" style="padding:18px;color:#fff;border-bottom:3px solid '.$accent.'">'.$logo.'<br><span style="font-size:12px;color:#DCEEF9">Más que servicio, construimos soluciones</span></td></tr>'
            .'<tr><td class="izzy-pad" style="padding:20px;overflow-wrap:anywhere;word-wrap:break-word">'.$contenidoHtml.'</td></tr>'
            .'<tr><td align="center" bgcolor="'.self::NAVY.'" style="padding:16px;color:#EDF6FF;font-size:12px"><strong>IZZY · ES MULTISERVICIOS</strong>'.$company.'<br><a href="https://izzycloud.app/" style="color:#C1E6FA">www.izzycloud.app</a><br>Este es un mensaje automático.</td></tr></table>'
            .'<!--[if mso]></td></tr></table><![endif]--></td></tr></table></body></html>';
    }
}
