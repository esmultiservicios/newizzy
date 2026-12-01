<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$confirmation = null;
if ($argc > 3 && str_starts_with($argv[$argc-1], '--confirmar-base=')) {
    $confirmation = substr(array_pop($argv), strlen('--confirmar-base='));
    $argc--;
}
if (!in_array($argc, [3, 5], true) || ($argc === 5 && !in_array($argv[3], ['--correo', '--usuarios'], true)) || !in_array($argv[1], ['--check', '--apply'], true) || !is_file($argv[2])) {
    fwrite(STDERR, "Uso: php scripts/migrarCriptografia.php --check|--apply /ruta/privada/.env [--correo|--usuarios BASE] [--confirmar-base=DB_MAIN]\n");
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

    if ($apply && $confirmation !== DB_MAIN) {
        fwrite(STDERR, "Para escribir confirma el DB_MAIN del entorno con --confirmar-base=DB_MAIN.\n");
        exit(2);
    }
    if (IzzyCrypto::activeId() === null) throw new RuntimeException();
    $connection = (new mainModel())->connectionDBLocal(DB_MAIN);
    if ($argc === 5) {
        $database = $argv[4];
        if (!preg_match('/^[a-zA-Z0-9_]{1,64}$/D', $database)) throw new RuntimeException();
        if ($database !== DB_MAIN) {
            $stmt = $connection->prepare('SELECT 1 FROM server_customers WHERE BINARY db=? AND db_imported=1 AND sistema_id=1 LIMIT 1');
            $stmt->bind_param('s', $database);
            $stmt->execute();
            if (!$stmt->get_result()->fetch_row()) throw new RuntimeException();
            $stmt->close();
        }
        exit($argv[3] === '--correo' ? migrateMail($connection, $database, $apply) : migrateUsers($connection, $database, $apply));
    }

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
                $connection->begin_transaction();
                try {
                    $update->execute();
                    $changed = $update->affected_rows === 1;
                    if ($changed) IzzySecurityEvents::add($connection, $database, $user, 'totp_migrated');
                    $connection->commit();
                    $counts[$changed ? 'migrados' : 'cambios_concurrentes']++;
                } catch (Throwable $error) {
                    $connection->rollback();
                    throw $error;
                }
            } catch (Throwable) {
                $counts['errores']++;
            }
        }
    } while (count($rows) === 250);

    echo json_encode(['alcance'=>'TOTP', 'modo'=>$apply ? 'aplicar' : 'comprobar'] + $counts), PHP_EOL;
    exit($counts['errores'] || $counts['cambios_concurrentes'] ? 1 : 0);
} catch (Throwable) {
    fwrite(STDERR, "No se pudo iniciar la migración. Revisa el modo solicitado, la base autorizada, el entorno privado y las extensiones PHP.\n");
    exit(1);
}


function migrateMail(mysqli $db, string $database, bool $apply): int
{
    require_once dirname(__DIR__).'/core/correo/IzzyMailSecrets.php';
    $id = 0;
    $counts = migrationCounts();
    $fields = implode(',', IzzyMailSecrets::FIELDS);
    $query = $db->prepare("SELECT correo_id,$fields FROM `$database`.correo WHERE correo_id>? ORDER BY correo_id LIMIT 250");
    $query->bind_param('i', $id);
    $updates = [];
    if ($apply) {
        foreach (IzzyMailSecrets::FIELDS as $field) {
            $updates[$field] = $db->prepare("UPDATE `$database`.correo SET `$field`=? WHERE correo_id=? AND BINARY `$field`=?");
            $updates[$field]->bind_param('sis', $next, $id, $stored);
        }
    }
    do {
        $query->execute();
        $rows = $query->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $row) {
            $id = (int)$row['correo_id'];
            foreach (IzzyMailSecrets::FIELDS as $field) {
                $stored = $row[$field];
                if ($stored === null || $stored === '') continue;
                $counts['revisados']++;
                try {
                    $next = IzzyMailSecrets::rewrap($stored, $database, $id, $field);
                    if ($next === $stored) continue;
                    if (!$apply) {
                        $counts['pendientes']++;
                        continue;
                    }
                    $updates[$field]->execute();
                    $counts[$updates[$field]->affected_rows === 1 ? 'migrados' : 'cambios_concurrentes']++;
                } catch (Throwable) {
                    $counts['errores']++;
                }
            }
        }
    } while (count($rows) === 250);
    if ($counts['migrados'] > 0) IzzySecurityEvents::add($db, $database, 0, 'mail_migrated');
    return migrationResult('correo', $counts, $apply);
}

function migrateUsers(mysqli $db, string $database, bool $apply): int
{
    if ($apply && (!IzzyPassword::enabled() || !in_array('argon2id', password_algos(), true))) {
        throw new RuntimeException();
    }
    $counts = migrationCounts();
    $model = new mainModel();
    $id = 0;
    $query = $db->prepare("SELECT users_id,email,password,server_customers_id FROM `$database`.users
        WHERE users_id>? ORDER BY users_id LIMIT 100");
    $query->bind_param('i', $id);
    do {
        $query->execute();
        $rows = $query->get_result()->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $account) {
            $id = (int)$account['users_id'];
            $stored = $account['password'];
            $counts['revisados']++;
            if (password_get_info($stored)['algoName'] !== 'unknown') continue;
            try {
                if (SECRET_KEY === '' || SECRET_IV === '') throw new RuntimeException();
                $plain = $model->decryption($stored);
                if ($plain === false || !IzzyPassword::verify($plain, $stored)) throw new RuntimeException();
                if (!$apply) {
                    $counts['pendientes']++;
                    continue;
                }
                if (IzzyPassword::upgrade($database, $account, $plain, true)) {
                    $counts['migrados']++;
                } else {
                    $counts['cambios_concurrentes']++;
                }
            } catch (Throwable) {
                $counts['errores']++;
            } finally {
                unset($plain);
            }
        }
    } while (count($rows) === 100);
    return migrationResult('usuarios', $counts, $apply);
}

function migrationCounts(): array
{
    return ['revisados'=>0, 'pendientes'=>0, 'migrados'=>0, 'cambios_concurrentes'=>0, 'errores'=>0];
}

function migrationResult(string $scope, array $counts, bool $apply): int
{
    echo json_encode(['alcance'=>$scope, 'modo'=>$apply ? 'aplicar' : 'comprobar'] + $counts), PHP_EOL;
    return (int)($counts['errores'] > 0 || $counts['cambios_concurrentes'] > 0);
}
