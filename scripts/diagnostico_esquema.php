<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__).'/core/izzyEnvironment.php';

function blocks(): array
{
    $sql = file_get_contents(dirname(__DIR__).'/DB_Cambios.sql');
    preg_match_all('/^-- IZZY BLOQUE INICIO ([a-z-]+)(?: \([^\r\n]+\))?\R(.*?)^-- IZZY BLOQUE FIN \1\s*$/ms', $sql, $matches, PREG_SET_ORDER);
    return array_column($matches, 2, 1);
}

function tablesIn(string $sql): array
{
    preg_match_all('/CREATE TABLE IF NOT EXISTS `?([a-z0-9_]+)/i', $sql, $matches);
    return $matches[1];
}

function statements(string $sql): iterable
{
    $delimiter = ';';
    $buffer = '';
    foreach (preg_split('/\R/', $sql) as $line) {
        if (preg_match('/^DELIMITER (\S+)$/i', trim($line), $match)) {
            $delimiter = $match[1];
            continue;
        }
        if (str_starts_with(ltrim($line), '--') || trim($line)==='') continue;
        $line = rtrim($line);
        $buffer .= $line."\n";
        if (str_ends_with($line,$delimiter)) {
            yield substr(rtrim($buffer),0,-strlen($delimiter));
            $buffer = '';
        }
    }
    if ($buffer !== '') throw new RuntimeException('Sentencia SQL incompleta.');
}

