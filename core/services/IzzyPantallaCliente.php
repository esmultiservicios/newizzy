<?php
declare(strict_types=1);

final class IzzyPantallaCliente
{
    public function __construct(private mysqli $central) {}

    public static function cajaActiva(mysqli $db, int $empresa, int $colaborador): int
    {
        $fila = $db->execute_query(
            'SELECT apertura_id FROM apertura WHERE empresa_id=? AND colaboradores_id=? AND estado=1
             ORDER BY apertura_id DESC LIMIT 1', [$empresa, $colaborador]
        )->fetch_assoc();
        return (int)($fila['apertura_id'] ?? 0);
    }

    public function vincular(string $base, int $empresa, int $caja): string
    {
        $token = bin2hex(random_bytes(32));
        $this->central->execute_query(
            'INSERT INTO pos_pantalla_cliente (base_cliente,empresa_id,apertura_id,token_hash,vence)
             VALUES (?,?,?,?,DATE_ADD(NOW(), INTERVAL 12 HOUR))
             ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),vence=VALUES(vence),vista=NULL,actualizada=NULL',
            [$base, $empresa, $caja, hash('sha256', $token)]
        );
        return $token;
    }

    public function publicar(string $base, int $empresa, int $caja, string $token, array $vista): void
    {
        $this->central->execute_query(
            'UPDATE pos_pantalla_cliente SET vista=?,actualizada=NOW(6)
             WHERE base_cliente=? AND empresa_id=? AND apertura_id=? AND token_hash=? AND vence>NOW()',
            [self::serializarVista($vista), $base, $empresa, $caja, self::hash($token)]
        );
        if (!$this->central->affected_rows) {
            throw new DomainException('Vuelve a vincular la pantalla de esta caja.', 410);
        }
    }

    private static function serializarVista(array $vista): string
    {
        $filas = $vista['productos'] ?? null;
        if (!is_array($filas) || !array_is_list($filas) || count($filas) > 200) {
            throw new DomainException('Detalle de pantalla inválido.', 422);
        }
        $productos = [];
        foreach ($filas as $fila) {
            $nombre = $fila['nombre'] ?? null;
            if (!is_string($nombre) || trim($nombre) === '' || strlen($nombre) > 600) {
                throw new DomainException('Producto de pantalla inválido.', 422);
            }
            $productos[] = [
                'nombre' => $nombre,
                'cantidad' => self::numero($fila['cantidad'] ?? null, 6),
                'descuento' => self::numero($fila['descuento'] ?? null),
                'importe' => self::numero($fila['importe'] ?? null),
            ];
        }
        $vistaPublica = ['productos' => $productos];
        foreach (['subtotal', 'descuento', 'isv15', 'isv18', 'total'] as $campo) {
            $vistaPublica[$campo] = self::numero($vista[$campo] ?? null);
        }
        return json_encode($vistaPublica, JSON_THROW_ON_ERROR);
    }

    public function publicarCaja(string $base, int $empresa, int $caja, array $vista): void
    {
        $this->central->execute_query(
            'INSERT INTO pos_pantalla_cliente (base_cliente,empresa_id,apertura_id,token_hash,vence,vista,actualizada)
             VALUES (?,?,?,?,NOW(),?,NOW(6))
             ON DUPLICATE KEY UPDATE vista=VALUES(vista),actualizada=VALUES(actualizada)',
            [$base,$empresa,$caja,hash('sha256', random_bytes(32)),self::serializarVista($vista)]
        );
    }

    public function dispositivos(string $base, int $empresa, int $caja): array
    {
        $filas = $this->central->execute_query(
            'SELECT dispositivo_id id,tipo,nombre,vinculado,
                    COALESCE(visto >= NOW() - INTERVAL 15 SECOND,0) conectado
             FROM pos_pantalla_cliente_dispositivo
             WHERE base_cliente=? AND empresa_id=? AND apertura_id=? AND vence>NOW()
             ORDER BY dispositivo_id',
            [$base,$empresa,$caja]
        )->fetch_all(MYSQLI_ASSOC);
        $anterior = $this->central->execute_query(
            'SELECT vence FROM pos_pantalla_cliente WHERE base_cliente=? AND empresa_id=? AND apertura_id=? AND vence>NOW()',
            [$base,$empresa,$caja]
        )->fetch_assoc();
        if ($anterior) $filas[] = ['id'=>0,'tipo'=>'anterior','vinculado'=>$anterior['vence'],'conectado'=>0];
        return $filas;
    }

    public function solicitarVinculo(): array
    {
        $token = bin2hex(random_bytes(32));
        $this->central->query('DELETE FROM pos_pantalla_cliente_vinculo WHERE vence<=NOW()');
        for ($intento = 0; $intento < 8; ++$intento) {
            $codigo = sprintf('%06d', random_int(0, 999999));
            try {
                $this->central->execute_query(
                    'INSERT INTO pos_pantalla_cliente_vinculo (codigo,secreto_hash,vence) VALUES (?,?,NOW()+INTERVAL 5 MINUTE)',
                    [$codigo,self::hash($token)]
                );
                return ['codigo'=>$codigo,'token'=>$token,'expira_segundos'=>300];
            } catch (mysqli_sql_exception $error) {
                if ((int)$error->getCode() !== 1062) throw $error;
            }
        }
        throw new DomainException('No se pudo reservar el código. Vuelve a intentar.', 503);
    }

    public function pendiente(string $token): bool
    {
        return (bool)$this->central->execute_query(
            'SELECT 1 FROM pos_pantalla_cliente_vinculo WHERE secreto_hash=? AND vence>NOW()',
            [self::hash($token)]
        )->fetch_row();
    }

    public function aceptarVinculo(string $base, int $empresa, int $caja, string $codigo, string $nombre): void
    {
        if (!preg_match('/\A[0-9]{6}\z/', $codigo)) throw new DomainException('Escribe los seis dígitos del visor.', 422);
        $nombre = self::validarNombre($nombre);
        $this->central->begin_transaction();
        try {
            $fila = $this->central->execute_query(
                'SELECT secreto_hash FROM pos_pantalla_cliente_vinculo WHERE codigo=? AND vence>NOW() FOR UPDATE',
                [$codigo]
            )->fetch_assoc();
            if (!$fila) throw new DomainException('El código ya se usó o venció.', 422);
            $this->central->execute_query(
                "INSERT INTO pos_pantalla_cliente_dispositivo
                  (base_cliente,empresa_id,apertura_id,secreto_hash,tipo,nombre,vinculado,vence)
                 VALUES (?,?,?,?,'remoto',?,NOW(),NOW()+INTERVAL 12 HOUR)",
                [$base,$empresa,$caja,$fila['secreto_hash'],$nombre]
            );
            $this->central->execute_query('DELETE FROM pos_pantalla_cliente_vinculo WHERE codigo=?', [$codigo]);
            $this->central->commit();
        } catch (Throwable $error) {
            $this->central->rollback();
            throw $error;
        }
    }

    public function renombrar(string $base, int $empresa, int $caja, int $id, string $nombre): void
    {
        $this->central->execute_query(
            'UPDATE pos_pantalla_cliente_dispositivo SET nombre=?
             WHERE base_cliente=? AND empresa_id=? AND apertura_id=? AND dispositivo_id=? AND vinculado IS NOT NULL AND vence>NOW()',
            [self::validarNombre($nombre),$base,$empresa,$caja,$id]
        );
        if ($this->central->affected_rows === 0 && !$this->central->execute_query(
            'SELECT 1 FROM pos_pantalla_cliente_dispositivo
             WHERE base_cliente=? AND empresa_id=? AND apertura_id=? AND dispositivo_id=? AND vinculado IS NOT NULL AND vence>NOW()',
            [$base,$empresa,$caja,$id]
        )->fetch_row()) {
            throw new DomainException('La pantalla ya no está vinculada a esta caja.', 410);
        }
    }

    private static function validarNombre(string $nombre): string
    {
        $nombre = trim($nombre);
        if ($nombre === '' || mb_strlen($nombre) > 100 || preg_match('/[\x00-\x1f\x7f]/u', $nombre)) {
            throw new DomainException('Escribe un nombre válido de hasta 100 caracteres.', 422);
        }
        return $nombre;
    }

    public function prepararDispositivo(string $base, int $empresa, int $caja, bool $remoto): array
    {
        $secreto = bin2hex(random_bytes($remoto ? 10 : 32));
        $this->central->execute_query(
            'DELETE FROM pos_pantalla_cliente_dispositivo WHERE base_cliente=? AND empresa_id=? AND apertura_id=? AND vence<=NOW()',
            [$base,$empresa,$caja]
        );
        $this->central->execute_query(
            'INSERT INTO pos_pantalla_cliente_dispositivo (base_cliente,empresa_id,apertura_id,secreto_hash,tipo,vinculado,vence)
             VALUES (?,?,?,?,?,IF(?,NULL,NOW()),IF(?,NOW()+INTERVAL 5 MINUTE,NOW()+INTERVAL 12 HOUR))',
            [$base,$empresa,$caja,hash('sha256',$secreto),$remoto ? 'remoto' : 'monitor',(int)$remoto,(int)$remoto]
        );
        return ['id'=>$this->central->insert_id, $remoto ? 'codigo' : 'token'=>$secreto];
    }

    public function canjear(string $codigo): string
    {
        $codigo = strtolower(preg_replace('/[\s-]+/', '', $codigo));
        if (!preg_match('/\A[a-f0-9]{20}\z/', $codigo)) throw new DomainException('El código no es válido.', 422);
        $token = bin2hex(random_bytes(32));
        $this->central->execute_query(
            "UPDATE pos_pantalla_cliente_dispositivo SET secreto_hash=?,vinculado=NOW(),vence=NOW()+INTERVAL 12 HOUR
             WHERE secreto_hash=? AND tipo='remoto' AND vinculado IS NULL AND vence>NOW()",
            [self::hash($token),hash('sha256',$codigo)]
        );
        if (!$this->central->affected_rows) throw new DomainException('El código ya se usó o venció.', 410);
        return $token;
    }

    public function quitarDispositivo(string $base, int $empresa, int $caja, int $id): void
    {
        if ($id === 0) {
            $this->central->execute_query(
                'UPDATE pos_pantalla_cliente SET vence=NOW() WHERE base_cliente=? AND empresa_id=? AND apertura_id=? AND vence>NOW()',
                [$base,$empresa,$caja]
            );
            return;
        }
        $this->central->execute_query(
            'DELETE FROM pos_pantalla_cliente_dispositivo WHERE base_cliente=? AND empresa_id=? AND apertura_id=? AND dispositivo_id=?',
            [$base,$empresa,$caja,$id]
        );
    }

    public function desvincular(string $base, int $empresa, int $caja, string $token): void
    {
        $this->central->execute_query(
            'DELETE FROM pos_pantalla_cliente WHERE base_cliente=? AND empresa_id=? AND apertura_id=? AND token_hash=?',
            [$base, $empresa, $caja, self::hash($token)]
        );
    }

    public function leer(string $token, callable $conectar): ?array
    {
        $hash = self::hash($token);
        $fila = $this->central->execute_query(
            'SELECT d.dispositivo_id,d.base_cliente,d.empresa_id,d.apertura_id,
                    IF(p.actualizada > NOW()-INTERVAL 45 SECOND,p.vista,NULL) vista
             FROM pos_pantalla_cliente_dispositivo d LEFT JOIN pos_pantalla_cliente p
             USING(base_cliente,empresa_id,apertura_id)
             WHERE d.secreto_hash=? AND d.vinculado IS NOT NULL AND d.vence>NOW()', [$hash]
        )->fetch_assoc();
        $fila ??= $this->central->execute_query(
            'SELECT base_cliente,empresa_id,apertura_id,
                IF(actualizada > DATE_SUB(NOW(), INTERVAL 45 SECOND),vista,NULL) vista
             FROM pos_pantalla_cliente WHERE token_hash=? AND vence>NOW()', [$hash]
        )->fetch_assoc();
        if (!$fila) {
            throw new DomainException('El vínculo de esta pantalla ha vencido.', 410);
        }
        $db = $conectar($fila['base_cliente']);
        $abierta = $db->execute_query(
            'SELECT 1 FROM apertura WHERE empresa_id=? AND apertura_id=? AND estado=1',
            [$fila['empresa_id'], $fila['apertura_id']]
        )->fetch_row();
        if (!$abierta) {
            throw new DomainException('La caja vinculada se cerró.', 410);
        }
        if (isset($fila['dispositivo_id'])) {
            $this->central->execute_query(
                'UPDATE pos_pantalla_cliente_dispositivo SET visto=NOW()
                 WHERE dispositivo_id=? AND secreto_hash=? AND (visto IS NULL OR visto<NOW()-INTERVAL 5 SECOND)',
                [$fila['dispositivo_id'],$hash]
            );
        }
        return $fila['vista'] === null ? null : json_decode($fila['vista'], true, 32, JSON_THROW_ON_ERROR);
    }

    private static function hash(string $token): string
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            throw new DomainException('Vínculo de pantalla inválido.', 410);
        }
        return hash('sha256', $token);
    }

    private static function numero(mixed $valor, int $precision = 2): float
    {
        if ((!is_float($valor) && !is_int($valor)) || !is_finite((float)$valor) || $valor < 0 || $valor > 999999999) {
            throw new DomainException('Importe o cantidad de pantalla inválidos.', 422);
        }
        return round((float)$valor, $precision);
    }
}
