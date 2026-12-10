<?php
require_once __DIR__.'/IzzyPlanComercial.php';

final class IzzyProductoEmpresa
{
    public const MODALIDADES = ['restaurante_mesas'=>'Restaurante con mesas', 'restaurante_sin_mesas'=>'Restaurante sin mesas',
        'comida_rapida'=>'Comida rápida', 'mostrador'=>'Venta de mostrador', 'catalogo_visual'=>'Catálogo visual', 'mixta'=>'Operación mixta'];

    public static function sesion(mainModel $modelo): array
    {
        $base = (string)(($_SESSION['db_cliente'] ?? '') ?: DB_MAIN);
        $cuenta = (int)($_SESSION['server_customers_id'] ?? 0);
        if ($base === DB_MAIN || $cuenta <= 0) return self::empresarial();
        $db = $modelo->connectionLogin();
        try {
            return self::resolver($db, $base, $cuenta);
        } catch (mysqli_sql_exception $e) {
            // Las instalaciones previas al bloque central conservan el producto Empresarial.
            if ((int)$e->getCode() === 1146) return self::empresarial();
            throw $e;
        } finally {
            $db->close();
        }
    }

    private static function empresarial(): array
    {
        return ['producto'=>'empresarial', 'modalidad'=>null, 'capacidades'=>[]];
    }

    public static function navegacion(mainModel $modelo, array $producto): array
    {
        require_once dirname(__DIR__).'/IzzyNavigationPermissions.php';
        $denegado = ['empresarial'=>false, 'pos'=>null];
        if (!IzzyNavigationPermissions::autorizado()) return $denegado;

        $rol = (int)$_SESSION['privilegio_sd'];
        $principalPos = $producto['producto'] === 'pos';
        $pos = $principalPos && $producto['modalidad'] !== null ? $producto : ($producto['pos_adicional'] ?? null);
        if (self::esPropietarioPosCentral($modelo)) {
            $pos = ['producto'=>'pos', 'modalidad'=>'mixta', 'capacidades'=>array_keys(IzzyPlanComercial::CAPACIDADES)];
        }

        return [
            'empresarial' => !$principalPos && ($pos === null || $modelo->getMenuAccesoLoginConsulta($rol, 'dashboard')->num_rows > 0),
            'pos' => $pos !== null && $modelo->getMenuAccesoLoginConsulta($rol, 'facturasRestaurante')->num_rows > 0 ? $pos : null,
        ];
    }

    private static function esPropietarioPosCentral(mainModel $modelo): bool
    {
        $base = (string)($_SESSION['db_cliente'] ?? '');
        $usuario = (int)($_SESSION['user_sd'] ?? 0);
        $empresa = (int)($_SESSION['empresa_id_sd'] ?? 0);
        if ($base !== DB_MAIN || $usuario <= 0 || $empresa <= 0 || ($_SESSION['modo_soporte'] ?? '') === 'SI') {
            return false;
        }

        $propietario = filter_var(izzyOptionalEnv('IZZY_POS_OWNER_USER_ID'), FILTER_VALIDATE_INT,
            ['options'=>['min_range'=>1]]);
        if (IZZY_PUBLIC_DEMO ? !izzyEsCuentaDemoPublica($base, $usuario) : $propietario !== $usuario) {
            return false;
        }

        $db = $modelo->connectionDBLocal(DB_MAIN);
        try {
            return $db->execute_query(
                'SELECT 1 FROM users u
                 JOIN empresa e ON e.empresa_id=u.empresa_id AND e.estado=1
                 LEFT JOIN server_customers s ON s.server_customers_id=u.server_customers_id
                 WHERE u.users_id=? AND u.empresa_id=? AND u.estado=1
                   AND (u.server_customers_id=0 OR (s.db=DATABASE() AND s.estado=1))',
                [$usuario, $empresa]
            )->num_rows === 1;
        } finally {
            $db->close();
        }
    }

    public static function accesoPos(mainModel $modelo): ?array
    {
        return self::navegacion($modelo, self::sesion($modelo))['pos'];
    }

    public static function usaMesas(array $producto): bool
    {
        return $producto['producto'] !== 'pos'
            || (in_array($producto['modalidad'], ['restaurante_mesas','mixta'], true)
                && in_array('mesas', $producto['capacidades'], true));
    }

    public static function permiteRutaPos(mysqli $db, string $ruta, array $producto): bool
    {
        if (in_array($ruta, ['login','index','dashboard','facturasRestaurante','facturas','cajas','cobrarClientes','clientes','productos','posCombos','posPromociones'], true)) {
            return true;
        }
        $raices = array_diff(IzzyPlanComercial::MENU_POS, ['ventas','productos','clientes']);
        if (!in_array('inventario', $producto['capacidades'], true)) $raices = array_diff($raices, ['almacen']);
        if (!array_intersect(['cocina','barra'], $producto['capacidades'])) $raices = array_diff($raices, ['cocina']);
        $rutas = $db->execute_query(
            'SELECT name FROM menu WHERE name=?
             UNION SELECT m.name FROM submenu s JOIN menu m USING(menu_id) WHERE s.name=?
             UNION SELECT m.name FROM submenu1 n JOIN submenu s USING(submenu_id) JOIN menu m USING(menu_id) WHERE n.name=?',
            [$ruta, $ruta, $ruta]
        )->fetch_all(MYSQLI_ASSOC);
        if (in_array($ruta, ['registrarPlanes','asignacionPlanes','productosComerciales','sistema'], true)) return false;
        return !$rutas || (bool)array_intersect($raices, array_column($rutas, 'name'));
    }

