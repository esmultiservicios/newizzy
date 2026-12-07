<?php
final class IzzyPlanComercial
{
    public const MENU_POS = ['facturasRestaurante','ventas','productos','almacen','compras','clientes','cocina','reportes','configuracion'];

    /** Etiquetas del catálogo comercial. La navegación sigue aplicando permisos y capacidades del plan. */
    public const MODULOS_POS = [
        'facturasRestaurante'=>['Punto de venta','fa-shopping-cart','cyan'],
        'comandas'=>['Comandas','fa-clipboard-list','green'],
        'mesas'=>['Mesas','fa-chair','gold'],
        'ventas'=>['Facturación y caja','fa-cash-register','cyan'],
        'productos'=>['Productos','fa-box','purple'],
        'produccion'=>['Producción','fa-industry','gold'],
        'almacen'=>['Inventario','fa-boxes','purple'],
        'compras'=>['Compras','fa-truck','rose'],
        'clientes'=>['Clientes','fa-users','blue'],
        'cocina'=>['Cocina y barra','fa-utensils','orange'],
        'reportes'=>['Reportes','fa-chart-pie','green'],
        'configuracion'=>['Configuración','fa-cogs','blue']
    ];

    public const CAPACIDADES = [
        'mesas'=>'Mesas', 'comandas'=>'Comandas', 'cuentas_abiertas'=>'Cuentas abiertas',
        'reservaciones'=>'Reservaciones', 'cocina'=>'Cocina', 'barra'=>'Barra', 'recetas'=>'Recetas',
        'produccion'=>'Producción', 'personalizaciones'=>'Personalizaciones', 'combos'=>'Combos',
        'promociones'=>'Promociones', 'ofertas'=>'Ofertas', 'inventario'=>'Inventario'
    ];
    public const PERIODOS = ['mensual'=>'Mensual', 'trimestral'=>'Trimestral', 'semestral'=>'Semestral', 'anual'=>'Anual', 'unico'=>'Pago único'];

