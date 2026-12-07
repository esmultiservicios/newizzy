<?php
declare(strict_types=1);

require_once __DIR__.'/../cocina/cocinaTokenService.php';
require_once __DIR__.'/../planes/IzzyProductoEmpresa.php';
require_once __DIR__.'/../facturasRestaurante/facturasRestauranteModelo.php';

final class IzzyMenuDigitalContexto extends facturasRestauranteModelo
{
    public function __construct(private mysqli $conexion, private int $empresa) {}
    protected function empresaId() { return $this->empresa; }
    public function connection() { return $this->conexion; }

    public function ejecutar_consulta_simple_preparada($query, $types = "", $params = [], ?mysqli $conexion = null)
    {
        return parent::ejecutar_consulta_simple_preparada($query,$types,$params,$conexion ?? $this->conexion);
    }

    protected function getISVActivosMap(?mysqli $db = null)
    {
        return parent::getISVActivosMap($db ?? $this->conexion);
    }
}

final class IzzyMenuDigital
{
    public static function mesas(mysqli $db, int $empresa): array
    {
        return $db->execute_query(
            "SELECT mesa_id, numero FROM mesas WHERE empresa_id=? AND estado<>'mantenimiento' ORDER BY numero, mesa_id",
            [$empresa]
        )->fetch_all(MYSQLI_ASSOC);
    }

    public static function resolver(string $enlace): array
    {
        if (!preg_match('/^(0|[1-9][0-9]{0,9})\.([a-f0-9]{48})$/D',$enlace,$datos))
            throw new DomainException('El código del menú no está disponible.',410);
        $cuenta = (int)$datos[1];
        $modelo = new mainModel();
        $central = $modelo->connectionLogin();
        if ($cuenta > 0) {
            $cliente = $central->execute_query(
                'SELECT db FROM server_customers WHERE server_customers_id=? AND sistema_id=1 AND estado=1',
                [$cuenta]
            )->fetch_assoc();
            $base = (string)($cliente['db'] ?? '');
        } else {
            $base = DB_MAIN;
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/D',$base)
            || !IzzyProductoEmpresa::usaMesas(IzzyProductoEmpresa::resolver($central,$base,$cuenta)))
            throw new DomainException('El código del menú no está disponible.',410);

        $db = $modelo->connectionDBLocal($base);
        $hash = hash('sha256',$datos[2]);
        $codigo = $db->execute_query(
            'SELECT q.empresa_id,q.mesa_id,e.nombre FROM pos_menu_qr q JOIN empresa e USING(empresa_id)
             WHERE q.token_hash=? AND q.activo=1 AND e.estado=1', [$hash]
        )->fetch_assoc();
        if (!$codigo) throw new DomainException('El código del menú no está disponible.',410);
        $contexto = new IzzyMenuDigitalContexto($db,(int)$codigo['empresa_id']);
        if (!$contexto->obtenerConfiguracionOperacion()['usar_mesas'])
            throw new DomainException('El menú no está disponible en esta modalidad.',410);
        return [$db,$codigo,$contexto,$hash];
    }

    public static function recibir(mysqli $db, array $codigo, IzzyMenuDigitalContexto $modelo, string $hash, array $datos): int
    {
        $empresa = (int)$codigo['empresa_id'];
        $mesaEnlace = (int)$codigo['mesa_id'];
        $mesa = $mesaEnlace ?: (int)($datos['mesa'] ?? 0);
        $solicitud = $datos['solicitud'] ?? '';
        $items = $datos['items'] ?? [];
        $notas = $datos['observaciones'] ?? '';
        if (!is_string($solicitud) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$solicitud)
            || !is_array($items) || !$items || count($items)>25 || !is_string($notas) || mb_strlen($notas)>500)
            throw new DomainException('Revisa el carrito y las observaciones.',422);

        $db->begin_transaction();
        try {
            $vigente = $db->execute_query(
                'SELECT activo FROM pos_menu_qr WHERE empresa_id=? AND mesa_id=? AND token_hash=? LOCK IN SHARE MODE',
                [$empresa,$mesaEnlace,$hash]
            )->fetch_assoc();
            $destino = $db->execute_query(
                "SELECT mesa_id FROM mesas WHERE empresa_id=? AND mesa_id=? AND estado<>'mantenimiento' FOR UPDATE",
                [$empresa,$mesa]
            )->fetch_assoc();
            if (empty($vigente['activo']) || !$destino) throw new DomainException('La mesa o el código ya no está disponible.',410);

            $previo = $db->execute_query('SELECT pedido_id,mesa_id FROM pos_menu_qr_pedidos WHERE empresa_id=? AND solicitud=?',
                [$empresa,$solicitud])->fetch_assoc();
            if ($previo && (int)$previo['mesa_id'] !== $mesa) throw new DomainException('La solicitud corresponde a otra mesa.',409);
            if ($previo) {
                $db->commit();
                return (int)$previo['pedido_id'];
            }
            $pendiente = $db->execute_query('SELECT 1 FROM pos_menu_qr_pedidos WHERE empresa_id=? AND mesa_id=? AND factura_id IS NULL LIMIT 1',
                [$empresa,$mesa])->num_rows;
            if ($pendiente) throw new DomainException('La mesa ya tiene un pedido pendiente de atención.',409);

            foreach ($items as &$item) {
                if (!is_array($item)) throw new DomainException('Revisa los productos.',422);
                $idLinea = bin2hex(random_bytes(16));
                $item['linea'] = substr($idLinea,0,8).'-'.substr($idLinea,8,4).'-'.substr($idLinea,12,4).'-'.substr($idLinea,16,4).'-'.substr($idLinea,20);
            }
            unset($item);
            $detalle = $modelo->detalleMenuQr($db,$items);
            $db->execute_query('INSERT INTO pos_menu_qr_pedidos(empresa_id,mesa_id,solicitud,detalle,observaciones) VALUES(?,?,?,?,?)',
                [$empresa,$mesa,$solicitud,json_encode($detalle,JSON_THROW_ON_ERROR),trim($notas)]);
            $id = (int)$db->insert_id;
            $db->commit();
            return $id;
        } catch (Throwable $error) {
            $db->rollback();
            throw $error;
        }
    }
}
