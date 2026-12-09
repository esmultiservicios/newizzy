<?php
declare(strict_types=1);

/** Consultas de facturación de servicios, siempre sobre la conexión central. */
final class IzzyApiServiceBilling
{
    private string $invoices;

    public function __construct(
        private mysqli $db,
        private array $account,
        private string $product
    ) {
        $groups = [];
        foreach ($account['productos'] as $id => $service) {
            $groups[$service][] = $id;
        }
        // Los IDs enteros y los nombres de servicio se validan en ApiServiceBillingConfig.
        $cases = '';
        foreach ($groups as $service => $ids) {
            $cases .= ' WHEN fd.productos_id IN ('.implode(',', $ids).") THEN '$service'";
        }
        $classification = $cases === '' ? "'sin_atribuir'" : "CASE$cases ELSE 'sin_atribuir' END";
        $this->invoices = "
            WITH facturas_cuenta AS (
                SELECT f.facturas_id AS id, f.fecha, f.empresa_id, f.clientes_id,
                       f.number AS correlativo, f.tipo_factura, f.estado, sf.documento_id,
                       CASE WHEN f.number > 0 THEN CONCAT(
                           IF(sf.documento_id = 4, 'PROFORMA-', ''), sf.prefijo,
                           LPAD(f.number, GREATEST(CHAR_LENGTH(f.number), sf.relleno), '0')
                       ) END AS numero,
                       CAST(f.importe AS DECIMAL(18,2)) AS total,
                       (SELECT IF(MIN($classification) = MAX($classification),
                                  MIN($classification), 'sin_atribuir')
                          FROM facturas_detalles fd WHERE fd.facturas_id = f.facturas_id) AS servicio
                FROM facturas f
                LEFT JOIN secuencia_facturacion sf ON sf.secuencia_facturacion_id = f.secuencia_facturacion_id
                                                  AND sf.empresa_id = f.empresa_id
                WHERE f.clientes_id = ? AND f.empresa_id = ?
                  AND (f.estado IN (2,3,4) OR (f.estado = 1 AND sf.documento_id = 4))
            )";
    }

    public static function linked(mysqli $db, int $tenant, array $account): bool
    {
        return (bool)self::query($db,
            'SELECT 1 FROM server_customers sc JOIN clientes c ON c.clientes_id = sc.clientes_id
             JOIN empresa e ON e.empresa_id = ?
             WHERE sc.server_customers_id = ? AND sc.estado = 1 AND c.clientes_id = ?',
            [$account['empresa_id'], $tenant, $account['clientes_id']]
        )->fetch_row();
    }

