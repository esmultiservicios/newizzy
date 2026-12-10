-- ============================================================================
-- IZZY | DB_Cambios.sql
-- Actualización acumulativa e idempotente
-- Generado a partir del histórico DB_Cambios.txt del repositorio y ampliado
-- con Nota de Crédito (aplicaciones + devolución de inventario).
--
-- OBJETIVO
--   - Tabla existente      => no se recrea.
--   - Columna existente    => no se vuelve a agregar.
--   - Índice existente     => no se duplica.
--   - Dato existente       => no se inserta nuevamente.
--   - FK existente         => no se duplica.
--   - Puede ejecutarse nuevamente con seguridad razonable.
--
-- IMPORTANTE
--   - NO crea ni activa una autorización SAR.
--   - Nota de Crédito requiere documento_id = 2 ACTIVO y su secuencia SAR.
--   - Las secciones DB_MAIN solo hacen cambios si la tabla objetivo existe
--     en la base donde se está ejecutando.
-- ============================================================================

SET NAMES utf8mb4;
SET @IZZY_DB := DATABASE();

-- ============================================================================
-- HELPERS TEMPORALES
-- ============================================================================

DROP PROCEDURE IF EXISTS izzy_add_column;
DROP PROCEDURE IF EXISTS izzy_add_index;
DROP PROCEDURE IF EXISTS izzy_add_fk;
DROP PROCEDURE IF EXISTS izzy_drop_column;
DROP PROCEDURE IF EXISTS izzy_change_engine;
DROP PROCEDURE IF EXISTS izzy_exec_if_table;

DELIMITER $$

CREATE PROCEDURE izzy_add_column(
    IN p_table VARCHAR(64),
    IN p_column VARCHAR(64),
    IN p_definition TEXT
)
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table
          AND COLUMN_NAME = p_column
    ) THEN
        SET @izzy_sql = CONCAT(
            'ALTER TABLE `', REPLACE(p_table,'`','``'),
            '` ADD COLUMN `', REPLACE(p_column,'`','``'),
            '` ', p_definition
        );
        PREPARE izzy_stmt FROM @izzy_sql;
        EXECUTE izzy_stmt;
        DEALLOCATE PREPARE izzy_stmt;
    END IF;
END$$

CREATE PROCEDURE izzy_add_index(
    IN p_table VARCHAR(64),
    IN p_index VARCHAR(64),
    IN p_definition TEXT
)
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table
          AND INDEX_NAME = p_index
    ) THEN
        SET @izzy_sql = CONCAT(
            'ALTER TABLE `', REPLACE(p_table,'`','``'),
            '` ADD ', p_definition
        );
        PREPARE izzy_stmt FROM @izzy_sql;
        EXECUTE izzy_stmt;
        DEALLOCATE PREPARE izzy_stmt;
    END IF;
END$$

CREATE PROCEDURE izzy_add_fk(
    IN p_table VARCHAR(64),
    IN p_constraint VARCHAR(64),
    IN p_definition TEXT
)
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table
    ) AND NOT EXISTS (
        SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table
          AND CONSTRAINT_NAME = p_constraint
    ) THEN
        SET @izzy_sql = CONCAT(
            'ALTER TABLE `', REPLACE(p_table,'`','``'),
            '` ADD CONSTRAINT `', REPLACE(p_constraint,'`','``'),
            '` ', p_definition
        );
        PREPARE izzy_stmt FROM @izzy_sql;
        EXECUTE izzy_stmt;
        DEALLOCATE PREPARE izzy_stmt;
    END IF;
END$$

CREATE PROCEDURE izzy_drop_column(
    IN p_table VARCHAR(64),
    IN p_column VARCHAR(64)
)
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table
          AND COLUMN_NAME = p_column
    ) THEN
        SET @izzy_sql = CONCAT(
            'ALTER TABLE `', REPLACE(p_table,'`','``'),
            '` DROP COLUMN `', REPLACE(p_column,'`','``'), '`'
        );
        PREPARE izzy_stmt FROM @izzy_sql;
        EXECUTE izzy_stmt;
        DEALLOCATE PREPARE izzy_stmt;
    END IF;
END$$

CREATE PROCEDURE izzy_change_engine(
    IN p_table VARCHAR(64),
    IN p_engine VARCHAR(32)
)
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = p_table
          AND ENGINE <> p_engine
    ) THEN
        SET @izzy_sql = CONCAT(
            'ALTER TABLE `', REPLACE(p_table,'`','``'),
            '` ENGINE=', p_engine
        );
        PREPARE izzy_stmt FROM @izzy_sql;
        EXECUTE izzy_stmt;
        DEALLOCATE PREPARE izzy_stmt;
    END IF;
END$$

CREATE PROCEDURE izzy_exec_if_table(
    IN p_table VARCHAR(64),
    IN p_sql LONGTEXT
)
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = p_table
    ) THEN
        SET @izzy_sql = p_sql;
        PREPARE izzy_stmt FROM @izzy_sql;
        EXECUTE izzy_stmt;
        DEALLOCATE PREPARE izzy_stmt;
    END IF;
END$$

DELIMITER ;

-- ============================================================================
-- 2026-09-11 | CHEQUES
-- ============================================================================

CALL izzy_add_column('cheque','numero_cheque',"VARCHAR(30) COLLATE utf8mb4_spanish_ci NULL AFTER `cheque_id`");
CALL izzy_add_column('cheque','tipo_pago_id',"INT NOT NULL DEFAULT 4 AFTER `empresa_id`");
CALL izzy_add_column('cheque','egresos_id',"INT NULL AFTER `tipo_pago_id`");
CALL izzy_add_column('cheque','categoria_gastos_id',"INT NULL AFTER `egresos_id`");
CALL izzy_add_column('cheque','movimientos_cuentas_id',"INT NULL AFTER `categoria_gastos_id`");
CALL izzy_add_column('cheque','movimiento_reintegro_id',"INT NULL AFTER `movimientos_cuentas_id`");
CALL izzy_add_column('cheque','estado',"TINYINT NOT NULL DEFAULT 1 COMMENT '1 Activo / 0 Anulado' AFTER `observacion`");
CALL izzy_add_column('cheque','fecha_anulacion',"DATETIME NULL AFTER `fecha_registro`");
CALL izzy_add_column('cheque','colaboradores_anula_id',"INT NULL AFTER `fecha_anulacion`");
CALL izzy_add_column('cheque','motivo_anulacion',"VARCHAR(255) COLLATE utf8mb4_spanish_ci NULL AFTER `colaboradores_anula_id`");

CALL izzy_exec_if_table('cheque',
    "UPDATE `cheque` SET `estado`=1 WHERE `estado` IS NULL"
);

CALL izzy_add_index('cheque','idx_cheque_empresa_fecha',"INDEX `idx_cheque_empresa_fecha` (`empresa_id`,`fecha`)");
CALL izzy_add_index('cheque','idx_cheque_cuenta',"INDEX `idx_cheque_cuenta` (`cuentas_id`)");
CALL izzy_add_index('cheque','idx_cheque_proveedor',"INDEX `idx_cheque_proveedor` (`proveedores_id`)");
CALL izzy_add_index('cheque','idx_cheque_categoria',"INDEX `idx_cheque_categoria` (`categoria_gastos_id`)");
CALL izzy_add_index('cheque','idx_cheque_egreso',"INDEX `idx_cheque_egreso` (`egresos_id`)");
CALL izzy_add_index('cheque','idx_cheque_estado',"INDEX `idx_cheque_estado` (`estado`)");
CALL izzy_add_index('cheque','ux_cheque_empresa_numero',"UNIQUE INDEX `ux_cheque_empresa_numero` (`empresa_id`,`numero_cheque`)");

INSERT INTO `tipo_pago` (`tipo_pago_id`,`tipo_cuenta_id`,`nombre`,`cuentas_id`,`estado`,`fecha_registro`)
SELECT 4,4,'Cheque',0,1,NOW()
WHERE EXISTS (
    SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tipo_pago'
)
AND NOT EXISTS (SELECT 1 FROM `tipo_pago` WHERE `tipo_pago_id`=4);

CALL izzy_exec_if_table('tipo_pago',
    "UPDATE `tipo_pago` SET `nombre`='Cheque', `estado`=1 WHERE `tipo_pago_id`=4"
);

-- ============================================================================
-- 2026-09-04 + 2026-10 | NOTA DE CRÉDITO
-- ============================================================================