    public static function obtener(mysqli $db, int $id, bool $bloquear = false): array
    {
        $stmt = $db->prepare("SELECT COALESCE(c.producto,'empresarial') producto, COALESCE(c.descripcion,'') descripcion,
            COALESCE(c.precio,0) precio, COALESCE(c.periodicidad,'mensual') periodicidad, h.capacidad
            FROM planes p LEFT JOIN izzy_plan_comercial c ON c.planes_id=p.planes_id
            LEFT JOIN izzy_plan_capacidades h ON h.planes_id=c.planes_id WHERE p.planes_id=? ORDER BY h.capacidad".($bloquear ? " FOR UPDATE" : ""));
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (!$rows) throw new DomainException('El plan seleccionado ya no existe.');
        $plan = $rows[0];
        unset($plan['capacidad']);
        $plan['capacidades'] = array_values(array_filter(array_column($rows, 'capacidad')));
        return $plan;
    }

    public static function aplicarPlan(mysqli $db, int $id, array $datos): array
    {
        $nombre = $datos['nombre_plan'] ?? null;
        $producto = $datos['producto'] ?? null;
        $entrada = $datos['configuraciones_json'] ?? null;
        $estadoEntrada = $datos['estado_plan'] ?? 0;
        $capacidades = $datos['capacidades'] ?? [];
        if (!is_string($nombre) || trim($nombre) === '' || mb_strlen(trim($nombre), 'UTF-8') > 40
            || !in_array($producto, ['empresarial','pos'], true)
            || !in_array($estadoEntrada, [0, 1, '0', '1'], true)
            || !is_array($capacidades) || array_filter($capacidades, static fn($capacidad) => !is_string($capacidad))
            || ($entrada !== null && !is_string($entrada))) {
            throw new DomainException('Revisa el nombre, la familia y las configuraciones del plan.');
        }
        $nombre = trim($nombre);
        $estado = PlanesSyncHelper::normalizarEstado($estadoEntrada);
        try {
            $configuraciones = PlanesSyncHelper::normalizarConfiguraciones($entrada);
        } catch (Exception $error) {
            throw new DomainException($error->getMessage());
        }
        $fecha = date('Y-m-d H:i:s');
        $motor = $db->query("SELECT ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='planes'")->fetch_row()[0] ?? null;
        if ($motor !== 'InnoDB') throw new DomainException('La base central requiere la migración comercial antes de editar planes.');

        $db->begin_transaction();
        try {
            $stmt = $db->prepare("SELECT p.planes_id FROM planes p LEFT JOIN izzy_plan_comercial c ON c.planes_id=p.planes_id
                WHERE p.nombre=? AND p.planes_id<>? AND COALESCE(c.producto,'empresarial')=? LIMIT 1");
            $stmt->bind_param('sis', $nombre, $id, $producto);
            $stmt->execute();
            if ($stmt->get_result()->fetch_row()) throw new DomainException('Ya existe un plan con ese nombre en esta familia.');

            if ($id > 0) {
                $anterior = self::obtener($db, $id, true);
                $retiraCapacidades = array_diff($anterior['capacidades'], $capacidades);
                if ($anterior['producto'] !== $producto || $retiraCapacidades) {
                    $stmt = $db->prepare('SELECT server_customers_id FROM server_customers
                        WHERE planes_id=? AND estado=1 AND sistema_id=1 LIMIT 1 FOR UPDATE');
                    $stmt->bind_param('i',$id);
                    $stmt->execute();
                    if ($stmt->get_result()->fetch_row()) {
                        throw new DomainException('Reasigna primero las empresas activas antes de cambiar la familia o retirar capacidades.');
                    }
                }
                PlanesSyncHelper::actualizarPlan($db, $id, $nombre, $estado, $configuraciones);
            } else {
                PlanesSyncHelper::insertarPlan($db, null, $nombre, $estado, $fecha, $configuraciones);
                $id = (int)$db->insert_id;
                if (!$id) throw new RuntimeException('No se obtuvo el identificador del plan.');
            }

            self::guardar($db, $id, $datos, false);
            $db->commit();
            return ['id'=>$id, 'nombre'=>$nombre, 'estado'=>$estado, 'fecha'=>$fecha, 'configuraciones'=>$configuraciones];
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
    }

    public static function guardar(mysqli $db, int $id, array $datos, bool $transaccionPropia = true): void
    {
        $producto = $datos['producto'] ?? null;
        $periodo = $datos['periodicidad'] ?? null;
        $precio = $datos['precio'] ?? null;
        $descripcion = $datos['descripcion'] ?? '';
        $caps = $datos['capacidades'] ?? [];
        if (!in_array($producto,['pos','empresarial'],true) || !is_string($periodo) || !isset(self::PERIODOS[$periodo])
            || !is_string($precio) || !preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D',$precio)
            || !is_string($descripcion) || mb_strlen($descripcion,'UTF-8') > 255 || !is_array($caps)) {
            throw new DomainException('Revisa los datos comerciales del plan.');
        }
        foreach ($caps as $cap) {
            if (!is_string($cap) || !isset(self::CAPACIDADES[$cap]) || $producto !== 'pos') {
                throw new DomainException('La capacidad no corresponde al producto.');
            }
        }
        if ($transaccionPropia) $db->begin_transaction();
        try {
            $stmt = $db->prepare('SELECT planes_id FROM planes WHERE planes_id=? FOR UPDATE');
            $stmt->bind_param('i',$id);
            $stmt->execute();
            if (!$stmt->get_result()->fetch_row()) throw new DomainException('El plan seleccionado ya no existe.');
            $stmt = $db->prepare('INSERT INTO izzy_plan_comercial (planes_id,producto,descripcion,precio,periodicidad)
                VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE producto=VALUES(producto), descripcion=VALUES(descripcion),
                precio=VALUES(precio), periodicidad=VALUES(periodicidad)');
            $stmt->bind_param('issss',$id,$producto,$descripcion,$precio,$periodo);
            $stmt->execute();
            if ($producto === 'empresarial') {
                $stmt = $db->prepare('SELECT server_customers_id FROM izzy_empresa_pos WHERE planes_id=? LIMIT 1 FOR UPDATE');
                $stmt->bind_param('i',$id);
                $stmt->execute();
                if ($stmt->get_result()->fetch_row()) throw new DomainException('Reasigna primero las empresas que utilizan este plan POS.');
            }
            $stmt = $db->prepare('DELETE FROM izzy_plan_capacidades WHERE planes_id=?');
            $stmt->bind_param('i',$id);
            $stmt->execute();
            $stmt = $db->prepare('INSERT INTO izzy_plan_capacidades (planes_id,capacidad) VALUES (?,?)');
            foreach (array_unique($caps) as $cap) {
                $stmt->bind_param('is',$id,$cap);
                $stmt->execute();
            }
            if ($transaccionPropia) $db->commit();
        } catch (Throwable $e) {
            if ($transaccionPropia) $db->rollback();
            throw $e;
        }
    }
}