    public function status(): array
    {
        $customer = $this->account['clientes_id'];
        $issuer = $this->account['empresa_id'];
        $date = "(CASE WHEN cc.fecha = LAST_DAY(cc.fecha)
                        AND DATE(cc.fecha_registro) = cc.fecha
                        AND TIME(cc.fecha_registro) >= '23:00:00'
                      THEN DATE_ADD(cc.fecha, INTERVAL 1 DAY) ELSE cc.fecha END)";
        // Mismo periodo de corte de loginModel. Se restringe a la cuenta y al emisor autorizados.
        $row = self::query($this->db, $this->invoices."
            SELECT CURDATE() AS fecha_evaluacion,
                EXISTS(SELECT 1 FROM facturas_cuenta WHERE servicio IS NULL OR servicio = 'sin_atribuir') AS incompleto,
                EXISTS(SELECT 1 FROM cobrar_clientes cc
                       LEFT JOIN facturas_cuenta f ON f.id = cc.facturas_id
                       WHERE cc.clientes_id = ? AND cc.empresa_id = ? AND cc.estado = 1
                         AND (f.servicio IS NULL OR f.servicio = 'sin_atribuir')) AS pendientes_sin_atribuir,
                COUNT(CASE WHEN f.servicio = ? THEN 1 END) AS vencidos_confirmados
            FROM cobrar_clientes cc
            LEFT JOIN facturas_cuenta f ON f.id = cc.facturas_id
            WHERE cc.clientes_id = ? AND cc.empresa_id = ? AND cc.estado = 1
              AND ($date < DATE_FORMAT(CURDATE(), '%Y-%m-01')
                    OR (DAY(CURDATE()) >= 16 AND YEAR($date) = YEAR(CURDATE())
                        AND MONTH($date) = MONTH(CURDATE())))",
            [$customer, $issuer, $customer, $issuer, $this->product, $customer, $issuer]
        )->fetch_assoc();
        $unknown = (int)$row['pendientes_sin_atribuir'] > 0
            || !in_array($this->product, $this->account['productos'], true);
        return [
            'producto' => $this->product,
            'estado' => $unknown ? 'facturacion_no_atribuible'
                : ((int)$row['vencidos_confirmados'] > 0 ? 'mora_confirmada' : 'al_dia'),
            'fecha_evaluacion' => $row['fecha_evaluacion'],
            'listado_completo' => !$unknown && !(int)$row['incompleto'],
        ];
    }

    public function invoices(int $page, int $size): array
    {
        $limit = $size + 1;
        $offset = ($page - 1) * $size;
        $result = $this->selectInvoices(" ORDER BY f.fecha DESC, f.id DESC LIMIT $limit OFFSET $offset");
        $rows = $result->fetch_all(MYSQLI_ASSOC);
        return [
            'facturas' => array_map($this->formatInvoice(...), array_slice($rows, 0, $size)),
            'pagina' => $page,
            'limite' => $size,
            'hay_mas' => count($rows) > $size,
        ];
    }

    public function invoice(int $id): array
    {
        $row = $this->selectInvoices(' AND f.id = ? LIMIT 1', [$id])->fetch_assoc();
        if (!$row) {
            throw new OutOfBoundsException('factura_no_encontrada');
        }
        return $this->formatInvoice($row);
    }

    public function detail(int $id): array
    {
        $invoice = $this->invoice($id);
        $invoice['lineas'] = self::query($this->db,
            'SELECT p.nombre AS concepto, fd.cantidad, fd.medida, CAST(fd.precio AS DECIMAL(18,4)) AS precio,
                    CAST(fd.descuento AS DECIMAL(18,4)) AS descuento,
                    CAST(fd.isv_valor AS DECIMAL(18,4)) AS isv,
                    CAST(fd.isv_valor1 AS DECIMAL(18,4)) AS isv_especial
             FROM facturas_detalles fd LEFT JOIN productos p ON p.productos_id = fd.productos_id AND p.empresa_id = ?
             WHERE fd.facturas_id = ? ORDER BY fd.facturas_detalle_id',
            [$this->account['empresa_id'], $id]
        )->fetch_all(MYSQLI_ASSOC);
        $invoice['abonos'] = self::query($this->db,
            'SELECT fecha, CAST(importe AS DECIMAL(18,2)) AS importe
             FROM pagos WHERE facturas_id = ? AND empresa_id = ? AND estado = 1 ORDER BY fecha, pagos_id',
            [$id, $this->account['empresa_id']]
        )->fetch_all(MYSQLI_ASSOC);
        return $invoice;
    }

    private function selectInvoices(string $suffix, array $extra = []): mysqli_result
    {
        return self::query($this->db, $this->invoices."
            SELECT f.*, CASE
                       WHEN EXISTS(SELECT 1 FROM cobrar_clientes cc WHERE cc.facturas_id = f.id
                            AND cc.clientes_id = f.clientes_id AND cc.empresa_id = f.empresa_id AND cc.estado = 1)
                       THEN (SELECT CAST(SUM(cc.saldo) AS DECIMAL(18,2)) FROM cobrar_clientes cc
                             WHERE cc.facturas_id = f.id AND cc.clientes_id = f.clientes_id
                               AND cc.empresa_id = f.empresa_id AND cc.estado = 1)
                       WHEN f.estado IN (2,4) OR EXISTS(SELECT 1 FROM cobrar_clientes cc
                            WHERE cc.facturas_id = f.id AND cc.clientes_id = f.clientes_id
                              AND cc.empresa_id = f.empresa_id AND cc.estado = 2)
                       THEN CAST(0 AS DECIMAL(18,2)) ELSE NULL END AS saldo,
                       (SELECT CAST(COALESCE(SUM(pg.importe),0) AS DECIMAL(18,2)) FROM pagos pg
                        WHERE pg.facturas_id = f.id AND pg.empresa_id = f.empresa_id AND pg.estado = 1) AS total_abonado
            FROM facturas_cuenta f WHERE f.servicio = ?".$suffix,
            [$this->account['clientes_id'], $this->account['empresa_id'], $this->product, ...$extra]
        );
    }

    private function formatInvoice(array $row): array
    {
        $eligible = in_array((int)$row['estado'], [2,3], true)
            && (int)$row['correlativo'] > 0 && $row['documento_id'] !== null && (int)$row['documento_id'] !== 4;
        return [
            'id' => (int)$row['id'],
            'numero' => $row['numero'],
            'fecha' => $row['fecha'],
            'estado_factura' => (int)$row['estado'],
            'tipo_factura' => (int)$row['tipo_factura'],
            'documento_id' => $row['documento_id'] === null ? null : (int)$row['documento_id'],
            'total' => $row['total'],
            'saldo' => $row['saldo'],
            'total_abonado' => $row['total_abonado'],
            'pdf_disponible' => $eligible && $this->hasPdf((int)$row['id']),
        ];
    }

    private function hasPdf(int $id): bool
    {
        $file = $this->openPdf($id);
        if ($file === null) {
            return false;
        }
        fclose($file['stream']);
        return true;
    }

    public function openPdf(int $id): ?array
    {
        $path = $this->pdfPath($id);
        $stream = $path === null ? false : @fopen($path, 'rb');
        if (!$stream) {
            return null;
        }
        $size = fstat($stream)['size'] ?? 0;
        if ($size < 5 || $size > 25 * 1024 * 1024 || fread($stream, 5) !== '%PDF-' || !rewind($stream)) {
            fclose($stream);
            return null;
        }
        return ['stream' => $stream, 'size' => $size];
    }

    private function pdfPath(int $id): ?string
    {
        $root = izzyEnv('IZZY_SERVICE_BILLING_PDF_DIR', '');
        $root = $root !== '' ? realpath($root) : false;
        if ($root === false || !is_dir($root)) {
            return null;
        }
        $normalize = static function (string $path): string {
            $path = str_replace('\\', '/', $path);
            return PHP_OS_FAMILY === 'Windows' ? strtolower($path) : $path;
        };
        $root = rtrim($normalize($root), '/');
        $public = rtrim($normalize((string)realpath(dirname(__DIR__, 2))), '/');
        $docroot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if ($root === $public || str_starts_with($root, $public.'/')
            || ($docroot !== false && $docroot !== ''
                && str_starts_with($root.'/', rtrim($normalize($docroot), '/').'/'))) {
            throw new RuntimeException('El directorio PDF debe ser privado.');
        }
        $expected = $root.'/'.$this->account['empresa_id'].'/'.$this->account['clientes_id'].'/'.$this->product.'/'.$id.'.pdf';
        $path = realpath($expected);
        if ($path === false || $normalize($path) !== $expected || !is_file($path) || !is_readable($path)) {
            return null;
        }
        return $path;
    }

    private static function query(mysqli $db, string $sql, array $params): mysqli_result
    {
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('No se pudo preparar la lectura de facturación.');
        }
        try {
            if (!$stmt->execute($params) || !($result = $stmt->get_result())) {
                throw new RuntimeException('No se pudo completar la lectura de facturación.');
            }
            return $result;
        } finally {
            $stmt->close();
        }
    }
}
