<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if ($argc !== 3 || !in_array($argv[1], ['--check', '--apply'], true) || !is_file($argv[2])) {
    fwrite(STDERR, "Uso: php scripts/migrarCriptografia.php --check|--apply /ruta/privada/.env\n");
    exit(2);
}
$apply = $argv[1] === '--apply';
putenv('IZZY_ENV_FILE='.realpath($argv[2]));
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_PORT'] = '443';
$_SERVER['HTTPS'] = 'on';

try {
    require_once dirname(__DIR__).'/core/configGenerales.php';
    require_once dirname(__DIR__).'/core/mainModel.php';
    require_once dirname(__DIR__).'/core/IzzyTwoFactor.php';

    if (IzzyCrypto::activeId() === null) throw new RuntimeException();
    $connection = (new mainModel())->connectionDBLocal(DB_MAIN);
    $database = '';
    $user = 0;
    $counts = ['revisados'=>0, 'pendientes'=>0, 'migrados'=>0, 'cambios_concurrentes'=>0, 'errores'=>0];
    $query = $connection->prepare('SELECT account_db,user_id,secret FROM user_two_factor
        WHERE account_db > ? OR (account_db = ? AND user_id > ?)
        ORDER BY account_db,user_id LIMIT 250');
    $query->bind_param('ssi', $database, $database, $user);
    $update = $connection->prepare('UPDATE user_two_factor SET secret=?
        WHERE account_db=? AND user_id=? AND BINARY secret=?');
    $update->bind_param('ssis', $next, $database, $user, $stored);

    do {
        $query->execute();
        $rows = $query->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $row) {
            $database = $row['account_db'];
            $user = (int)$row['user_id'];
            $stored = $row['secret'];
            $counts['revisados']++;
            try {
                $next = IzzyTwoFactor::rewrap($stored, $database, $user);
                if ($next === $stored) continue;
                if (!$apply) {
                    $counts['pendientes']++;
                    continue;
                }
                $update->execute();
                $counts[$update->affected_rows === 1 ? 'migrados' : 'cambios_concurrentes']++;
            } catch (Throwable) {
                $counts['errores']++;
            }
        }
    } while (count($rows) === 250);

    echo json_encode(['alcance'=>'TOTP', 'modo'=>$apply ? 'aplicar' : 'comprobar'] + $counts), PHP_EOL;
    exit($counts['errores'] || $counts['cambios_concurrentes'] ? 1 : 0);
} catch (Throwable) {
    fwrite(STDERR, "No se pudo iniciar la migración TOTP. Revisa el entorno privado, OpenSSL y la conexión a DB_MAIN.\n");
    exit(1);
}