    public static function resolver(mysqli $db, string $base, int $cuenta): array
    {
        if ($base === DB_MAIN) return self::empresarial();
        $stmt = $db->prepare("SELECT c.producto, IF(p.planes_id IS NULL, NULL, e.modalidad) modalidad, h.capacidad FROM server_customers s
            LEFT JOIN izzy_plan_comercial c ON c.planes_id=s.planes_id
            LEFT JOIN izzy_empresa_pos e ON e.server_customers_id=s.server_customers_id
                AND (COALESCE(c.producto, 'empresarial')='empresarial' OR e.planes_id=s.planes_id)
            LEFT JOIN izzy_plan_comercial p ON p.planes_id=e.planes_id AND p.producto='pos'
            LEFT JOIN izzy_plan_capacidades h ON h.planes_id=p.planes_id
            WHERE s.db=? AND s.server_customers_id=? AND s.sistema_id=1 AND s.estado=1
            ORDER BY h.capacidad");
        $stmt->bind_param('si',$base,$cuenta);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$rows) return self::empresarial();
        $principalPos = $rows[0]['producto'] === 'pos';
        if (!isset(self::MODALIDADES[$rows[0]['modalidad'] ?? ''])) {
            if ($principalPos) return ['producto'=>'pos','modalidad'=>null,'capacidades'=>[]];
            return self::empresarial();
        }
        $pos = ['producto'=>'pos','modalidad'=>$rows[0]['modalidad'],
            'capacidades'=>array_values(array_filter(array_column($rows,'capacidad')))];
        return $principalPos ? $pos : self::empresarial() + ['pos_adicional'=>$pos];
    }

    /** Participa en la transacción central de asignación de plan. */
    public static function asignar(mysqli $db, array $empresa, int $planId, string $modalidad, int $actor, ?mysqli $baseCliente = null): void
    {
        $id = (int)$empresa['server_customers_id'];
        $stmt = $db->prepare('SELECT planes_id FROM planes WHERE planes_id=? FOR UPDATE');
        $stmt->bind_param('i', $planId);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_row()) throw new DomainException('El plan seleccionado ya no existe.');
        $plan = IzzyPlanComercial::obtener($db, $planId, true);
        $stmt = $db->prepare('SELECT planes_id, modalidad FROM izzy_empresa_pos WHERE server_customers_id=? FOR UPDATE');
        $stmt->bind_param('i',$id);
        $stmt->execute();
        $actual = $stmt->get_result()->fetch_assoc();
        $anterior = ['planes_id'=>(int)$empresa['planes_id'],'modalidad'=>$actual['modalidad'] ?? null];
        if ($plan['producto'] === 'pos') {
            if ($empresa['db'] === DB_MAIN || (int)$empresa['sistema_id'] !== 1) throw new DomainException('Este sistema no admite una asignación POS.');
            if ($modalidad === '' && $actual) $modalidad = $actual['modalidad'];
            if (!isset(self::MODALIDADES[$modalidad])) throw new DomainException('Selecciona la modalidad de operación del POS.');
            if ($modalidad === 'restaurante_mesas' && !in_array('mesas',$plan['capacidades'],true)) throw new DomainException('El plan seleccionado no incluye mesas.');
            $stmt = $db->prepare('INSERT INTO izzy_empresa_pos (server_customers_id,planes_id,modalidad) VALUES (?,?,?)
                ON DUPLICATE KEY UPDATE planes_id=VALUES(planes_id), modalidad=VALUES(modalidad)');
            $stmt->bind_param('iis',$id,$planId,$modalidad);
        } else {
            $adicional = $actual && (int)$actual['planes_id'] !== $anterior['planes_id'];
            $modalidad = $adicional ? $actual['modalidad'] : null;
            if (!$adicional) {
                $stmt = $db->prepare('DELETE FROM izzy_empresa_pos WHERE server_customers_id=?');
                $stmt->bind_param('i',$id);
            } else {
                $stmt = null;
            }
        }
        if ($baseCliente && $anterior['modalidad'] !== $modalidad) {
            self::verificarCierreOperacion($baseCliente);
        }
        $stmt?->execute();
        $nuevo = ['planes_id'=>$planId,'modalidad'=>$modalidad];
        if ($anterior === $nuevo) return;
        $antes = json_encode($anterior,JSON_THROW_ON_ERROR);
        $despues = json_encode($nuevo,JSON_THROW_ON_ERROR);
        $stmt = $db->prepare('INSERT INTO izzy_historial_comercial (server_customers_id,usuario_id,anterior,nuevo) VALUES (?,?,?,?)');
        $stmt->bind_param('iiss',$id,$actor,$antes,$despues);
        $stmt->execute();
    }

    private static function verificarCierreOperacion(mysqli $db): void
    {
        $consultas = [
            "SELECT 1 FROM factura_restaurante_cuentas WHERE estado='abierta' LIMIT 1",
            "SELECT 1 FROM factura_comanda WHERE estado IN ('pendiente','en_preparacion','urgente') LIMIT 1",
            "SELECT 1 FROM mesas WHERE estado='ocupada' LIMIT 1",
            "SELECT 1 FROM mesas_reservas WHERE estado='activa' AND fecha_reserva>=CURRENT_DATE LIMIT 1",
        ];
        foreach ($consultas as $consulta) {
            try {
                $resultado = $db->query($consulta);
                if ($resultado === false) throw new RuntimeException('No se pudo verificar la operación de la empresa.');
                if ($resultado->num_rows) {
                    throw new DomainException('Completa las cuentas, comandas, mesas y reservas pendientes antes de cambiar la modalidad.');
                }
            } catch (mysqli_sql_exception $e) {
                if ((int)$e->getCode() !== 1146) throw $e;
            }
        }
    }
}