CREATE TABLE IF NOT EXISTS `notas_credito` (
  `nota_credito_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `empresa_id` int NOT NULL,
  `facturas_id` int NOT NULL,
  `clientes_id` int NOT NULL,
  `secuencia_facturacion_id` int NOT NULL,
  `documento_id` int NOT NULL DEFAULT 2,
  `number` int NOT NULL,
  `prefijo` varchar(30) NOT NULL DEFAULT '',
  `relleno` int NOT NULL DEFAULT 0,
  `numero_completo` varchar(80) NOT NULL,
  `fecha` date NOT NULL,
  `motivo` varchar(500) NOT NULL,
  `base_acreditada` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `isv15_acreditado` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `isv18_acreditado` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `total_acreditado` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `importe_factura_original` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `total_acreditado_anterior` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `cxc_aplicada` tinyint(1) NOT NULL DEFAULT 0,
  `cxc_saldo_antes` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `cxc_saldo_despues` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `credito_favor` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `secuencia_actualizada` tinyint(1) NOT NULL DEFAULT 0,
  `estado` tinyint NOT NULL DEFAULT 1 COMMENT '1=Emitida, 2=Anulada',
  `colaboradores_id` int NOT NULL,
  `usuario` int NOT NULL,
  `origen` varchar(30) NOT NULL DEFAULT 'escritorio',
  `fecha_registro` datetime NOT NULL,
  PRIMARY KEY (`nota_credito_id`),
  UNIQUE KEY `uq_nc_numero_fiscal` (`empresa_id`,`secuencia_facturacion_id`,`number`),
  KEY `idx_nc_factura` (`empresa_id`,`facturas_id`,`estado`),
  KEY `idx_nc_cliente` (`empresa_id`,`clientes_id`),
  KEY `idx_nc_fecha` (`empresa_id`,`fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `notas_credito_detalle` (
  `nota_credito_detalle_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nota_credito_id` bigint unsigned NOT NULL,
  `facturas_detalle_id` int NOT NULL,
  `productos_id` int NOT NULL,
  `producto` varchar(255) NOT NULL,
  `cantidad_original` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `precio_original` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `descuento_original` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `base_original` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `isv15_original` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `isv18_original` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `base_acreditada` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `isv15_acreditado` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `isv18_acreditado` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `total_acreditado` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `fecha_registro` datetime NOT NULL,
  PRIMARY KEY (`nota_credito_detalle_id`),
  KEY `idx_ncd_nota` (`nota_credito_id`),
  KEY `idx_ncd_factura_detalle` (`facturas_detalle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_fk(
    'notas_credito_detalle',
    'fk_ncd_nota',
    'FOREIGN KEY (`nota_credito_id`) REFERENCES `notas_credito` (`nota_credito_id`) ON DELETE RESTRICT ON UPDATE CASCADE'
);

CREATE TABLE IF NOT EXISTS `notas_credito_aplicaciones` (
  `nota_credito_aplicacion_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nota_credito_id` bigint unsigned NOT NULL,
  `empresa_id` int NOT NULL,
  `clientes_id` int NOT NULL,
  `facturas_id_destino` int NOT NULL,
  `cobrar_clientes_id` int NOT NULL,
  `importe` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `saldo_antes` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `saldo_despues` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `estado` tinyint NOT NULL DEFAULT 0 COMMENT '0=Pendiente, 1=Aplicada, 2=Requiere revisión',
  `usuario` int NOT NULL,
  `fecha_registro` datetime NOT NULL,
  PRIMARY KEY (`nota_credito_aplicacion_id`),
  UNIQUE KEY `uq_nc_aplicacion_factura` (`nota_credito_id`,`facturas_id_destino`),
  KEY `idx_nc_aplicacion_cliente` (`empresa_id`,`clientes_id`,`estado`),
  KEY `idx_nc_aplicacion_destino` (`empresa_id`,`facturas_id_destino`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `notas_credito_inventario` (
  `nota_credito_inventario_id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `nota_credito_id` bigint unsigned NOT NULL,
  `nota_credito_detalle_id` bigint unsigned NOT NULL DEFAULT 0,
  `movimiento_origen_id` int NOT NULL,
  `movimiento_devolucion_id` int NOT NULL DEFAULT 0,
  `empresa_id` int NOT NULL,
  `clientes_id` int NOT NULL,
  `productos_id` int NOT NULL,
  `almacen_id` int NOT NULL,
  `lote_id` int NOT NULL DEFAULT 0,
  `cantidad_devuelta` decimal(14,4) NOT NULL DEFAULT '0.0000',
  `estado` tinyint NOT NULL DEFAULT 0 COMMENT '0=Pendiente, 1=Aplicada',
  `fecha_registro` datetime NOT NULL,
  PRIMARY KEY (`nota_credito_inventario_id`),
  UNIQUE KEY `uq_nc_inventario_mov` (`nota_credito_id`,`movimiento_origen_id`),
  KEY `idx_nc_inv_origen` (`movimiento_origen_id`,`estado`),
  KEY `idx_nc_inv_factura` (`empresa_id`,`nota_credito_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ============================================================================
-- 2026-08-23 | RESTAURANTE / PANTALLA COCINA (DB_MAIN)
-- Las cinco tablas de vinculación e historial se instalan en DB_MAIN.
-- ============================================================================

-- IZZY BLOQUE INICIO central-cocina
CREATE TABLE IF NOT EXISTS `restaurante_configuracion_historial` (
    `historial_id` BIGINT NOT NULL AUTO_INCREMENT,
    `server_customers_id` INT NOT NULL DEFAULT 0,
    `empresa_id` INT NOT NULL,
    `users_id` INT NOT NULL DEFAULT 0,
    `colaborador_id` INT NOT NULL DEFAULT 0,
    `categoria` VARCHAR(40) NOT NULL DEFAULT 'general',
    `resumen` VARCHAR(255) NOT NULL DEFAULT '',
    `cambios_json` LONGTEXT NULL,
    `fecha_registro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`historial_id`),
    KEY `idx_rest_cfg_hist_empresa` (`server_customers_id`,`empresa_id`,`fecha_registro`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `restaurante_pantalla_accesos` (
    `acceso_id` BIGINT NOT NULL AUTO_INCREMENT,
    `server_customers_id` INT NOT NULL,
    `empresa_id` INT NOT NULL,
    `tipo` VARCHAR(20) NOT NULL DEFAULT 'cocina',
    `token_hash` CHAR(64) NOT NULL,
    `token_cifrado` TEXT NOT NULL,
    `activo` TINYINT(1) NOT NULL DEFAULT 0,
    `fecha_registro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `fecha_actualizacion` DATETIME NULL DEFAULT NULL,
    `fecha_regeneracion` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`acceso_id`),
    UNIQUE KEY `uq_rest_pantalla_empresa_tipo` (`server_customers_id`,`empresa_id`,`tipo`),
    UNIQUE KEY `uq_rest_pantalla_token_hash` (`token_hash`),
    KEY `idx_rest_pantalla_resolver` (`token_hash`,`tipo`,`activo`),
    KEY `idx_rest_pantalla_cliente` (`server_customers_id`,`empresa_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `restaurante_pantalla_pruebas` (
    `prueba_id` BIGINT NOT NULL AUTO_INCREMENT,
    `acceso_id` BIGINT NOT NULL,
    `dispositivo_id` BIGINT NULL,
    `mensaje` VARCHAR(160) NOT NULL DEFAULT 'Prueba de conexión IZZY',
    `fecha_registro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `fecha_expira` DATETIME NOT NULL,
    PRIMARY KEY (`prueba_id`),
    KEY `idx_rest_pantalla_prueba` (`acceso_id`,`fecha_expira`),
    KEY `idx_rest_pantalla_prueba_dispositivo` (`acceso_id`,`dispositivo_id`,`fecha_expira`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `restaurante_pantalla_dispositivos` (
    `dispositivo_id` BIGINT NOT NULL AUTO_INCREMENT,
    `acceso_id` BIGINT NOT NULL,
    `dispositivo_hash` CHAR(64) NOT NULL,
    `nombre` VARCHAR(100) NOT NULL,
    `activo` TINYINT(1) NOT NULL DEFAULT 1,
    `oculto_vista` TINYINT(1) NOT NULL DEFAULT 0,
    `fecha_vinculacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `ultima_conexion` DATETIME NULL,
    `fecha_actualizacion` DATETIME NULL,
    `fecha_desvinculacion` DATETIME NULL,
    PRIMARY KEY (`dispositivo_id`),
    UNIQUE KEY `uq_rest_pantalla_dispositivo` (`acceso_id`,`dispositivo_hash`),
    KEY `idx_rest_pantalla_disp_acceso` (`acceso_id`,`activo`),
    KEY `idx_rest_pantalla_disp_ultima` (`ultima_conexion`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `restaurante_pantalla_vinculos` (
    `vinculo_id` BIGINT NOT NULL AUTO_INCREMENT,
    `codigo` CHAR(6) NOT NULL,
    `dispositivo_hash` CHAR(64) NOT NULL,
    `acceso_id` BIGINT NULL,
    `estado` VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    `fecha_expira` DATETIME NOT NULL,
    `fecha_registro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `fecha_vinculacion` DATETIME NULL,
    `fecha_consumo` DATETIME NULL,
    PRIMARY KEY (`vinculo_id`),
    UNIQUE KEY `uq_rest_pantalla_vinculo_codigo` (`codigo`),
    KEY `idx_rest_pantalla_vinculo_disp` (`dispositivo_hash`,`estado`),
    KEY `idx_rest_pantalla_vinculo_acceso` (`acceso_id`,`estado`),
    KEY `idx_rest_pantalla_vinculo_expira` (`fecha_expira`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SET @izzy_cocina_sql = IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='restaurante_pantalla_dispositivos' AND COLUMN_NAME='oculto_vista'
), 'SELECT 1', 'ALTER TABLE restaurante_pantalla_dispositivos ADD COLUMN oculto_vista TINYINT(1) NOT NULL DEFAULT 0 AFTER activo');
PREPARE izzy_cocina_stmt FROM @izzy_cocina_sql;
EXECUTE izzy_cocina_stmt;
DEALLOCATE PREPARE izzy_cocina_stmt;

SET @izzy_cocina_sql = IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='restaurante_pantalla_pruebas' AND COLUMN_NAME='dispositivo_id'
), 'SELECT 1', 'ALTER TABLE restaurante_pantalla_pruebas ADD COLUMN dispositivo_id BIGINT NULL AFTER acceso_id');
PREPARE izzy_cocina_stmt FROM @izzy_cocina_sql;
EXECUTE izzy_cocina_stmt;
DEALLOCATE PREPARE izzy_cocina_stmt;

SET @izzy_cocina_sql = IF(EXISTS (
    SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='restaurante_pantalla_pruebas' AND INDEX_NAME='idx_rest_pantalla_prueba_dispositivo'
), 'SELECT 1', 'ALTER TABLE restaurante_pantalla_pruebas ADD KEY idx_rest_pantalla_prueba_dispositivo(acceso_id,dispositivo_id,fecha_expira)');
PREPARE izzy_cocina_stmt FROM @izzy_cocina_sql;
EXECUTE izzy_cocina_stmt;
DEALLOCATE PREPARE izzy_cocina_stmt;
-- IZZY BLOQUE FIN central-cocina

-- ============================================================================
-- 2026-08-21 | FACTURACIÓN RECURRENTE
-- ============================================================================

-- 2026-10-11 | FACTURAS: AMPLIAR CAMPO DE NOTAS / COMENTARIO
-- La marca de trazabilidad [IZZY-REC:id:fecha] se agrega a las notas
-- existentes; evitar truncamiento al emitir facturas recurrentes.
-- Solo modifica una columna existente que aún no sea TEXT o superior.
-- No crea tablas ni altera datos de facturas existentes.
DELIMITER $$
DROP PROCEDURE IF EXISTS izzy_ampliar_notas_facturas$$
CREATE PROCEDURE izzy_ampliar_notas_facturas()
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'facturas'
          AND COLUMN_NAME = 'notas'
          AND DATA_TYPE IN ('char', 'varchar', 'tinytext')
    ) THEN
        ALTER TABLE `facturas` MODIFY COLUMN `notas` TEXT NULL;
    END IF;
END$$
DELIMITER ;
CALL izzy_ampliar_notas_facturas();
DROP PROCEDURE IF EXISTS izzy_ampliar_notas_facturas;


CALL izzy_exec_if_table(
    'config',
    "UPDATE `config`
     SET `accion`='Convertir Proforma Pagada a Factura', `activar`=1
     WHERE `config_id`=7"
);

CREATE TABLE IF NOT EXISTS `facturas_recurrentes` (
  `rec_id` INT NOT NULL AUTO_INCREMENT,
  `empresa_id` INT NOT NULL,
  `clientes_id` INT NOT NULL,
  `colaboradores_id` INT NOT NULL,
  `tipo_documento` TINYINT NOT NULL COMMENT '0=Normal, 1=Proforma',
  `tipo_factura` TINYINT NOT NULL DEFAULT 2 COMMENT 'Siempre 2=Credito',
  `notas` VARCHAR(255) NOT NULL DEFAULT '',
  `fecha_dolar` DATE NOT NULL,
  `exoneracion_orden` VARCHAR(100) DEFAULT NULL,
  `exoneracion_constancia` VARCHAR(100) DEFAULT NULL,
  `exoneracion_sag` VARCHAR(100) DEFAULT NULL,
  `exoneracion_orden_interno` VARCHAR(100) DEFAULT NULL,
  `periodicidad` ENUM('once','daily','weekly','monthly') NOT NULL DEFAULT 'monthly',
  `dia_mes` TINYINT DEFAULT NULL COMMENT 'Día original para recurrencia mensual',
  `start_at` DATETIME NOT NULL,
  `next_run_at` DATETIME NOT NULL,
  `until_at` DATE DEFAULT NULL,
  `estado` TINYINT NOT NULL DEFAULT 1 COMMENT '1=Activa, 2=Cancelada, 3=Finalizada',
  `enviar_correo` TINYINT NOT NULL DEFAULT 1 COMMENT '1=Enviar al cliente, 2=No enviar',
  `ultimo_facturas_id` INT DEFAULT NULL,
  `last_run_at` DATETIME DEFAULT NULL,
  `ultimo_error` TEXT DEFAULT NULL,
  `usuario_crea` INT NOT NULL,
  `fecha_crea` DATETIME NOT NULL,
  PRIMARY KEY (`rec_id`),
  KEY `idx_recurrente_pendiente` (`estado`,`next_run_at`),
  KEY `idx_recurrente_empresa` (`empresa_id`,`rec_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_column('facturas_recurrentes','dia_mes','TINYINT DEFAULT NULL AFTER `periodicidad`');
CALL izzy_add_column('facturas_recurrentes','enviar_correo','TINYINT NOT NULL DEFAULT 1 AFTER `estado`');
CALL izzy_add_column('facturas_recurrentes','ultimo_facturas_id','INT DEFAULT NULL AFTER `enviar_correo`');
CALL izzy_add_column('facturas_recurrentes','last_run_at','DATETIME DEFAULT NULL AFTER `ultimo_facturas_id`');
CALL izzy_add_column('facturas_recurrentes','ultimo_error','TEXT DEFAULT NULL AFTER `last_run_at`');

CREATE TABLE IF NOT EXISTS `facturas_recurrentes_detalle` (
  `rec_detalle_id` INT NOT NULL AUTO_INCREMENT,
  `rec_id` INT NOT NULL,
  `productos_id` INT NOT NULL,
  `producto` VARCHAR(255) NOT NULL,
  `cantidad` DECIMAL(12,2) NOT NULL,
  `precio` DECIMAL(12,4) NOT NULL,
  `descuento` DECIMAL(12,4) NOT NULL DEFAULT 0,
  `isv_valor` DECIMAL(12,4) NOT NULL DEFAULT 0,
  `isv_valor1` DECIMAL(12,4) NOT NULL DEFAULT 0,
  `medida` VARCHAR(50) DEFAULT NULL,
  `almacen_id` INT DEFAULT NULL,
  `precio_real` DECIMAL(12,4) NOT NULL DEFAULT 0,
  `referencia_producto` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`rec_detalle_id`),
  KEY `idx_rec_detalle` (`rec_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_column('facturas_recurrentes_detalle','isv_valor1','DECIMAL(12,4) NOT NULL DEFAULT 0 AFTER `isv_valor`');
CALL izzy_add_column('facturas_recurrentes_detalle','precio_real','DECIMAL(12,4) NOT NULL DEFAULT 0 AFTER `almacen_id`');
CALL izzy_add_column('facturas_recurrentes_detalle','referencia_producto','VARCHAR(255) DEFAULT NULL AFTER `precio_real`');

CALL izzy_add_fk(
    'facturas_recurrentes_detalle',
    'fk_recurrente_detalle',
    'FOREIGN KEY (`rec_id`) REFERENCES `facturas_recurrentes` (`rec_id`) ON DELETE CASCADE'
);

CREATE TABLE IF NOT EXISTS `facturas_recurrentes_ejecuciones` (
  `ejecucion_id` BIGINT NOT NULL AUTO_INCREMENT,
  `rec_id` INT NOT NULL,
  `empresa_id` INT NOT NULL,
  `scheduled_at` DATETIME NOT NULL,
  `facturas_id` INT DEFAULT NULL,
  `estado` TINYINT NOT NULL DEFAULT 0 COMMENT '0=Procesando, 1=Generada, 2=Error',
  `correo_estado` TINYINT NOT NULL DEFAULT 0 COMMENT '0=Pendiente, 1=Enviado, 2=Error, 3=No solicitado',
  `mensaje` TEXT DEFAULT NULL,
  `fecha_inicio` DATETIME NOT NULL,
  `fecha_fin` DATETIME DEFAULT NULL,
  PRIMARY KEY (`ejecucion_id`),
  UNIQUE KEY `uq_rec_fecha` (`rec_id`,`scheduled_at`),
  KEY `idx_ejecucion_factura` (`facturas_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_fk(
    'facturas_recurrentes_ejecuciones',
    'fk_recurrente_ejecucion',
    'FOREIGN KEY (`rec_id`) REFERENCES `facturas_recurrentes` (`rec_id`) ON DELETE CASCADE'
);

-- ============================================================================
-- 2026-07-11 | CONFIG PROFORMA
-- ============================================================================

INSERT INTO `config` (`config_id`,`accion`,`activar`)
SELECT 7,'Convertir Proforma Credito a Factura',2
WHERE EXISTS (
    SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='config'
)
AND NOT EXISTS (SELECT 1 FROM `config` WHERE `config_id`=7);

-- ============================================================================
-- 2026-07-05 | INVENTARIO / COMANDAS
-- ============================================================================

CREATE TABLE IF NOT EXISTS `inventario_ajustes` (
  `inventario_ajustes_id` INT AUTO_INCREMENT PRIMARY KEY,
  `productos_id` INT NOT NULL,
  `almacen_id` INT NOT NULL,
  `lote_id` INT NULL,
  `saldo_sistema` DECIMAL(15,2) NOT NULL DEFAULT 0,
  `conteo_fisico` DECIMAL(15,2) NOT NULL DEFAULT 0,
  `diferencia` DECIMAL(15,2) NOT NULL DEFAULT 0,
  `tipo_ajuste` VARCHAR(20) NOT NULL,
  `movimientos_id` INT NULL,
  `comentario` VARCHAR(255) NULL,
  `empresa_id` INT NOT NULL,
  `colaboradores_id` INT NOT NULL,
  `fecha_registro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `estado` TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- mesa_id ya existente se conserva; solo se normaliza si la tabla/columna existen.
SET @izzy_col_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='factura_comanda' AND COLUMN_NAME='mesa_id'
);
SET @izzy_sql := IF(
    @izzy_col_exists>0,
    'ALTER TABLE `factura_comanda` MODIFY COLUMN `mesa_id` INT NULL',
    'SELECT ''factura_comanda.mesa_id no existe; sin cambios'' AS resultado'
);
PREPARE izzy_stmt FROM @izzy_sql; EXECUTE izzy_stmt; DEALLOCATE PREPARE izzy_stmt;

-- ============================================================================
-- 2026-06-21 | AUDITORÍA ADMIN
-- ============================================================================

CREATE TABLE IF NOT EXISTS `auditoria_admin_autorizaciones` (
  `auditoria_admin_id` int NOT NULL AUTO_INCREMENT,
  `usuario_sesion_id` int DEFAULT NULL,
  `usuario_sesion_tipo_id` int DEFAULT NULL,
  `admin_users_id` int DEFAULT NULL,
  `admin_tipo_user_id` int DEFAULT NULL,
  `empresa_id` int NOT NULL DEFAULT 0,
  `modulo` varchar(80) COLLATE utf8mb4_spanish_ci NOT NULL DEFAULT 'Sistema',
  `accion` varchar(120) COLLATE utf8mb4_spanish_ci NOT NULL DEFAULT 'Validación administrativa',
  `referencia_id` varchar(80) COLLATE utf8mb4_spanish_ci DEFAULT NULL,
  `referencia_texto` varchar(180) COLLATE utf8mb4_spanish_ci DEFAULT NULL,
  `motivo` varchar(255) COLLATE utf8mb4_spanish_ci DEFAULT NULL,
  `usuario_ingresado` varchar(80) COLLATE utf8mb4_spanish_ci DEFAULT NULL,
  `permitido` tinyint NOT NULL DEFAULT 0,
  `resultado` varchar(30) COLLATE utf8mb4_spanish_ci NOT NULL DEFAULT 'RECHAZADO',
  `mensaje` varchar(255) COLLATE utf8mb4_spanish_ci DEFAULT NULL,
  `token_hash` char(64) COLLATE utf8mb4_spanish_ci DEFAULT NULL,
  `ip` varchar(45) COLLATE utf8mb4_spanish_ci DEFAULT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_spanish_ci DEFAULT NULL,
  `fecha_registro` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`auditoria_admin_id`),
  KEY `idx_empresa_fecha` (`empresa_id`,`fecha_registro`),
  KEY `idx_admin_users` (`admin_users_id`),
  KEY `idx_usuario_sesion` (`usuario_sesion_id`),
  KEY `idx_modulo_accion` (`modulo`,`accion`),
  KEY `idx_permitido` (`permitido`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ============================================================================
-- 2026-06-20 | CONFIG / CORREO
-- ============================================================================

INSERT INTO `config` (`config_id`,`accion`,`activar`)
SELECT 6,'Activar ISV Proforma',2
WHERE EXISTS (
    SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='config'
)
AND NOT EXISTS (SELECT 1 FROM `config` WHERE `config_id`=6);

INSERT INTO `config` (`config_id`,`accion`,`activar`)
SELECT 5,'Activar Cobro Proforma',2
WHERE EXISTS (
    SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='config'
)
AND NOT EXISTS (SELECT 1 FROM `config` WHERE `config_id`=5);

-- Los remitentes y credenciales se administran por instalación. Conservar la configuración de correo.

-- ============================================================================
-- 2026-06-07 | COTIZACIÓN / ISV
-- ============================================================================

CALL izzy_add_column('cotizacion_detalles','isv_valor1','FLOAT(12,2) NOT NULL DEFAULT 0.00 AFTER `isv_valor`');

INSERT INTO `isv` (`isv_id`,`isv_tipo_id`,`valor`,`activar`,`fecha_registro`)
SELECT 1,1,15.00,1,NOW()
WHERE EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='isv')
AND NOT EXISTS (SELECT 1 FROM `isv` WHERE `isv_id`=1);

INSERT INTO `isv` (`isv_id`,`isv_tipo_id`,`valor`,`activar`,`fecha_registro`)
SELECT 2,1,18.00,1,NOW()
WHERE EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='isv')
AND NOT EXISTS (SELECT 1 FROM `isv` WHERE `isv_id`=2);

INSERT INTO `isv` (`isv_id`,`isv_tipo_id`,`valor`,`activar`,`fecha_registro`)
SELECT 3,2,15.00,1,NOW()
WHERE EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='isv')
AND NOT EXISTS (SELECT 1 FROM `isv` WHERE `isv_id`=3);

INSERT INTO `isv` (`isv_id`,`isv_tipo_id`,`valor`,`activar`,`fecha_registro`)
SELECT 4,2,18.00,1,NOW()
WHERE EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='isv')
AND NOT EXISTS (SELECT 1 FROM `isv` WHERE `isv_id`=4);

-- ============================================================================
-- 2026-06-03 | INVERSIÓN / REPOSICIÓN
-- ============================================================================

CALL izzy_add_column(
    'categoria_gastos','es_inversion',
    "TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = No se cuenta como gasto; se clasifica como inversión/reposición'"
);
CALL izzy_add_column(
    'cuentas','es_inversion',
    "TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Cuenta usada para inversión/reposición'"
);

CALL izzy_exec_if_table(
    'categoria_gastos',
    "UPDATE `categoria_gastos`
     SET `es_inversion`=1
     WHERE UPPER(`nombre`) LIKE '%INVERSION%'
        OR UPPER(`nombre`) LIKE '%INVERSIÓN%'
        OR UPPER(`nombre`) LIKE '%REPOSICION%'
        OR UPPER(`nombre`) LIKE '%REPOSICIÓN%'"
);

CALL izzy_exec_if_table(
    'cuentas',
    "UPDATE `cuentas`
     SET `es_inversion`=1
     WHERE UPPER(`nombre`) LIKE '%INVERSION%'
        OR UPPER(`nombre`) LIKE '%INVERSIÓN%'
        OR UPPER(`nombre`) LIKE '%REPOSICION%'
        OR UPPER(`nombre`) LIKE '%REPOSICIÓN%'"
);

SET @izzy_can_update_egresos := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='egresos' AND COLUMN_NAME='categoria_gastos_id'
);
SET @izzy_sql := IF(
    @izzy_can_update_egresos > 0
    AND EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='categoria_gastos' AND COLUMN_NAME='es_inversion'
    ),
    "UPDATE `egresos`
     SET `categoria_gastos_id`=(
        SELECT cg.categoria_gastos_id
        FROM categoria_gastos cg
        WHERE cg.es_inversion=1
        ORDER BY cg.categoria_gastos_id ASC
        LIMIT 1
     )
     WHERE `estado`=1
       AND `tipo_egreso`=2
       AND UPPER(`observacion`) LIKE '%INVERSION%'
       AND EXISTS (SELECT 1 FROM categoria_gastos cg2 WHERE cg2.es_inversion=1)",
    "SELECT 'Egresos de inversión: estructura no disponible; sin cambios' AS resultado"
);
PREPARE izzy_stmt FROM @izzy_sql; EXECUTE izzy_stmt; DEALLOCATE PREPARE izzy_stmt;

-- ============================================================================
-- 2026-06-01 | LIMPIEZA INGRESOS / PIN
-- ============================================================================

CALL izzy_drop_column('ingresos','recibide');

CALL izzy_add_index('pin','idx_pin_login',"INDEX `idx_pin_login` (`codigo_cliente`,`pin`,`fecha_hora_fin`)");
CALL izzy_add_index('pin','idx_pin_cliente',"INDEX `idx_pin_cliente` (`server_customers_id`,`codigo_cliente`,`fecha_hora_fin`)");

-- ============================================================================
-- 2026-05-31 | JOBS QUEUE
-- ============================================================================

CALL izzy_add_column('jobs_queue','error_message','TEXT NULL AFTER `max_attempts`');

-- ============================================================================
-- 2026-05-30 | CORREO GRAPH
-- ============================================================================

CALL izzy_add_column('correo','metodo_envio',"ENUM('SMTP','GRAPH') NOT NULL DEFAULT 'SMTP' AFTER `correo_tipo_id`");
CALL izzy_add_column('correo','tenant_id','VARCHAR(512) NULL AFTER `smtp_secure`');
CALL izzy_add_column('correo','client_id','VARCHAR(512) NULL AFTER `tenant_id`');
CALL izzy_add_column('correo','client_secret','TEXT NULL AFTER `client_id`');
CALL izzy_add_column('correo','graph_user','VARCHAR(150) NULL AFTER `client_secret`');
CALL izzy_add_column('correo','save_to_sent_items','TINYINT(1) NOT NULL DEFAULT 1 AFTER `graph_user`');

-- ============================================================================
-- 2026-10-11 / 2026-10-12 | CORREO: ALMACENAMIENTO DE CREDENCIALES CIFRADAS
-- ============================================================================
-- El cifrado/descifrado y la migración de valores anteriores se hacen en PHP.
-- Ampliamos los campos para que los datos cifrados (Base64) no se trunquen.
-- No se borran ni modifican los valores existentes: solo cambia su capacidad.
-- Mantener password NOT NULL según el esquema previo; client_secret permite NULL.
-- Las llamadas se omiten automáticamente si la tabla correo no existe.
CALL izzy_exec_if_table(
    'correo',
    'ALTER TABLE `correo` MODIFY COLUMN `password` TEXT NOT NULL, MODIFY COLUMN `tenant_id` VARCHAR(512) NULL, MODIFY COLUMN `client_id` VARCHAR(512) NULL, MODIFY COLUMN `client_secret` TEXT NULL'
);


-- ============================================================================
-- 2026-05-27 | RETIROS DE CAJA
-- ============================================================================

CREATE TABLE IF NOT EXISTS `caja_retiros` (
  `caja_retiros_id` int NOT NULL AUTO_INCREMENT,
  `apertura_id` int NOT NULL,
  `egresos_id` int NOT NULL,
  `cuentas_id` int NOT NULL,
  `empresa_id` int NOT NULL,
  `monto` float(12,2) NOT NULL,
  `motivo` varchar(100) COLLATE utf8mb4_spanish_ci NOT NULL,
  `observacion` varchar(255) COLLATE utf8mb4_spanish_ci NOT NULL,
  `estado` int NOT NULL COMMENT '1. Activo 0. Anulado',
  `colaboradores_id` int NOT NULL,
  `fecha` date NOT NULL,
  `fecha_registro` datetime NOT NULL,
  PRIMARY KEY (`caja_retiros_id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- ============================================================================
-- 2026-05-26 / 2026-05-25 | COSTO UNITARIO
-- ============================================================================

CALL izzy_add_column(
    'facturas_detalles',
    'costo_unitario',
    'DECIMAL(12,4) NOT NULL DEFAULT 0.0000 AFTER `precio`'
);

SET @izzy_sql := IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='facturas_detalles' AND COLUMN_NAME='costo_unitario'
    )
    AND EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='productos' AND COLUMN_NAME='precio_compra'
    ),
    "UPDATE `facturas_detalles` fd
     INNER JOIN `productos` p ON p.productos_id=fd.productos_id
     SET fd.costo_unitario=p.precio_compra
     WHERE (fd.costo_unitario IS NULL OR fd.costo_unitario=0)
       AND p.precio_compra>0",
    "SELECT 'Costo unitario: estructura no disponible; sin cambios' AS resultado"
);
PREPARE izzy_stmt FROM @izzy_sql; EXECUTE izzy_stmt; DEALLOCATE PREPARE izzy_stmt;

-- ============================================================================
-- 2026-05-17 | CONFIG PROFORMA
-- ============================================================================

INSERT INTO `config` (`config_id`,`accion`,`activar`)
SELECT 3,'Activar Proforma',2
WHERE EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='config')
AND NOT EXISTS (SELECT 1 FROM `config` WHERE `config_id`=3);

INSERT INTO `config` (`config_id`,`accion`,`activar`)
SELECT 4,'Activar Rebajar Inventario Proforma',2
WHERE EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='config')
AND NOT EXISTS (SELECT 1 FROM `config` WHERE `config_id`=4);

-- ============================================================================
-- 2025-09-20 / 2025-09-18 | FACTURAS / MOVIMIENTOS
-- ============================================================================

CALL izzy_add_column('facturas_detalles','isv_valor1','FLOAT(12,4) NOT NULL DEFAULT 0.0000 AFTER `isv_valor`');
CALL izzy_change_engine('movimientos','InnoDB');

-- IZZY BLOQUE INICIO inventario-decimal (clientes)
CALL izzy_change_engine('lotes','InnoDB');
SET @izzy_decimal_stock = IF(EXISTS (
   SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
     AND TABLE_NAME='lotes' AND COLUMN_NAME IN ('cantidad') AND COLUMN_TYPE <> 'decimal(18,6)'
), 'ALTER TABLE `lotes` MODIFY `cantidad` DECIMAL(18,6) NOT NULL', 'SELECT 1');
PREPARE izzy_stock_stmt FROM @izzy_decimal_stock;
EXECUTE izzy_stock_stmt;
DEALLOCATE PREPARE izzy_stock_stmt;

SET @izzy_decimal_stock = IF(EXISTS (
   SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
     AND TABLE_NAME='movimientos' AND COLUMN_NAME IN ('cantidad_entrada', 'cantidad_salida', 'saldo') AND COLUMN_TYPE <> 'decimal(18,6)'
), 'ALTER TABLE `movimientos` MODIFY `cantidad_entrada` DECIMAL(18,6) NOT NULL, MODIFY `cantidad_salida` DECIMAL(18,6) NOT NULL, MODIFY `saldo` DECIMAL(18,6) NOT NULL', 'SELECT 1');
PREPARE izzy_stock_stmt FROM @izzy_decimal_stock;
EXECUTE izzy_stock_stmt;
DEALLOCATE PREPARE izzy_stock_stmt;
SET @izzy_decimal_stock = IF(EXISTS (
   SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
     AND TABLE_NAME='facturas_detalles' AND COLUMN_NAME='cantidad' AND COLUMN_TYPE <> 'decimal(18,6)'
), 'ALTER TABLE `facturas_detalles` MODIFY `cantidad` DECIMAL(18,6) NOT NULL', 'SELECT 1');
PREPARE izzy_stock_stmt FROM @izzy_decimal_stock;
EXECUTE izzy_stock_stmt;
DEALLOCATE PREPARE izzy_stock_stmt;
-- IZZY BLOQUE FIN inventario-decimal

-- ============================================================================

-- IZZY BLOQUE INICIO recetas-produccion (clientes)
CREATE TABLE IF NOT EXISTS pos_recetas (
  receta_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  empresa_id INT NOT NULL,
  productos_id INT NOT NULL,
  version INT UNSIGNED NOT NULL,
  modo ENUM('preparacion','produccion') NOT NULL,
  rendimiento DECIMAL(18,6) NOT NULL,
  activa TINYINT NOT NULL DEFAULT 1,
  usuario_id INT NOT NULL,
  fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (receta_id),
  UNIQUE KEY uq_pos_receta_version (empresa_id,productos_id,version)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_column('pos_recetas','activa','TINYINT NOT NULL DEFAULT 1 AFTER rendimiento');

CREATE TABLE IF NOT EXISTS pos_receta_insumos (
  insumo_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  receta_id BIGINT UNSIGNED NOT NULL,
  productos_id INT NOT NULL,
  subreceta_id BIGINT UNSIGNED DEFAULT NULL,
  tipo ENUM('base','extra','sustitucion') NOT NULL,
  sustituye_id INT NOT NULL DEFAULT 0,
  removible TINYINT NOT NULL DEFAULT 0,
  medida_id INT NOT NULL,
  cantidad DECIMAL(18,6) NOT NULL,
  medida_stock_id INT NOT NULL,
  cantidad_stock DECIMAL(18,6) NOT NULL,
  adicional DECIMAL(12,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (insumo_id),
  UNIQUE KEY uq_pos_receta_insumo (receta_id,tipo,productos_id,sustituye_id),
  CONSTRAINT fk_pos_receta_insumo FOREIGN KEY (receta_id) REFERENCES pos_recetas (receta_id),
  CONSTRAINT fk_pos_subreceta_insumo FOREIGN KEY (subreceta_id) REFERENCES pos_recetas (receta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_column('pos_receta_insumos','subreceta_id','BIGINT UNSIGNED DEFAULT NULL AFTER productos_id');
CALL izzy_add_fk('pos_receta_insumos','fk_pos_subreceta_insumo','FOREIGN KEY (subreceta_id) REFERENCES pos_recetas (receta_id)');

CREATE TABLE IF NOT EXISTS pos_produccion (
  produccion_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  empresa_id INT NOT NULL,
  receta_id BIGINT UNSIGNED NOT NULL,
  productos_id INT NOT NULL,
  almacen_id INT NOT NULL,
  usuario_id INT NOT NULL,
  cantidad DECIMAL(18,6) NOT NULL,
  lotes_preparados DECIMAL(18,6) NOT NULL,
  peso_inicial DECIMAL(18,6) DEFAULT NULL,
  peso_final DECIMAL(18,6) DEFAULT NULL,
  merma DECIMAL(18,6) DEFAULT NULL,
  rendimiento DECIMAL(18,6) NOT NULL,
  costo DECIMAL(18,6) NOT NULL DEFAULT 0,
  lote_id INT DEFAULT NULL,
  operacion CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  solicitud CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  historial LONGTEXT NOT NULL,
  fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (produccion_id),
  UNIQUE KEY uq_pos_produccion_operacion (empresa_id,operacion),
  KEY idx_pos_produccion_producto (empresa_id,productos_id,fecha_registro),
  CONSTRAINT fk_pos_produccion_receta FOREIGN KEY (receta_id) REFERENCES pos_recetas (receta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
CREATE TABLE IF NOT EXISTS pos_venta_receta (
  empresa_id INT NOT NULL,
  factura_id INT NOT NULL,
  linea CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  detalle_id INT NOT NULL,
  productos_id INT NOT NULL,
  receta_id BIGINT UNSIGNED NOT NULL,
  cantidad DECIMAL(18,6) NOT NULL,
  consumida DECIMAL(18,6) NOT NULL DEFAULT 0,
  precio DECIMAL(12,2) NOT NULL,
  seleccion LONGTEXT NOT NULL,
  insumos LONGTEXT NOT NULL,
  instrucciones LONGTEXT NOT NULL,
  PRIMARY KEY (empresa_id,factura_id,linea),
  KEY idx_pos_receta_detalle (detalle_id),
  CONSTRAINT fk_pos_venta_receta FOREIGN KEY (receta_id) REFERENCES pos_recetas (receta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
-- IZZY BLOQUE FIN recetas-produccion

-- ============================================================================
-- 2025-09-12 | PROMOCIONES
-- ============================================================================

CREATE TABLE IF NOT EXISTS `promociones` (
  `promo_id` INT AUTO_INCREMENT PRIMARY KEY,
  `empresa_id` INT NOT NULL,
  `nombre` VARCHAR(120) NOT NULL,
  `descripcion` VARCHAR(255) NULL,
  `tipo_descuento` ENUM('PORC','MONTO') NOT NULL,
  `valor` DECIMAL(12,2) NOT NULL,
  `fecha_inicio` DATE NOT NULL,
  `fecha_fin` DATE NOT NULL,
  `hora_inicio` TIME NULL,
  `hora_fin` TIME NULL,
  `dias_semana` SET('mon','tue','wed','thu','fri','sat','sun') NULL,
  `prioridad` INT NOT NULL DEFAULT 0,
  `aplica_a` ENUM('PRODUCTO','CATEGORIA','TODOS') NOT NULL,
  `acumula_con_mayoreo` TINYINT(1) NOT NULL DEFAULT 0,
  `estado` TINYINT(1) NOT NULL DEFAULT 1,
  `creado_por` INT NULL,
  `creado_en` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `ix_promos_vigencia` (`empresa_id`,`estado`,`fecha_inicio`,`fecha_fin`,`prioridad`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `promo_productos` (
  `promo_id` INT NOT NULL,
  `producto_id` INT NOT NULL,
  PRIMARY KEY (`promo_id`,`producto_id`),
  KEY `ix_pp_prod` (`producto_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CALL izzy_add_fk('promo_productos','fk_pp_promo',
    'FOREIGN KEY (`promo_id`) REFERENCES `promociones` (`promo_id`) ON DELETE CASCADE'
);
CALL izzy_add_fk('promo_productos','fk_pp_prod',
    'FOREIGN KEY (`producto_id`) REFERENCES `productos` (`productos_id`) ON DELETE CASCADE'
);

CREATE TABLE IF NOT EXISTS `promo_categorias` (
  `promo_id` INT NOT NULL,
  `categoria_id` INT NOT NULL,
  PRIMARY KEY (`promo_id`,`categoria_id`),
  KEY `ix_pc_cat` (`categoria_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CALL izzy_add_fk('promo_categorias','fk_pc_promo',
    'FOREIGN KEY (`promo_id`) REFERENCES `promociones` (`promo_id`) ON DELETE CASCADE'
);

-- La vista se puede recrear sin duplicar objetos.
-- IZZY BLOQUE INICIO pos-promociones-vigencia
CREATE OR REPLACE SQL SECURITY INVOKER VIEW `v_promos_vigentes_producto` AS
SELECT pr.promo_id, pr.empresa_id, p.productos_id AS producto_id,
       pr.tipo_descuento, pr.valor, pr.prioridad, pr.acumula_con_mayoreo
FROM promociones pr
JOIN productos p ON p.empresa_id = pr.empresa_id AND p.estado = 1
WHERE pr.estado = 1
  AND DATE_SUB(DATE(UTC_TIMESTAMP() - INTERVAL 6 HOUR), INTERVAL IF(pr.hora_inicio > pr.hora_fin AND TIME(UTC_TIMESTAMP() - INTERVAL 6 HOUR) <= pr.hora_fin, 1, 0) DAY)
      BETWEEN pr.fecha_inicio AND pr.fecha_fin
  AND (COALESCE(pr.dias_semana, '') = '' OR
       FIND_IN_SET(ELT(WEEKDAY(DATE_SUB(DATE(UTC_TIMESTAMP() - INTERVAL 6 HOUR),
           INTERVAL IF(pr.hora_inicio > pr.hora_fin AND TIME(UTC_TIMESTAMP() - INTERVAL 6 HOUR) <= pr.hora_fin, 1, 0) DAY)) + 1,
           'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'), pr.dias_semana) > 0)
  AND CASE
        WHEN pr.hora_inicio IS NULL THEN pr.hora_fin IS NULL OR TIME(UTC_TIMESTAMP() - INTERVAL 6 HOUR) <= pr.hora_fin
        WHEN pr.hora_fin IS NULL THEN TIME(UTC_TIMESTAMP() - INTERVAL 6 HOUR) >= pr.hora_inicio
        WHEN pr.hora_inicio <= pr.hora_fin THEN TIME(UTC_TIMESTAMP() - INTERVAL 6 HOUR) BETWEEN pr.hora_inicio AND pr.hora_fin
        ELSE TIME(UTC_TIMESTAMP() - INTERVAL 6 HOUR) >= pr.hora_inicio OR TIME(UTC_TIMESTAMP() - INTERVAL 6 HOUR) <= pr.hora_fin
      END
  AND (
      pr.aplica_a = 'TODOS'
      OR (pr.aplica_a = 'PRODUCTO' AND EXISTS (
          SELECT 1 FROM promo_productos pp WHERE pp.promo_id = pr.promo_id AND pp.producto_id = p.productos_id
      ))
      OR (pr.aplica_a = 'CATEGORIA' AND EXISTS (
          SELECT 1 FROM promo_categorias pc WHERE pc.promo_id = pr.promo_id AND pc.categoria_id = p.categoria_id
      ))
  );
-- IZZY BLOQUE FIN pos-promociones-vigencia

-- ============================================================================
-- 2025-09-11 / 2025-09-09 | RESTAURANTE / COMBOS
-- ============================================================================

CALL izzy_add_column(
    'factura_comanda','servicio_tipo',
    "ENUM('mesa','llevar') NOT NULL DEFAULT 'llevar' AFTER `estado`"
);
CALL izzy_add_column(
    'categoria','estacion',
    "ENUM('ninguna','cocina','barra') NOT NULL DEFAULT 'ninguna' AFTER `nombre`"
);

CALL izzy_change_engine('productos','InnoDB');
CALL izzy_change_engine('categoria','InnoDB');

CREATE TABLE IF NOT EXISTS `factura_comanda_items` (
  `comanda_item_id` int NOT NULL AUTO_INCREMENT,
  `factura_id` int NOT NULL,
  `productos_id` int NOT NULL,
  `cantidad` decimal(18,6) NOT NULL DEFAULT '0.000000',
  `pos_linea` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `instrucciones` text COLLATE utf8mb4_general_ci DEFAULT NULL,
  `estacion` varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'cocina',
  `estado` varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pendiente',
  `fecha_registro` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_actualizacion` datetime DEFAULT NULL,
  PRIMARY KEY (`comanda_item_id`),
  KEY `idx_fci_factura_estado` (`factura_id`,`estado`),
  KEY `idx_fci_estacion_estado` (`estacion`,`estado`),
  KEY `idx_fci_factura_producto` (`factura_id`,`productos_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CALL izzy_change_engine('factura_comanda','InnoDB');
CALL izzy_change_engine('factura_comanda_items','InnoDB');
CALL izzy_add_column('factura_comanda_items','pos_linea','CHAR(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL AFTER `cantidad`');
CALL izzy_add_column('factura_comanda_items','instrucciones','TEXT COLLATE utf8mb4_general_ci DEFAULT NULL AFTER `pos_linea`');
SET @izzy_decimal_comanda = IF(EXISTS (
   SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
     AND TABLE_NAME='factura_comanda_items' AND COLUMN_NAME='cantidad' AND COLUMN_TYPE <> 'decimal(18,6)'
), 'ALTER TABLE `factura_comanda_items` MODIFY `cantidad` DECIMAL(18,6) NOT NULL DEFAULT 0.000000', 'SELECT 1');
PREPARE izzy_stock_stmt FROM @izzy_decimal_comanda;
EXECUTE izzy_stock_stmt;
DEALLOCATE PREPARE izzy_stock_stmt;


SET @izzy_sql := IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='factura_comanda' AND COLUMN_NAME='id' AND EXTRA NOT LIKE '%auto_increment%'
), 'ALTER TABLE factura_comanda MODIFY id int NOT NULL AUTO_INCREMENT', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_sql; EXECUTE izzy_stmt; DEALLOCATE PREPARE izzy_stmt;

SET @izzy_sql := IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='factura_comanda_items' AND COLUMN_NAME='comanda_item_id' AND EXTRA NOT LIKE '%auto_increment%'
), 'ALTER TABLE factura_comanda_items MODIFY comanda_item_id int NOT NULL AUTO_INCREMENT', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_sql; EXECUTE izzy_stmt; DEALLOCATE PREPARE izzy_stmt;


CREATE TABLE IF NOT EXISTS `factura_restaurante_cuentas` (
  `factura_id` int NOT NULL,
  `mesa_id` int NOT NULL DEFAULT '0',
  `servicio_tipo` varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'llevar',
  `estado` varchar(20) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'abierta',
  `usuario_id` int NOT NULL DEFAULT '0',
  `empresa_id` int NOT NULL,
  `fecha_registro` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_actualizacion` datetime DEFAULT NULL,
  PRIMARY KEY (`factura_id`),
  KEY `idx_frc_empresa_estado` (`empresa_id`,`estado`),
  KEY `idx_frc_mesa_estado` (`mesa_id`,`estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CALL izzy_change_engine('facturas','InnoDB');
CALL izzy_change_engine('facturas_detalles','InnoDB');

-- IZZY BLOQUE INICIO ventas-promocionales (clientes)
CREATE TABLE IF NOT EXISTS pos_venta_promocion (
  empresa_id INT NOT NULL,
  factura_id INT NOT NULL,
  detalle_id INT NOT NULL,
  promo_id INT NOT NULL,
  PRIMARY KEY (empresa_id,factura_id,detalle_id),
  CONSTRAINT fk_pos_promocion_detalle FOREIGN KEY (detalle_id) REFERENCES facturas_detalles (facturas_detalle_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- IZZY BLOQUE FIN ventas-promocionales

-- IZZY BLOQUE INICIO ventas-combos (clientes)
CREATE TABLE IF NOT EXISTS pos_venta_combo (
  empresa_id INT NOT NULL,
  factura_id INT NOT NULL,
  linea CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  detalle_id INT NOT NULL,
  productos_id INT NOT NULL,
  cantidad DECIMAL(18,6) NOT NULL,
  despachada DECIMAL(18,6) NOT NULL DEFAULT 0,
  precio DECIMAL(12,2) NOT NULL,
  seleccion LONGTEXT NOT NULL,
  composicion LONGTEXT NOT NULL,
  PRIMARY KEY (empresa_id,factura_id,linea),
  KEY idx_pos_combo_detalle (detalle_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
-- IZZY BLOQUE FIN ventas-combos

-- IZZY BLOQUE INICIO referencias-link-pago (clientes)
CREATE TABLE IF NOT EXISTS pos_link_pago_referencia (
  empresa_id INT NOT NULL,
  referencia VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  factura_id INT NOT NULL,
  registrado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (empresa_id,referencia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
-- IZZY BLOQUE FIN referencias-link-pago

CALL izzy_change_engine('factura_restaurante_cuentas','InnoDB');
CALL izzy_change_engine('mesas','InnoDB');
CALL izzy_change_engine('mesas_reservas','InnoDB');
CALL izzy_change_engine('pagos','InnoDB');
CALL izzy_change_engine('pagos_detalles','InnoDB');
CALL izzy_change_engine('ingresos','InnoDB');
CALL izzy_change_engine('movimientos_cuentas','InnoDB');
CALL izzy_change_engine('facturas_proforma','InnoDB');
CALL izzy_change_engine('cobrar_clientes','InnoDB');

-- v034 | Efectivo contado y observaciones de cierre. Aplicar en el esquema operativo.
-- IZZY BLOQUE INICIO arqueo-pos (clientes)
CALL izzy_add_column('apertura','efectivo_contado','DECIMAL(14,2) DEFAULT NULL AFTER neto');
CALL izzy_add_column('apertura','observacion_cierre','VARCHAR(220) COLLATE utf8mb4_spanish_ci DEFAULT NULL AFTER efectivo_contado');
-- IZZY BLOQUE FIN arqueo-pos

CREATE TABLE IF NOT EXISTS `combos` (
  `combo_id` INT AUTO_INCREMENT PRIMARY KEY,
  `productos_id` INT NOT NULL,
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  `precio_venta` DECIMAL(12,2) NULL,
  `version_actual` INT NOT NULL DEFAULT 1,
  `fecha_creacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_actualizacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_combo_producto` (`productos_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_fk('combos','fk_combos_producto_padre',
    'FOREIGN KEY (`productos_id`) REFERENCES `productos` (`productos_id`) ON UPDATE CASCADE ON DELETE RESTRICT'
);

CREATE TABLE IF NOT EXISTS `combo_detalle` (
  `combo_detalle_id` INT AUTO_INCREMENT PRIMARY KEY,
  `combo_id` INT NOT NULL,
  `productos_id` INT NOT NULL,
  `cantidad_por_porcion` DECIMAL(12,4) NOT NULL DEFAULT 1.0000,
  `unidad` VARCHAR(20) NULL,
  `merma_pct` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `obligatorio` TINYINT(1) NOT NULL DEFAULT 1,
  `precio_extra` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `version` INT NOT NULL DEFAULT 1,
  `orden` SMALLINT NOT NULL DEFAULT 1,
  `fecha_registro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_detalle_combo` (`combo_id`),
  KEY `idx_detalle_producto` (`productos_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_fk('combo_detalle','fk_detalle_combo',
    'FOREIGN KEY (`combo_id`) REFERENCES `combos` (`combo_id`) ON UPDATE CASCADE ON DELETE CASCADE'
);
CALL izzy_add_fk('combo_detalle','fk_detalle_producto_hijo',
    'FOREIGN KEY (`productos_id`) REFERENCES `productos` (`productos_id`) ON UPDATE CASCADE ON DELETE RESTRICT'
);

CREATE TABLE IF NOT EXISTS `combo_categoria_regla` (
  `combo_categoria_regla_id` INT AUTO_INCREMENT PRIMARY KEY,
  `combo_id` INT NOT NULL,
  `categoria_id` INT NOT NULL,
  `max_seleccion` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `fecha_creacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_combo_categoria` (`combo_id`,`categoria_id`),
  KEY `idx_ccr_combo` (`combo_id`),
  KEY `idx_ccr_categoria` (`categoria_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_fk('combo_categoria_regla','fk_ccr_combo',
    'FOREIGN KEY (`combo_id`) REFERENCES `combos` (`combo_id`) ON UPDATE CASCADE ON DELETE CASCADE'
);
CALL izzy_add_fk('combo_categoria_regla','fk_ccr_categoria',
    'FOREIGN KEY (`categoria_id`) REFERENCES `categoria` (`categoria_id`) ON UPDATE CASCADE ON DELETE RESTRICT'
);

-- ============================================================================
-- 2025-09-05 | PRODUCTOS RESTAURANTE / ISV
-- ============================================================================

CALL izzy_add_column('productos','restaurante','TINYINT NOT NULL DEFAULT 0');
CALL izzy_add_column('productos','isv1','TINYINT NOT NULL DEFAULT 0');
CALL izzy_add_column('productos','isv2','TINYINT NOT NULL DEFAULT 0');

CALL izzy_add_index('productos','idx_productos_restaurante',"INDEX `idx_productos_restaurante` (`restaurante`)");
CALL izzy_add_index('productos','idx_productos_isv1',"INDEX `idx_productos_isv1` (`isv1`)");
CALL izzy_add_index('productos','idx_productos_isv2',"INDEX `idx_productos_isv2` (`isv2`)");

-- ============================================================================
-- 2025-08-24 | ACCESO SUBMENU1
-- ============================================================================
-- Solo normaliza AUTO_INCREMENT si la columna ya existe.
SET @izzy_col_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='acceso_submenu1' AND COLUMN_NAME='acceso_submenu1_id'
);
SET @izzy_sql := IF(
    @izzy_col_exists>0,
    'ALTER TABLE `acceso_submenu1` MODIFY `acceso_submenu1_id` INT(11) NOT NULL AUTO_INCREMENT',
    'SELECT ''acceso_submenu1_id no existe; sin cambios'' AS resultado'
);
PREPARE izzy_stmt FROM @izzy_sql; EXECUTE izzy_stmt; DEALLOCATE PREPARE izzy_stmt;

-- ============================================================================
-- 2025-08-22 | PAGOS - TRAZABILIDAD CONTABLE
-- ============================================================================

CALL izzy_add_column('pagos','contabilizado','TINYINT(1) NOT NULL DEFAULT 0');
CALL izzy_add_column('pagos','referencia_ingreso_id','INT NULL');

-- ============================================================================
-- 2025-05-18 / 2025-05-17 | FACTURAS / CxC
-- ============================================================================

CALL izzy_add_column('facturas','no_orden','VARCHAR(50) NULL AFTER `fecha_dolar`');
CALL izzy_add_column('facturas','constancia','VARCHAR(50) NULL AFTER `no_orden`');
CALL izzy_add_column('facturas','identificativo_sag','VARCHAR(50) NULL AFTER `constancia`');
CALL izzy_add_column('facturas','numero_interno','VARCHAR(50) NULL AFTER `identificativo_sag`');
CALL izzy_add_column(
    'cobrar_clientes','tipo_factura',
    "INT NOT NULL DEFAULT 2 COMMENT '1=Contado, 2=Crédito' AFTER `estado`"
);

-- ============================================================================
-- HISTÓRICO 2024-2022 | CONVERSIÓN DE NOTAS DEL TXT A OPERACIONES SEGURAS
-- ============================================================================

CALL izzy_add_column('apertura','empresa_id','INT NULL AFTER `fecha_registro`');

CREATE TABLE IF NOT EXISTS `menu_plan` (
  `menu_plan_id` INT NOT NULL AUTO_INCREMENT,
  `menu_id` INT NULL,
  `planes_id` INT NOT NULL,
  PRIMARY KEY (`menu_plan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `submenu_plan` (
  `submenu_plan_id` INT NOT NULL AUTO_INCREMENT,
  `submenu_id` INT NOT NULL,
  `planes_id` INT NOT NULL,
  PRIMARY KEY (`submenu_plan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `submenu1_plan` (
  `submenu1_plan_id` INT NOT NULL AUTO_INCREMENT,
  `submenu1_id` INT NOT NULL,
  `planes_id` INT NOT NULL,
  PRIMARY KEY (`submenu1_plan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_column(
    'contrato','semanal',
    "INT NOT NULL DEFAULT 0 COMMENT '0. No 1. Sí' AFTER `fecha_registro`"
);

CREATE TABLE IF NOT EXISTS `notificaciones` (
  `notificaciones_id` INT NOT NULL AUTO_INCREMENT,
  `correo` CHAR(100) NOT NULL,
  `nombre` CHAR(100) NOT NULL,
  PRIMARY KEY (`notificaciones_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_column('compras','cuentas_id','INT NULL AFTER `fecha_registro`');
CALL izzy_add_column('compras','recordatorio','INT NOT NULL DEFAULT 0 AFTER `cuentas_id`');

CALL izzy_add_column('nomina_detalles','salario_mensual','DECIMAL(12,2) NOT NULL DEFAULT 0.00');
CALL izzy_add_column('nomina_detalles','hrse25_valor','DECIMAL(12,2) NOT NULL DEFAULT 0.00');
CALL izzy_add_column('nomina_detalles','hrse50_valor','DECIMAL(12,2) NOT NULL DEFAULT 0.00');
CALL izzy_add_column('nomina_detalles','hrse75_valor','DECIMAL(12,2) NOT NULL DEFAULT 0.00');
CALL izzy_add_column('nomina_detalles','hrse100_valor','DECIMAL(12,2) NOT NULL DEFAULT 0.00');
CALL izzy_add_column('nomina_detalles','salario','DECIMAL(12,2) NOT NULL DEFAULT 0.00');

-- 'vales' pertenece a nomina_detalles (ya se gestiona arriba); no a nomina.
CALL izzy_add_column('nomina','cuentas_id','INT NULL AFTER `fecha_registro`');

CREATE TABLE IF NOT EXISTS `vale` (
  `vale_id` INT NOT NULL AUTO_INCREMENT,
  `nomina_id` INT NOT NULL,
  `colaboradores_id` INT NOT NULL,
  `monto` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `fecha` DATE NOT NULL,
  `nota` VARCHAR(254) NULL,
  `usuario` INT NOT NULL,
  `estado` INT NOT NULL DEFAULT 1,
  `empresa_id` INT NOT NULL,
  `fecha_registro` DATETIME NOT NULL,
  PRIMARY KEY (`vale_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `categoria_gastos` (
  `categoria_gastos_id` INT NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(30) NOT NULL,
  `estado` INT NOT NULL DEFAULT 1,
  `usuario` INT NOT NULL,
  `date_write` DATETIME NOT NULL,
  PRIMARY KEY (`categoria_gastos_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_column('egresos','categoria_gastos_id','INT NULL AFTER `fecha_registro`');

CREATE TABLE IF NOT EXISTS `config` (
  `config_id` INT NOT NULL,
  `accion` CHAR(40) NOT NULL,
  `activar` INT NOT NULL COMMENT '1. Si 2. No',
  PRIMARY KEY (`config_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `pin` (
  `pin_id` INT NOT NULL AUTO_INCREMENT,
  `server_customers_id` INT NOT NULL,
  `codigo_cliente` INT NOT NULL,
  `pin` INT NOT NULL,
  `fecha_hora_inicio` DATETIME NOT NULL,
  `fecha_hora_fin` DATETIME NOT NULL,
  PRIMARY KEY (`pin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_column('server_customers','codigo_cliente','INT NULL AFTER `clientes_id`');
CALL izzy_add_column('users','server_customers_id','INT NULL AFTER `empresa_id`');

CREATE TABLE IF NOT EXISTS `sistema` (
  `sistema_id` INT NOT NULL AUTO_INCREMENT,
  `nombre` CHAR(30) NOT NULL,
  `estado` INT NOT NULL DEFAULT 1,
  PRIMARY KEY (`sistema_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `planes` (
  `planes_id` INT NOT NULL AUTO_INCREMENT,
  `nombre` CHAR(40) NOT NULL,
  `usuarios` INT NOT NULL DEFAULT 0,
  `estado` INT NOT NULL DEFAULT 1,
  `fecha_registro` DATETIME NOT NULL,
  PRIMARY KEY (`planes_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_column('server_customers','planes_id','INT NULL');
CALL izzy_add_column('server_customers','sistema_id','INT NULL');
CALL izzy_add_column('server_customers','estado','INT NOT NULL DEFAULT 1');
CALL izzy_add_column('plan','planes_id','INT NULL');

CALL izzy_add_column('clientes','empresa','CHAR(30) NULL');
CALL izzy_add_column('clientes','eslogan','CHAR(50) NULL');
CALL izzy_add_column('clientes','otra_informacion','CHAR(50) NULL');
CALL izzy_add_column('clientes','whatsapp','CHAR(8) NULL');

-- Asistencia: si la tabla ya existe, agrega únicamente lo que falte.
CALL izzy_add_column('asistencia','historial_id','INT NULL');
CALL izzy_add_column('asistencia','modulo','CHAR(30) NULL');
CALL izzy_add_column('asistencia','colaboradores_id','INT NULL');
CALL izzy_add_column('asistencia','status','CHAR(10) NULL');
CALL izzy_add_column('asistencia','observacion','CHAR(254) NULL');
CALL izzy_add_column('asistencia','fecha_registro','DATETIME NULL');
CALL izzy_add_column('asistencia','fecha','DATE NULL');
CALL izzy_add_column('asistencia','hora_entrada','TIME NULL');
CALL izzy_add_column('asistencia','hora_salida','TIME NULL');
CALL izzy_add_column('asistencia','estado','INT NOT NULL DEFAULT 1');

-- El TXT histórico listaba dos tipos para "fecha_ingreso". Se conserva la
-- columna si existe; si falta se agrega como DATE, que es el tipo semántico.
CALL izzy_add_column('colaboradores','fecha_ingreso','DATE NULL');

CREATE TABLE IF NOT EXISTS `tipo_contrato` (
  `tipo_contrato_id` INT NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(50) NOT NULL,
  PRIMARY KEY (`tipo_contrato_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `pago_planificado` (
  `pago_planificado_id` INT NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(50) NOT NULL,
  PRIMARY KEY (`pago_planificado_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS `tipo_empleado` (
  `tipo_empleado_id` INT NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(30) NOT NULL,
  PRIMARY KEY (`tipo_empleado_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- La tabla contrato ya forma parte del esquema actual. Solo completa columnas.
CALL izzy_add_column('contrato','colaborador_id','INT NULL');
CALL izzy_add_column('contrato','tipo_contrato_id','INT NULL');
CALL izzy_add_column('contrato','pago_planificado_id','INT NULL');
CALL izzy_add_column('contrato','salario','DECIMAL(12,2) NOT NULL DEFAULT 0.00');
CALL izzy_add_column('contrato','fecha_inicio','DATE NULL');
CALL izzy_add_column('contrato','fecha_fin','VARCHAR(30) NULL');
CALL izzy_add_column('contrato','notas','VARCHAR(256) NULL');
CALL izzy_add_column('contrato','usuario','INT NULL');
CALL izzy_add_column('contrato','estado','INT NOT NULL DEFAULT 1');
CALL izzy_add_column('contrato','fecha_registro','DATETIME NULL');

-- Movimientos históricos.
CALL izzy_add_column('movimientos','clientes_id','INT NULL');
CALL izzy_add_column('movimientos','comentario','CHAR(255) NULL');
CALL izzy_add_column('movimientos','almacen_id','INT NULL');

-- Productos históricos.
CALL izzy_add_column('productos','id_producto_superior','INT NULL');
CALL izzy_add_column('productos','barCode','VARCHAR(256) NULL');

-- Documento / secuencia.
CREATE TABLE IF NOT EXISTS `documento` (
  `documento_id` INT NOT NULL AUTO_INCREMENT,
  `nombre` CHAR(30) NOT NULL,
  `estado` INT NOT NULL DEFAULT 1,
  PRIMARY KEY (`documento_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CALL izzy_add_column('secuencia_facturacion','documento_id','INT NULL AFTER `fecha_registro`');

-- IZZY | Seguridad fiscal compatible con borradores (idempotente)
-- Requiere MySQL/MariaDB con columnas generadas STORED.
-- Ejecutar con respaldo y sin facturacion simultanea.
-- NO cambia el numero 0 ni modifica facturas existentes.
-- El indice unico protege solo number > 0; NULL admite muchos borradores.

DROP PROCEDURE IF EXISTS izzy_seguridad_facturas_borradores;
DELIMITER $$
CREATE PROCEDURE izzy_seguridad_facturas_borradores()
BEGIN
    DECLARE v_tablas INT DEFAULT 0;
    DECLARE v_duplicados INT DEFAULT 0;
    DECLARE v_columna INT DEFAULT 0;
    DECLARE v_indice INT DEFAULT 0;
    DECLARE v_legacy INT DEFAULT 0;

    SELECT COUNT(*) INTO v_tablas
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME IN ('facturas', 'secuencia_facturacion');

    IF v_tablas <> 2 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'IZZY: faltan tablas facturas o secuencia_facturacion';
    END IF;

    SELECT COUNT(*) INTO v_duplicados FROM (
        SELECT empresa_id, secuencia_facturacion_id, `number`
        FROM facturas
        WHERE `number` > 0
        GROUP BY empresa_id, secuencia_facturacion_id, `number`
        HAVING COUNT(*) > 1
    ) AS d;

    IF v_duplicados > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'IZZY: hay duplicados fiscales positivos; revisar sin modificar datos';
    END IF;

    -- El indice anterior no permite multiples borradores con numero cero.
    -- No se elimina automaticamente: requiere inspeccion manual si existiera.
    SELECT COUNT(*) INTO v_legacy
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'facturas'
      AND INDEX_NAME = 'uq_facturas_empresa_secuencia_numero';
    IF v_legacy > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'IZZY: existe indice anterior incompatible con borradores; revisar';
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'secuencia_facturacion'
          AND ENGINE <> 'InnoDB'
    ) THEN
        ALTER TABLE `secuencia_facturacion` ENGINE=InnoDB;
    END IF;

    SELECT COUNT(*) INTO v_columna
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'facturas'
      AND COLUMN_NAME = 'numero_fiscal_unico';
    IF v_columna = 0 THEN
        ALTER TABLE `facturas`
          ADD COLUMN `numero_fiscal_unico` INT
          GENERATED ALWAYS AS (CASE WHEN `number` > 0 THEN `number` ELSE NULL END) STORED;
    END IF;

    SELECT COUNT(*) INTO v_indice
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'facturas'
      AND INDEX_NAME = 'uq_facturas_numero_fiscal_emitido';
    IF v_indice = 0 THEN
        ALTER TABLE `facturas`
          ADD UNIQUE KEY `uq_facturas_numero_fiscal_emitido`
          (`empresa_id`, `secuencia_facturacion_id`, `numero_fiscal_unico`);
    END IF;
END$$
DELIMITER ;

CALL izzy_seguridad_facturas_borradores();
DROP PROCEDURE IF EXISTS izzy_seguridad_facturas_borradores;

SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('facturas', 'secuencia_facturacion');
SELECT INDEX_NAME, NON_UNIQUE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'facturas'
  AND INDEX_NAME = 'uq_facturas_numero_fiscal_emitido'
GROUP BY INDEX_NAME, NON_UNIQUE;

-- Eliminar columnas que el histórico marcó como retiradas.
CALL izzy_drop_column('productos','cantidad');
CALL izzy_drop_column('secuencia_facturacion','comentario');

-- Corrección histórica puntual del menú: solo si el registro existe.
CALL izzy_exec_if_table(
    'submenu',
    "UPDATE `submenu` SET `menu_id`=8 WHERE `submenu_id`=16 AND `menu_id`=7"
);

-- ============================================================================
-- VERIFICACIÓN FINAL NOTA DE CRÉDITO
-- ============================================================================

SELECT
    CASE
      WHEN EXISTS (
        SELECT 1
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='documento'
      )
      AND EXISTS (
        SELECT 1 FROM `documento`
        WHERE `documento_id`=2 AND `estado`=1
      )
      THEN 'OK'
      ELSE 'FALTA/INACTIVO'
    END AS documento_nota_credito,
    CASE
      WHEN EXISTS (
        SELECT 1
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='secuencia_facturacion'
      )
      AND EXISTS (
        SELECT 1 FROM `secuencia_facturacion`
        WHERE `documento_id`=2 AND `activo`=1
      )
      THEN 'OK'
      ELSE 'SIN SECUENCIA ACTIVA'
    END AS secuencia_nota_credito;

-- ============================================================================
-- LIMPIEZA DE HELPERS
-- ============================================================================

DROP PROCEDURE IF EXISTS izzy_add_column;
DROP PROCEDURE IF EXISTS izzy_add_index;
DROP PROCEDURE IF EXISTS izzy_add_fk;
DROP PROCEDURE IF EXISTS izzy_drop_column;
DROP PROCEDURE IF EXISTS izzy_change_engine;
DROP PROCEDURE IF EXISTS izzy_exec_if_table;


-- ============================================================================
-- NOTAS DE CRÉDITO: FORMATOS DE IMPRESIÓN CARTA Y TICKET
-- IDs y tipos reservados 6/7. Mantener solo una opción activa.
-- Script idempotente: conserva las selecciones existentes al volver a ejecutarse.
-- ============================================================================
INSERT INTO `impresora` (`impresora_id`, `descripcion`, `estado`, `tipo`, `fecha_registro`)
SELECT 6, 'Nota de Crédito Carta', 1, 6, NOW()
WHERE NOT EXISTS (SELECT 1 FROM `impresora` WHERE `tipo` = 6);
INSERT INTO `impresora` (`impresora_id`, `descripcion`, `estado`, `tipo`, `fecha_registro`)
SELECT 7, 'Nota de Crédito Ticket', 0, 7, NOW()
WHERE NOT EXISTS (SELECT 1 FROM `impresora` WHERE `tipo` = 7);

-- FIN DB_Cambios.sql


-- ============================================================================
-- ==============================================================
-- IZZY API v1 | MIGRACION ORIGINAL 2026-11-08
-- Consolidada en este archivo, no mantener scripts SQL separados.
-- IMPORTANTE: respaldo previo de DB_MAIN y revisión de bloques históricos.
-- ==============================================================
-- IZZY BLOQUE INICIO central-api
-- IZZY API | Script consolidado Fases 1 y 2, solo DB_MAIN.
-- Respalde DB_MAIN antes de ejecutar. CREATE IF NOT EXISTS no borra registros.
-- En instalaciones con tablas V007 existentes, no se reconstruyen ni vacían.

CREATE TABLE IF NOT EXISTS api_auth_rate_limits (
  identifier_hash CHAR(64) NOT NULL,
  window_start DATETIME NOT NULL,
  attempts INT NOT NULL DEFAULT 0,
  PRIMARY KEY (identifier_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_auth_refresh_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_hash CHAR(64) NOT NULL,
  family_id CHAR(32) NOT NULL,
  users_id INT NOT NULL,
  empresa_id INT NOT NULL,
  server_customers_id INT NOT NULL DEFAULT 0,
  db_cliente VARCHAR(128) NOT NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  rotated_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_api_refresh_hash (token_hash),
  KEY idx_api_refresh_family (family_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_auth_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_hash CHAR(64) NOT NULL,
  users_id INT NOT NULL,
  empresa_id INT NOT NULL,
  server_customers_id INT NOT NULL DEFAULT 0,
  db_cliente VARCHAR(128) NOT NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  refresh_family_id CHAR(32) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_api_auth_token_hash (token_hash),
  KEY idx_api_auth_family (refresh_family_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_integrations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(100) NOT NULL,
  `client_id` VARCHAR(48) NOT NULL,
  `secret_hash` CHAR(64) NOT NULL,
  `created_by` INT NOT NULL,
  `expires_at` DATETIME NULL DEFAULT NULL,
  `revoked_at` DATETIME NULL DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_api_integrations_client_id` (`client_id`),
  KEY `ix_api_integrations_state` (`revoked_at`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fase 1 + Fase 2: autorización explícita por empresa, sin aprobaciones automáticas.
CREATE TABLE IF NOT EXISTS api_empresa_autorizacion (
  server_customers_id INT NOT NULL,
  habilitada TINYINT(1) NOT NULL DEFAULT 0,
  autorizado_por_users_id INT NULL,
  autorizado_at DATETIME NULL,
  actualizado_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (server_customers_id),
  KEY idx_api_empresa_habilitada (habilitada)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Agrega columnas solo cuando aún no existen, preservando integraciones anteriores.
DROP PROCEDURE IF EXISTS izzy_api_migrar_integraciones;
DELIMITER $$
CREATE PROCEDURE izzy_api_migrar_integraciones()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='api_integrations' AND COLUMN_NAME='server_customers_id') THEN
    ALTER TABLE api_integrations ADD COLUMN server_customers_id INT NOT NULL DEFAULT 0 AFTER created_by;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='api_integrations' AND COLUMN_NAME='scopes') THEN
    ALTER TABLE api_integrations ADD COLUMN scopes VARCHAR(255) NOT NULL DEFAULT '' AFTER server_customers_id;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='api_integrations' AND INDEX_NAME='ix_api_integrations_tenant') THEN
    ALTER TABLE api_integrations ADD KEY ix_api_integrations_tenant (server_customers_id, revoked_at);
  END IF;
END$$
DELIMITER ;
CALL izzy_api_migrar_integraciones();
DROP PROCEDURE izzy_api_migrar_integraciones;

-- Los tokens solo contienen hashes, nunca el secreto en texto legible.
CREATE TABLE IF NOT EXISTS api_integration_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_hash CHAR(64) NOT NULL,
  integration_id BIGINT UNSIGNED NOT NULL,
  scopes VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_api_integration_tokens_hash (token_hash),
  KEY idx_api_integration_tokens_integration (integration_id),
  CONSTRAINT fk_api_integration_tokens_integration FOREIGN KEY (integration_id)
    REFERENCES api_integrations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Integraciones heredadas mantienen server_customers_id=0 y quedan denegadas.
-- No se asigna automáticamente ninguna credencial a una empresa.

-- 2026-11-22 | IZZY — API EXTERNAS Y NOTIFICACIONES (BASE, SIN AUTOENVÍOS)
-- Integrado en el histórico DB_Cambios.sql; no requiere un tercer script.
-- Ejecutar exclusivamente en DB_MAIN de DEVIZZY tras respaldo.
-- No crea usuarios, no envía mensajes ni modifica reglas fiscales.
-- ============================================================================
-- Ejecutar SOLO en DB_MAIN, después de respaldo. Idempotente para instalaciones nuevas.
CREATE TABLE IF NOT EXISTS api_external_connections (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(100) NOT NULL, proveedor VARCHAR(50) NOT NULL, categoria VARCHAR(40) NOT NULL,
 descripcion VARCHAR(500) NOT NULL DEFAULT '', url_base VARCHAR(255) NOT NULL,
 tipo_auth VARCHAR(40) NOT NULL, canal_id VARCHAR(120) NOT NULL DEFAULT '',
 token_cifrado TEXT NOT NULL, activo TINYINT(1) NOT NULL DEFAULT 0,
 archivado TINYINT(1) NOT NULL DEFAULT 0, ultima_prueba DATETIME NULL,
 ultimo_resultado VARCHAR(160) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_external_active (proveedor,activo,archivado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- ZYNKO WhatsApp | Pruebas y envío de documentos (solo DB_MAIN).
-- En instalaciones con la base de API externa ya aplicada, basta ejecutar los dos CREATE de este bloque.
CREATE TABLE IF NOT EXISTS api_zynko_test_sends (
    connection_id BIGINT UNSIGNED NOT NULL,
    operation_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor_id BIGINT UNSIGNED NOT NULL,
    mode ENUM('single','bulk') NOT NULL,
    credential_ref CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payload_cifrado MEDIUMTEXT NOT NULL,
    consent_ref_cifrada TEXT NOT NULL,
    state ENUM('pending','accepted') NOT NULL DEFAULT 'pending',
    http_status SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    provider_code VARCHAR(48) NOT NULL DEFAULT '',
    detail VARCHAR(160) NOT NULL DEFAULT '',
    results_json JSON NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (connection_id,operation_id),
    KEY idx_zynko_test_created (connection_id,created_at),
    CONSTRAINT fk_zynko_test_connection FOREIGN KEY (connection_id) REFERENCES api_external_connections(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_zynko_document_dispatch (
 dispatch_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 connection_id BIGINT UNSIGNED NOT NULL,
 actor_id BIGINT UNSIGNED NOT NULL,
 credential_ref CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 payload_cifrado MEDIUMTEXT NOT NULL,
 message_uuid CHAR(36) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (connection_id) REFERENCES api_external_connections(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_external_checks (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, connection_id BIGINT UNSIGNED NOT NULL,
 ruta VARCHAR(100) NOT NULL, http_status SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 exitoso TINYINT(1) NOT NULL DEFAULT 0, descripcion VARCHAR(160) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_checks_connection (connection_id,created_at),
 CONSTRAINT fk_external_checks_connection FOREIGN KEY (connection_id) REFERENCES api_external_connections(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Cola de notificaciones documentales (ningún autoenvío activo inicialmente).
CREATE TABLE IF NOT EXISTS api_document_notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 company_id BIGINT UNSIGNED NOT NULL, document_type VARCHAR(40) NOT NULL,
 document_id BIGINT UNSIGNED NOT NULL, recipient VARCHAR(32) NOT NULL,
 provider_connection_id BIGINT UNSIGNED NOT NULL, idempotency_key CHAR(64) NOT NULL,
 estado ENUM('pendiente','procesando','aceptado','enviado','entregado','leido','fallido','cancelado') NOT NULL DEFAULT 'pendiente',
 intentos SMALLINT UNSIGNED NOT NULL DEFAULT 0, next_attempt_at DATETIME NULL,
 external_message_id VARCHAR(160) NULL, error_code VARCHAR(100) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_notification_key (idempotency_key), KEY idx_pending (estado,next_attempt_at),
 KEY idx_company_document (company_id,document_type,document_id),
 CONSTRAINT fk_notification_provider FOREIGN KEY (provider_connection_id) REFERENCES api_external_connections(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS api_document_notification_settings (
 document_type VARCHAR(40) NOT NULL PRIMARY KEY,
 automatic_enabled TINYINT(1) NOT NULL DEFAULT 0,
 message_template TEXT NOT NULL,
 content_mode ENUM('url','pdf','both') NOT NULL DEFAULT 'url',
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO api_document_notification_settings (document_type,automatic_enabled,message_template) VALUES
('factura',0,'Estimado cliente, su factura está disponible: {url_factura}'),
('factura_recurrente',0,'Estimado cliente, su factura está disponible: {url_factura}'),
('cotizacion',0,'Estimado cliente, su cotización está disponible: {url_cotizacion}'),
('recibo',0,'Estimado cliente, su comprobante está disponible: {url_documento}');

-- FIN DE CAMBIOS API EXTERNAS — 2026-11-22

-- 2026-11-22 | Catálogo único administrable de categorías API externas.
-- Ejecute este bloque SOLO en DB_MAIN (DEVIZZY primero). No crea otro script SQL.
CREATE TABLE IF NOT EXISTS api_external_categories (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 nombre VARCHAR(40) NOT NULL,
 activo TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_api_external_category (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO api_external_categories (nombre) VALUES ('WhatsApp'),('SMS'),('Correo electrónico'),('Divisas'),('Pagos'),('Otro');
INSERT IGNORE INTO api_external_categories (nombre)
 SELECT DISTINCT categoria FROM api_external_connections WHERE categoria <> '';
-- Parámetros generales no secretos; la clave de autenticación permanece cifrada separadamente.
DROP PROCEDURE IF EXISTS izzy_api_external_parameters_migrate;
DELIMITER $$
CREATE PROCEDURE izzy_api_external_parameters_migrate()
BEGIN
 IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='api_external_connections' AND COLUMN_NAME='configuracion_json') THEN
  ALTER TABLE api_external_connections ADD COLUMN configuracion_json TEXT NULL AFTER canal_id;
 END IF;
END$$
DELIMITER ;
CALL izzy_api_external_parameters_migrate();
DROP PROCEDURE izzy_api_external_parameters_migrate;

-- v011 | Operaciones declarativas de proveedores externos (sin ejecución HTTP dinámica)
-- Ejecutar únicamente este bloque en DB_MAIN de DEVIZZY después de respaldo.
CREATE TABLE IF NOT EXISTS api_external_operations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 connection_id BIGINT UNSIGNED NOT NULL,
 codigo VARCHAR(80) NOT NULL,
 nombre VARCHAR(120) NOT NULL,
 metodo ENUM('GET','POST','PUT','PATCH','DELETE') NOT NULL DEFAULT 'GET',
 ruta VARCHAR(512) NOT NULL,
 parametros_json TEXT NULL,
 respuesta_json TEXT NULL,
 descripcion TEXT NULL,
 activo TINYINT(1) NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (id),
 UNIQUE KEY uq_external_operation (connection_id,codigo),
 KEY idx_external_operations_connection (connection_id),
 CONSTRAINT fk_external_operations_connection FOREIGN KEY (connection_id) REFERENCES api_external_connections(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- IZZY BLOQUE FIN central-api

-- Registro de cuentas IZZY. Aplicar antes de publicar el formulario.
-- Ejecutar este bloque en DB_MAIN y en las bases de clientes existentes.
-- Solo amplía campos presentes y convierte las tablas del alta si corresponde.
SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='clientes' AND COLUMN_NAME='telefono' AND CHARACTER_MAXIMUM_LENGTH<12),
    'ALTER TABLE clientes MODIFY telefono VARCHAR(12) COLLATE utf8mb4_spanish_ci NOT NULL', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='clientes' AND COLUMN_NAME='empresa' AND CHARACTER_MAXIMUM_LENGTH<100),
    'ALTER TABLE clientes MODIFY empresa VARCHAR(100) COLLATE utf8mb4_spanish_ci NOT NULL', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='colaboradores' AND COLUMN_NAME='telefono' AND CHARACTER_MAXIMUM_LENGTH<12),
    'ALTER TABLE colaboradores MODIFY telefono VARCHAR(12) COLLATE utf8mb4_spanish_ci NOT NULL', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='empresa' AND COLUMN_NAME='telefono' AND CHARACTER_MAXIMUM_LENGTH<12),
    'ALTER TABLE empresa MODIFY telefono VARCHAR(12) COLLATE utf8mb4_spanish_ci NOT NULL', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='empresa' AND COLUMN_NAME='celular' AND CHARACTER_MAXIMUM_LENGTH<12),
    'ALTER TABLE empresa MODIFY celular VARCHAR(12) COLLATE utf8mb4_spanish_ci NOT NULL', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='password' AND CHARACTER_MAXIMUM_LENGTH<255),
    'ALTER TABLE users MODIFY password VARCHAR(255) COLLATE utf8mb4_spanish_ci NOT NULL', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='clientes' AND ENGINE='MyISAM'),
    'ALTER TABLE clientes ENGINE=InnoDB', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='colaboradores' AND ENGINE='MyISAM'),
    'ALTER TABLE colaboradores ENGINE=InnoDB', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND ENGINE='MyISAM'),
    'ALTER TABLE users ENGINE=InnoDB', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='server_customers' AND ENGINE='MyISAM'),
    'ALTER TABLE server_customers ENGINE=InnoDB', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='jobs_queue' AND ENGINE='MyISAM'),
    'ALTER TABLE jobs_queue ENGINE=InnoDB', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

-- Limpieza de credenciales de los trabajos del flujo anterior en DB_MAIN.
-- El worker consulta la credencial del usuario al aprovisionar.
SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='jobs_queue' AND COLUMN_NAME='data'),
    'UPDATE jobs_queue SET data=JSON_REMOVE(data,''$.password_temporal'',''$.db_password'',''$.usuario_data.password'') WHERE job_type=''db_import'' AND JSON_VALID(data)',
    'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

-- Alta de empresas IZZY | estado de importación de la base
SET @izzy_ddl=IF(
    EXISTS(SELECT 1 FROM information_schema.TABLES
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='server_customers')
    AND NOT EXISTS(SELECT 1 FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='server_customers' AND COLUMN_NAME='db_imported'),
    'ALTER TABLE server_customers ADD COLUMN db_imported INT NOT NULL DEFAULT 0',
    'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

-- Cola de altas IZZY. Índice para el cron de procesado de pendientes.
SET @izzy_ddl=IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='jobs_queue'
       AND COLUMN_NAME IN ('status','created_at','id'))=3
    AND NOT EXISTS(SELECT 1 FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='jobs_queue' AND INDEX_NAME='idx_jobs_pending'),
    'ALTER TABLE jobs_queue ADD INDEX idx_jobs_pending (status, created_at, id)',
    'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;

-- IZZY BLOQUE INICIO central-seguridad
-- IZZY | Verificación en dos pasos. Este bloque se aplica en DB_MAIN de cada entorno.
CREATE TABLE IF NOT EXISTS user_two_factor (
    account_db VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id INT NOT NULL,
    secret VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    last_step BIGINT NOT NULL,
    mobile_required TINYINT(1) NOT NULL DEFAULT 0,
    failures INT UNSIGNED NOT NULL DEFAULT 0,
    blocked_until BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (account_db, user_id)
) ENGINE=InnoDB;

-- Compatibilidad con la primera definición ya aplicada sin la preferencia móvil.
SET @izzy_2fa_ddl = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_two_factor'
          AND COLUMN_NAME = 'mobile_required'),
    'SELECT 1',
    'ALTER TABLE user_two_factor ADD COLUMN mobile_required TINYINT(1) NOT NULL DEFAULT 0 AFTER last_step'
);
PREPARE izzy_2fa_stmt FROM @izzy_2fa_ddl;
EXECUTE izzy_2fa_stmt;
DEALLOCATE PREPARE izzy_2fa_stmt;

-- IZZY v019: ejecutar en DB_MAIN. Bitácora administrativa de recuperación 2FA.
CREATE TABLE IF NOT EXISTS user_two_factor_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    actor_db VARCHAR(64) NOT NULL,
    actor_user INT NOT NULL,
    target_db VARCHAR(64) NOT NULL,
    target_user INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_2fa_audit_target (target_db, target_user, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- IZZY v023. Enlaces de establecimiento y recuperación en la base principal.
CREATE TABLE IF NOT EXISTS izzy_password_links (
    selector CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    password_revision CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    users_id INT NOT NULL,
    purpose VARCHAR(12) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    PRIMARY KEY (selector),
    KEY ix_izzy_password_user (users_id,purpose,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- v030 · Sesiones web y recuperación TOTP. Ejecutar en DB_MAIN.
CREATE TABLE IF NOT EXISTS izzy_web_sessions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  session_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  account_db VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  user_id INT NOT NULL,
  company_id INT NOT NULL,
  ip VARCHAR(45) CHARACTER SET ascii NULL,
  user_agent VARCHAR(255) NULL,
  started_at BIGINT UNSIGNED NOT NULL,
  activity_at BIGINT UNSIGNED NOT NULL,
  absolute_at BIGINT UNSIGNED NOT NULL,
  revoked_at BIGINT UNSIGNED NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_izzy_web_session_hash (session_hash),
  KEY ix_izzy_web_account (account_db,user_id,company_id,revoked_at,activity_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS izzy_recovery_codes (
  account_db VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  user_id INT NOT NULL,
  digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  used_at DATETIME NULL,
  PRIMARY KEY (account_db,user_id,digest)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS izzy_security_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  account_db VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  user_id INT NOT NULL,
  event_type VARCHAR(40) CHARACTER SET ascii NOT NULL,
  recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_izzy_event_account (account_db,user_id,id),
  KEY ix_izzy_event_retention (recorded_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS izzy_two_factor_policies (
    account_db VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    company_id INT NOT NULL,
    mode ENUM('optional','admins','all') NOT NULL DEFAULT 'optional',
    PRIMARY KEY (account_db, company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS izzy_mobile_sessions (
    family_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ip VARCHAR(45) CHARACTER SET ascii DEFAULT NULL,
    user_agent VARCHAR(255) DEFAULT NULL,
    verified TINYINT(1) NOT NULL DEFAULT 0,
    replay_detected_at TIMESTAMP NULL DEFAULT NULL,
    started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (family_id),
    KEY ix_izzy_mobile_sessions_started (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS izzy_security_alert_state (
    account_db VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id INT NOT NULL,
    last_read BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (account_db,user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- IZZY BLOQUE FIN central-seguridad

-- IZZY BLOQUE INICIO credenciales

-- Común a DB_MAIN y cada base IZZY existente. El CLI verifica users y correo.
ALTER TABLE users ENGINE=InnoDB;
ALTER TABLE users MODIFY password VARCHAR(255) COLLATE utf8mb4_spanish_ci NOT NULL;
SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='correo' AND COLUMN_NAME='metodo_envio'), 'SELECT 1', 'ALTER TABLE correo ADD COLUMN metodo_envio ENUM(''SMTP'',''GRAPH'') COLLATE utf8mb4_spanish_ci NOT NULL DEFAULT ''SMTP'' AFTER correo_tipo_id');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;
SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='correo' AND COLUMN_NAME='tenant_id'), 'SELECT 1', 'ALTER TABLE correo ADD COLUMN tenant_id VARCHAR(512) COLLATE utf8mb4_spanish_ci NULL AFTER smtp_secure');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;
SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='correo' AND COLUMN_NAME='client_id'), 'SELECT 1', 'ALTER TABLE correo ADD COLUMN client_id VARCHAR(512) COLLATE utf8mb4_spanish_ci NULL AFTER tenant_id');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;
SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='correo' AND COLUMN_NAME='client_secret'), 'SELECT 1', 'ALTER TABLE correo ADD COLUMN client_secret TEXT COLLATE utf8mb4_spanish_ci NULL AFTER client_id');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;
SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='correo' AND COLUMN_NAME='graph_user'), 'SELECT 1', 'ALTER TABLE correo ADD COLUMN graph_user VARCHAR(150) COLLATE utf8mb4_spanish_ci NULL AFTER client_secret');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;
SET @izzy_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='correo' AND COLUMN_NAME='save_to_sent_items'), 'SELECT 1', 'ALTER TABLE correo ADD COLUMN save_to_sent_items TINYINT(1) NOT NULL DEFAULT 1 AFTER graph_user');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;
ALTER TABLE correo ENGINE=InnoDB, MODIFY password TEXT COLLATE utf8mb4_spanish_ci NOT NULL,
    MODIFY tenant_id VARCHAR(512) COLLATE utf8mb4_spanish_ci NULL,
    MODIFY client_id VARCHAR(512) COLLATE utf8mb4_spanish_ci NULL,
    MODIFY client_secret TEXT COLLATE utf8mb4_spanish_ci NULL;
-- IZZY BLOQUE FIN credenciales

-- IZZY BLOQUE INICIO central-comercial
-- DB_MAIN: la ausencia de clasificacion conserva la experiencia Empresarial.
SET @izzy_ddl = IF(EXISTS(SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
    AND TABLE_NAME='planes' AND ENGINE<>'InnoDB'), 'ALTER TABLE planes ENGINE=InnoDB', 'SELECT 1');
PREPARE izzy_stmt FROM @izzy_ddl;
EXECUTE izzy_stmt;
DEALLOCATE PREPARE izzy_stmt;
CREATE TABLE IF NOT EXISTS izzy_plan_comercial (
    planes_id INT NOT NULL,
    producto ENUM('empresarial','pos') NOT NULL DEFAULT 'empresarial',
    descripcion VARCHAR(255) NOT NULL DEFAULT '',
    precio DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
    periodicidad ENUM('mensual','trimestral','semestral','anual','unico') NOT NULL DEFAULT 'mensual',
    PRIMARY KEY (planes_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS izzy_plan_capacidades (
    planes_id INT NOT NULL,
    capacidad ENUM('mesas','comandas','cuentas_abiertas','reservaciones','cocina','barra','recetas','produccion','personalizaciones','combos','promociones','ofertas','inventario') NOT NULL,
    PRIMARY KEY (planes_id, capacidad),
    CONSTRAINT fk_izzy_capacidad_plan FOREIGN KEY (planes_id) REFERENCES izzy_plan_comercial (planes_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS izzy_empresa_pos (
    server_customers_id INT NOT NULL,
    planes_id INT NOT NULL,
    modalidad ENUM('restaurante_mesas','restaurante_sin_mesas','comida_rapida','mostrador','catalogo_visual','mixta') NOT NULL,
    PRIMARY KEY (server_customers_id),
    CONSTRAINT fk_izzy_empresa_pos_plan FOREIGN KEY (planes_id) REFERENCES izzy_plan_comercial (planes_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS izzy_historial_comercial (
    cambio_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    server_customers_id INT NOT NULL,
    usuario_id INT NOT NULL,
    anterior JSON NOT NULL,
    nuevo JSON NOT NULL,
    registrado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (cambio_id),
    KEY idx_izzy_historial_empresa (server_customers_id, cambio_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Sistema > Productos comerciales: solo en la base central.
INSERT INTO submenu (menu_id,name,descripcion,icon,orden,fecha_registro,visible)
SELECT m.menu_id,'productosComerciales','Productos comerciales','fas fa-layer-group',GREATEST(p.orden-1,0),NOW(),1
FROM menu m INNER JOIN submenu p ON p.menu_id=m.menu_id AND p.name='registrarPlanes'
WHERE m.name='sistema' AND NOT EXISTS (SELECT 1 FROM submenu WHERE name='productosComerciales')
ORDER BY p.submenu_id LIMIT 1;

INSERT INTO acceso_submenu (submenu_id,privilegio_id,estado,fecha_registro)
SELECT nuevo.submenu_id,1,1,NOW()
FROM submenu nuevo
WHERE nuevo.name='productosComerciales'
AND EXISTS (SELECT 1 FROM acceso_submenu a INNER JOIN submenu origen ON origen.submenu_id=a.submenu_id
    WHERE origen.name='registrarPlanes' AND a.privilegio_id=1 AND a.estado=1)
AND NOT EXISTS (SELECT 1 FROM acceso_submenu a WHERE a.submenu_id=nuevo.submenu_id AND a.privilegio_id=1);

INSERT INTO submenu_plan (submenu_id,planes_id,estado)
SELECT nuevo.submenu_id, permiso.planes_id, 1
FROM submenu nuevo
JOIN submenu anterior ON anterior.menu_id=nuevo.menu_id AND anterior.name='registrarPlanes'
JOIN submenu_plan permiso ON permiso.submenu_id=anterior.submenu_id AND permiso.estado=1
WHERE nuevo.name='productosComerciales'
AND NOT EXISTS (SELECT 1 FROM submenu_plan presente WHERE presente.submenu_id=nuevo.submenu_id AND presente.planes_id=permiso.planes_id)
GROUP BY nuevo.submenu_id, permiso.planes_id;

UPDATE config_lista_blanca
SET modulos=JSON_ARRAY_APPEND(modulos,'$','productosComerciales')
WHERE nombre_config='configuracion_principal' AND JSON_VALID(modulos)=1
AND JSON_CONTAINS(modulos,JSON_QUOTE('productosComerciales'))=0;
-- IZZY BLOQUE FIN central-comercial

-- v034 | Pantalla de cliente. Ejecutar exclusivamente en DB_MAIN.
-- IZZY BLOQUE INICIO central-pantalla-cliente
CREATE TABLE IF NOT EXISTS pos_pantalla_cliente (
  base_cliente VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  empresa_id INT NOT NULL,
  apertura_id INT NOT NULL,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  vence DATETIME NOT NULL,
  vista LONGTEXT DEFAULT NULL,
  actualizada DATETIME(6) DEFAULT NULL,
  PRIMARY KEY (base_cliente,empresa_id,apertura_id),
  UNIQUE KEY uq_pos_pantalla_cliente_token (token_hash),
  KEY idx_pos_pantalla_cliente_vence (vence)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
CREATE TABLE IF NOT EXISTS pos_pantalla_cliente_dispositivo (
  dispositivo_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  base_cliente VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  empresa_id INT NOT NULL,
  apertura_id INT NOT NULL,
  secreto_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  tipo ENUM('monitor','remoto') NOT NULL,
  nombre VARCHAR(100) DEFAULT NULL,
  vinculado DATETIME DEFAULT NULL,
  visto DATETIME DEFAULT NULL,
  vence DATETIME NOT NULL,
  PRIMARY KEY (dispositivo_id),
  UNIQUE KEY uq_pos_pantalla_dispositivo_secreto (secreto_hash),
  KEY ix_pos_pantalla_dispositivo_caja (base_cliente,empresa_id,apertura_id,vence),
  KEY ix_pos_pantalla_dispositivo_vence (vence)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
-- IZZY BLOQUE FIN central-pantalla-cliente

-- IZZY BLOQUE INICIO central-pantalla-vinculacion
SET @izzy_pantalla_nombre = IF(EXISTS (
  SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME='pos_pantalla_cliente_dispositivo' AND COLUMN_NAME='nombre'
), 'SELECT 1', 'ALTER TABLE pos_pantalla_cliente_dispositivo ADD COLUMN nombre VARCHAR(100) DEFAULT NULL AFTER tipo');
PREPARE izzy_pantalla_stmt FROM @izzy_pantalla_nombre;
EXECUTE izzy_pantalla_stmt;
DEALLOCATE PREPARE izzy_pantalla_stmt;
CREATE TABLE IF NOT EXISTS pos_pantalla_cliente_vinculo (
  codigo CHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  secreto_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  vence DATETIME NOT NULL,
  PRIMARY KEY (codigo),
  UNIQUE KEY uq_pos_pantalla_vinculo_secreto (secreto_hash),
  KEY ix_pos_pantalla_vinculo_vence (vence)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
-- IZZY BLOQUE FIN central-pantalla-vinculacion

-- v034 | Imagen de promoción. Ejecutar en cada esquema operativo de cliente.
-- IZZY BLOQUE INICIO pos-promociones-imagen
SET @izzy_pos_imagen = IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='promociones' AND COLUMN_NAME='imagen'
), 'SELECT 1', 'ALTER TABLE promociones ADD COLUMN imagen MEDIUMBLOB DEFAULT NULL AFTER descripcion');
PREPARE izzy_pos_imagen_stmt FROM @izzy_pos_imagen;
EXECUTE izzy_pos_imagen_stmt;
DEALLOCATE PREPARE izzy_pos_imagen_stmt;
-- IZZY BLOQUE FIN pos-promociones-imagen

-- v034 | Índices para las lecturas transaccionales de existencias en el esquema del cliente.
-- IZZY BLOQUE INICIO pos-inventario-indices
SET @izzy_pos_indice = IF(EXISTS (
    SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='lotes' AND INDEX_NAME='idx_lotes_disponibles'
), 'SELECT 1', 'ALTER TABLE lotes ADD INDEX idx_lotes_disponibles (empresa_id,productos_id,almacen_id,estado,fecha_vencimiento)');
PREPARE izzy_pos_indice_stmt FROM @izzy_pos_indice;
EXECUTE izzy_pos_indice_stmt;
DEALLOCATE PREPARE izzy_pos_indice_stmt;

SET @izzy_pos_indice = IF(EXISTS (
    SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='movimientos' AND INDEX_NAME='idx_movimientos_existencias'
), 'SELECT 1', 'ALTER TABLE movimientos ADD INDEX idx_movimientos_existencias (empresa_id,productos_id,almacen_id,lote_id)');
PREPARE izzy_pos_indice_stmt FROM @izzy_pos_indice;
EXECUTE izzy_pos_indice_stmt;
DEALLOCATE PREPARE izzy_pos_indice_stmt;
-- IZZY BLOQUE FIN pos-inventario-indices

-- IZZY BLOQUE INICIO pos-combos-vigencia
SET @izzy_combo_sql = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='combos' AND COLUMN_NAME='vigente_desde'),
    'SELECT 1','ALTER TABLE combos ADD COLUMN vigente_desde date DEFAULT NULL');
PREPARE izzy_combo_stmt FROM @izzy_combo_sql;
EXECUTE izzy_combo_stmt;
DEALLOCATE PREPARE izzy_combo_stmt;
SET @izzy_combo_sql = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='combos' AND COLUMN_NAME='vigente_hasta'),
    'SELECT 1','ALTER TABLE combos ADD COLUMN vigente_hasta date DEFAULT NULL');
PREPARE izzy_combo_stmt FROM @izzy_combo_sql;
EXECUTE izzy_combo_stmt;
DEALLOCATE PREPARE izzy_combo_stmt;
SET @izzy_combo_sql = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='combos' AND COLUMN_NAME='hora_desde'),
    'SELECT 1','ALTER TABLE combos ADD COLUMN hora_desde time DEFAULT NULL');
PREPARE izzy_combo_stmt FROM @izzy_combo_sql;
EXECUTE izzy_combo_stmt;
DEALLOCATE PREPARE izzy_combo_stmt;
SET @izzy_combo_sql = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='combos' AND COLUMN_NAME='hora_hasta'),
    'SELECT 1','ALTER TABLE combos ADD COLUMN hora_hasta time DEFAULT NULL');
PREPARE izzy_combo_stmt FROM @izzy_combo_sql;
EXECUTE izzy_combo_stmt;
DEALLOCATE PREPARE izzy_combo_stmt;
-- IZZY BLOQUE FIN pos-combos-vigencia

-- IZZY BLOQUE INICIO pos-mesas-salon
SET @izzy_salon_sql = IF(EXISTS (SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mesas' AND COLUMN_NAME='ubicacion'
    AND DATA_TYPE='enum' AND CHARACTER_MAXIMUM_LENGTH<=80),
    'ALTER TABLE mesas MODIFY ubicacion VARCHAR(80) COLLATE utf8mb4_spanish_ci NOT NULL DEFAULT ''Interior''','SELECT 1');
PREPARE izzy_salon_stmt FROM @izzy_salon_sql;
EXECUTE izzy_salon_stmt;
DEALLOCATE PREPARE izzy_salon_stmt;
-- IZZY BLOQUE FIN pos-mesas-salon

-- IZZY BLOQUE INICIO pos-catalogo-permisos
-- Ejecutar en DB_MAIN y en cada esquema cliente con el catálogo institucional.
-- Las claves reservadas son compartidas por la sincronización de planes.
-- Si una clave ya está ocupada por otro módulo, el INSERT falla sin reemplazar filas.
DROP TEMPORARY TABLE IF EXISTS izzy_pos_permisos_nuevos;
CREATE TEMPORARY TABLE izzy_pos_permisos_nuevos (
    nivel tinyint NOT NULL, id int NOT NULL, nombre varchar(40) NOT NULL,
    titulo varchar(80) NOT NULL, icono varchar(80) NOT NULL, padre int NOT NULL,
    PRIMARY KEY(nivel,id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
INSERT INTO izzy_pos_permisos_nuevos
SELECT 1, d.id, d.nombre, d.titulo, d.icono, m.menu_id
FROM (
    SELECT 70401 id,'posMesas' nombre,'Mesas POS' titulo,'fas fa-chair' icono
    UNION ALL SELECT 70402,'posComandas','Comandas POS','fas fa-clipboard-list'
    UNION ALL SELECT 70403,'posProduccion','Recetas y producción POS','fas fa-industry'
    UNION ALL SELECT 70404,'posConfiguracion','Configuración del módulo POS','fas fa-sliders-h'
) d JOIN menu m ON m.name='facturasRestaurante'
LEFT JOIN submenu s ON s.name=d.nombre
WHERE s.submenu_id IS NULL;
INSERT INTO izzy_pos_permisos_nuevos
SELECT 2, d.id, d.nombre, d.titulo, d.icono, s.submenu_id
FROM (
    SELECT 70401 id,'posCombos' nombre,'Combos POS' titulo,'fas fa-layer-group' icono
    UNION ALL SELECT 70402,'posPromociones','Promociones POS','fas fa-tags'
) d JOIN submenu s ON s.name='productos'
LEFT JOIN submenu1 n ON n.name=d.nombre
WHERE n.submenu1_id IS NULL;

INSERT INTO submenu(submenu_id,menu_id,name,descripcion,icon,orden,fecha_registro,visible)
SELECT id,padre,nombre,titulo,icono,id-70400,NOW(),1 FROM izzy_pos_permisos_nuevos WHERE nivel=1;
INSERT INTO submenu1(submenu1_id,submenu_id,name,descripcion,icon,orden,fecha_registro,visible)
SELECT id,padre,nombre,titulo,icono,id-70400,NOW(),1 FROM izzy_pos_permisos_nuevos WHERE nivel=2;

-- Herencia inicial para conservar el alcance previo. Las capacidades, roles de
-- gestión y permisos del padre siguen vigentes. La reejecución no restaura revocaciones.
INSERT INTO submenu_plan(submenu_id,planes_id,estado)
SELECT n.id,p.planes_id,1 FROM izzy_pos_permisos_nuevos n
JOIN menu_plan p ON p.menu_id=n.padre AND p.estado=1
WHERE n.nivel=1 GROUP BY n.id,p.planes_id;
INSERT INTO submenu1_plan(submenu1_id,planes_id,estado)
SELECT n.id,p.planes_id,1 FROM izzy_pos_permisos_nuevos n
JOIN submenu_plan p ON p.submenu_id=n.padre AND p.estado=1
WHERE n.nivel=2 GROUP BY n.id,p.planes_id;
INSERT INTO acceso_submenu(submenu_id,privilegio_id,estado,fecha_registro)
SELECT n.id,p.privilegio_id,1,NOW() FROM izzy_pos_permisos_nuevos n
JOIN acceso_menu p ON p.menu_id=n.padre AND p.estado=1
WHERE n.nivel=1 GROUP BY n.id,p.privilegio_id;
INSERT INTO acceso_submenu1(submenu1_id,privilegio_id,estado,fecha_registro)
SELECT n.id,p.privilegio_id,1,NOW() FROM izzy_pos_permisos_nuevos n
JOIN acceso_submenu p ON p.submenu_id=n.padre AND p.estado=1
WHERE n.nivel=2 GROUP BY n.id,p.privilegio_id;
DROP TEMPORARY TABLE izzy_pos_permisos_nuevos;
-- IZZY BLOQUE FIN pos-catalogo-permisos

-- BEGIN pos-menu-digital-qr (esquemas de empresa con Restaurante, incluido DB_MAIN si opera el módulo)
CREATE TABLE IF NOT EXISTS pos_menu_qr (
    empresa_id INT NOT NULL,
    mesa_id INT NOT NULL DEFAULT 0,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    token_cifrado VARCHAR(180) CHARACTER SET ascii NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (empresa_id, mesa_id),
    UNIQUE KEY uq_pos_menu_qr_token (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS pos_menu_qr_pedidos (
    pedido_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    empresa_id INT NOT NULL,
    mesa_id INT NOT NULL,
    solicitud CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    detalle LONGTEXT NOT NULL CHECK (JSON_VALID(detalle)),
    observaciones VARCHAR(500) NOT NULL DEFAULT '',
    factura_id INT DEFAULT NULL,
    creado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (pedido_id),
    UNIQUE KEY uq_pos_menu_qr_solicitud (empresa_id, solicitud),
    KEY ix_pos_menu_qr_recepcion (empresa_id, factura_id, creado),
    KEY ix_pos_menu_qr_mesa (empresa_id, mesa_id, factura_id, creado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
-- END pos-menu-digital-qr

-- BEGIN pos-fecha-ocupacion
SET @izzy_pos_ocupacion = IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
       AND TABLE_NAME='factura_restaurante_cuentas' AND COLUMN_NAME='fecha_ocupacion'
), 'SELECT 1', 'ALTER TABLE factura_restaurante_cuentas ADD COLUMN fecha_ocupacion DATETIME DEFAULT NULL');
PREPARE izzy_pos_stmt FROM @izzy_pos_ocupacion;
EXECUTE izzy_pos_stmt;
DEALLOCATE PREPARE izzy_pos_stmt;
-- END pos-fecha-ocupacion


-- IZZY BLOQUE INICIO motor-comercial-trazabilidad (clientes)
CREATE TABLE IF NOT EXISTS inventario_traza_comercial (
  movimiento_id INT NOT NULL,
  empresa_id INT NOT NULL,
  factura_id INT NULL,
  detalle_id INT NULL,
  produccion_id BIGINT UNSIGNED NULL,
  linea CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  evento VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  producto_id INT NOT NULL,
  almacen_id INT NOT NULL,
  lote_id INT NOT NULL,
  costo_unitario DECIMAL(18,6) NOT NULL,
  PRIMARY KEY (movimiento_id),
  KEY idx_traza_comercial_factura (empresa_id,factura_id,detalle_id),
  KEY idx_traza_comercial_produccion (empresa_id,produccion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
CREATE TABLE IF NOT EXISTS factura_operacion_emision (
  empresa_id INT NOT NULL,
  usuario_id INT NOT NULL,
  operacion CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  firma CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  factura_id INT NULL,
  PRIMARY KEY (empresa_id,usuario_id,operacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
-- La configuración se activa explícitamente por versión de receta.
SET @izzy_motor_ddl := IF(EXISTS(
  SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
  AND TABLE_NAME='pos_recetas' AND COLUMN_NAME='armar_al_vender'
), 'SELECT 1', 'ALTER TABLE pos_recetas ADD COLUMN armar_al_vender TINYINT(1) NOT NULL DEFAULT 0 AFTER modo');
PREPARE izzy_motor_stmt FROM @izzy_motor_ddl;
EXECUTE izzy_motor_stmt;
DEALLOCATE PREPARE izzy_motor_stmt;
-- IZZY BLOQUE FIN motor-comercial-trazabilidad

-- IZZY BLOQUE INICIO compras-cantidad-decimal (clientes)
SET @izzy_compra_decimal = IF(EXISTS (
    SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='compras_detalles' AND COLUMN_NAME='cantidad' AND DATA_TYPE IN ('tinyint','smallint','mediumint','int')
), 'ALTER TABLE compras_detalles MODIFY cantidad DECIMAL(18,6) NOT NULL', 'SELECT 1');
PREPARE izzy_compra_stmt FROM @izzy_compra_decimal;
EXECUTE izzy_compra_stmt;
DEALLOCATE PREPARE izzy_compra_stmt;
-- IZZY BLOQUE FIN compras-cantidad-decimal

-- IZZY BLOQUE INICIO producto-descripcion-enriquecida (clientes)
SET @izzy_producto_html_ddl := IF(EXISTS(
  SELECT 1 FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='productos' AND COLUMN_NAME='descripcion_html'
), 'SELECT 1', 'ALTER TABLE productos ADD COLUMN descripcion_html TEXT COLLATE utf8mb4_spanish_ci DEFAULT NULL AFTER descripcion');
PREPARE izzy_producto_html_stmt FROM @izzy_producto_html_ddl;
EXECUTE izzy_producto_html_stmt;
DEALLOCATE PREPARE izzy_producto_html_stmt;
-- IZZY BLOQUE FIN producto-descripcion-enriquecida

-- IZZY BLOQUE INICIO producto-unidades (clientes)
CREATE TABLE IF NOT EXISTS producto_unidades (
  empresa_id INT NOT NULL,
  productos_id INT NOT NULL,
  medida_id INT NOT NULL,
  factor DECIMAL(18,6) NOT NULL,
  PRIMARY KEY (empresa_id,productos_id,medida_id),
  CONSTRAINT chk_producto_unidades_factor CHECK (factor>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
-- IZZY BLOQUE FIN producto-unidades

-- IZZY BLOQUE INICIO producto-config-comercial (clientes)
CREATE TABLE IF NOT EXISTS producto_config_comercial (
  empresa_id INT NOT NULL,
  productos_id INT NOT NULL,
  modo ENUM('individual','kit','receta','combo') NOT NULL DEFAULT 'individual',
  empresarial TINYINT(1) NOT NULL DEFAULT 1,
  pos TINYINT(1) NOT NULL DEFAULT 0,
  qr TINYINT(1) NOT NULL DEFAULT 0,
  revision INT UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (empresa_id,productos_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;
-- IZZY BLOQUE FIN producto-config-comercial

-- IZZY BLOQUE INICIO producto-superior-conciliacion (clientes)
CREATE TABLE IF NOT EXISTS producto_superior_conciliacion (
  conciliacion_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  empresa_id INT NOT NULL,
  producto_referencia_id INT NOT NULL,
  firma CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  operador VARCHAR(120) NOT NULL,
  evidencia JSON NOT NULL,
  decision JSON NOT NULL,
  resultado JSON NOT NULL,
  fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (conciliacion_id),
  UNIQUE KEY uq_superior_conciliacion_firma (empresa_id,firma)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

SET @izzy_superior_ddl := IF(EXISTS(
  SELECT 1 FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='productos' AND INDEX_NAME='idx_productos_superior'
), 'SELECT 1', 'ALTER TABLE productos ADD INDEX idx_productos_superior (id_producto_superior)');
PREPARE izzy_superior_stmt FROM @izzy_superior_ddl;
EXECUTE izzy_superior_stmt;
DEALLOCATE PREPARE izzy_superior_stmt;
-- IZZY BLOQUE FIN producto-superior-conciliacion

-- IZZY BLOQUE INICIO conexion-segura-cliente (solo DB_MAIN)
CREATE TABLE IF NOT EXISTS izzy_soporte_operador (
  usuario_id INT NOT NULL PRIMARY KEY, activo TINYINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS izzy_soporte_contacto (
  cliente_id INT NOT NULL, base_cliente VARCHAR(64) NOT NULL, empresa_id INT NOT NULL, usuario_id INT NOT NULL,
  canal ENUM('correo','whatsapp') NOT NULL, destino VARCHAR(254) NOT NULL,
  conexion_id INT NULL, verificado_en DATETIME NOT NULL, autorizado_por INT NOT NULL, revocado_en DATETIME NULL,
  PRIMARY KEY (cliente_id,base_cliente,empresa_id,usuario_id,canal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS izzy_soporte_concesion (
  referencia CHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
  cliente_id INT NOT NULL, base_cliente VARCHAR(64) NOT NULL, empresa_id INT NOT NULL, usuario_id INT NOT NULL,
  alcance ENUM('consulta','comentario_factura') NOT NULL, factor_verificado TINYINT NOT NULL DEFAULT 0,
  verificador CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  vence_pin BIGINT UNSIGNED NOT NULL, intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  operador_id INT NULL, consumido_en BIGINT UNSIGNED NULL, revocado_en BIGINT UNSIGNED NULL,
  entrega_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL, vence_entrega BIGINT UNSIGNED NULL,
  sesion_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL, abre_en BIGINT UNSIGNED NULL,
  vence_sesion BIGINT UNSIGNED NULL, cerrada_en BIGINT UNSIGNED NULL,
  KEY idx_soporte_usuario (cliente_id,empresa_id,usuario_id,vence_pin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

CREATE TABLE IF NOT EXISTS izzy_soporte_evento (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  referencia CHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, operador_id INT NULL,
  evento VARCHAR(32) NOT NULL, objeto_id INT NULL, fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_soporte_evento_referencia (referencia,id),
  CONSTRAINT fk_soporte_evento_concesion FOREIGN KEY (referencia) REFERENCES izzy_soporte_concesion(referencia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_spanish_ci;

-- Un diagnóstico con filas requiere conciliación autorizada. El bloque no reasigna códigos.
SELECT codigo_cliente,COUNT(*) AS cantidad FROM server_customers
WHERE codigo_cliente>0 GROUP BY codigo_cliente HAVING COUNT(*)>1;
SET @izzy_soporte_codigo_ddl := IF(
  EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
    AND TABLE_NAME='server_customers' AND INDEX_NAME='uq_izzy_soporte_codigo')
  OR EXISTS (SELECT 1 FROM server_customers WHERE codigo_cliente>0 GROUP BY codigo_cliente HAVING COUNT(*)>1),
  'SELECT 1', 'CREATE UNIQUE INDEX uq_izzy_soporte_codigo ON server_customers ((NULLIF(codigo_cliente,0)))');
PREPARE izzy_soporte_stmt FROM @izzy_soporte_codigo_ddl;
EXECUTE izzy_soporte_stmt;
DEALLOCATE PREPARE izzy_soporte_stmt;
-- IZZY BLOQUE FIN conexion-segura-cliente

-- IZZY BLOQUE INICIO retirar-pin-soporte-legado (DB_MAIN y esquemas cliente)
-- Ejecutar después de validar el nuevo acceso. Conserva las filas históricas sin el PIN reutilizable.
SET @izzy_pin_legado_ddl := IF(EXISTS (
    SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pin'
), 'UPDATE pin SET pin=0,fecha_hora_fin=LEAST(fecha_hora_fin,NOW()) WHERE pin<>0 OR fecha_hora_fin>NOW()', 'SELECT 1');
PREPARE izzy_pin_legado_stmt FROM @izzy_pin_legado_ddl;
EXECUTE izzy_pin_legado_stmt;
DEALLOCATE PREPARE izzy_pin_legado_stmt;
-- IZZY BLOQUE FIN retirar-pin-soporte-legado

-- IZZY BLOQUE INICIO api-aislamiento-central (solo DB_MAIN)
-- Aplicar después de central-api. Los operadores se habilitan explícitamente.
CREATE TABLE IF NOT EXISTS api_central_operadores (
    usuario_id INT NOT NULL,
    empresa_id INT NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (usuario_id,empresa_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_business_bindings (
    integration_id BIGINT UNSIGNED NOT NULL,
    server_customers_id INT NOT NULL,
    db_registrada VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    empresa_id INT NOT NULL,
    operador_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (integration_id),
    KEY ix_api_business_empresa (server_customers_id,empresa_id),
    CONSTRAINT fk_api_business_integration FOREIGN KEY (integration_id) REFERENCES api_integrations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- IZZY BLOQUE FIN api-aislamiento-central

-- IZZY BLOQUE INICIO api-aislamiento-catalogos (DB_MAIN y esquemas cliente con API de negocio)
-- NULL conserva el dato histórico fuera del catálogo API hasta su conciliación explícita.
SET @izzy_api_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='clientes' AND COLUMN_NAME='api_empresa_id'),
    'SELECT 1','ALTER TABLE clientes ADD COLUMN api_empresa_id INT NULL, ADD INDEX ix_clientes_api_empresa (api_empresa_id,clientes_id)');
PREPARE izzy_api_stmt FROM @izzy_api_ddl;
EXECUTE izzy_api_stmt;
DEALLOCATE PREPARE izzy_api_stmt;
SET @izzy_api_ddl=IF(EXISTS(SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='proveedores' AND COLUMN_NAME='api_empresa_id'),
    'SELECT 1','ALTER TABLE proveedores ADD COLUMN api_empresa_id INT NULL, ADD INDEX ix_proveedores_api_empresa (api_empresa_id,proveedores_id)');
PREPARE izzy_api_stmt FROM @izzy_api_ddl;
EXECUTE izzy_api_stmt;
DEALLOCATE PREPARE izzy_api_stmt;
-- IZZY BLOQUE FIN api-aislamiento-catalogos
