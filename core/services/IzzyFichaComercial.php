<?php
declare(strict_types=1);

require_once __DIR__.'/IzzyRecetas.php';
require_once __DIR__.'/../facturasRestaurante/facturasRestauranteModelo.php';

final class IzzyFichaComercial
{
    public function __construct(private mysqli $conexion, private int $empresa, private int $usuario)
    {
    }

    public static function datos(mixed $entrada): array
    {
        if (!is_string($entrada) || strlen($entrada) > 25000) {
            throw new DomainException('La ficha comercial no es válida.');
        }
        $datos = json_decode($entrada, true);
        if (!is_array($datos) || !in_array($datos['modo'] ?? '', ['individual','kit','receta','combo'], true)
            || !in_array($datos['consumo'] ?? '', ['directo','previamente_armado','armar_al_vender'], true)
            || !is_array($datos['items'] ?? null) || count($datos['items']) > 80) {
            throw new DomainException('Revisa la modalidad y sus componentes.');
        }
        foreach (['empresarial','pos','qr'] as $canal) {
            if (!is_bool($datos['canales'][$canal] ?? null)) {
                throw new DomainException('Revisa la disponibilidad de los canales de venta.');
            }
        }
        return $datos;
    }

    public function ficha(int $producto): array
    {
        $recetas = new IzzyRecetas($this->conexion, $this->empresa, $this->usuario);
        $receta = $recetas->vigente($producto, true);
        $combo = $this->conexion->execute_query(
            'SELECT c.combo_id,c.activo,c.version_actual FROM combos c JOIN productos p USING(productos_id)
             WHERE p.empresa_id=? AND p.productos_id=?', [$this->empresa,$producto]
        )->fetch_assoc();
        $config = [];
        $configDisponible = true;
        try {
            $config = $this->conexion->execute_query(
                'SELECT modo,revision,empresarial,pos,qr FROM producto_config_comercial WHERE empresa_id=? AND productos_id=?',
                [$this->empresa,$producto]
            )->fetch_assoc() ?? [];
        } catch (mysqli_sql_exception $error) {
            if ((int)$error->getCode() !== 1146) throw $error;
            $configDisponible = false;
        }
        $consumo = 'directo';
        $items = [];
        $modo = 'individual';
        if ((int)($combo['activo'] ?? 0) === 1) {
            $modo = 'combo';
            $detalle = (new facturasRestauranteModelo())->obtenerComboDetalle($combo['combo_id']) ?? [];
            $medidas = array_column($this->conexion->query('SELECT medida_id,nombre FROM medida')->fetch_all(MYSQLI_ASSOC),'medida_id','nombre');
            foreach ($detalle as $fila) {
                $items[] = [
                    'productos_id'=>$fila['productos_id'],'nombre'=>$fila['nombre'],
                    'medida_id'=>strcasecmp((string)$fila['medida_base'],(string)$fila['unidad']) === 0
                        ? (int)$fila['medida_base_id'] : (int)($medidas[$fila['unidad']] ?? 0),'unidad'=>$fila['unidad'],
                    'cantidad'=>$fila['cantidad_por_porcion'],'opciones'=>$fila,
                ];
            }
        } elseif ($receta) {
            $producir = $receta['modo'] === 'produccion';
            $modo = $config['modo'] ?? ($producir ? 'kit' : 'receta');
            $consumo = !$producir ? 'directo' : ((int)($receta['armar_al_vender'] ?? 0) ? 'armar_al_vender' : 'previamente_armado');
            foreach ($receta['insumos'] as $fila) {
                if ($fila['tipo'] !== 'base') continue;
                $items[] = array_intersect_key($fila, array_flip(['productos_id','nombre','medida_id','cantidad','unidad']));
            }
        }
        return [
            'modo'=>$modo,'consumo'=>$consumo,'items'=>$items,
            'rendimiento'=>$receta['rendimiento'] ?? '1.000000',
            'revision'=>(int)($config['revision'] ?? 0),
            'receta_version'=>$receta ? (int)$receta['version'] : $recetas->versionActual($producto),
            'combo_version'=>(int)($combo['version_actual'] ?? 0),'canales'=>$config,
            'config_disponible'=>$configDisponible,
        ];
    }

