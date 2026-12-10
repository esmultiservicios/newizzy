<?php
declare(strict_types=1);

require_once __DIR__.'/IzzyUnidadesProducto.php';

final class IzzyConciliacionSuperior
{
    public function __construct(private mysqli $db, private int $empresa)
    {
    }

    public function evidencia(int $referencia, bool $bloquear = false): array
    {
        $fichas = array_column($this->db->execute_query(
            'SELECT productos_id,nombre,estado,almacen_id,medida_id,tipo_producto_id,precio_compra,id_producto_superior
             FROM productos WHERE empresa_id=? ORDER BY productos_id'.($bloquear ? ' FOR UPDATE' : ''),
            [$this->empresa]
        )->fetch_all(MYSQLI_ASSOC), null, 'productos_id');
        if (!isset($fichas[$referencia])) throw new DomainException('El producto de referencia no pertenece a la empresa.');

        $adyacentes = [];
        foreach ($fichas as $id => $ficha) {
            $superior = (int)$ficha['id_producto_superior'];
            if (!$superior) continue;
            $adyacentes[$superior][] = $id;
            $adyacentes[$id][] = $superior;
        }
        $grupo = [];
        $visitas = [$referencia];
        while ($visitas) {
            $id = array_pop($visitas);
            if (isset($grupo[$id])) continue;
            $grupo[$id] = true;
            array_push($visitas, ...($adyacentes[$id] ?? []));
        }
        $fichas = array_intersect_key($fichas, $grupo);
        $relaciones = array_filter(array_column($fichas, 'id_producto_superior', 'productos_id'));
        if (!$relaciones) throw new DomainException('No hay relaciones salientes de esta empresa para conciliar.');
        $ids = array_keys($fichas);
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT productos_id,almacen_id,lote_id,SUM(cantidad_entrada-cantidad_salida) saldo,
                    COUNT(*) movimientos,MAX(movimientos_id) ultimo_movimiento
                FROM movimientos WHERE empresa_id=? AND productos_id IN ($marcas)
                GROUP BY productos_id,almacen_id,lote_id ORDER BY productos_id,almacen_id,lote_id";
        $saldos = [];
        foreach ($this->db->execute_query($sql, [$this->empresa,...$ids])->fetch_all(MYSQLI_ASSOC) as $fila) {
            $saldos[self::clave($fila)] = $fila + ['cantidad_lote'=>null];
        }
        $lotes = $this->db->execute_query(
            "SELECT productos_id,almacen_id,lote_id,numero_lote,fecha_vencimiento,estado,cantidad cantidad_lote
             FROM lotes WHERE empresa_id=? AND productos_id IN ($marcas) ORDER BY productos_id,almacen_id,lote_id"
                 .($bloquear ? ' FOR UPDATE' : ''), [$this->empresa,...$ids]
        )->fetch_all(MYSQLI_ASSOC);
        foreach ($lotes as $lote) {
            $clave = self::clave($lote);
            $saldos[$clave] = array_replace($saldos[$clave] ?? ['saldo'=>'0.000000','movimientos'=>0], $lote);
        }
        $externas = array_values(array_diff(array_unique(array_values($relaciones)), $ids));
        $entrantes = (bool)$this->db->execute_query(
            "SELECT 1 FROM productos WHERE empresa_id<>? AND id_producto_superior IN ($marcas) LIMIT 1",
            [$this->empresa,...$ids]
        )->fetch_row();
        ksort($saldos);
        $unidades = (new IzzyUnidadesProducto($this->db,$this->empresa))->catalogo();
        return ['empresa'=>$this->empresa,'productos'=>$fichas,'relaciones'=>$relaciones,'referencias_fuera_de_empresa'=>$externas,
            'relaciones_entrantes_de_otra_empresa'=>$entrantes,'saldos'=>$saldos,
            'unidades'=>array_intersect_key($unidades,$fichas)];
    }

    public static function firma(array $evidencia): string
    {
        return hash('sha256', json_encode($evidencia, JSON_THROW_ON_ERROR));
    }

