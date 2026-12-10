-- Diagnóstico de solo lectura de relaciones históricas de Producto Superior.
-- Ejecutar en una copia autorizada del esquema cliente. La clasificación indica revisión, no autoriza movimientos.
WITH relaciones AS (
    SELECT h.empresa_id, h.productos_id AS hijo_id, h.id_producto_superior AS superior_id,
           h.nombre AS hijo, s.nombre AS superior, s.empresa_id AS empresa_superior,
           h.medida_id AS medida_hijo_id, s.medida_id AS medida_superior_id,
           LOWER(TRIM(mh.nombre)) AS medida_hijo, LOWER(TRIM(ms.nombre)) AS medida_superior,
           h.precio_compra AS costo_hijo, s.precio_compra AS costo_superior,
           s.id_producto_superior AS superior_del_superior,
           (SELECT COUNT(*) FROM productos otro WHERE otro.empresa_id=h.empresa_id
              AND otro.id_producto_superior=h.id_producto_superior) AS fichas_dependientes
    FROM productos h
    LEFT JOIN productos s ON s.productos_id=h.id_producto_superior
    LEFT JOIN medida mh ON mh.medida_id=h.medida_id
    LEFT JOIN medida ms ON ms.medida_id=s.medida_id
    WHERE h.id_producto_superior>0
)
SELECT r.*,
       CASE
           WHEN superior IS NULL THEN 'Superior inexistente'
           WHEN empresa_superior<>empresa_id THEN 'Empresa distinta'
           WHEN hijo_id=superior_id OR superior_del_superior=hijo_id THEN 'Relación circular'
           WHEN superior_del_superior>0 OR fichas_dependientes>1 THEN 'Cadena o múltiples fichas'
           WHEN medida_hijo=medida_superior THEN 'Misma unidad, composición o duplicación por determinar'
           WHEN (medida_hijo IN ('ton','tons','tonelada','toneladas') AND medida_superior IN ('lb','lbs','libra','libras'))
             OR (medida_superior IN ('ton','tons','tonelada','toneladas') AND medida_hijo IN ('lb','lbs','libra','libras'))
             THEN 'Equivalencia histórica de peso por conciliar'
           ELSE 'Relación no determinada'
       END AS clasificacion
FROM relaciones r
ORDER BY empresa_id, superior_id, hijo_id;

-- El saldo se calcula por ficha, almacén y lote. No sumar saldos entre fichas vinculadas.
WITH fichas AS (
    SELECT empresa_id, productos_id FROM productos WHERE id_producto_superior>0
    UNION
    SELECT h.empresa_id, s.productos_id FROM productos h
    JOIN productos s ON s.productos_id=h.id_producto_superior AND s.empresa_id=h.empresa_id
), inventario AS (
    SELECT m.empresa_id,m.productos_id,m.almacen_id,m.lote_id,COUNT(*) AS movimientos,
           SUM(m.cantidad_entrada) AS entradas,SUM(m.cantidad_salida) AS salidas
    FROM movimientos m
    JOIN fichas f ON f.empresa_id=m.empresa_id AND f.productos_id=m.productos_id
    GROUP BY m.empresa_id,m.productos_id,m.almacen_id,m.lote_id
)
SELECT f.empresa_id,f.productos_id,p.nombre,u.nombre AS unidad,p.precio_compra AS costo_configurado,
       i.almacen_id,i.lote_id,l.numero_lote,l.fecha_vencimiento,l.estado AS estado_lote,
       COALESCE(i.movimientos,0) AS movimientos,
       COALESCE(i.entradas,0) AS entradas,COALESCE(i.salidas,0) AS salidas,
       COALESCE(i.entradas-i.salidas,0) AS saldo_segun_movimientos
FROM fichas f
JOIN productos p ON p.empresa_id=f.empresa_id AND p.productos_id=f.productos_id
LEFT JOIN medida u ON u.medida_id=p.medida_id
LEFT JOIN inventario i ON i.empresa_id=f.empresa_id AND i.productos_id=f.productos_id
LEFT JOIN lotes l ON l.empresa_id=i.empresa_id AND l.productos_id=i.productos_id
                 AND l.almacen_id=i.almacen_id AND l.lote_id=i.lote_id
ORDER BY f.empresa_id,f.productos_id,i.almacen_id,i.lote_id;