    public function guardar(int $producto, array $datos): void
    {
        $actual = $this->ficha($producto);
        if (!$actual['config_disponible']) {
            $restaurante = (int)($this->conexion->execute_query(
                'SELECT restaurante FROM productos WHERE empresa_id=? AND productos_id=?', [$this->empresa,$producto]
            )->fetch_row()[0] ?? 0) === 1;
            $legado = ['empresarial'=>true,'pos'=>$restaurante,'qr'=>$restaurante && $actual['modo'] !== 'combo'];
            if (empty($datos['composicion_editada']) && $datos['modo'] === $actual['modo']
                && ($datos['canales'] ?? []) == $legado) return;
            throw new DomainException('Aplica la actualización producto-config-comercial para guardar los canales y la composición.');
        }
        if ($actual['revision'] !== (int)($datos['revision'] ?? 0)
            || $actual['receta_version'] !== (int)($datos['receta_version'] ?? 0)
            || $actual['combo_version'] !== (int)($datos['combo_version'] ?? 0)) {
            throw new DomainException('La configuración cambió. Reabre el producto antes de guardar.');
        }
        $modo = $datos['modo'];
        if ($modo !== 'individual') {
            if (!$datos['items']) throw new DomainException('Agrega los componentes del producto.');
            $sinInventario = $this->conexion->execute_query(
                'SELECT 1 FROM productos WHERE empresa_id=? AND productos_id=? AND tipo_producto_id=2', [$this->empresa,$producto]
            )->fetch_row();
            if ($sinInventario) throw new DomainException('Un servicio debe registrarse como producto individual.');
        }
        if ($modo === 'combo' && $datos['consumo'] !== 'directo') throw new DomainException('Un combo consume sus componentes al vender.');
        $canales = $datos['canales'] ?? [];
        if ($modo === 'combo' && !empty($canales['qr'])) {
            throw new DomainException('El menú digital actual admite productos y recetas que no requieren elegir componentes de un combo.');
        }
        if (!empty($datos['composicion_editada'])) {
            $this->guardarComposicion($producto, $datos, $actual);
        } elseif ($modo !== $actual['modo']) {
            throw new DomainException('Revisa la composición de la nueva modalidad.');
        }

        $valores = [$modo, (int)!empty($canales['empresarial']), (int)!empty($canales['pos']), (int)!empty($canales['qr'])];
        $this->conexion->execute_query(
            'INSERT INTO producto_config_comercial (empresa_id,productos_id,modo,empresarial,pos,qr,revision) VALUES (?,?,?,?,?,?,1)
             ON DUPLICATE KEY UPDATE modo=VALUES(modo),empresarial=VALUES(empresarial),pos=VALUES(pos),qr=VALUES(qr),revision=revision+1',
            [$this->empresa,$producto,...$valores]
        );
    }

    private function guardarComposicion(int $producto, array $datos, array $actual): void
    {
        $recetas = new IzzyRecetas($this->conexion, $this->empresa, $this->usuario);
        $anterior = $recetas->vigente($producto, true);
        $combos = new facturasRestauranteModelo();
        $combo = (int)($this->conexion->execute_query('SELECT combo_id FROM combos WHERE productos_id=?',[$producto])->fetch_row()[0] ?? 0);
        $modo = $datos['modo'];
        $esReceta = in_array($modo, ['kit','receta'], true);

        if ($anterior && !$esReceta) $recetas->retirar($producto, $actual['receta_version'], false);
        if ($actual['modo'] === 'combo' && $modo !== 'combo') {
            $combos->guardarComposicionCombo($combo, ['productos_id'=>$producto,'activo'=>0], $this->conexion);
        }
        if ($modo === 'individual') return;

        $medidas = array_column($this->conexion->query('SELECT medida_id,nombre FROM medida WHERE estado=1')->fetch_all(MYSQLI_ASSOC),'nombre','medida_id');
        if ($modo === 'combo') {
            $anteriores = array_column($actual['items'], 'opciones', 'productos_id');
            $items = [];
            foreach ($datos['items'] as $fila) {
                $id = (int)$fila['productos_id'];
                $unidad = $medidas[(int)$fila['medida_id']] ?? null;
                $cantidad = IzzyInventario::unidades($fila['cantidad'] ?? null);
                if (!$unidad || $cantidad <= 0) throw new DomainException('Indica una cantidad y unidad válidas para cada componente.');
                $items[] = ['productos_id'=>$id,'unidad'=>$unidad,'cantidad_por_porcion'=>IzzyInventario::decimal($cantidad)]
                    + ($anteriores[$id] ?? ['obligatorio'=>1]);
            }
            $combos->guardarComposicionCombo($combo, [
                'productos_id'=>$producto, 'activo'=>1, 'version'=>$actual['combo_version'] ?: 1, 'items'=>$items,
            ], $this->conexion);
            return;
        }

        $insumos = array_values(array_filter($anterior['insumos'] ?? [], static fn($i) => $i['tipo'] !== 'base'));
        $bases = array_column(array_filter($anterior['insumos'] ?? [], static fn($i) => $i['tipo'] === 'base'), null, 'productos_id');
        foreach ($datos['items'] as $fila) {
            $id = (int)$fila['productos_id'];
            $insumos[] = ['productos_id'=>$id,'tipo'=>'base','cantidad'=>$fila['cantidad'] ?? null,'medida_id'=>(int)$fila['medida_id']]
                + ($bases[$id] ?? []);
        }
        $recetas->guardar([
            'productos_id'=>$producto,'version'=>$actual['receta_version'],
            'modo'=>$datos['consumo'] === 'directo' ? 'preparacion' : 'produccion',
            'armar_al_vender'=>$datos['consumo'] === 'armar_al_vender',
            'rendimiento'=>(string)($datos['rendimiento'] ?? '1'),'insumos'=>$insumos,
        ], false);
    }
}