    public function aplicar(int $referencia, array $decision): array
    {
        $firma = (string)($decision['firma'] ?? '');
        $operador = trim((string)($decision['operador'] ?? ''));
        $acta = trim((string)($decision['acta'] ?? ''));
        $tipo = $decision['tipo'] ?? '';
        if (!preg_match('/^[a-f0-9]{64}$/D',$firma) || $operador === '' || mb_strlen($operador) > 120 || $acta === ''
            || !in_array($tipo,['conversion','composicion','independientes'],true)) {
            throw new DomainException('Indica firma, operador, acta y clasificaciÃ³n explÃ­cita.');
        }

        $this->db->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $this->db->begin_transaction();
        try {
            // Serializa la conciliaciÃ³n de una empresa con otra conciliaciÃ³n y con las escrituras de stock compartidas.
            if (!$this->db->execute_query('SELECT empresa_id FROM empresa WHERE empresa_id=? FOR UPDATE',[$this->empresa])->fetch_row()) {
                throw new DomainException('La empresa no existe.');
            }
            $previa = $this->db->execute_query(
                'SELECT producto_referencia_id,decision,resultado FROM producto_superior_conciliacion WHERE empresa_id=? AND firma=?',
                [$this->empresa,$firma]
            )->fetch_assoc();
            if ($previa) {
                if ((int)$previa['producto_referencia_id'] !== $referencia
                    || json_decode($previa['decision'],true,512,JSON_THROW_ON_ERROR) != $decision) {
                    throw new DomainException('La firma ya fue utilizada para otra decisiÃ³n.');
                }
                $this->db->commit();
                return json_decode($previa['resultado'],true,512,JSON_THROW_ON_ERROR);
            }
            $evidencia = $this->evidencia($referencia,true);
            if (!hash_equals($firma,self::firma($evidencia))) throw new DomainException('La evidencia cambiÃ³. Repite el conteo y la aprobaciÃ³n.');
            if ($tipo !== 'independientes' && ($evidencia['referencias_fuera_de_empresa'] || $evidencia['relaciones_entrantes_de_otra_empresa'])) {
                throw new DomainException('Una referencia ajena o inexistente requiere clasificaciÃ³n explÃ­cita de fichas independientes.');
            }

            $productos = $evidencia['productos'];
            $costos = $decision['costos'] ?? [];
            $conteos = $decision['conteos'] ?? [];
            if (!is_array($costos) || !is_array($conteos)
                || array_diff_key($costos,$productos) || array_diff_key($productos,$costos)
                || array_diff_key($conteos,$evidencia['saldos']) || array_diff_key($evidencia['saldos'],$conteos)) {
                throw new DomainException('Confirma el costo de cada ficha y el conteo de cada almacÃ©n y lote.');
            }
            foreach ($productos as $id => $producto) {
                if (IzzyInventario::unidades($costos[$id]) !== IzzyInventario::unidades($producto['precio_compra'])) {
                    throw new DomainException('El costo de la ficha '.$id.' no coincide con la evidencia aprobada.');
                }
            }
            $canonico = (int)($decision['canonico'] ?? 0);
            $equivalencias = $tipo === 'conversion' ? $this->equivalencias($canonico,$evidencia,$decision) : [];
            $composicion = $tipo === 'composicion' ? $this->validarComposicion($evidencia) : [];
            $ajustes = [];
            foreach ($evidencia['saldos'] as $clave => $saldo) {
                $actual = IzzyInventario::unidades($saldo['saldo']);
                $contado = IzzyInventario::unidades($conteos[$clave]);
                $replica = $tipo === 'conversion' && (int)$saldo['productos_id'] !== $canonico;
                if ($contado < 0 || ($replica ? ($contado !== 0 || $actual < 0) : $contado !== $actual)
                    || ((int)$saldo['lote_id'] > 0 && ($saldo['cantidad_lote'] === null
                       || IzzyInventario::unidades($saldo['cantidad_lote']) !== $actual))) {
                    throw new DomainException('Conteo, saldo o lote no conciliable en '.$clave.'. Investiga la discrepancia antes de liberar el grupo.');
                }
                if ($replica && $actual > 0) $ajustes[$clave] = $saldo;
            }

            foreach ($evidencia['relaciones'] as $hijo => $superior) {
                $this->db->execute_query(
                    'UPDATE productos SET id_producto_superior=0 WHERE empresa_id=? AND productos_id=? AND id_producto_superior=?',
                    [$this->empresa,$hijo,$superior]
                );
                if ($this->db->affected_rows !== 1) throw new DomainException('La relaciÃ³n cambiÃ³ durante la conciliaciÃ³n.');
            }
            $movimientos = [];
            if ($tipo === 'conversion') {
                (new IzzyUnidadesProducto($this->db,$this->empresa))->guardar($canonico,$equivalencias);
                $inventario = new IzzyInventario($this->db,$this->empresa);
                foreach ($ajustes as $clave => $saldo) {
                    $movimientos[$clave] = $inventario->retirarReplicaConciliada(
                        (int)$saldo['productos_id'],(int)$saldo['almacen_id'],(int)$saldo['lote_id'],
                        IzzyInventario::unidades($saldo['saldo']),$firma,
                        IzzyInventario::decimal(IzzyInventario::unidades($costos[$saldo['productos_id']]))
                    );
                }
                foreach ($productos as $id => $producto) {
                    if ($id === $canonico) continue;
                    $this->db->execute_query('UPDATE productos SET estado=2 WHERE empresa_id=? AND productos_id=?',
                        [$this->empresa,$id]);
                }
            }
            $resultado = ['empresa'=>$this->empresa,'tipo'=>$tipo,'productos'=>array_keys($productos),
                'movimientos'=>$movimientos,'composicion_verificada'=>$composicion];
            $this->db->execute_query(
                'INSERT INTO producto_superior_conciliacion
                    (empresa_id,producto_referencia_id,firma,operador,evidencia,decision,resultado) VALUES (?,?,?,?,?,?,?)',
                [$this->empresa,$referencia,$firma,$operador,json_encode($evidencia,JSON_THROW_ON_ERROR),
                    json_encode($decision,JSON_THROW_ON_ERROR),json_encode($resultado,JSON_THROW_ON_ERROR)]
            );
            $this->db->commit();
            return $resultado;
        } catch (Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    private static function clave(array $fila): string
    {
        return $fila['productos_id'].'/'.$fila['almacen_id'].'/'.$fila['lote_id'];
    }

    private function equivalencias(int $canonico, array $evidencia, array $decision): array
    {
        $productos = $evidencia['productos'];
        $base = $productos[$canonico] ?? null;
        if (!$base || (int)$base['estado'] !== 1 || (int)$base['tipo_producto_id'] === 2) {
            throw new DomainException('La conversiÃ³n requiere un producto base activo e inventariable.');
        }
        $nuevas = IzzyUnidadesProducto::validar(json_encode($decision['equivalencias'] ?? [], JSON_THROW_ON_ERROR));
        $existentes = array_column($evidencia['unidades'][$canonico] ?? [], 'factor', 'medida_id');
        $medidas = [];
        foreach ($productos as $id => $alias) {
            if ($id === $canonico) continue;
            $medida = (int)$alias['medida_id'];
            if ($medida === (int)$base['medida_id'] || !isset($nuevas[$medida])) {
                throw new DomainException('Indica un factor para cada unidad alternativa, distinta de la unidad base.');
            }
            $medidas[$medida] = true;
            $this->validarRetiroFicha($id);
        }
        if (array_diff_key($nuevas,$medidas)) throw new DomainException('La unidad no corresponde al grupo legado.');
        foreach ($nuevas as $medida => $factor) {
            if (isset($existentes[$medida]) && IzzyInventario::unidades($existentes[$medida]) !== IzzyInventario::unidades($factor)) {
                throw new DomainException('El factor aprobado contradice una equivalencia vigente.');
            }
        }
        if (count($nuevas + $existentes) > 20) throw new DomainException('El producto admite hasta 20 equivalencias.');
        return $nuevas + $existentes;
    }

    private function validarRetiroFicha(int $id): void
    {
        $usos = $this->db->execute_query(
            "SELECT 1 FROM pos_recetas r LEFT JOIN pos_receta_insumos i ON i.receta_id=r.receta_id
             WHERE r.empresa_id=? AND r.activa=1 AND (r.productos_id=? OR i.productos_id=?)
               AND r.version=(SELECT MAX(v.version) FROM pos_recetas v WHERE v.empresa_id=r.empresa_id AND v.productos_id=r.productos_id)
             UNION ALL
             SELECT 1 FROM combos c LEFT JOIN combo_detalle d ON d.combo_id=c.combo_id AND d.version=c.version_actual
             WHERE c.activo=1 AND (c.productos_id=? OR d.productos_id=?)
             UNION ALL
             SELECT 1 FROM facturas_detalles d JOIN facturas f USING(facturas_id)
             WHERE f.empresa_id=? AND f.estado=1 AND d.productos_id=?
             UNION ALL
             SELECT 1 FROM promo_productos pp JOIN promociones p USING (promo_id)
             WHERE p.empresa_id=? AND p.estado=1 AND p.fecha_fin>=NOW() AND pp.producto_id=? LIMIT 1",
            [$this->empresa,$id,$id,$id,$id,$this->empresa,$id,$this->empresa,$id]
        )->fetch_row();
        if ($usos) throw new DomainException('La ficha '.$id.' se usa en una composiciÃ³n, promociÃ³n activa o borrador. Resuelve esa dependencia antes de archivarla.');
    }

    private function validarComposicion(array $evidencia): array
    {
        $configuraciones = [];
        foreach ($evidencia['relaciones'] as $componente => $terminado) {
            if ($componente === $terminado) throw new DomainException('Una relación circular no es una composición válida.');
            $uso = $this->db->execute_query(
                "SELECT r.modo AS modo,r.version,i.cantidad_stock AS cantidad,i.medida_stock_id AS unidad
                 FROM pos_recetas r JOIN pos_receta_insumos i ON i.receta_id=r.receta_id
                 WHERE r.empresa_id=? AND r.productos_id=? AND i.productos_id=? AND r.activa=1
                   AND i.tipo='base' AND i.cantidad_stock>0
                   AND r.version=(SELECT MAX(v.version) FROM pos_recetas v WHERE v.empresa_id=r.empresa_id AND v.productos_id=r.productos_id)
                 UNION ALL
                 SELECT 'combo',d.version,d.cantidad_por_porcion,d.unidad
                 FROM combos c JOIN combo_detalle d ON d.combo_id=c.combo_id AND d.version=c.version_actual
                 WHERE c.productos_id=? AND d.productos_id=? AND c.activo=1 AND d.cantidad_por_porcion>0",
                [$this->empresa,$terminado,$componente,$terminado,$componente]
            )->fetch_all(MYSQLI_ASSOC);
            if (!$uso) throw new DomainException('Configura y verifica la composición vigente de '.$terminado.' con el componente '.$componente.'.');
            $configuraciones[] = ['producto'=>$terminado,'componente'=>$componente,'configuracion'=>$uso];
        }
        return $configuraciones;
    }
}