function metadata(mysqli $db, string $schema): array
{
    $queries = [
        'tablas'=>'TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COLLATION FROM information_schema.TABLES',
        'columnas'=>'TABLE_NAME, COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT,
            CHARACTER_SET_NAME, COLLATION_NAME, EXTRA, GENERATION_EXPRESSION FROM information_schema.COLUMNS',
        'indices'=>'TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME, NON_UNIQUE, SUB_PART, INDEX_TYPE, COLLATION
            FROM information_schema.STATISTICS',
        'restricciones'=>'TABLE_NAME, CONSTRAINT_NAME, CONSTRAINT_TYPE FROM information_schema.TABLE_CONSTRAINTS',
        'relaciones'=>'k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION, k.COLUMN_NAME,
            k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.UPDATE_RULE, r.DELETE_RULE
            FROM information_schema.KEY_COLUMN_USAGE k LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS r
            ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME',
    ];
    $result = [];
    foreach ($queries as $key=>$query) {
        $stmt = $db->prepare("SELECT $query WHERE TABLE_SCHEMA=? ORDER BY 1,2".($key==='indices'||$key==='relaciones' ? ',3' : ''));
        $stmt->bind_param('s',$schema);
        $stmt->execute();
        $result[$key] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    return $result;
}

function credentialIssues(array $meta): array
{
    $issues = [];
    $tables = array_column($meta['tablas'],'ENGINE','TABLE_NAME');
    $columns = [];
    foreach ($meta['columnas'] as $column) $columns[$column['TABLE_NAME']][$column['COLUMN_NAME']] = $column['COLUMN_TYPE'];
    foreach (['users','correo'] as $table) if (($tables[$table] ?? '')!=='InnoDB') $issues[] = "$table requiere InnoDB";
    foreach (['users'=>['password'=>'varchar(255)','users_id'=>'int'],
        'correo'=>['metodo_envio'=>"enum('SMTP','GRAPH')",'password'=>'text','tenant_id'=>'varchar(512)',
            'client_id'=>'varchar(512)','client_secret'=>'text','graph_user'=>'varchar(150)','save_to_sent_items'=>'tinyint(1)']] as $table=>$expected) {
        foreach ($expected as $column=>$type) {
            $actual = $columns[$table][$column] ?? '';
            if ($actual !== $type && !($type==='int' && $actual==='int(11)')) $issues[] = "$table.$column requiere $type";
        }
    }
    return $issues;
}

$options = getopt('', ['entorno:', 'base:', 'aplicar:', 'confirmar-base:', 'confirmar-principal:', 'comparar:']);
$target = $options['entorno'] ?? '';
try {
    if (!in_array($target,['local','demo','produccion'],true)) throw new RuntimeException();
    $file = izzyPrivateEnvFile(izzyResolveEnvFile('', $target));
    $duplicates = [];
    $env = izzyLoadEnvFile($file,$duplicates);
    if ($duplicates || izzyMissingKeys($env,izzyRequiredKeys($env))) throw new RuntimeException();
    $main = $env['DB_MAIN'];
    $db = new mysqli($env['SERVER'],$env['USER'],$env['PASS'],$main);
    $db->set_charset('utf8mb4');
    $inventory = [$main];
    $known = $db->query("SELECT DISTINCT db FROM server_customers WHERE sistema_id=1 AND db_imported=1 AND db<>''");
    while ($row=$known->fetch_row()) $inventory[]=$row[0];
    $inventory = array_unique($inventory);
    $selected = $options['base'] ?? null;
    $compare = $options['comparar'] ?? null;
    $apply = $options['aplicar'] ?? null;
    $blocks = blocks();
    $bloquesCentrales = ['central-api','central-seguridad','central-comercial','central-cocina','central-pantalla-cliente','central-pantalla-vinculacion'];
    if (array_diff([...$bloquesCentrales,'credenciales'],array_keys($blocks))) throw new RuntimeException();
    $soloCliente = ['pos-promociones-imagen','pos-promociones-vigencia','pos-inventario-indices','pos-combos-vigencia','pos-mesas-salon'];
    foreach ([$selected,$compare] as $name) {
        if ($name !== null && (!is_string($name) || !in_array($name,$inventory,true))) throw new RuntimeException();
    }
    if ($apply !== null) {
        $alcanzaBase = is_string($apply) && ($apply==='credenciales'
            || ($selected===$main && str_starts_with($apply,'central-'))
            || ($selected!==$main && in_array($apply,$soloCliente,true)));
        if (!is_string($selected) || !is_string($apply) || !isset($blocks[$apply])
            || ($options['confirmar-base'] ?? null)!==$selected
            || ($target==='produccion' && ($options['confirmar-principal'] ?? null)!==$main)
            || !$alcanzaBase || $compare!==null
            || ($target!=='local' && getenv('IZZY_ENV_FILE'))
            || ($target==='local' && !preg_match('/^(localhost|127[.]0[.]0[.]1)(:[0-9]+)?$/D',$env['SERVER']))) {
            throw new RuntimeException();
        }
        $db->select_db($selected);
        $db->query("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@sql_mode,''),'STRICT_ALL_TABLES')");
        $before = metadata($db,$selected);
        if (!$before['tablas']) throw new RuntimeException();
        if ($apply==='credenciales') {
            if (array_diff(['users','correo'],array_column($before['tablas'],'TABLE_NAME'))) throw new RuntimeException();
        }
        if ($apply!=='credenciales' || credentialIssues($before)) {
            foreach (statements($blocks[$apply]) as $statement) $db->query($statement);
        }
        echo "Bloque $apply procesado en $selected.".PHP_EOL;
    }
    $pending = false;
    foreach ($selected===null ? $inventory : [$selected] as $name) {
        $meta = metadata($db,$name);
        $issues = credentialIssues($meta);
        if ($name===$main) {
            $central = array_merge(...array_map(static fn($id) => tablesIn($blocks[$id]), $bloquesCentrales));
            foreach (array_diff($central,array_column($meta['tablas'],'TABLE_NAME')) as $missing) $issues[]="falta $missing";
            $columns = [];
            foreach ($meta['columnas'] as $column) $columns[$column['TABLE_NAME']][$column['COLUMN_NAME']] = $column;
            foreach ([
                'user_two_factor'=>['account_db','user_id','secret','last_step','mobile_required','failures','blocked_until'],
                'api_auth_tokens'=>['token_hash','expires_at','revoked_at','refresh_family_id'],
                'api_auth_refresh_tokens'=>['token_hash','family_id','rotated_at','revoked_at','expires_at'],
                'api_integrations'=>['secret_hash','server_customers_id','scopes','revoked_at'],
                'izzy_web_sessions'=>['session_hash','company_id','activity_at','absolute_at','revoked_at'],
                'izzy_mobile_sessions'=>['family_id','verified','replay_detected_at'],
                'izzy_recovery_codes'=>['digest','used_at'],
                'izzy_two_factor_policies'=>['mode'],
                'izzy_security_events'=>['event_type','recorded_at'],
                'izzy_security_alert_state'=>['last_read'],
            ] as $table=>$expected) {
                if (!isset($columns[$table])) continue;
                foreach ($expected as $column) if (!isset($columns[$table][$column])) $issues[] = "falta $table.$column";
            }
        } elseif (in_array('promociones', array_column($meta['tablas'],'TABLE_NAME'), true)) {
            $imagen = array_filter($meta['columnas'], static fn(array $c): bool =>
                $c['TABLE_NAME']==='promociones' && $c['COLUMN_NAME']==='imagen' && $c['COLUMN_TYPE']==='mediumblob');
            if (!$imagen) $issues[] = 'falta promociones.imagen del bloque pos-promociones-imagen';
        }
        $pending = $pending || (bool)$issues;
        echo "$name [".($name===$main ? 'DB_MAIN' : 'cliente').'] '.($issues ? implode(', ',$issues) : 'requisitos detectados').PHP_EOL;
        if ($compare!==null) {
            $against = metadata($db,$compare);
            foreach ($meta as $key=>$rows) {
                $other = $against[$key];
                if ($rows===$other) continue;
                $pending = true;
                $encode = static fn($r)=>json_encode($r, JSON_UNESCAPED_UNICODE);
                $diff = array_merge(array_diff(array_map($encode,$rows),array_map($encode,$other)),array_diff(array_map($encode,$other),array_map($encode,$rows)));
                $changed=[];
                foreach ($diff as $line) $changed[]=json_decode($line,true)['TABLE_NAME'];
                echo 'Diferencias '.$key.': '.implode(', ',array_unique($changed)).PHP_EOL;
            }
        }
    }
    exit($pending ? 1 : 0);
} catch (Throwable) {
    fwrite(STDERR,"No se pudo completar la operación. Comprueba entorno, permisos, esquema y confirmaciones. Si era una aplicación, vuelve a ejecutar el diagnóstico antes de reintentar.\n");
    exit(2);
}
